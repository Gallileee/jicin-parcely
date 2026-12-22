<?php

declare(strict_types=1);

namespace Parcely\Repository;

use Parcely\Domain\ParcelFilter;
use Parcely\Domain\TileCoordinate;

final readonly class FilterRepository
{
    public const EXPORT_LIMIT = 50000;

    public function __construct(private \PDO $pdo)
    {
    }

    /**
     * How many parcels match, and how many of them the map draws at each zoom that leaves small parcels out.
     *
     * @return array{count: int, area_m2: int, drawnAtZoom: array<int, int>}
     */
    public function summary(ParcelFilter $filter): array
    {
        $condition = new FilterCondition($filter);
        $zooms = range(TileRepository::MIN_PARCEL_ZOOM, TileRepository::FULL_DETAIL_ZOOM - 1);
        $drawn = array_map(static fn (int $zoom): string => sprintf(
            'count(*) FILTER (WHERE p.area >= %F) AS z%d',
            TileRepository::minArea(TileCoordinate::fromStrings((string) $zoom, '0', '0')),
            $zoom,
        ), $zooms);

        $statement = $this->pdo->prepare(sprintf(
            'SELECT count(*) AS count, COALESCE(sum(p.vymera), 0) AS area_m2, %s FROM parcels p WHERE %s',
            implode(', ', $drawn),
            $condition->sql,
        ));
        $statement->execute($condition->params);
        $row = $statement->fetch();

        $drawnAtZoom = [];
        foreach ($zooms as $zoom) {
            $drawnAtZoom[$zoom] = (int) $row["z$zoom"];
        }

        return ['count' => (int) $row['count'], 'area_m2' => (int) $row['area_m2'], 'drawnAtZoom' => $drawnAtZoom];
    }

    /**
     * Rows for the CSV export, largest parcels first, so a cut export keeps the biggest ones.
     * The query runs here, before the response starts, so a database error is still a normal error response.
     */
    public function export(ParcelFilter $filter): \PDOStatement
    {
        $condition = new FilterCondition($filter);
        $statement = $this->pdo->prepare(sprintf(
            "SELECT p.id, m.nazev AS obec, k.nazev AS ku, k.kod AS ku_kod, p.druh_cislovani, p.kmenove_cislo,
                    p.pododdeleni, p.vymera, lt.nazev AS druh, lu.nazev AS vyuziti,
                    (SELECT string_agg(pr.nazev, ' | ' ORDER BY pr.kod)
                       FROM protections pr WHERE pr.kod = ANY (p.ochrana_kody)) AS ochrana
             FROM parcels p
             JOIN cadastral_areas k ON k.kod = p.ku_kod
             JOIN municipalities m ON m.kod = k.obec_kod
             JOIN land_types lt ON lt.kod = p.druh_pozemku_kod
             LEFT JOIN land_uses lu ON lu.kod = p.zpusob_vyuziti_kod
             WHERE %s
             ORDER BY p.vymera DESC, p.id
             LIMIT %d",
            $condition->sql,
            self::EXPORT_LIMIT,
        ));
        $statement->execute($condition->params);

        return $statement;
    }
}
