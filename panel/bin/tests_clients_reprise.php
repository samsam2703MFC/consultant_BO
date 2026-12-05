#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des écritures, sans en-têtes déjà partis

/**
 * Tests de la reprise de l'audit B (04/12/2026 ; panel/docs/audit-reprise-2026-12-04/B-clients.md) — sans base, sans réseau.
 *
 *   php panel/bin/tests_clients_reprise.php
 *
 * L'identifiant Peppol (contrôlé), « à compléter » (rue, numéro, code postal, ville, Peppol mal écrit), les conditions d'une fiche
 * (différé, délai, remise) après la création — le compte du magasin seul, et le bon, l'incertain jamais rejoué —, « Passer
 * en entreprise » (Peppol, téléphone, e-mail, note), les dernières commandes (`recent[]`, E8), le montant des factures et le
 * chiffre du mois (Analyse B2B), le crédit et sa limite, les écritures d'un bureau (liste blanche et forme du panel :
 * catalogue full/custom, offres et remise par produit en €, E9), les cartes de bienvenue, l'heure et la remise d'une offre.
 * Les formes sont celles de TF Buddy (dépôt ThaiZu/tfb-panel : offices.js, details.twig, b2b dashboard).
 * Audit fonctionnel du 04/12/2026, Clients 2 à 9 : le délai court des comptes du cockpit, « TF Buddy ne répond pas », Peppol
 * absent ne manque plus, le différé et la remise d'une entreprise par la route du panel, l'éditeur et les contacts d'un
 * bureau, le corps d'une offre (retrait null, type et valeur sur chaque ligne, type 0 lu en €).
 */

// --- doublures -----------------------------------------------------------------------
final class Db
{
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int { return 1; }
}
/** Le compte consultant ($rep) ; avec un jeton imposé, le compte du magasin ($repMagasin). */
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static array $rep = [];
    public static array $repMagasin = [];
    public static array $vus = [];
    public static array $corps = [];
    public static array $delais = [];   // le délai de chaque lecture du consultant (audit fonctionnel, Clients 2)
    public static function config(): array { return ['base' => 'https://tfb.test/api/v1']; }
    public static function configured(): bool { return true; }
    private static function rep(string $k): array { if (self::$jetonImpose !== null) { self::$vus[] = 'magasin ' . $k; return self::$repMagasin[$k] ?? [401, ['error' => 'PANEL_SESSION_EXPIRED']]; } self::$vus[] = $k; return self::$rep[$k] ?? [404, ['description' => 'ORDER_NOT_FOUND']]; }
    public static function sondeGet(string $p, int $t = 12): array { if (self::$jetonImpose === null) { self::$delais[$p] = $t; } $r = self::rep('GET ' . $p); return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { self::$corps[(self::$jetonImpose !== null ? 'magasin ' : '') . $m . ' ' . $p] = $b; $r = self::rep($m . ' ' . $p); return ['code' => $r[0], 'data' => $r[1], 'erreur' => null]; }
}
/** Le compte admin : il ne répond à rien (une écriture du magasin ne doit jamais l'essayer). */
final class ErpApi
{
    public static array $vus = [];
    public static array $rep = [];   // des réponses posées (les offres, 05/12/2026, audit complet, part 6) ; 404 sinon
    public static function disponible(): bool { return true; }
    public static function sondeGet(string $p): array { self::$vus[] = 'GET ' . $p; $r = self::$rep['GET ' . $p] ?? [404, ['description' => 'ORDER_NOT_FOUND']]; return ['code' => $r[0], 'corps' => $r[1], 'erreur' => $r[0] >= 300 ? 'HTTP ' . $r[0] : null]; }
    public static function ecrire(string $m, string $p, ?array $b = null): array { self::$vus[] = $m . ' ' . $p; $r = self::$rep[$m . ' ' . $p] ?? [404, ['description' => 'ORDER_NOT_FOUND']]; return ['code' => $r[0], 'corps' => $r[1], 'erreur' => $r[0] >= 300 ? 'HTTP ' . $r[0] : null]; }
}
$GLOBALS['corpsTest'] = [];
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corpsTest']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void { $GLOBALS['journal'][] = $m; }

require __DIR__ . '/../src/tfb_magasin.php';
require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/boutique_tfb.php';   // btqBonMagasin (chargé après clients_panel.php, comme au routeur)
require __DIR__ . '/../src/achats.php';         // achEchec, que tfaEchecMagasin dit (chargé au routeur)
require __DIR__ . '/../src/offres_client.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function leve(callable $f): bool { try { $f(); return false; } catch (InvalidArgumentException $e) { return true; } }
/** Un jeton du magasin (fictif) : TF Buddy le vérifie, le cockpit n'en lit que le magasin. */
function jeton(int $shop): string { return 'eyJhbGciOiJIUzI1NiJ9.' . rtrim(strtr(base64_encode(json_encode(['exp' => time() + 3600, 'shop' => $shop, 'sub' => 7])), '+/', '-_'), '=') . '.c2lnbmF0dXJlLWJhbmM'; }
function remettre(?int $shopJeton = 3): void
{
    PanelApi::$rep = []; PanelApi::$repMagasin = []; PanelApi::$vus = []; PanelApi::$corps = []; PanelApi::$delais = []; PanelApi::$jetonImpose = null; ErpApi::$vus = []; ErpApi::$rep = [];
    $GLOBALS['pclGarde'] = []; $GLOBALS['journal'] = []; $_GET = [];
    if ($shopJeton === null) { unset($_SERVER['HTTP_X_TFB_JETON']); } else { $_SERVER['HTTP_X_TFB_JETON'] = jeton($shopJeton); }
    http_response_code(200);
}
function ecrit(string $k): bool { return array_key_exists($k, PanelApi::$corps); }

echo "L'identifiant Peppol\n";
verifie('0208 : le numéro d’entreprise belge (10 chiffres)', pclPeppol('0208:0123456789') === '0208:0123456789');
verifie('9925 : la TVA, espaces retirés, en majuscules', pclPeppol(' 9925:be 0123456789 ') === '9925:BE0123456789');
verifie('un autre schéma : la forme générale', pclPeppol('0190:00012345000004') === '0190:00012345000004');
verifie('vide : l’identifiant retiré', pclPeppol('') === null && pclPeppol(null) === null);
verifie('0208 trop court, 9925 sans BE, sans schéma, schéma de trois chiffres : refusés', leve(fn () => pclPeppol('0208:12345')) && leve(fn () => pclPeppol('9925:0123456789')) && leve(fn () => pclPeppol('BE0123456789')) && leve(fn () => pclPeppol('208:0123456789')));
verifie('pclCoordonnees le contrôle aussi', leve(fn () => pclCoordonnees(['peppol_identifier' => '0208:1'])) && pclCoordonnees(['peppol_identifier' => '0208:0123456789'])['peppol_identifier'] === '0208:0123456789');

echo "À compléter\n";
$ent = ['company_name' => 'Hainaut Assurances SA', 'street' => 'Rue de la Station', 'street_number' => '45', 'zip' => '6000', 'city' => 'Charleroi', 'tax_number' => 'BE0412338901', 'email' => 'compta@hainaut-assur.example'];
verifie('complète, Peppol présent', pclManques($ent + ['peppol_identifier' => '0208:0412338901']) === []);
// Audit fonctionnel du 04/12/2026, Clients 4 : un identifiant absent ne manque plus (Factures envoie par la TVA) ; mal écrit, si.
verifie('Peppol vide ou absent : rien ne manque, dans la fiche comme dans la liste', pclManques($ent + ['peppol_identifier' => '']) === [] && pclManques($ent + ['peppol_identifier' => null]) === [] && pclManques($ent) === []);
verifie('Peppol mal écrit : à corriger (peppol_forme, la clé de Factures)', pclManques($ent + ['peppol_identifier' => '0208:12345']) === ['peppol_forme'] && pclManques($ent + ['peppol_identifier' => 'BE0412338901']) === ['peppol_forme']);
verifie('chaque morceau de l’adresse compte', pclManques(array_merge($ent, ['street_number' => '', 'zip' => ''])) === ['numero', 'cp']);

echo "Les conditions d'une fiche (audit B 1 et 2)\n";
verifie('une entreprise : différé, délai, remise, dans la forme de TF Buddy', pclConditions(['differe' => true, 'delai' => '30', 'remise' => '5,5'], true) === ['can_deferral' => 1, 'payment_terms' => 30, 'personal_discount_percent' => 5.5]);
verifie('un particulier : la remise seule', pclConditions(['differe' => true, 'delai' => '30', 'remise' => '10'], false) === ['personal_discount_percent' => 10.0]);
verifie('vides : 0', pclConditions(['delai' => '', 'remise' => ''], true) === ['payment_terms' => 0, 'personal_discount_percent' => 0.0]);
verifie('délai hors 0–365 ou décimal, remise hors 0–100 : refusés', leve(fn () => pclConditions(['delai' => '400'], true)) && leve(fn () => pclConditions(['delai' => '7,5'], true)) && leve(fn () => pclConditions(['remise' => '120'], false)) && leve(fn () => pclConditions(['remise' => 'abc'], false)));

echo "Le crédit (audit B 12)\n";
verifie('un crédit accordé demande sa limite', leve(fn () => pclProfil(['creditActif' => true, 'creditLimite' => ''])) && leve(fn () => pclProfil(['creditActif' => true])));
verifie('avec sa limite : envoyé', pclProfil(['creditActif' => true, 'creditLimite' => '2500']) === ['credit_enabled' => true, 'credit_limit' => 2500.0]);
verifie('un crédit retiré ne garde pas de limite', pclProfil(['creditActif' => false, 'creditLimite' => '2500']) === ['credit_enabled' => false, 'credit_limit' => null]);

echo "Les dernières commandes (E8 : recent[])\n";
verifie('une commande : n°, jour, montant, état en mots, ticket', pclCommande(['id' => 9001, 'date' => '2026-11-28 08:42:00', 'amount' => '184.20', 'id_order_status' => 4, 'id_transaction' => 77, 'ticket_key' => 'T-2026-0412']) === ['id' => 9001, 'date' => '2026-11-28', 'montant' => 184.2, 'statut' => 'pas retirée', 'ticket' => 'T-2026-0412', 'transaction' => 77]);
verifie('un état inconnu : rien', pclCommande(['id' => 1, 'id_order_status' => 9])['statut'] === null);
remettre();
PanelApi::$rep['GET /shops/3/clients/800'] = [200, ['client' => ['id' => 800, 'id_main_shop' => 3, 'is_b2b' => 1, 'company_name' => 'Hainaut Assurances SA', 'tax_number' => 'BE0412338901', 'peppol_identifier' => ''] + $ent, 'profile' => null]];
PanelApi::$repMagasin['GET /panel/shops/3/b2b/clients/800/orders?limit=20'] = [200, ['orders_12m' => 14, 'ca_12m' => 2210.4, 'avg_ticket' => 157.9, 'last_order_at' => '2026-11-28', 'recurrence' => 'weekly',
    'recent' => [['id' => 9001, 'date' => '2026-11-28 08:42:00', 'amount' => '184.20', 'id_order_status' => 3, 'id_transaction' => 77, 'ticket_key' => 'T-1'], ['id' => 8990, 'date' => '2026-11-21', 'amount' => 96, 'id_order_status' => 4]]]];
$_GET = ['shop' => '3', 'id' => '800'];
$f = ep_clients_fiche();
verifie('la fiche lit recent[] (avant : une liste vide)', array_column($f['commandes'] ?? [], 'id') === [9001, 8990] && $f['commandes'][1]['statut'] === 'pas retirée', json_encode($f['commandes'] ?? $f));
verifie('la fiche ne dit plus Peppol à compléter, et garde le champ', $f['manques'] === [] && array_key_exists('peppol_identifier', $f['client']), json_encode($f['manques']));

echo "L'analyse B2B : les factures et le chiffre du mois\n";
$k = pclKpisPanel(['b2b_invoices' => ['value' => 12, 'mom_pct' => 5, 'yoy_pct' => null, 'inv_sum' => '4180.50'], 'b2b_share_pct' => ['value' => 12.8, 'total_sales' => 32766]]);
verifie('le montant des factures (inv_sum)', $k['factures']['v'] === 12.0 && $k['factures']['ca'] === 4180.5);
remettre();
PanelApi::$repMagasin['GET /panel/shops/3/b2b/dashboard?year=2026&month=11'] = [200, ['kpi' => ['b2b_sales' => ['value' => 4180.5], 'b2b_share_pct' => ['value' => 12.8, 'total_sales' => '32766.00'], 'b2b_invoices' => ['value' => 12, 'inv_sum' => 4180.5]], 'chart' => []]];
$_GET = ['shop' => '3', 'annee' => '2026', 'mois' => '11'];
$a = ep_clients_analyse();
verifie('le chiffre du mois du magasin (total_sales)', ($a['source'] ?? '') === 'panel' && $a['ca'] === 32766.0 && $a['kpi']['factures']['ca'] === 4180.5, json_encode($a));

echo "Modifier une fiche : les conditions, avec le compte du magasin seul\n";
$particulier = ['client' => ['id' => 21, 'id_main_shop' => 3, 'is_b2b' => 0, 'name' => 'Isabelle', 'surname' => 'Bertrand', 'phone' => '0471 23 45 18'], 'profile' => null];
$fiche800 = [200, ['client' => ['id' => 800, 'id_main_shop' => 3, 'is_b2b' => 1] + $ent, 'profile' => null]];
remettre();
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$repMagasin['PATCH /clients/800'] = [200, ['success' => true]];
PanelApi::$repMagasin['PATCH /panel/shops/3/b2b/clients/800'] = [200, ['success' => true]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'modifier', 'id' => 800, 'champs' => ['differe' => true, 'delai' => '30', 'remise' => '', 'phone' => '071 00 00 00']];
$r = wr_clients_client();
// Audit fonctionnel du 04/12/2026, Clients 5 : /clients/{id} rejette les champs commerciaux (spécification) ; le panel écrit
// le différé et la remise d'une entreprise par /panel/shops/{s}/b2b/clients/{id}. Décision 07 (même jour) : le délai ne
// part plus d'ici (aucune route ne le prend en modification) ; /clients/800 n'a que la coordonnée.
verifie('une entreprise : la coordonnée sur /clients/800, différé et remise sur la route du panel, par le magasin ; le délai nulle part', ($r['ok'] ?? false)
    && PanelApi::$corps === ['magasin PATCH /clients/800' => ['phone' => '071 00 00 00'], 'magasin PATCH /panel/shops/3/b2b/clients/800' => ['can_deferral' => 1, 'personal_discount_percent' => 0.0]] && ErpApi::$vus === [], json_encode([$r, PanelApi::$corps]));
remettre();
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'modifier', 'id' => 800, 'champs' => ['delai' => '45']];
$r = wr_clients_client();
verifie('décision 07 : le délai seul (un onglet d’avant) : 422 dit, rien n’est envoyé', http_response_code() === 422 && str_contains($r['error'] ?? '', 'facture différée') && PanelApi::$corps === [] && ErpApi::$vus === [], json_encode([$r, PanelApi::$vus]));
remettre();
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$rep['PATCH /clients/800'] = [200, ['success' => true]];
PanelApi::$repMagasin['PATCH /panel/shops/3/b2b/clients/800'] = [200, ['success' => true]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'modifier', 'id' => 800, 'champs' => ['remise' => '4']];
$r = wr_clients_client();
verifie('la remise seule d’une entreprise : la route du panel seule, /clients/800 pas touché', ($r['ok'] ?? false) && PanelApi::$corps === ['magasin PATCH /panel/shops/3/b2b/clients/800' => ['personal_discount_percent' => 4.0]], json_encode([$r, PanelApi::$corps]));
remettre();
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$repMagasin['PATCH /clients/800'] = [200, ['success' => true]];
PanelApi::$repMagasin['PATCH /panel/shops/3/b2b/clients/800'] = [0, null];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'modifier', 'id' => 800, 'champs' => ['differe' => false, 'phone' => '071 00 00 00']];
$r = wr_clients_client();
$n = count(array_filter(PanelApi::$vus, fn ($v) => str_contains($v, 'PATCH /panel/')));
verifie('la route du panel sans réponse : 504 « incertain », jamais rejouée, le reste dit enregistré', http_response_code() === 504 && !empty($r['incertain']) && $n === 1 && str_contains($r['error'] ?? '', 'enregistré') && ErpApi::$vus === [], json_encode([$r, PanelApi::$vus]));
remettre();
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$repMagasin['PATCH /panel/shops/3/b2b/clients/800'] = [403, ['error' => 'FORBIDDEN']];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'modifier', 'id' => 800, 'champs' => ['differe' => true]];
$r = wr_clients_client();
verifie('la route du panel refusée : 403 dit, le cockpit n’essaie pas à sa place', http_response_code() === 403 && !empty($r['error']) && ErpApi::$vus === [] && !ecrit('PATCH /panel/shops/3/b2b/clients/800'), json_encode([$r, PanelApi::$vus]));
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'modifier', 'id' => 800, 'champs' => ['differe' => true, 'delai' => '30', 'remise' => '', 'phone' => '071 00 00 00']];
remettre(4);
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
$r = wr_clients_client();
verifie('le jeton d’un autre magasin : refusé avant l’appel', http_response_code() === 403 && !ecrit('magasin PATCH /clients/800') && !ecrit('PATCH /clients/800'), json_encode($r));
remettre(null);
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$rep['PATCH /clients/800'] = [200, ['success' => true]];
$r = wr_clients_client();
verifie('sans compte du magasin : refusé, le compte du cockpit n’est pas essayé', http_response_code() === 403 && PanelApi::$corps === [] && ErpApi::$vus === [], json_encode([$r, PanelApi::$vus]));
remettre();
// La remise d'un particulier, seule écriture du magasin sur /clients/{id} depuis la décision 07.
PanelApi::$rep['GET /shops/3/clients/21'] = [200, $particulier];
PanelApi::$repMagasin['PATCH /clients/21'] = [0, null];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'modifier', 'id' => 21, 'champs' => ['remise' => '7']];
$r = wr_clients_client();
$n = count(array_filter(PanelApi::$vus, fn ($v) => str_contains($v, 'PATCH')));
verifie('sans réponse : 504 « incertain », jamais rejoué', http_response_code() === 504 && !empty($r['incertain']) && $n === 1 && ErpApi::$vus === [], json_encode([$r, PanelApi::$vus]));
remettre();
PanelApi::$rep['GET /shops/3/clients/21'] = [200, $particulier];
PanelApi::$repMagasin['PATCH /clients/21'] = [200, ['success' => true]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'modifier', 'id' => 21, 'champs' => ['remise' => '7', 'differe' => true]];
$r = wr_clients_client();
verifie('un particulier : la remise seule, par le magasin (audit B 2)', ($r['ok'] ?? false) && PanelApi::$corps === ['magasin PATCH /clients/21' => ['personal_discount_percent' => 7.0]], json_encode(PanelApi::$corps));
remettre();
PanelApi::$rep['GET /shops/3/clients/21'] = [200, $particulier];
PanelApi::$rep['PATCH /clients/21'] = [200, ['success' => true]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'modifier', 'id' => 21, 'champs' => ['email' => 'isabelle.bertrand@exemple.be']];
$r = wr_clients_client();
verifie('les coordonnées seules : comme avant (les trois comptes)', ($r['ok'] ?? false) && ecrit('PATCH /clients/21'));
remettre();
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'modifier', 'id' => 800, 'champs' => ['peppol_identifier' => '0208:12345']];
$r = wr_clients_client();
verifie('un identifiant Peppol mal formé : 422, rien n’est envoyé', http_response_code() === 422 && str_contains($r['error'] ?? '', 'Peppol') && PanelApi::$corps === []);

echo "Passer en entreprise : Peppol, téléphone, e-mail, note dans le même PATCH\n";
remettre();
PanelApi::$rep['GET /shops/3/clients/21'] = [200, $particulier];
PanelApi::$rep['PATCH /clients/21'] = [200, ['success' => true]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'entreprise', 'id' => 21, 'champs' => ['tax_number' => 'BE 0123.456.789', 'company_name' => 'Bertrand Traiteur SRL', 'street' => 'Rue Neuve', 'street_number' => '3', 'zip' => '6041', 'city' => 'Gosselies',
    'peppol_identifier' => '0208:0123456789', 'phone' => '071 11 22 33', 'email' => 'contact@bertrand-traiteur.example', 'comment' => 'livrer à l’arrière']];
$r = wr_clients_client();
$c = PanelApi::$corps['PATCH /clients/21'] ?? [];
verifie('un seul PATCH avec tout', ($r['ok'] ?? false) && count(PanelApi::$corps) === 1 && $c['is_b2b'] === 1 && $c['tax_number'] === 'BE0123456789' && $c['peppol_identifier'] === '0208:0123456789' && $c['phone'] === '071 11 22 33' && $c['email'] === 'contact@bertrand-traiteur.example' && $c['comment'] === 'livrer à l’arrière', json_encode($c));

echo "Les écritures d'un bureau : la forme du panel\n";
verifie('modifier le bureau : office, contact, site null ; un champ inconnu ne part pas', pclCorpsBureau('PATCH', '/40/editor', ['office' => ['name' => ' Bureau Gosselies ', 'tax_number' => 'be 0412.338.901', 'delivery_days' => [1, 3, 9], 'billing_mode' => 'company', 'id_shop' => 99], 'contact' => ['id' => 21, 'name' => 'Anne', 'email' => 'anne@hainaut-assur.example', 'phone' => ''], 'pirate' => 1])
    === ['office' => ['name' => 'Bureau Gosselies', 'tax_number' => 'BE0412338901', 'delivery_days' => [1, 3], 'billing_mode' => 'company'], 'contact' => ['id' => 21, 'name' => 'Anne', 'email' => 'anne@hainaut-assur.example', 'phone' => ''], 'site' => null]);
verifie('sans nom, facturation inconnue, e-mail du contact faux : refusés', leve(fn () => pclCorpsBureau('PATCH', '/40/editor', ['office' => ['name' => '', 'billing_mode' => 'company']])) && leve(fn () => pclCorpsBureau('PATCH', '/40/editor', ['office' => ['name' => 'X', 'billing_mode' => 'gratuit']])) && leve(fn () => pclCorpsBureau('PATCH', '/40/editor', ['office' => ['name' => 'X', 'billing_mode' => 'person'], 'contact' => ['email' => 'pas-un-mail']])));
$s = pclCorpsBureau('PUT', '/40/settings', ['billing_mode' => 'person', 'show_prices' => 1, 'segment' => 'corporate', 'payment_terms' => '30 jours fin de mois', 'credit_limit' => '1500', 'webshop_discount_percent' => '5', 'free_shipping_terms' => '', 'delivery_days' => [2, 4], 'conditions' => 'x', 'id' => 7]);
verifie('les réglages : les champs du panel, rien d’autre', array_keys($s) === ['billing_mode', 'show_prices', 'conditions', 'segment', 'payment_terms', 'credit_limit', 'webshop_discount_percent', 'free_shipping_terms', 'delivery_days'] && $s['credit_limit'] === 1500.0 && $s['show_prices'] === true);
verifie('segment inconnu, remise du webshop au-dessus de 100 : refusés', leve(fn () => pclCorpsBureau('PUT', '/40/settings', ['billing_mode' => 'person', 'segment' => 'vip'])) && leve(fn () => pclCorpsBureau('PUT', '/40/settings', ['billing_mode' => 'person', 'webshop_discount_percent' => 140])));
verifie('le catalogue (E9) : full ou custom ; custom demande des produits ; « restricted » n’existe pas', pclCorpsBureau('PUT', '/40/assortment', ['assortment_mode' => 'custom', 'show_prices' => true, 'product_ids' => [12, '15', 12, -1]]) === ['assortment_mode' => 'custom', 'show_prices' => true, 'product_ids' => [12, 15]]
    && leve(fn () => pclCorpsBureau('PUT', '/40/assortment', ['assortment_mode' => 'custom', 'product_ids' => []])) && leve(fn () => pclCorpsBureau('PUT', '/40/assortment', ['assortment_mode' => 'restricted'])));
verifie('une offre créée part en brouillon (activée ensuite, comme le panel)', pclCorpsBureau('POST', '/40/offers', ['name' => 'Lunch du vendredi', 'billing_mode' => 'person', 'status' => 'active', 'valid_from' => '2026-12-01', 'valid_to' => '', 'discount_percent' => 10])
    === ['name' => 'Lunch du vendredi', 'billing_mode' => 'person', 'status' => 'draft', 'valid_from' => '2026-12-01', 'valid_to' => null]);
verifie('une offre qui finit avant de commencer, un état inconnu : refusés', leve(fn () => pclCorpsBureau('PATCH', '/40/offers/1', ['valid_from' => '2026-12-10', 'valid_to' => '2026-12-01'])) && leve(fn () => pclCorpsBureau('PATCH', '/40/offers/1', ['status' => 'archived'])));
verifie('les produits d’une offre : la remise en € par pièce (discount_amount « 0.00 »)', pclCorpsBureau('PUT', '/40/offers/1/products', ['items' => [['id_product' => 12, 'id_product_portion' => null, 'discount_amount' => '1,5'], ['id_product' => '15', 'id_product_portion' => 3, 'discount_amount' => 0]]])
    === ['items' => [['id_product' => 12, 'id_product_portion' => null, 'discount_amount' => '1.50'], ['id_product' => 15, 'id_product_portion' => 3, 'discount_amount' => '0.00']]]);
verifie('une remise négative ou une ligne sans produit : refusées', leve(fn () => pclCorpsBureau('PUT', '/40/offers/1/products', ['items' => [['id_product' => 12, 'discount_amount' => -1]]])) && leve(fn () => pclCorpsBureau('PUT', '/40/offers/1/products', ['items' => [['discount_amount' => 1]]])));
verifie('un site modifié : une adresse vide refusée ; un champ inconnu ne part pas', leve(fn () => pclCorpsBureau('PATCH', '/40/sites/5', ['address' => ' '])) && pclCorpsBureau('PATCH', '/40/sites/5', ['name' => 'Accueil', 'id_shop' => 9, 'place_id' => '', 'latitude' => null]) === ['name' => 'Accueil', 'place_id' => '', 'latitude' => null]);
verifie('départements, contacts, personnel, bons : leurs champs', pclCorpsBureau('POST', '/40/departments', ['name' => 'Compta', 'headcount' => 8, 'active' => true, 'x' => 1]) === ['name' => 'Compta', 'headcount' => 8, 'active' => true]
    && pclCorpsBureau('POST', '/40/contacts', ['name' => 'Anne', 'function' => 'RH', 'email' => 'anne@hainaut-assur.example', 'phone' => '', 'active' => true, 'pin' => '1234']) === ['name' => 'Anne', 'function' => 'RH', 'email' => 'anne@hainaut-assur.example', 'phone' => '', 'active' => true]
    && leve(fn () => pclCorpsBureau('POST', '/40/staff', ['name' => 'Paul', 'email' => ''])) && pclCorpsBureau('POST', '/40/vouchers', ['id_voucher_code' => '3']) === ['id_voucher_code' => 3] && leve(fn () => pclCorpsBureau('POST', '/40/vouchers', [])));
verifie('supprimer : sans corps', pclCorpsBureau('DELETE', '/40', ['x' => 1]) === null);
verifie('les chemins nouveaux sont permis, pas les autres', pclCheminBureau('PATCH', '/40/editor') && pclCheminBureau('PUT', '/40/settings') && pclCheminBureau('PUT', '/40/offers/1/products') && pclCheminBureau('PATCH', '/40/sites/5') && pclCheminBureau('DELETE', '/40') && !pclCheminBureau('PATCH', '/40/vouchers/3') && !pclCheminBureau('PUT', '/40/members'));

echo "Écrire un bureau : le compte du magasin seul, et le bon\n";
remettre();
PanelApi::$repMagasin['PUT /panel/shops/3/offices/40/assortment'] = [200, ['success' => true, 'data' => ['assortment_mode' => 'custom']]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'methode' => 'PUT', 'chemin' => '/40/assortment', 'corps' => ['assortment_mode' => 'custom', 'show_prices' => true, 'product_ids' => [12, 15]]];
$r = wr_clients_bureaux();
verifie('le catalogue choisi part au magasin, dans la forme du panel', ($r['ok'] ?? false) && PanelApi::$corps === ['magasin PUT /panel/shops/3/offices/40/assortment' => ['assortment_mode' => 'custom', 'show_prices' => true, 'product_ids' => [12, 15]]] && $r['data'] === ['assortment_mode' => 'custom'], json_encode($r));
remettre(4);
$r = wr_clients_bureaux();
verifie('le jeton d’un autre magasin : refusé, rien n’est envoyé', http_response_code() === 403 && PanelApi::$corps === []);
remettre(null);
$r = wr_clients_bureaux();
verifie('sans compte du magasin : refusé, le cockpit n’est pas essayé', http_response_code() === 403 && PanelApi::$corps === [] && ErpApi::$vus === []);
remettre();
PanelApi::$repMagasin['DELETE /panel/shops/3/offices/40'] = [0, null];
$GLOBALS['corpsTest'] = ['shop' => 3, 'methode' => 'DELETE', 'chemin' => '/40'];
$r = wr_clients_bureaux();
verifie('supprimer un bureau sans réponse : 504 incertain, une seule fois', http_response_code() === 504 && !empty($r['incertain']) && count(PanelApi::$vus) === 1, json_encode([$r, PanelApi::$vus]));
remettre();
$GLOBALS['corpsTest'] = ['shop' => 3, 'methode' => 'PUT', 'chemin' => '/40/assortment', 'corps' => ['assortment_mode' => 'restricted']];
$r = wr_clients_bureaux();
verifie('une forme fausse : 422, rien n’est envoyé', http_response_code() === 422 && PanelApi::$corps === []);

echo "Les documents d'un bureau : affiche, brochure, cartes de bienvenue\n";
$cartes = ['mode' => 'personalized', 'product_id' => '12', 'valid_to' => '2027-01-03', 'cards' => [['name' => 'Anne Lefèvre', 'code' => 'abc234'], ['name' => 'Paul Martin', 'code' => 'XYZ789']], 'request_key' => 'a1b2c3d4e5f6a7b8c9d0'];
verifie('les cartes : la forme du panel, codes en majuscules', pclCorpsDocument('cards', $cartes, '2026-12-04') === ['mode' => 'personalized', 'product_id' => 12, 'valid_to' => '2027-01-03', 'cards' => [['name' => 'Anne Lefèvre', 'code' => 'ABC234'], ['name' => 'Paul Martin', 'code' => 'XYZ789']], 'request_key' => 'a1b2c3d4e5f6a7b8c9d0']);
verifie('vierges : sans nom', pclCorpsDocument('cards', ['mode' => 'blank'] + $cartes, '2026-12-04')['cards'][0]['name'] === '');
verifie('code en double, nom manquant, date passée, 61 cartes, sans clé, sans produit : refusés',
    leve(fn () => pclCorpsDocument('cards', array_merge($cartes, ['cards' => [['name' => 'A', 'code' => 'AAA111'], ['name' => 'B', 'code' => 'aaa111']]]), '2026-12-04'))
    && leve(fn () => pclCorpsDocument('cards', array_merge($cartes, ['cards' => [['name' => '', 'code' => 'AAA111']]]), '2026-12-04'))
    && leve(fn () => pclCorpsDocument('cards', array_merge($cartes, ['valid_to' => '2026-12-03']), '2026-12-04'))
    && leve(fn () => pclCorpsDocument('cards', array_merge($cartes, ['cards' => array_map(fn ($i) => ['name' => 'N' . $i, 'code' => sprintf('C%05d', $i)], range(1, 61))]), '2026-12-04'))
    && leve(fn () => pclCorpsDocument('cards', array_merge($cartes, ['request_key' => 'court']), '2026-12-04'))
    && leve(fn () => pclCorpsDocument('cards', array_merge($cartes, ['product_id' => 0]), '2026-12-04')));
verifie('l’affiche : une offre ou le catalogue (null)', pclCorpsDocument('poster', ['offer_id' => '2']) === ['offer_id' => 2] && pclCorpsDocument('poster', []) === ['offer_id' => null]);
verifie('la brochure : le catalogue et/ou des offres, au moins un', pclCorpsDocument('brochure', ['catalog' => false, 'offer_ids' => [1, '2', 1]]) === ['catalog' => false, 'offer_ids' => [1, 2]] && leve(fn () => pclCorpsDocument('brochure', ['catalog' => false, 'offer_ids' => []])));

echo "Une offre : l'heure de l'événement, la remise par ligne\n";
[$c, $e] = ocCorps(3, ['jour' => '2026-12-12', 'heure' => '11:30'], false);
verifie('le jour et l’heure : event_day « AAAA-MM-JJTHH:MM »', $e === null && $c['event_day'] === '2026-12-12T11:30');
[$c, $e] = ocCorps(3, ['jour' => '2026-12-12', 'heure' => ''], false);
verifie('sans heure : le jour seul, comme avant', $e === null && $c['event_day'] === '2026-12-12');
verifie('une heure fausse ou sans jour : refusée', ocCorps(3, ['jour' => '2026-12-12', 'heure' => '25:00'], false)[1] !== null && ocCorps(3, ['jour' => '', 'heure' => '10:00'], false)[1] !== null);
$n = ocNormaliser(['id' => 412, 'event_day' => '2026-12-12T11:30:00', 'products' => []]);
$n0 = ocNormaliser(['id' => 411, 'event_day' => '2026-12-20 00:00:00', 'products' => []]);
verifie('relue : le jour et l’heure à part ; minuit n’est pas une heure', $n['jour'] === '2026-12-12' && $n['heure'] === '11:30' && $n0['jour'] === '2026-12-20' && $n0['heure'] === '');
[$c, $e] = ocCorps(3, ['lignes' => [['idProduit' => 12, 'nom' => 'Sandwich', 'qte' => 10, 'pu' => 4.5, 'remiseValeur' => 0.5, 'remiseMontant' => 5, 'remiseType' => 2], ['idProduit' => 15, 'nom' => 'Wrap', 'qte' => 4, 'pu' => 5, 'remiseValeur' => 10, 'remiseMontant' => 2, 'remiseType' => 1]]], false);
verifie('les remises : € par pièce (type 2) et % (type 1), le total de la ligne remise déduite', $e === null && $c['products'][0]['id_discount_type'] === 2 && $c['products'][0]['discount_amount'] === 5.0 && $c['products'][0]['final_total_price'] === 40.0 && $c['products'][1]['id_discount_type'] === 1 && $c['products'][1]['discount_value'] === 10.0 && $c['products'][1]['final_total_price'] === 18.0, json_encode($c['products'] ?? $e));
// La remise en % comme le panel (audit fonctionnel du 04/12/2026, bloquant) : la remise d'une pièce au centime, × la quantité.
// Le montant que le navigateur envoie (9,63 et 22,61, l'ancien calcul sur la ligne) n'est pas repris.
[$c, $e] = ocCorps(3, ['lignes' => [['idProduit' => 12, 'nom' => 'Bagatelle', 'qte' => 35, 'pu' => 5.5, 'remiseValeur' => 5, 'remiseMontant' => 9.63, 'remiseType' => 1], ['idProduit' => 15, 'nom' => 'Baguette', 'qte' => 266, 'pu' => 1.7, 'remiseValeur' => 5, 'remiseMontant' => 22.61, 'remiseType' => 1]]], false);
$p0 = $c['products'][0] ?? []; $p1 = $c['products'][1] ?? [];
verifie('35 × 5,50 € à 5 % : − 9,80 €, ligne 182,70 € (35 × 5,22 €, le PDF de l’offre n° 212)', $e === null && $p0['discount_amount'] === 9.8 && $p0['final_total_price'] === 182.7 && $p0['discount_value'] === 5.0 && $p0['id_discount_type'] === 1, json_encode($c['products'] ?? $e));
verifie('266 × 1,70 € à 5 % : − 23,94 € (offre n° 31), ligne 428,26 €', $e === null && $p1['discount_amount'] === 23.94 && $p1['final_total_price'] === 428.26, json_encode($c['products'] ?? $e));
[$c, $e] = ocCorps(3, ['lignes' => [['idProduit' => 12, 'nom' => 'A', 'qte' => 7, 'pu' => 2, 'remiseValeur' => 0.15, 'remiseType' => 2], ['idProduit' => 15, 'nom' => 'B', 'qte' => 3, 'pu' => 2, 'remiseValeur' => 100, 'remiseType' => 1], ['idProduit' => 16, 'nom' => 'C', 'qte' => 4, 'pu' => 5, 'remiseValeur' => null, 'remiseMontant' => 1.5]]], false);
verifie('€ par pièce : 7 × 0,15 € = 1,05 € ; jamais plus que la ligne (100 % → 0) ; une remise sans valeur garde son montant', $e === null
    && $c['products'][0]['discount_amount'] === 1.05 && $c['products'][0]['final_total_price'] === 12.95
    && $c['products'][1]['discount_amount'] === 6.0 && $c['products'][1]['final_total_price'] === 0.0
    && $c['products'][2]['discount_amount'] === 1.5 && $c['products'][2]['final_total_price'] === 18.5 && !isset($c['products'][2]['discount_value']), json_encode($c['products'] ?? $e));
verifie('au centime comme JavaScript (toFixed) : 0,285 → 0,28 ; 0,125 → 0,13 ; 1,005 → 1,00 ; 2,50 € à 5 % → 0,13 €', ocCentimes(0.285) === 0.28 && ocCentimes(0.125) === 0.13 && ocCentimes(1.005) === 1.0 && ocRemiseLigne(1, 2.5, 5, 1, 0)[0] === 0.13);

echo "Audit fonctionnel du 04/12/2026 : Différent et Confort (Clients 2 à 9)\n";
// 2 et 3 — l'Analyse B2B sans le compte du magasin : 8 s au plus avec le consultant, pas d'admin après un consultant muet,
// et « TF Buddy ne répond pas » plutôt que « n'ont pas accès ».
remettre(null);
PanelApi::$rep['GET /panel/shops/3/b2b/dashboard?year=2026&month=11'] = [0, null];
$_GET = ['shop' => '3', 'annee' => '2026', 'mois' => '11'];
$a = ep_clients_analyse();
verifie('le tableau de bord B2B muet : le consultant à 8 s, l’admin pas essayé', (PanelApi::$delais['/panel/shops/3/b2b/dashboard?year=2026&month=11'] ?? null) === PCL_DELAI_COCKPIT_PANEL && ErpApi::$vus === [], json_encode([PanelApi::$delais, ErpApi::$vus]));
verifie('le texte : « TF Buddy ne répond pas », pas un refus de droit', str_starts_with($a['panel']['texte'] ?? '', 'TF Buddy ne répond pas pour le tableau de bord B2B') && ($a['panel']['refus'] ?? null) === false && !empty($a['panel']['injoignable']), json_encode($a['panel'] ?? $a));
remettre(null);
PanelApi::$rep['GET /panel/shops/3/b2b/dashboard?year=2026&month=11'] = [403, ['error' => 'FORBIDDEN']];
$a = (function () { $_GET = ['shop' => '3', 'annee' => '2026', 'mois' => '11']; return ep_clients_analyse(); })();
verifie('un refus reste un refus (le texte d’avant, l’admin essayé)', str_contains($a['panel']['texte'] ?? '', 'n’ont pas accès') && ($a['panel']['refus'] ?? null) === true && ErpApi::$vus !== [], json_encode($a['panel'] ?? $a));
remettre(null);
PanelApi::$rep['GET /panel/shops/3/autre'] = [0, null];
$r = pclTf('GET', '/panel/shops/3/autre');
verifie('sans le délai court (les autres modules, tfaAppel) : 25 s et l’admin essayé, comme avant', (PanelApi::$delais['/panel/shops/3/autre'] ?? null) === 25 && ErpApi::$vus === ['GET /panel/shops/3/autre'], json_encode([PanelApi::$delais, ErpApi::$vus]));
verifie('pclRefusDit : un 403 dit le droit, un code 0 dit l’absence de réponse', str_contains(pclRefusDit(['code' => 403, 'corps' => null, 'refus' => true], 'X')['texte'], 'n’ont pas accès')
    && pclRefusDit(['code' => 0, 'corps' => null, 'refus' => false], 'X')['texte'] === 'TF Buddy ne répond pas pour X : réessayez dans un moment.'
    && str_contains(pclRefusDit(['code' => 0, 'corps' => null, 'refus' => false, 'magasinExpire' => true], 'X')['texte'], 'a expiré'));

// 4 — la liste du panel (sans Peppol) prend « mal écrit » de la liste de base, comme la fiche.
remettre(null);
$riche = fn (int $id) => ['id' => $id, 'company_name' => 'Société ' . $id] + $ent;
PanelApi::$rep['GET /panel/shops/3/b2b/clients?type=b2b&with_profile=1&limit=1000&offset=0'] = [200, [$riche(800), $riche(801), $riche(802)]];
PanelApi::$rep['GET /shops/3/clients?type=b2b'] = [200, [['id' => 800, 'is_b2b' => 1, 'peppol_identifier' => '0208:12345'] + $ent, ['id' => 801, 'is_b2b' => 1, 'peppol_identifier' => null] + $ent, ['id' => 802, 'is_b2b' => 1, 'peppol_identifier' => '0208:0412338901'] + $ent]];
$_GET = ['shop' => '3'];
$l = ep_clients_entreprises();
$mq = array_column($l['entreprises'] ?? [], 'manques', 'id');
verifie('liste du panel : le mal écrit compté, l’absent et le bon non ; « incomplètes » suit', ($l['source'] ?? '') === 'panel' && $mq === [800 => ['peppol_forme'], 801 => [], 802 => []] && $l['incompletes'] === 1, json_encode([$mq, $l['incompletes'] ?? null]));
remettre(null);
PanelApi::$rep['GET /panel/shops/3/b2b/clients?type=b2b&with_profile=1&limit=1000&offset=0'] = [200, [$riche(800) + ['peppol_identifier' => '']]];
$_GET = ['shop' => '3'];
$l = ep_clients_entreprises();
verifie('une liste du panel qui porte Peppol : la liste de base n’est pas lue', ($l['entreprises'][0]['manques'] ?? null) === [] && !in_array('GET /shops/3/clients?type=b2b', PanelApi::$vus, true), json_encode(PanelApi::$vus));

// 6 — l'éditeur du bureau : TVA, nom et e-mail du contact attendus ; le contact part toujours.
$ed = fn (array $o, $k) => pclCorpsBureau('PATCH', '/40/editor', ['office' => $o + ['name' => 'Bureau', 'billing_mode' => 'company'], 'contact' => $k]);
verifie('sans TVA, sans contact, contact sans nom ou sans e-mail : refusés', leve(fn () => $ed(['tax_number' => ''], ['name' => 'Anne', 'email' => 'anne@exemple.test']))
    && leve(fn () => $ed(['tax_number' => 'BE0412338901'], null)) && leve(fn () => $ed(['tax_number' => 'BE0412338901'], ['name' => '', 'email' => 'anne@exemple.test']))
    && leve(fn () => $ed(['tax_number' => 'BE0412338901'], ['name' => 'Anne', 'email' => ''])));
verifie('un nouveau contact (sans id) part, comme au panel', $ed(['tax_number' => 'BE0412338901'], ['name' => 'Anne', 'email' => 'anne@exemple.test'])['contact'] === ['id' => null, 'name' => 'Anne', 'email' => 'anne@exemple.test', 'phone' => '']);
// 7 — un contact du bureau a un e-mail.
verifie('un contact ajouté sans e-mail, ou vidé : refusé ; modifié sans toucher l’e-mail : passe', leve(fn () => pclCorpsBureau('POST', '/40/contacts', ['name' => 'Accueil']))
    && leve(fn () => pclCorpsBureau('PATCH', '/40/contacts/21', ['email' => ' ']))
    && pclCorpsBureau('PATCH', '/40/contacts/21', ['phone' => '071 00 00 00']) === ['phone' => '071 00 00 00']
    && pclCorpsBureau('POST', '/40/contacts', ['name' => 'Accueil', 'email' => 'accueil@exemple.test']) === ['name' => 'Accueil', 'email' => 'accueil@exemple.test']);

// 8 — le corps d'une offre : null pour un retrait créé ; type, valeur et montant sur chaque ligne ; le type 0 lu en €.
[$c, $e] = ocCorps(3, ['nom' => 'Lunch', 'retrait' => true, 'livraison' => ['rue' => 'Rue X', 'frais' => 12]], true);
verifie('un retrait créé : adresse et frais null, comme OfferService::insert', $e === null && $c['in_store_pickup'] === 1 && $c['delivery_street'] === null && $c['delivery_zip'] === null && $c['delivery_city'] === null && $c['delivery_cost'] === null, json_encode($c));
[$c, $e] = ocCorps(3, ['retrait' => true, 'livraison' => ['rue' => 'Rue X']], false);
verifie('un retrait modifié : vide et 0, comme avant (null sur PATCH pas essayé)', $e === null && $c['delivery_street'] === '' && $c['delivery_cost'] === 0.0, json_encode($c));
[$c, $e] = ocCorps(3, ['lignes' => [['idProduit' => 12, 'nom' => 'Sandwich', 'qte' => 10, 'pu' => 4.5, 'remiseValeur' => null, 'remiseType' => null]]], false);
verifie('une ligne sans remise : type 1, valeur 0, montant 0, comme le panel', $e === null && $c['products'][0]['id_discount_type'] === 1 && $c['products'][0]['discount_value'] === 0.0 && $c['products'][0]['discount_amount'] === 0.0 && $c['products'][0]['final_total_price'] === 45.0, json_encode($c['products'] ?? $e));
$n = ocNormaliser(['id' => 70, 'products' => [['id_product' => 1, 'quantity' => 50, 'unit_price' => 2.5, 'id_discount_type' => 0, 'discount_value' => 0.5, 'discount_amount' => 25],
    ['id_product' => 2, 'quantity' => 1, 'unit_price' => 2, 'id_discount_type' => '1', 'discount_value' => 0, 'discount_amount' => 0], ['id_product' => 3, 'quantity' => 1, 'unit_price' => 2]]]);
verifie('relue : type 0 de TF Buddy = € par pièce (2), 1 = %, absent = rien', array_column($n['lignes'], 'remiseType') === [2, 1, null], json_encode(array_column($n['lignes'], 'remiseType')));
$l0 = $n['lignes'][0];
[$c, $e] = ocCorps(3, ['lignes' => [$l0]], false);
verifie('réenregistrée : 50 × 0,50 € = 25 € (avant : 0,5 % → 0,63 €)', $e === null && $c['products'][0]['discount_amount'] === 25.0 && $c['products'][0]['id_discount_type'] === 2, json_encode($c['products'] ?? $e));

echo "Audit complet du 05/12/2026, part 6 : passer en entreprise, les offres\n";
// B1 : le différé et la remise d'un particulier qui passe en entreprise, par la route du panel, avec le compte du magasin seul.
$part = [200, ['client' => ['id' => 21, 'id_main_shop' => 3, 'is_b2b' => 0, 'name' => 'Isabelle', 'surname' => 'Bertrand', 'personal_discount_percent' => 0, 'can_deferral' => 0], 'profile' => null]];
$conv = ['tax_number' => 'BE 0123.456.789', 'company_name' => 'Bertrand Traiteur SRL'];
remettre();
PanelApi::$rep['GET /shops/3/clients/21'] = $part;
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'entreprise', 'id' => 21, 'champs' => $conv + ['differe' => true, 'remise' => '120']];
$r = wr_clients_client();
verifie('B1 : une remise de 120 % est refusée (422), plus ramenée à 100 ; rien n’est envoyé', http_response_code() === 422 && str_contains($r['error'] ?? '', '0 à 100') && PanelApi::$corps === [] && ErpApi::$vus === [], json_encode([$r, PanelApi::$vus]));
remettre();
PanelApi::$rep['GET /shops/3/clients/21'] = $part;
PanelApi::$repMagasin['PATCH /clients/21'] = [200, ['success' => true]];
PanelApi::$repMagasin['PATCH /panel/shops/3/b2b/clients/21'] = [200, ['success' => true]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'entreprise', 'id' => 21, 'champs' => $conv + ['differe' => true, 'delai' => '30', 'remise' => '5']];
$r = wr_clients_client();
$c = PanelApi::$corps['magasin PATCH /clients/21'] ?? [];
verifie('B1 : la fiche passe en entreprise, puis différé et remise par /panel/shops/3/b2b/clients/21, le compte du magasin ; ni délai ni conditions sur /clients/21', ($r['ok'] ?? false)
    && $c['is_b2b'] === 1 && !array_key_exists('can_deferral', $c) && !array_key_exists('payment_terms', $c) && !array_key_exists('personal_discount_percent', $c)
    && (PanelApi::$corps['magasin PATCH /panel/shops/3/b2b/clients/21'] ?? null) === ['can_deferral' => 1, 'personal_discount_percent' => 5.0] && ErpApi::$vus === [], json_encode([$r, PanelApi::$corps]));
remettre(null);
PanelApi::$rep['GET /shops/3/clients/21'] = $part;
PanelApi::$rep['PATCH /clients/21'] = [200, ['success' => true]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'entreprise', 'id' => 21, 'champs' => $conv + ['differe' => true, 'remise' => '0']];
$r = wr_clients_client();
verifie('B1 : le différé sans le compte du magasin, refusé avant toute écriture (le consultant n’essaie pas)', http_response_code() === 403 && PanelApi::$corps === [] && ErpApi::$vus === [], json_encode([$r, PanelApi::$vus]));
remettre(null);
PanelApi::$rep['GET /shops/3/clients/21'] = $part;
PanelApi::$rep['PATCH /clients/21'] = [200, ['success' => true]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'entreprise', 'id' => 21, 'champs' => $conv + ['differe' => false, 'remise' => '0']];
$r = wr_clients_client();
verifie('B1 : sans condition changée, le passage seul part comme avant (un PATCH)', ($r['ok'] ?? false) && array_keys(PanelApi::$corps) === ['PATCH /clients/21'] && PanelApi::$corps['PATCH /clients/21']['is_b2b'] === 1, json_encode([$r, PanelApi::$corps]));
remettre();
PanelApi::$rep['GET /shops/3/clients/21'] = $part;
PanelApi::$repMagasin['PATCH /clients/21'] = [200, ['success' => true]];
PanelApi::$repMagasin['PATCH /panel/shops/3/b2b/clients/21'] = [0, null];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'entreprise', 'id' => 21, 'champs' => $conv + ['differe' => true]];
$r = wr_clients_client();
verifie('B1 : la route du panel sans réponse : 504 incertain, jamais rejouée, le passage dit fait', http_response_code() === 504 && !empty($r['incertain']) && str_contains($r['error'] ?? '', 'passée en entreprise')
    && count(array_filter(PanelApi::$vus, fn ($v) => str_contains($v, 'PATCH /panel/'))) === 1 && ErpApi::$vus === [], json_encode([$r, PanelApi::$vus]));

// B9 : une offre inconnue de TF Buddy.
remettre();
verifie('B9 : une offre que TF Buddy ne connaît pas : 404 « n’existe plus », plus 502', ocMienne(3, 999) === [null, 404, 'cette offre n’existe plus dans TF Buddy']);
// B6, B7 : une offre de ce magasin, avec un client.
$offre = [200, ['id' => 412, 'id_shop' => 3, 'name' => 'Séminaire fictif', 'id_client' => 801, 'client' => ['id' => 801, 'is_b2b' => 1, 'company_name' => 'Exemple SRL'], 'status' => 0, 'active' => 1,
    'products' => [['id_product' => 12, 'product_name' => 'Sandwich', 'quantity' => 10, 'unit_price' => 4.5, 'id_discount_type' => 1, 'discount_value' => 0, 'discount_amount' => 0, 'final_total_price' => 45]]]];
remettre();
ErpApi::$rep['GET /offers/412?include=products,client'] = $offre;
ErpApi::$rep['PATCH /offers/412'] = [200, ['success' => true]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'modifier', 'id' => 412, 'offre' => ['nom' => 'Séminaire fictif', 'clientId' => null]];
$r = wr_offres_client();
verifie('B6 : le client d’une offre ne se retire pas (422 dit), rien n’est envoyé', http_response_code() === 422 && str_contains($r['error'] ?? '', 'ne se retire pas') && !in_array('PATCH /offers/412', ErpApi::$vus, true), json_encode([$r, ErpApi::$vus]));
remettre();
ErpApi::$rep['GET /offers/412?include=products,client'] = $offre;
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'convertir', 'id' => 412, 'retrait' => '2026-12-12T10:00', 'employe' => 57];
$r = wr_offres_client();
verifie('B7 : la liste des employés ne se lit pas : 503, la conversion ne part pas', http_response_code() === 503 && str_contains($r['error'] ?? '', 'employés') && !in_array('POST /offers/412/convert-to-order', ErpApi::$vus, true), json_encode([$r, ErpApi::$vus]));
// B8 : une remise hors limites.
$ligneR = static fn ($v, $t) => ['lignes' => [['idProduit' => 12, 'nom' => 'Sandwich', 'qte' => 3, 'pu' => 5, 'remiseValeur' => $v, 'remiseType' => $t]]];
verifie('B8 : 150 %, une remise négative, 6 € sur une pièce de 5 € : refusés ; 100 % et 5 € passent', ocCorps(3, $ligneR(150, 1), false)[1] === 'la remise de « Sandwich » : de 0 à 100 %'
    && ocCorps(3, $ligneR(-1, 1), false)[1] !== null && ocCorps(3, $ligneR(6, 2), false)[1] === 'la remise de « Sandwich » : de 0 € au prix d’une pièce'
    && ocCorps(3, $ligneR(100, 1), false)[1] === null && ocCorps(3, $ligneR(5, 2), false)[1] === null);

echo "Les écrans Clients, Bureaux, Offres, le questionnaire (lecture du code, 05/12/2026, audit complet, part 6)\n";
$cj = (string) file_get_contents(__DIR__ . '/../public/dashboard/clients.js');
$oj = (string) file_get_contents(__DIR__ . '/../public/dashboard/offres.js');
$oc = (string) file_get_contents(__DIR__ . '/../public/dashboard/offres.css');
$cc = (string) file_get_contents(__DIR__ . '/../public/dashboard/clients.css');
$bj = (string) file_get_contents(__DIR__ . '/../public/bureau/bureau.js');
$bc = (string) file_get_contents(__DIR__ . '/../public/bureau/bureau.css');
verifie('B1 : « Passer en entreprise » n’a plus de délai de paiement', !str_contains($cj, "champ('delai', 'Délai de paiement (jours)'"));
verifie('B2 : valider une demande lit les champs avant le rendu', (bool) preg_match('/const corpsV = \{ id: B\.devSel, nom: v2\(.#pcl-dv-nom.\)[^\n]*\n\s*B\.devF = corpsV; B\.devBusy = true; B\.devMsg = null; rendre\(\);\n\s*envoyer\(.\/dashboard\/bureaux-dev\/valider., corpsV\)/', $cj));
verifie('B5 : la liste des entreprises dit le compte qui l’a lue', str_contains($cj, "consultant: 'consultant', admin: 'admin' }[d.compte]"));
verifie('A1, A2 : valider et « Créer le bureau » demandent le compte du magasin connecté', str_contains($cj, 'const connecte = tfbEtat().connecte;') && str_contains($cj, 'const peut = tfbEtat().connecte, creer'));
verifie('D3 : plus de chip ni de tag-warn dans Clients et Bureaux', !preg_match('/\bchip chip--|tag-warn|class="chip"/', $cj) && str_contains($cc, '.pcl-et-ok {'));
verifie('D4 : ni 500 ni 600 dans clients.css', !preg_match('/font-weight:\s*[56]00/', $cc));
verifie('D1 : l’état d’une offre sans fond teinté', !preg_match('/\.of-etat[^{]*\{[^}]*background/', $oc));
verifie('B6, B8 : le client retiré et la remise hors limites sont refusés à l’écran', str_contains($oj, 'f.clientDepart && !f.client') && str_contains($oj, 'function remiseHors(l)'));
verifie('A4, D6 : les choix du questionnaire disent leur état ; plus de pilule', substr_count($bj, 'aria-pressed="${') === 5 && !str_contains($bc, '.puces button { padding: 8px 12px; border-radius: 999px'));

echo "\n" . ($ko === 0 ? "OK — $ok vérifications" : "ÉCHEC — $ko sur " . ($ok + $ko)) . "\n";
exit($ko === 0 ? 0 : 1);
