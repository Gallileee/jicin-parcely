<?php

declare(strict_types=1);

namespace Parcely\Tests\Integration;

use Parcely\Infrastructure\Database;
use PHPUnit\Framework\TestCase;

/** Runs against the imported database; skipped when the data is not there. */
abstract class IntegrationTestCase extends TestCase
{
    private static ?\PDO $pdo = null;

    protected static function pdo(): \PDO
    {
        if (self::$pdo === null) {
            try {
                $pdo = Database::fromEnv();
                $pdo->query('SELECT 1 FROM parcels LIMIT 1');
                self::$pdo = $pdo; // only a database that passed the check, or the next test would not be skipped
            } catch (\PDOException) {
                self::markTestSkipped('Database with imported parcels is not available.');
            }
        }

        return self::$pdo;
    }

    /** @return array{string, string, string} tile z/x/y containing the given WGS84 point */
    protected static function tileAt(float $lon, float $lat, int $z): array
    {
        $n = 2 ** $z;
        $x = (int) floor(($lon + 180) / 360 * $n);
        $y = (int) floor((1 - log(tan(deg2rad($lat)) + 1 / cos(deg2rad($lat))) / M_PI) / 2 * $n);

        return [(string) $z, (string) $x, (string) $y];
    }

    /** A parcel whose polygon has a hole (inner ring). */
    protected static function parcelWithHole(): array
    {
        $row = self::pdo()->query(
            "SELECT id, ST_X(ST_Transform(label_point, 4326)) AS lon, ST_Y(ST_Transform(label_point, 4326)) AS lat
             FROM parcels WHERE ku_kod = 659541 AND ST_NumInteriorRings(ST_GeometryN(geom, 1)) > 0 LIMIT 1"
        )->fetch();
        self::assertIsArray($row, 'expected a parcel with an inner ring in Jičín');

        return $row;
    }
}
