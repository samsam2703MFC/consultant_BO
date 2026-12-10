<?php
declare(strict_types=1);

/**
 * Les formulaires de visite dans TF Buddy (10/12/2026, lot 2 des visites ; plan
 * docs/superpowers/plans/2026-12-10-visites-lot2-formulaires-tfbuddy.md, conception §5.2).
 *
 * Le formulaire d'un type de visite est une checklist TF Buddy « Visite · <type> » ; ses points sont des tâches TF Buddy.
 * Le cockpit garde, par tâche, ce que TF Buddy n'a pas, dans `con_controle` : la façon d'y répondre, le score, la photo
 * facultative, la référence du point (celle d'avant le passage reste : l'historique d'un magasin compare par elle).
 *
 * Ce fichier lit : les tâches de TF Buddy (`GET /tasks`, `GET /tasks/name-aliases`), par PanelApi seulement, gardées un
 * jour dans le réglage `visitesTfbTaches` ; seule vtTaches() appelle le réseau. vcTypes(), viChecklist() et la tablette
 * résolvent les points par le cache (vtTachesCache) : TF Buddy lent ou injoignable ne bloque aucun écran.
 */

/** La photo d'un contrôle : aucune, facultative, obligatoire (une tâche qui demande la photo ne descend pas sous obligatoire). */
const VT_PHOTOS = ['aucune', 'facultative', 'obligatoire'];

/* --- schéma ------------------------------------------------------------------ */

function ensureVisitesTfb(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    Db::exec('CREATE TABLE IF NOT EXISTS con_controle (
        tfb_task_id INT NOT NULL PRIMARY KEY,
        ref VARCHAR(60) NOT NULL,
        module VARCHAR(60) NOT NULL,
        photo VARCHAR(12) NOT NULL DEFAULT \'aucune\',
        reponse VARCHAR(10) NOT NULL DEFAULT \'etat\',
        choix TEXT NULL,
        min DECIMAL(12,3) NULL,
        max DECIMAL(12,3) NULL,
        unite VARCHAR(12) NULL,
        score TINYINT NOT NULL DEFAULT 1,
        poids TINYINT NOT NULL DEFAULT 1,
        visite_seule TINYINT NOT NULL DEFAULT 0,
        nom VARCHAR(190) NOT NULL DEFAULT \'\',
        nom_nl VARCHAR(190) NULL,
        modifie_le DATETIME NOT NULL,
        par VARCHAR(120) NOT NULL DEFAULT \'\',
        UNIQUE KEY u_ref (ref)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

/* --- les tâches de TF Buddy (la seule lecture réseau) ------------------------- */

/** Une liste du panel, toutes ses pages (30 au plus, comme tkLireListe) ; null si la première est refusée. */
function vtLireListe(string $path): ?array
{
    $r = PanelApi::requete('GET', $path);
    if ((int) $r['code'] < 200 || (int) $r['code'] >= 300) { return null; }
    $corps = is_array($r['data']) ? $r['data'] : [];
    $items = PanelApi::liste($corps);
    $meta = is_array($corps['meta'] ?? null) ? $corps['meta'] : (is_array($corps['pagination'] ?? null) ? $corps['pagination'] : $corps);
    $derniere = (int) ($meta['last_page'] ?? $meta['total_pages'] ?? $meta['pages'] ?? 1);
    for ($p = 2; $p <= min($derniere, 30); $p++) {
        $r2 = PanelApi::requete('GET', $path . (str_contains($path, '?') ? '&' : '?') . 'page=' . $p);
        if ((int) $r2['code'] < 200 || (int) $r2['code'] >= 300) { break; }
        $suite = PanelApi::liste(is_array($r2['data']) ? $r2['data'] : []);
        if ($suite === []) { break; }
        $items = array_merge($items, $suite);
    }
    return $items;
}

/**
 * Le néerlandais des noms de tâches : [taskId => nom]. Forme des alias du panel (vue sur les gammes saisonnières,
 * shared/src/endpoints.php) : fk_id, lang_code, base_value, alias_value, effective_value. Seule une traduction saisie
 * compte (`effective_value` retombe sur le français). Refusé : rien.
 */
function vtAliasesNl(): array
{
    $l = vtLireListe('/tasks/name-aliases');
    $out = [];
    foreach ($l ?? [] as $a) {
        $id = 0;
        foreach (['fk_id', 'task_id', 'id_task', 'id'] as $k) { if (isset($a[$k]) && is_numeric($a[$k])) { $id = (int) $a[$k]; break; } }
        $lang = '';
        foreach (['lang_code', 'lang', 'language', 'locale'] as $k) { if (!empty($a[$k]) && is_string($a[$k])) { $lang = strtolower(trim($a[$k])); break; } }
        if ($id <= 0 || $lang !== 'nl') { continue; }
        foreach (['alias_value', 'translation', 'alias', 'value', 'text'] as $k) {
            if (!empty($a[$k]) && is_string($a[$k]) && trim($a[$k]) !== '') { $out[$id] = mb_substr(trim($a[$k]), 0, 190); break; }
        }
    }
    return $out;
}

/** Une tâche du panel telle que le cache la garde. */
function vtTacheNorm(array $t, ?string $nl): array
{
    $actif = true;
    foreach (['is_active', 'active', 'enabled'] as $k) {
        if (array_key_exists($k, $t)) { $actif = in_array($t[$k], [true, 1, '1', 'true', 'oui'], true); break; }
    }
    $sc = $t['subcategory'] ?? null;
    $sous = is_array($sc) ? ($sc['name'] ?? '') : ($t['subcategory_name'] ?? $t['base_subcategory_name'] ?? (is_string($sc) ? $sc : ''));
    $freq = $t['frequency'] ?? null;
    return ['id' => (int) ($t['id'] ?? $t['task_id'] ?? 0), 'nom' => mb_substr(trim((string) ($t['name'] ?? $t['base_name'] ?? '')), 0, 190),
        'nomNl' => $nl, 'photoRequise' => in_array($t['requires_photo'] ?? 0, [true, 1, '1', 'true'], true), 'actif' => $actif,
        'sousCategorie' => trim((string) $sous), 'frequence' => is_scalar($freq) && trim((string) $freq) !== '' ? trim((string) $freq) : null];
}

/** Le cache des tâches, sans réseau : [taskId => tâche], vide s'il n'a jamais été lu. */
function vtTachesCache(): array
{
    $c = setting('visitesTfbTaches', null);
    $out = [];
    foreach (is_array($c) && is_array($c['taches'] ?? null) ? $c['taches'] : [] as $t) {
        if (is_array($t) && (int) ($t['id'] ?? 0) > 0) { $out[(int) $t['id']] = $t; }
    }
    return $out;
}

/**
 * Les tâches de TF Buddy : [taskId => ['id','nom','nomNl','photoRequise','actif','sousCategorie','frequence']], lues par
 * GET /tasks et GET /tasks/name-aliases, gardées un jour dans `visitesTfbTaches` ; $relire force la lecture. Une lecture
 * refusée rend le cache tel quel.
 */
function vtTaches(bool $relire = false): array
{
    $c = setting('visitesTfbTaches', null);
    $lu = is_array($c) && is_string($c['lu'] ?? null) ? strtotime($c['lu']) : false;
    if (!$relire && $lu !== false && $lu > time() - 86400) { return vtTachesCache(); }
    $liste = vtLireListe('/tasks');
    if ($liste === null) { return vtTachesCache(); }
    $nl = vtAliasesNl();
    $taches = [];
    foreach ($liste as $t) {
        $id = (int) ($t['id'] ?? $t['task_id'] ?? 0);
        if ($id > 0) { $taches[$id] = vtTacheNorm($t, $nl[$id] ?? null); }
    }
    viSettingSet('visitesTfbTaches', ['lu' => date('Y-m-d H:i:s'), 'taches' => $taches]);
    return $taches;
}

/* --- ce que le cockpit garde par tâche ---------------------------------------- */

/** Une ligne de con_controle, normalisée. */
function vtControleLigne(array $r): array
{
    $choix = is_string($r['choix'] ?? null) ? json_decode($r['choix'], true) : null;
    return ['tfb' => (int) $r['tfb_task_id'], 'ref' => (string) $r['ref'], 'module' => (string) $r['module'],
        'photo' => in_array($r['photo'] ?? null, VT_PHOTOS, true) ? (string) $r['photo'] : 'aucune',
        'reponse' => (string) ($r['reponse'] ?? '') === 'aucune' || isset(VI_TYPES_REPONSE[(string) ($r['reponse'] ?? '')]) ? (string) $r['reponse'] : 'etat',
        'choix' => is_array($choix) ? $choix : [], 'min' => is_numeric($r['min'] ?? null) ? (float) $r['min'] : null,
        'max' => is_numeric($r['max'] ?? null) ? (float) $r['max'] : null, 'unite' => ($r['unite'] ?? null) !== null && $r['unite'] !== '' ? (string) $r['unite'] : null,
        'score' => (bool) (int) ($r['score'] ?? 1), 'poids' => (int) ($r['poids'] ?? 1), 'visiteSeule' => (bool) (int) ($r['visite_seule'] ?? 0),
        'nom' => (string) ($r['nom'] ?? ''), 'nomNl' => ($r['nom_nl'] ?? null) !== null && $r['nom_nl'] !== '' ? (string) $r['nom_nl'] : null,
        'modifieLe' => $r['modifie_le'] ?? null, 'par' => (string) ($r['par'] ?? '')];
}

/** Le réglage du cockpit pour une tâche TF Buddy, ou null. */
function vtControle(int $taskId): ?array
{
    ensureVisitesTfb();
    $r = Db::row('SELECT * FROM con_controle WHERE tfb_task_id = ?', [$taskId]);
    return $r === null ? null : vtControleLigne($r);
}

/** Les réglages de plusieurs tâches, en une requête : [taskId => ligne]. */
function vtControles(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0)));
    if ($ids === []) { return []; }
    ensureVisitesTfb();
    $out = [];
    foreach (Db::rows('SELECT * FROM con_controle WHERE tfb_task_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $r) {
        $out[(int) $r['tfb_task_id']] = vtControleLigne($r);
    }
    return $out;
}

/* --- un point, une checklist --------------------------------------------------- */

/** Une ligne du formulaire d'un type : ['tache' => int, 'module' => code, 'nom' => le nom lu à l'écriture], ou null. */
function vtFormulaireLigne(mixed $l): ?array
{
    if (!is_array($l) || (int) ($l['tache'] ?? 0) <= 0) { return null; }
    $module = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($l['module'] ?? '')));
    if ($module === '' || mb_strlen($module) > 12) { return null; }
    return ['tache' => (int) $l['tache'], 'module' => $module, 'nom' => mb_substr(trim((string) ($l['nom'] ?? '')), 0, 190)];
}

/** Le formulaire d'un type, nettoyé (une tâche n'y est qu'une fois). */
function vtFormulaireNormalise(mixed $f): array
{
    $out = []; $vus = [];
    foreach (is_array($f) ? $f : [] as $l) {
        $x = vtFormulaireLigne($l);
        if ($x === null || isset($vus[$x['tache']])) { continue; }
        $vus[$x['tache']] = true;
        $out[] = $x;
    }
    return $out;
}

/** Le point d'une ligne du formulaire, d'après le cache des tâches et la ligne de con_controle (null : pas de ligne). */
function vtPointResolu(array $ligne, ?array $c, array $taches): array
{
    $id = (int) ($ligne['tache'] ?? 0);
    $t = $taches[$id] ?? null;
    $introuvable = $t === null || empty($t['actif']);
    $photoRequise = $t !== null && !empty($t['photoRequise']);
    $garde = trim((string) ($c['nom'] ?? '')) !== '' ? (string) $c['nom'] : trim((string) ($ligne['nom'] ?? ''));
    $libelle = $t !== null && trim((string) ($t['nom'] ?? '')) !== '' ? (string) $t['nom'] : ($garde !== '' ? $garde : 'Tâche n° ' . $id);
    $nl = $t !== null && !empty($t['nomNl']) ? (string) $t['nomNl'] : (string) ($c['nomNl'] ?? '');
    // Sans ligne con_controle (un trou : les écritures du lot 2 la posent toujours) : sans réponse, la photo de la tâche.
    $photo = $c['photo'] ?? ($photoRequise ? 'obligatoire' : 'aucune');
    if ($photoRequise) { $photo = 'obligatoire'; }
    $brut = ['ref' => $c !== null ? $c['ref'] : 't' . $id, 'libelle' => $libelle, 'libelle_nl' => $nl, 'photo' => $photo !== 'aucune',
        'type' => $c['reponse'] ?? 'aucune', 'choix' => $c['choix'] ?? [], 'min' => $c['min'] ?? null, 'max' => $c['max'] ?? null,
        'unite' => $c['unite'] ?? null, 'score' => $c['score'] ?? false, 'poids' => $c['poids'] ?? 1];
    $p = viPointNormalise($brut) ?? ['ref' => 't' . $id, 'libelle' => $libelle, 'photo' => $photo !== 'aucune', 'pct' => false, 'type' => 'aucune', 'score' => false, 'poids' => 1];
    $p['photoExigee'] = $photo === 'obligatoire';
    $p['tfb'] = $id;
    $p['introuvable'] = $introuvable;
    return $p;
}

/**
 * Un point au format viPointNormalise, résolu sans réseau : `ref` = con_controle.ref ; libellés : le nom TF Buddy du
 * cache, sinon le nom gardé ; `photo` (photo ≠ aucune), `photoExigee` (obligatoire), `type` (la réponse) ; `tfb` (le
 * numéro de la tâche) et `introuvable` (absente du cache ou désactivée).
 */
function vtPoint(array $ligneFormulaire): array
{
    $id = (int) ($ligneFormulaire['tache'] ?? 0);
    return vtPointResolu($ligneFormulaire, $id > 0 ? vtControle($id) : null, vtTachesCache());
}

/** Le nom d'un module : celui des checklists livrées, sinon son code lisible. */
function vtModuleNom(string $code): string
{
    static $noms = null;
    if ($noms === null) {
        $noms = [];
        $listes = [viChecklistDefaut()];
        if (function_exists('vcTypesDefaut')) { foreach (vcTypesDefaut() as $t) { $listes[] = is_array($t['checklist'] ?? null) ? $t['checklist'] : []; } }
        foreach ($listes as $cl) { foreach ($cl as $m) { if (is_array($m) && isset($m['id'], $m['nom']) && !isset($noms[$m['id']])) { $noms[(string) $m['id']] = (string) $m['nom']; } } }
    }
    return $noms[$code] ?? mb_convert_case(str_replace('_', ' ', $code), MB_CASE_TITLE);
}

/** La checklist d'un formulaire : ses modules dans l'ordre d'apparition (`id` = code du module), leurs points résolus. */
function vtChecklist(array $formulaire): array
{
    $lignes = vtFormulaireNormalise($formulaire);
    $controles = vtControles(array_column($lignes, 'tache'));
    $taches = vtTachesCache();
    $mods = [];
    foreach ($lignes as $l) {
        $mods[$l['module']] ??= ['id' => $l['module'], 'nom' => vtModuleNom($l['module']), 'points' => []];
        $mods[$l['module']]['points'][] = vtPointResolu($l, $controles[$l['tache']] ?? null, $taches);
    }
    return viAvecNl(array_values($mods));
}
