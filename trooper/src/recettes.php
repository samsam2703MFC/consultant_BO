<?php
// ============================================================================
//  La recette d'un produit, pour un nombre de pièces (04/12/2026, Sam : « est-ce que l'assistant de production est capable
//  de donner les recettes liées aux produits, et la recette pour un nombre compté de pièces ? » → « oui, construis-le et
//  adapte-le »). Outil recette_produit : trouver le produit par son nom, lire sa recette, MULTIPLIER les quantités ici (le
//  serveur calcule, pas Claude), rendre les étapes et les allergènes. Lecture seule.
//
//  Trois lectures de l'ERP (TFBuddy), et rien d'autre :
//      GET /shops/{magasin}/products/available      les produits du magasin (nom, catégorie, id_recipe, allergènes)
//      GET /shops/{magasin}/recipes/{recette}/cost  la recette chiffrée : rendement, lignes, sous-recettes dépliées
//      GET /recipes/{recette}                       la recette : ses étapes de préparation
//  Jamais /recipes/flatten (il reconstruit les index de toutes les recettes), ni la liste /recipes, ni une écriture.
//
//  Par où (tr_recette_lire) : l'ERP avec le jeton de la personne connectée (ses droits, ses magasins) ; au siège, sans
//  jeton de l'ERP, le relais du cockpit (GET /verification/recettes/source, consultant/src/verification.php), qui fait les
//  mêmes lectures avec son compte. Le calcul ne dépend pas de la voie : il ne connaît que les formes de l'ERP, et se
//  déplace tel quel sur le socle multi-clients (une autre voie : la connexion du client).
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

const TR_RECETTE_PIECES_MAX = 100000;
const TR_RECETTE_PAR_PAGE = 500;
/** Les mots qui ne désignent pas un produit dans une demande (« la recette des croissants aux amandes »). */
const TR_RECETTE_PETITS_MOTS = ['recette', 'recettes', 'de', 'du', 'des', 'la', 'le', 'les', 'l', 'd', 'au', 'aux', 'a', 'un', 'une', 'pour', 'et', 'en'];

function tr_outil_recette(): array {
    return tr_o('recette_produit', "Donne la RECETTE d'un produit pour un nombre de pièces : trouve le produit par son nom (ou son numéro), lit sa recette à l'ERP et MULTIPLIE les quantités sur le serveur (sous-recettes comprises), avec les étapes de préparation et les allergènes. Lecture seule. Plusieurs produits possibles : il les liste, demande lequel et rappelle l'outil avec son numéro. Donne les quantités TELLES QUELLES, ne les recalcule jamais de tête ; sans étapes dans l'ERP, dis-le, n'en invente pas.",
        ['produit' => ['type' => 'string', 'description' => 'le nom du produit (« croissant aux amandes ») ou son numéro'],
         'pieces' => ['type' => 'number', 'description' => 'pour combien de pièces (défaut : 1)'],
         'magasin' => ['type' => 'string', 'description' => 'le magasin, par son nom ou son numéro (facultatif : sinon le premier où le produit existe)']], ['produit']);
}

/** Un texte en minuscules, sans accents ni ponctuation : « Pain au Chocolat nappé & crème » → « pain au chocolat nappe creme ». */
function tr_recette_norme(string $s): string {
    $s = strtr(mb_strtolower($s), ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae']);
    return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $s));
}

/** Les mots qui comptent d'un texte normalisé. */
function tr_recette_mots(string $norme): array {
    $m = array_values(array_filter(explode(' ', $norme), static fn($x) => $x !== ''));
    $utiles = array_values(array_diff($m, TR_RECETTE_PETITS_MOTS));
    return $utiles ?: $m;
}

/**
 * Les produits qui répondent à une demande : par numéro, sinon par nom. Le même nom (au pluriel près) l'emporte seul ;
 * sinon tous ceux dont le nom porte chaque mot demandé (le début d'un mot suffit). Aucun : [] — jamais un voisin.
 */
function tr_recette_chercher(array $produits, string $q): array {
    $q = trim($q);
    $liste = [];
    foreach ($produits as $p) {
        if (!is_array($p) || !is_numeric($p['id'] ?? null)) continue;
        $nom = trim((string) ($p['name'] ?? '')) ?: trim((string) ($p['base_name'] ?? ''));
        if ($nom !== '') $liste[(int) $p['id']] = ['name' => $nom] + $p;
    }
    if (preg_match('/^\d{1,12}$/', $q)) return isset($liste[(int) $q]) ? [$liste[(int) $q]] : [];
    $mots = tr_recette_mots(tr_recette_norme($q));
    if (!$mots) return [];
    $meme = static fn(string $a, string $b): bool => $a === $b || (min(strlen($a), strlen($b)) >= 4 && abs(strlen($a) - strlen($b)) <= 2 && (str_starts_with($a, $b) || str_starts_with($b, $a)));
    $exacts = []; $portent = [];
    foreach ($liste as $p) {
        $noms = tr_recette_mots(tr_recette_norme($p['name']));
        $tousMemes = true; $tousPortes = true;
        foreach ($mots as $t) {
            $m = false; $d = false;
            foreach ($noms as $w) { if ($meme($t, $w)) { $m = true; } if (str_starts_with($w, $t) || $meme($t, $w)) { $d = true; } }
            $tousMemes = $tousMemes && $m; $tousPortes = $tousPortes && $d;
        }
        if ($tousMemes && count($noms) === count($mots)) $exacts[] = $p;
        if ($tousPortes) $portent[] = $p;
    }
    return $exacts ?: $portent;
}

/** Un nombre à la française, trois décimales au plus, sans zéros inutiles. */
function tr_recette_nombre(float $n, int $dec = 3): string {
    $s = number_format(round($n, $dec), $dec, ',', ' ');
    return rtrim(rtrim($s, '0'), ',');
}

/** Une quantité à lire : les grammes en kilos et les millilitres en litres à partir de 1 000, les pièces en toutes lettres. */
function tr_recette_quantite(float $q, string $unite): string {
    $u = mb_strtolower(trim($unite));
    if ($u === 'g' && $q >= 1000) return tr_recette_nombre($q / 1000) . ' kg';
    if ($u === 'ml' && $q >= 1000) return tr_recette_nombre($q / 1000) . ' l';
    if (in_array($u, ['pcs', 'pc', 'pce', 'piece', 'pièce', 'pieces', 'pièces', 'szt', 'szt.'], true)) return tr_recette_nombre($q) . ($q >= 2 ? ' pièces' : ' pièce');
    return trim(tr_recette_nombre($q) . ' ' . trim($unite));
}

/**
 * La recette pour $pieces pièces, depuis ce que l'ERP rend : $cout (/shops/{s}/recipes/{r}/cost) et $recette (/recipes/{r}).
 * Les quantités de /cost sont celles d'UNE fournée de `yield_quantity` pièces, celles des sous-recettes déjà ramenées à
 * la recette : tout se multiplie par pièces ÷ rendement (rendement absent ou nul : une pièce, comme au cockpit).
 */
function tr_recette_calculer(array $cout, array $recette, float $pieces): array {
    $num = static fn($v): ?float => is_numeric($v) ? (float) $v : null;
    $rend = $num($cout['yield_quantity'] ?? null);
    if ($rend !== null && $rend <= 0) $rend = null;
    $fac = $pieces / ($rend ?? 1.0);
    $lignes = [];
    $marche = function (array $els, int $niveau) use (&$marche, &$lignes, $fac, $num): void {
        foreach ($els as $e) {
            if (!is_array($e)) continue;
            $sous = in_array(strtolower((string) ($e['type'] ?? 'ingredient')), ['sub-recipe', 'subrecipe'], true);
            $q = null;
            foreach ($sous ? ['recipe_quantity', 'required_quantity'] : ['required_quantity', 'quantity_cost', 'recipe_quantity'] as $k) if (($q = $num($e[$k] ?? null)) !== null) break;
            $lignes[] = ['nom' => trim((string) ($e['name'] ?? '')), 'q' => $q !== null ? round($q * $fac, 6) : null, 'u' => trim((string) ($e['unit_name'] ?? '')), 'niveau' => $niveau, 'sous' => $sous];
            if ($sous && $niveau < 4) $marche((array) ($e['elements'] ?? []), $niveau + 1);
        }
    };
    $marche((array) ($cout['elements'] ?? []), 0);
    $etapes = array_values(array_filter((array) ($recette['preparation_steps'] ?? []), 'is_array'));
    usort($etapes, static fn($a, $b) => (int) ($a['step_number'] ?? 0) <=> (int) ($b['step_number'] ?? 0));
    $etapes = array_values(array_filter(array_map(static fn($e) => trim((string) preg_replace('/\s+/u', ' ', (string) ($e['step_description'] ?? ''))), $etapes), static fn($t) => $t !== ''));
    $net = $num($cout['cost_net'] ?? null);
    $piece = $net !== null && $net > 0 ? round($net / ($rend ?? 1.0), 4) : null;
    return ['nom' => trim((string) ($cout['name'] ?? $recette['name'] ?? '')), 'rendement' => $rend, 'facteur' => $fac, 'lignes' => $lignes, 'etapes' => $etapes,
        'allergenes' => array_values(array_filter((array) ($cout['allergens'] ?? []), 'is_string')),
        'cout_piece' => $piece, 'cout_total' => $piece !== null ? round($piece * $pieces, 2) : null, 'cout_complet' => (bool) ($cout['cost_complete'] ?? false)];
}

/** Une réponse de l'ERP sortie de son enveloppe {data: …}, s'il y en a une. */
function tr_recette_deballer(array $b): array {
    return isset($b['data']) && is_array($b['data']) && !isset($b['id']) && !array_is_list($b) ? $b['data'] : $b;
}

/** Une lecture à l'ERP avec le jeton de la personne connectée : [code, corps]. Les produits : toutes les pages. */
function tr_recette_erp(string $chemin): array {
    if (!preg_match('#^/(shops|shops/\d+/products/available|shops/\d+/recipes/\d+/cost|recipes/\d+)$#', $chemin)) throw new InvalidArgumentException('lecture refusée : ' . $chemin);
    $jeton = tr_erp_jeton_moi();
    if ($jeton === '') return [401, []];
    if (!str_ends_with($chemin, '/products/available')) { [$c, $b] = tr_erp_http('GET', $chemin, null, $jeton); return [$c, tr_recette_deballer($b)]; }
    $out = [];
    for ($page = 1; $page <= 10; $page++) {
        [$c, $b] = tr_erp_http('GET', $chemin . '?' . http_build_query(['page' => $page, 'per_page' => TR_RECETTE_PAR_PAGE]), null, $jeton, 40);
        if ($c !== 200) { if ($page === 1) return [$c, []]; break; }
        $l = array_values(array_filter(tr_recette_deballer($b), 'is_array')); $neufs = 0;
        foreach ($l as $p) { $id = (string) ($p['id'] ?? ''); if ($id !== '' && !isset($out[$id])) { $out[$id] = $p; $neufs++; } }
        if ($neufs === 0 || count($l) < TR_RECETTE_PAR_PAGE) break;   // une liste qui ignore la pagination rend la même page : arrêt
    }
    return [200, array_values($out)];
}

/** La même lecture par le relais du cockpit (au siège) : [code, corps]. « /shops » : les magasins du cockpit. */
function tr_recette_cockpit(string $chemin): array {
    if ($chemin === '/shops') return [200, array_map(static fn($m) => ['id' => (int) $m['id'], 'name' => (string) $m['nom'], 'city' => (string) $m['nom']], tr_ctrl_magasins())];
    [$code, $r] = tr_cockpit_api('GET', '/verification/recettes/source', ['chemin' => $chemin], null, 'cockpit', 60);
    $j = json_decode($r, true);
    return [$code, $code === 200 && is_array($j['data'] ?? null) ? $j['data'] : []];
}

/** La voie de la personne : son jeton de l'ERP ; au siège, sans jeton (ou refusé), le relais du cockpit. */
function tr_recette_lire(string $chemin): array {
    $siege = tr_cockpit() && tr_est_pdg();
    if (tr_erp_jeton_moi() !== '') {
        $r = tr_recette_erp($chemin);
        if (!$siege || !in_array($r[0], [401, 403], true)) return $r;
    }
    if ($siege) return tr_recette_cockpit($chemin);
    throw new RuntimeException("pas d'accès à l'ERP : connecte-toi à Troop avec ton compte de l'ERP");
}

/** Les magasins où chercher : ceux de la personne ; pour le PDG, ceux que la voie rend. [[id, nom, cherche], …] */
function tr_recette_magasins(callable $lire): array {
    $out = [];
    if (!tr_est_pdg()) {
        foreach ((array) (tr_moi()['magasins'] ?? []) as $m) if ((int) ($m['id'] ?? 0) > 0) $out[] = ['id' => (int) $m['id'], 'nom' => (string) ($m['nom'] ?? $m['id']), 'cherche' => tr_recette_norme((string) ($m['nom'] ?? ''))];
        return $out;
    }
    [$c, $b] = $lire('/shops');
    foreach ($c === 200 ? $b : [] as $m) {
        if (!is_array($m) || (int) ($m['id'] ?? 0) <= 0) continue;
        $noms = array_filter(array_map(static fn($k) => trim((string) ($m[$k] ?? '')), ['city', 'representative_name', 'name']), static fn($x) => $x !== '');
        $out[] = ['id' => (int) $m['id'], 'nom' => (string) (reset($noms) ?: $m['id']), 'cherche' => tr_recette_norme(implode(' ', $noms))];
    }
    return $out;
}

/** L'outil recette_produit : [texte pour Claude, erreur ?]. $lire : la voie (les tests ; défaut tr_recette_lire). */
function tr_recette_produit(array $in, ?callable $lire = null): array {
    try {
        $lire ??= 'tr_recette_lire';
        $q = trim((string) ($in['produit'] ?? ''));
        if ($q === '') return ['Quel produit ? Donne son nom ou son numéro.', true];
        $n = $in['pieces'] ?? 1;
        if (!is_numeric($n) || (float) $n <= 0 || (float) $n > TR_RECETTE_PIECES_MAX) return ['Le nombre de pièces doit être un nombre entre 1 et ' . tr_recette_nombre((float) TR_RECETTE_PIECES_MAX) . ' : demande-le.', true];
        $pieces = (float) $n;
        $mags = tr_recette_magasins($lire);
        if (!$mags) return ["Aucun magasin lisible : la recette se lit dans un magasin (son coût et ses produits en dépendent).", true];
        $dits = implode(', ', array_map(static fn($m) => $m['nom'] . ' (' . $m['id'] . ')', $mags));
        $mq = trim((string) ($in['magasin'] ?? ''));
        if ($mq !== '') {
            $nm = tr_recette_norme($mq);
            $mags = array_values(array_filter($mags, static fn($m) => (string) $m['id'] === $mq || ($nm !== '' && !ctype_digit($mq) && str_contains($m['cherche'], $nm))));
            if (!$mags) return [(tr_est_pdg() ? "Magasin inconnu : « $mq ». Les magasins : " : "« $mq » n'est pas un de tes magasins : ") . $dits . '.', true];
        }
        // Le produit : dans le magasin nommé, sinon le premier magasin où il existe.
        $mag = null; $trouves = []; $codes = [];
        foreach (array_slice($mags, 0, 8) as $m) {
            [$c, $produits] = $lire('/shops/' . $m['id'] . '/products/available');
            if ($c !== 200) { $codes[] = $c; continue; }
            $trouves = tr_recette_chercher($produits, $q);
            if ($trouves) { $mag = $m; break; }
            $mag ??= $m;
        }
        if (!$trouves) {
            if ($mag === null) return ["L'ERP ne rend pas les produits (HTTP " . implode(', ', array_unique($codes)) . ').' . (array_intersect($codes, [401, 403]) ? " Ce compte de l'ERP n'ouvre pas les produits du magasin." : ''), true];
            return ["Aucun produit « $q » dans " . (count($mags) > 1 ? 'les magasins ' : 'le magasin ') . implode(', ', array_column($mags, 'nom')) . '. Vérifie le nom (ou donne son numéro) : rien n\'est pris à la place.', true];
        }
        if (count($trouves) > 1) {
            $l = array_map(static fn($p) => '- ' . $p['name'] . ' (n° ' . $p['id'] . (trim((string) ($p['category_name'] ?? '')) !== '' ? ', ' . trim((string) $p['category_name']) : '') . ')', array_slice($trouves, 0, 12));
            return ["Plusieurs produits répondent à « $q » à {$mag['nom']} :\n" . implode("\n", $l) . (count($trouves) > 12 ? "\n… et " . (count($trouves) - 12) . ' de plus' : '')
                . "\nLequel ? Demande-le, puis rappelle recette_produit avec son numéro.", false];
        }
        $p = $trouves[0];
        $rid = (int) ($p['id_recipe'] ?? 0);
        if ($rid <= 0) return ["« {$p['name']} » (n° {$p['id']}) n'a pas de recette liée dans l'ERP : rien à calculer. Elle se pose au panel (produit → recette).", true];
        [$c, $cout] = $lire('/shops/' . $mag['id'] . '/recipes/' . $rid . '/cost');
        if ($c !== 200 || !is_array($cout['elements'] ?? null))
            return ["L'ERP ne rend pas la recette de « {$p['name']} » (HTTP $c)." . (in_array($c, [401, 403], true) ? " Ce compte de l'ERP n'ouvre pas les recettes : à demander au siège." : ''), true];
        [$c2, $recette] = $lire('/recipes/' . $rid);
        return [tr_recette_texte($p, $mag, $pieces, tr_recette_calculer($cout, $c2 === 200 ? $recette : [], $pieces), $c2 === 200), false];
    } catch (Throwable $e) { return ['Recette : ' . tr_sans_secret($e->getMessage()), true]; }
}

/** La recette en clair, pour Claude : les quantités déjà multipliées. Le coût matière : au siège seulement. */
function tr_recette_texte(array $p, array $mag, float $pieces, array $r, bool $etapesLues): string {
    $cat = trim((string) ($p['category_name'] ?? ''));
    $l = ["Recette de « {$p['name']} » (produit n° {$p['id']}" . ($cat !== '' ? ", $cat" : '') . ") — magasin {$mag['nom']} — pour " . tr_recette_quantite($pieces, 'pcs') . '.'];
    $l[] = $r['rendement'] === null
        ? "Le rendement n'est pas renseigné dans l'ERP : la recette est comptée pour 1 pièce, quantités multipliées par " . tr_recette_nombre($r['facteur']) . '.'
        : "La recette de l'ERP donne " . tr_recette_quantite($r['rendement'], 'pcs') . ' : quantités multipliées par ' . tr_recette_nombre($r['facteur']) . '.';
    $l[] = 'Ingrédients :';
    if (!$r['lignes']) $l[] = "(aucune ligne dans la recette de l'ERP)";
    foreach ($r['lignes'] as $x) {
        $l[] = str_repeat('    ', $x['niveau']) . ($x['niveau'] > 0 ? '· ' : '- ') . $x['nom'] . ($x['sous'] ? ' (sous-recette)' : '') . ' : '
            . ($x['q'] !== null ? tr_recette_quantite($x['q'], $x['u']) : "quantité non renseignée dans l'ERP");
    }
    if ($r['etapes']) { $l[] = 'Étapes :'; foreach ($r['etapes'] as $i => $e) $l[] = ($i + 1) . '. ' . $e; }
    else $l[] = $etapesLues ? "Étapes : aucune étape dans l'ERP pour cette recette (n'en invente pas)." : "Étapes : non lues (l'ERP n'a pas rendu la recette) ; n'en invente pas.";
    $al = trim((string) ($p['grouped_allergens'] ?? '')) ?: implode(', ', $r['allergenes']);
    $l[] = 'Allergènes : ' . ($al !== '' ? $al : "non renseignés dans l'ERP") . '.';
    if (tr_est_pdg()) {
        $l[] = $r['cout_piece'] !== null && $r['cout_complet']
            ? 'Coût matière (HT) : ' . number_format($r['cout_piece'], 2, ',', ' ') . ' € la pièce, ' . number_format((float) $r['cout_total'], 2, ',', ' ') . ' € pour ' . tr_recette_quantite($pieces, 'pcs') . '.'
            : "Coût matière : incomplet ou nul dans l'ERP (des matières sans prix) : pas de chiffre sûr.";
    }
    $l[] = "Source : l'ERP, lu à l'instant ; quantités calculées par le serveur : donne-les telles quelles.";
    return implode("\n", $l);
}
