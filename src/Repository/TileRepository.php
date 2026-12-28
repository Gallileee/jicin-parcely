<?php

declare(strict_types=1);

namespace Parcely\Repository;

use Parcely\Domain\ParcelFilter;
use Parcely\Domain\TileCoordinate;

/**
 * Renders Mapbox Vector Tiles straight from PostGIS. The level of detail depends on the zoom:
 *  - below MIN_PARCEL_ZOOM only cadastral areas and municipalities,
 *  - z10–12 pre-simplified parcels from `parcels_generalized` (built at import),
 *  - z13–14 parcels bigger than a few pixels, simplified on the fly,
 *  - from FULL_DETAIL_ZOOM every parcel in full detail, with its number as a label.
 */
final readonly class TileRepository
{
    public const MIN_PARCEL_ZOOM = 10;
    public const MAX_GENERALIZED_ZOOM = 12;
    public const FULL_DETAIL_ZOOM = 15;
    /** Parcels smaller than this many pixels are left out below FULL_DETAIL_ZOOM (same rule as the import). */
    public const MIN_PIXELS = 4;
    private const EXTENT = 4096;
    private const BUFFER = 64;

    public function __construct(private \PDO $pdo)
    {
    }

    /** Smallest parcel (`parcels.area`, EPSG:3857 units) drawn below FULL_DETAIL_ZOOM. */
    public static function minArea(TileCoordinate $tile): float
    {
        return self::MIN_PIXELS * $tile->pixelSize() ** 2;
    }

    public function render(TileCoordinate $tile, ?ParcelFilter $filter = null): string
    {
        // Low zooms have no parcels, so there is nothing to filter (and no parameters to bind).
        $condition = $filter !== null && $tile->z >= self::MIN_PARCEL_ZOOM ? new FilterCondition($filter) : null;
        $sql = sprintf(
            'WITH bounds AS (SELECT ST_TileEnvelope(:z, :x, :y) AS env, ST_TileEnvelope(:z, :x, :y, margin => %F) AS clip)
             SELECT (%s) || (%s) || (%s) || (%s)',
            self::BUFFER / self::EXTENT,
            $this->municipalityLayer($tile),
            $this->cadastralAreaLayer($tile),
            $this->cadastralLabelLayer(),
            $this->parcelLayer($tile, $condition),
        );

        $statement = $this->pdo->prepare($sql);
        $statement->bindValue('z', $tile->z, \PDO::PARAM_INT);
        $statement->bindValue('x', $tile->x, \PDO::PARAM_INT);
        $statement->bindValue('y', $tile->y, \PDO::PARAM_INT);
        foreach ($condition?->params ?? [] as $name => $value) {
            $statement->bindValue($name, $value);
        }
        $statement->execute();

        $mvt = $statement->fetchColumn();

        return is_resource($mvt) ? (string) stream_get_contents($mvt) : (string) $mvt;
    }

    private function municipalityLayer(TileCoordinate $tile): string
    {
        $column = $tile->z < 13 ? 'geom_simple' : 'geom';

        return $this->layer('municipalities', 'kod', "SELECT m.kod, m.nazev, {$this->mvtGeom("m.$column")}
            FROM municipalities m, bounds WHERE m.$column && bounds.clip");
    }

    private function cadastralAreaLayer(TileCoordinate $tile): string
    {
        $column = $tile->z < 13 ? 'geom_simple' : 'geom';

        return $this->layer('cadastral_areas', 'kod', "SELECT k.kod, k.nazev, {$this->mvtGeom("k.$column")}
            FROM cadastral_areas k, bounds WHERE k.$column && bounds.clip");
    }

    /** Label points live in exactly one tile, so each area name is drawn once instead of once per tile. */
    private function cadastralLabelLayer(): string
    {
        return $this->layer('cadastral_labels', 'kod', "SELECT k.kod, k.nazev, {$this->mvtGeom('k.label_point')}
            FROM cadastral_areas k, bounds WHERE k.label_point && bounds.env");
    }

    private function parcelLayer(TileCoordinate $tile, ?FilterCondition $condition): string
    {
        if ($tile->z < self::MIN_PARCEL_ZOOM) {
            return "SELECT ''::bytea";
        }

        $and = $condition !== null ? "AND {$condition->sql}" : '';

        if ($tile->z <= self::MAX_GENERALIZED_ZOOM) {
            // Only the filter needs the join: the generalized table has no area or protection.
            $join = $condition !== null ? 'JOIN parcels p ON p.id = g.id' : '';

            return $this->layer('parcels', 'id', "SELECT g.id, g.druh_pozemku_kod AS druh, {$this->mvtGeom('g.geom')}
                FROM parcels_generalized g $join, bounds WHERE g.zoom = {$tile->z} AND g.geom && bounds.clip $and");
        }

        if ($tile->z < self::FULL_DETAIL_ZOOM) {
            $tolerance = $tile->pixelSize() / 2;

            return $this->layer('parcels', 'id', sprintf(
                'SELECT p.id, p.druh_pozemku_kod AS druh, %s
                 FROM parcels p, bounds WHERE p.geom && bounds.clip AND p.area >= %F %s',
                $this->mvtGeom(sprintf('ST_SimplifyPreserveTopology(p.geom, %F)', $tolerance)),
                self::minArea($tile),
                $and,
            ));
        }

        return $this->layer('parcels', 'id', "SELECT p.id, p.druh_pozemku_kod AS druh,
                CASE WHEN p.druh_cislovani = 1 THEN 'st. ' ELSE '' END
                    || p.kmenove_cislo || COALESCE('/' || p.pododdeleni, '') AS label,
                {$this->mvtGeom('p.geom')}
            FROM parcels p, bounds WHERE p.geom && bounds.clip $and");
    }

    private function mvtGeom(string $geometry): string
    {
        return sprintf('ST_AsMVTGeom(%s, bounds.env, %d, %d, true) AS geom', $geometry, self::EXTENT, self::BUFFER);
    }

    /**
     * ST_AsMVT leaves out rows without geometry (outside the tile, or too small for it) by itself. With
     * "WHERE t.geom IS NOT NULL" here PostgreSQL would cut and simplify every geometry twice.
     */
    private function layer(string $name, string $featureId, string $select): string
    {
        return sprintf(
            "SELECT COALESCE(ST_AsMVT(t, '%s', %d, 'geom', '%s'), ''::bytea) FROM (%s) t",
            $name,
            self::EXTENT,
            $featureId,
            $select,
        );
    }
}
