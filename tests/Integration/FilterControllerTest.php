<?php

declare(strict_types=1);

namespace Parcely\Tests\Integration;

use Parcely\Controller\FilterController;
use Parcely\Domain\ParcelFilter;
use Parcely\Domain\TileCoordinate;
use Parcely\Http\Request;
use Parcely\Repository\FilterRepository;
use Parcely\Repository\TileRepository;
use PHPUnit\Framework\Attributes\DataProvider;

final class FilterControllerTest extends IntegrationTestCase
{
    private const ARABLE = ['druh' => '2', 'min_vymera' => '20000'];
    private const JICIN_MUNICIPALITY = 572659;
    private const JICIN_CADASTRAL_AREA = 659541;

    private function controller(): FilterController
    {
        return new FilterController(new FilterRepository(self::pdo()));
    }

    /**
     * @param array<string, string> $query
     * @return array<string, mixed>
     */
    private function summary(array $query): array
    {
        $response = $this->controller()->summary(new Request('GET', '/api/filter', $query), []);

        return json_decode($response->body, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, string> $query
     * @return list<list<string>> rows without the header
     */
    private function exportRows(array $query): array
    {
        $response = $this->controller()->export(new Request('GET', '/api/filter.csv', $query), []);
        ob_start();
        $response->send();
        $lines = explode("\r\n", rtrim((string) ob_get_clean(), "\r\n"));

        return array_map(static fn (string $line): array => str_getcsv($line, ';', escape: ''), array_slice($lines, 1));
    }

    /**
     * @param array<string, string> $query
     * @return array<string, mixed> decoded GeoJSON
     */
    private function exportGeoJson(array $query): array
    {
        $response = $this->controller()->exportGeoJson(new Request('GET', '/api/filter.geojson', $query), []);
        self::assertSame('application/geo+json', $response->headers['Content-Type']);
        self::assertSame('attachment; filename="parcely.geojson"', $response->headers['Content-Disposition']);
        ob_start();
        $response->send();

        return json_decode((string) ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function filters(): iterable
    {
        yield 'land type and area' => [self::ARABLE, 'druh_pozemku_kod = 2 AND vymera >= 20000'];
        yield 'several land types' => [['druh' => '10,11'], 'druh_pozemku_kod IN (10, 11)'];
        yield 'in ZPF' => [['ochrana' => 'zpf'], '27 IN (SELECT unnest(ochrana_kody))'];
        yield 'outside ZPF, no protection at all included' => [['ochrana' => 'mimo_zpf'], '27 NOT IN (SELECT unnest(ochrana_kody))'];
        yield 'nothing beyond ZPF and forest' => [
            ['ochrana' => 'bez_dalsi'],
            'NOT EXISTS (SELECT 1 FROM unnest(ochrana_kody) k WHERE k NOT IN (26, 27, 36, 37))',
        ];
        yield 'municipality' => [
            ['obec' => (string) self::JICIN_MUNICIPALITY],
            'ku_kod IN (SELECT kod FROM cadastral_areas WHERE obec_kod = 572659)',
        ];
        yield 'cadastral area with a land type' => [
            ['ku' => (string) self::JICIN_CADASTRAL_AREA, 'druh' => '2'],
            'ku_kod = 659541 AND druh_pozemku_kod = 2',
        ];
        yield 'chosen parcels' => [['id' => '1762050604,1762048604'], 'id IN (1762050604, 1762048604)'];
    }

    /** @param array<string, string> $query */
    #[DataProvider('filters')]
    public function testCountsMatchingParcels(array $query, string $where): void
    {
        $expected = self::pdo()->query("SELECT count(*), sum(vymera) FROM parcels WHERE $where")->fetch(\PDO::FETCH_NUM);
        $summary = $this->summary($query);

        self::assertGreaterThan(0, $summary['count']);
        self::assertSame(array_map('intval', $expected), [$summary['count'], $summary['area_m2']]);
    }

    public function testArableLandIsAlwaysInZpf(): void
    {
        self::assertSame(0, $this->summary(self::ARABLE + ['ochrana' => 'mimo_zpf'])['count']);
        self::assertSame([], $this->exportRows(self::ARABLE + ['ochrana' => 'mimo_zpf']));
    }

    public function testAreaNarrowsTheExportAndTheTiles(): void
    {
        $inJicin = ['obec' => (string) self::JICIN_MUNICIPALITY] + self::ARABLE;
        $inHorice = ['obec' => '572926'] + self::ARABLE; // Hořice, 20 km from the tile below
        $rows = $this->exportRows($inJicin);

        self::assertCount($this->summary($inJicin)['count'], $rows);
        self::assertSame(['Jičín'], array_values(array_unique(array_column($rows, 1))));

        $tiles = new TileRepository(self::pdo());
        foreach ([10, 13, 15] as $zoom) {
            $tile = TileCoordinate::fromStrings(...self::tileAt(15.3790, 50.4406, $zoom));
            $render = static fn (array $query): string => $tiles->render(
                $tile,
                ParcelFilter::fromRequest(new Request('GET', '/', $query)),
            );

            self::assertStringContainsString('parcels', $render($inJicin), "zoom $zoom");
            if ($zoom > 10) { // the z10 tile reaches as far as Hořice
                self::assertStringNotContainsString('parcels', $render($inHorice), "zoom $zoom");
            }
        }
    }

    /** Codes of municipalities and cadastral areas are different code lists. */
    public function testCodeOfTheOtherKindMatchesNothing(): void
    {
        self::assertSame(0, $this->summary(['ku' => (string) self::JICIN_MUNICIPALITY])['count']);
        self::assertSame(0, $this->summary(['obec' => (string) self::JICIN_CADASTRAL_AREA])['count']);
    }

    public function testExportHasTheCountedParcelsLargestFirst(): void
    {
        $rows = $this->exportRows(self::ARABLE);
        $areas = array_map('intval', array_column($rows, 7));
        $sorted = $areas;
        rsort($sorted);

        self::assertCount($this->summary(self::ARABLE)['count'], $rows);
        self::assertSame($sorted, $areas);
        self::assertGreaterThanOrEqual(20000, min($areas));
        self::assertSame(['orná půda'], array_values(array_unique(array_column($rows, 9))));
    }

    public function testExportNamesTheProtectionsOfEveryParcel(): void
    {
        $names = self::pdo()->query('SELECT kod, nazev FROM protections ORDER BY kod')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $codes = self::pdo()->query('SELECT id, array_to_json(ochrana_kody) FROM parcels WHERE ku_kod = ' . self::JICIN_CADASTRAL_AREA)
            ->fetchAll(\PDO::FETCH_KEY_PAIR);

        $exported = array_column($this->exportRows(['ku' => (string) self::JICIN_CADASTRAL_AREA]), 11, 0);

        self::assertCount(count($codes), $exported);
        foreach ($exported as $id => $protections) {
            $own = array_intersect_key($names, array_flip(json_decode($codes[$id])));
            self::assertSame(implode(' | ', $own), $protections, "parcel $id");
        }
    }

    public function testGeoJsonHasTheSameParcelsAsTheCsv(): void
    {
        $collection = $this->exportGeoJson(self::ARABLE);
        $csvIds = array_map('intval', array_column($this->exportRows(self::ARABLE), 0));

        self::assertSame('FeatureCollection', $collection['type']);
        self::assertSame($csvIds, array_column($collection['features'], 'id'));
        self::assertSame(
            ['type' => 'FeatureCollection', 'features' => []],
            $this->exportGeoJson(self::ARABLE + ['ochrana' => 'mimo_zpf']),
        );
    }

    public function testGeoJsonFeature(): void
    {
        [$feature] = $this->exportGeoJson(['id' => '1762050604'])['features'];

        self::assertSame('MultiPolygon', $feature['geometry']['type']);
        $ring = $feature['geometry']['coordinates'][0][0];
        self::assertEqualsWithDelta([15.3826, 50.4458], $ring[0], 0.01); // longitude first, in degrees
        self::assertSame($ring[0], end($ring));
        self::assertGreaterThan(0, self::signedArea($ring), 'RFC 7946 wants outer rings counterclockwise');
        self::assertSame(
            ['1729/3', 'Jičín', 'Jičín', 659541, 110131, 'lesní pozemek'],
            array_map(
                static fn (string $name): mixed => $feature['properties'][$name],
                ['cislo', 'obec', 'ku', 'ku_kod', 'vymera_m2', 'druh'],
            ),
        );
        self::assertEqualsWithDelta(110131, $feature['properties']['vymera_z_hranic_m2'], 110);
    }

    public function testCsvHasTheAreaFromTheBoundariesNextToTheOfficialOne(): void
    {
        [$row] = $this->exportRows(['id' => '1762050604']);

        self::assertSame('110131', $row[7]);
        self::assertEqualsWithDelta(110131, (int) $row[8], 110);
    }

    /** Rounded to whole m², such a parcel would have no area at all. */
    public function testExportsKeepTheAreaOfATinyParcel(): void
    {
        self::pdo()->beginTransaction();
        try {
            self::pdo()->exec(
                "INSERT INTO parcels (id, ku_kod, kmenove_cislo, druh_cislovani, vymera, druh_pozemku_kod, area, geom, label_point)
                 SELECT 1, 659541, 99999, 2, 1, 14, ST_Area(g), ST_Multi(g), ST_Centroid(g)
                 FROM ST_MakeEnvelope(1712500, 6523800, 1712501, 6523800.9, 3857) g"
            );
            [$feature] = $this->exportGeoJson(['id' => '1'])['features'];
            [$row] = $this->exportRows(['id' => '1']);
        } finally {
            self::pdo()->rollBack();
        }

        self::assertEqualsWithDelta(0.37, $feature['properties']['vymera_z_hranic_m2'], 0.01);
        self::assertMatchesRegularExpression('~^0,3[678]$~', $row[8]);
    }

    /** @param list<array{float, float}> $ring */
    private static function signedArea(array $ring): float
    {
        $area = 0.0;
        for ($i = 1; $i < count($ring); $i++) {
            $area += $ring[$i - 1][0] * $ring[$i][1] - $ring[$i][0] * $ring[$i - 1][1];
        }

        return $area / 2;
    }

    /** @return iterable<string, array{string, int}> */
    public static function selections(): iterable
    {
        yield 'one parcel' => ['1762050604', 1];
        yield 'neighbours' => ['1762034604,1762040604', 1];
        yield 'far from each other' => ['1762050604,1753289604', 2];
        yield 'touching only by a corner' => ['1753289604,1753295604', 2];
        yield 'touching by a corner with a sharp gap' => ['1762226604,51991376010', 2];
        yield 'invalid geometry' => ['1761768604', 1];
        yield 'invalid geometry and a distant parcel' => ['1761768604,1762088604', 2];
        yield 'the same parcel twice' => ['1762034604,1762034604', 1];
        yield 'unknown parcel' => ['1', 0];
    }

    #[DataProvider('selections')]
    public function testCountsBlocksOfChosenParcels(string $ids, int $blocks): void
    {
        self::assertSame($blocks, $this->summary(['id' => $ids])['blocks']);
    }

    /** @return iterable<string, array{list<string>, int}> polygons in metres of S-JTSK, the system of the cadastre */
    public static function drawnParcels(): iterable
    {
        $field = '0 0,200 37,200 -100,0 -100,0 0';
        yield 'millimetre gap: the border points of one are missing in the other' => [
            [$field, '60 11.1,140 25.9,140 90,60 90,60 11.1'], 1,
        ];
        yield 'corner with a gap of 10 degrees' => [['0 0,100 0,100 -50,0 -50,0 0', '0 0,100 17.6,100 60,0 60,0 0'], 2];
        yield 'chain' => [['0 0,9 0,9 9,0 9,0 0', '9 0,18 0,18 9,9 9,9 0', '18 0,27 0,27 9,18 9,18 0'], 1];
        yield 'road between' => [['0 0,9 0,9 9,0 9,0 0', '12 0,21 0,21 9,12 9,12 0'], 2];
    }

    /** @param list<string> $polygons */
    #[DataProvider('drawnParcels')]
    public function testCountsBlocksOfDrawnParcels(array $polygons, int $blocks): void
    {
        $pdo = self::pdo();
        $pdo->beginTransaction(); // never committed, so the data stays as it was
        try {
            $insert = $pdo->prepare(
                "INSERT INTO parcels (id, ku_kod, kmenove_cislo, druh_cislovani, vymera, druh_pozemku_kod, area, geom, label_point)
                 SELECT ?, 659541, 1, 2, 1, 2, ST_Area(g), ST_Multi(g), ST_PointOnSurface(g)
                 FROM (SELECT ST_Transform(ST_Translate(ST_GeomFromText(?, 5514), -672000, -1018000), 3857) AS g) t"
            );
            foreach ($polygons as $i => $points) {
                $insert->execute([$i + 1, "POLYGON(($points))"]);
            }

            self::assertSame($blocks, $this->summary(['id' => implode(',', range(1, count($polygons)))])['blocks']);
        } finally {
            $pdo->rollBack();
        }
    }

    public function testBlocksAreNotCountedForAWholeFilter(): void
    {
        self::assertNull($this->summary(self::ARABLE)['blocks']);
    }

    /** The map must show exactly as many parcels as the summary promises for that zoom. */
    public function testSummaryAgreesWithTiles(): void
    {
        $drawn = $this->summary(self::ARABLE)['drawnAtZoom'];
        $statement = self::pdo()->query(
            'SELECT zoom, count(*) FROM parcels_generalized JOIN parcels p USING (id)
             WHERE p.druh_pozemku_kod = 2 AND p.vymera >= 20000 GROUP BY zoom'
        );

        self::assertSame([10, 11, 12, 13, 14], array_keys($drawn));
        foreach ($statement->fetchAll(\PDO::FETCH_KEY_PAIR) as $zoom => $count) {
            self::assertSame((int) $count, $drawn[$zoom], "zoom $zoom");
        }
    }

    public function testFilteredTilesHoldOnlyMatchingParcels(): void
    {
        $tiles = new TileRepository(self::pdo());
        $nothing = ParcelFilter::fromRequest(new Request('GET', '/', self::ARABLE + ['ochrana' => 'mimo_zpf']));
        $everything = ParcelFilter::fromRequest(new Request('GET', '/', []));

        foreach ([8, 10, 13, 15] as $zoom) {
            $tile = TileCoordinate::fromStrings(...self::tileAt(15.3517, 50.4372, $zoom));
            $full = $tiles->render($tile);

            self::assertSame(strlen($full), strlen($tiles->render($tile, $everything)), "zoom $zoom");
            if ($zoom >= TileRepository::MIN_PARCEL_ZOOM) {
                self::assertStringContainsString('parcels', $full);
                self::assertStringNotContainsString('parcels', $tiles->render($tile, $nothing), "zoom $zoom");
            }
        }
    }
}
