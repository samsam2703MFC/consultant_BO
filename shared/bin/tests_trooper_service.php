#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du jeton de service de Trooper (shared/src/trooper_service.php, 04/12/2026) : sans base, sans réseau.
 *
 *   php shared/bin/tests_trooper_service.php
 *
 * Ce que le jeton laisse passer (lectures hors routes fermées, aperçu d'un rapport sans envoi, écritures de la
 * Formation hors tablettes et hors gestion des tablettes), ce qu'il refuse, le jeton lui-même (absent, court, faux, bon),
 * la liste des routes de lecture tirée du routeur (shared/public/api/index.php), servie à GET /trooper/routes ; la garde
 * (accesRefus) : l'en-tête de Trooper présent, son jeton SEUL décide (401, 403), jamais l'accès ouvert ni une session ;
 * les examens de la Formation (formation/src/examens.php) ouverts au jeton sur ses routes, comme au siège.
 */

// --- doublures : clés, base, session (aucune base, aucune session) -----------------------------------------------
$GLOBALS['cles'] = [];
function erpCle(string $nom): string { return $GLOBALS['cles'][$nom] ?? ''; }
final class Db
{
    public static function config(): array { return ['acces' => 'console']; }
    public static function exec(string $q, array $p = []): int { return 0; }
    public static function row(string $q, array $p = []): ?array { return ['n' => 1]; }   // examens : tables déjà remplies
    public static function rows(string $q, array $p = []): array { return []; }
}
function authOk(): bool { return false; }
function authEnabled(): bool { return false; }
function authIsSetup(): bool { return false; }
function authSecret(): string { return ''; }
function foRefus(int $code, string $msg): array { return ['code' => $code, 'error' => $msg]; }
putenv('COCKPIT_ACCES');

require __DIR__ . '/../src/trooper_service.php';
require __DIR__ . '/../src/acces.php';
require __DIR__ . '/../../formation/src/examens.php';

$reussis = 0; $echecs = 0;
function ok(string $quoi, bool $vrai): void
{
    global $reussis, $echecs;
    if ($vrai) { $reussis++; return; }
    $echecs++; fwrite(STDERR, "ÉCHEC : $quoi\n");
}

// --- les routes permises ------------------------------------------------------------------------------------------
ok('GET /stores permis', trooperRoutePermise('GET', '/stores', []));
ok('GET /coffre refusé', !trooperRoutePermise('GET', '/coffre/cles', []));
ok('POST /sync refusé', !trooperRoutePermise('POST', '/ventes/sync', []));
ok('aperçu sans envoi permis', trooperRoutePermise('POST', '/rapports/apercu', ['blocs' => ['ca']]));
ok('aperçu avec envoi refusé', !trooperRoutePermise('POST', '/rapports/apercu', ['envoyer' => true]));
ok('écriture Formation permise', trooperRoutePermise('PUT', '/formation/modules/12', []));
ok('tablette refusée', !trooperRoutePermise('POST', '/formation/sop/tablette/x', []));
ok('POST ailleurs refusé', !trooperRoutePermise('POST', '/stores', []));
// en plus du brief
ok('aperçu avec destinataires refusé', !trooperRoutePermise('POST', '/rapports/apercu', ['blocs' => ['ca'], 'destinataires' => ['a@b.be']]));
ok('aperçu en PUT refusé', !trooperRoutePermise('PUT', '/rapports/apercu', []));
ok('GET /auth refusé', !trooperRoutePermise('GET', '/auth/etat', []));
ok('GET /acces refusé', !trooperRoutePermise('GET', '/acces/codes', []));
ok('GET /admin refusé', !trooperRoutePermise('GET', '/admin', []));
ok('GET d’une route qui lance un travail refusé', !trooperRoutePermise('GET', '/metadonnee/cron', []));
ok('DELETE Formation permis', trooperRoutePermise('DELETE', '/formation/modules/12', []));
ok('PATCH Formation permis', trooperRoutePermise('PATCH', '/formation/sop/3', []));
ok('POST /formation seul refusé', !trooperRoutePermise('POST', '/formation', []));
ok('PATCH ailleurs refusé', !trooperRoutePermise('PATCH', '/stores/budgets', []));
ok('DELETE ailleurs refusé', !trooperRoutePermise('DELETE', '/fil/notes/3', []));
ok('méthode inconnue refusée', !trooperRoutePermise('HEAD', '/stores', []));
ok('chemin avec .. refusé', !trooperRoutePermise('POST', '/formation/../coffre/cles', []));
ok('chemin avec // refusé', !trooperRoutePermise('GET', '//coffre/cles', []));
// la gestion des tablettes : ni lecture ni écriture
ok('GET /formation/tablettes refusé', !trooperRoutePermise('GET', '/formation/tablettes', []));
ok('POST /formation/tablettes refusé', !trooperRoutePermise('POST', '/formation/tablettes', []));
ok('POST nouveau PIN refusé', !trooperRoutePermise('POST', '/formation/tablettes/3/pin', []));
ok('PATCH d’une tablette refusé', !trooperRoutePermise('PATCH', '/formation/tablettes/3', []));
ok('DELETE d’un appareil refusé', !trooperRoutePermise('DELETE', '/formation/tablettes/appareils/4', []));

// --- le jeton -----------------------------------------------------------------------------------------------------
$bon = str_repeat('a1', 24);   // 48 caractères, comme bin2hex(random_bytes(24))
$GLOBALS['cles']['trooper_jeton_service'] = $bon;
unset($_SERVER['HTTP_X_TROOPER_JETON']);
ok('jeton absent refusé', !trooperJetonOk());
$_SERVER['HTTP_X_TROOPER_JETON'] = '';
ok('jeton vide refusé', !trooperJetonOk());
$_SERVER['HTTP_X_TROOPER_JETON'] = $bon;
ok('bon jeton (48 caractères) accepté', trooperJetonOk());
$_SERVER['HTTP_X_TROOPER_JETON'] = str_repeat('b2', 24);
ok('mauvais jeton refusé', !trooperJetonOk());
$_SERVER['HTTP_X_TROOPER_JETON'] = $bon;
$GLOBALS['cles']['trooper_jeton_service'] = '';
ok('aucun jeton rangé : refusé', !trooperJetonOk());
$GLOBALS['cles']['trooper_jeton_service'] = 'court';
$_SERVER['HTTP_X_TROOPER_JETON'] = 'court'; ok('jeton court refusé', !trooperJetonOk());
$trente2 = str_repeat('c', 32);
$GLOBALS['cles']['trooper_jeton_service'] = $trente2;
$_SERVER['HTTP_X_TROOPER_JETON'] = $trente2;
ok('jeton de 32 caractères accepté', trooperJetonOk());
$_SERVER['HTTP_X_SERVICE_TOKEN'] = $trente2; unset($_SERVER['HTTP_X_TROOPER_JETON']);
ok('le jeton dans X-Service-Token ne compte pas', !trooperJetonOk());
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);

// --- les routes de lecture ----------------------------------------------------------------------------------------
$routes = trooperRoutesLecture();
ok('les routes de lecture se lisent', isset($routes['/stores']));
ok('une centaine de routes au moins', count($routes) >= 100);
ok('/trooper/routes n’y est pas', !isset($routes['/trooper/routes']));
ok('aucune route fermée', !array_filter(array_keys($routes), static fn ($p) => preg_match(TROOPER_INTERDITS, (string) $p) === 1));
ok('chaque route permise au jeton', !array_filter(array_keys($routes), static fn ($p) => !trooperRoutePermise('GET', (string) $p, [])));
ok('le commentaire qui précède la route', str_contains($routes['/promotions/reseau'] ?? '', "Tableau d'analyse"));
ok('chemin → commentaire (texte)', !array_filter($routes, static fn ($c) => !is_string($c)));

// --- la garde : l'en-tête de Trooper présent, son jeton SEUL décide --------------------------------------------------
$GLOBALS['cles']['trooper_jeton_service'] = $bon;
unset($_SERVER['HTTP_X_TROOPER_JETON']);
ok('sans en-tête : pas une requête de Trooper', !trooperRequete());
$_SERVER['HTTP_X_TROOPER_JETON'] = '';
ok('en-tête vide : une requête de Trooper', trooperRequete());
ok('en-tête vide : 401', (trooperFerme()[0] ?? 0) === 401);
$_SERVER['HTTP_X_TROOPER_JETON'] = str_repeat('b2', 24);
ok('mauvais jeton : 401', (trooperFerme()[0] ?? 0) === 401);
$_SERVER['HTTP_X_TROOPER_JETON'] = $bon;
$f = trooperFerme();
ok('bon jeton, route fermée : 403 « route fermée à Trooper »', $f[0] === 403 && ($f[1]['message'] ?? '') === 'route fermée à Trooper');
// accesRefus : l'accès ouvert laisse tout passer… sauf une requête de Trooper, que son jeton seul décide.
putenv('COCKPIT_ACCES=ouvert');
unset($_SERVER['HTTP_X_TROOPER_JETON']);
ok('accès ouvert, sans en-tête : passe', accesRefus('GET', '/meta') === null);
$_SERVER['HTTP_X_TROOPER_JETON'] = 'faux';
ok('accès ouvert, mauvais jeton : 401, pas de repli', (accesRefus('GET', '/meta')[0] ?? 0) === 401);
$_SERVER['HTTP_X_TROOPER_JETON'] = '';
ok('accès ouvert, jeton vide : 401, pas de repli', (accesRefus('GET', '/meta')[0] ?? 0) === 401);
$_SERVER['HTTP_X_TROOPER_JETON'] = $bon;
ok('bon jeton, route non ouverte par la garde : 403', (accesRefus('GET', '/dashboard/achats/document')[0] ?? 0) === 403);
ok('bon jeton, ouverte par la garde ($service) : passe', accesRefus('GET', '/meta', true) === null);
putenv('COCKPIT_ACCES=console');
unset($_SERVER['HTTP_X_TROOPER_JETON']);
ok('accès console, sans en-tête ni session : 401 habituel', (accesRefus('GET', '/meta')[1]['connexion'] ?? '') === 'acces');
putenv('COCKPIT_ACCES');

// --- les examens de la Formation : le siège, le Recrutement… et Trooper sur ses routes ----------------------------------
$GLOBALS['cles']['trooper_jeton_service'] = $bon;
unset($_SERVER['HTTP_X_TROOPER_JETON']);
ok('examens sans jeton ni session : 403', (exRoute('GET', '/formation/examens/banque')['code'] ?? 0) === 403);
$_SERVER['HTTP_X_TROOPER_JETON'] = 'faux';
ok('examens, mauvais jeton : 403', (exRoute('GET', '/formation/examens/banque')['code'] ?? 0) === 403);
$_SERVER['HTTP_X_TROOPER_JETON'] = $bon;
ok('examens, jeton de Trooper : la banque se lit', isset(exRoute('GET', '/formation/examens/banque')['themes']));
ok('examens, jeton de Trooper, route fermée (import) : 403', (exRoute('GET', '/formation/examens/import')['code'] ?? 0) === 403);
unset($_SERVER['HTTP_X_TROOPER_JETON']);

echo "Trooper (jeton de service) : $reussis vérifications passées" . ($echecs ? ", $echecs en échec" : '') . "\n";
exit($echecs ? 1 : 0);
