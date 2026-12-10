#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Le passage des types de visite dans TF Buddy (10/12/2026, lot 2 des visites, Task 8 ; plan
 * docs/superpowers/plans/2026-12-10-visites-lot2-formulaires-tfbuddy.md). Une seule fois : les points d'aujourd'hui de
 * chaque type non dynamique (vcTypes() : la régulière comprise, réglages `visitesChecklist` et `visitesTypes` pris en
 * compte) deviennent des tâches de visite TF Buddy, rangées dans la checklist « Visite · <type> », par
 * vtEcrireFormulaire (consultant/src/visites_tfb.php) et le compte du cockpit (PanelApi).
 *
 *   - un point = une tâche de visite nouvelle : son libellé, son néerlandais, son module (une sous-catégorie « Visites »
 *     par module), sa photo (`obligatoire` si photoExigee, `facultative` si photo, sinon `aucune`), sa réponse, ses choix,
 *     ses bornes, son score et son poids ; sa référence d'aujourd'hui devient `con_controle.ref` (l'historique d'un
 *     magasin compare ses visites par elle) ;
 *   - une même référence dans plusieurs types = une seule tâche (le point du premier type la définit ; l'essai nomme les
 *     références dont les libellés diffèrent) ; une référence déjà inscrite dans con_controle reprend sa tâche ;
 *   - un type dynamique (Suivi plan d'action, Revisite) n'a pas de checklist ; un type qui a déjà son formulaire n'est
 *     pas repris de ses points d'avant : relancé après un refus, le passage reprend où il s'est arrêté, sans rien doubler.
 *
 *   php consultant/bin/visites_types_tfb.php               essai : lit TF Buddy et le cockpit, dit ce qui serait fait
 *   php consultant/bin/visites_types_tfb.php --appliquer   écrit, type par type ; s'arrête au premier refus
 *   options : --racine=/var/www/…   --rapport=chemin.json (le détail : le plan, les appels et réponses du panel)
 *
 * Prudence : rien n'est écrit sans --appliquer. Lancé par .github/workflows/visites-types-tfb.yml (essai, ECRIRE), par
 * Sam seulement, après la porte du lot (visites_tfb_test.php sur l'environnement de test de TF Buddy).
 * La sortie standard ne porte qu'un résumé, des comptes et des noms de types et de modules (le dépôt est public, ses
 * journaux d'actions aussi) ; le détail va au rapport.
 *
 * Sortie : 0 tout bon ; 1 fait en partie (refus de TF Buddy) ; 2 rien de fait (compte absent, lecture refusée, plan
 * impossible, refus avant toute écriture).
 */

/** La photo d'un point d'aujourd'hui, comme la tablette la traite : exigée, facultative, ou aucune. */
function vttPhoto(array $p): string
{
    return !empty($p['photoExigee']) ? 'obligatoire' : (!empty($p['photo']) ? 'facultative' : 'aucune');
}

/** La tâche de visite nouvelle d'un point d'aujourd'hui (les clés de vtControleDemande). */
function vttNouvelle(array $p): array
{
    $type = (string) ($p['type'] ?? 'etat');
    return ['nom' => (string) $p['libelle'], 'nomNl' => trim((string) ($p['libelle_nl'] ?? '')) !== '' ? (string) $p['libelle_nl'] : null,
        'ref' => (string) $p['ref'], 'description' => (string) ($p['aide'] ?? ''), 'photo' => vttPhoto($p), 'reponse' => $type,
        'choix' => is_array($p['choix'] ?? null) ? array_values($p['choix']) : [],
        'min' => isset($p['min']) && is_numeric($p['min']) ? (float) $p['min'] : null, 'max' => isset($p['max']) && is_numeric($p['max']) ? (float) $p['max'] : null,
        'unite' => isset($p['unite']) && trim((string) $p['unite']) !== '' ? (string) $p['unite'] : null,
        'score' => (bool) ($p['score'] ?? true), 'poids' => (int) ($p['poids'] ?? 1)];
}

/**
 * Le plan du passage, sans réseau (con_controle est lu pour les références déjà inscrites) : pour chaque type non
 * dynamique sans formulaire, ses `controles` pour vtEcrireFormulaire, dans l'ordre de ses points. Rend
 *   types      [['code','nom','checklist' => numéro TF Buddy ou null,'taches' => n,'controles' => […]]]  (à écrire)
 *   passes     [nom]  (ont déjà leur formulaire)        dynamiques [nom]        vides [nom]  (sans point)
 *   aCreer     [ref => ['module' => code, 'nom' => libellé]]  (une tâche de visite par référence nouvelle)
 *   existantes [ref => taskId]  (tâches de visite déjà créées)   magasin [ref => taskId]  (tâches du magasin reprises)
 *   modules    [code => nom]  (les sous-catégories des tâches à créer, dans l'ordre)
 *   conflits   [ref => [libellés]]  (même référence, points différents : le premier gagne)
 *   erreurs    [message]  (un code de module illisible : rien n'est tronqué, le passage ne part pas)
 */
function vttPlan(array $types): array
{
    ensureVisitesTfb();
    $plan = ['types' => [], 'passes' => [], 'dynamiques' => [], 'vides' => [], 'aCreer' => [], 'existantes' => [], 'magasin' => [],
        'modules' => [], 'conflits' => [], 'erreurs' => []];
    $defs = [];   // ref => le point qui la définit (le premier rencontré)
    $voulus = [];
    foreach ($types as $t) {
        $nom = (string) ($t['nom'] ?? $t['code'] ?? '');
        if (!empty($t['dynamique'])) { $plan['dynamiques'][] = $nom; continue; }
        if (($t['formulaire'] ?? []) !== []) { $plan['passes'][] = $nom; continue; }
        $controles = []; $vus = [];
        foreach (is_array($t['checklist'] ?? null) ? $t['checklist'] : [] as $m) {
            $code = (string) ($m['id'] ?? '');
            if (preg_match('/^[a-z0-9_]{1,12}$/', $code) !== 1) {
                $plan['erreurs'][] = $nom . ' : code de module illisible ou trop long (12 caractères au plus) : « ' . mb_substr($code, 0, 40) . ' »';
                continue;
            }
            $voulus[$code] ??= (string) ($m['nom'] ?? $code);
            foreach (is_array($m['points'] ?? null) ? $m['points'] : [] as $p) {
                $ref = (string) ($p['ref'] ?? '');
                if (preg_match('/^[\w-]{1,60}$/', $ref) !== 1 || trim((string) ($p['libelle'] ?? '')) === '') {
                    $plan['erreurs'][] = $nom . ' : point illisible (référence « ' . mb_substr($ref, 0, 60) . ' »)';
                    continue;
                }
                if (isset($vus[$ref])) { continue; }
                $vus[$ref] = true;
                if (!isset($defs[$ref])) {
                    $defs[$ref] = ['point' => $p, 'module' => $code];
                    $c = Db::row('SELECT tfb_task_id, visite_seule FROM con_controle WHERE ref = ?', [$ref]);
                    if ($c !== null) { $plan[(int) $c['visite_seule'] === 1 ? 'existantes' : 'magasin'][$ref] = (int) $c['tfb_task_id']; }
                    else { $plan['aCreer'][$ref] = ['module' => $code, 'nom' => (string) $p['libelle']]; $plan['modules'][$code] = true; }
                } else {
                    $d = $defs[$ref]['point'];
                    if (trim((string) $d['libelle']) !== trim((string) $p['libelle']) || vttPhoto($d) !== vttPhoto($p) || ($d['type'] ?? '') !== ($p['type'] ?? '')) {
                        $plan['conflits'][$ref] ??= [(string) $d['libelle']];
                        if (!in_array((string) $p['libelle'], $plan['conflits'][$ref], true)) { $plan['conflits'][$ref][] = (string) $p['libelle']; }
                    }
                }
                // Une tâche déjà inscrite se donne par son numéro ; une nouvelle, par la définition de sa référence (la même dans
                // chaque type : son néerlandais ne change pas d'un type à l'autre), rangée sous le module de ce type.
                $deja = $plan['existantes'][$ref] ?? $plan['magasin'][$ref] ?? null;
                $controles[] = ['tache' => $deja, 'module' => $code, 'moduleNom' => (string) ($m['nom'] ?? $code),
                    'nouvelle' => $deja === null ? vttNouvelle($defs[$ref]['point']) : null];
            }
        }
        if ($controles === []) { $plan['vides'][] = $nom; continue; }
        $plan['types'][] = ['code' => (string) $t['code'], 'nom' => $nom, 'checklist' => (int) ($t['tfbChecklistId'] ?? 0) > 0 ? (int) $t['tfbChecklistId'] : null,
            'taches' => count($controles), 'controles' => $controles];
    }
    foreach (array_keys($plan['modules']) as $code) { $plan['modules'][$code] = vtModuleNomPour((string) $code, $voulus); }
    return $plan;
}

/** Ce que TF Buddy a déjà de la structure « Visites » : ['section' => bool, 'trouves' => [code => nom], 'erreur' => ?string]. Lecture seule. */
function vttStructureLue(array $modules): array
{
    $sections = vtLireListe('/operational-framework/structure/sections');
    if ($sections === null) { return ['section' => false, 'trouves' => [], 'erreur' => 'lecture de la structure refusée par TF Buddy']; }
    if (vtParNom($sections, VT_SECTION_NOM) === null) { return ['section' => false, 'trouves' => [], 'erreur' => null]; }
    $ops = []; $e = null; $trouves = [];
    vtStructure(array_keys($modules), false, $ops, $e, $modules, $trouves);
    return ['section' => true, 'trouves' => $trouves, 'erreur' => $e !== null ? 'lecture de la structure refusée par TF Buddy' : null];
}

/** Les lignes de l'essai (la forme de consultant/docs/maquettes/types-visite/lot2/apres-essai.png) ; null si TF Buddy refuse la lecture. */
function vttEssaiLignes(array $plan): ?array
{
    $s = vttStructureLue($plan['modules']);
    if ($s['erreur'] !== null) { return null; }
    $l = ['Essai — rien n\'est écrit dans TF Buddy ni dans le cockpit.', ''];
    $l[] = 'Section « ' . VT_SECTION_NOM . ' » : ' . ($s['section'] ? 'existe' : 'à créer');
    $neufs = array_diff_key($plan['modules'], $s['trouves']);
    $l[] = 'Sous-catégories (une par module) : ' . count($neufs) . ' à créer' . ($neufs !== [] ? ' — ' . implode(', ', $neufs) : '')
        . ($s['trouves'] !== [] ? ' ; ' . count($s['trouves']) . ' existent' : '');
    $l[] = '';
    foreach ($plan['types'] as $t) {
        $l[] = 'Checklist « ' . VT_CHECKLIST_PREFIXE . $t['nom'] . ' » : ' . ($t['checklist'] === null ? 'à créer' : 'existe, complétée') . ' · ' . $t['taches'] . ' tâches';
    }
    if ($plan['passes'] !== []) { $l[] = implode(', ', $plan['passes']) . ' : déjà dans TF Buddy, rien à refaire'; }
    if ($plan['vides'] !== []) { $l[] = implode(', ', $plan['vides']) . ' : aucun point, pas de checklist'; }
    if ($plan['dynamiques'] !== []) { $l[] = implode(', ', $plan['dynamiques']) . ' : pas de checklist (contrôles calculés)'; }
    $l[] = '';
    $l[] = 'Tâches de visite à créer : ' . count($plan['aCreer']) . ' (sans fréquence, sans niveau de poste)'
        . ($plan['existantes'] !== [] ? ' ; déjà créées : ' . count($plan['existantes']) : '');
    $l[] = 'Tâches du magasin reprises : ' . count($plan['magasin']);
    $l[] = 'Réglages du cockpit (con_controle) : ' . count($plan['aCreer']) . ' lignes';
    if ($plan['conflits'] !== []) {
        $l[] = 'Même référence, points différents (une seule tâche, celle du premier type) : ' . implode(', ', array_keys($plan['conflits']));
    }
    $l[] = '';
    $l[] = $plan['types'] === [] ? 'Rien à écrire.' : 'Pour écrire : relancer l\'action avec action = ECRIRE.';
    return $l;
}

/**
 * Le script : essai (défaut) ou écriture (--appliquer), type par type, arrêt au premier refus. $dire reçoit chaque ligne du
 * résumé. Rend le code de sortie (0, 1, 2).
 */
function vttMain(array $args, callable $dire): int
{
    $rapportFichier = null;
    foreach ($args as $a) { if (str_starts_with($a, '--rapport=')) { $rapportFichier = substr($a, 10); } }
    $appliquer = in_array('--appliquer', $args, true);
    $rapport = ['mode' => $appliquer ? 'appliquer' : 'essai', 'debut' => date('c')];
    $finir = static function (int $code) use (&$rapport, $rapportFichier, $dire): int {
        $rapport['fin'] = date('c');
        $rapport['sortie'] = $code;
        if ($rapportFichier !== null) {
            @file_put_contents($rapportFichier, json_encode($rapport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $dire('rapport : ' . $rapportFichier);
        }
        return $code;
    };
    if (!PanelApi::configured()) { $dire('Compte TF Buddy du cockpit non configuré : rien n\'est lu ni écrit.'); return $finir(2); }

    $plan = vttPlan(vcTypes());
    $rapport['plan'] = $plan;
    if ($plan['erreurs'] !== []) {
        $dire('Rien n\'est fait : ' . count($plan['erreurs']) . ' point(s) ou module(s) illisible(s) — ' . implode(' ; ', $plan['erreurs']));
        return $finir(2);
    }
    if (!$appliquer) {
        $l = vttEssaiLignes($plan);
        if ($l === null) { $dire('Rien n\'est fait : lecture de la structure refusée par TF Buddy.'); return $finir(2); }
        foreach ($l as $x) { $dire($x); }
        return $finir(0);
    }

    $dire('Écriture dans TF Buddy — ' . count($plan['types']) . ' type(s), ' . count($plan['aCreer']) . ' tâche(s) de visite à créer.');
    $rapport['resultats'] = [];
    $ecrit = false; $creees = 0;
    foreach ($plan['types'] as $t) {
        $r = vtEcrireFormulaire($t['code'], $t['controles']);
        $rapport['resultats'][$t['code']] = $r;
        foreach ($r['operations'] as $o) {
            if (!empty($o['ok'])) { $ecrit = true; if ($o['methode'] === 'POST' && $o['chemin'] === '/tasks') { $creees++; } }
        }
        $nomCl = '« ' . VT_CHECKLIST_PREFIXE . $t['nom'] . ' »';
        if (!$r['ok']) {
            // L'erreur (des noms et des numéros de TF Buddy) va au rapport ; à l'écran, le code de la réponse seulement.
            $refus = array_values(array_filter($r['operations'], static fn (array $o): bool => empty($o['ok'])));
            $dire('Checklist ' . $nomCl . ' : refusée (' . ($refus !== [] ? 'TF Buddy, HTTP ' . $refus[0]['code'] : 'cockpit, ' . $r['statut']) . ') — détail au rapport.');
            $dire('ARRÊT. Tâches de visite créées : ' . $creees . ' (inscrites dans con_controle) ; relancer reprend sans rien doubler.');
            return $finir($ecrit ? 1 : 2);
        }
        journalAdd('Admin', 'Visites', null, 'Passage dans TF Buddy : formulaire du type « ' . $t['nom'] . ' » écrit (checklist n° ' . $r['checklist'] . ', ' . count($r['relu']) . ' contrôles)');
        $dire('Checklist ' . $nomCl . ' : écrite et relue · ' . count($r['relu']) . ' tâches');
    }
    $dire('Terminé. Tâches de visite créées : ' . $creees . ' ; types passés : ' . count($plan['types']) . ($plan['passes'] !== [] ? ' (déjà passés : ' . count($plan['passes']) . ')' : '') . '.');
    return $finir(0);
}

if (defined('VTT_TEST')) { return; }

/* ───────────── exécution ───────────── */

$args = array_slice($argv, 1);
$racine = dirname(__DIR__, 2);
foreach ($args as $a) { if (str_starts_with($a, '--racine=')) { $racine = rtrim(substr($a, 9), '/'); } }
require $racine . '/shared/src/Db.php';
require_once $racine . '/shared/src/erp_cles.php';
require $racine . '/shared/src/endpoints.php';
require $racine . '/shared/src/writes.php';
require $racine . '/shared/src/panel_api.php';
require $racine . '/consultant/src/visites_questions.php';
require $racine . '/consultant/src/visites.php';
require $racine . '/consultant/src/visites_cadre.php';
set_time_limit(0);
exit(vttMain($args, static function (string $m): void { fwrite(STDOUT, $m . "\n"); }));
