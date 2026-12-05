<?php
declare(strict_types=1);

/**
 * COMMANDES — les commandes du magasin (webshop, comptoir, bureau), liées aux tournées et aux bureaux à livrer
 * (24/11/2026 ; maquettes panel/docs/maquettes/commandes-tournees/, versions A et B retenues sur un interrupteur abricot).
 *
 * - LES COMMANDES DU JOUR : lues au panel (`/shops/{id}/client-orders?date_from=&date_to=`, le jour et le lendemain),
 *   jamais gardées ici (elles portent le nom du client). Trois canaux : BUREAU (une offre ou un département de bureau, ou
 *   le mode « office »), WEBSHOP (`is_webshop`), sinon COMPTOIR (prise au magasin, au téléphone, par mail). Une commande
 *   annulée (`non_collection_id_reason`) ne compte pas.
 *   GET /dashboard/commandes/jour?shop=&date=
 * - LES TOURNÉES : celles de TF Buddy (03/12/2026, Sam : « lire TF Buddy » ; panel/src/livraison.php, rail › Livraison),
 *   lues le jour regardé avec leurs affectations (`delivery-routes?date=`) : une tournée inactive ou fermée ce jour-là n'y
 *   est pas ; ses arrêts sont ses sites, et les bureaux de chaque site. Une commande va dans une tournée quand TF Buddy l'y
 *   a mise (`delivery-assignments`) ; une commande que TF Buddy compte à livrer sans tournée est « à placer ». Plus de
 *   tournée gardée au cockpit : « Gérer les tournées » mène à Livraison › Tournées. Les tables `panel_tournee`,
 *   `panel_tournee_bureau`, `panel_tournee_commande` (24/11/2026) restent en base, ni lues ni écrites (aucune tournée n'y
 *   avait été créée, panel/docs/livreur/CAHIER_DES_CHARGES_TFBUDDY.md).
 *   POST /dashboard/commandes/affecter {shop, commande, date, tournee: id | 0 (aucune tournée)} → TF Buddy.
 * - LA SEMAINE ET LE MOIS (24/11/2026, « faire une vue semaine et mois (en plus) ») : les mêmes commandes, jour par jour,
 *   par tournée et par bureau, face à la période d'avant (la même longueur, juste avant).
 *   GET /dashboard/commandes/periode?shop=&du=&au= (31 jours au plus)
 */

require_once __DIR__ . '/commandes_etat.php';   // l'état d'une commande, le même que la Préparation (03/12/2026)

const PCO_COUPURE = '16:00';        // commander jusqu'à la veille 16 h (les modèles du portail Commercial)
const PCO_PERIODE_MAX = 31;         // une période lue : un mois au plus

/* ── Les commandes, normalisées (fonctions pures) ───────────────────────────────────────────────────────────── */

/** Le canal : bureau (offre ou département d'un bureau, mode « office »), webshop, sinon comptoir. */
function pcoCanal(array $c): string
{
    $fm = strtolower(trim((string) ($c['fulfilment_mode'] ?? $c['fulfillment_mode'] ?? '')));
    if (!empty($c['office_offer_id']) || !empty($c['id_client_department']) || str_contains($fm, 'office')) { return 'bureau'; }
    return !empty($c['is_webshop']) ? 'webshop' : 'comptoir';
}

/** Le panel dit-il que la commande se livre ? (`fulfilment_mode` : delivery, office, shipping…) */
function pcoLivree(array $c): bool
{
    $fm = strtolower(trim((string) ($c['fulfilment_mode'] ?? $c['fulfillment_mode'] ?? '')));
    return preg_match('/deliv|livr|ship|office/', $fm) === 1;
}

/**
 * L'état d'une commande : celui de la Préparation (cmdEtat, commandes_etat.php, 03/12/2026, audit des doublons, point 5) —
 * nouvelle (« à préparer »), production, prete, remise (ou livrée), nonretiree, attente (paiement en ligne pas confirmé),
 * annulee. Une commande encaissée en caisse dont l'heure est passée compte remise (mesuré à Halle : le panel la laisse
 * « new ») ; encaissée d'avance pour plus tard, elle garde son état.
 */
function pcoStatut(array $c, string $quand, string $now): string
{
    return cmdEtat($c, $quand, $now)['etat'];
}

/** Le paiement : en ligne, encaissée, sur facture (client à paiement différé), en attente, à encaisser. */
function pcoPaiement(array $c): array
{
    $cl = is_array($c['client'] ?? null) ? $c['client'] : [];
    $ps = strtolower((string) ($c['payment_status'] ?? ''));
    // Le webshop payé en ligne a un ticket dès le paiement : il se dit « Payée en ligne » (05/12/2026, audit complet, 04).
    if (cmdEtatPayeeEnLigne($c)) { return ['code' => 'enligne', 'lib' => 'Payée en ligne']; }
    if ((int) ($c['id_transaction'] ?? 0) > 0) { return ['code' => 'caisse', 'lib' => 'Encaissée']; }
    if ($ps === 'paid') { return ['code' => 'enligne', 'lib' => 'Payée en ligne']; }
    if (!empty($cl['can_deferral'])) {
        $j = (int) ($cl['payment_terms'] ?? 0);
        return ['code' => 'facture', 'lib' => 'Sur facture' . ($j > 0 ? ' · ' . $j . ' j' : '')];
    }
    if ($ps === 'pending') { return ['code' => 'attente', 'lib' => 'Paiement en attente']; }
    return ['code' => 'aencaisser', 'lib' => 'À encaisser'];
}

/** Le nom à l'écran : la société d'un client pro ; pour un particulier, le prénom et l'initiale du nom. */
function pcoClientNom(array $cl): string
{
    $soc = trim((string) ($cl['company_name'] ?? ''));
    if ($soc !== '') { return $soc; }
    $p = trim((string) ($cl['name'] ?? ''));
    $n = trim((string) ($cl['surname'] ?? ''));
    $ini = $n !== '' ? mb_strtoupper(mb_substr($n, 0, 1)) . '.' : '';
    return trim($p . ' ' . $ini) ?: 'Client';
}

/** Une commande du panel, pour l'écran ; null si elle n'a pas d'heure ou est annulée. `$now` : « AAAA-MM-JJ HH:MM ». */
function pcoNormaliser(array $c, string $now): ?array
{
    $quand = (string) ($c['pick_up_datetime'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $quand)) { return null; }
    $jour = substr($quand, 0, 10);
    $heure = substr($quand, 11, 5);
    $E = cmdEtat($c, $jour . ' ' . $heure, $now, pcoLivree($c));
    $statut = $E['etat'];
    if ($statut === 'annulee') { return null; }
    $cl = is_array($c['client'] ?? null) ? $c['client'] : [];
    $note = trim(preg_replace('/\s+/u', ' ', (string) ($c['comment'] ?? '')) ?? '');
    $fait = (string) ($c['issuing_timestamp'] ?? '');
    return ['id' => (int) ($c['id'] ?? 0), 'jour' => $jour, 'heure' => $heure, 'canal' => pcoCanal($c), 'livraison' => pcoLivree($c),
        'client' => ['id' => (int) ($c['id_client'] ?? $cl['id'] ?? 0), 'nom' => pcoClientNom($cl), 'pro' => !empty($cl['is_b2b']) || trim((string) ($cl['company_name'] ?? '')) !== ''],
        'note' => mb_strlen($note) > 160 ? mb_substr($note, 0, 157) . '…' : $note,
        'montant' => round((float) ($c['total_value'] ?? 0), 2), 'statut' => $statut, 'etatTexte' => $E['texte'], 'ton' => $E['ton'],
        'aPreparer' => $E['aPreparer'], 'retard' => $E['retard'],
        // L'heure de la remise, si le panel l'a notée près de l'heure prévue (± 90 min) : une commande marquée remise à
        // l'encaissement, des heures après la livraison, ne dit pas quand elle est partie (Gosselies, 13/11 : 07:30 → 11:41).
        'fait' => $statut === 'remise' && preg_match('/^\d{2}:\d{2}$/', substr($fait, 11, 5)) && substr($fait, 0, 10) === $jour
            && abs(pcoMin(substr($fait, 11, 5)) - pcoMin($heure)) <= 90 ? substr($fait, 11, 5) : null,
        'paiement' => pcoPaiement($c)];
}

/** La tournée roule-t-elle ce jour-là ? (`jours` : les jours ISO, « 12345 » du lundi au vendredi) */
function pcoTourneeRoule(array $t, string $date): bool
{
    return str_contains((string) ($t['jours'] ?? ''), (string) date('N', strtotime($date . ' 12:00:00')));
}

function pcoMin(string $h): int { return (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2); }

/**
 * La tournée de chaque commande : [id commande => ['t' => id tournée | null, 'mode' => 'manuel' | 'auto' | 'hors' | null]].
 * Le choix du magasin d'abord (`$manuels` : [id commande => id tournée, 0 = au magasin]) ; sinon la tournée du bureau
 * (le client) qui roule ce jour et dont la fenêtre (départ − 60 min → retour + 30 min) couvre l'heure, la plus proche de
 * son départ s'il y en a plusieurs. Un bureau qui commande hors de la fenêtre de ses tournées : `hors` (à placer, ou à
 * garder au magasin). `$tournees` : celles qui roulent ce jour, chacune avec `clients` (les id des bureaux).
 */
function pcoAffecter(array $cmds, array $tournees, array $manuels): array
{
    $ids = array_map(static fn ($t) => (int) $t['id'], $tournees);
    $out = [];
    foreach ($cmds as $c) {
        $id = (int) $c['id'];
        if (array_key_exists($id, $manuels)) {
            $m = (int) $manuels[$id];
            if ($m === 0) { $out[$id] = ['t' => null, 'mode' => 'manuel']; continue; }
            if (in_array($m, $ids, true)) { $out[$id] = ['t' => $m, 'mode' => 'manuel']; continue; }
        }
        $cli = (int) ($c['client']['id'] ?? 0);
        $cands = $cli > 0 ? array_values(array_filter($tournees, static fn ($t) => in_array($cli, array_map('intval', $t['clients'] ?? []), true))) : [];
        if ($cands === []) { $out[$id] = ['t' => null, 'mode' => null]; continue; }
        $h = pcoMin((string) $c['heure']);
        $dans = array_values(array_filter($cands, static fn ($t) => $h >= pcoMin((string) $t['depart']) - 60 && $h <= pcoMin((string) $t['retour']) + 30));
        if ($dans === []) { $out[$id] = ['t' => null, 'mode' => 'hors']; continue; }
        usort($dans, static fn ($a, $b) => abs(pcoMin((string) $a['depart']) - $h) <=> abs(pcoMin((string) $b['depart']) - $h));
        $out[$id] = ['t' => (int) $dans[0]['id'], 'mode' => 'auto'];
    }
    return $out;
}

/** L'état d'une tournée, le jour regardé : terminee (tout est livré), route (partie), prep (une commande prête ou en
 *  production), afaire ; vide sans commande. */
function pcoEtatTournee(array $t, array $cmds, string $date, string $auj, ?string $maintenant): string
{
    if ($cmds === []) { return 'vide'; }
    $faites = count(array_filter($cmds, static fn ($c) => $c['statut'] === 'remise'));
    if ($faites === count($cmds)) { return 'terminee'; }
    if ($date < $auj) { return 'terminee'; }
    if ($date === $auj && $maintenant !== null && $maintenant >= (string) $t['depart']) { return 'route'; }
    return array_filter($cmds, static fn ($c) => in_array($c['statut'], ['prete', 'production'], true)) ? 'prep' : 'afaire';
}

/**
 * Ce qui relie une commande à un arrêt (fonction pure) : son client (les tournées du cockpit, 24/11/2026) ou, avec
 * `bureauDe` (les tournées de TF Buddy), son bureau, sinon le site où TF Buddy l'a mise (`siteDe`). → [clé commande, clé arrêt].
 */
function pcoCles(array $opt): array
{
    $bureauDe = $opt['bureauDe'] ?? null;
    $siteDe = $opt['siteDe'] ?? [];
    if ($bureauDe === null) {
        return [static fn (array $c) => 'c' . (int) $c['client']['id'], static fn (array $b) => 'c' . (int) $b['client']];
    }
    return [static fn (array $c) => isset($bureauDe[$c['id']]) ? 'b' . (int) $bureauDe[$c['id']] : (isset($siteDe[$c['id']]) ? 's' . (int) $siteDe[$c['id']] : null),
        static fn (array $b) => !empty($b['bureau']) ? 'b' . (int) $b['bureau'] : 's' . (int) ($b['site'] ?? 0)];
}

/**
 * La journée assemblée (pure) : les commandes du jour avec leur tournée et leur arrêt, les tournées qui roulent avec
 * leurs arrêts et leurs bureaux sans commande, les totaux, et demain (les bureaux des tournées du lendemain : ont-ils
 * commandé ?). `$brut` : les commandes du panel (le jour et le lendemain) ; `$tournees` : toutes celles du magasin, avec
 * `bureaux` [{client, nom, consigne, ordre}] ; `$now` : l'instant, « AAAA-MM-JJ HH:MM ».
 * `$opt` (les tournées de TF Buddy, 03/12/2026) : `auto` false (une commande n'entre dans une tournée que si TF Buddy l'y a
 * mise : `$manuels`), `bureauDe` et `siteDe` (pcoCles), `aLivrer` [commande => true] (les commandes que TF Buddy livre :
 * sans tournée, elles sont à placer), `tourneesDemain` (les tournées du lendemain, s'il en a d'autres, fermetures comprises).
 */
function pcoJournee(array $brut, array $tournees, array $manuels, string $date, string $now, array $opt = []): array
{
    $auto = $opt['auto'] ?? true;
    $aLivrer = $opt['aLivrer'] ?? [];
    [$cleCmd, $cleArret] = pcoCles($opt);
    $auj = substr($now, 0, 10);
    $maintenant = $date === $auj ? substr($now, 11, 5) : null;
    $demain = date('Y-m-d', strtotime($date . ' 12:00:00 +1 day'));
    $jour = []; $lendemain = [];
    foreach ($brut as $c) {
        if (!is_array($c)) { continue; }
        $n = pcoNormaliser($c, $now);
        if ($n === null) { continue; }
        if (isset($aLivrer[$n['id']])) { $n['livraison'] = true; }
        if ($n['jour'] === $date) { $jour[] = $n; } elseif ($n['jour'] === $demain) { $lendemain[] = $n; }
    }
    usort($jour, static fn ($a, $b) => [$a['heure'], $a['id']] <=> [$b['heure'], $b['id']]);
    $avecClients = static fn ($t) => $t + ['clients' => $auto ? array_map(static fn ($b) => (int) $b['client'], $t['bureaux'] ?? []) : []];
    $roulent = array_values(array_map($avecClients, array_filter($tournees, static fn ($t) => pcoTourneeRoule($t, $date))));
    usort($roulent, static fn ($a, $b) => [$a['depart'], $a['id']] <=> [$b['depart'], $b['id']]);
    $aff = pcoAffecter($jour, $roulent, $manuels);

    // Chaque commande : sa tournée, et son arrêt (l'ordre des heures demandées : la liste est déjà triée par heure).
    $rang = [];
    foreach ($jour as $i => $c) {
        $a = $aff[$c['id']] ?? ['t' => null, 'mode' => null];
        $jour[$i]['tournee'] = $a['t']; $jour[$i]['mode'] = $a['mode'];
        $jour[$i]['arret'] = $a['t'] !== null ? ($rang[$a['t']] = ($rang[$a['t']] ?? 0) + 1) : null;
        // À placer : le panel dit « livraison » sans tournée, ou un bureau commande hors de ses tournées.
        $jour[$i]['sansTournee'] = $a['t'] === null && $a['mode'] !== 'manuel' && ($c['livraison'] || $a['mode'] === 'hors');
        if ($c['statut'] === 'remise' && ($a['t'] !== null || $c['livraison'])) { $jour[$i]['etatTexte'] = 'livrée'; }
    }
    $somme = static fn (array $L) => ['n' => count($L), 'ca' => round(array_sum(array_column($L, 'montant')), 2)];
    $tOut = [];
    foreach ($roulent as $t) {
        $L = array_values(array_filter($jour, static fn ($c) => $c['tournee'] === (int) $t['id']));
        $servis = array_map($cleCmd, $L);
        $bureaux = [];
        foreach ($t['bureaux'] ?? [] as $b) {
            $k = $cleArret($b);
            $cmd = null;
            foreach ($L as $c) { if ($cleCmd($c) === $k) { $cmd = $c['id']; break; } }
            $bureaux[] = ['client' => (int) $b['client'], 'nom' => (string) $b['nom'], 'consigne' => (string) ($b['consigne'] ?? ''), 'commande' => $cmd, 'servi' => in_array($k, $servis, true)]
                + (array_key_exists('bureau', $b) ? ['bureau' => $b['bureau'], 'site' => $b['site'] ?? null] : []);
        }
        $tOut[] = ['id' => (int) $t['id'], 'nom' => $t['nom'], 'depart' => $t['depart'], 'retour' => $t['retour'], 'livreur' => $t['livreur'],
            'vehicule' => $t['vehicule'], 'jours' => $t['jours'], 'etat' => pcoEtatTournee($t, $L, $date, $auj, $maintenant),
            'commandes' => array_map(static fn ($c) => $c['id'], $L), 'bureaux' => array_map(static fn ($b) => array_diff_key($b, ['servi' => 1]), $bureaux),
            'sansCommande' => count(array_filter($bureaux, static fn ($b) => $b['commande'] === null && !$b['servi'])), 'total' => $somme($L)]
            + (isset($t['couleur']) ? ['couleur' => $t['couleur']] : []);
    }
    $livrer = array_values(array_filter($jour, static fn ($c) => $c['tournee'] !== null || $c['sansTournee']));
    $retirer = array_values(array_filter($jour, static fn ($c) => $c['tournee'] === null && !$c['sansTournee']));
    $par = static fn (string $k) => array_values(array_filter($jour, static fn ($c) => $c['canal'] === $k));
    $totaux = ['total' => $somme($jour), 'webshop' => $somme($par('webshop')), 'comptoir' => $somme($par('comptoir')), 'bureau' => $somme($par('bureau')),
        'livrer' => $somme($livrer), 'retirer' => $somme($retirer),
        // « À préparer » : le calcul de la Préparation (cmdEtatAPreparer), le même nombre au rail (03/12/2026).
        'aPreparer' => cmdEtatAPreparer($jour),
        'sansTournee' => count(array_filter($jour, static fn ($c) => $c['sansTournee']))];

    // Demain : les bureaux des tournées qui roulent le lendemain, et ceux qui ont déjà commandé pour ce jour-là.
    $dem = null;
    if ($date === $auj) {
        $clientsDemain = array_flip(array_filter(array_map($cleCmd, $lendemain), 'is_string'));
        $tD = [];
        foreach (array_filter($opt['tourneesDemain'] ?? $tournees, static fn ($t) => pcoTourneeRoule($t, $demain)) as $t) {
            $B = array_map(static fn ($b) => ['client' => (int) $b['client'], 'nom' => (string) $b['nom'], 'commande' => isset($clientsDemain[$cleArret($b)])], $t['bureaux'] ?? []);
            if ($B !== []) { $tD[] = ['id' => (int) $t['id'], 'nom' => $t['nom'], 'depart' => $t['depart'], 'bureaux' => $B]; }
        }
        usort($tD, static fn ($a, $b) => strcmp($a['depart'], $b['depart']));
        $dem = ['date' => $demain, 'coupure' => PCO_COUPURE, 'ouvert' => $maintenant === null || $maintenant < PCO_COUPURE,
            'commandes' => $somme($lendemain), 'tournees' => $tD];
    }
    return ['date' => $date, 'maintenant' => $date === $auj ? $maintenant : null, 'commandes' => $jour, 'tournees' => $tOut,
        'totaux' => $totaux, 'demain' => $dem];
}

/**
 * Une période assemblée (pure) : la semaine ou le mois, jour par jour, par tournée et par bureau. `$brut` : les commandes
 * du panel de la période d'avant et de la période ; `$manuels` : [jour => [id commande => id tournée]] ; `$now` :
 * « AAAA-MM-JJ HH:MM ». Chaque jour se range comme la journée (pcoAffecter) : une tournée ne compte que les jours où elle
 * roule ; un bureau, ce sont les bureaux des tournées et les clients qui commandent par le canal bureau.
 * `$opt` : comme pcoJournee (`auto`, `bureauDe`, `siteDe`, `aLivrer`), et `roule` [jour => [tournée => true]] (les tournées
 * de TF Buddy qui roulent ce jour-là, fermetures comprises ; un jour absent : ses jours de la semaine), `noms` [clé => nom].
 */
function pcoPeriode(array $brut, array $tournees, array $manuels, string $du, string $au, string $now, array $opt = []): array
{
    $auto = $opt['auto'] ?? true;
    $aLivrer = $opt['aLivrer'] ?? [];
    [$cleCmd, $cleArret] = pcoCles($opt);
    $tf = isset($opt['bureauDe']);
    $roule = static fn (array $t, string $d) => pcoTourneeRoule($t, $d) && (!isset($opt['roule'][$d]) || isset($opt['roule'][$d][(int) $t['id']]));
    $n = (int) round((strtotime($au . ' 12:00:00') - strtotime($du . ' 12:00:00')) / 86400) + 1;
    $avDu = date('Y-m-d', strtotime($du . ' 12:00:00 -' . $n . ' days'));
    $vide = static fn () => ['n' => 0, 'ca' => 0.0];
    $ajoute = static function (array &$x, float $m): void { $x['n']++; $x['ca'] = round($x['ca'] + $m, 2); };
    $parJour = []; $avant = ['total' => $vide(), 'webshop' => $vide(), 'comptoir' => $vide(), 'bureau' => $vide()];
    foreach ($brut as $c) {
        if (!is_array($c)) { continue; }
        $x = pcoNormaliser($c, $now);
        if ($x === null) { continue; }
        if (isset($aLivrer[$x['id']])) { $x['livraison'] = true; }
        if ($x['jour'] >= $du && $x['jour'] <= $au) { $parJour[$x['jour']][] = $x; }
        elseif ($x['jour'] >= $avDu && $x['jour'] < $du) { $ajoute($avant['total'], $x['montant']); $ajoute($avant[$x['canal']], $x['montant']); }
    }
    $T = []; $B = [];
    foreach ($tournees as $t) {
        $T[(int) $t['id']] = ['id' => (int) $t['id'], 'nom' => $t['nom'], 'depart' => $t['depart'], 'retour' => $t['retour'], 'livreur' => $t['livreur'],
            'vehicule' => $t['vehicule'], 'jours' => $t['jours'], 'bureaux' => count($t['bureaux'] ?? []), 'roule' => 0, 'parJour' => [], 'total' => $vide()];
        foreach ($t['bureaux'] ?? [] as $b) {
            if ($tf && empty($b['bureau'])) { continue; }   // un arrêt sans bureau n'est pas un bureau
            $k = $cleArret($b);
            $B[$k] ??= ['client' => $tf ? (int) $b['bureau'] : (int) $b['client'], 'nom' => (string) $b['nom'], 'tournees' => [], 'parJour' => [], 'total' => $vide(), 'dernier' => null];
            $B[$k]['tournees'][] = (int) $t['id'];
        }
    }
    $jours = []; $tot = ['total' => $vide(), 'webshop' => $vide(), 'comptoir' => $vide(), 'bureau' => $vide(), 'livrer' => $vide(), 'retirer' => $vide()];
    $sansT = 0;
    for ($i = 0; $i < $n; $i++) {
        $d = date('Y-m-d', strtotime($du . ' 12:00:00 +' . $i . ' days'));
        $L = $parJour[$d] ?? [];
        usort($L, static fn ($a, $b) => [$a['heure'], $a['id']] <=> [$b['heure'], $b['id']]);
        $roulent = array_values(array_map(static fn ($t) => $t + ['clients' => $auto ? array_map(static fn ($b) => (int) $b['client'], $t['bureaux'] ?? []) : []],
            array_filter($tournees, static fn ($t) => $roule($t, $d))));
        foreach ($roulent as $t) { $T[(int) $t['id']]['roule']++; $T[(int) $t['id']]['parJour'][$d] = ['n' => 0, 'ca' => 0.0, 'servis' => 0]; }
        $aff = pcoAffecter($L, $roulent, $manuels[$d] ?? []);
        $j = ['date' => $d, 'total' => $vide(), 'webshop' => $vide(), 'comptoir' => $vide(), 'bureau' => $vide(), 'livrer' => $vide(), 'retirer' => $vide(), 'sansTournee' => 0];
        $servis = [];
        foreach ($L as $c) {
            $a = $aff[$c['id']] ?? ['t' => null, 'mode' => null];
            $sans = $a['t'] === null && $a['mode'] !== 'manuel' && ($c['livraison'] || $a['mode'] === 'hors');
            foreach (['total', $c['canal'], $a['t'] !== null || $sans ? 'livrer' : 'retirer'] as $k) { $ajoute($j[$k], $c['montant']); $ajoute($tot[$k], $c['montant']); }
            if ($sans) { $j['sansTournee']++; $sansT++; }
            if ($a['t'] !== null) {
                $ajoute($T[$a['t']]['total'], $c['montant']);
                $pj = &$T[$a['t']]['parJour'][$d]; $pj['n']++; $pj['ca'] = round($pj['ca'] + $c['montant'], 2); unset($pj);
                $servis[$a['t']][$cleCmd($c) ?? 'c0'] = true;
            }
            $k = $cleCmd($c);
            if ($k !== null && $k !== 'c0' && (isset($B[$k]) || $c['canal'] === 'bureau' || ($tf && $k[0] === 'b'))) {   // TF Buddy : livrée à un bureau
                $B[$k] ??= ['client' => (int) substr($k, 1), 'nom' => $opt['noms'][$k] ?? $c['client']['nom'], 'tournees' => [], 'parJour' => [], 'total' => $vide(), 'dernier' => null];
                $B[$k]['parJour'][$d] ??= $vide();
                $ajoute($B[$k]['parJour'][$d], $c['montant']); $ajoute($B[$k]['total'], $c['montant']);
                $B[$k]['dernier'] = $d;
            }
        }
        foreach ($servis as $t => $cl) { $T[$t]['parJour'][$d]['servis'] = count($cl); }
        $jours[] = $j;
    }
    $B = array_values($B);
    usort($B, static fn ($a, $b) => [-$a['total']['ca'], $a['nom']] <=> [-$b['total']['ca'], $b['nom']]);
    $T = array_values($T);
    usort($T, static fn ($a, $b) => [$a['depart'], $a['id']] <=> [$b['depart'], $b['id']]);
    return ['du' => $du, 'au' => $au, 'jours' => $jours, 'totaux' => $tot + ['sansTournee' => $sansT], 'avant' => ['du' => $avDu] + $avant,
        'tournees' => $T, 'bureaux' => $B, 'aujourdhui' => substr($now, 0, 10)];
}

/* ── Lectures et écritures ──────────────────────────────────────────────────────────────────────────────────── */

function pcoErreur(int $code, string $msg, array $plus = []): array { http_response_code($code); return ['error' => $msg] + $plus; }

function pcoShop(?array $b = null): int { return (int) (($b ?? $_GET)['shop'] ?? 0); }

/**
 * Les commandes du panel entre deux dates de retrait : [liste, lue ?, motif]. Un jour sans commande, le panel répond
 * 404 `NO_ORDERS_FOR_PICKUP_DATE` (mesuré le 24/11/2026 à Gosselies) : c'est une liste vide, pas une panne.
 */
function pcoLireCommandes(int $shop, string $du, string $au, int $timeout): array
{
    if (!PanelApi::configured()) { return [[], false, 'le compte du panel n’est pas configuré']; }
    $r = PanelApi::sondeGet('/shops/' . $shop . '/client-orders?date_from=' . $du . '&date_to=' . $au, $timeout);
    $code = (int) ($r['code'] ?? 0);
    if ($code === 200) { return [analyseListe($r['corps'] ?? null), true, null]; }
    if (pcoAucuneCommande($code, $r['corps'] ?? null)) { return [[], true, null]; }
    return [[], false, 'le panel ne rend pas les commandes (' . $code . ')'];
}

/** Le 404 du panel qui veut dire « aucune commande ce jour-là ». Fonction pure. */
function pcoAucuneCommande(int $code, mixed $corps): bool
{
    return $code === 404 && is_array($corps) && str_contains(strtoupper((string) ($corps['description'] ?? $corps['code'] ?? $corps['error'] ?? '')), 'NO_ORDERS');
}

/**
 * Les tournées de TF Buddy pour la journée (et le lendemain, si c'est aujourd'hui) ou pour une période : [tournées,
 * affectations [jour => [commande => tournée]], options de pcoJournee / pcoPeriode, état de la lecture]. Sans le compte
 * du magasin (ou si TF Buddy ne répond pas), aucune tournée : les commandes se montrent sans elles, avec le motif.
 */
function pcoTourneesTf(int $shop, array $jours): array
{
    if (!function_exists('livPourCommandes')) { return [[], [], ['auto' => false, 'bureauDe' => []], ['ok' => false, 'refus' => false, 'motif' => 'le module Livraison n’est pas chargé']]; }
    $tf = livPourCommandes($shop, $jours);
    $T = []; $manuels = []; $opt = ['auto' => false, 'bureauDe' => [], 'siteDe' => [], 'aLivrer' => [], 'roule' => [], 'noms' => [], 'candidatsDe' => []];
    foreach ($tf['parJour'] as $d => $J) {
        foreach ($J['tournees'] as $t) {
            $T[$t['id']] ??= $t;
            $opt['roule'][$d][$t['id']] = true;
            foreach ($t['bureaux'] as $b) { if (!empty($b['bureau'])) { $opt['noms']['b' . $b['bureau']] = $b['nom']; } }
        }
        $opt['roule'][$d] ??= [];
        $manuels[$d] = $J['manuels'];
        $opt['bureauDe'] += $J['bureauDe'];
        $opt['siteDe'] += $J['siteDe'];
        $opt['aLivrer'] += $J['aLivrer'];
        $opt['candidatsDe'] += $J['candidatsDe'] ?? [];
    }
    $T = array_values($T);
    usort($T, static fn ($a, $b) => [$a['depart'], $a['id']] <=> [$b['depart'], $b['id']]);
    $opt['parJour'] = array_map(static fn ($J) => $J['tournees'], $tf['parJour']);
    return [$T, $manuels, $opt, ['ok' => $tf['ok'], 'refus' => $tf['refus'], 'motif' => $tf['motif']]];
}

/** GET /dashboard/commandes/jour?shop=&date= — les commandes du jour, leurs canaux, les tournées de TF Buddy et demain. */
function ep_commandes_jour(): array
{
    $shop = pcoShop();
    if ($shop <= 0) { return pcoErreur(400, 'shop manquant'); }
    $now = cmdEtatMaintenant();
    $auj = substr($now, 0, 10);
    $date = (string) ($_GET['date'] ?? $auj);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $date = $auj; }
    $demain = date('Y-m-d', strtotime($date . ' 12:00:00 +1 day'));
    @set_time_limit(90);
    [, $manuels, $opt, $tfb] = pcoTourneesTf($shop, $date === $auj ? [$date, $demain] : [$date]);
    $tournees = $opt['parJour'][$date] ?? [];
    $opt['tourneesDemain'] = $opt['parJour'][$demain] ?? [];
    [$brut, $panel, $motif] = pcoLireCommandes($shop, $date, $demain, 25);
    $j = pcoJournee($brut, $tournees, $manuels[$date] ?? [], $date, $now, array_diff_key($opt, ['parJour' => 1, 'roule' => 1, 'noms' => 1, 'candidatsDe' => 1]));
    // Les bureaux possibles d'une commande que TF Buddy ne sait pas placer seul (04/12/2026, lot 4) : [commande => [{id, nom, sites}]].
    return ['shop' => $shop, 'panel' => $panel, 'motif' => $motif, 'coupure' => PCO_COUPURE, 'source' => 'tfbuddy', 'tfb' => $tfb]
        + $j + ['toutes' => $tournees, 'candidats' => (object) $opt['candidatsDe']];
}

/** GET /dashboard/commandes/periode?shop=&du=&au= — la semaine ou le mois : jour par jour, par tournée, par bureau, face à
 *  la période d'avant. Les tournées et les affectations de TF Buddy se lisent jour par jour. */
function ep_commandes_periode(): array
{
    $shop = pcoShop();
    if ($shop <= 0) { return pcoErreur(400, 'shop manquant'); }
    $du = (string) ($_GET['du'] ?? ''); $au = (string) ($_GET['au'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $du) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $au) || $au < $du) { return pcoErreur(422, 'du et au : AAAA-MM-JJ, au après du'); }
    $n = (int) round((strtotime($au . ' 12:00:00') - strtotime($du . ' 12:00:00')) / 86400) + 1;
    if ($n > PCO_PERIODE_MAX) { return pcoErreur(422, PCO_PERIODE_MAX . ' jours au plus'); }
    $avDu = date('Y-m-d', strtotime($du . ' 12:00:00 -' . $n . ' days'));
    @set_time_limit(180);
    $jours = [];
    for ($i = 0; $i < $n; $i++) { $jours[] = date('Y-m-d', strtotime($du . ' 12:00:00 +' . $i . ' days')); }
    [$tournees, $manuels, $opt, $tfb] = pcoTourneesTf($shop, $jours);
    [$brut, $panel, $motif] = pcoLireCommandes($shop, $avDu, $au, 40);
    return ['shop' => $shop, 'panel' => $panel, 'motif' => $motif, 'source' => 'tfbuddy', 'tfb' => $tfb]
        + pcoPeriode($brut, $tournees, $manuels, $du, $au, cmdEtatMaintenant(), array_diff_key($opt, ['parJour' => 1, 'candidatsDe' => 1])) + ['toutes' => $tournees];
}

function pcoJournal(int $shop, string $msg): void
{
    try { journalAdd('Magasin ' . $shop, 'Commandes', null, $msg); } catch (Throwable $e) { /* le journal ne bloque pas */ }
}

/** POST /dashboard/commandes/affecter {shop, commande, date, tournee, site?} — la tournée de TF Buddy d'une commande, ce
 *  jour-là ; 0 (ou null) la retire de sa tournée. */
function wr_commandes_affecter(): array
{
    $b = body(); $shop = pcoShop($b); $cmd = (int) ($b['commande'] ?? 0); $date = (string) ($b['date'] ?? '');
    if ($shop <= 0) { return pcoErreur(400, 'shop manquant'); }
    if ($cmd <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { return pcoErreur(422, 'commande et date (AAAA-MM-JJ)'); }
    if (!function_exists('livAffecter')) { return pcoErreur(503, 'le module Livraison n’est pas chargé'); }
    $t = (int) ($b['tournee'] ?? 0);
    $r = livAffecter($shop, $cmd, max(0, $t), $date, (int) ($b['site'] ?? 0));
    if (!empty($r['ok'])) { pcoJournal($shop, 'Commandes › commande n° ' . $cmd . ($t > 0 ? ' dans la tournée n° ' . $t : ' sans tournée') . ' (TF Buddy)'); }
    return $r;
}

/* ── Les livraisons de TF Buddy (24/11/2026, « le maximum sur TF Buddy ») ─────────────────────────────────────
 * TF Buddy a les tournées (`/panel/shops/{shop}/franchise/delivery-routes`), les bureaux et leurs horaires avec l'heure
 * limite (`…/delivery-hub`), l'heure limite de préparation (`…/preparation-settings`). Le cockpit les lit avec ses
 * comptes : celui du cockpit (PanelApi), puis le compte admin de l'ERP (ErpApi) s'il est refusé — comme Mon équipe. */

/** Un GET à TF Buddy : le compte du cockpit, puis l'admin de l'ERP sur un refus. [code, corps, compte]. */
function pcoTfGet(string $chemin): array
{
    // Le jeton du magasin d'abord (25/11/2026, tfb_magasin.php) : lui seul a le droit des routes /panel/shops/{s}/franchise/….
    if (function_exists('tfbmAppel') && ($m = tfbmAppel('GET', $chemin)) !== null && $m['code'] >= 200 && $m['code'] < 300) { return [$m['code'], $m['corps'], 'magasin']; }
    $r = class_exists('PanelApi') && PanelApi::configured() ? PanelApi::sondeGet($chemin, 25) : ['code' => 0, 'corps' => null];
    $code = (int) ($r['code'] ?? 0);
    if ($code >= 200 && $code < 300) { return [$code, $r['corps'] ?? null, 'cockpit']; }
    if (class_exists('ErpApi') && ErpApi::disponible()) {
        $e = ErpApi::sondeGet($chemin);
        $ce = (int) ($e['code'] ?? 0);
        if ($ce >= 200 && $ce < 300 || $code === 0) { return [$ce, $e['corps'] ?? null, 'admin']; }
        return [$code ?: $ce, $r['corps'] ?? $e['corps'] ?? null, 'cockpit puis admin (' . $ce . ')'];
    }
    return [$code, $r['corps'] ?? null, 'cockpit'];
}

/** Le résumé d'une réponse de TF Buddy (fonction pure) : les listes comptées, les noms des champs de leur premier
 *  élément (pas leurs valeurs), et les tournées et horaires à plat. Rien de nominatif d'un client. */
function pcoTfResume(mixed $c): array
{
    if (is_array($c) && isset($c['data']) && is_array($c['data']) && !array_is_list($c['data'])) { $c = $c['data']; }
    if (!is_array($c)) { return ['vide' => true]; }
    $out = ['champs' => [], 'nombres' => []];
    foreach ($c as $k => $v) {
        if (is_array($v) && array_is_list($v)) {
            $out['nombres'][$k] = count($v);
            $out['champs'][$k] = is_array($v[0] ?? null) ? array_keys($v[0]) : [];
        } elseif (!is_array($v)) { $out['valeurs'][$k] = is_string($v) && mb_strlen($v) > 80 ? mb_substr($v, 0, 80) . '…' : $v; }
    }
    $garde = static fn (array $x, array $cles) => array_intersect_key($x, array_flip($cles));
    if (is_array($c['routes'] ?? null)) {
        $out['tournees'] = array_map(static fn ($r) => is_array($r) ? $garde($r, ['id', 'name', 'short_name', 'vehicle', 'start_time', 'weekdays', 'driver', 'active', 'max_orders', 'max_offices', 'color']) + ['sites' => is_array($r['site_ids'] ?? null) ? count($r['site_ids']) : null] : [], array_slice($c['routes'], 0, 30));
    }
    if (is_array($c['schedules'] ?? null)) {
        $out['horaires'] = array_map(static fn ($r) => is_array($r) ? $garde($r, ['id', 'route_id', 'weekday', 'start_time', 'end_time', 'cutoff_time', 'cutoff_days_before', 'capacity']) : [], array_slice($c['schedules'], 0, 60));
    }
    foreach (['cutoff_time', 'timezone', 'configured', 'depot_address'] as $k) { if (isset($c[$k]) && !is_array($c[$k])) { $out['valeurs'][$k] = $c[$k]; } }
    return $out;
}

/** GET /dashboard/commandes/tfb?shop=&date= — les tournées de TF Buddy, leurs horaires et l'heure limite (lecture). */
function ep_commandes_tfb(): array
{
    $shop = pcoShop();
    if ($shop <= 0) { return pcoErreur(400, 'shop manquant'); }
    $date = (string) ($_GET['date'] ?? date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $date = date('Y-m-d'); }
    @set_time_limit(90);
    $out = ['shop' => $shop, 'date' => $date];
    foreach (['tournees' => '/panel/shops/' . $shop . '/franchise/delivery-routes?date=' . $date, 'bureaux' => '/panel/shops/' . $shop . '/franchise/delivery-hub',
        'preparation' => '/panel/shops/' . $shop . '/franchise/preparation-settings'] as $k => $chemin) {
        [$code, $corps, $compte] = pcoTfGet($chemin);
        $out[$k] = ['code' => $code, 'compte' => $compte] + ($code >= 200 && $code < 300 ? pcoTfResume($corps)
            : ['erreur' => is_array($corps) ? (string) ($corps['description'] ?? $corps['code'] ?? $corps['message'] ?? '') : '']);
    }
    return $out;
}

/** Les routes de la page Commandes : la journée, la semaine et le mois, la tournée de TF Buddy d'une commande. */
function pcoRoute(string $method, string $path): ?array
{
    if ($path !== '/dashboard/commandes' && !str_starts_with($path, '/dashboard/commandes/')) { return null; }
    if ($method === 'GET' && $path === '/dashboard/commandes/jour') { return ep_commandes_jour(); }
    if ($method === 'GET' && $path === '/dashboard/commandes/periode') { return ep_commandes_periode(); }
    if ($method === 'GET' && $path === '/dashboard/commandes/tfb') { return ep_commandes_tfb(); }
    if ($method === 'POST' && $path === '/dashboard/commandes/affecter') { return wr_commandes_affecter(); }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
