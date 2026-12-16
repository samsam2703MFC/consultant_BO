<?php

declare(strict_types=1);

namespace Marketing\Repository;

use Marketing\Support\Allergens;
use Marketing\Support\Config;
use Marketing\Support\Database;
use Marketing\Support\Keys;
use Marketing\Support\ErpClient;
use Marketing\Support\ProductDescription;
use Marketing\Support\RequestScope;
use RuntimeException;
use Throwable;

/**
 * Le catalogue du webshop, tel que TFBuddy le sert boutique par boutique : produits vendus en
 * ligne, leur catégorie, leur photo, leurs prix ; les gammes (périodes de disponibilité :
 * Noël, Saint-Nicolas…) ; les coordonnées des boutiques.
 *
 * Mêmes lectures que l'écran « Créer un post » du module Social (`api/social/src/catalogue.php`,
 * `socNavLire`, et `tfb.php`, `socApiShopNorm`), passées par le client unique de l'ERP de ce
 * module (`ErpClient`) :
 *  - `GET /api/v1/shops/{id}/products/available?webshop_active=1&alias_type=webshop
 *        &include=webshop,portions,availability_periods,webshop_availability` (FR, puis NL pour
 *    les noms) — `webshop.price_gross` = prix du webshop de la boutique, `portion_price` = son
 *    prix de vente au comptoir, `availability_periods` = ses gammes ;
 *  - `GET /api/v1/product-availability-periods?alias_type=webshop` — les gammes actives sur le webshop
 *    (swagger de l'ERP : avec `webshop`, seules les périodes dont `webshop_active` est vrai) ;
 *  - `GET /api/v1/public/shops`, à défaut `GET /api/v1/shops` — adresse, horaires, téléphone.
 *
 * En DIRECT (02/12/2026, client : « dans les catalogues, je ne veux pas de cache, seulement du direct API ») : chaque
 * requête relit l'ERP. Seul reste un mémo le temps de la requête (une même lecture n'est pas faite deux fois pour
 * composer un même document), vidé à chaque requête (`RequestScope`). TFBuddy muet : l'erreur est rendue, avec des
 * listes vides — jamais une ancienne lecture présentée comme fraîche. La table `mar_catalogue_cache` (les lectures
 * gardées 15 à 30 minutes d'avant) n'est plus ni lue ni écrite ; elle reste en base (aucune table supprimée en migration).
 * Les lectures indépendantes partent ensemble (`precharger`, `ErpClient::getMany`).
 */
final class WebshopCatalogueRepository
{
    private const INCLUDE = 'webshop,portions,availability_periods,webshop_availability';

    /** Les promotions qu'un catalogue montre (swagger de l'ERP, réalm admin). Les campagnes de bons n'y vont pas. */
    private const PROMOTION_FAMILIES = [
        'bundle'            => '/api/v1/admin/promotions/bundles',
        'buyXGetY'          => '/api/v1/admin/promotions/buy-x-get-y',
        'quantity'          => '/api/v1/admin/promotions/quantity',
        'scheduledDiscount' => '/api/v1/admin/promotions/scheduled-product-discount',
    ];

    /** Lectures déjà mises en forme pendant la requête. @var array<string, array{data:array<mixed>, error:?string, readAt:?string}> */
    private array $memo = [];

    /** Réponses brutes de l'ERP pendant la requête (chemin + paramètres → corps décodé). @var array<string, array<mixed>|Throwable> */
    private array $bruts = [];

    /** Les lectures en échec des deux comptes (ERP du Marketing, puis Social) : l'erreur, sans réessayer. @var array<string, RuntimeException> */
    private array $echecs = [];

    /** La requête à qui appartiennent les mémos (`RequestScope::id()` et le nombre de `purge()`). */
    private string $portee = '';

    /** Le nombre d'appels à `purge()` : un mémo d'avant n'est plus valable. */
    private static int $purges = 0;

    /**
     * Oublie les lectures de la requête : la suivante relit l'ERP. Les lectures étant faites en direct, il ne sert plus
     * qu'à recommencer une composition dans la même requête ; `false` ne fait rien (gardé pour les appelants d'avant).
     */
    public function relire(bool $oui = true): void
    {
        if ($oui) {
            $this->memo = [];
            $this->bruts = [];
            $this->echecs = [];
        }
    }

    /** Les mémos ne valent que pour la requête en cours. */
    private function portee(): void
    {
        $now = RequestScope::id() . ':' . self::$purges;
        if ($now !== $this->portee) {
            $this->portee = $now;
            $this->relire();
        }
    }

    /** @param array<string, string|int|null> $query */
    private static function cle(string $path, array $query): string
    {
        $q = array_filter($query, static fn ($v): bool => $v !== null && $v !== '');
        ksort($q);

        return $path . '?' . http_build_query($q);
    }

    /**
     * Envoie ENSEMBLE des lectures indépendantes (cURL multi) et garde leurs réponses pour la requête : les lectures qui
     * suivent (`products`, `gammes`, `promotions`…) les trouvent sans attendre. Une lecture en échec est refaite par
     * `lire()` (compte de Social), comme avant.
     *
     * @param list<array{0:string, 1:array<string, string|int|null>}> $requests
     */
    private function precharger(array $requests): void
    {
        $this->portee();
        $todo = [];
        foreach ($requests as [$path, $query]) {
            $cle = self::cle($path, $query);
            if (!array_key_exists($cle, $this->bruts) && !isset($this->echecs[$cle])) {
                $todo[$cle] = [$path, $query];
            }
        }
        if (count($todo) < 2) {
            return;
        }
        foreach ($this->erp->getMany($todo) as $cle => $reponse) {
            $this->bruts[$cle] = $reponse;
        }
        // Le compte du Marketing en échec (non réglé, refusé) : les lectures manquées repartent ENSEMBLE par le compte de
        // Social. Une par une (lire), une vérification de catalogue (produits FR et NL, gammes, boutiques, quatre
        // familles de promotions et chacune de leurs fiches) dépassait les 45 s du dashboard (10/12/2026, « Le Marketing
        // ne répond pas »). Ce qui reste en échec suit la voie ordinaire, une par une.
        $manquees = array_filter($todo, fn (string $cle): bool => $this->bruts[$cle] instanceof Throwable, ARRAY_FILTER_USE_KEY);
        if (count($manquees) >= 2 && $this->socialTransport === null && function_exists('curl_multi_init')) {
            try {
                $base = rtrim((string) (Config::value('tfb_base', 'social') ?: 'https://atelierby.tfbuddy.com/api/v1'), '/');
                $jeton = $this->socialJeton($base, false);
            } catch (Throwable) {
                return;   // pas de compte de Social : lire() dira les deux erreurs
            }
            foreach (self::socialEnsemble($base, $jeton, $manquees) as $cle => $json) {
                $this->bruts[$cle] = $json;
            }
        }
    }

    /**
     * Des GET envoyés ensemble à TFBuddy avec le jeton de Social, 8 connexions à la fois au plus (le reste attend son
     * tour). Rend, par clé, le JSON décodé des réponses 2xx ; une autre réponse (401 compris, que lire() retente avec
     * un jeton neuf) n'est pas rendue.
     *
     * @param array<string, array{0:string, 1:array<string, string|int|null>}> $requetes clé → [chemin, paramètres]
     * @return array<string, array<mixed>>
     */
    public static function socialEnsemble(string $base, string $jeton, array $requetes): array
    {
        $multi = curl_multi_init();
        curl_multi_setopt($multi, CURLMOPT_MAX_TOTAL_CONNECTIONS, 8);
        $poignees = [];
        foreach ($requetes as $cle => [$path, $query]) {
            $rel = (string) preg_replace('#^/api/v\d+#', '', $path);
            $q   = array_filter($query, static fn ($v): bool => $v !== null && $v !== '');
            $ch  = curl_init($base . '/' . ltrim($rel, '/') . ($q === [] ? '' : '?' . http_build_query($q)));
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $jeton]]);
            curl_multi_add_handle($multi, $ch);
            $poignees[$cle] = $ch;
        }
        do {
            $etat = curl_multi_exec($multi, $actives);
            if ($actives > 0) {
                curl_multi_select($multi, 1.0);
            }
        } while ($actives > 0 && $etat === CURLM_OK);
        $rendus = [];
        foreach ($poignees as $cle => $ch) {
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $json = $code >= 200 && $code < 300 ? json_decode((string) curl_multi_getcontent($ch), true) : null;
            if (is_array($json)) {
                $rendus[$cle] = $json;
            }
            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);
        }
        curl_multi_close($multi);

        return $rendus;
    }

    /**
     * Ce qu'une composition de catalogue va lire, envoyé d'un coup : les produits de chaque boutique (FR et NL), les
     * gammes, les boutiques et la première page de chaque famille de promotions.
     *
     * @param list<int> $erpShopIds
     */
    public function prechargerCatalogue(array $erpShopIds): void
    {
        $requests = [];
        $query = ['webshop_active' => 1, 'alias_type' => 'webshop', 'include' => self::INCLUDE];
        foreach (array_values(array_unique($erpShopIds)) as $id) {
            foreach (['fr', 'nl'] as $lang) {
                $requests[] = ['/api/v1/shops/' . $id . '/products/available', ['lang_code' => $lang] + $query];
            }
        }
        $requests[] = ['/api/v1/product-availability-periods', ['lang_code' => 'fr', 'alias_type' => 'webshop']];
        $requests[] = ['/api/v1/public/shops', []];
        $requests[] = ['/api/v1/shops', []];
        foreach (self::PROMOTION_FAMILIES as $path) {
            $requests[] = [$path, ['status' => 'ACTIVE', 'limit' => 100, 'page' => 1]];
        }
        $this->precharger($requests);
    }

    /** @var null|callable(string $method, string $url, list<string> $headers, ?string $body): array{0:int,1:string} */
    private $socialTransport;

    /** Jeton du compte TFBuddy de Social, gardé le temps de la requête. */
    private ?string $socialToken = null;

    /**
     * @param null|callable(string, string, list<string>, ?string): array{0:int,1:string} $socialTransport
     *        transport HTTP de l'accès de Social (tests) ; par défaut curl.
     */
    public function __construct(private readonly ErpClient $erp = new ErpClient(), ?callable $socialTransport = null)
    {
        $this->socialTransport = $socialTransport;
    }

    /**
     * Une lecture de l'ERP : par le compte du Marketing (`MAR_ERP_API_*`), et s'il échoue (non réglé,
     * refusé), par le compte TFBuddy du module Social — celui de « Créer un post », qui lit déjà ce
     * même webshop (photos, prix des boutiques). L'erreur du premier reste dite si le second échoue aussi.
     *
     * @param array<string, string|int|null> $query
     * @return array<mixed>
     */
    private function lire(string $path, array $query = []): array
    {
        $this->portee();
        $cle = self::cle($path, $query);
        if (isset($this->echecs[$cle])) {
            throw $this->echecs[$cle];
        }
        if (!array_key_exists($cle, $this->bruts)) {
            try {
                $this->bruts[$cle] = $this->erp->get($path, $query);
            } catch (Throwable $e) {
                $this->bruts[$cle] = $e;
            }
        }
        $first = $this->bruts[$cle];
        if (!$first instanceof Throwable) {
            return $first;
        }
        try {
            return $this->bruts[$cle] = $this->lireViaSocial($path, $query);
        } catch (Throwable $second) {
            throw $this->echecs[$cle] = new RuntimeException($first->getMessage() . ' (accès de Social : ' . $second->getMessage() . ')', 0, $first);
        }
    }

    /**
     * @param array<string, string|int|null> $query
     * @return array<mixed>
     */
    private function lireViaSocial(string $path, array $query): array
    {
        $base = rtrim((string) (Config::value('tfb_base', 'social') ?: 'https://atelierby.tfbuddy.com/api/v1'), '/');
        $rel  = (string) preg_replace('#^/api/v\d+#', '', $path);
        $q    = array_filter($query, static fn ($v): bool => $v !== null && $v !== '');
        $url  = $base . '/' . ltrim($rel, '/') . ($q === [] ? '' : '?' . http_build_query($q));
        for ($essai = 0; $essai < 2; $essai++) {
            [$code, $body] = $this->socialHttp('GET', $url, ['Accept: application/json', 'Authorization: Bearer ' . $this->socialJeton($base, $essai > 0)], null);
            if ($code === 401 && $essai === 0) {
                continue;
            }
            if ($code < 200 || $code >= 300) {
                throw new RuntimeException('HTTP ' . $code);
            }
            $json = json_decode($body, true);
            if (!is_array($json)) {
                throw new RuntimeException('réponse illisible');
            }

            return $json;
        }
        throw new RuntimeException('HTTP 401');
    }

    private function socialJeton(string $base, bool $forcer): string
    {
        if (!$forcer && $this->socialToken !== null) {
            return $this->socialToken;
        }
        // Le jeton que Social a gardé (30 min), s'il est encore bon.
        $garde = json_decode((string) (Keys::get('tfb_jeton_admin', 'social') ?? ''), true);
        if (!$forcer && is_array($garde) && ($garde['exp'] ?? 0) > time() + 60 && is_string($garde['token'] ?? null) && $garde['token'] !== '') {
            return $this->socialToken = $garde['token'];
        }
        $phone = trim((string) (Config::value('tfb_admin_phone', 'social') ?? ''));
        $pass  = json_decode((string) (Keys::get('tfb_admin_password', 'social') ?? ''), true);
        if ($phone === '' || !is_string($pass) || $pass === '') {
            throw new RuntimeException('compte TFBuddy de Social non renseigné');
        }
        [$code, $body] = $this->socialHttp('POST', $base . '/admin/auth/login', ['Accept: application/json', 'Content-Type: application/json'], (string) json_encode(['phone' => $phone, 'password' => $pass]));
        $j = json_decode($body, true);
        $j = is_array($j) ? $j : [];
        foreach ([$j['access_token'] ?? null, $j['token'] ?? null, $j['data']['access_token'] ?? null, $j['data']['token'] ?? null] as $t) {
            if (is_string($t) && $t !== '') {
                return $this->socialToken = $t;
            }
        }
        throw new RuntimeException('connexion refusée (HTTP ' . $code . ')');
    }

    /** @return array{0:int,1:string} */
    private function socialHttp(string $method, string $url, array $headers, ?string $body): array
    {
        if ($this->socialTransport !== null) {
            return ($this->socialTransport)($method, $url, $headers, $body);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $r = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [$r === false ? 0 : $code, $r === false ? '' : (string) $r];
    }

    /**
     * Les produits du webshop d'une boutique (identifiant de caisse ERP).
     *
     * La description (04/12/2026) : `information_1` (français) / `information_2` (néerlandais) de la fiche produit, sinon
     * les ingrédients du webshop lus dans la langue (`ProductDescription::pick`) ; vide : null — jamais le français à la
     * place du néerlandais.
     *
     * @return array{products: list<array{id:int, name:string, nameNl:string, image:?string, categoryId:?int,
     *               categoryName:string, categoryNameNl:string, groupId:?int, gammes:list<int>,
     *               webPrice:?float, shopPrice:?float,
     *               description: array{fr: array{short:?string, long:?string}, nl: array{short:?string, long:?string}}}>, error: ?string, readAt: ?string}
     */
    public function products(int $erpShopId): array
    {
        $read = $this->direct('produits:' . $erpShopId, function () use ($erpShopId): array {
            $query = ['webshop_active' => 1, 'alias_type' => 'webshop', 'include' => self::INCLUDE];
            // Le français et le néerlandais, ensemble.
            $this->precharger([['/api/v1/shops/' . $erpShopId . '/products/available', ['lang_code' => 'fr'] + $query], ['/api/v1/shops/' . $erpShopId . '/products/available', ['lang_code' => 'nl'] + $query]]);
            $fr = ErpClient::rows($this->lire('/api/v1/shops/' . $erpShopId . '/products/available', ['lang_code' => 'fr'] + $query));
            $nl = [];
            $nlDesc = [];
            $nlCats = [];
            try {
                foreach (ErpClient::rows($this->lire('/api/v1/shops/' . $erpShopId . '/products/available', ['lang_code' => 'nl'] + $query)) as $row) {
                    $nl[(string) ($row['id'] ?? '')] = trim((string) ($row['name'] ?? ''));
                    // La description en néerlandais (les ingrédients du webshop lus en `nl`), comparée au nom néerlandais.
                    $nlDesc[(string) ($row['id'] ?? '')] = ProductDescription::pick($row, trim((string) ($row['name'] ?? '')), 'nl');
                    $cat = is_array($row['category'] ?? null) ? $row['category'] : [];
                    $catId = (int) ($row['id_category'] ?? ($cat['id'] ?? 0));
                    if ($catId > 0) {
                        $nlCats[$catId] = trim((string) ($cat['name'] ?? $row['category_name'] ?? ''));
                    }
                }
            } catch (Throwable) {
                // Sans les noms néerlandais : le français les remplace, et l'écran le dit.
            }

            $products = [];
            foreach ($fr as $row) {
                if (empty($row['id']) || empty($row['is_active'])) {
                    continue;
                }
                $cat     = is_array($row['category'] ?? null) ? $row['category'] : [];
                $catId   = (int) ($row['id_category'] ?? ($cat['id'] ?? 0));
                $catName = trim((string) ($cat['name'] ?? $row['category_name'] ?? ''));
                // Les cartons et formats des professionnels ne vont pas dans un catalogue de clients.
                if (preg_match('/^b\.?\s?2\.?\s?b\b/i', $catName) === 1) {
                    continue;
                }
                $group  = is_array($cat['groups'][0] ?? null) ? $cat['groups'][0] : null;
                $gammes = [];
                $periods = [];
                foreach ((array) ($row['availability_periods'] ?? []) as $period) {
                    if (is_array($period) && !empty($period['id'])) {
                        $gammes[] = (int) $period['id'];
                        // Les dates de la période quand la ligne les porte (`from_md`/`to_md`, sinon
                        // `start_date`/`end_date`) ; à défaut, celles de la gamme (`gammes()`).
                        $periods[(int) $period['id']] = ['id' => (int) $period['id'], 'from' => self::dayMonth($period, 'from_md', 'start_date'), 'to' => self::dayMonth($period, 'to_md', 'end_date')];
                    }
                }
                // Délai de préparation du produit (colonne `preparation_lead_time_hours` de l'ERP) : 0 ou absent = rien.
                $lead = is_numeric($row['preparation_lead_time_hours'] ?? null) && (float) $row['preparation_lead_time_hours'] > 0
                    ? (int) round((float) $row['preparation_lead_time_hours']) : null;
                $name = trim((string) ($row['name'] ?? ''));
                $products[] = [
                    'id'             => (int) $row['id'],
                    'name'           => $name,
                    'nameNl'         => ($nl[(string) $row['id']] ?? '') !== '' ? $nl[(string) $row['id']] : $name,
                    'image'          => self::image($row['webshop_image'] ?? null),
                    'categoryId'     => $catId > 0 ? $catId : null,
                    'categoryName'   => $catName,
                    'categoryNameNl' => ($nlCats[$catId] ?? '') !== '' ? $nlCats[$catId] : $catName,
                    'groupId'        => $group !== null && !empty($group['id']) ? (int) $group['id'] : null,
                    'gammes'         => array_values(array_unique($gammes)),
                    'webPrice'       => is_numeric($row['webshop']['price_gross'] ?? null) ? round((float) $row['webshop']['price_gross'], 2) : null,
                    'shopPrice'      => is_numeric($row['portion_price'] ?? null) ? round((float) $row['portion_price'], 2) : null,
                    'periods'        => array_values($periods),
                    'leadHours'      => $lead,
                    // Le poids d'une pièce et les allergènes de la recette (17/11/2026, obligatoires au catalogue imprimé).
                    'weightGrams'    => Allergens::weightGrams($row['single_weight'] ?? null, $name),
                    'allergens'      => Allergens::fromText(is_string($row['grouped_allergens'] ?? null) ? $row['grouped_allergens'] : null),
                    // La température de conservation de la fiche (°C) : les informations d'une pleine page (16/12/2026).
                    'storageCelsius' => is_numeric($row['storage_temperature'] ?? null) ? (int) round((float) $row['storage_temperature']) : null,
                    // La description sous la photo (04/12/2026) : courte et longue, en FR et en NL (`ProductDescription::pick`) ;
                    // sans version néerlandaise lue, rien en NL (jamais de français dans un catalogue néerlandais).
                    'description'    => [
                        'fr' => ProductDescription::pick($row, $name, 'fr'),
                        'nl' => $nlDesc[(string) $row['id']] ?? ['short' => null, 'long' => null],
                    ],
                ];
            }

            return $products;
        });

        // Le webshop de la boutique muet ou vide : le catalogue du Marketing (repris de l'ERP, le même que
        // l'assistant de campagne) donne les produits, leurs gammes et leur prix. Le webshop lu, il
        // complète seulement les gammes qu'il ne rend pas.
        $local = $this->localProducts();
        if ($read['data'] === [] && $local !== []) {
            // L'erreur de l'ERP reste dite (l'écran montre pourquoi le webshop n'a pas répondu).
            return ['products' => $local, 'error' => $read['error'] !== null ? $read['error'] . ' — produits repris du catalogue du Marketing.' : null, 'readAt' => $read['readAt'], 'source' => 'catalogue'];
        }
        if ($local !== []) {
            $gammesById = [];
            foreach ($local as $p) {
                $gammesById[$p['id']] = $p['gammes'];
            }
            foreach ($read['data'] as &$p) {
                if (($p['gammes'] ?? []) === [] && isset($gammesById[$p['id']])) {
                    $p['gammes'] = $gammesById[$p['id']];
                }
            }
            unset($p);
        }

        return ['products' => $read['data'], 'error' => $read['error'], 'readAt' => $read['readAt']];
    }

    /**
     * Le catalogue du Marketing (`mar_offer_item`, repris de l'ERP par la synchronisation : produits
     * `erp-<id>`, gammes `erp-saison-<id>` et leurs liens `mar_offer_item_season`). L'identifiant d'un
     * produit est son id ERP, celui d'une gamme l'id de sa période : les mêmes que le webshop.
     *
     * @return list<array{id:int, name:string, nameNl:string, image:?string, categoryId:?int, categoryName:string,
     *              categoryNameNl:string, groupId:?int, gammes:list<int>, webPrice:?float, shopPrice:?float}>
     */
    public function localProducts(): array
    {
        try {
            $db = Database::connection();
            $saisons = [];
            foreach ($db->query("SELECT id, sku_ref FROM mar_offer_item WHERE category = 'saison' AND sku_ref LIKE 'erp-saison-%'")->fetchAll() as $row) {
                $saisons[(int) $row['id']] = (int) substr((string) $row['sku_ref'], strlen('erp-saison-'));
            }
            $liens = [];
            foreach ($db->query('SELECT item_id, season_item_id FROM mar_offer_item_season')->fetchAll() as $row) {
                if (isset($saisons[(int) $row['season_item_id']])) {
                    $liens[(int) $row['item_id']][] = $saisons[(int) $row['season_item_id']];
                }
            }
            $out = [];
            foreach ($db->query(
                "SELECT id, sku_ref, name, detail, price_amount, image_url FROM mar_offer_item
                  WHERE category = 'produit' AND is_active = 1 AND sku_ref REGEXP '^erp-[0-9]+$'
                  ORDER BY detail, name"
            )->fetchAll() as $row) {
                $famille = trim((string) ($row['detail'] ?? ''));
                if (preg_match('/^b\.?\s?2\.?\s?b\b/i', $famille) === 1) {
                    continue;
                }
                $image = trim((string) ($row['image_url'] ?? ''));
                $out[] = [
                    'id'             => (int) substr((string) $row['sku_ref'], 4),
                    'name'           => (string) $row['name'],
                    'nameNl'         => (string) $row['name'],
                    'image'          => preg_match('#^https?://#', $image) === 1 ? $image : null,
                    'categoryId'     => $famille !== '' ? (int) sprintf('%u', crc32($famille)) % 1000000000 : null,
                    'categoryName'   => $famille !== '' ? $famille : 'Autres',
                    'categoryNameNl' => $famille !== '' ? $famille : 'Overige',
                    'groupId'        => null,
                    'gammes'         => array_values(array_unique($liens[(int) $row['id']] ?? [])),
                    'webPrice'       => $row['price_amount'] === null ? null : round((float) $row['price_amount'], 2),
                    'shopPrice'      => null,
                ];
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Les gammes actives (périodes de disponibilité de TFBuddy).
     *
     * @return array{gammes: list<array{id:int, name:string, image:?string, from:?string, to:?string}>, error:?string}
     */
    public function gammes(): array
    {
        $read = $this->direct('gammes', function (): array {
            $out = [];
            foreach (ErpClient::rows($this->lire('/api/v1/product-availability-periods', ['lang_code' => 'fr', 'alias_type' => 'webshop'])) as $row) {
                if (empty($row['id']) || empty($row['is_active'])) {
                    continue;
                }
                // « 🎄 Gamme Noël » → « Gamme Noël » : un emoji en tête ne s'imprime pas.
                $name = trim((string) preg_replace('/^[^\p{L}\p{N}]+/u', '', (string) ($row['name'] ?? '')));
                $out[] = [
                    'id'    => (int) $row['id'],
                    'name'  => $name,
                    'image' => self::image($row['photo'] ?? null),
                    'from'  => self::dayMonth($row, 'from_md', 'start_date'),
                    'to'    => self::dayMonth($row, 'to_md', 'end_date'),
                ];
            }
            usort($out, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

            return $out;
        });

        // TFBuddy muet ou sans période active : les gammes saisonnières du catalogue du Marketing.
        if ($read['data'] === []) {
            try {
                $local = [];
                foreach (Database::connection()->query(
                    "SELECT sku_ref, name, image_url FROM mar_offer_item
                      WHERE category = 'saison' AND is_active = 1 AND sku_ref LIKE 'erp-saison-%' ORDER BY name"
                )->fetchAll() as $row) {
                    $image = trim((string) ($row['image_url'] ?? ''));
                    $local[] = [
                        'id'    => (int) substr((string) $row['sku_ref'], strlen('erp-saison-')),
                        'name'  => trim((string) preg_replace('/^[^\p{L}\p{N}]+/u', '', (string) $row['name'])),
                        'image' => preg_match('#^https?://#', $image) === 1 ? $image : null,
                        'from'  => null,
                        'to'    => null,
                    ];
                }
                if ($local !== []) {
                    // Dit, jamais en silence : l'écran et le document montrent que les gammes viennent du Marketing.
                    return ['gammes' => $local, 'error' => $read['error'] !== null ? $read['error'] . ' — gammes reprises du catalogue du Marketing.' : null];
                }
            } catch (Throwable) {
                // rien de plus à proposer : l'erreur de TFBuddy reste dite
            }
        }

        return ['gammes' => $read['data'], 'error' => $read['error']];
    }

    /**
     * Coordonnées d'une boutique : nom, adresse, horaires, téléphone. `null` si TFBuddy ne la connaît pas.
     *
     * @return array{shop: ?array{erpShopId:int, name:string, address:string, hours:string, hoursNl:string, phone:string}, error:?string}
     */
    public function shop(int $erpShopId): array
    {
        $read = $this->direct('boutiques', function (): array {
            $rows = [];
            $errors = [];
            foreach (['/api/v1/public/shops', '/api/v1/shops'] as $path) {
                try {
                    foreach (ErpClient::rows($this->lire($path), ['shops']) as $row) {
                        if (!isset($row['id'])) {
                            continue;
                        }
                        $norm = self::shopRow($row);
                        $prev = $rows[$norm['erpShopId']] ?? null;
                        // La route publique prime là où elle a une valeur ; l'autre complète.
                        $rows[$norm['erpShopId']] = $prev === null ? $norm : array_replace($norm, array_filter($prev, static fn ($v): bool => $v !== ''));
                    }
                } catch (Throwable $e) {
                    $errors[] = $e->getMessage();
                }
            }
            if ($rows === [] && $errors !== []) {
                throw new RuntimeException($errors[0]);
            }

            return array_values($rows);
        });

        foreach ($read['data'] as $row) {
            if ((int) $row['erpShopId'] === $erpShopId) {
                return ['shop' => $row, 'error' => $read['error']];
            }
        }

        return ['shop' => null, 'error' => $read['error']];
    }

    /** @return array{erpShopId:int, name:string, address:string, hours:string, hoursNl:string, phone:string, email:string} */
    private static function shopRow(array $row): array
    {
        $full  = trim((string) ($row['representative_name'] ?? $row['name'] ?? ''));
        $city  = trim((string) ($row['city'] ?? ''));
        $short = $city !== '' ? $city : (preg_match('/-\s*([^-]+)$/', $full, $m) === 1 ? trim($m[1]) : $full);
        $street = trim(trim((string) ($row['street'] ?? '')) . ' ' . trim((string) ($row['street_num'] ?? '')));
        $address = trim(implode(', ', array_filter([$street, trim(($row['zip'] ?? '') . ' ' . $city)])), ', ');
        $open  = trim((string) ($row['opening_hours'] ?? ''));
        $close = trim((string) ($row['closing_hours'] ?? ''));
        $h = static fn (string $x): string => (string) preg_replace('/^0?(\d{1,2}):(\d{2}).*$/', '$1h$2', $x);
        $hours = $open !== '' && $close !== '' ? $h($open) . '–' . $h($close) : '';

        return [
            'erpShopId' => (int) $row['id'],
            'name'      => $short,
            'address'   => $address,
            'hours'     => $hours,
            'hoursNl'   => str_replace('h', 'u', $hours),
            'phone'     => trim((string) ($row['phone'] ?? '')),
            // L'e-mail de la boutique, sur sa fiche publique de l'ERP (17/11/2026, dernière page du catalogue).
            'email'     => filter_var(trim((string) ($row['email'] ?? '')), FILTER_VALIDATE_EMAIL) !== false ? trim((string) $row['email']) : '',
        ];
    }

    /**
     * Le jour et le mois d'une période, « JJ/MM » : `from_md` / `to_md` (MMJJ, ex. 1201 = 1er décembre), sinon la
     * date `start_date` / `end_date`. Rien de lisible : null.
     */
    private static function dayMonth(array $row, string $md, string $date): ?string
    {
        if (is_numeric($row[$md] ?? null) && (int) $row[$md] >= 101 && (int) $row[$md] <= 1231) {
            return sprintf('%02d/%02d', (int) $row[$md] % 100, intdiv((int) $row[$md], 100));
        }
        if (is_string($row[$date] ?? null) && preg_match('/^\d{4}-(\d{2})-(\d{2})/', $row[$date], $m) === 1) {
            return $m[2] . '/' . $m[1];
        }

        return null;
    }

    /**
     * Les promotions de TFBuddy qu'un catalogue peut montrer : bundles, « X achetés = Y », promotions de quantité,
     * remises programmées — les ACTIVES (`status=ACTIVE`), liste puis fiche de chacune (la liste ne porte que des
     * compteurs), mises à la forme du module par `ErpPromotionService::normalize`. Mêmes chemins que les autres
     * lectures (compte du Marketing, sinon celui de Social). Une famille illisible n'empêche pas les autres : son
     * erreur est rendue dans `errors`. Gardé 15 minutes.
     *
     * @return array{offers: list<array<string,mixed>>, errors: array<string,string>, error: ?string}
     */
    public function promotions(): array
    {
        $read = $this->direct('promotions', function (): array {
            $normalizer = new \Marketing\Service\ErpPromotionService();
            $offers = [];
            $errors = [];
            // Les listes des quatre familles, ensemble ; puis toutes les fiches, ensemble (la liste ne porte que l'en-tête).
            $this->precharger(array_map(static fn (string $path): array => [$path, ['status' => 'ACTIVE', 'limit' => 100, 'page' => 1]], array_values(self::PROMOTION_FAMILIES)));
            $fiches = [];
            foreach (self::PROMOTION_FAMILIES as $path) {
                try {
                    foreach (ErpClient::rows($this->lire($path, ['status' => 'ACTIVE', 'limit' => 100, 'page' => 1]), ['items']) as $row) {
                        if (isset($row['id'])) {
                            $fiches[] = [$path . '/' . rawurlencode((string) $row['id']), []];
                        }
                    }
                } catch (Throwable) {
                    // dite plus bas, famille par famille
                }
            }
            $this->precharger($fiches);
            foreach (self::PROMOTION_FAMILIES as $family => $path) {
                try {
                    $rows = [];
                    for ($page = 1; $page <= 10; $page++) {
                        $payload = $this->lire($path, ['status' => 'ACTIVE', 'limit' => 100, 'page' => $page]);
                        $items = ErpClient::rows($payload, ['items']);
                        array_push($rows, ...$items);
                        $pagination = $payload['pagination'] ?? ($payload['data']['pagination'] ?? null);
                        $pages = is_array($pagination) ? (int) ($pagination['pages'] ?? 0) : 0;
                        if ($items === [] || ($pages > 0 ? $page >= $pages : count($items) < 100)) {
                            break;
                        }
                    }
                    foreach ($rows as $row) {
                        if (!isset($row['id'])) {
                            continue;
                        }
                        try {
                            $full = ErpClient::rows($this->lire($path . '/' . rawurlencode((string) $row['id'])));
                            if ($full !== []) {
                                $row = array_merge($row, $full[0]);
                            }
                        } catch (Throwable) {
                            // La fiche illisible : la ligne de la liste, sans sa composition.
                        }
                        $offer = $normalizer->normalize($family, $row);
                        if ($offer['erpId'] > 0) {
                            $offers[] = $offer;
                        }
                    }
                } catch (Throwable $e) {
                    $errors[$family] = $e->getMessage();
                }
            }
            if ($offers === [] && count($errors) === count(self::PROMOTION_FAMILIES)) {
                throw new RuntimeException((string) reset($errors));
            }

            return ['offers' => $offers, 'errors' => $errors];
        });

        return ['offers' => $read['data']['offers'] ?? [], 'errors' => $read['data']['errors'] ?? [], 'error' => $read['error']];
    }

    /**
     * Les remises programmées actives d'une boutique (`GET /shops/{id}/scheduled-product-discounts/active`) : leurs
     * identifiants. La réponse n'est pas décrite par le swagger : une ligne porte `id_promotion`, `promotion_id` ou
     * son `id`. Illisible : `ids` null (la liste du réseau, filtrée par ses dates et ses boutiques, fait foi).
     *
     * @return array{ids: ?list<int>, error: ?string}
     */
    public function activeScheduledDiscounts(int $erpShopId): array
    {
        $read = $this->direct('remises-actives:' . $erpShopId, function () use ($erpShopId): array {
            $ids = [];
            foreach (ErpClient::rows($this->lire('/api/v1/shops/' . $erpShopId . '/scheduled-product-discounts/active'), ['items']) as $row) {
                $id = $row['id_promotion'] ?? $row['promotion_id'] ?? (is_array($row['promotion'] ?? null) ? ($row['promotion']['id'] ?? null) : null) ?? $row['id'] ?? null;
                if (is_numeric($id) && (int) $id > 0) {
                    $ids[] = (int) $id;
                }
            }

            return ['ids' => array_values(array_unique($ids))];
        });

        return ['ids' => $read['error'] !== null ? null : ($read['data']['ids'] ?? null), 'error' => $read['error']];
    }

    private static function image(mixed $value): ?string
    {
        $url = is_array($value) ? (string) ($value['url'] ?? '') : '';

        return preg_match('#^https://#', $url) === 1 ? $url : null;
    }

    /**
     * Une lecture en direct : l'ERP est appelé, et la réponse mise en forme reste pour la requête (une même lecture
     * n'est pas refaite pour composer le même document). En échec : une liste vide et l'erreur — aucune ancienne copie.
     *
     * @param callable(): array<mixed> $read
     * @return array{data: array<mixed>, error: ?string, readAt: ?string}
     */
    private function direct(string $key, callable $read): array
    {
        $this->portee();
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }
        try {
            return $this->memo[$key] = ['data' => $read(), 'error' => null, 'readAt' => gmdate('c')];
        } catch (Throwable $e) {
            return $this->memo[$key] = ['data' => [], 'error' => $e->getMessage(), 'readAt' => null];
        }
    }

    /** Oublie les lectures de la requête en cours, pour tous les objets (tests : une « nouvelle requête »). */
    public static function purge(): void
    {
        self::$purges++;
    }
}
