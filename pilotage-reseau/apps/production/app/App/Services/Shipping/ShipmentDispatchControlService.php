<?php
declare(strict_types=1);

namespace App\Services\Shipping;

use App\Repositories\Client\Order\ShipmentNoticeRepository;
use App\Services\Client\Order\ShipmentMailService;

/**
 * Contrôle avant l'envoi de Wyślij dzień (repris de ProductionApp : ShipmentDispatchService::preview / verify), en
 * lecture seule et par client : quel avis suivra les documents.
 *  - shop  : boutique intégrée (franchisee_uid, clé et adresse valables) et au moins une commande du jour avec sa
 *            référence franchise → « sklep (dane WDT) », une livraison groupée pour tout le WDT ;
 *  - email : client hors réseau → e-mail avec le WZ dans sa langue (ShipmentMailService), szkic si l'envoi automatique
 *            est coupé ;
 *  - distribution : le WZ part déjà avec la Dystrybucja dokumentów (pas de second e-mail) ;
 *  - none  : rien ne partira, avec la raison (franchisé sans intégration, boutique sans identifiants, commandes sans
 *            référence, pas d'adresse…).
 * Clé « cn_missing » (seulement s'il y en a) : produits des palettes sans code CN propre, imprimés avec le code commun ;
 * null = contrôle impossible.
 * Rien n'est bloqué ici : seule la notification dépend de ce contrôle. Ce qui empêche les documents : ShippingService::obstacles.
 */
final class ShipmentDispatchControlService
{
    public function __construct(private ShipmentNoticeRepository $repo, private ShipmentMailService $mail)
    {
    }

    /**
     * @param list<int> $customerIds
     * @return array<int, array{channel:string, reason:?string, recipient?:string, language?:string, draft?:bool, references?:list<string>, without_reference?:int, cn_missing?:list<string>|null}>
     */
    public function forDay(string $date, array $customerIds): array
    {
        $out = [];
        foreach (array_values(array_unique(array_map('intval', $customerIds))) as $id) {
            if ($id <= 0) continue;
            try {
                $out[$id] = $this->forCustomer($date, $id);
            } catch (\Throwable $e) {
                error_log('[dispatch-control] klient ' . $id . ' : ' . get_class($e));
                $out[$id] = ['channel' => 'none', 'reason' => 'Nie udało się sprawdzić powiadomienia.'];
            }
            try {
                $names = $this->repo->productsWithoutCnCode($date, $id);
                if ($names) $out[$id]['cn_missing'] = $names;
            } catch (\Throwable $e) {
                error_log('[dispatch-control] kody CN, klient ' . $id . ' : ' . get_class($e));
                $out[$id]['cn_missing'] = null;
            }
        }
        return $out;
    }

    private function forCustomer(string $date, int $id): array
    {
        $customer = $this->repo->customer($id);
        if (!$customer) return ['channel' => 'none', 'reason' => 'Nie znaleziono klienta.'];
        if (!empty($customer['franchisee_uid'])) {
            if (!self::credentialsValid($customer['credentials'] ?? null)) {
                return ['channel' => 'none', 'reason' => 'Sklep bez danych dostępowych (klucz lub adres) : cennika nie można pobrać, więc przy tworzeniu trzeba będzie potwierdzić ceny z kartoteki ; sklep nie dostanie danych z WDT.'];
            }
            $orders = $this->repo->ordersToShip($date, $id);
            $refs = array_values(array_unique(array_filter(array_column($orders, 'reference'), static fn($r) => $r !== '')));
            $without = count(array_filter($orders, static fn($o) => $o['reference'] === ''));
            if (!$orders) return ['channel' => 'none', 'reason' => 'Brak otwartych zamówień tego dnia do powiązania z WDT.'];
            if (!$refs) return ['channel' => 'none', 'reason' => 'Zamówienia bez numeru z franczyzy : sklep nie dostanie danych z WDT.', 'without_reference' => $without];
            return ['channel' => 'shop', 'reason' => $without ? $without . ' ' . ($without === 1 ? 'zamówienie' : 'zamówienia') . ' bez numeru z franczyzy : poza danymi dla sklepu.' : null,
                'references' => $refs, 'without_reference' => $without];
        }
        if (!empty($customer['franchise_network_id'])) {
            return ['channel' => 'none', 'reason' => 'Franczyzobiorca bez integracji sklepu : najpierw skonfiguruj integrację (Sieci franczyzowe).'];
        }
        return $this->mail->preview($customer);
    }

    /** Même contrôle que InTransitPusher::pushInTransit (clé HMAC hexadécimale de 64 caractères, adresse des webhooks). */
    public static function credentialsValid(?string $json): bool
    {
        $c = json_decode((string) $json, true);
        $secret = is_array($c) ? ($c['secret'] ?? '') : '';
        $url = is_array($c) ? ($c['webhooks_base_url'] ?? '') : '';
        return is_string($secret) && preg_match('/^[a-f0-9]{64}$/iD', $secret) === 1 && is_string($url) && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
}
