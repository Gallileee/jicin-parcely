<?php

declare(strict_types=1);

namespace Parcely\Tests\Unit\Http;

use Parcely\Http\GeoJson;
use PHPUnit\Framework\TestCase;

final class GeoJsonTest extends TestCase
{
    /**
     * @param list<array{id: int, geometry: string, properties: array<string, string|int|null>}> $features
     * @return array<string, mixed>
     */
    private static function decoded(array $features): array
    {
        $output = fopen('php://memory', 'w+');
        GeoJson::write($output, $features);
        rewind($output);

        return json_decode((string) stream_get_contents($output), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testNoFeatureIsStillValidGeoJson(): void
    {
        self::assertSame(['type' => 'FeatureCollection', 'features' => []], self::decoded([]));
    }

    public function testFeaturesKeepTheirValues(): void
    {
        $point = ['type' => 'Point', 'coordinates' => [15.35, 50.44]];
        $properties = ['ku' => 'Jičín "A"', 'vymera_m2' => 5, 'vyuziti' => null];
        $feature = static fn (int $id): array => ['id' => $id, 'geometry' => json_encode($point), 'properties' => $properties];

        $features = self::decoded([$feature(1), $feature(97638797010)])['features'];

        self::assertSame([1, 97638797010], array_column($features, 'id'));
        self::assertSame(['type' => 'Feature', 'id' => 1, 'geometry' => $point, 'properties' => $properties], $features[0]);
    }
}
