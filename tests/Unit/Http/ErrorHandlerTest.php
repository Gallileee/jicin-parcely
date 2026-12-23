<?php

declare(strict_types=1);

namespace Parcely\Tests\Unit\Http;

use Parcely\Http\ErrorHandler;
use Parcely\Http\HttpException;
use PHPUnit\Framework\TestCase;

final class ErrorHandlerTest extends TestCase
{
    public function testHttpExceptionKeepsStatusAndCode(): void
    {
        $response = ErrorHandler::toResponse(new HttpException(400, 'invalid_tile'));

        self::assertSame(400, $response->status);
        self::assertSame(['error' => 'invalid_tile'], json_decode($response->body, true));
    }

    /** A real failed connection: nothing listens on port 1. */
    public function testConnectionFailureBecomes503(): void
    {
        try {
            new \PDO('pgsql:host=127.0.0.1;port=1;dbname=parcely');
            self::fail('Expected the connection to fail.');
        } catch (\PDOException $e) {
            $response = ErrorHandler::toResponse($e);
        }

        self::assertSame(503, $response->status);
        self::assertSame(['error' => 'database_unavailable'], json_decode($response->body, true));
    }

    public function testOtherDatabaseErrorIs500NotOutage(): void
    {
        $e = new \PDOException('SQLSTATE[22003]: Numeric value out of range');
        $e->errorInfo = ['22003', 7, 'ERROR: integer out of range'];
        $response = ErrorHandler::toResponse($e);

        self::assertSame(500, $response->status);
        self::assertSame(['error' => 'internal_error'], json_decode($response->body, true));
    }

    public function testGenericExceptionHidesMessage(): void
    {
        $response = ErrorHandler::toResponse(new \RuntimeException('secret internals'));

        self::assertSame(500, $response->status);
        self::assertStringNotContainsString('secret', $response->body);
    }
}
