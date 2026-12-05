#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des écritures, sans en-têtes déjà partis

/**
 * Tests de « Adapter mon prix de vente » (panel/src/prix_produit.php) — sans base, sans réseau.
 *
 *   php panel/bin/tests_prix_produit.php
 *
 * Le seul écrivain du prix de vente (03/12/2026, audit des doublons, doublon 4) : le passage du prix testé hors TVA au
 * prix TTC, l'arrondi aux 5 centimes dit dans l'aperçu, la portion d'un produit divisible, le prix maximum du réseau (et
 * un prix que TF Buddy porte déjà au-dessus), la même phrase et le même message que Produits › Tarifs, l'aperçu qui
 * n'écrit rien, l'écriture avec le compte TF Buddy du magasin seul et le bon, la relecture, la trace et le journal.
 */

// --- doublures -----------------------------------------------------------------------
final class Db
{
    public static array $trace = [];
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int
    {
        if (str_starts_with($sql, 'INSERT INTO panel_prix_modif')) { self::$trace[] = $a; }
        return 1;
    }
}
/** Le compte consultant : il refuse (tout passe par le compte du magasin). */
final class PanelApi
{
    public static function config(): array { return ['base' => 'https://tfb.test/api/v1']; }
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { return ['code' => 403, 'corps' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { $GLOBALS['envois'][] = ['cockpit ' . $m . ' ' . $p, $b]; return ['code' => 403, 'data' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
}
/** Le compte du magasin (tfb_magasin.php) : réponses par « méthode chemin » ; les envois, dans l'ordre. */
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corpsTest'] = []; $GLOBALS['journal'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return ['sub' => 57, 'id_shop' => $GLOBALS['shopJeton'] ?? 4]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    if ($m !== 'GET') { $GLOBALS['envois'][] = [$m . ' ' . $p, $b]; }
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? ($m === 'GET' ? [404, ['description' => 'NOT_FOUND_TEST']] : [200, ['success' => true]]);
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corpsTest']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void { $GLOBALS['journal'][] = $m; }

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/caisse.php';
require __DIR__ . '/../src/produits_tfb.php';
require __DIR__ . '/../src/prix_produit.php';
require __DIR__ . '/../src/boutique_tfb.php';

$ok = 0; $ko = 0;
function verifie(string $quoi, bool $vrai, string $detail = ''): void
{
    global $ok, $ko;
    if ($vrai) { $ok++; } else { $ko++; fwrite(STDERR, "ÉCHEC : $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"); }
}
function appel(array $corps): array
{
    $GLOBALS['corpsTest'] = $corps; $GLOBALS['envois'] = []; http_response_code(200);
    return wr_analyse_produit_prix();
}
function tarifs(array $corps): array
{
    $GLOBALS['corpsTest'] = $corps + ['shop' => 4]; $GLOBALS['envois'] = []; http_response_code(200);
    return pdtRoute('POST', '/dashboard/produits/prix');
}

// --- le plan (fonctions pures) -------------------------------------------------------
$tarte = ['id' => 2300010, 'base_name' => 'Fromage & Spéculoos - 120∅', 'tax_value_percent' => 6, 'portion_price' => 10.5, 'max_portion_price' => 13.5];
$p = pxpPlan($tarte, 11.90);
verifie('11,90 € HT à 6 % : 12,61 → 12,60 € TTC', $p['ecrit'] === 12.6 && $p['pieceTtc'] === 12.6 && $p['erreur'] === null && $p['change'] === true);
verifie('l’arrondi est dit : demandé 12,61, écrit 12,60', $p['demande'] === 12.61 && $p['arrondi'] === true && str_contains($p['texte'], '(12,61 € arrondi aux 5 centimes)'));
verifie('le hors TVA du prix écrit est rendu', $p['pieceHt'] === 11.89);
verifie('le prix d’avant est celui de TF Buddy', $p['avant'] === 10.5);
verifie('arrondi aux 5 centimes les plus proches', pxpArrondi5(12.62) === 12.6 && pxpArrondi5(12.63) === 12.65 && pxpArrondi5(0.01) === 0.0);
verifie('au-dessus du maximum du réseau : refusé', str_contains((string) pxpPlan($tarte, 13.00)['erreur'], 'maximum du réseau'));
verifie('le motif du blocage est dit : max, inchange, tva', pxpPlan($tarte, 13.00)['bloque'] === 'max' && pxpPlan($tarte, 9.90)['bloque'] === 'inchange' && pxpPlan(['id' => 1], 2.0)['bloque'] === 'tva' && pxpPlan($tarte, 11.90)['bloque'] === null);
verifie('au maximum du réseau exactement : permis', pxpPlan($tarte, 13.5 / 1.06)['erreur'] === null);
verifie('le même prix : rien à écrire', str_contains((string) pxpPlan($tarte, 9.90)['erreur'], 'déjà ce prix') && pxpPlan($tarte, 9.90)['change'] === false);
verifie('sans TVA dans TF Buddy : pas de calcul', pxpPlan(['id' => 1, 'portion_price' => 2], 2.0)['erreur'] !== null && pxpPlan(['id' => 1, 'portion_price' => 2], 2.0)['ecrit'] === null);
verifie('sans maximum : pas de plafond', pxpPlan(['tax_val_perc' => '6.00', 'portion_price' => '2.00'], 50.0)['erreur'] === null);
$quart = ['id' => 7, 'name' => 'Tarte', 'tax_value_percent' => 6, 'is_divisible' => 1, 'portion_size' => 0.25, 'portion_price' => 3.5];
$q = pxpPlan($quart, 15.0);   // 15 × 1,06 × 0,25 = 3,975 → 4,00 la portion, 16,00 la pièce
verifie('produit divisible : le prix écrit est celui de la portion', $q['ecrit'] === 4.0 && $q['pieceTtc'] === 16.0 && $q['part'] === 0.25 && $q['avantPiece'] === 14.0);
verifie('la ligne du produit se trouve par son numéro', pxpLigne([['id' => 3], $tarte], 2300010) === $tarte && pxpLigne([$tarte], 5) === null);
verifie('l’envoi : le contrat de TF Buddy, prix en texte', pxpEnvoi(4, pxpCible($tarte), 12.6) === ['methode' => 'PATCH', 'route' => '/shops/4/products/2300010/price', 'corps' => ['id_product' => 2300010, 'portion_price' => '12.60']]);
$spag = ['id' => 15, 'name' => 'Spaghetti Bolognaise', 'tax_val_perc' => '6.00', 'portion_price_gross' => '12.90', 'max_portion_price' => '9.90'];
verifie('un prix déjà au-dessus du maximum : la même phrase partout', pxpHorsMax(12.9, 9.9) && !pxpHorsMax(9.9, 9.9) && !pxpHorsMax(12.9, null)
    && pxpHorsMaxTexte(12.9, 9.9) === 'Le prix en caisse (12,90 €) est au-dessus du maximum du réseau (9,90 €).');
$hs = pxpPlanTtc(pxpCible($spag), 9.5);
verifie('le ramener sous le maximum : permis, l’aperçu le rappelle', $hs['erreur'] === null && $hs['horsMax'] === true && str_contains($hs['texte'], 'est au-dessus du maximum du réseau (9,90 €)'));

// Le plancher (05/12/2026, audit complet, part 5, B3 et A2) : moins de la moitié du prix en caisse n'est pas écrit d'ici.
$bas = pxpPlan($tarte, 4.0);   // 4,00 € HT à 6 % : 4,24 → 4,25 € TTC, moins de la moitié de 10,50 €
verifie('plancher : 4,25 € face à 10,50 € en caisse, refusé, motif « bas »', $bas['bloque'] === 'bas' && str_contains((string) $bas['erreur'], 'Moins de la moitié du prix en caisse : 4,25 € TTC demandé, 10,50 € TTC aujourd’hui'), json_encode($bas));
verifie('plancher : la moitié exactement (5,25 €), permise', pxpPlan($tarte, 4.96)['ecrit'] === 5.25 && pxpPlan($tarte, 4.96)['erreur'] === null);
$croissant = ['id' => 1610006, 'name' => 'Croissant', 'tax_value_percent' => 6, 'portion_price' => 1.7, 'max_portion_price' => 2.2];
verifie('plancher : le « + » de la fiche sans prix encaissé (0,05 € face à 1,70 €), refusé', pxpPlan($croissant, 0.05)['bloque'] === 'bas');
verifie('plancher : sans prix en caisse connu, pas de plancher', pxpPlan(['tax_value_percent' => 6], 0.05)['bloque'] === null);

// --- la route de la fiche ------------------------------------------------------------
$GLOBALS['rep']['GET /shops/4/products/available?include=portions,economics'] = [200, ['data' => [$tarte, $quart, $spag]]];
$GLOBALS['rep']['GET /shops/4/products/2300010?include=economics'] = [200, ['data' => ['portion_price_gross' => 12.6, 'economics' => ['margin_percent' => 58.2]]]];
$r = appel(['shop' => 4, 'pid' => '2300010', 'prixHt' => 11.9, 'apercu' => true]);
verifie('aperçu : le plan et sa phrase, sans rien écrire', $r['ok'] === true && $r['apercu'] === true && $r['ecrit'] === 12.6 && $r['magasin'] === true && $r['compte'] === null
    && $r['texte'] === 'En caisse : 10,50 € → 12,60 € TTC (12,61 € arrondi aux 5 centimes), soit 11,89 € hors TVA · maximum du réseau 13,50 €.' && $GLOBALS['envois'] === [] && Db::$trace === [], json_encode($r));
$r = appel(['shop' => 4, 'pid' => '2300010', 'prixHt' => 13.0, 'apercu' => true]);
verifie('aperçu au-dessus du maximum : dit, sans erreur HTTP', $r['ok'] === false && str_contains($r['texte'], 'maximum') && http_response_code() === 200);
$r = appel(['shop' => 4, 'pid' => '2300010', 'prixHt' => 13.0]);
verifie('écriture au-dessus du maximum : 422, rien d’envoyé', http_response_code() === 422 && isset($r['error']) && $GLOBALS['envois'] === []);

$r = appel(['shop' => 4, 'pid' => '2300010', 'prixHt' => 4.0, 'apercu' => true]);
verifie('aperçu sous le plancher : dit, sans erreur HTTP (B3, A2)', $r['ok'] === false && ($r['bloque'] ?? null) === 'bas' && str_contains((string) $r['texte'], 'Moins de la moitié') && http_response_code() === 200, json_encode($r));
$r = appel(['shop' => 4, 'pid' => '2300010', 'prixHt' => 4.0]);
verifie('écriture sous le plancher : 422, rien d’envoyé (B3, A2)', http_response_code() === 422 && isset($r['error']) && $GLOBALS['envois'] === [], json_encode([http_response_code(), $r]));
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');
verifie('B3 : le pas de la fiche part du prix encaissé, ou du prix en caisse, jamais de 0', str_contains($js, 'const prixEnc = F.q > 0 && F.v != null ? F.v / F.q : (F.p > 0 ? F.p : null);')
    && str_contains($js, 'const base = S.fiche.simPrix != null ? S.fiche.simPrix : prixEnc; if (base == null) { return; }') && str_contains($js, 'base = v > 0 ? v : prixEnc; if (base == null) { return; }'));

$r = appel(['shop' => 4, 'pid' => 2300010, 'prixHt' => 11.9]);
verifie('écriture : PATCH du prix TTC, compte du magasin', $GLOBALS['envois'] === [['PATCH /shops/4/products/2300010/price', ['id_product' => 2300010, 'portion_price' => '12.60']]], json_encode($GLOBALS['envois']));
verifie('écriture relue : ok, le message commun', $r['ok'] === true && $r['resultat'] === 'ok' && $r['relu'] === 12.6 && $r['marge'] === 58.2
    && $r['message'] === 'Prix de Fromage & Spéculoos - 120∅ enregistré dans TF Buddy : 12,60 € TTC au lieu de 10,50 €, marge 58,2 %.', (string) ($r['message'] ?? ''));
verifie('écriture gardée dans panel_prix_modif', count(Db::$trace) === 1 && Db::$trace[0][0] === '4' && Db::$trace[0][1] === 2300010 && Db::$trace[0][3] === 10.5 && Db::$trace[0][4] === 12.6 && Db::$trace[0][5] === 11.9 && Db::$trace[0][8] === 'ok');
verifie('et au journal, avec son entrée', str_contains((string) end($GLOBALS['journal']), '(fiche)') && str_contains((string) end($GLOBALS['journal']), '10,50 → 12,60'));

// Le même prix, tapé TTC dans les Tarifs : la même fonction, le même message, la même trace.
$r = tarifs(['id' => 2300010, 'prix' => '12,61']);
verifie('Tarifs : le même envoi, le même message', $GLOBALS['envois'] === [['PATCH /shops/4/products/2300010/price', ['id_product' => 2300010, 'portion_price' => '12.60']]]
    && $r['message'] === 'Prix de Fromage & Spéculoos - 120∅ enregistré dans TF Buddy : 12,60 € TTC au lieu de 10,50 €, marge 58,2 %.', json_encode($r));
verifie('Tarifs : tracé et journalisé comme la fiche', count(Db::$trace) === 2 && Db::$trace[1][4] === 12.6 && str_contains((string) end($GLOBALS['journal']), '(tarifs)'));
$r1 = appel(['shop' => 4, 'pid' => 2300010, 'prixHt' => 13.0, 'apercu' => true]);
$r2 = tarifs(['id' => 2300010, 'prix' => '13.80', 'apercu' => 1]);
verifie('au-dessus du maximum : le même texte depuis les deux écrans', $r1['texte'] === 'Au-dessus du prix maximum du réseau : 13,80 € TTC demandé, 13,50 € TTC au plus.' && $r2['texte'] === $r1['texte'], $r1['texte'] . ' | ' . $r2['texte']);

$GLOBALS['rep']['GET /shops/4/products/2300010?include=economics'] = [200, ['data' => ['portion_price_gross' => 10.5]]];
$r = appel(['shop' => 4, 'pid' => 2300010, 'prixHt' => 11.9]);
verifie('accepté mais inchangé à la relecture : sans effet', $r['ok'] === false && $r['resultat'] === 'sans_effet' && str_contains($r['message'], '10,50'));
$GLOBALS['rep']['GET /shops/4/products/2300010?include=economics'] = [404, []];
$r = appel(['shop' => 4, 'pid' => 2300010, 'prixHt' => 11.9]);
verifie('accepté, relecture muette : ok avec un mot', $r['ok'] === true && str_contains($r['message'], 'relu'));
$GLOBALS['rep']['PATCH /shops/4/products/2300010/price'] = [422, ['description' => 'PRODUCT_PRICE_CONFLICTS_WITH_PROMOTION']];
$r = appel(['shop' => 4, 'pid' => 2300010, 'prixHt' => 11.9]);
verifie('refus de TF Buddy : son motif, tracé « refuse »', isset($r['error']) && str_contains($r['error'], 'promotion') && http_response_code() === 409 && end(Db::$trace)[8] === 'refuse', json_encode([http_response_code(), $r]));
// Bloquant 3 de l'audit fonctionnel (part 5) : refusé au compte du magasin (401, 403), le prix n'est plus rejoué avec les
// comptes du cockpit, consultant puis admin (la doublure du consultant note « cockpit … ») ; sans réponse, l'issue est
// incertaine et rien n'est renvoyé.
foreach ([401 => ['status' => 401, 'error' => 'INVALID_TOKEN'], 403 => ['status' => 'error', 'description' => 'FORBIDDEN']] as $c => $corps) {
    $GLOBALS['rep']['PATCH /shops/4/products/2300010/price'] = [$c, $corps];
    $r = appel(['shop' => 4, 'pid' => 2300010, 'prixHt' => 11.9]);
    verifie("refusé au compte du magasin ($c) : 403, jamais rejoué avec le compte du cockpit", http_response_code() === 403 && isset($r['error'])
        && $GLOBALS['envois'] === [['PATCH /shops/4/products/2300010/price', ['id_product' => 2300010, 'portion_price' => '12.60']]] && end(Db::$trace)[8] === 'refuse', json_encode([http_response_code(), $r, $GLOBALS['envois']]));
}
$GLOBALS['rep']['PATCH /shops/4/products/2300010/price'] = [0, null];
$r = appel(['shop' => 4, 'pid' => 2300010, 'prixHt' => 11.9]);
verifie('sans réponse : issue incertaine (504), envoyé une fois, tracé « incertain »', http_response_code() === 504 && !empty($r['incertain']) && str_contains($r['error'], 'incertaine')
    && !str_contains($r['error'], 'Rien n’a changé') && count($GLOBALS['envois']) === 1 && end(Db::$trace)[8] === 'incertain', json_encode([http_response_code(), $r, $GLOBALS['envois']]));
unset($GLOBALS['rep']['PATCH /shops/4/products/2300010/price']);

// Le compte du magasin : seul, et le bon.
$n = count(Db::$trace);
$GLOBALS['shopJeton'] = 9;
$r = appel(['shop' => 4, 'pid' => 2300010, 'prixHt' => 11.9]);
verifie('compte d’un autre magasin : 403, rien d’envoyé', http_response_code() === 403 && !empty($r['refus']) && $GLOBALS['envois'] === [], json_encode($r));
$r = appel(['shop' => 4, 'pid' => 2300010, 'prixHt' => 11.9, 'apercu' => true]);
verifie('aperçu avec un autre magasin : lu, « magasin » faux, le compte dit', $r['ok'] === true && $r['magasin'] === false && str_contains((string) $r['compte'], 'autre magasin'));
unset($GLOBALS['shopJeton']);
$GLOBALS['jeton'] = null;
$r = appel(['shop' => 4, 'pid' => 2300010, 'prixHt' => 11.9]);
verifie('sans compte du magasin : refusé, rien d’envoyé (ni par le compte du cockpit)', http_response_code() >= 400 && $GLOBALS['envois'] === [], json_encode([http_response_code(), $r, $GLOBALS['envois']]));
$GLOBALS['jeton'] = 'j';
verifie('aucun refus n’a laissé de trace', count(Db::$trace) === $n);

verifie('produit absent du magasin : 404', isset(appel(['shop' => 4, 'pid' => 99, 'prixHt' => 2])['error']) && http_response_code() === 404);
verifie('une portion (« produit:portion ») : 400', isset(appel(['shop' => 4, 'pid' => '2300010:ONE_HALF', 'prixHt' => 2])['error']) && http_response_code() === 400);
verifie('prix nul ou absent : 422', isset(appel(['shop' => 4, 'pid' => 7, 'prixHt' => 0])['error']) && http_response_code() === 422 && isset(appel(['shop' => 4, 'pid' => 7])['error']));
verifie('sans magasin : 400', isset(appel(['pid' => 7, 'prixHt' => 2])['error']) && http_response_code() === 400);

// --- Décision 17 de l'audit complet (05/12/2026) : un prix écrit sous le coût de la recette ---------------------
// Au-dessus du plancher mais sous le coût : le plan dit la perte (hors TVA, la recette seule), l'écriture attend la case
// « Je vends ce produit à perte » (`aPerte`) ; sans coût complet, rien n'est dit ni exigé ; le plancher garde la main.
$bag = ['id' => 1300003, 'name' => 'Baguette Tradition', 'tax_val_perc' => 6, 'portion_price_gross' => '2.50', 'max_portion_price' => '2.50', 'recipe_cost_gross' => '1.51050000',
    'manufacturing' => ['cost_status' => 'COMPLETE_LOCAL', 'cost_complete' => true, 'manufacturing_cost' => ['gross' => 1.5105]],
    'portions' => [['id' => 31, 'label' => '1/2', 'shop_price_gross' => '4.00', 'manufacturing' => ['cost_status' => 'COMPLETE_LOCAL', 'manufacturing_cost' => ['gross' => 3.2]]]]];
$cb = pxpCible($bag);
verifie('17 : la cible garde le coût de la recette et son état (pdtCout, la colonne « Coût » des Tarifs)', $cb['cout'] === 1.51 && $cb['coutEtat'] === 'complet', json_encode($cb));
$p = pxpPlanTtc($cb, 1.40);
verifie('17 : 1,40 € face à un coût de 1,51 € TTC : perte de 0,10 € hors TVA, dite « marge négative : −0,10 € par pièce »', $p['perte'] === 0.1 && $p['erreur'] === null && $p['bloque'] === null
    && $p['perteTexte'] === "marge négative : −0,10\u{a0}€ par pièce" && $p['texte'] === 'En caisse : 2,50 € → 1,40 € TTC, soit 1,32 € hors TVA · maximum du réseau 2,50 €.', json_encode($p, JSON_UNESCAPED_UNICODE));
verifie('17 : 1,60 € couvre le coût : rien', pxpPlanTtc($cb, 1.60)['perte'] === null && pxpPlanTtc($cb, 1.60)['perteTexte'] === null && pxpPlanTtc($cb, 1.55)['perte'] === null);
verifie('17 : à partir de 0,01 € (1,50 € face à 1,51 €)', pxpPlanTtc($cb, 1.50)['perte'] === 0.01);
verifie('17 : le prix testé hors TVA de la fiche (1,32 € → 1,40 € TTC) : la même perte', pxpPlan($bag, 1.32)['ecrit'] === 1.4 && pxpPlan($bag, 1.32)['perte'] === 0.1);
$sans = ['manufacturing' => ['cost_status' => 'ERROR', 'cost_complete' => false, 'manufacturing_cost' => ['gross' => 0]], 'recipe_cost_gross' => null] + $bag;
$partiel = ['manufacturing' => ['cost_status' => 'PARTIAL', 'cost_complete' => false, 'manufacturing_cost' => ['gross' => 1.5105]]] + $bag;
verifie('17 : coût inconnu : pas de perte dite', pxpCible($sans)['cout'] === null && pxpPlanTtc(pxpCible($sans), 1.40)['perte'] === null && pxpPlanTtc(pxpCible($sans), 1.40)['erreur'] === null);
verifie('17 : coût partiel (une matière sans prix) : pas de perte dite', pxpCible($partiel)['coutEtat'] === 'partiel' && pxpPlanTtc(pxpCible($partiel), 1.40)['perte'] === null);
verifie('17 : sans TVA : pas de perte dite', pxpPerte(['cout' => 1.51, 'coutEtat' => 'complet', 'tva' => null, 'part' => 1.0], 1.4) === null);
verifie('17 : sous le plancher (1,20 € face à 2,50 €) : refusé comme avant, sans perte', pxpPlanTtc($cb, 1.20)['bloque'] === 'bas' && pxpPlanTtc($cb, 1.20)['perte'] === null);
verifie('17 : le même prix, au-dessus du maximum : leurs refus, sans perte', pxpPlanTtc($cb, 2.50)['bloque'] === 'inchange' && pxpPlanTtc($cb, 2.50)['perte'] === null && pxpPlanTtc($cb, 2.60)['bloque'] === 'max');
$po = pxpPlanTtc(pxpCible($bag, 31), 3.00);   // la portion : 3,20 € de coût, 3,00 € écrit → 0,20 ÷ 1,06 = 0,19
verifie('17 : une portion : son coût, « par portion »', pxpCible($bag, 31)['cout'] === 3.2 && $po['perte'] === 0.19 && $po['perteTexte'] === "marge négative : −0,19\u{a0}€ par portion", json_encode($po, JSON_UNESCAPED_UNICODE));
$qp = pxpPlanTtc(pxpCible(['recipe_cost_gross' => '14.00'] + $quart), 3.0);   // divisible : 3,00 € le quart = 12,00 € la pièce, coût 14,00 € → 2 ÷ 1,06
verifie('17 : un produit divisible : le coût de la pièce entière face au prix de la pièce', $qp['perte'] === 1.89 && str_ends_with((string) $qp['perteTexte'], 'par pièce'), json_encode($qp, JSON_UNESCAPED_UNICODE));
verifie('17 : la case dans le corps : true ou 1, rien d’autre', pxpAPerte(['aPerte' => true]) && pxpAPerte(['aPerte' => 1]) && pxpAPerte(['aPerte' => '1']) && !pxpAPerte([]) && !pxpAPerte(['aPerte' => false])
    && !pxpAPerte(['aPerte' => 'non']) && !pxpAPerte(['aPerte' => 0]) && !pxpAPerte(['aPerte' => []]));

$GLOBALS['rep']['GET /shops/4/products/available?include=portions,economics'] = [200, ['data' => [$tarte, $bag, $sans + ['x' => 1]]]];
$GLOBALS['rep']['GET /shops/4/products/1300003?include=economics'] = [200, ['data' => ['portion_price_gross' => 1.4, 'economics' => ['margin_percent' => -7.9]]]];
$n = count(Db::$trace); $nj = count($GLOBALS['journal']);
$r = tarifs(['id' => 1300003, 'prix' => '1,40', 'apercu' => 1]);
verifie('17 : aperçu sous le coût : ok, la perte et sa phrase, rien d’envoyé', http_response_code() === 200 && $r['ok'] === true && $r['perte'] === 0.1 && $r['perteTexte'] === "marge négative : −0,10\u{a0}€ par pièce"
    && $r['magasin'] === true && $GLOBALS['envois'] === [], json_encode($r, JSON_UNESCAPED_UNICODE));
$r = tarifs(['id' => 1300003, 'prix' => '1,40']);
verifie('17 : écriture sous le coût sans `aPerte` : 409, rien d’envoyé, rien de tracé', http_response_code() === 409 && ($r['bloque'] ?? null) === 'perte' && $r['perte'] === 0.1 && $GLOBALS['envois'] === []
    && str_starts_with((string) $r['error'], "Marge négative : −0,10\u{a0}€ par pièce. Cochez « Je vends ce produit à perte »") && count(Db::$trace) === $n && count($GLOBALS['journal']) === $nj, json_encode([http_response_code(), $r], JSON_UNESCAPED_UNICODE));
$r = tarifs(['id' => 1300003, 'prix' => '1,40', 'aPerte' => 'non']);
verifie('17 : `aPerte` qui n’est pas vrai : 409 aussi', http_response_code() === 409 && $GLOBALS['envois'] === []);
$r = appel(['shop' => 4, 'pid' => 1300003, 'prixHt' => 1.32]);
verifie('17 : la fiche sans `aPerte` : 409, rien d’envoyé', http_response_code() === 409 && ($r['bloque'] ?? null) === 'perte' && $GLOBALS['envois'] === [] && count(Db::$trace) === $n, json_encode([http_response_code(), $r], JSON_UNESCAPED_UNICODE));
$r = tarifs(['id' => 1300003, 'prix' => '1,40', 'aPerte' => true]);
verifie('17 : avec `aPerte` (Tarifs) : envoyé une fois, compte du magasin, tracé', http_response_code() === 200 && $r['ok'] === true && $GLOBALS['envois'] === [['PATCH /shops/4/products/1300003/price', ['id_product' => 1300003, 'portion_price' => '1.40']]]
    && count(Db::$trace) === $n + 1 && end(Db::$trace)[3] === 2.5 && end(Db::$trace)[4] === 1.4 && end(Db::$trace)[8] === 'ok' && str_contains((string) end($GLOBALS['journal']), '2,50 → 1,40'), json_encode([http_response_code(), $r, $GLOBALS['envois']], JSON_UNESCAPED_UNICODE));
$r = appel(['shop' => 4, 'pid' => 1300003, 'prixHt' => 1.32, 'aPerte' => true]);
verifie('17 : avec `aPerte` (la fiche) : envoyé', $r['ok'] === true && $GLOBALS['envois'] === [['PATCH /shops/4/products/1300003/price', ['id_product' => 1300003, 'portion_price' => '1.40']]]);
$r = tarifs(['id' => 1300003, 'prix' => '1,20', 'aPerte' => true]);
verifie('17 : le plancher garde la main (1,20 €) : 422 même avec la case', http_response_code() === 422 && ($r['bloque'] ?? null) === 'bas' && $GLOBALS['envois'] === [], json_encode([http_response_code(), $r], JSON_UNESCAPED_UNICODE));
$r = tarifs(['id' => 1300003, 'prix' => '2,60', 'aPerte' => true]);
verifie('17 : le maximum du réseau garde la main : 422 même avec la case', http_response_code() === 422 && ($r['bloque'] ?? null) === 'max' && $GLOBALS['envois'] === []);
$r = tarifs(['id' => 1300003, 'prix' => '1,43', 'aPerte' => true]);
verifie('17 : l’arrondi aux 5 centimes reste (1,43 → 1,45)', $GLOBALS['envois'] === [['PATCH /shops/4/products/1300003/price', ['id_product' => 1300003, 'portion_price' => '1.45']]], json_encode($GLOBALS['envois']));
$r = tarifs(['id' => 1300003, 'prix' => '1,60']);
verifie('17 : un prix qui couvre le coût : écrit sans la case', http_response_code() === 200 && count($GLOBALS['envois']) === 1 && $r['perte'] === null);
$GLOBALS['rep']['PATCH /shops/4/products/1300003/price'] = [0, null];
$r = tarifs(['id' => 1300003, 'prix' => '1,40', 'aPerte' => true]);
verifie('17 : sans réponse, avec la case : issue incertaine, envoyé une fois, jamais rejoué', http_response_code() === 504 && !empty($r['incertain']) && count($GLOBALS['envois']) === 1 && end(Db::$trace)[8] === 'incertain', json_encode([http_response_code(), $r, $GLOBALS['envois']], JSON_UNESCAPED_UNICODE));
unset($GLOBALS['rep']['PATCH /shops/4/products/1300003/price']);
$n = count(Db::$trace);
$GLOBALS['shopJeton'] = 9;
$r = tarifs(['id' => 1300003, 'prix' => '1,40', 'aPerte' => true]);
verifie('17 : compte d’un autre magasin, avec la case : 403, rien d’envoyé', http_response_code() === 403 && !empty($r['refus']) && $GLOBALS['envois'] === [] && count(Db::$trace) === $n);
unset($GLOBALS['shopJeton']);
// Une portion sous son coût : la même règle, « cette portion ».
$GLOBALS['corpsTest'] = ['shop' => 4, 'id' => 31, 'produit' => 1300003, 'prix' => '3,00']; $GLOBALS['envois'] = []; http_response_code(200);
$r = pdtRoute('POST', '/dashboard/produits/portion');
verifie('17 : une portion sous son coût sans la case : 409, « cette portion »', http_response_code() === 409 && str_contains((string) $r['error'], "−0,19\u{a0}€ par portion. Cochez « Je vends cette portion à perte »") && $GLOBALS['envois'] === [], json_encode([http_response_code(), $r], JSON_UNESCAPED_UNICODE));
$GLOBALS['corpsTest'] = ['shop' => 4, 'id' => 31, 'produit' => 1300003, 'prix' => '3,00', 'aPerte' => 1]; $GLOBALS['envois'] = []; http_response_code(200);
$r = pdtRoute('POST', '/dashboard/produits/portion');
verifie('17 : la portion avec la case : envoyée', $GLOBALS['envois'] === [['PATCH /shops/4/product-portions/31/price', ['price' => '3.00']]], json_encode([http_response_code(), $r, $GLOBALS['envois']], JSON_UNESCAPED_UNICODE));
// Le coût inconnu : l'écriture passe comme avant, sans case.
$GLOBALS['rep']['GET /shops/4/products/available?include=portions,economics'] = [200, ['data' => [$sans]]];
$r = tarifs(['id' => 1300003, 'prix' => '1,40']);
verifie('17 : coût inconnu : écrit sans la case, comme avant', http_response_code() === 200 && $r['perte'] === null && count($GLOBALS['envois']) === 1, json_encode([http_response_code(), $r], JSON_UNESCAPED_UNICODE));
$GLOBALS['rep']['GET /shops/4/products/available?include=portions,economics'] = [200, ['data' => [$partiel]]];
$r = tarifs(['id' => 1300003, 'prix' => '1,40']);
verifie('17 : coût partiel : écrit sans la case, comme avant', http_response_code() === 200 && $r['perte'] === null && count($GLOBALS['envois']) === 1);
verifie('17 : la ligne du produit est lue avec `economics` (le coût sur la même lecture, aucune de plus)', str_contains((string) file_get_contents(__DIR__ . '/../src/prix_produit.php'), "/products/available?include=portions,economics'"));
// L'écran : la phrase du serveur en bordeaux, la case, « Confirmer ce prix » éteint sans elle, `aPerte` dans l'écriture.
$pj = (string) file_get_contents(__DIR__ . '/../public/dashboard/produits.js');
verifie('17 : Tarifs : la ligne, la case, le bouton éteint, `aPerte` envoyé, la case tombe avec l’aperçu', str_contains($pj, '<span class="cai-ko">${esc(A.perteTexte')
    && str_contains($pj, 'data-champ="tperte"') && str_contains($pj, "st.busy || (perte && !e.aPerte) ? ' disabled' : ''") && str_contains($pj, "e.aPerte ? { aPerte: true } : {}")
    && str_contains($pj, "case 'tperte': if (st.t.edit) { st.t.edit.aPerte = t.checked; rendre(); } break;") && substr_count($pj, 'delete st.t.edit.aPerte') + substr_count($pj, 'e.aPerte = false') >= 2);
verifie('17 : la fiche : la ligne, la case, le bouton éteint, `aPerte` envoyé', str_contains($js, '<span class="ko">${esc(p.perteTexte') && str_contains($js, 'data-fperte="1"')
    && str_contains($js, "perte && !A.aPerte ? ' disabled' : ''") && str_contains($js, 'confirmer ? (aPerte ? { aPerte: true } : {}) : { apercu: true }'));
// Vu en passant (NOTE 17) : un prix tapé puis un clic direct sur « Adapter mon prix de vente » se perdait (le blur du champ
// redessinait la fiche sous la souris) : l'état d'abord, le rendu après le geste.
verifie('17 : la fiche, un prix tapé puis un clic : le blur met l’état à jour, le rendu attend la fin du geste', str_contains($js, 'function ficheRendreApres()')
    && str_contains($js, "simEtat(v > 0 ? v : (S.fiche.simPrix != null ? S.fiche.simPrix : prixEnc)); ficheRendreApres();") && str_contains($js, "box.addEventListener('pointerdown', () => { ficheAppui = true; }, true);"));

echo "$ok réussis, $ko échecs\n";
exit($ko ? 1 : 0);
