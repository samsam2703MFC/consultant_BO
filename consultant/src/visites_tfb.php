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
 *
 * Il écrit (Task 3, vtEcrireFormulaire, route PUT /visites/types/{code}/formulaire, siège seul) : la structure « Visites »,
 * les tâches propres aux visites et leur néerlandais, la checklist « Visite · <type> » et ses lignes. Une tâche que le magasin
 * fait déjà n'est jamais modifiée ; un PATCH de tâche part avec tous ses champs relus (vtPatchTache).
 *
 * Rien ne s'écrit chez TF Buddy tant que la porte (consultant/bin/visites_tfb_test.php) n'a pas conclu « invisible pour les
 * employés » : vtEcrituresOuvertes(), vérifiée à l'entrée de chaque route qui écrit (409 VT_FERME) et dans vtEcrire.
 */

/** La photo d'un contrôle : aucune, facultative, obligatoire (une tâche qui demande la photo ne descend pas sous obligatoire). */
const VT_PHOTOS = ['aucune', 'facultative', 'obligatoire'];
/**
 * Le code HTTP d'un refus de TF Buddy (ou d'un état relu qui n'est pas celui demandé) dans les routes des formulaires et des
 * contrôles : 424 (Failed Dependency), pas 502 — le client du cockpit (api.js) rejoue une fois tout PUT qui reçoit 502, 503 ou
 * 504 (une passerelle en panne), et un refus de TF Buddy partait donc deux fois (revue de la Task 5, 10/12/2026).
 */
const VT_REFUS_TFB = 424;
/** Le réglage des noms des modules créés à l'écran (« + Module ») : [code => nom tel que tapé, accents compris]. */
const VT_MODULES_REGLAGE = 'visitesTfbModules';
/**
 * Le réglage qui ouvre les écritures dans TF Buddy (revue finale du lot 2, 10/12/2026) : {le, base, resume}, posé par la seule
 * porte (consultant/bin/visites_tfb_test.php) quand l'essai sur l'environnement de test conclut « invisible pour les employés »
 * (sa sortie 0). Tant qu'il manque, rien ne s'écrit chez TF Buddy : les routes qui écrivent rendent 409 VT_FERME, sans rien
 * écrire non plus dans le cockpit ; les lectures restent ouvertes.
 */
const VT_OUVERT_REGLAGE = 'visitesTfbOuvert';
/** Le refus d'une écriture dans TF Buddy tant que la porte n'a pas conclu. */
const VT_FERME = 'Écritures dans TF Buddy fermées : l\'essai sur l\'environnement de test n\'a pas encore conclu.';
/** Le code HTTP de ce refus. */
const VT_FERME_STATUT = 409;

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

/* --- la porte : écritures dans TF Buddy ouvertes ou fermées -------------------- */

/**
 * Les écritures dans TF Buddy sont-elles ouvertes ? Le réglage VT_OUVERT_REGLAGE tel que la porte l'a posé ({le, base,
 * resume}), ou null : fermées. Une valeur sans date lisible vaut fermé. Relu à chaque appel (aucun cache) : une écriture
 * ne part jamais sur un état d'avant.
 */
function vtEcrituresOuvertes(): ?array
{
    $o = setting(VT_OUVERT_REGLAGE, null);
    if (!is_array($o) || !is_string($o['le'] ?? null) || strtotime($o['le']) === false) { return null; }
    return ['le' => $o['le'], 'base' => (string) ($o['base'] ?? ''), 'resume' => (string) ($o['resume'] ?? '')];
}

/** Le refus d'une route qui écrirait dans TF Buddy tant que la porte n'a pas conclu : 409 VT_FERME, rien d'écrit. */
function vtFermeRefus(): array
{
    http_response_code(VT_FERME_STATUT);
    return ['error' => VT_FERME, 'statut' => VT_FERME_STATUT, 'operations' => []];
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
 * compte (`effective_value` retombe sur le français). Refusé : null (vtTaches garde alors les noms du cache).
 */
function vtAliasesNl(): ?array
{
    $l = vtLireListe('/tasks/name-aliases');
    if ($l === null) { return null; }
    $out = [];
    foreach ($l as $a) {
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

/**
 * Le cache des tâches, sans réseau : [taskId => tâche], vide s'il n'a jamais été lu. Gardé pour la requête (un écran le lit
 * une fois par point) ; vtTaches() l'oublie dès qu'il réécrit le cache, $oublier aussi (rend alors []).
 */
function vtTachesCache(bool $oublier = false): array
{
    static $memo = null;
    if ($oublier) { $memo = null; return []; }
    if ($memo !== null) { return $memo; }
    $c = setting('visitesTfbTaches', null);
    $out = [];
    foreach (is_array($c) && is_array($c['taches'] ?? null) ? $c['taches'] : [] as $t) {
        if (is_array($t) && (int) ($t['id'] ?? 0) > 0) { $out[(int) $t['id']] = $t; }
    }
    return $memo = $out;
}

/** Vrai si le cache des tâches a été relu de TF Buddy il y a moins de $secondes (son `lu`, posé par vtTaches). */
function vtTachesLuDepuis(int $secondes): bool
{
    $c = setting('visitesTfbTaches', null);
    $lu = is_array($c) && is_string($c['lu'] ?? null) ? strtotime($c['lu']) : false;
    return $lu !== false && $lu > time() - $secondes;
}

/**
 * Les tâches de TF Buddy : [taskId => ['id','nom','nomNl','photoRequise','actif','sousCategorie','frequence']], lues par
 * GET /tasks et GET /tasks/name-aliases, gardées un jour dans `visitesTfbTaches` ; $relire force la lecture. Une lecture
 * refusée rend le cache tel quel ; une liste vide quand le cache ne l'était pas aussi (TF Buddy n'a pas perdu toutes ses
 * tâches : une réponse vide est un incident) ; les alias refusés gardent les noms néerlandais du cache.
 */
function vtTaches(bool $relire = false): array
{
    if (!$relire && vtTachesLuDepuis(86400)) { return vtTachesCache(); }
    $liste = vtLireListe('/tasks');
    if ($liste === null) { return vtTachesCache(); }
    $avant = vtTachesCache();
    if ($liste === [] && $avant !== []) { return $avant; }
    $nl = vtAliasesNl();
    $taches = [];
    foreach ($liste as $t) {
        $id = (int) ($t['id'] ?? $t['task_id'] ?? 0);
        if ($id > 0) { $taches[$id] = vtTacheNorm($t, $nl === null ? ($avant[$id]['nomNl'] ?? null) : ($nl[$id] ?? null)); }
    }
    viSettingSet('visitesTfbTaches', ['lu' => date('Y-m-d H:i:s'), 'taches' => $taches]);
    vtTachesCache(true);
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

/**
 * Ce que TF Buddy dit d'une tâche l'emporte sur ce que con_controle en garde (18/12/2026, Sam : « 100 % TF Buddy », lot A de
 * consultant/docs/visites-100-tfbuddy.md) : son nom (GET /tasks), son néerlandais (name-aliases) et, pour une tâche de visite,
 * son module = sa sous-catégorie, quand elle porte le nom d'un module connu. con_controle ne sert plus que de repli (TF Buddy
 * pas encore lu) et pour ce que TF Buddy ne sait pas garder (réponse, score, poids, photo facultative). $t : la tâche du cache.
 */
function vtControleSelonTfb(array $c, ?array $t): array
{
    if ($t === null) { return $c; }
    if (trim((string) ($t['nom'] ?? '')) !== '') { $c['nom'] = (string) $t['nom']; }
    if (!empty($t['nomNl'])) { $c['nomNl'] = (string) $t['nomNl']; }
    $sous = trim((string) ($t['sousCategorie'] ?? ''));
    if ($c['visiteSeule'] && $sous !== '' && !($c['module'] !== '' && (vtMemeNom(vtModuleNom($c['module']), $sous) || vtNorme(vtModuleNom($c['module'])) === vtNorme($sous)))) {
        $m = vtModuleDeNom($sous);
        if ($m !== '' && isset((vtModulesNoms() + vtModulesGardes())[$m])) { $c['module'] = $m; }
    }
    return $c;
}

/** Le réglage du cockpit pour une tâche TF Buddy, ou null ; nom, néerlandais et module selon TF Buddy (vtControleSelonTfb). */
function vtControle(int $taskId): ?array
{
    ensureVisitesTfb();
    $r = Db::row('SELECT * FROM con_controle WHERE tfb_task_id = ?', [$taskId]);
    return $r === null ? null : vtControleSelonTfb(vtControleLigne($r), vtTachesCache()[$taskId] ?? null);
}

/** Les réglages de plusieurs tâches, en une requête : [taskId => ligne]. */
function vtControles(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0)));
    if ($ids === []) { return []; }
    ensureVisitesTfb();
    $out = [];
    foreach (Db::rows('SELECT * FROM con_controle WHERE tfb_task_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $r) {
        $out[(int) $r['tfb_task_id']] = vtControleSelonTfb(vtControleLigne($r), vtTachesCache()[(int) $r['tfb_task_id']] ?? null);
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

/**
 * Les modules à eux, nés d'une décision (10/12/2026) : « Client mystère » n'est plus le module `msp` (« Mystery shopper » de la
 * Régulière) mais `mystere`. Nom français ici, néerlandais dans VI_NL_MODULES. Les checklists livrées gardent leur code `msp`.
 */
const VT_MODULES_PROPRES = ['mystere' => 'Client mystère'];

/** Les noms des modules des checklists livrées : [code => nom]. */
function vtModulesNoms(): array
{
    static $noms = null;
    if ($noms === null) {
        $noms = [];
        $listes = [viChecklistDefaut()];
        if (function_exists('vcTypesDefaut')) { foreach (vcTypesDefaut() as $t) { $listes[] = is_array($t['checklist'] ?? null) ? $t['checklist'] : []; } }
        foreach ($listes as $cl) { foreach ($cl as $m) { if (is_array($m) && isset($m['id'], $m['nom']) && !isset($noms[$m['id']])) { $noms[(string) $m['id']] = (string) $m['nom']; } } }
        $noms += VT_MODULES_PROPRES;
    }
    return $noms;
}

/** Les noms gardés des modules créés à l'écran : [code => nom] (le réglage VT_MODULES_REGLAGE, relu à chaque appel). */
function vtModulesGardes(): array
{
    $g = setting(VT_MODULES_REGLAGE, []);
    $out = [];
    foreach (is_array($g) ? $g : [] as $code => $nom) { if (is_string($nom) && trim($nom) !== '' && vtModuleCode($code) === (string) $code) { $out[(string) $code] = trim($nom); } }
    return $out;
}

/**
 * Garde le nom d'un module créé à l'écran (« Propreté » pour `proprete`), seulement APRÈS que TF Buddy l'a pris : le nom de
 * la sous-catégorie trouvée ou créée par vtStructure, ou relue (celui que TF Buddy a), jamais un nom tapé que TF Buddy n'a pas
 * (le PUT d'un contrôle n'en garde aucun, revue de la Task 5, fix 3). Une demande refusée ne garde rien : une relance avec le nom corrigé crée la sous-catégorie sous ce
 * nom (revue de la Task 5, 10/12/2026). Un module livré garde son nom ; un module déjà nommé aussi (sa sous-catégorie porte
 * ce nom chez TF Buddy). Un seul nom par code : une sous-catégorie par module.
 */
function vtModuleNomGarder(string $code, ?string $nom): void
{
    $nom = mb_substr(trim((string) $nom), 0, 60);
    if ($nom === '' || vtModuleCode($code) !== $code || isset(vtModulesNoms()[$code])) { return; }
    $g = vtModulesGardes();
    if (isset($g[$code])) { return; }
    $g[$code] = $nom;
    viSettingSet(VT_MODULES_REGLAGE, $g);
}

/** Le nom d'un module : celui des checklists livrées, sinon celui gardé à sa création à l'écran, sinon son code lisible. */
function vtModuleNom(string $code): string
{
    return vtModulesNoms()[$code] ?? vtModulesGardes()[$code] ?? mb_convert_case(str_replace('_', ' ', $code), MB_CASE_TITLE);
}

/** Le nom sous lequel chercher ou créer la sous-catégorie d'un module : le nom connu, sinon le nom tapé ($voulus[code]), sinon le code lisible. */
function vtModuleNomPour(string $code, array $voulus): string
{
    $tape = trim((string) ($voulus[$code] ?? ''));
    return vtModulesNoms()[$code] ?? vtModulesGardes()[$code] ?? ($tape !== '' ? mb_substr($tape, 0, 60) : vtModuleNom($code));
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

/* --- écrire le formulaire d'un type dans TF Buddy (Task 3) ----------------------- */

/** La structure des tâches de visite : section et catégorie de ce nom, une sous-catégorie par module. */
const VT_SECTION_NOM = 'Visites';
// Envoyée avec chaque section, catégorie et sous-catégorie : sans elle, l'environnement de test de TF Buddy rend 201 et
// inserted_id 0 sans rien garder (le contrat : « Persistence failures can be emitted as 201 inserted_id=0 »).
const VT_SECTION_DESCRIPTION = 'Contrôles des visites de marque';
/** Le nom d'une checklist de visite : ce préfixe et le nom du type. */
const VT_CHECKLIST_PREFIXE = 'Visite · ';
/**
 * Les champs qu'un PATCH /tasks/{id} renvoie toujours, relus juste avant (le panel remet à zéro ce qu'on n'envoie pas).
 * `description` n'est pas au contrat du PATCH et GET /tasks la rend sous `base_description` : renvoyée telle qu'elle est lue,
 * jamais vide (tkModifier l'envoie et le panel l'a déjà prise).
 */
const VT_CHAMPS_TACHE = ['subcategory_id', 'name', 'description', 'priority', 'frequency', 'day_of_week', 'execution_time', 'is_mandatory',
    'requires_photo', 'product_id', 'is_active'];

/** Une écriture au panel, rangée dans $ops : quoi, méthode, chemin, corps, code, ok, erreur (la réponse en plus, pour l'appelant). */
function vtEcrire(string $quoi, string $methode, string $chemin, ?array $corps, array &$ops): array
{
    // La porte, au point par où passe chaque écriture : fermée, rien ne part chez TF Buddy (les routes refusent avant, en 409).
    if (vtEcrituresOuvertes() === null) {
        $op = ['quoi' => $quoi, 'methode' => $methode, 'chemin' => $chemin, 'corps' => $corps, 'code' => VT_FERME_STATUT, 'ok' => false, 'erreur' => VT_FERME];
        $ops[] = $op;
        return $op + ['reponse' => null];
    }
    $r = PanelApi::requete($methode, $chemin, $corps);
    $code = (int) $r['code'];
    $ok = $code >= 200 && $code < 300;
    $op = ['quoi' => $quoi, 'methode' => $methode, 'chemin' => $chemin, 'corps' => $corps, 'code' => $code, 'ok' => $ok,
        'erreur' => $ok ? null : $methode . ' ' . $chemin . ' → ' . ($r['erreur'] ?? 'HTTP ' . $code)];
    $ops[] = $op;
    return $op + ['reponse' => $r['data']];
}

/**
 * L'identifiant rendu par une création. Le contrat de TF Buddy (POST /tasks, …/checklists, …/structure/sections,
 * …/categories, …/subcategories) répond 201 {status, message, inserted_id} : `inserted_id` d'abord, puis les autres
 * enveloppes (comme tkIdRendu).
 */
function vtIdRendu(mixed $corps): int
{
    if (!is_array($corps)) { return 0; }
    foreach ([$corps['inserted_id'] ?? null, $corps['data']['inserted_id'] ?? null, $corps['id'] ?? null, $corps['data']['id'] ?? null, $corps['task_id'] ?? null, $corps['data']['task_id'] ?? null,
              $corps['checklist_id'] ?? null, $corps['data']['checklist_id'] ?? null, $corps['data']['data']['id'] ?? null,
              $corps['data']['task']['id'] ?? null, $corps['data']['checklist']['id'] ?? null] as $c) {
        if (is_numeric($c) && (int) $c > 0) { return (int) $c; }
    }
    return 0;
}

/** Deux noms égaux, sans tenir compte de la casse ni des espaces autour. */
function vtMemeNom(mixed $a, string $b): bool
{
    return is_string($a) && mb_strtolower(trim($a)) === mb_strtolower(trim($b));
}

/** L'élément d'une liste du panel qui porte ce nom (`name`, sinon `base_name`), ou null. */
function vtParNom(array $liste, string $nom): ?array
{
    foreach ($liste as $x) { if (is_array($x) && vtMemeNom($x['name'] ?? $x['base_name'] ?? null, $nom) && (int) ($x['id'] ?? 0) > 0) { return $x; } }
    return null;
}

/**
 * La structure des tâches de visite : [module => subcategoryId], sous la section « Visites » › catégorie « Visites », chaque
 * sous-catégorie trouvée par le nom de son module (vtModuleNomPour : le nom connu, sinon le nom tapé de $voulus [code => nom]).
 * $trouves reçoit, par module, le nom que la sous-catégorie a chez TF Buddy (lu, ou celui de la création). $creer : ce qui manque
 * est créé (POST …/structure/sections,
 * …/sections/{id}/categories, …/categories/{id}/subcategories) ; sinon, un module absent n'est pas dans la réponse. Les
 * écritures vont dans $ops, une lecture refusée dans $erreur ; un module qui n'a pas pu être créé n'est pas dans la réponse.
 */
function vtStructure(array $modules, bool $creer, array &$ops = [], ?string &$erreur = null, array $voulus = [], array &$trouves = []): array
{
    $st = '/operational-framework/structure';
    $modules = array_values(array_unique(array_filter(array_map('strval', $modules), static fn (string $m): bool => $m !== '')));
    if ($modules === []) { return []; }
    $sections = vtLireListe($st . '/sections');
    if ($sections === null) { $erreur = 'GET ' . $st . '/sections refusé'; return []; }
    $sec = (int) (vtParNom($sections, VT_SECTION_NOM)['id'] ?? 0);
    $neuve = false;
    if ($sec <= 0) {
        if (!$creer) { return []; }
        $w = vtEcrire('Section « ' . VT_SECTION_NOM . ' »', 'POST', $st . '/sections', ['name' => VT_SECTION_NOM, 'description' => VT_SECTION_DESCRIPTION], $ops);
        if (!$w['ok'] || ($sec = vtIdRendu($w['reponse'])) <= 0) { $erreur = $w['erreur'] ?? 'section créée sans identifiant lisible'; return []; }
        $neuve = true;
    }
    $cat = 0;
    if (!$neuve) {
        // Les catégories se lisent toutes (GET …/sections/{id}/categories n'existe pas) : celle de la section, par son nom.
        $cats = vtLireListe($st . '/categories');
        if ($cats === null) { $erreur = 'GET ' . $st . '/categories refusé'; return []; }
        $deLaSection = array_filter($cats, static fn ($c): bool => is_array($c) && ((int) ($c['section_id'] ?? $c['section']['id'] ?? 0) === $sec
            || vtMemeNom($c['section_name'] ?? $c['base_section_name'] ?? null, VT_SECTION_NOM)));
        $cat = (int) (vtParNom($deLaSection, VT_SECTION_NOM)['id'] ?? 0);
    }
    $neuve = false;
    if ($cat <= 0) {
        if (!$creer) { return []; }
        $w = vtEcrire('Catégorie « ' . VT_SECTION_NOM . ' »', 'POST', $st . '/sections/' . $sec . '/categories', ['section_id' => $sec, 'name' => VT_SECTION_NOM, 'description' => VT_SECTION_DESCRIPTION], $ops);
        if (!$w['ok'] || ($cat = vtIdRendu($w['reponse'])) <= 0) { $erreur = $w['erreur'] ?? 'catégorie créée sans identifiant lisible'; return []; }
        $neuve = true;
    }
    $subs = [];
    if (!$neuve) {
        $subs = vtLireListe($st . '/categories/' . $cat . '/subcategories');
        if ($subs === null) { $erreur = 'GET ' . $st . '/categories/' . $cat . '/subcategories refusé'; return []; }
    }
    $out = [];
    foreach ($modules as $m) {
        $nom = vtModuleNomPour($m, $voulus);
        $lue = vtParNom($subs, $nom);
        $id = (int) ($lue['id'] ?? 0);
        $reel = $id > 0 ? trim((string) ($lue['name'] ?? $lue['base_name'] ?? '')) : '';
        if ($id <= 0 && $creer) {
            $w = vtEcrire('Sous-catégorie « ' . $nom . ' »', 'POST', $st . '/categories/' . $cat . '/subcategories', ['category_id' => $cat, 'name' => $nom, 'description' => VT_SECTION_DESCRIPTION], $ops);
            if (!$w['ok'] || ($id = vtIdRendu($w['reponse'])) <= 0) { $erreur = $w['erreur'] ?? 'sous-catégorie créée sans identifiant lisible'; return $out; }
            $subs[] = ['id' => $id, 'name' => $nom];
        }
        if ($id > 0) { $out[$m] = $id; $trouves[$m] = $reel !== '' ? $reel : $nom; }
    }
    return $out;
}

/** Une tâche de GET /tasks, ou null (lecture refusée : $erreur le dit). */
function vtTacheLue(int $id, ?string &$erreur = null): ?array
{
    $l = vtLireListe('/tasks');
    if ($l === null) { $erreur = 'GET /tasks refusé'; return null; }
    foreach ($l as $t) { if ((int) ($t['id'] ?? $t['task_id'] ?? 0) === $id) { return $t; } }
    $erreur = 'tâche n° ' . $id . ' absente de GET /tasks';
    return null;
}

/**
 * Modifier une tâche de visite (`visite_seule` dans con_controle ; une tâche du magasin est refusée sans rien envoyer) :
 * relue (GET /tasks), PATCH /tasks/{id} avec ses 11 champs relus sauf ceux qu'on change (`reference_image` omis : le contrat
 * le garde), relue. $changes : `nom`, `description`, `photoRequise` (bool), `sousCategorie` (id : le module, déplacé dans TF Buddy ;
 * déjà là, rien n'est écrit). Rend ['ok','operations','erreur'].
 */
function vtPatchTache(int $id, array $changes): array
{
    if (vtEcrituresOuvertes() === null) { return ['ok' => false, 'operations' => [], 'erreur' => VT_FERME, 'statut' => VT_FERME_STATUT]; }
    $c = vtControle($id);
    if ($c === null || !$c['visiteSeule']) {
        return ['ok' => false, 'operations' => [], 'erreur' => 'Tâche n° ' . $id . ' : une tâche que le magasin fait n’est jamais modifiée'];
    }
    $t = vtTacheLue($id, $e);
    if ($t === null) { return ['ok' => false, 'operations' => [], 'erreur' => $e]; }
    $subLue = (int) ($t['subcategory_id'] ?? $t['subcategory']['id'] ?? 0);
    $subVoulue = array_key_exists('sousCategorie', $changes) ? (int) $changes['sousCategorie'] : 0;
    // Un déplacement seul vers la sous-catégorie que la tâche a déjà : rien à écrire.
    if (array_keys($changes) === ['sousCategorie'] && $subVoulue > 0 && $subLue === $subVoulue) { return ['ok' => true, 'operations' => [], 'erreur' => null]; }
    $corps = [];
    foreach (VT_CHAMPS_TACHE as $k) { $corps[$k] = $t[$k] ?? null; }
    $corps['description'] ??= $t['base_description'] ?? null;
    if ($corps['description'] === null) { unset($corps['description']); }
    $corps['subcategory_id'] ??= isset($t['subcategory']['id']) ? (int) $t['subcategory']['id'] : null;
    $corps['product_id'] ??= isset($t['product']['id']) ? (int) $t['product']['id'] : null;
    if (array_key_exists('nom', $changes)) {
        $n = mb_substr(trim((string) $changes['nom']), 0, 190);
        if ($n === '') { return ['ok' => false, 'operations' => [], 'erreur' => 'Le nom ne peut pas être vide']; }
        $corps['name'] = $n;
    }
    if (array_key_exists('description', $changes)) { $corps['description'] = (string) $changes['description']; }
    if (array_key_exists('photoRequise', $changes)) { $corps['requires_photo'] = $changes['photoRequise'] ? 1 : 0; }
    if (array_key_exists('sousCategorie', $changes) && (int) $changes['sousCategorie'] > 0) { $corps['subcategory_id'] = (int) $changes['sousCategorie']; }
    $ops = [];
    $w = vtEcrire('Modifier la tâche « ' . $corps['name'] . ' »', 'PATCH', '/tasks/' . $id, $corps, $ops);
    if (!$w['ok']) { return ['ok' => false, 'operations' => $ops, 'erreur' => $w['erreur']]; }
    $apres = vtTacheLue($id, $e);
    if ($apres === null) { return ['ok' => false, 'operations' => $ops, 'erreur' => 'Tâche non relue après la modification : ' . $e]; }
    if (array_key_exists('nom', $changes) && trim((string) ($apres['name'] ?? '')) !== $corps['name']) {
        return ['ok' => false, 'operations' => $ops, 'erreur' => 'TF Buddy n’a pas pris le nouveau nom'];
    }
    $subRelue = (int) ($apres['subcategory_id'] ?? $apres['subcategory']['id'] ?? 0);
    if ($subVoulue > 0 && $subRelue > 0 && $subRelue !== $subVoulue) {
        return ['ok' => false, 'operations' => $ops, 'erreur' => 'TF Buddy n’a pas pris le nouveau module de « ' . $corps['name'] . ' »'];
    }
    Db::exec('UPDATE con_controle SET nom = ?, modifie_le = ? WHERE tfb_task_id = ?', [mb_substr(trim((string) ($apres['name'] ?? $corps['name'])), 0, 190), date('Y-m-d H:i:s'), $id]);
    return ['ok' => true, 'operations' => $ops, 'erreur' => null];
}

/** Un contrôle demandé, nettoyé : ['tache' => int|null, 'module', 'nouvelle' => array|null], ou le message du refus. */
function vtControleDemande(mixed $c): array|string
{
    if (!is_array($c)) { return 'Contrôle illisible'; }
    $module = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($c['module'] ?? '')));
    if ($module === '' || mb_strlen($module) > 12) { return 'Contrôle sans module'; }
    // Le nom tapé d'un module créé à l'écran (accents compris) ; null : le nom connu du module (vtModuleNom).
    $moduleNom = mb_substr(trim((string) ($c['moduleNom'] ?? '')), 0, 60);
    $moduleNom = $moduleNom !== '' ? $moduleNom : null;
    $tache = (int) ($c['tache'] ?? 0) > 0 ? (int) $c['tache'] : null;
    $n = is_array($c['nouvelle'] ?? null) ? $c['nouvelle'] : null;
    if ($tache !== null) { return ['tache' => $tache, 'module' => $module, 'moduleNom' => $moduleNom, 'nouvelle' => null]; }
    if ($n === null) { return 'Contrôle sans tâche ni tâche nouvelle'; }
    $nom = mb_substr(trim((string) ($n['nom'] ?? '')), 0, 190);
    if ($nom === '') { return 'Une tâche nouvelle demande un nom'; }
    $ref = trim((string) ($n['ref'] ?? ''));
    if ($ref !== '' && !preg_match('/^[\w-]{1,60}$/', $ref)) { return 'Référence illisible : ' . mb_substr($ref, 0, 60); }
    $nl = mb_substr(trim((string) ($n['nomNl'] ?? '')), 0, 190);
    $reponse = (string) ($n['reponse'] ?? 'etat');
    $reponse = $reponse === 'aucune' || isset(VI_TYPES_REPONSE[$reponse]) ? $reponse : 'etat';
    return ['tache' => null, 'module' => $module, 'moduleNom' => $moduleNom, 'nouvelle' => [
        'nom' => $nom, 'nomNl' => $nl !== '' ? $nl : null, 'ref' => $ref !== '' ? $ref : null,
        'description' => mb_substr(trim((string) ($n['description'] ?? '')), 0, 1000),
        'photo' => in_array($n['photo'] ?? null, VT_PHOTOS, true) ? (string) $n['photo'] : 'aucune', 'reponse' => $reponse,
        'choix' => is_array($n['choix'] ?? null) ? array_values($n['choix']) : [],
        'min' => is_numeric($n['min'] ?? null) ? (float) $n['min'] : null, 'max' => is_numeric($n['max'] ?? null) ? (float) $n['max'] : null,
        'unite' => trim((string) ($n['unite'] ?? '')) !== '' ? mb_substr(trim((string) $n['unite']), 0, 12) : null,
        'score' => $reponse !== 'aucune' && (!array_key_exists('score', $n) || (bool) $n['score']),
        'poids' => $reponse === 'aucune' ? 1 : max(1, min(3, (int) ($n['poids'] ?? 1)))]];
}

/**
 * La ligne con_controle d'une tâche nouvelle déjà créée : par sa référence si elle en donne une (Task 8 garde celles du
 * lot 1), sinon une tâche de visite du même module et du même nom (une relance après un refus). Null : à créer.
 */
function vtControleExistant(array $n, string $module): ?array
{
    ensureVisitesTfb();
    $r = $n['ref'] !== null
        ? Db::row('SELECT * FROM con_controle WHERE ref = ?', [$n['ref']])
        : Db::row('SELECT * FROM con_controle WHERE visite_seule = 1 AND module = ? AND nom = ? ORDER BY tfb_task_id', [$module, $n['nom']]);
    return $r === null ? null : vtControleLigne($r);
}

/** Inscrit une tâche de visite dans con_controle, aussitôt créée (une relance ne la recrée jamais). */
function vtControleInscrire(int $id, string $module, array $n): void
{
    Db::exec('INSERT INTO con_controle (tfb_task_id, ref, module, photo, reponse, choix, min, max, unite, score, poids, visite_seule, nom, nom_nl, modifie_le, par)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [$id, $n['ref'] ?? 't' . $id, $module, $n['photo'], $n['reponse'],
        $n['choix'] !== [] ? json_encode($n['choix'], JSON_UNESCAPED_UNICODE) : null, $n['min'], $n['max'], $n['unite'], $n['score'] ? 1 : 0,
        $n['poids'], 1, $n['nom'], null, date('Y-m-d H:i:s'), 'Siège']);
}

/**
 * Crée une tâche de visite dans TF Buddy (POST /tasks : sans fréquence, ni jour, ni heure, ni niveau ; priorité 3 ; photo
 * requise si `obligatoire`) et l'inscrit aussitôt dans con_controle (une relance ne la recrée jamais). $n : un contrôle
 * nouveau de vtControleDemande. Rend son numéro, ou le message du refus (rien d'inscrit).
 */
function vtTacheCreer(string $module, array $n, int $sub, array &$ops): int|string
{
    // Les champs du contrat de POST /tasks. `description` part toujours (l'aide du point, sinon son nom) : sans elle, TF Buddy
    // rend 201 et inserted_id 0 sans rien garder (passage du 10/12/2026 ; le contrat : « A false repository insert can
    // produce 201 inserted_id=0 », comme pour les sections).
    $aide = trim((string) ($n['description'] ?? ''));
    $corps = ['subcategory_id' => $sub, 'name' => $n['nom'], 'description' => $aide !== '' ? $aide : $n['nom'], 'priority' => 3,
        'frequency' => null, 'day_of_week' => null, 'execution_time' => null, 'is_mandatory' => 0,
        'requires_photo' => $n['photo'] === 'obligatoire' ? 1 : 0, 'is_active' => 1];
    $w = vtEcrire('Tâche « ' . $n['nom'] . ' »', 'POST', '/tasks', $corps, $ops);
    if (!$w['ok']) { return (string) $w['erreur']; }
    $id = vtIdRendu($w['reponse']);
    if ($id <= 0) { return 'Tâche « ' . $n['nom'] . ' » créée sans identifiant lisible : vérifier dans TF Buddy avant de relancer'; }
    vtControleInscrire($id, $module, $n);
    return $id;
}

/** Le néerlandais d'une tâche de visite dans TF Buddy (PATCH /tasks/{id}/name-aliases) ; null, ou le message du refus. */
function vtNlEcrire(int $id, string $nom, string $nl, array &$ops): ?string
{
    $w = vtEcrire('Néerlandais de « ' . $nom . ' »', 'PATCH', '/tasks/' . $id . '/name-aliases', ['lang_code' => 'nl', 'alias' => $nl], $ops);
    return $w['ok'] ? null : (string) $w['erreur'];
}

/** Le néerlandais écrit dans TF Buddy, gardé dans con_controle. */
function vtNlGarder(int $id, string $nl): void
{
    Db::exec('UPDATE con_controle SET nom_nl = ?, modifie_le = ? WHERE tfb_task_id = ?', [$nl, date('Y-m-d H:i:s'), $id]);
}

/**
 * Écrit des champs dans un type du réglage `visitesTypes`, les autres gardés. Un type livré pas encore réglé y entre à sa
 * place : tous les types y sont alors inscrits dans l'ordre de vcTypes() (un type réduit à son code vaut le type livré).
 */
function vtTypeEcrire(string $code, array $champs): void
{
    $brut = setting('visitesTypes', null);
    $parCode = [];
    foreach (is_array($brut) ? $brut : [] as $r) { if (is_array($r) && isset($r['code'])) { $parCode[(string) $r['code']] = $r; } }
    $out = [];
    foreach (vcTypes() as $t) {
        $r = $parCode[$t['code']] ?? ['code' => $t['code']];
        if ($t['code'] === $code) { $r = array_merge($r, $champs); }
        $out[] = $r;
    }
    viSettingSet('visitesTypes', $out);
}

/** Les numéros des tâches d'une checklist, dans son ordre (`sort_order` ou `position` s'il est donné) ; null si refusé. */
function vtChecklistTaches(int $cl, array &$noms = []): ?array
{
    $l = vtLireListe('/operational-framework/checklists/' . $cl . '/tasks');
    if ($l === null) { return null; }
    $lignes = [];
    foreach (array_values($l) as $i => $x) {
        $id = (int) ($x['task_id'] ?? $x['id'] ?? 0);
        if ($id <= 0) { continue; }
        $lignes[] = [$id, is_numeric($x['sort_order'] ?? $x['position'] ?? null) ? (int) ($x['sort_order'] ?? $x['position']) : $i, $i];
        $nom = trim((string) ($x['name'] ?? $x['task_name'] ?? $x['task']['name'] ?? ''));
        if ($nom !== '') { $noms[$id] = $nom; }
    }
    usort($lignes, static fn (array $a, array $b): int => [$a[1], $a[2]] <=> [$b[1], $b[2]]);
    return array_values(array_unique(array_column($lignes, 0)));
}

/**
 * Écrit le formulaire d'un type dans TF Buddy. $controles : liste ordonnée de ['tache' => int|null, 'module' => code,
 * 'nouvelle' => ['nom','nomNl','ref','photo','reponse','choix','min','max','unite','score','poids','description']|null].
 * Étapes : la structure (pour les tâches à créer et les tâches de visite changées de module, déplacées dans TF Buddy) ; les tâches nouvelles (POST /tasks sans fréquence, ni jour, ni heure,
 * ni niveau, inscrites dans con_controle aussitôt ; le néerlandais par name-aliases) ; la checklist « Visite · <type> »
 * (créée et son numéro écrit dans le type aussitôt, ou renommée avec son corps complet relu) ; les lignes en moins et en
 * trop, puis l'ordre entier ; la relecture. Le type ne reçoit `formulaire` que si l'ordre relu est celui demandé.
 * Porte fermée (vtEcrituresOuvertes) : statut 409 VT_FERME avant toute lecture ou écriture. Rend ['ok','checklist','operations',
 * 'erreur','relu','statut'] (statut : le code HTTP de la route).
 */
function vtEcrireFormulaire(string $code, array $controles): array
{
    $ops = [];
    $fin = static function (bool $ok, int $statut, ?string $erreur, ?int $cl = null, array $relu = []) use (&$ops): array {
        return ['ok' => $ok, 'checklist' => $cl, 'operations' => $ops, 'erreur' => $erreur, 'relu' => $relu, 'statut' => $statut];
    };
    // La porte d'abord : fermée, ni lecture de TF Buddy, ni écriture où que ce soit.
    if (vtEcrituresOuvertes() === null) { return $fin(false, VT_FERME_STATUT, VT_FERME); }
    ensureVisitesTfb();
    $type = vcType($code);
    if ($type === null) { return $fin(false, 404, 'Type de visite inconnu : ' . $code); }
    if (!empty($type['dynamique'])) { return $fin(false, 422, 'Un type dynamique n’a pas de formulaire : ' . $type['nom']); }
    $demandes = [];
    foreach (array_values($controles) as $i => $c) {
        $d = vtControleDemande($c);
        if (is_string($d)) { return $fin(false, 422, 'Contrôle ' . ($i + 1) . ' : ' . $d); }
        $demandes[] = $d;
    }
    if ($demandes === []) { return $fin(false, 422, 'Un formulaire a au moins un contrôle'); }
    // Les noms tapés des modules nouveaux : la sous-catégorie TF Buddy se cherche et se crée par eux ; gardés seulement une fois pris.
    $voulus = [];
    foreach ($demandes as $d) { if ($d['moduleNom'] !== null) { $voulus[$d['module']] ??= $d['moduleNom']; } }

    // 1. Avant toute écriture : chaque tâche du formulaire (donnée, ou reprise par sa référence ou son nom) existe et est
    // active dans TF Buddy. GET …/checklists/{id}/tasks ne rend que les actives et POST …/tasks refuse un doublon : une tâche
    // en pause ou inconnue ferait échouer chaque enregistrement. Le cache d'abord, relu une fois s'il n'en sait pas assez.
    $aCreer = []; $aVerifier = [];
    foreach ($demandes as $d) {
        $deja = $d['nouvelle'] !== null ? vtControleExistant($d['nouvelle'], $d['module']) : null;
        if ($d['tache'] !== null) { $aVerifier[$d['tache']] = ''; }
        elseif ($deja !== null) { $aVerifier[$deja['tfb']] = $deja['nom']; }
        else { $aCreer[] = $d['module']; }
    }
    if ($aVerifier !== []) {
        $taches = vtTaches();
        foreach ($aVerifier as $t => $_) { if (empty($taches[$t]['actif'])) { $taches = vtTaches(true); break; } }
        foreach ($aVerifier as $t => $nomGarde) {
            if (empty($taches[$t]['actif'])) {
                $nom = trim((string) ($taches[$t]['nom'] ?? '')) ?: ($nomGarde ?: (vtControle($t)['nom'] ?? ''));
                return $fin(false, 422, 'Tâche n° ' . $t . ($nom !== '' ? ' « ' . $nom . ' »' : '') . ' : '
                    . (isset($taches[$t]) ? 'en pause dans TF Buddy' : 'absente de TF Buddy') . ', retirez-la du formulaire ou réactivez-la');
            }
        }
    }

    // 1 bis. Les tâches de visite que le formulaire range sous un autre module que le leur (con_controle) : TF Buddy les déplace dans
    // la sous-catégorie de ce module (17/12/2026). Une tâche du magasin ne bouge jamais : son module reste un rangement du cockpit.
    $aDeplacer = [];
    foreach ($demandes as $d) {
        if ($d['tache'] === null) { continue; }
        $c = vtControle($d['tache']);
        if ($c !== null && $c['visiteSeule'] && $c['module'] !== $d['module']) { $aDeplacer[$d['tache']] ??= $d['module']; }
    }

    // 2. La structure, pour les tâches à créer et celles à déplacer.
    $besoin = array_values(array_unique(array_merge($aCreer, array_values($aDeplacer))));
    $subs = []; $trouves = [];
    if ($besoin !== []) {
        $subs = vtStructure($besoin, true, $ops, $e, $voulus, $trouves);
        // Le nom qu'a la sous-catégorie chez TF Buddy est gardé dès qu'elle existe, même si la suite est refusée.
        foreach ($trouves as $m => $nomTfb) { vtModuleNomGarder((string) $m, $nomTfb); }
        foreach ($besoin as $m) {
            if (!isset($subs[$m])) { return $fin(false, VT_REFUS_TFB, 'Structure « ' . VT_SECTION_NOM . ' » : ' . ($e ?? 'sous-catégorie ' . vtModuleNomPour($m, $voulus) . ' absente')); }
        }
    }
    // 2 bis. Les déplacements : PATCH /tasks/{id} complet (relu avant et après), puis le module dans con_controle.
    foreach ($aDeplacer as $t => $m) {
        $p = vtPatchTache((int) $t, ['sousCategorie' => $subs[$m]]);
        $ops = array_merge($ops, $p['operations']);
        if (!$p['ok']) { return $fin(false, VT_REFUS_TFB, 'Tâche n° ' . $t . ' : ' . $p['erreur']); }
        Db::exec('UPDATE con_controle SET module = ?, modifie_le = ? WHERE tfb_task_id = ?', [$m, date('Y-m-d H:i:s'), (int) $t]);
    }

    // 3. Les tâches nouvelles, chacune inscrite dès sa création ; une référence ou un nom déjà inscrit reprend sa tâche.
    foreach ($demandes as $k => $d) {
        if ($d['nouvelle'] === null) { continue; }
        $n = $d['nouvelle'];
        $deja = vtControleExistant($n, $d['module']);
        if ($deja !== null) { $demandes[$k]['tache'] = $deja['tfb']; continue; }
        $c = vtTacheCreer($d['module'], $n, $subs[$d['module']], $ops);
        if (is_string($c)) { return $fin(false, VT_REFUS_TFB, $c); }
        $demandes[$k]['tache'] = $c;
    }
    // Le néerlandais des tâches de visite (jamais d'une tâche du magasin), quand il change.
    foreach ($demandes as $d) {
        $nl = $d['nouvelle']['nomNl'] ?? null;
        $c = $nl !== null ? vtControle($d['tache']) : null;
        if ($c === null || !$c['visiteSeule'] || $c['nomNl'] === $nl) { continue; }
        $e = vtNlEcrire($d['tache'], $d['nouvelle']['nom'], $nl, $ops);
        if ($e !== null) { return $fin(false, VT_REFUS_TFB, $e); }
        vtNlGarder($d['tache'], $nl);
    }
    $voulu = []; $moduleDe = []; $nomDe = [];
    foreach ($demandes as $d) {
        if (isset($moduleDe[$d['tache']])) { continue; }
        $voulu[] = $d['tache']; $moduleDe[$d['tache']] = $d['module']; $nomDe[$d['tache']] = $d['nouvelle']['nom'] ?? '';
    }

    // 4. La checklist « Visite · <type> ».
    $nomCl = VT_CHECKLIST_PREFIXE . $type['nom'];
    $cl = (int) ($type['tfbChecklistId'] ?? 0);
    if ($cl <= 0) {
        // Le contrat : {name, workstation_id, execution_time} ; une checklist de visite n'a ni poste ni heure.
        $w = vtEcrire('Checklist « ' . $nomCl . ' »', 'POST', '/operational-framework/checklists', ['name' => $nomCl], $ops);
        if (!$w['ok']) { return $fin(false, VT_REFUS_TFB, $w['erreur']); }
        $cl = vtIdRendu($w['reponse']);
        if ($cl <= 0) { return $fin(false, VT_REFUS_TFB, 'Checklist « ' . $nomCl . ' » créée sans identifiant lisible : vérifier dans TF Buddy avant de relancer'); }
        vtTypeEcrire($code, ['tfbChecklistId' => $cl]);
    } else {
        $liste = vtLireListe('/operational-framework/checklists');
        if ($liste === null) { return $fin(false, VT_REFUS_TFB, 'GET /operational-framework/checklists refusé', $cl); }
        $lue = null;
        foreach ($liste as $x) { if ((int) ($x['id'] ?? $x['checklist_id'] ?? 0) === $cl) { $lue = $x; break; } }
        if ($lue === null) { return $fin(false, VT_REFUS_TFB, 'Checklist n° ' . $cl . ' absente de TF Buddy', $cl); }
        if (trim((string) ($lue['name'] ?? '')) !== $nomCl) {
            // Le PATCH (contrat : name, workstation_id, execution_time) demande le nom et remet à zéro ce qu'on n'envoie pas :
            // le corps complet relu, le nom changé ; une description ou un état lus sont renvoyés tels quels.
            $corps = ['name' => $nomCl, 'workstation_id' => isset($lue['workstation_id']) ? (int) $lue['workstation_id'] : null,
                'execution_time' => $lue['execution_time'] ?? null];
            foreach (['description', 'is_active'] as $k) { if (isset($lue[$k])) { $corps[$k] = $lue[$k]; } }
            $w = vtEcrire('Renommer la checklist', 'PATCH', '/operational-framework/checklists/' . $cl, $corps, $ops);
            if (!$w['ok']) { return $fin(false, VT_REFUS_TFB, $w['erreur'], $cl); }
        }
    }

    // 5. Les lignes : ajoutées, retirées, puis l'ordre entier.
    $avant = vtChecklistTaches($cl);
    if ($avant === null) { return $fin(false, VT_REFUS_TFB, 'GET /operational-framework/checklists/' . $cl . '/tasks refusé', $cl); }
    foreach (array_diff($voulu, $avant) as $t) {
        $w = vtEcrire('Ajouter « ' . ($nomDe[$t] ?: 'tâche n° ' . $t) . ' »', 'POST', '/operational-framework/checklists/' . $cl . '/tasks', ['task_id' => $t, 'note' => ''], $ops);
        if (!$w['ok']) { return $fin(false, VT_REFUS_TFB, $w['erreur'], $cl); }
    }
    foreach (array_diff($avant, $voulu) as $t) {
        $w = vtEcrire('Retirer la tâche n° ' . $t, 'DELETE', '/operational-framework/checklists/' . $cl . '/tasks/' . $t, null, $ops);
        if (!$w['ok']) { return $fin(false, VT_REFUS_TFB, $w['erreur'], $cl); }
    }
    $w = vtEcrire('Ordre de la checklist', 'POST', '/operational-framework/checklists/' . $cl . '/tasks/reorder', ['task_ids' => $voulu], $ops);
    if (!$w['ok']) { return $fin(false, VT_REFUS_TFB, $w['erreur'], $cl); }

    // 6. La relecture : le type ne change que si TF Buddy a l'ordre demandé.
    $noms = [];
    $relu = vtChecklistTaches($cl, $noms);
    if ($relu === null) { return $fin(false, VT_REFUS_TFB, 'Checklist non relue après l’écriture', $cl); }
    if ($relu !== $voulu) {
        // Une tâche mise en pause depuis la dernière lecture du cache peut manquer à la relecture : le cache est relu une fois,
        // pour que le prochain essai la voie et la nomme (étape 1) au lieu d'échouer encore ici.
        vtTaches(true);
        return $fin(false, VT_REFUS_TFB, 'TF Buddy n’a pas l’ordre demandé : le formulaire du type n’est pas changé', $cl, $relu);
    }
    $taches = vtTaches(true);
    // Le nom lu dans TF Buddy ; à défaut (tâche absente de GET /tasks), celui qu'on avait gardé.
    $garde = array_column($type['formulaire'], 'nom', 'tache');
    foreach (vtControles($voulu) as $t => $c) { if ($c['nom'] !== '') { $garde[$t] ??= $c['nom']; } }
    $formulaire = [];
    foreach ($voulu as $t) {
        $nom = $noms[$t] ?? (trim((string) ($taches[$t]['nom'] ?? '')) !== '' ? (string) $taches[$t]['nom'] : ($nomDe[$t] !== '' ? $nomDe[$t] : (string) ($garde[$t] ?? '')));
        $formulaire[] = ['tache' => $t, 'module' => $moduleDe[$t], 'nom' => mb_substr($nom, 0, 190)];
    }
    vtTypeEcrire($code, ['tfbChecklistId' => $cl, 'formulaire' => $formulaire]);
    // Un module nouveau sans tâche à créer (des tâches existantes rangées dessous), une fois le formulaire écrit : le nom de sa
    // sous-catégorie chez TF Buddy si elle existe déjà (lue, rien créé). Sans elle, ou sur une lecture refusée, rien n'est
    // gardé : `visitesTfbModules` ne reçoit qu'un nom que TF Buddy a.
    $reste = array_diff_key($voulus, $trouves);
    if ($reste !== []) {
        $lus = []; $opsLus = []; $eLus = null;
        vtStructure(array_keys($reste), false, $opsLus, $eLus, $voulus, $lus);
        if ($eLus === null) { foreach ($reste as $m => $_) { if (isset($lus[$m])) { vtModuleNomGarder((string) $m, $lus[$m]); } } }
    }
    return $fin(true, 200, null, $cl, $relu);
}

/** PUT /visites/types/{code}/formulaire {controles: […]} (siège) : vtEcrireFormulaire ; 409 porte fermée, 404, 422, 424 avec les opérations. */
function wr_visites_type_formulaire_put(string $code): array
{
    if (vtEcrituresOuvertes() === null) { return vtFermeRefus(); }
    $b = body();
    if (!is_array($b['controles'] ?? null)) { http_response_code(422); return ['error' => 'controles attendu (liste)', 'statut' => 422]; }
    $r = vtEcrireFormulaire($code, $b['controles']);
    if (!$r['ok']) {
        http_response_code($r['statut']);
        return ['error' => $r['erreur'], 'statut' => $r['statut'], 'operations' => $r['operations'], 'checklist' => $r['checklist'], 'relu' => $r['relu']];
    }
    journalAdd('Admin', 'Visites', null, 'Formulaire du type « ' . $code . ' » écrit dans TF Buddy (checklist n° ' . $r['checklist'] . ', ' . count($r['relu']) . ' contrôles)');
    return $r + ['type' => vcType($code)];
}

/* --- les contrôles, un par un (Task 4) ------------------------------------------- */
// GET /visites/controles, GET /visites/taches-tfb, PUT /visites/controles/{tache}, POST /visites/controles : siège seul
// (comme /visites/cadre, hors ACCES_FRANCHISE). Ce que le magasin fait déjà n'est jamais changé dans TF Buddy.

/** Le message d'une tâche du magasin dont on voudrait changer le nom, le néerlandais ou la photo requise. */
const VT_MAGASIN_REFUS = 'Tâche du magasin : nom et photo se changent dans TF Buddy.';
/** Le message d'une photo sous `obligatoire` pour une tâche du magasin qui demande la photo. */
const VT_PHOTO_REFUS = 'La tâche TF Buddy demande la photo';
/** Le nombre de tâches que rend la recherche. */
const VT_RECHERCHE_MAX = 20;
/** Une checklist qui liste une tâche supprimée ne relit pas le cache des tâches s'il a été relu depuis moins de 5 minutes (GET /tasks : jusqu'à 30 pages). */
const VT_RELECTURE_MIN = 300;

/** Un texte en minuscules sans accents ni signes diacritiques, pour chercher. */
function vtNorme(string $s): string
{
    $s = mb_strtolower(trim($s));
    if (class_exists('Normalizer')) {
        $d = Normalizer::normalize($s, Normalizer::FORM_D);
        if (is_string($d)) { $s = (string) preg_replace('/\p{Mn}+/u', '', $d); }
    }
    return strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae', '’' => "'", "\u{00A0}" => ' ']);
}

/** Un code de module lisible ([a-z0-9_], 12 caractères), ou ''. */
function vtModuleCode(mixed $m): string
{
    $m = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $m));
    return $m !== '' && mb_strlen($m) <= 12 ? $m : '';
}

/** Le module d'une sous-catégorie TF Buddy : celui qui porte son nom (« Hygiène » → hygiene), sinon son nom en code ; '' sinon. */
function vtModuleDeNom(string $nom): string
{
    if (trim($nom) === '') { return ''; }
    foreach (vtModulesNoms() + vtModulesGardes() as $code => $n) { if (vtMemeNom($n, $nom) || vtNorme($n) === vtNorme($nom)) { return (string) $code; } }
    return vtModuleCode(substr((string) preg_replace('/[^a-z0-9]+/', '_', vtNorme($nom)), 0, 12));
}

/**
 * Ce que le cockpit garde d'un contrôle, demandé à l'écran, nettoyé par viPointNormalise : ['photo','reponse','choix','min',
 * 'max','unite','score','poids'], ou le message du refus. $avant : les valeurs gardées, pour un champ absent de la demande.
 * Sans réponse : ni score ni poids (score faux, poids 1).
 */
function vtReglageNormalise(array $x, array $avant): array|string
{
    $v = [];
    foreach (['photo', 'reponse', 'choix', 'min', 'max', 'unite', 'score', 'poids'] as $k) { $v[$k] = array_key_exists($k, $x) ? $x[$k] : ($avant[$k] ?? null); }
    // Un contrôle qui quitte « sans réponse » compte par défaut (le score gardé n'y valait rien).
    if (!array_key_exists('score', $x) && ($avant['reponse'] ?? 'aucune') === 'aucune') { $v['score'] = true; }
    if (!in_array($v['photo'], VT_PHOTOS, true)) { return 'Photo illisible : aucune, facultative ou obligatoire'; }
    $reponse = (string) $v['reponse'];
    if ($reponse !== 'aucune' && !isset(VI_TYPES_REPONSE[$reponse])) { return 'Réponse illisible : ' . mb_substr($reponse, 0, 20); }
    $p = viPointNormalise(['ref' => 'x', 'libelle' => 'x', 'type' => $reponse, 'choix' => is_array($v['choix']) ? $v['choix'] : [],
        'min' => $v['min'], 'max' => $v['max'], 'unite' => $v['unite'], 'score' => $v['score'] ?? true, 'poids' => $v['poids'] ?? 1]);
    $poids = in_array((int) ($v['poids'] ?? 1), [1, 2, 3], true) ? (int) ($v['poids'] ?? 1) : 1;
    return ['photo' => (string) $v['photo'], 'reponse' => $reponse, 'choix' => $p['choix'] ?? [], 'min' => $p['min'] ?? null, 'max' => $p['max'] ?? null,
        'unite' => $p['unite'] ?? null, 'score' => (bool) $p['score'], 'poids' => $reponse === 'aucune' ? 1 : $poids];
}

/** Les types dont le formulaire contient chaque tâche : [taskId => ['noms' => [nom…], 'module' => premier module, 'nom' => nom gardé]]. */
function vtTypesDesTaches(): array
{
    $out = [];
    foreach (vcTypes() as $t) {
        foreach (vtFormulaireNormalise($t['formulaire'] ?? []) as $l) {
            $out[$l['tache']] ??= ['noms' => [], 'module' => $l['module'], 'nom' => $l['nom']];
            if (!in_array($t['nom'], $out[$l['tache']]['noms'], true)) { $out[$l['tache']]['noms'][] = (string) $t['nom']; }
        }
    }
    return $out;
}

/** Un contrôle tel que l'écran le lit, d'après sa ligne con_controle (ou null), la tâche du cache (ou null) et ses types. */
function vtControleVue(int $id, ?array $c, ?array $t, ?array $types): array
{
    $photoRequise = $t !== null && !empty($t['photoRequise']);
    $photo = $c['photo'] ?? ($photoRequise ? 'obligatoire' : 'aucune');
    if ($photoRequise) { $photo = 'obligatoire'; }
    $nom = $t !== null && trim((string) ($t['nom'] ?? '')) !== '' ? (string) $t['nom']
        : (trim((string) ($c['nom'] ?? '')) !== '' ? (string) $c['nom'] : (trim((string) ($types['nom'] ?? '')) !== '' ? (string) $types['nom'] : 'Tâche n° ' . $id));
    $reponse = $c['reponse'] ?? 'aucune';
    $module = $c['module'] ?? ($types['module'] ?? vtModuleDeNom((string) ($t['sousCategorie'] ?? '')));
    return ['tache' => $id, 'ref' => $c['ref'] ?? 't' . $id, 'nom' => $nom, 'nomNl' => $t !== null && !empty($t['nomNl']) ? (string) $t['nomNl'] : ($c['nomNl'] ?? null),
        'module' => $module, 'moduleNom' => $module !== '' ? vtModuleNom($module) : '', 'magasin' => $c === null || !$c['visiteSeule'],
        'photo' => $photo, 'photoRequise' => $photoRequise, 'reponse' => $reponse, 'choix' => $c['choix'] ?? [], 'min' => $c['min'] ?? null,
        'max' => $c['max'] ?? null, 'unite' => $c['unite'] ?? null, 'score' => $reponse !== 'aucune' && $reponse !== 'texte' && ($c['score'] ?? false),
        'poids' => $reponse === 'aucune' ? 1 : (int) ($c['poids'] ?? 1), 'types' => $types['noms'] ?? [], 'introuvable' => $t === null || empty($t['actif'])];
}

/** Un contrôle relu (la base, le cache, les types). */
function vtControleRelu(int $id): array
{
    return vtControleVue($id, vtControle($id), vtTachesCache()[$id] ?? null, vtTypesDesTaches()[$id] ?? null);
}

/**
 * GET /visites/controles (siège) : chaque tâche que le cockpit garde (con_controle) ou qu'un formulaire de type contient,
 * {controles: [{tache, ref, nom, nomNl, module, moduleNom, magasin, photo, photoRequise, reponse, choix, min, max, unite,
 * score, poids, types: [nom…], introuvable}], lu, ecrituresOuvertes} ; triés par module puis par nom. Les tâches : vtTaches() (le cache
 * d'un jour). `ecrituresOuvertes` : l'état de la porte (vtEcrituresOuvertes), que l'assistant des types lit pour griser son écriture.
 */
function ep_visites_controles(): array
{
    ensureVisitesTfb();
    $taches = vtTaches();
    $types = vtTypesDesTaches();
    $lignes = [];
    foreach (Db::rows('SELECT * FROM con_controle') as $r) { $lignes[(int) $r['tfb_task_id']] = vtControleSelonTfb(vtControleLigne($r), $taches[(int) $r['tfb_task_id']] ?? null); }
    $ids = array_unique(array_merge(array_keys($lignes), array_keys($types)));
    $out = [];
    foreach ($ids as $id) { $out[] = vtControleVue((int) $id, $lignes[$id] ?? null, $taches[$id] ?? null, $types[$id] ?? null); }
    usort($out, static fn (array $a, array $b): int => [vtNorme($a['moduleNom']), vtNorme($a['nom']), $a['tache']] <=> [vtNorme($b['moduleNom']), vtNorme($b['nom']), $b['tache']]);
    $c = setting('visitesTfbTaches', null);
    return ['controles' => $out, 'lu' => is_array($c) && is_string($c['lu'] ?? null) ? $c['lu'] : null, 'ecrituresOuvertes' => vtEcrituresOuvertes() !== null];
}

/**
 * GET /visites/taches-tfb?q=&type= (siège) : au plus 20 tâches du cache (sans réseau) dont le nom, sans accents ni casse,
 * contient `q` ; les actives d'abord, puis par nom. Chacune : {tache, nom, nomNl, actif, photoRequise, sousCategorie, frequence,
 * magasin (pas une tâche de visite), dejaDans (le module du formulaire du type `type` qui la contient, ou null)}.
 */
function ep_visites_taches_tfb(): array
{
    ensureVisitesTfb();
    $q = vtNorme(mb_substr((string) ($_GET['q'] ?? ''), 0, 120));
    $code = (string) ($_GET['type'] ?? '');
    $type = $code !== '' ? vcType($code) : null;
    $dans = $type !== null ? array_column(vtFormulaireNormalise($type['formulaire'] ?? []), 'module', 'tache') : [];
    $trouves = [];
    foreach (vtTachesCache() as $id => $t) {
        $nom = (string) ($t['nom'] ?? '');
        if ($q !== '' && !str_contains(vtNorme($nom), $q)) { continue; }
        $trouves[] = $t + ['id' => $id];
    }
    usort($trouves, static fn (array $a, array $b): int => [empty($a['actif']), vtNorme((string) $a['nom']), (int) $a['id']] <=> [empty($b['actif']), vtNorme((string) $b['nom']), (int) $b['id']]);
    $trouves = array_slice($trouves, 0, VT_RECHERCHE_MAX);
    $lignes = vtControles(array_column($trouves, 'id'));
    $out = [];
    foreach ($trouves as $t) {
        $id = (int) $t['id'];
        $out[] = ['tache' => $id, 'nom' => (string) $t['nom'], 'nomNl' => $t['nomNl'] ?? null, 'actif' => !empty($t['actif']), 'photoRequise' => !empty($t['photoRequise']),
            'sousCategorie' => (string) ($t['sousCategorie'] ?? ''), 'frequence' => $t['frequence'] ?? null,
            'magasin' => !isset($lignes[$id]) || !$lignes[$id]['visiteSeule'], 'dejaDans' => $dans[$id] ?? null];
    }
    return ['taches' => $out, 'q' => (string) ($_GET['q'] ?? ''), 'type' => $type !== null ? $code : null];
}

/**
 * GET /visites/checklists-tfb?q= (siège ; lecture seule, ouverte porte fermée) : les checklists de TF Buddy dont le nom contient
 * `q` (sans accents ni casse), par nom, 20 au plus ; celles « Visite · … » (les formulaires des types) comprises depuis le
 * 18/12/2026 (Sam : « suivre le process des API : je load une checklist et les tâches qui vont avec »). Chacune :
 * {checklist, nom, taches (celles que la liste porte, 0 sinon), quand (l'heure `execution_time` telle que TF Buddy la rend,
 * '' sinon : rien de calculé)}. Lecture refusée : 424.
 */
function ep_visites_checklists_tfb(): array
{
    $q = vtNorme(mb_substr((string) ($_GET['q'] ?? ''), 0, 120));
    $liste = vtLireListe('/operational-framework/checklists?include=tasks');
    if ($liste === null) { return vtRefus(VT_REFUS_TFB, 'TF Buddy ne rend pas ses checklists.'); }
    $trouvees = [];
    foreach ($liste as $c) {
        $id = (int) ($c['id'] ?? $c['checklist_id'] ?? 0);
        $nom = trim((string) ($c['name'] ?? ''));
        if ($id <= 0 || $nom === '') { continue; }
        if ($q !== '' && !str_contains(vtNorme($nom), $q)) { continue; }
        $trouvees[] = ['checklist' => $id, 'nom' => $nom, 'taches' => is_array($c['tasks'] ?? null) ? count($c['tasks']) : 0, 'quand' => trim((string) ($c['execution_time'] ?? ''))];
    }
    usort($trouvees, static fn (array $a, array $b): int => [vtNorme($a['nom']), $a['checklist']] <=> [vtNorme($b['nom']), $b['checklist']]);
    return ['checklists' => array_slice($trouvees, 0, VT_RECHERCHE_MAX), 'q' => (string) ($_GET['q'] ?? '')];
}

/**
 * GET /visites/checklists-tfb/{id}/taches?type= (siège ; lecture seule) : les tâches d'une checklist de TF Buddy dans son ordre,
 * chacune comme ep_visites_taches_tfb (tache, nom, nomNl, actif, photoRequise, sousCategorie, frequence, magasin, dejaDans) et
 * `photo` / `reponse` : ceux de con_controle si la tâche y est ; sinon `obligatoire` si TF Buddy demande la photo, `aucune`
 * sinon, et `etat`. `module` / `moduleNom` : ceux d'une tâche de visite seulement (con_controle), null sinon — reprise dans un
 * autre type, elle garde son module (sa sous-catégorie TF Buddy ne bouge pas). Une tâche absente du cache relit le cache une fois, puis reste `introuvable` (avec le nom de la checklist) ;
 * pas de relecture si le cache a été relu depuis moins de VT_RELECTURE_MIN (une tâche supprimée ne relit pas tout à chaque ouverture).
 * 424 si TF Buddy refuse ; 404 si la checklist n'est pas dans sa liste.
 */
function ep_visites_checklist_tfb_taches(int $id): array
{
    ensureVisitesTfb();
    $liste = vtLireListe('/operational-framework/checklists');
    if ($liste === null) { return vtRefus(VT_REFUS_TFB, 'TF Buddy ne rend pas les tâches de cette checklist.'); }
    $cl = null;
    foreach ($liste as $c) { if ((int) ($c['id'] ?? $c['checklist_id'] ?? 0) === $id) { $cl = $c; break; } }
    if ($cl === null) { return vtRefus(404, 'Checklist n° ' . $id . ' inconnue de TF Buddy.'); }
    $noms = [];
    $ids = vtChecklistTaches($id, $noms);
    if ($ids === null) { return vtRefus(VT_REFUS_TFB, 'TF Buddy ne rend pas les tâches de cette checklist.'); }
    $cache = vtTachesCache();
    foreach ($ids as $t) {
        if (!isset($cache[$t])) { if (!vtTachesLuDepuis(VT_RELECTURE_MIN)) { $cache = vtTaches(true); } break; }
    }
    $code = (string) ($_GET['type'] ?? '');
    $type = $code !== '' ? vcType($code) : null;
    $dans = $type !== null ? array_column(vtFormulaireNormalise($type['formulaire'] ?? []), 'module', 'tache') : [];
    $lignes = vtControles($ids);
    $out = [];
    foreach ($ids as $t) {
        $c = $lignes[$t] ?? null;
        $tf = $cache[$t] ?? null;
        $photoRequise = $tf !== null && !empty($tf['photoRequise']);
        $out[] = ['tache' => $t, 'nom' => $tf !== null ? (string) $tf['nom'] : (string) ($noms[$t] ?? ''), 'nomNl' => $tf['nomNl'] ?? null, 'actif' => $tf !== null && !empty($tf['actif']),
            'photoRequise' => $photoRequise, 'sousCategorie' => (string) ($tf['sousCategorie'] ?? ''), 'frequence' => $tf['frequence'] ?? null,
            'magasin' => $c === null || !$c['visiteSeule'], 'dejaDans' => $dans[$t] ?? null,
            'photo' => $c !== null ? $c['photo'] : ($photoRequise ? 'obligatoire' : 'aucune'), 'reponse' => $c !== null ? $c['reponse'] : 'etat',
            'module' => $c !== null && $c['visiteSeule'] && $c['module'] !== '' ? $c['module'] : null,
            'moduleNom' => $c !== null && $c['visiteSeule'] && $c['module'] !== '' ? vtModuleNom($c['module']) : null,
            'introuvable' => $tf === null];
    }
    return ['checklist' => $id, 'nom' => trim((string) ($cl['name'] ?? '')), 'taches' => $out, 'type' => $type !== null ? $code : null];
}

/** Le cache des tâches relu dès qu'une écriture à TF Buddy a réussi (refus final compris) : l'écran ne lit pas un état d'avant. */
function vtRelireSiEcrit(array $ops): void
{
    if (in_array(true, array_column($ops, 'ok'), true)) { vtTaches(true); }
}

/** Une réponse d'erreur des routes des contrôles ; le cache relu si une écriture avait déjà réussi. */
function vtRefus(int $statut, string $erreur, ?array $ops = null): array
{
    if ($ops !== null) { vtRelireSiEcrit($ops); }
    http_response_code($statut);
    return ['error' => $erreur, 'statut' => $statut] + ($ops !== null ? ['operations' => $ops] : []);
}

/**
 * PUT /visites/controles/{tache} {photo, reponse, choix, min, max, unite, score, poids, module?, moduleNom?, nom?, nomNl?} (siège ;
 * `moduleNom` ne sert qu'à nommer la sous-catégorie d'une tâche de visite déplacée : seul le nom que TF Buddy a se garde).
 * Un champ absent garde sa valeur. Tâche du magasin (pas `visite_seule`) : ses réglages du cockpit seuls ; un nom, un
 * néerlandais ou une photo obligatoire qui changent ce que TF Buddy a → 422 VT_MAGASIN_REFUS, une photo sous `obligatoire` quand
 * la tâche demande la photo → 422 VT_PHOTO_REFUS ; sans ligne, elle en reçoit une (ref t<id>, module demandé, sinon celui d'un
 * formulaire, sinon celui de sa sous-catégorie). Tâche de visite : le néerlandais (name-aliases), puis le nom et la photo
 * requise, et le module changé (la sous-catégorie « Visites › Visites › <module> », créée s'il le faut ; 17/12/2026) (vtPatchTache,
 * corps complet relu) partent dans TF Buddy AVANT la base ; un refus → 424 avec les opérations, rien
 * d'écrit dans con_controle. Porte fermée (vtEcrituresOuvertes) : un changement qui partirait chez TF Buddy → 409 VT_FERME, rien
 * d'écrit ; un changement des seuls réglages du cockpit passe. Rend {ok, controle, operations}.
 */
function wr_visites_controle_put(int $id): array
{
    ensureVisitesTfb();
    $b = body();
    $c = vtControle($id);
    $t = vtTaches()[$id] ?? null;
    // Absente du cache (créée depuis sa lecture, ou un cache en retard) : relue une fois avant de décider.
    if ($t === null) { $t = vtTaches(true)[$id] ?? null; }
    if ($c === null && $t === null) { return vtRefus(404, 'Tâche n° ' . $id . ' inconnue de TF Buddy et du cockpit'); }
    $magasin = $c === null || !$c['visiteSeule'];
    $photoRequise = $t !== null && !empty($t['photoRequise']);
    $avant = $c ?? ['photo' => $photoRequise ? 'obligatoire' : 'aucune', 'reponse' => 'aucune', 'choix' => [], 'min' => null, 'max' => null, 'unite' => null, 'score' => false, 'poids' => 1];
    $g = vtReglageNormalise($b, $avant);
    if (is_string($g)) { return vtRefus(422, $g); }
    $module = '';
    if (array_key_exists('module', $b)) {
        $module = vtModuleCode($b['module']);
        if ($module === '') { return vtRefus(422, 'Module illisible'); }
    }
    $module = $module !== '' ? $module : ($c['module'] ?? '');
    if ($module === '') { $module = (string) (vtTypesDesTaches()[$id]['module'] ?? vtModuleDeNom((string) ($t['sousCategorie'] ?? ''))); }
    if ($module === '') { return vtRefus(422, 'Module attendu : la tâche n° ' . $id . ' n’est dans aucun formulaire et sa sous-catégorie n’en donne pas'); }
    $nomActuel = $t !== null && trim((string) ($t['nom'] ?? '')) !== '' ? (string) $t['nom'] : (string) ($c['nom'] ?? '');
    $nlActuel = $t !== null && !empty($t['nomNl']) ? (string) $t['nomNl'] : ($c['nomNl'] ?? null);
    $nom = array_key_exists('nom', $b) ? mb_substr(trim((string) $b['nom']), 0, 190) : null;
    $nl = array_key_exists('nomNl', $b) ? mb_substr(trim((string) $b['nomNl']), 0, 190) : null;
    $nomChange = $nom !== null && $nom !== trim($nomActuel);
    $nlChange = $nl !== null && $nl !== '' && $nl !== (string) $nlActuel;
    if ($nom === '') { return vtRefus(422, 'Le nom ne peut pas être vide'); }
    $requiseVoulue = $g['photo'] === 'obligatoire';
    // Une tâche de visite changée de module va dans la sous-catégorie de ce module chez TF Buddy (17/12/2026) ; une tâche du magasin
    // n'y bouge pas, son module ne change que dans le cockpit.
    $deplacer = !$magasin && $c !== null && $module !== $c['module'];
    if ($magasin) {
        if ($nomChange || $nlChange || ($t !== null && !$photoRequise && $requiseVoulue)) { return vtRefus(422, VT_MAGASIN_REFUS); }
        if ($photoRequise && !$requiseVoulue) { return vtRefus(422, VT_PHOTO_REFUS); }
    }

    // TF Buddy d'abord (tâche de visite seulement) : le néerlandais, puis le nom et la photo requise en un PATCH complet.
    $ops = [];
    if (!$magasin) {
        $changes = [];
        if ($nomChange) { $changes['nom'] = $nom; }
        // La photo requise suit la photo du cockpit : changée si elle diffère de ce que TF Buddy a (le cache) ou de ce que la ligne
        // gardait (un cache en retard) ; vtPatchTache relit la tâche en direct, et une tâche absente de TF Buddy → 424, rien d'écrit.
        $requiseGardee = $c['photo'] === 'obligatoire';
        if ($requiseVoulue !== $requiseGardee || ($t !== null && $requiseVoulue !== $photoRequise)) { $changes['photoRequise'] = $requiseVoulue; }
        // La porte : ce qui partirait chez TF Buddy est refusé en 409 tant qu'elle est fermée, et rien ne s'écrit dans le cockpit ;
        // un changement des seuls réglages du cockpit passe.
        if (($nlChange || $changes !== [] || $deplacer) && vtEcrituresOuvertes() === null) { return vtFermeRefus(); }
        if ($deplacer) {
            $voulus = [];
            $moduleNom = mb_substr(trim((string) ($b['moduleNom'] ?? '')), 0, 60);
            if ($moduleNom !== '') { $voulus[$module] = $moduleNom; }
            $trouves = [];
            $subs = vtStructure([$module], true, $ops, $e, $voulus, $trouves);
            foreach ($trouves as $m => $nomTfb) { vtModuleNomGarder((string) $m, $nomTfb); }
            if (!isset($subs[$module])) { return vtRefus(VT_REFUS_TFB, 'Structure « ' . VT_SECTION_NOM . ' » : ' . ($e ?? 'sous-catégorie ' . vtModuleNomPour($module, $voulus) . ' absente'), $ops); }
            $changes['sousCategorie'] = $subs[$module];
        }
        if ($nlChange) {
            $e = vtNlEcrire($id, $nom ?? $nomActuel, $nl, $ops);
            if ($e !== null) { return vtRefus(VT_REFUS_TFB, $e, $ops); }
        }
        if ($changes !== []) {
            $p = vtPatchTache($id, $changes);
            $ops = array_merge($ops, $p['operations']);
            if (!$p['ok']) { return vtRefus(VT_REFUS_TFB, (string) $p['erreur'], $ops); }
        }
    }

    // La base : la ligne mise à jour, ou créée pour une tâche du magasin qui n'en avait pas.
    $choix = $g['choix'] !== [] ? json_encode($g['choix'], JSON_UNESCAPED_UNICODE) : null;
    $maintenant = date('Y-m-d H:i:s');
    if ($c === null) {
        Db::exec('INSERT INTO con_controle (tfb_task_id, ref, module, photo, reponse, choix, min, max, unite, score, poids, visite_seule, nom, nom_nl, modifie_le, par)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [$id, 't' . $id, $module, $g['photo'], $g['reponse'], $choix, $g['min'], $g['max'], $g['unite'],
            $g['score'] ? 1 : 0, $g['poids'], 0, mb_substr($nomActuel, 0, 190), $nlActuel, $maintenant, 'Siège']);
    } else {
        Db::exec('UPDATE con_controle SET module = ?, photo = ?, reponse = ?, choix = ?, min = ?, max = ?, unite = ?, score = ?, poids = ?, nom = ?, nom_nl = ?,
            modifie_le = ?, par = ? WHERE tfb_task_id = ?', [$module, $g['photo'], $g['reponse'], $choix, $g['min'], $g['max'], $g['unite'], $g['score'] ? 1 : 0,
            $g['poids'], mb_substr($nomChange ? (string) $nom : ($nomActuel !== '' ? $nomActuel : $c['nom']), 0, 190), $nlChange ? $nl : $c['nomNl'],
            $maintenant, 'Siège', $id]);
    }
    vtRelireSiEcrit($ops);
    // Une tâche du magasin est seulement rangée : son `moduleNom` n'est pas gardé (TF Buddy n'a pas de sous-catégorie à ce nom).
    // Celui d'une tâche de visite déplacée l'est, par vtStructure, sous le nom qu'a la sous-catégorie chez TF Buddy.
    journalAdd('Admin', 'Visites', null, 'Contrôle « ' . ($nomChange ? $nom : $nomActuel) . ' » (tâche TF Buddy n° ' . $id . ') réglé');
    return ['ok' => true, 'controle' => vtControleRelu($id), 'operations' => $ops];
}

/**
 * POST /visites/controles {nom, nomNl, module, moduleNom?, photo, reponse, choix, min, max, unite, score, poids, ref?, description?} (siège) :
 * crée la tâche de visite (la structure « Visites › Visites › <module> », POST /tasks, le néerlandais) et sa ligne
 * con_controle, inscrite dès la création ; ne l'ajoute à aucun type. 201 {ok, controle, operations} ; 422 demande illisible ;
 * 409 une tâche de visite de même référence, ou de même module et même nom, existe déjà, ou porte fermée (VT_FERME, rien
 * d'écrit) ; 424 avec les opérations.
 */
function wr_visites_controle_post(): array
{
    if (vtEcrituresOuvertes() === null) { return vtFermeRefus(); }
    ensureVisitesTfb();
    $b = body();
    $d = vtControleDemande(['module' => $b['module'] ?? '', 'moduleNom' => $b['moduleNom'] ?? null, 'tache' => null, 'nouvelle' => $b]);
    if (is_string($d)) { return vtRefus(422, $d); }
    $g = vtReglageNormalise($b, ['photo' => 'aucune', 'reponse' => 'etat', 'choix' => [], 'score' => true, 'poids' => 1]);
    if (is_string($g)) { return vtRefus(422, $g); }
    $n = array_merge($d['nouvelle'], $g);
    $deja = vtControleExistant($n, $d['module']);
    if ($deja !== null) { return vtRefus(409, 'Ce contrôle existe déjà : tâche TF Buddy n° ' . $deja['tfb'] . ' « ' . $deja['nom'] . ' »') + ['tache' => $deja['tfb']]; }
    $ops = [];
    $voulus = $d['moduleNom'] !== null ? [$d['module'] => $d['moduleNom']] : [];
    $trouves = [];
    $subs = vtStructure([$d['module']], true, $ops, $e, $voulus, $trouves);
    foreach ($trouves as $m => $nomTfb) { vtModuleNomGarder((string) $m, $nomTfb); }
    if (!isset($subs[$d['module']])) { return vtRefus(VT_REFUS_TFB, 'Structure « ' . VT_SECTION_NOM . ' » : ' . ($e ?? 'sous-catégorie ' . vtModuleNomPour($d['module'], $voulus) . ' absente'), $ops); }
    $id = vtTacheCreer($d['module'], $n, $subs[$d['module']], $ops);
    if (is_string($id)) { return vtRefus(VT_REFUS_TFB, $id, $ops); }
    if ($n['nomNl'] !== null) {
        $e = vtNlEcrire($id, $n['nom'], $n['nomNl'], $ops);
        if ($e !== null) { return vtRefus(VT_REFUS_TFB, $e . ' (la tâche n° ' . $id . ' est créée : le néerlandais se règle dans Contrôles)', $ops) + ['tache' => $id]; }
        vtNlGarder($id, $n['nomNl']);
    }
    vtTaches(true);
    journalAdd('Admin', 'Visites', null, 'Contrôle « ' . $n['nom'] . ' » créé dans TF Buddy (tâche n° ' . $id . ')');
    http_response_code(201);
    return ['ok' => true, 'controle' => vtControleRelu($id), 'operations' => $ops];
}

// La visite elle-même dans TF Buddy : réunion de la visio, sujets liés, revues de tâche (lot A, 18/12/2026).
require_once __DIR__ . '/visites_tfb_sync.php';
