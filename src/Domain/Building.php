<?php

declare(strict_types=1);

namespace Parcely\Domain;

/** A building (stavební objekt) standing on a parcel. */
final readonly class Building
{
    /** RÚIAN TypStavebnihoObjektuKod */
    private const WITH_HOUSE_NUMBER = 1;
    private const WITH_REGISTRATION_NUMBER = 2;

    /** @param list<int> $numbers */
    public function __construct(
        public int $type,
        public array $numbers,
        public ?string $use,
        public ?int $floors,
        public ?int $builtUpArea,
    ) {
    }

    public function label(): string
    {
        $numbers = implode(', ', $this->numbers);

        return match (true) {
            $this->type === self::WITH_HOUSE_NUMBER && $numbers !== '' => 'č. p. ' . $numbers,
            $this->type === self::WITH_REGISTRATION_NUMBER && $numbers !== '' => 'č. e. ' . $numbers,
            default => 'bez čísla popisného',
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'label' => $this->label(),
            'use' => $this->use,
            'floors' => $this->floors,
            'builtUpArea_m2' => $this->builtUpArea,
        ];
    }
}
