<?php
declare(strict_types=1);

namespace App\Services\Finances;

use App\Core\Web\PageAccess;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Integration\FranchisePriceChannel;

/**
 * Klient ze sklepem połączonym z ERP zamawia po cenach, które ma w sklepie : cena zmieniona w jego cenniku ERP tam nie
 * trafia. Ekrany cen mówią to wprost i wskazują ekran, który zmienia cenę w sklepie.
 */
final class ShopPriceRoute
{
    public function __construct(private ClientRepository $clients, private FranchisePriceChannel $channel)
    {
    }

    /** @return array{screen: string, path: ?string, network: ?string}|null null : klient bez sklepu ; path null : użytkownik nie widzi tego ekranu */
    public function forClient(int $clientId): ?array
    {
        $client = $this->clients->first(['id' => $clientId]);
        if (!$client || trim((string) ($client['franchisee_uid'] ?? '')) === '') return null;
        $network = $this->channel->customers()[$clientId]['network'] ?? null;
        [$screen, $path] = $network !== null ? ['Cennik franczyzowy', '/price-lists/franchise'] : ['Asystent cen', '/finances/price-wizard'];
        return ['screen' => $screen, 'path' => PageAccess::visible($path) ? $path : null, 'network' => $network];
    }
}
