<?php
declare(strict_types=1);

namespace LineMessaging\Client;

/**
 * The part of the LINE API that message sending depends on. Implement it to fake LINE in tests.
 */
interface LineClientInterface
{
    /**
     * Push up to five message objects to a user, group or room.
     *
     * @param string $to LINE user, group or room id.
     * @param array<int, array<string, mixed>> $messages Message objects (flex, text ...).
     * @param string|null $retryKey UUID for LINE's `X-Line-Retry-Key`; a random one is used when null.
     * @return bool True when LINE accepted the messages (or had already accepted this retry key).
     */
    public function push(string $to, array $messages, ?string $retryKey = null): bool;

    /**
     * Error message of the last failed call, or null.
     */
    public function getLastError(): ?string;
}
