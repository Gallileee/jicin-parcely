<?php

declare(strict_types=1);

namespace Parcely\Domain;

/** Everything the detail panel shows about one parcel. */
final readonly class Parcel
{
    public const CADASTRE_URL = 'https://nahlizenidokn.cuzk.cz/ZobrazObjekt.aspx?typ=parcela&id=%d';

    /**
     * @param array{kod: int, nazev: string}       $cadastralArea
     * @param array{kod: int, nazev: string}       $municipality
     * @param int                                  $areaM2    official area, as registered
     * @param int|float                            $mapAreaM2 area the boundaries enclose; often differs from the official one
     * @param array{kod: int, nazev: string}       $landType
     * @param array{kod: int, nazev: string}|null  $landUse
     * @param list<array{kod: int, nazev: string}> $protections
     * @param list<Building>                        $buildings
     * @param array<string, mixed>                  $geometry GeoJSON in WGS84
     * @param array{float, float}                   $center   [lon, lat]
     */
    public function __construct(
        public int $id,
        public ParcelNumber $number,
        public array $cadastralArea,
        public array $municipality,
        public int $areaM2,
        public int|float $mapAreaM2,
        public array $landType,
        public ?array $landUse,
        public array $protections,
        public array $buildings,
        public array $geometry,
        public array $center,
    ) {
    }

    /** Whole m², but a parcel that would round to zero keeps two decimals: it is tiny, not without area. */
    public static function roundMapArea(float $squareMetres): int|float
    {
        return $squareMetres < 0.5 ? round($squareMetres, 2) : (int) round($squareMetres);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'number' => (string) $this->number,
            'cadastralArea' => $this->cadastralArea,
            'municipality' => $this->municipality,
            'area_m2' => $this->areaM2,
            'map_area_m2' => $this->mapAreaM2,
            'landType' => $this->landType,
            'landUse' => $this->landUse,
            'protections' => $this->protections,
            'buildings' => array_map(static fn (Building $b): array => $b->toArray(), $this->buildings),
            'cadastreUrl' => sprintf(self::CADASTRE_URL, $this->id),
            'geometry' => $this->geometry,
            'center' => $this->center,
        ];
    }
}
