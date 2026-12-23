<?php

declare(strict_types=1);

namespace Parcely\Controller;

use Parcely\Domain\ParcelFilter;
use Parcely\Domain\TileCoordinate;
use Parcely\Http\Request;
use Parcely\Http\Response;
use Parcely\Infrastructure\TileCache;
use Parcely\Repository\TileRepository;

final readonly class TileController
{
    private const CONTENT_TYPE = 'application/vnd.mapbox-vector-tile';
    private const CACHE_CONTROL = 'public, max-age=86400';

    public function __construct(
        private TileRepository $tiles,
        private TileCache $cache,
    ) {
    }

    /**
     * GET /tiles/{z}/{x}/{y}.pbf – only reached on a cache miss; Apache serves cached tiles itself.
     *
     * @param array<string, string> $params
     */
    public function __invoke(Request $request, array $params): Response
    {
        $tile = TileCoordinate::fromStrings($params['z'], $params['x'], $params['y']);
        $pbf = $this->tiles->render($tile);

        if ($pbf === '') {
            return Response::empty(204)->withHeader('Cache-Control', self::CACHE_CONTROL);
        }

        // Deeper zooms only re-cut the full-detail data, so caching them would just fill the disk.
        if ($tile->z > TileRepository::FULL_DETAIL_ZOOM) {
            return Response::binary($pbf, self::CONTENT_TYPE, 200, ['Cache-Control' => self::CACHE_CONTROL]);
        }

        try {
            $this->cache->store($tile, $pbf);
        } catch (\RuntimeException $e) {
            // A cache that cannot be written only costs speed, never the response.
            error_log('Tile cache write failed: ' . $e->getMessage());
        }

        return Response::binary($pbf, self::CONTENT_TYPE, 200, ['Cache-Control' => self::CACHE_CONTROL]);
    }

    /**
     * GET /tiles/filtered/{z}/{x}/{y}.pbf?druh=…&min_vymera=…&ochrana=…&obec=…&ku=… – only the matching parcels.
     * Never stored on disk: there is no end to filter combinations. The browser still caches them.
     *
     * @param array<string, string> $params
     */
    public function filtered(Request $request, array $params): Response
    {
        $tile = TileCoordinate::fromStrings($params['z'], $params['x'], $params['y']);
        $pbf = $this->tiles->render($tile, ParcelFilter::fromRequest($request));
        $headers = ['Cache-Control' => self::CACHE_CONTROL];

        return Response::binary($pbf, self::CONTENT_TYPE, $pbf === '' ? 204 : 200, $headers);
    }
}
