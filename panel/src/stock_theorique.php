<?php
declare(strict_types=1);

require_once __DIR__ . '/achats.php';

/**
 * Achats › LE STOCK THÉORIQUE (04/12/2026, Sam : « la centrale d'achat dit aux franchisés, dans leur assistant, ce qu'ils
 * ont en stock », « tu peux lui demander s'il me reste assez de baguettes jusque jeudi, et l'agent calcule en fonction
 * de ton stock, de ce que tu as vendu, de la prévision des ventes », puis « lance-toi, commence par le stock théorique »).
 *
 * Le stock que TF Buddy tient ne baisse pas avec les ventes : il vaut le dernier inventaire plus les livraisons
 * réceptionnées (consultant/src/inventaires.php l'a mesuré). Le stock théorique, matière par matière, est donc :
 *
 *   théorique = stock de TF Buddy − ventes depuis l'inventaire × recette − produits jetés × recette
 *
 * et, jusqu'à une date :
 *
 *   reste = théorique + commandes à venir d'ici là − ventes prévues × recette
 *
 * - Les ventes : les tickets de TF Buddy, heure par heure (svProduitsJour), depuis l'heure de l'inventaire ; une portion
 *   compte pour sa fraction de la pièce.
 * - La recette : `/shops/{s}/recipes/{recette}/cost`, sous-recettes dépliées, en quantité BRUTE (`quantity_cost` : la
 *   perte de la recette comprise, ce qui quitte vraiment le stock), ramenée à une pièce par le rendement. Vérifié le
 *   04/12/2026 sur Corbais : en quantité nette, ce calcul retombe à l'unité près sur l'usage que TF Buddy donne pour la
 *   même semaine (`material-requisitions/list` : baguettes 758, salade 9 191 g, carottes 11 562 g, gouda 5 578 g).
 * - Les produits jetés : `/shops/{s}/products/waste` (les pièces, rien d'autre : la réponse porte la fiche du magasin).
 * - La prévision d'un jour : la moyenne des quatre derniers mêmes jours de la semaine où le magasin a vendu ; pour
 *   aujourd'hui, ce qui reste à vendre (la prévision moins ce qui est déjà vendu).
 * - Les commandes : celles que TF Buddy tient pour nouvelles ou en route. Attendue aujourd'hui ou avant et pas encore
 *   réceptionnée : elle est À RÉCEPTIONNER (Sam, 04/12/2026 : « rappeler la validation des commandes entrantes de matière
 *   première dans l'ERP ») ; tant qu'elle ne l'est pas, son contenu manque au stock de TF Buddy, donc au théorique.
 *
 * Tout est lu dans TF Buddy par son API, jamais en SQL ; rien n'est écrit. Seules les recettes lues sont gardées un jour
 * (`stkRec:{magasin}`), comme les tickets des ventes le sont déjà.
 *
 *   GET /dashboard/achats/stock-theorique?shop=[&jusque=AAAA-MM-JJ][&q=mots]
 *
 * L'acheteur de l'assistant du magasin le lit par l'outil `stock_theorique` (stkOutils, stkOutil), et propose
 * « Réceptionner les commandes arrivées » dans ses à-faire (stkAFaire).
 */

const STK_RAFALE = 15;            // matières au même horodatage dans le stock : la trace d'un inventaire
const STK_SNAP = 10800;           // secondes autour de l'heure de l'inventaire où chercher cette trace
const STK_SEMAINES = 4;           // la prévision : les quatre derniers mêmes jours
const STK_HORIZON = 14;           // jours à venir au plus
const STK_INV_VIEUX = 21;         // jours : au-delà, l'inventaire est trop ancien pour un stock théorique
const STK_TICKETS = 2500;         // tickets lus au plus par calcul (les jours passés sont déjà gardés)
const STK_RECETTES = 220;         // recettes lues au plus par calcul ; le reste au suivant
const STK_RECETTES_SEC = 30;      // secondes au plus pour les lire
const STK_TTL_RECETTE = 86400;    // une recette lue vaut un jour ; plus vieille, elle sert encore si la relecture échoue
const STK_COMMANDES = 12;         // commandes en cours dont les lignes se lisent une à une, au plus
const STK_OUTIL_LIGNES = 12;      // lignes rendues à l'assistant
const STK_OBJECTIF_MAX = 1.5;     // la prévision n'est jamais portée à plus d'une fois et demie l'habitude
const STK_JOURS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

/* ── Ce qui ne dépend de rien (testé : panel/bin/tests_stock_theorique.php) ─────────────────────────────────────── */

/** Une unité de TF Buddy : [famille (masse, volume, piece), facteur vers la plus petite (g, ml, pièce)]. */
function stkUnite(string $u): array
{
    $u = mb_strtolower(trim($u));
    return ['kg' => ['masse', 1000.0], 'g' => ['masse', 1.0], 'gr' => ['masse', 1.0], 'l' => ['volume', 1000.0], 'lt' => ['volume', 1000.0],
        'cl' => ['volume', 10.0], 'ml' => ['volume', 1.0]][$u] ?? ['piece', 1.0];
}

/** Un nom ramené à ses mots : minuscules, sans accents, sans le pluriel (« Baguettes » et « baguette » se trouvent). */
function stkMots(string $t): array
{
    $t = mb_strtolower($t);
    $t = strtr($t, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'œ' => 'oe', '’' => ' ', '\'' => ' ']);
    $m = preg_split('/[^a-z0-9]+/', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    return array_values(array_map(static fn ($w) => strlen($w) > 3 ? rtrim($w, 'sx') : $w, $m));
}

/** Tous les mots cherchés sont-ils dans ce nom (au début d'un de ses mots) ? */
function stkTrouve(array $cherche, string $nom): bool
{
    if ($cherche === []) { return true; }
    $mots = stkMots($nom);
    foreach ($cherche as $c) {
        $vu = false;
        foreach ($mots as $m) { if (str_starts_with($m, $c)) { $vu = true; break; } }
        if (!$vu) { return false; }
    }
    return true;
}

/**
 * Une recette telle que `/shops/{s}/recipes/{id}/cost` la rend → [matière => [quantité pour UNE pièce, dans la plus petite
 * unité, famille]]. Les sous-recettes sont dépliées : leurs lignes portent déjà la quantité ramenée au besoin du produit
 * (`quantity_cost`, brute ; `required_quantity`, nette, à défaut), jamais `recipe_quantity` (celle de la sous-recette entière).
 */
function stkRecette(array $c): array
{
    $rend = is_numeric($c['yield_quantity'] ?? null) && (float) $c['yield_quantity'] > 0 ? (float) $c['yield_quantity'] : 1.0;
    $out = [];
    $marche = static function (array $els, int $prof) use (&$marche, &$out, $rend): void {
        foreach ($els as $e) {
            if (!is_array($e)) { continue; }
            $type = strtolower((string) ($e['type'] ?? 'ingredient'));
            if ($type === 'sub-recipe' || $type === 'subrecipe') {
                if ($prof < 6) { $marche((array) ($e['elements'] ?? []), $prof + 1); }
                continue;
            }
            $mid = (int) ($e['material_id'] ?? $e['ingredient_id'] ?? 0);
            $q = is_numeric($e['quantity_cost'] ?? null) ? (float) $e['quantity_cost'] : (is_numeric($e['required_quantity'] ?? null) ? (float) $e['required_quantity'] : null);
            if ($mid <= 0 || $q === null || $q <= 0) { continue; }
            [$fam, $f] = stkUnite((string) ($e['unit_name'] ?? ''));
            $out[$mid] = [round(($out[$mid][0] ?? 0.0) + $q * $f / $rend, 6), $fam];
        }
    };
    $marche((array) ($c['elements'] ?? []), 0);
    return $out;
}

/**
 * L'instant du dernier inventaire, à l'heure du magasin. `created_at` d'un inventaire est en UTC dans TF Buddy (mesuré le
 * 12/10/2026, inventaires.php : 09:13 devenu 11:13 dans le grand livre), alors que le stock et les tickets sont à l'heure
 * locale. Le comptage laisse sa trace dans le stock : les matières comptées portent le même `last_modified`. Quand une
 * telle rafale est à moins de trois heures, c'est elle l'instant ; sinon l'heure UTC ramenée à Bruxelles.
 * → ['at' => 'AAAA-MM-JJ HH:MM:SS', 'source' => 'stock' | 'inventaire'] ; null si la date est illisible.
 */
function stkInstantInventaire(string $cree, array $stock): ?array
{
    $cree = trim($cree);
    if ($cree === '') { return null; }
    $bxl = new DateTimeZone('Europe/Brussels');
    try {
        $fuseauDit = (bool) preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $cree);
        $utc = new DateTimeImmutable($cree, new DateTimeZone('UTC'));
        $local = $utc->setTimezone($bxl)->format('Y-m-d H:i:s');
        $brut = $fuseauDit ? $local : substr(str_replace('T', ' ', $cree), 0, 19);
    } catch (Throwable $e) { return null; }
    $rafales = [];
    foreach ($stock as $i) {
        $m = substr((string) ($i['last_modified'] ?? ''), 0, 19);
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $m)) { $rafales[$m] = ($rafales[$m] ?? 0) + 1; }
    }
    $mieux = null; $ecart = STK_SNAP + 1;
    foreach ($rafales as $m => $n) {
        if ($n < STK_RAFALE) { continue; }
        $e = min(abs(strtotime($m) - strtotime($local)), abs(strtotime($m) - strtotime($brut)));
        if ($e < $ecart) { $ecart = $e; $mieux = (string) $m; }
    }
    return $mieux !== null ? ['at' => $mieux, 'source' => 'stock'] : ['at' => $local, 'source' => 'inventaire'];
}

/**
 * Les ventes d'un jour pliées par pièce : ce que svProduitsJour rend ({heure: {« pid » ou « pid:portion »: [nom, q, …]}})
 * → [[pid => [heure => pièces]], [pid => nom]]. Une portion compte pour sa fraction (« Tarte — 1/2 » : une demie).
 */
function stkPlier(?array $p): array
{
    $q = []; $noms = [];
    foreach ((array) $p as $h => $lst) {
        foreach ((array) $lst as $cle => $x) {
            $cle = (string) $cle; $pid = (int) explode(':', $cle)[0];
            if ($pid <= 0 || !is_array($x)) { continue; }
            $nom = (string) ($x[0] ?? '');
            $f = 1.0; $pos = mb_strrpos($nom, ' — ');
            if (str_contains($cle, ':') && $pos !== false && preg_match('#^(\d+)\s*/\s*(\d+)$#', trim(mb_substr($nom, $pos + 3)), $m) && (int) $m[1] > 0 && (int) $m[2] > 0) {
                $f = min(1.0, (int) $m[1] / (int) $m[2]);
            }
            $q[$pid][(int) $h] = ($q[$pid][(int) $h] ?? 0.0) + (float) ($x[1] ?? 0) * $f;
            if (!isset($noms[$pid]) || !str_contains($cle, ':')) { $noms[$pid] = str_contains($cle, ':') && $pos !== false ? mb_substr($nom, 0, $pos) : $nom; }
        }
    }
    return [$q, $noms];
}

/** Le chiffre d'un jour de tickets (la somme des ventes des lignes), dans l'unité des tickets gardés. */
function stkCaJour(?array $p): float
{
    $ca = 0.0;
    foreach ((array) $p as $lst) { foreach ((array) $lst as $x) { if (is_array($x)) { $ca += (float) ($x[2] ?? 0); } } }
    return round($ca, 2);
}

/**
 * Le coefficient qui porte la prévision au niveau de l'objectif : ce qu'il reste à faire d'ici la fin de la période
 * (objectif − déjà fait) rapporté à ce que les ventes habituelles y feraient. Jamais sous 1 (un objectif déjà dépassé ne
 * fait pas commander moins que l'habitude), jamais au-dessus de STK_OBJECTIF_MAX (un objectif très au-dessus de l'habitude
 * ferait commander pour des ventes qui ne se sont jamais vues) : `plafonne` le dit.
 * → ['facteur', 'brut' (le rapport avant bornes, null sans prévision), 'objectif', 'fait', 'prevu', 'plafonne'].
 */
function stkObjectif(?float $objectif, float $fait, float $prevu): array
{
    $brut = $objectif !== null && $objectif > 0 && $prevu > 0 ? ($objectif - $fait) / $prevu : null;
    $f = $brut === null ? 1.0 : min(STK_OBJECTIF_MAX, max(1.0, $brut));
    return ['facteur' => round($f, 3), 'brut' => $brut === null ? null : round($brut, 3), 'objectif' => $objectif, 'fait' => round($fait, 2), 'prevu' => round($prevu, 2),
        'plafonne' => $brut !== null && $brut > STK_OBJECTIF_MAX];
}

/**
 * L'objectif de la semaine, face à ce que les ventes habituelles feraient d'ici dimanche.
 *   $sem        la semaine du budget, jour par jour [{date, ca (le chiffre fait, null à venir), objectif}] (amBudget) ;
 *   $caAuj      le chiffre d'aujourd'hui jusqu'ici, dans l'unité du budget ;
 *   $caTickets  [jour => chiffre des tickets gardés] ;
 *   $prevu      [jour => chiffre habituel des tickets] d'aujourd'hui à dimanche (aujourd'hui : la journée entière).
 * Les tickets et le budget ne comptent pas toujours dans la même unité (TTC, hors TVA) : `echelle` les rapproche sur les
 * jours de la semaine déjà faits (budget ÷ tickets, gardé entre 0,6 et 1,6 ; sans jour fait : 1).
 * → stkObjectif + ['echelle'], ou null sans objectif.
 */
function stkObjectifSemaine(array $sem, ?float $caAuj, array $caTickets, array $prevu, string $auj): ?array
{
    $obj = 0.0; $fait = 0.0; $b = 0.0; $t = 0.0;
    foreach ($sem as $d) {
        if (!is_array($d)) { continue; }
        $j = (string) ($d['date'] ?? '');
        if (is_numeric($d['objectif'] ?? null)) { $obj += (float) $d['objectif']; }
        if ($j === '' || $j >= $auj || !is_numeric($d['ca'] ?? null)) { continue; }
        $fait += (float) $d['ca'];
        if (($caTickets[$j] ?? 0) > 0 && (float) $d['ca'] > 0) { $b += (float) $d['ca']; $t += (float) $caTickets[$j]; }
    }
    if ($obj <= 0) { return null; }
    if ($caAuj !== null && $caAuj > 0) {
        $fait += $caAuj;
        if (($caTickets[$auj] ?? 0) > 0) { $b += $caAuj; $t += (float) $caTickets[$auj]; }
    }
    $echelle = $t > 0 && $b / $t >= 0.6 && $b / $t <= 1.6 ? $b / $t : 1.0;
    $reste = 0.0;
    foreach ($prevu as $j => $v) { $reste += (string) $j === $auj ? max(0.0, (float) $v - (float) ($caTickets[$auj] ?? 0.0)) : ((string) $j > $auj ? (float) $v : 0.0); }
    return stkObjectif($obj, $fait, $reste * $echelle) + ['echelle' => round($echelle, 3)];
}

/** Une quantité de la plus petite unité dite comme on la lit : « 8,5 kg », « 450 g », « 3 litres », « 12 pièces ». */
function stkDit(float $base, string $famille): string
{
    $n = static fn (float $v) => abs($v) < 10 ? (rtrim(rtrim(number_format($v, 1, ',', ' '), '0'), ',') ?: '0') : number_format($v, 0, ',', ' ');
    if ($famille === 'piece') { $v = round($base, abs($base) < 10 ? 1 : 0); return $n($v) . ' pièce' . (abs($v) >= 2 ? 's' : ''); }
    [$grand, $petit] = $famille === 'masse' ? ['kg', 'g'] : ['litres', 'ml'];
    return abs($base) >= 1000 ? $n($base / 1000) . ' ' . $grand : $n(round($base)) . ' ' . $petit;
}

/** Les pièces vendues depuis l'inventaire : les jours pliés [jour => [pid => [heure => pièces]]], dès l'heure du comptage. */
function stkVendu(array $jours, string $depuis): array
{
    $dA = substr($depuis, 0, 10); $hA = (int) substr($depuis, 11, 2);
    $out = [];
    foreach ($jours as $j => $prods) {
        if ((string) $j < $dA) { continue; }
        foreach ($prods as $pid => $hs) {
            foreach ($hs as $h => $q) {
                if ((string) $j === $dA && (int) $h < $hA) { continue; }
                $out[(int) $pid] = ($out[(int) $pid] ?? 0.0) + (float) $q;
            }
        }
    }
    return $out;
}

/** Des pièces de produits ramenées aux matières : [[matière => quantité (plus petite unité)], [matière => [pid => quantité]], [pid sans recette => pièces]]. */
function stkMatieres(array $pieces, array $recettes): array
{
    $m = []; $par = []; $sans = [];
    foreach ($pieces as $pid => $q) {
        $q = (float) $q;
        if ($q <= 0) { continue; }
        if (!isset($recettes[$pid])) { $sans[(int) $pid] = $q; continue; }
        foreach ($recettes[$pid] as $mid => $r) {
            $x = $q * (float) $r[0];
            $m[$mid] = ($m[$mid] ?? 0.0) + $x;
            $par[$mid][(int) $pid] = ($par[$mid][(int) $pid] ?? 0.0) + $x;
        }
    }
    return [$m, $par, $sans];
}

/**
 * La prévision des ventes : pour chaque jour demandé, la moyenne des `$semaines` derniers mêmes jours de la semaine où le
 * magasin a vendu. `$histo` : [jour => [pid => pièces]] (un jour lu sans vente = fermé ; un jour absent = pas lu).
 * → [jour => ['pieces' => [pid => q], 'base' => jours ouverts comptés, 'lus' => jours lus]] ; `base` 0 avec des jours lus :
 * fermé ce jour-là d'habitude ; `lus` 0 : prévision inconnue.
 */
function stkPrevision(array $histo, array $jours, string $aujourdhui, int $semaines = STK_SEMAINES): array
{
    $out = [];
    foreach ($jours as $j) {
        $somme = []; $base = 0; $lus = 0;
        for ($k = 1, $pris = 0; $k <= 12 && $pris < $semaines; $k++) {
            $r = date('Y-m-d', strtotime($j . ' -' . (7 * $k) . ' days'));
            if ($r >= $aujourdhui) { continue; }                 // un jour à venir, ou aujourd'hui qui n'est pas fini
            $pris++;
            if (!array_key_exists($r, $histo)) { continue; }
            $lus++;
            if (array_sum($histo[$r]) <= 0) { continue; }
            $base++;
            foreach ($histo[$r] as $pid => $q) { $somme[(int) $pid] = ($somme[(int) $pid] ?? 0.0) + (float) $q; }
        }
        $out[$j] = ['pieces' => $base > 0 ? array_map(static fn ($q) => $q / $base, $somme) : [], 'base' => $base, 'lus' => $lus];
    }
    return $out;
}

/**
 * Le calcul, sans rien lire. `$D` :
 *   stock      les lignes de `material-inventory` ;
 *   depuis     l'instant de l'inventaire (heure locale) ;
 *   ventes     [jour => [pid => [heure => pièces]]] depuis le jour de l'inventaire, aujourd'hui compris ;
 *   jetes      [pid => pièces] jetées depuis l'inventaire ;
 *   histo      [jour => [pid => pièces]] des jours passés, pour la prévision ;
 *   recettes   [pid => [matière => [quantité, famille]]] ;
 *   noms       [pid => nom] ;
 *   commandes  [{id, cle, fournisseur, attendue, lignes: [[matière, quantité, unité]]}] en cours ;
 *   facteurs   [jour => coefficient] : la prévision du jour multipliée (l'objectif de la semaine, stkObjectif) ; absent : 1.
 * → les lignes (une par matière de l'inventaire qui a du stock ou que les ventes consomment), ce qui est à réceptionner,
 *   les produits sans recette. L'état d'une ligne : `manque` (avant la date), `negatif` (la caisse a vendu plus que le stock
 *   ne portait), `aVerifier` (l'unité de la recette n'est pas celle du stock), `nonCompte` (TF Buddy n'en tient aucun stock), `ok`.
 */
function stkCalcul(array $D, string $maintenant, string $jusque): array
{
    $auj = substr($maintenant, 0, 10);
    $rec = $D['recettes'] ?? []; $noms = $D['noms'] ?? [];
    [$vM, $parV, $sansV] = stkMatieres(stkVendu($D['ventes'] ?? [], (string) $D['depuis']), $rec);
    [$wM, , $sansW] = stkMatieres($D['jetes'] ?? [], $rec);
    // La prévision, jour par jour ; aujourd'hui : ce qui reste à vendre.
    $jours = [];
    for ($j = $auj; $j <= $jusque; $j = date('Y-m-d', strtotime($j . ' +1 day'))) { $jours[] = $j; }
    $prev = stkPrevision($D['histo'] ?? [], $jours, $auj);
    $venduAuj = [];
    foreach (($D['ventes'][$auj] ?? []) as $pid => $hs) { $venduAuj[(int) $pid] = array_sum($hs); }
    $besoins = []; $parB = []; $inconnus = [];
    foreach ($jours as $j) {
        if ($prev[$j]['lus'] === 0) { $inconnus[] = $j; }
        $p = $prev[$j]['pieces'];
        // `facteurs` : la prévision d'un jour relevée au niveau de l'objectif (stkObjectif) ; sans lui, les ventes habituelles.
        $k = (float) ($D['facteurs'][$j] ?? 1.0);
        if ($k !== 1.0) { foreach ($p as $pid => $q) { $p[$pid] = $q * $k; } }
        if ($j === $auj) { foreach ($p as $pid => $q) { $p[$pid] = max(0.0, $q - ($venduAuj[$pid] ?? 0.0)); } }
        [$besoins[$j], $pb] = stkMatieres($p, $rec);
        foreach ($pb as $mid => $l) { foreach ($l as $pid => $q) { $parB[$mid][$pid] = ($parB[$mid][$pid] ?? 0.0) + $q; } }
    }
    // Les commandes en cours : attendue aujourd'hui ou avant → à réceptionner ; plus tard → un arrivage ce jour-là.
    $attente = []; $arrivages = []; $aRecep = []; $aVenir = []; $uniteDe = [];
    foreach ($D['stock'] ?? [] as $i) { if (is_array($i) && (int) ($i['id_material'] ?? 0) > 0) { $uniteDe[(int) $i['id_material']] = stkUnite((string) ($i['unit_name'] ?? '')); } }
    foreach ($D['commandes'] ?? [] as $c) {
        $quand = (string) ($c['attendue'] ?? '');
        $due = $quand !== '' && $quand <= $auj;
        $resume = ['id' => (int) ($c['id'] ?? 0), 'cle' => (string) ($c['cle'] ?? ''), 'fournisseur' => (string) ($c['fournisseur'] ?? ''), 'attendue' => $quand !== '' ? $quand : null,
            'retard' => $due ? (int) round((strtotime($auj) - strtotime($quand)) / 86400) : 0, 'lignes' => is_array($c['lignes'] ?? null) ? count($c['lignes']) : null];
        if ($due) { $aRecep[] = $resume; } else { $aVenir[] = $resume; }
        foreach ($c['lignes'] ?? [] as $l) {
            // La ligne est dans l'unité de la commande : ramenée à celle du stock quand elles sont de la même famille (kg et g).
            $mid = (int) ($l[0] ?? 0); $q = (float) ($l[1] ?? 0);
            [$fl, $kl] = stkUnite((string) ($l[2] ?? ''));
            [$fs, $ks] = $uniteDe[$mid] ?? [$fl, $kl];
            if ($fl === $fs) { $q = $q * $kl / $ks; }
            if ($mid <= 0 || $q <= 0) { continue; }
            if ($due) { $attente[$mid] = ($attente[$mid] ?? 0.0) + $q; }
            elseif ($quand !== '' && $quand <= $jusque) { $arrivages[$mid][$quand] = ($arrivages[$mid][$quand] ?? 0.0) + $q; }
        }
    }
    usort($aRecep, static fn ($a, $b) => [$a['attendue'], $a['id']] <=> [$b['attendue'], $b['id']]);
    $L = []; $compte = ['tout' => 0, 'manque' => 0, 'negatif' => 0, 'aVerifier' => 0, 'nonCompte' => 0];
    foreach ($D['stock'] ?? [] as $i) {
        if (!is_array($i) || (array_key_exists('exist_in_inventory', $i) && (int) $i['exist_in_inventory'] !== 1)) { continue; }
        $mid = (int) ($i['id_material'] ?? 0);
        if ($mid <= 0) { continue; }
        $unite = (string) ($i['unit_name'] ?? '');
        [$fam, $f] = stkUnite($unite);
        $stock = (float) ($i['current_quantity'] ?? 0);
        // Une recette qui compte la matière dans une autre famille d'unité (des grammes pour une matière en pièces) : pas de calcul.
        $douteux = false;
        foreach ([$parV[$mid] ?? [], $parB[$mid] ?? []] as $l) { foreach (array_keys($l) as $pid) { if (($rec[$pid][$mid][1] ?? $fam) !== $fam) { $douteux = true; } } }
        $vendu = ($vM[$mid] ?? 0.0) / $f; $jete = ($wM[$mid] ?? 0.0) / $f;
        $besoin = 0.0; foreach ($jours as $j) { $besoin += ($besoins[$j][$mid] ?? 0.0) / $f; }
        $arr = $arrivages[$mid] ?? []; $att = $attente[$mid] ?? 0.0;
        if ($stock == 0.0 && $vendu + $jete + $besoin + $att + array_sum($arr) < 1e-9) { continue; }     // rien ne bouge
        $prods = $parV[$mid] ?? [];
        if ($prods === []) { $prods = $parB[$mid] ?? []; }
        arsort($prods);
        $ligne = ['id' => $mid, 'nom' => trim((string) ($i['material_name'] ?? '')) ?: 'matière n° ' . $mid, 'cat' => trim((string) ($i['category_name'] ?? '')) ?: 'Sans catégorie',
            'unite' => $unite, 'stock' => round($stock, 3), 'vendu' => round($vendu, 3), 'jete' => round($jete, 3),
            'theorique' => null, 'besoin' => round($besoin, 3), 'aReceptionner' => round($att, 3), 'arrivages' => round(array_sum($arr), 3),
            'reste' => null, 'resteSiRecu' => null, 'rupture' => null, 'aCommander' => null, 'etat' => 'aVerifier',
            'produits' => array_map(static fn ($pid) => (string) ($noms[$pid] ?? 'produit n° ' . $pid), array_slice(array_keys($prods), 0, 4))];
        if ($stock == 0.0 && $att + array_sum($arr) < 1e-9) {
            // TF Buddy ne tient RIEN de cette matière alors que la caisse en consomme : elle n'a pas été comptée au dernier
            // inventaire et rien n'a été réceptionné depuis (Corbais, 04/12/2026 : 193 matières sur 243). Un « théorique » de
            // −209 baguettes ne dirait rien : pas de stock théorique, mais ce que les ventes prévues en demandent reste dit.
            $ligne['etat'] = 'nonCompte';
            $ligne['aCommander'] = round($besoin, 3);          // le stock est inconnu : tout le besoin, à corriger de ce qui est en réserve
        } elseif (!$douteux) {
            $theo = $stock - $vendu - $jete;
            $ligne['theorique'] = round($theo, 3);
            $ligne['reste'] = round($theo + array_sum($arr) - $besoin, 3);
            $ligne['resteSiRecu'] = $att > 0 ? round($theo + $att + array_sum($arr) - $besoin, 3) : null;
            // À commander pour tenir jusqu'à la date : ce qui manque, la commande arrivée (à réceptionner) tenue pour livrée ;
            // un stock théorique négatif compte pour zéro (on ne commande pas pour combler une erreur de comptage).
            $ligne['aCommander'] = round(max(0.0, $besoin - max(0.0, $theo) - $att - array_sum($arr)), 3);
            // Le premier jour où le stock ne couvre plus les ventes prévues (les arrivages comptés le matin de leur jour).
            $solde = $theo;
            foreach ($jours as $j) {
                $solde += ($arr[$j] ?? 0.0) - ($besoins[$j][$mid] ?? 0.0) / $f;
                if ($solde < -1e-6 && ($besoins[$j][$mid] ?? 0.0) > 0) { $ligne['rupture'] = $j; break; }
            }
            // Négatif : la caisse a vendu plus que le stock ne portait (une livraison pas réceptionnée, une matière pas comptée).
            $ligne['etat'] = $theo < -max(0.5, 0.05 * ($vendu + $jete)) ? 'negatif' : ($ligne['rupture'] !== null ? 'manque' : 'ok');
        }
        $L[] = $ligne;
        $compte['tout']++;
        if (isset($compte[$ligne['etat']])) { $compte[$ligne['etat']]++; }
    }
    // Ce qui manque le plus tôt d'abord, puis les stocks négatifs, les unités à vérifier, les matières sans stock tenu (la
    // plus demandée d'abord), le reste par nom.
    $rang = ['manque' => 0, 'negatif' => 1, 'aVerifier' => 2, 'nonCompte' => 3, 'ok' => 4];
    $cle = static fn ($l) => [$rang[$l['etat']], $l['rupture'] ?? '9999', $l['etat'] === 'nonCompte' ? -($l['besoin'] + $l['vendu']) : 0, mb_strtolower($l['nom'])];
    usort($L, static fn ($a, $b) => $cle($a) <=> $cle($b));
    $sans = [];
    foreach ($sansV as $pid => $q) { $sans[$pid] = ($sans[$pid] ?? 0.0) + $q; }
    foreach ($sansW as $pid => $q) { $sans[$pid] = ($sans[$pid] ?? 0.0) + $q; }
    arsort($sans);
    return ['lignes' => $L, 'compte' => $compte, 'aReceptionner' => $aRecep, 'aVenir' => $aVenir,
        'sansRecette' => array_map(static fn ($pid, $q) => ['id' => (int) $pid, 'nom' => (string) ($noms[$pid] ?? 'produit n° ' . $pid), 'pieces' => round($q, 1)], array_keys(array_slice($sans, 0, 8, true)), array_slice($sans, 0, 8, true)),
        'nSansRecette' => count($sans), 'joursSansPrevision' => $inconnus,
        'prevision' => array_map(static fn ($j) => ['jour' => $j, 'base' => $prev[$j]['base'], 'lus' => $prev[$j]['lus']], $jours)];
}

/** Un jour dit comme on le dit : « jeudi 10/12 ». */
function stkJour(string $d): string
{
    $t = strtotime($d);
    return $t === false ? $d : STK_JOURS[((int) date('N', $t)) - 1] . ' ' . date('d/m', $t);
}

/** La date jusqu'où compter : celle demandée, entre aujourd'hui et STK_HORIZON jours ; sans elle, dans trois jours. */
function stkJusque(mixed $v, string $aujourdhui): string
{
    $d = achDate(is_scalar($v) ? (string) $v : '');
    $max = date('Y-m-d', strtotime($aujourdhui . ' +' . STK_HORIZON . ' days'));
    if ($d === null) { return date('Y-m-d', strtotime($aujourdhui . ' +3 days')); }
    return $d < $aujourdhui ? $aujourdhui : ($d > $max ? $max : $d);
}

/** Les lignes dont le nom, ou celui d'un produit qui consomme la matière, porte tous les mots cherchés. */
function stkFiltrer(array $lignes, string $q): array
{
    $c = stkMots($q);
    if ($c === []) { return $lignes; }
    $direct = array_values(array_filter($lignes, static fn ($l) => stkTrouve($c, $l['nom'])));
    if ($direct !== []) { return $direct; }
    return array_values(array_filter($lignes, static function ($l) use ($c) {
        foreach ($l['produits'] as $p) { if (stkTrouve($c, (string) $p)) { return true; } }
        return false;
    }));
}

/** Les commandes arrivées à dire en une ligne : « 2 commandes à réceptionner », et lesquelles. */
function stkReceptionTexte(array $aRecep): array
{
    $n = count($aRecep);
    if ($n === 0) { return ['', '']; }
    $det = array_map(static fn ($c) => trim(($c['fournisseur'] !== '' ? $c['fournisseur'] : 'commande n° ' . $c['id'])
        . ', attendue ' . ($c['retard'] === 0 ? 'aujourd’hui' : ($c['retard'] === 1 ? 'hier' : 'il y a ' . $c['retard'] . ' jours'))), array_slice($aRecep, 0, 3));
    return [$n === 1 ? 'Réceptionner la commande arrivée' : 'Réceptionner les ' . $n . ' commandes arrivées', implode(' · ', $det) . ($n > 3 ? ' · et ' . ($n - 3) . ' autre' . ($n - 3 > 1 ? 's' : '') : '')];
}

/* ── Les lectures dans TF Buddy ─────────────────────────────────────────────────────────────────────────────────── */

/** Une commande en cours et ses lignes : [matière, colis en route × taille du colis, unité de la ligne]. */
function stkCommande(array $o, ?array $lignes): array
{
    $c = achCommande($o);
    $L = null;
    if ($lignes !== null) {
        $L = [];
        foreach ($lignes as $p) {
            $l = achLigneEnRoute(is_array($p) ? $p : []);
            if ($l['id'] > 0 && $l['enRoute'] > 0) { $L[] = [$l['id'], round($l['enRoute'] * ($l['colis'] > 0 ? $l['colis'] : 1.0), 3), $l['unite']]; }
        }
    }
    return ['id' => $c['id'], 'cle' => $c['cle'], 'fournisseur' => $c['fournisseur'], 'attendue' => $c['attendue'], 'statut' => $c['statut'], 'lignes' => $L];
}

/**
 * Les commandes fournisseurs en cours du magasin (NEW, IN_TRANSIT). `$avecLignes` : chaque commande est relue pour ses
 * lignes en route (STK_COMMANDES au plus, les plus proches d'abord). → [commandes | null si TF Buddy ne les rend pas].
 */
function stkCommandes(int $shop, bool $avecLignes, mixed $lues = false): ?array
{
    if ($lues === false) { [$lues] = achLire('/shops/' . $shop . '/orders?status=NEW,IN_TRANSIT', 15); }
    if ($lues === null) { return null; }
    $O = array_values(array_filter(achListe($lues), static fn ($o) => (int) ($o['id'] ?? 0) > 0 && achAMoi($o, $shop)));
    usort($O, static fn ($a, $b) => [achCommande($a)['attendue'] ?: '9999', (int) $a['id']] <=> [achCommande($b)['attendue'] ?: '9999', (int) $b['id']]);
    $details = [];
    if ($avecLignes) {
        $ch = [];
        foreach (array_slice($O, 0, STK_COMMANDES) as $o) { if (!is_array($o['products'] ?? null)) { $ch[(int) $o['id']] = '/orders/' . (int) $o['id'] . '?include=products,in_transit'; } }
        foreach (achParallele($ch, 15) as $id => $d) { $x = achObjet($d); if ($x !== null && achAMoi($x, $shop)) { $details[(int) $id] = achListe($x['products'] ?? []); } }
    }
    return array_map(static fn ($o) => stkCommande($o, is_array($o['products'] ?? null) ? achListe($o['products']) : ($details[(int) $o['id']] ?? null)), $O);
}

/**
 * Les recettes des produits, par l'API : [pid => recette] et le nombre de recettes pas encore lues. Gardées un jour dans
 * `stkRec:{magasin}` (un seul bloc) ; STK_RECETTES lectures au plus par appel, les produits les plus vendus d'abord.
 */
function stkRecettes(int $shop, array $ridDe, array $pids): array
{
    $cle = 'stkRec:' . $shop;
    $c = function_exists('setting') ? setting($cle) : null;
    $garde = is_array($c) && is_array($c['r'] ?? null) ? $c['r'] : [];
    $aLire = []; $t = time();
    foreach ($pids as $pid) {
        $rid = (int) ($ridDe[$pid] ?? 0);
        if ($rid > 0 && !isset($aLire[$rid]) && (!isset($garde[$rid]) || (int) ($garde[$rid]['t'] ?? 0) < $t - STK_TTL_RECETTE)) { $aLire[$rid] = '/shops/' . $shop . '/recipes/' . $rid . '/cost'; }
    }
    $t0 = microtime(true); $change = false;
    foreach (array_chunk(array_slice($aLire, 0, STK_RECETTES, true), 24, true) as $lot) {
        if (microtime(true) - $t0 > STK_RECETTES_SEC) { break; }
        foreach (achParallele($lot, 20) as $rid => $d) {
            $o = achObjet($d);
            if ($o === null || !is_array($o['elements'] ?? null)) { continue; }
            $garde[(int) $rid] = ['t' => $t, 'm' => stkRecette($o)];
            $change = true;
        }
    }
    if ($change && function_exists('svGrave')) { svGrave($cle, ['r' => $garde]); }
    $out = []; $manque = [];
    foreach ($pids as $pid) {
        $rid = (int) ($ridDe[$pid] ?? 0);
        if ($rid <= 0) { continue; }
        if (isset($garde[$rid])) { $out[(int) $pid] = $garde[$rid]['m']; } else { $manque[$rid] = true; }
    }
    return [$out, count($manque)];
}

/**
 * Le stock théorique d'un magasin, lu et calculé. `ok` faux : TF Buddy ne rend pas le stock. Sans inventaire, ou un
 * inventaire de plus de STK_INV_VIEUX jours : les commandes à réceptionner sont dites, le théorique non (`calcule` faux).
 * `$opts['budget']` (amBudget) : la prévision des jours jusqu'à dimanche est relevée au niveau de l'objectif de la semaine
 * (stkObjectifSemaine) ; `objectif` le dit dans la réponse.
 */
function stkLire(int $shop, string $jusque, ?string $maintenant = null, array $opts = []): array
{
    @set_time_limit(110);
    $maintenant ??= (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s');
    $auj = substr($maintenant, 0, 10);
    [$inv, $r] = achInventaireBrut($shop);
    if ($inv === null) { return achIllisible($r, 'le stock du magasin'); }
    $P = achParallele(['h' => '/shops/' . $shop . '/materials/stocktakings', 'p' => '/shops/' . $shop . '/products/available', 'o' => '/shops/' . $shop . '/orders?status=NEW,IN_TRANSIT'], 25);
    $commandes = stkCommandes($shop, true, $P['o']);
    $H = array_values(array_filter(achListe($P['h']), static fn ($s) => trim((string) ($s['created_at'] ?? '')) !== ''));
    usort($H, static fn ($a, $b) => strcmp((string) $b['created_at'], (string) $a['created_at']));
    $instant = $H !== [] ? stkInstantInventaire((string) $H[0]['created_at'], $inv) : null;
    $base = ['ok' => true, 'shop' => $shop, 'calculeLe' => substr($maintenant, 0, 16), 'jusque' => $jusque, 'jusqueDit' => stkJour($jusque),
        'commandesLues' => $commandes !== null, 'magasin' => tfaAvecMagasin()];
    $age = $instant !== null ? (int) floor((strtotime($auj) - strtotime(substr($instant['at'], 0, 10))) / 86400) : null;
    if ($instant === null || $age > STK_INV_VIEUX) {
        $C = stkCalcul(['stock' => [], 'depuis' => $maintenant, 'commandes' => $commandes ?? []], $maintenant, $jusque);
        return $base + ['calcule' => false, 'inventaire' => $instant !== null ? ['le' => substr($instant['at'], 0, 16), 'jours' => $age] : null,
            'motif' => $P['h'] === null ? 'TF Buddy ne rend pas les inventaires du magasin : sans la date du dernier comptage, pas de stock théorique.'
                : ($instant === null ? 'Aucun inventaire n’a encore été fait : le stock théorique part d’un comptage.'
                    : 'Le dernier inventaire a ' . $age . ' jours : trop ancien pour un stock théorique, un nouveau comptage le remet d’aplomb.'),
            'lignes' => [], 'compte' => $C['compte'], 'aReceptionner' => $C['aReceptionner'], 'aVenir' => $C['aVenir'], 'notes' => []];
    }
    // Les ventes depuis le jour de l'inventaire, aujourd'hui compris ; puis les mêmes jours passés, pour la prévision.
    $cout = 0; $ventes = []; $histo = []; $noms = []; $manquants = []; $caJ = [];
    $lire = static function (string $j) use ($shop, &$cout, &$noms, &$caJ): ?array {
        $p = function_exists('svProduitsJour') ? svProduitsJour($shop, $j, $cout, STK_TICKETS) : null;
        if ($p === null) { return null; }
        $caJ[$j] = stkCaJour($p);
        [$q, $n] = stkPlier($p);
        $noms += $n;
        return $q;
    };
    $dA = substr($instant['at'], 0, 10);
    for ($j = $dA; $j <= $auj; $j = date('Y-m-d', strtotime($j . ' +1 day'))) {
        $q = $lire($j);
        if ($q === null) { $manquants[] = $j; continue; }
        $ventes[$j] = $q;
        if ($j < $auj) { $histo[$j] = array_map('array_sum', $q); }
    }
    // Avec un budget : la prévision va au moins jusqu'à dimanche, pour dire ce que la semaine ferait d'habitude.
    $sem = is_array($opts['budget']['semaineJourParJour'] ?? null) ? $opts['budget']['semaineJourParJour'] : null;
    $dim = date('Y-m-d', strtotime($auj . ' +' . (7 - (int) date('N', strtotime($auj))) . ' days'));
    $finRef = $sem !== null ? max($jusque, $dim) : $jusque;
    $aLire = [];
    for ($j = $auj; $j <= $finRef; $j = date('Y-m-d', strtotime($j . ' +1 day'))) {
        for ($k = 1, $pris = 0; $k <= 12 && $pris < STK_SEMAINES; $k++) {
            $ref = date('Y-m-d', strtotime($j . ' -' . (7 * $k) . ' days'));
            if ($ref >= $auj) { continue; }
            $pris++;
            $aLire[$ref] = true;
        }
    }
    foreach (array_keys($aLire) as $ref) {
        if (isset($histo[$ref])) { continue; }
        $q = $lire($ref);
        if ($q !== null) { $histo[$ref] = array_map('array_sum', $q); }
    }
    // L'objectif de la semaine : un coefficient sur la prévision, d'aujourd'hui à dimanche (au-delà : l'habitude).
    $objectif = null; $facteurs = [];
    if ($sem !== null) {
        foreach ($sem as $d) { $j = (string) ($d['date'] ?? ''); if (achDate($j) !== null && $j < $auj && !isset($caJ[$j])) { $lire($j); } }
        $caH = [];
        foreach ($caJ as $j => $v) { if ($j < $auj) { $caH[$j] = [0 => $v]; } }       // le chiffre d'un jour, lu comme un « produit » par stkPrevision
        $joursSem = [];
        for ($j = $auj; $j <= $dim; $j = date('Y-m-d', strtotime($j . ' +1 day'))) { $joursSem[] = $j; }
        $prevu = [];
        foreach (stkPrevision($caH, $joursSem, $auj) as $j => $x) { $prevu[$j] = (float) ($x['pieces'][0] ?? 0.0); }
        $caAuj = is_numeric($opts['budget']['caJourJusquIci'] ?? null) ? (float) $opts['budget']['caJourJusquIci'] : null;
        $objectif = stkObjectifSemaine($sem, $caAuj, $caJ, $prevu, $auj);
        if ($objectif !== null) { foreach ($joursSem as $j) { if ($j <= $jusque) { $facteurs[$j] = $objectif['facteur']; } } $objectif['jusque'] = $dim; }
    }
    // Les produits jetés depuis l'inventaire (déclarés le soir : le jour du comptage compte s'il a été fait avant 17 h).
    $jetes = []; $pertesLues = true;
    $de = $instant['at'] < $dA . ' 17:00:00' ? $dA : date('Y-m-d', strtotime($dA . ' +1 day'));
    if ($de <= $auj) {
        [$w] = achLire('/shops/' . $shop . '/products/waste?' . http_build_query(['from' => $de, 'date_from' => $de, 'to' => $auj, 'date_to' => $auj]), 25);
        $pertesLues = $w !== null;
        $lst = is_array($w) && is_array($w['products'] ?? null) ? $w['products'] : [];
        if ($lst === [] && is_array($w)) { foreach ((array) ($w['grouped_products'] ?? []) as $g) { foreach ((array) ($g['products'] ?? []) as $x) { $lst[] = $x; } } }
        foreach ($lst as $x) {
            $pid = (int) ($x['id_product'] ?? $x['product_id'] ?? 0); $q = (float) ($x['waste_qty'] ?? 0);
            if ($pid > 0 && $q > 0) { $jetes[$pid] = ($jetes[$pid] ?? 0.0) + $q; $noms[$pid] ??= trim((string) ($x['product_name'] ?? $x['name'] ?? '')); }
        }
    }
    // Les recettes des produits vendus, jetés ou prévus ; les plus vendus d'abord.
    $ridDe = [];
    foreach (achListe($P['p']) as $p) {
        $pid = (int) ($p['id'] ?? $p['id_product'] ?? 0);
        if ($pid > 0) { $ridDe[$pid] = (int) ($p['id_recipe'] ?? 0); $n = trim((string) ($p['base_name'] ?? $p['name'] ?? '')); if ($n !== '') { $noms[$pid] = $n; } }
    }
    $poids = [];
    foreach ($ventes as $prods) { foreach ($prods as $pid => $hs) { $poids[$pid] = ($poids[$pid] ?? 0.0) + array_sum($hs); } }
    foreach ($histo as $prods) { foreach ($prods as $pid => $q) { $poids[$pid] = ($poids[$pid] ?? 0.0) + $q; } }
    foreach ($jetes as $pid => $q) { $poids[$pid] = ($poids[$pid] ?? 0.0) + $q; }
    arsort($poids);
    [$recettes, $nManque] = stkRecettes($shop, $ridDe, array_keys($poids));
    $C = stkCalcul(['stock' => $inv, 'depuis' => $instant['at'], 'ventes' => $ventes, 'jetes' => $jetes, 'histo' => $histo, 'recettes' => $recettes, 'noms' => $noms,
        'commandes' => $commandes ?? [], 'facteurs' => $facteurs], $maintenant, $jusque);
    $notes = [];
    if ($manquants !== []) { $notes[] = 'Les tickets de ' . count($manquants) . ' jour(s) ne sont pas encore lus (' . implode(', ', array_map('stkJour', $manquants)) . ') : leurs ventes manquent au calcul, le stock théorique est donc trop haut. Relire dans une minute.'; }
    if ($nManque > 0) { $notes[] = $nManque . ' recette(s) pas encore lue(s) dans TF Buddy : leurs produits ne sont pas décomptés. Relire dans une minute.'; }
    if ($P['p'] === null) { $notes[] = 'TF Buddy ne rend pas les produits du magasin : aucune recette n’a pu être reliée aux ventes.'; }
    if (!$pertesLues) { $notes[] = 'Les produits jetés n’ont pas pu être lus : ils ne sont pas décomptés.'; }
    if ($commandes === null) { $notes[] = 'Les commandes en cours n’ont pas pu être lues : ni arrivage ni commande à réceptionner ne sont comptés.'; }
    if ($C['joursSansPrevision'] !== []) { $notes[] = 'Pas de ventes passées lues pour prévoir ' . implode(', ', array_map('stkJour', $C['joursSansPrevision'])) . '.'; }
    return $base + ['calcule' => true, 'complet' => $manquants === [] && $nManque === 0 && $P['p'] !== null,
        'inventaire' => ['le' => substr($instant['at'], 0, 16), 'jours' => $age, 'heureLue' => $instant['source'] === 'stock' ? 'dans le stock' : 'sur l’inventaire'],
        'notes' => $notes, 'objectif' => $objectif] + $C;
}

/**
 * Ce que les ventes habituelles consomment en sept jours pleins (de demain à dans sept jours), matière par matière :
 * [matière => ['q' => quantité dans la plus petite unité, 'fam' => famille de l'unité des recettes, null si elles se
 * contredisent]] ; null si aucune vente passée ne se lit. Ne dépend pas de l'inventaire (un appel d'offres dit un volume
 * par semaine, pas un stock).
 */
function stkBesoinSemaine(int $shop, ?string $maintenant = null): ?array
{
    $maintenant ??= (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s');
    $auj = substr($maintenant, 0, 10);
    $jours = []; $refs = [];
    for ($i = 1; $i <= 7; $i++) {
        $j = date('Y-m-d', strtotime($auj . ' +' . $i . ' days'));
        $jours[] = $j;
        for ($k = 1, $pris = 0; $k <= 12 && $pris < STK_SEMAINES; $k++) {
            $ref = date('Y-m-d', strtotime($j . ' -' . (7 * $k) . ' days'));
            if ($ref >= $auj) { continue; }
            $pris++;
            $refs[$ref] = true;
        }
    }
    $cout = 0; $histo = [];
    foreach (array_keys($refs) as $ref) {
        $p = function_exists('svProduitsJour') ? svProduitsJour($shop, $ref, $cout, STK_TICKETS) : null;
        if ($p !== null) { $histo[$ref] = array_map('array_sum', stkPlier($p)[0]); }
    }
    if ($histo === []) { return null; }
    [$P] = achLire('/shops/' . $shop . '/products/available', 25);
    $ridDe = [];
    foreach (achListe($P) as $p) { $pid = (int) ($p['id'] ?? $p['id_product'] ?? 0); if ($pid > 0) { $ridDe[$pid] = (int) ($p['id_recipe'] ?? 0); } }
    $poids = [];
    foreach ($histo as $prods) { foreach ($prods as $pid => $q) { $poids[$pid] = ($poids[$pid] ?? 0.0) + $q; } }
    arsort($poids);
    [$recettes] = stkRecettes($shop, $ridDe, array_keys($poids));
    $out = [];
    foreach (stkPrevision($histo, $jours, $auj) as $x) {
        foreach ($x['pieces'] as $pid => $q) {
            foreach ($recettes[$pid] ?? [] as $mid => $r) {
                $o = $out[$mid] ?? ['q' => 0.0, 'fam' => $r[1]];
                $out[$mid] = ['q' => $o['q'] + $q * (float) $r[0], 'fam' => $o['fam'] === $r[1] ? $o['fam'] : null];
            }
        }
    }
    return $out;
}

/** GET /dashboard/achats/stock-theorique?shop=[&jusque=][&q=] — le stock théorique, ce qui manquera, les commandes à réceptionner. */
function ep_achats_stock_theorique(int $shop, ?string $maintenant = null): array
{
    $maintenant ??= (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s');
    $R = stkLire($shop, stkJusque($_GET['jusque'] ?? '', substr($maintenant, 0, 10)), $maintenant);
    $q = achTxt($_GET['q'] ?? '', 80);
    if ($q !== '' && !empty($R['lignes'])) { $R['lignes'] = stkFiltrer($R['lignes'], $q); $R['recherche'] = $q; }
    return $R;
}

/* ── L'assistant du magasin : l'outil de l'acheteur, et son à-faire ─────────────────────────────────────────────── */

/** L'outil tel que le modèle le voit (amOutils l'ajoute à la fin : l'ordre des outils fait partie du préfixe gardé). */
function stkOutils(): array
{
    return [[
        'name' => 'stock_theorique',
        'description' => 'Le stock théorique des matières du magasin et ce qui manquera : pour chaque matière, le stock que TF Buddy tient (le dernier inventaire plus les livraisons réceptionnées), '
            . 'ce que les ventes et les produits jetés ont consommé depuis l’inventaire (ventes × recette), le stock théorique qui en reste, ce que les ventes prévues consommeront jusqu’à une date '
            . '(la moyenne des quatre derniers mêmes jours), les commandes à venir, et le premier jour où la matière manquera. Rend aussi les commandes fournisseurs arrivées qui ne sont pas encore '
            . 'réceptionnées. À appeler pour « me reste-t-il assez de … jusqu’à jeudi ? », « qu’est-ce que j’ai en stock ? », « qu’est-ce qui va me manquer ? », « dois-je commander ? », '
            . 'ou pour toute question sur le stock, les livraisons et les commandes fournisseurs.',
        'input_schema' => ['type' => 'object', 'properties' => [
            'recherche' => ['type' => 'string', 'description' => 'Un ou deux mots du nom de la matière ou du produit (« baguette », « salade », « beurre »). Absent : les matières qui manqueront d’abord.'],
            'jusque' => ['type' => 'string', 'description' => 'Le dernier jour à couvrir, compris (AAAA-MM-JJ) : d’aujourd’hui à ' . STK_HORIZON . ' jours au plus. Absent : dans trois jours.'],
        ], 'required' => []],
    ], [
        'name' => 'a_commander',
        'description' => 'Les volumes de matières à commander aux fournisseurs pour tenir jusqu’à dimanche en atteignant l’objectif de la semaine : le budget de la semaine, ce qui est déjà fait, '
            . 'ce que les ventes habituelles feraient d’ici dimanche, le coefficient qui en découle, puis, fournisseur par fournisseur, la quantité à commander de chaque matière '
            . '(ventes prévues relevées à l’objectif × recette, moins le stock théorique et ce qui est déjà commandé). À appeler pour « que dois-je commander cette semaine ? », '
            . '« quels volumes pour atteindre mon objectif ? », « prépare ma commande chez … ».',
        'input_schema' => ['type' => 'object', 'properties' => [
            'fournisseur' => ['type' => 'string', 'description' => 'Un mot du nom du fournisseur, pour ne voir que lui. Absent : tous.'],
            'recherche' => ['type' => 'string', 'description' => 'Un mot du nom d’une matière, pour ne voir qu’elle. Absent : toutes celles à commander.'],
            'jusque' => ['type' => 'string', 'description' => 'Le dernier jour à couvrir, compris (AAAA-MM-JJ). Absent : dimanche de cette semaine (le samedi et le dimanche : dimanche suivant).'],
        ], 'required' => []],
    ], [
        'name' => 'ecarts_inventaire',
        'description' => 'Les écarts entre le dernier inventaire et le niveau théorique : entre les deux derniers comptages, ce qui est réellement sorti du stock (compté au premier + livré − compté au second) '
            . 'face à ce que la caisse et la poubelle expliquent (ventes × recette + produits jetés), en euros au prix d’achat, et les matières où l’écart pèse le plus (ce qui manque, ce qui est en trop). '
            . 'À appeler pour « quels sont mes écarts d’inventaire ? », « où est-ce que je perds de la matière ? », « mon inventaire colle-t-il au théorique ? ».',
        'input_schema' => ['type' => 'object', 'properties' => [
            'recherche' => ['type' => 'string', 'description' => 'Un mot du nom d’une matière, pour ne voir qu’elle. Absent : les plus gros écarts.'],
        ], 'required' => []],
    ]];
}

/** Une ligne pour le modèle : les chiffres seuls, avec leur unité, et les jours dits en clair. */
function stkLigneOutil(array $l): array
{
    $o = ['matiere' => $l['nom'], 'unite' => $l['unite'], 'stockTfBuddy' => $l['stock'], 'consommeDepuisInventaire' => round($l['vendu'] + $l['jete'], 2),
        'dontJete' => $l['jete'], 'stockTheorique' => $l['theorique'], 'ventesPrevues' => $l['besoin'], 'resteALaDate' => $l['reste']];
    if ($l['arrivages'] > 0) { $o['commandesAVenir'] = $l['arrivages']; }
    if ($l['aReceptionner'] > 0) { $o['dansUneCommandeAReceptionner'] = $l['aReceptionner']; $o['resteSiElleEstBienArrivee'] = $l['resteSiRecu']; }
    $o['manqueDes'] = $l['rupture'] !== null ? stkJour($l['rupture']) : null;
    $o['etat'] = ['manque' => 'manquera avant la date', 'negatif' => 'stock théorique négatif : une livraison n’est pas réceptionnée ou la matière n’a pas été comptée', 'aVerifier' => 'unité de la recette à vérifier, pas de calcul',
        'nonCompte' => 'aucun stock tenu dans TF Buddy (pas comptée au dernier inventaire, aucune livraison réceptionnée depuis) : pas de stock théorique possible', 'ok' => 'suffit'][$l['etat']];
    if ($l['produits'] !== []) { $o['consommeePar'] = $l['produits']; }
    return $o;
}

/** L'outil `stock_theorique` : ce que le modèle reçoit. */
function stkOutil(int $sid, array $in, ?string $maintenant = null): array
{
    $maintenant ??= (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s');
    $R = stkLire($sid, stkJusque($in['jusque'] ?? '', substr($maintenant, 0, 10)), $maintenant);
    if (empty($R['ok'])) { return ['erreur' => 'TF Buddy ne rend pas le stock du magasin pour le moment.']; }
    $recep = array_map(static fn ($c) => ['fournisseur' => $c['fournisseur'], 'attendue' => $c['attendue'] !== null ? stkJour($c['attendue']) : null, 'joursDeRetard' => $c['retard']], $R['aReceptionner']);
    $out = ['calculeLe' => $R['calculeLe'], 'jusque' => $R['jusqueDit'],
        'commandesAReceptionner' => $recep,
        'rappel' => $recep !== [] ? 'Ces commandes sont attendues et pas réceptionnées dans TF Buddy : tant qu’elles ne le sont pas, leur contenu manque au stock. Dis au franchisé de les réceptionner (Achats › Commandes fournisseurs).' : null];
    if (empty($R['calcule'])) { return $out + ['stockTheorique' => 'pas calculé', 'pourquoi' => $R['motif'], 'inventaire' => $R['inventaire']]; }
    $q = achTxt($in['recherche'] ?? '', 80);
    // Sans mot : ce qui manquera ou pose question ; les matières sans stock tenu sont comptées, les plus demandées nommées.
    $L = $q !== '' ? stkFiltrer($R['lignes'], $q) : array_values(array_filter($R['lignes'], static fn ($l) => !in_array($l['etat'], ['ok', 'nonCompte'], true)));
    $sansStock = array_values(array_filter($R['lignes'], static fn ($l) => $l['etat'] === 'nonCompte'));
    $out += ['dernierInventaire' => stkJour(substr($R['inventaire']['le'], 0, 10)) . ' à ' . substr($R['inventaire']['le'], 11, 5) . ' (il y a ' . $R['inventaire']['jours'] . ' jour' . ($R['inventaire']['jours'] > 1 ? 's' : '') . ')',
        'matieresSuivies' => $R['compte']['tout'] - $R['compte']['nonCompte'], 'quiManqueront' => $R['compte']['manque'], 'stocksNegatifs' => $R['compte']['negatif'],
        'lignes' => array_map('stkLigneOutil', array_slice($L, 0, STK_OUTIL_LIGNES)), 'autresLignes' => max(0, count($L) - STK_OUTIL_LIGNES)];
    if ($q !== '' && $L === []) { $out['recherche'] = 'aucune matière tenue en stock ne porte « ' . $q . ' », ni aucun produit qui en consomme'; }
    if ($sansStock !== []) {
        $out['matieresSansStockTenu'] = ['nombre' => count($sansStock), 'lesPlusDemandees' => array_column(array_slice($sansStock, 0, 5), 'nom'),
            'aDire' => 'TF Buddy ne tient aucun stock de ces matières alors que la caisse en consomme : elles n’ont pas été comptées au dernier inventaire et aucune livraison n’a été réceptionnée depuis. Les compter au prochain inventaire et réceptionner leurs livraisons.'];
    }
    if ($R['notes'] !== []) { $out['limites'] = $R['notes']; }
    if ($R['nSansRecette'] > 0) { $out['produitsVendusSansRecette'] = array_column(array_slice($R['sansRecette'], 0, 5), 'nom'); }
    $out['methode'] = 'Stock théorique = stock de TF Buddy − ventes depuis l’inventaire × recette − produits jetés × recette. Reste = théorique + commandes à venir − ventes prévues. C’est une estimation : seul un inventaire dit le stock réel.';
    return $out;
}

/**
 * L'à-faire de l'acheteur, par une règle, sans modèle : les commandes arrivées à réceptionner. Une lecture courte ;
 * TF Buddy muet : rien n'est proposé. → [] ou [{faire, raison, vue, bouton}].
 */
function stkAFaire(int $shop, ?string $maintenant = null): array
{
    // Chargé sans les comptes de TF Buddy (un banc, un test de l'assistant seul) : rien à lire, rien à proposer.
    if (!function_exists('pclTf') && !function_exists('tfbmAppel')) { return []; }
    try {
        $maintenant ??= (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s');
        [$lues] = achLire('/shops/' . $shop . '/orders?status=NEW,IN_TRANSIT', 6);
        $c = stkCommandes($shop, false, $lues);
        if ($c === null) { return []; }
        $R = stkCalcul(['stock' => [], 'depuis' => $maintenant, 'commandes' => $c], $maintenant, substr($maintenant, 0, 10));
        [$faire, $raison] = stkReceptionTexte($R['aReceptionner']);
        return $faire === '' ? [] : [['faire' => $faire, 'raison' => $raison, 'vue' => 'cmdfour:cours', 'bouton' => 'Réceptionner les commandes']];
    } catch (Throwable $e) {
        error_log('stock théorique, à-faire : ' . $e->getMessage());
        return [];
    }
}

/** Les outils du stock : ce que le modèle reçoit ; null pour un autre outil. */
function stkOutilDe(string $nom, array $in, int $sid): ?array
{
    return match ($nom) {
        'stock_theorique' => stkOutil($sid, $in),
        'a_commander' => stkOutilCommander($sid, $in),
        'ecarts_inventaire' => stkOutilEcarts($sid, $in),
        default => null,
    };
}

/**
 * L'outil `a_commander` : les volumes à commander pour tenir jusqu'à dimanche à l'objectif de la semaine, par fournisseur.
 * `$budget` : la doublure du budget (false : amBudget) ; `$liens` : [matière => {nom du fournisseur}] (false : TF Buddy).
 */
function stkOutilCommander(int $sid, array $in, ?string $maintenant = null, mixed $budget = false, mixed $liens = false): array
{
    $maintenant ??= (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s');
    $auj = substr($maintenant, 0, 10);
    $n = (int) date('N', strtotime($auj));
    $dim = date('Y-m-d', strtotime($auj . ' +' . (7 - $n) . ' days'));
    $jusque = achDate(is_scalar($in['jusque'] ?? null) ? (string) $in['jusque'] : '') !== null ? stkJusque($in['jusque'], $auj) : ($n >= 6 ? date('Y-m-d', strtotime($dim . ' +7 days')) : $dim);
    if ($budget === false) {
        try { $budget = function_exists('amBudget') ? amBudget($sid, null) : null; } catch (Throwable $e) { $budget = null; }
    }
    $lu = is_array($budget) && !isset($budget['etat']) && is_array($budget['semaineJourParJour'] ?? null);
    $R = stkLire($sid, $jusque, $maintenant, $lu ? ['budget' => $budget] : []);
    if (empty($R['ok'])) { return ['erreur' => 'TF Buddy ne rend pas le stock du magasin pour le moment.']; }
    $euros = static fn (float $v) => (int) round($v);
    $o = $R['objectif'] ?? null;
    $out = ['calculeLe' => $R['calculeLe'], 'jusque' => $R['jusqueDit']];
    if ($o === null) {
        $out['objectifDeLaSemaine'] = 'pas lu (' . (is_array($budget) && isset($budget['etat']) ? (string) $budget['etat'] : 'aucun budget pour cette semaine') . ') : les volumes sont ceux des ventes habituelles';
    } else {
        $plus = $o['brut'] !== null ? (int) round(($o['brut'] - 1) * 100) : null;
        $out['objectifDeLaSemaine'] = ['objectif' => $euros($o['objectif']), 'dejaFait' => $euros($o['fait']), 'resteAFaire' => $euros(max(0.0, $o['objectif'] - $o['fait'])),
            'ceQueLesVentesHabituellesFeraientDIciDimanche' => $euros($o['prevu']), 'coefficientApplique' => $o['facteur'],
            'aDire' => $o['brut'] === null ? 'Pas de ventes passées lues pour comparer : les volumes sont ceux des ventes habituelles.'
                : ($o['brut'] <= 1 ? 'Les ventes habituelles suffisent à atteindre l’objectif : les volumes sont ceux de l’habitude (on ne commande pas moins que l’habitude).'
                    : ($o['plafonne'] ? 'L’objectif demande ' . $plus . ' % de ventes en plus que l’habitude d’ici dimanche : c’est beaucoup, les volumes sont relevés de ' . (int) round((STK_OBJECTIF_MAX - 1) * 100) . ' % au plus. Dis-le.'
                        : 'Pour atteindre l’objectif il faut vendre ' . $plus . ' % de plus que l’habitude d’ici dimanche : les volumes sont relevés d’autant.'))];
        if ($jusque > $o['jusque']) { $out['objectifDeLaSemaine']['auDela'] = 'Après dimanche, les volumes sont ceux des ventes habituelles : le budget de la semaine suivante n’est pas lu ici.'; }
    }
    $recep = array_map(static fn ($c) => trim($c['fournisseur'] . ', attendue ' . ($c['attendue'] !== null ? stkJour($c['attendue']) : '')), $R['aReceptionner']);
    if ($recep !== []) { $out['commandesAReceptionnerDAbord'] = $recep; $out['rappel'] = 'Ces commandes sont arrivées et pas réceptionnées dans TF Buddy : leur contenu est compté comme livré ici. Les réceptionner avant de commander (écran cmdfour).'; }
    if (empty($R['calcule'])) { return $out + ['volumes' => 'pas calculés', 'pourquoi' => $R['motif']]; }
    if ($liens === false) {
        try { [, $liens] = achFournisseursEtMatieres($sid); } catch (Throwable $e) { $liens = []; }
    }
    $L = array_values(array_filter($R['lignes'], static fn ($l) => (float) ($l['aCommander'] ?? 0) > 0));
    $q = achTxt($in['recherche'] ?? '', 80);
    if ($q !== '') { $L = stkFiltrer($L, $q); }
    $f = stkMots(achTxt($in['fournisseur'] ?? '', 80));
    $par = []; $n = 0; $autres = 0; $inconnus = 0;
    foreach ($L as $l) {
        $nom = trim((string) (is_array($liens) ? ($liens[$l['id']]['nom'] ?? '') : ''));
        if ($f !== [] && !stkTrouve($f, $nom)) { continue; }
        if ($n >= 40) { $autres++; continue; }
        $n++;
        [$fam, $k] = stkUnite($l['unite']);
        $x = ['matiere' => $l['nom'], 'aCommander' => stkDit($l['aCommander'] * $k, $fam), 'besoinDeLaPeriode' => stkDit($l['besoin'] * $k, $fam)];
        if ($l['etat'] === 'nonCompte') { $x['stock'] = 'inconnu (aucun stock tenu dans TF Buddy) : retirer ce qui est en réserve'; $inconnus++; }
        else { $x['stockTheorique'] = stkDit((float) $l['theorique'] * $k, $fam); }
        if ($l['arrivages'] + $l['aReceptionner'] > 0) { $x['dejaCommande'] = stkDit(($l['arrivages'] + $l['aReceptionner']) * $k, $fam); }
        if ($l['rupture'] !== null) { $x['manqueDes'] = stkJour($l['rupture']); }
        $par[$nom !== '' ? $nom : 'fournisseur non relié dans TF Buddy'][] = $x;
    }
    $out['aCommanderParFournisseur'] = $par;
    if ($par === []) { $out['aDire'] = $q !== '' || $f !== [] ? 'Rien à commander pour cette recherche d’ici la date.' : 'Rien à commander d’ici la date : le stock théorique et les commandes en cours couvrent les ventes prévues.'; }
    else {
        $out['autresMatieres'] = $autres;
        $out['aDire'] = 'Quantités dans l’unité du stock, avant l’arrondi au colis : le colis, le minimum et le jour de livraison de chaque fournisseur se règlent dans Achats › Commandes fournisseurs › Nouvelle commande (écran cmdfour), où la commande se passe. '
            . ($inconnus > 0 ? 'Pour ' . $inconnus . ' matière(s) TF Buddy ne tient aucun stock : la quantité est tout le besoin de la période, à diminuer de ce qui est en réserve. ' : '')
            . 'C’est une estimation tirée du stock théorique : la vérifier d’un coup d’œil en réserve.';
    }
    if ($R['notes'] !== []) { $out['limites'] = $R['notes']; }
    return $out;
}

/**
 * L'outil `ecarts_inventaire` : l'écart entre les deux derniers inventaires complets d'une même source, lu par le calcul
 * du cockpit (consultant/src/inventaires.php : invEcart). `$liste`, `$ecart` : les doublures de la liste et du calcul.
 */
function stkOutilEcarts(int $sid, array $in, ?array $liste = null, ?callable $ecart = null): array
{
    if ($liste === null) {
        try { $liste = function_exists('invListe') ? invListe($sid) : []; } catch (Throwable $e) { $liste = []; }
    }
    if ($ecart === null && !function_exists('invEcart')) { return ['erreur' => 'Les inventaires ne se lisent pas ici pour le moment.']; }
    // Les comptages partiels (moins de la moitié d'un comptage habituel) ne bornent pas une période.
    $ns = array_map(static fn ($x) => (int) ($x['n'] ?? 0), $liste);
    sort($ns);
    $med = $ns === [] ? 0 : $ns[intdiv(count($ns), 2)];
    $pleins = array_values(array_filter($liste, static fn ($x) => (int) ($x['n'] ?? 0) >= 0.5 * $med));
    $B = $pleins[0] ?? null; $A = null;
    foreach (array_slice($pleins, 1) as $x) { if ($x['source'] === $B['source']) { $A = $x; break; } }
    if ($B === null || $A === null) {
        return ['ecarts' => 'pas calculés', 'pourquoi' => $B === null ? 'Aucun inventaire complet n’est connu pour ce magasin.' : 'Un seul inventaire complet est connu (' . stkJour(substr((string) $B['at'], 0, 10)) . ') : l’écart se mesure entre deux comptages. Il sera lisible après le prochain inventaire.',
            'aDire' => 'En attendant, l’outil stock_theorique dit ce que les ventes ont consommé depuis le dernier comptage.'];
    }
    @set_time_limit(120);
    try { $r = ($ecart ?? 'invEcart')($sid, (string) $A['id'], (string) $B['id']); }
    catch (Throwable $e) { error_log('écarts d’inventaire : ' . $e->getMessage()); $r = null; }
    if (!is_array($r)) { return ['ecarts' => 'pas calculés', 'pourquoi' => 'L’écart entre les deux derniers inventaires ne se calcule pas pour le moment.']; }
    $t = $r['totaux'];
    $lecture = ['fiable' => 'écart mesuré', 'aVerifier' => 'ordre de grandeur d’écart : l’unité ou la recette est à vérifier, pas une perte certaine', 'sansRecette' => 'sortie du stock sans qu’aucune vente ne la consomme : recette manquante, ou usage hors caisse',
        'surplus' => 'vendue sans être sortie du stock : une livraison n’a pas été enregistrée', 'calme' => 'rien ne bouge'];
    $M = array_values(array_filter($r['matieres'], static fn ($l) => $l['statut'] !== 'calme' && abs((float) $l['ecart']) > 1e-6));
    $q = achTxt($in['recherche'] ?? '', 80);
    if ($q !== '') { $c = stkMots($q); $M = array_values(array_filter($M, static fn ($l) => stkTrouve($c, (string) $l['nom']))); }
    $ligne = static function (array $l) use ($lecture): array {
        [$fam] = stkUnite((string) $l['unite']);
        $e = (float) $l['ecart'];
        return ['matiere' => $l['nom'], 'theoriqueAuComptage' => stkDit((float) $l['attendu'] - (float) $l['explique'], $fam), 'compte' => stkDit((float) $l['fin'], $fam),
            $e > 0 ? 'manque' : 'enTrop' => stkDit(abs($e), $fam), 'valeurEuros' => isset($l['valeur']['ecart']) ? round(abs((float) $l['valeur']['ecart']), 2) : null,
            'lecture' => $lecture[$l['statut']] ?? (string) $l['statut']];
    };
    $out = ['periode' => ['du' => stkJour(substr((string) $r['de']['at'], 0, 10)), 'au' => stkJour(substr((string) $r['a']['at'], 0, 10)), 'jours' => $r['jours']],
        'enEurosAuPrixDAchat' => ['sortiDuStock' => $t['sorties'], 'expliqueParLaCaisseEtLaPoubelle' => $t['explique'], 'ecart' => $t['ecart'], 'dontManquantSurLesMatieresFiables' => $t['manquant'], 'dontExcedent' => $t['excedent']],
        'matiereExpliqueePct' => $t['justesse'],
        'matieres' => array_map($ligne, array_slice($M, 0, 10)), 'autresMatieres' => max(0, count($M) - 10)];
    if ($q !== '' && $M === []) { $out['recherche'] = 'aucun écart sur une matière qui porte « ' . $q . ' »'; }
    $limites = array_values(array_filter(array_map(static fn ($n) => is_string($n) ? $n : (is_array($n) ? (string) ($n['texte'] ?? $n['message'] ?? '') : ''), (array) ($r['notes'] ?? []))));
    if (empty($r['ventesCompletes'])) { $limites[] = 'Tous les tickets de la période n’ont pas pu être lus : l’écart est provisoire.'; }
    if ($limites !== []) { $out['limites'] = array_slice($limites, 0, 4); }
    $out['methode'] = 'Théorique au comptage = compté au premier inventaire + livré − pertes déclarées − ventes × recette − produits jetés × recette. Écart = théorique − compté : ce qui manque est sorti sans être vendu ni jeté (perte, portion trop généreuse, vol, livraison mal réceptionnée). Valeurs au prix d’achat hors TVA.';
    return $out;
}
