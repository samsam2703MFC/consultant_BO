#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du jeton de service de Trooper (shared/src/trooper_service.php, 04/12/2026) : sans base, sans réseau.
 *
 *   php shared/bin/tests_trooper_service.php
 *
 * Ce que le jeton laisse passer (lectures hors routes fermées, aperçu d'un rapport sans envoi, écritures de la
 * Formation hors tablettes), ce qu'il refuse, le jeton lui-même (absent, court, faux, bon), et la liste des routes de
 * lecture tirée du routeur (shared/public/api/index.php), servie à GET /trooper/routes.
 */

// --- doublure : erpCle lit ses clés dans un tableau (aucune base) ------------------------------------------------
$GLOBALS['cles'] = [];
function erpCle(string $nom): string { return $GLOBALS['cles'][$nom] ?? ''; }

require __DIR__ . '/../src/trooper_service.php';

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

echo "Trooper (jeton de service) : $reussis vérifications passées" . ($echecs ? ", $echecs en échec" : '') . "\n";
exit($echecs ? 1 : 0);
