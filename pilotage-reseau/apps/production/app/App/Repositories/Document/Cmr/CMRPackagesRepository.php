<?php

namespace App\Repositories\Document\Cmr;
use App\Core\Helpers\BaseRepository;
use App\Repositories\Document\ProductCnCode;

/**
 * ShipmentLogModel class
 */
class CMRPackagesRepository extends BaseRepository
{


    protected string $table = 'document_cmr_packages';

    protected $allowedColumns = [

    ];

    public function getByIdCMR($id)
    {
        $sql = "SELECT * FROM {$this->table} WHERE id_document_cmr = :id_document_cmr";
        return $this->query($sql, ['id_document_cmr' => $id]);
    }

    public function insertSelectBasedOnWz($data)
    {
        $sql = "INSERT INTO `document_cmr_packages`(
                                    `id_document_cmr`,
                                    `name`, 
                                    `quantity`, 
                                    `packing_method`,
                                    `product_type`, 
                                    `stats_num`, 
                                    `gross_weight`, 
                                    `volume_m3`) 
                    SELECT
                            :id_document_cmr,
                            'Cartons',
                            SUM(dwp.quantity),
                            'Carton',
                            'Bakery Products',
                            COALESCE(GROUP_CONCAT(DISTINCT NULLIF(TRIM(dwp.code), '') ORDER BY dwp.code SEPARATOR ', '), '" . ProductCnCode::FALLBACK . "'),
                            SUM(dwp.weight_total),         
                            0         
                    FROM document_wz_product dwp
                    WHERE dwp.id_document_wz = :id_document_wz";
        return $this->customInsert($sql, $data);
    }

    /**
     * Nowy CMR po zapisaniu ewidencji opakowań wysyłki : liczba palet, a gdy masa wszystkich opakowań jest znana, prawdziwa masa
     * brutto (netto + opakowania, bez palet). Bez kompletu danych gross_weight zostaje masą netto (net_weight = NULL).
     */
    public function completeWeights(int $cmrId, int $shipmentId, int $customerId, string $shippingDate): void
    {
        $evidence = $this->query("SELECT COUNT(*) AS items, SUM(i.calculation_status = 'COMPLETE') AS complete, SUM(i.total_weight_g) AS grams
                FROM shipment_packaging_record r
                JOIN shipment_packaging_item i ON i.id_shipment_packaging_record = r.id
                WHERE r.id_shipment_log = :shipment", ['shipment' => $shipmentId])[0] ?? [];
        $pallets = $this->query('SELECT COUNT(*) AS n FROM palets_delivery WHERE id_customer = :customer AND DATE(delivery_date) = :day AND status > 1',
            ['customer' => $customerId, 'day' => $shippingDate])[0]['n'] ?? 0;
        $known = (int) ($evidence['items'] ?? 0) > 0 && (int) $evidence['items'] === (int) $evidence['complete'];
        foreach ($this->getByIdCMR($cmrId) ?: [] as $package) {
            $net = round((float) $package['gross_weight'], 2);
            $gross = $known && $net > 0 ? $net + (float) $evidence['grams'] / 1000 : null;
            // query() : błąd zapisu trafia do dziennika i nie zatrzymuje wysyłki ; CMR drukuje wtedy masę netto pod jej nazwą.
            $this->query('UPDATE document_cmr_packages SET net_weight = :net, gross_weight = :gross, pallet_count = :pallets
                    WHERE id_document_cmr = :cmr AND net_weight IS NULL',
                ['net' => $gross !== null ? $net : null, 'gross' => $gross !== null ? number_format($gross, 2, '.', '') : $package['gross_weight'],
                    'pallets' => (int) $pallets ?: null, 'cmr' => $cmrId]);
        }
    }
}
