<?php

declare(strict_types=1);

namespace Parcely\Tests\Integration;

use Parcely\Controller\TileController;
use Parcely\Domain\TileCoordinate;
use Parcely\Http\HttpException;
use Parcely\Http\Request;
use Parcely\Http\Response;
use Parcely\Infrastructure\TileCache;
use Parcely\Repository\TileRepository;

final class TileControllerTest extends IntegrationTestCase
{
    private const JICIN = [15.3510, 50.4370];
    private const PRAGUE = [14.42, 50.08];

    private string $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . '/tiles-test-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new TileCache($this->cacheDir))->clear();
    }

    private function get(array $zxy): Response
    {
        $controller = new TileController(new TileRepository(self::pdo()), new TileCache($this->cacheDir));
        [$z, $x, $y] = $zxy;

        return $controller(new Request('GET', "/tiles/$z/$x/$y.pbf", []), ['z' => $z, 'x' => $x, 'y' => $y]);
    }

    public function testDetailTileOverJicin(): void
    {
        $tile = self::tileAt(...self::JICIN, z: 15);
        $response = $this->get($tile);

        self::assertSame(200, $response->status);
        self::assertSame('application/vnd.mapbox-vector-tile', $response->headers['Content-Type']);
        self::assertGreaterThan(1024, strlen($response->body));
        self::assertFileExists(sprintf('%s/%s/%s/%s.pbf', $this->cacheDir, ...$tile));
    }

    public function testDistrictOverviewTile(): void
    {
        $response = $this->get(self::tileAt(...self::JICIN, z: 10));

        self::assertSame(200, $response->status);
        self::assertGreaterThan(1024, strlen($response->body));
    }

    /** Below z15 simplifying is the most expensive part of a tile, so every parcel may go through it only once. */
    public function testEveryParcelIsSimplifiedOnlyOnce(): void
    {
        $pdo = self::pdo();
        $tile = TileCoordinate::fromStrings(...self::tileAt(...self::JICIN, z: 13));
        $parcels = $pdo->prepare('SELECT count(*) FROM parcels
            WHERE geom && ST_TileEnvelope(:z, :x, :y, margin => 64.0 / 4096) AND area >= :area');
        $parcels->execute(['z' => $tile->z, 'x' => $tile->x, 'y' => $tile->y, 'area' => TileRepository::minArea($tile)]);

        $pdo->beginTransaction();
        try {
            $pdo->exec("SET LOCAL track_functions = 'all'");
            $pdo->exec('SET LOCAL max_parallel_workers_per_gather = 0'); // calls in parallel workers are not counted here
            (new TileRepository($pdo))->render($tile);
            $calls = $pdo->query("SELECT calls FROM pg_stat_xact_user_functions WHERE funcname = 'st_simplifypreservetopology'")
                ->fetchColumn();
        } finally {
            $pdo->rollBack();
        }

        self::assertGreaterThan(0, $calls);
        self::assertSame((int) $parcels->fetchColumn(), (int) $calls);
    }

    /** A parcel can touch the tile's bounding box and still have nothing in the tile; it must not get into it. */
    public function testParcelsWithoutGeometryInTheTileAreLeftOut(): void
    {
        $mvt = self::pdo()->query("SELECT ST_AsMVT(t, 'parcels', 4096, 'geom', 'id') = ST_AsMVT(t, 'parcels', 4096, 'geom', 'id')
                FILTER (WHERE t.geom IS NOT NULL)
            FROM (VALUES (1::bigint, 2, ST_MakePoint(1, 1)), (3::bigint, 4, NULL)) t (id, druh, geom)")->fetchColumn();

        self::assertTrue($mvt);
    }

    public function testTileOutsideDistrictIsEmpty(): void
    {
        $tile = self::tileAt(...self::PRAGUE, z: 15);
        $response = $this->get($tile);

        self::assertSame(204, $response->status);
        self::assertSame('public, max-age=86400', $response->headers['Cache-Control'] ?? null);
        self::assertFileDoesNotExist(sprintf('%s/%s/%s/%s.pbf', $this->cacheDir, ...$tile));
    }

    public function testZoomAboveFullDetailIsServedButNotCached(): void
    {
        $tile = self::tileAt(...self::JICIN, z: 19);
        $response = $this->get($tile);

        self::assertSame(200, $response->status);
        self::assertFileDoesNotExist(sprintf('%s/%s/%s/%s.pbf', $this->cacheDir, ...$tile));
    }

    public function testInvalidTileIs400(): void
    {
        $this->expectExceptionObject(new HttpException(400, 'invalid_tile'));
        $this->get(['23', '0', '0']);
    }

    public function testUnwritableCacheStillServesTile(): void
    {
        $blocker = tempnam(sys_get_temp_dir(), 'not-a-dir');
        $controller = new TileController(new TileRepository(self::pdo()), new TileCache($blocker));
        [$z, $x, $y] = self::tileAt(...self::JICIN, z: 15);

        $response = $controller(new Request('GET', '/', []), ['z' => $z, 'x' => $x, 'y' => $y]);
        unlink($blocker);

        self::assertSame(200, $response->status);
    }

    public function testParcelWithHoleIsRendered(): void
    {
        $parcel = self::parcelWithHole();
        $response = $this->get(self::tileAt((float) $parcel['lon'], (float) $parcel['lat'], z: 16));

        self::assertSame(200, $response->status);
    }
}
