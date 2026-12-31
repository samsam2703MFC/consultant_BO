<?php
declare(strict_types=1);

namespace App\Repositories\Client\Order;

use App\Domain\Client\Order\CustomerOrderStatus;
use PDO;

/**
 * E-mail « Wysyłka zamówienia » (communication_message, type shipment_notice) et contrôle de Wyślij dzień, repris de
 * ProductionApp (CommunicationMessageRepository::shipmentDocument / shipmentNotice). PDO brut : une erreur SQL remonte
 * en exception et annule la transaction (BaseRepository l'avalerait). Jamais d'adresse e-mail dans les erreurs.
 */
class ShipmentNoticeRepository
{
    public const TYPE = 'shipment_notice';

    public function __construct(private PDO $db)
    {
    }

    public function db(): PDO
    {
        return $this->db;
    }

    /** Client : adresses, langue, intégration (credentials seulement pour le contrôle, jamais renvoyés à l'écran). */
    public function customer(int $id): array
    {
        $st = $this->db->prepare('SELECT id, company, name, surname, email_head, email_accountant, email_salesman, communication_lang,
                                         franchisee_uid, franchise_network_id, credentials
                                  FROM customer WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Expédition de Wyślij dzień avec son WZ (même client) et son WDT. $lock : verrou de la ligne du journal, qui sérialise
     * deux mises en file du même WDT (assistant et bouton de la liste des expéditions). Exige une transaction ouverte.
     */
    public function shipment(int $shipmentLogId, bool $lock): array
    {
        if ($lock && !$this->db->inTransaction()) {
            throw new \LogicException('Verrou de l\'expédition sans transaction.');
        }
        $st = $this->db->prepare('SELECT sl.id, sl.id_customer, sl.id_wz, sl.id_wdt, sl.shipment_date,
                                         wz.doc_num AS wz_number, wz.established_date AS wz_date, wz.consignor_name
                                  FROM shipment_log sl
                                  JOIN document_wz wz ON wz.id = sl.id_wz AND wz.id_customer = sl.id_customer
                                  WHERE sl.id = ?' . ($lock ? ' FOR UPDATE' : ''));
        $st->execute([$shipmentLogId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return list<string> produits des palettes du jour sans code CN propre (le code commun sera imprimé). */
    public function productsWithoutCnCode(string $date, int $customerId): array
    {
        $st = $this->db->prepare("SELECT DISTINCT fp.name
                                  FROM palets_delivery pd
                                  JOIN carton_pallet_connection cpc ON cpc.id_palet = pd.id_palet
                                  JOIN carton_stock cs ON cs.id_carton = cpc.id_carton
                                  JOIN final_product fp ON fp.id = cs.id_product
                                  LEFT JOIN n_intrastat_code c ON c.item_kind = 'product' AND c.item_id = fp.id AND TRIM(c.cn_code) <> ''
                                  WHERE pd.id_customer = ? AND DATE(pd.delivery_date) = ? AND pd.status > 1 AND c.item_id IS NULL
                                  ORDER BY fp.name");
        $st->execute([$customerId, $date]);
        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Nombre d'expéditions de ce WDT pour ce client : le WZ joint doit être unique (ProductionApp : sinon refus). */
    public function shipmentsOfWdt(int $wdtId, int $customerId): int
    {
        $st = $this->db->prepare('SELECT COUNT(*) FROM shipment_log WHERE id_wdt = ? AND id_customer = ?');
        $st->execute([$wdtId, $customerId]);
        return (int) $st->fetchColumn();
    }

    /** Message shipment_notice du WDT, quel que soit son statut (un seul par WDT) ; [] s'il n'y en a pas. */
    public function notice(int $wdtId, bool $lock): array
    {
        $st = $this->db->prepare("SELECT id, id_customer, status, created_at, sent_at FROM communication_message
                                  WHERE message_type = '" . self::TYPE . "' AND id_wdt = ? ORDER BY id DESC LIMIT 1" . ($lock ? ' FOR UPDATE' : ''));
        $st->execute([$wdtId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /** Message en file ou szkic (colonnes absentes = NULL) ; renvoie son id. */
    public function insertMessage(array $m): int
    {
        $cols = ['message_type', 'template_id', 'template_version', 'id_customer', 'id_wdt', 'id_email_account', 'recipient_email', 'sender_email',
            'reply_to_email', 'subject_text', 'body_text', 'variables_json', 'was_edited', 'status', 'message_id_header', 'created_by', 'queued_at', 'next_try_at'];
        $st = $this->db->prepare('INSERT INTO communication_message (' . implode(', ', $cols) . ') VALUES (:' . implode(', :', $cols) . ')');
        $st->execute(array_intersect_key($m, array_flip($cols)) + array_fill_keys($cols, null));
        return (int) $this->db->lastInsertId();
    }

    public function insertAttachment(int $messageId, string $filename, string $content): void
    {
        $this->db->prepare('INSERT INTO communication_message_attachment (id_message, filename, mime_type, content_sha256, content) VALUES (?, ?, ?, ?, ?)')
            ->execute([$messageId, $filename, 'application/pdf', hash('sha256', $content), $content]);
    }

    /** Szkic (envoi automatique coupé) passé en file par un clic : seulement depuis « draft ». */
    public function queueDraft(int $messageId): bool
    {
        $st = $this->db->prepare("UPDATE communication_message SET status = 'queued', queued_at = NOW(), next_try_at = NOW(), error_message = NULL,
                                  locked_at = NULL, locked_by = NULL WHERE id = ? AND status = 'draft' AND message_type = '" . self::TYPE . "'");
        $st->execute([$messageId]);
        return $st->rowCount() === 1;
    }

    /** Nom de l'expéditeur quand le WZ n'en a pas (données de l'entreprise). */
    public function companyName(): string
    {
        try {
            return (string) ($this->db->query('SELECT wz_company_name FROM erp_company_data ORDER BY id LIMIT 1')->fetchColumn() ?: '');
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Commandes que Wyślij dzień rattachera au WDT de ce client et de ce jour (même filtre que
     * OrderRepository::updateWdtIdByShippingDateAndCustomer), avec leur référence franchise.
     * @return list<array{id:int, reference:string}>
     */
    public function ordersToShip(string $date, int $customerId): array
    {
        $st = $this->db->prepare('SELECT id, reference FROM customer_order WHERE expected_shipping_date = :d AND id_customer = :c
                AND (status = :pending OR (status = :transit AND id_wdt IS NULL))
                AND shipment_key IS NULL AND shipment_revision = 0 AND franchise_delivered_at IS NULL AND franchise_receipt_locked = 0
                ORDER BY id');
        $st->execute(['d' => $date, 'c' => $customerId, 'pending' => CustomerOrderStatus::PENDING, 'transit' => CustomerOrderStatus::IN_TRANSIT]);
        return array_map(static fn($r) => ['id' => (int) $r['id'], 'reference' => trim((string) ($r['reference'] ?? ''))], $st->fetchAll(PDO::FETCH_ASSOC));
    }
}
