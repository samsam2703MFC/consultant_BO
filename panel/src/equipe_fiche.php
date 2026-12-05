<?php
declare(strict_types=1);

require_once __DIR__ . '/tfb_appel.php';   // tfaTauxHoraire : le taux horaire, contrôlé comme dans Nouvelle personne (05/12/2026)

/**
 * Mon équipe › LA FICHE D'UNE PERSONNE (24/11/2026, Sam : « dans Mon équipe je n'ai pas accès à l'édition de chaque
 * membre du personnel, évaluation, coût… », maquette panel/docs/maquettes/equipe-gestion/fiche-personne/, variante A :
 * une fenêtre à onglets ; « rajouter un onglet avec ses KPI de vente et un graphique sur les 12 dernières semaines »).
 *
 * Ce que TF Buddy garde d'une personne (swagger : Employee, EmployeeWrite, EmployeeEvaluationRaw), rien de plus :
 *   GET   /dashboard/equipe/personne?shop=&id=              la fiche (identité, contrat, taux, compétences, postes)
 *   PATCH /dashboard/equipe/personne {shop, id, champs, avant}  prénom, nom, nom affiché, langue, contrat, rôle, taux
 *   GET   /dashboard/equipe/personne/evaluations?shop=&id=  ses notes (une par service) et les services des 14 derniers
 *                                                            jours à noter
 *   POST  /dashboard/equipe/personne/evaluation {shop, id, service, date, note 1..5, mot}   noter ou modifier (upsert)
 *   DELETE /dashboard/equipe/personne/evaluation {shop, id, evaluation}   supprimer une note (04/12/2026)
 *   GET   /dashboard/equipe/personne/niveaux?shop=&id=      ses postes de carrière et leur niveau, ce que chaque niveau
 *                                                            demande (compétences par section, exigences) (04/12/2026, lot 4)
 *   POST  /dashboard/equipe/personne/niveaux {shop, id, poste, niveau | null}   attribuer un niveau, retirer le poste
 *                                                            (`PUT|DELETE /employees/{id}/positions`, le compte du magasin)
 *   GET   /dashboard/equipe/personne/ventes?shop=&id=       les 12 dernières semaines complètes : vendu, tickets, panier,
 *                                                            pièces par ticket ; l'équipe ; les cibles du réseau
 *
 * Les contrôles du cockpit (comme les postes, equipe.php) : la personne est relue dans la liste des employés DU
 * magasin avant toute lecture de sa fiche et toute écriture ; un service noté est relu au planning du magasin, à sa
 * date, et doit être le sien. Le compte : pour lire, celui du cockpit, puis le compte admin de l'ERP s'il est refusé
 * (eqpGetParallele) ; pour écrire, celui du magasin seul, et le bon (eqpBonMagasin, eqpEcrire : 04/12/2026, audit
 * fonctionnel, 7, Différent 2). Le journal dit quels champs ont changé, jamais le taux horaire lui-même. Le téléphone et le PIN (04/12/2026, reprise de l'audit E : « réinitialiser le PIN d'une
 * vendeuse », « corriger son téléphone »), désactiver et réactiver : panel/src/personnel_tfb.php (`/dashboard/personnel/
 * acces`, `/activer`), avec le compte TF Buddy du magasin seul ; la fiche dit seulement si le téléphone est valable.
 * Une note se modifie (le même upsert de TF Buddy, sans limite de date pour une note qui existe) et se supprime
 * (`DELETE /evaluations/{id}`, écriture nouvelle : le compte du magasin seul, et le bon).
 *
 * Les ventes ne relisent pas les tickets : les jours déjà gravés par le cockpit (pvVentesJour : vendu et tickets par
 * vendeuse ; la moisson des tickets, pvLignesJour : les LIGNES par ticket, la règle du cockpit — « pièces par ticket »
 * à l'écran). Un jour de ventes manquant se lit (au plus EQF_VENTES_LECTURES par appel) ; les lignes, jamais : la
 * moisson est au cron. La couverture est rendue avec les chiffres.
 */

const EQF_CONTRATS = ['employment_contract' => 'Contrat de travail', 'civil_law_contract' => 'Contrat civil', 'b2b' => 'B2B',
    'temporary_work' => 'Intérim', 'internship' => 'Stage', 'volunteer' => 'Bénévole', 'other' => 'Autre'];
const EQF_ROLES = ['employee' => 'Employé·e', 'franchisee' => 'Franchisé·e (hors primes)', 'franchise_partner' => 'Associé·e'];
const EQF_LANGUES = ['fr' => 'Français', 'nl' => 'Néerlandais', 'en' => 'Anglais', 'pl' => 'Polonais'];
const EQF_SEMAINES = 12;
const EQF_A_NOTER_JOURS = 14;
/** Une note qui existe se modifie jusqu'à un an en arrière ; une nouvelle, sur un service des 60 derniers jours. */
const EQF_NOTE_MAX_JOURS = 366;
const EQF_VENTES_LECTURES = 10;
/** Les tickets en dessous desquels une personne ne compte pas dans le rang au panier moyen (12 semaines). */
const EQF_RANG_TICKETS_MIN = 30;

function eqfRoute(string $method, string $path): ?array
{
    if ($path === '/dashboard/equipe/personne') {
        if ($method === 'GET') { return ep_equipe_personne(); }
        if ($method === 'PATCH') { return wr_equipe_personne(); }
    }
    if ($method === 'GET' && $path === '/dashboard/equipe/personne/evaluations') { return ep_equipe_personne_evaluations(); }
    if ($method === 'POST' && $path === '/dashboard/equipe/personne/evaluation') { return wr_equipe_personne_evaluation(); }
    if ($method === 'DELETE' && $path === '/dashboard/equipe/personne/evaluation') { return wr_equipe_personne_evaluation_supprimer(); }
    if ($method === 'GET' && $path === '/dashboard/equipe/personne/ventes') { return ep_equipe_personne_ventes(); }
    if ($path === '/dashboard/equipe/personne/niveaux') {
        if ($method === 'GET') { return ep_equipe_personne_niveaux(); }
        if ($method === 'POST') { return wr_equipe_personne_niveau(); }
    }
    return null;
}

/** L'identifiant d'une personne : la requête (GET) ou le corps. */
function eqfId(?array $b = null): int
{
    $v = $b === null ? ($_GET['id'] ?? 0) : ($b['id'] ?? 0);
    return is_int($v) || (is_string($v) && ctype_digit($v)) ? (int) $v : 0;
}

/**
 * La personne, relue dans la liste des employés du magasin : [entrée brute | null, erreur | null].
 * L'erreur est la réponse à rendre (le panel muet, ou une personne d'un autre magasin).
 */
function eqfPersonneDuMagasin(int $shop, int $id): array
{
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return [null, eqpErreur(503, 'compte du panel non configuré')]; }
    $L = eqpLire($shop, ['emp']);
    if ($L['emp'] === null) { return [null, eqpErreur(502, 'le panel n’a pas rendu l’équipe du magasin')]; }
    foreach ($L['emp'] as $r) {
        if (is_array($r) && (int) ($r['id'] ?? 0) === $id && (int) ($r['id_shop'] ?? 0) === $shop) { return [$r, null]; }
    }
    return [null, eqpErreur(404, 'cette personne n’est pas de l’équipe du magasin', ['motif' => 'employe_inconnu'])];
}

/** Le nom d'un élément d'une liste du panel (compétence, poste, rôle) : name, title, label ou code. */
function eqfNomDe(mixed $x): string
{
    if (is_string($x)) { return trim($x); }
    if (!is_array($x)) { return ''; }
    foreach (['name', 'title', 'label', 'display_name', 'code'] as $k) { if (isset($x[$k]) && is_scalar($x[$k]) && trim((string) $x[$k]) !== '') { return trim((string) $x[$k]); } }
    return '';
}

/** La fiche, réduite à ce que l'écran montre (jamais un secret ni le téléphone en clair). */
function eqfFiche(array $r, ?array $detail = null): array
{
    $d = is_array($detail) ? $detail + $r : $r;
    $tel = (string) ($d['phone_e164'] ?? $d['phone'] ?? '');
    $chiffres = preg_replace('/\D/', '', $tel) ?? '';
    $niveau = static function ($p): ?string {
        if (!is_array($p)) { return null; }
        // `level_name` : la forme d'un poste attribué (EmployeePosition) ; les autres clés, au cas où.
        if (is_string($p['level_name'] ?? null) && trim($p['level_name']) !== '') { return trim($p['level_name']); }
        foreach (['level', 'position_level', 'current_level'] as $k) { if (isset($p[$k])) { $n = eqfNomDe($p[$k]); if ($n !== '') { return $n; } if (is_scalar($p[$k])) { return (string) $p[$k]; } } }
        return null;
    };
    // Le détail fait foi (array_merge) : son contrat passe devant celui de la liste (eqpPersonne, 27/11/2026).
    return array_merge(eqpPersonne($r), [
        'prenom' => trim((string) ($d['name'] ?? '')), 'nomFamille' => trim((string) ($d['surname'] ?? '')),
        'affiche' => trim((string) ($d['display_name'] ?? '')),
        'langue' => strtolower(trim((string) ($d['lang_code'] ?? ''))),
        'contrat' => array_key_exists((string) ($d['employment_type'] ?? ''), EQF_CONTRATS) ? (string) $d['employment_type'] : null,
        'role' => array_key_exists((string) ($d['franchise_role'] ?? ''), EQF_ROLES) ? (string) $d['franchise_role'] : 'employee',
        // Le téléphone masqué : ses deux derniers chiffres (l'identifiant de l'app employés ; il se corrige dans la fiche,
        // avec le compte du magasin). `telValide` : TF Buddy l'a-t-il reconnu (`phone_e164`) ; null s'il n'en dit rien.
        'telephone' => strlen($chiffres) >= 6 ? '+' . substr($chiffres, 0, 2) . ' ·· ·· ' . substr($chiffres, -2) : null,
        'telValide' => array_key_exists('phone_e164', $d) ? trim((string) $d['phone_e164']) !== '' : null,
        'pays' => is_string($d['phone_country'] ?? null) ? strtoupper(substr(trim($d['phone_country']), 0, 2)) : null,
        'pin' => !empty($d['pin_set']), 'appPrete' => !empty($d['login_ready']),
        'roles' => array_values(array_filter(array_map('eqfNomDe', (array) ($d['roles'] ?? [])))),
        'competences' => array_values(array_filter(array_map('eqfNomDe', (array) ($d['competencies'] ?? [])))),
        'positions' => array_values(array_filter(array_map(static fn ($p) => ($n = eqfNomDe($p)) !== '' ? ['nom' => $n, 'niveau' => $niveau($p)] : null, (array) ($d['positions'] ?? [])))),
    ]);
}

/** GET /dashboard/equipe/personne?shop=&id= */
function ep_equipe_personne(?int $shop = null, ?int $id = null): array
{
    $shop ??= eqpShop(); $id ??= eqfId();
    if ($shop <= 0 || $id <= 0) { return eqpErreur(400, 'magasin et personne attendus'); }
    [$r, $err] = eqfPersonneDuMagasin($shop, $id);
    if ($err !== null) { return $err; }
    $detail = eqpGet('/employees/' . $id . '?include=competencies,positions');
    if (is_array($detail) && isset($detail['data']) && is_array($detail['data']) && !array_is_list($detail['data'])) { $detail = $detail['data']; }
    if (!is_array($detail) || (int) ($detail['id'] ?? $id) !== $id) { $detail = null; }
    // Le statut (employé, ouvrier : le salaire garanti d'une maladie, 27/11/2026) vit au cockpit, pas au panel.
    $statut = function_exists('eqaStatuts') ? (eqaStatuts($shop)[$id] ?? null) : null;
    return ['personne' => eqfFiche($r, $detail) + ['statut' => $statut], 'detailLu' => $detail !== null,
        'choix' => ['contrats' => EQF_CONTRATS, 'roles' => EQF_ROLES, 'langues' => EQF_LANGUES, 'statuts' => defined('EQA_STATUTS') ? EQA_STATUTS : []]];
}

/**
 * Le corps du PATCH : seulement les champs changés, validés ; [corps, erreur | null]. `avant` : ce que l'écran a lu —
 * un champ qui a changé au panel depuis rend un conflit (409) plutôt que d'écraser.
 */
function eqfCorpsPatch(array $champs, array $actuel, array $avant): array
{
    $map = ['prenom' => 'name', 'nomFamille' => 'surname', 'affiche' => 'display_name', 'langue' => 'lang_code',
        'contrat' => 'employment_type', 'role' => 'franchise_role', 'taux' => 'money_per_hour'];
    $corps = []; $conflit = [];
    foreach ($champs as $k => $v) {
        if (!isset($map[$k])) { return [[], 'champ inconnu : ' . $k]; }
        if ($k === 'taux') {
            // 0 accepté, comme le panel (« Stawka » : un nombre ≥ 0) : un taux se remet à zéro (04/12/2026, audit E). Le
            // contrôle est commun avec Nouvelle personne (tfaTauxHoraire, 05/12/2026).
            $v = tfaTauxHoraire($v);
            if ($v === null) { return [[], 'taux horaire : un nombre de 0 à 100 €/h']; }
            if ($actuel['taux'] !== null && abs($actuel['taux'] - $v) < 0.005) { continue; }
        } elseif ($k === 'contrat') {
            if (!is_string($v) || !array_key_exists($v, EQF_CONTRATS)) { return [[], 'type de contrat inconnu']; }
            if ($actuel['contrat'] === $v) { continue; }
        } elseif ($k === 'role') {
            if (!is_string($v) || !array_key_exists($v, EQF_ROLES)) { return [[], 'rôle inconnu']; }
            if ($actuel['role'] === $v) { continue; }
        } elseif ($k === 'langue') {
            if (!is_string($v) || !preg_match('/^[a-z]{2}$/', $v)) { return [[], 'langue : un code de deux lettres']; }
            if ($actuel['langue'] === $v) { continue; }
        } else {
            if (!is_string($v)) { return [[], $k . ' : du texte attendu']; }
            $v = trim(preg_replace('/\s+/u', ' ', $v) ?? '');
            // Le nom et le nom affiché ne se vident pas non plus (05/12/2026, audit complet, part 2, B8) : la caisse, Kitchen
            // et le planning imprimé n'auraient plus de nom.
            $vide = ['prenom' => 'le prénom ne peut pas être vide', 'nomFamille' => 'le nom ne peut pas être vide', 'affiche' => 'le nom affiché ne peut pas être vide'];
            if ($v === '' && isset($vide[$k])) { return [[], $vide[$k]]; }
            if (mb_strlen($v) > 60) { return [[], $k . ' : 60 caractères au plus']; }
            if ($actuel[$k] === $v) { continue; }
        }
        if (array_key_exists($k, $avant) && $avant[$k] !== null && (string) $avant[$k] !== (string) $actuel[$k]
            && !($k === 'taux' && is_numeric($avant[$k]) && $actuel['taux'] !== null && abs((float) $avant[$k] - $actuel['taux']) < 0.005)) { $conflit[] = $k; }
        $corps[$map[$k]] = $v;
    }
    if ($conflit !== []) { return [[], 'conflit']; }
    return [$corps, null];
}

/** PATCH /dashboard/equipe/personne {shop, id, champs: {…}, avant: {…}} */
function wr_equipe_personne(): array
{
    $b = body();
    $shop = eqpShop($b); $id = eqfId($b);
    if ($shop <= 0 || $id <= 0) { return eqpErreur(400, 'magasin et personne attendus'); }
    $champs = is_array($b['champs'] ?? null) ? $b['champs'] : [];
    if ($champs === []) { return eqpErreur(422, 'rien à enregistrer'); }
    if (($x = eqpBonMagasin($shop, 'la fiche d’une personne')) !== null) { return $x; }
    [$r, $err] = eqfPersonneDuMagasin($shop, $id);
    if ($err !== null) { return $err; }
    $p = eqfFiche($r);
    if (!$p['actif']) { return eqpErreur(422, 'cette personne est désactivée', ['motif' => 'employe_inactif']); }
    [$corps, $e] = eqfCorpsPatch($champs, $p, is_array($b['avant'] ?? null) ? $b['avant'] : []);
    if ($e === 'conflit') { return eqpErreur(409, 'la fiche a changé au panel entre-temps : relisez-la avant de l’enregistrer', ['motif' => 'conflit']); }
    if ($e !== null) { return eqpErreur(422, $e, ['motif' => 'champ_invalide']); }
    if ($corps === []) { return ['ok' => true, 'inchange' => true] + ep_equipe_personne($shop, $id); }
    $w = eqpEcrire('PATCH', '/employees/' . $id, $corps);
    if (!eqpEcrit($w)) { return eqpEchec($w, 'la modification', [400, 403, 404, 409, 422]); }
    // Le journal nomme les champs changés, sans le taux horaire lui-même (un secret, audit fonctionnel du 04/12/2026, 7).
    $lib = ['name' => 'prénom', 'surname' => 'nom', 'display_name' => 'nom affiché', 'lang_code' => 'langue', 'employment_type' => 'contrat', 'franchise_role' => 'rôle', 'money_per_hour' => 'taux horaire modifié'];
    try { journalAdd('Magasin ' . $shop, 'Équipe', null, 'Fiche de ' . $p['nom'] . ' : ' . implode(', ', array_map(static fn ($k) => $lib[$k], array_keys($corps)))); }
    catch (Throwable $x) { /* le journal ne bloque pas */ }
    return ['ok' => true] + ep_equipe_personne($shop, $id);
}

/* ── Les évaluations ──────────────────────────────────────────────────────────────────────────────────────────── */

/** Une évaluation du panel, réduite : {id, service, date, de, a, note, mot, par}. */
function eqfEvaluation(array $x, array $noms): array
{
    $par = (int) ($x['evaluated_by'] ?? 0);
    return ['id' => (int) ($x['id'] ?? 0), 'service' => (int) ($x['id_schedule'] ?? 0),
        'date' => substr((string) ($x['evaluated_date'] ?? $x['work_date'] ?? $x['created_at'] ?? ''), 0, 10),
        'de' => substr((string) ($x['start_hour'] ?? ''), 0, 5), 'a' => substr((string) ($x['end_hour'] ?? ''), 0, 5),
        'note' => isset($x['rating']) && is_numeric($x['rating']) ? (int) $x['rating'] : null,
        'mot' => trim((string) ($x['note'] ?? '')), 'par' => $noms[$par] ?? null];
}

/**
 * Les services passés d'une personne, pas encore notés : [{service, date, de, a}], du plus récent au plus ancien.
 * $services : date → services du planning (eqpServices) ; $notes : les identifiants de service déjà notés.
 */
function eqfANoter(int $id, array $services, array $notes, string $maintenant): array
{
    $out = [];
    foreach ($services as $date => $L) {
        foreach ($L as $s) {
            if ($s['employe'] !== $id || $s['id'] <= 0 || isset($notes[$s['id']])) { continue; }
            if ($date . ' ' . $s['a'] > $maintenant) { continue; }   // pas fini
            $out[] = ['service' => $s['id'], 'date' => $date, 'de' => $s['de'], 'a' => $s['a']];
        }
    }
    usort($out, static fn ($x, $y) => strcmp($y['date'] . $y['de'], $x['date'] . $x['de']));
    return $out;
}

/** GET /dashboard/equipe/personne/evaluations?shop=&id= */
function ep_equipe_personne_evaluations(?int $shop = null, ?int $id = null): array
{
    $shop ??= eqpShop(); $id ??= eqfId();
    if ($shop <= 0 || $id <= 0) { return eqpErreur(400, 'magasin et personne attendus'); }
    [$r, $err] = eqfPersonneDuMagasin($shop, $id);
    if ($err !== null) { return $err; }
    $jours = [];
    for ($i = 0; $i < EQF_A_NOTER_JOURS; $i++) { $jours[] = date('Y-m-d', strtotime('-' . $i . ' days')); }
    $chemins = ['ev' => '/employees/' . $id . '/evaluations', 'emp' => '/shops/' . $shop . '/employees'];
    foreach ($jours as $j) { $chemins['sch' . $j] = '/shops/' . $shop . '/schedule?date=' . $j; }
    $res = eqpGetParallele($chemins, 6);
    $noms = [];
    foreach (analyseListe($res['emp'] ?? null) as $e) { if (is_array($e)) { $p = eqpPersonne($e); $noms[$p['id']] = $p['nom']; } }
    $ev = [];
    foreach (analyseListe($res['ev'] ?? null) as $x) { if (is_array($x) && (int) ($x['id_employee'] ?? $id) === $id) { $ev[] = eqfEvaluation($x, $noms); } }
    usort($ev, static fn ($x, $y) => strcmp($y['date'] . $y['de'], $x['date'] . $x['de']));
    $notes = [];
    foreach ($ev as $x) { if ($x['service'] > 0) { $notes[$x['service']] = true; } }
    $services = [];
    foreach ($jours as $j) { $services[$j] = is_array($res['sch' . $j] ?? null) ? eqpServices($res['sch' . $j], $shop, $j) : []; }
    $notees = array_values(array_filter(array_column($ev, 'note'), static fn ($n) => $n !== null));
    return ['evaluations' => $ev, 'lues' => is_array($res['ev'] ?? null),
        'aNoter' => eqfANoter($id, $services, $notes, date('Y-m-d H:i')), 'joursLus' => count(array_filter($jours, static fn ($j) => is_array($res['sch' . $j] ?? null))),
        'moyenne' => $notees !== [] ? round(array_sum($notees) / count($notees), 2) : null, 'echelle' => 5];
}

/** POST /dashboard/equipe/personne/evaluation {shop, id, service, date, note: 1..5, mot} */
function wr_equipe_personne_evaluation(): array
{
    $b = body();
    $shop = eqpShop($b); $id = eqfId($b);
    $sv = is_int($b['service'] ?? null) ? $b['service'] : 0; $date = is_string($b['date'] ?? null) ? $b['date'] : '';
    $note = $b['note'] ?? null; $mot = is_string($b['mot'] ?? null) ? trim($b['mot']) : '';
    if ($shop <= 0 || $id <= 0 || $sv <= 0) { return eqpErreur(400, 'magasin, personne et service attendus'); }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d') || $date < date('Y-m-d', strtotime('-' . EQF_NOTE_MAX_JOURS . ' days'))) { return eqpErreur(422, 'date : un service passé', ['motif' => 'date']); }
    if (!is_int($note) || $note < 1 || $note > 5) { return eqpErreur(422, 'la note : de 1 à 5', ['motif' => 'note']); }
    if (mb_strlen($mot) > 500) { return eqpErreur(422, 'le mot : 500 caractères au plus', ['motif' => 'mot']); }
    if (($x = eqpBonMagasin($shop, 'les notes d’une personne')) !== null) { return $x; }
    [$r, $err] = eqfPersonneDuMagasin($shop, $id);
    if ($err !== null) { return $err; }
    // Une nouvelle note : un service des 60 derniers jours ; une note qui existe (relue chez la personne) se modifie
    // à toute date (le panel le permet), 04/12/2026, audit E.
    if ($date < date('Y-m-d', strtotime('-60 days')) && eqfEvaluationDe($id, static fn ($x) => (int) ($x['id_schedule'] ?? 0) === $sv) === null) {
        return eqpErreur(422, 'date : une nouvelle note se donne sur un service des 60 derniers jours', ['motif' => 'date']);
    }
    $sch = eqpGet('/shops/' . $shop . '/schedule?date=' . $date);
    if (!is_array($sch)) { return eqpErreur(502, 'le panel n’a pas rendu le planning de ce jour : rien n’est enregistré'); }
    $s = null;
    foreach (eqpServices($sch, $shop, $date) as $x) { if ($x['id'] === $sv) { $s = $x; break; } }
    if ($s === null || $s['employe'] !== $id) { return eqpErreur(404, 'ce service n’est pas celui de cette personne ce jour-là', ['motif' => 'service_inconnu']); }
    if ($date . ' ' . $s['a'] > date('Y-m-d H:i')) { return eqpErreur(422, 'ce service n’est pas encore fini', ['motif' => 'pas_fini']); }
    // Le mot vide part à null (comme le panel) : une note modifiée sans mot efface l'ancien.
    $w = eqpEcrire('POST', '/schedule/' . $sv . '/evaluation', ['rating' => $note, 'note' => $mot !== '' ? $mot : null]);
    if (!eqpEcrit($w)) { return eqpEchec($w, 'la note', [400, 403, 404, 422]); }
    try { journalAdd('Magasin ' . $shop, 'Équipe', null, 'Note ' . $note . '/5 pour ' . eqpPersonne($r)['nom'] . ' (service du ' . $date . ', ' . $s['de'] . '–' . $s['a'] . ')'); }
    catch (Throwable $x) { /* le journal ne bloque pas */ }
    return ['ok' => true] + ep_equipe_personne_evaluations($shop, $id);
}

/** Une note de la personne, relue chez elle (`/employees/{id}/evaluations`) : la première qui répond à `$quelle`, ou null. */
function eqfEvaluationDe(int $id, callable $quelle): ?array
{
    foreach (analyseListe(eqpGet('/employees/' . $id . '/evaluations')) as $x) {
        if (is_array($x) && (int) ($x['id_employee'] ?? $id) === $id && $quelle($x)) { return $x; }
    }
    return null;
}

/**
 * DELETE /dashboard/equipe/personne/evaluation {shop, id, evaluation} — supprimer une note (04/12/2026, audit E : le panel
 * le permet, `DELETE /evaluations/{id}`). La note est relue chez la personne, elle-même relue au magasin ; l'écriture
 * part avec le compte TF Buddy du magasin seul, et le bon. Sans réponse : l'issue est incertaine, rien n'est rejoué.
 */
function wr_equipe_personne_evaluation_supprimer(): array
{
    $b = body();
    $shop = eqpShop($b); $id = eqfId($b);
    $ev = is_int($b['evaluation'] ?? null) ? $b['evaluation'] : 0;
    if ($shop <= 0 || $id <= 0 || $ev <= 0) { return eqpErreur(400, 'magasin, personne et note attendus'); }
    if (!function_exists('btqBonMagasin') || !function_exists('tfaMagasin')) { return eqpErreur(503, 'le compte du magasin n’est pas chargé'); }
    if (($x = btqBonMagasin($shop, 'la suppression d’une note')) !== null) { return $x; }
    [$r, $err] = eqfPersonneDuMagasin($shop, $id);
    if ($err !== null) { return $err; }
    $x = eqfEvaluationDe($id, static fn ($e) => (int) ($e['id'] ?? 0) === $ev);
    if ($x === null) { return eqpErreur(404, 'cette note n’est pas (ou plus) celle de cette personne', ['motif' => 'note_inconnue']); }
    $w = tfaMagasin('DELETE', '/evaluations/' . $ev);
    if ($w === null) { return tfaRefusMagasin('Pour supprimer une note, connectez le compte TF Buddy du magasin (téléphone, PIN, code SMS).'); }
    if ((int) $w['code'] === 0) { return eqpErreur(504, 'TF Buddy n’a pas répondu : l’issue est incertaine, relisez les notes avant de recommencer', ['incertain' => true]); }
    if (!tfaOk($w)) {
        if (in_array((int) $w['code'], [401, 403], true)) { return tfaRefusMagasin('TF Buddy refuse la suppression à ce compte : connectez le compte TF Buddy du magasin.') + ['magasinExpire' => (int) $w['code'] === 401]; }
        return eqpErreur(in_array((int) $w['code'], [404, 409, 422], true) ? (int) $w['code'] : 502, 'TF Buddy a refusé la suppression de la note');
    }
    $e = eqfEvaluation($x, []);
    try { journalAdd('Magasin ' . $shop, 'Équipe', null, 'Note supprimée pour ' . eqpPersonne($r)['nom'] . ' (service du ' . $e['date'] . ', ' . $e['de'] . '–' . $e['a'] . ')'); }
    catch (Throwable $t) { /* le journal ne bloque pas */ }
    return ['ok' => true] + ep_equipe_personne_evaluations($shop, $id);
}

/* ── Le poste et le niveau (04/12/2026, lot 4 de la reprise de l'audit E, confort 8 et 9) ─────────────────────────
 * Ce que montrent « Stanowiska pracownika » et `/employees/{id}/positions` du panel : les postes de carrière de l'app
 * employés (`GET /positions?app_type=EMPLOYEE&include=levels`), un niveau par poste ; ce que chaque niveau demande
 * (`GET /position-levels?include=competencies,requirements` : les compétences, rangées par section, et les exigences) ;
 * ce que la personne a déjà (`GET /employees/{id}?include=competencies,positions`). Attribuer un niveau :
 * `PUT /employees/{id}/positions {position_id, level_id}` ; retirer le poste : `DELETE /employees/{id}/positions/{p}`.
 * Écritures nouvelles : le compte TF Buddy du magasin seul, et le bon ; sans réponse, « incertain », rien de rejoué. */

/** Le poste, son niveau et ce que la personne a déjà : {postes: [{id, nom, niveau, niveaux: [{id, nom, ordre, competences, exigences}]}], acquises}. */
function eqfNiveaux(array $positions, array $niveaux, array $detail): array
{
    $acq = [];
    foreach ((array) ($detail['competencies'] ?? []) as $c) { if (is_array($c) && (int) ($c['id'] ?? 0) > 0) { $acq[(int) $c['id']] = true; } }
    $assigne = [];
    foreach ((array) ($detail['positions'] ?? []) as $p) { if (is_array($p) && (int) ($p['id'] ?? 0) > 0) { $assigne[(int) $p['id']] = (int) ($p['level_id'] ?? 0) ?: null; } }
    $parNiveau = [];
    foreach ($niveaux as $l) {
        if (!is_array($l) || (int) ($l['id'] ?? 0) <= 0) { continue; }
        $comp = [];
        foreach ((array) ($l['competencies'] ?? []) as $c) {
            if (!is_array($c) || (int) ($c['id'] ?? 0) <= 0) { continue; }
            $comp[] = ['id' => (int) $c['id'], 'nom' => eqfNomDe($c) ?: 'Compétence ' . (int) $c['id'],
                'section' => trim((string) ($c['section_name'] ?? $c['base_section_name'] ?? '')) ?: null, 'acquise' => isset($acq[(int) $c['id']])];
        }
        $ex = [];
        foreach ((array) ($l['requirements'] ?? []) as $q) {
            $n = is_array($q) ? trim((string) ($q['name'] ?? $q['base_name'] ?? '')) : '';
            if ($n !== '') { $ex[] = ['nom' => mb_substr($n, 0, 160), 'detail' => mb_substr(trim((string) ($q['description'] ?? $q['base_description'] ?? '')), 0, 300) ?: null]; }
        }
        $parNiveau[(int) $l['id']] = ['competences' => $comp, 'exigences' => $ex];
    }
    $postes = [];
    foreach ($positions as $p) {
        if (!is_array($p) || (int) ($p['id'] ?? 0) <= 0) { continue; }
        $nv = [];
        foreach ((array) ($p['levels'] ?? []) as $l) {
            if (!is_array($l) || (int) ($l['id'] ?? 0) <= 0) { continue; }
            $nv[] = ['id' => (int) $l['id'], 'nom' => eqfNomDe($l) ?: 'Niveau ' . (int) ($l['level_order'] ?? $l['stage_order'] ?? 0), 'ordre' => (int) ($l['level_order'] ?? $l['stage_order'] ?? 0)]
                + ($parNiveau[(int) $l['id']] ?? ['competences' => [], 'exigences' => []]);
        }
        usort($nv, static fn ($a, $b) => $a['ordre'] <=> $b['ordre'] ?: $a['id'] <=> $b['id']);
        $postes[] = ['id' => (int) $p['id'], 'nom' => eqfNomDe($p) ?: 'Poste ' . (int) $p['id'], 'niveau' => array_key_exists((int) $p['id'], $assigne) ? $assigne[(int) $p['id']] : false, 'niveaux' => $nv];
    }
    // Un poste attribué qui n'est plus dans la liste de l'app employés : montré tel que la fiche le dit.
    foreach ((array) ($detail['positions'] ?? []) as $p) {
        if (!is_array($p) || (int) ($p['id'] ?? 0) <= 0 || in_array((int) $p['id'], array_column($postes, 'id'), true)) { continue; }
        $postes[] = ['id' => (int) $p['id'], 'nom' => eqfNomDe($p) ?: 'Poste ' . (int) $p['id'], 'niveau' => (int) ($p['level_id'] ?? 0) ?: null, 'horsListe' => true,
            'niveaux' => (int) ($p['level_id'] ?? 0) ? [['id' => (int) $p['level_id'], 'nom' => trim((string) ($p['level_name'] ?? '')) ?: 'Niveau', 'ordre' => (int) ($p['level_order'] ?? 0)] + ($parNiveau[(int) $p['level_id']] ?? ['competences' => [], 'exigences' => []])] : []];
    }
    usort($postes, static fn ($a, $b) => (($b['niveau'] !== false) <=> ($a['niveau'] !== false)) ?: strcoll($a['nom'], $b['nom']));
    return ['postes' => $postes, 'acquises' => count($acq)];
}

/** Les trois lectures : [positions, niveaux, détail] ou [null, null, null, erreur]. */
function eqfNiveauxLus(int $id): array
{
    // Le compte du magasin d'abord (la fiche d'une personne ne s'ouvre chez TF Buddy qu'au magasin ou à l'administrateur),
    // puis le cockpit et l'admin de l'ERP pour ce qui manque.
    $ch = ['pos' => '/positions?app_type=EMPLOYEE&include=levels', 'niv' => '/position-levels?include=competencies,requirements',
        'emp' => '/employees/' . $id . '?include=competencies,positions'];
    $r = function_exists('tfaParallele') ? tfaParallele($ch, 25) : array_fill_keys(array_keys($ch), null);
    $manque = array_filter($ch, static fn ($k) => !is_array($r[$k] ?? null), ARRAY_FILTER_USE_KEY);
    if ($manque !== []) { foreach (eqpGetParallele($manque, 3) as $k => $v) { if (is_array($v)) { $r[$k] = $v; } } }
    if (!is_array($r['pos'] ?? null) || !is_array($r['emp'] ?? null)) {
        // Sans le compte du magasin, l'écran propose de le connecter (`sansMagasin`) (05/12/2026, audit complet, part 2, A4).
        $sans = !(function_exists('tfaAvecMagasin') && tfaAvecMagasin());
        return [null, null, null, eqpErreur(502, 'TF Buddy ne rend pas les postes et niveaux' . ($sans ? ' sans le compte du magasin' : ''), ['sansMagasin' => $sans])];
    }
    $d = $r['emp'];
    if (isset($d['data']) && is_array($d['data']) && !array_is_list($d['data'])) { $d = $d['data']; }
    return [array_values(array_filter(analyseListe($r['pos']), 'is_array')), array_values(array_filter(analyseListe($r['niv'] ?? null), 'is_array')), is_array($d) ? $d : [], null];
}

/** GET /dashboard/equipe/personne/niveaux?shop=&id= */
function ep_equipe_personne_niveaux(?int $shop = null, ?int $id = null): array
{
    $shop ??= eqpShop(); $id ??= eqfId();
    if ($shop <= 0 || $id <= 0) { return eqpErreur(400, 'magasin et personne attendus'); }
    [, $err] = eqfPersonneDuMagasin($shop, $id);
    if ($err !== null) { return $err; }
    [$pos, $niv, $d, $e] = eqfNiveauxLus($id);
    if ($e !== null) { return $e; }
    return ['ok' => true] + eqfNiveaux($pos, $niv, $d) + ['magasin' => function_exists('tfaAvecMagasin') && tfaAvecMagasin()];
}

/** POST /dashboard/equipe/personne/niveaux {shop, id, poste, niveau: id | null} — null retire le poste. */
function wr_equipe_personne_niveau(): array
{
    $b = body();
    $shop = eqpShop($b); $id = eqfId($b);
    $poste = is_int($b['poste'] ?? null) ? $b['poste'] : 0;
    $niveau = $b['niveau'] ?? null;
    if ($shop <= 0 || $id <= 0 || $poste <= 0 || ($niveau !== null && (!is_int($niveau) || $niveau <= 0))) { return eqpErreur(400, 'magasin, personne, poste et niveau attendus'); }
    if (!function_exists('btqBonMagasin') || !function_exists('tfaMagasin')) { return eqpErreur(503, 'le compte du magasin n’est pas chargé'); }
    if (($x = btqBonMagasin($shop, 'le poste et le niveau d’une personne')) !== null) { return $x; }
    [$r, $err] = eqfPersonneDuMagasin($shop, $id);
    if ($err !== null) { return $err; }
    if (!eqpPersonne($r)['actif']) { return eqpErreur(422, 'cette personne est désactivée', ['motif' => 'employe_inactif']); }
    [$pos, $niv, $d, $e] = eqfNiveauxLus($id);
    if ($e !== null) { return $e; }
    $N = eqfNiveaux($pos, $niv, $d);
    $P = null;
    foreach ($N['postes'] as $p) { if ($p['id'] === $poste) { $P = $p; } }
    if ($P === null || (!empty($P['horsListe']) && $niveau !== null)) { return eqpErreur(404, 'ce poste n’est pas un poste de l’app employés', ['motif' => 'poste_inconnu']); }
    if ($niveau !== null && !in_array($niveau, array_column($P['niveaux'], 'id'), true)) { return eqpErreur(422, 'ce niveau n’est pas un niveau de ce poste', ['motif' => 'niveau_inconnu']); }
    if ($niveau === null ? $P['niveau'] === false : $P['niveau'] === $niveau) { return ['ok' => true, 'inchange' => true] + $N + ['magasin' => true]; }
    $w = $niveau === null ? tfaMagasin('DELETE', '/employees/' . $id . '/positions/' . $poste) : tfaMagasin('PUT', '/employees/' . $id . '/positions', ['position_id' => $poste, 'level_id' => $niveau]);
    if ($w === null) { return tfaRefusMagasin('Pour changer le poste et le niveau, connectez le compte TF Buddy du magasin (téléphone, PIN, code SMS).'); }
    if ((int) $w['code'] === 0) { return eqpErreur(504, 'TF Buddy n’a pas répondu : l’issue est incertaine, relisez la fiche avant de recommencer', ['incertain' => true]); }
    if (!tfaOk($w)) {
        if (in_array((int) $w['code'], [401, 403], true)) { return tfaRefusMagasin('TF Buddy refuse ce changement à ce compte : connectez le compte TF Buddy du magasin.') + ['magasinExpire' => (int) $w['code'] === 401]; }
        return eqpErreur(in_array((int) $w['code'], [404, 409, 422], true) ? (int) $w['code'] : 502, 'TF Buddy a refusé le changement de poste');
    }
    $nomNiv = '';
    foreach ($P['niveaux'] as $l) { if ($l['id'] === $niveau) { $nomNiv = $l['nom']; } }
    try { journalAdd('Magasin ' . $shop, 'Équipe', null, eqpPersonne($r)['nom'] . ' : ' . $P['nom'] . ($niveau === null ? ' retiré' : ', ' . $nomNiv)); }
    catch (Throwable $t) { /* le journal ne bloque pas */ }
    return ['ok' => true] + ep_equipe_personne_niveaux($shop, $id);
}

/* ── Les ventes : les 12 dernières semaines complètes ─────────────────────────────────────────────────────────── */

/** Les lundis des n dernières semaines complètes avant la semaine de $auj, du plus ancien au plus récent. */
function eqfSemaines(string $auj, int $n = EQF_SEMAINES): array
{
    $lundi = date('Y-m-d', strtotime($auj . ' -' . (((int) date('N', strtotime($auj))) - 1) . ' days'));
    $out = [];
    for ($i = $n; $i >= 1; $i--) { $out[] = date('Y-m-d', strtotime($lundi . ' -' . (7 * $i) . ' days')); }
    return $out;
}

/**
 * Le calcul, pur. $ventes : date → [employé → {t, ca}] (null : jour pas lu) ; $lignes : date → [employé → {l, t}]
 * (null : jour pas moissonné). Rend ses semaines, ses totaux, l'équipe, son rang au panier moyen et la couverture.
 */
function eqfVentesAgreger(int $id, array $semaines, array $ventes, array $lignes): array
{
    $S = []; $moi = ['ca' => 0.0, 't' => 0, 'l' => 0, 'tl' => 0]; $eq = ['ca' => 0.0, 't' => 0, 'l' => 0, 'tl' => 0];
    $parEmp = []; $jv = 0; $jl = 0; $nj = 0;
    foreach ($semaines as $du) {
        $w = ['du' => $du, 'ca' => 0.0, 't' => 0, 'l' => 0, 'tl' => 0, 'jours' => 0, 'joursLignes' => 0];
        for ($k = 0; $k < 7; $k++) {
            $j = date('Y-m-d', strtotime($du . ' +' . $k . ' days')); $nj++;
            $v = $ventes[$j] ?? null; $l = $lignes[$j] ?? null;
            if (is_array($v)) {
                $jv++; $w['jours']++;
                foreach ($v as $e => $x) {
                    $ca = (float) ($x['ca'] ?? 0); $t = (int) ($x['t'] ?? 0);
                    $eq['ca'] += $ca; $eq['t'] += $t;
                    $parEmp[$e] = ['ca' => ($parEmp[$e]['ca'] ?? 0) + $ca, 't' => ($parEmp[$e]['t'] ?? 0) + $t];
                    if ((int) $e === $id) { $w['ca'] += $ca; $w['t'] += $t; }
                }
            }
            if (is_array($l)) {
                $jl++; $w['joursLignes']++;
                foreach ($l as $e => $x) {
                    $eq['l'] += (int) ($x['l'] ?? 0); $eq['tl'] += (int) ($x['t'] ?? 0);
                    if ((int) $e === $id) { $w['l'] += (int) ($x['l'] ?? 0); $w['tl'] += (int) ($x['t'] ?? 0); }
                }
            }
        }
        $moi['ca'] += $w['ca']; $moi['t'] += $w['t']; $moi['l'] += $w['l']; $moi['tl'] += $w['tl'];
        $S[] = ['du' => $du, 'ca' => round($w['ca'], 2), 'tickets' => $w['t'],
            'panier' => $w['t'] > 0 ? round($w['ca'] / $w['t'], 2) : null,
            'pieces' => $w['tl'] > 0 ? round($w['l'] / $w['tl'], 2) : null,
            'jours' => $w['jours'], 'joursLignes' => $w['joursLignes']];
    }
    // Le rang au panier moyen : parmi celles et ceux qui ont au moins EQF_RANG_TICKETS_MIN tickets sur la période.
    $paniers = [];
    foreach ($parEmp as $e => $x) { if ($x['t'] >= EQF_RANG_TICKETS_MIN) { $paniers[(int) $e] = $x['ca'] / $x['t']; } }
    arsort($paniers);
    $rang = array_search($id, array_keys($paniers), true);
    return ['semaines' => $S,
        'total' => ['ca' => round($moi['ca'], 2), 'tickets' => $moi['t'], 'panier' => $moi['t'] > 0 ? round($moi['ca'] / $moi['t'], 2) : null,
            'pieces' => $moi['tl'] > 0 ? round($moi['l'] / $moi['tl'], 2) : null, 'part' => $eq['ca'] > 0 ? round(100 * $moi['ca'] / $eq['ca'], 1) : null],
        'equipe' => ['panier' => $eq['t'] > 0 ? round($eq['ca'] / $eq['t'], 2) : null, 'pieces' => $eq['tl'] > 0 ? round($eq['l'] / $eq['tl'], 2) : null],
        'rang' => $rang === false ? null : ['position' => $rang + 1, 'sur' => count($paniers)],
        'couverture' => ['jours' => $nj, 'ventes' => $jv, 'lignes' => $jl]];
}

/** GET /dashboard/equipe/personne/ventes?shop=&id= */
function ep_equipe_personne_ventes(): array
{
    $shop = eqpShop(); $id = eqfId();
    if ($shop <= 0 || $id <= 0) { return eqpErreur(400, 'magasin et personne attendus'); }
    [$r, $err] = eqfPersonneDuMagasin($shop, $id);
    if ($err !== null) { return $err; }
    $semaines = eqfSemaines(date('Y-m-d'));
    $ventes = []; $lignes = []; $lus = 0;
    foreach ($semaines as $du) {
        for ($k = 0; $k < 7; $k++) {
            $j = date('Y-m-d', strtotime($du . ' +' . $k . ' days'));
            $c = function_exists('setting') ? setting('pvE' . $shop . ':' . $j) : null;
            if (is_array($c) && is_array($c['e'] ?? null)) { $ventes[$j] = $c['e']; }
            elseif ($lus < EQF_VENTES_LECTURES && function_exists('pvVentesJour')) { $lus++; $ventes[$j] = pvVentesJour($shop, $j); }
            else { $ventes[$j] = null; }
            $cl = function_exists('setting') ? setting('pvL' . $shop . ':' . $j) : null;
            $lignes[$j] = is_array($cl) && is_array($cl['e'] ?? null) ? $cl['e'] : null;
        }
    }
    return ['personne' => eqpPersonne($r)['nom']] + eqfVentesAgreger($id, $semaines, $ventes, $lignes)
        + ['cibles' => ['panier' => function_exists('panierCible') ? panierCible() : 13.0, 'pieces' => function_exists('articlesCible') ? articlesCible() : 3.6]];
}
