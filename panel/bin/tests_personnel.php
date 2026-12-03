#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des lectures, sans en-têtes déjà partis

/**
 * Tests de Mon équipe › Nouvelle personne, désactiver, réactiver et de Tâches › en retard, repris de TF Buddy
 * (panel/src/personnel_tfb.php, 03/12/2026, module 8 du transfert) — sans base, sans réseau.
 *
 *   php panel/bin/tests_personnel.php
 *
 * Les formes (téléphone, PIN, nom affiché, postes), le corps de la création, le rappel des tâches contrôlé comme au panel
 * (magasin, nombre, fraîcheur, tâches faites refusées) ; puis les routes avec un TF Buddy en doublure : créer (le PIN part
 * à TF Buddy et ne revient jamais ; sans le compte du magasin, rien ne part), désactiver et réactiver (la personne relue :
 * d'un autre magasin, connectée, franchisée → refus), les personnes désactivées, les tâches en retard.
 */

// --- doublures -----------------------------------------------------------------------
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array
    {
        $r = $GLOBALS['rep']['CPT GET ' . $p] ?? [403, ['description' => 'FORBIDDEN_TEST']];
        return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null];
    }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { $GLOBALS['envois'][] = ['cockpit', $m, $p, $b]; return ['code' => 403, 'data' => null, 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { return array_map(static fn () => null, $c); }
}
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corps'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
$GLOBALS['charge'] = ['id_owner' => 57, 'shop' => 3];
function tfbmCharge(string $j): ?array { return $GLOBALS['charge']; }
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
require __DIR__ . '/../src/boutique_tfb.php'; // btqBonMagasin : le jeton du bon magasin (audit des doublons, point 7)
require __DIR__ . '/../src/personnel_tfb.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function get(string $chemin, array $q = []): array { $_GET = $q + ['shop' => '3']; http_response_code(200); $GLOBALS['envois'] = []; return pstRoute('GET', $chemin) ?? ['nul' => true]; }
function post(string $chemin, array $b): array { $_GET = []; $GLOBALS['corps'] = $b + ['shop' => 3]; http_response_code(200); $GLOBALS['envois'] = []; return pstRoute('POST', $chemin) ?? ['nul' => true]; }
/** Une personne FICTIVE au format de TF Buddy. */
function emp(int $id, array $plus = []): array
{
    return $plus + ['id' => $id, 'id_shop' => 3, 'name' => 'Prénom' . $id, 'surname' => 'Nom' . $id, 'display_name' => 'Prénom' . $id . ' N.', 'soft_delete' => 0, 'active' => 1,
        'franchise_role' => 'employee', 'employment_type' => 'employment_contract', 'phone' => '+32470000' . $id, 'pin_hash' => 'x'];
}
$WS = ['data' => [['id' => 11, 'name' => 'Boulanger', 'sector_id' => 1], ['id' => 21, 'name' => 'Vente comptoir', 'sector_id' => null], ['id' => 30, 'name' => 'Ancien poste', 'active' => 0]]];

echo "Les formes\n";
verifie('téléphone : espaces et points retirés', pstTelephone('0470 12.34.56') === '0470123456');
verifie('téléphone : le + gardé', pstTelephone('+32 470 12 34 56') === '+32470123456');
verifie('téléphone : trop court, lettres → refusés', pstTelephone('1234567') === null && pstTelephone('0470 12 ab') === null && pstTelephone(['x']) === null);
verifie('téléphone : plus de 15 chiffres → refusé', pstTelephone('+1234567890123456') === null);
verifie('PIN : 4 chiffres, zéros gardés', pstPin('0042') === '0042');
verifie('PIN : pas un nombre, ni 3 ni 5 chiffres, ni un entier JSON', pstPin(42) === null && pstPin('123') === null && pstPin('12345') === null && pstPin('12a4') === null && pstPin(1234) === null);
verifie('nom affiché : « Prénom N. »', pstAffiche('Zoé', 'martin') === 'Zoé M.' && pstAffiche('Zoé', '') === 'Zoé' && pstAffiche('', 'Martin') === '');
verifie('postes : les actifs du réseau, rangés', pstPostesDe($WS) === [11 => 'Boulanger', 21 => 'Vente comptoir']);
$base = ['prenom' => ' Zoé ', 'nom' => 'Martin', 'telephone' => '0470 11 22 33', 'pin' => '0042', 'postes' => ['21', 11]];
[$c, $e] = pstCorpsCreation($base, 3, pstPostesDe($WS));
verifie('corps : le magasin, les noms, le PIN pour TF Buddy', $e === null && $c['id_shop'] === 3 && $c['name'] === 'Zoé' && $c['surname'] === 'Martin' && $c['pin'] === '0042', json_encode($c));
verifie('corps : nom affiché proposé, BE, fr, contrat de travail', $c['display_name'] === 'Zoé M.' && $c['phone_country'] === 'BE' && $c['lang_code'] === 'fr' && $c['employment_type'] === 'employment_contract');
verifie('corps : postes en entiers, sans doublon', $c['workstations'] === [21, 11]);
foreach (['prenom' => '', 'telephone' => '12', 'pin' => '12', 'pays' => 'XX', 'langue' => 'de', 'contrat' => 'cdi', 'postes' => [30]] as $k => $v) {
    [$c2, $e2] = pstCorpsCreation([$k => $v] + $base, 3, pstPostesDe($WS));
    verifie('corps refusé : ' . $k . ' = ' . json_encode($v), $c2 === null && is_string($e2));
}

echo "Le rappel des tâches (comme TaskReminderRepository)\n";
$T0 = strtotime('2026-12-03 15:00:00 UTC');
$rap = static fn (array $plus = []) => $plus + ['shop_id' => 3, 'overdue_count' => 2, 'timezone' => 'Europe/Brussels', 'valid_until' => '2026-12-03T16:05:00+01:00',
    'tasks' => [['task_id' => 9, 'name' => 'Frigos', 'due_at' => '2026-12-03T14:30:00+00:00', 'status' => 'TODO'], ['task_id' => 8, 'name' => 'Trancheuse', 'due_at' => '2026-12-03T12:00:00Z', 'status' => 'IN_PROGRESS']]];
[$R, $e] = pstRappel($rap(), 3, $T0);
verifie('lu : 2 tâches, rangées par échéance, à l’heure du magasin', $e === null && $R['n'] === 2 && $R['taches'][0]['nom'] === 'Trancheuse' && $R['taches'][0]['echeance'] === '2026-12-03 13:00', json_encode($R));
verifie('lu : le retard en minutes', $R['taches'][0]['retard'] === 180 && $R['taches'][1]['retard'] === 30);
verifie('lu : sous `data` aussi', pstRappel(['data' => $rap()], 3, $T0)[0]['n'] === 2);
verifie('refusé : un autre magasin', pstRappel($rap(['shop_id' => 4]), 3, $T0)[0] === null);
verifie('refusé : le nombre ne colle pas', pstRappel($rap(['overdue_count' => 3]), 3, $T0)[0] === null);
verifie('refusé : périmé', pstRappel($rap(['valid_until' => '2026-12-03T15:59:00+01:00']), 3, $T0)[1] === 'réponse de TF Buddy périmée');
verifie('refusé : fuseau illisible', pstRappel($rap(['timezone' => 'Lune/Mer']), 3, $T0)[0] === null);
$fait = $rap(); $fait['tasks'][1]['status'] = 'DONE';
verifie('refusé : une tâche faite', pstRappel($fait, 3, $T0)[0] === null);
$sansId = $rap(); $sansId['tasks'][0]['task_id'] = '9';
verifie('refusé : un identifiant en texte', pstRappel($sansId, 3, $T0)[0] === null);
verifie('vide : rien en retard', pstRappel(['shop_id' => 3, 'overdue_count' => 0, 'tasks' => [], 'valid_until' => '2026-12-03T16:05:00+01:00', 'timezone' => 'UTC'], 3, $T0)[0]['n'] === 0);

echo "Créer\n";
$GLOBALS['rep'] = ['GET /operational-framework/workstations' => [200, $WS], 'POST /employees' => [201, ['success' => true, 'data' => ['id' => 70]]]];
$r = post('/dashboard/personnel/creer', $base);
$env = array_values(array_filter($GLOBALS['envois'], static fn ($x) => $x[1] === 'POST'));
verifie('créée : id et nom', ($r['ok'] ?? false) && $r['id'] === 70 && $r['nom'] === 'Zoé Martin' && $r['postes'] === 2, json_encode($r));
verifie('le PIN part à TF Buddy, avec le compte du magasin', count($env) === 1 && $env[0][0] === 'magasin' && $env[0][2] === '/employees' && $env[0][3]['pin'] === '0042');
verifie('le PIN ne revient pas', !str_contains(json_encode($r), '0042'));
verifie('rien au journal (le PIN non plus)', empty($GLOBALS['journal']));
$GLOBALS['rep']['POST /employees'] = [409, ['status' => 'error', 'description' => 'PHONE_ALREADY_EXISTS']];
$r = post('/dashboard/personnel/creer', $base);
verifie('téléphone déjà pris : dit en clair, 422', str_contains($r['error'] ?? '', 'déjà celui d’une autre personne') && http_response_code() === 422 && !str_contains(json_encode($r), '0042'));
$GLOBALS['rep']['POST /employees'] = [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR', 'message' => 'Le champ pin vaut 0042, refusé']];
$r = post('/dashboard/personnel/creer', $base);
verifie('message de TF Buddy repris tel quel (le PIN n’est pas dans le corps envoyé à l’écran)', str_contains($r['error'] ?? '', 'TF Buddy refuse la nouvelle personne'));
$GLOBALS['rep']['POST /employees'] = [200, ['success' => false]];
verifie('200 avec success:false → refus', (post('/dashboard/personnel/creer', $base)['ok'] ?? null) === false);
$GLOBALS['rep']['POST /employees'] = [403, ['description' => 'FORBIDDEN']];
$r = post('/dashboard/personnel/creer', $base);
verifie('403 de TF Buddy → « connectez le compte du magasin »', !empty($r['refus']) && http_response_code() === 403);
$r = post('/dashboard/personnel/creer', ['pin' => '12'] + $base);
verifie('PIN refusé : 400, rien n’est envoyé', ($r['ok'] ?? null) === false && http_response_code() === 400 && !array_filter($GLOBALS['envois'], static fn ($x) => $x[1] === 'POST'));
$GLOBALS['jeton'] = null;
$r = post('/dashboard/personnel/creer', $base);
verifie('sans le compte du magasin : refus, rien n’est envoyé (ni au compte du cockpit)', !empty($r['refus']) && http_response_code() === 403 && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = 'j';

echo "Désactiver, réactiver\n";
$GLOBALS['rep'] = ['GET /employees/63' => [200, ['data' => emp(63)]], 'PATCH /employees/63' => [200, ['success' => true]],
    'GET /employees/57' => [200, ['data' => emp(57)]], 'GET /employees/58' => [200, ['data' => emp(58, ['franchise_role' => 'franchise_partner'])]],
    'GET /employees/80' => [200, ['data' => emp(80, ['id_shop' => 4])]], 'GET /employees/66' => [200, ['data' => emp(66, ['soft_delete' => 1, 'active' => 0])]],
    'PATCH /employees/66' => [200, ['success' => true]]];
$r = post('/dashboard/personnel/activer', ['id' => 63, 'actif' => false]);
$env = array_values(array_filter($GLOBALS['envois'], static fn ($x) => $x[1] === 'PATCH'));
verifie('désactivée : relue, puis soft_delete 1', ($r['ok'] ?? false) && $r['actif'] === false && $r['nom'] === 'Prénom63 Nom63' && $env[0][3] === ['soft_delete' => 1] && $GLOBALS['envois'][0][1] === 'GET');
$r = post('/dashboard/personnel/activer', ['id' => 66, 'actif' => 'true']);
verifie('réactivée : soft_delete 0', ($r['ok'] ?? false) && $r['actif'] === true && end($GLOBALS['envois'])[3] === ['soft_delete' => 0]);
$r = post('/dashboard/personnel/activer', ['id' => 66, 'actif' => false]);
verifie('déjà désactivée : rien n’est envoyé', ($r['deja'] ?? false) && !array_filter($GLOBALS['envois'], static fn ($x) => $x[1] === 'PATCH'));
$r = post('/dashboard/personnel/activer', ['id' => 57, 'actif' => false]);
verifie('la personne connectée : refus', http_response_code() === 422 && str_contains($r['error'] ?? '', 'elle-même') && !array_filter($GLOBALS['envois'], static fn ($x) => $x[1] === 'PATCH'));
$r = post('/dashboard/personnel/activer', ['id' => 58, 'actif' => false]);
verifie('une associée (franchise) : refus', http_response_code() === 422 && str_contains($r['error'] ?? '', 'franchisé'));
$r = post('/dashboard/personnel/activer', ['id' => 80, 'actif' => false]);
verifie('d’un autre magasin : refus, rien n’est changé', http_response_code() === 403 && !array_filter($GLOBALS['envois'], static fn ($x) => $x[1] === 'PATCH'));
$r = post('/dashboard/personnel/activer', ['id' => 99, 'actif' => true]);
verifie('inconnue : dit en clair', str_contains($r['error'] ?? '', 'la réactivation') && str_contains($r['error'] ?? '', 'n’existe plus'), $r['error'] ?? '');
verifie('sans identifiant ou sans « actif » : 400', (post('/dashboard/personnel/activer', ['actif' => true])['ok'] ?? null) === false && http_response_code() === 400
    && (post('/dashboard/personnel/activer', ['id' => 63])['ok'] ?? null) === false);
$GLOBALS['jeton'] = null;
$r = post('/dashboard/personnel/activer', ['id' => 63, 'actif' => false]);
verifie('sans le compte du magasin : refus, rien n’est lu ni envoyé', !empty($r['refus']) && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = 'j';

echo "Les lectures\n";
$GLOBALS['rep'] = ['GET /shops/3/employees' => [200, ['data' => [emp(61), emp(66, ['soft_delete' => 1, 'name' => 'Inès', 'surname' => 'Moreau']), emp(67, ['active' => 0, 'name' => 'Tom', 'surname' => 'Abel']), emp(90, ['id_shop' => 4, 'soft_delete' => 1])]]],
    'GET /operational-framework/workstations' => [200, $WS], 'GET /shops/3/task-reminders' => [200, $rap(['valid_until' => date(DATE_ATOM, time() + 300)])]];
$r = get('/dashboard/personnel/desactives');
verifie('désactivées : celles du magasin, rangées, sans téléphone', ($r['ok'] ?? false) && array_column($r['personnes'], 'nom') === ['Inès Moreau', 'Tom Abel'] && !str_contains(json_encode($r), '+32') && !str_contains(json_encode($r), 'pin'), json_encode($r));
$r = get('/dashboard/personnel/postes');
verifie('postes et listes de la fenêtre', ($r['ok'] ?? false) && count($r['postes']) === 2 && count($r['contrats']) === 7 && $r['pays'][0]['cle'] === 'BE' && $r['magasin'] === true);
$r = get('/dashboard/taches/retard');
verifie('en retard : lues avec le compte du magasin', ($r['ok'] ?? false) && $r['magasin'] === true && $r['n'] === 2 && $GLOBALS['envois'][0][2] === '/shops/3/task-reminders');
$GLOBALS['rep']['GET /shops/3/task-reminders'] = [200, $rap(['shop_id' => 5])];
$r = get('/dashboard/taches/retard');
verifie('réponse d’un autre magasin : 502, rien de montré', http_response_code() === 502 && !isset($r['taches']));
$GLOBALS['rep']['GET /shops/3/task-reminders'] = [401, ['error' => 'PANEL_SESSION_EXPIRED']];
$r = get('/dashboard/taches/retard');
verifie('session du magasin expirée : rien, et l’écran l’oublie', ($r['ok'] ?? false) && $r['magasin'] === false && !empty($r['magasinExpire']));
$GLOBALS['jeton'] = null;
$r = get('/dashboard/taches/retard');
verifie('sans le compte du magasin : rien, sans erreur ni appel', ($r['ok'] ?? false) && $r['magasin'] === false && $r['n'] === null && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = 'j';

echo "Le bon magasin (03/12/2026, audit des doublons, point 7)\n";
$GLOBALS['rep']['GET /shops/3/task-reminders'] = [200, $rap(['valid_until' => date(DATE_ATOM, time() + 300)])];
$GLOBALS['charge'] = ['id_owner' => 58, 'shop' => 4];
$r = get('/dashboard/taches/retard');
verifie('un jeton d’un autre magasin : refusé (403), rien ne part à TF Buddy', http_response_code() === 403 && !empty($r['refus']) && $r['magasin'] === false && $r['taches'] === [] && $GLOBALS['envois'] === [], json_encode($r));
$GLOBALS['charge'] = ['id_owner' => 58, 'id_shop' => '4'];
$r = get('/dashboard/taches/retard');
verifie('le magasin dit autrement (id_shop) : refusé aussi', http_response_code() === 403 && $GLOBALS['envois'] === []);
$GLOBALS['charge'] = ['id_owner' => 57, 'shop' => 3];
$r = get('/dashboard/taches/retard');
verifie('le jeton du magasin : lu', ($r['ok'] ?? false) && $r['magasin'] === true && $r['n'] === 2 && count($GLOBALS['envois']) === 1);
$r = get('/dashboard/taches/retard', ['shop' => '4']);
verifie('le magasin 4 demandé avec le jeton du 3 : refusé, rien ne part', http_response_code() === 403 && $GLOBALS['envois'] === []);

echo "Le routeur\n";
verifie('hors du module : rien', pstRoute('GET', '/dashboard/equipe/carte') === null && pstRoute('GET', '/dashboard/taches') === null);
verifie('sans magasin : refus', isset(get('/dashboard/personnel/postes', ['shop' => '0'])['error']));
verifie('route inconnue : 404', isset(get('/dashboard/personnel/tout')['error']) && http_response_code() === 404);
verifie('PUT : 404', isset(pstRoute('PUT', '/dashboard/personnel/creer')['error']) && http_response_code() === 404);

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
