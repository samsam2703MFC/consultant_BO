<?php
namespace App\Repositories\Document\Wz;

use App\Core\Helpers\BaseRepository;
use App\Repositories\Document\ProductCnCode;
use App\Repositories\Shipping\PaletDeliveryRepository;

/**
 * ShipmentLogModel class
 */
class WZProductRepository extends BaseRepository
{

    protected string $table = 'document_wz_product';

    protected $allowedColumns = [
        'id_document_wz',
        'id_product',
        'name',
        'code',
        'quantity',
        'weight_unit',
        'weight_total',
        'ppc'
    ];

    
    public function getByIdWz($id)
    {
        $sql = "SELECT * FROM {$this->table} WHERE id_document_wz = :id_document_wz";
        return $this->query($sql, ['id_document_wz' => $id]);
    }

    /** $palletIds : palety wysyłki (PaletDeliveryRepository::lockReady). */
    public function insertSelectForStandardShipping($data, array $palletIds)
    {
        $sql = "INSERT INTO `document_wz_product`(
                                  `id_document_wz`, 
                                  `id_product`, 
                                  `name`, 
                                  `code`, 
                                  `quantity`, 
                                  `weight_unit`, 
                                  `weight_total`, 
                                  `ppc`) 
                    SELECT 
                           :id_wz, 
                           cs.id_product, 
                           fp.name, 
                           " . ProductCnCode::sql('cs.id_product') . ", 
                           COUNT(cs.id_product), 
                           ROUND(fp.weight/1000, 3), 
                           ROUND(COUNT(cs.id_product) * fp.weight * fp.ppc / 1000, 2), 
                           fp.ppc
                    FROM carton_stock cs
                        INNER JOIN final_product fp
                            ON cs.id_product = fp.id
                        INNER JOIN carton_pallet_connection cpc
                            ON cs.id_carton = cpc.id_carton
                        INNER JOIN palets_delivery pd
                            ON cpc.id_palet = pd.id_palet
                            WHERE pd.id_palet IN (" . PaletDeliveryRepository::idList($palletIds) . ") AND " . PaletDeliveryRepository::LAST_PALLET . "
                            GROUP BY cs.id_product
                            ORDER BY fp.name";
        return $this->customInsert($sql, $data);
    }

    /** $rowIds : kartony zwrotu czekające na wysyłkę (CartonStockComplaintRepository::lockReady). */
    public function insertSelectForComplaintShipping($data, array $rowIds)
    {
        $sql = "INSERT INTO `document_wz_product`(
                                  `id_document_wz`, 
                                  `id_product`, 
                                  `name`, 
                                  `code`, 
                                  `quantity`, 
                                  `weight_unit`, 
                                  `weight_total`, 
                                  `ppc`) 
                    SELECT 
                           :id_wz, 
                           cs.id_product, 
                           fp.name, 
                           " . ProductCnCode::sql('cs.id_product') . ", 
                           COUNT(cs.id_product), 
                           ROUND(fp.weight/1000, 3), 
                           ROUND(COUNT(cs.id_product) * fp.weight * fp.ppc / 1000, 2), 
                           fp.ppc
                    FROM carton_stock_complaint csc
                        INNER JOIN carton_stock cs
                            ON csc.id_carton = cs.id_carton
                        INNER JOIN final_product fp
                            ON cs.id_product = fp.id
                            WHERE csc.id IN (" . PaletDeliveryRepository::idList($rowIds) . ")
                            GROUP BY cs.id_product
                            ORDER BY fp.name";
        return $this->customInsert($sql, $data);
    }
}