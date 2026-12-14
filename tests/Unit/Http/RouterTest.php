<?php

declare(strict_types=1);

namespace Parcely\Tests\Unit\Http;

use Parcely\Http\HttpException;
use Parcely\Http\Request;
use Parcely\Http\Response;
use Parcely\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testMatchesPlaceholders(): void
    {
        $router = new Router();
        $captured = null;
        $router->get('/tiles/{z}/{x}/{y}.pbf', function (Request $r, array $params) use (&$captured): Response {
            $captured = $params;
            return Response::empty(204);
        });

        $response = $router->dispatch(new Request('GET', '/tiles/14/8872/5530.pbf', []));

        self::assertSame(204, $response->status);
        self::assertSame(['z' => '14', 'x' => '8872', 'y' => '5530'], $captured);
    }

    public function testUnknownPathThrows404(): void
    {
        $router = new Router();
        $router->get('/api/parcels/{id}', fn () => Response::empty(204));

        try {
            $router->dispatch(new Request('GET', '/nothing', []));
            self::fail('Expected HttpException');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status);
        }
    }

    public function testWrongMethodThrows404(): void
    {
        $router = new Router();
        $router->get('/api/parcels/{id}', fn () => Response::empty(204));

        $this->expectException(HttpException::class);
        $router->dispatch(new Request('POST', '/api/parcels/1', []));
    }

    public function testPlaceholderDoesNotCrossSlash(): void
    {
        $router = new Router();
        $router->get('/api/parcels/{id}', fn () => Response::empty(204));

        $this->expectException(HttpException::class);
        $router->dispatch(new Request('GET', '/api/parcels/1/2', []));
    }
}
