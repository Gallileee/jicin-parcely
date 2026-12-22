<?php

declare(strict_types=1);

namespace Parcely\Controller;

use Parcely\Domain\Parcel;
use Parcely\Domain\ParcelFilter;
use Parcely\Domain\ParcelNumber;
use Parcely\Http\Csv;
use Parcely\Http\Request;
use Parcely\Http\Response;
use Parcely\Repository\FilterRepository;

/** Both endpoints take the same parameters: druh=<codes>&min_vymera=<m²>&ochrana=<zpf|mimo_zpf|bez_dalsi>&obec=<code>&ku=<code> */
final readonly class FilterController
{
    private const CSV_HEADER = [
        'ID parcely', 'Obec', 'Katastrální území', 'Kód KÚ', 'Číslování', 'Kmenové číslo', 'Poddělení',
        'Výměra (m²)', 'Druh pozemku', 'Způsob využití', 'Způsob ochrany', 'Nahlížení do KN',
    ];

    public function __construct(private FilterRepository $parcels)
    {
    }

    /**
     * GET /api/filter – number and total area of matching parcels
     *
     * @param array<string, string> $params
     */
    public function summary(Request $request, array $params): Response
    {
        $summary = $this->parcels->summary(ParcelFilter::fromRequest($request));

        return Response::json($summary + ['exportLimit' => FilterRepository::EXPORT_LIMIT]);
    }

    /**
     * GET /api/filter.csv – matching parcels as a file
     *
     * @param array<string, string> $params
     */
    public function export(Request $request, array $params): Response
    {
        $rows = $this->parcels->export(ParcelFilter::fromRequest($request));

        return Response::stream(
            static fn () => Csv::write(fopen('php://output', 'w'), self::CSV_HEADER, self::csvRows($rows)),
            'text/csv; charset=utf-8',
            ['Content-Disposition' => 'attachment; filename="parcely.csv"'],
        );
    }

    /**
     * The parcel number takes two columns: Excel would turn "12/5" in one column into a date.
     *
     * @param iterable<array<string, mixed>> $rows
     * @return iterable<list<string|int|null>>
     */
    private static function csvRows(iterable $rows): iterable
    {
        foreach ($rows as $row) {
            yield [
                $row['id'], $row['obec'], $row['ku'], $row['ku_kod'],
                (int) $row['druh_cislovani'] === ParcelNumber::BUILDING_NUMBERING ? 'stavební' : 'pozemková',
                $row['kmenove_cislo'], $row['pododdeleni'], $row['vymera'],
                $row['druh'], $row['vyuziti'], $row['ochrana'], sprintf(Parcel::CADASTRE_URL, $row['id']),
            ];
        }
    }
}
