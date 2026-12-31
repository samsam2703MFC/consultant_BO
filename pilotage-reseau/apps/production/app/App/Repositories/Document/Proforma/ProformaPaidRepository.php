<?php
declare(strict_types=1);

namespace App\Repositories\Document\Proforma;

use App\Domain\Payments\ProformaBalance;
use App\Repositories\Workshop\WorkshopRepository;

/**
 * [462] A-18 : « opłacona » d'une proforma — lecture verrouillée du statut, retour à « wystawiona » (correction), état de
 * paiement des proformas de la liste des commandes (date, délai de paiement du client).
 */
final class ProformaPaidRepository extends WorkshopRepository
{
    protected string $table = 'document_proforma';

    /** Statut brut de la proforma, ligne verrouillée jusqu'à la fin de la transaction (null = pas de proforma). */
    public function lockForPayment(int $proformaId): ?array
    {
        return $this->all('SELECT id, status FROM document_proforma WHERE id = ? FOR UPDATE', [$proformaId])[0] ?? null;
    }

    /** Même écriture que l'ancien interrupteur de /client-orders (OrderPaymentRepository::setProformaStatus). */
    public function setStatus(int $proformaId, string $status): void
    {
        $this->db->prepare('UPDATE document_proforma SET status = ? WHERE id = ?')->execute([$status, $proformaId]);
    }

    /** Proformas de la liste : statut, date d'émission, délai de paiement du client (jours, null = non renseigné), montant, versements. */
    public function states(array $proformaIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $proformaIds))));
        if (!$ids) return [];
        $in = implode(',', array_fill(0, count($ids), '?'));
        return $this->all("SELECT dp.id, LOWER(TRIM(COALESCE(dp.status, 'issued'))) AS status, dp.established_date, c.payment_termin,
                (SELECT COALESCE(SUM(p.total_price_net), 0) FROM document_proforma_product p WHERE p.id_proforma = dp.id) AS total, " . ProformaBalance::paidSql('dp.id') . " AS paid_amount
            FROM document_proforma dp LEFT JOIN customer c ON c.id = dp.id_customer WHERE dp.id IN ($in)", $ids);
    }
}
