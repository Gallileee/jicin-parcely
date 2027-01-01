<?php

declare(strict_types=1);

namespace Parcely\Http;

/** CSV that Czech Excel opens correctly on double click: UTF-8 with BOM, semicolons, CRLF. */
final class Csv
{
    private const BOM = "\u{FEFF}";

    /**
     * @param resource                              $output
     * @param list<string>                          $header
     * @param iterable<list<string|int|float|null>> $rows
     */
    public static function write($output, array $header, iterable $rows): void
    {
        fwrite($output, self::BOM);
        self::writeRow($output, $header);
        foreach ($rows as $row) {
            self::writeRow($output, $row);
        }
    }

    /**
     * @param resource                    $output
     * @param list<string|int|float|null> $row
     */
    private static function writeRow($output, array $row): void
    {
        fputcsv($output, array_map(self::safeCell(...), $row), ';', escape: '', eol: "\r\n");
    }

    /** Excel runs text starting with these characters as a formula; a leading apostrophe turns that off. Decimals get a comma. */
    private static function safeCell(string|int|float|null $value): string|int|null
    {
        if (is_float($value)) {
            return str_replace('.', ',', (string) $value);
        }

        return is_string($value) && preg_match('~^[=+\-@\t\r]~', $value) === 1 ? "'" . $value : $value;
    }
}
