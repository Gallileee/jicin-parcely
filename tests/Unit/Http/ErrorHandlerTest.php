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

    public function testPdoExceptionBecomes503(): void
    {
        $response = ErrorHandler::toResponse(new \PDOException('SQLSTATE[08006] connection refused'));

        self::assertSame(503, $response->status);
        self::assertSame(['error' => 'database_unavailable'], json_decode($response->body, true));
    }

    public function testGenericExceptionHidesMessage(): void
    {
        $response = ErrorHandler::toResponse(new \RuntimeException('secret internals'));

        self::assertSame(500, $response->status);
        self::assertStringNotContainsString('secret', $response->body);
    }
}
