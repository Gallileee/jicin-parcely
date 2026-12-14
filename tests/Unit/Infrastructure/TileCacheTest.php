<?php

declare(strict_types=1);

namespace Parcely\Tests\Unit\Infrastructure;

use Parcely\Domain\TileCoordinate;
use Parcely\Infrastructure\TileCache;
use PHPUnit\Framework\TestCase;

final class TileCacheTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/tilecache-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new TileCache($this->dir))->clear();
        @rmdir($this->dir);
    }

    public function testStoreWritesFileAtomically(): void
    {
        $cache = new TileCache($this->dir);
        $cache->store(TileCoordinate::fromStrings('14', '8872', '5530'), 'PBF');

        self::assertSame('PBF', file_get_contents($this->dir . '/14/8872/5530.pbf'));
        self::assertSame([], glob($this->dir . '/14/8872/*.tmp*'));
    }

    public function testClearRemovesTiles(): void
    {
        $cache = new TileCache($this->dir);
        $cache->store(TileCoordinate::fromStrings('3', '1', '2'), 'x');
        $cache->clear();

        self::assertFileDoesNotExist($this->dir . '/3/1/2.pbf');
    }
}
