<?php
declare(strict_types=1);

namespace LineMessaging\Test\TestCase\Client;

use Cake\Http\Client;
use Cake\Http\Client\Response;
use Cake\Http\Exception\HttpException;
use LineMessaging\Client\LineApiClient;
use PHPUnit\Framework\TestCase;

class LineApiClientTest extends TestCase
{
    protected function tearDown(): void
    {
        Client::clearMockResponses();
        parent::tearDown();
    }

    private function response(int $status, string $body = '{}', array $headers = []): Response
    {
        return new Response(array_merge(["HTTP/1.1 {$status} X", 'Content-Type: application/json'], $headers), $body);
    }

    private function client(): LineApiClient
    {
        return new LineApiClient('token', 'login-channel');
    }

    public function testPushSendsRetryKeyAndBearerToken(): void
    {
        $seen = [];
        Client::addMockResponse('POST', LineApiClient::API . '/v2/bot/message/push', $this->response(200), [
            'match' => function ($request) use (&$seen): bool {
                $seen['auth'] = $request->getHeaderLine('Authorization');
                $seen['key'] = $request->getHeaderLine('X-Line-Retry-Key');
                $seen['body'] = json_decode((string)$request->getBody(), true);

                return true;
            },
        ]);

        $this->assertTrue($this->client()->push('Cgroup', [['type' => 'text', 'text' => 'hi']], 'b0f4b36e-6ab8-4d5e-8a52-2d6c7e1c0a11'));
        $this->assertSame('Bearer token', $seen['auth']);
        $this->assertSame('b0f4b36e-6ab8-4d5e-8a52-2d6c7e1c0a11', $seen['key']);
        $this->assertSame('Cgroup', $seen['body']['to']);
    }

    public function testPushTreatsDuplicateRetryKeyAsSuccess(): void
    {
        Client::addMockResponse('POST', LineApiClient::API . '/v2/bot/message/push', $this->response(409));

        $this->assertTrue($this->client()->push('Cgroup', [['type' => 'text', 'text' => 'hi']], 'b0f4b36e-6ab8-4d5e-8a52-2d6c7e1c0a11'));
    }

    public function testPushFailureKeepsReason(): void
    {
        Client::addMockResponse('POST', LineApiClient::API . '/v2/bot/message/push', $this->response(429, '{"message":"limit"}'));

        $client = $this->client();
        $this->assertFalse($client->push('Cgroup', [['type' => 'text', 'text' => 'hi']]));
        $this->assertStringContainsString('429', (string)$client->getLastError());
    }

    public function testPushRejectsMoreThanFiveMessages(): void
    {
        $messages = array_fill(0, 6, ['type' => 'text', 'text' => 'x']);
        $this->assertFalse($this->client()->push('Cgroup', $messages));
    }

    public function testDownloadMessageContentThrowsOnFailure(): void
    {
        Client::addMockResponse('GET', LineApiClient::DATA_API . '/v2/bot/message/123/content', $this->response(404));

        $this->expectException(HttpException::class);
        $this->client()->downloadMessageContent('123');
    }

    public function testDownloadMessageContentReturnsMetadata(): void
    {
        Client::addMockResponse(
            'GET',
            LineApiClient::DATA_API . '/v2/bot/message/123/content',
            new Response(['HTTP/1.1 200 OK', 'Content-Type: image/jpeg', 'Content-Length: 3'], 'abc'),
        );

        $result = $this->client()->downloadMessageContentWithMetadata('123');
        $this->assertSame('abc', $result['content']);
        $this->assertSame('image/jpeg', $result['content_type']);
    }

    public function testGetRichMenuFromUserReturnsNullFor404(): void
    {
        Client::addMockResponse('GET', LineApiClient::API . '/v2/bot/user/U1/richmenu', $this->response(404));
        $this->assertNull($this->client()->getRichMenuFromUser('U1'));
    }

    public function testVerifyIdTokenChecksAudience(): void
    {
        Client::addMockResponse('POST', LineApiClient::API . '/oauth2/v2.1/verify', $this->response(200, '{"aud":"login-channel","sub":"U1"}'));
        $this->assertSame('U1', $this->client()->verifyIdToken('jwt')['sub']);
    }

    public function testVerifyIdTokenRejectsOtherAudience(): void
    {
        Client::addMockResponse('POST', LineApiClient::API . '/oauth2/v2.1/verify', $this->response(200, '{"aud":"someone-else","sub":"U1"}'));
        $this->assertNull($this->client()->verifyIdToken('jwt'));
    }

    public function testBulkLinkSendsBatchesOf500(): void
    {
        // Cake's mock adapter hands out each mocked response once, so register one per expected request.
        $calls = 0;
        $counter = function () use (&$calls): bool {
            $calls++;

            return true;
        };
        for ($i = 0; $i < 3; $i++) {
            Client::addMockResponse('POST', LineApiClient::API . '/v2/bot/richmenu/bulk/link', $this->response(202), ['match' => $counter]);
        }

        $userIds = array_map(static fn (int $i): string => 'U' . $i, range(1, 1200));
        $this->assertTrue($this->client()->linkRichMenuToUsers('richmenu-1', $userIds));
        $this->assertSame(3, $calls);
    }
}
