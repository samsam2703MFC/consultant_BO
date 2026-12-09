<?php

declare(strict_types=1);

namespace Marketing\Service;

use Marketing\Repository\CatalogueOrderConditionsRepository;
use Marketing\Repository\ShopOrderFormRepository;

/**
 * Le bon de commande d'un catalogue imprimé (maquette F, validée le 25/11/2026) : une feuille A4 (une seconde quand le
 * contenu déborde), FR ou NL, pour la version générale ou celle d'une boutique.
 *
 * Son contenu est EXACTEMENT celui du document du catalogue (`CatalogueService::document`) : rien n'est ressaisi ni
 * inventé. Les catégories sont les pages produits, dans leur ordre (deux pages au même titre font une catégorie, « pages
 * 3–4 ») ; les produits sont ceux que le catalogue imprime, à son prix (celui de la version), avec la remise programmée
 * qui le barre et sa période ; les offres (bundles, « 2+1 »…) sont les vignettes du catalogue, avec leur contenu et leur
 * période « du … au … » ; la disponibilité de chaque catégorie est son pied de page.
 *
 * Ce que le catalogue ne dit pas, la boutique le règle une fois dans son dashboard (`mar_catalogue_order_conditions`) :
 * délai minimum (jamais plus court que celui du catalogue : le pied de chaque catégorie imprime le plus long des deux),
 * acompte, dates limites des fêtes, retrait, livraison, mention libre. Rien de réglé, ou la version générale : le cadre
 * des conditions s'imprime vide, à remplir à la main — le bon n'est jamais bloqué.
 *
 * Le bon de la boutique (v1.26, 29/11/2026, Sam : « une entrée dans le rail : le franchisé choisit lui-même une ou deux
 * langues, quels produits (du webshop), et toutes les données variables (heure de retrait…) ; avec le logo de la boutique,
 * code QR vers son webshop obligatoire ») : hors de tout catalogue, les produits de son webshop qu'elle coche
 * (`mar_shop_order_form`), composés comme un catalogue de la boutique (une page « liste » par catégorie, jamais gardée) ;
 * ses jours et heures de retrait, son téléphone et son e-mail pour commander, l'adresse de son webshop (le QR) vont dans
 * ses conditions, pour tous ses bons. Un bon sans QR le dit (`ORDER_FORM_NO_QR`).
 */
final class CatalogueOrderFormService
{
    public const LEAD_UNITS = ['hours', 'days'];
    private const LEAD_MAX = ['hours' => 720, 'days' => 60];
    private const DEADLINES_MAX = 10;
    private const NOTE_MAX = 160;
    private const RADIUS_MAX = 200;
    private const FEE_MAX = 100_000;
    private const SLOTS_MAX = 10;
    private const PRODUCTS_MAX = 300;
    private const TITLE_MAX = 120;
    /** Un bon de la boutique : 12 pages intérieures au plus (16 pages). */
    private const SHOP_FORM_PAGES_MAX = 12;
    /** Produits par page « liste » (12 cases) : deux cases gardées pour les offres de la catégorie (bundles…). */
    private const SHOP_FORM_PER_PAGE = 10;

    public function __construct(
        private readonly CatalogueService $catalogues = new CatalogueService(),
        private readonly CatalogueOrderConditionsRepository $conditions = new CatalogueOrderConditionsRepository(),
        private readonly ShopOrderFormRepository $shopForms = new ShopOrderFormRepository(),
    ) {
    }

    // ---------------------------------------------------------------------------------------------
    // Les conditions d'une boutique
    // ---------------------------------------------------------------------------------------------

    /** Les conditions de la boutique ; `configured: false` et des valeurs vides si elle n'a rien réglé. @return array<string,mixed> */
    public function conditionsOf(int $shopId): array
    {
        $row = $this->conditions->find($shopId);

        return $row === null ? self::emptyConditions($shopId) : self::conditionsOut($row);
    }

    /** @return array{items: list<array<string,mixed>>, total:int} */
    public function conditionsPage(int $page, int $perPage): array
    {
        $result = $this->conditions->page($page, $perPage);

        return ['items' => array_map(self::conditionsOut(...), $result['items']), 'total' => $result['total']];
    }

    /**
     * Enregistre les conditions de la boutique (elles valent pour tous ses bons). Le corps entier, validé ; un champ
     * absent prend sa valeur vide. 422 au moindre champ illisible : rien n'est écrit.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function saveConditions(int $shopId, array $input): array
    {
        $c = $this->validConditions($shopId, $input);
        $this->conditions->save($shopId, $c);

        return $this->conditionsOf($shopId);
    }

    /**
     * Les conditions validées (le corps entier ; un champ absent prend sa valeur vide), sans rien écrire : pour les
     * enregistrer, ou pour l'aperçu d'un bon pas encore enregistré. 422 au moindre champ illisible.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function validConditions(int $shopId, array $input): array
    {
        $errors = [];
        foreach (array_keys($input) as $key) {
            if (!in_array($key, ['minDelay', 'depositPct', 'holidayDeadlines', 'pickup', 'delivery', 'note', 'pickupSlots', 'contact', 'webshopUrl'], true)) {
                $errors[] = ['field' => (string) $key, 'message' => 'Champ inconnu.'];
            }
        }
        $c = self::emptyConditions($shopId);

        $delay = $input['minDelay'] ?? null;
        if ($delay !== null) {
            if (!is_array($delay) || array_diff(array_keys($delay), ['value', 'unit']) !== []) {
                $errors[] = ['field' => 'minDelay', 'message' => '{value, unit} ou null.'];
            } elseif (!in_array($delay['unit'] ?? null, self::LEAD_UNITS, true)) {
                $errors[] = ['field' => 'minDelay.unit', 'message' => 'hours ou days.'];
            } elseif (!is_int($delay['value'] ?? null) || $delay['value'] < 1 || $delay['value'] > self::LEAD_MAX[$delay['unit']]) {
                $errors[] = ['field' => 'minDelay.value', 'message' => sprintf('Entier de 1 à %d.', self::LEAD_MAX[$delay['unit']])];
            } else {
                $c['minDelay'] = ['value' => $delay['value'], 'unit' => $delay['unit']];
            }
        }

        $deposit = $input['depositPct'] ?? null;
        if ($deposit !== null) {
            if (!is_int($deposit) || $deposit < 0 || $deposit > 100) {
                $errors[] = ['field' => 'depositPct', 'message' => 'Entier de 0 à 100, ou null.'];
            } else {
                $c['depositPct'] = $deposit;
            }
        }

        $deadlines = $input['holidayDeadlines'] ?? [];
        if (!is_array($deadlines) || !array_is_list($deadlines) || count($deadlines) > self::DEADLINES_MAX) {
            $errors[] = ['field' => 'holidayDeadlines', 'message' => sprintf('Liste de %d dates au plus.', self::DEADLINES_MAX)];
        } else {
            foreach ($deadlines as $i => $d) {
                $field = 'holidayDeadlines[' . $i . ']';
                if (!is_array($d) || array_diff(array_keys($d), ['for', 'until']) !== []) {
                    $errors[] = ['field' => $field, 'message' => '{for, until} attendu.'];
                    continue;
                }
                $for = self::date($d['for'] ?? null);
                $until = self::date($d['until'] ?? null);
                if ($for === null) {
                    $errors[] = ['field' => $field . '.for', 'message' => 'Date AAAA-MM-JJ attendue.'];
                } elseif ($until === null) {
                    $errors[] = ['field' => $field . '.until', 'message' => 'Date AAAA-MM-JJ attendue.'];
                } elseif ($until > $for) {
                    $errors[] = ['field' => $field . '.until', 'message' => 'Le dernier jour de commande vient avant (ou le jour même de) la date de la fête.'];
                } else {
                    $c['holidayDeadlines'][] = ['for' => $for, 'until' => $until];
                }
            }
            usort($c['holidayDeadlines'], static fn (array $a, array $b): int => [$a['for'], $a['until']] <=> [$b['for'], $b['until']]);
        }

        $pickup = $input['pickup'] ?? true;
        if (!is_bool($pickup)) {
            $errors[] = ['field' => 'pickup', 'message' => 'Booléen attendu.'];
        } else {
            $c['pickup'] = $pickup;
        }

        $delivery = $input['delivery'] ?? null;
        if ($delivery !== null) {
            if (!is_array($delivery) || array_diff(array_keys($delivery), ['enabled', 'radiusKm', 'feeCents']) !== []) {
                $errors[] = ['field' => 'delivery', 'message' => '{enabled, radiusKm, feeCents} attendu.'];
            } elseif (!is_bool($delivery['enabled'] ?? null)) {
                $errors[] = ['field' => 'delivery.enabled', 'message' => 'Booléen attendu.'];
            } else {
                $radius = $delivery['radiusKm'] ?? null;
                $fee = $delivery['feeCents'] ?? null;
                if ($radius !== null && (!is_int($radius) || $radius < 1 || $radius > self::RADIUS_MAX)) {
                    $errors[] = ['field' => 'delivery.radiusKm', 'message' => sprintf('Entier de 1 à %d, ou null.', self::RADIUS_MAX)];
                } elseif ($fee !== null && (!is_int($fee) || $fee < 0 || $fee > self::FEE_MAX)) {
                    $errors[] = ['field' => 'delivery.feeCents', 'message' => 'Montant en centimes (0 à 100 000), ou null.'];
                } else {
                    $c['delivery'] = ['enabled' => $delivery['enabled'], 'radiusKm' => $delivery['enabled'] ? $radius : null, 'feeCents' => $delivery['enabled'] ? $fee : null];
                }
            }
        }
        if (!$c['pickup'] && !$c['delivery']['enabled'] && !array_filter($errors, static fn (array $e): bool => in_array($e['field'], ['pickup', 'delivery', 'delivery.enabled'], true))) {
            $errors[] = ['field' => 'pickup', 'message' => 'Le retrait ou la livraison, au moins l’un des deux.'];
        }

        $note = $input['note'] ?? ['fr' => '', 'nl' => ''];
        if (!is_array($note) || array_diff(array_keys($note), ['fr', 'nl']) !== []) {
            $errors[] = ['field' => 'note', 'message' => '{fr, nl} attendu.'];
        } else {
            foreach (['fr', 'nl'] as $l) {
                $text = $note[$l] ?? '';
                if (!is_string($text) || mb_strlen(trim($text)) > self::NOTE_MAX || preg_match('/[\r\n]/', $text) === 1) {
                    $errors[] = ['field' => 'note.' . $l, 'message' => sprintf('Une ligne, %d caractères au plus.', self::NOTE_MAX)];
                } else {
                    $c['note'][$l] = trim($text);
                }
            }
        }

        // Les jours de retrait et leurs heures (29/11/2026) : la date, de, à.
        $slots = $input['pickupSlots'] ?? [];
        if (!is_array($slots) || !array_is_list($slots) || count($slots) > self::SLOTS_MAX) {
            $errors[] = ['field' => 'pickupSlots', 'message' => sprintf('Liste de %d jours au plus.', self::SLOTS_MAX)];
        } else {
            foreach ($slots as $i => $p) {
                $field = 'pickupSlots[' . $i . ']';
                if (!is_array($p) || array_diff(array_keys($p), ['date', 'from', 'to']) !== []) {
                    $errors[] = ['field' => $field, 'message' => '{date, from, to} attendu.'];
                    continue;
                }
                $date = self::date($p['date'] ?? null);
                $from = self::hour($p['from'] ?? null);
                $to = self::hour($p['to'] ?? null);
                if ($date === null) {
                    $errors[] = ['field' => $field . '.date', 'message' => 'Date AAAA-MM-JJ attendue.'];
                } elseif ($from === null) {
                    $errors[] = ['field' => $field . '.from', 'message' => 'Heure HH:MM attendue.'];
                } elseif ($to === null || $to <= $from) {
                    $errors[] = ['field' => $field . '.to', 'message' => 'Heure HH:MM attendue, après celle du début.'];
                } else {
                    $c['pickupSlots'][] = ['date' => $date, 'from' => $from, 'to' => $to];
                }
            }
            usort($c['pickupSlots'], static fn (array $a, array $b): int => [$a['date'], $a['from']] <=> [$b['date'], $b['from']]);
        }

        $contact = $input['contact'] ?? ['phone' => '', 'email' => ''];
        if (!is_array($contact) || array_diff(array_keys($contact), ['phone', 'email']) !== []) {
            $errors[] = ['field' => 'contact', 'message' => '{phone, email} attendu.'];
        } else {
            $phone = $contact['phone'] ?? '';
            $email = $contact['email'] ?? '';
            if (!is_string($phone) || mb_strlen(trim($phone)) > 40 || (trim($phone) !== '' && preg_match('/^\+?[0-9 .\/()-]{6,}$/', trim($phone)) !== 1)) {
                $errors[] = ['field' => 'contact.phone', 'message' => 'Numéro de téléphone (chiffres, espaces, + . / - ( )), 40 caractères au plus.'];
            } else {
                $c['contact']['phone'] = trim($phone);
            }
            if (!is_string($email) || mb_strlen(trim($email)) > 160 || (trim($email) !== '' && filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false)) {
                $errors[] = ['field' => 'contact.email', 'message' => 'Adresse e-mail, 160 caractères au plus.'];
            } else {
                $c['contact']['email'] = trim($email);
            }
        }

        $webshop = $input['webshopUrl'] ?? '';
        if (!is_string($webshop) || mb_strlen(trim($webshop)) > 300 || (trim($webshop) !== '' && preg_match('#^https?://[^\s/]+\.[^\s]+$#i', trim($webshop)) !== 1)) {
            $errors[] = ['field' => 'webshopUrl', 'message' => 'Adresse http(s) du webshop de la boutique (le QR du bon), 300 caractères au plus.'];
        } else {
            $c['webshopUrl'] = trim($webshop);
        }

        if ($errors !== []) {
            throw new CatalogueError('VALIDATION_FAILED', 'Conditions du bon de commande invalides.', 422, $errors);
        }

        return $c;
    }

    /** @return array<string,mixed> */
    private static function emptyConditions(int $shopId): array
    {
        return [
            'shopId'           => $shopId,
            'configured'       => false,
            'minDelay'         => null,
            'depositPct'       => null,
            'holidayDeadlines' => [],
            'pickup'           => true,
            'delivery'         => ['enabled' => false, 'radiusKm' => null, 'feeCents' => null],
            'note'             => ['fr' => '', 'nl' => ''],
            'pickupSlots'      => [],
            'contact'          => ['phone' => '', 'email' => ''],
            'webshopUrl'       => '',
            'updatedAt'        => null,
        ];
    }

    /** La forme publique d'une ligne : toujours les mêmes clés, dans le même ordre. @param array<string,mixed> $row @return array<string,mixed> */
    private static function conditionsOut(array $row): array
    {
        return [
            'shopId'           => $row['shopId'],
            'configured'       => true,
            'minDelay'         => $row['minDelay'],
            'depositPct'       => $row['depositPct'],
            'holidayDeadlines' => $row['holidayDeadlines'],
            'pickup'           => $row['pickup'],
            'delivery'         => $row['delivery'],
            'note'             => $row['note'],
            'pickupSlots'      => $row['pickupSlots'] ?? [],
            'contact'          => $row['contact'] ?? ['phone' => '', 'email' => ''],
            'webshopUrl'       => $row['webshopUrl'] ?? '',
            'updatedAt'        => gmdate('Y-m-d\TH:i:s\Z', (int) strtotime((string) $row['updatedAt'])),
        ];
    }

    /** « 7:00 », « 07:00 » → « 07:00 » ; null sinon. */
    private static function hour(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($value), $m) !== 1) {
            return null;
        }

        return sprintf('%02d:%s', (int) $m[1], $m[2]);
    }

    private static function date(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $value;
    }

    // ---------------------------------------------------------------------------------------------
    // Le bon
    // ---------------------------------------------------------------------------------------------

    /**
     * Le bon de commande d'une version d'un catalogue : la marque (`$versionShopId` : null = générale), ou une boutique
     * qui imprime le sien ou celui de la marque reçu (`$document` déjà composé pour elle).
     *
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function forVersion(array $row, ?int $versionShopId, string $lang, ?array $document = null): array
    {
        $doc = $document ?? $this->catalogues->document($row, $versionShopId, $lang);
        $shopId = $doc['version']['shop']['id'] ?? null;
        $conditions = $shopId !== null ? $this->conditions->find((int) $shopId) : null;

        return self::compose($doc, $this->catalogues->leadHours(), $conditions, $lang, $row);
    }

    /**
     * La composition, sans base ni réseau : le document du catalogue, le délai de chaque produit, les conditions de la
     * boutique (null : aucune). Toutes les clés dans un ordre fixe.
     *
     * @param array<string,mixed> $doc
     * @param array<int, ?int> $leadHours
     * @param array<string,mixed>|null $conditions
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function compose(array $doc, array $leadHours, ?array $conditions, string $lang, array $row = []): array
    {
        $nl = $lang === 'nl';
        $shopHours = null;
        if ($conditions !== null && $conditions['minDelay'] !== null) {
            $shopHours = $conditions['minDelay']['value'] * ($conditions['minDelay']['unit'] === 'days' ? 24 : 1);
        }

        $sections = [];
        $byTitle = [];
        $offers = [];
        $seenProducts = [];
        $back = null;
        foreach ($doc['pages'] as $i => $page) {
            $no = $i + 1;
            if (($page['kind'] ?? '') === 'back') {
                $back = $page;
            }
            if (!in_array($page['kind'] ?? '', ['products', 'presentation'], true) || ($page['products'] ?? []) === []) {
                continue;
            }
            $title = (string) $page['title'];
            if (($page['kind'] ?? '') === 'products' && ($page['gammeTitle'] ?? null) !== null && $page['gammeTitle'] !== '' && $page['gammeTitle'] !== $title) {
                $title = $page['gammeTitle'] . ' — ' . $title;
            }
            $key = mb_strtolower($title);
            foreach ($page['products'] as $item) {
                if (($item['kind'] ?? 'product') === 'offer') {
                    $id = (string) $item['id'];
                    if (!isset($offers[$id])) {
                        $offers[$id] = self::offerLine($item, $nl);
                    }
                    if (!in_array($no, $offers[$id]['pages'], true)) {
                        $offers[$id]['pages'][] = $no;
                    }
                    continue;
                }
                $pid = (int) $item['id'];
                if (isset($seenProducts[$pid])) {
                    continue;
                }
                $seenProducts[$pid] = true;
                if (!isset($byTitle[$key])) {
                    $byTitle[$key] = count($sections);
                    $sections[] = ['title' => $title, 'pages' => [], 'items' => [], 'footers' => [], 'lead' => null];
                }
                $s = &$sections[$byTitle[$key]];
                $s['items'][] = self::productLine($item, $nl);
                $lead = $leadHours[$pid] ?? null;
                if ($lead !== null && ($s['lead'] === null || $lead > $s['lead'])) {
                    $s['lead'] = $lead;
                }
                if (!in_array($no, $s['pages'], true)) {
                    $s['pages'][] = $no;
                }
                $footer = $page['availabilityFooter'] ?? null;
                if (is_string($footer) && $footer !== '' && !in_array($footer, $s['footers'], true)) {
                    $s['footers'][] = $footer;
                }
                unset($s);
            }
        }

        $categories = [];
        foreach ($sections as $s) {
            $categories[] = [
                'title'  => $s['title'],
                'pages'  => $s['pages'],
                'items'  => $s['items'],
                'footer' => self::footer($s['footers'], $s['lead'], $shopHours, $conditions['minDelay'] ?? null, $nl),
                'delay'  => self::delay($s['lead'], $shopHours, $conditions['minDelay'] ?? null, $nl),
            ];
        }
        $offerList = array_values($offers);
        $allPages = [];
        foreach ($categories as $c) {
            $allPages = array_merge($allPages, $c['pages']);
        }
        foreach ($offerList as $o) {
            $allPages = array_merge($allPages, $o['pages']);
        }
        $allPages = array_values(array_unique($allPages));
        sort($allPages);

        $shop = $doc['version']['shop'] ?? null;
        $qr = null;
        if ($back !== null && ($back['qrUrl'] ?? null) !== null) {
            $qr = [
                'url'   => (string) $back['qrUrl'],
                'host'  => $back['host'] ?? null,
                'label' => $nl ? 'Online bestellen' : 'Commander en ligne',
                'sub'   => $shop !== null ? ($nl ? 'De webshop van ' : 'Le webshop de ') . $shop['name'] : (string) ($back['host'] ?? ''),
            ];
        }

        // Le webshop réglé par la boutique (29/11/2026) : le QR du bon y mène, avant celui de la charte.
        $ownWebshop = trim((string) ($conditions['webshopUrl'] ?? ''));
        if ($ownWebshop !== '') {
            $host = (string) (parse_url($ownWebshop, PHP_URL_HOST) ?? '');
            $qr = [
                'url'   => $ownWebshop,
                'host'  => $host !== '' ? preg_replace('/^www\./', '', $host) : null,
                'label' => $nl ? 'Online bestellen' : 'Commander en ligne',
                'sub'   => $shop !== null ? ($nl ? 'De webshop van ' : 'Le webshop de ') . $shop['name'] : ($host !== '' ? $host : $ownWebshop),
            ];
        }
        $warnings = $doc['warnings'] ?? [];
        if ($qr === null) {
            $warnings[] = ['code' => 'ORDER_FORM_NO_QR', 'message' => $nl
                ? 'Geen QR naar de webshop: vul het adres van de webshop van de winkel in (Bestelbon › Afhalen en bestellen).'
                : 'Pas de QR vers le webshop : indiquez l’adresse du webshop de la boutique (Bon de commande › Retrait et commande).'];
        }

        $productCount = 0;
        $catalogueLead = null;
        foreach ($categories as $c) {
            $productCount += count($c['items']);
        }
        foreach ($sections as $s) {
            if ($s['lead'] !== null && ($catalogueLead === null || $s['lead'] > $catalogueLead)) {
                $catalogueLead = $s['lead'];
            }
        }
        $today = date('d/m/Y');

        return [
            'catalogue'  => ['id' => (int) $doc['catalogue']['id'], 'title' => (string) $doc['catalogue']['title'], 'format' => (string) $doc['catalogue']['format']],
            'version'    => ['lang' => $lang, 'shop' => $shop === null ? null : [
                'id'           => (int) $shop['id'],
                'name'         => (string) $shop['name'],
                'address'      => (string) ($shop['address'] ?? ''),
                'phone'        => (string) ($shop['phone'] ?? ''),
                'hours'        => (string) ($shop['hours'] ?? ''),
                'holidayHours' => (string) ($shop['holidayHours'] ?? ''),
            ]],
            'charter'    => ['logoUrl' => $doc['charter']['logoUrl'] ?? null, 'colors' => $doc['charter']['colors']],
            'qr'         => $qr,
            'categories' => $categories,
            'offers'     => $offerList,
            // Le plus long délai du catalogue (heures) : celui sous lequel le délai de la boutique ne descend pas.
            'counts'     => ['products' => $productCount, 'offers' => count($offerList), 'catalogueLeadHours' => $catalogueLead],
            'pages'      => $allPages,
            'conditions' => self::conditionsBlock($shop, $conditions, $nl),
            'labels'     => self::labels($nl, $shop, $conditions, $today, $doc, $allPages),
            'warnings'   => $warnings,
        ];
    }

    // ---------------------------------------------------------------------------------------------
    // Le bon de la boutique (v1.26) : les produits de son webshop, hors de tout catalogue
    // ---------------------------------------------------------------------------------------------

    /**
     * Le bon de la boutique : son titre, ses langues, ses produits, avec ou sans leur description (v1.32 ; par défaut :
     * avec) — `configured: false` s'il n'est pas réglé.
     *
     * @return array<string,mixed>
     */
    public function shopForm(array $shop): array
    {
        $f = $this->shopForms->find($shop['id']);

        return [
            'shopId'     => $shop['id'],
            'configured' => $f !== null,
            'title'      => $f['title'] ?? '',
            'langs'      => $f['langs'] ?? ['fr'],
            'products'   => $f['products'] ?? [],
            'descriptions' => $f['descriptions'] ?? true,
            'updatedAt'  => $f !== null ? gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($f['updatedAt'])) : null,
        ];
    }

    /**
     * Enregistre le bon de la boutique `{title, langs, products, descriptions?}` (le corps entier ; idempotent ;
     * `descriptions` absent : avec). Les produits : ceux de SON webshop (un produit qu'elle ne vend pas : 422
     * `products[i]`), sans doublon, dans l'ordre donné.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function saveShopForm(array $shop, array $input): array
    {
        $form = $this->validShopForm($shop, $input, ['title', 'langs', 'products', 'descriptions']);
        $this->shopForms->save($shop['id'], $form['title'], $form['langs'], $form['products'], $form['descriptions']);

        return $this->shopForm($shop);
    }

    /**
     * Le bon de la boutique validé `{title, langs, products, descriptions}`, sans rien écrire (pour l'enregistrer, ou pour
     * l'aperçu).
     *
     * @param array<string,mixed> $input
     * @param list<string> $keys les champs admis dans le corps
     * @return array{title:string, langs:list<string>, products:list<int>, descriptions:bool}
     */
    private function validShopForm(array $shop, array $input, array $keys): array
    {
        $errors = [];
        foreach (array_keys($input) as $key) {
            if (!in_array($key, $keys, true)) {
                $errors[] = ['field' => (string) $key, 'message' => 'Champ inconnu.'];
            }
        }
        $title = $input['title'] ?? '';
        if (!is_string($title) || mb_strlen(trim($title)) > self::TITLE_MAX || preg_match('/[\r\n]/', $title) === 1) {
            $errors[] = ['field' => 'title', 'message' => sprintf('Une ligne, %d caractères au plus.', self::TITLE_MAX)];
            $title = '';
        }
        $langs = $input['langs'] ?? ['fr'];
        if (!is_array($langs) || !array_is_list($langs) || $langs === [] || array_diff($langs, CatalogueService::LANGS) !== [] || count(array_unique($langs)) !== count($langs)) {
            $errors[] = ['field' => 'langs', 'message' => 'Une ou deux langues : fr, nl.'];
            $langs = ['fr'];
        }
        $descriptions = $input['descriptions'] ?? true;
        if (!is_bool($descriptions)) {
            $errors[] = ['field' => 'descriptions', 'message' => 'true (la description du webshop sous chaque produit) ou false.'];
            $descriptions = true;
        }
        $products = $input['products'] ?? [];
        $ids = [];
        if (!is_array($products) || !array_is_list($products) || count($products) > self::PRODUCTS_MAX) {
            $errors[] = ['field' => 'products', 'message' => sprintf('Liste de %d produits au plus.', self::PRODUCTS_MAX)];
        } else {
            $read = $this->catalogues->webshopProducts([$shop]);
            $readable = ($read['shops'][0]['error'] ?? null) === null;
            $known = array_column($read['products'], null, 'id');
            foreach ($products as $i => $id) {
                if (!is_int($id) || $id <= 0) {
                    $errors[] = ['field' => 'products[' . $i . ']', 'message' => 'Identifiant de produit du webshop attendu.'];
                } elseif ($readable && !isset($known[$id])) {
                    $errors[] = ['field' => 'products[' . $i . ']', 'message' => sprintf('Le produit %d n’est pas au webshop de la boutique.', $id)];
                } elseif (!in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
        }
        if ($errors !== []) {
            throw new CatalogueError('VALIDATION_FAILED', 'Bon de commande invalide.', 422, $errors);
        }

        return ['title' => trim($title), 'langs' => array_values(array_intersect(CatalogueService::LANGS, $langs)), 'products' => $ids, 'descriptions' => $descriptions];
    }

    /**
     * L'aperçu du bon de la boutique tel qu'il est à l'écran, pas encore enregistré (29/11/2026, Sam : « la visualisation
     * doit être quasi instantanée ») : `{title, langs, products, descriptions?, conditions?}` validés comme à l'enregistrement, composés
     * sur TF Buddy lu en direct, comme le PDF (02/12/2026). Rien n'est écrit. Sans `conditions` :
     * celles enregistrées.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function previewShopForm(array $shop, array $input, string $lang): array
    {
        $form = $this->validShopForm($shop, array_diff_key($input, ['conditions' => true]), ['title', 'langs', 'products', 'descriptions']);
        $conditions = null;
        if (array_key_exists('conditions', $input)) {
            if (!is_array($input['conditions']) || ($input['conditions'] !== [] && array_is_list($input['conditions']))) {
                throw new CatalogueError('VALIDATION_FAILED', 'Bon de commande invalide.', 422, [['field' => 'conditions', 'message' => 'Objet des conditions attendu.']]);
            }
            try {
                $conditions = $this->validConditions($shop['id'], $input['conditions']);
            } catch (CatalogueError $e) {
                throw new CatalogueError('VALIDATION_FAILED', $e->getMessage(), 422, array_map(static fn (array $d): array => ['field' => 'conditions.' . $d['field'], 'message' => $d['message']], $e->details));
            }
        }

        return $this->forShop($shop, $lang, ['shopId' => $shop['id'], 'configured' => true, 'updatedAt' => null] + $form, $conditions);
    }

    /**
     * Le bon de la boutique composé : ses produits cochés, comme un catalogue de la boutique jamais gardé (une page
     * « liste » par catégorie du webshop, dans son ordre), à SES prix, avec ses promotions, son logo, son QR, ses conditions.
     *
     * @return array<string,mixed>
     */
    public function forShop(array $shop, string $lang, ?array $form = null, ?array $conditions = null): array
    {
        $form ??= $this->shopForm($shop);
        $read = $this->catalogues->webshopProducts([$shop]);
        $known = array_column($read['products'], null, 'id');
        $byCategory = [];
        foreach ($form['products'] as $id) {
            if (isset($known[$id])) {
                $byCategory[(int) ($known[$id]['categoryId'] ?? 0)][] = $id;
            }
        }
        $order = array_map(static fn (array $c): int => (int) $c['id'], $read['categories']);
        $order = array_merge(array_values(array_intersect($order, array_keys($byCategory))), array_values(array_diff(array_keys($byCategory), $order)));
        $pages = [];
        $placed = [];
        foreach ($order as $cid) {
            for ($k = 0; $k < (int) ceil(count($byCategory[$cid]) / self::SHOP_FORM_PER_PAGE); $k++) {
                if (count($pages) < self::SHOP_FORM_PAGES_MAX) {
                    $pages[] = ['layout' => 'liste', 'category' => $cid > 0 ? $cid : null];
                    array_push($placed, ...array_slice($byCategory[$cid], $k * self::SHOP_FORM_PER_PAGE, self::SHOP_FORM_PER_PAGE));
                }
            }
        }
        $pageCount = 16;
        foreach (CatalogueService::PAGE_COUNTS as $count) {
            if ($count - 4 >= count($pages)) {
                $pageCount = $count;
                break;
            }
        }
        $title = $form['title'] !== '' ? $form['title'] : ($lang === 'nl' ? 'Bestelbon' : 'Bon de commande');
        $row = [
            'id' => 0, 'owner' => 'boutique', 'shop_id' => $shop['id'], 'title' => $title, 'format' => 'A5', 'status' => 'brouillon',
            'source_kind' => 'choix', 'source_ref' => null, 'charter_version' => null, 'print_qty' => null,
            'settings' => [
                'langs' => $form['langs'], 'pageCount' => $pageCount, 'showAvailability' => true, 'offers' => [], 'support' => 'catalogue',
                'products' => array_map(static fn (int $id): array => ['id' => $id, 'on' => true], $placed),
                'pages' => $pages,
            ],
        ];
        $doc = $this->catalogues->document($row, null, $lang);
        $out = self::compose($doc, $this->catalogues->leadHours(), $conditions ?? $this->conditions->find($shop['id']), $lang, $row);

        // Pas de catalogue derrière ce bon : ni numéros de pages, ni avertissements de mise en page.
        $nl = $lang === 'nl';
        foreach ($out['categories'] as &$c) {
            $c['pages'] = [];
        }
        unset($c);
        foreach ($out['offers'] as &$o) {
            $o['pages'] = [];
        }
        unset($o);
        $out['pages'] = [];
        // Sans la description (v1.32, le choix de la boutique) : le bon sans rien sous le nom des produits.
        if (!($form['descriptions'] ?? true)) {
            foreach ($out['categories'] as &$c) {
                foreach ($c['items'] as &$item) {
                    $item['description'] = null;
                }
                unset($item);
            }
            unset($c);
        }
        $out['labels']['subtitle'] = $title . ' · ' . $shop['name'];
        $out['labels']['footer'] = ($nl ? 'Bestelbon van de winkel · ' : 'Bon de commande de la boutique · ') . $shop['name'] . ' · ' . strtoupper($lang);
        $out['warnings'] = array_values(array_filter($out['warnings'], static fn (array $w): bool => preg_match('/^(WEBSHOP_|PROMOTIONS_|PRODUCT_|ORDER_FORM_|PRICE)/', (string) ($w['code'] ?? '')) === 1));
        if (count($placed) < count(array_merge([], ...array_values($byCategory)))) {
            $out['warnings'][] = ['code' => 'ORDER_FORM_TOO_MANY', 'message' => sprintf($nl ? 'Te veel producten voor één bestelbon: de eerste %d staan erop.' : 'Trop de produits pour un bon : les %d premiers y sont.', count($placed))];
        }
        if ($form['products'] === []) {
            $out['warnings'][] = ['code' => 'ORDER_FORM_NO_PRODUCT', 'message' => $nl ? 'Nog geen product: vink de producten van de webshop aan.' : 'Aucun produit encore : cochez les produits du webshop.'];
        }

        return $out;
    }

    /** @param array<string,mixed> $item @return array<string,mixed> */
    private static function productLine(array $item, bool $nl): array
    {
        $grams = $item['weightGrams'] ?? null;
        $format = null;
        if (is_int($grams) && $grams > 0) {
            $format = $grams >= 1000 && $grams % 100 === 0 ? str_replace('.', ',', rtrim(rtrim(number_format($grams / 1000, 1, '.', ''), '0'), '.')) . ' kg' : $grams . ' g';
        }
        $promo = $item['promo'] ?? null;

        return [
            'id'            => (int) $item['id'],
            'name'          => (string) $item['name'],
            'format'        => $format,
            'priceCents'    => $item['priceCents'] ?? null,
            'oldPriceCents' => $item['oldPriceCents'] ?? null,
            'promo'         => is_array($promo) ? ['label' => (string) $promo['label'], 'period' => $promo['period'] ?? null] : null,
            'currency'      => 'EUR',
            // La description longue, dans la langue du bon (04/12/2026 : `information_1` FR / `information_2` NL, sinon les
            // ingrédients de la langue), qu'une page du catalogue l'imprime ou non ; null : rien sous le nom.
            'description'   => self::text1($item['descriptionLong'] ?? ($item['description'] ?? null)),
        ];
    }

    /** Un texte non vide, sinon null. */
    private static function text1(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /** @param array<string,mixed> $item @return array<string,mixed> */
    private static function offerLine(array $item, bool $nl): array
    {
        $parts = [];
        foreach ($item['products'] ?? [] as $p) {
            $q = $p['quantity'] ?? null;
            $parts[] = (is_numeric($q) && (float) $q > 1 ? rtrim(rtrim(number_format((float) $q, 2, ',', ''), '0'), ',') . ' × ' : '') . $p['name'];
        }
        $more = (int) ($item['moreProducts'] ?? 0);
        $contents = implode(', ', $parts) . ($more > 0 ? ($nl ? sprintf(' en nog %d', $more) : sprintf(' et %d autre%s', $more, $more > 1 ? 's' : '')) : '');
        $deal = $item['deal'] ?? null;

        return [
            'id'            => (string) $item['id'],
            'type'          => (string) ($item['type'] ?? ''),
            'name'          => (string) $item['name'],
            'badge'         => (string) ($item['badge'] ?? ''),
            'deal'          => $deal,
            'contents'      => $contents,
            'period'        => $item['period'] ?? null,
            'priceCents'    => $item['priceCents'] ?? null,
            'oldPriceCents' => $item['oldPriceCents'] ?? null,
            'currency'      => 'EUR',
            'pages'         => [],
        ];
    }

    /** « 48 h », « 3 jours » ; NL « 48 u », « 3 dagen ». */
    private static function delayText(int $hours, ?array $own, bool $nl): string
    {
        if ($own !== null && $own['unit'] === 'days' && $own['value'] * 24 === $hours) {
            return $own['value'] . ' ' . ($nl ? ($own['value'] > 1 ? 'dagen' : 'dag') : ($own['value'] > 1 ? 'jours' : 'jour'));
        }

        return $hours . ($nl ? ' u' : ' h');
    }

    /**
     * Le délai d'une catégorie : le plus long de celui du catalogue (le délai de préparation de ses produits) et de celui
     * de la boutique. @return array{hours:int, text:string, source:string}|null
     */
    private static function delay(?int $catalogue, ?int $shop, ?array $own, bool $nl): ?array
    {
        if ($catalogue === null && $shop === null) {
            return null;
        }
        $fromShop = $shop !== null && ($catalogue === null || $shop > $catalogue);
        $hours = $fromShop ? $shop : (int) $catalogue;

        return ['hours' => $hours, 'text' => ($nl ? 'op bestelling ' : 'sur commande ') . self::delayText($hours, $fromShop ? $own : null, $nl), 'source' => $fromShop ? 'boutique' : 'catalogue'];
    }

    /**
     * Le pied d'une catégorie : la disponibilité que le catalogue imprime en pied de ses pages, et le délai le plus long
     * — celui de la boutique remplace « sur commande N h » du catalogue quand il est plus long.
     *
     * @param list<string> $footers
     */
    private static function footer(array $footers, ?int $catalogue, ?int $shop, ?array $own, bool $nl): ?string
    {
        $delay = self::delay($catalogue, $shop, $own, $nl);
        $text = implode(' · ', $footers);
        if ($delay !== null && $delay['source'] === 'boutique') {
            // Le délai de la boutique prend la place de celui du catalogue, là où le pied le disait.
            $text = (string) preg_replace('/(sur commande|op bestelling) \d+ (h|u)\b/u', $delay['text'], $text, 1);
        }
        $has = (bool) preg_match('/(sur commande|op bestelling) \d+ (h|u)\b/u', $text);
        if ($delay !== null && !$has) {
            $text = $text === '' ? $delay['text'] : $text . ' · ' . $delay['text'];
        }
        $text = trim($text);
        if ($delay !== null && in_array(mb_strtolower(str_replace(' · ' . $delay['text'], '', $text)), ['disponible', 'beschikbaar'], true)) {
            $text = str_replace(' · ', ' ', $text);
        }

        return $text === '' ? null : mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    private static function dm(string $date): string
    {
        return (int) substr($date, 8, 2) . '/' . (int) substr($date, 5, 2);
    }

    private static function money(int $cents, bool $nl): string
    {
        $amount = number_format($cents / 100, 2, ',', $nl ? '.' : ' ');

        return $nl ? '€ ' . $amount : $amount . ' €';
    }

    /**
     * Le cadre « Conditions de la boutique » : ses lignes telles qu'elles s'impriment, ou `empty` (version générale,
     * boutique sans conditions) — le cadre s'imprime alors avec des lignes à remplir.
     *
     * @param array<string,mixed>|null $shop
     * @param array<string,mixed>|null $c
     * @return array<string,mixed>
     */
    private static function conditionsBlock(?array $shop, ?array $c, bool $nl): array
    {
        $title = $nl ? 'Voorwaarden van de winkel' : 'Conditions de la boutique';
        if ($c === null) {
            return ['configured' => false, 'title' => $title, 'by' => null, 'lines' => [], 'depositPct' => null, 'pickup' => true, 'delivery' => true, 'updatedAt' => null, 'slots' => []];
        }
        $lines = [];
        $deadlines = array_map(static fn (array $d): string => $nl
            ? sprintf('voor %s: tot %s', self::dm($d['for']), self::dm($d['until']))
            : sprintf('pour le %s : jusqu’au %s', self::dm($d['for']), self::dm($d['until'])), $c['holidayDeadlines']);
        if ($c['minDelay'] !== null) {
            $hours = $c['minDelay']['value'] * ($c['minDelay']['unit'] === 'days' ? 24 : 1);
            $when = self::delayText($hours, $c['minDelay'], $nl);
            $line = $nl ? sprintf('Bestellen ten laatste %s vóór het afhalen', $when) : sprintf('Commande au plus tard %s avant le retrait', $when);
            $lines[] = $line . ($deadlines !== [] ? ($nl ? '; ' : ' ; ') . implode(' · ', $deadlines) : '') . '.';
        } elseif ($deadlines !== []) {
            $lines[] = ($nl ? 'Laatste besteldag: ' : 'Dernier jour de commande : ') . implode(' · ', $deadlines) . '.';
        }
        if (($c['depositPct'] ?? 0) > 0) {
            $lines[] = $nl ? sprintf('Voorschot van %d %% bij de bestelling, saldo bij het afhalen.', $c['depositPct']) : sprintf('Acompte de %d %% à la commande, solde au retrait.', $c['depositPct']);
        } elseif ($c['depositPct'] === 0) {
            $lines[] = $nl ? 'Geen voorschot: betaling bij het afhalen.' : 'Pas d’acompte : paiement au retrait.';
        }
        $d = $c['delivery'];
        $deliveryText = null;
        if ($d['enabled']) {
            $deliveryText = $nl ? 'levering mogelijk' : 'livraison possible';
            if ($d['radiusKm'] !== null) {
                $deliveryText .= $nl ? sprintf(' binnen een straal van %d km', $d['radiusKm']) : sprintf(' dans un rayon de %d km', $d['radiusKm']);
            }
            if ($d['feeCents'] !== null) {
                $deliveryText .= $d['feeCents'] === 0 ? ($nl ? ', gratis' : ', gratuite') : ($nl ? ': ' : ' : ') . self::money($d['feeCents'], $nl);
            }
        }
        if ($c['pickup'] && $deliveryText !== null) {
            $lines[] = ($nl ? 'Afhalen in de winkel · ' : 'Retrait en boutique · ') . $deliveryText . '.';
        } elseif ($c['pickup']) {
            $lines[] = $nl ? 'Afhalen in de winkel (geen levering).' : 'Retrait en boutique (pas de livraison).';
        } elseif ($deliveryText !== null) {
            $lines[] = mb_strtoupper(mb_substr($deliveryText, 0, 1)) . mb_substr($deliveryText, 1) . ($nl ? ' (niet af te halen).' : ' (pas de retrait).');
        }
        // Les jours de retrait et leurs heures, le contact pour commander (29/11/2026) : imprimés seulement s'ils sont réglés.
        $slots = [];
        foreach ($c['pickup'] ? ($c['pickupSlots'] ?? []) : [] as $p) {
            $slots[] = ['date' => $p['date'], 'from' => $p['from'], 'to' => $p['to'], 'label' => self::dayLabel($p['date'], $nl), 'hours' => self::hours($p['from'], $p['to'], $nl)];
        }
        if ($slots !== []) {
            $lines[] = ($nl ? 'Afhalen: ' : 'Retrait : ') . implode(' · ', array_map(static fn (array $s): string => $s['label'] . ' ' . $s['hours'], $slots)) . '.';
        }
        $phone = trim((string) ($c['contact']['phone'] ?? ''));
        $email = trim((string) ($c['contact']['email'] ?? ''));
        if ($phone !== '' || $email !== '') {
            $lines[] = ($nl ? 'Bestellen: ' : 'Pour commander : ') . implode(' · ', array_filter([$phone, $email])) . '.';
        }
        $note = $nl ? ($c['note']['nl'] !== '' ? $c['note']['nl'] : $c['note']['fr']) : $c['note']['fr'];
        if ($note !== '') {
            $lines[] = $note;
        }
        $name = $shop['name'] ?? '';

        return [
            'configured' => true,
            'title'      => $title,
            'by'         => $nl ? 'Ingesteld door L’Atelier By ' . $name : 'Réglées par L’Atelier By ' . $name,
            'lines'      => $lines,
            'depositPct' => $c['depositPct'],
            'pickup'     => $c['pickup'],
            'delivery'   => $d['enabled'],
            'updatedAt'  => $c['updatedAt'] ?? null,
            // Les jours de retrait, cochés par le client sur le bon (« ☐ mer 24/12 · 7:00 – 16:00 »).
            'slots'      => $slots,
        ];
    }

    /** « mer 24/12 » · « wo 24/12 ». */
    private static function dayLabel(string $date, bool $nl): string
    {
        $t = (int) strtotime($date . ' 12:00:00 UTC');
        $days = $nl ? ['zo', 'ma', 'di', 'wo', 'do', 'vr', 'za'] : ['dim', 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam'];

        return $days[(int) gmdate('w', $t)] . ' ' . self::dm($date);
    }

    /** « de 7:00 à 16:00 » · « van 7:00 tot 16:00 ». */
    private static function hours(string $from, string $to, bool $nl): string
    {
        $h = static fn (string $x): string => ltrim(substr($x, 0, 2), '0') === '' ? '0' . substr($x, 2) : ltrim(substr($x, 0, 2), '0') . substr($x, 2);

        return $nl ? 'van ' . $h($from) . ' tot ' . $h($to) : 'de ' . $h($from) . ' à ' . $h($to);
    }

    /**
     * Les libellés fixes du bon, dans sa langue (relus, jamais d'IA) — l'écran ne traduit rien.
     *
     * @param list<int> $pages
     * @return array<string,string>
     */
    private static function labels(bool $nl, ?array $shop, ?array $c, string $today, array $doc, array $pages): array
    {
        $deposit = $c['depositPct'] ?? null;
        $range = $pages === [] ? '' : (count($pages) === 1 ? ($nl ? 'pagina ' : 'page ') . $pages[0] : ($nl ? 'pagina’s ' : 'pages ') . $pages[0] . ($nl ? ' tot ' : ' à ') . $pages[count($pages) - 1]);
        $version = $shop !== null ? ($nl ? 'versie ' : 'version ') . $shop['name'] : ($nl ? 'algemene versie' : 'version générale');

        return [
            'title'       => $nl ? 'Bestelbon' : 'Bon de commande',
            'subtitle'    => ($nl ? 'Catalogus ' : 'Catalogue ') . $doc['catalogue']['title'] . ($shop !== null ? ' · ' . $shop['name'] : ''),
            'name'        => $nl ? 'Naam en voornaam' : 'Nom et prénom',
            'phone'       => $nl ? 'Telefoon' : 'Téléphone',
            'email'       => $nl ? 'E-mail' : 'E-mail',
            'pickup'      => $nl ? 'Afhalen' : 'Retrait',
            'delivery'    => $nl ? 'Levering' : 'Livraison',
            'date'        => $nl ? 'Datum' : 'Date',
            'time'        => $nl ? 'Uur' : 'Heure',
            'address'     => $nl ? 'Leveradres' : 'Adresse livraison',
            'remark'      => $nl ? 'Opmerking (boodschap op de taart, allergie…)' : 'Remarque (message sur le gâteau, allergie…)',
            'product'     => $nl ? 'Product' : 'Produit',
            'format'      => $nl ? 'Formaat' : 'Format',
            'price'       => $nl ? 'Prijs' : 'Prix',
            'qty'         => $nl ? 'Aantal' : 'Qté',
            'total'       => $nl ? 'Totaal' : 'Total',
            'pagesWord'   => $nl ? 'blz.' : 'pages',
            'offers'      => $nl ? 'Onze aanbiedingen' : 'Nos offres',
            'other'       => $nl ? 'Andere vraag:' : 'Autre demande :',
            'continued'   => $nl ? '(vervolg)' : '(suite)',
            'deposit'     => $nl ? ($deposit !== null && $deposit > 0 ? sprintf('Betaald voorschot (%d %%)', $deposit) : 'Betaald voorschot') : ($deposit !== null && $deposit > 0 ? sprintf('Acompte versé (%d %%)', $deposit) : 'Acompte versé'),
            'rest'        => $nl ? 'Te betalen bij het afhalen' : 'Reste à payer au retrait',
            'emptyHint'   => $nl ? 'In te vullen door de winkel: besteltermijn, voorschot, afhalen of levering.' : 'À remplir par la boutique : délai de commande, acompte, retrait ou livraison.',
            'prices'      => ($nl ? 'Prijzen incl. btw van de webshop' : 'Prix TVAC du webshop') . ($shop !== null ? ($nl ? ' van de winkel' : ' de la boutique') : '') . ($nl ? ' op ' : ' au ') . $today . ($nl ? ' · aanbiedingen geldig op de vermelde data.' : ' · offres valables aux dates indiquées.'),
            'reserved'    => $nl ? 'Voorbehouden aan de winkel' : 'Réservé à la boutique',
            'number'      => $nl ? 'Nr.' : 'N°',
            'receivedBy'  => $nl ? 'Ontvangen door' : 'Reçu par',
            'on'          => $nl ? 'op' : 'le',
            'ready'       => $nl ? 'Klaar' : 'Prêt',
            'collected'   => $nl ? 'Afgehaald' : 'Retiré',
            'footer'      => ($nl ? 'Inhoud van de catalogus « ' : 'Contenu du catalogue « ') . $doc['catalogue']['title'] . ' » · ' . $version . ($range !== '' ? ' · ' . $range : '') . ' · ' . strtoupper($nl ? 'nl' : 'fr'),
            'brand'       => 'L’Atelier By',
            'sheet'       => $nl ? 'Blad' : 'Feuille',
        ];
    }
}
