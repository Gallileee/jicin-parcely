<?php

declare(strict_types=1);

namespace Parcely\Infrastructure;

use Parcely\Domain\TileCoordinate;

/**
 * Stores rendered tiles under public/tiles/{z}/{x}/{y}.pbf, where Apache serves them
 * directly on the next request without starting PHP.
 */
final readonly class TileCache
{
    public function __construct(private string $rootDir)
    {
    }

    public function store(TileCoordinate $tile, string $pbf): void
    {
        $dir = sprintf('%s/%d/%d', $this->rootDir, $tile->z, $tile->x);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create tile cache directory $dir");
        }

        // Write to a unique temp file and rename: concurrent requests never see a half-written tile.
        $tmp = sprintf('%s/%d.pbf.tmp%s', $dir, $tile->y, bin2hex(random_bytes(4)));
        if (@file_put_contents($tmp, $pbf) === false || !@rename($tmp, sprintf('%s/%d.pbf', $dir, $tile->y))) {
            @unlink($tmp);
            throw new \RuntimeException("Cannot write tile into $dir");
        }
    }

    public function clear(): void
    {
        if (!is_dir($this->rootDir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->rootDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
    }
}
