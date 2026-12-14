<?php

declare(strict_types=1);

namespace Parcely\Controller;

use Parcely\Http\HttpException;
use Parcely\Http\Request;
use Parcely\Http\Response;
use Parcely\Repository\ParcelRepository;

/** GET /api/parcels/{id} */
final readonly class ParcelController
{
    public function __construct(private ParcelRepository $parcels)
    {
    }

    /** @param array<string, string> $params */
    public function __invoke(Request $request, array $params): Response
    {
        $id = $params['id'];
        if (!ctype_digit($id) || strlen($id) > 18) {
            throw new HttpException(400, 'invalid_id');
        }

        $parcel = $this->parcels->find((int) $id) ?? throw new HttpException(404, 'parcel_not_found');

        return Response::json($parcel->toArray());
    }
}
