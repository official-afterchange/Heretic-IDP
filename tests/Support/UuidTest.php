<?php

declare(strict_types=1);

namespace Heretic\Idp\Tests\Support;

use Heretic\Idp\Support\Uuid;
use PHPUnit\Framework\TestCase;

final class UuidTest extends TestCase
{
    public function testV4IsUnsignedVersion4(): void
    {
        $uuid = Uuid::v4();

        self::assertTrue(Uuid::isUnsigned($uuid));
        self::assertSame('4', $uuid[12]);
        self::assertContains($uuid[16], ['8', '9', 'a', 'b']);
    }

    public function testNormalizeAcceptsDashedAndUppercase(): void
    {
        self::assertSame(
            '069a79f444e94726a5befca90e38aaf5',
            Uuid::normalize('069A79F4-44E9-4726-A5BE-FCA90E38AAF5'),
        );
    }

    public function testNormalizeRejectsGarbage(): void
    {
        self::assertNull(Uuid::normalize('not-a-uuid'));
        self::assertNull(Uuid::normalize(str_repeat('g', 32)));
    }

    public function testToDashedRoundTrips(): void
    {
        $uuid = Uuid::v4();

        self::assertSame($uuid, Uuid::normalize(Uuid::toDashed($uuid)));
    }
}
