<?php

declare(strict_types=1);

namespace Parcely\Repository;

use Parcely\Domain\ParcelNumber;

final readonly class SearchRepository
{
    /** Far above what the district needs: its most divided number has 245 parcels. */
    public const LIMIT = 300;

    public function __construct(private \PDO $pdo)
    {
    }

    /**
     * Finds parcels by cadastral area (code, or name without regard to case and accents) and number.
     * A number without a subdivision also matches its subdivisions ("1854" finds 1854/1, 1854/2, …);
     * without the "st." prefix both building and land parcels match, land parcels first.
     *
     * `total` counts all matching parcels, so a list cut by the limit can say so.
     *
     * @return array{total: int, parcels: list<array{id: int, number: string, landType: string, area_m2: int, cadastralArea: array{kod: int, nazev: string}}>}
     */
    public function findParcels(string $cadastralArea, ParcelNumber $number, int $limit = self::LIMIT): array
    {
        $conditions = ['p.kmenove_cislo = :kmen'];
        $params = ['kmen' => $number->kmen, 'limit' => $limit];

        if (ctype_digit($cadastralArea)) {
            $conditions[] = 'k.kod = :ku';
            $params['ku'] = (int) $cadastralArea;
        } else {
            $conditions[] = 'k.nazev_search = lower(unaccent(:ku))';
            $params['ku'] = trim($cadastralArea);
        }
        if ($number->pododdeleni !== null) {
            $conditions[] = 'p.pododdeleni = :pododdeleni';
            $params['pododdeleni'] = $number->pododdeleni;
        }
        if ($number->stavebni) {
            $conditions[] = 'p.druh_cislovani = ' . ParcelNumber::BUILDING_NUMBERING;
        }

        $statement = $this->pdo->prepare(sprintf(
            'SELECT p.id, p.kmenove_cislo, p.pododdeleni, p.druh_cislovani, p.vymera, lt.nazev AS druh,
                    k.kod AS ku_kod, k.nazev AS ku_nazev, count(*) OVER () AS total
             FROM parcels p
             JOIN cadastral_areas k ON k.kod = p.ku_kod
             JOIN land_types lt ON lt.kod = p.druh_pozemku_kod
             WHERE %s
             ORDER BY p.druh_cislovani DESC, p.pododdeleni NULLS FIRST, k.nazev
             LIMIT :limit',
            implode(' AND ', $conditions),
        ));
        $statement->execute($params);

        $rows = $statement->fetchAll();

        return ['total' => (int) ($rows[0]['total'] ?? 0), 'parcels' => array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'number' => (string) new ParcelNumber(
                (int) $row['kmenove_cislo'],
                $row['pododdeleni'] !== null ? (int) $row['pododdeleni'] : null,
                (int) $row['druh_cislovani'] === ParcelNumber::BUILDING_NUMBERING,
            ),
            'landType' => $row['druh'],
            'area_m2' => (int) $row['vymera'],
            'cadastralArea' => ['kod' => (int) $row['ku_kod'], 'nazev' => $row['ku_nazev']],
        ], $rows)];
    }

    /**
     * Municipalities and cadastral areas in one list, sorted by Czech alphabet. `bounds` is
     * [west, south, east, north] in degrees, so the map can move to the area.
     *
     * @return list<array{typ: string, kod: int, nazev: string, obec: string, bounds: list<float>}>
     */
    public function areas(): array
    {
        $rows = $this->pdo->query(<<<'SQL'
            SELECT typ, kod, nazev, obec, ST_XMin(box) AS west, ST_YMin(box) AS south, ST_XMax(box) AS east, ST_YMax(box) AS north
            FROM (
                SELECT 'obec' AS typ, kod, nazev, nazev AS obec, ST_Transform(ST_Envelope(geom), 4326) AS box
                FROM municipalities
                UNION ALL
                SELECT 'ku', k.kod, k.nazev, m.nazev, ST_Transform(ST_Envelope(k.geom), 4326)
                FROM cadastral_areas k JOIN municipalities m ON m.kod = k.obec_kod
            ) areas
            ORDER BY nazev COLLATE "cs-CZ-x-icu", typ DESC, kod
            SQL)->fetchAll();

        return array_map(static fn (array $row): array => [
            'typ' => $row['typ'],
            'kod' => (int) $row['kod'],
            'nazev' => $row['nazev'],
            'obec' => $row['obec'],
            'bounds' => array_map(
                static fn (string $side): float => round((float) $row[$side], 5),
                ['west', 'south', 'east', 'north'],
            ),
        ], $rows);
    }
}
