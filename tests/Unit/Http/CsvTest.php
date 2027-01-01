<?php

declare(strict_types=1);

namespace Parcely\Tests\Unit\Http;

use Parcely\Http\Csv;
use PHPUnit\Framework\TestCase;

final class CsvTest extends TestCase
{
    /** @param list<list<string|int|float|null>> $rows */
    private static function csv(array $rows): string
    {
        $output = fopen('php://memory', 'w+');
        Csv::write($output, ['Obec', 'Výměra'], $rows);
        rewind($output);

        return (string) stream_get_contents($output);
    }

    public function testCzechExcelFormat(): void
    {
        self::assertSame("\xEF\xBB\xBFObec;Výměra\r\nJičín;120\r\n;5\r\n", self::csv([['Jičín', 120], [null, 5]]));
    }

    public function testDecimalsHaveACzechComma(): void
    {
        self::assertStringEndsWith("\r\nJičín;0,37\r\n", self::csv([['Jičín', 0.37]]));
    }

    public function testQuotesSeparatorsAndQuotes(): void
    {
        self::assertStringEndsWith("\"a;b\";\"c \"\"d\"\"\"\r\n", self::csv([['a;b', 'c "d"']]));
    }

    public function testTextIsNeverAFormula(): void
    {
        foreach (['=1+1', '+1', '-1', '@SUM(A1)'] as $text) {
            self::assertStringEndsWith("\r\n'$text;-5\r\n", self::csv([[$text, -5]]));
        }
    }
}
