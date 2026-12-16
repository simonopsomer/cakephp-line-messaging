<?php
declare(strict_types=1);

namespace LineMessaging\View\Helper;

use Cake\View\Helper;
use LineMessaging\Builder\FlexBuilder;
use LineMessaging\Utility\Url;

/**
 * Available as `$this->Line` in message templates.
 */
class LineHelper extends Helper
{
    /**
     * Absolute HTTPS URL for a Cake route, usable in LINE URI actions.
     *
     * @param array<string, mixed>|string $url
     */
    public function url(array|string $url): string
    {
        return Url::absolute($url);
    }

    /**
     * A new builder, optionally with config overrides (e.g. `['headerColor' => '#810B1E']`).
     *
     * @param array<string, mixed> $config
     */
    public function builder(array $config = []): FlexBuilder
    {
        return new FlexBuilder($config);
    }
}
