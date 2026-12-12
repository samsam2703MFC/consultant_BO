#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du jeton de service de Trooper (shared/src/trooper_service.php, 04/12/2026) : sans base, sans réseau.
 *
 *   php shared/bin/tests_trooper_service.php
 *
 * Ce que le jeton laisse passer (lectures hors routes fermées, aperçu d'un rapport sans envoi, écritures de la
 * Formation hors tablettes et hors gestion des tablettes, imports et envoi compris, exprès), ce qu'il refuse, le jeton
 * lui-même (absent, court, faux, bon), la liste des routes de lecture tirée du routeur (shared/public/api/index.php),
 * servie à GET /trooper/routes (un objet JSON, même vide) ; les liens « capacité » (R31) : routes fermées (/suivi/lien,
 * /dashboard/social/ouvrir), champs retirés et jetons masqués dans ce qu'il lit, liens de lecture des photos gardés ; le
 * refus de trooper_jeton.php sans --remplacer ; la garde (accesRefus) : l'en-tête de Trooper présent, son jeton SEUL
 * décide (401, 403), jamais l'accès ouvert ni une session ; les examens de la Formation (formation/src/examens.php)
 * ouverts au jeton sur ses routes, comme au siège.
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
// Les imports et l'envoi de la Formation restent ouverts au jeton EXPRÈS (R12 : parité avec Troop) — TROOPER_INTERDITS
// ne filtre que les lectures (GET) ; en écriture, seules les tablettes sont fermées.
ok('POST /formation/sop/importer ouvert exprès', trooperRoutePermise('POST', '/formation/sop/importer', []));
ok('POST /formation/ref/importer-crm ouvert exprès', trooperRoutePermise('POST', '/formation/ref/importer-crm', []));
ok('POST /formation/ref/importer-panel ouvert exprès', trooperRoutePermise('POST', '/formation/ref/importer-panel', []));
ok('POST /formation/mediatheque/envoi ouvert exprès', trooperRoutePermise('POST', '/formation/mediatheque/envoi', []));
ok('PUT d’un morceau de l’envoi ouvert exprès', trooperRoutePermise('PUT', '/formation/mediatheque/envoi/' . str_repeat('ab', 16), []));
ok('le même chemin en lecture (GET …/importer) reste fermé', !trooperRoutePermise('GET', '/formation/sop/importer', []));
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
// les liens « capacité » (R31) : une route dont c'est l'objet est fermée au jeton, en lecture comme en écriture
ok('GET /suivi/lien refusé (le lien de la page du franchisé)', !trooperRoutePermise('GET', '/suivi/lien', []));
ok('GET /dashboard/social/ouvrir refusé (une session de l’espace boutique du Social)', !trooperRoutePermise('GET', '/dashboard/social/ouvrir', []));
ok('GET /suivi/tableau reste permis', trooperRoutePermise('GET', '/suivi/tableau', []));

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

// --- shared/bin/trooper_jeton.php : un jeton rangé ne se remplace qu'avec --remplacer (R32) -------------------------
$refus = trooperJetonRemplacementRefuse(str_repeat('e5', 24), []);
ok('jeton déjà rangé, sans --remplacer : refusé', is_string($refus) && $refus !== '');
ok('le refus dit ce que le remplacement coupe : cockpit, Marketing, Social, et comment faire', is_string($refus)
    && str_contains($refus, 'cockpit') && str_contains($refus, 'Marketing') && str_contains($refus, 'Social') && str_contains($refus, '--remplacer'));
ok('jeton déjà rangé, avec --remplacer : tiré', trooperJetonRemplacementRefuse(str_repeat('e5', 24), ['--remplacer']) === null);
ok('aucun jeton rangé : tiré, sans option', trooperJetonRemplacementRefuse('', []) === null);
ok('un autre argument ne vaut pas --remplacer', trooperJetonRemplacementRefuse('court', ['--remplace']) !== null);
// Le script lui-même : la clé relue avant d'écrire, le refus avant erpCleEcrire, l'option lue dans ses arguments.
$script = (string) file_get_contents(__DIR__ . '/trooper_jeton.php');
$avant = strpos($script, 'trooperJetonRemplacementRefuse(erpCle(');
ok('trooper_jeton.php : le refus est posé avant l’écriture de la clé', $avant !== false && $avant < (int) strpos($script, 'erpCleEcrire('));

// --- les routes de lecture ----------------------------------------------------------------------------------------
$routes = trooperRoutesLecture();
ok('les routes de lecture se lisent', isset($routes['/stores']));
ok('une centaine de routes au moins', count($routes) >= 100);
ok('/trooper/routes n’y est pas', !isset($routes['/trooper/routes']));
ok('/suivi/lien n’y est pas (R31)', !isset($routes['/suivi/lien']) && isset($routes['/suivi/tableau']));
ok('aucune route fermée', !array_filter(array_keys($routes), static fn ($p) => preg_match(TROOPER_INTERDITS, (string) $p) === 1));
ok('chaque route permise au jeton', !array_filter(array_keys($routes), static fn ($p) => !trooperRoutePermise('GET', (string) $p, [])));
ok('le commentaire qui précède la route', str_contains($routes['/promotions/reseau'] ?? '', "Tableau d'analyse"));
ok('chemin → commentaire (texte)', !array_filter($routes, static fn ($c) => !is_string($c)));
// GET /trooper/routes rend un objet JSON, même vide (R32) : routeur illisible → {} et non [].
$jsonOpts = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;   // ceux du routeur
ok('GET /trooper/routes : un objet JSON {chemin: commentaire}', str_starts_with((string) json_encode(trooperBibliotheque(), $jsonOpts), '{"/'));
ok('routeur illisible : aucune route', trooperRoutesLecture(__DIR__ . '/introuvable.php') === []);
ok('routeur illisible : GET /trooper/routes rend {} (un objet vide, pas une liste)', json_encode(trooperBibliotheque(__DIR__ . '/introuvable.php'), $jsonOpts) === '{}');
ok('le routeur relu ensuite : rien de perdu', isset(trooperRoutesLecture()['/stores']));

// --- les champs de lien « capacité » retirés de ce que lit Trooper (R31) ; les liens de lecture restent ------------------
// Les formes sont celles des gestionnaires (vcIcsUrl, ep_visites_reglages, ep_rapports, nlReglages, suLien) ; la liste des
// Masters est essayée sur le vrai calcul (consultant/bin/tests_masters.php), le texte du courriel du franchisé sur le vrai
// rendu (consultant/bin/tests_suivi.php).
$J = str_repeat('d4', 16);   // le jeton d'un lien (32 caractères)
$ics = 'https://cockpit.test/api/cockpit/consultants/u6/visites.ics?jeton=' . $J;
$g = trooperExpurger('/consultants/gestion', ['consultant' => ['id' => 'u6', 'nom' => 'Sam', 'ics' => $ics],
    'consultants' => [['id' => 'u6', 'nom' => 'Sam', 'ics' => $ics], ['id' => 'u7', 'nom' => 'Léa', 'ics' => $ics]],
    'agenda' => ['ics' => $ics, 'webcal' => 'webcal://cockpit.test/api/cockpit/consultants/u6/visites.ics?jeton=' . $J, 'invitations' => true],
    'visites' => [['id' => 7, 'shop' => '4']]]);
ok('/consultants/gestion : ni flux ICS ni webcal (consultant, consultants, agenda)', !str_contains((string) json_encode($g), $J)
    && !array_key_exists('ics', $g['consultant']) && !array_filter($g['consultants'], static fn ($c) => array_key_exists('ics', $c))
    && !array_key_exists('ics', $g['agenda']) && !array_key_exists('webcal', $g['agenda']));
ok('/consultants/gestion : le reste intact', $g['consultants'][1]['nom'] === 'Léa' && $g['agenda']['invitations'] === true && $g['visites'] === [['id' => 7, 'shop' => '4']]);
ok('/consultants/gestion sans consultant choisi (null) : rien ne casse', trooperExpurger('/consultants/gestion', ['consultant' => null, 'agenda' => ['ics' => null, 'webcal' => null]])
    === ['consultant' => null, 'agenda' => []]);
$g = trooperExpurger('/visites/reglages', ['cron' => ['heure' => '07:00'], 'cronUrl' => 'https://cockpit.test/api/cockpit/visites/cron?jeton=' . $J, 'seuils' => ['escaladeJours' => 3]]);
ok('/visites/reglages : sans cronUrl (le jeton des visites, clé des pages des franchisés et des flux ICS)', $g === ['cron' => ['heure' => '07:00'], 'seuils' => ['escaladeJours' => 3]]);
$g = trooperExpurger('/rapports', ['rapports' => [['id' => 1, 'nom' => 'CA du lundi']], 'cronUrl' => 'https://cockpit.test/api/cockpit/rapports/cron?jeton=' . $J, 'blocs' => []]);
ok('/rapports : sans cronUrl (le jeton des rapports)', $g === ['rapports' => [['id' => 1, 'nom' => 'CA du lundi']], 'blocs' => []]);
$g = trooperExpurger('/marketing/newsletter', ['reglages' => ['dispatch' => true, 'cron' => 'https://cockpit.test/api/cockpit/marketing/newsletter/cron?jeton=' . $J, 'cronDernier' => null], 'campagnes' => []]);
ok('/marketing/newsletter : sans reglages.cron (le jeton des envois)', $g === ['reglages' => ['dispatch' => true, 'cronDernier' => null], 'campagnes' => []]);
ok('/marketing/newsletter d’un magasin (reglages null) : inchangé', trooperExpurger('/marketing/newsletter', ['reglages' => null]) === ['reglages' => null]);
// Un lien dans un texte (l'aperçu d'un courriel, du HTML) : le texte reste, le jeton du lien est masqué.
$g = trooperExpurger('/suivi/preparation', ['odj' => ['sujet' => 'Visite du 26/10', 'texte' => "Vos rapports sont sur votre page : https://cockpit.test/suivi/?shop=4&jeton=$J\n\nÀ bientôt"],
    'html' => '<a href="https://cockpit.test/audit/?d=3&amp;jeton=' . $J . '">Répondre</a>']);
ok('un lien dans un texte : le jeton masqué, le texte gardé', !str_contains((string) json_encode($g), $J)
    && $g['odj']['texte'] === "Vos rapports sont sur votre page : https://cockpit.test/suivi/?shop=4&jeton=…\n\nÀ bientôt"
    && $g['html'] === '<a href="https://cockpit.test/audit/?d=3&amp;jeton=…">Répondre</a>' && $g['odj']['sujet'] === 'Visite du 26/10');
// Les liens de LECTURE restent : photos signées (20 min) des tâches, et ce qui n'est pas un lien.
$photos = ['photos' => [['tache' => 'Vitrine', 'url' => 'https://r2.test/a.jpg?X-Amz-Expires=1200&X-Amz-Security-Token=t0k&X-Amz-Signature=5ig']], 'validite' => 1200];
ok('/pwa/tasks/photos : les URL signées des photos intactes', trooperExpurger('/pwa/tasks/photos', $photos) === $photos);
ok('une écriture de la Formation : son jeton d’envoi (le sien) reste', trooperExpurger('/formation/mediatheque/envoi', ['ok' => true, 'jeton' => $J, 'morceau' => 4]) === ['ok' => true, 'jeton' => $J, 'morceau' => 4]);
ok('une réponse qui n’est pas un tableau passe telle quelle', trooperExpurger('/meta', null) === null && trooperExpurger('/meta', 'texte') === 'texte');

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
// La garde telle que le routeur la pose ($service = jeton et route) : GET /suivi/lien avec le jeton → 403.
$garde = static fn (string $m, string $p): ?array => accesRefus($m, $p, trooperJetonOk() && trooperRoutePermise($m, $p, []));
ok('bon jeton, GET /suivi/lien : 403 « route fermée à Trooper »', ($garde('GET', '/suivi/lien')[0] ?? 0) === 403);
ok('bon jeton, GET /dashboard/social/ouvrir : 403', ($garde('GET', '/dashboard/social/ouvrir')[0] ?? 0) === 403);
ok('bon jeton, GET /suivi/tableau : passe', $garde('GET', '/suivi/tableau') === null);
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
ok('examens, jeton de Trooper, lecture fermée (GET …/import) : 403',(exRoute('GET', '/formation/examens/import')['code'] ?? 0) === 403);
unset($_SERVER['HTTP_X_TROOPER_JETON']);

// --- le jeton Bureaux (12/12/2026) : une liste fermée de routes, jamais plus -------------------------------------------
$GLOBALS['cles']['trooper_jeton_service'] = $bon;
$bx = str_repeat('b', 48);
$GLOBALS['cles']['trooper_jeton_bureaux'] = $bx;
ok('Bureaux : GET /trooper/bureaux', trooperBureauxPermise('GET', '/trooper/bureaux'));
ok('Bureaux : GET un lead', trooperBureauxPermise('GET', '/trooper/bureaux/meta/42'));
ok('Bureaux : GET une demande', trooperBureauxPermise('GET', '/trooper/bureaux/questionnaire/7'));
ok('Bureaux : PUT relier', trooperBureauxPermise('PUT', '/trooper/bureaux/meta/42'));
ok('Bureaux : GET /stores', trooperBureauxPermise('GET', '/stores'));
foreach ([['GET', '/metadonnee/leads'], ['PUT', '/metadonnee/leads/5'], ['POST', '/trooper/bureaux'], ['PUT', '/trooper/bureaux/questionnaire/5'],
          ['GET', '/trooper/bureaux/meta/5/x'], ['GET', '/trooper/bureaux/meta/12345678901'], ['GET', '/trooper/bureaux/meta/../5'], ['GET', '/dashboard/bureaux-dev'], ['GET', '/trooper/routes']] as [$m, $p]) {
    ok("Bureaux : $m $p refusé", !trooperBureauxPermise($m, $p));
}
ok('Trooper : lit GET /trooper/bureaux (une lecture)', trooperRoutePermise('GET', '/trooper/bureaux', []) && trooperRoutePermise('GET', '/trooper/bureaux/meta/5', []));
foreach (['/trooper/bureaux/meta/5', '/trooper/bureaux'] as $p) {
    ok("Trooper : PUT $p reste fermé", !trooperRoutePermise('PUT', $p, []));
}
$_SERVER['HTTP_X_TROOPER_JETON'] = $bx;
ok('Bureaux : jeton reconnu', trooperJetonBureauxOk() && !trooperJetonOk());
ok('Bureaux : refus 403 sur une route fermée', trooperFerme()[0] === 403);
$gardeBx = static fn (string $m, string $p): ?array => accesRefus($m, $p, (trooperJetonOk() && trooperRoutePermise($m, $p, [])) || (trooperJetonBureauxOk() && trooperBureauxPermise($m, $p)));
ok('Bureaux : la garde laisse passer GET /trooper/bureaux', $gardeBx('GET', '/trooper/bureaux') === null);
ok('Bureaux : la garde ferme GET /meta (403)', ($gardeBx('GET', '/meta')[0] ?? 0) === 403);
$_SERVER['HTTP_X_TROOPER_JETON'] = $bon;
ok('Trooper : la garde ferme le PUT du Bureaux (403)', ($gardeBx('PUT', '/trooper/bureaux/meta/5')[0] ?? 0) === 403);
$_SERVER['HTTP_X_TROOPER_JETON'] = $bx;
$GLOBALS['cles']['trooper_jeton_bureaux'] = 'court';
ok('Bureaux : jeton rangé trop court, rien', !trooperJetonBureauxOk() && trooperFerme()[0] === 401);
$GLOBALS['cles']['trooper_jeton_bureaux'] = $GLOBALS['cles']['trooper_jeton_service'] = str_repeat('c', 48);
$_SERVER['HTTP_X_TROOPER_JETON'] = str_repeat('c', 48);
ok('deux jetons identiques : le jeton Bureaux ne vaut rien, le PUT reste fermé', !trooperJetonBureauxOk() && !trooperRoutePermise('PUT', '/trooper/bureaux/meta/1', []));
ok('jeton.php --bureaux sans --remplacer : refusé et nomme la clé', str_contains((string) trooperJetonRemplacementRefuse('x', ['--bureaux'], 'trooper_jeton_bureaux'), 'trooper_jeton_bureaux'));
ok('jeton.php --bureaux avec --remplacer : tiré', trooperJetonRemplacementRefuse('x', ['--bureaux', '--remplacer'], 'trooper_jeton_bureaux') === null);
$script = (string) file_get_contents(__DIR__ . '/trooper_jeton.php');
ok('trooper_jeton.php : --bureaux et la clé du jeton Bureaux', str_contains($script, '--bureaux') && str_contains($script, "'trooper_jeton_bureaux'"));
ok('--bureaux : refus qui ne parle que des Bureaux', !str_contains((string) trooperJetonRemplacementRefuse('x', ['--bureaux'], 'trooper_jeton_bureaux'), 'Marketing'));
ok('arguments : --bureau (faute) refusé', trooperJetonArgs(['--bureau']) === null);
ok('arguments : --remplacer --bureau refusé', trooperJetonArgs(['--remplacer', '--bureau']) === null);
ok('arguments : --remplacer --bureaux', trooperJetonArgs(['--remplacer', '--bureaux']) === ['remplacer' => true, 'bureaux' => true]);
ok('arguments : aucun', trooperJetonArgs([]) === ['remplacer' => false, 'bureaux' => false]);
ok('arguments : --bureaux --bureaux refusé', trooperJetonArgs(['--bureaux', '--bureaux']) === null);
$avant = strpos($script, 'trooperJetonArgs(');
ok('trooper_jeton.php : les arguments sont contrôlés avant erp_cles', $avant !== false && $avant < (int) strpos($script, 'erpCle('));
unset($_SERVER['HTTP_X_TROOPER_JETON']);
$GLOBALS['cles']['trooper_jeton_bureaux'] = '';

echo "Trooper (jeton de service) : $reussis vérifications passées" . ($echecs ? ", $echecs en échec" : '') . "\n";
exit($echecs ? 1 : 0);
