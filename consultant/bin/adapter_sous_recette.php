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
 *             --prix64=…            « clé:prix/quantité » séparés par des virgules, en base64 (ex. c823:89.50/10kg) : le
 *                                   prix d'achat HT d'un conditionnement, en g ou en kg. Il ne vit pas dans le plan :
 *                                   le dépôt est public.
 *             --recettes64=…        des numéros de recettes du plan, séparés par des virgules, en base64 : seules
 *                                   celles-là sont lues et écrites (vide : toutes celles du plan)
 *             --racine=/var/www/…   --rapport=chemin.json (le détail : corps envoyés, coûts par magasin)
 *
 * Les matières : une ligne du plan nomme sa matière par son numéro (et son nom, vérifié), sinon par des mots cherchés
 * dans les noms des matières en grammes. Une seule matière trouvée : elle est prise. Plusieurs : RIEN n'est écrit,
 * l'essai liste les matières proches, et « choix » tranche. Aucune : la ligne qui porte un bloc « creer » (nom, matière
 * modèle pour la catégorie et l'origine, TVA, allergènes) est créée par POST /materials, avec son prix de référence —
 * sans prix donné, rien n'est créé ni écrit. Une matière trouvée sans prix de référence reçoit celui qu'on donne ; un
 * prix déjà là n'est jamais remplacé.
 *
 * Prudence : la sous-recette est relue avant d'écrire ; un autre nom que ceux du plan, une sous-recette imbriquée ou
 * des compétences requises arrêtent tout ; une écriture ne compte que si la relecture la montre. Relancer ne réécrit
 * rien de ce qui est en place, ni ne recrée une matière (son nom la fait retrouver). La sortie standard ne porte ni prix
 * ni jeton (les journaux d'actions sont publics).
 *
 * Créer la sous-recette (04/12/2026, Sam : la « Ganache Montée », 50 g par bûche) : un plan dont « sous_recette » porte
 * « creer » (la sous-recette modèle, pour le stockage, la catégorie et la marque) au lieu d'un numéro. Elle est cherchée
 * par son nom dans GET /subrecipes : absente, elle est créée (POST /subrecipes) ; présente, elle est mise au plan comme
 * une autre. Une recette du plan qui porte « quantite » reçoit la sous-recette pour ce poids (ou voit son poids corrigé) ;
 * « etapes » : false lui laisse ses propres étapes.
 *
 * Remplacer un prix (04/12/2026, Sam : le Callebaut 811) : une ligne du plan marquée « remplacer_prix » donne à sa
 * matière (celle de son numéro, de ses mots ou du « choix ») le prix donné au lancement, même par-dessus un prix : la route centrale des matières OPEN
 * (PATCH /admin/open-material-prices/{id}), puis, si la relecture ne le montre pas, le prix de référence de la fiche
 * (PATCH /materials/{id}) et le prix des magasins qui s'en écartent (POST /materials/{id}/manual-price).
 *
 * Poser des allergènes (05/12/2026, Sam : lait et soja sur le Callebaut 811) : une ligne nommée par son numéro qui
 * porte « allergenes » les reçoit EN PLUS de ceux que la matière a déjà (PATCH /materials/{id}, la liste entière : le
 * contrat la remplace) ; ceux qu'elle a sont lus dans le coût de la sous-recette, où ils sont relus ensuite. Un
 * allergène lu que GET /allergens ne connaît pas arrête l'écriture : aucun n'est jamais retiré.
 *
 * Renommer une matière (05/12/2026, Sam : la « Crème debic 40 % » devient « Crème fraiche 40% ») : une ligne nommée par
 * son numéro qui porte « renommer » accepte la matière sous son nom d'avant (« nom ») ou sous le nouveau, et lui donne
 * le nouveau (PATCH /materials/{id} {name}), relu sur sa fiche ; rien si une autre matière porte déjà ce nom.
 *
 * Sortie : 0 tout bon ; 1 une matière à choisir, un prix manquant, un refus ou une relecture différente ; 2 rien de lu
 * (compte, plan, champ illisible).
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

/** Le champ « recettes » : « 631, 624 » en base64 → [631, 624] ; [] s'il est vide, null s'il est illisible. */
function asrNumeros(string $b64): ?array
{
    if ($b64 === '') { return []; }
    $t = base64_decode($b64, true);
    if (!is_string($t)) { return null; }
    $o = [];
    foreach (preg_split('/[,;\s]+/', trim($t)) ?: [] as $p) {
        if ($p === '') { continue; }
        if (preg_match('/^\d{1,9}$/', $p) !== 1) { return null; }
        $o[(int) $p] = (int) $p;
    }
    return array_values($o);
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
 * raison, absente (aucune matière de ce nom : elle peut être créée), candidats : [{id, nom}]}]}. Fonction pure.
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
        $prise = null; $raison = ''; $absente = false;
        if (isset($choix[$cle])) {
            $m = $matieres[$choix[$cle]] ?? null;
            if ($m === null) { $raison = 'le choix n° ' . $choix[$cle] . ' n\'est pas une matière de TF Buddy'; }
            elseif ($m['unite'] !== ASR_GRAMME) { $raison = 'le choix n° ' . $m['id'] . ' « ' . $m['nom'] . ' » n\'est pas compté en grammes'; }
            else { $prise = $m; }
        } elseif (is_int($p['id'] ?? null)) {
            $m = $matieres[$p['id']] ?? null;
            if ($m === null) { $raison = 'la matière n° ' . $p['id'] . ' n\'existe plus'; }
            elseif (!in_array(asrNorm($m['nom']), array_map('asrNorm', array_filter([(string) ($p['nom'] ?? ''), (string) ($p['renommer'] ?? '')], static fn ($n) => trim($n) !== '')), true)) { $raison = 'la matière n° ' . $p['id'] . ' s\'appelle « ' . $m['nom'] . ' », pas « ' . ($p['nom'] ?? '') . ' »'; }
            elseif ($m['unite'] !== ASR_GRAMME) { $raison = 'la matière n° ' . $p['id'] . ' n\'est pas comptée en grammes'; }
            else { $prise = $m; }
        } else {
            $trouvees = array_values(array_filter($grammes, static fn ($m) => asrCorrespond(asrNorm($m['nom']), $p)));
            if (count($trouvees) === 1) { $prise = $trouvees[0]; }
            elseif ($trouvees === []) { $raison = 'aucune matière en grammes ne porte ce nom'; $absente = true; }
            else { $raison = 'plusieurs matières possibles'; $proches = array_column($trouvees, null, 'id'); }
        }
        if ($prise === null) { $manques[] = $base + ['raison' => $raison, 'absente' => $absente, 'candidats' => $court(array_values($proches))]; continue; }
        $lignes[] = $base + ['id' => $prise['id'], 'nom' => $prise['nom']];
    }
    $ids = array_column($lignes, 'id');
    foreach (array_keys(array_filter(array_count_values($ids), static fn ($n) => $n > 1)) as $double) {
        $manques[] = ['cle' => '', 'libelle' => 'matière n° ' . $double, 'raison' => 'prise par deux lignes du plan', 'absente' => false, 'candidats' => []];
    }
    return ['lignes' => $lignes, 'manques' => $manques];
}

/** Le champ « prix » : « c823:89.50/10kg, huile:14,20/5000g » en base64 → [clé => {achat_ht, quantite, unite}] ; null s'il est illisible. */
function asrPrix(string $b64): ?array
{
    if ($b64 === '') { return []; }
    $t = base64_decode($b64, true);
    if (!is_string($t)) { return null; }
    $o = [];
    // Un point-virgule, un saut de ligne, ou une virgule suivie d'une clé (« 14,20 » garde sa virgule décimale).
    foreach (preg_split('/[;\n]|,(?=\s*[a-z0-9]{1,20}\s*[:=])/i', trim($t)) ?: [] as $p) {
        $p = str_replace(' ', '', trim($p));
        if ($p === '') { continue; }
        if (preg_match('#^([a-z0-9]{1,20})[:=](\d{1,7}(?:[.,]\d{1,4})?)(?:€|eur)?/(\d{1,7}(?:[.,]\d{1,3})?)(g|kg)$#i', $p, $m) !== 1) { return null; }
        $prix = (float) str_replace(',', '.', $m[2]);
        $q = (float) str_replace(',', '.', $m[3]);
        if ($prix <= 0 || $q <= 0) { return null; }
        $o[strtolower($m[1])] = ['achat_ht' => $prix, 'quantite' => $q, 'unite' => strtolower($m[4])];
    }
    return $o;
}

/** Le prix de référence d'une matière en grammes, dans la forme du contrat : le prix d'achat HT d'un conditionnement. */
function asrPrixCorps(array $prix): array
{
    return ['reference_purchase_price_net' => (float) $prix['achat_ht'], 'reference_purchase_quantity' => (float) $prix['quantite'], 'reference_purchase_unit' => (string) $prix['unite']];
}

/** Les allergènes de GET /allergens : [code comparable => numéro] (le code et le nom mènent au même numéro). */
function asrAllergenes(mixed $r): array
{
    if (is_array($r) && !array_is_list($r)) {
        foreach (['data', 'allergens', 'items'] as $k) { if (is_array($r[$k] ?? null)) { $r = $r[$k]; break; } }
    }
    $o = [];
    foreach ((array) $r as $a) {
        if (!is_array($a) || !is_numeric($a['id'] ?? null)) { continue; }
        foreach (['code', 'name'] as $k) { if (is_string($a[$k] ?? null) && asrNorm($a[$k]) !== '') { $o[asrNorm($a[$k])] ??= (int) $a['id']; } }
    }
    return $o;
}

/**
 * Le corps de POST /materials pour une ligne du plan absente de TF Buddy : le nom du bloc « creer », en grammes, la
 * catégorie, l'origine (CENTRAL ou OPEN) et le type de la matière modèle, la TVA et les allergènes du bloc, le prix
 * d'achat donné. Rend {corps, erreur}. Fonction pure : rien n'est deviné, ce qui manque arrête la création.
 */
function asrCreation(array $ligne, ?array $modele, array $allergenes, ?array $prix): array
{
    $c = (array) ($ligne['creer'] ?? []);
    $rien = static fn (string $e) => ['corps' => null, 'erreur' => $e];
    if ($modele === null || !is_numeric($modele['id_category'] ?? null) || !in_array($modele['source_type'] ?? null, ['CENTRAL', 'OPEN'], true)) {
        return $rien('la matière modèle n° ' . ($c['comme'] ?? '?') . ' n\'a pas pu être lue (catégorie, origine)');
    }
    if ((int) ($modele['id_unit'] ?? 0) !== ASR_GRAMME) { return $rien('la matière modèle n° ' . ($c['comme'] ?? '?') . ' n\'est pas comptée en grammes'); }
    $ids = [];
    // Un allergène : son code dans TF Buddy, ou plusieurs écritures possibles du même (« soy », « soja »…).
    foreach ((array) ($c['allergenes'] ?? []) as $codes) {
        $id = null;
        foreach ((array) $codes as $code) { $id ??= $allergenes[asrNorm((string) $code)] ?? null; }
        if ($id === null) { return $rien('l\'allergène « ' . implode(' / ', (array) $codes) . ' » n\'existe pas dans TF Buddy (connus : ' . implode(', ', array_keys($allergenes)) . ')'); }
        $ids[] = $id;
    }
    // Le prix en dernier : un essai sans prix dit déjà si le modèle et les allergènes sont bons.
    if ($prix === null) { return $rien('son prix d\'achat n\'est pas donné (champ « prix » : ' . ($ligne['cle'] ?? '?') . ':prix/quantité, ex. ' . ($ligne['cle'] ?? 'cle') . ':89.50/10kg)'); }
    $corps = ['name' => trim((string) $c['nom']), 'id_category' => (int) $modele['id_category'], 'id_unit' => ASR_GRAMME, 'source_type' => (string) $modele['source_type'],
        'material_type' => in_array($modele['material_type'] ?? null, ['RAW', 'PACKAGING'], true) ? (string) $modele['material_type'] : 'RAW',
        'allergens' => array_values(array_unique($ids))];
    if (is_numeric($c['tva'] ?? null)) { $corps['vat_rates'] = [['country_code' => 'BE', 'vat_rate' => (float) $c['tva']]]; }
    return ['corps' => $corps + asrPrixCorps($prix), 'erreur' => null];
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
 * Le corps de PATCH /recipes/{id} d'une recette de produit : ses deux listes et ses types de préparation tels que lus.
 * Sans « quantite », la recette doit déjà porter la sous-recette ; avec, elle la reçoit pour ce poids (sa ligne est
 * ajoutée, ou son poids corrigé). `$etapes` : les étapes à poser, ou null pour lui laisser les siennes.
 * Rend {corps, deja, ajout (la ligne est neuve), erreur}. Fonction pure.
 */
function asrCorpsRecette(array $r, array $lu, int $idSous, ?array $etapes): array
{
    $rien = static fn (string $e) => ['corps' => null, 'deja' => false, 'ajout' => false, 'erreur' => $e];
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
    $ajout = false;
    $place = array_search($idSous, array_column($corps['subrecipes'], 'id'), true);
    if (is_numeric($r['quantite'] ?? null)) {
        if ($place === false) { $corps['subrecipes'][] = ['id' => $idSous, 'quantity' => (float) $r['quantite']]; $ajout = true; }
        else { $corps['subrecipes'][$place]['quantity'] = (float) $r['quantite']; }
    } elseif ($place === false) {
        return $rien('la recette ne porte plus la sous-recette n° ' . $idSous);
    }
    $lues = asrEtapes($lu['preparation_steps'] ?? []);
    $corps['preparation_types'] = asrTypes($lu['preparation_types'] ?? []);
    $corps['preparation_steps'] = $etapes === null ? $lues : array_values(array_map('strval', $etapes));
    $deja = $lues === $corps['preparation_steps'] && asrQuantites($lu['subrecipes'] ?? []) === asrQuantites($corps['subrecipes']);
    return ['corps' => $corps, 'deja' => $deja, 'ajout' => $ajout, 'erreur' => null];
}

/** Les sous-recettes de GET /subrecipes, quelle que soit l'enveloppe : [numéro => nom]. */
function asrSousRecettes(mixed $r): array
{
    if (is_array($r) && !array_is_list($r)) {
        foreach (['data', 'subrecipes', 'recipes', 'items', 'rows'] as $k) { if (is_array($r[$k] ?? null)) { $r = $r[$k]; break; } }
    }
    $l = [];
    foreach ((array) $r as $x) {
        if (!is_array($x)) { continue; }
        $id = $x['id'] ?? $x['id_recipe'] ?? null;
        $nom = $x['name'] ?? null;
        if (is_numeric($id) && is_string($nom) && trim($nom) !== '') { $l[(int) $id] = trim($nom); }
    }
    return $l;
}

/**
 * Le corps de POST /subrecipes : la sous-recette du plan, en grammes, rangée (stockage, catégorie, marque) comme la
 * sous-recette modèle ; `$marque` sert quand la fiche du modèle ne dit pas la sienne. Rend {corps, erreur}. Fonction pure.
 */
function asrCorpsCreation(array $plan, ?array $modele, ?int $marque, array $lignes): array
{
    $sr = (array) ($plan['sous_recette'] ?? []);
    $comme = $sr['creer']['comme'] ?? '?';
    $rien = static fn (string $e) => ['corps' => null, 'erreur' => $e];
    if ($modele === null) { return $rien('la sous-recette modèle n° ' . $comme . ' n\'a pas pu être lue'); }
    foreach (['id_storage', 'id_category'] as $k) { if (!is_numeric($modele[$k] ?? null) || (int) $modele[$k] <= 0) { return $rien('la sous-recette modèle n° ' . $comme . ' ne dit pas « ' . $k . ' »'); } }
    $marque = is_numeric($modele['id_brand'] ?? null) && (int) $modele['id_brand'] > 0 ? (int) $modele['id_brand'] : $marque;
    if ($marque === null || $marque <= 0) { return $rien('la marque (id_brand) n\'a pu être lue ni sur la sous-recette modèle ni sur les magasins'); }
    $materials = [];
    foreach ($lignes as $l) { $materials[] = ['id' => (int) $l['id'], 'quantity' => (float) $l['quantite'], 'waste_amount_perc' => 0.0]; }
    if ($materials === []) { return $rien('le plan n\'a aucune matière'); }
    return ['corps' => [
        'id_brand' => $marque, 'name' => trim((string) $sr['nom']), 'is_subrecipe' => 1, 'id_unit' => ASR_GRAMME, 'yield_quantity' => (float) $sr['rendement'],
        'id_category' => (int) $modele['id_category'], 'id_storage' => (int) $modele['id_storage'],
        'materials' => $materials, 'subrecipes' => [],
        'preparation_steps' => array_values(array_map('strval', (array) ($plan['etapes'] ?? []))),
    ], 'erreur' => null];
}

/** Un nombre dans la forme des champs texte du contrat : « 9.9 », « 1 », sans zéro de trop. */
function asrNombre(float $x): string
{
    $t = rtrim(rtrim(number_format($x, 4, '.', ''), '0'), '.');
    return $t === '' ? '0' : $t;
}

/** Les grammes du conditionnement d'un prix donné. */
function asrPrixGrammes(array $prix): float
{
    return (float) $prix['quantite'] * ($prix['unite'] === 'kg' ? 1000.0 : 1.0);
}

/** Le prix d'un gramme d'après le prix d'achat donné. */
function asrPrixUnitaire(array $prix): float
{
    return (float) $prix['achat_ht'] / asrPrixGrammes($prix);
}

/** Un prix lu est-il le prix attendu (au dix-millième près) ? */
function asrMemePrix(mixed $lu, float $attendu): bool
{
    return is_numeric($lu) && abs((float) $lu - $attendu) <= max(1e-7, $attendu * 1e-4);
}

/** Le prix d'un gramme que le coût lu (GET /shops/{s}/recipes/{id}/cost) prend pour une matière ; null s'il ne le dit pas. */
function asrPrixDansCout(mixed $cout, int $idMatiere): ?float
{
    foreach ((array) (is_array($cout) ? ($cout['elements'] ?? []) : []) as $e) {
        if (!is_array($e) || (int) ($e['material_id'] ?? $e['ingredient_id'] ?? 0) !== $idMatiere) { continue; }
        return is_numeric($e['price_net'] ?? null) ? (float) $e['price_net'] : null;
    }
    return null;
}

/** Les allergènes (codes) qu'un coût lu donne à une matière ; null s'il ne porte pas la matière ou ne les dit pas. */
function asrAllergenesDansCout(mixed $cout, int $idMatiere): ?array
{
    foreach ((array) (is_array($cout) ? ($cout['elements'] ?? []) : []) as $e) {
        if (!is_array($e) || (int) ($e['material_id'] ?? $e['ingredient_id'] ?? 0) !== $idMatiere) { continue; }
        if (!is_array($e['allergens'] ?? null)) { return null; }
        $codes = [];
        foreach ($e['allergens'] as $a) {
            $c = is_array($a) ? ($a['code'] ?? $a['name'] ?? null) : $a;
            if (!is_string($c) || trim($c) === '') { return null; }
            $codes[] = trim($c);
        }
        return $codes;
    }
    return null;
}

/**
 * Les allergènes à poser sur une matière : ceux qu'elle a (codes lus), plus ceux demandés (un code, ou plusieurs
 * écritures du même). Rend {ids (la liste entière à envoyer), manquants (les demandés qu'elle n'a pas, en codes de
 * TF Buddy), deja, erreur}. Fonction pure : un code inconnu, lu ou demandé, arrête tout — aucun n'est retiré.
 */
function asrAllergenesAPoser(array $demandes, array $codesLus, array $carte): array
{
    $rien = static fn (string $e) => ['ids' => [], 'manquants' => [], 'deja' => false, 'erreur' => $e];
    $noms = array_flip($carte);   // un numéro → un code comparable (le dernier écrit : le code ou le nom)
    $ids = [];
    foreach ($codesLus as $c) {
        $id = $carte[asrNorm((string) $c)] ?? null;
        if ($id === null) { return $rien('l\'allergène « ' . $c . ' » que la matière porte n\'est pas dans la liste de TF Buddy : rien n\'est écrit, pour ne pas le retirer'); }
        $ids[$id] = true;
    }
    $manquants = [];
    foreach ($demandes as $codes) {
        $id = null;
        foreach ((array) $codes as $code) { $id ??= $carte[asrNorm((string) $code)] ?? null; }
        if ($id === null) { return $rien('l\'allergène « ' . implode(' / ', (array) $codes) . ' » n\'existe pas dans TF Buddy (connus : ' . implode(', ', array_keys($carte)) . ')'); }
        if (!isset($ids[$id])) { $manquants[$id] = (string) ($noms[$id] ?? $id); $ids[$id] = true; }
    }
    return ['ids' => array_keys($ids), 'manquants' => array_values($manquants), 'deja' => $manquants === [], 'erreur' => null];
}

/** Les corps des trois écritures d'un prix remplacé : la route centrale, la fiche, les magasins. Fonction pure. */
function asrPrixRemplacement(array $prix, array $magasins): array
{
    return [
        'central' => ['purchase_price_net' => asrNombre((float) $prix['achat_ht']), 'purchase_quantity' => asrNombre((float) $prix['quantite']), 'purchase_unit' => (string) $prix['unite']],
        'fiche' => asrPrixCorps($prix),
        'magasins' => ['shop_ids' => array_values(array_map('intval', $magasins)), 'pack_price' => (float) $prix['achat_ht'], 'package_size' => asrPrixGrammes($prix)],
    ];
}

/** Le plan est-il complet ? Rend l'erreur, ou null. */
function asrPlanErreur(mixed $plan): ?string
{
    if (!is_array($plan)) { return 'ce n\'est pas du JSON'; }
    $sr = $plan['sous_recette'] ?? null;
    if (!is_array($sr) || trim((string) ($sr['nom'] ?? '')) === '' || mb_strlen((string) $sr['nom']) > 255
        || !is_numeric($sr['rendement'] ?? null) || (float) $sr['rendement'] <= 0) { return 'sous_recette : nom et rendement sont requis'; }
    // Une sous-recette à adapter (son numéro et son nom d'aujourd'hui), ou à créer (la sous-recette modèle) : pas les deux.
    $creation = array_key_exists('creer', $sr);
    if ($creation && (array_key_exists('id', $sr) || !is_array($sr['creer']) || !is_int($sr['creer']['comme'] ?? null))) { return 'sous_recette : « creer » demande une sous-recette modèle (comme), sans id'; }
    if (!$creation && (!is_int($sr['id'] ?? null) || trim((string) ($sr['nom_actuel'] ?? '')) === '')) { return 'sous_recette : id et nom_actuel sont requis (ou « creer »)'; }
    if (!is_array($plan['matieres'] ?? null) || $plan['matieres'] === []) { return 'aucune matière'; }
    $cles = [];
    foreach ($plan['matieres'] as $m) {
        $cle = $m['cle'] ?? null;
        if (!is_string($cle) || preg_match('/^[a-z0-9]{1,20}$/', $cle) !== 1 || isset($cles[$cle])) { return 'matière sans clé, ou clé en double : ' . json_encode($cle); }
        $cles[$cle] = true;
        if (!is_numeric($m['quantite'] ?? null) || (float) $m['quantite'] <= 0) { return 'matière « ' . $cle . ' » sans quantité'; }
        if (!is_int($m['id'] ?? null) && empty($m['cherche'])) { return 'matière « ' . $cle . ' » sans numéro ni mots à chercher'; }
        if (array_key_exists('remplacer_prix', $m) && !is_bool($m['remplacer_prix'])) { return 'matière « ' . $cle . ' » : « remplacer_prix » est vrai ou faux'; }
        if (array_key_exists('renommer', $m) && (!is_int($m['id'] ?? null) || !is_string($m['renommer']) || trim($m['renommer']) === '' || mb_strlen($m['renommer']) > 255)) {
            return 'matière « ' . $cle . ' » : « renommer » demande une matière nommée par son numéro et un nom';
        }
        if (array_key_exists('allergenes', $m)) {
            if (!is_int($m['id'] ?? null) || !is_array($m['allergenes']) || $m['allergenes'] === []) { return 'matière « ' . $cle . ' » : « allergenes » demande une matière nommée par son numéro et une liste'; }
            foreach ($m['allergenes'] as $a) {
                if ($a === [] || $a === '') { return 'matière « ' . $cle . ' » : allergène illisible'; }
                foreach ((array) $a as $x) { if (!is_string($x) || trim($x) === '') { return 'matière « ' . $cle . ' » : allergène illisible'; } }
            }
        }
        if (array_key_exists('creer', $m)) {
            $c = $m['creer'];
            if (!is_array($c) || trim((string) ($c['nom'] ?? '')) === '' || mb_strlen((string) $c['nom']) > 255 || !is_int($c['comme'] ?? null)) { return 'matière « ' . $cle . ' » : « creer » demande un nom et une matière modèle (comme)'; }
            // Le nom créé doit se retrouver par les mots de la ligne : sinon une relance la créerait une seconde fois.
            if (is_int($m['id'] ?? null) || !asrCorrespond(asrNorm((string) $c['nom']), $m)) { return 'matière « ' . $cle . ' » : le nom à créer ne se retrouverait pas par « cherche »'; }
            foreach ((array) ($c['allergenes'] ?? []) as $a) {
                foreach ((array) $a as $x) { if (!is_string($x) || trim($x) === '') { return 'matière « ' . $cle . ' » : allergène illisible'; } }
                if ($a === []) { return 'matière « ' . $cle . ' » : allergène illisible'; }
            }
            if (isset($c['tva']) && (!is_numeric($c['tva']) || $c['tva'] < 0 || $c['tva'] > 100)) { return 'matière « ' . $cle . ' » : TVA illisible'; }
        }
    }
    foreach ((array) ($plan['etapes'] ?? []) as $e) { if (!is_string($e) || trim($e) === '') { return 'une étape est vide'; } }
    $vues = [];
    foreach ((array) ($plan['recettes'] ?? []) as $r) {
        if (!is_array($r) || !is_int($r['id'] ?? null) || trim((string) ($r['nom'] ?? '')) === '' || isset($vues[$r['id']])) { return 'recettes : id (une fois) et nom sont requis'; }
        $vues[$r['id']] = true;
        if (array_key_exists('quantite', $r) && (!is_numeric($r['quantite']) || (float) $r['quantite'] <= 0 || (float) $r['quantite'] > 99999999.99)) { return 'recette n° ' . $r['id'] . ' : quantité illisible'; }
        // Une sous-recette neuve n'est encore dans aucune recette : chacune dit le poids qu'elle en prend.
        if ($creation && !array_key_exists('quantite', $r)) { return 'recette n° ' . $r['id'] . ' : la sous-recette est à créer, la recette doit dire sa quantité'; }
        if (array_key_exists('etapes', $r) && $r['etapes'] !== false) {
            if (!is_array($r['etapes'])) { return 'recette n° ' . $r['id'] . ' : « etapes » est une liste, ou false pour garder les siennes'; }
            foreach ($r['etapes'] as $e) { if (!is_string($e) || trim($e) === '') { return 'recette n° ' . $r['id'] . ' : une étape est vide'; } }
        }
    }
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
$prix = asrPrix((string) ($opt('prix64') ?? ''));
if ($prix === null) { fwrite(STDERR, "prix illisible : attendu « clé:prix/quantité » en g ou en kg, séparés par des virgules (ex. c823:89.50/10kg).\n"); exit(2); }
$seules = asrNumeros((string) ($opt('recettes64') ?? ''));
if ($seules === null) { fwrite(STDERR, "recettes illisibles : attendu des numéros de recettes du plan, séparés par des virgules.\n"); exit(2); }
if ($seules !== []) {
    $duPlan = array_column((array) ($plan['recettes'] ?? []), 'id');
    foreach ($seules as $n) { if (!in_array($n, $duPlan, true)) { fwrite(STDERR, 'recette n° ' . $n . ' : absente du plan (recettes du plan : ' . implode(', ', $duPlan) . ").\n"); exit(2); } }
    $plan['recettes'] = array_values(array_filter($plan['recettes'], static fn ($r) => in_array($r['id'], $seules, true)));
}
$parCle = array_column($plan['matieres'], null, 'cle');
foreach (array_keys($choix + $prix) as $k) {
    if (!isset($parCle[$k])) { fwrite(STDERR, 'clé inconnue du plan : « ' . $k . ' » (clés : ' . implode(', ', array_keys($parCle)) . ").\n"); exit(2); }
}
if (!ErpApi::disponible()) {
    fwrite(STDERR, "compte admin de l'ERP non configuré (cockpit, Paramètres › ERP) : rien n'est lu ni écrit.\n");
    exit(2);
}
$sr = $plan['sous_recette'];
$aCreerSous = array_key_exists('creer', $sr);   // devient faux si une sous-recette de ce nom existe déjà
$idSous = $aCreerSous ? 0 : (int) $sr['id'];
$dire(($appliquer ? 'ÉCRITURE' : 'ESSAI À BLANC (rien n\'est écrit)') . ' — plan ' . ($plan['version'] ?? '?') . ' : '
    . ($aCreerSous ? 'sous-recette « ' . $sr['nom'] . ' », à créer si elle n\'existe pas' : 'sous-recette n° ' . $idSous . ' « ' . $sr['nom_actuel'] . ' » → « ' . $sr['nom'] . ' »'));

$rapport = ['mode' => $appliquer ? 'appliquer' : 'essai à blanc', 'debut' => date('c'), 'plan' => $planFichier, 'choix' => $choix, 'prix' => $prix, 'recettes_seules' => $seules];
if ($seules !== []) { $dire('Recettes : seulement les n° ' . implode(', ', $seules) . ' du plan'); }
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
$magasins = static function (): array {
    $l = [];
    foreach ((array) ErpApi::get('/shops') as $s) { if (is_array($s) && is_numeric($s['id'] ?? null)) { $l[(int) $s['id']] = $s; } }
    return $l;
};
$couts = static function (string $quand) use (&$idSous, &$rapport, $dire, $magasins): void {
    if ($idSous <= 0) { return; }
    foreach (array_keys($magasins()) as $s) {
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
$fiche = static function (int $id): ?array {
    $f = ErpApi::get('/materials/' . $id);
    $f = is_array($f) && is_array($f['material'] ?? null) ? $f['material'] : $f;
    return is_array($f) && $f !== [] ? $f : null;
};
$trouvees = array_column($res['lignes'], null, 'cle');
foreach ($trouvees as $l) { $dire('  ✓ ' . $l['libelle'] . ' : ' . $l['quantite'] . ' g de la matière n° ' . $l['id'] . ' « ' . $l['nom'] . ' »'); }

// Les matières absentes que le plan sait créer : leur corps, d'après la matière modèle, les allergènes et le prix donné.
$bloquants = []; $aCreer = [];
$allergenes = null;
foreach ($res['manques'] as $m) {
    $p = $parCle[$m['cle']] ?? null;
    if (empty($m['absente']) || !is_array($p['creer'] ?? null)) { $bloquants[] = $m; continue; }
    $allergenes ??= asrAllergenes(ErpApi::get('/allergens'));
    $c = asrCreation($p, $fiche((int) $p['creer']['comme']), $allergenes, $prix[$m['cle']] ?? null);
    if ($c['erreur'] !== null) { $bloquants[] = ['raison' => 'absente de TF Buddy ; à créer, mais ' . $c['erreur']] + $m; continue; }
    $aCreer[$m['cle']] = $c['corps'];
    $dire('  + ' . $m['libelle'] . ' : ' . $m['quantite'] . ' g d\'une matière à créer, « ' . $c['corps']['name'] . ' » (catégorie et origine de la n° ' . $p['creer']['comme']
        . ', ' . (isset($c['corps']['vat_rates']) ? 'TVA ' . $c['corps']['vat_rates'][0]['vat_rate'] . ' %, ' : '') . 'allergènes : '
        . (($p['creer']['allergenes'] ?? []) !== [] ? implode(', ', array_map(static fn ($a) => (string) ((array) $a)[0], $p['creer']['allergenes'])) : 'aucun') . ', prix de référence donné)');
}
foreach ($bloquants as $m) {
    $dire('  ! ' . $m['libelle'] . ' — ' . $m['raison'] . ($m['cle'] !== '' ? ' (clé « ' . $m['cle'] . ' »)' : ''));
    foreach ($m['candidats'] as $c) { $dire('      proche : n° ' . $c['id'] . ' « ' . $c['nom'] . ' »'); }
}
// Un prix donné pour une matière trouvée : posé seulement si elle n'a pas de prix de référence — sauf la ligne que le
// plan marque « remplacer_prix », dont le prix est remplacé (après l'écriture de la sous-recette, qui sert à le relire).
$aPrix = []; $aRemplacer = [];
foreach ($trouvees as $cle => $l) {
    if (!isset($prix[$cle])) {
        if (!empty($parCle[$cle]['remplacer_prix'])) { $dire('  = ' . $l['libelle'] . ' : pas de prix donné, celui de la matière n° ' . $l['id'] . ' reste tel quel'); }
        continue;
    }
    $f = $fiche($l['id']);
    if ($f === null) { $dire('  ! ' . $l['libelle'] . ' : fiche illisible, son prix n\'est pas touché'); $sortie = 1; continue; }
    $ref = $f['reference_unit_price_net'] ?? null;
    if (!empty($parCle[$cle]['remplacer_prix'])) {
        $aRemplacer[$cle] = ['id' => $l['id'], 'libelle' => $l['libelle'], 'origine' => $f['source_type'] ?? null, 'reference_avant' => $ref];
        $dire('  € ' . $l['libelle'] . ' : le prix de la matière n° ' . $l['id'] . ' sera remplacé par celui donné (référence'
            . (asrMemePrix($ref, asrPrixUnitaire($prix[$cle])) ? ' déjà à ce prix' : ' différente aujourd\'hui') . ', puis chaque magasin)');
        continue;
    }
    if (is_numeric($ref) && (float) $ref > 0) { $dire('  = ' . $l['libelle'] . ' : la matière n° ' . $l['id'] . ' a déjà un prix de référence, laissé tel quel'); continue; }
    $aPrix[$cle] = ['id' => $l['id'], 'corps' => asrPrixCorps($prix[$cle])];
    $dire('  € ' . $l['libelle'] . ' : la matière n° ' . $l['id'] . ' n\'a pas de prix de référence, celui donné sera posé');
}
$rapport['a_creer'] = $aCreer;
$rapport['a_prix'] = $aPrix;
$rapport['a_remplacer'] = $aRemplacer;
// Les matières à renommer : celles qui ne portent pas encore, à la lettre, le nom demandé.
$aRenommer = [];
foreach ($trouvees as $cle => $l) {
    $nouveau = trim((string) ($parCle[$cle]['renommer'] ?? ''));
    if ($nouveau === '' || $l['nom'] === $nouveau) { continue; }
    $autres = array_filter($matieres, static fn ($m) => $m['id'] !== $l['id'] && asrNorm($m['nom']) === asrNorm($nouveau));
    if ($autres !== []) { $dire('  ! ' . $l['libelle'] . ' : une autre matière s\'appelle déjà « ' . $nouveau . ' » (n° ' . implode(', ', array_keys($autres)) . ') : la n° ' . $l['id'] . ' n\'est pas renommée'); $sortie = 1; continue; }
    $aRenommer[$cle] = ['id' => $l['id'], 'avant' => $l['nom'], 'nom' => $nouveau];
    $dire('  ✎ ' . $l['libelle'] . ' : la matière n° ' . $l['id'] . ' « ' . $l['nom'] . ' » sera renommée « ' . $nouveau . ' »');
}
$rapport['a_renommer'] = $aRenommer;
// Les allergènes à ajouter à une matière trouvée : calculés après la sous-recette, dont le coût dit ceux qu'elle a.
$aAllergenes = [];
foreach ($trouvees as $cle => $l) { if (is_array($parCle[$cle]['allergenes'] ?? null)) { $aAllergenes[$cle] = ['id' => $l['id'], 'libelle' => $l['libelle'], 'demandes' => $parCle[$cle]['allergenes']]; } }
/** Ce qu'il faut poser sur une matière, d'après le coût de la sous-recette dans le premier magasin qui la montre. */
$allergenesDe = static function (array $x) use (&$idSous, &$allergenes, $magasins): array {
    $allergenes ??= asrAllergenes(ErpApi::get('/allergens'));
    if ($allergenes === []) { return ['ids' => [], 'manquants' => [], 'deja' => false, 'erreur' => 'la liste des allergènes de TF Buddy est illisible']; }
    foreach (array_keys($magasins()) as $sid) {
        $lus = asrAllergenesDansCout(ErpApi::get('/shops/' . $sid . '/recipes/' . $idSous . '/cost'), (int) $x['id']);
        if ($lus !== null) { return asrAllergenesAPoser($x['demandes'], $lus, $allergenes) + ['lus' => $lus]; }
    }
    return ['ids' => [], 'manquants' => [], 'deja' => false, 'erreur' => 'aucun coût de la sous-recette ne dit les allergènes de la matière n° ' . $x['id']];
};

// 2. La sous-recette, telle qu'elle est — ou, pour une sous-recette à créer, celle qui porterait déjà son nom.
$champsLus = array_flip(['id', 'name', 'id_unit', 'yield_quantity', 'id_storage', 'id_category', 'materials', 'subrecipes', 'preparation_types', 'preparation_steps']);
$modele = null; $marque = null;
if ($aCreerSous) {
    $comme = (int) $sr['creer']['comme'];
    $toutes = ErpApi::get('/subrecipes');
    if ($toutes === null) { fwrite(STDERR, 'lecture des sous-recettes impossible : ' . (ErpApi::$lastError ?? '?') . "\n"); $finir(2); }
    $toutes = asrSousRecettes($toutes);
    // La liste doit montrer la sous-recette modèle : sinon sa forme est inconnue, et une relance créerait un doublon.
    if (!isset($toutes[$comme])) { fwrite(STDERR, 'la liste des sous-recettes (' . count($toutes) . ' lues) ne montre pas la sous-recette modèle n° ' . $comme . " : rien n'est fait.\n"); $finir(2); }
    $memes = array_keys(array_filter($toutes, static fn ($n) => asrNorm($n) === asrNorm((string) $sr['nom'])));
    if (count($memes) > 1) { $dire('Rien n\'est écrit : plusieurs sous-recettes s\'appellent « ' . $sr['nom'] . ' » (n° ' . implode(', ', $memes) . ')'); $finir(1); }
    if ($memes !== []) {
        $aCreerSous = false;
        $idSous = (int) $memes[0];
        $plan['sous_recette'] = $sr = ['id' => $idSous, 'nom_actuel' => $sr['nom']] + $sr;
        $dire('La sous-recette « ' . $sr['nom'] . ' » existe déjà : n° ' . $idSous);
    } else {
        $modele = ErpApi::get('/subrecipes/' . $comme);
        $modele = is_array($modele) && $modele !== [] ? $modele : null;
        $marques = array_values(array_unique(array_filter(array_map(static fn ($m) => is_numeric($m['id_brand'] ?? null) ? (int) $m['id_brand'] : 0, $magasins()))));
        $marque = count($marques) === 1 ? $marques[0] : null;
        $dire('Aujourd\'hui : aucune sous-recette de ce nom. Elle sera créée, rangée comme la n° ' . $comme . ' « ' . $toutes[$comme] . ' » (stockage, catégorie)');
    }
}
$lu = null;
if (!$aCreerSous) {
    $lu = ErpApi::get('/subrecipes/' . $idSous);
    if (!is_array($lu) || $lu === []) { fwrite(STDERR, 'lecture de la sous-recette impossible : ' . (ErpApi::$lastError ?? 'réponse vide') . "\n"); $finir(2); }
    $rapport['avant'] = array_intersect_key($lu, $champsLus);
    $dire('Aujourd\'hui : « ' . ($lu['name'] ?? '') . ' », rendement ' . ($lu['yield_quantity'] ?? '?') . ' g, ' . count((array) ($lu['materials'] ?? [])) . ' matières, '
        . count(asrEtapes($lu['preparation_steps'] ?? [])) . ' étapes');
}
if ($bloquants !== []) {
    $dire("\nRien n'est écrit ni créé : " . count($bloquants) . ' matière(s) à trancher. « choix » = clé:numéro prend une matière existante ; « prix » = clé:prix/quantité'
        . ' (ex. ' . ($bloquants[0]['cle'] ?: 'c823') . ':89.50/10kg) donne le prix d\'achat HT de celle à créer.');
    $finir(1);
}
/** Les lignes dans l'ordre du plan ; une matière à créer porte un numéro d'attente (négatif) jusqu'à sa création. */
$lignesDe = static function (array $crees) use ($plan, $trouvees, $aCreer): array {
    $l = []; $n = 0;
    foreach ($plan['matieres'] as $p) {
        $cle = $p['cle'];
        if (isset($trouvees[$cle])) { $l[] = $trouvees[$cle]; continue; }
        $l[] = ['cle' => $cle, 'libelle' => (string) ($p['libelle'] ?? $cle), 'quantite' => (float) $p['quantite'], 'id' => $crees[$cle] ?? --$n, 'nom' => $aCreer[$cle]['name']];
    }
    return $l;
};
/** Le corps de la sous-recette : sa création d'après le modèle, ou sa mise au plan d'après ce qui est lu. */
$corpsSous = static function (array $crees) use (&$plan, &$lu, &$aCreerSous, &$modele, &$marque, $lignesDe): array {
    return $aCreerSous ? asrCorpsCreation($plan, $modele, $marque, $lignesDe($crees)) + ['deja' => false] : asrCorpsSous($plan, (array) $lu, $lignesDe($crees));
};
$s = $corpsSous([]);
if ($s['erreur'] !== null) { $dire('Rien n\'est écrit : ' . $s['erreur']); $rapport['erreur'] = $s['erreur']; $finir(1); }
$total = array_sum(array_column($s['corps']['materials'], 'quantity'));
$dire('Après : « ' . $s['corps']['name'] . ' », rendement ' . $s['corps']['yield_quantity'] . ' g (matières : ' . $total . ' g), '
    . count($s['corps']['materials']) . ' matières' . ($aCreer !== [] ? ' dont ' . count($aCreer) . ' à créer' : '') . ', ' . count($s['corps']['preparation_steps']) . ' étapes');

foreach ($aAllergenes as $cle => $x) {
    $noms = implode(', ', array_map(static fn ($a) => (string) ((array) $a)[0], $x['demandes']));
    if ($idSous <= 0) { $dire('  ⚑ ' . $x['libelle'] . ' : allergènes demandés sur la matière n° ' . $x['id'] . ' (' . $noms . '), comparés à ceux qu\'elle a une fois la sous-recette créée'); continue; }
    $a = $allergenesDe($x);
    if ($a['erreur'] !== null) { $dire('  ! ' . $x['libelle'] . ' : allergènes non touchés — ' . $a['erreur']); $sortie = 1; continue; }
    $dire('  ⚑ ' . $x['libelle'] . ' : la matière n° ' . $x['id'] . ' porte ' . ($a['lus'] !== [] ? implode(', ', $a['lus']) : 'aucun allergène') . ' ; '
        . ($a['deja'] ? 'ceux demandés y sont déjà' : 'à ajouter : ' . implode(', ', $a['manquants'])));
}

// 3. Les recettes de produit dont les étapes décrivent la sous-recette.
$recettes = [];
/** Les étapes qu'une recette du plan reçoit : les siennes, celles du plan, ou null (« etapes » : false) pour garder ce qu'elle a. */
$etapesDe = static fn (array $r): ?array => ($r['etapes'] ?? null) === false ? null : (array) ($r['etapes'] ?? $plan['etapes'] ?? []);
foreach ((array) ($plan['recettes'] ?? []) as $r) {
    $rl = ErpApi::get('/recipes/' . (int) $r['id']);
    if (!is_array($rl) || $rl === []) { $dire('  ! recette n° ' . $r['id'] . ' illisible : ' . (ErpApi::$lastError ?? 'réponse vide')); $sortie = 1; continue; }
    $c = asrCorpsRecette($r, $rl, $idSous, $etapesDe($r));
    if ($c['erreur'] !== null) { $dire('  ! ' . $c['erreur'] . ' : elle n\'est pas touchée'); $sortie = 1; continue; }
    $recettes[] = ['r' => $r, 'c' => $c, 'lu' => $rl, 'avant' => asrEtapes($rl['preparation_steps'] ?? [])];
    $quoi = [];
    if (isset($r['quantite'])) { $quoi[] = $c['ajout'] ? 'reçoit ' . $r['quantite'] . ' g de la sous-recette' : 'porte déjà la sous-recette, à ' . $r['quantite'] . ' g'; }
    if ($etapesDe($r) !== null) { $quoi[] = 'ses ' . count(asrEtapes($rl['preparation_steps'] ?? [])) . ' étapes remplacées par ' . count($c['corps']['preparation_steps']); }
    $dire('  recette n° ' . $r['id'] . ' « ' . $r['nom'] . ' » : ' . ($c['deja'] ? 'déjà en place' : implode(', ', $quoi)));
}
$rapport['recettes'] = array_map(static fn ($x) => ['id' => $x['r']['id'], 'etapes_avant' => $x['avant'], 'corps' => $x['c']['corps'], 'deja' => $x['c']['deja']], $recettes);

if (!$appliquer) {
    $rapport['corps_sous_recette'] = $s['corps'];
    $dire("\n" . ($s['deja'] ? 'La sous-recette est déjà en place.' : 'La sous-recette serait ' . ($aCreerSous ? 'créée' : 'écrite') . ($aCreer !== [] ? ', après la création de ' . count($aCreer) . ' matière(s)' : '') . '.')
        . ' Pour écrire : ECRIRE, avec les mêmes champs.');
    $finir($sortie);
}

// 4. Les matières à créer et les prix à poser, puis l'écriture et la relecture.
$couts('avant');
$crees = [];
foreach ($aCreer as $cle => $corps) {
    $w = ErpApi::ecrire('POST', '/materials', $corps);
    if ($w['erreur'] !== null) { $dire('! matière « ' . $corps['name'] . ' » refusée : ' . $w['erreur'] . ' — la sous-recette n\'est pas touchée'); $rapport['refus'] = $w['erreur']; $finir(1); }
    usleep(300_000);
    // Le numéro rendu peut n'être qu'un « vrai » (1) : on retrouve la matière par son nom, qui doit être unique.
    $id = (int) ($w['corps']['inserted_id'] ?? 0);
    $f = $id > 1 ? $fiche($id) : null;
    if ($f === null || asrNorm((string) ($f['name'] ?? '')) !== asrNorm($corps['name'])) {
        $memes = array_filter(asrMatieres(ErpApi::get('/materials')), static fn ($m) => asrNorm($m['nom']) === asrNorm($corps['name']));
        $id = count($memes) === 1 ? (int) array_key_first($memes) : 0;
    }
    if ($id <= 0) { $dire('? matière « ' . $corps['name'] . ' » créée, mais introuvable à la relecture : la sous-recette n\'est pas touchée'); $finir(1); }
    $crees[$cle] = $id;
    $dire('✓ matière créée : n° ' . $id . ' « ' . $corps['name'] . ' »');
}
$rapport['crees'] = $crees;
foreach ($aPrix as $cle => $x) {
    $w = ErpApi::ecrire('PATCH', '/materials/' . $x['id'], $x['corps']);
    if ($w['erreur'] !== null) { $dire('! prix de la matière n° ' . $x['id'] . ' refusé : ' . $w['erreur']); $sortie = 1; continue; }
    $dire('✓ prix de référence posé sur la matière n° ' . $x['id']);
}
foreach ($aRenommer as $cle => $x) {
    $w = ErpApi::ecrire('PATCH', '/materials/' . $x['id'], ['name' => $x['nom']]);
    if ($w['erreur'] !== null) { $dire('! matière n° ' . $x['id'] . ' : nouveau nom refusé : ' . $w['erreur']); $sortie = 1; continue; }
    usleep(300_000);
    $f = $fiche((int) $x['id']);
    $bon = trim((string) ($f['name'] ?? '')) === $x['nom'];
    $dire($bon ? '✓ matière n° ' . $x['id'] . ' renommée et relue : « ' . $x['nom'] . ' »' : '? matière n° ' . $x['id'] . ' : renommée, mais la relecture montre « ' . ($f['name'] ?? '') . ' »');
    if (!$bon) { $sortie = 1; }
}
if ($crees !== []) {
    $s = $corpsSous($crees);
    if ($s['erreur'] !== null) { $dire('Rien n\'est écrit dans la sous-recette : ' . $s['erreur']); $finir(1); }
}
$rapport['corps_sous_recette'] = $s['corps'];
if ($aCreerSous) {
    $w = ErpApi::ecrire('POST', '/subrecipes', $s['corps']);
    if ($w['erreur'] !== null) { $dire('! création de la sous-recette refusée : ' . $w['erreur']); $rapport['refus'] = $w['erreur']; $finir(1); }
    usleep(300_000);
    // Le numéro rendu peut n'être qu'un « vrai » (1) : on la retrouve par son nom, qui doit être unique.
    $id = (int) ($w['corps']['inserted_id'] ?? $w['corps']['id'] ?? 0);
    $relu = $id > 1 ? ErpApi::get('/subrecipes/' . $id) : null;
    if (!is_array($relu) || asrNorm((string) ($relu['name'] ?? '')) !== asrNorm($s['corps']['name'])) {
        $memes = array_keys(array_filter(asrSousRecettes(ErpApi::get('/subrecipes')), static fn ($n) => asrNorm($n) === asrNorm($s['corps']['name'])));
        $id = count($memes) === 1 ? (int) $memes[0] : 0;
        $relu = $id > 0 ? ErpApi::get('/subrecipes/' . $id) : null;
    }
    if ($id <= 0) { $dire('? sous-recette créée, mais introuvable à la relecture : les recettes ne sont pas touchées'); $finir(1); }
    $idSous = $id;
    $aCreerSous = false;
    $rapport['creee'] = $id;
    $rapport['apres'] = is_array($relu) ? array_intersect_key($relu, $champsLus) : null;
    if (!asrSousPareille($s['corps'], $relu)) { $dire('? sous-recette n° ' . $id . ' créée, mais la relecture ne la montre pas telle quelle : les recettes ne sont pas touchées'); $finir(1); }
    $dire('✓ sous-recette créée et relue : n° ' . $id . ' « ' . $s['corps']['name'] . ' »');
} elseif ($s['deja']) {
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
// Les prix à remplacer : la route centrale, puis la fiche et les magasins que la relecture montre encore à un autre prix.
foreach ($aRemplacer as $cle => $x) {
    $mid = (int) $x['id'];
    $attendu = asrPrixUnitaire($prix[$cle]);
    $shops = array_keys($magasins());
    $corps = asrPrixRemplacement($prix[$cle], $shops);
    $trace = ['id' => $mid, 'attendu' => $attendu, 'reference_avant' => $x['reference_avant']];
    /** Les magasins dont le coût de la sous-recette ne prend pas (encore) le prix attendu pour cette matière. */
    $ecarts = static function () use ($shops, $idSous, $mid, $attendu, &$trace): array {
        $e = [];
        foreach ($shops as $sid) {
            $p = asrPrixDansCout(ErpApi::get('/shops/' . $sid . '/recipes/' . $idSous . '/cost'), $mid);
            $trace['magasins'][$sid] = $p;
            if (!asrMemePrix($p, $attendu)) { $e[] = $sid; }
        }
        return $e;
    };
    $reste = $ecarts();
    $trace['magasins_avant'] = $trace['magasins'] ?? [];
    if ($reste === [] && asrMemePrix($x['reference_avant'], $attendu)) {
        $rapport['prix_remplaces'][$cle] = $trace + ['deja' => true];
        $dire('= prix de la matière n° ' . $mid . ' : déjà celui donné, référence et ' . count($shops) . ' magasins');
        continue;
    }
    $w = ErpApi::ecrire('PATCH', '/admin/open-material-prices/' . $mid, $corps['central']);
    $trace['central'] = $w['erreur'] ?? 'accepté';
    usleep(300_000);
    $f = $fiche($mid);
    if (!asrMemePrix($f['reference_unit_price_net'] ?? null, $attendu)) {
        $w = ErpApi::ecrire('PATCH', '/materials/' . $mid, $corps['fiche']);
        $trace['fiche'] = $w['erreur'] ?? 'accepté';
        usleep(300_000);
        $f = $fiche($mid);
    }
    $reste = $ecarts();
    if ($reste !== []) {
        $w = ErpApi::ecrire('POST', '/materials/' . $mid . '/manual-price', ['shop_ids' => $reste] + $corps['magasins']);
        $trace['manuel'] = ['magasins' => $reste, 'reponse' => $w['erreur'] ?? 'accepté'];
        usleep(300_000);
        $reste = $ecarts();
    }
    $refBonne = asrMemePrix($f['reference_unit_price_net'] ?? null, $attendu);
    $trace['reference_apres'] = $f['reference_unit_price_net'] ?? null;
    $rapport['prix_remplaces'][$cle] = $trace;
    // La sortie ne dit que le code d'un refus (le détail, qui pourrait redire un prix, reste au rapport).
    $code = static fn (string $r): string => preg_match('/^HTTP \d+/', $r, $m) === 1 ? $m[0] : 'sans réponse';
    $voies = 'route centrale ' . ($trace['central'] === 'accepté' ? 'acceptée' : 'refusée (' . $code($trace['central']) . ')')
        . (isset($trace['fiche']) ? ', fiche ' . ($trace['fiche'] === 'accepté' ? 'acceptée' : 'refusée (' . $code($trace['fiche']) . ')') : '')
        . (isset($trace['manuel']) ? ', prix des magasins ' . implode(', ', $trace['manuel']['magasins']) . ' ' . ($trace['manuel']['reponse'] === 'accepté' ? 'accepté' : 'refusé (' . $code($trace['manuel']['reponse']) . ')') : '');
    if ($refBonne && $reste === []) { $dire('✓ prix de la matière n° ' . $mid . ' remplacé et relu : référence et ' . count($shops) . ' magasins (' . $voies . ')'); continue; }
    $dire('? prix de la matière n° ' . $mid . ' : ' . ($refBonne ? 'référence au prix donné' : 'la référence ne montre pas le prix donné')
        . ($reste !== [] ? ', magasins encore à un autre prix : ' . implode(', ', $reste) : '') . ' (' . $voies . ')');
    $sortie = 1;
}
// Les allergènes à ajouter : la liste entière part (ceux qu'elle a, plus ceux demandés), puis le coût est relu.
foreach ($aAllergenes as $cle => $x) {
    $mid = (int) $x['id'];
    $a = $allergenesDe($x);
    $rapport['allergenes'][$cle] = ['id' => $mid, 'avant' => $a['lus'] ?? null, 'envoi' => $a['ids']];
    if ($a['erreur'] !== null) { $dire('! allergènes de la matière n° ' . $mid . ' non touchés : ' . $a['erreur']); $sortie = 1; continue; }
    if ($a['deja']) { $dire('= allergènes de la matière n° ' . $mid . ' : déjà en place (' . implode(', ', $a['lus']) . ')'); continue; }
    $w = ErpApi::ecrire('PATCH', '/materials/' . $mid, ['allergens' => $a['ids']]);
    if ($w['erreur'] !== null) { $dire('! allergènes de la matière n° ' . $mid . ' refusés : ' . $w['erreur']); $rapport['allergenes'][$cle]['refus'] = $w['erreur']; $sortie = 1; continue; }
    usleep(300_000);
    $b = $allergenesDe($x);
    $rapport['allergenes'][$cle]['apres'] = $b['lus'] ?? null;
    $garde = $b['erreur'] === null && array_diff(array_map('asrNorm', $a['lus']), array_map('asrNorm', $b['lus'])) === [];
    if ($b['erreur'] === null && $b['deja'] && $garde) { $dire('✓ allergènes de la matière n° ' . $mid . ' posés et relus : ' . implode(', ', $b['lus'])); continue; }
    $dire('? allergènes de la matière n° ' . $mid . ' : écrits, mais la relecture montre ' . (($b['lus'] ?? []) !== [] ? implode(', ', $b['lus']) : 'aucun allergène'));
    $sortie = 1;
}
foreach ($recettes as $x) {
    $id = (int) $x['r']['id'];
    // Le corps est refait avec le numéro que la sous-recette a maintenant (celle qu'on vient de créer n'en avait pas).
    $x['c'] = asrCorpsRecette($x['r'], $x['lu'], $idSous, $etapesDe($x['r']));
    if ($x['c']['erreur'] !== null) { $dire('! recette n° ' . $id . ' : ' . $x['c']['erreur']); $sortie = 1; continue; }
    if ($x['c']['deja']) { $dire('= recette n° ' . $id . ' : déjà en place'); continue; }
    $w = ErpApi::ecrire('PATCH', '/recipes/' . $id, $x['c']['corps']);
    if ($w['erreur'] !== null) { $dire('! recette n° ' . $id . ' refusée : ' . $w['erreur']); $sortie = 1; continue; }
    usleep(300_000);
    $relu = ErpApi::get('/recipes/' . $id);
    $bon = is_array($relu) && asrEtapes($relu['preparation_steps'] ?? []) === $x['c']['corps']['preparation_steps']
        && asrQuantites($relu['materials'] ?? []) === asrQuantites($x['c']['corps']['materials'])
        && asrQuantites($relu['subrecipes'] ?? []) === asrQuantites($x['c']['corps']['subrecipes']);
    $dire(($bon ? '✓ recette n° ' . $id . ' : écrite et relue' . ($x['c']['ajout'] ? ' (' . $x['r']['quantite'] . ' g de la sous-recette n° ' . $idSous . ')' : '')
        : '? recette n° ' . $id . ' : écrite, mais la relecture diffère'));
    if (!$bon) { $sortie = 1; }
}
$couts('après');
$finir($sortie);
