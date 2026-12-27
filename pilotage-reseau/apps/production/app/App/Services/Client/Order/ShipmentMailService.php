<?php
declare(strict_types=1);

namespace App\Services\Client\Order;

use App\Core\AutoSend;
use App\Exceptions\CustomException;
use App\Repositories\Client\Order\ShipmentNoticeRepository;
use App\Repositories\Communication\CommunicationTemplateRepository;
use App\Repositories\Communication\DocumentDistributionRepository;
use App\Services\Communication\DocumentDistributionService;
use App\Services\Communication\EmailAccountService;
use App\Services\Communication\MailDeliveryPolicy;
use App\Services\Communication\TemplateRenderer;
use App\Services\Document\WZService;

/**
 * E-mail « Wysyłka zamówienia » avec le WZ en pièce jointe, pour un client hors réseau (repris de ProductionApp :
 * ShipmentMailService::preview / prepare / enqueue). Rien ne part d'ici : le message est écrit dans communication_message
 * (type shipment_notice) et envoyé par le worker existant (Bin/mail_dispatch.php, MAIL_DELIVERY_MODE).
 *  - Un message par WDT (index idx_shipment_notice), quel que soit son statut : jamais de second envoi ; la vérification
 *    se fait sous verrou de l'expédition (shipment_log FOR UPDATE), dans la transaction qui écrit le message.
 *  - Langue : customer.communication_lang (pl, en, fr, nl ; autre valeur ou vide → fr, comme les autres e-mails de l'ERP),
 *    modèle de cette langue, sinon le modèle français.
 *  - Destinataire : l'adresse du WZ dans la Dystrybucja dokumentów du client si elle en a une, sinon l'adresse principale
 *    (puis celle du commercial, convention de l'ERP). Sans adresse : rien, avec la raison.
 *  - Pas de doublon avec les e-mails automatiques : si la Dystrybucja envoie déjà le WZ « z dostawą » (règle SHIPMENT_SENT
 *    active), le WZ part avec elle et aucun shipment_notice n'est créé.
 *  - system.auto_send = 0 (AutoSend) : le message est préparé en szkic (« draft »), jamais pris par le worker ; il part
 *    seulement après « Wyślij e-mail WZ » dans Wysyłki i dokumenty (statut « queued »).
 *  - Clients du réseau (boutique intégrée ou franchise_network_id) : jamais d'e-mail ici (ProductionApp : refus).
 */
class ShipmentMailService
{
    public const TYPE = ShipmentNoticeRepository::TYPE;
    public const LANGUAGES = ['pl', 'en', 'fr', 'nl'];
    public const FALLBACK_LANGUAGE = 'fr';
    /** Statut du message (archive, Wysyłki i dokumenty). */
    public const STATUS_LABELS = ['draft' => 'szkic — czeka na « Wyślij e-mail WZ »', 'queued' => 'w kolejce', 'processing' => 'w trakcie wysyłki',
        'sent' => 'wysłany', 'failed' => 'błąd — sprawdź Stan wysyłek', 'cancelled' => 'anulowany'];

    public function __construct(
        private ShipmentNoticeRepository $repo,
        private CommunicationTemplateRepository $templates,
        private EmailAccountService $accounts,
        private MailDeliveryPolicy $policy,
        private TemplateRenderer $renderer,
        private WZService $wz,
        private DocumentDistributionService $distribution,
        private DocumentDistributionRepository $distributionRules,
    ) {
    }

    /** Langue d'envoi : celle du client si elle est l'une des quatre, sinon le français (défaut de la colonne). */
    public static function language(?string $code): string
    {
        $code = strtolower(trim((string) $code));
        return in_array($code, self::LANGUAGES, true) ? $code : self::FALLBACK_LANGUAGE;
    }

    /**
     * Ce qui partirait pour ce client, sans document (contrôle de Wyślij dzień). Jamais de secret ni de réglage SMTP.
     * @return array{channel:string, reason:?string, recipient?:string, language?:string, draft?:bool}
     *         channel : email (shipment_notice) | distribution (WZ envoyé par la Dystrybucja dokumentów) | none
     */
    public function preview(array $customer): array
    {
        $plan = $this->plan($customer);
        return array_intersect_key($plan, array_flip(['channel', 'reason', 'recipient', 'language', 'draft']));
    }

    /**
     * Après Wyślij dzień (documents déjà validés) ou au clic « Wyślij e-mail WZ » ($manual) : met le message en file
     * (ou en szkic si l'envoi automatique est coupé), une seule fois par WDT. Ne lève jamais : le résultat dit ce qui
     * s'est passé (les documents ne dépendent pas de l'e-mail).
     * @return array{status:string, reason:?string, id_message?:int, language?:string, message_status?:string}
     *         status : queued | draft | existing | skipped | distribution | error
     */
    public function forShipment(int $shipmentLogId, bool $wanted, ?string $author, bool $manual = false): array
    {
        $db = $this->repo->db();
        $db->beginTransaction();
        try {
            $result = $this->locked($shipmentLogId, $wanted, $author, $manual);
            $db->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            // Classe seule : le message d'une erreur PDF ou SQL peut contenir des données du client.
            error_log('[shipment-mail] expédition ' . $shipmentLogId . ' : ' . get_class($e));
            return ['status' => 'error', 'reason' => $e instanceof CustomException ? $e->getMessage() : 'Nie udało się przygotować e-maila z WZ. Sprawdź dokument WZ i spróbuj ponownie.'];
        }
    }

    private function locked(int $shipmentLogId, bool $wanted, ?string $author, bool $manual): array
    {
        $shipment = $this->repo->shipment($shipmentLogId, true);
        if (!$shipment) return self::result('skipped', 'Brak dokumentu WZ dla tej wysyłki.');
        $wdt = (int) ($shipment['id_wdt'] ?? 0);
        $customerId = (int) $shipment['id_customer'];
        if ($wdt <= 0) return self::result('skipped', 'Wysyłka bez WDT : brak e-maila z WZ.');
        if ($this->repo->shipmentsOfWdt($wdt, $customerId) !== 1) {
            return self::result('skipped', 'Brak jednoznacznego dokumentu WZ dla tego WDT. Sprawdź dokumenty klienta.');
        }
        $existing = $this->repo->notice($wdt, true);
        if ($existing) {
            if ($manual && $existing['status'] === 'draft' && $this->repo->queueDraft((int) $existing['id'])) {
                return ['status' => 'queued', 'reason' => null, 'id_message' => (int) $existing['id']];
            }
            return ['status' => 'existing', 'reason' => self::existingReason((string) $existing['status']), 'id_message' => (int) $existing['id'], 'message_status' => (string) $existing['status']];
        }
        if (!$wanted) return self::result('skipped', 'Pominięto : bez e-maila z WZ (wybór w Wyślij dzień).');

        $customer = $this->repo->customer($customerId);
        $plan = $this->plan($customer);
        if ($plan['channel'] !== 'email') return self::result($plan['channel'] === 'distribution' ? 'distribution' : 'skipped', $plan['reason']);

        $variables = $this->variables($shipment, $customer);
        try {
            $subject = trim($this->renderer->render((string) $plan['template']['subject_template'], $variables));
            $body = trim($this->renderer->render((string) $plan['template']['body_template'], $variables));
        } catch (CustomException) {
            return self::result('skipped', 'Sprawdź zmienne szablonu « Wysyłka zamówienia » (Komunikacja › Szablony).');
        }
        if ($subject === '' || $body === '' || preg_match('/[\r\n]/', $subject)) {
            return self::result('skipped', 'Sprawdź temat i treść szablonu « Wysyłka zamówienia ».');
        }

        $pdf = $this->wz->generateDocumentPDF((int) $shipment['id_wz']);
        $content = (string) ($pdf['file_string'] ?? '');
        if (!str_starts_with($content, '%PDF')) {
            throw new CustomException('Nie udało się wygenerować załącznika WZ. Sprawdź dokument i jego pozycje.', 'errors', 422);
        }
        $filename = str_replace(['/', '\\'], '-', (string) ($pdf['filename'] ?? ''));
        $filename = preg_replace('/^WZ_WZ(?=[_ -])/i', 'WZ', $filename) ?: 'WZ.pdf';

        $queue = $manual || $plan['auto'];
        $account = $plan['account'];
        $now = date('Y-m-d H:i:s');
        $domain = $account !== [] && str_contains((string) $account['from_email'], '@') ? substr(strrchr((string) $account['from_email'], '@'), 1) : 'localhost';
        $id = $this->repo->insertMessage([
            'message_type' => self::TYPE,
            'template_id' => $plan['template']['id'] ?? null,
            'template_version' => $plan['template']['version'] ?? null,
            'id_customer' => $customerId,
            'id_wdt' => $wdt,
            'id_email_account' => $account['id'] ?? null,
            'recipient_email' => $plan['recipient'],
            'sender_email' => $account['from_email'] ?? null,
            'reply_to_email' => $account['reply_to_email'] ?? null,
            'subject_text' => $subject,
            'body_text' => $body,
            'variables_json' => json_encode($variables, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'was_edited' => 0,
            'status' => $queue ? 'queued' : 'draft',
            'message_id_header' => '<slfood-' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'created_by' => $author ?: 'Wyślij dzień',
            'queued_at' => $queue ? $now : null,
            'next_try_at' => $queue ? $now : null,
        ]);
        if ($id <= 0) throw new \RuntimeException('Message non enregistré.');
        $this->repo->insertAttachment($id, $filename, $content);
        return ['status' => $queue ? 'queued' : 'draft', 'reason' => $queue ? null : 'Wysyłka automatyczna wyłączona (system.auto_send) : szkic, wyślesz go w « Wysyłki i dokumenty ».',
            'id_message' => $id, 'language' => $plan['language']];
    }

    /**
     * Canal, destinataire, langue, modèle et compte d'un client (sans document) ; « reason » dit pourquoi rien ne partirait.
     */
    private function plan(array $customer): array
    {
        if (!$customer) return self::none('Nie znaleziono klienta.');
        if (!empty($customer['franchisee_uid']) || !empty($customer['franchise_network_id'])) {
            return self::none('Klient sieci franczyzowej : bez e-maila z WZ.');
        }
        $emails = [
            'head' => self::clean($customer['email_head'] ?? ''), 'accountant' => self::clean($customer['email_accountant'] ?? ''),
            'salesman' => self::clean($customer['email_salesman'] ?? ''),
        ];
        try {
            $cell = $this->distribution->forCustomer((int) $customer['id'])['wz'] ?? ['mail_to' => '', 'mail_address' => null];
            $rule = $this->distributionRules->distributionRules()['shipment_sent'] ?? null;
            $byDistribution = $cell['mail_to'] !== '' && !empty($rule['enabled']) && ($this->distribution->moments()['wz'] ?? '') === 'shipment_sent';
        } catch (\Throwable) {
            // Sans lecture fiable de la Dystrybucja, un e-mail pourrait doubler l'automate : rien.
            return self::none('Nie można odczytać Dystrybucji dokumentów : e-mail z WZ wstrzymany.');
        }
        $own = $cell['mail_to'] !== '' ? DocumentDistributionService::address($cell['mail_to'], $cell['mail_address'], $emails) : '';
        if ($byDistribution) {
            return ['channel' => 'distribution', 'reason' => 'WZ wysyła Dystrybucja dokumentów (e-mail automatyczny « z dostawą »).', 'recipient' => $own];
        }
        $recipient = $own !== '' ? $own : DocumentDistributionService::address('head', null, $emails);
        if ($recipient === '') return self::none('Brak adresu e-mail klienta : uzupełnij adres główny w karcie klienta.');
        $language = self::language($customer['communication_lang'] ?? null);
        $template = $this->templates->getDefault(self::TYPE, $language) ?: $this->templates->getDefault(self::TYPE, self::FALLBACK_LANGUAGE);
        if (!$template) return self::none('Brak aktywnego szablonu « Wysyłka zamówienia » (Komunikacja › Szablony).');
        $account = $this->accounts->forMessageType(self::TYPE);
        if ($account === [] && $this->policy->requiresAccount()) return self::none('Brak aktywnego konta e-mail (Logistyka) w ustawieniach poczty.');
        $auto = AutoSend::enabled($this->repo->db());
        return ['channel' => 'email', 'reason' => $auto ? null : 'Wysyłka automatyczna wyłączona : e-mail zostanie zapisany jako szkic.',
            'recipient' => $recipient, 'language' => (string) ($template['language_code'] ?? $language), 'draft' => !$auto,
            'auto' => $auto, 'template' => $template, 'account' => $account];
    }

    private function variables(array $shipment, array $customer): array
    {
        $company = trim((string) ($customer['company'] ?? ''));
        return [
            'document' => ['number' => (string) $shipment['wz_number'], 'date' => self::dmy($shipment['wz_date'] ?? null), 'label' => 'WZ'],
            'shipment' => ['date' => self::dmy($shipment['shipment_date'] ?? null)],
            'client' => ['company' => $company, 'contact_name' => trim((string) ($customer['name'] ?? '') . ' ' . (string) ($customer['surname'] ?? '')) ?: $company],
            'company' => ['name' => trim((string) ($shipment['consignor_name'] ?? '')) ?: $this->repo->companyName()],
            'today' => ['date' => date('d.m.Y')],
        ];
    }

    private static function existingReason(string $status): string
    {
        return match ($status) {
            'draft' => 'E-mail z WZ zapisany jako szkic : wyślij go w « Wysyłki i dokumenty ».',
            'queued', 'processing' => 'E-mail z WZ jest już w kolejce.',
            'sent' => 'E-mail z WZ został już wysłany.',
            'failed' => 'Wcześniejsza wysyłka e-maila z WZ nie powiodła się : sprawdź Stan wysyłek (Ponów) i historię wiadomości.',
            default => 'E-mail z WZ już istnieje : sprawdź historię wiadomości.',
        };
    }

    private static function result(string $status, ?string $reason): array
    {
        return ['status' => $status, 'reason' => $reason];
    }

    private static function none(string $reason): array
    {
        return ['channel' => 'none', 'reason' => $reason];
    }

    private static function clean(mixed $v): string
    {
        $v = trim((string) $v);
        return filter_var($v, FILTER_VALIDATE_EMAIL) ? $v : '';
    }

    private static function dmy(?string $value): string
    {
        $t = strtotime((string) $value);
        return $t ? date('d.m.Y', $t) : '';
    }
}
