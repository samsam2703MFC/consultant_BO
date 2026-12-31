<?php

namespace App\Controllers\Web\Client\PriceList;

use App\Core\Web\BaseController;
use App\Services\Client\PriceList\FranchiseProductSnapshotService;

class FranchiseProductSnapshotController extends BaseController
{
    public function __construct(private FranchiseProductSnapshotService $snapshotService)
    {
    }

    public function refresh($id)
    {
        $snapshot = $this->snapshotService->refreshForClient((int)$id);
        return $this->json([
            'ok' => ($snapshot['status'] ?? null) === 'success',
            'snapshot' => $snapshot,
        ], ($snapshot['status'] ?? null) === 'success' ? 200 : 502);
    }
}
