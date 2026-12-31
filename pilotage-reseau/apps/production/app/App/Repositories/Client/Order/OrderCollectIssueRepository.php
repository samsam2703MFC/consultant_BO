<?php
declare(strict_types=1);

namespace App\Repositories\Client\Order;

use App\Repositories\Workshop\WorkshopRepository;

/**
 * Échecs des commandes et réclamations des boutiques (n_order_collect_issue) : configuration de la boutique, récupération
 * refusée, commande rejetée à l'import, ligne au produit inconnu, confirmation (ack) non reçue ; complaint_* : la même chose
 * pour les réclamations (order_key = clé de la réclamation, migration 286). Une ligne par cas : une répétition met à jour
 * last_at et occurrences ; un cas fermé (closed_at) qui revient repart de zéro. Lu par Stan wysyłek (file « shops »).
 */
final class OrderCollectIssueRepository extends WorkshopRepository
{
    protected string $table = 'n_order_collect_issue';

    public const KINDS = ['config', 'pull', 'import', 'unknown_product', 'ack', 'complaint_pull', 'complaint_import', 'complaint_ack'];

    /**
     * [445] Un seul passage du collecteur à la fois, sur tout le serveur (cron toutes les 5 min et bouton « Pobierz
     * zamówienia ») : verrou MySQL nommé, libéré à la fin ou à la coupure de la connexion. Le verrou fichier du cron
     * (/tmp) ne protège pas du bouton (Apache a son propre /tmp).
     */
    public function tryCollectorLock(): bool
    {
        return (int) $this->db->query("SELECT GET_LOCK('erp_order_collector', 0)")->fetchColumn() === 1;
    }

    public function releaseCollectorLock(): void
    {
        $this->db->query("SELECT RELEASE_LOCK('erp_order_collector')");
    }

    /** Enregistre (ou rouvre) un cas ; $detail distingue deux cas de même nature sur la même commande (SKU). */
    public function record(string $kind, string $shopUid, ?int $customerId, ?string $orderKey, string $message, ?int $orderId = null, string $detail = ''): void
    {
        if (!in_array($kind, self::KINDS, true)) return;
        $orderKey = $orderKey === null ? null : mb_substr($orderKey, 0, 128); // la colonne est plus courte que customer_order.reference
        $dedup = hash('sha256', implode('|', [$kind, $shopUid, (string) $customerId, (string) $orderKey, $detail]));
        $message = mb_substr(trim(preg_replace('/\s+/', ' ', $message) ?? ''), 0, 500);
        // MySQL évalue les affectations de gauche à droite : occurrences et first_at lisent l'ancien closed_at.
        $this->db->prepare("INSERT INTO n_order_collect_issue (id_customer, shop_uid, kind, order_key, id_order, dedup_key, message)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    occurrences = IF(closed_at IS NULL, occurrences + 1, 1),
                    first_at = IF(closed_at IS NULL, first_at, NOW()),
                    last_at = NOW(), message = VALUES(message), id_order = COALESCE(VALUES(id_order), id_order), closed_at = NULL")
            ->execute([$customerId, $shopUid, $kind, $orderKey, $orderId, $dedup, $message]);
    }

    /** Ferme les cas ouverts d'une boutique (la boutique répond de nouveau / la commande est importée). */
    public function close(array $kinds, string $shopUid, ?string $orderKey = null): void
    {
        $kinds = array_values(array_intersect($kinds, self::KINDS));
        if (!$kinds || $shopUid === '') return;
        $sql = 'UPDATE n_order_collect_issue SET closed_at = NOW() WHERE closed_at IS NULL AND shop_uid = ? AND kind IN ('
            . implode(',', array_fill(0, count($kinds), '?')) . ')' . ($orderKey !== null ? ' AND order_key = ?' : '');
        $this->db->prepare($sql)->execute(array_merge([$shopUid], $kinds, $orderKey !== null ? [mb_substr($orderKey, 0, 128)] : []));
    }
}
