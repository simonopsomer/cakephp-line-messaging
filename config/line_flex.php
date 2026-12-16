<?php
declare(strict_types=1);

/**
 * Default configuration. Override any key in your app's config/app_local.php (or app.php) under 'LineFlex'.
 */
return [
    'LineMessaging' => [
        // Messaging API channel access token (long-lived).
        'channelAccessToken' => env('LINE_CHANNEL_ACCESS_TOKEN'),

        // LINE Login channel id, only needed for LineApiClient::verifyIdToken().
        'loginChannelId' => env('LINE_LOGIN_CHANNEL_ID'),

        // HTTP timeout in seconds.
        'timeout' => 30,

        // Used when a message has no altText.
        'defaultAltText' => 'Notification',

        'queue' => [
            // How long a delivery job waits before running, so more messages can join the same carousel.
            'delay' => '+10 minutes',
            // Maximum bubbles per carousel (LINE allows 12).
            'chunkSize' => 12,
            // Delivered rows older than this are deleted by purge().
            'keepSentDays' => 30,
        ],
    ],
];
