<?php
declare(strict_types=1);

/**
 * MON ÉQUIPE › LE CHIFFRE DE L'ASSISTANT DE LA SEMAINE (29/11/2026 ; conception
 * docs/superpowers/specs/2026-11-29-assistant-chiffre-n1-design.md, maquettes panel/docs/maquettes/assistant-chiffre-n1/).
 * Sam : « reprendre n-1 + le coefficient de développement (rajouter les grosses commandes de l'année passée s'il y en a
 * eu, pour info) » ; « le but étant vraiment d'avoir un CA et donc d'avoir une fourchette de budget disponible, par
 * semaine et par jour ».
 *
 * L'assistant mesurait la semaine au budget du mois réparti par jour (resObjectifsJours). Il prend maintenant, pour
 * chaque jour à venir, le CA du même jour l'an passé (364 jours plus tôt : un lundi tombe sur un lundi ; comptoir + B2B,
 * TTC, comme l'objectif : margin-heatmap du panel) × le coefficient de développement : le CA des 8 dernières semaines
 * complètes ÷ leur N-1. L'écran en tire la fourchette de budget (de la cible au palier rouge du réseau). Sans N-1 ce
 * jour-là, l'écran garde le budget du mois.
 *
 * TOUT PAR L'API DE TF BUDDY (29/11/2026, Sam : « tout est api tf buddy ») : le CA jour par jour (margin-heatmap, sans
 * repli sur la copie de caisse), les tickets d'un jour (/shops/{id}/transactions?date=), la société d'un client pro
 * (/shops/{id}/clients/{id}) ; aucune lecture de la base.
 *
 *   GET /dashboard/equipe/semaine/chiffre?shop=&du= (option « Assistant de la semaine ») — {jours: [{date, dateN1, caN1,
 *       source, commandes: [{heure, montant, client, b2b}], creux}], coef: {valeur, semaines, ca, caN1, motif}, n1Motif,
 *       seuilCommande}. Les commandes : les tickets de EQP_GROSSE_CDE € TTC et plus du même jour N-1, pour info (rien
 *       n'est retiré du CA) ; le nom d'un particulier n'est jamais lu. Les creux : les temps morts habituels du jour (eqpTempsMorts), où les propositions coupent
 *       d'abord. Gardé une heure (eqcChiffre:{shop}:{du}).
 */

const EQP_GROSSE_CDE = 250.0;   // une grosse commande : un ticket de 250 € TTC et plus (pour info)
const EQC_SEMAINES = 8;         // le coefficient : les 8 dernières semaines complètes face à leur N-1
const EQC_SEMAINES_MIN = 4;     // moins de 4 semaines comparables : pas de coefficient (1,00)
const EQC_GARDE = 3600;         // la réponse se garde une heure

/**
 * Le coefficient de développement (pur) : le CA des semaines comparables ÷ leur N-1. Une semaine compte si son CA et
 * son N-1 sont positifs et que leurs jours vendus diffèrent d'un au plus (un férié, pas une ouverture ni une fermeture).
 * @param list<array{ca: ?float, jours: int, caN1: ?float, joursN1: int}> $semaines
 * @return array{valeur: float, semaines: int, ca: float, caN1: float, motif: ?string}
 */
function eqcCoef(array $semaines): array
{
    $ca = 0.0; $ca1 = 0.0; $n = 0;
    foreach ($semaines as $s) {
        $c = (float) ($s['ca'] ?? 0); $c1 = (float) ($s['caN1'] ?? 0);
        if ($c <= 0 || $c1 <= 0 || abs((int) ($s['jours'] ?? 0) - (int) ($s['joursN1'] ?? 0)) > 1) { continue; }
        $ca += $c; $ca1 += $c1; $n++;
    }
    $assez = $n >= EQC_SEMAINES_MIN;
    return ['valeur' => $assez ? round($ca / $ca1, 2) : 1.0, 'semaines' => $n, 'ca' => round($ca, 2), 'caN1' => round($ca1, 2),
        'motif' => $assez ? null : 'moins de ' . EQC_SEMAINES_MIN . ' semaines comparables'];
}

/**
 * Les grosses commandes (pur) : les lignes de la copie de caisse regroupées par ticket (un ticket peut tenir sur plusieurs
 * lignes), gardées à partir de $seuil € TTC, par jour et par heure. Le client : la société (B2B), jamais le nom d'un
 * particulier.
 * @return array<string, list<array{heure: string, montant: float, client: ?string, b2b: bool}>>
 */
function eqcCommandes(array $lignes, float $seuil): array
{
    $t = [];
    foreach ($lignes as $l) {
        $k = (string) ($l['ticket'] ?? '');
        $ts = (string) ($l['ts'] ?? '');
        if ($k === '' || strlen($ts) < 16) { continue; }
        $t[$k] ??= ['ts' => $ts, 'montant' => 0.0, 'client' => null, 'b2b' => false];
        $t[$k]['montant'] += (float) ($l['ttc'] ?? 0);
        if ($ts < $t[$k]['ts']) { $t[$k]['ts'] = $ts; }
        $soc = trim((string) ($l['societe'] ?? ''));
        if ($soc !== '') { $t[$k]['client'] = $soc; }
        if ((int) ($l['b2b'] ?? 0) === 1) { $t[$k]['b2b'] = true; }
    }
    $out = [];
    foreach ($t as $x) {
        if ($x['montant'] + 1e-9 < $seuil) { continue; }
        $out[substr($x['ts'], 0, 10)][] = ['heure' => substr($x['ts'], 11, 5), 'montant' => round($x['montant'], 2), 'client' => $x['client'], 'b2b' => $x['b2b']];
    }
    foreach ($out as $j => $L) { usort($L, static fn ($a, $b) => strcmp($a['heure'], $b['heure'])); $out[$j] = $L; }
    ksort($out);
    return $out;
}

/**
 * Les jours de la semaine face à leur N-1 (pur) : le même jour 364 jours plus tôt, son CA et sa source, ses grosses
 * commandes, et les creux habituels du jour (null : pas assez de jours mesurés).
 * @param list<string> $dates les 7 jours de la semaine
 * @param array<string, array{ca: float, source: string}> $caN1 par jour N-1
 * @param array<string, list<array>> $commandes par jour N-1 (eqcCommandes)
 * @param array<string, ?list<array{0: int, 1: int}>> $creux par jour de la semaine (minutes)
 */
function eqcJours(array $dates, array $caN1, array $commandes, array $creux): array
{
    $out = [];
    foreach ($dates as $d) {
        $d1 = date('Y-m-d', strtotime($d . ' -364 days'));
        $x = $caN1[$d1] ?? null;
        $ca = is_array($x) && (float) ($x['ca'] ?? 0) > 0 ? round((float) $x['ca'], 2) : null;
        $out[] = ['date' => $d, 'dateN1' => $d1, 'caN1' => $ca, 'source' => $ca !== null ? (string) $x['source'] : null,
            'commandes' => $commandes[$d1] ?? [], 'creux' => $creux[$d] ?? null];
    }
    return $out;
}

/**
 * Les grosses commandes des jours $du1 … $au1 par l'API : les tickets de chaque jour (/shops/{id}/transactions?date=),
 * ceux de $seuil € TTC et plus, au format d'eqcCommandes. La société d'un client pro : le nom porté par le ticket, sinon
 * /shops/{id}/clients/{id} ; le nom d'un particulier n'est jamais lu. Un jour que l'API ne rend pas : aucune commande.
 */
function eqcLignesCommandes(int $shop, string $du1, string $au1, float $seuil): array
{
    $chemins = [];
    for ($d = $du1; $d <= $au1; $d = date('Y-m-d', strtotime($d . ' +1 day'))) { $chemins[$d] = '/shops/' . $shop . '/transactions?date=' . $d; }
    $lignes = []; $clients = [];
    foreach (PanelApi::getParallele($chemins, 7) as $r) {
        foreach (analyseListe($r) as $t) {
            if (!is_array($t)) { continue; }
            $ttc = (float) ($t['total_gross_amount_after_discount'] ?? $t['total_value_after_discount'] ?? 0);
            if ($ttc + 1e-9 < $seuil) { continue; }
            $b2b = !empty($t['is_client_b2b']) || !empty($t['is_b2b']);
            $soc = $b2b ? trim((string) ($t['client_name'] ?? $t['company_name'] ?? '')) : '';
            $cli = (int) ($t['id_client'] ?? $t['client_id'] ?? 0);
            if ($b2b && $soc === '' && $cli > 0) { $clients['c' . $cli] = '/shops/' . $shop . '/clients/' . $cli; }
            $lignes[] = ['ticket' => (string) ($t['id'] ?? ''), 'ts' => (string) ($t['insert_timestamp'] ?? ''), 'ttc' => $ttc, 'societe' => $soc !== '' ? $soc : null, 'b2b' => $b2b ? 1 : 0, 'cli' => $b2b ? $cli : 0];
        }
    }
    $noms = [];
    foreach ($clients === [] ? [] : PanelApi::getParallele($clients, 6) as $k => $c) {
        if (is_array($c)) { $n = trim((string) ($c['company_name'] ?? $c['invoice_name'] ?? '')); if ($n !== '') { $noms[(int) substr($k, 1)] = $n; } }
    }
    foreach ($lignes as &$l) { if ($l['societe'] === null && $l['cli'] > 0) { $l['societe'] = $noms[$l['cli']] ?? null; } unset($l['cli']); }
    unset($l);
    return $lignes;
}

/**
 * Les semaines du coefficient (pur) : chaque période {du, jusqua, du1, au1} et son N-1, sommées jour par jour dans les
 * jours lus ([date => {ca}]) ; une semaine sans vente rend ca null.
 * @return list<array{ca: ?float, jours: int, caN1: ?float, joursN1: int}>
 */
function eqcSemaines(array $periodes, array $jours): array
{
    $somme = static function (string $a, string $b) use ($jours): array {
        $ca = 0.0; $n = 0;
        for ($d = $a; $d <= $b; $d = date('Y-m-d', strtotime($d . ' +1 day'))) { $v = (float) ($jours[$d]['ca'] ?? 0); if ($v > 0) { $ca += $v; $n++; } }
        return [$n > 0 ? round($ca, 2) : null, $n];
    };
    return array_map(static function ($p) use ($somme) {
        [$ca, $n] = $somme($p['du'], $p['jusqua']); [$ca1, $n1] = $somme($p['du1'], $p['au1']);
        return ['ca' => $ca, 'jours' => $n, 'caN1' => $ca1, 'joursN1' => $n1];
    }, $periodes);
}

/** La réponse de la route (sans la garde) : les jours de la semaine du $du face au N-1, le coefficient, les commandes, les creux. */
function eqcDonnees(int $shop, string $du, string $auj): array
{
    $dates = array_map(static fn ($i) => date('Y-m-d', strtotime($du . ' +' . $i . ' days')), range(0, 6));
    $n1du = date('Y-m-d', strtotime($du . ' -364 days')); $n1au = date('Y-m-d', strtotime($n1du . ' +6 days'));
    // Les 8 semaines du coefficient : finies avant la semaine d'aujourd'hui ; la semaine N-1 lue avec elles, en une
    // lecture du relevé jour par jour du panel (margin-heatmap, l'API), sans repli sur la copie de caisse.
    $dim = date('Y-m-d', strtotime(date('Y-m-d', strtotime('monday this week', strtotime($auj))) . ' -1 day'));
    $per = function_exists('vsPeriodes') ? vsPeriodes('semaine', $dim, EQC_SEMAINES) : [];
    $fen = [];
    foreach ($per as $p) { $fen[] = [$p['du'], $p['jusqua']]; $fen[] = [$p['du1'], $p['au1']]; }
    $fen[] = [$n1du, $n1au];
    $lu = function_exists('vsPanelJours') ? vsPanelJours($shop, $fen) : [];
    // Le CA au Z gravé de chaque jour (17/12/2026, « Oui le Z partout ») : le coefficient et le N-1 sur le rapport de caisse.
    if ($lu !== [] && function_exists('resZGraves')) {
        foreach (resZGraves($shop, array_keys($lu)) as $j => $z) { if ($z > 0) { $lu[$j]['ca'] = $z; } }
    }
    $caN1 = [];
    for ($d = $n1du; $d <= $n1au; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
        if ((float) ($lu[$d]['ca'] ?? 0) > 0) { $caN1[$d] = ['ca' => (float) $lu[$d]['ca'], 'source' => 'panel']; }
    }
    $sem = eqcSemaines($per, $lu);
    $jours = eqcJours($dates, $caN1, eqcCommandes(eqcLignesCommandes($shop, $n1du, $n1au, EQP_GROSSE_CDE), EQP_GROSSE_CDE), eqpCreuxSemaine($shop, $dates));
    return ['shop' => $shop, 'du' => $du, 'jours' => $jours, 'coef' => eqcCoef($sem),
        'n1Motif' => $caN1 !== [] ? null : 'pas de N-1 : aucune vente lue la même semaine l’an passé',
        'seuilCommande' => EQP_GROSSE_CDE];
}

/** GET /dashboard/equipe/semaine/chiffre?shop=&du= — le lundi de la semaine, à un an au plus ; gardé une heure. */
function ep_equipe_chiffre(): array
{
    $shop = eqpShop();
    if ($shop <= 0) { return eqpErreur(400, 'shop manquant'); }
    $du = (string) ($_GET['du'] ?? '');
    $t = preg_match('/^\d{4}-\d{2}-\d{2}$/', $du) ? strtotime($du) : false;
    if ($t === false || date('Y-m-d', $t) !== $du || (int) date('N', $t) !== 1 || abs($t - time()) > 400 * 86400) {
        return eqpErreur(422, 'du : le lundi de la semaine, AAAA-MM-JJ, à un an au plus');
    }
    return eqcGarde($shop, $du);
}

/** Le chiffre d'une semaine, gardé une heure (la route, et l'horaire proposé : panel/src/equipe_horaire.php). */
function eqcGarde(int $shop, string $du): array
{
    $cle = 'eqcChiffre:' . $shop . ':' . $du;
    $g = setting($cle);
    if (is_array($g) && is_array($g['r'] ?? null) && time() - (int) ($g['le'] ?? 0) <= EQC_GARDE) { return $g['r']; }
    $r = eqcDonnees($shop, $du, date('Y-m-d'));
    try { Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$cle, json_encode(['le' => time(), 'r' => $r])]); }
    catch (Throwable $e) { /* sans garde : relu la prochaine fois */ }
    return $r;
}

/** Les routes du chiffre de l'assistant (branchées dans eqpRoute, après le contrôle de l'option). */
function eqcRoute(string $method, string $path): ?array
{
    if ($method === 'GET' && $path === '/dashboard/equipe/semaine/chiffre') { return ep_equipe_chiffre(); }
    return null;
}
