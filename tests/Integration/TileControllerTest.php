<?php

declare(strict_types=1);

namespace Parcely\Tests\Integration;

use Parcely\Controller\TileController;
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
