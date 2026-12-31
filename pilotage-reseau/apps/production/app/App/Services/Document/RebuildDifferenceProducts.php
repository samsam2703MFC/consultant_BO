<?php
declare(strict_types=1);
namespace App\Services\Document;

use PDO;
use App\Repositories\Shipping\Difference\OrderShippingDifferenceProductRepository;

/** Preserve the application's calculation, but never convert a failed SELECT to []. */
final class RebuildDifferenceProducts extends OrderShippingDifferenceProductRepository
{
    public array $calculated = [];

    public function query($sql, $data = [])
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($data);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function insertSettlementProducts(int $differenceId, array $rows): bool
    {
        $this->calculated = $rows;
        return true;
    }
}
