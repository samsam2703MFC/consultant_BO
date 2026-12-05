<?php
declare(strict_types=1);

/**
 * Clients pro (B2B) — la part professionnelle des ventes, lue dans les tickets
 * du panel : chaque ticket porte `is_client_b2b`, s'il sera facturé
 * (`will_be_invoiced`) et s'il est en paiement différé (`deferral_payment`).
 * Rien d'autre que l'API du panel : ni la table client, ni le webshop. Un
 * ticket sans client pro est une vente comptoir.
 *
 * Pas de nom de client : le panel range sous « société » des noms de
 * personnes. Le relevé ne garde qu'une clé de compte (l'identifiant du
 * client s'il est là, sinon une empreinte du nom) pour compter les sociétés
 * servies, et l'écran ne montre que l'heure et le montant (demande du
 * 03/10/2026). Depuis le 06/11/2026, la feuille « Ventes B2B » montre le nom
 * des sociétés (pro = TVA valide) : lu au panel à l'ouverture, jamais gravé
 * dans le relevé (ep_exploitation_pro_detail).
 *
 * La lecture s'accroche à la moisson des tickets : la LISTE des tickets d'un
 * jour (`/shops/{id}/transactions?date=`) suffit — un appel par jour et par
 * magasin, sans relire chaque ticket — et se grave sous `b` dans le relevé du
 * jour (`svP…`), à côté des produits. Les jours gravés avant cette lecture se
 * complètent au cron, par lots ; le dashboard en relit quelques-uns à la
 * demande. Un jour en cours se relit toutes les dix minutes.
 */

const VP_JOURS = 30;        // la fenêtre des comptes : 30 jours glissants
const VP_BUDGET_CRON = 40;  // listes relues par battement du cron pour compléter les jours d'avant
const VP_TTL = 600;         // un jour en cours : dix minutes, comme le reste du dashboard
const VP_TTL_TVA_OK = 21600; // une fiche pro avec TVA valide : relue toutes les six heures
const VP_TAUX_TVA = [6.0, 12.0, 21.0];   // les taux belges d'un ticket (05/12/2026, audit complet, part 3, B2)
const VP_TVA_V = 2;          // la règle de la TVA du relevé (`tv`) : 2 = la TVA refaite ticket par ticket (vpTvaTicket)
const VP_TTL_TVA_KO = 3600;  // une fiche sans TVA valide : relue toutes les heures (une fiche complétée au panel compte dans l'heure)

/** La clé de compte d'un ticket pro, jamais le nom : l'identifiant du client, sinon une empreinte du nom ; '' sans l'un ni l'autre. */
function vpCleCompte(array $x): string
{
    foreach (['id_client', 'client_id', 'id_customer', 'customer_id', 'id_company', 'company_id'] as $k) {
        if (isset($x[$k]) && is_scalar($x[$k]) && (string) $x[$k] !== '' && (string) $x[$k] !== '0') { return 'c' . $x[$k]; }
    }
    $nom = trim((string) ($x['client_name'] ?? $x['company_name'] ?? ''));
    return $nom === '' ? '' : 'h' . hash('crc32b', mb_strtolower($nom));
}

/**
 * Pro = TVA valide (11/10/2026, demande de Sam) : un ticket ne compte pro que si le panel le marque client pro
 * (`is_client_b2b`) ET que la fiche du client porte un numéro de TVA valide. Mesuré à Halle le 11/10 : 6 tickets
 * marqués pro pour 469,20 €, une seule fiche avec une TVA (114,50 €) ; les cinq autres, sans TVA ni nom de société.
 *
 * vpTvaValides : [clé de compte => true | false | null] pour les clés « c{id_client} » d'un magasin. La fiche se lit au
 * panel (`/shops/{id}/clients/{id}`, vtFicheClient), le verdict se garde dans `vpTva:{shop}` (six heures s'il est bon,
 * une heure sinon). Une clé sans identifiant de client (empreinte du nom, ou vide) : false, pas de fiche, pas de TVA.
 * Une fiche illisible : null, le ticket garde l'avis du panel (un trou de l'API ne bascule pas le pro au comptoir).
 * Une TVA d'un autre pays de l'UE dont la forme est bonne compte pour valide.
 */
function vpTvaValides(int $sid, array $cles): array
{
    return array_map(static fn (array $x) => $x['tva'], vpFichesPro($sid, $cles));
}

/**
 * La remise personnelle des clients pro d'un magasin (09/11/2026) : [clé de compte => pourcentage | null], lue sur la
 * même fiche et gardée dans le même `vpTva:{shop}` que la TVA (vpFichesPro). Null : pas de fiche, fiche illisible, ou
 * fiche sans `personal_discount_percent`.
 */
function vpRemisesPerso(int $sid, array $cles): array
{
    return array_map(static fn (array $x) => $x['remise'], vpFichesPro($sid, $cles, true));
}

/**
 * Ce que la fiche d'un client pro dit au cockpit : [clé => ['tva' => true | false | null, 'remise' => float | null]].
 * Le verdict se garde dans `vpTva:{shop}` sous [tva 0|1, lu le, remise] ; un verdict gardé avant le 09/11/2026 n'a pas
 * de remise : `$remise` demandée, sa fiche se relit une fois (un appel par client, en parallèle).
 */
function vpFichesPro(int $sid, array $cles, bool $remise = false): array
{
    static $memo = [], $lu = [];
    $out = []; $manque = [];
    // Le verdict gardé, lu une fois par magasin et par requête (le Résultat le demande jour par jour).
    if (!array_key_exists($sid, $lu)) {
        $c = function_exists('setting') ? setting('vpTva:' . $sid) : null;
        if (is_string($c)) { $c = json_decode($c, true); }
        $lu[$sid] = is_array($c) ? $c : [];
    }
    $c = $lu[$sid];
    foreach (array_unique(array_map('strval', $cles)) as $k) {
        if (!preg_match('/^c(\d+)$/', $k, $m)) { $out[$k] = ['tva' => false, 'remise' => null]; continue; }
        $y = $memo[$sid . $k] ?? null;
        if ($y !== null && (!$remise || $y['rl'])) { $out[$k] = ['tva' => $y['tva'], 'remise' => $y['remise']]; continue; }
        $x = $c[$k] ?? null;
        if (is_array($x) && (int) ($x[1] ?? 0) > time() - ((int) $x[0] === 1 ? VP_TTL_TVA_OK : VP_TTL_TVA_KO) && (!$remise || array_key_exists(2, $x))) {
            $r = array_key_exists(2, $x) && is_numeric($x[2]) ? (float) $x[2] : null;
            $memo[$sid . $k] = ['tva' => (int) $x[0] === 1, 'remise' => $r, 'rl' => array_key_exists(2, $x)];
            $out[$k] = ['tva' => (int) $x[0] === 1, 'remise' => $r];
            continue;
        }
        $manque[$k] = $m[1];
    }
    if ($manque === []) { return $out; }
    if (!function_exists('vtFicheClient') || !class_exists('PanelApi') || !PanelApi::configured()) { foreach ($manque as $k => $id) { $out[$k] = ['tva' => null, 'remise' => null]; } return $out; }
    $chemins = [];
    foreach ($manque as $k => $id) { $chemins[$k] = '/shops/' . $sid . '/clients/' . rawurlencode((string) $id); }
    $res = PanelApi::getParallele($chemins, 6);
    $neuf = false;
    foreach ($manque as $k => $id) {
        $f = vtFicheClient($res[$k] ?? null);
        if (empty($f['lue'])) { $out[$k] = ['tva' => null, 'remise' => null]; continue; }
        $ok = !empty($f['tva']) && ($f['valide'] ?? null) !== false;
        $r = isset($f['remise']) && is_numeric($f['remise']) ? (float) $f['remise'] : null;
        $memo[$sid . $k] = ['tva' => $ok, 'remise' => $r, 'rl' => true];
        $out[$k] = ['tva' => $ok, 'remise' => $r];
        $c[$k] = [$ok ? 1 : 0, time(), $r]; $neuf = true;
    }
    if ($neuf && function_exists('svGrave')) { $lu[$sid] = $c; svGrave('vpTva:' . $sid, $c); }
    return $out;
}

/**
 * Le pro d'un jour gravé (`b`), réduit aux tickets dont le client a une TVA valide : `t` et `h` recomptés, `sansTva`
 * dit ce qui est parti au comptoir (tickets, CA). Le gravé garde l'avis brut du panel : une fiche complétée plus tard
 * fait revenir ses tickets au pro, jours passés compris.
 *
 * La remise personnelle d'un client pro (09/11/2026, Natan à Halle : « elle s'affiche dans b2b avec le montant hors
 * réduction ») : un ticket en paiement différé est gravé en caisse sans elle — le panel la déduit à la facture
 * (`generate-deferral`, `include_personal_discount`, `personal_discount_value` par ligne). Le ticket garde son montant
 * de caisse en [2], tout ce qui retranche le pro de la caisse (comptoir, paniers, canaux) le lit ; son montant remise
 * déduite (ce que le client paiera) s'ajoute en [5], le B2B le montre (vpNet). `remise` : combien de tickets, combien.
 */
function vpFiltreTva(int $sid, ?array $b): ?array
{
    $sansRemise = ['tickets' => 0, 'ca' => 0.0];
    if ($b === null || empty($b['t']) || !is_array($b['t'])) { return $b === null ? null : $b + ['sansTva' => ['tickets' => 0, 'ca' => 0.0], 'remise' => $sansRemise]; }
    $ok = vpTvaValides($sid, array_map(static fn ($t) => (string) ($t[1] ?? ''), $b['t']));
    $t2 = []; $h = []; $nEx = 0; $caEx = 0.0;
    foreach ($b['t'] as $t) {
        if (($ok[(string) ($t[1] ?? '')] ?? null) === false) { $nEx++; $caEx += (float) $t[2]; continue; }
        $t2[] = $t;
        $hh = (string) (int) substr((string) $t[0], 0, 2);
        $h[$hh] = $h[$hh] ?? [0.0, 0];
        $h[$hh][0] += (float) $t[2]; $h[$hh][1]++;
    }
    foreach ($h as $k => $v) { $h[$k] = [round($v[0], 2), $v[1]]; }
    // Les tickets différés : la remise personnelle de leur client, lue sur sa fiche (une fois, gardée avec la TVA).
    $dif = [];
    foreach ($t2 as $t) { if ((int) ($t[4] ?? 0) === 1 && (string) ($t[1] ?? '') !== '') { $dif[] = (string) $t[1]; } }
    $rem = $dif !== [] && function_exists('vpRemisesPerso') ? vpRemisesPerso($sid, $dif) : [];
    $R = $sansRemise;
    foreach ($t2 as $i => $t) {
        $p = (int) ($t[4] ?? 0) === 1 ? ($rem[(string) ($t[1] ?? '')] ?? null) : null;
        if ($p === null || $p <= 0) { continue; }
        $net = round((float) $t[2] * (1 - $p / 100), 2);
        $t2[$i][5] = $net;
        $R['tickets']++; $R['ca'] += (float) $t[2] - $net;
    }
    $R['ca'] = round($R['ca'], 2);
    return ['t' => $t2, 'h' => $h, 'sansTva' => ['tickets' => $nEx, 'ca' => round($caEx, 2)], 'remise' => $R] + $b;
}

/**
 * Le montant B2B d'un ticket pro du relevé (vpFiltreTva) : remise personnelle déduite s'il est en paiement différé
 * ([5]), sinon son montant de caisse ([2]). Le comptoir, lui, se calcule toujours avec le montant de caisse.
 */
function vpNet(array $t): float
{
    return (float) ($t[5] ?? $t[2]);
}

/**
 * La TVA juste d'un ticket (05/12/2026, audit complet, part 3, B2) : TF Buddy écrit le plus souvent dans
 * `tax_amount_after_discount` TTC × taux (6,00 € pour 100 € à 6 %) au lieu de TTC × taux ÷ (100 + taux) (5,66 €) : le P&L
 * retirait une TVA trop haute (5,78 % du TTC au Z le 03/12, 6,07 % au P&L). Le ticket se compare aux six lectures
 * possibles, juste ou « TTC × taux » pour 6, 12 et 21 % (au centime près, plus 0,1 % du TTC pour les arrondis ligne à
 * ligne) : juste, il reste ; « TTC × taux », il est refait au taux trouvé. Un ticket à plusieurs taux (aucune lecture ne
 * tombe) est refait sur sa somme, TVA × TTC ÷ (TTC + TVA), comme TF Buddy le fait ligne à ligne.
 */
function vpTvaTicket(float $g, float $x): float
{
    if ($g <= 0 || $x <= 0) { return $x; }
    $tol = 0.006 + 0.001 * $g;
    $mieux = null; $ecart = INF;
    foreach (VP_TAUX_TVA as $t) {
        foreach ([[$g * $t / (100 + $t), $x], [$g * $t / 100, round($g * $t / (100 + $t), 2)]] as [$lu, $juste]) {
            if (abs($x - $lu) < $ecart) { $ecart = abs($x - $lu); $mieux = $juste; }
        }
    }
    return $ecart <= $tol ? (float) $mieux : round($x * $g / ($g + $x), 2);
}

/**
 * Le pro d'une liste de tickets du panel : total du jour, tickets pro (heure, clé de compte, montant, facturé, différé),
 * par heure. La même liste porte la TVA de chaque ticket (`tax_amount_after_discount`) : `tva` et `caT` (le TTC des
 * tickets dont la TVA est lue) donnent le CA hors TVA du P&L (src/pnl_ht.php, 16/11/2026), sans appel de plus. La TVA
 * est refaite ticket par ticket (vpTvaTicket, B2) ; `tv` le dit, pour que le P&L corrige les relevés gravés avant.
 */
function vpDuListe(array $liste): array
{
    $t = []; $h = []; $ca = 0.0; $n = 0; $tva = 0.0; $caT = 0.0;
    foreach (analyseListe($liste) as $x) {
        if (!is_array($x)) { continue; }
        $m = (float) ($x['total_gross_amount_after_discount'] ?? $x['total_value_after_discount'] ?? 0);
        $n++; $ca += $m;
        if (isset($x['tax_amount_after_discount']) && is_numeric($x['tax_amount_after_discount'])) { $tva += vpTvaTicket($m, (float) $x['tax_amount_after_discount']); $caT += $m; }
        if (empty($x['is_client_b2b'])) { continue; }
        $ts = (string) ($x['insert_timestamp'] ?? '');
        $hh = (string) (int) substr($ts, 11, 2);
        $t[] = [substr($ts, 11, 5), vpCleCompte($x), round($m, 2), !empty($x['will_be_invoiced']) ? 1 : 0, !empty($x['deferral_payment']) ? 1 : 0];
        $h[$hh] = $h[$hh] ?? [0.0, 0];
        $h[$hh][0] += $m; $h[$hh][1]++;
    }
    foreach ($h as $k => $v) { $h[$k] = [round($v[0], 2), $v[1]]; }
    usort($t, static fn ($a, $b) => strcmp($a[0], $b[0]));
    return ['q' => time(), 'n' => $n, 'ca' => round($ca, 2), 'tva' => round($tva, 2), 'caT' => round($caT, 2), 'tv' => VP_TVA_V, 't' => $t, 'h' => $h];
}

/** Le pro gravé d'un jour vaut-il encore ? Clos s'il a été lu un jour plus tard ; sinon dix minutes. */
function vpValide(mixed $c, string $j): bool
{
    if (!is_array($c) || !isset($c['b']) || !is_array($c['b'])) { return false; }
    $q = (int) ($c['b']['q'] ?? $c['quand'] ?? 0);
    if ($q <= 0) { return true; }
    return date('Y-m-d', $q) > $j || $q > time() - VP_TTL;
}

/**
 * Le pro d'un jour : gravé sous `b` dans le relevé du jour ; sinon, si on peut
 * lire et que le budget le permet, la liste des tickets (un appel). Le relevé
 * des produits garde sa propre validité — on ne touche pas à son horodatage.
 */
function vpJour(int $sid, string $j, bool $lire, int &$appels, int $budget): ?array
{
    $c = setting('svP' . $sid . ':' . $j);
    if (vpValide($c, $j)) { return vpFiltreTva($sid, $c['b']); }
    $ancien = is_array($c) && isset($c['b']) && is_array($c['b']) ? $c['b'] : null;
    if (!$lire || $appels >= $budget || !class_exists('PanelApi') || !PanelApi::configured()) { return vpFiltreTva($sid, $ancien); }
    $liste = PanelApi::get('/shops/' . $sid . '/transactions?date=' . $j);
    $appels++;
    if (!is_array($liste)) { return vpFiltreTva($sid, $ancien); }
    return vpGraveListe($sid, $j, $liste);
}

/** Le pro gravé d'un jour s'il vaut encore (clos, ou lu il y a moins de dix minutes) ; sinon null. */
function vpLu(int $sid, string $j): ?array
{
    $c = setting('svP' . $sid . ':' . $j);
    return vpValide($c, $j) ? vpFiltreTva($sid, $c['b']) : null;
}

/** Grave sous `b` le pro d'une liste de tickets déjà lue, sans toucher au relevé des produits. */
function vpGraveListe(int $sid, string $j, array $liste): array
{
    $cle = 'svP' . $sid . ':' . $j;
    $c = setting($cle);
    $b = vpDuListe($liste);
    $c = is_array($c) ? $c : ['quand' => time()];
    $c['b'] = $b;
    svGrave($cle, $c);
    // La même liste porte l'heure de chaque ticket : les temps morts la gardent, sans appel de plus.
    if (function_exists('tmGraveListe')) { tmGraveListe($sid, $j, $liste); }
    // La même liste relève les clients PWA du jour (Récurrence) : pas d'appel de plus.
    if (function_exists('rpGraveListe')) { try { rpGraveListe($sid, $j, $liste); } catch (Throwable $e) { /* le cron la relira */ } }
    return vpFiltreTva($sid, $b);
}

/** Le split d'une journée pour un tableau : CA et tickets pro, le reste au comptoir (sur le CA de la ligne). */
function vpSplit(?array $b, float $ca, int $tickets): array
{
    if ($b === null) { return ['caPro' => null, 'caProApresRemise' => null, 'ticketsPro' => null, 'caComptoir' => null, 'ticketsComptoir' => null, 'partPro' => null]; }
    // `caPro` : les tickets pro tels qu'en caisse (le comptoir en est le reste) ; `caProApresRemise` : la remise
    // personnelle des tickets différés déduite (vpFiltreTva, 09/11/2026), ce que la jauge B2B montre.
    $caPro = 0.0; $caProR = 0.0;
    foreach ($b['t'] as $t) { $caPro += (float) $t[2]; $caProR += vpNet($t); }
    $nPro = count($b['t']);
    $caC = max(0.0, $ca - $caPro); $nC = max(0, $tickets - $nPro);
    return ['caPro' => round($caPro, 2), 'caProApresRemise' => round($caProR, 2), 'remisePro' => round($caPro - $caProR, 2), 'ticketsPro' => $nPro,
        'caComptoir' => round($caC, 2), 'ticketsComptoir' => $nC,
        'partPro' => $ca > 0 ? round(100 * $caProR / $ca, 1) : null,
        'panierPro' => $nPro > 0 ? round($caProR / $nPro, 2) : null,
        'panierComptoir' => $nC > 0 ? round($caC / $nC, 2) : null];
}

/**
 * Le panier moyen hors clients pro (21/10/2026, demande de Sam : « dans le panier moyen sortir les commandes b2b, elles
 * faussent le panier moyen ») : CA comptoir ÷ tickets comptoir, les tickets pro (TVA valide, vpFiltreTva) retirés du CA
 * ET des tickets. Mesuré le 20/10 à Gosselies : deux tickets pro pour 1 110,05 € portaient le panier à 17,92 € quand le
 * comptoir faisait 9,59 € — et le réseau à 13,20 € pour 11,18 €. `panierRetenu` est le panier que le dashboard montre
 * et classe ; `panier` reste le total (les clients manquants sur le CA total, le PDF, le cockpit le lisent ainsi).
 * Sans split lu, le panier retenu reste le total et le dit (`panierBase` = total) : un panier pro compris ne se range
 * jamais à côté d'un panier hors pro. Split lu sans aucun ticket comptoir (que du pro) : base comptoir, panier null.
 */
function vpPanier(?float $caComptoir, ?int $ticketsComptoir, ?float $panierTotal): array
{
    if ($caComptoir !== null && $ticketsComptoir !== null) {
        return ['panierRetenu' => $ticketsComptoir > 0 ? round($caComptoir / $ticketsComptoir, 2) : null, 'panierBase' => 'comptoir'];
    }
    return ['panierRetenu' => $panierTotal !== null ? round($panierTotal, 2) : null, 'panierBase' => 'total'];
}

/**
 * Le pro gravé de plusieurs jours d'un magasin, additionné, sans appel au panel (vpLu) : ['ca', 'tk', 'lus', 'jours',
 * 'h' => [heure => [CA, tickets]]] — la forme que resProSplit attend. Un jour d'avant SV_DEBUT n'a jamais été lu : il
 * compte manquant sans relire de relevé. `$arret` : on s'arrête au premier jour manquant (un split incomplet ne sert
 * pas, autant ne pas lire les relevés suivants). `$lus` : le pro déjà en main, [date => b] (vpJoursLus) — il fait foi,
 * un jour qui n'y est pas est manquant.
 */
function vpProJours(int $sid, array $jours, bool $arret = false, ?array $lus = null): array
{
    $p = ['ca' => 0.0, 'tk' => 0, 'lus' => 0, 'jours' => count($jours), 'h' => []];
    foreach ($jours as $j) {
        $j = (string) $j;
        $b = $lus !== null ? ($lus[$j] ?? null) : ((defined('SV_DEBUT') && $j < SV_DEBUT) ? null : vpLu($sid, $j));
        if ($b === null) { if ($arret) { break; } continue; }
        $p['lus']++; $p['tk'] += count($b['t']);
        foreach ($b['t'] as $t) { $p['ca'] += (float) $t[2]; }
        foreach ((array) ($b['h'] ?? []) as $hh => $v) {
            $p['h'][(int) $hh] = [($p['h'][(int) $hh][0] ?? 0.0) + (float) $v[0], ($p['h'][(int) $hh][1] ?? 0) + (int) $v[1]];
        }
    }
    return $p;
}

/**
 * Le CA et les tickets comptoir d'une étendue dont on a additionné le pro (vpProJours) : le reste du total, seulement si
 * tous ses jours sont lus — sinon null, le comptoir porterait le pro des jours manquants.
 */
function vpComptoirDe(array $p, float $ca, int $tickets): array
{
    if ($p['jours'] <= 0 || $p['lus'] !== $p['jours']) { return ['caComptoir' => null, 'ticketsComptoir' => null]; }
    return ['caComptoir' => round(max(0.0, $ca - $p['ca']), 2), 'ticketsComptoir' => max(0, $tickets - (int) $p['tk'])];
}

/**
 * Les clients manquants au COMPTOIR : (CA comptoir − objectif) ÷ panier
 * comptoir. Le CA des clients pro ne compte pas — ni pour atteindre l'objectif,
 * ni dans le panier : un client qui manque est un client du comptoir. Positif =
 * il en manque, négatif = d'avance. Sans split lu, la ligne garde le calcul sur
 * le CA total et le dit (`clientsBase` = total).
 */
function vpClientsComptoir(array $l, ?float $objectif): array
{
    if ($objectif === null || ($l['caComptoir'] ?? null) === null || empty($l['panierComptoir'])) { return ['clientsBase' => 'total']; }
    $e = (float) $l['caComptoir'] - $objectif;
    return ['ecartComptoir' => round($e, 2), 'clientsManquants' => (int) round(-$e / (float) $l['panierComptoir']), 'clientsBase' => 'comptoir'];
}

/**
 * Le pro gravé de plusieurs jours pour plusieurs magasins — [sid => [date => b]] —
 * complété par au plus $budget listes de tickets lues en parallèle, les jours
 * les plus récents d'abord. Ce qui reste non lu le sera au cron (vpMoisson).
 */
function vpJoursLus(array $sids, array $jours, int $budget = 30): array
{
    $out = []; $manque = [];
    foreach ($sids as $sid) {
        foreach ($jours as $j) {
            $b = vpLu((int) $sid, $j);
            if ($b !== null) { $out[(int) $sid][$j] = $b; } else { $manque[] = [(int) $sid, $j]; }
        }
    }
    if ($manque && $budget > 0 && class_exists('PanelApi') && PanelApi::configured()) {
        usort($manque, static fn ($a, $b) => strcmp($b[1], $a[1]));
        $paths = [];
        foreach (array_slice($manque, 0, $budget) as [$sid, $j]) { $paths[$sid . '|' . $j] = '/shops/' . $sid . '/transactions?date=' . $j; }
        foreach (PanelApi::getParallele($paths, 6) as $k => $liste) {
            if (!is_array($liste)) { continue; }
            [$sid, $j] = explode('|', (string) $k, 2);
            $out[(int) $sid][$j] = vpGraveListe((int) $sid, $j, $liste);
        }
    }
    return $out;
}

/** Les tickets pro d'un jour, mis en forme pour l'écran : l'heure et le montant, jamais le nom du compte. */
function vpTickets(array $b): array
{
    return array_map(static fn ($t) => ['heure' => (string) $t[0], 'montant' => (float) $t[2], 'montantApresRemise' => vpNet($t), 'facture' => (int) $t[3] === 1, 'differe' => (int) $t[4] === 1], $b['t']);
}

/** Les chiffres d'un jour : total, pro, comptoir, à facturer. */
function vpBilanJour(array $b): array
{
    $caPro = 0.0; $caProR = 0.0; $aFacturer = 0.0; $differes = 0; $societes = [];
    // À facturer : remise personnelle déduite, comme la facture (vpNet) ; le comptoir reste la caisse moins le pro en caisse.
    foreach ($b['t'] as $t) { $caPro += (float) $t[2]; $caProR += vpNet($t); if ((int) $t[3] === 1) { $aFacturer += vpNet($t); } if ((int) $t[4] === 1) { $differes++; } if ($t[1] !== '') { $societes[$t[1]] = true; } }
    $n = (int) $b['n']; $nPro = count($b['t']); $ca = (float) $b['ca'];
    return ['ca' => round($ca, 2), 'tickets' => $n, 'caPro' => round($caPro, 2), 'caProApresRemise' => round($caProR, 2), 'remisePro' => round($caPro - $caProR, 2), 'ticketsPro' => $nPro, 'societes' => count($societes),
        'panierPro' => $nPro > 0 ? round($caProR / $nPro, 2) : null, 'panierComptoir' => $n - $nPro > 0 ? round(($ca - $caPro) / ($n - $nPro), 2) : null,
        'part' => $ca > 0 ? round(100 * $caProR / $ca, 1) : null, 'aFacturer' => round($aFacturer, 2), 'differes' => $differes];
}

/**
 * GET /exploitation/pro?shop=5&date=YYYY-MM-DD — la carte « Clients pro » du
 * dashboard : le jour (tickets pro à l'heure et au montant, à facturer), les
 * 30 jours (part, nombre de comptes servis), la série jour par jour. Aucun
 * nom de compte ne sort.
 */
function ep_exploitation_pro(): array
{
    $auj = date('Y-m-d');
    $sid = (int) ($_GET['shop'] ?? 0);
    $date = (string) ($_GET['date'] ?? $auj);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > $auj) { $date = $auj; }
    if ($sid <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    @set_time_limit(60);
    $appels = 0;
    $bJ = vpJour($sid, $date, true, $appels, 2);
    $jour = $bJ === null ? null : vpBilanJour($bJ) + ['heures' => (object) $bJ['h'], 'liste' => vpTickets($bJ), 'sansTva' => $bJ['sansTva'] ?? null, 'remise' => $bJ['remise'] ?? null];
    $serie = []; $comptes = []; $caPro = 0.0; $caProR = 0.0; $ca = 0.0; $tkPro = 0; $tk = 0; $lus = 0; $manquants = 0; $sansCle = 0; $nSansTva = 0; $caSansTva = 0.0;
    for ($i = VP_JOURS - 1; $i >= 0; $i--) {
        $j = date('Y-m-d', strtotime($date . ' -' . $i . ' days'));
        if (defined('SV_DEBUT') && $j < SV_DEBUT) { continue; }
        $b = $j === $date ? $bJ : vpJour($sid, $j, true, $appels, 8);
        if ($b === null) { $manquants++; $serie[] = ['j' => $j, 'ca' => null, 'caPro' => null]; continue; }
        if ((int) $b['n'] === 0) { $serie[] = ['j' => $j, 'ca' => 0, 'caPro' => 0, 'ferme' => true]; continue; }
        $lus++;
        $nSansTva += (int) ($b['sansTva']['tickets'] ?? 0); $caSansTva += (float) ($b['sansTva']['ca'] ?? 0);
        $cp = 0.0; $cpR = 0.0;
        foreach ($b['t'] as $t) {
            $cp += (float) $t[2]; $cpR += vpNet($t);
            if ((string) $t[1] !== '') { $comptes[(string) $t[1]] = true; } else { $sansCle++; }
        }
        $serie[] = ['j' => $j, 'ca' => round((float) $b['ca'], 2), 'caPro' => round($cp, 2), 'caProApresRemise' => round($cpR, 2), 'tickets' => (int) $b['n'], 'ticketsPro' => count($b['t'])];
        $caPro += $cp; $caProR += $cpR; $ca += (float) $b['ca']; $tkPro += count($b['t']); $tk += (int) $b['n'];
    }
    return ['shop' => $sid, 'date' => $date, 'jour' => $jour,
        'mois' => ['du' => $serie[0]['j'] ?? $date, 'au' => $date, 'jours' => $lus, 'manquants' => $manquants, 'caPro' => round($caPro, 2), 'caProApresRemise' => round($caProR, 2), 'ca' => round($ca, 2),
            'part' => $ca > 0 ? round(100 * $caPro / $ca, 1) : null, 'ticketsPro' => $tkPro, 'tickets' => $tk, 'panierPro' => $tkPro > 0 ? round($caPro / $tkPro, 2) : null,
            'societes' => count($comptes), 'ticketsSansCompte' => $sansCle],
        'serie' => $serie, 'appels' => $appels,
        'sansTva' => ['tickets' => $nSansTva, 'ca' => round($caSansTva, 2)],
        'source' => 'tickets du panel : is_client_b2b, will_be_invoiced, deferral_payment ; pro seulement si la fiche du client porte une TVA valide — un ticket sans client pro est une vente comptoir ; aucun nom de compte ne sort'];
}

/**
 * Au cron : compléter le pro des jours déjà gravés sans lui, du plus récent au
 * plus ancien, par lots — une liste par jour et par magasin.
 */
function vpMoisson(int $budget = VP_BUDGET_CRON): array
{
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return ['ok' => false, 'motif' => 'compte panel non configuré']; }
    try { $shops = array_map(static fn ($s) => (int) $s['id'], Db::rows('SELECT id FROM shops WHERE active = 1')); }
    catch (PDOException $e) { return ['ok' => false, 'motif' => 'magasins illisibles']; }
    $appels = 0; $faits = 0; $restants = 0;
    $hier = date('Y-m-d', strtotime('-1 day'));
    $debut = defined('SV_DEBUT') ? SV_DEBUT : date('Y-m-d', strtotime('-60 days'));
    for ($j = $hier; $j >= $debut; $j = date('Y-m-d', strtotime($j . ' -1 day'))) {
        foreach ($shops as $sid) {
            if (vpValide(setting('svP' . $sid . ':' . $j), $j)) { continue; }
            if ($appels >= $budget) { $restants++; continue; }
            if (vpJour($sid, $j, true, $appels, $budget) !== null) { $faits++; } else { $restants++; }
        }
    }
    return ['ok' => true, 'joursFaits' => $faits, 'listes' => $appels, 'joursRestants' => $restants];
}

/* --- La feuille « Ventes B2B » du dashboard (06/11/2026) ----------------------------------------------------------
 * Sam, sur la maquette du 06/11 (écran 2) : un appui sur la jauge B2B ouvre le détail, **avec le nom des sociétés**
 * (la règle du 03/10/2026, « l'heure et le montant seulement », est levée : depuis le 11/10, un ticket n'est pro que si
 * la fiche du client porte une TVA valide — c'est une société, plus un nom de personne). Le relevé gravé ne garde
 * toujours que la clé de compte : les noms se lisent au panel quand la feuille s'ouvre, et se gardent un jour. */

const VP_TTL_NOM = 86400;   // le nom d'une société : relu une fois par jour
const VP_TTL_DETAIL = 86400; // le détail d'un jour clos : gardé un jour (un jour en cours : VP_TTL)

/** Le nom lisible d'une fiche client du panel : la société d'abord, sinon le nom de la personne ; '' sans l'un ni l'autre. */
function vpNomFiche(mixed $r): string
{
    if (!is_array($r)) { return ''; }
    $f0 = isset($r['data']) && is_array($r['data']) && !array_is_list($r['data']) ? $r['data'] : $r;
    // La fiche se range en blocs (`client`, `profile`) : un niveau se déplie, « bloc.champ » (comme vtFicheClient).
    $f = [];
    foreach ($f0 as $k => $v) {
        if (is_array($v) && $v !== [] && !array_is_list($v)) { foreach ($v as $k2 => $v2) { if (is_scalar($v2)) { $f[$k . '.' . $k2] = trim((string) $v2); } } }
        elseif (is_scalar($v)) { $f[(string) $k] = trim((string) $v); }
    }
    foreach (['/(^|\.)company_name$/', '/(^|\.)(company|business_name|trade_name)$/', '/(^|\.)(full_name|display_name|name)$/'] as $re) {
        foreach ($f as $k => $v) { if ($v !== '' && preg_match($re, (string) $k)) { return $v; } }
    }
    $p = ''; $n = '';
    foreach ($f as $k => $v) {
        if ($p === '' && preg_match('/(^|\.)first_?name$/', (string) $k)) { $p = $v; }
        if ($n === '' && preg_match('/(^|\.)last_?name$/', (string) $k)) { $n = $v; }
    }
    return trim($p . ' ' . $n);
}

/**
 * Les noms des comptes pro d'un magasin : [clé de compte => nom]. Une clé « c{id_client} » se lit sur la fiche du
 * panel (`/shops/{id}/clients/{id}`), gardée un jour sous `vpNom:{shop}` ; une clé sans identifiant n'a pas de fiche.
 */
function vpNoms(int $sid, array $cles): array
{
    $c = setting('vpNom:' . $sid);
    $c = is_array($c) ? $c : [];
    $out = []; $manque = [];
    foreach (array_unique(array_map('strval', $cles)) as $k) {
        if (!preg_match('/^c(\d+)$/', $k, $m)) { continue; }
        $x = $c[$k] ?? null;
        if (is_array($x) && (int) ($x[1] ?? 0) > time() - VP_TTL_NOM) { if ((string) $x[0] !== '') { $out[$k] = (string) $x[0]; } continue; }
        $manque[$k] = $m[1];
    }
    if ($manque === [] || !class_exists('PanelApi') || !PanelApi::configured()) { return $out; }
    $chemins = [];
    foreach ($manque as $k => $id) { $chemins[$k] = '/shops/' . $sid . '/clients/' . rawurlencode((string) $id); }
    $res = PanelApi::getParallele($chemins, 6);
    foreach ($manque as $k => $id) {
        if (!isset($res[$k]) || !is_array($res[$k])) { continue; }   // fiche muette : relue la prochaine fois
        $nom = vpNomFiche($res[$k]);
        $c[$k] = [$nom, time()];
        if ($nom !== '') { $out[$k] = $nom; }
    }
    if (function_exists('svGrave')) { try { svGrave('vpNom:' . $sid, $c); } catch (Throwable $e) { /* sans mémo */ } }
    return $out;
}

/**
 * Les lignes d'un ticket lu au panel (`/transactions/{id}?include=products`) : produit, catégorie, quantité, prix
 * unitaire, total après remise. Null si le ticket n'a pas été lu. Les mêmes champs que GET /ventes/tickets.
 */
function vpLignesTicket(mixed $t, array $catDe): ?array
{
    if (!is_array($t)) { return null; }
    $n = static fn ($v) => is_numeric($v) ? round((float) $v, 2) : null;
    $out = [];
    foreach ((array) ($t['products'] ?? []) as $l) {
        if (!is_array($l)) { continue; }
        $pid = (int) ($l['id_product'] ?? 0);
        $out[] = ['nom' => trim((string) ($l['product_display_name'] ?? $l['product_name'] ?? '')) ?: 'ligne sans produit',
            'cat' => $pid > 0 ? (string) ($catDe[$pid] ?? '') : '', 'q' => $n($l['quantity'] ?? null), 'pu' => $n($l['unit_gross_price'] ?? null),
            'total' => $n($l['total_gross_value_after_discount'] ?? null)];
    }
    return $out;
}

/**
 * GET /exploitation/pro/detail?shop=4&date=2026-10-30 — la feuille « Ventes B2B » : les tickets pro d'un jour, chacun
 * avec sa société, son règlement (facturé, différé, réglé au comptoir) et ses articles ; les chiffres du jour face au
 * comptoir ; ce que les sociétés achètent, par catégorie. Pro = `is_client_b2b` ET TVA valide, comme la jauge.
 */
function ep_exploitation_pro_detail(): array
{
    $auj = date('Y-m-d');
    $sid = (int) ($_GET['shop'] ?? 0);
    $date = (string) ($_GET['date'] ?? $auj);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > $auj) { $date = $auj; }
    if ($sid <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    $cle = 'vpDet:' . $sid . ':' . $date;
    $memo = setting($cle);
    if (empty($_GET['force']) && is_array($memo) && isset($memo['le'], $memo['v']) && time() - (int) $memo['le'] < ($date < $auj ? VP_TTL_DETAIL : VP_TTL)) { return $memo['v'] + ['cache' => true]; }
    $vide = ['shop' => $sid, 'date' => $date];
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return $vide + ['indispo' => true, 'motif' => 'compte panel non configuré (Mon compte)']; }
    @set_time_limit(60);
    $liste = PanelApi::get('/shops/' . $sid . '/transactions?date=' . $date);
    if (!is_array($liste)) { return is_array($memo) && isset($memo['v']) ? $memo['v'] + ['cache' => true] : $vide + ['indispo' => true, 'motif' => 'le panel ne rend pas les tickets du jour']; }
    // La même liste grave le pro du jour : la jauge et la feuille disent le même chiffre.
    try { vpGraveListe($sid, $date, $liste); } catch (Throwable $e) { /* le cron la relira */ }
    $n = 0; $ca = 0.0; $pro = [];
    foreach (analyseListe($liste) as $x) {
        if (!is_array($x)) { continue; }
        $m = (float) ($x['total_gross_amount_after_discount'] ?? $x['total_value_after_discount'] ?? 0);
        $n++; $ca += $m;
        if (empty($x['is_client_b2b'])) { continue; }
        $pro[] = ['id' => (int) ($x['id'] ?? 0), 'heure' => substr((string) ($x['insert_timestamp'] ?? ''), 11, 5), 'cle' => vpCleCompte($x),
            'montant' => round($m, 2), 'facture' => !empty($x['will_be_invoiced']), 'differe' => !empty($x['deferral_payment']),
            'nom' => trim((string) ($x['company_name'] ?? $x['client_name'] ?? ''))];
    }
    // Pro = TVA valide : les autres tickets marqués pro restent au comptoir, comptés à part.
    $ok = vpTvaValides($sid, array_column($pro, 'cle'));
    $garde = []; $sansTva = ['tickets' => 0, 'ca' => 0.0];
    foreach ($pro as $t) {
        if (($ok[$t['cle']] ?? null) === false) { $sansTva['tickets']++; $sansTva['ca'] += $t['montant']; continue; }
        $garde[] = $t;
    }
    $noms = vpNoms($sid, array_column($garde, 'cle'));
    // Les tickets différés : la remise personnelle du client se déduit à la facture, pas en caisse (vpFiltreTva). Le
    // ticket montre ce qu'il paiera ; son montant de caisse reste à côté, et sert au panier du comptoir.
    $rem = vpRemisesPerso($sid, array_column(array_filter($garde, static fn ($t) => $t['differe'] && $t['cle'] !== ''), 'cle'));
    $catDe = function_exists('svCategories') ? svCategories() : [];
    $chemins = [];
    foreach ($garde as $t) { if ($t['id'] > 0) { $chemins[$t['id']] = '/transactions/' . $t['id'] . '?include=products'; } }
    $res = $chemins ? PanelApi::getParallele($chemins, 8) : [];
    $tickets = []; $cats = []; $societes = []; $caPro = 0.0; $caProR = 0.0; $aF = 0.0; $nF = 0; $dif = ['n' => 0, 'ca' => 0.0]; $R = ['tickets' => 0, 'ca' => 0.0];
    foreach ($garde as $t) {
        $p = $t['differe'] ? ($rem[$t['cle']] ?? null) : null;
        $net = $p !== null && $p > 0 ? round($t['montant'] * (1 - $p / 100), 2) : $t['montant'];
        if ($net !== $t['montant']) { $R['tickets']++; $R['ca'] += $t['montant'] - $net; }
        $lignes = vpLignesTicket($res[$t['id']] ?? null, $catDe);
        $art = $lignes === null ? null : array_sum(array_map(static fn ($l) => (float) ($l['q'] ?? 0), $lignes));
        foreach ((array) $lignes as $l) { $c = $l['cat'] !== '' ? $l['cat'] : 'Autres'; $cats[$c] = ($cats[$c] ?? 0.0) + (float) ($l['total'] ?? 0); }
        $nom = $noms[$t['cle']] ?? ($t['nom'] !== '' ? $t['nom'] : '');
        $tickets[] = ['heure' => $t['heure'], 'societe' => $nom !== '' ? $nom : null, 'compte' => $t['cle'] !== '' ? $t['cle'] : null,
            'montant' => $t['montant'], 'montantApresRemise' => $net, 'remisePct' => $net !== $t['montant'] ? $p : null, 'facture' => $t['facture'], 'differe' => $t['differe'],
            'articles' => $art === null ? null : round($art, 1), 'lignes' => $lignes];
        $caPro += $t['montant']; $caProR += $net;
        if ($t['facture']) { $aF += $net; $nF++; }
        if ($t['differe']) { $dif['n']++; $dif['ca'] += $net; }
        $societes[$t['cle'] !== '' ? $t['cle'] : 'x' . $t['id']] = true;
    }
    usort($tickets, static fn ($a, $b) => strcmp($a['heure'], $b['heure']));
    arsort($cats);
    $nPro = count($tickets);
    $v = $vide + ['tickets' => $tickets,
        'jour' => ['ca' => round($ca, 2), 'tickets' => $n, 'caPro' => round($caPro, 2), 'caProApresRemise' => round($caProR, 2), 'ticketsPro' => $nPro, 'societes' => count($societes),
            'part' => $ca > 0 ? round(100 * $caProR / $ca, 1) : null, 'panierPro' => $nPro ? round($caProR / $nPro, 2) : null,
            'panierComptoir' => $n - $nPro > 0 ? round(($ca - $caPro) / ($n - $nPro), 2) : null,
            'aFacturer' => round($aF, 2), 'factures' => $nF, 'differes' => ['n' => $dif['n'], 'ca' => round($dif['ca'], 2)]],
        'categories' => array_map(static fn ($c, $x) => ['cat' => $c, 'ca' => round($x, 2)], array_keys($cats), array_values($cats)),
        'sansTva' => ['tickets' => $sansTva['tickets'], 'ca' => round($sansTva['ca'], 2)], 'remise' => ['tickets' => $R['tickets'], 'ca' => round($R['ca'], 2)],
        'lus' => count(array_filter($tickets, static fn ($t) => $t['lignes'] !== null))];
    try { svGrave($cle, ['le' => time(), 'v' => $v]); } catch (Throwable $e) { /* sans mémo */ }
    return $v;
}
