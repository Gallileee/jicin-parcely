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

        // SQLSTATE class 08 = connection exception; other database errors are bugs, not outages.
        // It is in errorInfo[0]: for a failed connection getCode() returns the driver's own number.
        if ($e instanceof \PDOException && str_starts_with($e->errorInfo[0] ?? '', '08')) {
            return Response::json(['error' => 'database_unavailable'], 503);
        }

        return Response::json(['error' => 'internal_error'], 500);
    }
}
