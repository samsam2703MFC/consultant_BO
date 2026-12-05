#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des écritures, sans en-têtes déjà partis

/**
 * Tests de Vendre › Clients (panel/src/clients_panel.php) — sans base, sans réseau.
 *
 *   php panel/bin/tests_clients.php
 *
 * Les champs secrets retirés, le nom et le téléphone d'un client, ce qui manque à une entreprise, la recherche, le crédit,
 * le relevé des tickets pro réuni par mois et par client (cycle d'achat), les six chiffres de l'analyse, la liste
 * blanche des bureaux, le refus d'accès de TF Buddy, et le relais : le compte consultant, puis le compte admin.
 */

// --- doublures -----------------------------------------------------------------------
final class Db
{
    public static array $exec = [];
    public static array $lignes = [];
    public static function rows(string $sql, array $a = []): array { foreach (self::$lignes as $motif => $L) { if (str_contains($sql, $motif)) { return $L; } } return []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static ?string $refuse = null;   // une requête qui échoue (05/12/2026, audit complet, part 6, A3)
    public static function exec(string $sql, array $a = []): int { if (self::$refuse !== null && str_contains($sql, self::$refuse)) { throw new RuntimeException('base indisponible'); } self::$exec[] = [$sql, $a]; return 1; }
}
/** Le compte consultant : des réponses toutes faites, par chemin. */
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static array $rep = [];
    public static array $repMagasin = [];
    public static function config(): array { return ['base' => 'https://tfb.test/api/v1']; }
    public static array $vus = [];
    public static function configured(): bool { return true; }
    /** Avec un jeton imposé (le magasin), les réponses de $repMagasin ; sinon celles du consultant. */
    private static function rep(string $k): array { if (self::$jetonImpose !== null) { self::$vus[] = 'magasin ' . $k; return self::$repMagasin[$k] ?? [401, ['error' => 'PANEL_SESSION_EXPIRED']]; } self::$vus[] = $k; return self::$rep[$k] ?? [404, ['description' => 'ORDER_NOT_FOUND']]; }
    public static function sondeGet(string $p, int $t = 12): array { $r = self::rep('GET ' . $p); return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null]; }
    public static array $corps = [];
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { self::$corps[$m . ' ' . $p] = $b; $r = self::rep($m . ' ' . $p); return ['code' => $r[0], 'data' => $r[1], 'erreur' => null]; }
}
/** Le compte admin. */
final class ErpApi
{
    public static array $rep = [];
    public static array $vus = [];
    public static array $corps = [];
    public static function disponible(): bool { return true; }
    public static function sondeGet(string $p): array { self::$vus[] = 'GET ' . $p; $r = self::$rep['GET ' . $p] ?? [404, ['description' => 'ORDER_NOT_FOUND']]; return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null]; }
    public static function ecrire(string $m, string $p, ?array $b = null): array { self::$vus[] = $m . ' ' . $p; self::$corps[$m . ' ' . $p] = $b; $r = self::$rep[$m . ' ' . $p] ?? [404, ['description' => 'ORDER_NOT_FOUND']]; return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null]; }
}
$GLOBALS['corpsTest'] = [];
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['reglagesTest'][$k] ?? $d; }
function body(): array { return $GLOBALS['corpsTest']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}

require __DIR__ . '/../src/tfb_magasin.php';
require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/clients_nettoyage.php';
require __DIR__ . '/../src/boutique_tfb.php';   // btqBonMagasin : le compte du magasin, et le bon (chargé après clients_panel.php, comme au routeur)

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function remettre(): void { PanelApi::$corps = []; Db::$lignes = []; PanelApi::$rep = []; PanelApi::$repMagasin = []; PanelApi::$jetonImpose = null; unset($_SERVER['HTTP_X_TFB_JETON']); PanelApi::$vus = []; ErpApi::$rep = []; ErpApi::$vus = []; ErpApi::$corps = []; $GLOBALS['pclGarde'] = []; Db::$exec = []; }

echo "Les champs secrets\n";
$p = pclPropre(['id' => 4, 'password_hash' => 'x', 'name' => 'A', 'api_key' => 'k', 'pin' => '1234', 'pinned' => true, 'profile' => ['refresh_token' => 'r', 'score' => 'A'], 'iban' => 'BE1', 'l' => [['access_token' => 't', 'v' => 1]]]);
verifie('le hachage, la clé, le PIN, l’IBAN et les jetons ne sortent pas', !isset($p['password_hash']) && !isset($p['api_key']) && !isset($p['pin']) && !isset($p['iban']) && !isset($p['profile']['refresh_token']) && !isset($p['l'][0]['access_token']));
verifie('le reste sort, à toute profondeur (« pinned » n’est pas un PIN)', $p['id'] === 4 && $p['name'] === 'A' && $p['pinned'] === true && $p['profile']['score'] === 'A' && $p['l'][0]['v'] === 1);

echo "Le nom, le téléphone, ce qui manque\n";
verifie('une entreprise : sa société', pclNom(['is_b2b' => 1, 'company_name' => 'Techni-Sol SRL', 'name' => 'Jean']) === 'Techni-Sol SRL');
verifie('un particulier : prénom et nom', pclNom(['is_b2b' => 0, 'name' => 'Isabelle', 'surname' => 'Bertrand']) === 'Isabelle Bertrand');
verifie('ni l’un ni l’autre : son numéro', pclNom(['id' => 9]) === 'client n° 9');
verifie('le téléphone en partie', pclMasqueTel('+32 471 23 45 18') === '+32 4•• •• •• 18' && pclMasqueTel('0498 11 22 07') === '049•• •• •• 07', pclMasqueTel('+32 471 23 45 18'));
verifie('un numéro trop court ne se montre pas', pclMasqueTel('123') === '••' && pclMasqueTel('') === '');
verifie('une entreprise complète', pclManques(['company_name' => 'X', 'street' => 'Rue', 'street_number' => '1', 'zip' => '6041', 'city' => 'Gosselies', 'tax_number' => 'BE0412338901', 'phone' => '1']) === []);
verifie('sans TVA, sans numéro ni code postal ni ville, sans contact (04/12/2026 : chaque morceau de l’adresse)', pclManques(['company_name' => 'X', 'street' => 'Rue 1']) === ['numero', 'cp', 'ville', 'tva', 'contact']);
verifie('un e-mail suffit comme contact', !in_array('contact', pclManques(['email' => 'a@b.be']), true));

echo "La recherche des particuliers\n";
$L = array_map('pclCourt', [
    ['id' => 1, 'is_b2b' => 0, 'name' => 'Isabelle', 'surname' => 'Bertrand', 'phone' => '+32 471 23 45 18', 'email' => 'isa@exemple.be', 'personal_discount_percent' => 5, 'create_timestamp' => '2024-03-01 10:00:00'],
    ['id' => 2, 'is_b2b' => 0, 'name' => 'Marc', 'surname' => 'Gilles', 'phone' => '0498 11 22 07', 'create_timestamp' => '2026-11-20 09:00:00'],
    ['id' => 3, 'is_b2b' => 0, 'name' => 'Sophie', 'surname' => 'Bertrand', 'phone' => '+32 485 00 00 52', 'city' => 'Gosselies', 'create_timestamp' => '2025-06-01 09:00:00'],
]);
verifie('par le nom, chaque mot', array_column(pclChercher($L, 'bertrand'), 'id') === [1, 3] && array_column(pclChercher($L, 'sophie bertrand'), 'id') === [3]);
verifie('par le numéro, sans le zéro de tête', array_column(pclChercher($L, '0471'), 'id') === [1] && array_column(pclChercher($L, '0498 11'), 'id') === [2]);
verifie('par l’e-mail, par la ville', array_column(pclChercher($L, 'isa@'), 'id') === [1] && array_column(pclChercher($L, 'gosselies'), 'id') === [3]);
verifie('sans recherche : les derniers créés d’abord', array_column(pclChercher($L, ''), 'id') === [2, 3, 1]);
verifie('le filtre « une remise »', array_column(pclChercher($L, '', 'remise'), 'id') === [1]);
$l1 = pclLigneParticulier($L[0]);
verifie('la ligne de la liste : le téléphone en partie, l’e-mail dit seulement présent', $l1['tel'] === '+32 4•• •• •• 18' && $l1['email'] === true && !isset($l1['prenom']));

echo "Le compte en ligne (28/11/2026)\n";
$C = array_map('pclCourt', [
    ['id' => 11, 'is_b2b' => 0, 'name' => 'Jan', 'surname' => 'Vermeulen', 'phone' => '0478 12 34 40', 'last_login_at' => '2026-11-26 18:02:11', 'create_timestamp' => '2026-04-01 10:00:00'],
    ['id' => 12, 'is_b2b' => 0, 'name' => 'Gabrielle', 'surname' => 'Dumont', 'phone' => '0476 00 00 12', 'last_login_at' => null, 'create_timestamp' => '2026-05-01 10:00:00'],
    ['id' => 13, 'is_b2b' => 0, 'name' => 'Mehdi', 'surname' => 'Benali', 'phone' => '0485 00 00 63', 'email' => 'm@exemple.be', 'create_timestamp' => '2026-06-01 10:00:00'],
]);
verifie('la date de la dernière connexion au webshop, sans l’heure ; rien sans connexion', $C[0]['connexion'] === '2026-11-26' && $C[1]['connexion'] === '' && $C[2]['connexion'] === '');
$lc = pclLigneParticulier($C[0]); $lc2 = pclLigneParticulier($C[2]);
verifie('la ligne : en ligne, et la date ; sinon pas de compte (et l’e-mail connu le dit)', $lc['enLigne'] === true && $lc['connexion'] === '2026-11-26' && $lc2['enLigne'] === false && $lc2['connexion'] === null && $lc2['email'] === true);
verifie('le filtre du compte : en ligne · pas de compte', array_column(pclChercher($C, '', '', 'en_ligne'), 'id') === [11] && array_column(pclChercher($C, '', '', 'sans_compte'), 'id') === [13, 12]);
verifie('le filtre du compte se combine avec la recherche', array_column(pclChercher($C, 'mehdi', '', 'sans_compte'), 'id') === [13] && pclChercher($C, 'mehdi', '', 'en_ligne') === []);
verifie('une ligne sans « connexion » (gardée avant la colonne) : pas de compte, sans erreur', pclLigneParticulier(['id' => 1, 'nom' => 'X', 'tel' => '', 'email' => '', 'ville' => '', 'cp' => '', 'remise' => null, 'cree' => ''])['enLigne'] === false);

remettre();
PanelApi::$rep['GET /shops/4/clients?type=b2c'] = [200, [
    ['id' => 11, 'is_b2b' => 0, 'name' => 'Jan', 'surname' => 'Vermeulen', 'phone' => '0478 12 34 40', 'last_login_at' => '2026-11-26 18:02:11', 'password_hash' => 'x'],
    ['id' => 12, 'is_b2b' => 0, 'name' => 'Gabrielle', 'surname' => 'Dumont', 'phone' => '0476 00 00 12', 'last_login_at' => null],
    ['id' => 13, 'is_b2b' => 0, 'name' => 'Mehdi', 'surname' => 'Benali', 'phone' => '0485 00 00 63'],
]];
$_GET = ['shop' => '4', 'compte' => 'en_ligne'];
$rp = ep_clients_particuliers();
verifie('GET /dashboard/clients/particuliers : combien ont un compte en ligne, et le filtre « compte »', ($rp['enLigne'] ?? null) === 1 && ($rp['compte'] ?? null) === 'en_ligne' && array_column($rp['clients'], 'id') === [11] && $rp['total'] === 3, json_encode($rp));
verifie('le mot de passe ne sort jamais, même haché', strpos(json_encode($rp), 'password') === false && strpos(json_encode($rp), '"x"') === false);
$_GET = ['shop' => '4', 'compte' => 'nimporte'];
verifie('un filtre « compte » inconnu : tous', ep_clients_particuliers()['compte'] === '' );

remettre();
// La forme d'une ligne gardée avant le 28/11/2026 : celle de pclCourt, sans « connexion », et sans numéro de version.
$GLOBALS['reglagesTest'] = ['pclClients:4:b2c' => ['lu' => time(), 'l' => [array_diff_key(pclCourt(['id' => 12, 'is_b2b' => 0, 'name' => 'Gabrielle', 'surname' => 'Dumont']), ['connexion' => 1])]]];
PanelApi::$rep['GET /shops/4/clients?type=b2c'] = [200, [['id' => 11, 'is_b2b' => 0, 'name' => 'Jan', 'surname' => 'Vermeulen', 'last_login_at' => '2026-11-26 18:02:11']]];
$_GET = ['shop' => '4'];
$rg = ep_clients_particuliers();
verifie('une liste gardée sans le compte en ligne se relit dans TF Buddy', array_column($rg['clients'], 'id') === [11] && $rg['enLigne'] === 1, json_encode($rg));
$GLOBALS['reglagesTest'] = []; $_GET = [];

remettre();
PanelApi::$rep['GET /shops/4/clients/11'] = [200, ['client' => ['id' => 11, 'id_main_shop' => 4, 'is_b2b' => 0, 'name' => 'Jan', 'surname' => 'Vermeulen', 'last_login_at' => '2026-11-26 18:02:11', 'password_hash' => 'x'], 'profile' => null]];
PanelApi::$rep['GET /shops/4/clients/12'] = [200, ['client' => ['id' => 12, 'id_main_shop' => 4, 'is_b2b' => 0, 'name' => 'Gabrielle', 'last_login_at' => null], 'profile' => null]];
$_GET = ['shop' => '4', 'id' => '11']; $fc = ep_clients_fiche();
$_GET = ['shop' => '4', 'id' => '12']; $fc2 = ep_clients_fiche();
verifie('la fiche : la dernière connexion au webshop (le jour), sinon rien ; jamais le mot de passe', ($fc['client']['connexion'] ?? 'absent') === '2026-11-26' && array_key_exists('connexion', $fc2['client'] ?? []) && $fc2['client']['connexion'] === null && !isset($fc['client']['password_hash']), json_encode($fc['client'] ?? $fc));
$_GET = [];

echo "Les noms incomplets (28/11/2026 : signalés, jamais effacés)\n";
verifie('« ... », « ---- », vide : pas une lettre', !pclNomComplet('...', 'Dupont') && !pclNomComplet('Gabrielle', '....') && !pclNomComplet('', 'Dupont') && !pclNomComplet('Anne', '--'));
verifie('un vrai prénom et un vrai nom, même courts ou accentués', pclNomComplet('Al', 'Li') && pclNomComplet('Élodie', 'Öz') && pclNomComplet("D'Arc", 'Van den Berghe'));
$I = array_map('pclCourt', [
    ['id' => 21, 'is_b2b' => 0, 'name' => '...', 'surname' => 'GABRIELLE', 'phone' => '0476 00 00 12'],
    ['id' => 22, 'is_b2b' => 0, 'name' => 'JAN', 'surname' => 'PEETERS', 'phone' => '0478 00 00 40', 'personal_discount_percent' => 5],
    ['id' => 23, 'is_b2b' => 0, 'name' => 'Mehdi', 'surname' => '----', 'phone' => '0485 00 00 63', 'personal_discount_percent' => 10],
]);
verifie('le filtre « nom incomplet »', array_column(pclChercher($I, '', 'incomplet'), 'id') === [23, 21]);
verifie('la ligne le dit', pclLigneParticulier($I[0])['incomplet'] === true && pclLigneParticulier($I[1])['incomplet'] === false);
remettre();
PanelApi::$rep['GET /shops/4/clients?type=b2c'] = [200, [
    ['id' => 21, 'is_b2b' => 0, 'name' => '...', 'surname' => 'GABRIELLE', 'phone' => '0476 00 00 12'],
    ['id' => 22, 'is_b2b' => 0, 'name' => 'JAN', 'surname' => 'PEETERS', 'phone' => '0478 00 00 40', 'last_login_at' => '2026-11-26 10:00:00'],
    ['id' => 23, 'is_b2b' => 0, 'name' => 'Mehdi', 'surname' => '----', 'phone' => '0485 00 00 63'],
]];
$_GET = ['shop' => '4', 'filtre' => 'incomplet'];
$ri = ep_clients_particuliers();
verifie('la route : le filtre « incomplet » et le nombre de noms incomplets', $ri['filtre'] === 'incomplet' && ($ri['incomplets'] ?? null) === 2 && array_column($ri['clients'], 'id') === [23, 21], json_encode($ri));
$_GET = [];

echo "Le nettoyage de la base : la mise en forme (28/11/2026)\n";
verifie('tout en majuscules : Nom Propre', pcnNomPropre('GABRIELLE', false) === 'Gabrielle' && pcnNomPropre('PEETERS', true) === 'Peeters');
verifie('tout en minuscules aussi', pcnNomPropre('jan', false) === 'Jan' && pcnNomPropre('dupont', true) === 'Dupont');
verifie('le trait d’union et l’apostrophe', pcnNomPropre('JEAN-PIERRE', false) === 'Jean-Pierre' && pcnNomPropre("D'HONDT", true) === "D'Hondt" && pcnNomPropre('D’HAESE', true) === 'D’Haese');
verifie('les particules d’un nom de famille, sauf en tête', pcnNomPropre('VAN DEN BERGHE', true) === 'Van den Berghe' && pcnNomPropre('DE SMET', true) === 'De Smet' && pcnNomPropre('DE LA FONTAINE', true) === 'De la Fontaine');
verifie('un prénom n’a pas de particule', pcnNomPropre('MARIE DE LA PAIX', false) === 'Marie De La Paix');
verifie('les accents', pcnNomPropre('ÉLODIE', false) === 'Élodie' && pcnNomPropre('ÇA VA', false) === 'Ça Va' && pcnNomPropre('MÜLLER', true) === 'Müller');
verifie('une casse mêlée se respecte (McDonald, DeSmet)', pcnNomPropre('McDonald', true) === 'McDonald' && pcnNomPropre('DeSmet', true) === 'DeSmet' && pcnNomPropre('Anne', false) === 'Anne');
verifie('les espaces en trop partent, même sur une casse mêlée', pcnNomPropre('  Anne   Marie ', false) === 'Anne Marie' && pcnNomPropre(' VAN  DAMME', true) === 'Van Damme');
verifie('« ... », « ---- », vide : laissés tels quels (signalés ailleurs)', pcnNomPropre('...', false) === '...' && pcnNomPropre('----', true) === '----' && pcnNomPropre('', true) === '');
verifie('l’e-mail en minuscules, sans espace ; un e-mail invalide ne bouge pas', pcnEmail(' Jan.Peeters@Exemple.BE ') === 'jan.peeters@exemple.be' && pcnEmail('pas un mail') === 'pas un mail' && pcnEmail('') === '');
$pp = pcnProposer(['id' => 22, 'name' => 'JAN', 'surname' => 'PEETERS', 'email' => 'Jan@Exemple.BE', 'phone' => '0478']);
verifie('la proposition : avant et après, seulement ce qui change', $pp['id'] === 22 && $pp['avant'] === ['name' => 'JAN', 'surname' => 'PEETERS', 'email' => 'Jan@Exemple.BE'] && $pp['apres'] === ['name' => 'Jan', 'surname' => 'Peeters', 'email' => 'jan@exemple.be'], json_encode($pp));
$pp2 = pcnProposer(['id' => 21, 'name' => '...', 'surname' => 'GABRIELLE']);
verifie('un nom incomplet : seule la partie connue se met en forme', $pp2['apres'] === ['surname' => 'Gabrielle'] && $pp2['incomplet'] === true);
verifie('le nom entier, avant et après, pour l’aperçu', $pp['nom'] === 'JAN PEETERS' && $pp['nomApres'] === 'Jan Peeters' && $pp2['nom'] === '... GABRIELLE' && $pp2['nomApres'] === '... Gabrielle');
verifie('une fiche propre : rien à proposer', pcnProposer(['id' => 23, 'name' => 'Mehdi', 'surname' => 'Benali', 'email' => 'm@exemple.be']) === null);

remettre();
$brut = [
    ['id' => 21, 'is_b2b' => 0, 'name' => '...', 'surname' => 'GABRIELLE', 'phone' => '0476 00 00 12'],
    ['id' => 22, 'is_b2b' => 0, 'name' => 'JAN', 'surname' => 'PEETERS', 'email' => 'Jan@Exemple.BE', 'phone' => '0478 00 00 40'],
    ['id' => 23, 'is_b2b' => 0, 'name' => 'Mehdi', 'surname' => 'Benali', 'phone' => '0485 00 00 63'],
    ['id' => 24, 'is_b2b' => 0, 'name' => 'ANNE', 'surname' => 'DUBOIS', 'blocked' => 1],
];
PanelApi::$rep['GET /shops/4/clients?type=b2c'] = [200, $brut];
$_GET = ['shop' => '4'];
$ap = ep_clients_nettoyage();
verifie('GET /dashboard/clients/nettoyage : les fiches à mettre en forme, et combien par règle', array_column($ap['propositions'], 'id') === [21, 22] && $ap['regles'] === ['noms' => 2, 'emails' => 1] && $ap['total'] === 3, json_encode($ap));
verifie('l’aperçu ne dit jamais le téléphone ni le mot de passe', strpos(json_encode($ap), '0478') === false && strpos(json_encode($ap), 'password') === false);
verifie('le nombre à mettre en forme se lit aussi dans la liste des particuliers', ep_clients_particuliers()['aMettreEnForme'] === 2);

remettre();
PanelApi::$rep['GET /shops/4/clients?type=b2c'] = [200, $brut];
PanelApi::$rep['PATCH /clients/21'] = [200, ['ok' => true]];
PanelApi::$rep['PATCH /clients/22'] = [422, ['description' => 'EMAIL_TAKEN']];
$GLOBALS['corpsTest'] = ['shop' => 4, 'action' => 'appliquer', 'ids' => [21, 22, 23, 99]];
$wa = wr_clients_nettoyage();
verifie('appliquer : TF Buddy reçoit seulement l’« après » d’une fiche du magasin', PanelApi::$corps['PATCH /clients/21'] === ['surname' => 'Gabrielle'] && !isset(PanelApi::$corps['PATCH /clients/23']) && !isset(PanelApi::$corps['PATCH /clients/99']), json_encode(PanelApi::$corps));
verifie('appliquer : ce qui est fait, ce qui est refusé et pourquoi, le lot', $wa['faits'] === [21] && count($wa['echecs']) === 1 && $wa['echecs'][0]['id'] === 22 && preg_match('/^[a-z0-9]{12}$/', $wa['lot']) === 1, json_encode($wa));
$ins = array_values(array_filter(Db::$exec, static fn ($e) => str_contains($e[0], 'INSERT INTO panel_clients_nettoyage')));
verifie('appliquer : l’avant est gardé pour pouvoir annuler', count($ins) === 1 && $ins[0][1][2] === 21 && json_decode($ins[0][1][3], true) === ['surname' => 'GABRIELLE'], json_encode($ins));
$GLOBALS['corpsTest'] = ['shop' => 4, 'action' => 'appliquer', 'ids' => array_fill(0, 30, 21)];
verifie('appliquer : 25 fiches au plus par appel', isset(wr_clients_nettoyage()['error']));
$GLOBALS['corpsTest'] = ['shop' => 4, 'action' => 'appliquer', 'ids' => [21], 'lot' => '../x'];
verifie('un lot mal formé est refusé', isset(wr_clients_nettoyage()['error']));

remettre();
PanelApi::$rep['GET /shops/4/clients?type=b2c'] = [200, [['id' => 21, 'is_b2b' => 0, 'name' => '...', 'surname' => 'Gabrielle'], ['id' => 22, 'is_b2b' => 0, 'name' => 'Janneke', 'surname' => 'Peeters']]];
PanelApi::$rep['PATCH /clients/21'] = [200, ['ok' => true]];
Db::$lignes['FROM panel_clients_nettoyage'] = [
    ['id' => 1, 'client_id' => 21, 'avant' => '{"surname":"GABRIELLE"}', 'apres' => '{"surname":"Gabrielle"}'],
    ['id' => 2, 'client_id' => 22, 'avant' => '{"name":"JAN"}', 'apres' => '{"name":"Jan"}'],
];
$GLOBALS['corpsTest'] = ['shop' => 4, 'action' => 'annuler', 'lot' => 'abcdef123456'];
$wn = wr_clients_nettoyage();
verifie('annuler : l’avant revient', (PanelApi::$corps['PATCH /clients/21'] ?? null) === ['surname' => 'GABRIELLE'], json_encode(PanelApi::$corps));
verifie('annuler : une fiche changée depuis ne s’écrase pas', !isset(PanelApi::$corps['PATCH /clients/22']) && $wn['annules'] === 1 && $wn['laisses'] === 1, json_encode($wn));
// 05/12/2026, audit complet, part 6, A3 : un lot dont rien n'a été noté ne s'annule pas, et l'écran le dit ; un INSERT en
// échec est compté (l'annulation de ces fiches manquera).
remettre();
$GLOBALS['corpsTest'] = ['shop' => 4, 'action' => 'annuler', 'lot' => 'abcdef123456'];
$wn = wr_clients_nettoyage();
verifie('A3 : rien de noté pour ce lot : 409 « ne peut pas être annulé », plus « 0 fiche remise comme avant »', http_response_code() === 409 && str_contains($wn['error'] ?? '', 'ne peut pas être annulé') && PanelApi::$corps === [], json_encode($wn));
remettre();
PanelApi::$rep['GET /shops/4/clients?type=b2c'] = [200, $brut];
PanelApi::$rep['PATCH /clients/21'] = [200, ['ok' => true]];
Db::$refuse = 'INSERT INTO panel_clients_nettoyage';
$GLOBALS['corpsTest'] = ['shop' => 4, 'action' => 'appliquer', 'ids' => [21]];
$wa = wr_clients_nettoyage();
Db::$refuse = null;
verifie('A3 : l’avant qui ne se note pas est compté (nonNotes), la fiche reste faite', $wa['faits'] === [21] && $wa['nonNotes'] === 1, json_encode($wa));
$GLOBALS['corpsTest'] = []; $_GET = [];

echo "Le crédit\n";
verifie('les seuils du panel', pclAlerteCredit(100.0) === 'danger' && pclAlerteCredit(80.0) === 'attention' && pclAlerteCredit(50.0) === 'moyen' && pclAlerteCredit(10.0) === 'ok' && pclAlerteCredit(null) === null);
$k = pclCredit(true, 2500.0, 1550.0);
verifie('1 550 € sur 2 500 € : 62 %', $k['pct'] === 62.0 && $k['alerte'] === 'moyen');
verifie('pas de crédit : rien', pclCredit(false, null, 100.0) === null && pclCredit(false, 0.0, 0.0) === null);

echo "L’entreprise de la liste du panel\n";
$e = pclEntreprisePanel(['id' => 12, 'company_name' => 'Hainaut Assurances', 'tax_number' => 'BE0412338901', 'city' => 'Charleroi', 'street' => 'bd Tirou', 'street_number' => '45', 'zip' => '6000', 'phone' => '1', 'orders_12m' => 46, 'ca_12m' => 5040.4,
    'profile' => ['score' => 'a', 'client_type' => 'standard', 'service_mode' => 'delivery'], 'recurrence' => ['status' => 'regulier', 'median_days' => 7],
    'credit' => ['enabled' => true, 'limit' => 2500, 'used' => 1550, 'percent_used' => 62], 'password_hash' => 'x']);
verifie('score, type, mode, 12 mois, cycle, crédit', $e['score'] === 'A' && $e['type'] === 'standard' && $e['mode'] === 'delivery' && $e['n12'] === 46 && $e['ca12'] === 5040.4 && $e['cycle'] === 7.0 && $e['credit']['pct'] === 62.0);
verifie('complète', $e['manques'] === [] && !isset($e['password_hash']));

echo "Le relevé des tickets pro\n";
$jours = [
    '2026-11-02' => ['ca' => 1000.0, 'n' => 80, 't' => [['09:10', 'c12', 100.0, 1, 0], ['10:00', 'c40', 50.0, 0, 1, 45.0]]],
    '2026-11-09' => ['ca' => 900.0, 'n' => 70, 't' => [['09:10', 'c12', 120.0, 1, 0]]],
    '2026-11-16' => ['ca' => 800.0, 'n' => 60, 't' => [['09:10', 'c12', 80.0, 0, 0], ['11:00', 'h1a2b', 30.0, 0, 0]]],
];
$m = pclAgregerMois($jours);
verifie('le CA du magasin et le pro après remise', $m['ca'] === 2700.0 && $m['n'] === 210 && $m['pro'] === 375.0 && $m['tk'] === 5, json_encode([$m['ca'], $m['pro']]));
verifie('les factures', $m['fac'] === 2 && $m['facCa'] === 220.0);
verifie('chaque compte : CA, tickets, jours', $m['cli']['c12'] === [300.0, 3, ['2026-11-02', '2026-11-09', '2026-11-16']] && $m['cli']['c40'][0] === 45.0);
$par = pclParClient(['2026-11' => $m]);
verifie('par client : les clés « c{id} » seules, le cycle d’achat', isset($par[12]) && !isset($par['h1a2b']) && $par[12]['n'] === 3 && $par[12]['cycle'] === 7.0 && $par[12]['dernier'] === '2026-11-16' && $par[40]['cycle'] === null);
verifie('le cycle : la médiane des écarts', pclCycle(['2026-01-01', '2026-01-03', '2026-01-10', '2026-01-11']) === 2.0 && pclCycle(['2026-01-01', '2026-01-05']) === null);
$c = pclChiffresMois($m);
verifie('les chiffres du mois', $c['ventes'] === 375.0 && $c['tickets'] === 5 && $c['panier'] === 75.0 && $c['clients'] === 3 && $c['part'] === 13.9 && $c['factures'] === 2);
verifie('un mois sans jour lu : rien', pclChiffresMois(['lus' => 0]) === null && pclChiffresMois(null) === null);
$K = pclKpis($c, ['ventes' => 300.0, 'tickets' => 5, 'panier' => 60.0, 'clients' => 3, 'part' => 10.0, 'factures' => 1], null);
verifie('face au mois d’avant, en % ; la part en points', $K['ventes']['mom'] === 25.0 && $K['part']['mom'] === 3.9 && $K['ventes']['yoy'] === null && $K['factures']['ca'] === 220.0);
verifie('un écart sur zéro n’existe pas', pclEcart(10.0, 0.0) === null);
$KP = pclKpisPanel(['b2b_sales' => ['value' => 7012, 'mom_pct' => 9, 'yoy_pct' => 14], 'b2b_share_pct' => ['value' => 21.4]]);
verifie('les KPI du tableau de bord de TF Buddy', $KP['ventes']['v'] === 7012.0 && $KP['ventes']['yoy'] === 14.0 && $KP['part']['v'] === 21.4 && $KP['tickets']['v'] === null);
verifie('les douze derniers mois', pclDouzeMois('2026-11-25')[0] === '2025-12' && pclDouzeMois('2026-11-25')[11] === '2026-11' && count(pclDouzeMois('2026-03-31')) === 12 && pclDouzeMois('2026-03-31')[10] === '2026-02');

echo "Les bureaux\n";
verifie('les lectures permises', pclCheminBureau('GET', '') && pclCheminBureau('GET', '/options') && pclCheminBureau('GET', '/12/delivery-settings') && pclCheminBureau('GET', '/12/members/search'));
verifie('les écritures permises', pclCheminBureau('POST', '/onboard') && pclCheminBureau('PUT', '/12/delivery-settings') && pclCheminBureau('PATCH', '/12/sites/4') && pclCheminBureau('DELETE', '/12/invite') && pclCheminBureau('PUT', '/12/offers/3/products'));
verifie('le reste non', !pclCheminBureau('GET', '/../clients') && !pclCheminBureau('DELETE', '') && !pclCheminBureau('GET', '/12/poster') && !pclCheminBureau('POST', '/12/settings') && !pclCheminBureau('GET', '/12?x=1') && !pclCheminBureau('TRACE', ''));
verifie('les paramètres transmis : la liste seule', pclParams(['query' => 'dup', 'shop' => '3', 'chemin' => '/x']) === '?query=dup');
verifie('les paramètres des adresses (geo/place, geo/autocomplete)', pclParams(['id' => 'ChIJabc', 'lang' => 'fr', 'shop' => '3']) === '?id=ChIJabc&lang=fr' && pclCheminBureau('GET', '/geo/place') && pclCheminBureau('GET', '/geo/postcodes'));
$b = pclBureau(['id' => '7', 'name' => 'Lunchroom', 'company_name' => 'Hainaut Assurances', 'id_company_client' => '12', 'primary_city' => 'Charleroi', 'site_count' => 1, 'offer_count' => 2, 'status' => 'pending', 'delivery_days' => ['1', '2']]);
verifie('une ligne de bureau', $b['id'] === 7 && $b['idSociete'] === 12 && $b['sites'] === 1 && $b['offres'] === 2 && $b['statut'] === 'pending' && $b['jours'] === [1, 2]);

echo "Le refus de TF Buddy\n";
verifie('401, 403, le 404 ORDER_NOT_FOUND', pclRefus(401, null) && pclRefus(403, []) && pclRefus(404, ['description' => 'ORDER_NOT_FOUND']) && pclRefus(404, null));
verifie('un 404 d’une chose qui n’existe pas, un 422 : pas un refus', !pclRefus(404, ['description' => 'CLIENT_NOT_FOUND']) && !pclRefus(422, ['errors' => ['email' => ['invalide']]]));
verifie('le motif, avec les champs refusés', pclMotif(['code' => 422, 'corps' => ['message' => 'Invalid', 'errors' => ['email' => ['invalide']]]]) === 'HTTP 422 : Invalid — email : invalide');

echo "Le relais : le consultant, puis l’admin\n";
remettre();
PanelApi::$rep['GET /x'] = [200, ['a' => 1]];
$r = pclTf('GET', '/x');
verifie('le consultant répond : l’admin n’est pas appelé', $r['code'] === 200 && $r['compte'] === 'consultant' && ErpApi::$vus === []);
remettre();
ErpApi::$rep['GET /x'] = [200, ['a' => 2]];
$r = pclTf('GET', '/x');
verifie('le consultant refusé : l’admin', $r['code'] === 200 && $r['compte'] === 'admin' && $r['corps']['a'] === 2);
remettre();
PanelApi::$rep['PATCH /clients/5'] = [422, ['message' => 'Invalid']];
$r = pclTf('PATCH', '/clients/5', ['email' => 'x']);
verifie('une écriture refusée pour une autre raison qu’un droit : pas reprise par l’admin', $r['code'] === 422 && ErpApi::$vus === [] && !$r['refus']);
remettre();
$r = pclTf('GET', '/panel/shops/3/offices');
verifie('les deux refusés : un refus, les deux comptes dits', $r['refus'] && $r['compte'] === 'consultant (404) puis admin (404)');

echo "Les écritures\n";
remettre();
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'creer', 'champs' => ['name' => 'Laura', 'surname' => '', 'phone' => '0470']];
$r = wr_clients_client();
verifie('un particulier sans nom : refusé avant TF Buddy', ($r['error'] ?? '') === 'le nom et le téléphone sont obligatoires' && PanelApi::$vus === []);
remettre();
PanelApi::$rep['POST /shops/3/clients'] = [201, ['success' => true, 'client_created' => true, 'shop_assignment_created' => true, 'data' => ['id' => 77]]];
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'creer', 'champs' => ['name' => 'Laura', 'surname' => 'Martin', 'phone' => '0470 12 34 56', 'email' => '', 'is_b2b' => 1, 'shop' => 9]];
$r = wr_clients_client();
verifie('un particulier créé ; la liste gardée oubliée', ($r['ok'] ?? false) && $r['id'] === 77 && $r['cree'] && count(Db::$exec) === 2);
remettre();
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'supprimer', 'id' => 5];
PanelApi::$rep['GET /shops/3/clients/5'] = [200, ['client' => ['id' => 5, 'id_main_shop' => 2, 'is_b2b' => 0], 'profile' => null]];
$r = wr_clients_client();
verifie('un client né dans un autre magasin ne s’efface pas', str_contains($r['error'] ?? '', 'autre magasin') && !in_array('DELETE /clients/5', PanelApi::$vus, true));
remettre();
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'modifier', 'id' => 6, 'champs' => ['email' => 'a@b.be']];
$r = wr_clients_client();
verifie('un client d’un autre magasin ne se modifie pas d’ici', str_contains($r['error'] ?? '', 'pas un client de ce magasin') && !in_array('PATCH /clients/6', PanelApi::$vus, true));
remettre();
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'profil', 'id' => 8, 'champs' => ['score' => 'E']];
PanelApi::$rep['GET /shops/3/clients/8'] = [200, ['client' => ['id' => 8, 'is_b2b' => 1], 'profile' => []]];
$r = wr_clients_client();
verifie('un score hors A–D : refusé', ($r['error'] ?? '') === 'score A, B, C ou D');
remettre();
// 05/12/2026, audit complet, part 6, B1 : le différé ne part plus dans ce PATCH (ni le délai, décision 07) ; sans
// condition changée, le passage seul part comme avant (le consultant, puis l'admin).
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'entreprise', 'id' => 9, 'champs' => ['company_name' => 'Atelier Martin', 'tax_number' => 'be 0412.338.901', 'differe' => false, 'delai' => '14']];
PanelApi::$rep['GET /shops/3/clients/9'] = [200, ['client' => ['id' => 9, 'is_b2b' => 0, 'id_main_shop' => 3], 'profile' => null]];
ErpApi::$rep['PATCH /clients/9'] = [200, ['ok' => true]];
$r = wr_clients_client();
$cb = ErpApi::$corps['PATCH /clients/9'] ?? [];
verifie('passer en entreprise : le geste du panel, par l’admin si le consultant est refusé (ni différé ni délai dans ce PATCH)', ($r['ok'] ?? false) && $cb['is_b2b'] === 1 && $cb['tax_number'] === 'BE0412338901' && $cb['name'] === null && !array_key_exists('can_deferral', $cb) && !array_key_exists('payment_terms', $cb), json_encode($cb));
remettre();
$GLOBALS['corpsTest'] = ['shop' => 3, 'action' => 'entreprise', 'id' => 9, 'champs' => ['company_name' => 'Atelier Martin', 'tax_number' => 'be 0412.338.901', 'differe' => true]];
PanelApi::$rep['GET /shops/3/clients/9'] = [200, ['client' => ['id' => 9, 'is_b2b' => 0, 'id_main_shop' => 3], 'profile' => null]];
ErpApi::$rep['PATCH /clients/9'] = [200, ['ok' => true]];
$r = wr_clients_client();
verifie('passer en entreprise avec le différé, sans le compte du magasin : refusé avant toute écriture', http_response_code() === 403 && !isset(ErpApi::$corps['PATCH /clients/9']) && PanelApi::$corps === [], json_encode($r));
remettre();
$GLOBALS['corpsTest'] = ['shop' => 3, 'methode' => 'POST', 'chemin' => '/../../clients', 'corps' => []];
$r = wr_clients_bureaux();
verifie('un chemin des bureaux hors liste : refusé avant TF Buddy', ($r['error'] ?? '') === 'écriture des bureaux non permise' && PanelApi::$vus === []);

echo "Le compte TF Buddy du magasin\n";
$jwt = 'eyJhbGciOiJIUzI1NiJ9.' . rtrim(strtr(base64_encode(json_encode(['exp' => 1795600000, 'sub' => 7, 'id_shop' => 3])), '+/', '-_'), '=') . '.c2lnbmF0dXJl';   // un jeton de magasin dit son magasin (05/12/2026, audit complet, part 9, B9)
verifie('l’échéance d’un JWT', tfbmExpiration($jwt) === 1795600000 && tfbmExpiration('pas-un-jwt') === null);
$J = tfbmJetons(['status' => 200, 'token' => $jwt, 'refresh_token' => 'r1', 'expires_at' => 1795596336]);
verifie('les jetons d’une connexion', $J['acces'] === $jwt && $J['renouvellement'] === 'r1' && $J['expireAcces'] === 1795600000 && $J['expireSession'] === 1795596336);
$Jd = tfbmJetons(['token' => $jwt, 'refresh_token' => 'r', 'expires_at' => 43200]);
$jwtS = 'eyJhbGciOiJIUzI1NiJ9.' . rtrim(strtr(base64_encode(json_encode(['exp' => 1795600000, 'panel_session_expires_at' => 1795640000])), '+/', '-_'), '=') . '.c2lnbmF0dXJl';
verifie('la fin de session portée par le jeton passe avant expires_at', tfbmJetons(['token' => $jwtS, 'expires_at' => 300])['expireSession'] === 1795640000);
verifie('une durée de session devient une date', $Jd['expireSession'] >= time() + 43190 && $Jd['expireSession'] <= time() + 43210);
verifie('des millisecondes deviennent des secondes', tfbmJetons(['token' => $jwt, 'expires_at' => 1795596336000])['expireSession'] === 1795596336);
verifie('une réponse sans jeton : rien', tfbmJetons(['status' => 401, 'error' => 'PANEL_SESSION_EXPIRED']) === null);
verifie('le motif d’un refus, avec le code de TF Buddy', tfbmMotif(401, ['error' => 'PANEL_SESSION_EXPIRED']) === 'La session TF Buddy a expiré : reconnectez-vous (TF Buddy : PANEL_SESSION_EXPIRED).');   // majuscule et point (05/12/2026, audit complet, part 9, D12)
verifie('les limites sont dites comme celles de TF Buddy', str_contains(tfbmMotif(429, ['error' => 'PANEL_AUTH_LIMIT']), 'limite de TF Buddy, pas du dashboard') && str_contains(tfbmMotif(429, null), '(TF Buddy : HTTP 429)'));
verifie('un SMS déjà parti : saisir le code', str_starts_with(tfbmMotif(429, ['error' => 'PANEL_AUTH_RESEND_WAIT']), 'Un code SMS vient d’être envoyé : saisissez-le'));
remettre();
$_SERVER['HTTP_X_TFB_JETON'] = 'court';
verifie('un en-tête qui n’a pas la forme d’un jeton est ignoré', tfbmJeton() === null);
$_SERVER['HTTP_X_TFB_JETON'] = $jwt;
PanelApi::$repMagasin['GET /panel/shops/3/offices'] = [200, ['offices' => []]];
$r = pclTf('GET', '/panel/shops/3/offices');
verifie('une route du panel : le magasin d’abord, seul', $r['code'] === 200 && $r['compte'] === 'magasin' && PanelApi::$vus === ['magasin GET /panel/shops/3/offices'] && ErpApi::$vus === [] && PanelApi::$jetonImpose === null);
remettre();
$_SERVER['HTTP_X_TFB_JETON'] = $jwt;
PanelApi::$rep['GET /shops/3/clients/5'] = [200, ['client' => ['id' => 5]]];
$r = pclTf('GET', '/shops/3/clients/5');
verifie('une route hors panel : le consultant d’abord, le magasin en dernier', $r['compte'] === 'consultant' && PanelApi::$vus === ['GET /shops/3/clients/5']);
remettre();
$_SERVER['HTTP_X_TFB_JETON'] = $jwt;
$r = pclTf('GET', '/panel/shops/3/b2b/dashboard?year=2026&month=11');
verifie('le jeton du magasin périmé, les comptes du cockpit refusés : « reconnectez-vous »', $r['refus'] && $r['magasinExpire'] && str_starts_with($r['compte'], 'magasin (401)') && str_contains(pclRefusDit($r, 'x')['texte'], 'reconnectez-vous'));
remettre();
verifie('sans jeton du magasin, le refus propose de le connecter', str_contains(pclRefusDit(pclTf('GET', '/panel/shops/3/offices'), 'les bureaux')['texte'], 'Connectez le compte TF Buddy du magasin'));

verifie('« aux bureaux », « au profil », « à son… »', pclA('les bureaux') === 'aux bureaux' && pclA('le profil') === 'au profil' && pclA('son tableau') === 'à son tableau');
echo "Créer une tournée (03/12/2026)\n";
[$c, $e] = pclTourneeRoute(['name' => ' Midi · Jumet ', 'start_time' => '11:15', 'weekdays' => [5, 1, '2', 1]]);
verifie('une tournée minimale : nom, départ, jours triés sans doublon ; active et sans retour par défaut', $e === null && $c === ['name' => 'Midi · Jumet', 'start_time' => '11:15', 'weekdays' => [1, 2, 5], 'return_to_depot' => 0, 'active' => 1], json_encode($c));
[$c, $e] = pclTourneeRoute(['name' => 'T', 'start_time' => '07:05:00', 'weekdays' => [1], 'short_name' => 'MJG', 'vehicle' => '', 'driver' => 'Karim', 'depot_address' => 'Rue X 1',
    'return_to_depot' => true, 'active' => false, 'max_orders' => '40', 'max_offices' => '', 'base_cost' => '5,00', 'cost_per_km' => '0.5', 'postcodes' => '6040, 6041', 'color' => '#2F6690', 'site_ids' => ['12', 12, 0, 'x']]);
verifie('tous les réglages : textes vides écartés, montants à virgule, couleur, arrêts', $e === null && $c['start_time'] === '07:05' && $c['short_name'] === 'MJG' && !isset($c['vehicle']) && $c['driver'] === 'Karim'
    && $c['return_to_depot'] === 1 && $c['active'] === 0 && $c['max_orders'] === 40 && !isset($c['max_offices']) && $c['base_cost'] === 5.0 && $c['cost_per_km'] === 0.5 && $c['postcodes'] === '6040, 6041' && $c['color'] === '#2f6690' && $c['site_ids'] === [12], json_encode($c));
verifie('sans nom : refusé', pclTourneeRoute(['start_time' => '11:15', 'weekdays' => [1]])[1] !== null);
verifie('une heure de départ illisible : refusée', str_contains((string) pclTourneeRoute(['name' => 'T', 'start_time' => '25:00', 'weekdays' => [1]])[1], 'départ'));
verifie('aucun jour : refusé', str_contains((string) pclTourneeRoute(['name' => 'T', 'start_time' => '11:15', 'weekdays' => []])[1], 'jour'));
verifie('un jour 8 : refusé', pclTourneeRoute(['name' => 'T', 'start_time' => '11:15', 'weekdays' => [8]])[1] !== null);
verifie('0 commande au plus : refusé', str_contains((string) pclTourneeRoute(['name' => 'T', 'start_time' => '11:15', 'weekdays' => [1], 'max_orders' => '0'])[1], 'commandes'));
verifie('un coût négatif : refusé', pclTourneeRoute(['name' => 'T', 'start_time' => '11:15', 'weekdays' => [1], 'base_cost' => '-2'])[1] !== null);
verifie('une couleur qui n’est pas #RRVVBB : refusée', pclTourneeRoute(['name' => 'T', 'start_time' => '11:15', 'weekdays' => [1], 'color' => 'bleu'])[1] !== null);

[$h, $e] = pclTourneeHoraires([['weekday' => 2, 'start_time' => '12:00', 'end_time' => '12:30', 'cutoff_time' => '16:00', 'cutoff_days_before' => '1', 'capacity' => ''],
    ['weekday' => 1, 'start_time' => '11:30', 'end_time' => '12:00', 'cutoff_time' => '10:00', 'cutoff_days_before' => '0', 'capacity' => '25'],
    ['weekday' => 6, 'start_time' => '12:00', 'end_time' => '12:30', 'cutoff_time' => '16:00'], ['weekday' => 3, 'start_time' => '', 'end_time' => '', 'cutoff_time' => '']], [1, 2, 3]);
verifie('les horaires : par jour, un jour décoché et un jour vide ne partent pas, capacité vide = null', $e === null && count($h) === 2 && $h[0]['weekday'] === 1 && $h[0]['capacity'] === 25 && $h[1]['cutoff_days_before'] === 1 && $h[1]['capacity'] === null, json_encode($h));
verifie('un jour commencé doit être complet', str_contains((string) pclTourneeHoraires([['weekday' => 1, 'start_time' => '12:00', 'end_time' => '', 'cutoff_time' => '16:00']], [1])[1], 'Lundi'));
verifie('un créneau à l’envers : refusé', str_contains((string) pclTourneeHoraires([['weekday' => 2, 'start_time' => '13:00', 'end_time' => '12:00', 'cutoff_time' => '16:00']], [2])[1], 'Mardi'));

[$f, $e] = pclTourneeFermetures([['date' => '2026-12-25', 'kind' => 'holiday', 'reason' => 'Noël'], ['date' => '2026-12-28', 'kind' => 'vacances'], ['date' => '']]);
verifie('les fermetures : un genre inconnu devient « autre », une ligne sans date ne part pas', $e === null && count($f) === 2 && $f[0]['reason'] === 'Noël' && $f[1]['kind'] === 'other', json_encode($f));
verifie('une date qui n’existe pas : refusée', pclTourneeFermetures([['date' => '2026-02-30']])[1] !== null);

$A = pclTourneeArrets([['id' => 5, 'name' => 'Lunchroom', 'address' => 'bd Tirou 45'], ['name' => '', 'address' => 'Rue de la Station 14', 'postal_code' => '6040', 'city' => 'Jumet', 'latitude' => '50.44', 'longitude' => 4.43, 'access_minutes' => '5'], ['name' => 'Sans adresse', 'address' => '']]);
verifie('les arrêts d’un aperçu : un point existant par son numéro, le site du bureau par son adresse', count($A) === 2 && $A[0]['id'] === 5 && !isset($A[1]['id']) && $A[1]['name'] === 'Rue de la Station 14' && $A[1]['latitude'] === 50.44 && $A[1]['access_minutes'] === 5, json_encode($A));

remettre();
$_SERVER['HTTP_X_TFB_JETON'] = $jwt;
$GLOBALS['corpsTest'] = ['shop' => 3, 'tournee' => ['name' => 'Midi · Jumet', 'start_time' => '11:15', 'weekdays' => [1, 2]],
    'horaires' => [['weekday' => 1, 'start_time' => '12:00', 'end_time' => '12:30', 'cutoff_time' => '16:00', 'cutoff_days_before' => '1', 'capacity' => '25'], ['weekday' => 2, 'start_time' => '12:00', 'end_time' => '12:30', 'cutoff_time' => '16:00', 'cutoff_days_before' => '1', 'capacity' => '']],
    'fermetures' => [['date' => '2026-12-25', 'kind' => 'holiday']]];
PanelApi::$repMagasin['POST /panel/shops/3/franchise/delivery-routes/save'] = [200, ['data' => ['id' => 41]]];
PanelApi::$repMagasin['POST /panel/shops/3/franchise/delivery-hub/schedule-save'] = [200, ['data' => ['id' => 7]]];
PanelApi::$repMagasin['POST /panel/shops/3/franchise/delivery-hub/closure-save'] = [200, ['data' => ['id' => 8]]];
$r = wr_clients_tournees();
$cs = PanelApi::$corps['POST /panel/shops/3/franchise/delivery-hub/schedule-save'] ?? [];
verifie('créer : la tournée avec le compte du magasin, puis ses horaires et sa fermeture, rattachés à son numéro', ($r['ok'] ?? false) && $r['id'] === 41 && $r['horaires'] === 2 && $r['avertissement'] === null
    && $cs['route_id'] === 41 && $cs['weekday'] === 2 && !array_key_exists('capacity', $cs) && (PanelApi::$corps['POST /panel/shops/3/franchise/delivery-hub/closure-save']['route_id'] ?? 0) === 41, json_encode([$r, $cs]));
remettre();
$_SERVER['HTTP_X_TFB_JETON'] = $jwt;
$GLOBALS['corpsTest'] = ['shop' => 3, 'tournee' => ['name' => 'Midi', 'start_time' => '11:15', 'weekdays' => [1]], 'horaires' => [['weekday' => 1, 'start_time' => '12:00', 'end_time' => '12:30', 'cutoff_time' => '16:00']]];
PanelApi::$repMagasin['POST /panel/shops/3/franchise/delivery-routes/save'] = [200, ['data' => ['id' => 42]]];
PanelApi::$repMagasin['POST /panel/shops/3/franchise/delivery-hub/schedule-save'] = [409, ['status' => 'error', 'description' => 'DELIVERY_CONFLICT']];
$r = wr_clients_tournees();
verifie('un horaire refusé n’annule pas la tournée : il est dit', ($r['ok'] ?? false) && $r['id'] === 42 && $r['horaires'] === 0 && str_contains((string) $r['avertissement'], 'lundi'), json_encode($r));
remettre();
$GLOBALS['corpsTest'] = ['shop' => 3, 'tournee' => ['name' => 'Midi', 'start_time' => '11:15', 'weekdays' => [1]], 'horaires' => [['weekday' => 1, 'start_time' => '12:00', 'end_time' => '', 'cutoff_time' => '16:00']]];
$r = wr_clients_tournees();
verifie('un horaire incomplet : rien n’est envoyé à TF Buddy', str_contains($r['error'] ?? '', 'Lundi') && PanelApi::$vus === [] && ErpApi::$vus === []);
remettre();
$GLOBALS['corpsTest'] = ['shop' => 3, 'tournee' => ['name' => 'Midi', 'start_time' => '11:15', 'weekdays' => [1]]];
$r = wr_clients_tournees();
verifie('sans le compte du magasin, refusée par les comptes du cockpit : « connectez le compte »', ($r['refus'] ?? false) && str_contains($r['texte'] ?? '', 'Connectez le compte TF Buddy du magasin') && ($r['error'] ?? '') === $r['texte'], json_encode($r));
// Le compte du magasin seul, et le bon (04/12/2026, audit fonctionnel, bloquant 1.2) : la tournée, ses horaires et ses
// fermetures ne partent jamais avec le consultant ou l'admin, ni avec le jeton d'un autre magasin.
$jwtDe = static fn (int $shop): string => 'eyJhbGciOiJIUzI1NiJ9.' . rtrim(strtr(base64_encode(json_encode(['exp' => 1795600000, 'sub' => 7, 'id_shop' => $shop])), '+/', '-_'), '=') . '.c2lnbmF0dXJl';
$tour = ['shop' => 3, 'tournee' => ['name' => 'Midi', 'start_time' => '11:15', 'weekdays' => [1]],
    'horaires' => [['weekday' => 1, 'start_time' => '12:00', 'end_time' => '12:30', 'cutoff_time' => '16:00']], 'fermetures' => [['date' => '2026-12-25', 'kind' => 'holiday']]];
remettre(); http_response_code(200);
$GLOBALS['corpsTest'] = $tour;
$r = wr_clients_tournees();
verifie('Nouvelle tournée sans le compte du magasin : 403, rien n’est envoyé (ni consultant, ni admin)', http_response_code() === 403 && ($r['refus'] ?? false) && PanelApi::$vus === [] && ErpApi::$vus === [], json_encode([PanelApi::$vus, ErpApi::$vus]));
remettre(); http_response_code(200);
$_SERVER['HTTP_X_TFB_JETON'] = $jwtDe(4);
$GLOBALS['corpsTest'] = $tour;
$r = wr_clients_tournees();
verifie('Nouvelle tournée avec le jeton d’un autre magasin : 403, son texte, rien n’est envoyé', http_response_code() === 403 && str_contains((string) ($r['error'] ?? ''), 'autre magasin') && PanelApi::$vus === [] && ErpApi::$vus === [], json_encode([$r, PanelApi::$vus], JSON_UNESCAPED_UNICODE));
remettre(); http_response_code(200);
$_SERVER['HTTP_X_TFB_JETON'] = $jwtDe(3);
$GLOBALS['corpsTest'] = $tour;
PanelApi::$repMagasin['POST /panel/shops/3/franchise/delivery-routes/save'] = [401, ['error' => 'PANEL_SESSION_EXPIRED']];
$r = wr_clients_tournees();
verifie('Nouvelle tournée, compte du magasin refusé (401) : dit expiré, le cockpit n’est jamais essayé', http_response_code() === 403 && !empty($r['magasinExpire']) && str_contains((string) ($r['error'] ?? ''), 'expiré')
    && PanelApi::$vus === ['magasin POST /panel/shops/3/franchise/delivery-routes/save'] && ErpApi::$vus === [], json_encode([$r, PanelApi::$vus, ErpApi::$vus], JSON_UNESCAPED_UNICODE));
remettre(); http_response_code(200);
$_SERVER['HTTP_X_TFB_JETON'] = $jwtDe(3);
$GLOBALS['corpsTest'] = $tour;
PanelApi::$repMagasin['POST /panel/shops/3/franchise/delivery-routes/save'] = [0, null];
$r = wr_clients_tournees();
verifie('Nouvelle tournée sans réponse : 504, issue incertaine, rien n’est rejoué', http_response_code() === 504 && !empty($r['incertain']) && str_contains((string) ($r['error'] ?? ''), 'issue incertaine')
    && PanelApi::$vus === ['magasin POST /panel/shops/3/franchise/delivery-routes/save'] && ErpApi::$vus === [], json_encode([$r, PanelApi::$vus]));
remettre(); http_response_code(200);
$_SERVER['HTTP_X_TFB_JETON'] = $jwtDe(3);
$GLOBALS['corpsTest'] = $tour;
PanelApi::$repMagasin['POST /panel/shops/3/franchise/delivery-routes/save'] = [200, ['data' => ['id' => 43]]];
PanelApi::$repMagasin['POST /panel/shops/3/franchise/delivery-hub/closure-save'] = [200, ['data' => ['id' => 9]]];
$r = wr_clients_tournees();
verifie('Nouvelle tournée : un horaire refusé au magasin (401) est dit, le cockpit ne le reprend pas', ($r['ok'] ?? false) && $r['id'] === 43 && $r['horaires'] === 0 && str_contains((string) $r['avertissement'], 'lundi')
    && ErpApi::$vus === [] && array_filter(PanelApi::$vus, static fn ($v) => !str_starts_with($v, 'magasin ')) === [], json_encode([$r, PanelApi::$vus, ErpApi::$vus], JSON_UNESCAPED_UNICODE));
remettre(); http_response_code(200);
$_SERVER['HTTP_X_TFB_JETON'] = $jwtDe(3);
$GLOBALS['corpsTest'] = $tour;
PanelApi::$repMagasin['POST /panel/shops/3/franchise/delivery-routes/save'] = [200, ['data' => ['id' => 44]]];
PanelApi::$repMagasin['POST /panel/shops/3/franchise/delivery-hub/schedule-save'] = [200, ['data' => ['id' => 7]]];
PanelApi::$repMagasin['POST /panel/shops/3/franchise/delivery-hub/closure-save'] = [200, ['data' => ['id' => 8]]];
$r = wr_clients_tournees();
verifie('Nouvelle tournée avec le bon compte : la tournée, son horaire, sa fermeture, par le magasin seul', ($r['ok'] ?? false) && $r['id'] === 44 && $r['horaires'] === 1 && $r['avertissement'] === null && $r['compte'] === 'magasin'
    && PanelApi::$vus === ['magasin POST /panel/shops/3/franchise/delivery-routes/save', 'magasin POST /panel/shops/3/franchise/delivery-hub/schedule-save', 'magasin POST /panel/shops/3/franchise/delivery-hub/closure-save'] && ErpApi::$vus === [], json_encode([$r, PanelApi::$vus]));
remettre();
$_SERVER['HTTP_X_TFB_JETON'] = $jwt;
$GLOBALS['corpsTest'] = ['shop' => 3, 'tournee' => ['name' => 'Midi', 'start_time' => '11:15', 'weekdays' => [1, 2], 'site_ids' => [9]], 'arrets' => [['address' => 'Rue de la Station 14', 'city' => 'Jumet']], 'optimiser' => true];
PanelApi::$repMagasin['POST /panel/shops/3/franchise/delivery-routes/preview'] = [200, ['data' => ['start_time' => '11:15', 'km' => 14.2, 'minutes' => 31, 'service_minutes' => 5, 'wait_minutes' => 0, 'total_minutes' => 36, 'cost' => 12.1, 'schedule_complete' => true, 'optimized' => true]]];
$r = wr_clients_tournees_apercu();
$cp = PanelApi::$corps['POST /panel/shops/3/franchise/delivery-routes/preview'] ?? [];
verifie('l’aperçu : la tournée et ses arrêts non enregistrés, l’ordre optimisé ; km, minutes, coût', ($r['ok'] ?? false) && $r['apercu']['km'] === 14.2 && $r['apercu']['total'] === 36.0 && $r['apercu']['complet'] === true
    && $cp['optimize'] === 1 && !isset($cp['route']['site_ids']) && $cp['sites'][0]['name'] === 'Rue de la Station 14', json_encode([$r, $cp]));
remettre();
$_SERVER['HTTP_X_TFB_JETON'] = $jwt;
$_GET = ['shop' => '3', 'q' => '604'];
PanelApi::$repMagasin['GET /panel/shops/3/franchise/delivery-routes/postcodes?query=604'] = [200, ['postcodes' => [['postal_code' => '6040', 'city' => 'Jumet'], ['postal_code' => '6041', 'city' => 'Gosselies']]]];
$r = ep_clients_tournees_codes();
verifie('les codes postaux proposés par TF Buddy', ($r['ok'] ?? false) && $r['codes'] === [['cp' => '6040', 'ville' => 'Jumet'], ['cp' => '6041', 'ville' => 'Gosselies']], json_encode($r));
$_GET = [];

// --- Le TF Buddy simulé du banc garde les écritures des clients et des offres (décision 19 de l'audit complet du 05/12/2026) ---
// Le banc écrit son état dans sys_get_temp_dir() : le test lui donne un dossier à lui, et ne lance rien s'il ne l'a pas.
remettre();
$dossierBanc = rtrim((string) (getenv('TMPDIR') ?: '/tmp'), '/') . '/tests-clients-banc-' . getmypid();
@mkdir($dossierBanc, 0700, true);
putenv('TMPDIR=' . $dossierBanc);
if (sys_get_temp_dir() !== $dossierBanc) {
    verifie('le banc : un dossier temporaire au test seul', false, sys_get_temp_dir());
} else {
    function bancDonnees(): array
    {
        return ['b2b' => [800 => ['id' => 800, 'is_b2b' => 1, 'company_name' => 'Hainaut Assurances', 'tax_number' => 'BE0412338901', 'email' => 'accueil@exemple.be', 'personal_discount_percent' => 5]],
            'b2c' => [1003 => ['id' => 1003, 'is_b2b' => 0, 'name' => 'LAURA', 'surname' => 'GILLES', 'phone' => '+32470000003']],
            'profil' => [800 => ['score' => 'A', 'credit_enabled' => 1, 'credit_limit' => 2500]],
            'riche' => [['id' => 800, 'is_b2b' => 1, 'company_name' => 'Hainaut Assurances', 'tax_number' => 'BE0412338901', 'personal_discount_percent' => 5, 'profile' => ['score' => 'A']]]];
    }
    require __DIR__ . '/../docs/maquettes/clients-panel/banc/clients_sim.php';
    require __DIR__ . '/../docs/maquettes/clients-panel/banc/offres_sim.php';
    $D = bancDonnees();
    $tfb = static fn (string $m, string $chem, ?array $b = null, array $Q = []) => bancClients($m, $chem, $Q, $b, $D);
    // Un état écrit avant la décision : les trois clés nouvelles prennent leur valeur de départ.
    file_put_contents(bancCliFichier(), json_encode(['clients' => [], 'attributs' => [], 'supprimes' => [], 'produits' => [], 'bureaux' => [], 'lots' => []]));
    $E = bancCliEtat();
    verifie('le banc : un état d’avant la décision se lit (créés, profils, numéro)', $E['crees'] === [] && $E['profils'] === [] && $E['n'] === 3000, json_encode(array_keys($E)));
    bancCliEtat(bancCliDepart());
    // Un particulier créé se relit ; le même téléphone ne crée pas de doublon ; sans téléphone, refus.
    [$c1, $r1] = $tfb('POST', '/shops/3/clients', ['name' => 'Zoé', 'surname' => 'Fictive', 'phone' => '0470 11 22 33']);
    [$c2, $r2] = $tfb('POST', '/shops/3/clients', ['name' => 'Zoé', 'surname' => 'Fictive', 'phone' => '+32 470 11 22 33']);
    [$c3] = $tfb('POST', '/shops/3/clients', ['name' => 'Sans', 'surname' => 'Téléphone']);
    $liste = $tfb('GET', '/shops/3/clients', null, ['type' => 'b2c'])[1];
    $fiche = $tfb('GET', '/shops/3/clients/3000');
    verifie('le banc : un particulier créé se relit dans la liste et dans sa fiche', $c1 === 201 && $r1['client_created'] === true && $r1['data']['id'] === 3000
        && array_column($liste, 'id') === [1003, 3000] && $fiche[0] === 200 && $fiche[1]['client']['surname'] === 'Fictive', json_encode([$r1, $liste, $fiche]));
    verifie('le banc : le même téléphone rend le client déjà là, sans doublon ; sans téléphone, 422', $c2 === 200 && $r2['client_created'] === false && $r2['data']['id'] === 3000 && $c3 === 422 && count($liste) === 2, json_encode([$c2, $r2, $c3]));
    // Une entreprise créée se relit : la liste, la liste riche du panel, la recherche par TVA.
    [$c4, $r4] = $tfb('POST', '/shops/3/clients', ['vat_number' => 'BE 0999.000.222', 'company_name' => 'Traiteur Exemple SRL']);
    $tva = $tfb('POST', '/shops/3/clients/vat-lookup', ['vat_number' => 'BE0999000222']);
    $neuve = $tfb('POST', '/shops/3/clients/vat-lookup', ['vat_number' => 'BE0111222333']);
    $riche = $tfb('GET', '/panel/shops/3/b2b/clients')[1];
    verifie('le banc : une entreprise créée se relit (liste, liste riche, recherche par TVA) ; une TVA inconnue part à VIES', $c4 === 201 && $r4['data']['id'] === 3001 && $r4['data']['tax_number'] === 'BE0999000222'
        && array_column($tfb('GET', '/shops/3/clients', null, ['type' => 'b2b'])[1], 'id') === [800, 3001] && array_column($riche, 'id') === [800, 3001]
        && $tva[1]['client_exists'] === true && $tva[1]['data']['id'] === 3001 && $neuve === null, json_encode([$r4, $tva, $neuve]));
    // Le profil commercial écrit se relit ; un client inconnu : 404, rien de gardé.
    $w = $tfb('PATCH', '/shops/3/clients/800', ['score' => 'C', 'credit_enabled' => 1, 'credit_limit' => 900, 'inconnu' => 1]);
    $x = $tfb('PATCH', '/shops/3/clients/4242', ['score' => 'B']);
    $fiche = $tfb('GET', '/shops/3/clients/800')[1];
    $riche = $tfb('GET', '/panel/shops/3/b2b/clients')[1];
    verifie('le banc : le profil écrit se relit dans la fiche et dans la liste riche ; un client inconnu, 404', $w[0] === 200 && $fiche['profile'] === ['score' => 'C', 'credit_enabled' => 1, 'credit_limit' => 900]
        && $riche[0]['profile']['score'] === 'C' && $x[0] === 404 && !isset(bancCliEtat()['profils']['4242']), json_encode([$w, $fiche, $x]));
    // Les routes B2B du panel : fermées aux comptes du cockpit, ouvertes au compte du magasin (la société d'une demande de bureau).
    $refus = $tfb('POST', '/panel/shops/3/b2b/clients', ['vat_number' => 'BE0888777666']);
    PanelApi::$jetonImpose = 'x.y.banc-magasin';
    $vu = $tfb('POST', '/panel/shops/3/b2b/clients/vat-lookup', ['vat_number' => 'BE0888777666']);
    $cree = $tfb('POST', '/panel/shops/3/b2b/clients', ['vat_number' => 'BE0888777666']);
    $deja = $tfb('POST', '/panel/shops/3/b2b/clients', ['vat_number' => 'BE0888777666']);
    $revu = $tfb('POST', '/panel/shops/3/b2b/clients/vat-lookup', ['vat_number' => 'be 0888 777 666']);
    PanelApi::$jetonImpose = null;
    verifie('le banc : les routes B2B du panel refusent le cockpit ; au magasin, la société se crée une fois, puis « déjà là »', $refus[0] === 404 && $refus[1]['description'] === 'ORDER_NOT_FOUND'
        && $vu[1]['data']['already_added'] === false && !isset($vu[1]['data']['id']) && $cree[0] === 201 && $cree[1]['data']['id'] === 3002
        && $deja[0] === 200 && $deja[1]['data']['already_added'] === true && $deja[1]['data']['id'] === 3002 && $revu[1]['data']['already_added'] === true && $revu[1]['data']['id'] === 3002
        && bancCliEtat()['n'] === 3003, json_encode([$refus, $vu, $cree, $deja, $revu]));
    // Les offres : le client se relit depuis id_client (un nom par client) ; le journal garde chaque écriture.
    bancOffEtat(bancOffDepart());
    [$co, $ro] = bancOffErp('POST', '/offers', ['id_shop' => 3, 'name' => 'Réunion du 18/12', 'id_client' => 3000]);
    bancOffErp('PATCH', '/offers/412', ['id_client' => 3001]);
    $O = array_column(bancOffErp('GET', '/shops/3/offers?include=products,client', null)[1]['data'], null, 'id');
    $J = json_decode((string) file_get_contents($dossierBanc . '/banc-offres-ecrit.json'), true);
    verifie('le banc : le client d’une offre se relit depuis id_client (créée, puis changée)', $co === 201 && $O[$ro['id']]['client']['surname'] === 'Fictive' && $O[412]['client']['company_name'] === 'Traiteur Exemple SRL'
        && $O[411]['client']['surname'] === 'GILLES' && bancOffErp('GET', '/offers/412', null)[1]['client']['id'] === 3001, json_encode($O));
    verifie('le banc : le journal des offres garde chaque écriture, à la suite', is_array($J) && count($J) === 2 && $J[0][0] === 'POST' && $J[0][1]['id_client'] === 3000 && $J[1] === ['PATCH', ['id_client' => 3001]], json_encode($J));
    // Un client que seul le banc des offres connaît garde sa fiche ; sans client, null ; un client supprimé disparaît de l'offre.
    bancOffErp('PATCH', '/offers/412', ['id_client' => 801]);
    bancOffErp('PATCH', '/offers/411', ['id_client' => null]);
    $tfb('DELETE', '/clients/3000');
    $O = array_column(bancOffErp('GET', '/shops/3/offers', null)[1]['data'], null, 'id');
    verifie('le banc : un client des seules offres est gardé ; sans client, null ; un client supprimé quitte la liste et l’offre', $O[412]['client']['company_name'] === 'Centre de formation Horizon'
        && $O[411]['client'] === null && $O[$ro['id']]['client'] === null && array_column($tfb('GET', '/shops/3/clients', null, ['type' => 'b2c'])[1], 'id') === [1003]
        && $tfb('GET', '/shops/3/clients/3000')[0] === 404, json_encode($O));
}
foreach (glob($dossierBanc . '/banc-*') ?: [] as $f) { @unlink($f); }
@rmdir($dossierBanc);
remettre();
echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
