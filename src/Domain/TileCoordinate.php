<?php

declare(strict_types=1);

namespace Parcely\Domain;

use Parcely\Http\HttpException;

/** A validated XYZ (Web Mercator) tile address. */
final readonly class TileCoordinate
{
    public const MAX_ZOOM = 22;

    /** Size of one pixel of a 256 px tile at zoom 0, in EPSG:3857 units. */
    private const PIXEL_SIZE_Z0 = 156543.03392804097;

    private function __construct(
        public int $z,
        public int $x,
        public int $y,
    ) {
    }

    public static function fromStrings(string $z, string $x, string $y): self
    {
        foreach ([$z, $x, $y] as $part) {
            if (!ctype_digit($part) || strlen($part) > 8) {
                throw new HttpException(400, 'invalid_tile');
            }
        }

        $zoom = (int) $z;
        $max = 2 ** min($zoom, self::MAX_ZOOM);
        if ($zoom > self::MAX_ZOOM || (int) $x >= $max || (int) $y >= $max) {
            throw new HttpException(400, 'invalid_tile');
        }

        return new self($zoom, (int) $x, (int) $y);
    }

    public function pixelSize(): float
    {
        return self::PIXEL_SIZE_Z0 / (2 ** $this->z);
    }
}
