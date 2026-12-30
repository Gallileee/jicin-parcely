<?php

declare(strict_types=1);

namespace Parcely\Tests\Integration;

use Parcely\Controller\SearchController;
use Parcely\Domain\ParcelNumber;
use Parcely\Http\HttpException;
use Parcely\Http\Request;
use Parcely\Repository\SearchRepository;

final class SearchControllerTest extends IntegrationTestCase
{
    /** @return list<array<string, mixed>> the found parcels, after checking that none is missing without notice */
    private function search(array $query): array
    {
        $controller = new SearchController(new SearchRepository(self::pdo()));
        $response = $controller->search(new Request('GET', '/api/search', $query), []);
        self::assertSame(200, $response->status);

        $found = json_decode($response->body, true, flags: JSON_THROW_ON_ERROR);
        self::assertCount($found['total'], $found['parcels']);

        return $found['parcels'];
    }

    public function testFindsParcelIgnoringAccentsAndCase(): void
    {
        $plain = $this->search(['ku' => 'jicin', 'cislo' => '2371']);
        $accented = $this->search(['ku' => 'Jičín', 'cislo' => '2371']);

        self::assertNotEmpty($plain);
        self::assertSame($plain, $accented);
        self::assertSame(659541, $plain[0]['cadastralArea']['kod']);
        self::assertSame('2371', $plain[0]['number']);
    }

    public function testBuildingPrefixFindsOnlyBuildingParcels(): void
    {
        $results = $this->search(['ku' => '659541', 'cislo' => 'st. 1']);

        self::assertNotEmpty($results);
        foreach ($results as $result) {
            self::assertStringStartsWith('st. 1', $result['number']);
        }
    }

    public function testSubdivisionNarrowsResults(): void
    {
        $all = $this->search(['ku' => '659541', 'cislo' => '1854']);
        $one = $this->search(['ku' => '659541', 'cislo' => '1854/42']);

        self::assertGreaterThan(1, count($all));
        self::assertCount(1, $one);
        self::assertSame('1854/42', $one[0]['number']);
    }

    /** The number with the most subdivisions: 34 parcels in the test data, 245 in the whole district. */
    public function testListsEverySubdivisionWithWhatTellsThemApart(): void
    {
        [$ku, $number, $count] = self::pdo()->query(
            'SELECT ku_kod, kmenove_cislo, count(*) FROM parcels GROUP BY 1, 2 ORDER BY 3 DESC, 1, 2 LIMIT 1'
        )->fetch(\PDO::FETCH_NUM);

        $found = $this->search(['ku' => (string) $ku, 'cislo' => (string) $number]);

        self::assertGreaterThan(20, $count);
        self::assertCount((int) $count, $found);
        $official = self::pdo()->query(
            "SELECT p.vymera, lt.nazev FROM parcels p JOIN land_types lt ON lt.kod = p.druh_pozemku_kod WHERE p.id = {$found[0]['id']}"
        )->fetch(\PDO::FETCH_NUM);
        self::assertSame([(int) $official[0], $official[1]], [$found[0]['area_m2'], $found[0]['landType']]);
    }

    public function testSaysHowManyParcelsTheLimitCut(): void
    {
        $found = (new SearchRepository(self::pdo()))->findParcels('659541', ParcelNumber::parse('1854'), limit: 3);

        self::assertCount(3, $found['parcels']);
        self::assertGreaterThanOrEqual(34, $found['total']);
    }

    public function testNothingFoundIsEmptyList(): void
    {
        self::assertSame([], $this->search(['ku' => 'jicin', 'cislo' => '99999']));
        self::assertSame([], $this->search(['ku' => '123456', 'cislo' => '1']));
    }

    public function testMissingOrUnreadableNumberIs400(): void
    {
        $controller = new SearchController(new SearchRepository(self::pdo()));

        foreach ([['ku' => 'jicin'], ['ku' => 'jicin', 'cislo' => 'abc'], ['cislo' => '1'], ['ku' => '99999999999', 'cislo' => '1']] as $query) {
            try {
                $controller->search(new Request('GET', '/api/search', $query), []);
                self::fail('Expected HttpException for ' . json_encode($query));
            } catch (HttpException $e) {
                self::assertSame([400, 'invalid_query'], [$e->status, $e->errorCode]);
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function areas(string $kind): array
    {
        $controller = new SearchController(new SearchRepository(self::pdo()));
        $areas = json_decode($controller->areas(new Request('GET', '/', []), [])->body, true);

        return array_values(array_filter($areas, static fn (array $area): bool => $area['typ'] === $kind));
    }

    public function testListsMunicipalitiesWithTheirBounds(): void
    {
        $areas = $this->areas('obec');
        $jicin = array_column($areas, null, 'nazev')['Jičín'];
        [$west, $south, $east, $north] = $jicin['bounds'];

        self::assertCount(111, $areas);
        self::assertSame(572659, $jicin['kod']);
        self::assertTrue($west < 15.35 && 15.35 < $east && $south < 50.437 && 50.437 < $north);
        self::assertLessThan(0.3, $east - $west);
    }

    public function testListsCadastralAreasAlphabetically(): void
    {
        $areas = $this->areas('ku');

        self::assertCount(240, $areas);
        self::assertSame(['typ', 'kod', 'nazev', 'obec', 'bounds'], array_keys($areas[0]));
        // Czech alphabet: C < Č < H < Ch
        $position = array_flip(array_column($areas, 'nazev'));
        self::assertLessThan($position['Čejkovice u Jičína'], $position['Cidlina']);
        self::assertLessThan($position['Holín'], $position['Čejkovice u Jičína']);
        self::assertLessThan($position['Chyjice'], $position['Holín']);
    }
}
