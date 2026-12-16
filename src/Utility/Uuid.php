<?php
declare(strict_types=1);

namespace LineMessaging\Utility;

final class Uuid
{
    /**
     * Build a stable, UUID-formatted string from a seed.
     *
     * LINE's `X-Line-Retry-Key` must be a UUID. Deriving it from the queued row ids means a retry of the
     * same batch reuses the same key, so LINE answers 409 instead of delivering the batch twice.
     */
    public static function fromSeed(string $seed): string
    {
        $hex = md5($seed);
        $hex[12] = '4';
        $hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }
}
