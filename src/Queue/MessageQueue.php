<?php
declare(strict_types=1);

namespace LineMessaging\Queue;

use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use LineMessaging\Client\LineApiClient;
use LineMessaging\Client\LineClientInterface;
use LineMessaging\Message\FlexPayload;
use LineMessaging\Utility\Uuid;

/**
 * Stores Flex messages and delivers them later, merged into carousels, to save LINE push quota.
 *
 * Delivery guarantees:
 *  - rows are marked as sent per delivered batch, so a failure halfway no longer re-sends what already went out;
 *  - every batch carries a retry key derived from its row ids, so a retried batch is not delivered twice;
 *  - messages for one recipient keep their order: after a failed batch the rest for that recipient waits.
 */
class MessageQueue
{
    use LocatorAwareTrait;

    /**
     * Name of the background job (dereuromark/cakephp-queue) that calls flush().
     */
    public const TASK = 'LineMessaging.SendQueuedLineMessages';

    public function __construct(protected ?LineClientInterface $client = null)
    {
    }

    /**
     * Store a bubble or carousel for later delivery. Carousels above 12 bubbles are split into several rows.
     *
     * @param array<string, mixed> $contents Flex bubble or carousel.
     */
    public function enqueue(string $to, string $altText, array $contents): bool
    {
        $payloads = FlexPayload::chunk($contents);
        if ($payloads === []) {
            Log::error('Cannot queue an empty LINE Flex message.');

            return false;
        }

        $table = $this->table();
        $now = DateTime::now();
        $entities = [];
        foreach ($payloads as $payload) {
            $entities[] = $table->newEntity([
                'group_id' => $to,
                'alt_text' => FlexPayload::altText($altText, $this->fallbackAltText()),
                'contents' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'sent' => false,
                'created' => $now,
            ]);
        }

        if ($table->saveMany($entities) === false) {
            Log::error('Failed to queue LINE message for ' . $to);

            return false;
        }

        $this->scheduleJob();

        return true;
    }

    /**
     * Deliver everything that is waiting.
     *
     * @param string|null $to Only deliver for this recipient.
     * @return int Number of queued rows delivered.
     */
    public function flush(?string $to = null): int
    {
        $table = $this->table();
        $query = $table->find()
            ->where(['sent' => false])
            ->orderBy(['created' => 'ASC', 'id' => 'ASC']);
        if ($to !== null) {
            $query->where(['group_id' => $to]);
        }

        $delivered = 0;
        foreach ($query->all()->groupBy('group_id')->toArray() as $groupId => $rows) {
            $delivered += $this->flushRecipient((string)$groupId, $rows);
        }

        return $delivered;
    }

    /**
     * Number of rows waiting for delivery.
     */
    public function pending(): int
    {
        return $this->table()->find()->where(['sent' => false])->count();
    }

    /**
     * Delete delivered rows older than the retention period.
     *
     * @param int|null $days Defaults to `LineMessaging.queue.keepSentDays` (30).
     * @return int Number of deleted rows.
     */
    public function purge(?int $days = null): int
    {
        $days ??= (int)Configure::read('LineMessaging.queue.keepSentDays', 30);

        return $this->table()->deleteAll([
            'sent' => true,
            'created <' => DateTime::now()->subDays($days),
        ]);
    }

    /**
     * Make sure a delivery job is scheduled, when the Queue plugin is available. Without it, run
     * `bin/cake line_flex send_queued` from cron.
     */
    public function scheduleJob(): void
    {
        if (!Plugin::isLoaded('Queue') || !class_exists(\Queue\Model\Table\QueuedJobsTable::class)) {
            return;
        }

        /** @var \Queue\Model\Table\QueuedJobsTable $jobs */
        $jobs = $this->fetchTable('Queue.QueuedJobs');
        $waiting = $jobs->find()->where(['job_task' => self::TASK, 'fetched IS' => null])->count();
        if ($waiting === 0) {
            $jobs->createJob(self::TASK, null, ['notBefore' => (string)Configure::read('LineMessaging.queue.delay', '+10 minutes')]);
        }
    }

    /**
     * @param array<int, \LineMessaging\Model\Entity\QueuedLineMessage> $rows Oldest first.
     */
    protected function flushRecipient(string $to, array $rows): int
    {
        $table = $this->table();
        $max = max(1, min((int)Configure::read('LineMessaging.queue.chunkSize', FlexPayload::MAX_BUBBLES), FlexPayload::MAX_BUBBLES));
        $delivered = 0;

        foreach ($this->pack($rows, $max) as $batch) {
            $alts = array_values(array_unique($batch['alts']));
            $altText = FlexPayload::altText(implode(' / ', $alts), $this->fallbackAltText());
            $message = [
                'type' => 'flex',
                'altText' => $altText,
                'contents' => ['type' => 'carousel', 'contents' => $batch['bubbles']],
            ];

            if (!$this->client()->push($to, [$message], Uuid::fromSeed($batch['seed']))) {
                Log::error(sprintf('Could not deliver queued LINE messages to %s: %s', $to, $this->client()->getLastError()));

                break; // keep order: retry this batch (and what follows) on the next run
            }

            foreach ($batch['rows'] as $row) {
                $row->sent = true;
                if ($table->save($row)) {
                    $delivered++;
                } else {
                    Log::error("Delivered LINE message {$row->id} but failed to mark it as sent.");
                }
            }
        }

        return $delivered;
    }

    /**
     * Group rows into batches of at most `$max` bubbles without splitting a row (except rows that are
     * already larger than `$max`, which can exist in data written by older versions).
     *
     * @param array<int, \LineMessaging\Model\Entity\QueuedLineMessage> $rows
     * @return array<int, array{rows: array<int, \LineMessaging\Model\Entity\QueuedLineMessage>, bubbles: array<int, array<string, mixed>>, alts: array<int, string>, seed: string}>
     */
    protected function pack(array $rows, int $max): array
    {
        $table = $this->table();
        $batches = [];
        $current = ['rows' => [], 'bubbles' => [], 'alts' => [], 'ids' => []];

        $close = function () use (&$batches, &$current): void {
            if ($current['rows'] !== []) {
                $batches[] = [
                    'rows' => $current['rows'],
                    'bubbles' => $current['bubbles'],
                    'alts' => $current['alts'],
                    'seed' => implode(',', $current['ids']),
                ];
            }
            $current = ['rows' => [], 'bubbles' => [], 'alts' => [], 'ids' => []];
        };

        foreach ($rows as $row) {
            $decoded = json_decode((string)$row->contents, true);
            $bubbles = is_array($decoded) ? FlexPayload::bubbles($decoded) : [];
            if ($bubbles === []) {
                // Cannot ever be sent: mark it so it does not block or spam the logs forever.
                Log::error("Invalid queued LINE message {$row->id}, discarding.");
                $row->sent = true;
                $table->save($row);

                continue;
            }

            if (count($bubbles) > $max) {
                $close();
                $parts = array_chunk($bubbles, $max);
                foreach ($parts as $i => $part) {
                    $batches[] = [
                        'rows' => $i === array_key_last($parts) ? [$row] : [],
                        'bubbles' => $part,
                        'alts' => [(string)$row->alt_text],
                        'seed' => $row->id . ':' . $i,
                    ];
                }

                continue;
            }

            if ($current['bubbles'] !== [] && count($current['bubbles']) + count($bubbles) > $max) {
                $close();
            }
            $current['rows'][] = $row;
            $current['ids'][] = $row->id;
            $current['alts'][] = (string)$row->alt_text;
            array_push($current['bubbles'], ...$bubbles);
        }
        $close();

        return $batches;
    }

    protected function table(): \LineMessaging\Model\Table\QueuedLineMessagesTable
    {
        /** @var \LineMessaging\Model\Table\QueuedLineMessagesTable */
        return $this->fetchTable('LineMessaging.QueuedLineMessages');
    }

    protected function client(): LineClientInterface
    {
        return $this->client ??= LineApiClient::fromConfig();
    }

    protected function fallbackAltText(): string
    {
        return (string)Configure::read('LineMessaging.defaultAltText', 'Notification');
    }
}
