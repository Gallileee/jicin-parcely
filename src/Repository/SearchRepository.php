<?php

declare(strict_types=1);

namespace Parcely\Repository;

use Parcely\Domain\ParcelNumber;

final readonly class SearchRepository
{
    public const LIMIT = 20;

    public function __construct(private \PDO $pdo)
    {
    }

    /**
     * Finds parcels by cadastral area (code, or name without regard to case and accents) and number.
     * A number without a subdivision also matches its subdivisions ("1854" finds 1854/1, 1854/2, …);
     * without the "st." prefix both building and land parcels match, land parcels first.
     *
     * @return list<array{id: int, number: string, cadastralArea: array{kod: int, nazev: string}}>
     */
    public function findParcels(string $cadastralArea, ParcelNumber $number): array
    {
        $conditions = ['p.kmenove_cislo = :kmen'];
        $params = ['kmen' => $number->kmen, 'limit' => self::LIMIT];

        if (ctype_digit($cadastralArea)) {
            $conditions[] = 'k.kod = :ku';
            $params['ku'] = (int) $cadastralArea;
        } else {
            $conditions[] = 'k.nazev_search = lower(unaccent(:ku))';
            $params['ku'] = trim($cadastralArea);
        }
        if ($number->pododdeleni !== null) {
            $conditions[] = 'p.pododdeleni = :pododdeleni';
            $params['pododdeleni'] = $number->pododdeleni;
        }
        if ($number->stavebni) {
            $conditions[] = 'p.druh_cislovani = ' . ParcelNumber::BUILDING_NUMBERING;
        }

        $statement = $this->pdo->prepare(sprintf(
            'SELECT p.id, p.kmenove_cislo, p.pododdeleni, p.druh_cislovani, k.kod AS ku_kod, k.nazev AS ku_nazev
             FROM parcels p JOIN cadastral_areas k ON k.kod = p.ku_kod
             WHERE %s
             ORDER BY p.druh_cislovani DESC, p.pododdeleni NULLS FIRST, k.nazev
             LIMIT :limit',
            implode(' AND ', $conditions),
        ));
        $statement->execute($params);

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'number' => (string) new ParcelNumber(
                (int) $row['kmenove_cislo'],
                $row['pododdeleni'] !== null ? (int) $row['pododdeleni'] : null,
                (int) $row['druh_cislovani'] === ParcelNumber::BUILDING_NUMBERING,
            ),
            'cadastralArea' => ['kod' => (int) $row['ku_kod'], 'nazev' => $row['ku_nazev']],
        ], $statement->fetchAll());
    }

    /** @return list<array{kod: int, nazev: string, obec: string}> sorted by Czech alphabet */
    public function cadastralAreas(): array
    {
        $rows = $this->pdo->query(
            'SELECT k.kod, k.nazev, m.nazev AS obec
             FROM cadastral_areas k JOIN municipalities m ON m.kod = k.obec_kod
             ORDER BY k.nazev COLLATE "cs-CZ-x-icu", k.kod'
        )->fetchAll();

        return array_map(
            static fn (array $row): array => ['kod' => (int) $row['kod'], 'nazev' => $row['nazev'], 'obec' => $row['obec']],
            $rows,
        );
    }
}
