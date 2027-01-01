<?php

declare(strict_types=1);

namespace Parcely\Http;

/** GeoJSON FeatureCollection (RFC 7946) written one feature at a time, never put together in memory as a whole. */
final class GeoJson
{
    /**
     * The geometry is JSON text straight from PostGIS; decoding it just to encode it again would be wasted work.
     *
     * @param resource                                                                                      $output
     * @param iterable<array{id: int, geometry: string, properties: array<string, string|int|float|null>}> $features
     */
    public static function write($output, iterable $features): void
    {
        fwrite($output, '{"type":"FeatureCollection","features":[');
        $separator = "\n";
        foreach ($features as $feature) {
            $properties = json_encode(
                $feature['properties'],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            );
            fwrite($output, $separator . sprintf(
                '{"type":"Feature","id":%d,"geometry":%s,"properties":%s}',
                $feature['id'],
                $feature['geometry'],
                $properties,
            ));
            $separator = ",\n";
        }
        fwrite($output, "\n]}\n");
    }
}
