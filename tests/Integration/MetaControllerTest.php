<?php

declare(strict_types=1);

namespace Parcely\Tests\Integration;

use Parcely\Controller\MetaController;
use Parcely\Http\Request;

final class MetaControllerTest extends IntegrationTestCase
{
    public function testReturnsImportVersionAndDataDate(): void
    {
        $response = (new MetaController(self::pdo()))(new Request('GET', '/api/meta', []), []);
        $meta = json_decode($response->body, true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(200, $response->status);
        self::assertMatchesRegularExpression('~^\d{4}-\d{2}-\d{2}$~', $meta['dataDate']);
        self::assertMatchesRegularExpression('~^\d+$~', $meta['tileVersion']);
        self::assertSame('no-cache', $response->headers['Cache-Control']);
    }
}
