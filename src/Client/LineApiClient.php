<?php
declare(strict_types=1);

namespace LineMessaging\Client;

use Cake\Core\Configure;
use Cake\Http\Client;
use Cake\Http\Client\Response;
use Cake\Http\Exception\HttpException;
use Cake\Log\Log;
use Cake\Utility\Text;
use Exception;
use RuntimeException;

/**
 * One client for the LINE endpoints this plugin and its host apps use: push messages, profiles,
 * message content, rich menus and LIFF id-token verification.
 *
 * Built on Cake's HTTP client, so tests can use `Client::addMockResponse()` instead of hand-rolled mocks.
 *
 * Failure handling: methods never throw for HTTP/network errors. They return false/null/[] and keep the
 * reason in getLastError(). The one exception is downloadMessageContent*(), which throws because
 * callers cannot do anything useful with an empty file.
 */
class LineApiClient implements LineClientInterface
{
    public const API = 'https://api.line.me';

    public const DATA_API = 'https://api-data.line.me';

    /**
     * LINE accepts at most 500 user ids per bulk rich menu link request.
     */
    protected const BULK_LINK_LIMIT = 500;

    protected Client $http;

    protected ?string $lastError = null;

    /**
     * @param string $accessToken Messaging API channel access token.
     * @param string|null $loginChannelId LINE Login channel id, only needed for verifyIdToken().
     * @param \Cake\Http\Client|null $http Custom HTTP client (timeouts, proxy ...).
     */
    public function __construct(
        protected string $accessToken,
        protected ?string $loginChannelId = null,
        ?Client $http = null,
    ) {
        $this->http = $http ?? new Client(['timeout' => (int)Configure::read('LineMessaging.timeout', 30)]);
    }

    /**
     * Build a client from configuration. Reads `LineMessaging.channelAccessToken` and falls back to the legacy
     * `Line.channelAccessToken` key so apps can migrate without touching their config.
     *
     * @throws \RuntimeException When no access token is configured.
     */
    public static function fromConfig(?Client $http = null): static
    {
        $token = Configure::read('LineMessaging.channelAccessToken') ?: Configure::read('Line.channelAccessToken');
        if (!is_string($token) || $token === '') {
            throw new RuntimeException('LineMessaging.channelAccessToken is not configured.');
        }

        $loginChannelId = Configure::read('LineMessaging.loginChannelId') ?: Configure::read('Line.loginChannelId');

        return new static($token, is_string($loginChannelId) ? $loginChannelId : null, $http);
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    // ------------------------------------------------------------------
    // Messaging
    // ------------------------------------------------------------------

    /**
     * @inheritDoc
     */
    public function push(string $to, array $messages, ?string $retryKey = null): bool
    {
        $messages = array_values($messages);
        if ($messages === [] || count($messages) > 5) {
            $this->lastError = 'LINE accepts between 1 and 5 messages per push request.';
            Log::error('LineApi push: ' . $this->lastError);

            return false;
        }

        // 409 means LINE already accepted a request with this retry key: that is a success for us.
        $response = $this->send('post', self::API . '/v2/bot/message/push', ['to' => $to, 'messages' => $messages], [
            'type' => 'json',
            'headers' => ['X-Line-Retry-Key' => $retryKey ?? Text::uuid()],
            'accept' => [409],
        ]);

        return $response !== null;
    }

    /**
     * Profile of a user who is a friend of the bot.
     *
     * @return array<string, mixed>|null
     */
    public function getProfile(string $userId): ?array
    {
        $response = $this->send('get', self::API . '/v2/bot/profile/' . rawurlencode($userId));

        return $response?->getJson();
    }

    /**
     * @throws \Cake\Http\Exception\HttpException When the content cannot be downloaded.
     */
    public function downloadMessageContent(string $messageId): string
    {
        return $this->downloadMessageContentWithMetadata($messageId)['content'];
    }

    /**
     * @return array{content: string, content_type: string|null, content_length: string|null}
     * @throws \Cake\Http\Exception\HttpException When the content cannot be downloaded.
     */
    public function downloadMessageContentWithMetadata(string $messageId): array
    {
        $response = $this->send('get', self::DATA_API . '/v2/bot/message/' . rawurlencode($messageId) . '/content');
        if ($response === null) {
            throw new HttpException('Unable to download LINE message content: ' . $this->lastError);
        }

        return [
            'content' => $response->getStringBody(),
            'content_type' => $response->getHeaderLine('Content-Type') ?: null,
            'content_length' => $response->getHeaderLine('Content-Length') ?: null,
        ];
    }

    // ------------------------------------------------------------------
    // Rich menus
    // ------------------------------------------------------------------

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRichMenuList(): array
    {
        $response = $this->send('get', self::API . '/v2/bot/richmenu/list');

        return $response?->getJson()['richmenus'] ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getRichMenu(string $richMenuId): ?array
    {
        return $this->send('get', self::API . '/v2/bot/richmenu/' . rawurlencode($richMenuId))?->getJson();
    }

    /**
     * @param array<string, mixed> $payload Rich menu object.
     * @return string|null The new rich menu id.
     */
    public function createRichMenu(array $payload): ?string
    {
        $response = $this->send('post', self::API . '/v2/bot/richmenu', $payload, ['type' => 'json']);

        return $response?->getJson()['richMenuId'] ?? null;
    }

    public function deleteRichMenu(string $richMenuId): bool
    {
        return $this->send('delete', self::API . '/v2/bot/richmenu/' . rawurlencode($richMenuId)) !== null;
    }

    /**
     * @return array{body: string, content_type: string}|null
     */
    public function getRichMenuImage(string $richMenuId): ?array
    {
        $response = $this->send('get', self::DATA_API . '/v2/bot/richmenu/' . rawurlencode($richMenuId) . '/content');
        if ($response === null) {
            return null;
        }

        return [
            'body' => $response->getStringBody(),
            'content_type' => $response->getHeaderLine('Content-Type') ?: 'image/jpeg',
        ];
    }

    public function uploadRichMenuImage(string $richMenuId, string $imagePath, string $mime = 'image/jpeg'): bool
    {
        $image = is_readable($imagePath) ? file_get_contents($imagePath) : false;
        if ($image === false) {
            $this->lastError = 'Cannot read image file: ' . $imagePath;
            Log::error('LineApi uploadRichMenuImage: ' . $this->lastError);

            return false;
        }

        $response = $this->send(
            'post',
            self::DATA_API . '/v2/bot/richmenu/' . rawurlencode($richMenuId) . '/content',
            $image,
            ['headers' => ['Content-Type' => $mime]],
        );

        return $response !== null;
    }

    /**
     * Id of the rich menu shown to everybody, or null when none is set.
     */
    public function getDefaultRichMenuId(): ?string
    {
        $response = $this->send('get', self::API . '/v2/bot/user/all/richmenu', [], ['quiet' => [404]]);

        return $response?->getJson()['richMenuId'] ?? null;
    }

    public function setDefaultRichMenu(string $richMenuId): bool
    {
        return $this->send('post', self::API . '/v2/bot/user/all/richmenu/' . rawurlencode($richMenuId)) !== null;
    }

    /**
     * Rich menu linked to a single user.
     *
     * @return array<string, mixed>|null Null when the user has none (or on error, see getLastError()).
     */
    public function getRichMenuFromUser(string $userId): ?array
    {
        return $this->send('get', self::API . '/v2/bot/user/' . rawurlencode($userId) . '/richmenu', [], [
            'quiet' => [404],
        ])?->getJson();
    }

    public function linkRichMenuToUser(string $userId, string $richMenuId): bool
    {
        $url = self::API . '/v2/bot/user/' . rawurlencode($userId) . '/richmenu/' . rawurlencode($richMenuId);

        return $this->send('post', $url) !== null;
    }

    public function unlinkRichMenuFromUser(string $userId): bool
    {
        return $this->send('delete', self::API . '/v2/bot/user/' . rawurlencode($userId) . '/richmenu') !== null;
    }

    /**
     * Link a rich menu to many users (sent in batches of 500). Formerly linkRichMenuToAll().
     *
     * @param array<int, string> $userIds
     */
    public function linkRichMenuToUsers(string $richMenuId, array $userIds): bool
    {
        $ok = true;
        foreach (array_chunk(array_values($userIds), self::BULK_LINK_LIMIT) as $batch) {
            $response = $this->send(
                'post',
                self::API . '/v2/bot/richmenu/bulk/link',
                ['richMenuId' => $richMenuId, 'userIds' => $batch],
                ['type' => 'json'],
            );
            $ok = $response !== null && $ok;
        }

        return $ok;
    }

    /**
     * Move every user from one rich menu to another using LINE's batch endpoint (asynchronous on LINE's side).
     *
     * @param string|null $resumeRequestKey Only for resuming an earlier batch request.
     */
    public function batchReplaceRichMenu(string $fromId, string $toId, ?string $resumeRequestKey = null): bool
    {
        $body = ['operations' => [['type' => 'link', 'from' => $fromId, 'to' => $toId]]];
        if ($resumeRequestKey !== null && $resumeRequestKey !== '') {
            $body['resumeRequestKey'] = $resumeRequestKey;
        }

        return $this->send('post', self::API . '/v2/bot/richmenu/batch', $body, ['type' => 'json']) !== null;
    }

    // ------------------------------------------------------------------
    // LINE Login / LIFF
    // ------------------------------------------------------------------

    /**
     * Verify a LIFF/LINE Login ID token.
     *
     * @return array<string, mixed>|null The verified claims (`sub` is the LINE user id), or null.
     */
    public function verifyIdToken(string $idToken): ?array
    {
        if ($this->loginChannelId === null || $this->loginChannelId === '') {
            $this->lastError = 'LineMessaging.loginChannelId is not configured.';
            Log::error('LineApi verifyIdToken: ' . $this->lastError);

            return null;
        }

        // No bearer token here: the verify endpoint authenticates with the client_id instead.
        $response = $this->send('post', self::API . '/oauth2/v2.1/verify', [
            'id_token' => $idToken,
            'client_id' => $this->loginChannelId,
        ], ['authorize' => false]);

        $claims = $response?->getJson();
        if (!is_array($claims) || ($claims['aud'] ?? null) !== $this->loginChannelId) {
            $this->lastError ??= 'ID token audience does not match the login channel.';

            return null;
        }

        return $claims;
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * Perform a request. Returns the response for 2xx answers (plus any status in `accept`),
     * otherwise null with getLastError() set.
     *
     * Extra option keys, removed before the request is made:
     *  - `accept`: int[] of non-2xx statuses to treat as success;
     *  - `quiet`: int[] of statuses that fail without being logged (e.g. 404 for "not found");
     *  - `authorize`: false to skip the bearer token.
     *
     * @param 'get'|'post'|'delete' $verb
     * @param array<string, mixed>|string $data Query string params (GET), form/JSON body, or a raw body.
     * @param array<string, mixed> $options
     */
    protected function send(string $verb, string $url, array|string $data = [], array $options = []): ?Response
    {
        $accept = $options['accept'] ?? [];
        $quiet = $options['quiet'] ?? [];
        $authorize = $options['authorize'] ?? true;
        unset($options['accept'], $options['quiet'], $options['authorize']);

        $options['headers'] = ($options['headers'] ?? []) + ($authorize ? ['Authorization' => 'Bearer ' . $this->accessToken] : []);
        $this->lastError = null;

        try {
            /** @var \Cake\Http\Client\Response $response */
            $response = $this->http->{$verb}($url, $data, $options);
        } catch (Exception $e) {
            $this->lastError = $e->getMessage();
            Log::error(sprintf('LineApi %s %s failed: %s', strtoupper($verb), $url, $e->getMessage()));

            return null;
        }

        $status = $response->getStatusCode();
        if (($status >= 200 && $status < 300) || in_array($status, $accept, true)) {
            return $response;
        }

        $this->lastError = sprintf('HTTP %d: %s', $status, mb_substr($response->getStringBody(), 0, 500));
        if (!in_array($status, $quiet, true)) {
            Log::error(sprintf('LineApi %s %s -> %s', strtoupper($verb), $url, $this->lastError));
        }

        return null;
    }
}
