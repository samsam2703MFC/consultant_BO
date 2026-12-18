<?php
declare(strict_types=1);

/**
 * Le fil du Plan d'action, dans le dashboard du magasin (18/12/2026, Sam : « dans le plan d'action on doit pouvoir avoir un
 * fil (comme celui de franchisé suivi) avec les visios et contrôles, les tâches à faire ou faites, histoire que le franchisé
 * puisse voir les rapports, ce qu'il a à faire, ce qui est en train d'être fait », puis « Coder avec les recos » ; maquette
 * consultant/docs/maquettes/plan-action-fil).
 *
 * Ce que le franchisé lit déjà dans sa page « Mon suivi » (suivi.php), par la session de son magasin au lieu du jeton : ses
 * actions (jamais celles proposées ou gardées en interne), les rapports envoyés de ses visites et visios, sa prochaine visite
 * annoncée, ses passages client mystère montrés — chacun selon les règles du réseau (« Ce que voit le franchisé », `voit`).
 * Le fil interne du siège (fil_franchise.php : notes, étiquettes) n'y entre jamais. Les tâches du bureau (helpdesk.php) sont
 * lues par l'écran dans Assistance › Mes demandes, qui les filtre déjà (`hdkFiltrerMagasin`).
 *
 * Routes (préfixe /dashboard, ouvert à la session du magasin et à son seul magasin, shared/src/acces.php) :
 *   GET  /dashboard/plan-action/fil?shop=&mois=   le fil des `mois` derniers mois (12 par défaut, 36 au plus)
 *   POST /dashboard/plan-action/correction        { shop, plan, data, commentaire, client_id } : la photo d'une correction
 *   POST /dashboard/plan-action/photo-visio       { shop, visite, ref, data, client_id } : une photo avant la visio
 *   POST /dashboard/plan-action/lu                { shop, visite } : le rapport est ouvert
 * Les trois écritures sont celles de « Mon suivi » (suCorrectionDuMagasin, suPhotoVisioDuMagasin, suRapportLuParMagasin).
 * La visite active (18/12/2026, Sam : « si il y a une visite active mettre une vignette dans leur backoffice » ; maquette
 * panel/docs/maquettes/visite-active) : la vignette de la rangée du haut du dashboard.
 *   GET  /dashboard/plan-action/visite-active?shop=  la visite du jour du magasin, ou `visite: null` (pafVisiteActive)
 *   POST /dashboard/plan-action/sujets               { shop, visite } : le lien de la page des sujets du franchisé
 *        (/reunion/?j=) — un POST, jamais dans une lecture (R31) ; seulement le participant « franchisé » de cette visio.
 * Tests : php consultant/bin/tests_plan_fil.php.
 */

const PAF_MOIS = 12;
const PAF_MOIS_MAX = 36;

function pafRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/plan-action/')) { return null; }
    $magasin = static function ($v): ?string {
        $s = trim(is_scalar($v) ? (string) $v : '');
        return $s !== '' && isset(viMagasins()[$s]) ? $s : null;
    };
    if ($method === 'GET' && $path === '/dashboard/plan-action/fil') {
        $shop = $magasin($_GET['shop'] ?? '');
        if ($shop === null) { http_response_code(404); return ['error' => 'magasin inconnu']; }
        return pafFil($shop, (int) ($_GET['mois'] ?? PAF_MOIS));
    }
    if ($method === 'GET' && $path === '/dashboard/plan-action/visite-active') {
        $shop = $magasin($_GET['shop'] ?? '');
        if ($shop === null) { http_response_code(404); return ['error' => 'magasin inconnu']; }
        ensureSuivi();
        return ['visite' => pafVisiteActive($shop), 'lu' => date('Y-m-d H:i')];
    }
    if ($method === 'POST' && $path === '/dashboard/plan-action/sujets') {
        $b = body();
        $shop = $magasin($b['shop'] ?? '');
        if ($shop === null) { http_response_code(404); return ['error' => 'magasin inconnu']; }
        ensureSuivi();
        return pafLienSujets($shop, (int) ($b['visite'] ?? 0));
    }
    if ($method === 'POST' && in_array($path, ['/dashboard/plan-action/correction', '/dashboard/plan-action/photo-visio', '/dashboard/plan-action/lu'], true)) {
        ensureSuivi();
        $b = body();
        $shop = $magasin($b['shop'] ?? '');
        if ($shop === null) { http_response_code(404); return ['error' => 'magasin inconnu']; }
        return match ($path) {
            '/dashboard/plan-action/correction' => suCorrectionDuMagasin($shop, $b, 'son dashboard'),
            '/dashboard/plan-action/photo-visio' => suPhotoVisioDuMagasin($shop, $b),
            default => suRapportLuParMagasin($shop, (int) ($b['visite'] ?? 0)),
        };
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}

/**
 * L'état d'une action vu du franchisé : `afaire` (ouverte, à reprendre, escaladée : sa photo est attendue), `encours` (sa
 * photo attend la validation du consultant), `fait` (validée ou fermée).
 */
function pafEtat(string $statut): string
{
    return match ($statut) {
        'attente' => 'encours',
        'valide', 'ferme' => 'fait',
        default => 'afaire',
    };
}

/** Le fil d'un magasin : voir l'en-tête du module. */
function pafFil(string $shop, int $mois): array
{
    ensureSuivi();
    $mois = max(1, min(PAF_MOIS_MAX, $mois ?: PAF_MOIS));
    $voit = suRegles()['voit'];
    $l = suLangue($shop);
    $depuis = date('Y-m-d', strtotime('-' . $mois . ' months'));
    $out = ['magasin' => ['id' => $shop, 'court' => suCourt($shop)], 'lu' => date('Y-m-d H:i'), 'aujourdhui' => date('Y-m-d'),
        'mois' => $mois, 'depuis' => $depuis, 'moisMax' => PAF_MOIS_MAX,
        'voit' => ['actions' => (bool) $voit['points'], 'rapports' => (bool) $voit['rapports'], 'prochaine' => (bool) $voit['prochaine'], 'msp' => (bool) $voit['msp']],
        'prochaine' => null, 'actions' => [], 'visites' => [], 'msp' => [], 'plusAncien' => false];

    if ($voit['prochaine']) { $out['prochaine'] = suProchaineFranchise($shop, $l); }

    if ($voit['points']) {
        $rows = Db::rows('SELECT a.*, v.prevu_le AS v_le, v.consultant_nom AS v_cons, v.mode AS v_mode FROM con_visite_action a LEFT JOIN con_visite v ON v.id = a.visite_id
            WHERE a.shop_id = ? AND a.statut NOT IN (\'propose\', \'interne\') AND (a.statut NOT IN (\'valide\', \'ferme\') OR a.maj_le >= ?)
            ORDER BY a.maj_le DESC, a.id DESC LIMIT 300', [$shop, $depuis . ' 00:00:00']);
        foreach ($rows as $p) { $out['actions'][] = pafAction($p); }
    }

    if ($voit['rapports']) {
        $vs = Db::rows('SELECT * FROM con_visite WHERE shop_id = ? AND statut = \'terminee\' AND (rapport_statut = \'envoye\' OR rapport_statut IS NULL) AND prevu_le >= ?
            ORDER BY prevu_le DESC, id DESC LIMIT 60', [$shop, $depuis]);
        foreach ($vs as $v) {
            $r = suRapportFranchiseVue($v, $l);
            $r['heure'] = $v['debut_h'] ?? null;
            $r['mode'] = ($v['mode'] ?? '') === 'visio' ? 'visio' : 'sur_place';
            // Les actions décidées à cette visite, avec leur état d'aujourd'hui (jamais celles gardées en interne).
            $r['actions'] = $voit['points'] ? array_map(static fn ($p) => ['id' => (int) $p['id'], 'titre' => $p['titre'], 'priorite' => $p['priorite'], 'echeance' => $p['echeance'],
                'statut' => $p['statut'], 'etat' => pafEtat((string) $p['statut']), 'majLe' => $p['maj_le']],
                Db::rows('SELECT id, titre, priorite, echeance, statut, maj_le FROM con_visite_action WHERE visite_id = ? AND statut NOT IN (\'propose\', \'interne\') ORDER BY FIELD(priorite, \'P0\', \'P1\', \'P2\'), id', [(int) $v['id']])) : [];
            $out['visites'][] = $r;
        }
        $out['plusAncien'] = Db::row('SELECT id FROM con_visite WHERE shop_id = ? AND statut = \'terminee\' AND (rapport_statut = \'envoye\' OR rapport_statut IS NULL) AND prevu_le < ? LIMIT 1', [$shop, $depuis]) !== null;
    }

    if ($voit['msp']) {
        $out['msp'] = array_values(array_filter(suMspFranchise($shop, 24), static fn ($m) => (string) ($m['passage'] ?? '') >= $depuis));
    }
    return $out;
}

/**
 * Une action du plan dans le fil : son état, la date de son dernier pas, ce qui l'a fait (la photo du franchisé, le retour
 * ou la validation du consultant). Le commentaire d'un pas n'est jamais rendu (il peut être interne au siège) : seul le
 * retour d'une action « à reprendre », que le franchisé lit déjà dans Mon suivi.
 */
function pafAction(array $p): array
{
    $x = viPlanLigne($p);
    $evt = Db::row('SELECT quand, qui, vers_statut FROM con_visite_action_evt WHERE plan_id = ? ORDER BY quand DESC, id DESC LIMIT 1', [(int) $p['id']]);
    $photo = Db::row('SELECT prise_a FROM con_visite_photo WHERE plan_id = ? AND genre = \'correction\' ORDER BY id DESC LIMIT 1', [(int) $p['id']]);
    $statut = (string) $p['statut'];
    $par = null;
    // Qui a validé ou renvoyé : le nom du consultant, tel que le journal de l'action l'écrit ; jamais celui d'un franchisé.
    if ($evt !== null && in_array($statut, ['valide', 'ferme', 'reprendre'], true) && ($evt['vers_statut'] ?? null) === $statut && !str_starts_with((string) $evt['qui'], 'Franchisé')) {
        $par = mb_substr((string) $evt['qui'], 0, 80);
    }
    return ['id' => $x['id'], 'titre' => $x['titre'], 'detail' => $x['detail'], 'priorite' => $x['priorite'], 'echeance' => $x['echeance'],
        'retard' => $x['retard'], 'statut' => $statut, 'etat' => pafEtat($statut), 'retour' => $statut === 'reprendre' ? $x['retour'] : null,
        'le' => $evt['quand'] ?? $p['maj_le'], 'par' => $par, 'photoLe' => $photo['prise_a'] ?? null,
        'visite' => $p['visite_id'] !== null ? ['id' => (int) $p['visite_id'], 'le' => $p['v_le'] ?? null, 'consultant' => $p['v_cons'] ?? null, 'mode' => ($p['v_mode'] ?? '') === 'visio' ? 'visio' : 'sur_place'] : null,
        'source' => str_starts_with((string) $p['point_ref'], 'msp') ? 'msp' : (str_starts_with((string) ($p['client_id'] ?? ''), 'hdk-tache-') ? 'bureau' : 'visite'),
        // Une tâche du bureau mise au plan (18/12/2026, helpdesk.php hdkTacheAuPlan) : le numéro de sa demande, que l'écran
        // écarte des tâches du bureau pour ne pas la montrer deux fois.
        'tache' => preg_match('/^hdk-tache-(\d+)$/', (string) ($p['client_id'] ?? ''), $mt) ? (int) $mt[1] : null,
        // Décidée en visio (18/12/2026) : pour le franchisé ou le franchiseur (qui la termine), son numéro PA-n.
        'pour' => $x['pour'], 'qui' => $x['qui'], 'numero' => $x['numero']];
}

/**
 * La visite active d'un magasin (18/12/2026) : celle d'aujourd'hui, planifiée, confirmée ou en cours, jusqu'à 30 minutes
 * après sa fin prévue. Annoncée, elle se montre dès le matin (si le réseau montre la prochaine visite au franchisé) ; une
 * visite non annoncée (Inopinée) seulement une fois commencée. `enCours` : 15 minutes avant le début jusqu'à la fin (+30),
 * ou la visite ouverte par le consultant. Jamais le jeton de personne (R31). Null : pas de vignette.
 */
function pafVisiteActive(string $shop, ?int $maintenant = null): ?array
{
    $t = $maintenant ?? time();
    $auj = date('Y-m-d', $t);
    $voit = suRegles()['voit'];
    $l = suLangue($shop);
    foreach (Db::rows('SELECT * FROM con_visite WHERE shop_id = ? AND prevu_le = ? AND statut IN (\'planifiee\', \'confirmee\', \'en_cours\') ORDER BY debut_h, id', [$shop, $auj]) as $v) {
        $debut = strtotime($auj . ' ' . ((string) ($v['debut_h'] ?? '') ?: '09:00'));
        $duree = (int) ($v['duree_min'] ?? 60) ?: 60;
        if ($debut === false) { continue; }
        $fini = $t > $debut + ($duree + 30) * 60;
        $enCours = ($v['statut'] ?? '') === 'en_cours' || ($t >= $debut - 15 * 60 && !$fini);
        if ($fini && !$enCours) { continue; }
        if (!$enCours && (!suAnnoncee($v) || !$voit['prochaine'])) { continue; }
        $visio = ($v['mode'] ?? '') === 'visio';
        $vid = (int) $v['id'];
        $out = ['id' => $vid, 'le' => $auj, 'h' => date('H:i', $debut), 'fin' => date('H:i', $debut + $duree * 60), 'duree' => $duree,
            'mode' => $visio ? 'visio' : 'sur_place', 'type' => suTypeNom((string) (($v['type_code'] ?? '') ?: 'reguliere'), $l),
            'consultant' => (string) ($v['consultant_nom'] ?? ''), 'enCours' => $enCours,
            'lien' => $visio && trim((string) ($v['visio_lien'] ?? '')) !== '' ? trim((string) $v['visio_lien']) : null,
            'sujets' => null, 'page' => false, 'photos' => null, 'aReprendre' => 0];
        if ($visio && function_exists('vioSujets')) {
            try {
                if (function_exists('vioTables')) { vioTables(); }
                $out['sujets'] = count(vioSujets($vid, true));
                $out['page'] = Db::row('SELECT id FROM con_visio_participant WHERE visite_id = ? AND role = \'franchise\' AND retire_le IS NULL', [$vid]) !== null;
            } catch (Throwable $e) { $out['sujets'] = null; }
        }
        if ($visio && function_exists('suPhotosAvantVisio')) {
            $ph = suPhotosAvantVisio($v, $l);
            if ($ph) { $out['photos'] = ['recues' => count(array_filter($ph, static fn ($p) => !empty($p['recue']))), 'total' => count($ph)]; }
        }
        if ($voit['points']) {
            $out['aReprendre'] = (int) (Db::row('SELECT COUNT(*) n FROM con_visite_action WHERE shop_id = ? AND statut IN (\'ouvert\', \'reprendre\', \'escalade\')', [$shop])['n'] ?? 0);
        }
        return $out;
    }
    return null;
}

/**
 * POST /dashboard/plan-action/sujets {shop, visite} : le lien personnel du franchisé de cette visio (la page des sujets),
 * pour l'ouvrir depuis la vignette. Seulement une visio du magasin, d'aujourd'hui, et son participant « franchisé ».
 */
function pafLienSujets(string $shop, int $visite): array
{
    $v = $visite > 0 ? Db::row('SELECT * FROM con_visite WHERE id = ? AND shop_id = ?', [$visite, $shop]) : null;
    if ($v === null || ($v['mode'] ?? '') !== 'visio' || ($v['statut'] ?? '') === 'annulee' || (string) $v['prevu_le'] !== date('Y-m-d') || !function_exists('vioLien')) {
        http_response_code(404); return ['ok' => false, 'error' => 'Pas de visio aujourd’hui pour ce magasin.'];
    }
    vioTables();
    $p = Db::row('SELECT jeton FROM con_visio_participant WHERE visite_id = ? AND role = \'franchise\' AND retire_le IS NULL ORDER BY id LIMIT 1', [(int) $v['id']]);
    if ($p === null) { http_response_code(404); return ['ok' => false, 'error' => 'La page des sujets n’est pas encore prête : son lien part avec l’ordre du jour.']; }
    return ['ok' => true, 'url' => vioLien((string) $p['jeton'])];
}
