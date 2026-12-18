#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * La garde d'accès d'une session de magasin (shared/src/acces.php, accesRefus), en mode console, sans base ni réseau :
 * la session du magasin 3 (cookie cockpit_m signé avec un secret FICTIF), des doublures pour la base et les réglages.
 *
 *   php shared/bin/tests_acces_magasin.php
 *
 * Ce qui doit rester vrai (05/12/2026, audit complet, part 9, B1 et A6) : un magasin se nomme par un entier positif ou une
 * chaîne de chiffres, rien d'autre ; un décimal (4.0, 4e0, 3.0), un booléen, une chaîne vide, un objet, une liste là où
 * un seul magasin est attendu sont refusés (400), jamais ignorés ; une clé voisine (id_shop, store, Shop, magasin_id) est
 * refusée ; un autre magasin reste refusé (403) ; le sien passe ; le siège passe.
 */

ob_start(); // http_response_code() de la route du briefing, sans en-têtes déjà partis
$GLOBALS['corps'] = [];
final class Db
{
    public static function config(): array { return ['acces' => 'console']; }
    public static function exec(string $q, array $p = []): int { return 0; }
    // La session du magasin 3 est la ligne 7 de panel_acces_connexion (18/12/2026 : le cookie désigne une ligne ouverte).
    public static function row(string $q, array $p = []): ?array { return str_contains($q, 'panel_acces_connexion') && $p === [7, 3] ? ['id' => 7] : null; }
    public static function rows(string $q, array $p = []): array { return []; }
}
const SECRET_FICTIF = 'secret-fictif-du-test-acces';
function setting(string $k, mixed $d = null): mixed
{
    return match ($k) { 'authSecret' => SECRET_FICTIF, default => $d };
}
function authOk(): bool { return false; }
function authEnabled(): bool { return false; }
function authIsSetup(): bool { return false; }
function authSecret(): string { return SECRET_FICTIF; }
function body(): array { return $GLOBALS['corps']; }
function ep_stores(): array { return [['id' => 3, 'nom' => 'Gosselies', 'status' => 'ouvert'], ['id' => 4, 'nom' => 'Halle', 'status' => 'ouvert']]; }
putenv('COCKPIT_ACCES=console');
require __DIR__ . '/../src/acces.php';
require __DIR__ . '/../../panel/src/briefing.php';   // le briefing du lundi : sa route exige ?shop= (sans lui, la garde ne vérifie rien)

$exp = time() + 3600;
$_COOKIE = ['cockpit_m' => "3.7.$exp." . hash_hmac('sha256', "m2|3|7|$exp", SECRET_FICTIF)];

$reussis = 0; $echecs = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void
{
    global $reussis, $echecs;
    if ($vrai) { $reussis++; echo "  ok  $quoi\n"; return; }
    $echecs++; echo "  KO  $quoi" . ($detail !== '' ? " — $detail" : '') . "\n";
}
/** La garde pour une requête : [code, message] ou null (passe). Le corps est donné en JSON, comme il arrive. */
function garde(string $m, string $p, array $get, ?string $json = null): ?array
{
    $_GET = $get; $_SERVER['REQUEST_METHOD'] = $m;
    $GLOBALS['corps'] = $json === null ? [] : (json_decode($json, true) ?? []);
    $r = accesRefus($m, $p);
    return $r === null ? null : [$r[0], (string) ($r[1]['message'] ?? $r[1]['error'] ?? '')];
}
$code = static fn (?array $r): int => $r === null ? 200 : $r[0];

echo "La garde d'une session du magasin 3\n";
ok('son magasin (?shop=3) : passe', garde('GET', '/dashboard/barre/notifications', ['shop' => '3']) === null);
ok('son magasin dans le corps ({"shop":3}, {"shop":"3"}) : passe', garde('POST', '/dashboard/assistance/demande', [], '{"shop":3}') === null && garde('POST', '/dashboard/assistance/demande', [], '{"shop":"3"}') === null);
ok('un shop null dans le corps : absent, passe', garde('POST', '/dashboard/assistance/demande', ['shop' => '3'], '{"shop":null}') === null);
ok('une liste de ses magasins (shops: [3], ?shops[]=3) : passe', garde('POST', '/dashboard/promotions', [], '{"shop":"3","shops":[3]}') === null && garde('GET', '/dashboard/reglages/profil', ['shops' => ['3']]) === null);
ok('un autre magasin (?shop=4, {"shop":4}) : 403', $code(garde('GET', '/dashboard/barre/notifications', ['shop' => '4'])) === 403 && $code(garde('POST', '/dashboard/assistance/demande', [], '{"shop":4}')) === 403);
ok('« 03 », « 3,4 », shops [3,4] : 403', $code(garde('GET', '/dashboard/reglages/profil', ['shop' => '03'])) === 403 && $code(garde('GET', '/dashboard/reglages/profil', ['shop' => '3,4'])) === 403
    && $code(garde('POST', '/dashboard/promotions', [], '{"shop":3,"shops":[3,4]}')) === 403);

echo "\nB1 : un magasin décimal, booléen, vide, objet est refusé (400), jamais ignoré\n";
foreach ([
    ['POST', '/dashboard/assistance/demande', '{"shop":4.0,"domaine":"sales"}'],
    ['POST', '/dashboard/reglages/profil/langue', '{"shop":4.5}'],
    ['POST', '/assistant/magasin/modeles/1/supprimer', '{"shop":4.0}'],
    ['POST', '/helpdesk/magasin', '{"shop":4e0}'],
    ['POST', '/dashboard/assistance/demande', '{"shop":3.0}'],
    ['POST', '/dashboard/assistance/demande', '{"shop":3.9}'],
    ['POST', '/dashboard/assistance/demande', '{"shop":true}'],
    ['POST', '/dashboard/assistance/demande', '{"shop":false}'],
    ['POST', '/dashboard/assistance/demande', '{"shop":""}'],
    ['POST', '/dashboard/assistance/demande', '{"shop":0}'],
    ['POST', '/dashboard/assistance/demande', '{"shop":-3}'],
    ['POST', '/dashboard/assistance/demande', '{"shop":"4abc"}'],
    ['POST', '/dashboard/assistance/demande', '{"shop":"+3"}'],
    ['POST', '/dashboard/assistance/demande', '{"shop":{"id":3}}'],
    ['POST', '/dashboard/assistance/demande', '{"shop":[3]}'],
    ['POST', '/dashboard/assistance/demande', '{"shop":3,"magasinId":4.0}'],
    ['POST', '/dashboard/promotions', '{"shop":3,"shops":[3.0]}'],
    ['POST', '/dashboard/promotions', '{"shop":3,"shops":[{"id":3}]}'],
    ['POST', '/dashboard/promotions', '{"shop":3,"shops":[]}'],
] as [$m, $p, $j]) {
    $r = garde($m, $p, [], $j);
    ok("$m $p $j : 400", $code($r) === 400 && str_contains($r[1] ?? '', 'Magasin illisible'), json_encode($r));
}
ok('?shop= (vide) : 400', $code(garde('GET', '/dashboard/reglages/profil', ['shop' => ''])) === 400);
ok('?shop[]=3 (liste là où un seul magasin est attendu) : 400', $code(garde('GET', '/dashboard/reglages/profil', ['shop' => ['3']])) === 400);
ok('?shops[a][b]=3 (liste de listes) : 400', $code(garde('GET', '/dashboard/reglages/profil', ['shops' => ['a' => ['b' => '3']]])) === 400);

echo "\nA6 : une clé voisine du magasin est refusée (400)\n";
foreach ([['id_shop' => '4'], ['store' => '4'], ['shop' => '3', 'Shop' => '4'], ['magasin_id' => '4'], ['STORE_ID' => '3']] as $g) {
    ok('?' . http_build_query($g) . ' : 400', $code(garde('GET', '/dashboard/reglages/profil', $g)) === 400);
}
ok('{"shop":3,"id_shop":4} : 400', $code(garde('POST', '/dashboard/assistance/demande', [], '{"shop":3,"id_shop":4}')) === 400);
ok('un champ sans rapport (« boutique », « storage ») : passe', garde('POST', '/dashboard/assistance/demande', [], '{"shop":3,"boutique":"x","storage":1}') === null);

echo "\nDécision 22 (05/12/2026) : la « Note Google » du rail se lit sous /dashboard, pour le magasin de la session\n";
ok('GET /dashboard/marketing/note-google?shop=3 : passe', garde('GET', '/dashboard/marketing/note-google', ['shop' => '3']) === null);
ok('la note d\'un autre magasin (?shop=4, ?shop=03, ?shops[]=4) : 403', $code(garde('GET', '/dashboard/marketing/note-google', ['shop' => '4'])) === 403
    && $code(garde('GET', '/dashboard/marketing/note-google', ['shop' => '03'])) === 403 && $code(garde('GET', '/dashboard/marketing/note-google', ['shop' => '3', 'shops' => ['4']])) === 403);
ok('GET /marketing/avis, la réputation de tout le réseau : au siège (403)', $code(garde('GET', '/marketing/avis', [])) === 403 && $code(garde('GET', '/marketing/avis', ['shop' => '3'])) === 403);

echo "\nLe briefing du lundi (12/12/2026) : le magasin de la session seulement, et la route exige ?shop=\n";
ok('GET /dashboard/briefing?shop=3 : passe', garde('GET', '/dashboard/briefing', ['shop' => '3']) === null);
ok('GET /dashboard/briefing?shop=4 (un autre magasin) : 403', $code(garde('GET', '/dashboard/briefing', ['shop' => '4'])) === 403);
ok('POST /dashboard/briefing/defis {"shop":4} : 403', $code(garde('POST', '/dashboard/briefing/defis', [], '{"shop":4,"semaine":"2026-12-14","reponses":{}}')) === 403);
ok('POST /dashboard/briefing/defis {"shop":3} : passe', garde('POST', '/dashboard/briefing/defis', [], '{"shop":3,"semaine":"2026-12-14","reponses":{}}') === null);
$_GET = []; $_SERVER['REQUEST_METHOD'] = 'GET'; http_response_code(200);
$rb = garde('GET', '/dashboard/briefing', []) === null ? brfRoute('GET', '/dashboard/briefing') : null;
ok('GET /dashboard/briefing sans shop : la garde laisse passer, la route répond 400', is_array($rb) && isset($rb['error']) && http_response_code() === 400);
$GLOBALS['corps'] = ['semaine' => '2026-12-14', 'reponses' => []]; $_SERVER['REQUEST_METHOD'] = 'POST'; http_response_code(200);
$rb = brfRoute('POST', '/dashboard/briefing/defis');
ok('POST /dashboard/briefing/defis sans shop : 400', is_array($rb) && isset($rb['error']) && http_response_code() === 400);
http_response_code(200);

echo "\nCe qui ne change pas\n";
ok('écran du siège : 403', $code(garde('GET', '/helpdesk/cases', ['shop' => '3'])) === 403);
ok('le corps d\'un GET n\'est pas lu', garde('GET', '/dashboard/reglages/profil', ['shop' => '3'], '{"shop":4.0}') === null);

echo "\n" . ($echecs === 0 ? "OK : $reussis vérifications" : "ÉCHEC : $echecs sur " . ($reussis + $echecs)) . "\n";
exit($echecs === 0 ? 0 : 1);
