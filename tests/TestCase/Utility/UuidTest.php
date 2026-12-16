<?php
declare(strict_types=1);

namespace LineMessaging\Test\TestCase\Utility;

use LineMessaging\Utility\Uuid;
use PHPUnit\Framework\TestCase;

class UuidTest extends TestCase
{
    public function testFormatIsAValidUuid(): void
    {
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            Uuid::fromSeed('1,2,3'),
        );
    }

    public function testSameSeedGivesSameKeyAndDifferentSeedDiffers(): void
    {
        $this->assertSame(Uuid::fromSeed('1,2'), Uuid::fromSeed('1,2'));
        $this->assertNotSame(Uuid::fromSeed('1,2'), Uuid::fromSeed('1,3'));
    }
}
