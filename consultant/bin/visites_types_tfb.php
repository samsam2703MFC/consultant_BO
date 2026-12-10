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
 *   - une même référence dans plusieurs types = une seule tâche, seulement si ses points sont égaux ; rien n'est fusionné
 *     en silence (revue de la Task 8) : une référence aux points différents, ou un code de module à deux noms, est un
 *     conflit, que l'essai détaille et que Sam tranche ; tant qu'il en reste, --appliquer refuse sans rien écrire (sortie 2).
 *     Une référence déjà inscrite dans con_controle reprend sa tâche ;
 *   - un type dynamique (Suivi plan d'action, Revisite) n'a pas de checklist ; un type qui a déjà son formulaire n'est
 *     pas repris de ses points d'avant : relancé après un refus, le passage reprend où il s'est arrêté, sans rien doubler.
 *
 *   php consultant/bin/visites_types_tfb.php               essai : lit TF Buddy et le cockpit, dit ce qui serait fait
 *   php consultant/bin/visites_types_tfb.php --appliquer   écrit, type par type ; s'arrête au premier refus
 *   options : --racine=/var/www/…   --rapport=chemin.json (le détail : le plan, les appels et réponses du panel)
 *
 * Prudence : rien n'est écrit sans --appliquer, ni avec tant que la porte n'a pas conclu (réglage `visitesTfbOuvert` absent :
 * sortie 2, VT_FERME ; l'essai dit sur une ligne si les écritures sont ouvertes). Lancé par .github/workflows/visites-types-tfb.yml (essai, ECRIRE), par
 * Sam seulement, après la porte du lot (visites_tfb_test.php sur l'environnement de test de TF Buddy).
 * La sortie standard ne porte qu'un résumé, des comptes et des noms de types et de modules (le dépôt est public, ses
 * journaux d'actions aussi) ; le détail va au rapport.
 *
 * Sortie : 0 tout bon ; 1 fait en partie (refus de TF Buddy) ; 2 rien de fait (compte absent, lecture refusée, plan
 * impossible, conflits à trancher, refus avant toute écriture).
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

/** Ce qui définit un point pour la comparaison entre types : deux points de même référence ne font une tâche que s'ils sont égaux. */
function vttSignature(array $p): array
{
    $n = vttNouvelle($p);
    return [$n['nom'], $n['nomNl'], $n['photo'], $n['reponse'], $n['choix'], $n['min'], $n['max'], $n['unite'],
        $n['reponse'] !== 'aucune' && $n['reponse'] !== 'texte' && $n['score'], $n['poids']];
}

/**
 * Décision de Sam, 10/12/2026 : les 4 points d'Ouverture / lancement ont chacun leur référence (leur propre tâche ; l'historique
 * de `tenues`, `prix`, `obligatoires`, `materiel` ne les suit pas), et « Client mystère » est son propre module, `mystere`
 * (sa sous-catégorie, « Client mystère » ; la Régulière garde `msp`, « Mystery shopper »). Le nom du module : VT_MODULES_PROPRES.
 */
const VTT_RESOLUTIONS = [
    'refs' => ['ouverture' => ['tenues' => 'tenues_ouverture', 'prix' => 'prix_ouverture', 'obligatoires' => 'obligatoires_ouverture', 'materiel' => 'materiel_ouverture']],
    'modules' => ['msp' => ['msp' => 'mystere']],
];

/** Les champs qui diffèrent entre deux points (noms lisibles, pour l'essai). */
function vttDifferences(array $a, array $b): array
{
    $noms = ['libellé', 'néerlandais', 'photo', 'réponse', 'choix', 'min', 'max', 'unité', 'score', 'poids'];
    $sa = vttSignature($a); $sb = vttSignature($b);
    $out = [];
    foreach ($noms as $i => $n) { if ($sa[$i] !== $sb[$i]) { $out[] = $n; } }
    return $out;
}

/** Les lignes de con_controle déjà inscrites, par référence : [ref => [taskId, visiteSeule]] (table absente : aucune ; l'essai ne la crée pas). */
function vttInscrites(): array
{
    try { $rows = Db::rows('SELECT ref, tfb_task_id, visite_seule FROM con_controle'); } catch (PDOException $e) { return []; }
    $out = [];
    foreach ($rows as $r) { $out[(string) $r['ref']] = [(int) $r['tfb_task_id'], (int) $r['visite_seule'] === 1]; }
    return $out;
}

/**
 * Le plan du passage, sans réseau (con_controle est lu pour les références déjà inscrites) : pour chaque type non
 * dynamique sans formulaire, ses `controles` pour vtEcrireFormulaire, dans l'ordre de ses points. Rend
 *   types      [['code','nom','checklist' => numéro TF Buddy ou null,'taches' => n,'controles' => […]]]  (à écrire)
 *   passes     [nom]  (ont déjà leur formulaire)        dynamiques [nom]        vides [nom]  (sans point)
 *   aCreer     [ref => ['module' => code, 'nom' => libellé]]  (une tâche de visite par référence nouvelle)
 *   existantes [ref => taskId]  (tâches de visite déjà créées)   magasin [ref => taskId]  (tâches du magasin reprises)
 *   modules    [code => nom]  (les sous-catégories des tâches à créer, dans l'ordre)
 *   conflits   (rien n'est fusionné en silence : tant qu'il y en a, --appliquer refuse) :
 *              ['genre' => 'reference', 'ref', 'points' => [['type','module','libelle','photo','reponse']…], 'differe' => [champ…]]
 *              — une référence dont les points diffèrent (libellé, néerlandais, photo, réponse, choix, bornes, unité, score, poids),
 *              d'un type à l'autre ou dans un même type ;
 *              ['genre' => 'module', 'code', 'noms' => [['type','nom']…]] — un code de module qui porte deux noms (une
 *              sous-catégorie par code : un seul nom survivrait).
 *   erreurs    [message]  (un code de module illisible : rien n'est tronqué, le passage ne part pas)
 * $resolutions (rien par défaut ; le script passe VTT_RESOLUTIONS, la décision de Sam du 10/12/2026) : ['refs' => [codeType => [ref => autreRef]],
 * 'modules' => [codeType => [codeModule => autreCode]]] — donne au point d'un type sa propre référence (une tâche à lui ; son
 * historique repart de cette référence), ou au module d'un type son propre code (sa sous-catégorie, sous le nom du module de ce type).
 */
function vttPlan(array $types, array $resolutions = []): array
{
    $plan = ['types' => [], 'passes' => [], 'dynamiques' => [], 'vides' => [], 'aCreer' => [], 'existantes' => [], 'magasin' => [],
        'modules' => [], 'conflits' => [], 'erreurs' => []];
    $inscrites = vttInscrites();
    $occ = [];      // ref => [['type','module','point']…], toutes les occurrences
    $nomsMod = [];  // code => [nom du type => nom du module]
    $voulus = [];
    $planifies = [];
    foreach ($types as $t) {
        $nom = (string) ($t['nom'] ?? $t['code'] ?? '');
        $tc = (string) ($t['code'] ?? '');
        if (!empty($t['dynamique'])) { $plan['dynamiques'][] = $nom; continue; }
        if (($t['formulaire'] ?? []) !== []) { $plan['passes'][] = $nom; continue; }
        $lignes = [];
        foreach (is_array($t['checklist'] ?? null) ? $t['checklist'] : [] as $m) {
            $code = (string) ($resolutions['modules'][$tc][(string) ($m['id'] ?? '')] ?? $m['id'] ?? '');
            if (preg_match('/^[a-z0-9_]{1,12}$/', $code) !== 1) {
                $plan['erreurs'][] = $nom . ' : code de module illisible ou trop long (12 caractères au plus) : « ' . mb_substr($code, 0, 40) . ' »';
                continue;
            }
            $nomModule = (string) ($m['nom'] ?? $code);
            $voulus[$code] ??= $nomModule;
            $nomsMod[$code][$nom] ??= $nomModule;
            foreach (is_array($m['points'] ?? null) ? $m['points'] : [] as $p) {
                $ref = (string) ($resolutions['refs'][$tc][(string) ($p['ref'] ?? '')] ?? $p['ref'] ?? '');
                if (preg_match('/^[\w-]{1,60}$/', $ref) !== 1 || trim((string) ($p['libelle'] ?? '')) === '') {
                    $plan['erreurs'][] = $nom . ' : point illisible (référence « ' . mb_substr($ref, 0, 60) . ' »)';
                    continue;
                }
                $occ[$ref][] = ['type' => $nom, 'module' => $code, 'point' => $p];
                $lignes[] = [$ref, $code, $nomModule];
            }
        }
        $planifies[] = [$t, $nom, $lignes];
    }

    // Les conflits : une référence aux points différents, un code de module à deux noms.
    foreach ($occ as $ref => $l) {
        $differe = [];
        foreach (array_slice($l, 1) as $o) { $differe = array_merge($differe, vttDifferences($l[0]['point'], $o['point'])); }
        if ($differe === []) { continue; }
        $plan['conflits'][] = ['genre' => 'reference', 'ref' => (string) $ref, 'differe' => array_values(array_unique($differe)),
            'points' => array_map(static fn (array $o): array => ['type' => $o['type'], 'module' => $o['module'], 'libelle' => (string) $o['point']['libelle'],
                'photo' => vttPhoto($o['point']), 'reponse' => (string) ($o['point']['type'] ?? 'etat')], $l)];
    }
    foreach ($nomsMod as $code => $l) {
        if (count(array_unique($l)) > 1) {
            $plan['conflits'][] = ['genre' => 'module', 'code' => (string) $code, 'noms' => array_map(static fn ($t, $n): array => ['type' => (string) $t, 'nom' => $n], array_keys($l), $l)];
        }
    }

    foreach ($planifies as [$t, $nom, $lignes]) {
        $controles = []; $vus = [];
        foreach ($lignes as [$ref, $code, $nomModule]) {
            if (isset($vus[$ref])) { continue; }   // un doublon égal dans un même type : une seule ligne (différent : conflit ci-dessus)
            $vus[$ref] = true;
            if (isset($inscrites[$ref])) { $plan[$inscrites[$ref][1] ? 'existantes' : 'magasin'][$ref] = $inscrites[$ref][0]; }
            elseif (!isset($plan['aCreer'][$ref])) { $plan['aCreer'][$ref] = ['module' => $code, 'nom' => (string) $occ[$ref][0]['point']['libelle']]; $plan['modules'][$code] = true; }
            // Une tâche déjà inscrite se donne par son numéro ; une nouvelle, par la définition de sa référence (la même dans
            // chaque type), rangée sous le module de ce type.
            $deja = $plan['existantes'][$ref] ?? $plan['magasin'][$ref] ?? null;
            $controles[] = ['tache' => $deja, 'module' => $code, 'moduleNom' => $nomModule,
                'nouvelle' => $deja === null ? vttNouvelle(['ref' => $ref] + $occ[$ref][0]['point']) : null];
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

/** Les conflits, une ligne chacun : par type, le libellé, la photo et la réponse d'une référence ; le nom d'un module. */
function vttConflitsLignes(array $conflits): array
{
    $l = [];
    foreach ($conflits as $c) {
        if ($c['genre'] === 'reference') {
            $l[] = '  Référence « ' . $c['ref'] . ' » (diffère : ' . implode(', ', $c['differe']) . ') — ' . implode(' ; ', array_map(static fn (array $p): string
                => $p['type'] . ' : « ' . $p['libelle'] . ' », photo ' . $p['photo'] . ', réponse ' . (VI_TYPES_REPONSE[$p['reponse']]['fr'] ?? $p['reponse']), $c['points']));
        } else {
            $l[] = '  Module « ' . $c['code'] . ' » — ' . implode(' ; ', array_map(static fn (array $n): string => $n['type'] . ' : « ' . $n['nom'] . ' »', $c['noms']));
        }
    }
    return $l;
}

/** Les noms courts des conflits (« materiel, module msp »). */
function vttConflitsNoms(array $conflits): string
{
    return implode(', ', array_map(static fn (array $c): string => $c['genre'] === 'reference' ? $c['ref'] : 'module ' . $c['code'], $conflits));
}

/** Les lignes de l'essai (la forme de consultant/docs/maquettes/types-visite/lot2/apres-essai.png) ; null si TF Buddy refuse la lecture. */
function vttEssaiLignes(array $plan): ?array
{
    $s = vttStructureLue($plan['modules']);
    if ($s['erreur'] !== null) { return null; }
    $porte = vtEcrituresOuvertes();
    $l = ['Essai — rien n\'est écrit dans TF Buddy ni dans le cockpit.',
        $porte !== null ? 'Écritures dans TF Buddy : ouvertes (la porte a conclu le ' . $porte['le'] . ').'
            : 'Écritures dans TF Buddy : fermées (la porte n\'a pas conclu « invisible ») ; ECRIRE refusera.', ''];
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
        $l[] = '';
        $l[] = 'Conflits à trancher avant d\'écrire : ' . count($plan['conflits']) . ' (rien n\'est fusionné)';
        array_push($l, ...vttConflitsLignes($plan['conflits']));
    }
    $l[] = '';
    $l[] = $plan['types'] === [] ? 'Rien à écrire.' : ($plan['conflits'] !== [] ? 'ECRIRE refusera tant que ces conflits ne sont pas tranchés.'
        : 'Pour écrire : relancer l\'action avec action = ECRIRE.');
    return $l;
}

/**
 * Le script : essai (défaut) ou écriture (--appliquer), type par type, arrêt au premier refus ; l'écriture refuse tant
 * qu'il reste un conflit, sans rien écrire. $dire reçoit chaque ligne du résumé. Rend le code de sortie (0, 1, 2).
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
            $ok = @file_put_contents($rapportFichier, json_encode($rapport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $dire($ok === false ? 'rapport : écriture impossible (' . $rapportFichier . ')' : 'rapport : ' . $rapportFichier);
        }
        return $code;
    };
    if (!PanelApi::configured()) { $dire('Compte TF Buddy du cockpit non configuré : rien n\'est lu ni écrit.'); return $finir(2); }
    // La porte : tant que l'essai sur l'environnement de test n'a pas conclu « invisible », rien ne s'écrit (vtEcrituresOuvertes).
    if ($appliquer && vtEcrituresOuvertes() === null) { $dire(VT_FERME); return $finir(2); }

    $plan = vttPlan(vcTypes(), VTT_RESOLUTIONS);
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
    if ($plan['conflits'] !== []) {
        $dire('Rien n\'est écrit : conflits à trancher : ' . vttConflitsNoms($plan['conflits']) . ' (le détail : action = essai).');
        return $finir(2);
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
            // Le détail (opérations) va au rapport ; à l'écran, le code de la réponse et la raison (noms de tâches, numéros : rien de secret).
            $refus = array_values(array_filter($r['operations'], static fn (array $o): bool => empty($o['ok'])));
            $dire('Checklist ' . $nomCl . ' : refusée (' . ($refus !== [] ? 'TF Buddy, HTTP ' . $refus[0]['code'] : 'cockpit, ' . $r['statut']) . ') — détail au rapport.');
            if (is_string($r['erreur'] ?? null) && $r['erreur'] !== '') { $dire('  raison : ' . $r['erreur']); }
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
