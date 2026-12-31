<?php
declare(strict_types=1);

namespace App\Services\Finances;

use App\Exceptions\CustomException;
use App\Repositories\Communication\CommunicationTemplateRepository;
use App\Repositories\Finances\PriceWizardRepository;
use App\Repositories\Integration\FranchisePriceChannel;
use App\Services\Communication\MailEventSource;
use App\Services\Communication\OutgoingMessageService;
use App\Services\Communication\TemplateRenderer;
use App\Services\Product\Price\ClientPriceListService;

/**
 * Publikacje cen od daty [218] (krok 3 kreatora cen), wykonywane przez dispatcher co 5 minut (Bin/mail_dispatch.php) :
 *  1. e-mail z cennikiem od daty (PDF w języku klienta) notice_days przed datą — adres wg Dystrybucji dokumentów ;
 *  2. w dniu zmiany : ceny standardowe i ceny klientów z planu (tylko gdy w bazie jest nadal cena z planu) ;
 *     klient, który dostał już e-mail z tym cennikiem, nie dostaje drugiego « nowy cennik » (stan cennika zapisany) ;
 *  3. cennik na stronę franczyzy (webhook cennika, PricelistPusher) : ponowienia coraz rzadziej (SITE_RETRY_MINUTES), przez ok. 2 dni ;
 *     klient sieci z aktywnym połączeniem (FranchisePriceChannel) : nic nie idzie (« network »), cenę w sklepie ustawia osoba
 *     w Cenniku franczyzowym — detail() podaje, które produkty.
 * system.auto_send = 0 : ceny zmieniają się w swoim dniu, ale nic nie wychodzi (e-maile, strona franczyzy). E-mail, którego
 * nie wysłano przed dniem zmiany, już nie wychodzi (« nowe ceny od » z minioną datą) : pominięty, z powodem.
 * Kopia testowa : poczta log_only, klucze franczyzy wyczyszczone → strona « no_site », nic nie wychodzi.
 * [351] Ścieżka cen, krok 4 : « Wyślij teraz » (sendNow) kolejkuje e-maile publikacji od razu, przez notice().
 */
final class PricePublicationService
{
    /** Minuty do następnej próby po n-tej nieudanej ; po ostatniej (razem ok. 52 h) → failed. */
    public const SITE_RETRY_MINUTES = [4, 5, 15, 30, 60, 120, 240, 480, 720, 720, 720];
    public const SITE_ATTEMPTS = 12;
    private const TOO_LATE = 'Nie wysłano : dzień zmiany cen już minął (wysyłki automatyczne były wyłączone albo zadanie nie działało).';
    private const AUTHOR = 'price-wizard';

    public function __construct(
        private PriceWizardRepository $repo,
        private OutgoingMessageService $outgoing,
        private CommunicationTemplateRepository $templates,
        private TemplateRenderer $renderer,
        private ClientPriceListService $priceLists,
        private PricelistPusher $pusher,
        private MailEventSource $events,
        private PriceWizardService $wizard,
        private FranchisePriceChannel $channel,
    ) {
    }

    /** Przebieg dispatchera ; $send = false (system.auto_send = 0) : tylko zmiana cen. @return array{notices: int, applied: int, sites: int} */
    public function run(?string $today = null, bool $send = true): array
    {
        $today ??= date('Y-m-d');
        $out = ['notices' => 0, 'applied' => 0, 'sites' => 0];
        if (!$send) {
            foreach ($this->repo->duePublications($today) as $id) {
                if ($this->apply($id) !== null) $out['applied']++;
                $this->repo->skipNotices($id, self::TOO_LATE);
            }
            return $out;
        }
        foreach ($this->repo->dueNotices($today) as $n) {
            $this->notice((int) $n['id_publication'], (int) $n['id_customer'], (string) $n['effective_date']);
            $out['notices']++;
        }
        foreach ($this->repo->duePublications($today) as $id) {
            if ($this->apply($id) !== null) $out['applied']++;
            $this->repo->skipNotices($id, self::TOO_LATE);
        }
        foreach ($this->repo->pendingSites(self::SITE_RETRY_MINUTES) as $s) {
            if ($this->pushSite((int) $s['id_publication'], (int) $s['id_customer'], (int) $s['site_attempts']) !== 'network') $out['sites']++;
        }
        return $out;
    }

    /** E-mail « nowe ceny od » z cennikiem od daty ; brak adresu, szablonu albo cennika → skipped z powodem. */
    public function notice(int $publicationId, int $customerId, string $date): void
    {
        $now = date('Y-m-d H:i:s');
        try {
            $prices = [];
            foreach ($this->repo->items($publicationId, $customerId) as $i) $prices[(int) $i['id_product']] = (float) $i['new_price'];
            $c = $this->repo->customers([$customerId])[$customerId] ?? throw new \RuntimeException('Nie znaleziono klienta.');
            $address = $this->wizard->priceAddress($customerId, $c);
            if ($address === '') {
                $this->repo->updateClient($publicationId, $customerId, ['email_status' => 'skipped', 'email_note' => 'Brak adresu e-mail (Dystrybucja dokumentów : cennik).', 'email_at' => $now]);
                return;
            }
            $lang = in_array(strtolower((string) ($c['communication_lang'] ?? '')), ['fr', 'nl', 'pl', 'en'], true) ? strtolower((string) $c['communication_lang']) : 'fr';
            $template = $this->templates->getDefault('price_change_notice', $lang) ?: $this->templates->getDefault('price_change_notice', 'fr');
            if ($template === []) {
                $this->repo->updateClient($publicationId, $customerId, ['email_status' => 'skipped', 'email_note' => 'Brak szablonu e-maila « nowe ceny od ».', 'email_at' => $now]);
                return;
            }
            $vars = ['client' => ['company' => (string) $c['company'], 'contact_name' => trim(($c['name'] ?? '') . ' ' . ($c['surname'] ?? ''))],
                'company' => ['name' => $this->repo->companyName()], 'prices' => ['valid_from' => date('d/m/Y', strtotime($date)), 'changed' => count($prices)],
                'today' => ['date' => date('d/m/Y')]];
            $pdf = $this->priceLists->generateFuturePDF($customerId, $prices, $date);
            $messageId = $this->outgoing->queue([
                'message_type' => 'price_change_notice', 'template' => $template, 'recipient' => $address,
                'subject' => $this->renderer->render((string) $template['subject_template'], $vars),
                'body' => $this->renderer->render((string) $template['body_template'], $vars),
                'variables' => $vars, 'id_customer' => $customerId, 'created_by' => self::AUTHOR,
            ], [['filename' => (string) $pdf['filename'], 'mime_type' => 'application/pdf', 'content' => (string) $pdf['file_string']]]);
            $this->repo->updateClient($publicationId, $customerId, ['email_status' => 'queued', 'email_note' => $address, 'email_at' => $now, 'id_message' => $messageId]);
        } catch (\Throwable $e) {
            $this->repo->updateClient($publicationId, $customerId, ['email_status' => 'failed', 'email_note' => mb_substr($e->getMessage(), 0, 250), 'email_at' => $now]);
        }
    }

    /** Zastosowanie publikacji w dniu zmiany. @return array{applied: int, skipped: int, clients_ok: list<int>}|null */
    public function apply(int $publicationId): ?array
    {
        $r = $this->repo->apply($publicationId);
        if ($r === null) return null;
        // Klient z e-mailem « nowe ceny od » i wszystkimi cenami zmienionymi : nowy cennik jest znany — bez drugiego e-maila.
        $notified = [];
        foreach ($this->repo->clients($publicationId) as $c) if ($c['email_status'] === 'queued') $notified[(int) $c['id_customer']] = true;
        foreach ($r['clients_ok'] as $customerId) {
            if (!isset($notified[$customerId])) continue;
            $hash = $this->events->priceHash($customerId);
            if ($hash !== null) $this->events->acknowledge('price_list_changed', ['id_customer' => $customerId, 'hash' => $hash]);
        }
        return $r;
    }

    /** Cennik na stronę franczyzy (webhook) ; bez kluczy → no_site, błąd → ponowienie, po SITE_ATTEMPTS → failed. */
    public function pushSite(int $publicationId, int $customerId, int $attempts): string
    {
        $now = date('Y-m-d H:i:s');
        try {
            $ok = $this->pusher->pushPriceList($customerId);
        } catch (CustomException $e) {
            if ($e->getMessage() === PricelistPusher::NETWORK_PRICES) {
                $this->repo->updateClient($publicationId, $customerId, ['site_status' => 'network', 'site_note' => 'Cenę w sklepie ustawia się w Cenniku franczyzowym.', 'site_at' => $now]);
                return 'network';
            }
            $note = in_array($e->getMessage(), ['MISSING_CLIENT', 'MISSING_CLIENT_CREDENTIALS'], true)
                ? 'Brak połączenia ze stroną franczyzy (klucz webhooka cennika).' : $e->getMessage();
            $this->repo->updateClient($publicationId, $customerId, ['site_status' => 'no_site', 'site_note' => mb_substr($note, 0, 250), 'site_at' => $now, 'site_attempts' => $attempts + 1]);
            return 'no_site';
        } catch (\Throwable $e) {
            $ok = false;
            error_log('[price-publication] site ' . $customerId . ': ' . $e->getMessage());
        }
        if ($ok) {
            $this->repo->updateClient($publicationId, $customerId, ['site_status' => 'sent', 'site_note' => $this->pusher->omitted() !== '' ? mb_substr($this->pusher->omitted(), 0, 250) : null, 'site_at' => $now,
                'site_attempts' => $attempts + 1, 'site_version' => $this->repo->pricelistVersion($customerId)]);
            return 'sent';
        }
        $status = $attempts + 1 >= self::SITE_ATTEMPTS ? 'failed' : 'retry';
        $this->repo->updateClient($publicationId, $customerId, ['site_status' => $status, 'site_note' => 'Strona franczyzy nie potwierdziła cennika (próba ' . ($attempts + 1) . ').',
            'site_at' => $now, 'site_attempts' => $attempts + 1]);
        return $status;
    }

    /** Lista publikacji (zaplanowane najpierw). */
    public function publications(): array
    {
        $network = $this->channel->customers();
        return array_map(function (array $p) use ($network): array {
            // Zaplanowana : decyduje dzień zmiany, tu stan na dziś.
            if ($p['status'] === 'planned' && $network) $p['sites_network'] = count(array_filter($this->repo->clients((int) $p['id']), fn($c) => (int) $c['site'] && isset($network[(int) $c['id_customer']])));
            return $p + ['notice_date' => date('Y-m-d', strtotime($p['effective_date'] . ' -' . (int) $p['notice_days'] . ' days'))];
        }, $this->repo->publications());
    }

    /**
     * Szczegóły : ceny standardowe, klienci (e-mail, strona) i liczba cen klientów ; [351] krok 4 ścieżki : język
     * i adres e-maila klienta (wysłany : adres z wysyłki, czekający : adres wg Dystrybucji dokumentów), data e-maila.
     * network_prices : ceny do ustawienia ręcznie w Cenniku franczyzowym.
     */
    public function detail(int $id): array
    {
        $p = $this->repo->publication($id) ?? throw new CustomException('Nie znaleziono publikacji.', 'errors', 404);
        $items = $this->repo->items($id);
        $standard = array_values(array_filter($items, fn($i) => (int) $i['id_customer'] === 0));
        $perClient = [];
        foreach ($items as $i) if ((int) $i['id_customer'] > 0) $perClient[(int) $i['id_customer']] = ($perClient[(int) $i['id_customer']] ?? 0) + 1;
        $rows = $this->repo->clients($id);
        $customers = $this->repo->customers(array_map(fn($c) => (int) $c['id_customer'], $rows));
        $clients = [];
        $network = $p['status'] === 'cancelled' ? [] : $this->channel->customers();
        // Zakończone starą drogą przed włączeniem połączenia (wysłane albo nie) : stara cena nie wraca jako podpowiedź.
        foreach ($rows as $c) if (!(int) $c['site'] || !in_array($c['site_status'], [null, 'retry', 'network'], true)) unset($network[(int) $c['id_customer']]);
        foreach ($rows as $c) {
            $cu = $customers[(int) $c['id_customer']] ?? [];
            $lang = strtolower((string) ($cu['communication_lang'] ?? ''));
            $address = '';
            if ($c['email_status'] === 'queued') $address = (string) $c['email_note'];
            elseif ((int) $c['email'] === 1 && $c['email_status'] === null && $cu) $address = $this->wizard->priceAddress((int) $c['id_customer'], $cu);
            $clients[] = $c + ['prices' => $perClient[(int) $c['id_customer']] ?? 0, 'lang' => in_array($lang, ['fr', 'nl', 'pl', 'en'], true) ? $lang : 'fr', 'address' => $address,
                'network' => $network[(int) $c['id_customer']]['network'] ?? null];
        }
        $p['notice_date'] = date('Y-m-d', strtotime($p['effective_date'] . ' -' . (int) $p['notice_days'] . ' days'));
        return ['publication' => $p, 'standard' => $standard, 'clients' => $clients, 'network_prices' => self::networkPrices($items, $network)];
    }

    /**
     * Produkty publikacji do ustawienia w Cenniku franczyzowym : sieć ma tam jedną cenę dla wszystkich sklepów, więc cenę
     * podpowiadamy tylko, gdy jej klienci mają w publikacji tę samą.
     * @return list<array{connection_id:int, network:string, id_product:int, name:string, price:?string}>
     */
    private static function networkPrices(array $items, array $network): array
    {
        $out = [];
        foreach ($items as $i) {
            if (($n = $network[(int) $i['id_customer']] ?? null) === null) continue;
            $key = $n['connection_id'] . ':' . $i['id_product'];
            $price = number_format((float) $i['new_price'], 2, '.', '');
            $out[$key] ??= $n + ['id_product' => (int) $i['id_product'], 'name' => (string) $i['name'], 'price' => $price];
            if ($out[$key]['price'] !== $price) $out[$key]['price'] = null;
        }
        return array_values($out);
    }

    /**
     * [351] Krok 4 « Wyślij teraz » : e-maile tej publikacji jeszcze niewysłane trafiają od razu do kolejki wysyłki
     * (ta sama ścieżka co e-maile należne w run() — notice() ; kolejka respektuje MAIL_DELIVERY_MODE) zamiast czekać
     * do daty « notice_days » przed zmianą. Bez kliknięcia wychodzą same jak dotąd.
     * @return array{queued: int, skipped: int, failed: int, message: string}
     */
    public function sendNow(int $publicationId): array
    {
        $p = $this->repo->publication($publicationId) ?? throw new CustomException('Nie znaleziono publikacji.', 'errors', 404);
        if ($p['status'] !== 'planned') throw new CustomException('Publikacja jest już zastosowana albo anulowana.', 'errors', 409);
        if (!(int) $p['notify_email']) throw new CustomException('Publikacja bez e-maila do klientów.', 'errors', 422);
        $pending = $this->repo->pendingNotices($publicationId);
        if (!$pending) throw new CustomException('Wszystkie e-maile tej publikacji są już w kolejce.', 'errors', 409);
        foreach ($pending as $n) $this->notice($publicationId, $n['id_customer'], $n['effective_date']);
        $ids = array_flip(array_column($pending, 'id_customer'));
        $out = ['queued' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($this->repo->clients($publicationId) as $c) {
            if (!isset($ids[(int) $c['id_customer']])) continue;
            $k = $c['email_status'] === 'queued' ? 'queued' : ($c['email_status'] === 'skipped' ? 'skipped' : 'failed');
            $out[$k]++;
        }
        $out['message'] = 'E-maile z cennikiem w kolejce wysyłki : ' . $out['queued'] . ($out['skipped'] ? ' · pominięte (brak adresu) : ' . $out['skipped'] : '')
            . ($out['failed'] ? ' · błąd : ' . $out['failed'] : '') . '.';
        return $out;
    }

    public function cancel(int $id, ?int $userId): string
    {
        $p = $this->repo->publication($id) ?? throw new CustomException('Nie znaleziono publikacji.', 'errors', 404);
        if ($p['status'] !== 'planned' || !$this->repo->cancel($id, $userId)) throw new CustomException('Publikacja jest już zastosowana albo anulowana.', 'errors', 409);
        $sent = count(array_filter($this->repo->clients($id), fn($c) => $c['email_status'] === 'queued'));
        return 'Publikacja od ' . date('d.m.Y', strtotime($p['effective_date'])) . ' anulowana — ceny bez zmian.'
            . ($sent ? " Uwaga : {$sent} klientów dostało już e-mail z nowym cennikiem." : '');
    }

    /** Cennik klienta od daty (PDF) : z publikacji. */
    public function clientPdf(int $publicationId, int $customerId): array
    {
        $p = $this->repo->publication($publicationId) ?? throw new CustomException('Nie znaleziono publikacji.', 'errors', 404);
        $prices = [];
        foreach ($this->repo->items($publicationId, $customerId) as $i) $prices[(int) $i['id_product']] = (float) $i['new_price'];
        return $this->priceLists->generateFuturePDF($customerId, $prices, (string) $p['effective_date']);
    }

    /** Cennik klienta od daty (PDF) : podgląd przed zaplanowaniem (ceny z kroku 3). @param array<int, float> $prices */
    public function previewPdf(int $customerId, array $prices, string $date): array
    {
        return $this->priceLists->generateFuturePDF($customerId, $prices, $date);
    }
}
