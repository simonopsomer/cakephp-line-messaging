<?php
declare(strict_types=1);

namespace LineMessaging\Queue\Task;

use LineMessaging\Queue\MessageQueue;
use Queue\Queue\Task;

/**
 * Background job for dereuromark/cakephp-queue. Scheduled by MessageQueue when messages are queued
 * (after `LineMessaging.queue.delay`, default 10 minutes), so queued messages for a recipient arrive together.
 *
 * Run the queue worker as usual, e.g. from cron: `bin/cake queue run`
 */
class SendQueuedLineMessagesTask extends Task
{
    public ?int $timeout = 120;

    public ?int $retries = 1;

    /**
     * @param array<string, mixed> $data
     */
    public function run(array $data, int $jobId): void
    {
        $queue = new MessageQueue();
        $queue->flush();
        $queue->purge();
    }
}
