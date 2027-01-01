<?php

declare(strict_types=1);

namespace Parcely\Tests\Unit\Domain;

use Parcely\Domain\Parcel;
use PHPUnit\Framework\TestCase;

final class ParcelTest extends TestCase
{
    public function testMapAreaIsWholeUnlessThatWouldBeZero(): void
    {
        self::assertSame(110128, Parcel::roundMapArea(110128.4));
        self::assertSame(1, Parcel::roundMapArea(0.5));
        self::assertSame(0.37, Parcel::roundMapArea(0.3719));
    }
}
