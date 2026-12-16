<?php
declare(strict_types=1);

namespace LineMessaging\Test\TestCase\Message;

use LineMessaging\Message\FlexPayload;
use PHPUnit\Framework\TestCase;

class FlexPayloadTest extends TestCase
{
    private function carousel(int $bubbles): array
    {
        return [
            'type' => 'carousel',
            'contents' => array_map(static fn (int $i): array => ['type' => 'bubble', 'n' => $i], range(1, $bubbles)),
        ];
    }

    public function testSingleBubbleIsReturnedAsIs(): void
    {
        $bubble = ['type' => 'bubble'];
        $this->assertSame([$bubble], FlexPayload::chunk($bubble));
    }

    public function testEmptyAndMalformedPayloadsGiveNothing(): void
    {
        $this->assertSame([], FlexPayload::chunk([]));
        $this->assertSame([], FlexPayload::chunk(['type' => 'carousel', 'contents' => []]));
        $this->assertSame([], FlexPayload::chunk(['type' => 'carousel', 'contents' => [['type' => 'bubble'], []]]));
    }

    public function testCarouselIsSplitAtTwelveBubbles(): void
    {
        $chunks = FlexPayload::chunk($this->carousel(25));

        $this->assertCount(3, $chunks);
        $this->assertCount(12, $chunks[0]['contents']);
        $this->assertCount(12, $chunks[1]['contents']);
        $this->assertCount(1, $chunks[2]['contents']);
        $this->assertSame(13, $chunks[1]['contents'][0]['n']);
    }

    public function testChunkSizeIsCappedAtTwelve(): void
    {
        $this->assertCount(2, FlexPayload::chunk($this->carousel(13), 50));
    }

    public function testBubblesFlattensCarousel(): void
    {
        $this->assertCount(3, FlexPayload::bubbles($this->carousel(3)));
        $this->assertCount(1, FlexPayload::bubbles(['type' => 'bubble']));
    }

    public function testAltTextIsNeverEmptyAndLimited(): void
    {
        $this->assertSame('Notification', FlexPayload::altText(null));
        $this->assertSame('Fallback', FlexPayload::altText('   ', 'Fallback'));
        $this->assertSame(400, mb_strlen(FlexPayload::altText(str_repeat('ก', 500))));
    }
}
