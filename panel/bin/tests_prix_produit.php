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
$GLOBALS['rep']['GET /shops/4/products/available?include=portions'] = [200, ['data' => [$tarte, $quart, $spag]]];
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

echo "$ok réussis, $ko échecs\n";
exit($ko ? 1 : 0);
