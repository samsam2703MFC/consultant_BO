#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * La checklist « 1.2.03 · Période de Fêtes » du panel TF Buddy (demande de Sam du 04/12/2026), créée par le moteur de
 * l'assistant de l'écran Tâches (consultant/src/task_cadre.php, tkConstruire) avec le compte du cockpit (PanelApi) :
 *   - Dégustation de bûches et Dégustation de galettes : samedi et dimanche, à 11:00 ;
 *   - Photo des bons de commande imprimés sur le comptoir : tous les jours, à 11:00 ;
 *   toutes obligatoires, photo requise ; faites par tout le staff et le franchisé (tous les niveaux de poste) ;
 *   contrôlées comme les tâches de contrôle qualité (les contrôleurs de 2.2.02 recopiés) ; fin le 31/01/2027.
 *
 * Le panel ne dit ni comment il écrit un jour ni la fréquence d'une tâche quotidienne : les tâches reprennent la forme
 * d'une tâche existante (sous-catégorie, fréquence, type des champs), celle de 1.3.02 (samedi et dimanche) pour les
 * dégustations, celle de 1.1.02 (tous les jours) pour les bons de commande. Les jours sont ceux de ces checklists.
 *
 *   php consultant/bin/checklist_periode_fetes.php               essai à blanc : lit le panel, dit ce qui serait fait
 *   php consultant/bin/checklist_periode_fetes.php --appliquer   crée la checklist et ses tâches
 *   php consultant/bin/checklist_periode_fetes.php --pause       met la checklist en pause (fin de la période)
 *   php consultant/bin/checklist_periode_fetes.php --niveaux     détache des tâches de la checklist les niveaux écartés
 *                                                                (CPF_DEF exclureNiveaux) ; l'essai à blanc les montre
 *   options : --retirer64=…   d'autres noms de niveaux à écarter pour ce passage, séparés par « ; », en base64 (le champ
 *                             « niveaux » de l'action GitHub : rien de ce qu'on y tape n'arrive tel quel dans la commande)
 *   options : --racine=/var/www/…   --rapport=chemin.json (le détail, appels et réponses du panel)
 *
 * Prudence : rien n'est écrit sans --appliquer ; la création s'arrête au premier refus du panel ; une tâche identique
 * (même nom, jour, heure) n'est jamais recréée, une checklist du même nom non plus (on y ajoute ce qui manque).
 * La sortie standard ne porte qu'un résumé (le dépôt est public, ses journaux d'actions aussi) ; le détail va au rapport.
 *
 * Sortie : 0 tout bon ; 1 fait en partie (refus du panel) ; 2 rien de fait (compte absent, modèles introuvables…).
 */

const CPF_DEF = [
    'code' => '1.2.03',
    'nom' => 'Période de Fêtes',
    'heure' => '11:00',
    'description' => 'Dégustations et bons de commande des Fêtes, jusqu\'au 31/01/2027',
    'controleursDe' => '2.2.02',
    // Écartés le 04/12/2026 (Sam : « retire le niveau 1 et les Indépandant », puis « retire aussi le Master et le Candidat
    // Franchisé ») : tous les autres niveaux de poste font les tâches.
    'exclureNiveaux' => ['1', 'indépandant', 'indépendant', 'master', 'candidat franchisé'],
    'lignes' => [
        ['nom' => 'Dégustation de bûches', 'modele' => '1.3.02', 'jours' => [2],
            'description' => 'Photo du plateau de dégustation des bûches, présenté aux clients.'],
        ['nom' => 'Dégustation de galettes', 'modele' => '1.3.02', 'jours' => [2],
            'description' => 'Photo du plateau de dégustation des galettes, présenté aux clients.'],
        // Tous les jours : 1.1.02 a soit des tâches sans jour (fréquence quotidienne), soit une tâche par jour (7 jours).
        ['nom' => 'Photo des bons de commande imprimés sur le comptoir', 'modele' => '1.1.02', 'jours' => [0, 7],
            'description' => 'Photo des bons de commande des Fêtes imprimés, posés sur le comptoir, bien visibles des clients.'],
    ],
];

/** Le code de nomenclature en tête d'un nom de checklist (« 1.1.02 · … » → 1.1.02), sinon ''. */
function cpfCode(string $nom): string
{
    return preg_match('/^\s*([0-9]\.[1-9]\.\d{2})(?![\d.])/u', $nom, $m) === 1 ? $m[1] : '';
}

function cpfTxt(mixed $v): string
{
    return ($v === null || $v === 'NULL' || is_array($v)) ? '' : trim(is_bool($v) ? ($v ? 'true' : 'false') : (string) $v);
}

/** Les identifiants des tâches d'une checklist brute (include=tasks), dans leur ordre. */
function cpfTachesDe(array $c): array
{
    $l = [];
    foreach ((array) ($c['tasks'] ?? []) as $i => $x) {
        if (!is_array($x)) { continue; }
        $tid = (int) ($x['task_id'] ?? $x['id'] ?? 0);
        if ($tid > 0) { $l[] = ['id' => $tid, 'ordre' => (int) ($x['sort_order'] ?? $i + 1)]; }
    }
    usort($l, fn ($a, $b) => $a['ordre'] <=> $b['ordre']);
    return array_values(array_unique(array_column($l, 'id')));
}

/** Un nom de niveau comparable : minuscules, espaces unifiés, accents composés (é saisi d'une ou de deux façons). */
function cpfNomNiveau(string $s): string
{
    if (class_exists('Normalizer')) { $c = Normalizer::normalize($s, Normalizer::FORM_C); if (is_string($c)) { $s = $c; } }
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s) ?? $s));
}

/** Les niveaux de poste écartés (nom exact, sans casse) : [id => nom]. */
function cpfNiveauxExclus(array $niveaux, array $def = CPF_DEF): array
{
    $exclus = array_map(fn ($x) => cpfNomNiveau((string) $x), $def['exclureNiveaux'] ?? []);
    $out = [];
    foreach ($niveaux as $n) {
        $id = (int) ($n['id'] ?? $n['level_id'] ?? 0);
        $nom = cpfTxt($n['name'] ?? $n['level_name'] ?? '');
        if ($id > 0 && in_array(cpfNomNiveau($nom), $exclus, true)) { $out[$id] = $nom; }
    }
    return $out;
}

/** Les noms de niveaux en plus (champ de l'action, en base64) : « Master ; Candidat Franchisé » → liste ; illisible → []. */
function cpfNomsEnPlus(string $b64): array
{
    $t = base64_decode($b64, true);
    if (!is_string($t) || !mb_check_encoding($t, 'UTF-8')) { return []; }
    return array_values(array_filter(array_map(fn ($x) => mb_substr(trim($x), 0, 80), explode(';', $t)), fn ($x) => $x !== ''));
}

/**
 * Le corps de l'assistant (tkConstruire) d'après ce que le panel rend — sans rien lire ni écrire.
 *   $checklists : GET /operational-framework/checklists?include=tasks (liste brute)
 *   $taches     : GET /tasks, indexé par identifiant (tâches brutes)
 *   $niveaux    : GET /position-levels (liste brute)
 * Rend ['spec' => …, 'resume' => […], 'erreur' => ?string].
 */
function cpfSpec(array $checklists, array $taches, array $niveaux, array $def = CPF_DEF): array
{
    $parCode = [];
    foreach ($checklists as $c) {
        $code = cpfCode(cpfTxt($c['name'] ?? $c['base_name'] ?? ''));
        if ($code !== '') { $parCode[$code][] = $c; }
    }
    $ko = static fn (string $e): array => ['spec' => null, 'resume' => [], 'erreur' => $e];

    // Le nom : le code prévu ; s'il est pris par une autre checklist, le suivant libre du même moment (1.2.xx).
    $code = $def['code'];
    $nomVoulu = static fn (string $c): string => $c . ' · ' . $def['nom'];
    $memeNom = static function (array $c, string $nom): bool {
        return mb_strtolower(cpfTxt($c['name'] ?? $c['base_name'] ?? '')) === mb_strtolower($nom);
    };
    $existante = null;
    foreach ($checklists as $c) {
        if (stripos(cpfTxt($c['name'] ?? ''), $def['nom']) !== false && cpfCode(cpfTxt($c['name'] ?? '')) !== '') { $existante = $c; break; }
    }
    if ($existante !== null) {
        $code = cpfCode(cpfTxt($existante['name']));
    } else {
        [$z, $mo, $n] = explode('.', $code);
        for ($i = (int) $n; $i <= 99; $i++) {
            $essai = sprintf('%s.%s.%02d', $z, $mo, $i);
            $pris = array_filter($parCode[$essai] ?? [], fn ($c) => !$memeNom($c, $nomVoulu($essai)));
            if ($pris === []) { $code = $essai; break; }
        }
    }
    $nom = $existante !== null ? cpfTxt($existante['name']) : $nomVoulu($code);

    $resume = ['checklist' => $nom, 'existante' => $existante !== null ? (int) ($existante['id'] ?? 0) : null, 'lignes' => []];
    $lignes = [];
    foreach ($def['lignes'] as $l) {
        $mods = $parCode[$l['modele']] ?? [];
        if (count($mods) !== 1) { return $ko('la checklist modèle ' . $l['modele'] . ' : ' . count($mods) . ' trouvée(s) au panel, une attendue'); }
        $ids = array_values(array_filter(cpfTachesDe($mods[0]), fn ($id) => isset($taches[$id])));
        if ($ids === []) { return $ko('la checklist modèle ' . $l['modele'] . ' n\'a aucune tâche active'); }
        $jours = [];
        foreach ($ids as $id) {
            $j = cpfTxt($taches[$id]['day_of_week'] ?? '');
            if ($j !== '' && !in_array($j, $jours, true)) { $jours[] = $j; }
        }
        if (!in_array(count($jours), $l['jours'], true)) {
            return $ko('« ' . $l['nom'] . ' » : la checklist modèle ' . $l['modele'] . ' a ' . count($jours) . ' jour(s) ('
                . implode(', ', $jours) . '), ' . implode(' ou ', $l['jours']) . ' attendu(s)');
        }
        // Le modèle : une tâche avec photo de la checklist (avec un jour, quand la checklist en a).
        $modele = null;
        foreach ($ids as $id) {
            $t = $taches[$id];
            if ($jours !== [] && cpfTxt($t['day_of_week'] ?? '') === '') { continue; }
            if ($modele === null || (!in_array(cpfTxt($taches[$modele]['requires_photo'] ?? ''), ['1', 'true'], true)
                    && in_array(cpfTxt($t['requires_photo'] ?? ''), ['1', 'true'], true))) { $modele = $id; }
        }
        if ($modele === null) { return $ko('« ' . $l['nom'] . ' » : aucune tâche modèle dans ' . $l['modele']); }
        $lignes[] = ['modeleId' => $modele, 'nom' => $l['nom'], 'description' => $l['description'], 'jours' => $jours,
            'unParJour' => true, 'heure' => $def['heure'], 'obligatoire' => true, 'photo' => true,
            'garderNiveaux' => false, 'garderControleurs' => false];
        $resume['lignes'][] = ['nom' => $l['nom'], 'modele' => $l['modele'] . ' #' . $modele,
            'jours' => $jours === [] ? 'tous les jours (sans jour, fréquence « ' . cpfTxt($taches[$modele]['frequency'] ?? '') . ' »)' : implode(', ', $jours)];
    }

    $ctrl = $parCode[$def['controleursDe']] ?? [];
    $ctrlIds = count($ctrl) === 1 ? array_values(array_filter(cpfTachesDe($ctrl[0]), fn ($id) => isset($taches[$id]))) : [];
    if ($ctrlIds === []) { return $ko('les contrôleurs : la checklist ' . $def['controleursDe'] . ' introuvable ou sans tâche active'); }

    $nivs = [];
    $exclus = cpfNiveauxExclus($niveaux, $def);
    foreach ($niveaux as $n) {
        $id = (int) ($n['id'] ?? $n['level_id'] ?? 0);
        if ($id > 0 && !isset($exclus[$id])) { $nivs[$id] = trim(cpfTxt($n['position_name'] ?? ($n['position']['name'] ?? '')) . ' › ' . cpfTxt($n['name'] ?? $n['level_name'] ?? ''), ' ›'); }
    }
    if ($nivs === []) { return $ko('aucun niveau de poste lu au panel'); }
    $resume['niveaux'] = array_values($nivs);
    $resume['exclus'] = array_values($exclus);
    $resume['controleursDe'] = $def['controleursDe'] . ' #' . $ctrlIds[0];

    $modeleCl = $parCode['1.1.02'][0]['id'] ?? null;
    $spec = [
        'checklist' => $existante !== null ? ['mode' => 'existante', 'id' => (int) ($existante['id'] ?? 0)]
            : ['mode' => 'nouvelle', 'nom' => $nom, 'description' => $def['description'], 'heure' => $def['heure'],
                'modeleId' => $modeleCl !== null ? (int) $modeleCl : 0],
        'lignes' => $lignes,
        'niveaux' => array_keys($nivs),
        'controleursDe' => $ctrlIds[0],
    ];
    return ['spec' => $spec, 'resume' => $resume, 'erreur' => null];
}

/** La checklist de la période (son code et « Période de Fêtes » dans le nom), pour la pause. */
function cpfTrouver(array $checklists, array $def = CPF_DEF): array
{
    $l = array_values(array_filter($checklists, fn ($c) => cpfCode(cpfTxt($c['name'] ?? '')) !== ''
        && stripos(cpfTxt($c['name'] ?? ''), $def['nom']) !== false));
    return $l;
}

if (defined('CPF_TEST')) { return; }

/* ───────────── exécution ───────────── */

$args = array_slice($argv, 1);
$racine = dirname(__DIR__, 2);
$rapportFichier = null;
foreach ($args as $a) {
    if (str_starts_with($a, '--racine=')) { $racine = rtrim(substr($a, 9), '/'); }
    if (str_starts_with($a, '--rapport=')) { $rapportFichier = substr($a, 10); }
}
$appliquer = in_array('--appliquer', $args, true);
$pause = in_array('--pause', $args, true);
$niveauxMode = in_array('--niveaux', $args, true);
$def = CPF_DEF;
foreach ($args as $a) {
    if (str_starts_with($a, '--retirer64=')) { $def['exclureNiveaux'] = array_merge($def['exclureNiveaux'], cpfNomsEnPlus(substr($a, 12))); }
}

require $racine . '/shared/src/Db.php';
require_once $racine . '/shared/src/erp_cles.php';
require $racine . '/shared/src/endpoints.php';
require $racine . '/shared/src/writes.php';
require $racine . '/shared/src/panel_api.php';
require $racine . '/formation/src/sop.php';
require $racine . '/consultant/src/task_cadre.php';
set_time_limit(0);

$dire = static function (string $m): void { fwrite(STDOUT, $m . "\n"); };
$rapport = ['mode' => $pause ? 'pause' : ($niveauxMode ? 'niveaux' : ($appliquer ? 'appliquer' : 'essai à blanc')), 'debut' => date('c')];
$finir = static function (int $code) use (&$rapport, $rapportFichier, $dire): never {
    $rapport['fin'] = date('c');
    if ($rapportFichier !== null) {
        @file_put_contents($rapportFichier, json_encode($rapport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $dire('rapport : ' . $rapportFichier);
    }
    exit($code);
};

if (!PanelApi::configured()) {
    fwrite(STDERR, "compte du panel non configuré (cockpit, Paramètres) : rien n'est lu ni écrit.\n");
    exit(2);
}
[$cls, $e] = tkLireListe('/operational-framework/checklists?include=tasks');
if ($cls === null) { fwrite(STDERR, 'lecture des checklists impossible : ' . $e . "\n"); exit(2); }

if ($pause) {
    $l = cpfTrouver($cls);
    if (count($l) !== 1) { $dire(count($l) . ' checklist(s) « ' . CPF_DEF['nom'] . ' » au panel : une attendue, rien n\'est changé.'); $finir(count($l) === 0 ? 0 : 2); }
    $id = (int) ($l[0]['id'] ?? 0);
    $dire('Mise en pause de « ' . cpfTxt($l[0]['name']) . ' » (#' . $id . ')');
    $r = tkChecklistActif($id, ['actif' => false]);
    $rapport['resultat'] = $r;
    if (isset($r['error']) && !isset($r['taches'])) { $dire('  refus : ' . $r['error']); $finir(1); }
    foreach ($r['taches'] ?? [] as $t) {
        $dire('  ' . ($t['ok'] ? 'ok ' : 'KO ') . '#' . $t['id'] . ($t['bascule'] ? ' mise en pause' : ' déjà en pause') . (!$t['ok'] ? ' — ' . ($t['erreur'] ?? '') : ''));
    }
    $dire(($r['ok'] ?? false) ? 'Checklist en pause.' : 'Pause incomplète : ' . ($r['error'] ?? '?'));
    $finir(($r['ok'] ?? false) ? 0 : 1);
}

[$brutes, $e] = tkLireListe('/tasks');
if ($brutes === null) { fwrite(STDERR, 'lecture des tâches impossible : ' . $e . "\n"); exit(2); }
$taches = [];
foreach ($brutes as $t) { $tid = (int) ($t['id'] ?? $t['task_id'] ?? 0); if ($tid > 0) { $taches[$tid] = $t; } }
[$nivs, $e] = tkLireListe('/position-levels');
if ($nivs === null) { fwrite(STDERR, 'lecture des niveaux de poste impossible : ' . $e . "\n"); exit(2); }

/** Les rattachements des tâches de la checklist aux niveaux écartés, relus au panel : [{tache, niveau, route, nom}]. */
$aDetacher = static function () use ($cls, $nivs, $def): array {
    $l = cpfTrouver($cls);
    $exclus = cpfNiveauxExclus($nivs, $def);
    $ids = count($l) === 1 ? cpfTachesDe($l[0]) : [];
    if ($ids === [] || $exclus === []) { return []; }
    // /levels/{id}/tasks et /position-levels/{id}/tasks rendent la même liste (task_cadre.php, 07/11/2026) : un rattachement
    // une seule fois, par /levels (la route de la création) quand les deux le montrent.
    $out = [];
    foreach (tkScanNiveaux($ids)['parTache'] as $tid => $lvs) {
        foreach ($lvs as $lv) {
            if (!isset($exclus[$lv['niveau']])) { continue; }
            $k = $tid . '|' . $lv['niveau'];
            if (isset($out[$k]) && $out[$k]['route'] === 'levels') { continue; }
            $out[$k] = ['tache' => (int) $tid, 'niveau' => (int) $lv['niveau'], 'route' => $lv['route'], 'nom' => $exclus[$lv['niveau']]];
        }
    }
    return array_values($out);
};
$parNom = static function (array $liste): string {
    $n = [];
    foreach ($liste as $x) { $n[$x['nom']] = ($n[$x['nom']] ?? 0) + 1; }
    return $n === [] ? 'aucun' : implode(', ', array_map(fn ($k, $v) => '« ' . $k . ' » ×' . $v, array_keys($n), $n));
};

if ($niveauxMode) {
    $liste = $aDetacher();
    $dire('RETRAIT DES NIVEAUX ÉCARTÉS (' . implode(', ', $def['exclureNiveaux']) . ') — ' . count($liste) . ' rattachement(s) : ' . $parNom($liste));
    $refus = 0;
    foreach ($liste as $k => $x) {
        $q = tkReq('DELETE', '/' . $x['route'] . '/' . $x['niveau'] . '/tasks/' . $x['tache']);
        $liste[$k] += ['code' => $q['code'], 'erreur' => $q['erreur']];
        if ($q['erreur'] !== null) { $refus++; $dire('  KO tâche #' . $x['tache'] . ', niveau « ' . $x['nom'] . ' » #' . $x['niveau'] . ' : HTTP ' . $q['code']); }
    }
    $reste = $liste === [] ? [] : $aDetacher();
    $rapport['retraits'] = $liste;
    $rapport['restants'] = $reste;
    if ($liste !== []) {
        journalAdd('CEO', 'Cadre des tâches', null, 'Checklist « Période de Fêtes » : ' . (count($liste) - $refus) . ' rattachement(s) aux niveaux '
            . implode(', ', $def['exclureNiveaux']) . ' retiré(s)' . ($refus ? ', ' . $refus . ' refusé(s)' : ''));
    }
    $dire('Retirés : ' . (count($liste) - $refus) . ', refusés : ' . $refus . ' ; encore rattachés après relecture : ' . $parNom($reste));
    $finir($reste === [] && $refus === 0 ? 0 : 1);
}

$p = cpfSpec($cls, $taches, $nivs, $def);
if ($p['erreur'] !== null) { $dire('Rien n\'est fait : ' . $p['erreur']); $rapport['erreur'] = $p['erreur']; $finir(2); }
$rapport['spec'] = $p['spec'];
$r = $p['resume'];

$dire(($appliquer ? 'CRÉATION' : 'ESSAI À BLANC (rien n\'est écrit ; ECRIRE pour créer)') . ' — compte ' . tkCompte()['compte']);
$dire('Checklist : « ' . $r['checklist'] . ' »' . ($r['existante'] ? ' (existe déjà, #' . $r['existante'] . ' : on y ajoute ce qui manque)' : ' (nouvelle), à ' . CPF_DEF['heure']));
foreach ($r['lignes'] as $l) { $dire('  - ' . $l['nom'] . ' — ' . $l['jours'] . ' — forme de ' . $l['modele']); }
$dire('Qui les fait : ' . count($r['niveaux']) . ' niveaux de poste — ' . implode(' ; ', $r['niveaux']));
// Les contrôleurs recopiés : le type et le poste, lisibles.
$postes = [];
foreach ($nivs as $n) { $pid = (int) ($n['position_id'] ?? ($n['position']['id'] ?? 0)); if ($pid > 0) { $postes[$pid] = cpfTxt($n['position_name'] ?? ($n['position']['name'] ?? '')); } }
$cr = tkReq('GET', '/tasks/' . (int) $p['spec']['controleursDe'] . '/controllers');
$ctrls = PanelApi::liste(is_array($cr['corps']) ? $cr['corps'] : []);
$dire('Qui les contrôle : comme ' . $r['controleursDe'] . ' — ' . ($ctrls === [] ? 'AUCUN contrôleur lu' : implode(' ; ', array_map(static function ($c) use ($postes) {
    $type = cpfTxt($c['controller_type'] ?? $c['type'] ?? '');
    $pid = (int) ($c['position_id'] ?? 0);
    return $type . ($pid > 0 ? ' : ' . ($postes[$pid] ?? cpfTxt($c['position_name'] ?? '')) . ' (#' . $pid . ')' : '');
}, $ctrls))));

$plan = tkConstruire($p['spec'], $appliquer, false, $taches);
$rapport['plan'] = $plan;
if (isset($plan['error'])) { $dire('Refusé par l\'assistant : ' . $plan['error']); $finir(2); }
foreach ($plan['avertissements'] ?? [] as $a) { $dire('  ! ' . $a); }
$dire('Rattachements par /' . ($plan['routeNiveaux'] ?? '?') . '/{niveau}/tasks');
foreach ($plan['items'] as $it) {
    $ops = $it['operations'] ?? [];
    $n = static fn (string $q) => count(array_filter($ops, fn ($o) => str_starts_with((string) ($o['quoi'] ?? ''), $q)));
    $dire(sprintf('  %-8s %s — %s, %s — %d niveau(x), %d contrôleur(s)%s', $it['mode'], $it['nom'], $it['jour'] ?: 'sans jour', $it['heure'],
        $n('Rattacher'), $n('Ajouter un contrôleur'), isset($it['statut']) ? ' → ' . $it['statut'] . (isset($it['id']) ? ' #' . $it['id'] : '') : ''));
}
if (!$appliquer) {
    $dire('Niveaux écartés encore rattachés aux tâches de la checklist (NIVEAUX pour les retirer) : ' . $parNom($aDetacher()));
    $dire('À faire : ' . ($plan['checklist']['operation'] ? 'la checklist, ' : '') . $plan['aCreer'] . ' tâche(s) à créer, ' . $plan['aAjouter'] . ' à ajouter.');
    $finir(0);
}
$op = $plan['checklist']['operation'] ?? null;
if ($op !== null) { $dire('Checklist : ' . (!empty($op['ok']) ? 'créée #' . ($plan['checklist']['id'] ?? '?') : 'refusée (HTTP ' . ($op['code'] ?? '?') . ')')); }
$refusEtapes = 0;
foreach ($plan['items'] as $it) { foreach ($it['operations'] ?? [] as $o) { if (array_key_exists('ok', $o) && !$o['ok']) { $refusEtapes++; } } }
$dire('Créées : ' . ($plan['creees'] ?? 0) . ', ajoutées : ' . ($plan['ajoutees'] ?? 0) . ($refusEtapes ? ', ' . $refusEtapes . ' étape(s) refusée(s)' : ''));
if (!empty($plan['arret'])) { $dire('ARRÊT : ' . $plan['arret']); }
$finir(empty($plan['arret']) && $refusEtapes === 0 ? 0 : 1);
