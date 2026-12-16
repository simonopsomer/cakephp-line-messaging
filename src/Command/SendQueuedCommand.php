<?php
declare(strict_types=1);

namespace LineMessaging\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use LineMessaging\Queue\MessageQueue;

/**
 * Deliver queued messages without the Queue plugin. Run it from cron every ten minutes, e.g.:
 *
 *   cd /path/to/app && bin/cake line_flex send_queued
 */
class SendQueuedCommand extends Command
{
    public static function defaultName(): string
    {
        return 'line_flex send_queued';
    }

    public static function getDescription(): string
    {
        return 'Deliver queued LINE Flex messages and purge old delivered ones.';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return parent::buildOptionParser($parser)
            ->setDescription(static::getDescription())
            ->addOption('to', ['help' => 'Only deliver messages for this LINE user, group or room id.'])
            ->addOption('keep-days', ['help' => 'Delete delivered messages older than this many days.', 'default' => '']);
    }

    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $queue = new MessageQueue();
        $to = $args->getOption('to');
        $delivered = $queue->flush(is_string($to) && $to !== '' ? $to : null);

        $keepDays = $args->getOption('keep-days');
        $purged = $queue->purge(is_string($keepDays) && $keepDays !== '' ? (int)$keepDays : null);

        $io->out(sprintf('Delivered %d queued message(s), purged %d old row(s), %d still waiting.', $delivered, $purged, $queue->pending()));

        return static::CODE_SUCCESS;
    }
}
