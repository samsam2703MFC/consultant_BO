<?php
declare(strict_types=1);

namespace OldPay;

use App\Exceptions\CustomException;
use App\Repositories\Workshop\WorkshopRepository;
use App\Services\Document\ProformaService;

/*
 * Copie figée, pour mq_paiement_test.php : l'interrupteur « opłacona / nieopłacona » de /client-orders tel qu'il était
 * juste avant [462] (commit 11ca077e, OrderPaymentService et OrderPaymentRepository, recopiés sans changement ; seuls
 * les rappels e-mail / SMS, que le test n'appelle pas, sont retirés). Le test compare le nouveau code à celui-ci :
 * ne pas le mettre à jour.
 */
final class OrderPaymentRepository extends WorkshopRepository
{
    public function order(int $orderId): ?array
    {
        return $this->all("SELECT co.id, co.id_proforma, co.is_freebie, doc.doc_num, LOWER(TRIM(doc.status)) AS proforma_status,
                c.id AS id_customer, c.company, c.phone_head, c.phone_alt, COALESCE(NULLIF(c.communication_lang, ''), 'fr') AS language,
                COALESCE(NULLIF(c.default_currency, ''), 'EUR') AS currency,
                (SELECT ROUND(SUM(p.total_price_net), 2) FROM document_proforma_product p WHERE p.id_proforma = co.id_proforma) AS proforma_amount
            FROM customer_order co JOIN customer c ON c.id = co.id_customer LEFT JOIN document_proforma doc ON doc.id = co.id_proforma
            WHERE co.id = ?", [$orderId])[0] ?? null;
    }

    public function setProformaStatus(int $proformaId, string $status): void
    {
        $this->db->prepare('UPDATE document_proforma SET status = ? WHERE id = ?')->execute([$status, $proformaId]);
    }
}

final class OrderPaymentService
{
    public function __construct(private OrderPaymentRepository $repo, private ProformaService $proformas)
    {
    }

    /** @return array{paid:bool, message:string} */
    public function setPaid(int $orderId, bool $paid): array
    {
        $o = $this->proformaOrder($orderId);
        $isPaid = $o['proforma_status'] === 'paid';
        if ($paid && !$isPaid) {
            $this->proformas->markPaid((int) $o['id_proforma']);
        } elseif (!$paid && $isPaid) {
            // Cofnięcie (pomyłka) : proforma wraca do « wystawiona » — przypomnienia znów możliwe.
            $this->repo->setProformaStatus((int) $o['id_proforma'], 'issued');
        }
        return ['paid' => $paid, 'message' => $paid ? 'Proforma ' . $o['doc_num'] . ' opłacona.' : 'Proforma ' . $o['doc_num'] . ' znów nieopłacona.'];
    }

    private function proformaOrder(int $orderId): array
    {
        $o = $this->repo->order($orderId) ?? throw new CustomException('Nie znaleziono zamówienia.', 'errors', 404);
        if (!$o['id_proforma']) throw new CustomException('Zamówienie bez proformy — najpierw wystaw proformę.', 'errors', 422);
        if (!empty($o['is_freebie'])) throw new CustomException('Zamówienie gratisowe — bez płatności.', 'errors', 422);
        return $o;
    }
}
