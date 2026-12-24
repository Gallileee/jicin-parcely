<?php

declare(strict_types=1);

namespace Parcely\Domain;

use Parcely\Http\HttpException;
use Parcely\Http\Request;

/** Validated filter of parcels; a null property means "do not filter by this". */
final readonly class ParcelFilter
{
    /** In the agricultural land fund (ZPF) / not in it / nothing beyond the usual ZPF and forest protection. */
    public const PROTECTIONS = ['zpf', 'mimo_zpf', 'bez_dalsi'];

    /**
     * @param list<int>|null $landTypes codes of druh pozemku
     * @param list<int>|null $ids       parcels chosen one by one, at most 100
     */
    private function __construct(
        public ?array $landTypes,
        public ?int $minAreaM2,
        public ?string $protection,
        public ?int $municipality,
        public ?int $cadastralArea,
        public ?array $ids,
    ) {
    }

    /** Reads `druh` and `id` (numbers separated by commas), `min_vymera` (m²), `ochrana`, `obec` and `ku` (RÚIAN codes). */
    public static function fromRequest(Request $request): self
    {
        $landTypes = $request->query('druh');
        $minArea = $request->query('min_vymera');
        $protection = $request->query('ochrana');
        $municipality = $request->query('obec');
        $cadastralArea = $request->query('ku');
        $ids = $request->query('id');

        // The D modifier stops "$" from accepting a trailing newline.
        if (
            ($landTypes !== null && preg_match('~^\d{1,2}(,\d{1,2}){0,9}$~D', $landTypes) !== 1)
            || ($minArea !== null && preg_match('~^\d{1,9}$~D', $minArea) !== 1)
            || ($protection !== null && !in_array($protection, self::PROTECTIONS, true))
            || ($municipality !== null && preg_match('~^\d{6}$~D', $municipality) !== 1)
            || ($cadastralArea !== null && preg_match('~^\d{6}$~D', $cadastralArea) !== 1)
            || ($ids !== null && preg_match('~^\d{1,18}(,\d{1,18}){0,99}$~D', $ids) !== 1)
        ) {
            throw new HttpException(400, 'invalid_filter');
        }

        return new self(
            $landTypes !== null ? array_map('intval', explode(',', $landTypes)) : null,
            $minArea !== null ? (int) $minArea : null,
            $protection,
            $municipality !== null ? (int) $municipality : null,
            $cadastralArea !== null ? (int) $cadastralArea : null,
            $ids !== null ? array_map('intval', explode(',', $ids)) : null,
        );
    }
}
