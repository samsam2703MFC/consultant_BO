<?php
declare(strict_types=1);

/**
 * Paramètres › Mails et automatisations › EXPORT DES VENTES DU JOUR (16/12/2026 ; un franchisé : « recevoir chaque jour,
 * par e-mail, un export complet de l'analyse des ventes de la journée : mouvements et transactions, par clients,
 * vendeuse, heure, produit et en euros » ; maquette docs/maquettes/export-ventes-jour validée par Sam : « Valider et
 * coder » ; plan docs/superpowers/plans/2026-12-16-export-ventes-jour.md).
 *
 * Chaque matin, à l'heure choisie (05:00 à 08:00, 06:00 par défaut), la journée de la veille part en Excel, depuis la
 * boîte du magasin, aux adresses que le magasin a mises (« Moi », « Mon associé »… dix au plus). Huit onglets : Résumé,
 * Tickets, Lignes, Par vendeuse, Par heure, Par produit, Par client, Mouvements de caisse ; en option, le CSV des lignes.
 *
 * Les règles :
 *   - tout se lit par l'API de TF Buddy (les tickets du jour et leurs lignes, le personnel, le catalogue, les corrections
 *     du jour, le rapport de caisse) ; rien n'est gardé, ni les tickets ni le fichier ;
 *   - un client : son nom et son numéro, jamais son e-mail ni son téléphone ;
 *   - une seule fois par jour (le journal de la boîte, clé `export_ventes:AAAA-MM-JJ`) ; un jour sans ticket : rien ne
 *     part, le journal dit « aucune vente » ; TF Buddy muet : l'horloge réessaie au passage suivant, jusqu'à midi ; à
 *     11:30 et après, l'échec est écrit au journal, une fois ;
 *   - le total des tickets est rapproché du rapport de caisse (Z) : l'e-mail et le Résumé disent l'écart ou que le Z ne se
 *     lit pas ; le fichier part quand même ;
 *   - un ticket dont les lignes ne se lisent pas garde son montant (liste des tickets) : le Résumé le compte.
 *   - les retraits et versements d'espèces ne sont pas dedans : TF Buddy ne les rend pas en lecture (c'est écrit).
 *
 * Le verrou est celui des automatisations : ses routes sont celles de la boîte (boîte reliée ET ouverte sur l'appareil).
 *   GET  /dashboard/boite/export-ventes?shop=                   le réglage, l'aperçu de l'e-mail de ce matin, le journal
 *   POST /dashboard/boite/export-ventes {shop, actif?, heure?, format?, action?: ajouter|retirer, nom?, adresse?}
 *   POST /dashboard/boite/export-ventes/essai {shop, jour?}      le fichier d'un jour, à la boîte du magasin
 *   GET  /dashboard/boite/export-ventes/fichier?shop=&jour=&format=xlsx|csv   le fichier d'un jour, téléchargé
 * Le même fichier, sans le verrou de la boîte, dans Les chiffres › Rapports › Jour (16/12/2026, point 4 de la maquette,
 * docs/maquettes/rapports-jour-export, Sam : « Coder avec les recos ») : GET /dashboard/rapports/document?type=jour-export
 * &date= (rapports_tfb.php), un jour passé seulement, l'Excel seul (evjTelecharger, evjNomMagasin).
 * L'horloge : amCron (bin/boite_cron.sh, toutes les 10 minutes) appelle evjTourner.
 *
 * Tests : php panel/bin/tests_export_ventes.php (sans base ni réseau).
 */

require_once __DIR__ . '/xlsx.php';

const EVJ_AUTO = 'export_ventes';
const EVJ_DEFAUT = ['actif' => false, 'heure' => '06:00', 'format' => 'xlsx', 'destinataires' => []];
const EVJ_HEURES = ['05:00', '06:00', '07:00', '08:00'];
const EVJ_FORMATS = ['xlsx' => 'Excel', 'xlsx_csv' => 'Excel + CSV des lignes'];
const EVJ_DEST_MAX = 10;
const EVJ_FIN = '12:00';            // après midi, l'export de la veille ne part plus
const EVJ_ECHEC = '11:30';          // TF Buddy encore muet à cette heure : l'échec est écrit au journal
const EVJ_PAR_PASSAGE = 2;          // exports construits au plus par passage de l'horloge (les lignes : un appel par ticket)
const EVJ_JOURS_MAX = 400;          // un fichier téléchargé : pas plus vieux
const EVJ_ONGLETS = ['Résumé', 'Tickets', 'Lignes', 'Par vendeuse', 'Par heure', 'Par produit', 'Par client', 'Mouvements de caisse'];
const EVJ_ESPECES = 'Retraits et versements d’espèces : TF Buddy ne les rend pas en lecture, ils ne sont pas dans ce fichier.';

/* --- ce qui ne dépend de rien (testé) ------------------------------------------------------------------------------ */

function evjR2(?float $x): ?float { return $x === null ? null : round($x, 2); }

/** « 2 056,84 € » */
function evjEur(?float $x): string
{
    return $x === null ? '—' : str_replace('-', '−', number_format($x, 2, ',', "\u{202F}")) . ' €';
}

/** « +4,3 % », « −2,0 % » */
function evjPct(float $x): string
{
    return ($x >= 0 ? '+' : '−') . number_format(abs($x) * 100, 1, ',', '') . ' %';
}

/** « mardi 15 décembre » (amJourLong si chargé). */
function evjJourLib(string $jour, bool $annee = false): string
{
    if (function_exists('amJourLong')) { $s = amJourLong($jour); }
    else { $s = $jour; }
    return $annee ? $s . ' ' . substr($jour, 0, 4) : $s;
}

/** Le jour d'avant, d'une semaine avant… : « AAAA-MM-JJ ». */
function evjDecale(string $jour, int $jours): string
{
    return (new DateTimeImmutable($jour . ' 12:00:00'))->modify(($jours >= 0 ? '+' : '') . $jours . ' day')->format('Y-m-d');
}

/** Le nom du fichier : « Ventes-Gosselies-2026-12-15.xlsx ». Le nom court du magasin, en lettres simples. */
function evjNomFichier(string $magasin, string $jour, string $ext): string
{
    $m = trim((string) preg_replace('/^\s*L[\'’]\s*Atelier\s+By\s*/iu', '', $magasin));
    $a = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $m) : $m;
    $a = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $a), '-');
    return 'Ventes-' . ($a !== '' ? mb_substr($a, 0, 40) : 'magasin') . '-' . $jour . '.' . $ext;
}

/** Une ligne d'un ticket (`/transactions/{id}?include=products`) avec son produit, son taux et son hors TVA. */
function evjLigne(array $p, array $catalogue): array
{
    $l = function_exists('caiLigne') ? caiLigne($p) : ['nom' => (string) ($p['product_name'] ?? ''), 'q' => (float) ($p['quantity'] ?? 0),
        'pu' => round((float) ($p['unit_gross_price'] ?? 0), 2), 'remise' => round((float) ($p['item_discount_value'] ?? 0), 2),
        'total' => round((float) ($p['total_gross_value_after_discount'] ?? 0), 2)];
    $pid = (int) ($p['id_product'] ?? $p['product_id'] ?? 0);
    $t = is_numeric($p['item_tax_perc'] ?? null) ? (float) $p['item_tax_perc'] : ($catalogue[$pid]['tva'] ?? null);
    if ($t !== null && ($t < 0 || $t > 30)) { $t = null; }
    return $l + ['pid' => $pid, 'tva' => $t, 'ht' => $t !== null ? $l['total'] / (1 + $t / 100) : null];
}

/** Le libellé d'un paiement, avec une majuscule (« Carte », « Différé »). */
function evjPaiementLib(string $p): string
{
    return $p === '' ? '—' : mb_strtoupper(mb_substr($p, 0, 1)) . mb_substr($p, 1);
}

/**
 * Les ventes d'un jour, calculées. $in :
 *   jour, tickets (la liste brute de `/shops/{s}/transactions?date=`), details (id du ticket → ticket brut avec `products`),
 *   employes (id → nom), catalogue (adPrixCatalogue : pid → {ttc, ht, cout, tva}), categories (pid → catégorie),
 *   groupes (catégorie → famille), corrections (la liste brute de `/sales-corrections`), z (?float, le rapport de
 *   caisse), caJ7 (?float), ticketsJ7 (?int).
 * Rend tickets, lignes, parVendeuse, parHeure, parProduit, parClient, paiements, corrections, resume.
 */
function evjDonnees(array $in): array
{
    $jour = (string) ($in['jour'] ?? '');
    $D = (array) ($in['details'] ?? []);
    $E = (array) ($in['employes'] ?? []);
    $K = (array) ($in['catalogue'] ?? []);
    $cat = (array) ($in['categories'] ?? []);
    $grp = (array) ($in['groupes'] ?? []);
    $T = [];
    foreach ((array) ($in['tickets'] ?? []) as $t) {
        if (!is_array($t)) { continue; }
        $x = caiTicket($t);
        if ($x['id'] > 0) { $T[] = $x; }
    }
    $T = caiRanger($T);
    $tickets = []; $lignes = []; $sansDetail = 0; $parTaux = [];
    foreach ($T as $t) {
        $vend = $t['employe'] !== null ? (trim((string) ($E[$t['employe']] ?? '')) ?: 'Vendeur n° ' . $t['employe']) : '—';
        $cl = $t['client'];
        $type = $cl === null ? 'Comptoir' : ($cl['pro'] ? 'Entreprise' : 'Particulier');
        $det = is_array($D[$t['id']] ?? null) ? $D[$t['id']] : null;
        $P = $det !== null ? achListe($det['products'] ?? []) : [];
        $art = null; $ht = null;
        if ($det !== null && $P !== []) {
            $art = 0.0; $ht = 0.0; $htSur = true;
            foreach ($P as $p) {
                $l = evjLigne($p, $K);
                $c = $cat[$l['pid']] ?? 'Sans catégorie';
                $fam = explode(' · ', (string) ($grp[$c] ?? 'Autres'))[0];
                $art += $l['q'];
                if ($l['ht'] === null) { $htSur = false; } else { $ht += $l['ht']; }
                if ($l['tva'] !== null) { $k = (string) $l['tva']; $parTaux[$k] = [($parTaux[$k][0] ?? 0.0) + $l['ht'], ($parTaux[$k][1] ?? 0.0) + $l['total'] - $l['ht']]; }
                $lignes[] = ['ticket' => $t['cle'] !== '' ? $t['cle'] : (string) $t['id'], 'h' => $t['h'], 'vend' => $vend, 'client' => $cl['nom'] ?? 'Comptoir',
                    'nClient' => $cl['id'] ?? null, 'famille' => $fam, 'cat' => (string) $c, 'nom' => $l['nom'], 'pid' => $l['pid'], 'q' => $l['q'], 'pu' => $l['pu'],
                    'remise' => $l['remise'], 'ttc' => $l['total'], 'tva' => $l['tva'], 'ht' => $l['ht']];
            }
            if (!$htSur) { $ht = null; }
        } else {
            $sansDetail++;
        }
        $tickets[] = ['n' => $t['n'], 'id' => $t['id'], 'cle' => $t['cle'] !== '' ? $t['cle'] : (string) $t['id'], 'h' => $t['h'],
            'caisse' => $t['caisse'] !== null ? 'Caisse n° ' . $t['caisse'] : '—', 'vend' => $vend, 'client' => $cl['nom'] ?? 'Comptoir', 'nClient' => $cl['id'] ?? null,
            'type' => $type, 'paiement' => evjPaiementLib($t['paiement']), 'articles' => $art, 'remise' => $t['remise'], 'ttc' => $t['total'], 'ht' => $ht,
            'tva' => $ht !== null ? $t['total'] - $ht : null];
    }
    $N = count($tickets);
    $ca = array_sum(array_column($tickets, 'ttc'));
    $htConnu = array_sum(array_map(static fn ($t) => (float) ($t['ht'] ?? 0), $tickets));
    $htComplet = $N > 0 && !in_array(null, array_column($tickets, 'ht'), true);
    $articles = array_sum(array_map(static fn ($t) => (float) ($t['articles'] ?? 0), $tickets));
    $part = static fn (float $v) => $ca > 0 ? $v / $ca : null;

    // Par vendeuse.
    $pv = [];
    foreach ($tickets as $t) {
        $v = &$pv[$t['vend']];
        $v ??= ['n' => 0, 'a' => 0.0, 'ttc' => 0.0, 'ht' => 0.0, 'htSur' => true, 'de' => $t['h'], 'a2' => $t['h']];
        $v['n']++; $v['a'] += (float) ($t['articles'] ?? 0); $v['ttc'] += $t['ttc'];
        if ($t['ht'] === null) { $v['htSur'] = false; } else { $v['ht'] += $t['ht']; }
        $v['de'] = min($v['de'], $t['h']); $v['a2'] = max($v['a2'], $t['h']);
        unset($v);
    }
    $parVendeuse = [];
    foreach ($pv as $nom => $v) {
        $parVendeuse[] = ['nom' => (string) $nom, 'tickets' => $v['n'], 'articles' => $v['a'], 'ttc' => $v['ttc'], 'ht' => $v['htSur'] ? $v['ht'] : null,
            'panier' => $v['ttc'] / $v['n'], 'part' => $part($v['ttc']), 'de' => $v['de'], 'a' => $v['a2']];
    }
    usort($parVendeuse, static fn ($a, $b) => $b['ttc'] <=> $a['ttc'] ?: strcmp($a['nom'], $b['nom']));

    // Par heure.
    $ph = [];
    foreach ($tickets as $t) { $h = substr($t['h'], 0, 2); if ($h === '') { $h = '??'; } $ph[$h][0] = ($ph[$h][0] ?? 0) + 1; $ph[$h][1] = ($ph[$h][1] ?? 0.0) + $t['ttc']; }
    ksort($ph);
    $parHeure = [];
    foreach ($ph as $h => [$n, $v]) {
        $parHeure[] = ['h' => (string) $h, 'lib' => is_numeric($h) ? sprintf('%02d:00 – %02d:00', (int) $h, ((int) $h + 1) % 24) : 'heure inconnue',
            'tickets' => $n, 'ttc' => $v, 'panier' => $v / $n, 'part' => $part($v)];
    }
    $forte = null;
    foreach ($parHeure as $x) { if (is_numeric($x['h']) && ($forte === null || $x['ttc'] > $forte['ttc'])) { $forte = $x; } }

    // Par produit : famille › catégorie › produit, le coût de la recette par daMarge (la règle de l'Analyse).
    $pp = [];
    foreach ($lignes as $l) {
        $k = $l['pid'] > 0 ? 'p' . $l['pid'] : 'n' . $l['nom'];
        $x = &$pp[$k];
        $x ??= ['famille' => $l['famille'], 'cat' => $l['cat'], 'nom' => $l['nom'], 'pid' => $l['pid'], 'q' => 0.0, 'ttc' => 0.0, 'ht' => 0.0, 'htSur' => true, 'tva' => $l['tva']];
        $x['q'] += $l['q']; $x['ttc'] += $l['ttc'];
        if ($l['ht'] === null) { $x['htSur'] = false; } else { $x['ht'] += $l['ht']; }
        unset($x);
    }
    $parProduit = [];
    foreach ($pp as $x) {
        $cout = null;
        if ($x['q'] > 0 && function_exists('daMarge') && $x['pid'] > 0 && isset($K[$x['pid']])) {
            [$caHt, $marge] = daMarge($x['q'], $x['ttc'], $K[$x['pid']], $x['tva']);
            if ($marge !== null && $caHt !== null) { $cout = $caHt - $marge; }
        }
        $ht = $x['htSur'] ? $x['ht'] : null;
        $parProduit[] = ['famille' => $x['famille'], 'cat' => $x['cat'], 'nom' => $x['nom'], 'q' => $x['q'], 'ttc' => $x['ttc'], 'ht' => $ht, 'cout' => $cout,
            'marge' => $cout !== null && $ht !== null ? $ht - $cout : null, 'fc' => $cout !== null && $ht !== null && $ht > 0 ? $cout / $ht : null, 'part' => $part($x['ttc'])];
    }
    usort($parProduit, static fn ($a, $b) => [$a['famille'], $a['cat']] <=> [$b['famille'], $b['cat']] ?: $b['ttc'] <=> $a['ttc'] ?: strcmp($a['nom'], $b['nom']));

    // Par client : les entreprises, puis les particuliers reconnus, puis le comptoir.
    $pc = [];
    foreach ($tickets as $t) {
        $k = $t['nClient'] !== null ? 'c' . $t['nClient'] : 'comptoir';
        $x = &$pc[$k];
        $x ??= ['nom' => $t['nClient'] !== null ? $t['client'] : 'Comptoir (client non reconnu)', 'n' => $t['nClient'], 'type' => $t['type'], 'tickets' => 0, 'ttc' => 0.0, 'dernier' => ''];
        $x['tickets']++; $x['ttc'] += $t['ttc']; $x['dernier'] = max($x['dernier'], $t['h']);
        unset($x);
    }
    $parClient = array_map(static fn ($x) => $x + ['panier' => $x['ttc'] / $x['tickets']], array_values($pc));
    $ordre = ['Entreprise' => 0, 'Particulier' => 1, 'Comptoir' => 2];
    usort($parClient, static fn ($a, $b) => ($ordre[$a['type']] ?? 3) <=> ($ordre[$b['type']] ?? 3) ?: $b['ttc'] <=> $a['ttc'] ?: strcmp($a['nom'], $b['nom']));

    // Les mouvements : par moyen de paiement.
    $pm = [];
    foreach ($tickets as $t) { $pm[$t['paiement']][0] = ($pm[$t['paiement']][0] ?? 0) + 1; $pm[$t['paiement']][1] = ($pm[$t['paiement']][1] ?? 0.0) + $t['ttc']; }
    $paiements = [];
    foreach ($pm as $k => [$n, $v]) { $paiements[] = ['nom' => (string) $k, 'tickets' => $n, 'montant' => $v, 'part' => $part($v)]; }
    usort($paiements, static fn ($a, $b) => $b['montant'] <=> $a['montant']);

    // Les corrections de vente faites ce jour-là (réglées ; une annulée ne rend rien).
    $corrections = [];
    foreach ((array) ($in['corrections'] ?? []) as $c) {
        if (!is_array($c)) { continue; }
        $x = caiCorrection($c);
        if ($x['id'] <= 0 || $x['statut'] !== 'reglee' || ($jour !== '' && substr($x['le'], 0, 10) !== $jour)) { continue; }
        $corrections[] = ['h' => substr($x['le'], 11, 5), 'ticket' => $x['ticket'], 'motif' => mb_substr(trim(strip_tags((string) ($c['reason'] ?? $c['correction_reason'] ?? ''))), 0, 120),
            'rendu' => evjPaiementLib($x['rendu'] === '—' ? '' : $x['rendu']), 'montant' => $x['montant']];
    }
    usort($corrections, static fn ($a, $b) => strcmp($a['h'], $b['h']));

    // Le rapport de caisse (Z) : le total des tickets lui est rapproché.
    $z = is_numeric($in['z'] ?? null) ? round((float) $in['z'], 2) : null;
    $ecart = $z !== null ? round($ca - $z, 2) : null;
    $caJ7 = is_numeric($in['caJ7'] ?? null) ? (float) $in['caJ7'] : null;
    ksort($parTaux, SORT_NUMERIC);
    $resume = [
        'jour' => $jour, 'ca' => round($ca, 2), 'ht' => $htComplet ? round($htConnu, 2) : null, 'htConnu' => round($htConnu, 2),
        'tva' => array_map(static fn ($k, $v) => ['taux' => (float) $k, 'ht' => round($v[0], 2), 'tva' => round($v[1], 2)], array_keys($parTaux), array_values($parTaux)),
        'tickets' => $N, 'panier' => $N > 0 ? round($ca / $N, 2) : null, 'articles' => $articles, 'remises' => round(array_sum(array_column($tickets, 'remise')), 2),
        'corrections' => round(array_sum(array_column($corrections, 'montant')), 2), 'nCorrections' => count($corrections),
        'sansDetail' => $sansDetail, 'z' => $z, 'ecart' => $ecart, 'rapproche' => $ecart !== null && abs($ecart) < 0.01,
        'caJ7' => $caJ7 !== null ? round($caJ7, 2) : null, 'ticketsJ7' => is_numeric($in['ticketsJ7'] ?? null) ? (int) $in['ticketsJ7'] : null,
        'evolution' => $caJ7 !== null && $caJ7 > 0 ? round($ca / $caJ7 - 1, 4) : null,
        'heureForte' => $forte !== null ? $forte['lib'] : null,
        'premiere' => $tickets[0]['h'] ?? null, 'derniere' => $tickets[$N - 1]['h'] ?? null,
    ];
    return compact('tickets', 'lignes', 'parVendeuse', 'parHeure', 'parProduit', 'parClient', 'paiements', 'corrections', 'resume');
}

/** Ce que le contrôle au Z dit, en une phrase (Résumé, e-mail). */
function evjZPhrase(array $r): string
{
    if ($r['z'] === null) { return 'Le rapport de caisse du jour ne se lit pas : les chiffres sont ceux des tickets.'; }
    if ($r['rapproche']) { return 'Rapproché du rapport de caisse du jour.'; }
    return 'Écart avec le rapport de caisse du jour : ' . evjEur($r['ecart']) . ' (tickets ' . evjEur($r['ca']) . ', rapport ' . evjEur($r['z']) . ').';
}

/** Les huit feuilles du classeur, dans l'ordre de la maquette. $magasin : « L’Atelier By Gosselies ». */
function evjFeuilles(array $d, string $magasin): array
{
    $r = $d['resume'];
    $lib = evjJourLib($r['jour'], true);
    $titre = static fn (string $o) => $magasin . ' · ' . $lib . ' · ' . $o;
    $j7 = evjJourLib(evjDecale($r['jour'], -7));
    $R = static fn ($x) => evjR2($x);
    $nt = $r['tickets'];
    $res = [
        ['Chiffre d’affaires TTC', ['v' => $r['ca'], 'f' => 'eur'], $r['evolution'] !== null ? evjPct($r['evolution']) . ' face au ' . $j7 . ' (' . evjEur($r['caJ7']) . ')' : ''],
        ['Chiffre d’affaires HT', ['v' => $r['ht'] ?? $r['htConnu'], 'f' => 'eur'], $r['ht'] === null ? 'sur les tickets dont les articles se lisent' : ''],
    ];
    foreach ($r['tva'] as $t) { $res[] = ['TVA ' . str_replace('.', ',', (string) (0 + $t['taux'])) . ' %', ['v' => $t['tva'], 'f' => 'eur'], 'sur ' . evjEur($t['ht']) . ' HT']; }
    $res[] = ['Tickets', ['v' => $nt, 'f' => 'int'], $r['ticketsJ7'] !== null ? sprintf('%+d', $nt - $r['ticketsJ7']) . ' face au ' . $j7 : ''];
    $res[] = ['Panier moyen TTC', ['v' => $r['panier'], 'f' => 'eur'], ''];
    $res[] = ['Articles vendus', ['v' => $r['articles'], 'f' => 'int'], ''];
    $res[] = ['Remises accordées', ['v' => $r['remises'], 'f' => 'eur'], ''];
    $res[] = ['Corrections de vente', ['v' => $r['corrections'], 'f' => 'eur'], $r['nCorrections'] . ' correction' . ($r['nCorrections'] > 1 ? 's' : '') . ', détail dans « Mouvements de caisse »'];
    $res[] = ['Heure la plus forte', $r['heureForte'] ?? '—', ''];
    $res[] = ['Contrôle', $r['z'] === null ? 'rapport de caisse illisible' : ($r['rapproche'] ? 'rapproché du rapport de caisse (Z)' : 'écart de ' . evjEur($r['ecart'])), evjZPhrase($r)];
    if ($r['sansDetail'] > 0) { $res[] = ['Tickets sans détail', ['v' => $r['sansDetail'], 'f' => 'int'], 'leurs articles ne se lisent pas : leur montant est compté, pas leurs articles']; }

    $T = $d['tickets'];
    $L = $d['lignes'];
    $tot = static fn (array $X, string $k) => array_sum(array_map(static fn ($x) => (float) ($x[$k] ?? 0), $X));
    $htTot = $r['ht'] ?? null;
    $feuilles = [];
    $feuilles[] = ['nom' => 'Résumé', 'titre' => $titre('Résumé'), 'note' => 'Les montants en euros. Les tickets du jour, lus dans TF Buddy.',
        'entetes' => ['Mesure', 'Valeur', 'Commentaire'], 'lignes' => $res, 'formats' => [], 'largeurs' => [30, 34, 70], 'filtre' => false];
    $feuilles[] = ['nom' => 'Tickets', 'titre' => $titre('Tickets'), 'note' => 'Une ligne par ticket. Le client : nom et numéro seulement (ni e-mail ni téléphone).',
        'entetes' => ['N° ticket', 'Heure', 'Caisse', 'Vendeuse', 'Client', 'N° client', 'Type', 'Paiement', 'Articles', 'Remise', 'Total TTC', 'Total HT', 'TVA'],
        'lignes' => array_map(static fn ($t) => [$t['cle'], $t['h'], $t['caisse'], $t['vend'], $t['client'], $t['nClient'], $t['type'], $t['paiement'], $t['articles'],
            $R($t['remise']), $R($t['ttc']), $R($t['ht']), $R($t['tva'])], $T),
        'formats' => ['txt', 'txt', 'txt', 'txt', 'txt', 'txt', 'txt', 'txt', 'txt', 'eur', 'eur', 'eur', 'eur'], 'largeurs' => [12, 7, 12, 16, 24, 9, 11, 14, 8, 10, 11, 11, 10],
        'total' => ['Total', null, null, null, null, null, null, null, $tot($T, 'articles'), $R($r['remises']), $R($r['ca']), $R($htTot), $htTot !== null ? $R($r['ca'] - $htTot) : null]];
    $feuilles[] = ['nom' => 'Lignes', 'titre' => $titre('Lignes'), 'note' => 'Une ligne par article vendu : de quoi tout recompter (tableau croisé dynamique).',
        'entetes' => ['N° ticket', 'Heure', 'Vendeuse', 'Client', 'Famille', 'Catégorie', 'Produit', 'Quantité', 'PU TTC', 'Remise', 'Total TTC', 'TVA %', 'Total HT'],
        'lignes' => array_map(static fn ($l) => [$l['ticket'], $l['h'], $l['vend'], $l['client'], $l['famille'], $l['cat'], $l['nom'], $l['q'], $R($l['pu']), $R($l['remise']),
            $R($l['ttc']), $l['tva'] !== null ? $l['tva'] / 100 : null, $R($l['ht'])], $L),
        'formats' => ['txt', 'txt', 'txt', 'txt', 'txt', 'txt', 'txt', 'txt', 'eur', 'eur', 'eur', 'pct0', 'eur'], 'largeurs' => [12, 7, 16, 24, 13, 22, 30, 9, 9, 9, 11, 7, 11],
        'total' => ['Total', null, null, null, null, null, null, $tot($L, 'q'), null, $R($tot($L, 'remise')), $R($tot($L, 'ttc')), null, $R($tot($L, 'ht'))]];
    $feuilles[] = ['nom' => 'Par vendeuse', 'titre' => $titre('Par vendeuse'), 'note' => 'La vendeuse qui a encaissé le ticket.',
        'entetes' => ['Vendeuse', 'Tickets', 'Articles', 'CA TTC', 'CA HT', 'Panier moyen', 'Part du CA', 'Première vente', 'Dernière vente'],
        'lignes' => array_map(static fn ($v) => [$v['nom'], $v['tickets'], $v['articles'], $R($v['ttc']), $R($v['ht']), $R($v['panier']), $v['part'], $v['de'], $v['a']], $d['parVendeuse']),
        'formats' => ['txt', 'int', 'txt', 'eur', 'eur', 'eur', 'pct', 'txt', 'txt'], 'largeurs' => [20, 9, 9, 12, 12, 13, 11, 14, 14],
        'total' => ['Total', $nt, $tot($T, 'articles'), $R($r['ca']), $R($htTot), $R($r['panier']), $nt > 0 ? 1 : null, $r['premiere'], $r['derniere']]];
    $feuilles[] = ['nom' => 'Par heure', 'titre' => $titre('Par heure'), 'note' => 'L’heure du ticket.',
        'entetes' => ['Heure', 'Tickets', 'CA TTC', 'Panier moyen', 'Part du CA'],
        'lignes' => array_map(static fn ($h) => [$h['lib'], $h['tickets'], $R($h['ttc']), $R($h['panier']), $h['part']], $d['parHeure']),
        'formats' => ['txt', 'int', 'eur', 'eur', 'pct'], 'largeurs' => [16, 9, 12, 13, 11],
        'total' => ['Total', $nt, $R($r['ca']), $R($r['panier']), $nt > 0 ? 1 : null]];
    $P = $d['parProduit'];
    $coutT = array_sum(array_map(static fn ($x) => (float) ($x['cout'] ?? 0), array_filter($P, static fn ($x) => $x['cout'] !== null && $x['ht'] !== null)));
    $htAvecCout = array_sum(array_map(static fn ($x) => (float) $x['ht'], array_filter($P, static fn ($x) => $x['cout'] !== null && $x['ht'] !== null)));
    $feuilles[] = ['nom' => 'Par produit', 'titre' => $titre('Par produit'),
        'note' => 'Coût matière : le coût de la recette dans TF Buddy. Food cost = coût matière ÷ CA HT. Une case vide : le coût de la recette manque ou est à vérifier.',
        'entetes' => ['Famille', 'Catégorie', 'Produit', 'Quantité', 'CA TTC', 'CA HT', 'Coût matière', 'Marge brute', 'Food cost', 'Part du CA'],
        'lignes' => array_map(static fn ($x) => [$x['famille'], $x['cat'], $x['nom'], $x['q'], $R($x['ttc']), $R($x['ht']), $R($x['cout']), $R($x['marge']), $x['fc'], $x['part']], $P),
        'formats' => ['txt', 'txt', 'txt', 'txt', 'eur', 'eur', 'eur', 'eur', 'pct', 'pct'], 'largeurs' => [13, 24, 30, 9, 11, 11, 12, 12, 10, 10],
        'total' => ['Total', null, null, $tot($P, 'q'), $R($tot($P, 'ttc')), $R($tot($P, 'ht')), $R($coutT), $R($htAvecCout - $coutT), $htAvecCout > 0 ? $coutT / $htAvecCout : null, $P ? 1 : null]];
    $feuilles[] = ['nom' => 'Par client', 'titre' => $titre('Par client'), 'note' => 'Les entreprises (clients pro) d’abord, puis les particuliers reconnus par la caisse, puis le comptoir.',
        'entetes' => ['Client', 'N° client', 'Type', 'Tickets', 'CA TTC', 'Panier moyen', 'Dernier passage'],
        'lignes' => array_map(static fn ($c) => [$c['nom'], $c['n'], $c['type'], $c['tickets'], $R($c['ttc']), $R($c['panier']), $c['dernier']], $d['parClient']),
        'formats' => ['txt', 'txt', 'txt', 'int', 'eur', 'eur', 'txt'], 'largeurs' => [30, 10, 12, 9, 12, 13, 15],
        'total' => ['Total', null, null, $nt, $R($r['ca']), $R($r['panier']), null]];
    $apres = [['t' => 'vide'], ['t' => 'sec', 'v' => ['Corrections de vente']], ['t' => 'ent', 'v' => ['Heure', 'N° ticket', 'Motif', 'Remboursé en', 'Montant']]];
    foreach ($d['corrections'] as $c) { $apres[] = ['t' => 'lig', 'v' => [$c['h'], $c['ticket'], $c['motif'], $c['rendu'], $R($c['montant'])], 'f' => ['txt', 'txt', 'txt', 'txt', 'eur']]; }
    if ($d['corrections'] === []) { $apres[] = ['t' => 'lig', 'v' => ['Aucune correction de vente ce jour-là.']]; }
    $apres[] = ['t' => 'vide'];
    $apres[] = ['t' => 'note', 'v' => [EVJ_ESPECES], 'fus' => 5];
    $feuilles[] = ['nom' => 'Mouvements de caisse', 'titre' => $titre('Mouvements de caisse'), 'note' => 'Les encaissements du jour par moyen de paiement.',
        'entetes' => ['Moyen de paiement', 'Tickets', 'Montant', 'Part'],
        'lignes' => array_map(static fn ($p) => [$p['nom'], $p['tickets'], $R($p['montant']), $p['part']], $d['paiements']),
        'formats' => ['txt', 'int', 'eur', 'pct'], 'largeurs' => [24, 12, 30, 14, 14],
        'total' => ['Total encaissé et différé', $nt, $R($r['ca']), $nt > 0 ? 1 : null], 'apres' => $apres];
    return $feuilles;
}

/** Une valeur du CSV : la virgule décimale, les guillemets doublés, jamais une formule (=, +, -, @ en tête). */
function evjCsvVal($v): string
{
    if ($v === null) { return ''; }
    if (is_int($v)) { return (string) $v; }
    if (is_float($v)) { return str_replace('.', ',', rtrim(rtrim(sprintf('%.4F', $v), '0'), '.')); }
    $s = str_replace(["\r\n", "\r", "\n"], ' ', (string) $v);
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t"], true)) { $s = "'" . $s; }
    return preg_match('/[;"]/', $s) ? '"' . str_replace('"', '""', $s) . '"' : $s;
}

/** Le CSV des lignes : « ; », la virgule décimale, UTF-8 avec BOM (il s'ouvre juste dans Excel). */
function evjCsvLignes(array $d): string
{
    $o = ["N° ticket;Heure;Vendeuse;Client;N° client;Famille;Catégorie;Produit;Quantité;PU TTC;Remise;Total TTC;TVA %;Total HT"];
    foreach ($d['lignes'] as $l) {
        $o[] = implode(';', array_map('evjCsvVal', [$l['ticket'], $l['h'], $l['vend'], $l['client'], $l['nClient'], $l['famille'], $l['cat'], $l['nom'], (float) $l['q'],
            evjR2($l['pu']), evjR2($l['remise']), evjR2($l['ttc']), $l['tva'], evjR2($l['ht'])]));
    }
    return "\u{FEFF}" . implode("\r\n", $o) . "\r\n";
}

/**
 * L'e-mail : [objet, texte]. Quatre chiffres et le contrôle au Z ; le détail est dans le fichier joint. $hier : l'envoi
 * du matin (« les ventes d'hier »), sinon le jour est nommé.
 */
function evjMail(array $d, string $magasin, bool $hier = true): array
{
    $r = $d['resume'];
    $lib = evjJourLib($r['jour']);
    $j7 = evjJourLib(evjDecale($r['jour'], -7));
    $l = ['Bonjour,', '', $hier ? 'Voici les ventes d’hier, ' . $lib . '.' : 'Voici les ventes du ' . $lib . '.', ''];
    $l[] = 'Chiffre d’affaires : ' . evjEur($r['ca']) . ' TTC' . ($r['evolution'] !== null ? ' (' . evjPct($r['evolution']) . ' face au ' . $j7 . ')' : '');
    $l[] = 'Tickets : ' . $r['tickets'];
    $l[] = 'Panier moyen : ' . evjEur($r['panier']);
    if ($r['heureForte'] !== null) { $l[] = 'Heure la plus forte : ' . $r['heureForte']; }
    $l[] = '';
    $l[] = 'Le détail est dans le fichier joint : chaque ticket, chaque article, par vendeuse, par heure, par produit et par client, et les mouvements de caisse.';
    $l[] = evjZPhrase($r);
    if ($r['sansDetail'] > 0) { $l[] = $r['sansDetail'] . ' ticket' . ($r['sansDetail'] > 1 ? 's' : '') . ' sans le détail des articles : leur montant est compté, pas leurs articles.'; }
    $l[] = '';
    $l[] = $magasin;
    return ['Vos ventes du ' . $lib . ' · ' . $magasin, implode("\n", $l)];
}

/** Les pièces jointes d'un jour : l'Excel, et le CSV des lignes si le format le demande. */
function evjFichiers(array $d, string $magasin, string $format): array
{
    $jour = $d['resume']['jour'];
    $out = [['nom' => evjNomFichier($magasin, $jour, 'xlsx'), 'type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'contenu' => xlsxClasseur(evjFeuilles($d, $magasin))]];
    if ($format === 'xlsx_csv') {
        $out[] = ['nom' => 'Lignes-' . substr(evjNomFichier($magasin, $jour, 'csv'), strlen('Ventes-')), 'type' => 'text/csv; charset=utf-8', 'contenu' => evjCsvLignes($d)];
    }
    return $out;
}

/** Un réglage reçu, contrôlé. Rend [réglage, erreur|null]. Les destinataires : ajouter ou retirer, un par appel. */
function evjValider(array $actuel, array $b): array
{
    $g = array_merge(EVJ_DEFAUT, array_intersect_key($actuel, EVJ_DEFAUT));
    $g['destinataires'] = array_values(array_filter((array) $g['destinataires'], 'is_array'));
    if (array_key_exists('actif', $b)) { $g['actif'] = (bool) $b['actif']; }
    if (array_key_exists('heure', $b)) {
        if (!in_array($b['heure'], EVJ_HEURES, true)) { return [null, 'L’heure d’envoi : ' . implode(', ', EVJ_HEURES) . '.']; }
        $g['heure'] = $b['heure'];
    }
    if (array_key_exists('format', $b)) {
        if (!isset(EVJ_FORMATS[$b['format']])) { return [null, 'Le fichier : Excel, ou Excel et le CSV des lignes.']; }
        $g['format'] = $b['format'];
    }
    $action = (string) ($b['action'] ?? '');
    if ($action === 'ajouter') {
        $nom = mb_substr(trim((string) ($b['nom'] ?? '')), 0, 60);
        $a = strtolower(trim((string) ($b['adresse'] ?? '')));
        if ($nom === '') { return [null, 'Qui reçoit l’export (Moi, Mon associé…).']; }
        if (!filter_var($a, FILTER_VALIDATE_EMAIL) || mb_strlen($a) > 190) { return [null, 'Une adresse e-mail valide.']; }
        $deja = false;
        foreach ($g['destinataires'] as &$x) { if (($x['adresse'] ?? '') === $a) { $x['nom'] = $nom; $deja = true; } }
        unset($x);
        if (!$deja) {
            if (count($g['destinataires']) >= EVJ_DEST_MAX) { return [null, 'Dix adresses au plus.']; }
            $g['destinataires'][] = ['nom' => $nom, 'adresse' => $a];
        }
    } elseif ($action === 'retirer') {
        $a = strtolower(trim((string) ($b['adresse'] ?? '')));
        $g['destinataires'] = array_values(array_filter($g['destinataires'], static fn ($x) => ($x['adresse'] ?? '') !== $a));
    } elseif ($action !== '') {
        return [null, 'action inconnue'];
    }
    if ($g['actif'] && $g['destinataires'] === []) { return [null, 'Ajoutez d’abord une adresse : l’export part chaque matin aux adresses de « À qui ».']; }
    return [$g, null];
}

/**
 * Ce que l'horloge fait à cette heure-ci, sans rien lire : 'attente' (avant l'heure), 'fini' (midi passé), 'personne'
 * (aucune adresse), 'deja' (le journal a la clé du jour), sinon 'envoyer'. Fonction pure.
 */
function evjDecision(array $g, string $hm, bool $journalise): string
{
    if ($hm < $g['heure']) { return 'attente'; }
    if ($hm >= EVJ_FIN) { return 'fini'; }
    if ($journalise) { return 'deja'; }
    if (($g['destinataires'] ?? []) === []) { return 'personne'; }
    return 'envoyer';
}

/** Un jour demandé, contrôlé : « AAAA-MM-JJ », avant aujourd'hui, pas plus vieux que EVJ_JOURS_MAX. null sinon. */
function evjJourDemande($v, string $aujourdhui): ?string
{
    $v = trim((string) $v);
    if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $v, $m)) { $v = $m[3] . '-' . $m[2] . '-' . $m[1]; }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) { return null; }
    if ($v >= $aujourdhui || $v < evjDecale($aujourdhui, -EVJ_JOURS_MAX)) { return null; }
    return $v;
}

/* --- la lecture de TF Buddy ----------------------------------------------------------------------------------------- */

/** Le nom de chaque personne du magasin : id → nom affiché. */
function evjEmployes($d): array
{
    $out = [];
    foreach (achListe($d) as $e) {
        $id = (int) ($e['id'] ?? 0);
        if ($id < 1) { continue; }
        $nom = trim(strip_tags((string) ($e['display_name'] ?? '')));
        if ($nom === '') { $nom = trim(strip_tags((string) ($e['name'] ?? '') . ' ' . (string) ($e['surname'] ?? ''))); }
        if ($nom !== '') { $out[$id] = mb_substr($nom, 0, 60); }
    }
    return $out;
}

/**
 * Les ventes d'un jour, lues dans TF Buddy et calculées. $complet : avec les lignes de chaque ticket (le fichier) ; sans,
 * les chiffres de l'e-mail seulement (l'aperçu de l'écran : trois lectures).
 * → ['ok' => true, 'd' => données] | ['ok' => true, 'vide' => true] | ['ok' => false, 'motif' => …].
 */
function evjLire(int $sid, string $jour, bool $complet = true): array
{
    $j7 = evjDecale($jour, -7);
    $chemins = ['l' => '/shops/' . $sid . '/transactions?date=' . $jour, 'z' => '/shops/' . $sid . '/statistics/daily-summary?date=' . $jour,
        'j7' => '/shops/' . $sid . '/transactions?date=' . $j7];
    if ($complet) {
        $chemins['e'] = '/shops/' . $sid . '/employees';
        $chemins['c'] = '/shops/' . $sid . '/sales-corrections?' . http_build_query(['created_from' => $jour, 'created_to' => $jour, 'per_page' => 100, 'page' => 1]);
    }
    $P = achParallele($chemins, 40);
    if ($P['l'] === null) { return ['ok' => false, 'motif' => 'les tickets du ' . substr($jour, 8, 2) . '/' . substr($jour, 5, 2) . ' ne se lisent pas dans TF Buddy']; }
    $T = array_values(array_filter(achListe($P['l']), static fn ($t) => (int) ($t['id'] ?? 0) > 0 && achAMoi($t, $sid)));
    if ($T === []) { return ['ok' => true, 'vide' => true]; }
    $J7 = $P['j7'] !== null ? array_values(array_filter(achListe($P['j7']), static fn ($t) => (int) ($t['id'] ?? 0) > 0 && achAMoi($t, $sid))) : null;
    $caJ7 = $J7 !== null ? array_sum(array_map(static fn ($t) => (float) ($t['total_gross_amount_after_discount'] ?? $t['total_gross_amount'] ?? 0), $J7)) : null;
    $in = ['jour' => $jour, 'tickets' => $T, 'z' => $P['z'] !== null && function_exists('resZ') ? resZ(function_exists('pclDonnee') ? pclDonnee($P['z']) : $P['z']) : null,
        'caJ7' => $J7 !== [] ? $caJ7 : null, 'ticketsJ7' => $J7 !== null && $J7 !== [] ? count($J7) : null];
    if ($complet) {
        $D = [];
        $ids = array_map(static fn ($t) => (int) $t['id'], $T);
        foreach (array_chunk($ids, 80) as $lot) {
            $Q = achParallele(array_combine(array_map(static fn ($i) => 't' . $i, $lot), array_map(static fn ($i) => '/transactions/' . $i . '?include=products', $lot)), 20);
            foreach ($lot as $i) { $o = achObjet($Q['t' . $i] ?? null); if ($o !== null && achAMoi($o, $sid)) { $D[$i] = $o; } }
        }
        $in += ['details' => $D, 'employes' => $P['e'] !== null ? evjEmployes($P['e']) : [],
            'catalogue' => function_exists('adPrixCatalogue') ? adPrixCatalogue($sid) : [],
            'categories' => function_exists('svCategories') ? svCategories() : [], 'groupes' => function_exists('svGroupes') ? svGroupes() : [],
            'corrections' => $P['c'] !== null ? achListe((achObjet($P['c']) ?? [])['items'] ?? $P['c']) : []];
    }
    return ['ok' => true, 'd' => evjDonnees($in)];
}

/* --- le réglage, l'horloge, l'écran ----------------------------------------------------------------------------------- */

/** Le réglage du magasin, le réglage de départ complété. */
function evjReglage(string $shop): array
{
    amTables();
    $r = Db::row('SELECT actif, reglage FROM panel_auto_reglage WHERE shop_id = ? AND auto = ?', [$shop, EVJ_AUTO]);
    $g = $r !== null ? json_decode((string) $r['reglage'], true) : null;
    $out = array_merge(EVJ_DEFAUT, is_array($g) ? array_intersect_key($g, EVJ_DEFAUT) : []);
    $out['destinataires'] = array_values(array_filter((array) $out['destinataires'], static fn ($x) => is_array($x) && filter_var($x['adresse'] ?? '', FILTER_VALIDATE_EMAIL)));
    $out['actif'] = $r !== null && (int) $r['actif'] === 1;
    return $out;
}

/** La clé du journal d'un jour. */
function evjCle(string $jour): string { return EVJ_AUTO . ':' . $jour; }

/** Le journal : les 30 derniers envois. */
function evjJournal(string $shop): array
{
    return array_map(static fn ($r) => ['le' => $r['envoye_le'], 'jour' => substr((string) $r['cle'], strlen(EVJ_AUTO) + 1), 'objet' => $r['objet'],
        'a' => $r['destinataire'], 'erreur' => $r['erreur']],
        Db::rows('SELECT cle, destinataire, objet, envoye_le, erreur FROM panel_boite_journal WHERE shop_id = ? AND regle = ? ORDER BY envoye_le DESC, id DESC LIMIT 30', [$shop, EVJ_AUTO]));
}

/** « 2 adresses » : ce que le journal garde des destinataires (le nombre, pas les adresses). */
function evjQui(array $D): string { return count($D) . ' adresse' . (count($D) > 1 ? 's' : ''); }

/** L'export d'un magasin, une fois par jour : à partir de l'heure choisie et jusqu'à midi, la journée de la veille. */
function evjTourner(string $shop, array $c, array $g, ?int $maintenant = null): string
{
    $t = $maintenant ?? time();
    $hier = date('Y-m-d', strtotime('-1 day', $t));
    $cle = evjCle($hier);
    $deja = Db::row('SELECT id FROM panel_boite_journal WHERE shop_id = ? AND cle = ?', [$shop, $cle]) !== null;
    $q = evjDecision($g, date('H:i', $t), $deja);
    if ($q !== 'envoyer') { return $q; }
    $L = evjLire((int) $shop, $hier);
    if (!$L['ok']) {
        if (date('H:i', $t) < EVJ_ECHEC) { return 'réessai : ' . $L['motif']; }
        Db::exec('INSERT IGNORE INTO panel_boite_journal (shop_id, regle, cle, destinataire, objet, envoye_le, erreur) VALUES (?, ?, ?, ?, ?, NOW(), ?)',
            [$shop, EVJ_AUTO, $cle, evjQui($g['destinataires']), 'ventes du ' . evjJourLib($hier), mb_substr($L['motif'], 0, 255)]);
        return 'erreur : ' . $L['motif'];
    }
    if (!empty($L['vide'])) {
        Db::exec('INSERT IGNORE INTO panel_boite_journal (shop_id, regle, cle, destinataire, objet, envoye_le) VALUES (?, ?, ?, ?, ?, NOW())',
            [$shop, EVJ_AUTO, $cle, '', 'aucune vente le ' . evjJourLib($hier)]);
        return 'aucune vente';
    }
    [$objet, $texte] = evjMail($L['d'], $c['nom'], true);
    $pieces = evjFichiers($L['d'], $c['nom'], $g['format']);
    // Le journal d'abord (clé unique) : une seconde horloge qui passerait en même temps ne renvoie pas.
    $n = Db::exec('INSERT IGNORE INTO panel_boite_journal (shop_id, regle, cle, destinataire, objet, envoye_le) VALUES (?, ?, ?, ?, ?, NOW())',
        [$shop, EVJ_AUTO, $cle, evjQui($g['destinataires']), mb_substr($objet, 0, 255)]);
    if (!$n) { return 'deja'; }
    try {
        [, $avert] = bmEnvoyer($shop, $c, array_map(static fn ($x) => ['nom' => (string) $x['nom'], 'adresse' => (string) $x['adresse']], $g['destinataires']), [], $objet, $texte, ['pieces' => $pieces]);
        if ($avert !== null && str_starts_with($avert, 'Parti, sauf')) { Db::exec('UPDATE panel_boite_journal SET erreur = ? WHERE shop_id = ? AND cle = ?', [mb_substr($avert, 0, 255), $shop, $cle]); }
        return 'envoyé';
    } catch (Throwable $e) {
        Db::exec('UPDATE panel_boite_journal SET erreur = ? WHERE shop_id = ? AND cle = ?', [mb_substr($e->getMessage(), 0, 255), $shop, $cle]);
        return 'erreur : ' . $e->getMessage();
    }
}

/** GET /dashboard/boite/export-ventes : le réglage, l'aperçu de l'e-mail de ce matin (la veille, sans les lignes), le journal. */
function evjLireEcran(string $shop, array $c): array
{
    $g = evjReglage($shop);
    $hier = date('Y-m-d', strtotime('-1 day'));
    $ap = ['jour' => $hier, 'lib' => evjJourLib($hier), 'lu' => false, 'vide' => false, 'motif' => null];
    try {
        $L = evjLire((int) $shop, $hier, false);
        if (!$L['ok']) { $ap['motif'] = $L['motif']; }
        elseif (!empty($L['vide'])) { $ap['lu'] = true; $ap['vide'] = true; }
        else {
            [$objet, $texte] = evjMail($L['d'], $c['nom'], true);
            $r = $L['d']['resume'];
            $ap = array_merge($ap, ['lu' => true, 'objet' => $objet, 'texte' => $texte, 'fichier' => evjNomFichier($c['nom'], $hier, 'xlsx'),
                'chiffres' => ['ca' => $r['ca'], 'evolution' => $r['evolution'], 'j7' => implode(' ', array_slice(explode(' ', evjJourLib(evjDecale($hier, -7))), 0, 2)), 'tickets' => $r['tickets'], 'panier' => $r['panier'],
                    'heureForte' => $r['heureForte'], 'z' => $r['z'], 'ecart' => $r['ecart'], 'rapproche' => $r['rapproche'], 'zPhrase' => evjZPhrase($r)]]);
        }
    } catch (Throwable $e) { $ap['motif'] = $e->getMessage(); }
    return ['shop' => $shop, 'boite' => $c['adresse'], 'magasin' => $c['nom'], 'reglage' => $g, 'heures' => EVJ_HEURES, 'formats' => EVJ_FORMATS,
        'onglets' => EVJ_ONGLETS, 'destMax' => EVJ_DEST_MAX, 'apercu' => $ap, 'journal' => evjJournal($shop)];
}

/** POST /dashboard/boite/export-ventes */
function evjEcrire(string $shop, array $c, array $b): array
{
    amTables();
    $actuel = evjReglage($shop);
    [$g, $err] = evjValider($actuel, $b);
    if ($err !== null) { return bmErreur(422, $err); }
    $actif = (bool) $g['actif'];
    unset($g['actif']);
    Db::exec('INSERT INTO panel_auto_reglage (shop_id, auto, actif, reglage, maj_le) VALUES (?, ?, ?, ?, NOW())
              ON DUPLICATE KEY UPDATE actif = VALUES(actif), reglage = VALUES(reglage), maj_le = NOW()',
        [$shop, EVJ_AUTO, $actif ? 1 : 0, json_encode($g, JSON_UNESCAPED_UNICODE)]);
    bmJeton();   // l'horloge (bin/boite_cron.sh) a besoin de son jeton
    if ($actif !== $actuel['actif'] && function_exists('journalAdd')) { journalAdd('Magasin ' . $shop, 'Automatisations', null, '« Export des ventes du jour » ' . ($actif ? 'allumé' : 'éteint')); }
    return ['ok' => true] + evjLireEcran($shop, $c);
}

/** POST /dashboard/boite/export-ventes/essai {jour?} : le fichier d'un jour (la veille par défaut), à la boîte du magasin. */
function evjEssai(string $shop, array $c, array $b): array
{
    $jour = evjJourDemande($b['jour'] ?? date('Y-m-d', strtotime('-1 day')), date('Y-m-d'));
    if ($jour === null) { return bmErreur(422, 'Un jour passé, de l’année écoulée.'); }
    $g = evjReglage($shop);
    @set_time_limit(180);
    $L = evjLire((int) $shop, $jour);
    if (!$L['ok']) { return bmErreur(502, ucfirst($L['motif']) . '.'); }
    if (!empty($L['vide'])) { return ['ok' => false, 'texte' => 'Aucune vente le ' . evjJourLib($jour) . ' : rien n’est parti.']; }
    [$objet, $texte] = evjMail($L['d'], $c['nom'], $jour === date('Y-m-d', strtotime('-1 day')));
    bmEnvoyer($shop, $c, [['nom' => $c['nom'], 'adresse' => $c['adresse']]], [], '[Essai] ' . $objet, $texte, ['pieces' => evjFichiers($L['d'], $c['nom'], $g['format'])]);
    return ['ok' => true, 'texte' => 'Essai envoyé à ' . $c['adresse'] . ' : les ventes du ' . evjJourLib($jour) . '.'];
}

/**
 * Le nom du magasin dans le fichier : celui de sa boîte (le même que l'e-mail du matin), sinon celui du cockpit, écrit
 * « L’Atelier By … » comme bmCompte. Pour Rapports › Jour, où la boîte n'est pas demandée.
 */
function evjNomMagasin(string $shop): string
{
    $c = function_exists('bmCompte') ? bmCompte($shop) : null;
    if ($c !== null && $c['nom'] !== '') { return $c['nom']; }
    $nom = function_exists('accesNomMagasin') ? (string) accesNomMagasin($shop) : '';
    return trim((string) preg_replace('/^Atelier by\s*-?\s*/i', 'L’Atelier By ', $nom));
}

/**
 * Le fichier d'un jour, envoyé au navigateur (puis exit), ou [code HTTP, message] si rien ne peut partir. Le même pour la
 * route de la boîte et pour Rapports › Jour. $jour est déjà contrôlé (evjJourDemande).
 */
function evjTelecharger(int $shop, string $jour, string $magasin, bool $csv): array
{
    @set_time_limit(180);
    $L = evjLire($shop, $jour);
    if (!$L['ok']) { return [502, ucfirst($L['motif']) . '.']; }
    if (!empty($L['vide'])) { return [404, 'Aucune vente le ' . evjJourLib($jour) . '.']; }
    $nom = evjNomFichier($magasin, $jour, $csv ? 'csv' : 'xlsx');
    $octets = $csv ? evjCsvLignes($L['d']) : xlsxClasseur(evjFeuilles($L['d'], $magasin));
    header('Content-Type: ' . ($csv ? 'text/csv; charset=utf-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
    header('Content-Length: ' . strlen($octets));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    header('Content-Disposition: attachment; filename="' . ($csv ? 'Lignes-' . substr($nom, strlen('Ventes-')) : $nom) . '"');
    echo $octets;
    exit;
}

/** GET /dashboard/boite/export-ventes/fichier?jour=&format=xlsx|csv : le fichier d'un jour, téléchargé. */
function evjFichierRoute(string $shop, array $c): array
{
    $jour = evjJourDemande($_GET['jour'] ?? date('Y-m-d', strtotime('-1 day')), date('Y-m-d'));
    if ($jour === null) { return bmErreur(422, 'Un jour passé, de l’année écoulée.'); }
    [$code, $msg] = evjTelecharger((int) $shop, $jour, $c['nom'], ($_GET['format'] ?? '') === 'csv');
    return bmErreur($code, $msg);
}

/** L'horloge, pour amCron : au plus EVJ_PAR_PASSAGE exports construits par passage. */
function evjHorloge(string $shop, array $c, int &$construits): string
{
    $g = evjReglage($shop);
    if (!$g['actif']) { return 'éteint'; }
    $hier = date('Y-m-d', strtotime('-1 day'));
    $deja = Db::row('SELECT id FROM panel_boite_journal WHERE shop_id = ? AND cle = ?', [$shop, evjCle($hier)]) !== null;
    $q = evjDecision($g, date('H:i'), $deja);
    if ($q !== 'envoyer') { return $q; }
    if ($construits >= EVJ_PAR_PASSAGE) { return 'au passage suivant'; }
    $construits++;
    return evjTourner($shop, $c, $g);
}
