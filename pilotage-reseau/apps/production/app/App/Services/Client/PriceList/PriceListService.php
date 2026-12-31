<?php
namespace App\Services\Client\PriceList;

use App\Exceptions\CustomException;
use App\Models\Client\PriceList\PriceListItemModel;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Product\Price\FinalProductCustomerPriceRepository;

/**
 * Cennik do faktury : wszystkie aktywne produkty z ceną klienta albo standardową ; dla klienta ze sklepem cena ze sklepu ma
 * pierwszeństwo (produkty, których sklep nie ma albo ma wyłączone, zostają z ceną ERP).
 */
class PriceListService
{

    public function __construct(
        private ExternalPriceListService $externalPriceListService,
        private FinalProductCustomerPriceRepository $prices,
        private ClientRepository $clientRepository
    )
    {
    }

    /** Cennik z ERP, bez pytania sklepu. @return list<PriceListItemModel> */
    public function local(int $clientId): array
    {
        $list = [];
        foreach ($this->prices->selectProductPriceArrByCustomer($clientId) ?: [] as $product) {
            $list[] = new PriceListItemModel([
                'id_product' => $product['id'],
                'sku' => $product['id'],
                'product_name' => $product['name'],
                'price_net' => $product['price'],
                'vat_rate' => 0,
                'package_size' => $product['pieces_per_carton'],
                'package_unit' => 'pcs',
                'is_active' => true,
                'valid_from' => null,
                'price_source' => $product['price_source'],
            ]);
        }
        return $list;
    }

    public function getPriceListByClient($clientId, $date = null)
    {
        $client = $this->clientRepository->first(['id' => $clientId]);
        if(!$client){
            throw new CustomException("MISSING_CLIENT", 'errors', 404);
        }

        $productList = $this->local((int) $clientId);
        if($client['franchisee_uid'] == null){
            return $productList;
        }

        $index = [];
        foreach ($productList as $i => $item) $index[(int) $item->getIdProduct()] = $i;
        foreach ($this->externalPriceListService->getPriceListForClientByDate($clientId, $date) as $shopItem){
            if (!$shopItem->getIsActive()) continue;
            $i = $index[(int) $shopItem->getIdProduct()] ?? null;
            if ($i !== null) $productList[$i] = $shopItem;
            else $productList[] = $shopItem;
        }

        return $productList;
    }
}
