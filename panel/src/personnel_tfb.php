<?php
declare(strict_types=1);

/**
 * Dashboard magasin › Mon équipe : Nouvelle personne, désactiver et réactiver ; Tâches : le rappel des tâches en retard
 * (03/12/2026, module 8 du transfert de TF Buddy ; Sam : « fais tout »).
 *
 * Repris du panel TF Buddy (dépôt ThaiZu/tfb-panel) : Employés › Ajouter un employé (`views/employee/new.twig`,
 * `EmployeeController::ajaxInsert`), l'activité d'un employé (`ajaxUpdateStatus`, `soft_delete`) et le rappel des tâches
 * en retard (`views/page_components/task_reminder.twig`, `TaskReminderRepository`). Tout passe par l'API de TF Buddy ;
 * rien n'est gardé au cockpit.
 *
 * Tranché (03/12/2026, « fais tout » : les réponses recommandées) :
 *   1. « Nouvelle personne » est un bouton de Mon équipe (onglet Responsabilités) ; la fenêtre reprend les champs du
 *      panel : prénom, nom, nom affiché (« Prénom N. » proposé), téléphone et son pays, langue, forme de contrat, PIN
 *      à 4 chiffres, postes de travail. `POST /employees` avec le magasin de la requête.
 *   2. Le PIN ne fait que passer : envoyé à TF Buddy, jamais gardé, jamais journalisé, jamais renvoyé à l'écran.
 *   3. Créer, désactiver ou réactiver une personne exige le compte TF Buddy du magasin (ce sont des accès à la caisse et
 *      à Kitchen) ; sans lui, rien n'est envoyé. Le compte du cockpit n'est jamais essayé à sa place.
 *   4. Désactiver se fait dans la fiche de la personne, après une question (TF Buddy ferme ses sessions) ; la personne
 *      est relue avant : d'un autre magasin, la personne connectée, ou le franchisé, c'est refusé. Les personnes
 *      désactivées se listent sous Responsabilités, chacune avec « Réactiver ».
 *   5. Le rappel des tâches en retard : pas de fenêtre qui bloque chaque page comme au panel ; le rail compte en bordeaux
 *      les tâches en retard (Tâches) et la page Tâches les liste en tête, avec leur échéance. Elles se font dans Kitchen,
 *      sur la tablette. La réponse de TF Buddy est contrôlée comme au panel (le magasin, le nombre, la fraîcheur).
 *   6. Rien au téléphone pour Nouvelle personne ; le rappel, oui (la page Tâches y existe).
 *
 * Routes (relayées par shared/public/api/index.php) : GET /dashboard/personnel/{postes, desactives},
 * POST /dashboard/personnel/{creer, activer}, GET /dashboard/taches/retard.
 */

// Les mêmes libellés que la fiche de la personne (equipe_fiche.php), qui les modifie ensuite.
const PST_CONTRATS = ['employment_contract' => 'Contrat de travail', 'civil_law_contract' => 'Contrat civil', 'b2b' => 'B2B',
    'temporary_work' => 'Intérim', 'internship' => 'Stage', 'volunteer' => 'Bénévole', 'other' => 'Autre'];
const PST_LANGUES = ['fr' => 'Français', 'nl' => 'Néerlandais', 'en' => 'Anglais', 'pl' => 'Polonais'];
const PST_PAYS = ['BE' => 'Belgique', 'FR' => 'France', 'NL' => 'Pays-Bas', 'LU' => 'Luxembourg', 'DE' => 'Allemagne', 'PL' => 'Pologne'];
const PST_ERREURS = ['PHONE_ALREADY_EXISTS' => 'ce numéro de téléphone est déjà celui d’une autre personne', 'PHONE_TAKEN' => 'ce numéro de téléphone est déjà pris',
    'INVALID_PHONE' => 'le numéro de téléphone n’est pas valable', 'INVALID_PIN' => 'le PIN doit faire 4 chiffres', 'EMPLOYEE_NOT_FOUND' => 'cette personne n’existe plus'];

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────────────────────────── */

/** Un texte de saisie : nettoyé, borné ; '' si vide. */
function pstTexte($v, int $max = 60): string
{
    $s = is_scalar($v) ? trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '') : '';
    return mb_substr($s, 0, $max);
}

/** Le nom affiché proposé : « Prénom N. ». */
function pstAffiche(string $prenom, string $nom): string
{
    return $prenom === '' ? '' : trim($prenom . ($nom !== '' ? ' ' . mb_strtoupper(mb_substr($nom, 0, 1)) . '.' : ''));
}

/** Un téléphone saisi : chiffres, espaces, points, tirets, un « + » en tête ; 8 à 15 chiffres. → le numéro nettoyé, ou null. */
function pstTelephone($v): ?string
{
    $s = is_scalar($v) ? trim((string) $v) : '';
    if (!preg_match('/^\+?[0-9 .\/()-]+$/', $s)) { return null; }
    $chiffres = preg_replace('/\D/', '', $s) ?? '';
    if (strlen($chiffres) < 8 || strlen($chiffres) > 15) { return null; }
    return (str_starts_with($s, '+') ? '+' : '') . $chiffres;
}

/** Le PIN : exactement 4 chiffres, en texte (un PIN « 0042 » garde ses zéros). */
function pstPin($v): ?string { return is_string($v) && preg_match('/^[0-9]{4}$/', $v) ? $v : null; }

/** Les postes de travail du réseau : [id => nom]. */
function pstPostesDe($d): array
{
    $o = [];
    foreach (achListe($d) as $w) {
        $id = (int) ($w['id'] ?? 0); $n = pclTexte($w['name'] ?? '');
        if ($id > 0 && $n !== '' && (!array_key_exists('active', $w) || !empty($w['active']))) { $o[$id] = $n; }
    }
    asort($o, SORT_NATURAL | SORT_FLAG_CASE);
    return $o;
}

/**
 * Le corps de la création, contrôlé : [corps pour TF Buddy, erreur]. `$postes` : les postes connus du réseau.
 * Le PIN n'est dans le corps que pour TF Buddy ; il n'est ni gardé ni renvoyé.
 */
function pstCorpsCreation(array $b, int $shop, array $postes): array
{
    $prenom = pstTexte($b['prenom'] ?? ''); $nom = pstTexte($b['nom'] ?? '');
    if ($prenom === '' || $nom === '') { return [null, 'le prénom et le nom']; }
    $affiche = pstTexte($b['affiche'] ?? '', 40) ?: pstAffiche($prenom, $nom);
    $tel = pstTelephone($b['telephone'] ?? '');
    if ($tel === null) { return [null, 'un numéro de téléphone (8 à 15 chiffres) : la personne s’y connecte avec son PIN']; }
    $pays = strtoupper(pstTexte($b['pays'] ?? 'BE', 2));
    if (!isset(PST_PAYS[$pays])) { return [null, 'le pays du téléphone']; }
    $langue = pstTexte($b['langue'] ?? 'fr', 2);
    if (!isset(PST_LANGUES[$langue])) { return [null, 'la langue']; }
    $contrat = pstTexte($b['contrat'] ?? 'employment_contract', 30);
    if (!isset(PST_CONTRATS[$contrat])) { return [null, 'la forme de contrat']; }
    $pin = pstPin($b['pin'] ?? null);
    if ($pin === null) { return [null, 'un PIN de 4 chiffres']; }
    $ws = [];
    foreach ((array) ($b['postes'] ?? []) as $p) {
        if (!is_numeric($p) || !isset($postes[(int) $p])) { return [null, 'des postes de travail du réseau']; }
        $ws[(int) $p] = (int) $p;
    }
    return [['id_shop' => $shop, 'name' => $prenom, 'surname' => $nom, 'display_name' => $affiche, 'phone' => $tel, 'phone_country' => $pays,
        'lang_code' => $langue, 'employment_type' => $contrat, 'pin' => $pin, 'workstations' => array_values($ws)], null];
}

/** Une personne désactivée, réduite à ce que l'écran montre (jamais le téléphone ni les accès). */
function pstDesactive(array $r): array
{
    $nom = trim(pclTexte($r['name'] ?? '') . ' ' . pclTexte($r['surname'] ?? ''));
    return ['id' => (int) ($r['id'] ?? 0), 'nom' => $nom !== '' ? $nom : (pclTexte($r['display_name'] ?? '') ?: 'Employé ' . (int) ($r['id'] ?? 0)),
        'affiche' => pclTexte($r['display_name'] ?? '') ?: null, 'contrat' => PST_CONTRATS[pclTexte($r['employment_type'] ?? '')] ?? null];
}
function pstEstActive(array $r): bool { return empty($r['soft_delete']) && (!array_key_exists('active', $r) || (bool) $r['active']); }

/**
 * Le rappel de TF Buddy, contrôlé comme au panel (TaskReminderRepository::validate) : le magasin, le nombre, l'échéance
 * de la réponse, chaque tâche (pas faite). → [rappel, erreur].
 */
function pstRappel($d, int $shop, ?int $maintenant = null): array
{
    $maintenant ??= time();
    $x = is_array($d) && is_array($d['data'] ?? null) && !array_is_list($d['data']) ? $d['data'] : $d;
    if (!is_array($x) || (int) ($x['shop_id'] ?? 0) !== $shop || !is_int($x['overdue_count'] ?? null) || !is_array($x['tasks'] ?? null)
        || !array_is_list($x['tasks']) || $x['overdue_count'] !== count($x['tasks'])) {
        return [null, 'réponse de TF Buddy illisible'];
    }
    try { $fin = new DateTimeImmutable((string) ($x['valid_until'] ?? 'x')); $zone = new DateTimeZone((string) ($x['timezone'] ?? 'x')); }
    catch (Throwable) { return [null, 'réponse de TF Buddy illisible']; }
    if ($fin->getTimestamp() <= $maintenant) { return [null, 'réponse de TF Buddy périmée']; }
    $t = [];
    foreach ($x['tasks'] as $k) {
        if (!is_array($k) || !is_int($k['task_id'] ?? null) || $k['task_id'] < 1 || !is_string($k['name'] ?? null) || !is_string($k['due_at'] ?? null)
            || !is_string($k['status'] ?? null) || $k['status'] === 'DONE') {
            return [null, 'réponse de TF Buddy illisible'];
        }
        try { $due = (new DateTimeImmutable($k['due_at']))->setTimezone($zone); } catch (Throwable) { return [null, 'échéance illisible'] ; }
        $t[] = ['id' => $k['task_id'], 'nom' => pclTexte($k['name']), 'echeance' => $due->format('Y-m-d H:i'), 'retard' => max(0, (int) floor(($maintenant - $due->getTimestamp()) / 60))];
    }
    usort($t, static fn ($a, $b) => strcmp($a['echeance'], $b['echeance']));
    return [['n' => count($t), 'taches' => $t, 'jusqua' => $fin->format(DATE_ATOM)], null];
}

/* ── Les appels ─────────────────────────────────────────────────────────────────────────────────────────────────── */

/**
 * Une lecture : le compte du magasin, puis le compte du cockpit (achLire) ; ce qu'ils n'obtiennent pas, la lecture de Mon
 * équipe (eqpGet, le compte admin de l'ERP en repli : mesuré le 23/11/2026, les employés se refusent au compte du cockpit).
 */
function pstLire(string $chemin): array
{
    [$d, $r] = achLire($chemin);
    if ($d === null && function_exists('eqpGet') && is_array($x = eqpGet($chemin))) { return [$x, ['code' => 200, 'corps' => $x]]; }
    return [$d, $r];
}

/** Un appel avec le compte du magasin, lui seul : null sans lui. */
function pstMagasin(string $m, string $chemin, ?array $corps = null): ?array
{
    if (!function_exists('tfbmJeton') || tfbmJeton() === null) { return null; }
    return tfbmAppel($m, $chemin, $corps, 30);
}
function pstSansMagasin(string $quoi): array
{
    http_response_code(403);
    $t = 'Pour ' . $quoi . ', connectez le compte TF Buddy du magasin (téléphone, PIN, code SMS) : ce sont les accès de l’équipe à la caisse et à Kitchen.';
    return ['ok' => false, 'refus' => true, 'magasin' => false, 'texte' => $t, 'error' => $t];
}
/** Le refus de TF Buddy, dit en clair (le corps envoyé, avec le PIN, n'y figure jamais). */
function pstEchec(array $r, string $quoi): array
{
    $c = $r['corps'] ?? null;
    $nom = is_array($c) ? strtoupper(pclTexte($c['description'] ?? $c['code'] ?? $c['error'] ?? '')) : '';
    $code = (int) ($r['code'] ?? 0);
    if (in_array($code, [401, 403], true)) { return pstSansMagasin($quoi); }
    http_response_code($code >= 400 && $code < 500 ? 422 : 502);
    $msg = $code >= 400 && $code < 500 && is_array($c) ? pclTexte($c['message'] ?? '') : '';
    return ['ok' => false, 'error' => 'TF Buddy refuse ' . $quoi . ' : ' . (PST_ERREURS[$nom] ?? ($msg !== '' ? mb_substr($msg, 0, 160) : 'HTTP ' . $code)) . '.'];
}

/* ── Les routes ─────────────────────────────────────────────────────────────────────────────────────────────────── */

/** GET /dashboard/personnel/postes : les postes de travail du réseau, les listes de la fenêtre. */
function ep_personnel_postes(int $shop): array
{
    [$d, $r] = pstLire('/operational-framework/workstations');
    if ($d === null) { return achEchec($r, 'les postes de travail'); }
    $P = pstPostesDe($d);
    $l = static fn (array $a) => array_map(static fn ($k, $v) => ['cle' => $k, 'nom' => $v], array_keys($a), $a);
    return ['ok' => true, 'postes' => array_map(static fn ($id, $n) => ['id' => $id, 'nom' => $n], array_keys($P), $P), 'contrats' => $l(PST_CONTRATS),
        'langues' => $l(PST_LANGUES), 'pays' => $l(PST_PAYS), 'magasin' => function_exists('tfbmJeton') && tfbmJeton() !== null];
}

/** GET /dashboard/personnel/desactives : les personnes désactivées du magasin. */
function ep_personnel_desactives(int $shop): array
{
    [$d, $r] = pstLire('/shops/' . $shop . '/employees');
    if ($d === null) { return achEchec($r, 'l’équipe du magasin'); }
    $o = [];
    foreach (achListe($d) as $e) {
        if ((int) ($e['id_shop'] ?? $shop) !== $shop || pstEstActive($e) || (int) ($e['id'] ?? 0) < 1) { continue; }
        $o[] = pstDesactive($e);
    }
    usort($o, static fn ($a, $b) => strcoll($a['nom'], $b['nom']));
    return ['ok' => true, 'personnes' => $o];
}

/** POST /dashboard/personnel/creer {shop, prenom, nom, affiche, telephone, pays, langue, contrat, pin, postes[]}. */
function wr_personnel_creer(array $b, int $shop): array
{
    if (!function_exists('tfbmJeton') || tfbmJeton() === null) { return pstSansMagasin('créer une personne'); }
    [$d, $r] = pstLire('/operational-framework/workstations');
    if ($d === null) { return achEchec($r, 'les postes de travail'); }
    [$corps, $err] = pstCorpsCreation($b, $shop, pstPostesDe($d));
    if ($corps === null) { http_response_code(400); return ['ok' => false, 'error' => 'Il manque ' . $err . '.']; }
    $w = pstMagasin('POST', '/employees', $corps);
    unset($corps['pin']);
    if ($w === null) { return pstSansMagasin('créer une personne'); }
    $c = is_array($w['corps'] ?? null) ? $w['corps'] : [];
    if ($w['code'] < 200 || $w['code'] >= 300 || (array_key_exists('success', $c) && $c['success'] === false)) { return pstEchec($w, 'la nouvelle personne'); }
    $e = achObjet($c) ?? [];
    $id = (int) ($e['id'] ?? $e['id_employee'] ?? 0);
    return ['ok' => true, 'id' => $id ?: null, 'nom' => $corps['name'] . ' ' . $corps['surname'], 'affiche' => $corps['display_name'], 'postes' => count($corps['workstations'])];
}

/** POST /dashboard/personnel/activer {shop, id, actif} : désactiver ou réactiver, la personne relue avant. */
function wr_personnel_activer(array $b, int $shop): array
{
    $id = is_numeric($b['id'] ?? null) ? (int) $b['id'] : 0;
    if ($id < 1 || !array_key_exists('actif', $b)) { http_response_code(400); return ['ok' => false, 'error' => 'la personne et ce qu’on en fait']; }
    $actif = filter_var($b['actif'], FILTER_VALIDATE_BOOLEAN);
    $quoi = $actif ? 'réactiver une personne' : 'désactiver une personne';
    if (!function_exists('tfbmJeton') || tfbmJeton() === null) { return pstSansMagasin($quoi); }
    $lu = pstMagasin('GET', '/employees/' . $id);
    if ($lu === null) { return pstSansMagasin($quoi); }
    $e = $lu['code'] >= 200 && $lu['code'] < 300 ? achObjet($lu['corps'] ?? null) : null;
    $acte = $actif ? 'la réactivation' : 'la désactivation';
    // Une réponse vide, ou un 404 : la personne n'est plus (ou n'a jamais été) dans TF Buddy.
    if ($e === null) { return pstEchec(($lu['code'] >= 200 && $lu['code'] < 300) || $lu['code'] === 404 ? ['code' => 404, 'corps' => ['description' => 'EMPLOYEE_NOT_FOUND']] : $lu, $acte); }
    if ((int) ($e['id_shop'] ?? 0) !== $shop) { http_response_code(403); return ['ok' => false, 'error' => 'Cette personne n’est pas de l’équipe de ce magasin.']; }
    $nom = pstDesactive($e)['nom'];
    if (pstEstActive($e) === $actif) { return ['ok' => true, 'id' => $id, 'nom' => $nom, 'actif' => $actif, 'deja' => true]; }
    if (!$actif) {
        if (function_exists('achEmploye') && achEmploye() === $id) { http_response_code(422); return ['ok' => false, 'error' => 'La personne connectée au compte TF Buddy du magasin ne se désactive pas elle-même.']; }
        if (in_array(pclTexte($e['franchise_role'] ?? ''), ['franchisee', 'franchise_partner'], true)) { http_response_code(422); return ['ok' => false, 'error' => $nom . ' est franchisé·e : son accès ne se désactive pas depuis le dashboard.']; }
    }
    $w = pstMagasin('PATCH', '/employees/' . $id, ['soft_delete' => $actif ? 0 : 1]);
    if ($w === null) { return pstSansMagasin($quoi); }
    $c = is_array($w['corps'] ?? null) ? $w['corps'] : [];
    if ($w['code'] < 200 || $w['code'] >= 300 || (array_key_exists('success', $c) && $c['success'] === false)) { return pstEchec($w, $acte); }
    return ['ok' => true, 'id' => $id, 'nom' => $nom, 'actif' => $actif];
}

/** GET /dashboard/taches/retard : les tâches du magasin en retard (le rappel du panel), avec le compte du magasin. */
function ep_taches_retard(int $shop): array
{
    // Le compte du magasin, et le bon (03/12/2026, audit des doublons, point 7) : TF Buddy ne compare pas le magasin au
    // jeton sur ses routes de tâches ; un jeton d'un autre magasin est refusé ici, avant tout appel. Sans le contrôle
    // (boutique_tfb.php pas chargé), rien ne part.
    if (function_exists('tfbmJeton') && tfbmJeton() !== null) {
        if (!function_exists('btqBonMagasin')) { http_response_code(503); return ['ok' => false, 'error' => 'Le contrôle du compte du magasin n’est pas chargé.']; }
        if (($x = btqBonMagasin($shop, 'les tâches en retard')) !== null) { return $x + ['n' => null, 'taches' => []]; }
    }
    $r = pstMagasin('GET', '/shops/' . $shop . '/task-reminders');
    if ($r === null) { return ['ok' => true, 'magasin' => false, 'n' => null, 'taches' => []]; }
    if ($r['code'] < 200 || $r['code'] >= 300) {
        if (in_array((int) $r['code'], [401, 403], true)) { return ['ok' => true, 'magasin' => false, 'n' => null, 'taches' => [], 'magasinExpire' => (int) $r['code'] === 401]; }
        http_response_code(502); return ['ok' => false, 'error' => 'TF Buddy ne rend pas les tâches en retard (' . pclMotif($r) . ').'];
    }
    [$x, $err] = pstRappel($r['corps'] ?? null, $shop);
    if ($x === null) { http_response_code(502); return ['ok' => false, 'error' => 'TF Buddy ne rend pas les tâches en retard (' . $err . ').']; }
    return ['ok' => true, 'magasin' => true] + $x;
}

function pstRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/personnel/') && $path !== '/dashboard/taches/retard') { return null; }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { http_response_code(503); return ['ok' => false, 'error' => 'TF Buddy n’est pas configuré au cockpit']; }
    if ($method === 'GET') {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($path) {
            '/dashboard/personnel/postes' => ep_personnel_postes($shop),
            '/dashboard/personnel/desactives' => ep_personnel_desactives($shop),
            '/dashboard/taches/retard' => ep_taches_retard($shop),
            default => (static function (): array { http_response_code(404); return ['error' => 'route inconnue']; })(),
        };
    }
    if ($method === 'POST') {
        $b = body();
        $shop = achShop($b);
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($path) {
            '/dashboard/personnel/creer' => wr_personnel_creer($b, $shop),
            '/dashboard/personnel/activer' => wr_personnel_activer($b, $shop),
            default => (static function (): array { http_response_code(404); return ['error' => 'route inconnue']; })(),
        };
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
