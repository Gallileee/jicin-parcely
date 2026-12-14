<?php

declare(strict_types=1);

namespace Parcely\Infrastructure;

final class Database
{
    public static function fromEnv(): \PDO
    {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            self::env('DB_HOST', 'db'),
            self::env('DB_PORT', '5432'),
            self::env('DB_NAME', 'parcely'),
        );

        return new \PDO($dsn, self::env('DB_USER', 'parcely'), self::env('DB_PASSWORD', 'parcely'), [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    private static function env(string $name, string $default): string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? $default : $value;
    }
}
