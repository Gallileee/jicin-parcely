<?php

declare(strict_types=1);

namespace Parcely;

use Parcely\Controller\MetaController;
use Parcely\Controller\ParcelController;
use Parcely\Controller\TileController;
use Parcely\Http\Request;
use Parcely\Http\Response;
use Parcely\Http\Router;
use Parcely\Infrastructure\Database;
use Parcely\Infrastructure\TileCache;
use Parcely\Repository\ParcelRepository;
use Parcely\Repository\TileRepository;

/** Composition root: the only place that wires routes to their dependencies. */
final class App
{
    public const TILE_CACHE_DIR = __DIR__ . '/../public/tiles';

    public static function build(): Router
    {
        $router = new Router();
        $pdo = new Lazy(static fn (): \PDO => Database::fromEnv());

        $router->get('/tiles/{z}/{x}/{y}.pbf', static fn (Request $r, array $p): Response => (new TileController(
            new TileRepository($pdo->get()),
            new TileCache(self::TILE_CACHE_DIR),
        ))($r, $p));

        $router->get('/api/parcels/{id}', static fn (Request $r, array $p): Response => (new ParcelController(
            new ParcelRepository($pdo->get()),
        ))($r, $p));

        $router->get('/api/meta', static fn (Request $r, array $p): Response => (new MetaController($pdo->get()))($r, $p));

        return $router;
    }
}
