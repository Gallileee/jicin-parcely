<?php

declare(strict_types=1);

namespace Parcely\Repository;

use Parcely\Domain\ParcelFilter;
use Parcely\Domain\TileCoordinate;

final readonly class FilterRepository
{
    public const EXPORT_LIMIT = 50000;
    /** Lower than for the CSV: boundaries make a parcel several times longer. */
    public const GEOJSON_LIMIT = 10000;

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
     * In how many separate pieces of land the parcels lie; neighbours with a common border make one.
     *
     * Neighbours are two parcels where at least 0.5 of the border of one runs within 0.02 of the other. The tolerance
     * is there because converting coordinates can leave a gap of about a millimetre, the minimum length because
     * parcels touching only by a corner are not neighbours. The unit is a Web Mercator metre, here about 64 cm.
     */
    public function blocks(ParcelFilter $filter): int
    {
        $condition = new FilterCondition($filter);
        // Every parcel is also paired with itself, so one without neighbours is in the result too.
        $statement = $this->pdo->prepare(sprintf(
            'WITH chosen AS (SELECT p.id, ST_MakeValid(p.geom) AS geom FROM parcels p WHERE %s)
             SELECT a.id, b.id AS neighbour_id
             FROM chosen a JOIN chosen b ON a.id = b.id OR ST_DWithin(a.geom, b.geom, 0.02)
             WHERE a.id = b.id OR ST_Length(ST_Intersection(ST_Boundary(a.geom), ST_Buffer(b.geom, 0.02))) >= 0.5',
            $condition->sql,
        ));
        $statement->execute($condition->params);

        // Each parcel starts as its own block; every pair of neighbours joins their two blocks into one.
        $pairs = $statement->fetchAll();
        $blockOf = array_column($pairs, 'id', 'id');
        foreach ($pairs as ['id' => $id, 'neighbour_id' => $neighbourId]) {
            $joined = $blockOf[$neighbourId];
            foreach (array_keys($blockOf, $joined, true) as $member) {
                $blockOf[$member] = $blockOf[$id];
            }
        }

        return count(array_unique($blockOf));
    }

    /**
     * Rows for the exports, largest parcels first, so a cut export keeps the biggest ones.
     * The query runs here, before the response starts, so a database error is still a normal error response.
     *
     * The inner query picks the parcels, so names and geometry are looked up only for the exported ones. The names of
     * the protections are joined, not a subquery in SELECT: PostgreSQL can then remember them for each of the few
     * hundred combinations of codes (Memoize) instead of putting them together again for every parcel.
     */
    public function export(ParcelFilter $filter, bool $withGeometry = false): \PDOStatement
    {
        $condition = new FilterCondition($filter);
        $statement = $this->pdo->prepare(sprintf(
            "SELECT p.id, m.nazev AS obec, k.nazev AS ku, k.kod AS ku_kod, p.druh_cislovani, p.kmenove_cislo,
                    p.pododdeleni, p.vymera, %s AS vymera_z_hranic, lt.nazev AS druh, lu.nazev AS vyuziti, o.ochrana
                    %s
             FROM (SELECT p.* FROM parcels p WHERE %s ORDER BY p.vymera DESC, p.id LIMIT %d) p
             JOIN cadastral_areas k ON k.kod = p.ku_kod
             JOIN municipalities m ON m.kod = k.obec_kod
             JOIN land_types lt ON lt.kod = p.druh_pozemku_kod
             LEFT JOIN land_uses lu ON lu.kod = p.zpusob_vyuziti_kod
             LEFT JOIN LATERAL (SELECT string_agg(pr.nazev, ' | ' ORDER BY pr.kod) AS ochrana
                                FROM protections pr WHERE pr.kod = ANY (p.ochrana_kody)) o ON TRUE
             ORDER BY p.vymera DESC, p.id",
            ParcelRepository::MAP_AREA_SQL,
            $withGeometry ? ', ST_AsGeoJSON(ST_ForcePolygonCCW(ST_Transform(p.geom, 4326)), 7) AS geometry' : '',
            $condition->sql,
            $withGeometry ? self::GEOJSON_LIMIT : self::EXPORT_LIMIT,
        ));
        $statement->execute($condition->params);

        return $statement;
    }
}
