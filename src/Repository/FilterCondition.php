<?php

declare(strict_types=1);

namespace Parcely\Repository;

use Parcely\Domain\ParcelFilter;

/**
 * SQL condition for a ParcelFilter over `parcels p`. Tiles, the summary and the export all use this one,
 * so the map, the count and the exported files cannot disagree.
 */
final readonly class FilterCondition
{
    /** Codes from SC_ZP_OCHRANY_NEM; one parcel can have several. */
    private const PROTECTION_SQL = [
        'zpf' => '27 = ANY (p.ochrana_kody)',
        'mimo_zpf' => 'NOT 27 = ANY (p.ochrana_kody)',
        // 26 = forest land, 27 = ZPF, 36 and 37 = the same two, temporarily withdrawn
        'bez_dalsi' => "p.ochrana_kody <@ '{26,27,36,37}'::smallint[]",
    ];

    public string $sql;

    /** @var array<string, string|int> values for the named parameters in $sql */
    public array $params;

    public function __construct(ParcelFilter $filter)
    {
        $conditions = ['TRUE'];
        $params = [];

        if ($filter->landTypes !== null) {
            $conditions[] = 'p.druh_pozemku_kod = ANY (:druh::smallint[])';
            $params['druh'] = '{' . implode(',', $filter->landTypes) . '}';
        }
        if ($filter->minAreaM2 !== null) {
            $conditions[] = 'p.vymera >= :min_vymera';
            $params['min_vymera'] = $filter->minAreaM2;
        }
        if ($filter->protection !== null) {
            $conditions[] = self::PROTECTION_SQL[$filter->protection];
        }
        if ($filter->municipality !== null) {
            $conditions[] = 'p.ku_kod IN (SELECT kod FROM cadastral_areas WHERE obec_kod = :obec)';
            $params['obec'] = $filter->municipality;
        }
        if ($filter->cadastralArea !== null) {
            $conditions[] = 'p.ku_kod = :ku';
            $params['ku'] = $filter->cadastralArea;
        }
        if ($filter->ids !== null) {
            $conditions[] = 'p.id = ANY (:id::bigint[])';
            $params['id'] = '{' . implode(',', $filter->ids) . '}';
        }

        $this->sql = implode(' AND ', $conditions);
        $this->params = $params;
    }
}
