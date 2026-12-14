<?php

declare(strict_types=1);

/**
 * Pre-renders the tile cache for the whole district so the first view is instant.
 *
 * Usage: php bin/warm-tiles.php [--clear] [--min=8] [--max=15]
 */

use Parcely\App;
use Parcely\Domain\TileCoordinate;
use Parcely\Infrastructure\Database;
use Parcely\Infrastructure\TileCache;
use Parcely\Repository\TileRepository;

require __DIR__ . '/../vendor/autoload.php';

$options = getopt('', ['clear', 'min::', 'max::']);
$minZoom = (int) ($options['min'] ?? 8);
$maxZoom = (int) ($options['max'] ?? 15);

$pdo = Database::fromEnv();
$cache = new TileCache(App::TILE_CACHE_DIR);
$tiles = new TileRepository($pdo);

if (isset($options['clear'])) {
    $cache->clear();
    echo "Tile cache cleared.\n";
}

$bbox = $pdo->query(
    'SELECT ST_XMin(e) AS xmin, ST_YMin(e) AS ymin, ST_XMax(e) AS xmax, ST_YMax(e) AS ymax
     FROM (SELECT ST_Extent(geom) AS e FROM municipalities) t'
)->fetch();

const ORIGIN = 20037508.342789244;

$total = 0;
$started = microtime(true);
$slowest = ['ms' => 0.0, 'tile' => ''];
$largest = ['bytes' => 0, 'tile' => ''];

for ($z = $minZoom; $z <= $maxZoom; $z++) {
    $size = 2 * ORIGIN / 2 ** $z;
    $xFrom = (int) floor(($bbox['xmin'] + ORIGIN) / $size);
    $xTo = (int) floor(($bbox['xmax'] + ORIGIN) / $size);
    $yFrom = (int) floor((ORIGIN - $bbox['ymax']) / $size);
    $yTo = (int) floor((ORIGIN - $bbox['ymin']) / $size);
    $zoomStarted = microtime(true);
    $count = 0;

    for ($x = $xFrom; $x <= $xTo; $x++) {
        for ($y = $yFrom; $y <= $yTo; $y++) {
            $tile = TileCoordinate::fromStrings((string) $z, (string) $x, (string) $y);
            $t0 = microtime(true);
            $pbf = $tiles->render($tile);
            $ms = (microtime(true) - $t0) * 1000;

            if ($pbf === '') {
                continue;
            }
            $cache->store($tile, $pbf);
            $count++;

            if ($ms > $slowest['ms']) {
                $slowest = ['ms' => $ms, 'tile' => "$z/$x/$y"];
            }
            if (strlen($pbf) > $largest['bytes']) {
                $largest = ['bytes' => strlen($pbf), 'tile' => "$z/$x/$y"];
            }
        }
    }

    $total += $count;
    printf("z%-2d %5d tiles in %6.1f s\n", $z, $count, microtime(true) - $zoomStarted);
}

printf(
    "Done: %d tiles in %.1f s. Slowest %s (%.0f ms), largest %s (%d kB).\n",
    $total,
    microtime(true) - $started,
    $slowest['tile'],
    $slowest['ms'],
    $largest['tile'],
    intdiv($largest['bytes'], 1024),
);
