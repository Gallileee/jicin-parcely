<?php

declare(strict_types=1);

namespace Parcely;

use Parcely\Controller\FilterController;
use Parcely\Controller\MetaController;
use Parcely\Controller\ParcelController;
use Parcely\Controller\SearchController;
use Parcely\Controller\TileController;
use Parcely\Http\Request;
use Parcely\Http\Response;
use Parcely\Http\Router;
use Parcely\Infrastructure\Database;
use Parcely\Infrastructure\TileCache;
use Parcely\Repository\FilterRepository;
use Parcely\Repository\ParcelRepository;
use Parcely\Repository\SearchRepository;
use Parcely\Repository\TileRepository;

/** Composition root: the only place that wires routes to their dependencies. */
final class App
{
    public const TILE_CACHE_DIR = __DIR__ . '/../public/tiles';

    public static function build(): Router
    {
        $router = new Router();
        $pdo = new Lazy(static fn (): \PDO => Database::fromEnv());

        $tiles = static fn (): TileController => new TileController(
            new TileRepository($pdo->get()),
            new TileCache(self::TILE_CACHE_DIR),
        );
        $router->get('/tiles/{z}/{x}/{y}.pbf', static fn (Request $r, array $p): Response => $tiles()($r, $p));
        $router->get('/tiles/filtered/{z}/{x}/{y}.pbf', static fn (Request $r, array $p): Response => $tiles()->filtered($r, $p));

        $router->get('/api/parcels/{id}', static fn (Request $r, array $p): Response => (new ParcelController(
            new ParcelRepository($pdo->get()),
        ))($r, $p));

        $router->get('/api/meta', static fn (Request $r, array $p): Response => (new MetaController($pdo->get()))($r, $p));

        $search = static fn (): SearchController => new SearchController(new SearchRepository($pdo->get()));
        $router->get('/api/search', static fn (Request $r, array $p): Response => $search()->search($r, $p));
        $router->get('/api/areas', static fn (Request $r, array $p): Response => $search()->areas($r, $p));

        $filter = static fn (): FilterController => new FilterController(new FilterRepository($pdo->get()));
        $router->get('/api/filter', static fn (Request $r, array $p): Response => $filter()->summary($r, $p));
        $router->get('/api/filter.csv', static fn (Request $r, array $p): Response => $filter()->export($r, $p));
        $router->get('/api/filter.geojson', static fn (Request $r, array $p): Response => $filter()->exportGeoJson($r, $p));

        return $router;
    }
}
