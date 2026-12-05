#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des lectures, sans en-têtes déjà partis

/**
 * Tests de Mon marketing · Campagnes locales et Mon catalogue · Supports marketing, repris de TF Buddy
 * (panel/src/campagnes_tfb.php, 03/12/2026, module 10 du transfert) — sans base, sans réseau.
 *
 *   php panel/bin/tests_campagnes.php
 *
 * Les formes (campagne, définition de l'assistant, références, suivi, brief, cadrage, analyse, supports) ; puis les routes
 * avec un TF Buddy en doublure : les campagnes avec le compte du magasin seul ; une campagne du réseau ne s'écrit jamais ;
 * la version lue part avec l'écriture ; les références et les supports ne rendent qu'une liste blanche.
 */

// --- doublures -----------------------------------------------------------------------
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { $GLOBALS['envois'][] = ['cockpit', 'GET', $p, null]; $r = $GLOBALS['rep']['COCKPIT ' . $p] ?? [403, null]; return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { $GLOBALS['envois'][] = ['cockpit', $m, $p, $b]; return ['code' => 403, 'data' => null, 'erreur' => null]; }
}
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corps'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return ['sub' => 57, 'id_shop' => $GLOBALS['jetonShop'] ?? 3]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    $GLOBALS['envois'][] = ['magasin', $m, $p, $b];
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? [404, ['description' => 'NOT_FOUND_TEST']];
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corps']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void { $GLOBALS['journal'][] = $m; }

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/boutique_tfb.php';
require __DIR__ . '/../src/campagnes_tfb.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function get(string $chemin, array $q = []): array { $_GET = $q + ['shop' => '3']; http_response_code(200); $GLOBALS['envois'] = []; return cpgRoute('GET', $chemin) ?? ['nul' => true]; }
function post(string $chemin, array $b): array { $_GET = []; $GLOBALS['corps'] = $b + ['shop' => 3]; http_response_code(200); $GLOBALS['envois'] = []; return cpgRoute('POST', $chemin) ?? ['nul' => true]; }
const P = '/panel/shops/3/';
$ok200 = static fn ($d) => [200, ['success' => true, 'data' => $d]];


$C = P . 'franchise/campaigns';
$def = ['version' => 2, 'steps' => ['framing', 'offer', 'pricing', 'review', 'Mauvais pas'], 'formats' => ['landing' => [1200, 628], 'x' => [1]], 'colors' => ['color_primary_hex' => '#8D1D2C', 'c2' => 'rouge'],
    'fields' => [
        'type_code' => ['type' => 'select', 'step' => 'framing', 'required' => true, 'options' => ['fetes' => 'Fêtes', 'acquisition' => 'Acquisition']],
        'shop_ids' => ['type' => 'multi', 'step' => 'framing', 'reference' => 'shops', 'hint' => 'all_shops'],
        'offer_title' => ['type' => 'text', 'step' => 'offer', 'max' => 200],
        'offer_items' => ['type' => 'rows', 'step' => 'offer', 'fields' => [['key' => 'product_id', 'type' => 'reference', 'reference' => 'products'], ['key' => 'mechanic_type', 'type' => 'select', 'step' => 'pricing', 'options' => ['PERCENT' => 'Percent']], ['key' => 'discount_pct', 'type' => 'number', 'step' => 'pricing', 'min' => 0, 'max' => 100]]],
        'lead_keys' => ['type' => 'multi', 'step' => 'review', 'reference' => 'clients'],
        'create_crm_leads' => ['type' => 'boolean', 'step' => 'review'],
        'drole' => ['type' => 'script'],
    ]];
$refs = ['shops' => [['id' => 3, 'label' => 'Gosselies'], ['id' => 5, 'label' => 'Namur']], 'products' => [['id' => 701, 'label' => 'Croissant', 'category_id' => 41, 'baseline_price' => 1.6, 'margin_pct' => 68, 'cost' => 0.4]],
    'clients' => [['id' => '3:1201', 'label' => 'Exemple Logistique', 'shop_id' => 3, 'sector_id' => 1, 'email' => 'leurre@exemple.be', 'phone' => '+32 0']]];
$camp = static fn (int $id, ?int $shop, string $st = 'live', int $v = 2) => ['id' => $id, 'version' => $v, 'id_shop' => $shop, 'name' => 'Campagne ' . $id, 'description' => 'D', 'client_target' => 'b2b', 'status' => $st, 'starts_on' => '2026-11-16', 'ends_on' => '2026-12-18', 'brief' => ['budget_amount' => 600, 'image_url' => 'http://pas-sur.example']];

echo "Les formes\n";
verifie('date : valable, refusée', cpgDate('2026-12-03') === '2026-12-03' && cpgDate('2026-02-30') === null && cpgDate('03/12/2026') === null && cpgDate(null) === null);
verifie('https seulement', cpgHttps('https://a.be/x.jpg') === 'https://a.be/x.jpg' && cpgHttps('http://a.be') === '' && cpgHttps('javascript:alert(1)') === '');
$c = cpgCampagneDe($camp(14, 3), 3);
verifie('campagne du magasin : locale, modifiable', $c['local'] && $c['modifiable'] && !$c['reseau'] && $c['statutNom'] === 'Active' && $c['cibleNom'] === 'Entreprises' && $c['budget'] === 600.0);
verifie('l’image non https n’est pas rendue', $c['image'] === '');
$r = cpgCampagneDe($camp(11, null), 3);
verifie('campagne du réseau : lecture seule', $r['reseau'] && !$r['modifiable']);
verifie('campagne d’une autre boutique : lecture seule', !cpgCampagneDe($camp(13, 5), 3)['modifiable']);
verifie('statut et public inconnus : brouillon, entreprises', cpgCampagneDe(['id' => 1, 'status' => 'x', 'client_target' => 'y'], 3)['statut'] === 'draft');
$D = cpgDefinitionDe($def);
verifie('définition : étapes valables seules', $D['etapes'] === ['framing', 'offer', 'pricing', 'review'] && $D['etapesNoms']['offer'] === 'Offre');
verifie('définition : libellés français', $D['champs']['type_code']['libelle'] === 'Type de campagne' && $D['champs']['shop_ids']['aide'] === 'Aucune sélection : tout le réseau.');
verifie('définition : options traduites ou gardées', $D['champs']['offer_items']['champs'][1]['options'][0]['libelle'] === 'Remise en pourcentage' && $D['champs']['type_code']['options'][0]['libelle'] === 'Fêtes');
verifie('définition : le CRM caché', $D['champs']['create_crm_leads']['cache'] === true);
verifie('définition : type inconnu → texte', $D['champs']['drole']['type'] === 'text');
verifie('définition : lignes et leurs colonnes, bornes', count($D['champs']['offer_items']['champs']) === 3 && $D['champs']['offer_items']['champs'][2]['max'] === 100.0);
verifie('définition : formats et couleurs valables seuls', $D['formats'] === ['landing' => [1200, 628]] && $D['couleurs'] === ['color_primary_hex' => '#8D1D2C']);
$R = cpgReferencesDe($refs);
verifie('références : liste blanche (ni e-mail ni téléphone)', !str_contains(json_encode($R), 'leurre') && !isset($R['clients'][0]['phone']) && $R['clients'][0]['shop_id'] === 3 && !isset($R['products'][0]['cost']) && $R['products'][0]['margin_pct'] === 68);
$S = cpgSuiviDe(['budget' => 600, 'allocated' => 450, 'spent' => 312.4, 'ranking' => [['shop_id' => 3, 'pieces' => 184, 'target' => 250, 'attainment' => 73.6, 'growth' => -2, 'eligible' => true], ['shop_id' => 9]], 'funnel' => ['open' => 2, 'won' => 1, 'x' => 9]],
    [['name' => 'Exemple Logistique', 'id_shop' => 3, 'stage_name' => 'Gagné', 'email' => 'leurre@exemple.be']], $R);
verifie('suivi : chiffres, boutiques nommées', $S['depense'] === 312.4 && $S['classement'][0]['boutique'] === 'Gosselies' && $S['classement'][1]['boutique'] === 'Boutique 9' && $S['classement'][0]['progression'] === -2.0);
verifie('suivi : entonnoir connu seul, leads sans e-mail', count($S['entonnoir']) === 2 && !str_contains(json_encode($S), 'leurre') && $S['leads'][0]['etape'] === 'Gagné');
verifie('suivi absent : null', cpgSuiviDe(null, [], $R) === null);
$B = cpgBriefCorps(['draft_step' => 'offer', 'type_code' => 'fetes', 'inconnu' => 1, 'offer_items' => [['product_id' => 701, 'discount_pct' => 10, 'pirate' => 'x']], 'shop_ids' => [3, ['x']]], $D);
verifie('brief : champs inconnus ôtés, colonnes des lignes filtrées', !isset($B['inconnu']) && $B['offer_items'] === [['product_id' => 701, 'discount_pct' => 10]] && $B['shop_ids'] === [3] && $B['draft_step'] === 'offer');
verifie('brief : étape inconnue ôtée', !isset(cpgBriefCorps(['draft_step' => 'nulle'], $D)['draft_step']));
verifie('brief : liste ou lignes mal formées refusées', cpgBriefCorps([1, 2], $D) === null && cpgBriefCorps(['offer_items' => 'x'], $D) === null && cpgBriefCorps(['type_code' => ['x']], $D) === null);
verifie('brief vide : []', cpgBriefCorps(null, $D) === [] && cpgBriefCorps([], $D) === []);
$base = ['id' => 0, 'version' => 0, 'name' => 'Goûter', 'description' => '', 'client_target' => 'mixte', 'status' => 'draft', 'starts_on' => '', 'ends_on' => ''];
$k = cpgCorps($base, $D);
verifie('cadrage : brouillon sans dates', !isset($k['erreur']) && $k['starts_on'] === null && !isset($k['brief']));
verifie('cadrage : id et version ensemble', isset(cpgCorps(['id' => 4, 'version' => 0] + $base, $D)['erreur']) && isset(cpgCorps(['id' => -1] + $base, $D)['erreur']));
verifie('cadrage : nom obligatoire, 200 caractères', isset(cpgCorps(['name' => '  '] + $base, $D)['erreur']) && isset(cpgCorps(['name' => str_repeat('a', 201)] + $base, $D)['erreur']));
verifie('cadrage : public et statut connus', isset(cpgCorps(['client_target' => 'tous'] + $base, $D)['erreur']) && isset(cpgCorps(['status' => 'publie'] + $base, $D)['erreur']));
verifie('cadrage : publier demande les dates', str_contains(cpgCorps(['status' => 'live'] + $base, $D)['erreur'] ?? '', 'dates'));
verifie('cadrage : fin avant début refusée', isset(cpgCorps(['status' => 'planned', 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-01'] + $base, $D)['erreur']));
verifie('cadrage : date invalide refusée', isset(cpgCorps(['starts_on' => '2026-13-01'] + $base, $D)['erreur']));
$A = cpgAnalyseDe(['rows' => [['shop_id' => 3, 'product_id' => 701, 'pieces' => 129, 'suggested_target' => 144, 'nom' => 'x']], 'previous' => [['shop_id' => 3, 'product_id' => 701, 'pieces' => 119]], 'suggestions' => [['shop_id' => 3, 'product_id' => 701, 'target_pieces' => 144]]]);
verifie('analyse : liste blanche', $A['lignes'][0] === ['shop_id' => 3, 'product_id' => 701, 'pieces' => 129, 'suggested_target' => 144] && $A['suggestions'][0]['target_pieces'] === 144);
$M = cpgSupportDe(['id' => 81, 'title' => 'Affiches', 'summary' => 'S', 'url' => 'http://x.be/a.pdf', 'primary_type' => 'poster', 'publish_at' => '2026-11-25 00:00:00', 'expires_at' => null, 'shops' => [['email' => 'leurre@exemple.be']]], ['poster' => 'Affiche']);
verifie('support : liste blanche, type nommé, lien http refusé', $M['typeNom'] === 'Affiche' && $M['lien'] === '' && $M['du'] === '2026-11-25' && !str_contains(json_encode($M), 'leurre'));

echo "\nLes lectures\n";
$GLOBALS['rep'] = ['GET ' . $C => $ok200(['campaigns' => [$camp(11, null), $camp(14, 3), $camp(15, 3, 'draft', 1)]]), 'GET ' . $C . '/builder' => $ok200(['definition' => $def, 'references' => $refs]),
    'GET ' . $C . '/14' => $ok200(['campaign' => $camp(14, 3), 'monitor' => ['budget' => 600], 'leads' => []]), 'GET ' . $C . '/11' => $ok200(['campaign' => $camp(11, null), 'monitor' => null, 'leads' => []])];
$L = get('/dashboard/campagnes/liste');
verifie('liste : les locales d’abord, comptées par statut, sans brief', $L['ok'] && $L['campagnes'][0]['local'] && $L['parStatut']['live'] === 2 && $L['parStatut']['draft'] === 1 && !isset($L['campagnes'][0]['brief']));
verifie('liste : avec le compte du magasin', $GLOBALS['envois'][0][0] === 'magasin');
$F = get('/dashboard/campagnes/fiche', ['id' => '14']);
verifie('fiche : campagne, suivi, définition', $F['ok'] && $F['campagne']['id'] === 14 && $F['suivi']['budget'] === 600.0 && $F['definition']['etapes'][0] === 'framing');
verifie('fiche : références sans leurre', !str_contains(json_encode($F), 'leurre'));
$N = get('/dashboard/campagnes/fiche', ['id' => '0']);
verifie('fiche 0 : une nouvelle campagne locale du magasin', $N['campagne']['id'] === 0 && $N['campagne']['modifiable'] && $N['campagne']['brief']['shop_ids'] === [3] && $N['suivi'] === null);
verifie('fiche : id invalide refusé', !(get('/dashboard/campagnes/fiche', ['id' => 'x'])['ok'] ?? true) && http_response_code() === 422);
$GLOBALS['rep']['GET ' . $C . '/77'] = [404, ['description' => 'CAMPAIGN_NOT_FOUND']];
verifie('fiche : hors périmètre → 404 dit', str_contains(get('/dashboard/campagnes/fiche', ['id' => '77'])['error'] ?? '', 'périmètre') && http_response_code() === 404);
$GLOBALS['jeton'] = null;
$x = get('/dashboard/campagnes/liste');
verifie('sans le compte du magasin : refus, rien ne part', ($x['refus'] ?? false) && $GLOBALS['envois'] === [] && http_response_code() === 403);
$GLOBALS['jeton'] = 'j';
$GLOBALS['rep']['GET ' . $C] = [404, ['description' => 'ORDER_NOT_FOUND']];
verifie('jeton d’un autre magasin (ORDER_NOT_FOUND) : connecter', (get('/dashboard/campagnes/liste')['refus'] ?? false));

echo "\nLes écritures\n";
$GLOBALS['rep']['POST ' . $C] = $ok200(['id' => 16, 'version' => 1]);
$w = post('/dashboard/campagnes/enregistrer', $base + ['brief' => ['type_code' => 'fetes', 'pirate' => 1]]);
$env = end($GLOBALS['envois']);
verifie('créer : le cadrage et le brief filtré partent', $w['ok'] && $w['id'] === 16 && $env[1] === 'POST' && $env[2] === $C && $env[3]['brief'] === ['type_code' => 'fetes'] && $env[3]['id'] === 0);
verifie('créer : brouillon dit', str_contains($w['texte'], 'Brouillon'));
$w = post('/dashboard/campagnes/enregistrer', ['id' => 11, 'version' => 2] + $base);
verifie('campagne du réseau : jamais écrite', !$w['ok'] && http_response_code() === 403 && !in_array('POST', array_column($GLOBALS['envois'], 1), true));
$GLOBALS['rep']['POST ' . $C] = [409, ['description' => 'CAMPAIGN_VERSION_CONFLICT']];
$w = post('/dashboard/campagnes/enregistrer', ['id' => 14, 'version' => 1] + $base);
$env = end($GLOBALS['envois']);
verifie('version lue envoyée ; 409 dit en clair', $env[3]['version'] === 1 && http_response_code() === 409 && str_contains($w['error'], 'modifiée entre-temps'));
$w = post('/dashboard/campagnes/enregistrer', ['status' => 'live'] + $base);
verifie('publier sans dates : refusé ici, rien ne part', !$w['ok'] && http_response_code() === 422 && !in_array('POST', array_column($GLOBALS['envois'], 1), true));
$GLOBALS['rep']['POST ' . $C] = [200, ['success' => true, 'data' => ['id' => 0]]];
verifie('confirmation sans id : 502', !(post('/dashboard/campagnes/enregistrer', $base)['ok']) && http_response_code() === 502);
$GLOBALS['rep']['POST ' . $C . '/analysis'] = $ok200(['rows' => [], 'previous' => [], 'suggestions' => []]);
$a = post('/dashboard/campagnes/analyse', ['brief' => ['type_code' => 'fetes']]);
verifie('analyse : le brief filtré part', $a['ok'] && end($GLOBALS['envois'])[3] === ['brief' => ['type_code' => 'fetes']]);
verifie('analyse : brief vide refusé', !(post('/dashboard/campagnes/analyse', ['brief' => []])['ok']) && http_response_code() === 422);
$img = 'data:image/png;base64,iVBORw0KGgo=';
$GLOBALS['rep']['POST ' . $C . '/14/images'] = $ok200(['url' => 'https://medias.exemple.be/p.jpg']);
$i = post('/dashboard/campagnes/image', ['id' => 14, 'image' => $img]);
verifie('photo : relue, envoyée, adresse https rendue', $i['ok'] && $i['url'] === 'https://medias.exemple.be/p.jpg');
verifie('photo : campagne du réseau refusée', !(post('/dashboard/campagnes/image', ['id' => 11, 'image' => $img])['ok']) && http_response_code() === 403);
verifie('photo : format refusé', !(post('/dashboard/campagnes/image', ['id' => 14, 'image' => 'data:image/svg+xml;base64,PHN2Zz4='])['ok']) && http_response_code() === 422);
verifie('photo : campagne non enregistrée', !(post('/dashboard/campagnes/image', ['id' => 0, 'image' => $img])['ok']));
verifie('photo : trop lourde', !(post('/dashboard/campagnes/image', ['id' => 14, 'image' => 'data:image/png;base64,' . str_repeat('A', CPG_IMAGE_MAX)])['ok']) && http_response_code() === 413);
$GLOBALS['rep']['POST ' . $C . '/14/images'] = $ok200(['url' => 'http://pas-sur.example/p.jpg']);
verifie('photo : adresse non https → 502', !(post('/dashboard/campagnes/image', ['id' => 14, 'image' => $img])['ok']) && http_response_code() === 502);

echo "\nAudit complet du 05/12/2026, part 8\n";
// B2 : une année tapée à moitié (« 0002 ») ou à plus de cinq ans ne part pas.
$posts = static fn () => count(array_filter($GLOBALS['envois'], static fn ($e) => $e[1] === 'POST'));
$w = post('/dashboard/campagnes/enregistrer', ['starts_on' => '0002-02-01'] + $base);
verifie('B2 : début en l’an 0002 refusé ici (422), rien ne part', !$w['ok'] && http_response_code() === 422 && str_contains($w['error'], '2020') && $posts() === 0);
$loin = ((int) (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y') + 6) . '-01-31';
$w = post('/dashboard/campagnes/enregistrer', ['starts_on' => '2026-12-01', 'ends_on' => $loin] + $base);
verifie('B2 : fin à plus de cinq ans refusée ici, rien ne part', !$w['ok'] && http_response_code() === 422 && str_contains($w['error'], 'date de fin') && $posts() === 0);
verifie('B2 : cpgDatePlausible (2026 oui, 0002 et 2019 non, vide oui)', cpgDatePlausible('2026-12-05') && !cpgDatePlausible('0002-02-01') && !cpgDatePlausible('2019-12-31') && cpgDatePlausible(null));
// B12 : l'analyse avec une définition illisible dit la vraie panne, pas « connectez le compte ».
$garde = $GLOBALS['rep']['GET ' . $C . '/builder'];
$GLOBALS['rep']['GET ' . $C . '/builder'] = [503, ['description' => 'SERVICE_UNAVAILABLE']];
$a = post('/dashboard/campagnes/analyse', ['brief' => ['type_code' => 'fetes']]);
verifie('B12 : analyse, définition en 503 : 502 dit, pas de refus de compte', !$a['ok'] && empty($a['refus']) && http_response_code() === 502 && str_contains($a['error'], 'HTTP 503'), json_encode($a, JSON_UNESCAPED_UNICODE));
$GLOBALS['rep']['GET ' . $C . '/builder'] = [404, ['description' => 'ORDER_NOT_FOUND']];
verifie('B12 : analyse, jeton sans le magasin (ORDER_NOT_FOUND) : connecter', !empty(post('/dashboard/campagnes/analyse', ['brief' => ['type_code' => 'fetes']])['refus']));
$GLOBALS['rep']['GET ' . $C . '/builder'] = $garde;
// B13 : la photo, relecture de la campagne ratée : la panne dite, pas « ne se modifie pas d'ici ».
$garde = $GLOBALS['rep']['GET ' . $C . '/14'];
$GLOBALS['rep']['GET ' . $C . '/14'] = [500, ['description' => 'INTERNAL']];
$i = post('/dashboard/campagnes/image', ['id' => 14, 'image' => $img]);
verifie('B13 : photo, relecture en 500 : 502 dit, rien n’est envoyé', !$i['ok'] && http_response_code() === 502 && !str_contains($i['error'], 'ne se modifie pas') && $posts() === 0, json_encode($i, JSON_UNESCAPED_UNICODE));
$GLOBALS['rep']['GET ' . $C . '/14'] = [404, ['description' => 'CAMPAIGN_NOT_FOUND']];
$i = post('/dashboard/campagnes/image', ['id' => 14, 'image' => $img]);
verifie('B13 : photo, campagne hors périmètre (404) : « ne se modifie pas d’ici »', !$i['ok'] && http_response_code() === 403 && str_contains($i['error'], 'ne se modifie pas'));
$GLOBALS['rep']['GET ' . $C . '/14'] = $garde;
// B2, B5, B6 (le navigateur) : lus dans le source.
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/campagnes.js');
verifie('B2/B5 : une date ou une adresse de photo ne redessine plus tout l’assistant pendant la saisie', str_contains($js, 'function majDependances(st, ch)') && str_contains($js, "if (t.type === 'checkbox' || t.tagName === 'SELECT') { rendre(st); } else { majDependances(st, ch); }"));
verifie('B2 : année de 2020 à cinq ans d’ici vérifiée dans le navigateur', str_contains($js, 'une année de 2020 à'));
verifie('B6 : quitter l’assistant demande d’abord (Rester / Quitter sans enregistrer)', str_contains($js, 'function demanderQuitter(st)') && str_contains($js, 'data-act="quitter-oui"'));
verifie('B14 : « aujourd’hui » des supports compté à Bruxelles', str_contains($js, "toLocaleDateString('sv-SE', { timeZone: 'Europe/Brussels' })"));

echo "\nLes supports\n";
$GLOBALS['rep']['GET /shops/3/marketing-materials'] = [200, ['data' => [['id' => 1, 'title' => 'A', 'url' => 'https://x.be/a.pdf', 'primary_type' => 'flyer', 'publish_at' => '2026-11-01', 'shops' => [['email' => 'leurre@exemple.be', 'phone' => '+32']]], ['id' => 2, 'title' => 'B', 'publish_at' => '2026-12-01']]]];
$GLOBALS['rep']['GET /marketing-material-types'] = [200, ['data' => [['code' => 'flyer', 'name' => 'Flyer']]]];
$s = get('/dashboard/supports');
verifie('supports : compte du magasin, plus récents d’abord, types', $s['ok'] && $s['compte'] === 'magasin' && $s['supports'][0]['id'] === 2 && $s['supports'][1]['typeNom'] === 'Flyer');
verifie('supports : la fiche des boutiques ne sort pas', !str_contains(json_encode($s), 'leurre'));
$GLOBALS['jeton'] = null;
$GLOBALS['rep']['COCKPIT /shops/3/marketing-materials'] = [404, ['message' => 'no_available_marketing_materials']];
$s = get('/dashboard/supports');
verifie('supports sans le magasin : le compte du cockpit ; 404 = aucun', $s['ok'] && $s['compte'] === 'cockpit' && $s['supports'] === [] && $GLOBALS['envois'][0][0] === 'cockpit');
$GLOBALS['rep']['COCKPIT /shops/3/marketing-materials'] = [500, null];
verifie('supports : panne dite', !(get('/dashboard/supports')['ok']) && http_response_code() === 502);
$GLOBALS['jeton'] = 'j';

echo "\nUn seul endroit (audit des doublons, 9)\n";
verifie('support sans boutique désignée : celui du réseau', cpgSupportDuMagasin(['id' => 1, 'shops' => [['email' => 'leurre@exemple.be']]], 3) && cpgSupportDuMagasin(['id' => 2], 3));
verifie('support pour ce magasin', cpgSupportDuMagasin(['shops' => [['id' => 5], ['id' => '3']]], 3) && cpgSupportDuMagasin(['id_shop' => 3], 3) && cpgSupportDuMagasin(['shops' => [5, 3]], 3));
verifie('support d’autres boutiques : écarté', !cpgSupportDuMagasin(['shops' => [['id' => 5, 'email' => 'leurre@exemple.be']]], 3) && !cpgSupportDuMagasin(['id_shop' => 5], 3) && !cpgSupportDuMagasin(['shops' => [['shop_id' => 7]]], 3));
$GLOBALS['rep']['GET /shops/3/marketing-materials'] = [200, ['data' => [['id' => 1, 'title' => 'A', 'shops' => [['id' => 5]]], ['id' => 2, 'title' => 'B', 'shops' => [['id' => 3]]], ['id' => 4, 'title' => 'C']]]];
$s = get('/dashboard/supports');
verifie('supports : ceux d’autres boutiques ne sortent pas', $s['ok'] && array_column($s['supports'], 'id') === [2, 4]);
$GLOBALS['rep']['GET ' . $C] = $ok200(['campaigns' => [$camp(11, null), $camp(12, 3), $camp(13, 5), $camp(14, 3, 'draft')]]);
$l = get('/dashboard/campagnes/liste');
$ids = array_column($l['campagnes'] ?? [], 'id');
verifie('liste : réseau et magasin, pas l’autre boutique', $l['ok'] && !in_array(13, $ids, true) && count($ids) === 3 && array_sum($l['parStatut']) === 3);

echo "\nLe compte d’un autre magasin (04/12/2026, audit de reprise F, E17)\n";
$GLOBALS['jetonShop'] = 5;
foreach (['liste' => [], 'fiche' => ['id' => '14']] as $o => $q) {
    $r = get('/dashboard/campagnes/' . $o, $q);
    verifie("lecture « $o » avec le jeton du magasin 5 : refusée, rien n’est lu", !empty($r['refus']) && str_contains($r['error'], 'autre magasin') && http_response_code() === 403 && $GLOBALS['envois'] === []);
}
foreach (['enregistrer' => $base, 'analyse' => ['brief' => ['type_code' => 'fetes']], 'image' => ['id' => 14, 'image' => $img]] as $o => $b) {
    $r = post('/dashboard/campagnes/' . $o, $b);
    verifie("écriture « $o » avec le jeton du magasin 5 : refusée avant l’appel", !empty($r['refus']) && http_response_code() === 403 && $GLOBALS['envois'] === []);
}
$GLOBALS['rep']['COCKPIT /shops/3/marketing-materials'] = [200, ['data' => [['id' => 2, 'title' => 'B']]]];
$s = get('/dashboard/supports');
verifie('supports avec le jeton du magasin 5 : lus avec le compte du cockpit, jamais avec ce jeton', $s['ok'] && $s['compte'] === 'cockpit' && !in_array('magasin', array_column($GLOBALS['envois'], 0), true));
$GLOBALS['jetonShop'] = 3;
$GLOBALS['rep']['POST ' . $C] = [0, null];
$w = post('/dashboard/campagnes/enregistrer', $base);
verifie('enregistrer sans réponse : « issue incertaine, relisez », une seule fois', !$w['ok'] && !empty($w['incertain']) && str_contains($w['error'], 'issue incertaine') && count(array_filter($GLOBALS['envois'], static fn ($e) => $e[1] === 'POST')) === 1);

echo "\nLes routes\n";
verifie('hors du module : null', cpgRoute('GET', '/dashboard/boutique/reglages') === null);
verifie('route inconnue : 404', isset(get('/dashboard/campagnes/tout')['error']) && http_response_code() === 404);
verifie('PUT : 404', isset(cpgRoute('PUT', '/dashboard/campagnes/enregistrer')['error']) && http_response_code() === 404);
$_GET = ['shop' => 'x'];
verifie('magasin invalide refusé', !((cpgRoute('GET', '/dashboard/campagnes/liste') ?? [])['ok'] ?? false));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
