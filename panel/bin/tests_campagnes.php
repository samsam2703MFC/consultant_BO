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
verifie('version lue envoyée ; 409 dit en clair', $env[3]['version'] === 1 && http_response_code() === 409 && str_contains($w['error'], 'Modifiée entre-temps dans TF Buddy'));
// Décision 23 (05/12/2026) : le texte court du refus ; l'assistant propose de relire, plus de « dans un autre onglet ».
$msg409 = (string) $w['error'];
verifie('23 : le 409 dit « rien n’est enregistré, votre saisie reste à l’écran », sans « autre onglet » ; un seul envoi', $msg409 === 'Modifiée entre-temps dans TF Buddy : rien n’est enregistré, votre saisie reste à l’écran.'
    && count(array_filter($GLOBALS['envois'], static fn ($e) => $e[1] === 'POST')) === 1);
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

// Décision 23 de l'audit complet du 05/12/2026 (`docs/maquettes/decisions-audit-complet/23-boutique-conflit-version`) :
// l'assistant, au 409 de version, propose « Relire la version de TF Buddy », garde la saisie et écrit en couleur ce que
// TF Buddy a changé. La règle (`DashCampagnes.fusion`, `fusionner`) est jouée cas par cas ; puis le vrai campagnes.js
// tourne dans node devant un TF Buddy simulé : les fiches sont celles que rend `ep_campagnes_fiche` (trois versions).
echo "\nLe conflit de version dans l’assistant (décision 23)\n";
$msgIncertain = (string) $w['error'];
$def23 = ['version' => 3, 'steps' => ['framing', 'offer', 'budget', 'review'], 'fields' => [
    'type_code' => ['type' => 'select', 'step' => 'framing', 'options' => ['fetes' => 'Fêtes', 'acquisition' => 'Acquisition']],
    'shop_ids' => ['type' => 'multi', 'step' => 'framing', 'reference' => 'shops'],
    'agency_asks' => ['type' => 'multi', 'step' => 'framing', 'options' => ['shooting' => 'Shooting photo', 'video' => 'Vidéo', 'presse' => 'Relations presse']],
    'agency_note' => ['type' => 'textarea', 'step' => 'framing'],
    'offer_title' => ['type' => 'text', 'step' => 'offer', 'max' => 200],
    'offer_items' => ['type' => 'rows', 'step' => 'offer', 'fields' => [['key' => 'product_id', 'type' => 'reference', 'reference' => 'products'], ['key' => 'label', 'type' => 'text'], ['key' => 'target_pieces', 'type' => 'integer']]],
    'shop_item_targets' => ['type' => 'rows', 'step' => 'offer', 'fields' => [['key' => 'shop_id', 'type' => 'reference', 'reference' => 'shops'], ['key' => 'product_id', 'type' => 'reference', 'reference' => 'products'], ['key' => 'target_pieces', 'type' => 'integer']]],
    'budget_amount' => ['type' => 'number', 'step' => 'budget'],
    'channels' => ['type' => 'rows', 'step' => 'budget', 'fields' => [['key' => 'code', 'type' => 'text'], ['key' => 'budget_amount', 'type' => 'number']]],
]];
$camp23 = static fn (int $v, array $tete, array $brief, ?int $shop = 3) => ['id' => 14, 'version' => $v, 'id_shop' => $shop, 'client_target' => 'b2b', 'status' => 'live', 'starts_on' => '2026-11-16', 'ends_on' => '2026-12-18',
    'brief' => $brief + ['draft_step' => 'review', 'type_code' => 'acquisition', 'shop_ids' => [3], 'agency_note' => '', 'offer_title' => 'Le petit-déjeuner du bureau', 'budget_amount' => 600,
        // L'objectif boutique × produit du croissant (170) n'est pas celui de l'offre (160) : l'assistant le recalcule avant
        // d'écrire (`deriver`), et ce recalcul ne doit pas compter pour une saisie du magasin dans l'offre.
        'shop_item_targets' => [['shop_id' => 3, 'product_id' => 701, 'target_pieces' => 170]]]] + $tete;
$croissant = ['label' => 'Croissant', 'target_pieces' => 160]; $cafe = ['label' => 'Café', 'target_pieces' => 90]; $jus = ['label' => 'Jus', 'target_pieces' => 40];
$flyer = ['code' => 'flyer', 'budget_amount' => 180]; $email = ['code' => 'email', 'budget_amount' => 0];
$croissant23 = ['product_id' => 701] + $croissant;
$versions = [
    3 => $camp23(3, ['name' => 'Petit-déjeuner des bureaux', 'description' => 'Cinq semaines.'], ['agency_asks' => ['shooting'], 'offer_items' => [$croissant23, $cafe], 'channels' => [$flyer]]),
    // « Ailleurs », dans TF Buddy : le nom, la description, les demandes à l'agence, l'offre (une ligne de plus), les canaux.
    4 => $camp23(4, ['name' => 'Petit-déjeuner des bureaux (hiver)', 'description' => 'Six semaines.'], ['agency_asks' => ['shooting', 'video'], 'offer_items' => [$croissant23, $cafe, $jus], 'channels' => [$flyer, $email]]),
    // Puis encore : la description seule.
    5 => $camp23(5, ['name' => 'Petit-déjeuner des bureaux (hiver)', 'description' => 'Sept semaines.'], ['agency_asks' => ['shooting', 'video'], 'offer_items' => [$croissant23, $cafe, $jus], 'channels' => [$flyer, $email]]),
    // La campagne passée au réseau entre-temps (elle ne se modifie plus d'ici).
    'reseau' => $camp23(4, ['name' => 'Petit-déjeuner des bureaux (réseau)', 'description' => 'Six semaines.'], ['agency_asks' => ['shooting'], 'offer_items' => [$croissant23, $cafe], 'channels' => [$flyer]], null),
];
$garde23 = $GLOBALS['rep'];
$GLOBALS['rep']['GET ' . $C . '/builder'] = $ok200(['definition' => $def23, 'references' => ['shops' => [['id' => 3, 'label' => 'Gosselies']]]]);
$fiches = [];
foreach ($versions as $k => $c23) {
    $GLOBALS['rep']['GET ' . $C . '/14'] = $ok200(['campaign' => $c23, 'monitor' => null, 'leads' => []]);
    $fiches[$k] = get('/dashboard/campagnes/fiche', ['id' => '14']);
}
verifie('la relecture est une lecture : deux GET avec le compte du magasin (la définition, la campagne), rien d’écrit', array_map(static fn ($e) => $e[0] . ' ' . $e[1] . ' ' . $e[2], $GLOBALS['envois']) === ['magasin GET ' . $C . '/builder', 'magasin GET ' . $C . '/14']);
$GLOBALS['rep'] = $garde23;
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
verifie('node est là, les fiches sont lues', $node !== '' && ($fiches[3]['campagne']['version'] ?? 0) === 3 && ($fiches[4]['campagne']['modifiable'] ?? false) && !($fiches['reseau']['campagne']['modifiable'] ?? true));
if ($node !== '') {
    $h = tempnam(sys_get_temp_dir(), 'cpg23') . '.cjs';
    $donnees = $h . '.json';
    file_put_contents($donnees, json_encode(['fiches' => $fiches, 'msg409' => $msg409, 'msgIncertain' => $msgIncertain], JSON_UNESCAPED_UNICODE));
    file_put_contents($h, <<<'JS'
const fs = require('fs'), vm = require('vm');
const X = JSON.parse(fs.readFileSync(process.argv[3], 'utf8'));
const copie = o => JSON.parse(JSON.stringify(o));
const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const maj = t => { t = String(t || ''); return t.charAt(0).toUpperCase() + t.slice(1); };
// Le TF Buddy simulé : la version qu'il tient, ce qu'il a reçu, les pannes à rendre une fois.
const T = { version: 3, cle: null, ecrite: null, lus: [], ecrits: [], pannes: { get: [], post: [] } };
const erreur = (code, msg, corps) => { const e = new Error(msg); e.code = code; e.corps = corps || {}; return e; };
const client = () => ({
  attente: t => `<div class="cai-vide card">${esc(t)}</div>`, refus: t => `<p>${esc(t)}</p>`, connecter() {},
  get(p, prm) {
    T.lus.push([p, Object.assign({}, prm)]);
    if (p !== '/dashboard/campagnes/fiche') { return Promise.resolve({ ok: true, campagnes: [], statuts: X.fiches[3].statuts, cibles: X.fiches[3].cibles }); }
    if (T.pannes.get.length) { return Promise.reject(T.pannes.get.shift()); }
    const F = copie(X.fiches[T.cle || T.version] || X.fiches[5]);
    // Une écriture passée sans réponse : la campagne relue est celle qui a été écrite.
    if (T.ecrite) { const b = T.ecrite; Object.assign(F.campagne, { version: T.version, nom: b.name, description: b.description, debut: b.starts_on, fin: b.ends_on, brief: b.brief }); }
    return Promise.resolve(F);
  },
  post(p, b) {
    T.ecrits.push([p, copie(b)]);
    if (T.pannes.post.length) { const e = T.pannes.post.shift(); if (e.passe) { T.version++; T.ecrite = copie(b); } return Promise.reject(e); }
    if (b.version !== T.version) { return Promise.reject(erreur(409, X.msg409)); }
    T.version++;
    return Promise.resolve({ ok: true, id: b.id, version: T.version, texte: 'Campagne enregistrée dans TF Buddy (active).' });
  },
});
const H = {};
const el = { className: '', innerHTML: '', addEventListener: (t, fn) => { H[t] = fn; }, contains: () => true, querySelector: () => null };
const window = { DashTfb: { esc, maj, client } };
const ctx = { window, document: { createElement: () => el, activeElement: null }, URLSearchParams, setTimeout, clearTimeout, Promise, Date, Intl, JSON, console };
ctx.globalThis = ctx;
vm.runInNewContext(fs.readFileSync(process.argv[2], 'utf8'), ctx);
const C = window.DashCampagnes;
const attendre = () => new Promise(r => setTimeout(r, 25));
const balise = cle => (el.innerHTML.match(new RegExp('<[a-z]+[^>]*' + cle + '[^>]*>')) || [''])[0];
const bouton = act => balise('data-act="' + act + '"');
const forcer = async (act, d) => { H.click({ target: { closest: () => ({ dataset: Object.assign({ act }, d || {}), disabled: false, tagName: 'BUTTON' }) }, preventDefault() {} }); await attendre(); };
/** Un clic comme à l'écran : rien si le bouton n'est pas là ou s'il est grisé. */
const clic = async (act, d) => { const b = bouton(act); if (!b || /\sdisabled/.test(b)) { return false; } await forcer(act, d); return true; };
const taper = (f, t, valeur) => H.input({ type: 'input', target: { dataset: { f, t }, value: valeur, type: t === 'date' ? 'date' : 'text', tagName: t === 'textarea' ? 'TEXTAREA' : 'INPUT', classList: { remove() {} } } });
const posts = () => T.ecrits.filter(x => x[0] === '/dashboard/campagnes/enregistrer');
const message = () => ((el.innerHTML.match(/<div class="btq-pied cpg-pied">\s*<p[^>]*>([^<]*)<\/p>/) || [])[1] || '').replace(/&#39;/g, "'");
const ouvrir = async () => { Object.assign(T, { version: 3, cle: null, ecrite: null, lus: [], ecrits: [] }); await forcer('quitter-oui').catch(() => {}); await forcer('modifier', { id: '14' }); };
const etat = () => ({ html: el.innerHTML, message: message(), relire: bouton('relire-version'), quitter: bouton('quitter'), suite: bouton('suite'), final: bouton('final'),
  nom: balise('id="cpg-h-name"'), description: balise('id="cpg-h-description"'), debut: balise('id="cpg-h-starts_on"'), posts: posts().length, lectures: T.lus.filter(x => x[0] === '/dashboard/campagnes/fiche').length });

(async () => {
  const out = {};
  // 1. La règle, cas par cas : les quatre lignes du tableau du NOTE, les vides, puis un tableau du brief pris en entier.
  const offre = [{ label: 'Croissant', target_pieces: 160 }, { label: 'Café', target_pieces: 90 }];
  const offreMag = [{ label: 'Croissant', target_pieces: 200 }, { label: 'Café', target_pieces: 90 }];
  const offreTfb = offre.concat([{ label: 'Jus', target_pieces: 40 }]);
  out.regle = {
    lesDeux: C.fusion('Nom lu', 'Nom du magasin', 'Nom de TF Buddy'),
    pasTouche: C.fusion('Cinq semaines.', 'Cinq semaines.', 'Six semaines.'),
    magasinSeul: C.fusion('2026-11-16', '2026-11-23', '2026-11-16'),
    laMeme: C.fusion('Nom lu', 'Nom commun', 'Nom commun'),
    rienNeBouge: C.fusion('a', 'a', 'a'),
    vides: C.fusion(null, '', undefined),
    videChezTfb: C.fusion('Note lue', 'Note du magasin', null),
    nombreEtTexte: C.fusion(600, '600', 600),
    choixSansOrdre: C.fusion(['shooting', 'video'], ['video', 'shooting'], ['shooting', 'video', 'presse']),
    tableauPasTouche: C.fusion(offre, copie(offre), offreTfb),
    tableauLesDeux: C.fusion(offre, offreMag, offreTfb),
    tableauMagasinSeul: C.fusion(offre, offreMag, copie(offre)),
    tableauLeMeme: C.fusion(offre, copie(offreTfb), offreTfb),
    tableauCasesVides: C.fusion(offre, [{ target_pieces: 160, label: 'Croissant', image_url: '', show_photo: false }, { label: 'Café', target_pieces: '90', fixed_price: null }], offreTfb),
  };
  const base = { h: { name: 'A', description: 'D' }, brief: { offer_items: offre, channels: [{ code: 'flyer' }], note: 'n' } };
  const saisie = { h: { name: 'A du magasin', description: 'D' }, brief: { offer_items: copie(offre), channels: [{ code: 'flyer' }, { code: 'radio' }], note: 'n' } };
  const tfb = { h: { name: 'A de TF Buddy', description: 'D2' }, brief: { offer_items: offreTfb, channels: [{ code: 'flyer' }, { code: 'email' }], note: 'n' } };
  const avant = JSON.stringify([base, saisie, tfb]);
  out.ensemble = C.fusionner(['h.name', 'h.description', 'b.offer_items', 'b.channels', 'b.note'], base, saisie, tfb, { 'b.note': { dessous: 'gardée' } });
  out.ensemblePur = JSON.stringify([base, saisie, tfb]) === avant;

  // 2. Le scénario du NOTE, dans le vrai module : la campagne 14 ouverte en version 3 (à sa dernière étape).
  C.racine('3', { apiBase: '/api' }); await attendre();
  await ouvrir();
  out.ouvert = { version: /Version 3/.test(el.innerHTML), couleur: /cpg-tfb/.test(el.innerHTML), relire: bouton('relire-version') };
  T.version = 4;                                                       // « ailleurs » : TF Buddy passe à la version 4
  taper('h.name', 'text', 'Petit-déjeuner des bureaux du zoning'); taper('h.starts_on', 'date', '2026-11-23');
  taper('r.channels.0.budget_amount', 'number', '250');                // un canal changé ici aussi
  await clic('quitter');
  out.refus = etat();
  await forcer('quitter'); await forcer('final'); await forcer('etape', { i: '3' });   // même forcés, les enregistrements attendent
  out.refusForce = posts().length;
  out.relireClic = await clic('relire-version');
  out.relu = etat();
  out.reluLecture = T.lus.filter(x => x[0] === '/dashboard/campagnes/fiche').slice(-1)[0];
  out.reluEtapes = ['0', '1', '2', '3'].map(i => / cpg-tfb/.test(balise('data-act="etape" data-i="' + i + '"')));
  await clic('prec');                                                  // l'étape Budget : les canaux, touchés des deux côtés
  out.budget = { html: el.innerHTML };
  await clic('prec');                                                  // l'étape Offre : l'offre, pas touchée ici
  out.offre = { html: el.innerHTML };
  await clic('prec');                                                  // le cadrage
  out.cadrage = etat();
  await clic('quitter');
  out.ecrit = posts().map(x => x[1]);
  out.apres = { edition: /cpg-ed/.test(el.innerHTML), version: T.version };

  // 3. Un second conflit entre la relecture et l'enregistrement : même chemin.
  await ouvrir();
  T.version = 4; taper('h.name', 'text', 'Petit-déjeuner des bureaux du zoning');
  await forcer('etape', { i: '0' });
  await clic('quitter'); await clic('relire-version');
  out.second = { un: etat() };
  T.version = 5;
  await clic('quitter');
  out.second.refus = etat();
  await clic('relire-version');
  out.second.deux = etat();
  await clic('quitter');
  out.second.ecrit = posts().map(x => x[1]);

  // 4. La relecture sans réponse : le bouton reste, rien ne part.
  await ouvrir();
  T.version = 4; taper('h.name', 'text', 'Petit-déjeuner des bureaux du zoning');
  await forcer('etape', { i: '0' });
  await clic('quitter');
  T.pannes.get.push(erreur(502, 'TF Buddy refuse la campagne : TF Buddy ne répond pas'));
  await clic('relire-version');
  out.panne = etat();
  T.pannes.get.push(erreur(404, 'Cette campagne n’est pas dans le périmètre du magasin.'));
  await clic('relire-version');
  out.supprimee = etat();
  T.cle = 'reseau';
  await clic('relire-version');
  out.reseau = etat();
  T.cle = null;
  await clic('relire-version');
  out.panneApres = etat();

  // 5. L'écriture sans réponse (« issue incertaine, relisez ») n'est jamais rejouée : elle attend la relecture.
  await ouvrir();
  taper('h.name', 'text', 'Petit-déjeuner des bureaux du zoning');
  await forcer('etape', { i: '0' });
  T.pannes.post.push(erreur(504, X.msgIncertain, { ok: false, incertain: true, relire: true }));
  await clic('quitter');
  out.incertain = etat();
  await forcer('quitter');
  out.incertainForce = posts().length;
  await clic('relire-version');
  out.incertainRelu = etat();
  await clic('quitter');
  out.incertainEcrit = posts().map(x => x[1].version);
  // 5 bis. La même, mais l'écriture était passée : la relecture trouve la version 4 et la saisie du magasin, rien à dire.
  await ouvrir();
  taper('h.name', 'text', 'Petit-déjeuner des bureaux du zoning');
  await forcer('etape', { i: '0' });
  T.pannes.post.push(Object.assign(erreur(504, X.msgIncertain, { ok: false, incertain: true, relire: true }), { passe: true }));
  await clic('quitter');
  await clic('relire-version');
  out.passee = etat();
  await clic('quitter');
  out.passeeEcrit = posts().map(x => x[1].version);
  process.stdout.write(JSON.stringify(out));
})().catch(e => { process.stdout.write(JSON.stringify({ erreur: String(e && e.stack || e) })); });
JS);
    $r = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($h) . ' ' . escapeshellarg(__DIR__ . '/../public/dashboard/campagnes.js') . ' ' . escapeshellarg($donnees) . ' 2>&1'), true);
    @unlink($h); @unlink($donnees);
    verifie('le harnais du conflit a tourné', is_array($r) && !isset($r['erreur']), is_array($r) ? (string) ($r['erreur'] ?? '') : 'node n’a pas rendu de JSON');
    $r = is_array($r) && !isset($r['erreur']) ? $r : [];
    $g = $r['regle'] ?? [];
    $offre = [$croissant, $cafe]; $offreTfb = [$croissant, $cafe, $jus];
    verifie('règle 1 : tapé ici, changé aussi dans TF Buddy → la saisie reste, en couleur, la valeur de TF Buddy dessous', ($g['lesDeux'] ?? null) === ['valeur' => 'Nom du magasin', 'couleur' => true, 'dessous' => 'Nom de TF Buddy'], json_encode($g['lesDeux'] ?? null, JSON_UNESCAPED_UNICODE));
    verifie('règle 2 : pas touché, changé dans TF Buddy → la valeur de TF Buddy, en couleur, rien dessous', ($g['pasTouche'] ?? null) === ['valeur' => 'Six semaines.', 'couleur' => true, 'dessous' => null]);
    verifie('règle 3 : tapé ici, pas changé dans TF Buddy → la saisie reste, sans couleur', ($g['magasinSeul'] ?? null) === ['valeur' => '2026-11-23', 'couleur' => false, 'dessous' => null]);
    verifie('règle 4 : la même valeur des deux côtés → la saisie reste, sans couleur', ($g['laMeme'] ?? null) === ['valeur' => 'Nom commun', 'couleur' => false, 'dessous' => null]);
    verifie('règle : rien ne bouge, vide et absent se valent, 600 et « 600 » aussi → sans couleur', !($g['rienNeBouge']['couleur'] ?? true) && !($g['vides']['couleur'] ?? true) && !($g['nombreEtTexte']['couleur'] ?? true));
    verifie('règle : TF Buddy a vidé un champ tapé ici → la saisie reste, « TF Buddy : vide » dessous', ($g['videChezTfb'] ?? null) === ['valeur' => 'Note du magasin', 'couleur' => true, 'dessous' => '']);
    verifie('règle : une liste de choix ne dépend pas de l’ordre (pas touchée → celle de TF Buddy)', ($g['choixSansOrdre'] ?? null) === ['valeur' => ['shooting', 'video', 'presse'], 'couleur' => true, 'dessous' => null]);
    verifie('tableau du brief, pas touché ici, changé dans TF Buddy → celui de TF Buddy en entier, en couleur', ($g['tableauPasTouche'] ?? null) === ['valeur' => $offreTfb, 'couleur' => true, 'dessous' => null]);
    verifie('tableau du brief, touché des deux côtés → celui du magasin en entier, en couleur, celui de TF Buddy dessous', ($g['tableauLesDeux']['valeur'][0]['target_pieces'] ?? 0) === 200 && count($g['tableauLesDeux']['valeur']) === 2 && $g['tableauLesDeux']['couleur'] === true && $g['tableauLesDeux']['dessous'] === $offreTfb);
    verifie('tableau du brief, touché ici seulement, ou le même des deux côtés → celui de l’écran, sans couleur', ($g['tableauMagasinSeul']['valeur'][0]['target_pieces'] ?? 0) === 200 && !$g['tableauMagasinSeul']['couleur'] && ($g['tableauLeMeme'] ?? null) === ['valeur' => $offreTfb, 'couleur' => false, 'dessous' => null]);
    verifie('tableau du brief : des cases vides ou l’ordre des clés ne font pas une ligne touchée', ($g['tableauCasesVides'] ?? null) === ['valeur' => $offreTfb, 'couleur' => true, 'dessous' => null]);
    $e = $r['ensemble'] ?? [];
    verifie('l’assistant entier : le nom gardé, la description et l’offre reprises, les canaux du magasin gardés ; rien de modifié en place',
        ($e['h'] ?? null) === ['name' => 'A du magasin', 'description' => 'D2'] && ($e['brief']['offer_items'] ?? null) === $offreTfb && ($e['brief']['channels'][1]['code'] ?? '') === 'radio' && ($r['ensemblePur'] ?? false) === true);
    verifie('l’assistant entier : les chemins en couleur et leur dessous ; une couleur d’avant reste si TF Buddy ne rechange pas le champ',
        array_keys($e['tfb'] ?? []) == ['b.note', 'h.name', 'h.description', 'b.offer_items', 'b.channels'] && $e['tfb']['h.name']['dessous'] === 'A de TF Buddy' && $e['tfb']['h.description']['dessous'] === null
        && $e['tfb']['b.offer_items']['dessous'] === null && count($e['tfb']['b.channels']['dessous']) === 2 && $e['tfb']['b.note']['dessous'] === 'gardée', json_encode($e['tfb'] ?? null, JSON_UNESCAPED_UNICODE));

    $x = $r['refus'] ?? [];
    $gris = static fn (string $b) => $b !== '' && str_contains($b, ' disabled');
    verifie('ouverte : version 3, aucune couleur, pas de bouton de relecture', ($r['ouvert'] ?? null) === ['version' => true, 'couleur' => false, 'relire' => '']);
    verifie('409 : le message court et « Relire la version de TF Buddy », en bouton principal', ($x['message'] ?? '') === $msg409 && str_contains($x['relire'] ?? '', 'btn--primary') && !$gris($x['relire'] ?? '') && str_contains($x['html'] ?? '', '>Relire la version de TF Buddy</button>'));
    verifie('409 : les deux enregistrements attendent (grisés, plus de bouton principal), la saisie reste à l’écran', $gris($x['quitter'] ?? '') && $gris($x['final'] ?? '') && !str_contains($x['final'] ?? '', 'btn--primary') && ($x['posts'] ?? 0) === 1
        && str_contains($x['html'] ?? '', 'Version 3') && str_contains($x['html'] ?? '', '<dd>Petit-déjeuner des bureaux du zoning</dd>'));
    verifie('409 : même forcés (« Enregistrer et quitter », « Enregistrer », une étape plus loin), rien ne repart', ($r['refusForce'] ?? 0) === 1);
    $x = $r['relu'] ?? [];
    verifie('relire : une lecture de la fiche de la campagne 14, aucune écriture', ($r['relireClic'] ?? false) === true && ($r['reluLecture'] ?? null) === ['/dashboard/campagnes/fiche', ['id' => '14']] && ($x['posts'] ?? 0) === 1 && ($x['lectures'] ?? 0) === 2);
    verifie('relire : version 4, la phrase compte les champs en couleur, les enregistrements reviennent', str_contains($x['html'] ?? '', 'Version 4') && ($x['message'] ?? '') === 'Version 4 relue : 5 champs changés dans TF Buddy, en couleur. Votre saisie est gardée.'
        && ($x['relire'] ?? 'x') === '' && !$gris($x['quitter'] ?? '') && str_contains($x['final'] ?? '', 'btn--primary') && !$gris($x['final'] ?? ''), $x['message'] ?? '');
    verifie('relire : le nom des étapes qui portent un champ changé prend la couleur (cadrage, offre, budget ; pas le récapitulatif)', ($r['reluEtapes'] ?? null) === [true, true, true, false]);
    $b = $r['budget']['html'] ?? '';
    verifie('tableau touché des deux côtés (canaux) : celui du magasin, son titre en couleur, « TF Buddy : 2 lignes » dessous', str_contains($b, '<h4 class="cpg-h4 cpg-tfb">Canaux et budgets</h4><span class="cai-aide">TF Buddy : 2 lignes</span>') && str_contains($b, 'value="250"') && substr_count($b, 'class="cpg-ligne"') === 1, substr($b, (int) strpos($b, 'cpg-rows'), 300));
    $o = $r['offre']['html'] ?? '';
    verifie('tableau pas touché (offre) : celui de TF Buddy en entier (3 lignes), son titre en couleur, rien dessous ; un objectif recalculé n’est pas une saisie', substr_count($o, '<h4 class="cpg-h4 cpg-tfb">') === 1 && !str_contains($o, 'TF Buddy :') && substr_count($o, 'data-cle="offer_items"') === 4 && str_contains($o, 'value="Jus"'), (string) substr_count($o, 'data-cle="offer_items"'));
    $x = $r['cadrage'] ?? [];
    verifie('nom tapé des deux côtés : la saisie reste, en couleur, « TF Buddy : … » dessous', str_contains($x['nom'] ?? '', 'cpg-tfb') && str_contains($x['nom'] ?? '', 'value="Petit-déjeuner des bureaux du zoning"') && str_contains($x['html'] ?? '', '<span class="cai-aide">TF Buddy : Petit-déjeuner des bureaux (hiver)</span>'));
    verifie('description pas touchée : celle de TF Buddy, en couleur, rien dessous ; date tapée ici seulement : sans couleur', str_contains($x['description'] ?? '', 'cpg-tfb') && str_contains($x['html'] ?? '', '>Six semaines.</textarea><') && !str_contains($x['html'] ?? '', 'TF Buddy : Six')
        && !str_contains($x['debut'] ?? 'cpg-tfb', 'cpg-tfb') && str_contains($x['debut'] ?? '', 'value="2026-11-23"'));
    verifie('choix pas touché (demandes à l’agence) : celui de TF Buddy, ses cases en couleur', str_contains($x['html'] ?? '', '<div class="cpg-cases cpg-tfb"') && substr_count($x['html'] ?? '', 'data-t="multi" data-ref="" value="video" checked') === 1);
    verifie('ni badge ni fond : la couleur est une classe de texte, aucun style écrit dans la page', !preg_match('/class="[^"]*cpg-tfb[^"]*"[^>]*style=/', $x['html'] ?? 'style=') && !str_contains($x['html'] ?? '', 'badge')
        && preg_match('/\.cpg-tfb[^{]*\{\s*color: var\(--prize-ink\);\s*\}/', (string) file_get_contents(__DIR__ . '/../public/dashboard/campagnes.css')) === 1);
    $w2 = $r['ecrit'][1] ?? [];
    verifie('l’enregistrement qui suit part avec la version relue et ce qui est à l’écran (un seul envoi de plus)', count($r['ecrit'] ?? []) === 2 && ($r['ecrit'][0]['version'] ?? 0) === 3 && ($w2['version'] ?? 0) === 4 && ($w2['id'] ?? 0) === 14
        && ($w2['name'] ?? '') === 'Petit-déjeuner des bureaux du zoning' && ($w2['description'] ?? '') === 'Six semaines.' && ($w2['starts_on'] ?? '') === '2026-11-23'
        && count($w2['brief']['offer_items'] ?? []) === 3 && ($w2['brief']['offer_items'][0]['target_pieces'] ?? 0) === 170 && count($w2['brief']['channels'] ?? []) === 1 && (float) ($w2['brief']['channels'][0]['budget_amount'] ?? 0) === 250.0 && ($w2['brief']['agency_asks'] ?? null) === ['shooting', 'video'], json_encode($w2, JSON_UNESCAPED_UNICODE));
    verifie('enregistré : l’assistant se ferme, TF Buddy est en version 5', ($r['apres'] ?? null) === ['edition' => false, 'version' => 5]);
    $s2 = $r['second'] ?? [];
    verifie('second conflit : 409 de nouveau, le bouton revient, rien ne repart seul', ($s2['un']['posts'] ?? 0) === 1 && ($s2['refus']['posts'] ?? 0) === 2 && ($s2['refus']['message'] ?? '') === $msg409 && str_contains($s2['refus']['relire'] ?? '', 'btn--primary') && $gris($s2['refus']['quitter'] ?? ''));
    verifie('second conflit : la version 5 relue, la description (pas touchée) suit TF Buddy, le nom tapé garde sa couleur et sa ligne', str_contains($s2['deux']['html'] ?? '', 'Version 5') && str_contains($s2['deux']['html'] ?? '', '>Sept semaines.</textarea>')
        && str_contains($s2['deux']['description'] ?? '', 'cpg-tfb') && str_contains($s2['deux']['nom'] ?? '', 'cpg-tfb') && str_contains($s2['deux']['html'] ?? '', 'TF Buddy : Petit-déjeuner des bureaux (hiver)') && str_starts_with($s2['deux']['message'] ?? '', 'Version 5 relue : 5 champs changés'), $s2['deux']['message'] ?? '');
    verifie('second conflit : puis l’enregistrement passe avec la version 5', array_column($s2['ecrit'] ?? [], 'version') === [3, 4, 5] && ($s2['ecrit'][2]['description'] ?? '') === 'Sept semaines.' && ($s2['ecrit'][2]['name'] ?? '') === 'Petit-déjeuner des bureaux du zoning');
    $x = $r['panne'] ?? [];
    verifie('relecture sans réponse : « TF Buddy ne répond pas : la version n’est pas relue. », le bouton reste, rien ne part', ($x['message'] ?? '') === 'TF Buddy ne répond pas : la version n’est pas relue.' && str_contains($x['relire'] ?? '', 'btn--primary') && !$gris($x['relire'] ?? '') && $gris($x['quitter'] ?? '')
        && ($x['posts'] ?? 0) === 1 && str_contains($x['html'] ?? '', 'Version 3') && !str_contains($x['html'] ?? 'cpg-tfb', 'cpg-tfb') && str_contains($x['nom'] ?? '', 'value="Petit-déjeuner des bureaux du zoning"'));
    verifie('campagne supprimée entre-temps (404) : le message de la fiche, les enregistrements attendent toujours', ($r['supprimee']['message'] ?? '') === 'Cette campagne n’est pas dans le périmètre du magasin.' && $gris($r['supprimee']['quitter'] ?? '') && ($r['supprimee']['posts'] ?? 0) === 1);
    verifie('campagne passée au réseau entre-temps : dite, rien n’est repris ni écrit', str_contains($r['reseau']['message'] ?? '', 'devenue celle du réseau') && $gris($r['reseau']['quitter'] ?? '') && str_contains($r['reseau']['html'] ?? '', 'Version 3') && ($r['reseau']['posts'] ?? 0) === 1);
    verifie('puis TF Buddy répond : la version 4 est relue', str_contains($r['panneApres']['html'] ?? '', 'Version 4') && ($r['panneApres']['relire'] ?? 'x') === '' && ($r['panneApres']['posts'] ?? 0) === 1);
    $x = $r['incertain'] ?? [];
    verifie('écriture sans réponse : « issue incertaine, relisez », jamais rejouée (même forcée) : elle attend la relecture', ($x['message'] ?? '') === $msgIncertain && str_contains($x['relire'] ?? '', 'btn--primary') && $gris($x['quitter'] ?? '') && ($x['posts'] ?? 0) === 1 && ($r['incertainForce'] ?? 0) === 1);
    verifie('écriture sans réponse : relue (rien n’était passé), « aucun champ changé », puis le geste du magasin renvoie la version relue', ($r['incertainRelu']['message'] ?? '') === 'Version 3 relue : aucun champ changé dans TF Buddy. Votre saisie est gardée.' && ($r['incertainRelu']['posts'] ?? 0) === 1
        && !str_contains($r['incertainRelu']['html'] ?? 'cpg-tfb', 'cpg-tfb') && ($r['incertainEcrit'] ?? null) === [3, 3]);
    verifie('écriture sans réponse mais passée : la version 4 relue porte la saisie, aucune couleur, et le geste suivant part en version 4', ($r['passee']['message'] ?? '') === 'Version 4 relue : aucun champ changé dans TF Buddy. Votre saisie est gardée.'
        && !str_contains($r['passee']['html'] ?? 'cpg-tfb', 'cpg-tfb') && str_contains($r['passee']['nom'] ?? '', 'value="Petit-déjeuner des bureaux du zoning"') && ($r['passeeEcrit'] ?? null) === [3, 4], json_encode([$r['passee']['message'] ?? null, $r['passeeEcrit'] ?? null], JSON_UNESCAPED_UNICODE));
}

echo "\nLes routes\n";
verifie('hors du module : null', cpgRoute('GET', '/dashboard/boutique/reglages') === null);
verifie('route inconnue : 404', isset(get('/dashboard/campagnes/tout')['error']) && http_response_code() === 404);
verifie('PUT : 404', isset(cpgRoute('PUT', '/dashboard/campagnes/enregistrer')['error']) && http_response_code() === 404);
$_GET = ['shop' => 'x'];
verifie('magasin invalide refusé', !((cpgRoute('GET', '/dashboard/campagnes/liste') ?? [])['ok'] ?? false));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
