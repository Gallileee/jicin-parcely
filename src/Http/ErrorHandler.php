<?php

declare(strict_types=1);

namespace Parcely\Http;

/** Turns any exception into a JSON response without leaking internals. */
final class ErrorHandler
{
    public static function toResponse(\Throwable $e): Response
    {
        if ($e instanceof HttpException) {
            return Response::json(['error' => $e->errorCode], $e->status);
        }

        error_log((string) $e);

        if ($e instanceof \PDOException) {
            return Response::json(['error' => 'database_unavailable'], 503);
        }

        return Response::json(['error' => 'internal_error'], 500);
    }
}
