<?php

declare(strict_types=1);

namespace Parcely\Controller;

use Parcely\Domain\ParcelNumber;
use Parcely\Http\HttpException;
use Parcely\Http\Request;
use Parcely\Http\Response;
use Parcely\Repository\SearchRepository;

final readonly class SearchController
{
    public function __construct(private SearchRepository $search)
    {
    }

    /**
     * GET /api/search?ku=<code or name>&cislo=<parcel number>
     *
     * @param array<string, string> $params
     */
    public function search(Request $request, array $params): Response
    {
        $cadastralArea = trim($request->query('ku') ?? '');
        $number = ParcelNumber::parse($request->query('cislo') ?? '');

        $tooLongCode = ctype_digit($cadastralArea) && strlen($cadastralArea) > 9; // KÚ codes have 6 digits
        if ($cadastralArea === '' || mb_strlen($cadastralArea) > 100 || $tooLongCode || $number === null) {
            throw new HttpException(400, 'invalid_query');
        }

        return Response::json($this->search->findParcels($cadastralArea, $number));
    }

    /**
     * GET /api/areas – municipalities and cadastral areas with their bounds
     *
     * @param array<string, string> $params
     */
    public function areas(Request $request, array $params): Response
    {
        return Response::json($this->search->areas())
            ->withHeader('Cache-Control', 'public, max-age=3600');
    }
}
