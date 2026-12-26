<?php
declare(strict_types=1);

namespace App\Services\Logistics;

use App\Repositories\Logistics\StockPalletRepository;
use App\Repositories\Workshop\ParamRepository;
use App\Services\Workshop\Planning\WeekStart;
use App\Exceptions\CustomException;
use DateTimeImmutable;

/**
 * [296] Stany i palety (makieta 53) : la route du carton lue de gauche à droite — magasin (par groupe, parties à date
 * courte) → palettes en préparation → palettes prêtes → palettes parties (jour, heure de départ, camion, chez qui).
 * Une palette choisie : sa composition (produits, parties, dates) et ses couches. Une partie : chez quels clients elle est.
 * Partie = produit + jour d'étiquette du carton (carton_stock.date_add) : le numéro batch_number des cartons est une valeur
 * par défaut, pas une fabrication.
 */
final class StockPalletService
{
    /** Parties signalées : date limite à moins de N jours. */
    public const EXPIRY_DAYS = 30;
    /** Jours de palettes parties montrés (puis « Historia » : Wysyłki i dokumenty). */
    public const SHIPPED_DAYS = 31;
    public const SHIPPED_DATES = 6;
    /** Couches dessinées : les N produits les plus nombreux, le reste en une couche. */
    public const LAYERS = 5;

    public function __construct(private StockPalletRepository $repo, private ?ParamRepository $params = null)
    {
    }

    /**
     * @param string $q recherche : palette (« P-123 » ou numéro) ou nom de client
     * @param ?int $productId suivi de partie : produit ; $madeOn : jour d'étiquette (AAAA-MM-JJ)
     */
    public function overview(string $q = '', ?int $palletId = null, ?int $productId = null, ?string $madeOn = null, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
        [$palletId, $client] = $this->readQuery($q, $palletId);

        $groups = array_map(static fn(array $g) => [
            'name' => (string) $g['grp'], 'in_store' => (int) $g['in_store'], 'on_pallet' => (int) $g['on_pallet'], 'products' => (int) $g['products'],
        ], $this->repo->stockByGroup());
        $inStore = array_sum(array_column($groups, 'in_store'));
        foreach ($groups as &$g) $g['share'] = $inStore > 0 ? round($g['in_store'] / $inStore * 100, 1) : 0.0;
        unset($g);
        $groups = array_values(array_filter($groups, static fn($g) => $g['in_store'] > 0 || $g['on_pallet'] > 0));

        $expiring = $this->repo->expiring($today->format('Y-m-d'), $today->modify('+' . self::EXPIRY_DAYS . ' days')->format('Y-m-d'));

        $open = $this->repo->openPallets($client);
        $building = array_values(array_filter($open, static fn($p) => (int) $p['status'] === 1));
        $ready = array_values(array_filter($open, static fn($p) => (int) $p['status'] === 2));
        $shipped = $this->shipped($today, $client);

        return [
            'today' => $today->format('Y-m-d'),
            'q' => $q,
            'client' => $client,
            'in_store' => $inStore,
            'products' => (int) array_sum(array_column($groups, 'products')),
            'groups' => $groups,
            'expiring' => $expiring,
            'expiry_days' => self::EXPIRY_DAYS,
            'building' => $this->withOrders(array_map([$this, 'card'], $building)),
            'ready' => $this->withOrders(array_map([$this, 'card'], $ready)),
            'building_cartons' => (int) array_sum(array_column($building, 'cartons')),
            'ready_cartons' => (int) array_sum(array_column($ready, 'cartons')),
            'shipped' => $shipped,
            'pallet' => $palletId !== null ? $this->pallet($palletId) : null,
            'trace' => $productId !== null ? $this->trace($productId, $madeOn) : null,
            'trace_products' => $this->repo->productsWithCartons(),
        ];
    }

    /** Une palette : en-tête, composition, couches, étapes (commencée, fermée, départ, livraison). */
    public function pallet(int $id): ?array
    {
        $p = $this->repo->pallet($id);
        if ($p === null) return null;
        $lines = array_map(static fn(array $r) => [
            'id_product' => (int) $r['id_product'], 'name' => (string) $r['name'], 'made_on' => self::date($r['made_on']),
            'expires' => self::date($r['expires']), 'cartons' => (int) $r['cartons'],
        ], $this->repo->composition($id));
        $dep = $this->repo->departures([[(string) $p['delivery_date'], (int) $p['id_customer']]])[0] ?? null;
        $card = $this->withOrders([$this->card($p)])[0];
        $card['lines'] = $lines;
        $card['layers'] = self::layers($lines);
        $card['vehicle'] = $dep['vehicle'] ?? null;
        $card['steps'] = [
            ['label' => 'zaczęta', 'at' => $p['first_at'] ?? null],
            ['label' => 'zamknięta', 'at' => (int) $p['status'] >= 2 ? ($p['last_at'] ?? null) : null],
            ['label' => 'wyjazd', 'at' => $dep['left_at'] ?? null],
            ['label' => 'dostarczona', 'at' => $dep['delivered_at'] ?? null],
        ];
        return $card;
    }

    /**
     * [334] Stan ogólny (kartony) : stan = magazyn + na paletach ; zamówione = zamówienia otwarte ; zostaje po wysyłce =
     * stan − zamówione ; wskaźnik : zostaje względem stanu maks. produktu (karta produktu, stany w kartonach = sztuki ÷ ppc).
     * @return array{categories: list<array>, totals: array}
     */
    /** Okno « sprzedane » w Stanie ogólnym : 6 ostatnich tygodni kroczących (WDT, jak przeliczenie stanów na kartach). */
    public const SOLD_WEEKS = 6;

    /**
     * [334] Stan ogólny : stan − zamówione = zostaje po wysyłce. Tryb karty : na stan (MTS) — wskaźnik względem stanu maks.
     * (bez maks. : « ustaw maks. ») ; na zamówienie (MTO) — tylko pokrycie zamówień, bez min. / maks. Sprzedane = kartony
     * WDT z 6 ostatnich tygodni (bez dnia dzisiejszego), średnio na tydzień w podpowiedzi. Produkty MTS bez stanu też.
     */
    /** Semaine de production contenant $today (week.start_day ; lundi sans réglages) : [début, fin]. */
    /** [442] Début de la semaine de production : « en retard » = départ prévu avant ce jour (même règle que « Zaległe »). */
    public function weekStart(?string $today = null): string
    {
        return $this->week($today)[0];
    }

    private function week(?string $today): array
    {
        $start = WeekStart::of($today ?? date('Y-m-d'), $this->params ? WeekStart::day($this->params) : 1);
        return [$start, date('Y-m-d', strtotime($start . ' +6 days'))];
    }

    /**
     * [430] Fenêtre « Zamówione » de Stan ogólny : commandes ouvertes du produit (GRATIS compris), classées en retard
     * (départ avant la semaine), cette semaine, plus tard / sans date — mêmes règles que la colonne. Lecture seule.
     */
    public function productOrders(int $productId, ?string $today = null): array
    {
        $name = $this->repo->productName($productId) ?? throw new CustomException('Nie znaleziono produktu.', 'errors', 404);
        [$start, $end] = $this->week($today);
        $groups = ['late' => [], 'week' => [], 'later' => []];
        $ppc = null;
        foreach ($this->repo->productOpenOrders($productId) as $r) {
            $ppc ??= $r['ppc'] !== null ? (int) $r['ppc'] : null;
            $due = $r['expected_shipping_date'] !== null ? substr((string) $r['expected_shipping_date'], 0, 10) : null;
            $key = $due === null || $due > $end ? 'later' : ($due < $start ? 'late' : 'week');
            $cartons = round((float) $r['cartons'], 2);
            $groups[$key][] = ['order_id' => (int) $r['id'], 'customer_id' => $r['id_customer'] !== null ? (int) $r['id_customer'] : null,
                'customer' => $r['customer'], 'due' => $due, 'created' => $r['create_order_date'] !== null ? substr((string) $r['create_order_date'], 0, 10) : null,
                'cartons' => $cartons, 'freebie' => (int) $r['is_freebie'] === 1, 'supplement' => $r['order_type'] === 'SUPPLEMENT',
                'reference' => $r['reference'] !== null && trim((string) $r['reference']) !== '' ? (string) $r['reference'] : null,
                'late_days' => $key === 'late' ? (int) ((strtotime($start) - strtotime($due)) / 86400) : null];
        }
        $sum = fn(array $l) => round(array_sum(array_column($l, 'cartons')), 2);
        return ['product_id' => $productId, 'name' => $name, 'ppc' => $ppc, 'week_start' => $start, 'week_end' => $end,
            'week_label' => date('d.m', strtotime($start)) . ' – ' . date('d.m', strtotime($end)),
            'groups' => $groups, 'totals' => ['late' => $sum($groups['late']), 'week' => $sum($groups['week']), 'later' => $sum($groups['later'])]];
    }

    public function generalStock(?string $today = null): array
    {
        // [428] « Zamówione » = ce qui part dans la semaine de production (week.start_day, même fenêtre que la feuille
        // d'équipe) ; plus tard / sans date : à part, hors « Zostaje ». [429] Les commandes en retard encore ouvertes (date
        // passée, sans WDT — 361 cartons de Tradition le 24.11 : commandes jamais clôturées) sont montrées à part, avec leur
        // part de GRATIS, et ne sont plus déduites du stock.
        [$start, $end] = $this->week($today);
        $cats = [];
        $tot = ['stock' => 0, 'ordered' => 0, 'ordered_late' => 0, 'ordered_late_free' => 0, 'ordered_later' => 0, 'pallet' => 0, 'left' => 0, 'sold' => 0, 'mts' => 0, 'mto' => 0];
        foreach ($this->repo->generalStock(self::SOLD_WEEKS * 7, $start, $end) as $r) {
            $ppc = (int) $r['ppc'];
            $stock = (int) $r['free'] + (int) $r['pallet'];
            $late = (int) round((float) $r['ordered_late']);
            $lateFree = (int) round((float) $r['ordered_late_free']);
            $later = (int) round((float) $r['ordered_later']);
            $ordered = (int) round((float) $r['ordered_week']);
            $left = $stock - $ordered;
            $mts = $r['mode'] === 'MTS';
            $max = $mts && $r['stock_max'] !== null && $ppc > 0 ? (int) round((float) $r['stock_max'] / $ppc) : null;
            $min = $mts && $r['stock_min'] !== null && $ppc > 0 ? (int) round((float) $r['stock_min'] / $ppc) : null;
            $sold = (int) round((float) $r['sold']);
            $state = $left < 0 ? 'short' : (!$mts ? 'ok' : (!$max ? 'nomax' : ($left > $max ? 'over' : ($min !== null && $left < $min ? 'low' : 'ok'))));
            $row = ['id' => (int) $r['id'], 'item_id' => $r['item_id'] !== null ? (int) $r['item_id'] : null, 'name' => (string) $r['name'], 'ppc' => $ppc ?: null,
                'mode' => $mts ? 'MTS' : 'MTO', 'stock' => $stock, 'ordered' => $ordered, 'ordered_late' => $late, 'ordered_late_free' => $lateFree, 'ordered_later' => $later, 'pallet' => (int) $r['pallet'],
                'left' => $left, 'max' => $max ?: null, 'min' => $min, 'period' => $mts ? $r['stock_period'] : null,
                'sold' => $sold, 'sold_week' => round($sold / self::SOLD_WEEKS, 1),
                'pct' => $max ? (int) round(max(0, $left) / $max * 100) : null,
                // Skala wskaźnika : MTS — stan maks. (i to, co go przekracza) ; MTO — stan albo zamówione.
                'scale' => max($stock, $ordered, $max ?: 0, 1),
                'state' => $state];
            $cats[$r['category']] ??= ['name' => (string) $r['category'], 'rows' => []];
            $cats[$r['category']]['rows'][] = $row;
            foreach (['stock', 'ordered', 'ordered_late', 'ordered_late_free', 'ordered_later', 'pallet', 'left', 'sold'] as $k) $tot[$k] += $row[$k];
            $tot[$mts ? 'mts' : 'mto']++;
        }
        return ['categories' => array_values($cats), 'totals' => $tot, 'sold_weeks' => self::SOLD_WEEKS, 'week_start' => $start, 'week_end' => $end,
            'week_label' => date('d.m', strtotime($start)) . ' – ' . date('d.m', strtotime($end))];
    }

    /**
     * [333] Usunięcie palety (w budowie albo gotowej) : $mode « stock » — kartony wracają do magazynu ; « delete » — kartony
     * usunięte razem z paletą. Paleta wysłana : odmowa. Dziennik : n_pallet_deletion.
     * @return array{cartons:int, mode:string}
     */
    public function deletePallet(int $id, string $mode, ?string $reason, ?int $userId): array
    {
        if (!in_array($mode, ['stock', 'delete'], true)) throw new CustomException('Wybierz : kartony do magazynu albo usuń kartony.', 'errors', 422);
        $p = $this->repo->pallet($id) ?? throw new CustomException('Nie znaleziono palety.', 'errors', 404);
        if (!in_array((int) $p['status'], [1, 2], true)) throw new CustomException('Paleta wysłana — nie można jej usunąć.', 'errors', 409);
        $ids = $this->repo->palletCartonIds($id);
        $detail = array_map(static fn(array $r) => ['product' => (int) $r['id_product'], 'name' => (string) $r['name'], 'made_on' => (string) $r['made_on'], 'cartons' => (int) $r['cartons']],
            $this->repo->composition($id));
        try {
            $this->repo->deletePallet($id, $ids, $mode === 'delete', [
                'id_customer' => (int) $p['id_customer'] ?: null, 'customer' => $p['customer'] ?? null, 'delivery_date' => $p['delivery_date'] ?? null,
                'detail' => json_encode($detail, JSON_UNESCAPED_UNICODE), 'reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null,
                'user' => $userId,
            ]);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'pallet-not-open') throw new CustomException('Paleta została już wysłana albo usunięta.', 'errors', 409);
            throw $e;
        }
        return ['cartons' => count($ids), 'mode' => $mode];
    }

    /** Daty palet : nouveau jour au plus tard N jours après aujourd'hui. */
    public const DATE_CHANGE_MAX_DAYS = 90;

    /**
     * Daty palet : change le jour d'expédition de palettes prêtes (statut 2), une ou plusieurs à la fois.
     * Nouveau jour : d'aujourd'hui à +DATE_CHANGE_MAX_DAYS. Les palettes en préparation, parties ou déjà à ce jour sont ignorées.
     * @return array{changed: int, skipped: int, date: string}
     */
    public function changeDates(array $ids, string $date, ?string $reason, ?int $userId, ?DateTimeImmutable $today = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', array_slice($ids, 0, 200)), static fn(int $i) => $i > 0)));
        if ($ids === []) throw new CustomException('Wybierz palety.', 'errors', 422);
        $error = self::dateError($date, $today ?? new DateTimeImmutable('today'));
        if ($error !== null) throw new CustomException($error, 'errors', 422);
        $reason = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null;
        $changed = $this->repo->changeDate($ids, $date, $reason, $userId);
        return ['changed' => count($changed), 'skipped' => count($ids) - count($changed), 'date' => $date];
    }

    /** Nouveau jour d'expédition refusé : le message, sinon null (AAAA-MM-JJ, d'aujourd'hui à +DATE_CHANGE_MAX_DAYS). */
    public static function dateError(string $date, DateTimeImmutable $today): ?string
    {
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
        if ($d === false || $d->format('Y-m-d') !== $date) return 'Podaj datę (RRRR-MM-DD).';
        if ($d < $today->setTime(0, 0)) return 'Data wysyłki nie może być w przeszłości.';
        if ($d > $today->setTime(0, 0)->modify('+' . self::DATE_CHANGE_MAX_DAYS . ' days')) return 'Najwyżej ' . self::DATE_CHANGE_MAX_DAYS . ' dni naprzód.';
        return null;
    }

    /**
     * Une partie (produit + jour d'étiquette) : palettes et clients, cartons encore au magasin. Sans jour : les derniers
     * jours de fabrication du produit (le plus récent est choisi).
     */
    /** [350] Produkty z kartonami (lista wyboru śledzenia partii). */
    public function traceProducts(): array
    {
        return $this->repo->productsWithCartons();
    }

    public function trace(int $productId, ?string $madeOn = null): ?array
    {
        $name = $this->repo->productName($productId);
        if ($name === null) return null;
        $days = array_map(static fn(array $d) => [
            'made_on' => (string) $d['made_on'], 'cartons' => (int) $d['cartons'], 'in_store' => (int) $d['in_store'],
            'on_pallet' => (int) $d['on_pallet'], 'shipped' => (int) $d['shipped'], 'expires' => self::date($d['expires']),
        ], $this->repo->lotDays($productId));
        $byDay = array_column($days, null, 'made_on');
        if ($madeOn === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $madeOn)) $madeOn = $days[0]['made_on'] ?? null;
        $day = $madeOn !== null ? ($byDay[$madeOn] ?? null) : null;

        $pallets = [];
        if ($day !== null) {
            $pallets = array_map(fn(array $p) => $this->card($p) + ['lot_cartons' => (int) $p['cartons']], $this->repo->lotPallets($productId, $madeOn));
            $deps = [];
            foreach ($this->repo->departures(array_map(static fn($p) => [$p['delivery_date'], $p['id_customer']], $pallets)) as $d) {
                $deps[$d['ship_date'] . '|' . $d['id_customer']] = $d;
            }
            foreach ($pallets as &$p) {
                $d = $deps[$p['delivery_date'] . '|' . $p['id_customer']] ?? null;
                $p['left_at'] = $d['left_at'] ?? null;
                $p['delivered_at'] = $d['delivered_at'] ?? null;
            }
            unset($p);
        }
        $customers = [];
        foreach ($pallets as $p) if ($p['status'] === 3) $customers[$p['id_customer']] = $p['customer'];
        return [
            'id_product' => $productId,
            'name' => $name,
            'made_on' => $madeOn,
            'day' => $day,
            'days' => $days,
            'pallets' => $pallets,
            'customers' => array_values($customers),
        ];
    }

    /** Palettes parties sur SHIPPED_DAYS jours : par jour, clients, camion et heure de départ. */
    private function shipped(DateTimeImmutable $today, ?string $client): array
    {
        $rows = $this->repo->shippedSince($today->modify('-' . self::SHIPPED_DAYS . ' days')->format('Y-m-d'), $client);
        $deps = [];
        foreach ($this->repo->departures(array_map(static fn($r) => [$r['delivery_date'], $r['id_customer']], $rows)) as $d) {
            $deps[$d['ship_date'] . '|' . $d['id_customer']] = $d;
        }
        $days = [];
        foreach ($rows as $r) {
            $day = (string) $r['delivery_date'];
            $d = $deps[$day . '|' . $r['id_customer']] ?? null;
            $days[$day] ??= ['date' => $day, 'pallets' => 0, 'customers' => [], 'vehicles' => [], 'left_at' => null];
            $days[$day]['pallets'] += (int) $r['pallets'];
            $days[$day]['customers'][] = ['name' => (string) ($r['customer'] ?? '—'), 'pallets' => (int) $r['pallets'], 'delivered_at' => $d['delivered_at'] ?? null];
            if (!empty($d['vehicle'])) $days[$day]['vehicles'][$d['vehicle']] = true;
            if (!empty($d['left_at']) && ($days[$day]['left_at'] === null || $d['left_at'] < $days[$day]['left_at'])) $days[$day]['left_at'] = $d['left_at'];
        }
        foreach ($days as &$d) $d['vehicles'] = array_keys($d['vehicles']);
        unset($d);
        $all = array_values($days);
        return [
            'total' => (int) array_sum(array_column($all, 'pallets')),
            'customers' => count(array_unique(array_column($rows, 'id_customer'))),
            'days' => array_slice($all, 0, self::SHIPPED_DATES),
            'more' => max(0, count($all) - self::SHIPPED_DATES),
            'since' => $today->modify('-' . self::SHIPPED_DAYS . ' days')->format('Y-m-d'),
        ];
    }

    /**
     * Gotowe do wysyłki — liste à imprimer : les palettes prêtes (statut 2) avec leur composition (produit, cartons,
     * partie, date limite), la commande du jour et le camion prévu s'il est connu.
     * $client : même filtre que la recherche de la page ; $day (AAAA-MM-JJ) : un seul jour d'expédition ;
     * $by : « day » (par jour, puis client) ou « client » (par client, puis jour) ;
     * $all : aussi les palettes en préparation (statut 1), toutes les palettes encore chez nous avec leur composition.
     */
    public function readyForPrint(?string $client = null, ?string $day = null, string $by = 'day', bool $all = false): array
    {
        $ready = array_values(array_filter($this->repo->openPallets($client), static fn($p) => $all || (int) $p['status'] === 2));
        $allDays = array_values(array_unique(array_map(static fn($p) => substr((string) $p['delivery_date'], 0, 10), $ready)));
        sort($allDays);
        if ($day !== null) $ready = array_values(array_filter($ready, static fn($p) => substr((string) $p['delivery_date'], 0, 10) === $day));
        $cards = $this->withOrders(array_map([$this, 'card'], $ready));
        $compositions = [];
        foreach ($cards as $c) $compositions[$c['id']] = $this->repo->composition($c['id']);
        $pairs = [];
        foreach ($cards as $c) $pairs[substr($c['delivery_date'], 0, 10) . '|' . $c['id_customer']] = [substr($c['delivery_date'], 0, 10), $c['id_customer']];
        $print = self::readyGroups($cards, $compositions, $this->repo->departures(array_values($pairs)), $by);
        return $print + ['all_days' => $allDays, 'day' => $day, 'client' => $client, 'all' => $all,
            'building' => count(array_filter($cards, static fn($c) => (int) $c['status'] === 1))];
    }

    /**
     * Regroupement de la liste à imprimer (sans base). $by = « day » : sections par jour (ordre des dates), groupes par
     * client (ordre alphabétique) ; « client » : sections par client, groupes par jour. Palettes par numéro.
     * Section : key, date (jour ou null), name (client ou null), pallets, cartons, groups. Groupe : date, name, vehicle
     * (camion du jour pour ce client), orders, pallets (cartes + lines), cartons.
     * @param list<array> $cards cartes de palettes (card + withOrders) ; $compositions id palette → lignes de composition() ;
     *        $departures lignes de departures() (ship_date, id_customer, vehicle)
     */
    public static function readyGroups(array $cards, array $compositions, array $departures, string $by = 'day'): array
    {
        $by = $by === 'client' ? 'client' : 'day';
        $vehicles = [];
        foreach ($departures as $d) {
            if (!empty($d['vehicle'])) $vehicles[substr((string) $d['ship_date'], 0, 10) . '|' . (int) $d['id_customer']] = (string) $d['vehicle'];
        }
        $sections = [];
        foreach ($cards as $c) {
            $date = substr($c['delivery_date'], 0, 10);
            $c['lines'] = array_map(static fn(array $r) => [
                'name' => (string) $r['name'], 'cartons' => (int) $r['cartons'],
                'made_on' => self::date($r['made_on'] ?? null), 'expires' => self::date($r['expires'] ?? null),
            ], $compositions[$c['id']] ?? []);
            [$sKey, $gKey] = $by === 'day' ? [$date, (string) $c['id_customer']] : [(string) $c['id_customer'], $date];
            $sections[$sKey] ??= ['key' => $sKey, 'date' => $by === 'day' ? $date : null, 'name' => $by === 'client' ? $c['customer'] : null,
                'pallets' => 0, 'cartons' => 0, 'groups' => []];
            $g = &$sections[$sKey]['groups'][$gKey];
            $g ??= ['date' => $date, 'name' => $c['customer'], 'vehicle' => $vehicles[$date . '|' . $c['id_customer']] ?? null, 'orders' => [], 'pallets' => [], 'cartons' => 0];
            $g['pallets'][] = $c;
            $g['cartons'] += $c['cartons'];
            $g['orders'] = array_values(array_unique(array_merge($g['orders'], $c['orders'] ?? [])));
            unset($g);
            $sections[$sKey]['pallets']++;
            $sections[$sKey]['cartons'] += $c['cartons'];
        }
        $byDate = static fn($a, $b) => strcmp((string) $a['date'], (string) $b['date']);
        $byName = static fn($a, $b) => strcasecmp((string) $a['name'], (string) $b['name']);
        foreach ($sections as &$s) {
            foreach ($s['groups'] as &$g) usort($g['pallets'], static fn($a, $b) => $a['id'] <=> $b['id']);
            unset($g);
            $s['groups'] = array_values($s['groups']);
            usort($s['groups'], $by === 'day' ? $byName : $byDate);
        }
        unset($s);
        $sections = array_values($sections);
        usort($sections, $by === 'day' ? $byDate : $byName);
        return [
            'by' => $by,
            'sections' => $sections,
            'pallets' => (int) array_sum(array_column($sections, 'pallets')),
            'cartons' => (int) array_sum(array_column($sections, 'cartons')),
        ];
    }

    /**
     * Daty palet : ordre de la liste. « date » : jour d'expédition, puis client ; « client » : client, puis jour.
     * Palette par numéro en dernier. $desc inverse la première clé seulement (la seconde reste croissante).
     */
    public static function sortReady(array $cards, string $sort, bool $desc = false): array
    {
        $day = static fn($c) => substr((string) $c['delivery_date'], 0, 10);
        usort($cards, static function ($a, $b) use ($sort, $desc, $day) {
            $d = strcmp($day($a), $day($b));
            $n = strcasecmp((string) $a['customer'], (string) $b['customer']);
            [$first, $second] = $sort === 'client' ? [$n, $d] : [$d, $n];
            return ($desc ? -$first : $first) ?: $second ?: ((int) $a['id'] <=> (int) $b['id']);
        });
        return $cards;
    }

    /** Carte d'une palette (colonnes, suivi de partie). */
    /** [346] Winieta palety : zamówienie(a) klienta na dzień wysyłki palety (puste = brak zamówienia). */
    private function withOrders(array $cards): array
    {
        $map = $this->repo->ordersForPallets(array_map(fn($c) => [$c['id_customer'], substr($c['delivery_date'], 0, 10)], $cards));
        foreach ($cards as &$c) $c['orders'] = $map[$c['id_customer'] . '|' . substr($c['delivery_date'], 0, 10)] ?? [];
        unset($c);
        return $cards;
    }

    private function card(array $p): array
    {
        $status = (int) $p['status'];
        return [
            'id' => (int) $p['id_palet'],
            'code' => 'P-' . (int) $p['id_palet'],
            'status' => $status,
            'state' => [1 => 'w budowie', 2 => 'gotowa', 3 => 'wysłana'][$status] ?? 'nieznany',
            'delivery_date' => (string) $p['delivery_date'],
            'id_customer' => (int) $p['id_customer'],
            'customer' => (string) ($p['customer'] ?? '—'),
            'cartons' => (int) ($p['cartons'] ?? 0),
            'products' => (int) ($p['products'] ?? 0),
            'first_at' => $p['first_at'] ?? null,
            'last_at' => $p['last_at'] ?? null,
        ];
    }

    /** Couches : les LAYERS produits les plus nombreux, puis « N innych » ; hauteur proportionnelle aux cartons. */
    public static function layers(array $lines): array
    {
        $byProduct = [];
        foreach ($lines as $l) {
            $byProduct[$l['id_product']] ??= ['name' => $l['name'], 'cartons' => 0];
            $byProduct[$l['id_product']]['cartons'] += $l['cartons'];
        }
        usort($byProduct, static fn($a, $b) => $b['cartons'] <=> $a['cartons'] ?: strcmp($a['name'], $b['name']));
        $top = array_slice($byProduct, 0, self::LAYERS);
        $rest = array_slice($byProduct, self::LAYERS);
        if ($rest) $top[] = ['name' => count($rest) . ' innych', 'cartons' => (int) array_sum(array_column($rest, 'cartons')), 'other' => true];
        $total = max(1, (int) array_sum(array_column($top, 'cartons')));
        foreach ($top as &$t) $t['pct'] = round($t['cartons'] / $total * 100, 1);
        return $top;
    }

    /**
     * Recherche : « P-123 » ou un numéro → palette ; un texte → filtre client des colonnes de palettes.
     * @return array{0: ?int, 1: ?string}
     */
    private function readQuery(string $q, ?int $palletId): array
    {
        $q = trim($q);
        if (preg_match('/^(?:p-?\s*)?(\d+)$/i', $q, $m)) return [(int) $m[1], null];
        return [$palletId, $q !== '' ? $q : null];
    }

    private static function date(mixed $d): ?string
    {
        $d = (string) $d;
        return $d === '' || str_starts_with($d, '2000-01-01') ? null : substr($d, 0, 10);
    }
}
