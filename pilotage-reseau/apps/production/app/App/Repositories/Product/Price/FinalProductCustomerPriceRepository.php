<?php

namespace App\Repositories\Product\Price;

use App\Models\ApiCURL;
use App\Core\Helpers\BaseRepository;
use App\Models\Client\PriceList\PriceListItemModel;
use App\Repositories\Client\ClientRepository;

/**
 * User class
 */
class FinalProductCustomerPriceRepository extends BaseRepository
{

    protected string $table = 'final_product_customer_price';

    protected $allowedColumns = [
        'id_final_product',
        'id_customer',
        'price',
        'available'
    ];

    public function updateFranchiseePrice($data)
    {
        $apiCurl = new ApiCURL();

        $url = APIPREFIXE . "/ShopMaterialPrice/updateSLFoodPrice";

        $res = $apiCurl->insert(json_encode($data), $url);
        return $res['success'];
    }

    /**
     * Cennik klienta : cena uzgodniona, a bez niej cena standardowa (ta sama reguła co zamówienie i WDT ; wcześniej ekran
     * pokazywał 0). price_source : client albo standard. Cena 0 wpisana u klienta zostaje 0 — ekran ją zgłasza.
     */
    public function selectProductPriceArrByCustomer($idClient)
    {
        $sql = "SELECT
                    fp.id,
                    fp.name,
                    :id_customer as id_customer,
                    IFNULL(fpcp.price, fp.standard_price) as price,
                    IF(fpcp.price IS NULL, 'standard', 'client') as price_source,
                    fp.ppc as pieces_per_carton,
                    IFNULL(fpcp.available, 0) as is_available
                FROM final_product fp
                LEFT JOIN final_product_customer_price fpcp
                    ON fpcp.id_final_product = fp.id AND fpcp.id_customer = :id_customer_price
                WHERE fp.active = 1
                ORDER BY fp.name";
        return $this->query($sql, ['id_customer' => $idClient, 'id_customer_price' => $idClient]);
    }

    /** Ten sam cennik dla zamówienia i faktury : is_active = produkt włączony u klienta. @return list<PriceListItemModel> */
    public function getActiveByClient($clientId)
    {
        $casted = [];
        foreach ($this->selectProductPriceArrByCustomer($clientId) ?: [] as $item) {
            $casted[] = new PriceListItemModel([
                'id_product' => $item['id'],
                'sku' => $item['id'],
                'product_name' => $item['name'],
                'price_net' => $item['price'],
                'vat_rate' => '0',
                'package_size' => $item['pieces_per_carton'],
                'package_unit' => 'pcs',
                'is_active' => (int) $item['is_available'],
                'valid_from' => date('Y-m-d'),
                'price_source' => $item['price_source'],
            ]);
        }

        return $casted;
    }

    /** Cena standardowa produktu ; null : nie ma takiego produktu. */
    public function standardPrice(int $productId): ?float
    {
        $rows = $this->query('SELECT standard_price FROM final_product WHERE id = :id', ['id' => $productId]);
        return $rows ? (float) $rows[0]['standard_price'] : null;
    }

    public function getByIdCustomer($data)
    {
        $sql = "SELECT 
                fp.id,
                fp.name,
                IF(fpcp.id_final_product IS NULL, 0, fpcp.available) as available,
                IFNULL(fpcp.price, fp.standard_price) as price 
                FROM final_product fp
                LEFT JOIN (SELECT  * FROM final_product_customer_price WHERE id_customer = :id_customer) fpcp
                    ON fp.id = fpcp.id_final_product
                WHERE fp.active = 1
                ORDER BY fp.name";
        return $this->query($sql, $data);
    }

    public function getByActiveIdCustomer($data)
    {
        $sql = "SELECT 
                fp.id,
                fp.name,
                IF(fpcp.id_final_product IS NULL, 0, fpcp.available) as available,
                IFNULL(fpcp.price, fp.standard_price) as price 
                FROM final_product fp
                LEFT JOIN (SELECT  * FROM final_product_customer_price WHERE id_customer = :id_customer) fpcp
                    ON fp.id = fpcp.id_final_product
                WHERE fp.active = 1 AND fpcp.available = 1
                ORDER BY fp.name";
        return $this->query($sql, $data);
    }

    public function getProductPriceByCustomer($id_product)
    {
        $sql = "SELECT MIN(price) as price FROM final_product_customer_price WHERE id_final_product = :id_product AND price > 0";
        $res = $this->query($sql, ['id_product' => $id_product]);
        if (!$res) return -1;

        return $res[0]['price'];
    }

    public function updatePrice($idClient, $idProduct, $price)
    {
        $sql = "UPDATE $this->table SET price = :price WHERE id_customer = :id_customer && id_final_product = :id_final_product";
        return $this->query($sql, [
            'price' => $price,
            'id_customer' => $idClient,
            'id_final_product' => $idProduct
        ]);
    }

    public function updateAvailable($idClient, $idProduct, $available)
    {
        $sql = "UPDATE $this->table SET available = :available WHERE id_customer = :id_customer && id_final_product = :id_final_product";
        return $this->query($sql, [
            'available' => $available,
            'id_customer' => $idClient,
            'id_final_product' => $idProduct
        ]);
    }

    public function getByClientAndProduct($idClient, $idProduct)
    {
        $sql = "SELECT
                    fp.id,
                    fp.name,
                    fp.weight,
                    fp.ppc,
                    IFNULL(fpcp.price, fp.standard_price) as single_price
                FROM final_product fp
                LEFT JOIN (SELECT id_final_product, price FROM final_product_customer_price WHERE id_customer = :id_customer) fpcp
                    ON fp.id = fpcp.id_final_product
                WHERE fp.id = :id_product";
        return $this->query($sql, ['id_customer' => $idClient, 'id_product' => $idProduct]);
    }
}