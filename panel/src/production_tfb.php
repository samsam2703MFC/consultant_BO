<?php
declare(strict_types=1);

require_once __DIR__ . '/doc_magasin.php';

/**
 * Dashboard magasin › La journée › PRODUCTION, les onglets repris de TF Buddy (03/12/2026, module 5 du transfert ; Sam :
 * « fais tout »). Paramètres, Plan de production, Clôture et Fours restent l'application /production du cockpit (dans
 * son cadre) ; ce module ajoute deux écrans du menu Production du panel TF Buddy :
 *   - MODÈLE DE LA SEMAINE (production/weekly-template) : pour chaque produit, la quantité à produire du lundi au
 *     dimanche, et les exceptions des jours d'événement de la semaine ; les ventes des six dernières semaines et la
 *     proposition de TF Buddy ; la liste de production en PDF ;
 *   - RETOURS : le rapprochement du jour de TF Buddy (production-reconciliation : stock d'ouverture, production, ventes,
 *     remboursements et retours, attendu, compté, écart, ajustement ; la validation), et le retour physique d'une vente
 *     (production/physical-returns : revendable, remis en stock, ou jeté).
 * Tout est lu et écrit dans TF Buddy, rien n'est gardé ici.
 *
 * Décidé le 03/12/2026 (« fais tout » : les réponses recommandées, sans attente) : (1) les deux onglets s'ajoutent à la
 * page Production, le modèle avant le plan, les retours après la clôture ; (2) le modèle se change produit par produit,
 * avec la révision lue (un autre poste qui l'a changé entre-temps fait refuser l'enregistrement : on relit) ; un produit
 * obligatoire garde au moins 1 pièce chaque jour ; (3) la proposition de TF Buddy remplit les cases vides seulement, à
 * la demande ; (4) le rapprochement se valide en entier (toutes les lignes, la version lue, une clé d'opération), un
 * recomptage exige une raison ; (5) un retour physique exige une raison, la quantité ne dépasse pas ce qui reste de la
 * vente ; (6) le PDF est composé au gabarit des documents (panel/src/doc_magasin.php), l'original TF Buddy à côté ;
 * (7) pas de compte au rail ; rien au téléphone.
 *
 * Les routes et les champs sont ceux que le panel TF Buddy appelle (dépôt ThaiZu/tfb-panel : repositories/Production/
 * WeeklyTemplateRepository.php, ProductionRepository.php ; controllers/Production/ProductionReconciliationController.php ;
 * public/assets/js/production-weekly-template.js, production-reconciliation.js, shop-production-workspace.js). Le compte
 * du magasin d'abord (achTf, panel/src/achats.php) ; les routes /panel/… ne répondent qu'à lui. Toute écriture l'exige.
 *
 *   GET  /dashboard/production/modele?shop=&date=              le modèle de la semaine de cette date
 *   GET  /dashboard/production/suggestions?shop=&date=&ids=    les ventes des six semaines et la proposition, par produit
 *   GET  /dashboard/production/retours?shop=&date=             le rapprochement du jour et les ventes à reprendre
 *   GET  /dashboard/production/document?shop=&type=liste&date=&jours=&durees=&obligatoire=   la liste de production (PDF)
 *   POST /dashboard/production/{modele|approuver|retour}
 */

const PTF_JOURS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
const PTF_JOURS_COURTS = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
const PTF_DUREES = ['SSL' => 'courte conservation', 'MSL' => 'conservation moyenne', 'LSL' => 'longue conservation'];
const PTF_MAX = 99999999;
/** Les alertes du rapprochement (`warnings`), comme le panel les dit (production-reconciliation.json, pr_warning_*). */
const PTF_ALERTES = [
    'missing_opening' => 'stock d’ouverture inconnu',
    'missing_count' => 'pas de comptage',
    'negative_expected' => 'stock attendu négatif',
    'unmapped_sale' => 'une vente n’est reliée à aucun produit',
    'unmapped_portion' => 'une portion vendue n’a pas de conversion',
    'missing_shop_product' => 'produit non relié au magasin',
    'later_checkpoint' => 'un inventaire plus récent existe : vérifiez avant d’ajuster le stock',
    'open_kitchen_day' => 'la journée n’est pas clôturée dans Kitchen',
    'refund_distinct_from_return' => 'le remboursement diffère du retour physique',
    'missing_kitchen_day' => 'aucune journée enregistrée dans Kitchen',
    'empty_day' => 'aucun article à rapprocher ce jour',
    'unposted_sale_after_count' => 'une vente après le comptage n’a pas de mouvement de stock',
    'movement_time_uncertain' => 'une vente ou un retour a pu avoir lieu pendant le comptage',
];
/** Les alertes qui disent qu'une donnée manque (le panel les range à part : « Données manquantes »). */
const PTF_MANQUES = ['missing_opening', 'missing_shop_product', 'unmapped_sale', 'unmapped_portion'];
const PTF_ETATS = ['open' => 'à rapprocher', 'approved' => 'validé', 'review_required' => 'à vérifier à nouveau', 'disabled' => 'hors pilote'];

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────────────────────────── */

/** Une quantité de TF Buddy (« 12.0000 ») en nombre ; null si elle n'en est pas une. */
function ptfQ($v): ?float { return is_numeric($v) ? round((float) $v, 4) : null; }

/** Une quantité envoyée à TF Buddy : au plus quatre décimales, sans zéros inutiles (« 12 », « 0.5 »). */
function ptfEnvoi(float $q): string { $s = rtrim(rtrim(number_format($q, 4, '.', ''), '0'), '.'); return $s === '' || $s === '-0' ? '0' : $s; }

/** Une quantité saisie : [nombre | null, erreur | null]. Point ou virgule, au plus quatre décimales, 0 ou plus. */
function ptfSaisie($v, bool $entier = false, float $max = 999999999.0): array
{
    $t = str_replace(',', '.', trim(is_scalar($v) ? (string) $v : ''));
    if ($t === '') { return [null, 'quantité manquante']; }
    if (!preg_match($entier ? '/^\d{1,9}$/' : '/^\d{1,10}(\.\d{1,4})?$/', $t)) { return [null, $entier ? 'un nombre entier de pièces, 0 ou plus' : 'une quantité, 0 ou plus, au plus quatre décimales']; }
    $q = (float) $t;
    return $q > $max ? [null, 'quantité trop grande'] : [$q, null];
}

/** Un horodatage UTC de TF Buddy, à l'heure du magasin (Europe/Brussels) : « 14:32 », ou « 03/12/2026 à 14:32 ». */
function ptfLocal($v, bool $jour = false): ?string
{
    $v = trim(is_scalar($v) ? (string) $v : '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $v)) { return null; }
    try { $d = new DateTimeImmutable($v, new DateTimeZone('UTC')); } catch (Throwable $e) { return null; }
    $d = $d->setTimezone(new DateTimeZone('Europe/Brussels'));
    return $d->format($jour ? 'd/m/Y \à H:i' : 'H:i');
}

/** Le lundi de la semaine d'une date, et ses sept jours. */
function ptfSemaine(string $date): array
{
    $d = new DateTimeImmutable($date . ' 12:00:00');
    $lundi = $d->modify('-' . ((int) $d->format('N') - 1) . ' days');
    $J = [];
    for ($i = 0; $i < 7; $i++) { $J[] = $lundi->modify('+' . $i . ' days')->format('Y-m-d'); }
    return $J;
}

/** Un objet de TF Buddy, déballé autant de fois qu'il le faut (`{success, data: {data: {…}}}`). */
function ptfObjet($c, string $cle): ?array
{
    for ($i = 0; $i < 3 && is_array($c); $i++) {
        if (array_key_exists($cle, $c)) { return $c; }
        $c = is_array($c['data'] ?? null) && !array_is_list($c['data']) ? $c['data'] : null;
    }
    return null;
}

/** Un produit du modèle (`products[]`). */
function ptfProduit(array $p, array $evts): array
{
    $J = is_array($p['weekdays'] ?? null) ? array_values($p['weekdays']) : null;
    $jours = [];
    for ($i = 0; $i < 7; $i++) { $v = $J[$i] ?? null; $jours[] = is_numeric($v) ? (int) $v : null; }
    $ex = [];
    foreach ((array) ($p['overrides'] ?? []) as $date => $q) { if (achDate((string) $date) !== null) { $ex[(string) $date] = is_numeric($q) ? (int) $q : null; } }
    $oblig = !empty($p['is_mandatory_assortment']);
    $vide = $J === null || in_array(null, $jours, true) || ($oblig && min(array_map(static fn ($x) => $x ?? 0, $jours)) < 1);
    $duree = strtoupper(pclTexte($p['shelf_life_category'] ?? ''));
    return ['id' => (int) ($p['id_product'] ?? 0), 'nom' => pclTexte($p['name'] ?? '') ?: 'produit n° ' . (int) ($p['id_product'] ?? 0),
        'categorie' => pclTexte($p['category_name'] ?? '') ?: 'sans catégorie', 'secteur' => pclTexte($p['sector_name'] ?? '') ?: null,
        'jours' => $jours, 'exceptions' => $ex, 'revision' => (int) ($p['revision'] ?? 0), 'obligatoire' => $oblig, 'saison' => !empty($p['is_seasonal']),
        'duree' => isset(PTF_DUREES[$duree]) ? $duree : null, 'aCompleter' => $vide];
}

/** La quantité d'un produit un jour donné de la semaine : l'exception de la date, sinon le jour du modèle. */
function ptfQuantiteDu(array $p, string $date, int $i): ?int
{
    return array_key_exists($date, $p['exceptions']) && $p['exceptions'][$date] !== null ? $p['exceptions'][$date] : $p['jours'][$i];
}

/** Le modèle lu : [modèle mis en forme | null, réponse]. */
function ptfModeleLu(int $shop, string $date): array
{
    [$d, $r] = achLire('/panel/shops/' . $shop . '/production/weekly-template?date=' . $date, 40);
    $o = ptfObjet($d, 'products');
    if ($o === null) { return [null, $r]; }
    if (isset($o['shop_id']) && (int) $o['shop_id'] !== $shop) { return [null, ['code' => 502, 'corps' => null, 'refus' => false]]; }
    $semaine = ptfSemaine($date);
    $evts = [];
    foreach ((array) ($o['events'] ?? []) as $e) {
        $j = achDate($e['event_date'] ?? '');
        if (!is_array($e) || $j === null) { continue; }
        $evts[] = ['date' => $j, 'nom' => pclTexte($e['name'] ?? '') ?: 'événement', 'comparaison' => achDate($e['comparison_date'] ?? ''),
            'jour' => array_search($j, $semaine, true)];
    }
    usort($evts, static fn ($a, $b) => strcmp($a['date'], $b['date']));
    $P = array_values(array_filter(array_map(static fn ($p) => ptfProduit($p, $evts), array_filter((array) $o['products'], 'is_array')), static fn ($p) => $p['id'] > 0));
    usort($P, static fn ($a, $b) => strcoll(mb_strtolower($a['categorie']), mb_strtolower($b['categorie'])) ?: strcoll(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    return [['semaine' => $semaine, 'evenements' => $evts, 'produits' => $P, 'lot' => max(1, min(50, (int) ($o['batch_size'] ?? 20)))], $r];
}

/** Le résumé du modèle : les pièces de chaque jour de la semaine (exceptions comprises), ce qui reste à compléter. */
function ptfResumeModele(array $M): array
{
    $tot = array_fill(0, 7, 0);
    $r = ['n' => count($M['produits']), 'aCompleter' => 0, 'obligatoires' => 0, 'saison' => 0];
    foreach ($M['produits'] as $p) {
        foreach ($M['semaine'] as $i => $date) { $tot[$i] += (int) (ptfQuantiteDu($p, $date, $i) ?? 0); }
        $r['aCompleter'] += $p['aCompleter'] ? 1 : 0;
        $r['obligatoires'] += $p['obligatoire'] ? 1 : 0;
        $r['saison'] += $p['saison'] ? 1 : 0;
    }
    return $r + ['pieces' => $tot];
}

/** Une mesure des six semaines (`statistics.weekdays[n]` ou `events[date]`). */
function ptfMesure($m): ?array
{
    if (!is_array($m)) { return null; }
    $ech = [];
    foreach ((array) ($m['samples'] ?? []) as $s) { if (is_array($s) && achDate($s['date'] ?? '') !== null) { $ech[] = ['date' => $s['date'], 'q' => ptfQ($s['quantity'] ?? null)]; } }
    return ['moyenne' => ptfQ($m['average'] ?? null), 'propose' => is_numeric($m['suggested'] ?? null) ? (int) round((float) $m['suggested']) : null,
        'vus' => (int) ($m['observed_days'] ?? count($ech)), 'attendus' => (int) ($m['expected_days'] ?? 6), 'echantillons' => $ech];
}

/** Une ligne du rapprochement (`lines[]`), avec ce qui a été validé avant (`approval.lines[]`). */
function ptfLigne(array $l, ?array $avant): array
{
    $al = array_values(array_unique(array_filter(array_map(static fn ($w) => is_string($w) ? $w : (is_array($w) ? (string) ($w['code'] ?? '') : ''), (array) ($l['warnings'] ?? [])))));
    $attendu = ptfQ($l['expected_quantity'] ?? null);
    $compte = ptfQ($l['counted_quantity'] ?? null);
    $ecart = ptfQ($l['difference'] ?? null) ?? ($compte !== null && $attendu !== null ? round($compte - $attendu, 4) : null);
    $manque = $compte === null || $attendu === null || ptfQ($l['current_quantity'] ?? null) === null || array_intersect($al, PTF_MANQUES) !== [];
    $etat = !empty($l['requires_recount']) ? 'recompter' : ($manque ? 'manque' : ($ecart !== null && abs($ecart) > 0.00005 ? 'ecart' : 'ok'));
    return ['id' => (int) ($l['product_id'] ?? 0), 'nom' => pclTexte($l['name'] ?? '') ?: 'produit n° ' . (int) ($l['product_id'] ?? 0),
        'unite' => pclTexte($l['unit'] ?? '') ?: null, 'ouverture' => ptfQ($l['opening_quantity'] ?? null), 'production' => ptfQ($l['production_quantity'] ?? null),
        'autres' => ptfQ($l['other_quantity'] ?? null), 'vendus' => ptfQ($l['sold_quantity'] ?? null), 'vendusBruts' => ptfQ($l['gross_sold_quantity'] ?? null),
        'rembourses' => ptfQ($l['refunded_quantity'] ?? null), 'retournes' => ptfQ($l['returned_quantity'] ?? null), 'avantOuverture' => ptfQ($l['before_opening_quantity'] ?? null),
        'attendu' => $attendu, 'compte' => $compte, 'stock' => ptfQ($l['current_quantity'] ?? null), 'ajustement' => ptfQ($l['adjustment_quantity'] ?? null),
        'apres' => ptfQ($l['subsequent_quantity'] ?? null) ?? 0.0, 'ecart' => $ecart, 'compteA' => ptfLocal($l['counted_at_utc'] ?? null),
        'recompter' => !empty($l['requires_recount']), 'peutRecompter' => !empty($l['can_recount_now']),
        'alertes' => array_map(static fn ($c) => PTF_ALERTES[$c] ?? 'vérification requise', $al), 'etat' => $etat,
        'confirmeAvant' => $avant !== null ? ptfQ($avant['confirmed_quantity'] ?? null) : null, 'raisonAvant' => $avant !== null ? (pclTexte($avant['reason'] ?? '') ?: null) : null,
        'ajustementAvant' => $avant !== null ? ptfQ($avant['adjustment_quantity'] ?? null) : null];
}

/** Le rapprochement lu : [rapprochement | null, réponse]. */
function ptfRapprochementLu(int $shop, string $date, $brut = null, ?array $rep = null): array
{
    if ($brut === null && $rep === null) { [$brut, $rep] = achLire('/shops/' . $shop . '/production-reconciliation?date=' . $date, 40); }
    $o = ptfObjet($brut, 'lines');
    if ($o === null) { return [null, $rep ?? ['code' => 502, 'corps' => null, 'refus' => false]]; }
    if (isset($o['shop_id']) && (int) $o['shop_id'] !== $shop) { return [null, ['code' => 502, 'corps' => null, 'refus' => false]]; }
    $ap = is_array($o['approval'] ?? null) ? $o['approval'] : null;
    $avant = [];
    foreach ((array) ($ap['lines'] ?? []) as $x) { if (is_array($x) && isset($x['product_id'])) { $avant[(int) $x['product_id']] = $x; } }
    $L = array_values(array_filter(array_map(static fn ($l) => ptfLigne($l, $avant[(int) ($l['product_id'] ?? 0)] ?? null), array_filter((array) $o['lines'], 'is_array')), static fn ($l) => $l['id'] > 0));
    $rang = ['recompter' => 0, 'manque' => 1, 'ecart' => 2, 'ok' => 3];
    usort($L, static fn ($a, $b) => [$rang[$a['etat']], mb_strtolower($a['nom'])] <=> [$rang[$b['etat']], mb_strtolower($b['nom'])]);
    $statut = pclTexte($o['status'] ?? '') ?: 'open';
    $pilote = !array_key_exists('pilot_enabled', $o) || !empty($o['pilot_enabled']);
    $par = $ap !== null ? (is_array($ap['approved_by'] ?? null) ? (pclTexte($ap['approved_by']['name'] ?? '') ?: (isset($ap['approved_by']['id']) ? 'n° ' . (int) $ap['approved_by']['id'] : null)) : (pclTexte($ap['approved_by'] ?? '') ?: null)) : null;
    $alertes = array_values(array_map(static fn ($c) => PTF_ALERTES[$c] ?? 'vérification requise', array_filter((array) ($o['warnings'] ?? []), static fn ($c) => is_string($c) && $c !== 'empty_day')));
    $res = ['n' => count($L), 'ecarts' => 0, 'manques' => 0, 'recompter' => 0, 'ok' => 0];
    foreach ($L as $l) { $res[['recompter' => 'recompter', 'manque' => 'manques', 'ecart' => 'ecarts', 'ok' => 'ok'][$l['etat']]]++; }
    return [['date' => achDate($o['date'] ?? '') ?? $date, 'version' => pclTexte($o['version'] ?? ''), 'statut' => $pilote ? $statut : 'disabled',
        'statutTexte' => PTF_ETATS[$pilote ? $statut : 'disabled'] ?? 'à rapprocher', 'pilote' => $pilote, 'peutValider' => $pilote && !empty($o['can_approve']),
        'aujourdhui' => achDate($o['today'] ?? '') ?? date('Y-m-d'), 'alertes' => $alertes,
        'validation' => $ap !== null ? ['par' => $par, 'le' => ptfLocal($ap['approved_at'] ?? null, true)] : null,
        'lignes' => $L, 'resume' => $res], $rep];
}

/** Une vente à reprendre (`physical_return_sales.sales[]`). */
function ptfVente(array $s, array $noms): ?array
{
    $id = (string) ($s['sale_movement_id'] ?? '');
    if (!preg_match('/^[1-9]\d{0,19}$/', $id)) { return null; }
    $p = (int) ($s['id_product'] ?? 0);
    return ['id' => $id, 'produit' => $p, 'nom' => $noms[$p] ?? ('produit n° ' . $p), 'heure' => ptfLocal($s['occurred_at'] ?? null),
        'vendu' => ptfQ($s['issued_quantity'] ?? null), 'repris' => ptfQ($s['returned_quantity'] ?? null), 'reste' => ptfQ($s['remaining_quantity'] ?? null)];
}

/* ── Les lectures ───────────────────────────────────────────────────────────────────────────────────────────────── */

/** GET /dashboard/production/modele?date= — le modèle de la semaine de cette date. */
function ep_production_modele(int $shop): array
{
    @set_time_limit(60);
    $date = achDate($_GET['date'] ?? '') ?? date('Y-m-d');
    [$M, $r] = ptfModeleLu($shop, $date);
    if ($M === null) { return achIllisible($r, 'le modèle de la semaine'); }
    return ['ok' => true, 'date' => $date] + $M + ['resume' => ptfResumeModele($M), 'magasin' => caiMagasin()];
}

/** GET /dashboard/production/suggestions?date=&ids=1,2 — les ventes des six semaines et la proposition de TF Buddy. */
function ep_production_suggestions(int $shop): array
{
    $date = achDate($_GET['date'] ?? '') ?? date('Y-m-d');
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($_GET['ids'] ?? ''))), static fn ($x) => $x > 0))), 0, 50);
    if ($ids === []) { http_response_code(400); return ['error' => 'produits manquants']; }
    [$d, $r] = achLire('/panel/shops/' . $shop . '/production/weekly-template/statistics?' . http_build_query(['date' => $date, 'products' => implode(',', $ids), 'mode' => 'product']), 40);
    $o = ptfObjet($d, 'products');
    if ($o === null) { return achIllisible($r, 'les ventes des six dernières semaines'); }
    if (isset($o['shop_id']) && (int) $o['shop_id'] !== $shop) { return achIllisible(['code' => 502, 'corps' => null, 'refus' => false], 'les ventes des six dernières semaines'); }
    $out = [];
    foreach ((array) $o['products'] as $p) {
        $id = (int) ($p['id_product'] ?? 0);
        if (!is_array($p) || !in_array($id, $ids, true)) { continue; }
        $J = [];
        for ($i = 1; $i <= 7; $i++) { $J[] = ptfMesure($p['weekdays'][$i] ?? $p['weekdays'][(string) $i] ?? null); }
        $E = [];
        foreach ((array) ($p['events'] ?? []) as $k => $m) { if (achDate((string) $k) !== null) { $E[(string) $k] = ptfMesure($m); } }
        $out[(string) $id] = ['jours' => $J, 'evenements' => $E];
    }
    return ['ok' => true, 'date' => $date, 'produits' => $out];
}

/** GET /dashboard/production/retours?date= — le rapprochement du jour et les ventes dont un retour peut se reprendre. */
function ep_production_retours(int $shop): array
{
    @set_time_limit(60);
    $date = achDate($_GET['date'] ?? '') ?? date('Y-m-d');
    $D = achParallele([
        'r' => '/shops/' . $shop . '/production-reconciliation?date=' . $date,
        'v' => '/panel/shops/' . $shop . '/production/physical-returns/sales?' . http_build_query(['date' => $date, 'limit' => 100]),
    ], 40);
    [$R, $rep] = ptfRapprochementLu($shop, $date, $D['r'], $D['r'] === null ? null : ['code' => 200]);
    if ($R === null && $D['r'] === null) { [$R, $rep] = ptfRapprochementLu($shop, $date); }
    if ($R === null) { return achIllisible($rep ?? ['code' => 502, 'corps' => null, 'refus' => false], 'le rapprochement du jour'); }
    $noms = [];
    foreach ($R['lignes'] as $l) { $noms[$l['id']] = $l['nom']; }
    $V = null;
    $vo = ptfObjet($D['v'], 'sales');
    // Le nom d'un produit vendu qui n'est pas au rapprochement : celui du modèle de la semaine.
    if ($vo !== null && array_filter((array) $vo['sales'], static fn ($s) => is_array($s) && !isset($noms[(int) ($s['id_product'] ?? 0)])) !== []) {
        [$M] = ptfModeleLu($shop, $date);
        foreach ($M['produits'] ?? [] as $p) { $noms[$p['id']] = $noms[$p['id']] ?? $p['nom']; }
    }
    if ($vo !== null && (!isset($vo['shop_id']) || (int) $vo['shop_id'] === $shop)) {
        $V = array_values(array_filter(array_map(static fn ($s) => is_array($s) ? ptfVente($s, $noms) : null, (array) $vo['sales'])));
    }
    return ['ok' => true] + $R + ['ventes' => $V, 'ventesSuite' => $vo !== null && !empty($vo['next_cursor']), 'magasin' => caiMagasin()];
}

/* ── Le document ────────────────────────────────────────────────────────────────────────────────────────────────── */

/** GET /dashboard/production/document?type=liste&date=&jours=1,2&durees=SSL,MSL&obligatoire=all|mandatory|optional. */
function ep_production_document(): void
{
    $json = static function (int $code, string $msg): void {
        http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit;
    };
    $shop = achShop();
    if ($shop <= 0 || ($_GET['type'] ?? 'liste') !== 'liste') { $json(400, 'document inconnu'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { $json(503, 'TF Buddy n’est pas configuré au cockpit'); }
    @set_time_limit(90);
    $date = achDate($_GET['date'] ?? '') ?? date('Y-m-d');
    $jours = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($_GET['jours'] ?? '1,2,3,4,5,6,7'))), static fn ($x) => $x >= 1 && $x <= 7)));
    sort($jours);
    if ($jours === []) { $jours = range(1, 7); }
    $durees = array_values(array_intersect(array_map('strtoupper', explode(',', (string) ($_GET['durees'] ?? 'SSL,MSL,LSL'))), array_keys(PTF_DUREES)));
    if ($durees === []) { $durees = array_keys(PTF_DUREES); }
    $oblig = in_array($_GET['obligatoire'] ?? '', ['mandatory', 'optional'], true) ? $_GET['obligatoire'] : 'all';
    if (!empty($_GET['original'])) {
        dmOriginal('/panel/shops/' . $shop . '/production/weekly-template/pdf?' . http_build_query(['days' => implode(',', $jours), 'shelf_lives' => implode(',', $durees), 'mandatory' => $oblig]),
            dmFichier('Liste-de-production', 'TF-Buddy', $date));
    }
    [$M, $r] = ptfModeleLu($shop, $date);
    if ($M === null) { $json(!empty($r['refus']) ? 403 : 502, 'TF Buddy ne rend pas le modèle de la semaine (' . pclMotif($r) . ').'); }
    $m = dmMagasin($shop);
    $html = ptfDocListe($M, $m, $jours, $durees, $oblig);
    $fichier = dmFichier('Liste-de-production', dmCourt($m), 'semaine-du-' . $M['semaine'][0]);
    dmSortie($html, $fichier, dmPied($m, 'Liste de production', 'fr'), 'fr', count($jours) > 4);
}

/** La liste de production d'une semaine : par catégorie, la quantité de chaque jour choisi (l'exception d'un événement d'abord). */
function ptfDocListe(array $M, array $m, array $jours, array $durees, string $oblig): string
{
    $S = $M['semaine'];
    $evParJour = [];
    foreach ($M['evenements'] as $e) { if ($e['jour'] !== false) { $evParJour[$e['jour']][] = $e['nom']; } }
    $cols = [['Produit', '']];
    foreach ($jours as $n) {
        $cols[] = [PTF_JOURS_COURTS[$n - 1] . ' ' . substr($S[$n - 1], 8, 2) . '/' . substr($S[$n - 1], 5, 2) . (isset($evParJour[$n - 1]) ? ' *' : ''), 'num', count($jours) > 4 ? 19 : 24];
    }
    $P = array_values(array_filter($M['produits'], static function ($p) use ($durees, $oblig) {
        if ($p['duree'] !== null && !in_array($p['duree'], $durees, true)) { return false; }
        if ($p['duree'] === null && count($durees) < 3) { return false; }
        return $oblig === 'all' || ($oblig === 'mandatory') === $p['obligatoire'];
    }));
    $L = []; $cat = null; $tot = array_fill(0, 7, 0); $nP = 0;
    foreach ($P as $p) {
        $q = [];
        foreach ($jours as $n) { $q[$n] = ptfQuantiteDu($p, $S[$n - 1], $n - 1); }
        if (array_sum(array_map(static fn ($x) => $x ?? 0, $q)) <= 0 && !in_array(null, $q, true)) { continue; }
        if ($p['categorie'] !== $cat) { $cat = $p['categorie']; $L[] = ['groupe' => $cat]; }
        $l = [['t' => $p['nom'], 's' => $p['obligatoire'] ? 'obligatoire' : '']];
        foreach ($jours as $n) {
            $v = $q[$n];
            $ex = array_key_exists($S[$n - 1], $p['exceptions']) && $p['exceptions'][$S[$n - 1]] !== null;
            $l[] = $v === null ? ['t' => 'à compléter', 'c' => 'att'] : ['t' => (string) $v, 'b' => $ex];
            $tot[$n - 1] += (int) ($v ?? 0);
        }
        $L[] = $l; $nP++;
    }
    if ($L !== []) {
        $t = [['t' => 'Total des pièces', 'b' => true]];
        foreach ($jours as $n) { $t[] = ['t' => (string) $tot[$n - 1], 'b' => true]; }
        $L[] = ['total' => $t];
    }
    $filtre = implode(' · ', array_filter([count($durees) < 3 ? implode(', ', array_map(static fn ($d) => PTF_DUREES[$d], $durees)) : '',
        $oblig === 'mandatory' ? 'produits obligatoires' : ($oblig === 'optional' ? 'produits non obligatoires' : '')]));
    $corps = dmTuiles([['Semaine du', dmDate($S[0]), null, 'au ' . dmDate($S[6])], ['Produits', (string) $nP], ['Jours', (string) count($jours)],
        ['Pièces', (string) array_sum($tot), null, 'sur les jours choisis']])
        . dmTitre('Liste de production' . ($filtre !== '' ? ' · ' . $filtre : ''))
        . dmTable($cols, $L, 'Aucun produit à produire ces jours-là.');
    $notes = [];
    foreach ($M['evenements'] as $e) {
        if ($e['jour'] !== false && in_array($e['jour'] + 1, $jours, true)) { $notes[] = '* ' . PTF_JOURS[$e['jour']] . ' ' . dmDate($e['date']) . ' : ' . $e['nom'] . ($e['comparaison'] ? ' (référence : ' . dmDate($e['comparaison']) . ')' : ''); }
    }
    $corps .= dmNote(implode(' — ', array_merge($notes, ['En gras : la quantité d’exception d’un jour d’événement. Modèle de la semaine de TF Buddy, lu le ' . date('d/m/Y à H:i') . '.'])));
    return dmDoc(['type' => 'Liste de production', 'refs' => dmCourt($m) . ' · semaine du ' . dmDate($S[0]) . ' au ' . dmDate($S[6]), 'corps' => $corps, 'paysage' => count($jours) > 4,
        'pied' => dmPied($m, 'Liste de production · semaine du ' . dmDate($S[0]), 'fr'), 'titre' => 'Liste de production ' . dmCourt($m)]);
}

/* ── Les écritures ──────────────────────────────────────────────────────────────────────────────────────────────── */

function ptfJournal(int $shop, string $msg): void
{
    if (function_exists('journalAdd')) { try { journalAdd('dashboard', 'production', null, 'Magasin ' . $shop . ' : ' . $msg); } catch (Throwable $e) { /* le journal ne bloque pas */ } }
}

/** Un refus de TF Buddy sur ces écritures, dit au magasin. */
function ptfEchec(array $r, string $quoi, string $conflit): array
{
    $c = $r['corps'] ?? null;
    $nom = is_array($c) ? strtoupper(pclTexte($c['description'] ?? $c['message'] ?? $c['code'] ?? ($c['data']['description'] ?? ''))) : '';
    if (empty($r['refus']) && $nom === 'PRODUCTION_MANDATORY_MINIMUM') { http_response_code(422); return ['error' => 'TF Buddy refuse ' . $quoi . ' : un produit obligatoire garde au moins 1 pièce chaque jour.']; }
    if (empty($r['refus']) && (int) ($r['code'] ?? 0) === 409) { http_response_code(409); return ['error' => 'TF Buddy refuse ' . $quoi . ' : ' . $conflit, 'relire' => true]; }
    return achEchec($r, $quoi);
}

/** POST /dashboard/production/{action}. */
function wr_production(string $action): array
{
    $b = body();
    $shop = achShop($b);
    if ($shop <= 0) { return achMauvaisShop(); }
    $mal = static function (string $m): array { http_response_code(400); return ['error' => $m]; };
    $emp = achEmploye();
    @set_time_limit(60);
    $date = achDate($b['date'] ?? '');
    if ($date === null) { return $mal('date manquante'); }
    $cle = (string) ($b['cle'] ?? '');
    switch ($action) {
        case 'modele': {
            $id = (int) ($b['id'] ?? 0);
            if ($id <= 0) { return $mal('produit manquant'); }
            if (!is_numeric($b['revision'] ?? null)) { return $mal('révision manquante : relisez le modèle'); }
            $J = $b['jours'] ?? null;
            if (!is_array($J) || count($J) !== 7) { return $mal('les sept jours de la semaine'); }
            $jours = [];
            foreach (array_values($J) as $i => $v) {
                if ($v === null || $v === '') { $jours[] = null; continue; }
                [$q, $err] = ptfSaisie($v, true, PTF_MAX);
                if ($err !== null) { return $mal(PTF_JOURS[$i] . ' : ' . $err); }
                $jours[] = (int) $q;
            }
            if ($emp === null) { return achSansMagasin('changer le modèle de la semaine'); }
            [$M, $r] = ptfModeleLu($shop, $date);
            if ($M === null) { return achEchec($r, 'la lecture du modèle'); }
            $p = null;
            foreach ($M['produits'] as $x) { if ($x['id'] === $id) { $p = $x; } }
            if ($p === null) { return caiPasAMoi('Ce produit n’est pas dans le modèle de ce magasin.'); }
            if ($p['obligatoire'] && array_filter($jours, static fn ($q) => $q === null || $q < 1) !== []) { return $mal('produit obligatoire : au moins 1 pièce chaque jour'); }
            $ex = [];
            $dates = array_column($M['evenements'], 'date');
            foreach ((array) ($b['exceptions'] ?? []) as $d => $v) {
                if (!in_array((string) $d, $dates, true)) { return $mal('cette date n’est pas un jour d’événement de la semaine'); }
                if ($v === null || $v === '') {
                    if (array_key_exists((string) $d, $p['exceptions'])) { $ex[] = ['date' => (string) $d, 'quantity' => null]; }
                    continue;
                }
                [$q, $err] = ptfSaisie($v, true, PTF_MAX);
                if ($err !== null) { return $mal(dmDate((string) $d) . ' : ' . $err); }
                if ($p['obligatoire'] && $q < 1) { return $mal('produit obligatoire : au moins 1 pièce, même un jour d’événement'); }
                $ex[] = ['date' => (string) $d, 'quantity' => (int) $q];
            }
            [$ok, $r] = achEcrire('PUT', '/panel/shops/' . $shop . '/production/weekly-template/products/' . $id, ['expected_revision' => (int) $b['revision'], 'weekdays' => $jours, 'overrides' => $ex]);
            if (!$ok) { return ptfEchec($r, 'ce modèle', 'quelqu’un l’a changé depuis la lecture (ou il est déjà enregistré) : relisez et comparez.'); }
            $o = ptfObjet($r['corps'] ?? null, 'revision') ?? [];
            ptfJournal($shop, 'modèle de la semaine de ' . $p['nom'] . ' : ' . implode(' · ', array_map(static fn ($q, $i) => PTF_JOURS_COURTS[$i] . ' ' . ($q ?? '—'), $jours, array_keys($jours))));
            return ['ok' => true, 'id' => $id, 'nom' => $p['nom'], 'revision' => (int) ($o['revision'] ?? ((int) $b['revision'] + 1)), 'jours' => $jours, 'exceptions' => $ex];
        }
        case 'approuver': {
            if (!preg_match('/^[A-Za-z0-9._:-]{8,80}$/', $cle)) { return $mal('clé d’opération manquante'); }
            $version = (string) ($b['version'] ?? '');
            if (!preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $version)) { return $mal('version manquante : relisez le rapprochement'); }
            $E = $b['lignes'] ?? null;
            if (!is_array($E) || $E === []) { return $mal('aucune ligne à valider'); }
            if ($emp === null) { return achSansMagasin('valider le rapprochement'); }
            [$R, $r] = ptfRapprochementLu($shop, $date);
            if ($R === null) { return achEchec($r, 'la lecture du rapprochement'); }
            if (!$R['pilote']) { return $mal('le rapprochement n’est pas ouvert à ce magasin'); }
            if (!$R['peutValider']) { http_response_code(403); return ['error' => 'TF Buddy ne laisse pas valider ce jour (le compte connecté n’en a pas le droit, ou le jour n’est pas encore clos).']; }
            if ($R['version'] !== $version) { http_response_code(409); return ['error' => 'Le rapprochement a changé depuis la lecture (une vente, un comptage) : relisez puis validez.', 'relire' => true]; }
            $par = [];
            foreach ($E as $e) { if (is_array($e) && (int) ($e['id'] ?? 0) > 0) { $par[(int) $e['id']] = $e; } }
            $lignes = [];
            foreach ($R['lignes'] as $l) {
                $e = $par[$l['id']] ?? null;
                if ($e === null) { return $mal('il manque ' . $l['nom'] . ' : toutes les lignes se valident ensemble'); }
                [$q, $err] = ptfSaisie($e['confirme'] ?? '');
                if ($err !== null) { return $mal($l['nom'] . ' : ' . $err); }
                $recompte = !empty($e['recompte']);
                if ($recompte && !$l['peutRecompter'] && !$l['recompter']) { return $mal($l['nom'] . ' : un recomptage n’est plus possible pour ce jour'); }
                if ($l['recompter'] && !$recompte) { return $mal($l['nom'] . ' : à recompter maintenant (cochez « recompté maintenant »)'); }
                $raison = achTxt($e['raison'] ?? '', 500);
                if ($recompte && $raison === '') { return $mal($l['nom'] . ' : dites pourquoi il a été recompté'); }
                if (!$recompte && $q + $l['apres'] < 0) { return $mal($l['nom'] . ' : le stock qui en résulte serait négatif'); }
                $lignes[] = ['product_id' => $l['id'], 'confirmed_quantity' => ptfEnvoi($q)] + ($raison !== '' ? ['reason' => $raison] : []) + ($recompte ? ['recounted_now' => true] : []);
                unset($par[$l['id']]);
            }
            if ($par !== []) { return caiPasAMoi('Un de ces produits n’est pas dans le rapprochement de ce jour.'); }
            [$ok, $r] = achEcrire('POST', '/shops/' . $shop . '/production-reconciliation/approve', ['date' => $date, 'version' => $version, 'request_id' => $cle, 'lines' => $lignes], 45);
            if (!$ok) { return ptfEchec($r, 'cette validation', 'le rapprochement a changé depuis la lecture : relisez puis validez.'); }
            $n = count(array_filter($R['lignes'], static fn ($l) => $l['etat'] === 'ecart'));
            ptfJournal($shop, 'rapprochement du ' . dmDate($date) . ' validé (' . count($lignes) . ' produits, ' . $n . ' écart' . ($n > 1 ? 's' : '') . ')');
            return ['ok' => true, 'date' => $date, 'n' => count($lignes)];
        }
        case 'retour': {
            if (!preg_match('/^[A-Za-z0-9._:-]{8,80}$/', $cle)) { return $mal('clé d’opération manquante'); }
            $vente = (string) ($b['vente'] ?? '');
            if (!preg_match('/^[1-9]\d{0,19}$/', $vente)) { return $mal('vente manquante'); }
            [$q, $err] = ptfSaisie($b['quantite'] ?? '');
            if ($err !== null) { return $mal($err); }
            if ($q <= 0) { return $mal('une quantité au-dessus de 0'); }
            $sort = ['revendable' => 'resalable', 'jete' => 'discarded'][(string) ($b['sort'] ?? '')] ?? null;
            if ($sort === null) { return $mal('revendable (remis en stock) ou jeté'); }
            $raison = achTxt($b['raison'] ?? '', 500);
            if ($raison === '') { return $mal('dites pourquoi la vente revient'); }
            if ($emp === null) { return achSansMagasin('reprendre un retour'); }
            // Le suivi du jour : la révision du jour, la vente, le stock en direct du produit (ce que le panel envoie).
            [$d, $r] = achLire('/panel/shops/' . $shop . '/production/tracking/workspace?date=' . $date, 40);
            $w = ptfObjet($d, 'tracking');
            if ($w === null) { return achEchec($r, 'la lecture du suivi du jour'); }
            if (isset($w['shop_id']) && (int) $w['shop_id'] !== $shop) { return achEchec(['code' => 502, 'corps' => null, 'refus' => false], 'la lecture du suivi du jour'); }
            $s = null;
            foreach ((array) ($w['physical_return_sales']['sales'] ?? []) as $x) { if (is_array($x) && (string) ($x['sale_movement_id'] ?? '') === $vente) { $s = $x; } }
            if ($s === null) { return caiPasAMoi('Cette vente n’est pas (ou plus) à reprendre ce jour : relisez.'); }
            $reste = ptfQ($s['remaining_quantity'] ?? null) ?? 0.0;
            if ($q > $reste + 0.00005) { return $mal('au plus ' . ptfEnvoi($reste) . ' : le reste de cette vente'); }
            $pid = (int) ($s['id_product'] ?? 0);
            $live = null;
            foreach (array_merge((array) ($w['tracking']['lines'] ?? []), (array) ($w['closing']['lines'] ?? [])) as $x) { if (is_array($x) && (int) ($x['id_product'] ?? 0) === $pid) { $live = $live ?? $x; } }
            if ($live === null || ($live['initialized'] ?? null) !== true || !is_string($live['current_stock'] ?? null)) { http_response_code(409); return ['error' => 'Le stock de ce produit n’a pas encore été compté : TF Buddy ne peut pas reprendre ce retour.', 'relire' => true]; }
            $rev = $w['tracking']['day_revision'] ?? null;
            if (!is_int($rev)) { return achEchec(['code' => 502, 'corps' => null, 'refus' => false], 'la lecture du suivi du jour'); }
            [$ok, $r] = achEcrire('POST', '/panel/shops/' . $shop . '/production/physical-returns', ['request_id' => $cle, 'date' => $date, 'expected_day_revision' => $rev,
                'sale_movement_id' => $vente, 'quantity' => ptfEnvoi($q), 'disposition' => $sort, 'reason' => $raison,
                'expected_stock' => $live['current_stock'], 'expected_last_movement_id' => $live['last_movement_id'] ?? $live['expected_last_movement_id'] ?? null], 40);
            if (!$ok) { return ptfEchec($r, 'ce retour', 'le stock ou la journée ont bougé depuis la lecture : relisez puis recommencez.'); }
            $o = ptfObjet($r['corps'] ?? null, 'inventory') ?? [];
            $nom = pclTexte($live['name'] ?? '') ?: 'produit n° ' . $pid;
            ptfJournal($shop, 'retour de ' . ptfEnvoi($q) . ' × ' . $nom . ' (' . ($sort === 'resalable' ? 'remis en stock' : 'jeté') . ') : ' . $raison);
            return ['ok' => true, 'vente' => $vente, 'nom' => $nom, 'quantite' => $q, 'sort' => $b['sort'], 'stock' => ptfQ($o['inventory']['stock_after'] ?? null)];
        }
    }
    http_response_code(404);
    return ['error' => 'action inconnue'];
}

function ptfRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/production/')) { return null; }
    if ($method === 'GET' && preg_match('#^/dashboard/production/(modele|suggestions|retours)$#', $path, $m)) {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($m[1]) { 'modele' => ep_production_modele($shop), 'suggestions' => ep_production_suggestions($shop), 'retours' => ep_production_retours($shop) };
    }
    if ($method === 'POST' && preg_match('#^/dashboard/production/(modele|approuver|retour)$#', $path, $m)) { return wr_production($m[1]); }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
