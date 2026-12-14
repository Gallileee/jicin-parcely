<?php

declare(strict_types=1);

namespace Parcely;

use Parcely\Http\Router;
use Parcely\Infrastructure\Database;

/** Composition root: the only place that wires routes to their dependencies. */
final class App
{
    public static function build(): Router
    {
        $router = new Router();
        $pdo = new Lazy(static fn (): \PDO => Database::fromEnv());

        return $router;
    }
}
