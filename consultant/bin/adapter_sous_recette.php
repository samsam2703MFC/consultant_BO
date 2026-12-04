#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Adapte une sous-recette de TF Buddy d'après un plan (04/12/2026, Sam : la « Ganache Noisette » devient l'« Enrobage
 * rocher noisette »), avec le compte admin du cockpit (ErpApi, Paramètres › ERP) :
 *   - PATCH /subrecipes/{id} : le nom, le rendement, les matières et les étapes du plan (le stockage, la catégorie,
 *     l'unité et les types de préparation repartent tels que lus : le contrat remplace tout ce qu'on n'envoie pas) ;
 *   - PATCH /recipes/{id} des recettes de produit nommées par le plan : leurs lignes telles que lues, les étapes du plan.
 * TF Buddy refait les coûts dans la même écriture (contrat du 26/11/2026, consultant/docs/audit-api-ecriture-recettes.md).
 *
 *   php consultant/bin/adapter_sous_recette.php               essai à blanc : lit tout, dit ce qui changerait
 *   php consultant/bin/adapter_sous_recette.php --appliquer   écrit, puis relit
 *   options : --plan=chemin.json    par défaut consultant/docs/recettes/enrobage-rocher-noisette.json
 *             --choix64=…           « clé:numéro » séparés par des virgules, en base64 : la matière à prendre pour une
 *                                   ligne du plan (le champ « choix » de l'action GitHub : rien de ce qu'on y tape
 *                                   n'arrive tel quel dans la commande)
 *             --racine=/var/www/…   --rapport=chemin.json (le détail : corps envoyés, coûts par magasin)
 *
 * Les matières : une ligne du plan nomme sa matière par son numéro (et son nom, vérifié), sinon par des mots cherchés
 * dans les noms des matières en grammes. Une seule matière trouvée : elle est prise. Aucune ou plusieurs : RIEN n'est
 * écrit, l'essai liste les matières proches, et « choix » tranche. Aucune matière n'est créée ici (il lui faudrait un
 * prix, que le plan ne connaît pas).
 *
 * Prudence : la sous-recette est relue avant d'écrire ; un autre nom que ceux du plan, une sous-recette imbriquée ou
 * des compétences requises arrêtent tout ; une écriture ne compte que si la relecture la montre. Relancer ne réécrit
 * rien de ce qui est en place. La sortie standard ne porte ni prix ni jeton (les journaux d'actions sont publics).
 *
 * Sortie : 0 tout bon ; 1 une matière à choisir, un refus ou une relecture différente ; 2 rien de lu (compte, plan).
 */

const ASR_GRAMME = 3;   // id_unit des grammes dans TF Buddy (4 = ml, 5 = pièce)

/** Un nom comparable : minuscules, sans accents, tout signe devenu espace. */
function asrNorm(string $s): string
{
    $s = mb_strtolower(trim($s));
    // Les accents du français d'abord, à la main : le serveur n'a pas toujours l'extension intl.
    $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'œ' => 'oe', 'æ' => 'ae']);
    if (class_exists('Normalizer')) {
        $d = Normalizer::normalize($s, Normalizer::FORM_D);
        if (is_string($d)) { $s = preg_replace('/\p{Mn}+/u', '', $d) ?? $s; }
    }
    return trim(preg_replace('/[^a-z0-9]+/u', ' ', $s) ?? $s);
}

/** Les matières de GET /materials, quelle que soit l'enveloppe : [id => {id, nom, unite (id_unit ou null)}]. */
function asrMatieres(mixed $r): array
{
    if (is_array($r) && !array_is_list($r)) {
        foreach (['data', 'materials', 'items', 'rows'] as $k) { if (is_array($r[$k] ?? null)) { $r = $r[$k]; break; } }
    }
    $l = [];
    foreach ((array) $r as $m) {
        if (!is_array($m)) { continue; }
        $id = $m['id'] ?? $m['id_material'] ?? null;
        $nom = $m['name'] ?? $m['base_name'] ?? null;
        if (!is_numeric($id) || !is_string($nom) || trim($nom) === '') { continue; }
        $u = $m['id_unit'] ?? null;
        if (!is_numeric($u)) {
            $un = asrNorm((string) ($m['unit_name'] ?? (is_string($m['unit'] ?? null) ? $m['unit'] : '')));
            $u = ['g' => 3, 'ml' => 4, 'pcs' => 5, 'szt' => 5][$un] ?? null;
        }
        $l[(int) $id] = ['id' => (int) $id, 'nom' => trim($nom), 'unite' => $u === null ? null : (int) $u];
    }
    return $l;
}

/** Le champ « choix » : « c823:745, huile:812 » en base64 → [clé => numéro] ; null s'il est illisible. */
function asrChoix(string $b64): ?array
{
    if ($b64 === '') { return []; }
    $t = base64_decode($b64, true);
    if (!is_string($t)) { return null; }
    $o = [];
    foreach (preg_split('/[,;\s]+/', trim($t)) ?: [] as $p) {
        if ($p === '') { continue; }
        if (preg_match('/^([a-z0-9]{1,20})[:=](\d{1,9})$/', $p, $m) !== 1) { return null; }
        $o[$m[1]] = (int) $m[2];
    }
    return $o;
}

/** Une matière dont le nom porte tous les mots d'une des listes de `cherche`, et aucun de `sauf`. */
function asrCorrespond(string $nomNorm, array $ligne): bool
{
    foreach ((array) ($ligne['sauf'] ?? []) as $x) { if (str_contains($nomNorm, asrNorm((string) $x))) { return false; } }
    foreach ((array) ($ligne['cherche'] ?? []) as $mots) {
        $tous = $mots !== [];
        foreach ((array) $mots as $w) { if (!str_contains($nomNorm, asrNorm((string) $w))) { $tous = false; break; } }
        if ($tous) { return true; }
    }
    return false;
}

/**
 * Chaque ligne du plan et sa matière. Rend {lignes : [{cle, libelle, quantite, id, nom}], manques : [{cle, libelle,
 * raison, candidats : [{id, nom}]}]} ; une ligne manquante suffit à ne rien écrire. Fonction pure.
 */
function asrResoudre(array $plan, array $matieres, array $choix = []): array
{
    $lignes = []; $manques = [];
    $grammes = array_filter($matieres, static fn ($m) => $m['unite'] === ASR_GRAMME);
    $court = static fn (array $l) => array_values(array_map(static fn ($m) => ['id' => $m['id'], 'nom' => $m['nom']], array_slice($l, 0, 12)));
    foreach ((array) ($plan['matieres'] ?? []) as $p) {
        $cle = (string) ($p['cle'] ?? '');
        $base = ['cle' => $cle, 'libelle' => (string) ($p['libelle'] ?? $cle), 'quantite' => (float) ($p['quantite'] ?? 0)];
        $proches = [];
        foreach ($grammes as $m) {
            foreach ((array) ($p['indices'] ?? []) as $w) { if (str_contains(asrNorm($m['nom']), asrNorm((string) $w))) { $proches[$m['id']] = $m; break; } }
        }
        $prise = null; $raison = '';
        if (isset($choix[$cle])) {
            $m = $matieres[$choix[$cle]] ?? null;
            if ($m === null) { $raison = 'le choix n° ' . $choix[$cle] . ' n\'est pas une matière de TF Buddy'; }
            elseif ($m['unite'] !== ASR_GRAMME) { $raison = 'le choix n° ' . $m['id'] . ' « ' . $m['nom'] . ' » n\'est pas compté en grammes'; }
            else { $prise = $m; }
        } elseif (is_int($p['id'] ?? null)) {
            $m = $matieres[$p['id']] ?? null;
            if ($m === null) { $raison = 'la matière n° ' . $p['id'] . ' n\'existe plus'; }
            elseif (asrNorm($m['nom']) !== asrNorm((string) ($p['nom'] ?? ''))) { $raison = 'la matière n° ' . $p['id'] . ' s\'appelle « ' . $m['nom'] . ' », pas « ' . ($p['nom'] ?? '') . ' »'; }
            elseif ($m['unite'] !== ASR_GRAMME) { $raison = 'la matière n° ' . $p['id'] . ' n\'est pas comptée en grammes'; }
            else { $prise = $m; }
        } else {
            $trouvees = array_values(array_filter($grammes, static fn ($m) => asrCorrespond(asrNorm($m['nom']), $p)));
            if (count($trouvees) === 1) { $prise = $trouvees[0]; }
            elseif ($trouvees === []) { $raison = 'aucune matière en grammes ne porte ce nom'; }
            else { $raison = 'plusieurs matières possibles'; $proches = array_column($trouvees, null, 'id'); }
        }
        if ($prise === null) { $manques[] = $base + ['raison' => $raison, 'candidats' => $court(array_values($proches))]; continue; }
        $lignes[] = $base + ['id' => $prise['id'], 'nom' => $prise['nom']];
    }
    $ids = array_column($lignes, 'id');
    foreach (array_keys(array_filter(array_count_values($ids), static fn ($n) => $n > 1)) as $double) {
        $manques[] = ['cle' => '', 'libelle' => 'matière n° ' . $double, 'raison' => 'prise par deux lignes du plan', 'candidats' => []];
    }
    return ['lignes' => $lignes, 'manques' => $manques];
}

/** Les étapes lues ({step_number, step_description} ou des textes) : les textes, dans l'ordre. */
function asrEtapes(mixed $etapes): array
{
    $l = [];
    foreach (array_values((array) $etapes) as $i => $e) {
        if (is_string($e)) { $t = trim($e); $n = (float) $i; }
        elseif (is_array($e)) { $t = trim((string) ($e['step_description'] ?? ($e['description'] ?? ''))); $n = is_numeric($e['step_number'] ?? null) ? (float) $e['step_number'] : (float) $i; }
        else { continue; }
        if ($t !== '') { $l[] = [$n, $i, $t]; }
    }
    usort($l, static fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
    return array_column($l, 2);
}

/** Les types de préparation lus, dans la forme du contrat : {id, duration_second}. */
function asrTypes(mixed $types): array
{
    $l = [];
    foreach ((array) $types as $t) { if (is_array($t) && is_numeric($t['id'] ?? null)) { $l[] = ['id' => (int) $t['id'], 'duration_second' => (int) ($t['duration_second'] ?? 0)]; } }
    return $l;
}

/** Une ligne lue, dans la forme du contrat ({id, quantity, connection_id, waste_amount_perc}) ; null si illisible. */
function asrLigne(mixed $e, bool $sousRecette): ?array
{
    if (!is_array($e) || !is_numeric($e['id'] ?? null) || !is_numeric($e['quantity'] ?? null)) { return null; }
    $o = ['id' => (int) $e['id'], 'quantity' => (float) $e['quantity']];
    if (is_numeric($e['connection_id'] ?? null)) { $o['connection_id'] = (int) $e['connection_id']; }
    if (!$sousRecette && is_numeric($e['waste_amount_perc'] ?? null)) { $o['waste_amount_perc'] = (float) $e['waste_amount_perc']; }
    return $o;
}

/** Les lignes de matières d'un objet lu, [id => quantité], pour comparer. */
function asrQuantites(mixed $lignes): array
{
    $q = [];
    foreach ((array) $lignes as $e) { if (is_array($e) && is_numeric($e['id'] ?? null)) { $q[(int) $e['id']] = round((float) ($e['quantity'] ?? 0), 4); } }
    ksort($q);
    return $q;
}

/**
 * Le corps de PATCH /subrecipes/{id}. Rend {corps, deja (tout est déjà en place), erreur}. Fonction pure.
 * Une matière gardée repart avec sa ligne (connection_id) et sa perte lues ; une matière neuve part sans perte.
 */
function asrCorpsSous(array $plan, array $lu, array $lignes): array
{
    $sr = (array) ($plan['sous_recette'] ?? []);
    $rien = static fn (string $e) => ['corps' => null, 'deja' => false, 'erreur' => $e];
    $nom = asrNorm((string) ($lu['name'] ?? ''));
    if ($nom === '' || !in_array($nom, [asrNorm((string) ($sr['nom_actuel'] ?? '')), asrNorm((string) ($sr['nom'] ?? ''))], true)) {
        return $rien('la sous-recette n° ' . ($sr['id'] ?? '?') . ' s\'appelle « ' . ($lu['name'] ?? '') . ' » : ce n\'est pas celle du plan');
    }
    if ((int) ($lu['id_unit'] ?? 0) !== ASR_GRAMME) { return $rien('la sous-recette n\'est pas comptée en grammes (id_unit ' . json_encode($lu['id_unit'] ?? null) . ')'); }
    foreach (['id_storage', 'id_category'] as $k) { if (!is_numeric($lu[$k] ?? null)) { return $rien('la sous-recette n\'a pas été lue en entier (« ' . $k . ' » manque) : le contrat exige ce champ'); } }
    if (array_filter((array) ($lu['subrecipes'] ?? []), 'is_array') !== []) { return $rien('la sous-recette contient elle-même une sous-recette, que le plan ne prévoit pas'); }
    foreach (['competences', 'required_competences'] as $k) { if (!empty($lu[$k])) { return $rien('la sous-recette a des compétences requises, que cette écriture pourrait effacer'); } }
    $lues = [];
    foreach ((array) ($lu['materials'] ?? []) as $e) {
        $c = asrLigne($e, false);
        if ($c === null) { return $rien('une matière de la sous-recette est illisible'); }
        $lues[$c['id']] = $c;
    }
    $materials = [];
    foreach ($lignes as $l) {
        $o = ['id' => (int) $l['id'], 'quantity' => (float) $l['quantite']];
        if (isset($lues[$o['id']]['connection_id'])) { $o['connection_id'] = $lues[$o['id']]['connection_id']; }
        $o['waste_amount_perc'] = (float) ($lues[$o['id']]['waste_amount_perc'] ?? 0.0);
        $materials[] = $o;
    }
    if ($materials === []) { return $rien('le plan n\'a aucune matière'); }
    $etapes = array_values(array_map('strval', (array) ($plan['etapes'] ?? [])));
    $corps = [
        'name' => (string) $sr['nom'], 'yield_quantity' => (float) $sr['rendement'], 'id_unit' => ASR_GRAMME,
        'id_storage' => (int) $lu['id_storage'], 'id_category' => (int) $lu['id_category'],
        'materials' => $materials, 'subrecipes' => [],
        'preparation_types' => asrTypes($lu['preparation_types'] ?? []), 'preparation_steps' => $etapes,
    ];
    return ['corps' => $corps, 'deja' => asrSousPareille($corps, $lu), 'erreur' => null];
}

/** La sous-recette lue montre-t-elle le corps (nom, rendement, matières et quantités, étapes) ? */
function asrSousPareille(array $corps, mixed $lu): bool
{
    return is_array($lu)
        && trim((string) ($lu['name'] ?? '')) === $corps['name']
        && abs((float) ($lu['yield_quantity'] ?? 0) - $corps['yield_quantity']) < 0.005
        && asrQuantites($lu['materials'] ?? []) === asrQuantites($corps['materials'])
        && asrEtapes($lu['preparation_steps'] ?? []) === $corps['preparation_steps'];
}

/**
 * Le corps de PATCH /recipes/{id} d'une recette de produit qui porte la sous-recette : ses deux listes et ses types de
 * préparation tels que lus, les étapes du plan. Rend {corps, deja, erreur}. Fonction pure.
 */
function asrCorpsRecette(array $r, array $lu, int $idSous, array $etapes): array
{
    $rien = static fn (string $e) => ['corps' => null, 'deja' => false, 'erreur' => $e];
    if (asrNorm((string) ($lu['name'] ?? '')) !== asrNorm((string) ($r['nom'] ?? ''))) {
        return $rien('la recette n° ' . ($r['id'] ?? '?') . ' s\'appelle « ' . ($lu['name'] ?? '') . ' », pas « ' . ($r['nom'] ?? '') . ' »');
    }
    $corps = [];
    foreach (['materials' => false, 'subrecipes' => true] as $liste => $sous) {
        $corps[$liste] = [];
        foreach ((array) ($lu[$liste] ?? []) as $e) {
            $c = asrLigne($e, $sous);
            if ($c === null) { return $rien('une ligne de « ' . $liste . ' » est illisible : rien n\'est écrit'); }
            $corps[$liste][] = $c;
        }
    }
    if (!in_array($idSous, array_column($corps['subrecipes'], 'id'), true)) { return $rien('la recette ne porte plus la sous-recette n° ' . $idSous); }
    $corps['preparation_types'] = asrTypes($lu['preparation_types'] ?? []);
    $corps['preparation_steps'] = array_values(array_map('strval', $etapes));
    return ['corps' => $corps, 'deja' => asrEtapes($lu['preparation_steps'] ?? []) === $corps['preparation_steps'], 'erreur' => null];
}

/** Le plan est-il complet ? Rend l'erreur, ou null. */
function asrPlanErreur(mixed $plan): ?string
{
    if (!is_array($plan)) { return 'ce n\'est pas du JSON'; }
    $sr = $plan['sous_recette'] ?? null;
    if (!is_array($sr) || !is_int($sr['id'] ?? null) || trim((string) ($sr['nom'] ?? '')) === '' || trim((string) ($sr['nom_actuel'] ?? '')) === ''
        || !is_numeric($sr['rendement'] ?? null) || (float) $sr['rendement'] <= 0) { return 'sous_recette : id, nom_actuel, nom et rendement sont requis'; }
    if (!is_array($plan['matieres'] ?? null) || $plan['matieres'] === []) { return 'aucune matière'; }
    $cles = [];
    foreach ($plan['matieres'] as $m) {
        $cle = $m['cle'] ?? null;
        if (!is_string($cle) || preg_match('/^[a-z0-9]{1,20}$/', $cle) !== 1 || isset($cles[$cle])) { return 'matière sans clé, ou clé en double : ' . json_encode($cle); }
        $cles[$cle] = true;
        if (!is_numeric($m['quantite'] ?? null) || (float) $m['quantite'] <= 0) { return 'matière « ' . $cle . ' » sans quantité'; }
        if (!is_int($m['id'] ?? null) && empty($m['cherche'])) { return 'matière « ' . $cle . ' » sans numéro ni mots à chercher'; }
    }
    foreach ((array) ($plan['etapes'] ?? []) as $e) { if (!is_string($e) || trim($e) === '') { return 'une étape est vide'; } }
    foreach ((array) ($plan['recettes'] ?? []) as $r) { if (!is_int($r['id'] ?? null) || trim((string) ($r['nom'] ?? '')) === '') { return 'recettes : id et nom sont requis'; } }
    return null;
}

if (defined('ASR_TEST')) { return; }

// --- Le passage -----------------------------------------------------------------------------------------------------
$racine = dirname(__DIR__, 2);
foreach (array_slice($argv, 1) as $a) { if (str_starts_with($a, '--racine=')) { $racine = rtrim(substr($a, 9), '/'); } }
require $racine . '/shared/src/Db.php';
require $racine . '/shared/src/endpoints.php';
require $racine . '/shared/src/erp_api.php';

set_time_limit(0);
$args = array_slice($argv, 1);
$opt = static function (string $k) use ($args): ?string {
    foreach ($args as $a) { if (str_starts_with($a, '--' . $k . '=')) { return substr($a, strlen($k) + 3); } }
    return null;
};
$appliquer = in_array('--appliquer', $args, true);
$planFichier = $opt('plan') ?? $racine . '/consultant/docs/recettes/enrobage-rocher-noisette.json';
$rapportFichier = $opt('rapport');
$dire = static function (string $m): void { fwrite(STDOUT, $m . "\n"); };

$plan = json_decode((string) @file_get_contents($planFichier), true);
$e = asrPlanErreur($plan);
if ($e !== null) { fwrite(STDERR, 'plan illisible (' . $planFichier . ') : ' . $e . "\n"); exit(2); }
$choix = asrChoix((string) ($opt('choix64') ?? ''));
if ($choix === null) { fwrite(STDERR, "choix illisible : attendu « clé:numéro », séparés par des virgules.\n"); exit(2); }
if (!ErpApi::disponible()) {
    fwrite(STDERR, "compte admin de l'ERP non configuré (cockpit, Paramètres › ERP) : rien n'est lu ni écrit.\n");
    exit(2);
}
$sr = $plan['sous_recette'];
$idSous = (int) $sr['id'];
$dire(($appliquer ? 'ÉCRITURE' : 'ESSAI À BLANC (rien n\'est écrit)') . ' — plan ' . ($plan['version'] ?? '?') . ' : sous-recette n° ' . $idSous
    . ' « ' . $sr['nom_actuel'] . ' » → « ' . $sr['nom'] . ' »');

$rapport = ['mode' => $appliquer ? 'appliquer' : 'essai à blanc', 'debut' => date('c'), 'plan' => $planFichier, 'choix' => $choix];
$sortie = 0;
$finir = static function (int $code) use (&$rapport, $rapportFichier, $dire): never {
    $rapport['fin'] = date('c');
    $rapport['sortie'] = $code;
    if ($rapportFichier !== null) {
        @file_put_contents($rapportFichier, json_encode($rapport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @chmod($rapportFichier, 0600);
        $dire('Rapport : ' . $rapportFichier);
    }
    exit($code);
};
/** Le coût de la sous-recette dans chaque magasin : le montant va au rapport, la sortie dit seulement s'il est complet. */
$couts = static function (string $quand) use ($idSous, &$rapport, $dire): void {
    $shops = ErpApi::get('/shops');
    $ids = [];
    foreach ((array) $shops as $s) { if (is_array($s) && is_numeric($s['id'] ?? null)) { $ids[] = (int) $s['id']; } }
    foreach ($ids as $s) {
        $c = ErpApi::get('/shops/' . $s . '/recipes/' . $idSous . '/cost');
        if (!is_array($c)) { $dire('  coût, magasin ' . $s . ' : illisible'); continue; }
        $rapport['couts'][$quand][$s] = ['cost_net' => $c['cost_net'] ?? null, 'yield_quantity' => $c['yield_quantity'] ?? null,
            'cost_complete' => $c['cost_complete'] ?? null, 'cost_status' => $c['cost_status'] ?? null, 'missing_materials' => $c['missing_materials'] ?? null];
        $manque = [];
        foreach ((array) ($c['missing_materials'] ?? []) as $m) { $manque[] = is_array($m) ? (string) ($m['name'] ?? $m['id'] ?? '?') : (string) $m; }
        $dire('  coût ' . $quand . ', magasin ' . $s . ' : ' . (!empty($c['cost_complete']) ? 'complet' : 'incomplet')
            . ($manque !== [] ? ' (sans prix : ' . implode(', ', $manque) . ')' : ''));
    }
};

// 1. Les matières du plan.
$brut = ErpApi::get('/materials');
if ($brut === null) { fwrite(STDERR, 'lecture des matières impossible : ' . (ErpApi::$lastError ?? '?') . "\n"); $finir(2); }
$matieres = asrMatieres($brut);
$dire(count($matieres) . ' matières lues dans TF Buddy');
if ($matieres === []) { fwrite(STDERR, "la liste des matières est vide ou d'une forme inconnue : rien n'est fait.\n"); $finir(2); }
// La liste ne dit pas toujours l'unité : on la lit sur la fiche des matières que le plan pourrait prendre.
$aLire = [];
foreach ($matieres as $m) {
    if ($m['unite'] !== null) { continue; }
    $n = asrNorm($m['nom']);
    foreach ($plan['matieres'] as $p) {
        $vise = ($p['id'] ?? null) === $m['id'] || ($choix[$p['cle']] ?? null) === $m['id'] || asrCorrespond($n, $p);
        foreach ((array) ($p['indices'] ?? []) as $w) { $vise = $vise || str_contains($n, asrNorm((string) $w)); }
        if ($vise) { $aLire[$m['id']] = '/materials/' . $m['id']; break; }
    }
}
foreach (ErpApi::getParallele(array_slice($aLire, 0, 80, true)) as $id => $f) {
    $f = is_array($f) && is_array($f['material'] ?? null) ? $f['material'] : $f;
    if (is_array($f) && is_numeric($f['id_unit'] ?? null)) { $matieres[$id]['unite'] = (int) $f['id_unit']; }
}
$res = asrResoudre($plan, $matieres, $choix);
$rapport['matieres'] = $res;
foreach ($res['lignes'] as $l) { $dire('  ✓ ' . $l['libelle'] . ' : ' . $l['quantite'] . ' g de la matière n° ' . $l['id'] . ' « ' . $l['nom'] . ' »'); }
foreach ($res['manques'] as $m) {
    $dire('  ! ' . $m['libelle'] . ' — ' . $m['raison'] . ($m['cle'] !== '' ? ' (clé « ' . $m['cle'] . ' »)' : ''));
    foreach ($m['candidats'] as $c) { $dire('      proche : n° ' . $c['id'] . ' « ' . $c['nom'] . ' »'); }
}

// 2. La sous-recette, telle qu'elle est.
$lu = ErpApi::get('/subrecipes/' . $idSous);
if (!is_array($lu) || $lu === []) { fwrite(STDERR, 'lecture de la sous-recette impossible : ' . (ErpApi::$lastError ?? 'réponse vide') . "\n"); $finir(2); }
$rapport['avant'] = array_intersect_key($lu, array_flip(['id', 'name', 'id_unit', 'yield_quantity', 'id_storage', 'id_category', 'materials', 'subrecipes', 'preparation_types', 'preparation_steps']));
$dire('Aujourd\'hui : « ' . ($lu['name'] ?? '') . ' », rendement ' . ($lu['yield_quantity'] ?? '?') . ' g, ' . count((array) ($lu['materials'] ?? [])) . ' matières, '
    . count(asrEtapes($lu['preparation_steps'] ?? [])) . ' étapes');
if ($res['manques'] !== []) {
    $dire("\nRien n'est écrit : " . count($res['manques']) . ' matière(s) à trancher. Relancer avec « choix » = clé:numéro (ex. '
        . ($res['manques'][0]['cle'] ?: 'c823') . ':123), ou créer la matière dans TF Buddy.');
    $finir(1);
}
$s = asrCorpsSous($plan, $lu, $res['lignes']);
if ($s['erreur'] !== null) { $dire('Rien n\'est écrit : ' . $s['erreur']); $rapport['erreur'] = $s['erreur']; $finir(1); }
$rapport['corps_sous_recette'] = $s['corps'];
$total = array_sum(array_column($s['corps']['materials'], 'quantity'));
$dire('Après : « ' . $s['corps']['name'] . ' », rendement ' . $s['corps']['yield_quantity'] . ' g (matières : ' . $total . ' g), '
    . count($s['corps']['materials']) . ' matières, ' . count($s['corps']['preparation_steps']) . ' étapes');

// 3. Les recettes de produit dont les étapes décrivent la sous-recette.
$recettes = [];
foreach ((array) ($plan['recettes'] ?? []) as $r) {
    $rl = ErpApi::get('/recipes/' . (int) $r['id']);
    if (!is_array($rl) || $rl === []) { $dire('  ! recette n° ' . $r['id'] . ' illisible : ' . (ErpApi::$lastError ?? 'réponse vide')); $sortie = 1; continue; }
    $c = asrCorpsRecette($r, $rl, $idSous, (array) ($r['etapes'] ?? $plan['etapes'] ?? []));
    if ($c['erreur'] !== null) { $dire('  ! ' . $c['erreur'] . ' : ses étapes ne sont pas touchées'); $sortie = 1; continue; }
    $recettes[] = ['r' => $r, 'c' => $c, 'avant' => asrEtapes($rl['preparation_steps'] ?? [])];
    $dire('  recette n° ' . $r['id'] . ' « ' . $r['nom'] . ' » : ' . ($c['deja'] ? 'étapes déjà en place' : 'ses ' . count(asrEtapes($rl['preparation_steps'] ?? []))
        . ' étapes remplacées par ' . count($c['corps']['preparation_steps'])));
}
$rapport['recettes'] = array_map(static fn ($x) => ['id' => $x['r']['id'], 'etapes_avant' => $x['avant'], 'corps' => $x['c']['corps'], 'deja' => $x['c']['deja']], $recettes);

if (!$appliquer) {
    $dire("\n" . ($s['deja'] ? 'La sous-recette est déjà en place.' : 'La sous-recette serait écrite.') . ' Pour écrire : ECRIRE.');
    $finir($sortie);
}

// 4. L'écriture, puis la relecture.
$couts('avant');
if ($s['deja']) {
    $dire('= sous-recette déjà en place');
} else {
    $w = ErpApi::ecrire('PATCH', '/subrecipes/' . $idSous, $s['corps']);
    if ($w['erreur'] !== null) { $dire('! sous-recette refusée : ' . $w['erreur']); $rapport['refus'] = $w['erreur']; $finir(1); }
    usleep(300_000);
    $relu = ErpApi::get('/subrecipes/' . $idSous);
    $rapport['apres'] = is_array($relu) ? array_intersect_key($relu, $rapport['avant']) : null;
    if (!asrSousPareille($s['corps'], $relu)) { $dire('? sous-recette écrite, mais la relecture ne la montre pas telle quelle : les recettes ne sont pas touchées'); $finir(1); }
    $dire('✓ sous-recette écrite et relue');
}
foreach ($recettes as $x) {
    $id = (int) $x['r']['id'];
    if ($x['c']['deja']) { $dire('= recette n° ' . $id . ' : étapes déjà en place'); continue; }
    $w = ErpApi::ecrire('PATCH', '/recipes/' . $id, $x['c']['corps']);
    if ($w['erreur'] !== null) { $dire('! recette n° ' . $id . ' refusée : ' . $w['erreur']); $sortie = 1; continue; }
    usleep(300_000);
    $relu = ErpApi::get('/recipes/' . $id);
    $bon = is_array($relu) && asrEtapes($relu['preparation_steps'] ?? []) === $x['c']['corps']['preparation_steps']
        && asrQuantites($relu['materials'] ?? []) === asrQuantites($x['c']['corps']['materials'])
        && asrQuantites($relu['subrecipes'] ?? []) === asrQuantites($x['c']['corps']['subrecipes']);
    $dire(($bon ? '✓ recette n° ' . $id . ' : étapes écrites et relues' : '? recette n° ' . $id . ' : écrite, mais la relecture diffère'));
    if (!$bon) { $sortie = 1; }
}
$couts('après');
$finir($sortie);
