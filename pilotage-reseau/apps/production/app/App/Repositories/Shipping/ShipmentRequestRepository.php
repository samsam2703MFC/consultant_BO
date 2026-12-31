<?php
declare(strict_types=1);

namespace App\Repositories\Shipping;

use App\Exceptions\CustomException;
use App\Repositories\Workshop\WorkshopRepository;

/**
 * Demandes d'expédition (n_shipment_request) : une clé de l'écran = une seule expédition. Porte aussi les deux verrous de
 * la création, pris avant la transaction et tenus par la connexion :
 *  - client + jour : une seule création à la fois pour ce client et ce jour (lecture du cennik de la boutique comprise) ;
 *  - numéros : WZ et CMR sont numérotés par comptage, WDT par recherche du premier libre ; un seul écrit à la fois.
 */
final class ShipmentRequestRepository extends WorkshopRepository
{
    public const SHIPMENT = 'shipment';
    public const RETURN = 'return';

    protected string $table = 'n_shipment_request';
    protected array $writable = ['request_key', 'kind', 'id_shipment', 'id_customer', 'shipping_date', 'pallet_ids', 'price_source', 'price_reason',
        'stored_price_products', 'created_by'];

    /** Exécute $work seul pour ce client et ce jour ; occupé au-delà de $wait secondes → refus clair. */
    public function exclusive(string $kind, int $customerId, string $date, callable $work, int $wait = 25): mixed
    {
        return $this->locked($this->dayLock($kind, $customerId, $date), $wait,
            'Dokumenty tego klienta na ten dzień są właśnie tworzone. Poczekaj chwilę i sprawdź listę „Wysyłki i dokumenty”.', $work);
    }

    /** Exécute $work (la transaction) seul à attribuer des numéros de documents. */
    public function numbering(callable $work): mixed
    {
        return $this->locked('erp_ship_nr_' . $this->base(), 25, 'Inna osoba tworzy właśnie dokumenty wysyłki. Nic nie powstało, spróbuj ponownie za chwilę.', $work);
    }

    /** Une création est-elle en cours (autre connexion) pour ce client et ce jour ? */
    public function running(string $kind, int $customerId, string $date): bool
    {
        return (int) $this->all('SELECT IS_FREE_LOCK(?) AS free', [$this->dayLock($kind, $customerId, $date)])[0]['free'] !== 1;
    }

    public function byKey(string $key): ?array
    {
        return $this->all('SELECT * FROM n_shipment_request WHERE request_key = ?', [$key])[0] ?? null;
    }

    /** Y a-t-il une palette prête ? Évite d'attendre le cennik de la boutique pour rien. */
    public function hasReadyPallets(int $customerId, string $date): bool
    {
        return (bool) $this->all('SELECT 1 FROM palets_delivery WHERE delivery_date = ? AND id_customer = ? AND status = ? LIMIT 1', [$date, $customerId, PaletDeliveryRepository::READY]);
    }

    /** Expéditions de ce client ce jour-là, la plus récente d'abord. @return list<array{id:int, wdt:?string, created_at:string}> */
    public function ofDay(string $kind, int $customerId, string $date): array
    {
        $rows = $kind === self::RETURN
            ? $this->all('SELECT id, NULL AS wdt, insert_timestamp AS created_at FROM complaint_shipping_log WHERE id_customer = ? AND shipment_date = ? ORDER BY id DESC', [$customerId, $date])
            : $this->all('SELECT s.id, w.doc_num AS wdt, s.insert_timestamp AS created_at FROM shipment_log s LEFT JOIN document_wdt w ON w.id = s.id_wdt
                WHERE s.id_customer = ? AND s.shipment_date = ? ORDER BY s.id DESC', [$customerId, $date]);
        return array_map(static fn($r) => ['id' => (int) $r['id'], 'wdt' => $r['wdt'], 'created_at' => $r['created_at']], $rows);
    }

    private function locked(string $name, int $wait, string $busy, callable $work): mixed
    {
        if ((int) ($this->all('SELECT GET_LOCK(?, ?) AS got', [$name, $wait])[0]['got'] ?? 0) !== 1) throw new CustomException($busy, 'errors', 409);
        try {
            return $work();
        } finally {
            $this->all('SELECT RELEASE_LOCK(?)', [$name]);
        }
    }

    private function dayLock(string $kind, int $customerId, string $date): string
    {
        return 'erp_ship_' . substr(sha1($kind . '|' . $customerId . '|' . $date), 0, 20) . '_' . $this->base();
    }

    /** Les verrous nommés sont communs à tout le serveur de base : la base fait partie du nom. */
    private function base(): string
    {
        return substr(sha1((string) $this->all('SELECT DATABASE() AS d')[0]['d']), 0, 12);
    }
}
