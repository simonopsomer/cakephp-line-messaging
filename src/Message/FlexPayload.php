<?php
declare(strict_types=1);

namespace LineMessaging\Message;

/**
 * Helpers for the limits LINE puts on Flex payloads. No CakePHP dependency.
 */
final class FlexPayload
{
    /**
     * A carousel holds at most 12 bubbles.
     */
    public const MAX_BUBBLES = 12;

    /**
     * altText is required and limited to 400 characters.
     */
    public const MAX_ALT_TEXT = 400;

    /**
     * Normalise a bubble or carousel into a list of bubbles.
     *
     * @param array<string, mixed> $contents A Flex bubble or carousel.
     * @return array<int, array<string, mixed>> Empty when the payload is empty or malformed.
     */
    public static function bubbles(array $contents): array
    {
        if ($contents === []) {
            return [];
        }
        if (($contents['type'] ?? null) !== 'carousel') {
            return [$contents];
        }

        $bubbles = $contents['contents'] ?? null;
        if (!is_array($bubbles) || $bubbles === []) {
            return [];
        }
        foreach ($bubbles as $bubble) {
            if (!is_array($bubble) || $bubble === []) {
                return [];
            }
        }

        return array_values($bubbles);
    }

    /**
     * Split a bubble or carousel into payloads that respect the bubble limit.
     * A single bubble is returned as is.
     *
     * @param array<string, mixed> $contents
     * @return array<int, array<string, mixed>> Empty when the payload is empty or malformed.
     */
    public static function chunk(array $contents, int $size = self::MAX_BUBBLES): array
    {
        if (($contents['type'] ?? null) !== 'carousel') {
            return $contents === [] ? [] : [$contents];
        }

        $bubbles = self::bubbles($contents);
        if ($bubbles === []) {
            return [];
        }

        $size = max(1, min($size, self::MAX_BUBBLES));

        return array_map(
            static fn (array $batch): array => ['type' => 'carousel', 'contents' => $batch],
            array_chunk($bubbles, $size),
        );
    }

    /**
     * Make a usable altText: never empty, never longer than LINE allows.
     */
    public static function altText(?string $text, string $fallback = 'Notification'): string
    {
        $text = trim((string)$text);
        if ($text === '') {
            $text = $fallback;
        }

        return mb_substr($text, 0, self::MAX_ALT_TEXT);
    }
}
