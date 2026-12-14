<?php

declare(strict_types=1);

namespace Parcely\Controller;

use Parcely\Domain\TileCoordinate;
use Parcely\Http\Request;
use Parcely\Http\Response;
use Parcely\Infrastructure\TileCache;
use Parcely\Repository\TileRepository;

/** GET /tiles/{z}/{x}/{y}.pbf – only reached on a cache miss; Apache serves cached tiles itself. */
final readonly class TileController
{
    public function __construct(
        private TileRepository $tiles,
        private TileCache $cache,
    ) {
    }

    /** @param array<string, string> $params */
    public function __invoke(Request $request, array $params): Response
    {
        $tile = TileCoordinate::fromStrings($params['z'], $params['x'], $params['y']);
        $pbf = $this->tiles->render($tile);

        if ($pbf === '') {
            return Response::empty(204);
        }

        try {
            $this->cache->store($tile, $pbf);
        } catch (\RuntimeException $e) {
            // A cache that cannot be written only costs speed, never the response.
            error_log('Tile cache write failed: ' . $e->getMessage());
        }

        return Response::binary($pbf, 'application/vnd.mapbox-vector-tile', 200, [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
