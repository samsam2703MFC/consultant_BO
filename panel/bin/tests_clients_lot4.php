#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des écritures, sans en-têtes déjà partis

/**
 * Tests du lot 4 de la reprise de l'audit B (le confort ; 04/12/2026 ; panel/docs/audit-reprise-2026-12-04/B-clients.md,
 * points 16, 17, 19, 20, 22, 23) — sans base, sans réseau.
 *
 *   php panel/bin/tests_clients_lot4.php
 *
 * La recherche par téléphone et e-mail, la note du profil et les seuils de la récurrence dans la liste, le classement
 * (dictionnaires, attributs ; écrit avec le compte du magasin seul, numéros contrôlés, l'incertain jamais rejoué), « Reprendre
 * de VIES » (vies-fetch), le seuil des transactions B2B, l'aperçu d'une commande (refusé pour un autre magasin ou un autre
 * client), le ticket d'une commande. Les formes sont celles de TF Buddy (dépôt ThaiZu/tfb-panel : ClientAttributesController,
 * B2bClientsController::viesFetch, GlobalParamsController, ClientOrdersController::show).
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
    public static function config(): array { return ['base' => 'https://tfb.test/api/v1']; }
    public static function configured(): bool { return true; }
    private static function rep(string $k): array { if (self::$jetonImpose !== null) { self::$vus[] = 'magasin ' . $k; return self::$repMagasin[$k] ?? [401, ['error' => 'PANEL_SESSION_EXPIRED']]; } self::$vus[] = $k; return self::$rep[$k] ?? [404, ['description' => 'NOT_FOUND']]; }
    public static function sondeGet(string $p, int $t = 12): array { $r = self::rep('GET ' . $p); return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { self::$corps[(self::$jetonImpose !== null ? 'magasin ' : '') . $m . ' ' . $p] = $b; $r = self::rep($m . ' ' . $p); return ['code' => $r[0], 'data' => $r[1], 'erreur' => null]; }
}
/** Le compte admin : il ne répond à rien (une écriture du magasin ne doit jamais l'essayer). */
final class ErpApi
{
    public static array $vus = [];
    public static function disponible(): bool { return true; }
    public static function sondeGet(string $p): array { self::$vus[] = 'GET ' . $p; return ['code' => 404, 'corps' => ['description' => 'NOT_FOUND'], 'erreur' => null]; }
    public static function ecrire(string $m, string $p, ?array $b = null): array { self::$vus[] = $m . ' ' . $p; return ['code' => 404, 'corps' => ['description' => 'NOT_FOUND'], 'erreur' => null]; }
}
$GLOBALS['corpsTest'] = [];
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corpsTest']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void { $GLOBALS['journal'][] = $m; }

require __DIR__ . '/../src/tfb_magasin.php';
require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/boutique_tfb.php';   // btqBonMagasin (chargé après clients_panel.php, comme au routeur)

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
    PanelApi::$rep = []; PanelApi::$repMagasin = []; PanelApi::$vus = []; PanelApi::$corps = []; PanelApi::$jetonImpose = null; ErpApi::$vus = [];
    $GLOBALS['pclGarde'] = []; $GLOBALS['journal'] = []; $_GET = []; $GLOBALS['corpsTest'] = [];
    if ($shopJeton === null) { unset($_SERVER['HTTP_X_TFB_JETON']); } else { $_SERVER['HTTP_X_TFB_JETON'] = jeton($shopJeton); }
    http_response_code(200);
}
function ecrit(string $k): bool { return array_key_exists($k, PanelApi::$corps); }

// Les formes de TF Buddy (fictives) : la fiche, les dictionnaires et les attributs de ClientAttributesController.
$fiche800 = [200, ['client' => ['id' => 800, 'id_main_shop' => 3, 'is_b2b' => 1, 'company_name' => 'Hainaut Assurances SA', 'tax_number' => 'BE0412338901', 'street' => 'bd Tirou', 'street_number' => '45', 'zip' => '6040', 'city' => 'Charleroi',
    'phone' => '+32 71 20 11 30', 'email' => 'compta@exemple.be', 'peppol_identifier' => '0208:0412338901'], 'profile' => ['score' => 'A', 'notes' => 'Commande groupée le vendredi.']]];
$dicos = [200, ['success' => true, 'data' => ['types' => [['id' => 1, 'name' => 'PME'], ['id' => 2, 'name' => 'Grande entreprise']], 'sectors' => [['id' => 3, 'name' => 'Assurances et finance'], ['id' => 4, 'name' => 'Industrie']],
    'interests' => [['id' => 1, 'name' => 'Lunch d’équipe'], ['id' => 4, 'name' => 'Cadeaux de fin d’année']], 'departments' => [['id' => 2, 'name' => 'Ressources humaines'], ['id' => 5, 'name' => 'Direction']]]]];
$attrs = [200, ['success' => true, 'data' => ['id_b2b_client_type' => 2, 'id_b2b_client_sector' => 3, 'interest_ids' => [1, 4], 'department_ids' => ['2']]]];

echo "La liste : chercher par téléphone et e-mail (audit B 19)\n";
verifie('l’e-mail en minuscules et les chiffres du téléphone', pclCherche(['email' => 'Compta@Hainaut.BE', 'phone' => '+32 71 24 11 30']) === 'compta@hainaut.be 3271241130');
verifie('rien : vide', pclCherche([]) === '');

echo "Le classement (audit B 16) : lecture\n";
remettre();
PanelApi::$repMagasin['GET /panel/shops/3/b2b/dictionaries'] = $dicos;
PanelApi::$repMagasin['GET /panel/shops/3/b2b/clients/800/attributes'] = $attrs;
$A = pclAttributs(3, 800);
verifie('les dictionnaires en {id, nom}, le choix en numéros', ($A['ok'] ?? false) && $A['types'][1] === ['id' => 2, 'nom' => 'Grande entreprise'] && $A['choix'] === ['type' => 2, 'secteur' => 3, 'interets' => [1, 4], 'departements' => [2]], json_encode($A));
remettre(null);
PanelApi::$rep['GET /panel/shops/3/b2b/dictionaries'] = [403, ['error' => 'FORBIDDEN']];
$A = pclAttributs(3, 800);
verifie('refusé : ok false et un motif, pas de classement inventé', ($A['ok'] ?? true) === false && ($A['motif'] ?? '') !== '' && !isset($A['types']), json_encode($A));
remettre();
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$repMagasin['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$repMagasin['GET /panel/shops/3/b2b/dictionaries'] = $dicos;
PanelApi::$repMagasin['GET /panel/shops/3/b2b/clients/800/attributes'] = $attrs;
PanelApi::$repMagasin['GET /panel/shops/3/b2b/clients/800/orders?limit=20'] = [200, ['orders_12m' => 3, 'recent' => [['id' => 5398, 'date' => '2026-12-03 11:30:00', 'amount' => '113.40', 'id_order_status' => 3, 'id_transaction' => 88001, 'ticket_key' => 'T-3-2610']]]];
$_GET = ['shop' => '3', 'id' => '800'];
$f = ep_clients_fiche();
verifie('la fiche porte le classement et la note du profil', ($f['attributs']['ok'] ?? false) && ($f['profil']['notes'] ?? '') === 'Commande groupée le vendredi.', json_encode([$f['attributs'] ?? null, $f['profil'] ?? null]));
verifie('une commande récente porte son ticket (pour Caisse › Tickets)', ($f['commandes'][0]['transaction'] ?? null) === 88001 && $f['commandes'][0]['ticket'] === 'T-3-2610', json_encode($f['commandes'] ?? null));

echo "Le classement : l'envoi contrôlé\n";
$D = ['types' => [['id' => 1], ['id' => 2]], 'secteurs' => [['id' => 3]], 'interets' => [['id' => 1], ['id' => 4]], 'departements' => [['id' => 2]]];
verifie('la forme du panel : id_b2b_client_type, id_b2b_client_sector, interest_ids, department_ids', pclAttributsCorps(['type' => '2', 'secteur' => '', 'interets' => ['4', 1, 4], 'departements' => []], $D)
    === ['id_b2b_client_type' => 2, 'id_b2b_client_sector' => null, 'interest_ids' => [4, 1], 'department_ids' => []]);
verifie('un numéro que TF Buddy ne connaît pas : refusé', leve(fn () => pclAttributsCorps(['type' => 9], $D)) && leve(fn () => pclAttributsCorps(['interets' => [1, 7]], $D)) && leve(fn () => pclAttributsCorps(['secteur' => 'abc'], $D)));
$corpsAttr = ['shop' => 3, 'action' => 'attributs', 'id' => 800, 'champs' => ['type' => '1', 'secteur' => '4', 'interets' => [1], 'departements' => [2, 5]]];
remettre();
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$repMagasin['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$repMagasin['GET /panel/shops/3/b2b/dictionaries'] = $dicos;
PanelApi::$repMagasin['GET /panel/shops/3/b2b/clients/800/attributes'] = $attrs;
PanelApi::$repMagasin['POST /panel/shops/3/b2b/clients/800/attributes'] = [200, ['success' => true]];
$GLOBALS['corpsTest'] = $corpsAttr;
$r = wr_clients_client();
verifie('un seul POST, par le compte du magasin', ($r['ok'] ?? false) && PanelApi::$corps === ['magasin POST /panel/shops/3/b2b/clients/800/attributes' => ['id_b2b_client_type' => 1, 'id_b2b_client_sector' => 4, 'interest_ids' => [1], 'department_ids' => [2, 5]]] && ErpApi::$vus === [], json_encode([$r, PanelApi::$corps]));
remettre();
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$repMagasin['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$repMagasin['GET /panel/shops/3/b2b/dictionaries'] = $dicos;
PanelApi::$repMagasin['GET /panel/shops/3/b2b/clients/800/attributes'] = $attrs;
$GLOBALS['corpsTest'] = ['champs' => ['interets' => [99]]] + $corpsAttr;
$r = wr_clients_client();
verifie('un centre d’intérêt inconnu : 422, rien n’est envoyé', http_response_code() === 422 && PanelApi::$corps === [], json_encode([$r, PanelApi::$corps]));
remettre(4);
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$rep['GET /panel/shops/3/b2b/dictionaries'] = $dicos;
PanelApi::$rep['GET /panel/shops/3/b2b/clients/800/attributes'] = $attrs;
$GLOBALS['corpsTest'] = $corpsAttr;
$r = wr_clients_client();
verifie('le jeton d’un autre magasin : refusé, rien n’est envoyé', http_response_code() === 403 && !ecrit('magasin POST /panel/shops/3/b2b/clients/800/attributes') && !ecrit('POST /panel/shops/3/b2b/clients/800/attributes'), json_encode([$r, PanelApi::$corps]));
remettre(null);
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$rep['GET /panel/shops/3/b2b/dictionaries'] = $dicos;
PanelApi::$rep['GET /panel/shops/3/b2b/clients/800/attributes'] = $attrs;
PanelApi::$rep['POST /panel/shops/3/b2b/clients/800/attributes'] = [200, ['success' => true]];
$GLOBALS['corpsTest'] = $corpsAttr;
$r = wr_clients_client();
verifie('sans compte du magasin : refusé, le compte du cockpit n’écrit pas', http_response_code() === 403 && PanelApi::$corps === [] && ErpApi::$vus === [], json_encode([$r, PanelApi::$corps]));
remettre();
PanelApi::$rep['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$repMagasin['GET /shops/3/clients/800'] = $fiche800;
PanelApi::$repMagasin['GET /panel/shops/3/b2b/dictionaries'] = $dicos;
PanelApi::$repMagasin['GET /panel/shops/3/b2b/clients/800/attributes'] = $attrs;
PanelApi::$repMagasin['POST /panel/shops/3/b2b/clients/800/attributes'] = [0, null];
$GLOBALS['corpsTest'] = $corpsAttr;
$r = wr_clients_client();
$n = count(array_filter(PanelApi::$vus, fn ($v) => str_contains($v, 'POST')));
verifie('sans réponse : 504 « incertain », jamais rejoué', http_response_code() === 504 && !empty($r['incertain']) && $n === 1 && ErpApi::$vus === [], json_encode([$r, PanelApi::$vus]));
remettre();
PanelApi::$rep['GET /shops/3/clients/21'] = [200, ['client' => ['id' => 21, 'id_main_shop' => 3, 'is_b2b' => 0, 'surname' => 'Bertrand'], 'profile' => null]];
PanelApi::$repMagasin['GET /shops/3/clients/21'] = PanelApi::$rep['GET /shops/3/clients/21'];
$GLOBALS['corpsTest'] = ['id' => 21] + $corpsAttr;
$r = wr_clients_client();
verifie('un particulier n’a pas de classement : 422', http_response_code() === 422 && PanelApi::$corps === [], json_encode($r));

echo "Reprendre de VIES (audit B 17)\n";
remettre();
PanelApi::$repMagasin['POST /panel/shops/3/b2b/clients/vies-fetch'] = [200, ['success' => true, 'data' => ['tax_number' => 'BE0412338901', 'company_name' => 'HAINAUT ASSURANCES SA', 'street' => 'Boulevard Pierre Mayence', 'street_number' => '1', 'city' => 'Charleroi', 'zip' => '6000', 'country' => 'BE']]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'tva' => 'be 0412.338.901', 'vies' => 1];
$r = wr_clients_tva();
verifie('la société et l’adresse de VIES, rien d’autre ; rien n’est écrit', ($r['trouve'] ?? false) && $r['societe'] === ['tax_number' => 'BE0412338901', 'company_name' => 'HAINAUT ASSURANCES SA', 'street' => 'Boulevard Pierre Mayence', 'street_number' => '1', 'city' => 'Charleroi', 'zip' => '6000']
    && array_keys(PanelApi::$corps) === ['magasin POST /panel/shops/3/b2b/clients/vies-fetch'] && PanelApi::$corps['magasin POST /panel/shops/3/b2b/clients/vies-fetch'] === ['vat_number' => 'BE0412338901'], json_encode([$r, PanelApi::$corps]));
remettre();
PanelApi::$repMagasin['POST /panel/shops/3/b2b/clients/vies-fetch'] = [200, ['success' => false, 'error' => 'VIES_INVALID']];
$GLOBALS['corpsTest'] = ['shop' => 3, 'tva' => 'BE0999999999', 'vies' => 1];
$r = wr_clients_tva();
verifie('un numéro que VIES ne connaît pas : introuvable, sans société', ($r['ok'] ?? false) && $r['trouve'] === false && $r['societe'] === [], json_encode($r));

echo "Le seuil d'une transaction B2B (audit B 23)\n";
remettre();
PanelApi::$rep['GET /admin/global-params/b2b_min_transaction_value'] = [200, ['success' => true, 'data' => ['key' => 'b2b_min_transaction_value', 'value' => '25.00']]];
verifie('{key, value} en texte : 25', pclSeuilB2b() === 25.0);
remettre();
PanelApi::$rep['GET /admin/global-params/b2b_min_transaction_value'] = [200, ['data' => ['key' => 'b2b_min_transaction_value', 'value' => '0']]];
verifie('0 ou refusé : pas de seuil', pclSeuilB2b() === null);
remettre(null);
verifie('refusé partout : pas de seuil', pclSeuilB2b() === null);

echo "L'aperçu d'une commande (audit B 20)\n";
$cmd = ['id' => 5395, 'id_shop' => 3, 'id_client' => 800, 'client' => ['id' => 800, 'company_name' => 'Hainaut Assurances SA', 'phone' => '+32 71 20 11 30'], 'pick_up_datetime' => '2026-11-28 11:30:00', 'total_order_value' => '113.40',
    'comment' => 'Livrer à l’accueil.', 'id_order_status' => 3, 'id_transaction' => 88001, 'products' => [['product_name' => 'Baguette Tradition', 'quantity' => '6.000', 'unit_gross_price' => '2.50', 'item_discount_value' => '0.00', 'total_gross_value_after_discount' => '15.00']]];
remettre();
PanelApi::$rep['GET /client-orders/5395?include=products'] = [200, ['success' => true, 'data' => $cmd]];
$_GET = ['shop' => '3', 'client' => '800', 'id' => '5395'];
$c = ep_clients_commande();
verifie('retrait, montant, commentaire, produits, ticket ; ni téléphone ni client', ($c['ok'] ?? false) && $c['retrait'] === '2026-11-28 11:30' && $c['montant'] === 113.4 && $c['commentaire'] === 'Livrer à l’accueil.' && $c['transaction'] === 88001
    && $c['lignes'] === [['nom' => 'Baguette Tradition', 'portion' => null, 'quantite' => 6.0, 'prix' => 2.5, 'remise' => 0.0, 'montant' => 15.0]] && !str_contains(json_encode($c), '71 20'), json_encode($c));
remettre();
PanelApi::$rep['GET /client-orders/5395?include=products'] = [200, ['data' => ['id_shop' => 4] + $cmd]];
$_GET = ['shop' => '3', 'client' => '800', 'id' => '5395'];
$c = ep_clients_commande();
verifie('la commande d’un autre magasin : 404, rien n’est montré', http_response_code() === 404 && !isset($c['lignes']), json_encode($c));
remettre();
PanelApi::$rep['GET /client-orders/5395?include=products'] = [200, ['data' => $cmd]];
$_GET = ['shop' => '3', 'client' => '801', 'id' => '5395'];
$c = ep_clients_commande();
verifie('la commande d’un autre client : 404', http_response_code() === 404 && !isset($c['lignes']), json_encode($c));
remettre();
$_GET = ['shop' => '3', 'id' => '5395'];
$c = ep_clients_commande();
verifie('sans client : 400, TF Buddy n’est pas appelé', http_response_code() === 400 && PanelApi::$vus === []);

echo "\n" . ($ko === 0 ? "OK — $ok vérifications" : "ÉCHEC — $ko sur " . ($ok + $ko)) . "\n";
exit($ko === 0 ? 0 : 1);
