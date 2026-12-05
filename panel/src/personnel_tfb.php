<?php
declare(strict_types=1);

require_once __DIR__ . '/tfb_appel.php';   // la famille d'appel à TF Buddy (03/12/2026)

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
 *      à Kitchen) ; sans lui, rien n'est envoyé. Le compte du cockpit n'est jamais essayé à sa place. Le jeton d'un autre
 *      magasin est refusé avant toute lecture (04/12/2026, audit fonctionnel : tfaBonMagasin, comme l'accès d'une personne).
 *   4. Désactiver se fait dans la fiche de la personne, après une question (TF Buddy ferme ses sessions) ; la personne
 *      est relue avant : d'un autre magasin, la personne connectée, ou le franchisé, c'est refusé. Les personnes
 *      désactivées se listent sous Responsabilités, chacune avec « Réactiver ».
 *   5. Le rappel des tâches en retard : pas de fenêtre qui bloque chaque page comme au panel ; le rail compte en bordeaux
 *      les tâches en retard (Tâches) et la page Tâches les liste en tête, avec leur échéance. Elles se font dans Kitchen,
 *      sur la tablette. La réponse de TF Buddy est contrôlée comme au panel (le magasin, le nombre, la fraîcheur).
 *   6. Rien au téléphone pour Nouvelle personne ; le rappel, oui (la page Tâches y existe).
 *
 * Routes (relayées par shared/public/api/index.php) : GET /dashboard/personnel/{postes, desactives, liste},
 * POST /dashboard/personnel/{creer, activer, acces}, GET /dashboard/taches/retard.
 *
 * Reprise de l'audit E (04/12/2026, « fais tout ») : la liste de l'équipe (statut, rôle, contrat, langue, taux, note
 * moyenne, téléphone à corriger, PIN manquant), le PIN réinitialisé et le téléphone corrigé dans la fiche (le compte du
 * magasin seul, et le bon), le pays du téléphone déduit d'un numéro en « + » (IT, GB et « International » ajoutés).
 */

// Les mêmes libellés que la fiche de la personne (equipe_fiche.php), qui les modifie ensuite.
const PST_CONTRATS = ['employment_contract' => 'Contrat de travail', 'civil_law_contract' => 'Contrat civil', 'b2b' => 'B2B',
    'temporary_work' => 'Intérim', 'internship' => 'Stage', 'volunteer' => 'Bénévole', 'other' => 'Autre'];
const PST_LANGUES = ['fr' => 'Français', 'nl' => 'Néerlandais', 'en' => 'Anglais', 'pl' => 'Polonais'];
// Les pays du sélecteur du panel (`views/employee/phone-country.twig`), dans son ordre, et « International » (vide) : un
// numéro qui commence par « + » porte son pays (04/12/2026, reprise de l'audit E : le pays est déduit du numéro).
const PST_PAYS = ['BE' => 'Belgique', 'FR' => 'France', 'NL' => 'Pays-Bas', 'LU' => 'Luxembourg', 'DE' => 'Allemagne', 'PL' => 'Pologne', 'IT' => 'Italie',
    'GB' => 'Royaume-Uni', '' => 'International'];
/** Les indicatifs des pays de la liste, le plus long d'abord (+352 avant +3…). */
const PST_INDICATIFS = ['352' => 'LU', '32' => 'BE', '33' => 'FR', '31' => 'NL', '49' => 'DE', '48' => 'PL', '39' => 'IT', '44' => 'GB'];
const PST_ERREURS = ['PHONE_ALREADY_EXISTS' => 'ce numéro de téléphone est déjà celui d’une autre personne', 'PHONE_TAKEN' => 'ce numéro de téléphone est déjà pris',
    'INVALID_PHONE' => 'le numéro de téléphone n’est pas valable', 'INVALID_PIN' => 'le PIN doit faire 4 chiffres', 'EMPLOYEE_NOT_FOUND' => 'cette personne n’existe plus',
    'PIN_TOO_SIMPLE' => 'ce PIN est trop simple', 'PANEL_PIN_INVALID' => 'ce PIN est trop simple', 'WEAK_PIN' => 'ce PIN est trop simple'];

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

/** Un PIN trop simple (le panel : « bez 1111, 1234 i podobnych ») : quatre chiffres identiques ou une suite. */
function pstPinSimple(string $p): bool
{
    if (function_exists('tfbmPinSimple')) { return tfbmPinSimple($p); }
    $d = array_map('intval', str_split($p));
    if (count(array_unique($d)) === 1) { return true; }
    $mont = $desc = true;
    for ($i = 1; $i < count($d); $i++) { $mont = $mont && $d[$i] === $d[$i - 1] + 1; $desc = $desc && $d[$i] === $d[$i - 1] - 1; }
    return $mont || $desc;
}

/**
 * Le pays du téléphone (04/12/2026, audit E : « BE par défaut même pour un numéro saisi en +33 ») : un numéro en « + »
 * porte son pays — celui de son indicatif s'il est de la liste, sinon « International » (vide, comme le panel) ; un numéro
 * local garde le pays choisi, qui ne peut pas être « International ». → [pays, erreur].
 */
function pstPaysDuNumero(string $tel, string $choisi): array
{
    if (str_starts_with($tel, '+')) {
        foreach (PST_INDICATIFS as $ind => $pays) { if (str_starts_with($tel, '+' . $ind)) { return [$pays, null]; } }
        return ['', null];
    }
    $choisi = strtoupper($choisi);
    if ($choisi === '' || !isset(PST_PAYS[$choisi])) { return [null, 'le pays du téléphone (ou le numéro complet, avec + et l’indicatif)']; }
    return [$choisi, null];
}

/** Un numéro saisi en « 00 32… » devient « +32… » ; sinon tel quel (nettoyé par pstTelephone). */
function pstTelephoneIntl($v): ?string
{
    $t = pstTelephone($v);
    return $t !== null && !str_starts_with($t, '+') && str_starts_with($t, '00') && strlen($t) > 10 ? '+' . substr($t, 2) : $t;
}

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
    $tel = pstTelephoneIntl($b['telephone'] ?? '');
    if ($tel === null) { return [null, 'un numéro de téléphone (8 à 15 chiffres) : la personne s’y connecte avec son PIN']; }
    [$pays, $ep] = pstPaysDuNumero($tel, pstTexte($b['pays'] ?? 'BE', 2));
    if ($pays === null) { return [null, $ep]; }
    $langue = pstTexte($b['langue'] ?? 'fr', 2);
    if (!isset(PST_LANGUES[$langue])) { return [null, 'la langue']; }
    $contrat = pstTexte($b['contrat'] ?? 'employment_contract', 30);
    if (!isset(PST_CONTRATS[$contrat])) { return [null, 'la forme de contrat']; }
    $pin = pstPin($b['pin'] ?? null);
    if ($pin === null) { return [null, 'un PIN de 4 chiffres']; }
    if (pstPinSimple($pin)) { return [null, 'un PIN moins simple (ni quatre chiffres identiques, ni une suite comme 1234)']; }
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
function pstMagasin(string $m, string $chemin, ?array $corps = null): ?array { return tfaMagasin($m, $chemin, $corps, 30); }
function pstSansMagasin(string $quoi): array
{
    return tfaRefusMagasin('Pour ' . $quoi . ', connectez le compte TF Buddy du magasin (téléphone, PIN, code SMS) : ce sont les accès de l’équipe à la caisse et à Kitchen.');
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
        'langues' => $l(PST_LANGUES), 'pays' => $l(PST_PAYS), 'magasin' => tfaAvecMagasin()];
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

/**
 * L'identifiant de la personne que `POST /employees` vient de créer : `id`, `id_employee`, `inserted_id` (le panel,
 * `views/employee/new.twig:215`), à la racine ou sous `data` ; null s'il n'y est pas.
 */
function pstIdCree($c): ?int
{
    if (!is_array($c)) { return null; }
    foreach ([achObjet($c) ?? [], $c] as $o) {
        foreach (['id', 'id_employee', 'inserted_id'] as $k) {
            if (isset($o[$k]) && is_numeric($o[$k]) && (int) $o[$k] > 0) { return (int) $o[$k]; }
        }
    }
    return null;
}

/**
 * POST /dashboard/personnel/creer {shop, prenom, nom, affiche, telephone, pays, langue, contrat, pin, postes[], taux?}.
 *
 * Le taux horaire, facultatif (05/12/2026, décision 06 de l'audit complet, Sam : « 6 ok ») : contrôlé avant la création
 * comme dans la fiche (tfaTauxHoraire ; faux : 400, rien ne part) ; la personne créée, il part à part, comme au panel
 * (`overview.twig`, saveSalary) : `PATCH /employees/{id}` {money_per_hour} seul, le compte du magasin seul. La réponse ne
 * dit que son état, `taux` : `ecrit`, `refuse` (« mettez-le dans sa fiche ») ou `incertain` (sans réponse, rien n'est
 * rejoué) ; jamais la valeur, ni ici ni au journal. Sans réponse à la création elle-même : « issue incertaine » (504),
 * rien n'est rejoué (tfaEcrireMagasin, qui n'essaie jamais le compte du cockpit).
 */
function wr_personnel_creer(array $b, int $shop): array
{
    if (!tfaAvecMagasin()) { return pstSansMagasin('créer une personne'); }
    // Le compte du magasin, et le bon (04/12/2026, audit fonctionnel) : TF Buddy crée la personne dans le magasin de la
    // requête, même avec le jeton d'un autre magasin ; refusé ici, avant toute lecture.
    if (($x = tfaBonMagasin($shop, 'créer une personne')) !== null) { return $x; }
    $avecTaux = array_key_exists('taux', $b) && $b['taux'] !== null && $b['taux'] !== '';
    $taux = $avecTaux ? tfaTauxHoraire($b['taux']) : null;
    if ($avecTaux && $taux === null) { http_response_code(400); return ['ok' => false, 'error' => 'Le taux horaire doit être un nombre de 0 à 100 €/h (par exemple 15,80).']; }
    [$d, $r] = pstLire('/operational-framework/workstations');
    if ($d === null) { return achEchec($r, 'les postes de travail'); }
    [$corps, $err] = pstCorpsCreation($b, $shop, pstPostesDe($d));
    if ($corps === null) { http_response_code(400); return ['ok' => false, 'error' => 'Il manque ' . $err . '.']; }
    [$ok, $w] = tfaEcrireMagasin('POST', '/employees', $corps);
    unset($corps['pin']);
    if (!empty($w['sansMagasin'])) { return pstSansMagasin('créer une personne'); }
    if (!empty($w['incertain'])) {
        http_response_code(504);
        return ['ok' => false, 'incertain' => true, 'error' => 'TF Buddy n’a pas répondu : issue incertaine, relisez l’équipe avant de recommencer.'];
    }
    if (!$ok) { return pstEchec($w, 'la nouvelle personne'); }
    $id = pstIdCree($w['corps'] ?? null);
    $nom = $corps['name'] . ' ' . $corps['surname'];
    $o = ['ok' => true, 'id' => $id, 'nom' => $nom, 'affiche' => $corps['display_name'], 'postes' => count($corps['workstations'])];
    if (!$avecTaux) { return $o; }
    // Sans identifiant rendu, le taux ne peut pas partir : « mettez-le dans sa fiche ».
    if ($id === null) { return $o + ['taux' => 'refuse']; }
    [$okT, $wT] = tfaEcrireMagasin('PATCH', '/employees/' . $id, ['money_per_hour' => $taux]);
    if ($okT) { tfaJournal('equipe', $shop, $nom . ' (nouvelle personne) : taux horaire modifié (compte du magasin)'); }
    return $o + ['taux' => $okT ? 'ecrit' : (!empty($wT['incertain']) ? 'incertain' : 'refuse')];
}

/** POST /dashboard/personnel/activer {shop, id, actif} : désactiver ou réactiver, la personne relue avant. */
function wr_personnel_activer(array $b, int $shop): array
{
    $id = is_numeric($b['id'] ?? null) ? (int) $b['id'] : 0;
    if ($id < 1 || !array_key_exists('actif', $b)) { http_response_code(400); return ['ok' => false, 'error' => 'la personne et ce qu’on en fait']; }
    $actif = filter_var($b['actif'], FILTER_VALIDATE_BOOLEAN);
    $quoi = $actif ? 'réactiver une personne' : 'désactiver une personne';
    if (!tfaAvecMagasin()) { return pstSansMagasin($quoi); }
    // Le compte du magasin, et le bon (04/12/2026, audit fonctionnel), avant de relire la personne.
    if (($x = tfaBonMagasin($shop, $quoi)) !== null) { return $x; }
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
    if (tfaAvecMagasin()) {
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

/* ── La liste de l'équipe, le téléphone et le PIN d'une personne (04/12/2026, reprise de l'audit E) ─────────────── */

const PST_ROLES = ['employee' => 'Employé·e', 'franchisee' => 'Franchisé·e', 'franchise_partner' => 'Associé·e'];

/**
 * Une personne de la liste de l'équipe, réduite à ce que l'écran montre (liste blanche : jamais le téléphone en clair,
 * ni login, mot de passe, PIN, jeton). `telephone` : 'ok', 'a_corriger' (pas de `phone_e164` : elle ne se connecte pas
 * à l'app employés, comme le badge « Popraw telefon » du panel) ou null si TF Buddy n'en dit rien ; `pin` : true, false
 * ou null. `$tel` : TF Buddy porte-t-il `phone_e164` dans cette liste.
 */
function pstPersonneListe(array $r, bool $tel, ?array $note): array
{
    $d = pstDesactive($r);
    $role = pclTexte($r['franchise_role'] ?? '');
    $taux = isset($r['money_per_hour']) && is_numeric($r['money_per_hour']) ? round((float) $r['money_per_hour'], 2) : null;
    $contrat = pclTexte($r['employment_type'] ?? '');
    return ['id' => $d['id'], 'nom' => $d['nom'], 'affiche' => $d['affiche'], 'actif' => pstEstActive($r),
        'role' => isset(PST_ROLES[$role]) ? $role : 'employee', 'contrat' => isset(PST_CONTRATS[$contrat]) ? $contrat : null,
        'langue' => strtolower(pclTexte($r['lang_code'] ?? '')) ?: null, 'taux' => $taux,
        'fonctions' => array_values(array_filter(array_map(static fn ($p) => is_array($p) ? pclTexte($p['name'] ?? '') : '', (array) ($r['positions'] ?? [])))),
        'pin' => array_key_exists('pin_set', $r) ? (bool) $r['pin_set'] : null,
        'telephone' => $tel ? (pclTexte($r['phone_e164'] ?? '') !== '' ? 'ok' : 'a_corriger') : null,
        'note' => $note];
}

/** Le résumé des notes de TF Buddy (`evaluation-summary` : une carte id → {avg_rating, eval_count}, ou une liste). */
function pstNotesDe($d): array
{
    $x = is_array($d) && is_array($d['data'] ?? null) ? $d['data'] : $d;
    $o = [];
    if (!is_array($x)) { return $o; }
    $liste = array_is_list($x);
    foreach ($x as $k => $v) {
        if (!is_array($v)) { continue; }
        $id = (int) ($v['id_employee'] ?? $v['employee_id'] ?? (!$liste && is_numeric($k) ? $k : 0));
        $moy = $v['avg_rating'] ?? $v['average'] ?? null; $n = $v['eval_count'] ?? $v['count'] ?? null;
        if ($id < 1 || !is_numeric($moy) || !is_numeric($n) || (int) $n < 1) { continue; }
        $o[$id] = ['moyenne' => round((float) $moy, 1), 'n' => (int) $n];
    }
    return $o;
}

/** GET /dashboard/personnel/liste : toute l'équipe du magasin (actives et désactivées), pour la liste de Mon équipe. */
function ep_personnel_liste(int $shop): array
{
    [$d, $r] = pstLire('/shops/' . $shop . '/employees?include=positions');
    if ($d === null) { return achEchec($r, 'l’équipe du magasin'); }
    [$n] = pstLire('/shops/' . $shop . '/employees/evaluation-summary');
    $notes = $n === null ? null : pstNotesDe($n);
    $L = array_values(array_filter(achListe($d), static fn ($e) => is_array($e) && (int) ($e['id'] ?? 0) > 0 && (int) ($e['id_shop'] ?? $shop) === $shop));
    $tel = (bool) array_filter($L, static fn ($e) => array_key_exists('phone_e164', $e));
    $o = array_map(static fn ($e) => pstPersonneListe($e, $tel, $notes === null ? null : ($notes[(int) $e['id']] ?? null)), $L);
    usort($o, static fn ($a, $b) => strcoll($a['nom'], $b['nom']));
    return ['ok' => true, 'personnes' => $o, 'notesLues' => $notes !== null, 'telephoneLu' => $tel,
        'sansTelephone' => count(array_filter($o, static fn ($p) => $p['actif'] && $p['telephone'] === 'a_corriger')),
        'roles' => PST_ROLES, 'contrats' => PST_CONTRATS, 'langues' => PST_LANGUES,
        'pays' => array_map(static fn ($k, $v) => ['cle' => (string) $k, 'nom' => $v], array_keys(PST_PAYS), PST_PAYS), 'magasin' => tfaAvecMagasin()];
}

/**
 * POST /dashboard/personnel/acces {shop, id, pin?, telephone?, pays?} : réinitialiser le PIN d'une personne (un PIN oublié,
 * bloqué) ou corriger son téléphone, comme « Edytuj » du panel (`PATCH /employees/{id}` {pin} ou {phone, phone_country}).
 * Le compte TF Buddy du magasin seul, et le bon ; la personne relue avant : de ce magasin, active, ni la personne
 * connectée (son PIN se change dans la roue, avec l'actuel), ni un·e franchisé·e. Le PIN ne fait que passer : envoyé à
 * TF Buddy, jamais gardé, journalisé ni renvoyé. Une écriture restée sans réponse n'est pas rejouée : « relisez ».
 */
function wr_personnel_acces(array $b, int $shop): array
{
    $id = is_numeric($b['id'] ?? null) ? (int) $b['id'] : 0;
    $avecPin = array_key_exists('pin', $b) && $b['pin'] !== null && $b['pin'] !== '';
    $avecTel = array_key_exists('telephone', $b) && $b['telephone'] !== null && $b['telephone'] !== '';
    if ($id < 1 || (!$avecPin && !$avecTel)) { http_response_code(400); return ['ok' => false, 'error' => 'la personne, et un nouveau PIN ou un téléphone']; }
    $quoi = $avecPin ? ($avecTel ? 'le changement du PIN et du téléphone' : 'la réinitialisation d’un PIN') : 'la correction d’un téléphone';
    $corps = [];
    if ($avecPin) {
        $pin = pstPin($b['pin']);
        if ($pin === null) { http_response_code(422); return ['ok' => false, 'error' => 'Le PIN fait exactement 4 chiffres.']; }
        if (pstPinSimple($pin)) { http_response_code(422); return ['ok' => false, 'error' => 'PIN trop simple : ni quatre chiffres identiques, ni une suite (1234, 4321).']; }
        $corps['pin'] = $pin;
    }
    if ($avecTel) {
        $tel = pstTelephoneIntl($b['telephone']);
        if ($tel === null) { http_response_code(422); return ['ok' => false, 'error' => 'Le téléphone : 8 à 15 chiffres, un « + » en tête pour un numéro complet.']; }
        [$pays, $ep] = pstPaysDuNumero($tel, pstTexte($b['pays'] ?? '', 2));
        if ($pays === null) { http_response_code(422); return ['ok' => false, 'error' => 'Il manque ' . $ep . '.']; }
        $corps += ['phone' => $tel, 'phone_country' => $pays];
    }
    if (!function_exists('btqBonMagasin')) { http_response_code(503); return ['ok' => false, 'error' => 'Le contrôle du compte du magasin n’est pas chargé.']; }
    if (($x = btqBonMagasin($shop, $quoi)) !== null) { return $x; }
    $lu = pstMagasin('GET', '/employees/' . $id);
    if ($lu === null) { return pstSansMagasin($quoi); }
    $e = $lu['code'] >= 200 && $lu['code'] < 300 ? achObjet($lu['corps'] ?? null) : null;
    if ($e === null) { return pstEchec(($lu['code'] >= 200 && $lu['code'] < 300) || $lu['code'] === 404 ? ['code' => 404, 'corps' => ['description' => 'EMPLOYEE_NOT_FOUND']] : $lu, 'la modification'); }
    if ((int) ($e['id_shop'] ?? 0) !== $shop) { http_response_code(403); return ['ok' => false, 'error' => 'Cette personne n’est pas de l’équipe de ce magasin.']; }
    $nom = pstDesactive($e)['nom'];
    if (!pstEstActive($e)) { http_response_code(422); return ['ok' => false, 'error' => $nom . ' est désactivé·e : réactivez cette personne d’abord.']; }
    if (function_exists('achEmploye') && achEmploye() === $id) {
        http_response_code(422);
        return ['ok' => false, 'error' => 'C’est la personne connectée : son PIN se change dans la roue › Réglages TF Buddy › Mon profil (avec le PIN actuel), son téléphone au panel TF Buddy.'];
    }
    if (in_array(pclTexte($e['franchise_role'] ?? ''), ['franchisee', 'franchise_partner'], true)) {
        http_response_code(422); return ['ok' => false, 'error' => $nom . ' est franchisé·e : ses accès ne se changent pas depuis le dashboard.'];
    }
    $w = pstMagasin('PATCH', '/employees/' . $id, $corps);
    $pin = $corps['pin'] ?? null;
    unset($corps['pin']);
    if ($w === null) { return pstSansMagasin($quoi); }
    if ((int) $w['code'] === 0) {
        http_response_code(504);
        return ['ok' => false, 'incertain' => true, 'error' => 'TF Buddy n’a pas répondu : l’issue est incertaine. Relisez la fiche avant de recommencer.'];
    }
    $c = is_array($w['corps'] ?? null) ? $w['corps'] : [];
    if ($w['code'] < 200 || $w['code'] >= 300 || (array_key_exists('success', $c) && $c['success'] === false)) {
        $x = pstEchec($w, 'la modification');
        // Un message de TF Buddy qui répéterait le PIN : masqué (le PIN ne revient jamais à l'écran).
        if ($pin !== null && isset($x['error'])) { $x['error'] = str_replace($pin, '••••', $x['error']); }
        return $x;
    }
    tfaJournal('equipe', $shop, $nom . ' : ' . ($avecPin ? 'PIN réinitialisé' : '') . ($avecPin && $avecTel ? ', ' : '') . ($avecTel ? 'téléphone corrigé' : '') . ' (compte du magasin)');
    return ['ok' => true, 'id' => $id, 'nom' => $nom, 'pin' => $avecPin, 'telephone' => $avecTel, 'pays' => $avecTel ? $corps['phone_country'] : null];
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
            '/dashboard/personnel/liste' => ep_personnel_liste($shop),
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
            '/dashboard/personnel/acces' => wr_personnel_acces($b, $shop),
            default => (static function (): array { http_response_code(404); return ['error' => 'route inconnue']; })(),
        };
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
