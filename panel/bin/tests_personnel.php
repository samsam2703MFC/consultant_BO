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
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
function tfbmCharge(string $j): ?array { return $GLOBALS['charge']; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    $GLOBALS['envois'][] = ['magasin', $m, $p, $b, $GLOBALS['jeton']];   // le jeton : le même pour la création et le taux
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
$GLOBALS['charge'] = ['sub' => 58, 'id_shop' => 4];
$r = get('/dashboard/taches/retard');
verifie('un jeton d’un autre magasin : refusé (403), rien ne part à TF Buddy', http_response_code() === 403 && !empty($r['refus']) && $r['magasin'] === false && $r['taches'] === [] && $GLOBALS['envois'] === [], json_encode($r));
$GLOBALS['charge'] = ['id_owner' => 58, 'id_shop' => '4'];
$r = get('/dashboard/taches/retard');
verifie('le magasin dit autrement (id_shop) : refusé aussi', http_response_code() === 403 && $GLOBALS['envois'] === []);
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
$r = get('/dashboard/taches/retard');
verifie('le jeton du magasin : lu', ($r['ok'] ?? false) && $r['magasin'] === true && $r['n'] === 2 && count($GLOBALS['envois']) === 1);
$r = get('/dashboard/taches/retard', ['shop' => '4']);
verifie('le magasin 4 demandé avec le jeton du 3 : refusé, rien ne part', http_response_code() === 403 && $GLOBALS['envois'] === []);

echo "Nouvelle personne, désactiver, réactiver : le compte du magasin, et le bon (04/12/2026, audit fonctionnel, bloquant 1.2)\n";
$GLOBALS['rep'] = ['GET /operational-framework/workstations' => [200, $WS], 'POST /employees' => [201, ['success' => true, 'data' => ['id' => 71]]],
    'GET /employees/63' => [200, ['data' => emp(63)]], 'PATCH /employees/63' => [200, ['success' => true]],
    'GET /employees/66' => [200, ['data' => emp(66, ['soft_delete' => 1, 'active' => 0])]], 'PATCH /employees/66' => [200, ['success' => true]]];
$actes = [['creer', $base, 'POST'], ['activer', ['id' => 63, 'actif' => false], 'PATCH'], ['activer', ['id' => 66, 'actif' => true], 'PATCH']];
$GLOBALS['charge'] = ['sub' => 58, 'id_shop' => 4];
foreach ($actes as [$act, $corps, $m]) {
    $r = post('/dashboard/personnel/' . $act, $corps);
    verifie($act . ' (' . json_encode($corps['actif'] ?? 'nouvelle') . ') avec le jeton d’un autre magasin : 403, son texte, rien n’est lu ni envoyé', http_response_code() === 403 && str_contains($r['error'] ?? '', 'autre magasin') && $GLOBALS['envois'] === [], json_encode([$r, $GLOBALS['envois']], JSON_UNESCAPED_UNICODE));
}
$GLOBALS['charge'] = ['id_owner' => 58, 'shop' => 4];
$r = post('/dashboard/personnel/creer', $base);
verifie('le magasin dit autrement (shop) : refusé aussi', http_response_code() === 403 && $GLOBALS['envois'] === []);
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
foreach ($actes as [$act, $corps, $m]) {
    $avant = $GLOBALS['rep'];
    $k = $m . ' ' . ($act === 'creer' ? '/employees' : '/employees/' . $corps['id']);
    $GLOBALS['rep'][$k] = [401, ['description' => 'INVALID_TOKEN']];
    $r = post('/dashboard/personnel/' . $act, $corps);
    verifie($act . ' refusé au magasin (401) : refus, le cockpit n’est jamais essayé', !empty($r['refus']) && http_response_code() === 403
        && count(array_filter($GLOBALS['envois'], static fn ($x) => $x[1] === $m)) === 1 && !array_filter($GLOBALS['envois'], static fn ($x) => $x[0] === 'cockpit'), json_encode([$r, $GLOBALS['envois']], JSON_UNESCAPED_UNICODE));
    $GLOBALS['rep'] = $avant;
    $r = post('/dashboard/personnel/' . $act, $corps);
    verifie($act . ' avec le bon compte : passe', ($r['ok'] ?? false) && count(array_filter($GLOBALS['envois'], static fn ($x) => $x[1] === $m && $x[0] === 'magasin')) === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
}

echo "Le pays du téléphone (04/12/2026, audit E : déduit du numéro)\n";
verifie('un numéro « + » porte son pays : +33 → FR, +352 → LU (avant +3…), +44 → GB', pstPaysDuNumero('+33612345678', 'BE')[0] === 'FR' && pstPaysDuNumero('+352621123456', 'BE')[0] === 'LU' && pstPaysDuNumero('+447700900123', 'BE')[0] === 'GB');
verifie('un indicatif hors de la liste : International (vide)', pstPaysDuNumero('+15555550123', 'BE')[0] === '');
verifie('un numéro local : le pays choisi ; sans pays, refusé', pstPaysDuNumero('0470123456', 'NL')[0] === 'NL' && pstPaysDuNumero('0470123456', '')[0] === null);
verifie('« 00 » vaut « + »', pstTelephoneIntl('0033 6 12 34 56 78') === '+33612345678' && pstTelephoneIntl('0470 12 34 56') === '0470123456');
[$c, $e] = pstCorpsCreation(['telephone' => '+33 6 12 34 56 78', 'pays' => 'BE'] + $base, 3, pstPostesDe($WS));
verifie('Nouvelle personne : +33 avec BE choisi → part en FR', $e === null && $c['phone'] === '+33612345678' && $c['phone_country'] === 'FR', json_encode([$c, $e]));
[$c, $e] = pstCorpsCreation(['telephone' => '0470 11 22 33', 'pays' => 'IT'] + $base, 3, pstPostesDe($WS));
verifie('Nouvelle personne : IT et GB dans la liste du panel', $e === null && $c['phone_country'] === 'IT', json_encode([$c, $e]));
verifie('PIN trop simple : 1111, 1234, 4321, 0123 ; 4826 passe', pstPinSimple('1111') && pstPinSimple('1234') && pstPinSimple('4321') && pstPinSimple('0123') && !pstPinSimple('4826'));
[$c, $e] = pstCorpsCreation(['pin' => '1234'] + $base, 3, pstPostesDe($WS));
verifie('Nouvelle personne : un PIN trop simple est refusé avant TF Buddy', $c === null || $e !== null);

echo "La liste de l'équipe (04/12/2026, audit E, gênants 3 et 7)\n";
$GLOBALS['rep']['GET /shops/3/employees?include=positions'] = [200, ['data' => [
    emp(61, ['phone_e164' => '+32470000061', 'pin_set' => true, 'money_per_hour' => 15.8, 'lang_code' => 'fr', 'positions' => [['name' => 'Pâtissière']], 'login' => 'LEURRE-LOGIN', 'password' => 'LEURRE-MDP', 'device_connection_key' => 'LEURRE-CLE']),
    emp(64, ['phone_e164' => null, 'pin_set' => true, 'money_per_hour' => 0]),
    emp(65, ['phone_e164' => '', 'pin_set' => false]),
    emp(66, ['phone_e164' => null, 'soft_delete' => 1, 'active' => 0]),
    emp(90, ['id_shop' => 4, 'name' => 'AUTRE-MAGASIN']),
]]];
$GLOBALS['rep']['GET /shops/3/employees/evaluation-summary'] = [200, ['success' => true, 'data' => ['61' => ['avg_rating' => 4.5, 'eval_count' => 2, 'last_eval_date' => '2026-12-01', 'has_notes' => true]]]];
$r = get('/dashboard/personnel/liste');
$j = json_encode($r, JSON_UNESCAPED_UNICODE);
$ids = array_column($r['personnes'] ?? [], 'id'); sort($ids);
verifie('toute l’équipe du magasin, désactivées comprises ; un autre magasin écarté', $ids === [61, 64, 65, 66] && !str_contains($j, 'AUTRE-MAGASIN'), $j);
$p = array_column($r['personnes'], null, 'id');
verifie('téléphone : ok, à corriger (sans phone_e164) ; PIN manquant ; taux 0 gardé', $p[61]['telephone'] === 'ok' && $p[64]['telephone'] === 'a_corriger' && $p[65]['telephone'] === 'a_corriger' && $p[65]['pin'] === false && $p[64]['taux'] === 0.0);
verifie('« sans téléphone valide » : les actives seulement (2, pas la désactivée)', $r['sansTelephone'] === 2);
verifie('la note moyenne d’evaluation-summary', $p[61]['note'] === ['moyenne' => 4.5, 'n' => 2] && $p[64]['note'] === null && $r['notesLues'] === true);
verifie('liste blanche : ni téléphone en clair, ni login, mot de passe, clé, hachage de PIN', !str_contains($j, '+32470000') && !str_contains($j, 'LEURRE') && !str_contains($j, 'pin_hash') && !str_contains($j, '"phone'), $j);
unset($GLOBALS['rep']['GET /shops/3/employees/evaluation-summary']);
$r = get('/dashboard/personnel/liste');
verifie('sans le résumé des notes : la liste, « notes non lues »', ($r['ok'] ?? false) && $r['notesLues'] === false && count($r['personnes']) === 4);

echo "Le PIN et le téléphone d'une personne (04/12/2026, audit E, bloquant 1 et gênant 2)\n";
$GLOBALS['rep']['GET /employees/63'] = [200, ['data' => emp(63)]];
$GLOBALS['rep']['PATCH /employees/63'] = [200, ['success' => true]];
$GLOBALS['journal'] = [];
$r = post('/dashboard/personnel/acces', ['id' => 63, 'pin' => '4826']);
$e = $GLOBALS['envois'];
verifie('PIN réinitialisé : relue avec le compte du magasin, puis PATCH {pin} seul', ($r['ok'] ?? false) && count($e) === 2 && $e[0][0] === 'magasin' && $e[0][1] === 'GET' && $e[1][1] === 'PATCH' && $e[1][2] === '/employees/63' && $e[1][3] === ['pin' => '4826'], json_encode([$r, $e]));
verifie('le PIN ne revient pas et n’est pas journalisé', !str_contains(json_encode($r), '4826') && $r['pin'] === true && !str_contains(json_encode($GLOBALS['journal'] ?? []), '4826') && count($GLOBALS['journal']) === 1, json_encode($GLOBALS['journal']));
$r = post('/dashboard/personnel/acces', ['id' => 63, 'telephone' => '+33 6 12 34 56 78', 'pays' => 'BE']);
$e = $GLOBALS['envois'];
verifie('téléphone corrigé : {phone, phone_country} déduit du numéro', ($r['ok'] ?? false) && $e[1][3] === ['phone' => '+33612345678', 'phone_country' => 'FR'] && $r['pays'] === 'FR', json_encode($e));
$r = post('/dashboard/personnel/acces', ['id' => 63, 'telephone' => '0470 12 34 63', 'pays' => 'BE']);
verifie('un numéro local : le pays choisi', ($r['ok'] ?? false) && $GLOBALS['envois'][1][3] === ['phone' => '0470123463', 'phone_country' => 'BE']);
$r = post('/dashboard/personnel/acces', ['id' => 63, 'pin' => '7777']);
verifie('PIN trop simple : 422, rien ne part', http_response_code() === 422 && $GLOBALS['envois'] === [] && !str_contains(json_encode($r), '7777'));
$r = post('/dashboard/personnel/acces', ['id' => 63, 'pin' => '12a4']);
verifie('PIN illisible : 422, rien ne part', http_response_code() === 422 && $GLOBALS['envois'] === []);
$r = post('/dashboard/personnel/acces', ['id' => 63]);
verifie('ni PIN ni téléphone : 400', http_response_code() === 400 && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = null;
$r = post('/dashboard/personnel/acces', ['id' => 63, 'pin' => '4826']);
verifie('sans le compte du magasin : refus, rien ne part (jamais le compte du cockpit)', !empty($r['refus']) && $GLOBALS['envois'] === [], json_encode($r));
$GLOBALS['jeton'] = 'j';
$GLOBALS['charge'] = ['sub' => 58, 'id_shop' => 4];
$r = post('/dashboard/personnel/acces', ['id' => 63, 'pin' => '4826']);
verifie('le jeton d’un autre magasin : refusé (403), rien ne part', http_response_code() === 403 && !empty($r['refus']) && $GLOBALS['envois'] === []);
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
$GLOBALS['rep']['GET /employees/90'] = [200, ['data' => emp(90, ['id_shop' => 4])]];
$r = post('/dashboard/personnel/acces', ['id' => 90, 'pin' => '4826']);
verifie('une personne d’un autre magasin : 403, rien n’est écrit', http_response_code() === 403 && count($GLOBALS['envois']) === 1);
$GLOBALS['rep']['GET /employees/57'] = [200, ['data' => emp(57)]];
$r = post('/dashboard/personnel/acces', ['id' => 57, 'pin' => '4826']);
verifie('la personne connectée : renvoyée à Mon profil, rien n’est écrit', http_response_code() === 422 && str_contains($r['error'] ?? '', 'Mon profil') && count($GLOBALS['envois']) === 1);
$GLOBALS['rep']['GET /employees/62'] = [200, ['data' => emp(62, ['franchise_role' => 'franchisee'])]];
$r = post('/dashboard/personnel/acces', ['id' => 62, 'pin' => '4826']);
verifie('un·e franchisé·e : refus, rien n’est écrit', http_response_code() === 422 && count($GLOBALS['envois']) === 1);
$GLOBALS['rep']['GET /employees/66'] = [200, ['data' => emp(66, ['soft_delete' => 1, 'active' => 0])]];
$r = post('/dashboard/personnel/acces', ['id' => 66, 'pin' => '4826']);
verifie('une personne désactivée : refus, rien n’est écrit', http_response_code() === 422 && count($GLOBALS['envois']) === 1);
$GLOBALS['rep']['PATCH /employees/63'] = [0, null];
$r = post('/dashboard/personnel/acces', ['id' => 63, 'pin' => '4826']);
verifie('sans réponse : « incertain » (504), un seul PATCH, rien de rejoué', http_response_code() === 504 && !empty($r['incertain']) && count(array_filter($GLOBALS['envois'], static fn ($x) => $x[1] === 'PATCH')) === 1 && !str_contains(json_encode($r), '4826'));
$GLOBALS['rep']['PATCH /employees/63'] = [422, ['status' => 'error', 'description' => 'PHONE_ALREADY_EXISTS', 'phone' => '+33612345678', 'pin' => '4826']];
$r = post('/dashboard/personnel/acces', ['id' => 63, 'pin' => '4826', 'telephone' => '+33612345678']);
verifie('un refus de TF Buddy dit en clair, sans le PIN', ($r['ok'] ?? true) === false && str_contains($r['error'] ?? '', 'autre personne') && !str_contains(json_encode($r), '4826'), json_encode($r));
$GLOBALS['rep']['PATCH /employees/63'] = [200, ['success' => true]];

echo "Nouvelle personne : le taux horaire, facultatif (05/12/2026, décision 06 de l'audit complet)\n";
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3]; $GLOBALS['jeton'] = 'j';
$GLOBALS['rep'] = ['GET /operational-framework/workstations' => [200, $WS], 'POST /employees' => [201, ['success' => true, 'data' => ['id' => 72]]],
    'PATCH /employees/72' => [200, ['success' => true]]];
$ecrits = static fn () => array_values(array_filter($GLOBALS['envois'], static fn ($x) => $x[1] !== 'GET'));
$GLOBALS['journal'] = [];
$r = post('/dashboard/personnel/creer', $base);
verifie('sans taux : une seule écriture (POST /employees), la réponse d’aujourd’hui', ($r['ok'] ?? false) && count($ecrits()) === 1 && $ecrits()[0][2] === '/employees'
    && array_keys($r) === ['ok', 'id', 'nom', 'affiche', 'postes'] && empty($GLOBALS['journal']), json_encode($r));
$r = post('/dashboard/personnel/creer', ['taux' => ''] + $base);
verifie('un taux vide : comme sans taux', ($r['ok'] ?? false) && count($ecrits()) === 1 && !isset($r['taux']));
$r = post('/dashboard/personnel/creer', ['taux' => 17.35] + $base);
$w = $ecrits();
verifie('avec taux : POST /employees puis PATCH /employees/72, dans cet ordre, le compte du magasin, le même jeton',
    ($r['ok'] ?? false) && count($w) === 2 && $w[0][1] === 'POST' && $w[0][2] === '/employees' && $w[1][1] === 'PATCH' && $w[1][2] === '/employees/72'
    && $w[0][0] === 'magasin' && $w[1][0] === 'magasin' && $w[0][4] === 'j' && $w[1][4] === 'j' && !array_filter($GLOBALS['envois'], static fn ($x) => $x[0] === 'cockpit'), json_encode($w));
verifie('le PATCH porte money_per_hour seul ; la création, sans taux', $w[1][3] === ['money_per_hour' => 17.35] && !array_key_exists('money_per_hour', $w[0][3]) && !array_key_exists('taux', $w[0][3]), json_encode($w[1][3]));
verifie('la réponse : l’état « ecrit », jamais la valeur', $r['taux'] === 'ecrit' && $r['id'] === 72 && !str_contains(json_encode($r), '17.35') && !str_contains(json_encode($r), '17,35'), json_encode($r));
verifie('le journal : « taux horaire modifié », sans la valeur', count($GLOBALS['journal']) === 1 && str_contains($GLOBALS['journal'][0], 'taux horaire modifié')
    && !str_contains(json_encode($GLOBALS['journal']), '17.35') && !str_contains(json_encode($GLOBALS['journal']), '17,35'), json_encode($GLOBALS['journal'], JSON_UNESCAPED_UNICODE));
$r = post('/dashboard/personnel/creer', ['taux' => '0'] + $base);
verifie('un taux à 0 : écrit (comme la fiche)', ($r['taux'] ?? null) === 'ecrit' && $ecrits()[1][3] === ['money_per_hour' => 0.0]);
foreach (['abc', '15,80', -1, 100.01, ['x'], true] as $faux) {
    $r = post('/dashboard/personnel/creer', ['taux' => $faux] + $base);
    verifie('taux faux (' . json_encode($faux) . ') : 400, rien n’est lu ni écrit', ($r['ok'] ?? null) === false && http_response_code() === 400 && $GLOBALS['envois'] === [] && str_contains($r['error'] ?? '', 'taux horaire'), json_encode([$r, $GLOBALS['envois']]));
}
$GLOBALS['journal'] = [];
$GLOBALS['rep']['PATCH /employees/72'] = [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR', 'message' => 'money_per_hour 17.35 refused']];
$r = post('/dashboard/personnel/creer', ['taux' => 17.35] + $base);
verifie('PATCH refusé : créée (ok, 200), taux « refuse », un seul PATCH, rien de rejoué', ($r['ok'] ?? false) && $r['taux'] === 'refuse' && http_response_code() === 200
    && count(array_filter($GLOBALS['envois'], static fn ($x) => $x[1] === 'PATCH')) === 1 && count(array_filter($GLOBALS['envois'], static fn ($x) => $x[1] === 'POST')) === 1, json_encode($r));
verifie('PATCH refusé : ni la valeur ni le message de TF Buddy dans la réponse, rien au journal', !str_contains(json_encode($r), '17.35') && empty($GLOBALS['journal']));
$GLOBALS['rep']['PATCH /employees/72'] = [403, ['description' => 'FORBIDDEN']];
$r = post('/dashboard/personnel/creer', ['taux' => 17.35] + $base);
verifie('PATCH refusé (403) : « refuse », le compte du cockpit jamais essayé', ($r['taux'] ?? null) === 'refuse' && !array_filter($GLOBALS['envois'], static fn ($x) => $x[0] === 'cockpit'), json_encode($GLOBALS['envois']));
$GLOBALS['rep']['PATCH /employees/72'] = [0, null];
$r = post('/dashboard/personnel/creer', ['taux' => 17.35] + $base);
verifie('PATCH sans réponse : créée, taux « incertain », un seul PATCH, rien de rejoué', ($r['ok'] ?? false) && $r['taux'] === 'incertain' && http_response_code() === 200
    && count(array_filter($GLOBALS['envois'], static fn ($x) => $x[1] === 'PATCH')) === 1 && !array_filter($GLOBALS['envois'], static fn ($x) => $x[0] === 'cockpit') && !str_contains(json_encode($r), '17.35'), json_encode($r));
$GLOBALS['rep']['PATCH /employees/72'] = [200, ['success' => true]];
foreach ([['inserted_id' => 72], ['success' => true, 'id_employee' => 72], ['data' => ['id' => 72]], ['id' => '72']] as $rendu) {
    $GLOBALS['rep']['POST /employees'] = [201, $rendu];
    $r = post('/dashboard/personnel/creer', ['taux' => 17.35] + $base);
    verifie('l’identifiant créé lu dans ' . json_encode($rendu) . ' : le taux part', ($r['taux'] ?? null) === 'ecrit' && $r['id'] === 72 && end($GLOBALS['envois'])[2] === '/employees/72');
}
$GLOBALS['rep']['POST /employees'] = [201, ['success' => true]];
$r = post('/dashboard/personnel/creer', ['taux' => 17.35] + $base);
verifie('pas d’identifiant rendu : créée, taux « refuse » (à mettre dans sa fiche), aucun PATCH', ($r['ok'] ?? false) && $r['taux'] === 'refuse' && $r['id'] === null && !array_filter($GLOBALS['envois'], static fn ($x) => $x[1] === 'PATCH'));
$GLOBALS['rep']['POST /employees'] = [201, ['success' => true, 'data' => ['id' => 72]]];
$GLOBALS['charge'] = ['sub' => 58, 'id_shop' => 4];
$r = post('/dashboard/personnel/creer', ['taux' => 17.35] + $base);
verifie('le jeton d’un autre magasin : 403 avant toute écriture (ni création ni taux)', http_response_code() === 403 && !empty($r['refus']) && $GLOBALS['envois'] === []);
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
$GLOBALS['rep']['POST /employees'] = [0, null];
$r = post('/dashboard/personnel/creer', ['taux' => 17.35] + $base);
verifie('la création sans réponse : « issue incertaine, relisez l’équipe » (504), un seul POST, ni PATCH ni compte du cockpit', http_response_code() === 504 && !empty($r['incertain'])
    && str_contains($r['error'] ?? '', 'issue incertaine, relisez l’équipe') && !str_contains($r['error'] ?? '', 'HTTP 0')
    && count($GLOBALS['envois']) === 2 && $GLOBALS['envois'][1][1] === 'POST' && !array_filter($GLOBALS['envois'], static fn ($x) => $x[0] === 'cockpit' || $x[1] === 'PATCH'), json_encode([$r, $GLOBALS['envois']], JSON_UNESCAPED_UNICODE));
$r = post('/dashboard/personnel/creer', $base);
verifie('la création sans réponse, sans taux : incertaine aussi', http_response_code() === 504 && !empty($r['incertain']));
$GLOBALS['rep']['POST /employees'] = [201, ['success' => true, 'data' => ['id' => 72]]];
verifie('la fiche contrôle le taux au même endroit (tfaTauxHoraire)', tfaTauxHoraire('15.8') === 15.8 && tfaTauxHoraire(0) === 0.0 && tfaTauxHoraire(100) === 100.0 && tfaTauxHoraire(100.01) === null && tfaTauxHoraire('x') === null
    && str_contains((string) file_get_contents(__DIR__ . '/../src/equipe_fiche.php'), '$v = tfaTauxHoraire($v);'));

echo "Le routeur\n";
verifie('hors du module : rien', pstRoute('GET', '/dashboard/equipe/carte') === null && pstRoute('GET', '/dashboard/taches') === null);
verifie('sans magasin : refus', isset(get('/dashboard/personnel/postes', ['shop' => '0'])['error']));
verifie('route inconnue : 404', isset(get('/dashboard/personnel/tout')['error']) && http_response_code() === 404);
verifie('PUT : 404', isset(pstRoute('PUT', '/dashboard/personnel/creer')['error']) && http_response_code() === 404);

echo "Le code de la page (05/12/2026, audit complet, part 1)\n";
$css = (string) file_get_contents(__DIR__ . '/../public/dashboard/personnel.css');
$djs = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');
$dcss = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.css');
verifie('B2 : au téléphone, l’échéance et le retard passent sous le nom', (bool) preg_match('/@media \(max-width:700px\)\{\.pst-rt tr\{display:flex;flex-wrap:wrap[^@]*\.pst-rt td\.num\{text-align:left;white-space:normal\}\}/', $css));
verifie('D6 : un retard en --stop, un manque en --prize-ink', str_contains($css, '.pst-rt td.pst-ko{color:var(--stop)}') && str_contains($djs, 'color:var(--prize-ink)">Coût matière incomplet'));
verifie('A8 : le moment « à venir » d’une checklist à l’heure de Bruxelles', str_contains($djs, 'const mNow = opMaintenant(), hNow = mNow == null ? null : opHM(mNow);'));
verifie('A9 : un filtre « À venir »', str_contains($djs, "filtre('avenir', 'À venir ' + n.avenir, 'mu')"));
verifie('D7 : les rangs du réseau sans étiquette pleine', !preg_match('/\.rg(\.(top|bas|mu))?\{[^}]*background/', $dcss));
// Décision 27 de l'audit complet (05/12/2026), variante A : les filtres des checklists du jour sont blancs, l'état y est un
// point de 8 px, le choisi prend le liseré bordeaux ; le markup (`filtre`, dashboard.js) ne change pas.
preg_match_all('/(?<=[}\n])(\.tj-f(?:\.(?:ko|wa|ok|mu))?(?:,\.tj-f(?:\.(?:ko|wa|ok|mu))?)*)\{([^}]*)\}/', $dcss, $tjf);
verifie('27 : les filtres des Tâches sans fond d’état : blancs, bordés de --line, le texte en --muted-2 (« Toutes » et « À venir » aussi)',
    $tjf[1] === ['.tj-f,.tj-f.mu'] && str_contains($tjf[2][0], 'background:#fff') && str_contains($tjf[2][0], 'border:1px solid var(--line)') && str_contains($tjf[2][0], 'color:var(--muted-2)')
    && !preg_match('/\.tj-f[^{]*\{[^}]*(--stop-soft|--prize-soft|rgba\(63,122,82)/', $dcss), json_encode($tjf[1]));
verifie('27 : l’état par un point de 8 px (--stop, --prize, --green), aucun pour « Toutes » et « À venir »',
    str_contains($dcss, ".tj-f.ko::before,.tj-f.wa::before,.tj-f.ok::before{content:'';width:8px;height:8px;border-radius:50%;flex:none}")
    && str_contains($dcss, '.tj-f.ko::before{background:var(--stop)}.tj-f.wa::before{background:var(--prize)}.tj-f.ok::before{background:var(--green)}')
    && !str_contains($dcss, '.tj-f.mu::before') && !str_contains($dcss, '.tj-f::before'));
// Le fond à peine teinté s'écrit --accent-soft depuis la décision 24 (lot 3, 05/12/2026) : rgba(141, 29, 44, 0.05), le même rendu.
verifie('27 : le filtre choisi en liseré bordeaux sur fond à peine teinté, jamais en blanc sur aplat',
    str_contains($dcss, '.tj-f.on{background:var(--accent-soft);border-color:var(--accent);color:var(--accent)}') && !preg_match('/\.tj-f\.on[^{]*\{[^}]*color:\s*#fff/', $dcss));
verifie('27 : le markup des filtres ne change pas', str_contains($djs, 'const filtre = (v, lib, cls) => `<button type="button" class="tj-f ${cls}${S.tjF === v ? \' on\' : \'\'}" data-tjf="${v}">${lib}</button>`;'));

echo "L'écran (lecture du code de personnel.js : 05/12/2026, audit complet, part 2)\n";
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/personnel.js');
verifie('B11 : un refus du compte du magasin garde le texte du serveur (« un autre magasin »), aux trois fenêtres',
    substr_count($js, 'F.refus = e.message') === 3 && substr_count($js, '${esc(F.refus || ') === 3 && str_contains($js, 'F.refus = null; monter();'));
verifie('A3 : le prénom prend le focus une fois, à l’ouverture', str_contains($js, "if (p && !p.value && !F.focusPrenom) { F.focusPrenom = true; p.focus(); }"));
verifie('B17 : « le PIN d’Emma »', str_contains($js, 'const deNom = ') && str_contains($js, "'Le PIN ' + deNom(r.nom)") && !str_contains($js, "'Le PIN de ' + r.nom"));

verifie('06 : le champ « Taux horaire (facultatif) » sous « Contrat », envoyé en nombre seulement s’il est rempli',
    str_contains($js, '${sel(\'contrat\', \'Contrat\', L.contrats)}' . "\n          " . '${ch(\'taux\', \'Taux horaire (facultatif)\'') && str_contains($js, 'if (tx != null) { corps.taux = tx; }')
    && str_contains($js, '\'Le taux horaire doit être un nombre (par exemple 15,80).\''));
verifie('06 : refusé ou sans réponse, la fenêtre reste, figée, et le dit ; écrit, elle se ferme comme avant',
    str_contains($js, 'r.taux === \'refuse\' ? \'Son taux horaire n’a pas pu être enregistré : mettez-le dans sa fiche.\' : \'Son taux horaire : issue incertaine, relisez sa fiche.\'')
    && str_contains($js, 'const fige = !!(F.fait || F.incertain), dis = fige ? \' disabled\' : \'\';') && str_contains($js, 'if (!F || F.envoi || F.fait || F.incertain) { return; }'));
verifie('06 : la création sans réponse : « issue incertaine, relisez l’équipe », plus « Rien n’est créé : … HTTP 0 »',
    str_contains($js, 'F.msg = \'Issue incertaine : TF Buddy n’a pas répondu. Relisez l’équipe avant de recommencer.\'') && str_contains($js, '\'<button type="button" class="btn btn--ghost" data-pst-fermer="1">Fermer et relire</button>\''));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
