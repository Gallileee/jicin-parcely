<?php

declare(strict_types=1);

namespace Parcely\Tests\Integration;

use Parcely\Controller\ParcelController;
use Parcely\Http\HttpException;
use Parcely\Http\Request;
use Parcely\Http\Response;
use Parcely\Repository\ParcelRepository;

final class ParcelControllerTest extends IntegrationTestCase
{
    private function get(string $id): Response
    {
        $controller = new ParcelController(new ParcelRepository(self::pdo()));

        return $controller(new Request('GET', "/api/parcels/$id", []), ['id' => $id]);
    }

    /** @return array<string, mixed> */
    private function getJson(string $id): array
    {
        $response = $this->get($id);
        self::assertSame(200, $response->status);

        return json_decode($response->body, true, flags: JSON_THROW_ON_ERROR);
    }

    public function testReturnsParcelDetail(): void
    {
        $id = (string) self::pdo()->query(
            'SELECT id FROM parcels WHERE ku_kod = 659541 AND zpusob_vyuziti_kod IS NOT NULL ORDER BY id LIMIT 1'
        )->fetchColumn();

        $parcel = $this->getJson($id);

        self::assertSame((int) $id, $parcel['id']);
        self::assertMatchesRegularExpression('~^(st\. )?\d+(/\d+)?$~', $parcel['number']);
        self::assertSame(['kod' => 659541, 'nazev' => 'Jičín'], $parcel['cadastralArea']);
        self::assertSame(['kod' => 572659, 'nazev' => 'Jičín'], $parcel['municipality']);
        self::assertIsInt($parcel['area_m2']);
        self::assertIsString($parcel['landType']['nazev']);
        self::assertIsString($parcel['landUse']['nazev']);
        self::assertIsArray($parcel['protections']);
        self::assertIsArray($parcel['buildings']);
        self::assertStringEndsWith('id=' . $id, $parcel['cadastreUrl']);
        self::assertSame('MultiPolygon', $parcel['geometry']['type']);
        self::assertEqualsWithDelta(15.35, $parcel['center'][0], 0.2);
        self::assertEqualsWithDelta(50.43, $parcel['center'][1], 0.2);
    }

    /** Web Mercator, in which the geometry is stored, would give about 2.5 times more. */
    public function testMapAreaIsMeasuredOnTheGround(): void
    {
        $parcel = $this->getJson('1762050604');

        self::assertSame(110131, $parcel['area_m2']);
        self::assertEqualsWithDelta(110131, $parcel['map_area_m2'], 110);
    }

    public function testBuildingParcelListsItsBuilding(): void
    {
        $id = (string) self::pdo()->query(
            "SELECT b.parcel_id FROM buildings b JOIN parcels p ON p.id = b.parcel_id
             WHERE p.ku_kod = 659541 AND b.typ_kod = 1 LIMIT 1"
        )->fetchColumn();

        $parcel = $this->getJson($id);

        self::assertStringStartsWith('st. ', $parcel['number']);
        self::assertNotEmpty($parcel['buildings']);
        self::assertStringStartsWith('č. p. ', $parcel['buildings'][0]['label']);
    }

    public function testParcelWithHoleKeepsInnerRing(): void
    {
        $parcel = $this->getJson((string) self::parcelWithHole()['id']);

        self::assertGreaterThanOrEqual(2, count($parcel['geometry']['coordinates'][0]));
    }

    public function testUnknownParcelIs404(): void
    {
        $this->expectExceptionObject(new HttpException(404, 'parcel_not_found'));
        $this->get('999999999999');
    }

    public function testNonNumericIdIs400(): void
    {
        $this->expectExceptionObject(new HttpException(400, 'invalid_id'));
        $this->get('abc');
    }
}
