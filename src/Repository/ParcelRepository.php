<?php

declare(strict_types=1);

namespace Parcely\Repository;

use Parcely\Domain\Building;
use Parcely\Domain\Parcel;
use Parcely\Domain\ParcelNumber;

final readonly class ParcelRepository
{
    /**
     * Area in m² that the boundaries of a parcel `p` enclose. Measured in S-JTSK, the system of the cadastre: in Web
     * Mercator, in which the geometry is stored, everything here is about 2.5 times bigger. Not rounded yet, see
     * Parcel::roundMapArea().
     */
    public const MAP_AREA_SQL = 'ST_Area(ST_Transform(p.geom, 5514))';

    public function __construct(private \PDO $pdo)
    {
    }

    public function find(int $id): ?Parcel
    {
        $mapArea = self::MAP_AREA_SQL;
        $statement = $this->pdo->prepare(<<<SQL
            SELECT p.id, p.kmenove_cislo, p.pododdeleni, p.druh_cislovani, p.vymera, $mapArea AS vymera_z_hranic,
                   k.kod AS ku_kod, k.nazev AS ku_nazev, m.kod AS obec_kod, m.nazev AS obec_nazev,
                   lt.kod AS druh_kod, lt.nazev AS druh_nazev, lu.kod AS vyuziti_kod, lu.nazev AS vyuziti_nazev,
                   (SELECT COALESCE(json_agg(json_build_object('kod', pr.kod, 'nazev', pr.nazev) ORDER BY pr.kod), '[]')
                      FROM protections pr WHERE pr.kod = ANY (p.ochrana_kody)) AS protections,
                   ST_AsGeoJSON(ST_Transform(p.geom, 4326), 7) AS geometry,
                   ST_X(ST_Transform(p.label_point, 4326)) AS lon,
                   ST_Y(ST_Transform(p.label_point, 4326)) AS lat
            FROM parcels p
            JOIN cadastral_areas k ON k.kod = p.ku_kod
            JOIN municipalities m ON m.kod = k.obec_kod
            JOIN land_types lt ON lt.kod = p.druh_pozemku_kod
            LEFT JOIN land_uses lu ON lu.kod = p.zpusob_vyuziti_kod
            WHERE p.id = :id
            SQL);
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        return new Parcel(
            id: (int) $row['id'],
            number: new ParcelNumber(
                (int) $row['kmenove_cislo'],
                $row['pododdeleni'] !== null ? (int) $row['pododdeleni'] : null,
                (int) $row['druh_cislovani'] === ParcelNumber::BUILDING_NUMBERING,
            ),
            cadastralArea: ['kod' => (int) $row['ku_kod'], 'nazev' => $row['ku_nazev']],
            municipality: ['kod' => (int) $row['obec_kod'], 'nazev' => $row['obec_nazev']],
            areaM2: (int) $row['vymera'],
            mapAreaM2: Parcel::roundMapArea((float) $row['vymera_z_hranic']),
            landType: ['kod' => (int) $row['druh_kod'], 'nazev' => $row['druh_nazev']],
            landUse: $row['vyuziti_kod'] !== null
                ? ['kod' => (int) $row['vyuziti_kod'], 'nazev' => $row['vyuziti_nazev']]
                : null,
            protections: json_decode($row['protections'], true, flags: JSON_THROW_ON_ERROR),
            buildings: $this->buildingsOn($id),
            geometry: json_decode($row['geometry'], true, flags: JSON_THROW_ON_ERROR),
            center: [round((float) $row['lon'], 6), round((float) $row['lat'], 6)],
        );
    }

    /** @return list<Building> */
    private function buildingsOn(int $parcelId): array
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            SELECT b.typ_kod, array_to_json(b.cisla_domovni) AS cisla, bu.nazev AS vyuziti,
                   b.pocet_podlazi, b.zastavena_plocha
            FROM buildings b
            LEFT JOIN building_uses bu ON bu.kod = b.zpusob_vyuziti_kod
            WHERE b.parcel_id = :id
            ORDER BY b.id
            SQL);
        $statement->execute(['id' => $parcelId]);

        return array_map(
            static fn (array $row): Building => new Building(
                (int) $row['typ_kod'],
                json_decode($row['cisla'], true, flags: JSON_THROW_ON_ERROR),
                $row['vyuziti'],
                $row['pocet_podlazi'] !== null ? (int) $row['pocet_podlazi'] : null,
                $row['zastavena_plocha'] !== null ? (int) $row['zastavena_plocha'] : null,
            ),
            $statement->fetchAll(),
        );
    }
}
