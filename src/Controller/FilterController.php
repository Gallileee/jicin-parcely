<?php

declare(strict_types=1);

namespace Parcely\Controller;

use Parcely\Domain\Parcel;
use Parcely\Domain\ParcelFilter;
use Parcely\Domain\ParcelNumber;
use Parcely\Http\Csv;
use Parcely\Http\GeoJson;
use Parcely\Http\Request;
use Parcely\Http\Response;
use Parcely\Repository\FilterRepository;

/** All endpoints take the same parameters: druh=<codes>&min_vymera=<m²>&ochrana=<zpf|mimo_zpf|bez_dalsi>&obec=<code>&ku=<code>&id=<ids> */
final readonly class FilterController
{
    private const CSV_HEADER = [
        'ID parcely', 'Obec', 'Katastrální území', 'Kód KÚ', 'Číslování', 'Kmenové číslo', 'Poddělení',
        'Výměra (m²)', 'Výměra z hranic (m²)', 'Druh pozemku', 'Způsob využití', 'Způsob ochrany', 'Nahlížení do KN',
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
        $filter = ParcelFilter::fromRequest($request);

        return Response::json($this->parcels->summary($filter) + [
            // Compares every parcel with every other, so only for those chosen one by one.
            'blocks' => $filter->ids !== null ? $this->parcels->blocks($filter) : null,
            'exportLimit' => FilterRepository::EXPORT_LIMIT,
            'geoJsonLimit' => FilterRepository::GEOJSON_LIMIT,
        ]);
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
     * GET /api/filter.geojson – matching parcels with their boundaries, for QGIS and similar programs
     *
     * @param array<string, string> $params
     */
    public function exportGeoJson(Request $request, array $params): Response
    {
        $rows = $this->parcels->export(ParcelFilter::fromRequest($request), withGeometry: true);

        return Response::stream(
            static fn () => GeoJson::write(fopen('php://output', 'w'), self::features($rows)),
            'application/geo+json',
            ['Content-Disposition' => 'attachment; filename="parcely.geojson"'],
        );
    }

    /**
     * @param iterable<array<string, mixed>> $rows
     * @return iterable<array{id: int, geometry: string, properties: array<string, string|int|float|null>}>
     */
    private static function features(iterable $rows): iterable
    {
        foreach ($rows as $row) {
            $number = new ParcelNumber(
                (int) $row['kmenove_cislo'],
                $row['pododdeleni'] !== null ? (int) $row['pododdeleni'] : null,
                (int) $row['druh_cislovani'] === ParcelNumber::BUILDING_NUMBERING,
            );
            yield [
                'id' => (int) $row['id'],
                'geometry' => $row['geometry'],
                'properties' => [
                    'cislo' => (string) $number,
                    'obec' => $row['obec'],
                    'ku' => $row['ku'],
                    'ku_kod' => (int) $row['ku_kod'],
                    'vymera_m2' => (int) $row['vymera'],
                    'vymera_z_hranic_m2' => Parcel::roundMapArea((float) $row['vymera_z_hranic']),
                    'druh' => $row['druh'],
                    'vyuziti' => $row['vyuziti'],
                    'ochrana' => $row['ochrana'],
                    'nahlizeni_kn' => sprintf(Parcel::CADASTRE_URL, $row['id']),
                ],
            ];
        }
    }

    /**
     * The parcel number takes two columns: Excel would turn "12/5" in one column into a date.
     *
     * @param iterable<array<string, mixed>> $rows
     * @return iterable<list<string|int|float|null>>
     */
    private static function csvRows(iterable $rows): iterable
    {
        foreach ($rows as $row) {
            yield [
                $row['id'], $row['obec'], $row['ku'], $row['ku_kod'],
                (int) $row['druh_cislovani'] === ParcelNumber::BUILDING_NUMBERING ? 'stavební' : 'pozemková',
                $row['kmenove_cislo'], $row['pododdeleni'], $row['vymera'],
                Parcel::roundMapArea((float) $row['vymera_z_hranic']),
                $row['druh'], $row['vyuziti'], $row['ochrana'], sprintf(Parcel::CADASTRE_URL, $row['id']),
            ];
        }
    }
}
