<?php

declare(strict_types=1);

namespace Parcely\Controller;

use Parcely\Http\Request;
use Parcely\Http\Response;

/**
 * GET /api/meta – date of the imported cadastre data and a tile version. The frontend puts the version
 * into tile URLs, so browsers never show tiles cached from a previous import.
 */
final readonly class MetaController
{
    public function __construct(private \PDO $pdo)
    {
    }

    /** @param array<string, string> $params */
    public function __invoke(Request $request, array $params): Response
    {
        $row = $this->pdo->query(
            "SELECT to_char(to_date(vfr_date, 'YYYYMMDD'), 'YYYY-MM-DD') AS data_date,
                    extract(epoch FROM imported_at)::bigint AS version
             FROM import_meta ORDER BY imported_at DESC LIMIT 1"
        )->fetch();

        return Response::json([
            'dataDate' => $row['data_date'] ?? null,
            'tileVersion' => (string) ($row['version'] ?? 0),
        ])->withHeader('Cache-Control', 'no-cache');
    }
}
