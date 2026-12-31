<?php
declare(strict_types=1);

namespace App\Services\Document;

use App\Core\TransactionManager;
use App\Domain\Payments\ProformaBalance;
use App\Exceptions\CustomException;
use App\Repositories\Document\Proforma\ProformaPaidRepository;
use App\Repositories\Finances\PaymentsDayRepository;
use App\Repositories\Workshop\AuditLogRepository;

/**
 * [462] A-18 (maquette 5_paiement) : un seul enregistrement « opłacona » pour une proforma.
 *
 * Avant, deux gestes : l'interrupteur de /client-orders (OrderPaymentService::setPaid) et « Opłacone (n) » de
 * Przypomnienia płatności (PaymentReminderController::markPaid). Les deux finissaient dans ProformaService::markPaid :
 * statut « paid » (pozycje proformy niezmienne : plus de « nowa proforma » à la modification de la commande, plus de
 * rappels manuels ni automatiques), rien d'autre. Ce service garde exactement cet effet (il appelle toujours
 * ProformaService::markPaid, mêmes refus : anulowana, bez pozycji) et ajoute :
 *   - idempotence sous verrou : une proforma déjà « paid » ne change pas (ni écriture, ni journal), même si deux
 *     personnes cliquent en même temps (SELECT … FOR UPDATE) ;
 *   - journal : n_prod_audit_log (kto, kiedy, skąd), seule trace de qui a marqué payé ;
 *   - le retour à « wystawiona » (pomyłka) de l'ancien interrupteur, même écriture, journalisé.
 *
 * Décisions du 04.12.2026 : pas de wpłata de Płatności dnia écrite ici (n_proforma_payment : data i kwota z wyciągu,
 * saisie dans Płatności dnia) ; un rappel de paiement encore en file est annulé (ProformaService::markPaid, pour tous
 * les chemins) ; le retour à « wystawiona » garde la wpłata et la potwierdzenie déjà enregistrées.
 * Proforma payée en partie (n_proforma_payment < montant) : « opłacona » seulement avec $closeBalance, après une question qui
 * montre ce qui manque ; le journal garde le solde abandonné.
 */
final class ProformaPaidService
{
    public const SOURCES = ['payment_reminders', 'client_orders', 'proforma_documents'];
    public const MAX_BATCH = 200;
    /** Refus : zapisana wpłata częściowa, zamknięcie bez reszty wymaga potwierdzenia. */
    public const PARTIAL = 'PROFORMA_PARTIALLY_PAID';

    /** Raisons d'un refus, en polonais (codes de ProformaService::markPaid). */
    private const REASONS = [
        'PROFORMA_NOT_FOUND' => 'nie istnieje',
        'CANCELLED_PROFORMA_CANNOT_BE_PAID' => 'anulowana',
        'PROFORMA_PRODUCTS_NOT_FOUND' => 'bez pozycji',
        self::PARTIAL => 'wpłacono tylko część — zapisz resztę w Płatnościach dnia albo potwierdź zamknięcie bez reszty',
    ];

    public function __construct(
        private ProformaService $proformas,
        private ProformaPaidRepository $repo,
        private AuditLogRepository $log,
        private TransactionManager $tx,
        private PaymentsDayRepository $payments,
        private DifferenceRebuildService $differences,
    ) {
    }

    /**
     * « Oznacz jako opłacone » en lot : chaque proforma dans sa propre transaction (un refus n'arrête pas les autres).
     * @return array{paid: list<int>, already: list<int>, failed: array<int, string>} failed : id => raison
     */
    public function markPaid(array $ids, ?int $userId, string $source, bool $closeBalance = false): array
    {
        // Seuls des entiers ou des chiffres : intval() ferait d'un tableau la proforma n° 1.
        $ids = array_values(array_unique(array_filter(array_map(fn($x) => is_int($x) || (is_string($x) && ctype_digit($x)) ? (int) $x : 0, $ids), fn(int $id) => $id > 0)));
        if (!$ids) throw new CustomException('Zaznacz co najmniej jedną proformę.', 'errors', 422);
        if (count($ids) > self::MAX_BATCH) throw new CustomException('Najwyżej ' . self::MAX_BATCH . ' proform naraz.', 'errors', 422);
        $out = ['paid' => [], 'already' => [], 'failed' => []];
        foreach ($ids as $id) {
            try {
                $out[$this->markOne($id, $userId, $source, $closeBalance)][] = $id;
            } catch (\Throwable $e) {
                if (!$e instanceof CustomException) error_log('[proforma-paid] ' . $id . ' : ' . $e->getMessage());
                $out['failed'][$id] = self::reason($e);
            }
        }
        return $out;
    }

    /** @return 'paid'|'already' */
    public function markOne(int $id, ?int $userId, string $source, bool $closeBalance = false): string
    {
        self::assertSource($source);
        return $this->tx->execute(function () use ($id, $userId, $source, $closeBalance): string {
            $row = $this->repo->lockForPayment($id) ?? throw new CustomException('PROFORMA_NOT_FOUND', 'errors', 404);
            $before = self::status($row['status']);
            if (ProformaSnapshotPolicy::isPaid($row)) return 'already';
            $a = $this->payments->amounts($id);
            $b = $a !== null ? ProformaBalance::of($a['total'], $a['paid']) : null;
            $missing = $b !== null && $b['paid'] > 0 ? $b['balance'] : null;
            if ($missing !== null && !$closeBalance && $before !== 'cancelled') throw new CustomException(self::PARTIAL, 'errors', 409);
            if (!$this->proformas->markPaid($id)) throw new CustomException('PROFORMA_UPDATE_FAILED', 'errors', 500);
            $this->log->record($userId, 'paid', 'proforma', $id, ['status' => $before], ['status' => 'paid', 'source' => $source] + ($missing !== null ? ['missing' => $missing] : []), null);
            return 'paid';
        });
    }

    /** Brakująca kwota proformy zapłaconej częściowo (null = nic nie zapisano). */
    public function missing(int $id): ?float
    {
        $a = $this->payments->amounts($id);
        if ($a === null) return null;
        $b = ProformaBalance::of($a['total'], $a['paid']);
        return $b['paid'] > 0 ? $b['balance'] : null;
    }

    /** Nadpłata proformy opłaconej (0 = brak). */
    public function surplus(int $id): float
    {
        $a = $this->payments->amounts($id);
        return $a === null ? 0.0 : ProformaBalance::surplus($a['total'], $a['paid']);
    }

    public static function surplusText(float $surplus): string
    {
        return 'Klient wpłacił ' . number_format($surplus, 2, ',', ' ') . ' € za dużo : zwrot albo zaliczenie na następne zamówienie (Płatności dnia › Różnice dostaw).';
    }

    /**
     * Zdanie dla operatora po wymianie proformy ('' = nic do powiedzenia) : nadpłata na nowej albo wpłata, która została przy
     * anulowanej (« opłacona » cofnięta, movePayments jej nie przenosi) i której nowa proforma nie liczy.
     */
    public function replacedText(int $fromId, int $toId): string
    {
        $surplus = $this->surplus($toId);
        if ($surplus > 0) return self::surplusText($surplus);
        $kept = round(array_sum(array_map(fn($p) => (float) $p['amount'], $this->payments->activePayments([$fromId])[$fromId] ?? [])), 2);
        if ($kept <= 0) return '';
        return 'Uwaga : przy anulowanej proformie została zapisana wpłata ' . number_format($kept, 2, ',', ' ') . ' € (« opłacona » była cofnięta), a nowa proforma prosi o całą kwotę. '
            . 'Jeśli klient naprawdę zapłacił, zapisz tę wpłatę przy nowej proformie (Płatności dnia).';
    }

    /**
     * Nowa proforma w miejsce anulowanej (zmienione zamówienie) : wpłaty częściowe przechodzą na nową, a gdy pokrywają jej
     * kwotę, jest opłacona. Wpłata proformy cofniętej do « wystawiona » zostaje przy starej (historia).
     */
    public function movePayments(int $fromId, int $toId): void
    {
        $this->tx->execute(function () use ($fromId, $toId): void {
            $old = $this->payments->amounts($fromId);
            if ($old === null || ProformaBalance::of($old['total'], $old['paid'])['paid'] <= 0) return;
            $moved = $this->payments->movePayments($fromId, $toId);
            $new = $this->payments->amounts($toId);
            $full = $new !== null && ProformaBalance::covers($new['total'], $new['paid']) && $this->proformas->markPaid($toId);
            $this->log->record(null, 'move_payments', 'proforma', $toId, ['from' => $fromId], ['payments' => $moved, 'paid' => $new['paid'] ?? null, 'status' => $full ? 'paid' : 'issued'], null);
        });
    }

    /** Retour à « wystawiona » (pomyłka) : true = changé, false = la proforma n'était pas « opłacona ». */
    public function unmark(int $id, ?int $userId, string $source): bool
    {
        self::assertSource($source);
        return $this->tx->execute(function () use ($id, $userId, $source): bool {
            $row = $this->repo->lockForPayment($id) ?? throw new CustomException('PROFORMA_NOT_FOUND', 'errors', 404);
            if (!ProformaSnapshotPolicy::isPaid($row)) return false;
            $this->repo->setStatus($id, 'issued');
            $this->differences->afterPayment($id);
            $this->log->record($userId, 'unpaid', 'proforma', $id, ['status' => self::status($row['status'])], ['status' => 'issued', 'source' => $source], null);
            return true;
        });
    }

    public static function partialText(string $number, float $missing): string
    {
        return 'Proforma ' . $number . ' jest zapłacona tylko częściowo : brakuje ' . number_format($missing, 2, ',', ' ') . ' €. Zamknąć ją jako opłaconą mimo to?';
    }

    public static function reason(\Throwable $e): string
    {
        return $e instanceof CustomException ? self::reasonText($e->getMessage()) : 'błąd zapisu';
    }

    /** Code d'erreur → mot polonais ; jamais le texte d'une exception interne (trace, SQL). */
    public static function reasonText(string $code): string
    {
        return self::REASONS[$code] ?? (str_starts_with($code, 'INTERNAL') || $code === 'PROFORMA_UPDATE_FAILED' ? 'błąd zapisu' : $code);
    }

    private static function status(mixed $raw): ?string
    {
        return $raw === null ? null : (string) $raw;
    }

    private static function assertSource(string $source): void
    {
        if (!in_array($source, self::SOURCES, true)) throw new \InvalidArgumentException('Nieznane źródło : ' . $source);
    }
}
