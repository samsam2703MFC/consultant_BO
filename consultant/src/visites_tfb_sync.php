<?php
declare(strict_types=1);

/**
 * Les visites écrites dans TF Buddy (18/12/2026, lot A de docs/visites-100-tfbuddy.md, Sam : « je ne veux que du 100 %
 * TF Buddy »). Préfixe `vsy`.
 *
 * - Une visite en visio est une réunion de TF Buddy (`POST|PATCH /admin/meetings`, `PATCH /admin/meetings/{id}/cancel`),
 *   individuelle, sous le magasin, avec son lien, sa durée et son ordre du jour ; elle se voit au panel du magasin
 *   (`/panel/shops/{s}/meetings`). Déplacée : la réunion suit ; annulée ou repassée sur place : la réunion est annulée.
 * - Les sujets cochés de la visio (con_visio_sujet) sont rattachés à cette réunion (`PATCH /cases/{id}/meeting`) ; un sujet
 *   décoché en est détaché (`id_meeting` null).
 * - Une visite terminée : chaque point OK ou en écart d'un contrôle TF Buddy devient une revue de tâche
 *   (`POST /consultant/shops/{s}/task-reviews`, une écriture qui remplace la précédente) dans la checklist « Visite · … »
 *   du type ; un point corrigé ensuite repart. Les points sans réponse, « sans objet » ou hors TF Buddy restent au cockpit.
 *   Les revues partent au cron des visites (GET /visites/cron, vsyCron), pas pendant le geste : une visite en a des dizaines.
 *   Terminer la visite, ou y écrire des points une fois terminée, la marque (`con_visite.tfb_revues_dues`).
 *
 * Rien de tout cela ne bloque un geste du cockpit : chaque écriture est tentée une fois par changement, son issue est gardée
 * dans `con_visite.tfb_sync` (JSON : reunion, sujets, revues), une erreur se relit et repart au changement suivant. La porte
 * des écritures (vtEcrituresOuvertes) vaut ici aussi ; le réglage `visitesTfbSynchro` à false coupe tout.
 * Comptes : la réunion et les sujets par le compte administrateur du cockpit (hdkAdmin, le jeton imposé est rendu après),
 * les revues par le compte de PanelApi (le consultant du cockpit), comme les autres routes /consultant.
 */

/** Les statuts d'une visite qui gardent sa réunion ouverte dans TF Buddy. */
const VSY_REUNION_OUVERTE = ['planifiee', 'confirmee', 'en_cours'];
/** La longueur maximale de l'ordre du jour d'une réunion (contrat MeetingWriteInput.agenda). */
const VSY_AGENDA_MAX = 255;
/** Les visites dont le cron envoie les revues à chaque passage. */
const VSY_CRON_VISITES = 3;
/** Les passages du cron qui retentent les revues refusées d'une visite ; ensuite elles restent en erreur, lisibles. */
const VSY_CRON_ESSAIS = 3;

/** Les colonnes de con_visite que la synchro tient (ajoutées si elles manquent). */
function vsyColonnes(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    foreach (['tfb_reunion_id INT NULL', 'tfb_sync TEXT NULL', 'tfb_revues_dues TINYINT NOT NULL DEFAULT 0'] as $c) {
        if (function_exists('suColonne')) { suColonne('con_visite', $c); continue; }
        try { Db::exec('ALTER TABLE con_visite ADD COLUMN ' . $c); } catch (Throwable $e) { /* déjà là */ }
    }
}

/** La synchro est-elle permise ? null : oui ; sinon la raison (gardée dans l'état, jamais une erreur pour l'écran). */
function vsyBloquee(): ?string
{
    if (function_exists('setting') && setting('visitesTfbSynchro', true) === false) { return 'synchro coupée (réglage visitesTfbSynchro)'; }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return 'TF Buddy n’est pas configuré'; }
    if (!function_exists('vtEcrituresOuvertes') || vtEcrituresOuvertes() === null) { return 'écritures TF Buddy fermées (porte)'; }
    return null;
}

/** L'état de synchro d'une visite (JSON de tfb_sync) : ['reunion' => …, 'sujets' => [case => …], 'revues' => [ref => …]]. */
function vsyEtat(array $v): array
{
    $e = json_decode((string) ($v['tfb_sync'] ?? ''), true);
    $e = is_array($e) ? $e : [];
    return ['reunion' => is_array($e['reunion'] ?? null) ? $e['reunion'] : null,
        'sujets' => is_array($e['sujets'] ?? null) ? $e['sujets'] : [], 'revues' => is_array($e['revues'] ?? null) ? $e['revues'] : [],
        'essais' => (int) ($e['essais'] ?? 0)];
}

function vsyGarder(int $vid, array $etat, ?int $reunion): void
{
    Db::exec('UPDATE con_visite SET tfb_sync = ?, tfb_reunion_id = ? WHERE id = ?', [json_encode($etat, JSON_UNESCAPED_UNICODE), $reunion, $vid]);
}

/** Une requête au panel ; avec $admin, par le compte administrateur du cockpit, le jeton d'avant rendu ensuite. */
function vsyRequete(string $methode, string $chemin, ?array $corps, bool $admin = false): array
{
    $avant = PanelApi::$jetonImpose ?? null;
    try {
        if ($admin && !(function_exists('hdkAdmin') && hdkAdmin())) {
            return ['ok' => false, 'code' => 0, 'data' => null, 'erreur' => 'compte administrateur du cockpit absent (Paramètres › ERP)'];
        }
        $r = PanelApi::requete($methode, $chemin, $corps);
    } catch (Throwable $e) {
        return ['ok' => false, 'code' => 0, 'data' => null, 'erreur' => $e->getMessage()];
    } finally {
        if ($admin) { PanelApi::$jetonImpose = $avant; }
    }
    $code = (int) ($r['code'] ?? 0);
    $ok = $code >= 200 && $code < 300;
    return ['ok' => $ok, 'code' => $code, 'data' => $r['data'] ?? null,
        'erreur' => $ok ? null : $methode . ' ' . $chemin . ' → ' . ($r['erreur'] ?? 'HTTP ' . $code)];
}

/** L'identifiant d'une création (201 {inserted_id}), comme vtIdRendu. */
function vsyIdRendu(mixed $d): int
{
    if (function_exists('vtIdRendu')) { return vtIdRendu($d); }
    foreach ([$d['inserted_id'] ?? null, $d['data']['inserted_id'] ?? null, $d['id'] ?? null, $d['data']['id'] ?? null] as $c) {
        if (is_numeric($c) && (int) $c > 0) { return (int) $c; }
    }
    return 0;
}

/** Les sujets cochés d'une visio : [case_id => titre], dans l'ordre où ils ont été ajoutés. */
function vsySujetsCoches(int $vid): array
{
    try { $rows = Db::rows('SELECT case_id, titre FROM con_visio_sujet WHERE visite_id = ? AND coche = 1 ORDER BY id', [$vid]); }
    catch (Throwable $e) { return []; }
    $out = [];
    foreach ($rows as $r) { if ((int) $r['case_id'] > 0) { $out[(int) $r['case_id']] = (string) $r['titre']; } }
    return $out;
}

/**
 * Le corps de la réunion d'une visite (fonction pure) : titre « Visite · <type> — <magasin> », date, heure, durée, lien,
 * ordre du jour (le type, puis les sujets cochés, coupé à 255 caractères).
 */
function vsyReunionCorps(array $v, string $typeNom, string $court, array $sujets): array
{
    $agenda = $typeNom . ($sujets ? ' · sujets : ' . implode(' ; ', array_map(static fn ($t) => trim((string) $t), $sujets)) : '');
    if (mb_strlen($agenda) > VSY_AGENDA_MAX) { $agenda = mb_substr($agenda, 0, VSY_AGENDA_MAX - 1) . '…'; }
    $lien = trim((string) ($v['visio_lien'] ?? ''));
    return [
        'title' => mb_substr('Visite · ' . $typeNom . ' — ' . $court, 0, 255),
        'meeting_date' => (string) $v['prevu_le'],
        'meeting_time' => preg_match('/^\d{2}:\d{2}$/', (string) ($v['debut_h'] ?? '')) ? (string) $v['debut_h'] : '09:00',
        'type' => 'individual',
        'id_shop' => (int) $v['shop_id'],
        'agenda' => $agenda,
        'external_link' => filter_var($lien, FILTER_VALIDATE_URL) !== false ? $lien : null,
        'duration_minutes' => (int) ($v['duree_min'] ?? 0) > 0 ? (int) $v['duree_min'] : null,
    ];
}

/**
 * La réunion TF Buddy d'une visite, mise à l'état de la visite : créée, modifiée (seulement si son corps a changé) ou
 * annulée. Rend ['etat' => …] ; ne lève jamais.
 */
function vsyReunion(array $v, array &$etat): ?array
{
    $id = (int) ($v['tfb_reunion_id'] ?? 0);
    $visio = ($v['mode'] ?? 'sur_place') === 'visio';
    $ouverte = $visio && in_array($v['statut'] ?? '', VSY_REUNION_OUVERTE, true);
    $le = date('Y-m-d H:i:s');
    if (!$ouverte) {
        // Terminée : la réunion a eu lieu, elle reste. Annulée ou repassée sur place : elle s'annule.
        if ($id <= 0 || ($v['statut'] ?? '') === 'terminee') { return null; }
        $r = vsyRequete('PATCH', '/admin/meetings/' . $id . '/cancel', null, true);
        $etat['reunion'] = $r['ok'] ? ['id' => null, 'annulee' => $id, 'le' => $le] : ['id' => $id, 'le' => $le, 'erreur' => $r['erreur']];
        return $etat['reunion'];
    }
    $type = function_exists('vcType') ? vcType((string) (($v['type_code'] ?? '') ?: 'reguliere')) : null;
    $mags = function_exists('viMagasins') ? viMagasins() : [];
    $corps = vsyReunionCorps($v, (string) ($type['nom'] ?? 'Visite'), (string) ($mags[(string) $v['shop_id']]['court'] ?? $v['shop_id']), vsySujetsCoches((int) $v['id']));
    $empreinte = substr(hash('sha256', json_encode($corps, JSON_UNESCAPED_UNICODE)), 0, 16);
    if ($id > 0 && ($etat['reunion']['empreinte'] ?? null) === $empreinte && empty($etat['reunion']['erreur'])) { return $etat['reunion']; }
    if ($id > 0) {
        $r = vsyRequete('PATCH', '/admin/meetings/' . $id, $corps, true);
        if (!$r['ok'] && $r['code'] === 404) { $id = 0; }   // effacée dans TF Buddy : elle se recrée
        else {
            $etat['reunion'] = ['id' => $id, 'le' => $le] + ($r['ok'] ? ['empreinte' => $empreinte] : ['erreur' => $r['erreur']]);
            return $etat['reunion'];
        }
    }
    $r = vsyRequete('POST', '/admin/meetings', $corps, true);
    $nouveau = $r['ok'] ? vsyIdRendu($r['data']) : 0;
    $etat['reunion'] = $nouveau > 0 ? ['id' => $nouveau, 'le' => $le, 'empreinte' => $empreinte]
        : ['id' => null, 'le' => $le, 'erreur' => $r['erreur'] ?? 'POST /admin/meetings → aucun identifiant rendu'];
    return $etat['reunion'];
}

/** Les sujets cochés rattachés à la réunion, les décochés détachés. */
function vsySujetsLier(array $v, array &$etat): void
{
    $reunion = (int) ($etat['reunion']['id'] ?? 0);
    $voulus = $reunion > 0 && ($v['mode'] ?? '') === 'visio' ? vsySujetsCoches((int) $v['id']) : [];
    $le = date('Y-m-d H:i:s');
    foreach ($voulus as $case => $titre) {
        $s = $etat['sujets'][$case] ?? null;
        if (is_array($s) && (int) ($s['reunion'] ?? 0) === $reunion && empty($s['erreur'])) { continue; }
        $r = vsyRequete('PATCH', '/cases/' . $case . '/meeting', ['id_meeting' => $reunion], true);
        $etat['sujets'][$case] = ['reunion' => $reunion, 'le' => $le] + ($r['ok'] ? [] : ['erreur' => $r['erreur']]);
    }
    foreach ($etat['sujets'] as $case => $s) {
        if (isset($voulus[(int) $case]) || !is_array($s) || (int) ($s['reunion'] ?? 0) <= 0 || !empty($s['erreur'])) { continue; }
        $r = vsyRequete('PATCH', '/cases/' . (int) $case . '/meeting', ['id_meeting' => null], true);
        if ($r['ok']) { unset($etat['sujets'][$case]); } else { $etat['sujets'][$case]['erreur'] = $r['erreur']; }
    }
}

/**
 * Les revues de tâche d'une visite terminée (fonction pure) : un corps par point OK ou en écart dont le contrôle est une
 * tâche TF Buddy. $points : lignes de con_visite_point ; $checklist : viChecklistVisite ; rend [ref => corps].
 */
function vsyRevuesCorps(array $v, int $checklistId, array $checklist, array $points): array
{
    $tfb = [];
    foreach ($checklist as $m) { foreach ((array) ($m['points'] ?? []) as $p) { if ((int) ($p['tfb'] ?? 0) > 0) { $tfb[(string) $p['ref']] = (int) $p['tfb']; } } }
    $out = [];
    foreach ($points as $p) {
        $ref = (string) $p['point_ref'];
        if (!isset($tfb[$ref]) || !in_array($p['etat'] ?? '', ['ok', 'ko'], true)) { continue; }
        $note = $p['note'] ?? null;
        $commentaire = trim((string) ($p['commentaire'] ?? ''));
        $out[$ref] = ['checklist_id' => $checklistId, 'task_id' => $tfb[$ref], 'review_date' => (string) $v['prevu_le'],
            'is_accepted' => $p['etat'] === 'ok' ? 1 : 0,
            'rating' => $note !== null && (int) $note >= 1 && (int) $note <= 5 ? (int) $note : null,
            'comment' => $commentaire !== '' ? mb_substr($commentaire, 0, 1000) : null];
    }
    return $out;
}

/** Les revues envoyées : celles qui n'ont pas encore leur contenu dans TF Buddy. */
function vsyRevues(array $v, array &$etat): void
{
    if (($v['statut'] ?? '') !== 'terminee') { return; }
    $type = function_exists('vcType') ? vcType((string) (($v['type_code'] ?? '') ?: 'reguliere')) : null;
    $cl = (int) ($type['tfbChecklistId'] ?? 0);
    if ($cl <= 0 || !function_exists('viChecklistVisite')) { return; }
    $points = Db::rows('SELECT point_ref, etat, note, commentaire FROM con_visite_point WHERE visite_id = ?', [(int) $v['id']]);
    $le = date('Y-m-d H:i:s');
    foreach (vsyRevuesCorps($v, $cl, viChecklistVisite($v), $points) as $ref => $corps) {
        $empreinte = substr(hash('sha256', json_encode($corps)), 0, 16);
        $deja = $etat['revues'][$ref] ?? null;
        if (is_array($deja) && ($deja['empreinte'] ?? null) === $empreinte && empty($deja['erreur'])) { continue; }
        $r = vsyRequete('POST', '/consultant/shops/' . (int) $v['shop_id'] . '/task-reviews', $corps);
        $garde = $r['ok'] && is_array($r['data']) && array_key_exists('saved', $r['data']) && $r['data']['saved'] === false
            ? 'TF Buddy n’a pas gardé la revue (saved false)' : $r['erreur'];
        $etat['revues'][$ref] = ['tache' => $corps['task_id'], 'le' => $le] + ($garde === null ? ['empreinte' => $empreinte] : ['erreur' => $garde]);
    }
}

/**
 * Met la visite à jour dans TF Buddy : sa réunion et ses sujets ; terminée, elle est marquée pour le cron des revues.
 * Appelée après chaque changement d'une visite (vcApresPlanification, vcApresChangement, la visio, les points). $visite :
 * la visite telle qu'elle est après le geste, quand elle n'est pas encore écrite ainsi (une visite effacée part
 * « annulée ») ; sinon relue. $revues : envoyer aussi les revues (le cron). Ne lève jamais ; rend l'état gardé, ou la
 * raison pour laquelle rien n'est parti.
 */
function vsySynchroniser(int $visiteId, ?array $visite = null, bool $revues = false): array
{
    try {
        $bloque = vsyBloquee();
        if ($bloque !== null) { return ['ok' => false, 'raison' => $bloque]; }
        vsyColonnes();
        $v = Db::row('SELECT * FROM con_visite WHERE id = ?', [$visiteId]);
        if ($v === null) { return ['ok' => false, 'raison' => 'visite inconnue']; }
        if ($visite !== null) { $v = array_merge($v, array_intersect_key($visite, array_flip(['statut', 'mode', 'prevu_le', 'debut_h', 'duree_min', 'visio_lien', 'type_code']))); }
        $etat = vsyEtat($v);
        vsyReunion($v, $etat);
        vsySujetsLier($v, $etat);
        $dues = ($v['statut'] ?? '') === 'terminee';
        if ($revues) {
            vsyRevues($v, $etat);
            $refusees = count(array_filter($etat['revues'], static fn ($r) => is_array($r) && !empty($r['erreur'])));
            $etat['essais'] = $refusees > 0 ? $etat['essais'] + 1 : 0;
            $dues = $refusees > 0 && $etat['essais'] < VSY_CRON_ESSAIS;
        } elseif ($dues) { $etat['essais'] = 0; }
        $reunion = (int) ($etat['reunion']['id'] ?? 0);
        vsyGarder((int) $v['id'], $etat, $reunion > 0 ? $reunion : null);
        Db::exec('UPDATE con_visite SET tfb_revues_dues = ? WHERE id = ?', [$dues ? 1 : 0, (int) $v['id']]);
        return ['ok' => true] + $etat;
    } catch (Throwable $e) {
        error_log('visites TF Buddy : synchro de la visite ' . $visiteId . ' : ' . $e->getMessage());
        return ['ok' => false, 'raison' => $e->getMessage()];
    }
}

/** Le cron des visites : les revues des visites terminées marquées, VSY_CRON_VISITES par passage. */
function vsyCron(): array
{
    $bloque = vsyBloquee();
    if ($bloque !== null) { return ['ok' => false, 'raison' => $bloque]; }
    try {
        vsyColonnes();
        $ids = array_map(static fn (array $r): int => (int) $r['id'],
            Db::rows('SELECT id FROM con_visite WHERE tfb_revues_dues = 1 AND statut = \'terminee\' ORDER BY id LIMIT ' . VSY_CRON_VISITES));
    } catch (Throwable $e) { return ['ok' => false, 'raison' => $e->getMessage()]; }
    $out = [];
    foreach ($ids as $id) {
        $r = vsySynchroniser($id, null, true);
        $out[$id] = ['envoyees' => count(array_filter($r['revues'] ?? [], static fn ($x) => is_array($x) && empty($x['erreur']))),
            'refusees' => count(array_filter($r['revues'] ?? [], static fn ($x) => is_array($x) && !empty($x['erreur'])))] + (isset($r['raison']) ? ['raison' => $r['raison']] : []);
    }
    return ['ok' => true, 'visites' => $out];
}
