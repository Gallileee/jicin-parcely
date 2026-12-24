<?php

declare(strict_types=1);

namespace Parcely\Tests\Unit\Domain;

use Parcely\Domain\ParcelFilter;
use Parcely\Http\HttpException;
use Parcely\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ParcelFilterTest extends TestCase
{
    /** @param array<string, mixed> $query */
    private static function filter(array $query): ParcelFilter
    {
        return ParcelFilter::fromRequest(new Request('GET', '/api/filter', $query));
    }

    public function testReadsAllParameters(): void
    {
        $filter = self::filter([
            'druh' => '7,8', 'min_vymera' => '20000', 'ochrana' => 'mimo_zpf', 'obec' => '572659', 'ku' => '659541',
            'id' => '1762050604,97638797010',
        ]);

        self::assertSame([[7, 8], 20000, 'mimo_zpf'], [$filter->landTypes, $filter->minAreaM2, $filter->protection]);
        self::assertSame([572659, 659541], [$filter->municipality, $filter->cadastralArea]);
        self::assertSame([1762050604, 97638797010], $filter->ids);
    }

    public function testMissingParametersDoNotFilter(): void
    {
        $filter = self::filter([]);

        self::assertSame([null, null, null], [$filter->landTypes, $filter->minAreaM2, $filter->protection]);
        self::assertSame([null, null, null], [$filter->municipality, $filter->cadastralArea, $filter->ids]);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function invalidQueries(): iterable
    {
        yield 'land type is not a number' => [['druh' => 'orná']];
        yield 'SQL in land type' => [['druh' => '2} OR 1=1']];
        yield 'trailing comma' => [['druh' => '2,']];
        yield 'too many land types' => [['druh' => implode(',', range(1, 11))]];
        yield 'empty value' => [['druh' => '']];
        yield 'negative area' => [['min_vymera' => '-1']];
        yield 'fraction' => [['min_vymera' => '1.5']];
        yield 'area over the integer range' => [['min_vymera' => '99999999999']];
        yield 'trailing newline' => [['min_vymera' => "20000\n"]];
        yield 'unknown protection' => [['ochrana' => 'neco']];
        yield 'municipality by name' => [['obec' => 'Jičín']];
        yield 'cadastral area with too many digits' => [['ku' => '6595410']];
        yield 'empty municipality' => [['obec' => '']];
        yield 'no parcel' => [['id' => '']];
        yield 'SQL in parcels' => [['id' => '1) OR (1=1']];
        yield 'array literal in parcels' => [['id' => '1},{2']];
        yield 'parcel over the bigint range' => [['id' => '9999999999999999999']];
        yield 'too many parcels' => [['id' => implode(',', range(1, 101))]];
    }

    /** @param array<string, string> $query */
    #[DataProvider('invalidQueries')]
    public function testRejectsInvalidQuery(array $query): void
    {
        $this->expectExceptionObject(new HttpException(400, 'invalid_filter'));
        self::filter($query);
    }
}
