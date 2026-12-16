<?php
declare(strict_types=1);

namespace LineMessaging\Utility;

use Cake\Core\Configure;
use Cake\Routing\Router;
use InvalidArgumentException;
use RuntimeException;

final class Url
{
    /**
     * Build an absolute HTTPS URL for use in a LINE message (works from CLI/queue jobs too).
     *
     * The base comes from `Router::fullBaseUrl()` or `App.fullBaseUrl`. An http:// base is upgraded to
     * https:// because LINE only opens secure links. Does not modify Router state.
     *
     * @param array<string, mixed>|string $url Anything `Router::url()` accepts.
     * @throws \RuntimeException When no base URL is configured.
     * @throws \InvalidArgumentException When the base URL is not valid.
     */
    public static function absolute(array|string $url): string
    {
        $relative = Router::url($url, false);
        $base = (string)(Router::fullBaseUrl() ?: Configure::read('App.fullBaseUrl'));

        if ($base === '') {
            throw new RuntimeException('App.fullBaseUrl must be configured before sending LINE messages with links.');
        }

        if (!preg_match('#^https?://#i', $base)) {
            $base = 'https://' . ltrim($base, '/');
        } elseif (preg_match('#^http://#i', $base)) {
            $base = (string)preg_replace('#^http://#i', 'https://', $base);
        }

        $parts = parse_url($base);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || strtolower($parts['scheme']) !== 'https') {
            throw new InvalidArgumentException('LINE message URLs require a valid HTTPS base URL.');
        }

        return rtrim($base, '/') . $relative;
    }
}
