<?php

declare(strict_types=1);

namespace Parcely\Domain;

/**
 * Parcel number as the cadastre writes it: "kmenové číslo/poddělení", stavební parcely prefixed "st.".
 */
final readonly class ParcelNumber implements \Stringable
{
    /** RÚIAN DruhCislovaniKod: 1 = stavební parcela, 2 = pozemková parcela. */
    public const BUILDING_NUMBERING = 1;

    private const MAX_NUMBER = 99999;

    public function __construct(
        public int $kmen,
        public ?int $pododdeleni,
        public bool $stavebni,
    ) {
    }

    public static function parse(string $input): ?self
    {
        if (preg_match('~^\s*(st\.?\s*)?(\d{1,5})(?:\s*/\s*(\d{1,5}))?\s*$~i', $input, $m) !== 1) {
            return null;
        }

        $kmen = (int) $m[2];
        $pododdeleni = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : null;
        if ($kmen > self::MAX_NUMBER || $kmen === 0) {
            return null;
        }

        return new self($kmen, $pododdeleni, $m[1] !== '');
    }

    public function __toString(): string
    {
        return ($this->stavebni ? 'st. ' : '')
            . $this->kmen
            . ($this->pododdeleni !== null ? '/' . $this->pododdeleni : '');
    }
}
