<?php
declare(strict_types=1);

/*
 * LA FICHE TECHNIQUE D'UN PRODUIT — le 4e onglet « Fiche technique » de la modale produit du dashboard magasin
 * (demande du 12/12/2026, maquette `docs/maquettes/modale-fiche-technique`, validée le 12/12/2026).
 *
 * La fiche de l'application cuisine (dépôt TFB-Kitchen, TechnicalSheetRepository et RecipeWorkPlan), en lecture seule :
 *   GET /dashboard/produits/fiche-technique?shop=&id=   la fiche d'un produit : `/products/{id}/technical-sheet/raw`
 *   GET /dashboard/produits/fiche-technique?shop=&sr=   la fiche d'une sous-recette : `/subrecipes/{id}/technical-sheet/raw`
 * puis, de front, la fiche de chacune de ses sous-recettes (12 au plus) pour leur mise en œuvre (temps, étapes).
 *
 * Ce que l'onglet montre : la photo, six repères (conservation, poids, stockage, emplacement, étiquette, réchauffage ;
 * pour une sous-recette : rendement, conservation, stockage, emplacement), les allergènes (ceux de la fiche et de tous
 * les éléments, sous-recettes comprises), les préparations dans l'ordre du travail — chaque sous-recette avant ce qui
 * l'emploie, la plus longue d'abord, puis la recette du produit — avec leurs quantités pour une pièce et leur mise en
 * œuvre, les compétences requises et l'emballage. Rien n'est gardé ni écrit : la fiche se change dans le panel.
 * Branché par pdtRoute (produits_tfb.php) ; testé dans bin/tests_fiche_technique.php.
 */

const FTE_SOUS_MAX = 12;   // fiches de sous-recettes lues de front, au plus (comme l'application cuisine)

/** Un texte de TF Buddy, sans espaces autour ; '' pour ce qui n'est pas un scalaire. */
function fteTxt(mixed $v): string { return is_scalar($v) ? trim((string) $v) : ''; }

/** Un nombre de TF Buddy (texte ou nombre), null sinon. */
function fteNb(mixed $v): ?float { return is_numeric($v) ? (float) $v : null; }

/** Un nombre dit à la belge : 1,2 ; 640 ; 0,05 (trois décimales au plus, sans zéros inutiles). */
function fteDit(float $v): string
{
    $s = rtrim(rtrim(number_format($v, 3, ',', ' '), '0'), ',');
    return $s === '-0' ? '0' : $s;
}

/** Les allergènes d'un élément ou de la fiche : codes ou noms, en liste ou en texte « a,b » ; noms du panel. */
function fteAllergenes(mixed $l): array
{
    if (is_string($l)) { $l = explode(',', $l); }
    $out = [];
    foreach (is_array($l) ? $l : [] as $a) {
        $n = function_exists('pdtAllergene') ? pdtAllergene($a) : (is_array($a) ? fteTxt($a['name'] ?? '') : fteTxt($a));
        $n = trim($n);
        if ($n !== '') { $out[mb_strtolower($n)] = mb_strtoupper(mb_substr($n, 0, 1)) . mb_substr($n, 1); }
    }
    return array_values($out);
}

/** Les temps d'une préparation : [{nom, min}] (les types de préparation et leur durée en secondes). */
function fteTemps(mixed $prep): array
{
    $out = [];
    foreach (is_array($prep['types'] ?? null) ? $prep['types'] : [] as $t) {
        if (!is_array($t)) { continue; }
        $s = fteNb($t['duration_second'] ?? null);
        $n = fteTxt($t['name'] ?? '');
        if ($n !== '' || ($s !== null && $s > 0)) { $out[] = ['nom' => $n, 'min' => $s !== null && $s > 0 ? round($s / 60, 1) : null]; }
    }
    return $out;
}

/** Les étapes d'une préparation, dans l'ordre de leur numéro, sans les vides. */
function fteEtapes(mixed $prep): array
{
    $E = array_values(array_filter(is_array($prep['steps'] ?? null) ? $prep['steps'] : [],
        static fn ($s) => is_array($s) ? fteTxt($s['step_description'] ?? $s['description'] ?? '') !== '' : fteTxt($s) !== ''));
    usort($E, static fn ($a, $b) => (int) (is_array($a) ? ($a['step_number'] ?? 0) : 0) <=> (int) (is_array($b) ? ($b['step_number'] ?? 0) : 0));
    return array_map(static fn ($s) => (string) preg_replace('/\s*\R\s*/u', ' ', is_array($s) ? fteTxt($s['step_description'] ?? $s['description'] ?? '') : fteTxt($s)), $E);
}

/** Les compétences d'une fiche : `competences`, sinon `object.required_competences`. */
function fteCompetences(array $d): array
{
    $L = is_array($d['competences'] ?? null) && $d['competences'] ? $d['competences'] : (is_array($d['object']['required_competences'] ?? null) ? $d['object']['required_competences'] : []);
    $out = [];
    foreach ($L as $c) { $n = is_array($c) ? fteTxt($c['name'] ?? '') : fteTxt($c); if ($n !== '') { $out[mb_strtolower($n)] ??= $n; } }
    return array_values($out);
}

/** La photo principale d'une fiche, en https sur l'hôte de TF Buddy seulement (pdtPhotoUrl) ; null sinon. */
function ftePhoto(array $d): ?string
{
    $ph = is_array($d['photos'] ?? null) ? $d['photos'] : [];
    $o = is_array($d['object'] ?? null) ? $d['object'] : [];
    foreach ([$ph['main_photo'] ?? null, $ph['main_photo_path'] ?? null, $o['main_photo_path'] ?? null, $ph['shop_photo_path'] ?? null, $ph['photo_1'] ?? null, $ph['photo_1_path'] ?? null] as $c) {
        $u = function_exists('pdtPhotoUrl') ? pdtPhotoUrl($c) : null;
        if ($u !== null) { return $u; }
    }
    return null;
}

/** Les identifiants des sous-recettes d'une recette, à toute profondeur, sans doublon, FTE_SOUS_MAX au plus. */
function fteSousRecettes(array $d): array
{
    $ids = [];
    $marche = static function (array $E) use (&$marche, &$ids): void {
        foreach ($E as $e) {
            if (!is_array($e) || ($e['type'] ?? null) !== 'sub-recipe') { continue; }
            $id = (int) ($e['recipe_id'] ?? 0);
            if ($id > 0 && count($ids) < FTE_SOUS_MAX) { $ids[$id] = $id; }
            $marche(is_array($e['elements'] ?? null) ? $e['elements'] : []);
        }
    };
    $marche(is_array($d['recipe']['elements'] ?? null) ? $d['recipe']['elements'] : []);
    return array_values($ids);
}

/** Un repère de la fiche : {k, v, s} ; vide, il le dit. */
function fteFait(string $k, string $v, string $s = ''): array
{
    return $v === '' ? ['k' => $k, 'v' => '—', 's' => 'non renseigné dans TF Buddy', 'vide' => true] : ['k' => $k, 'v' => $v, 's' => $s];
}

/**
 * La fiche technique telle que l'onglet la montre. Fonction pure.
 *   $d       la fiche brute (`data` de technical-sheet/raw)
 *   $sous    les fiches brutes des sous-recettes, par identifiant de recette (leur mise en œuvre)
 *   $estSous true pour la fiche d'une sous-recette (les quantités sont celles du lot de base)
 */
function fteFiche(array $d, array $sous = [], bool $estSous = false): array
{
    $o = is_array($d['object'] ?? null) ? $d['object'] : [];
    $r = is_array($d['recipe'] ?? null) ? $d['recipe'] : [];
    $allerg = []; foreach (fteAllergenes($o['allergene'] ?? $o['allergens'] ?? '') as $a) { $allerg[mb_strtolower($a)] = $a; }

    // L'ordre du travail (RecipeWorkPlan de l'application cuisine) : chaque sous-recette devient une carte ; ses
    // quantités sont celles qu'il faut pour une pièce (le lot de base pour la fiche d'une sous-recette).
    $cartes = []; $vu = 0;
    $visite = static function (array $E, ?float $ratio, int $prof) use (&$visite, &$cartes, &$vu, &$allerg): array {
        $lignes = [];
        foreach ($E as $e) {
            if (!is_array($e)) { continue; }
            $estS = ($e['type'] ?? null) === 'sub-recipe';
            $brut = fteNb($e['recipe_quantity'] ?? $e['quantity'] ?? null);
            $req = !$estS && $prof > 0 ? fteNb($e['required_quantity'] ?? null) : null;
            $q = $req ?? ($ratio === null || $brut === null ? null : $brut * $ratio);
            $u = fteTxt($e['unit_name'] ?? $e['unit'] ?? '');
            $ligne = ['nom' => fteTxt($e['name'] ?? '') ?: '—', 'q' => $q === null ? null : round($q, 4), 'u' => $u, 'ref' => null,
                'emballage' => !empty($e['is_part_of_package'])];
            if (!$estS) { foreach (fteAllergenes($e['allergens'] ?? []) as $a) { $allerg[mb_strtolower($a)] = $a; } }
            if ($estS) {
                $lot = fteNb($e['yield_quantity'] ?? null) ?? 0.0;
                $enfants = is_array($e['elements'] ?? null) ? $e['elements'] : [];
                if ($lot <= 0) { foreach ($enfants as $c) { if (is_array($c) && fteTxt($c['unit_name'] ?? $c['unit'] ?? '') === $u && ($x = fteNb($c['recipe_quantity'] ?? $c['quantity'] ?? null)) !== null) { $lot += $x; } } }
                $sousL = $visite($enfants, $q !== null && $lot > 0 ? $q / $lot : null, $prof + 1);
                $id = (int) ($e['recipe_id'] ?? 0);
                $cle = $id > 0 ? 'r' . $id : 'n' . mb_strtolower($ligne['nom']);
                if (isset($cartes[$cle])) {
                    // La même sous-recette employée deux fois : une carte, les quantités additionnées.
                    $C = &$cartes[$cle];
                    $C['pour'] = $C['pour'] === null || $q === null ? null : round($C['pour'] + $q, 4);
                    foreach ($sousL as $i => $l) { if (isset($C['lignes'][$i])) { $C['lignes'][$i]['q'] = $C['lignes'][$i]['q'] === null || $l['q'] === null ? null : round($C['lignes'][$i]['q'] + $l['q'], 4); } }
                    unset($C);
                } else {
                    $cartes[$cle] = ['cle' => $cle, 'id' => $id > 0 ? $id : null, 'nom' => $ligne['nom'], 'pour' => $q === null ? null : round($q, 4), 'u' => $u,
                        'lot' => $lot > 0 ? round($lot, 4) : null, 'lignes' => $sousL, 'deps' => array_values(array_filter(array_column($sousL, 'ref'))), 'vu' => $vu++];
                }
                $ligne['ref'] = $cle;
            }
            $lignes[] = $ligne;
        }
        return $lignes;
    };
    $racine = $visite(is_array($r['elements'] ?? null) ? $r['elements'] : [], 1.0, 0);

    foreach ($cartes as $cle => $C) {
        $f = is_array($sous[$C['id'] ?? 0] ?? null) ? $sous[$C['id']] : [];
        $prep = is_array($f['preparation'] ?? null) ? $f['preparation'] : [];
        $cartes[$cle] += ['temps' => fteTemps($prep), 'etapes' => fteEtapes($prep)];
    }
    // Chaque sous-recette avant ce qui l'emploie ; parmi les prêtes, la plus longue d'abord.
    $reste = $cartes; $fait = []; $ordre = [];
    $duree = static fn (array $C) => array_sum(array_map(static fn ($t) => (float) ($t['min'] ?? 0), $C['temps']));
    while ($reste) {
        $pretes = array_filter($reste, static fn ($C) => !array_diff($C['deps'], array_keys($fait)));
        if (!$pretes) { $pretes = $reste; }   // une boucle dans les données : on avance plutôt que perdre une préparation
        uasort($pretes, static fn ($a, $b) => [$duree($b), $a['vu']] <=> [$duree($a), $b['vu']]);
        $C = reset($pretes);
        $ordre[] = $C; $fait[$C['cle']] = true; unset($reste[$C['cle']]);
    }
    $prepR = is_array($d['preparation'] ?? null) ? $d['preparation'] : [];
    $rend = fteNb($r['yield_quantity'] ?? null);
    $uR = fteTxt($r['unit_name'] ?? '');
    $ordre[] = ['cle' => 'final', 'id' => null, 'nom' => fteTxt($o['name'] ?? '') ?: fteTxt($r['name'] ?? ''), 'pour' => null, 'u' => $uR,
        'lot' => $estSous && $rend !== null && $rend > 0 ? round($rend, 4) : null, 'lignes' => $racine, 'deps' => [], 'temps' => fteTemps($prepR), 'etapes' => fteEtapes($prepR), 'final' => true];
    $num = []; foreach ($ordre as $i => $C) { $num[$C['cle']] = $i + 1; }
    $out = [];
    foreach ($ordre as $i => $C) {
        $lignes = array_map(static fn ($l) => ['nom' => $l['nom'], 'q' => $l['q'], 'u' => $l['u'], 'ref' => $l['ref'] === null ? null : ($num[$l['ref']] ?? null)] + ($l['emballage'] ? ['emballage' => true] : []), $C['lignes']);
        $par = null;
        foreach ($ordre as $j => $D) { foreach ($D['lignes'] as $l) { if ($l['ref'] === $C['cle']) { $par = $par ?? $j + 1; } } }
        $out[] = ['n' => $i + 1, 'final' => !empty($C['final']), 'id' => $C['id'], 'nom' => $C['nom'], 'pour' => $C['pour'], 'u' => $C['u'], 'lot' => $C['lot'],
            'lignes' => $lignes, 'temps' => $C['temps'], 'etapes' => $C['etapes'], 'utilisePar' => $par];
    }

    // Les repères (les mêmes que l'application cuisine) ; un repère vide le dit.
    $temp = fteNb($o['storage_temperature'] ?? null);
    $stNom = fteTxt($o['storage_name'] ?? ''); $stDesc = fteTxt($o['storage_description'] ?? '');
    $stock = fteFait('Stockage', $temp !== null ? fteDit($temp) . ' °C' : ($stNom !== '' ? $stNom : $stDesc), $temp !== null ? ($stNom !== '' ? $stNom : $stDesc) : ($stNom !== '' ? $stDesc : ''));
    $vie = function_exists('pdtDuree') ? (string) pdtDuree($o['shelf_life_minutes'] ?? null) : '';
    $conserv = fteFait('Conservation', $vie, fteTxt($o['shelf_life_category'] ?? ''));
    $posN = fteTxt($o['positioning_name'] ?? ''); $posD = fteTxt($o['positioning_description'] ?? '');
    $empl = fteFait('Emplacement', $posN !== '' ? $posN : $posD, $posN !== '' ? $posD : '');
    if ($estSous) {
        $faits = [fteFait('Rendement', $rend !== null && $rend > 0 ? fteDit($rend) . ($uR !== '' ? ' ' . $uR : '') : '', 'le lot de base'), $conserv, $stock, $empl];
    } else {
        $poids = fteNb($o['single_weight'] ?? null);
        $et = fteTxt($o['label_size'] ?? ''); $parEt = fteNb($o['quantity_per_label'] ?? null);
        $rMin = fteNb($o['reheating_time_minutes'] ?? null); $rDeg = fteNb($o['reheating_temperature_celsius'] ?? null);
        $faits = [$conserv, fteFait('Poids unitaire', $poids !== null && $poids > 0 ? fteDit($poids) . ' g' : ''), $stock, $empl,
            fteFait('Étiquette', (string) preg_replace('/\s*[xX×]\s*/u', ' × ', $et), $parEt !== null && $parEt > 0 ? fteDit($parEt) . ' par étiquette' : ''),
            $rMin !== null && $rMin > 0 ? ['k' => 'Réchauffage', 'v' => fteDit($rMin) . ' min', 's' => $rDeg !== null && $rDeg > 0 ? 'à ' . fteDit($rDeg) . ' °C' : '']
                : ['k' => 'Réchauffage', 'v' => 'aucun', 's' => 'pas de remise en température indiquée']];
    }

    $emb = [];
    $p = is_array($d['package'] ?? null) ? $d['package'] : [];
    foreach (is_array($p['materials'] ?? null) ? $p['materials'] : [] as $m) {
        if (!is_array($m) || fteTxt($m['name'] ?? '') === '') { continue; }
        $emb[] = ['nom' => fteTxt($m['name']), 'q' => fteNb($m['quantity'] ?? $m['required_quantity'] ?? null), 'u' => fteTxt($m['unit_name'] ?? '')];
    }

    return [
        'ok' => true, 'sous' => $estSous,
        'id' => (int) ($o['id'] ?? 0) ?: null,
        'nom' => fteTxt($o['name'] ?? '') ?: fteTxt($r['name'] ?? ''),
        'categorie' => fteTxt($o['category_name'] ?? ''),
        'photo' => ftePhoto($d),
        'faits' => $faits,
        'allergenes' => array_values($allerg),
        'vegetarien' => !empty($o['is_vegetarian']),
        'avantVente' => !empty($o['is_prepared_before_sales']),
        'cartes' => $out,
        'competences' => fteCompetences($d),
        'emballage' => ['nom' => fteTxt($p['name'] ?? ''), 'materiaux' => $emb],
    ];
}

/**
 * GET /dashboard/produits/fiche-technique?shop=&id=|sr= — la fiche par l'API de TF Buddy (compte du magasin d'abord),
 * puis les fiches de ses sous-recettes, de front.
 */
function ep_produits_fiche_technique(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0); $sr = (int) ($_GET['sr'] ?? 0);
    if ($id <= 0 && $sr <= 0) { http_response_code(400); return ['error' => 'produit ou sous-recette manquant']; }
    $chemin = $sr > 0 ? '/subrecipes/' . $sr . '/technical-sheet/raw?lang_code=fr' : '/products/' . $id . '/technical-sheet/raw?lang_code=fr';
    [$brut, $r] = achLire($chemin, 25);
    $d = achObjet($brut);
    if ($d === null || (!is_array($d['object'] ?? null) && !is_array($d['recipe'] ?? null))) {
        return achIllisible($r, $sr > 0 ? 'la fiche technique de cette sous-recette' : 'la fiche technique de ce produit');
    }
    $ids = fteSousRecettes($d); $sous = [];
    if ($ids) {
        $L = achParallele(array_combine(array_map(static fn ($x) => 's' . $x, $ids), array_map(static fn ($x) => '/subrecipes/' . $x . '/technical-sheet/raw?lang_code=fr', $ids)), 20);
        foreach ($ids as $x) { $f = achObjet($L['s' . $x] ?? null); if ($f !== null) { $sous[$x] = $f; } }
    }
    $F = fteFiche($d, $sous, $sr > 0);
    if ($sr > 0) { $F['id'] = $sr; } elseif ($F['id'] === null) { $F['id'] = $id; }
    $F['nSous'] = count($ids); $F['nSousLues'] = count($sous);
    return $F;
}
