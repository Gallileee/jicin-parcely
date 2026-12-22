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

    /** @param list<int>|null $landTypes codes of druh pozemku */
    private function __construct(
        public ?array $landTypes,
        public ?int $minAreaM2,
        public ?string $protection,
    ) {
    }

    /** Reads `druh` (codes separated by commas), `min_vymera` (m²) and `ochrana`. */
    public static function fromRequest(Request $request): self
    {
        $landTypes = $request->query('druh');
        $minArea = $request->query('min_vymera');
        $protection = $request->query('ochrana');

        // The D modifier stops "$" from accepting a trailing newline.
        if (
            ($landTypes !== null && preg_match('~^\d{1,2}(,\d{1,2}){0,9}$~D', $landTypes) !== 1)
            || ($minArea !== null && preg_match('~^\d{1,9}$~D', $minArea) !== 1)
            || ($protection !== null && !in_array($protection, self::PROTECTIONS, true))
        ) {
            throw new HttpException(400, 'invalid_filter');
        }

        return new self(
            $landTypes !== null ? array_map('intval', explode(',', $landTypes)) : null,
            $minArea !== null ? (int) $minArea : null,
            $protection,
        );
    }
}
