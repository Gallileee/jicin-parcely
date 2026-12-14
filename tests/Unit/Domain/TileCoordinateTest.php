<?php

declare(strict_types=1);

namespace Parcely\Tests\Unit\Domain;

use Parcely\Domain\TileCoordinate;
use Parcely\Http\HttpException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TileCoordinateTest extends TestCase
{
    public function testParsesValidCoordinate(): void
    {
        $tile = TileCoordinate::fromStrings('14', '8872', '5530');

        self::assertSame([14, 8872, 5530], [$tile->z, $tile->x, $tile->y]);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function invalidCoordinates(): iterable
    {
        yield 'zoom too high' => ['23', '0', '0'];
        yield 'x out of range' => ['3', '8', '0'];
        yield 'y out of range' => ['3', '0', '8'];
        yield 'negative zoom' => ['-1', '0', '0'];
        yield 'not a number' => ['a', '0', '0'];
        yield 'fraction' => ['14', '1.5', '0'];
        yield 'empty' => ['', '0', '0'];
    }

    #[DataProvider('invalidCoordinates')]
    public function testRejectsInvalidCoordinate(string $z, string $x, string $y): void
    {
        try {
            TileCoordinate::fromStrings($z, $x, $y);
            self::fail('Expected HttpException');
        } catch (HttpException $e) {
            self::assertSame(400, $e->status);
            self::assertSame('invalid_tile', $e->errorCode);
        }
    }

    public function testPixelSize(): void
    {
        self::assertEqualsWithDelta(156543.03, TileCoordinate::fromStrings('0', '0', '0')->pixelSize(), 0.01);
        self::assertEqualsWithDelta(156543.03 / 1024, TileCoordinate::fromStrings('10', '0', '0')->pixelSize(), 0.01);
    }
}
