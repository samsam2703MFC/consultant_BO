<?php
declare(strict_types=1);

/**
 * FRANCHISÉS MASTER (03/12/2026 ; maquette consultant/docs/maquettes/franchises-master/, validée par Sam le 03/12/2026 :
 * « fais-moi les vraies pages »).
 *
 * Un Master est un consultant « accompagnement » qui a une zone : des codes postaux, choisis sur la carte avec la
 * technique des zones de chalandise du CRM (un code postal n'appartient qu'à une zone). Tout magasin dont le code postal
 * est dans sa zone entre dans son CHEPTEL : rien n'est à refaire quand un magasin ouvre. Il touche une redevance de
 * 1,5 % du CA HT de ses magasins (réglable) pour la formation du personnel et le suivi opérationnel, due en entier
 * seulement si les magasins sont bons : chaque critère (Google, tâches, objectif, visites) a un poids et une grille de
 * paliers ; le premier palier atteint donne son pourcentage de la part du critère, sous le dernier rien (tâches :
 * 100 % faites → toute la part, 90 % → 90 %, 80 % → 80 %). Le franchiseur doit être sûr que ce qu'il demande est fait,
 * et les Masters sont payés pour le suivre. Ils sont aussi intéressés à la valeur du réseau (actions fantômes) : prime
 * de 1 ‰ de la valeur totale du réseau, la valeur d'un magasin étant un multiple de son CA HT annuel (0,7, réglable).
 *
 * Les mesures, toutes déjà tenues par le cockpit ou lues par l'API de TF Buddy :
 *   - CA : `/shops/{id}/statistics/sales/product-category-groups` par mois, `sales_net` (HT) et `sales_value` (TTC) ;
 *     un mois clos se garde (ceo_app_setting `mstCa:{magasin}:{mois}`), le mois en cours se relit après une heure ;
 *   - code postal et taux « assistance » de chaque magasin : `/shops` de TF Buddy ;
 *   - Google : la fiche du cockpit (`mar_avis_fiche`, Présence Google) ;
 *   - tâches : le relevé quotidien du Contrôle des tâches (`con_tache_jour`, consultant/src/taches_suivi.php) ; une tâche
 *     est « faite » quand elle est rendue (photo, note ou statut fait), ou, au choix du réglage, rendue ET notée 3/5 ou plus ;
 *   - objectif : le budget du mois du cockpit (`con_shop_month_perf`, à défaut le CA théorique), face au CA TTC du mois,
 *     comme le compare l'écran Résultat ;
 *   - visites : le cadre de visite du magasin face aux visites terminées (vcAttendu, consultant/src/visites_cadre.php).
 *
 * Tables : `con_master` (le Master), `con_master_cp` (sa zone : un code postal, un Master), `con_master_chalandise` (la
 * zone de chalandise de chaque magasin, dessinée au cockpit avec les mêmes outils : le CRM n'a pas de route qui la rende),
 * `con_master_magasin` (les magasins à ouvrir, pas encore dans TF Buddy : leur code postal et leur zone de chalandise,
 * clé « p{id}» dans con_master_chalandise ; ajouté le 03/12/2026 avec l'assistant, « utile pour le CRM »).
 * Réglages : ceo_app_setting `mastersReglages` ; secret des liens : `mastersJeton`.
 *
 * Routes du siège (la session de la console franchisé ne les ouvre pas) :
 *   GET  /masters[?mois=AAAA-MM]                  tout : magasins, Masters, redevances, actions fantômes
 *   POST /masters                                 {nom, email?, region?, couleur?, taux?, depuis?} — un Master
 *   PUT  /masters/{id}                            les mêmes champs
 *   POST /masters/{id}/retirer                    le Master et sa zone retirés (ses magasins sortent de son cheptel)
 *   PUT  /masters/{id}/zone                       {cps: [{cp, origine}]} — un code déjà pris par un autre Master est refusé
 *   PUT  /masters/chalandise/{magasin}            {cps: [{cp, origine}]}
 *   GET|PUT /masters/reglages                     taux, critères (poids, paliers), tâche faite, multiple, prime
 *   POST /masters/{id}/lien                       un nouveau lien personnel (l'ancien ne vaut plus)
 *   POST /masters/assistant                       l'assistant « Ajouter un Master », en une fois (une transaction) :
 *                                                 {master, cps, chalandises: {magasin: cps}, nouveaux: [{nom, cp, adresse,
 *                                                 ouverture, cps}]}
 *   POST /masters/magasins                        {nom, cp, adresse?, ouverture?} — un magasin à ouvrir (« p{id} »)
 *   PUT  /masters/magasins/p{id}                  les mêmes champs ; POST …/retirer : il sort de la carte
 *   GET  /masters/carte                           pour le CRM (aussi par le jeton de service, X-Service-Token) : les
 *                                                 zones des Masters, les magasins ouverts et à ouvrir, leurs zones de
 *                                                 chalandise ; aucun chiffre
 * Route publique (la page /masterzone/ du Master, sans session : son lien personnel est sa clé) :
 *   GET  /masterzone/public?m=&jeton=[&mois=]     son cheptel seul, et le total du réseau
 */

const MST_SCHEMA = 2;
const MST_MOIS = 12;                        // la fenêtre du CA moyen et de la valeur : les 12 mois jusqu'au mois demandé
const MST_GARDE_COURANT = 3600;             // le mois en cours se relit après une heure
const MST_ORIGINES = ['cercle', 'forme', 'commune', 'province', 'manuel'];
const MST_COULEURS = ['#8D1D2C', '#4B3C8C', '#2F6B5E', '#B0792A', '#3A5A8C', '#7A3E6C'];
const MST_CRITERES = ['google' => 'Google', 'taches' => 'Tâches', 'objectif' => 'Objectif', 'visites' => 'Visites'];
const MST_NOTE_CONTROLE = 3;                // « contrôlée » : rendue et notée au moins 3 sur 5

/* --- les réglages ------------------------------------------------------------------------------------------------- */

function mstReglagesDefaut(): array
{
    return [
        'taux' => 1.5,
        'criteres' => [
            ['k' => 'google', 'poids' => 30, 'paliers' => [[4.5, 100]]],
            ['k' => 'taches', 'poids' => 30, 'paliers' => [[100, 100], [90, 90], [80, 80]]],
            ['k' => 'objectif', 'poids' => 30, 'paliers' => [[100, 100]]],
            ['k' => 'visites', 'poids' => 10, 'paliers' => [[100, 100]]],
        ],
        'tacheFaite' => 'rendue',
        'multiple' => 0.7,
        'primePourMille' => 1.0,
        'primeVersee' => 'annee',
    ];
}

/**
 * Valide et range des réglages : [réglages, null] ou [null, message]. Les paliers d'un critère sont triés du plus haut
 * seuil au plus bas ; les poids font 100.
 */
function mstValiderReglages(mixed $r): array
{
    if (!is_array($r)) { return [null, 'réglages : un objet']; }
    $num = static fn ($v) => is_int($v) || is_float($v) || (is_string($v) && is_numeric($v)) ? (float) $v : null;
    $taux = $num($r['taux'] ?? null);
    if ($taux === null || $taux < 0 || $taux > 10) { return [null, 'taux : de 0 à 10 %']; }
    $mult = $num($r['multiple'] ?? null);
    if ($mult === null || $mult < 0 || $mult > 20) { return [null, 'multiple de la valeur : de 0 à 20']; }
    $prime = $num($r['primePourMille'] ?? null);
    if ($prime === null || $prime < 0 || $prime > 100) { return [null, 'prime : de 0 à 100 ‰']; }
    $faite = (string) ($r['tacheFaite'] ?? 'rendue');
    if (!in_array($faite, ['rendue', 'controlee'], true)) { return [null, 'tâche faite : rendue ou controlee']; }
    $versee = (string) ($r['primeVersee'] ?? 'annee');
    if (!in_array($versee, ['annee', 'sortie'], true)) { return [null, 'prime versée : annee ou sortie']; }
    $C = $r['criteres'] ?? null;
    if (!is_array($C) || !array_is_list($C)) { return [null, 'critères : une liste']; }
    $vus = []; $somme = 0; $out = [];
    foreach ($C as $c) {
        $k = is_array($c) ? (string) ($c['k'] ?? '') : '';
        if (!isset(MST_CRITERES[$k]) || isset($vus[$k])) { return [null, 'critère inconnu ou en double : ' . $k]; }
        $vus[$k] = true;
        $poids = $num($c['poids'] ?? null);
        if ($poids === null || $poids < 0 || $poids > 100 || floor($poids) !== $poids) { return [null, MST_CRITERES[$k] . ' : poids entier de 0 à 100']; }
        $P = $c['paliers'] ?? null;
        if (!is_array($P) || !array_is_list($P) || $P === [] || count($P) > 6) { return [null, MST_CRITERES[$k] . ' : de 1 à 6 paliers']; }
        $max = $k === 'google' ? 5.0 : 200.0;
        $pl = []; $seuils = [];
        foreach ($P as $p) {
            $s = is_array($p) ? $num($p[0] ?? null) : null; $part = is_array($p) ? $num($p[1] ?? null) : null;
            if ($s === null || $s < 0 || $s > $max) { return [null, MST_CRITERES[$k] . ' : un seuil de 0 à ' . str_replace('.', ',', (string) $max)]; }
            if ($part === null || $part < 0 || $part > 100) { return [null, MST_CRITERES[$k] . ' : une part de 0 à 100 %']; }
            if (isset($seuils[(string) $s])) { return [null, MST_CRITERES[$k] . ' : deux paliers au même seuil']; }
            $seuils[(string) $s] = true;
            $pl[] = [floor($s) === $s ? (int) $s : $s, (int) round($part)];
        }
        usort($pl, static fn ($a, $b) => $b[0] <=> $a[0]);
        $somme += (int) $poids;
        $out[] = ['k' => $k, 'poids' => (int) $poids, 'paliers' => $pl];
    }
    if (count($out) !== count(MST_CRITERES)) { return [null, 'les quatre critères : Google, tâches, objectif, visites']; }
    if ($somme !== 100) { return [null, 'les poids font ' . $somme . ' %, pas 100 %']; }
    return [['taux' => round($taux, 2), 'criteres' => $out, 'tacheFaite' => $faite, 'multiple' => round($mult, 3),
        'primePourMille' => round($prime, 3), 'primeVersee' => $versee], null];
}

function mstReglages(): array
{
    $r = function_exists('setting') ? setting('mastersReglages') : null;
    if (is_array($r)) { [$ok] = mstValiderReglages($r); if ($ok !== null) { return $ok; } }
    return mstReglagesDefaut();
}

/** Le pourcentage de la part que donne une mesure : le premier palier atteint (seuils du plus haut au plus bas), sinon 0. */
function mstPalier(array $paliers, ?float $v): int
{
    if ($v === null) { return 0; }
    foreach ($paliers as [$s, $p]) { if ($v >= (float) $s - 1e-9) { return (int) $p; } }
    return 0;
}

/**
 * Les critères d'un magasin : pour chacun, la mesure, le pourcentage du palier atteint, les points (poids × palier) ;
 * et la part due (la somme des points, sur 100).
 * @param array<string, ?float> $mesures [critère => mesure ou null]
 */
function mstCriteres(array $reglages, array $mesures): array
{
    $out = []; $part = 0.0;
    foreach ($reglages['criteres'] as $c) {
        $v = $mesures[$c['k']] ?? null;
        $o = mstPalier($c['paliers'], $v === null ? null : (float) $v);
        $pts = round($c['poids'] * $o / 100, 2);
        $part += $pts;
        $out[$c['k']] = ['mesure' => $v, 'obtenu' => $o, 'points' => $pts, 'poids' => $c['poids']];
    }
    return ['criteres' => $out, 'part' => round($part, 2)];
}

/**
 * Le CA moyen d'un magasin : la moyenne des mois complets de la fenêtre (CA HT au-dessus de 40 % de la médiane des mois
 * vendus : le mois d'ouverture n'en est pas un). [moyenne, nombre de mois] ; [0, 0] sans vente.
 * @param array<string, ?float> $serie [mois => CA HT]
 */
function mstCaMoyen(array $serie): array
{
    $v = array_values(array_filter(array_map(static fn ($x) => $x === null ? 0.0 : (float) $x, $serie), static fn ($x) => $x > 0));
    if ($v === []) { return [0.0, 0]; }
    $t = $v; sort($t);
    $med = $t[intdiv(count($t), 2)];
    $pleins = array_values(array_filter($v, static fn ($x) => $x > $med * 0.4));
    return [round(array_sum($pleins) / count($pleins), 2), count($pleins)];
}

/** Les mois de la fenêtre, du plus ancien au mois demandé. */
function mstFenetre(string $mois, int $n = MST_MOIS): array
{
    $out = [];
    for ($i = $n - 1; $i >= 0; $i--) { $out[] = date('Y-m', strtotime($mois . '-01 -' . $i . ' months')); }
    return $out;
}

/** Le mois demandé (?mois=AAAA-MM, pas dans le futur) ; par défaut le dernier mois clos. */
function mstMoisDemande(): string
{
    $m = (string) ($_GET['mois'] ?? '');
    if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) && $m <= date('Y-m')) { return $m; }
    return date('Y-m', strtotime(date('Y-m-01') . ' -1 month'));
}

/* --- le calcul (pur) ---------------------------------------------------------------------------------------------- */

/**
 * Tout l'écran, à partir de ce qui est lu (testable sans base ni réseau).
 * $p : mois, fenetre, reglages, magasins [sid => {id, nom, court, cp, tauxTfb}], ventes [sid][mois] => {ht, ttc}|null,
 *      google [sid => {note, avis}], taches [sid => {attendues, faites, manquees: [[nom, n]]}], tachesJours (jours relevés),
 *      visites [sid => {attendu, faites}], budgets [sid][mois] => montant, masters (lignes de con_master),
 *      cps (lignes de con_master_cp), chalandise [sid => [{cp, origine}]].
 */
function mstCalcul(array $p): array
{
    $R = $p['reglages']; $M = $p['mois']; $F = $p['fenetre'];
    $an = substr($M, 0, 4);
    $zone = [];
    foreach ($p['cps'] as $l) { $zone[(string) $l['cp']] = (int) $l['master_id']; }
    $mags = []; $reseau = 0.0; $ca12Reseau = 0.0;
    foreach ($p['magasins'] as $sid => $m) {
        $sid = (string) $sid;
        $V = $p['ventes'][$sid] ?? [];
        $serie = []; foreach ($F as $f) { $serie[$f] = isset($V[$f]['ht']) ? (float) $V[$f]['ht'] : null; }
        [$moyen, $nMois] = mstCaMoyen($serie);
        $ht = isset($V[$M]['ht']) ? (float) $V[$M]['ht'] : null;
        $ttc = isset($V[$M]['ttc']) ? (float) $V[$M]['ttc'] : null;
        $ca12 = round($moyen * 12, 2);
        $valeur = round($ca12 * $R['multiple'], 2);
        $reseau += $valeur; $ca12Reseau += $ca12;
        // L'objectif : le budget du mois face au CA TTC ; le budget de l'année : de janvier au mois demandé.
        $B = $p['budgets'][$sid] ?? [];
        $obj = isset($B[$M]) && (float) $B[$M] > 0 ? (float) $B[$M] : null;
        $objPct = $obj !== null && $ttc !== null ? (int) round($ttc / $obj * 100) : null;
        $bAn = 0.0; $caAn = 0.0;
        foreach ($F as $f) {
            if (substr($f, 0, 4) !== $an || !isset($B[$f]) || (float) $B[$f] <= 0) { continue; }
            $bAn += (float) $B[$f]; $caAn += (float) ($V[$f]['ttc'] ?? 0);
        }
        $g = $p['google'][$sid] ?? null;
        $T = $p['taches'][$sid] ?? ['attendues' => 0, 'faites' => 0, 'manquees' => []];
        $tx = $T['attendues'] > 0 ? (int) round($T['faites'] / $T['attendues'] * 100) : null;
        $Vi = $p['visites'][$sid] ?? ['attendu' => 0, 'faites' => 0];
        $vx = $Vi['attendu'] > 0 ? (int) min(100, round($Vi['faites'] / $Vi['attendu'] * 100)) : 100;
        $cr = mstCriteres($R, ['google' => $g['note'] ?? null, 'taches' => $tx, 'objectif' => $objPct, 'visites' => $vx]);
        $ms = isset($zone[(string) $m['cp']]) ? $zone[(string) $m['cp']] : null;
        $mags[$sid] = ['id' => $sid, 'nom' => $m['nom'], 'court' => $m['court'], 'cp' => (string) $m['cp'], 'tauxTfb' => $m['tauxTfb'],
            'master' => $ms, 'caHt' => $ht, 'caTtc' => $ttc, 'caMoyen' => $moyen, 'moisMoyenne' => $nMois, 'ca12' => $ca12, 'valeur' => $valeur,
            'serie' => $serie, 'objectif' => $obj, 'objectifPct' => $objPct,
            'budgetAn' => $bAn > 0 ? round($bAn, 2) : null, 'caAnTtc' => $bAn > 0 ? round($caAn, 2) : null, 'budgetPct' => $bAn > 0 ? (int) round($caAn / $bAn * 100) : null,
            'google' => ['note' => $g['note'] ?? null, 'avis' => $g['avis'] ?? null],
            'taches' => ['attendues' => (int) $T['attendues'], 'faites' => (int) $T['faites'], 'pasFaites' => (int) $T['attendues'] - (int) $T['faites'], 'taux' => $tx, 'manquees' => $T['manquees']],
            'visites' => ['attendu' => (int) $Vi['attendu'], 'faites' => (int) $Vi['faites'], 'taux' => $vx],
            'criteres' => $cr['criteres'], 'part' => $cr['part'], 'redevance' => null, 'redevanceMax' => null,
            'chalandise' => $p['chalandise'][$sid] ?? []];
    }
    // Les magasins à ouvrir : sur la carte et dans le cheptel, sans chiffre.
    $prevus = [];
    foreach ($p['prevus'] ?? [] as $x) {
        $pid = 'p' . (int) $x['id'];
        $prevus[] = ['id' => $pid, 'nom' => (string) $x['nom'], 'cp' => (string) $x['cp'], 'adresse' => (string) ($x['adresse'] ?? ''),
            'ouverture' => $x['ouverture'] ?? null, 'master' => $zone[(string) $x['cp']] ?? null, 'chalandise' => $p['chalandise'][$pid] ?? []];
    }
    $prime = round($reseau * $R['primePourMille'] / 1000, 2);
    $masters = [];
    foreach ($p['masters'] as $x) {
        $id = (int) $x['id'];
        $propre = ($x['taux'] ?? null) !== null && ($x['taux'] ?? '') !== '';
        $taux = $propre ? (float) $x['taux'] : (float) $R['taux'];
        $ids = []; $red = 0.0; $max = 0.0; $ca = 0.0; $moy = 0.0; $val = 0.0;
        foreach ($mags as $sid => $m) {
            if ($m['master'] !== $id) { continue; }
            $ids[] = (string) $sid;
            if ($m['caHt'] !== null) {
                $mags[$sid]['redevanceMax'] = round($m['caHt'] * $taux / 100, 2);
                $mags[$sid]['redevance'] = round($m['caHt'] * $taux / 100 * $m['part'] / 100, 2);
                $red += $mags[$sid]['redevance']; $max += $mags[$sid]['redevanceMax']; $ca += $m['caHt'];
            }
            $moy += $m['caMoyen']; $val += $m['valeur'];
        }
        $masters[] = ['id' => $id, 'nom' => (string) $x['nom'], 'email' => $x['email'] ?? null, 'region' => (string) ($x['region'] ?? ''),
            'couleur' => (string) (($x['couleur'] ?? '') ?: MST_COULEURS[max(0, $id - 1) % count(MST_COULEURS)]), 'taux' => $taux, 'tauxPropre' => $propre,
            'depuis' => $x['depuis'] ?? null, 'jeton' => $x['jeton'] ?? null,
            'cps' => array_values(array_map(static fn ($l) => ['cp' => (string) $l['cp'], 'origine' => (string) $l['origine']],
                array_filter($p['cps'], static fn ($l) => (int) $l['master_id'] === $id))),
            'magasins' => $ids, 'prevus' => array_values(array_map(static fn ($q) => $q['id'], array_filter($prevus, static fn ($q) => $q['master'] === $id))),
            'caHt' => round($ca, 2), 'caMoyen' => round($moy, 2), 'redevance' => round($red, 2), 'redevanceMax' => round($max, 2),
            'valeurCheptel' => round($val, 2), 'partReseau' => $reseau > 0 ? (int) round($val / $reseau * 100) : 0, 'prime' => $prime];
    }
    return ['mois' => $M, 'fenetre' => $F, 'reglages' => $R, 'magasins' => array_values($mags), 'prevus' => $prevus, 'masters' => $masters,
        'reseau' => ['valeur' => round($reseau, 2), 'ca12' => round($ca12Reseau, 2), 'prime' => $prime, 'magasins' => count($mags)],
        'tachesJours' => $p['tachesJours'] ?? null];
}

/** La page du Master : son cheptel seul (le détail de ses magasins), sa zone, et le total du réseau — rien des autres. */
function mstVueMaster(array $D, int $id): ?array
{
    $ms = null;
    foreach ($D['masters'] as $x) { if ($x['id'] === $id) { $ms = $x; } }
    if ($ms === null) { return null; }
    unset($ms['jeton'], $ms['email']);
    $mags = array_values(array_filter($D['magasins'], static fn ($m) => $m['master'] === $id));
    $prevus = array_values(array_filter($D['prevus'] ?? [], static fn ($m) => $m['master'] === $id));
    return ['mois' => $D['mois'], 'fenetre' => $D['fenetre'], 'reglages' => $D['reglages'], 'master' => $ms, 'magasins' => $mags, 'prevus' => $prevus,
        'reseau' => $D['reseau'], 'tachesJours' => $D['tachesJours']];
}

/* --- le schéma ---------------------------------------------------------------------------------------------------- */

function mstTables(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    if ((int) setting('mastersSchema', 0) >= MST_SCHEMA) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS con_master (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nom VARCHAR(120) NOT NULL,
        email VARCHAR(160) NULL,
        region VARCHAR(120) NOT NULL DEFAULT \'\',
        couleur CHAR(7) NULL,
        taux DECIMAL(5,2) NULL,
        depuis DATE NULL,
        sel CHAR(16) NOT NULL,
        actif TINYINT NOT NULL DEFAULT 1,
        cree_le DATETIME NOT NULL,
        maj_le DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS con_master_cp (
        cp CHAR(4) PRIMARY KEY,
        master_id INT NOT NULL,
        origine VARCHAR(12) NOT NULL DEFAULT \'manuel\',
        ajoute_le DATETIME NOT NULL,
        KEY idx_mcp_master (master_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS con_master_chalandise (
        shop_id VARCHAR(8) NOT NULL,
        cp CHAR(4) NOT NULL,
        origine VARCHAR(12) NOT NULL DEFAULT \'manuel\',
        ajoute_le DATETIME NOT NULL,
        PRIMARY KEY (shop_id, cp)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    // Les magasins à ouvrir (schéma 2, 03/12/2026) : pas encore dans TF Buddy, ils comptent sur la carte, pas dans l'argent.
    Db::exec('CREATE TABLE IF NOT EXISTS con_master_magasin (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nom VARCHAR(120) NOT NULL,
        cp CHAR(4) NOT NULL,
        adresse VARCHAR(200) NOT NULL DEFAULT \'\',
        ouverture DATE NULL,
        actif TINYINT NOT NULL DEFAULT 1,
        cree_le DATETIME NOT NULL,
        maj_le DATETIME NULL,
        KEY idx_mm_cp (cp)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    // Le secret des liens personnels : un par installation, jamais montré.
    Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = value', ['mastersJeton', json_encode(bin2hex(random_bytes(24)))]);
    Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['mastersSchema', json_encode(MST_SCHEMA)]);
}

/* --- les lectures --------------------------------------------------------------------------------------------------- */

/** Les magasins ouverts : leur nom court (le cockpit), leur code postal et leur taux « assistance » (TF Buddy). */
function mstMagasins(): array
{
    $tfb = [];
    if (class_exists('PanelApi') && PanelApi::configured()) {
        foreach (analyseListe(PanelApi::get('/shops')) as $s) {
            if (is_array($s) && (int) ($s['id'] ?? 0) > 0) { $tfb[(string) (int) $s['id']] = $s; }
        }
    }
    $cpCockpit = [];
    foreach (ep_stores() as $s) { $cpCockpit[(string) $s['id']] = trim((string) ($s['cp'] ?? '')); }
    $out = [];
    foreach (viMagasins() as $sid => $m) {
        $sid = (string) $sid;
        $cp = trim((string) ($tfb[$sid]['zip'] ?? '')) ?: ($cpCockpit[$sid] ?? '');
        $tx = $tfb[$sid]['royalty_assistance_percentage'] ?? null;
        $out[$sid] = ['id' => $sid, 'nom' => (string) $m['nom'], 'court' => (string) $m['court'], 'cp' => preg_match('/^\d{4}$/', $cp) ? $cp : '',
            'tauxTfb' => $tx === null || $tx === '' ? null : (float) $tx];
    }
    return $out;
}

/**
 * Le CA HT et TTC de chaque magasin, mois par mois, par l'API de TF Buddy. Un mois clos lu une fois se garde ; le mois
 * en cours se relit après une heure ; un mois futur n'est pas lu.
 * @return array<string, array<string, array{ht: float, ttc: float}|null>>
 */
function mstVentes(array $sids, array $mois): array
{
    $auj = date('Y-m-d'); $courant = date('Y-m');
    $garde = [];
    try {
        foreach (Db::rows("SELECT `key`, value FROM ceo_app_setting WHERE `key` LIKE 'mstCa:%'") as $r) { $garde[(string) $r['key']] = json_decode((string) $r['value'], true); }
    } catch (Throwable $e) { /* sans garde : tout se relit */ }
    $out = []; $chemins = [];
    foreach ($sids as $sid) {
        foreach ($mois as $m) {
            if ($m > $courant) { $out[$sid][$m] = null; continue; }
            $g = $garde['mstCa:' . $sid . ':' . $m] ?? null;
            $clos = date('Y-m-t', strtotime($m . '-01')) < $auj;
            if (is_array($g) && isset($g['ht'], $g['ttc']) && ($clos || (int) ($g['quand'] ?? 0) > time() - MST_GARDE_COURANT)) {
                $out[$sid][$m] = ['ht' => (float) $g['ht'], 'ttc' => (float) $g['ttc']];
                continue;
            }
            $out[$sid][$m] = null;
            $fin = min(date('Y-m-t', strtotime($m . '-01')), $auj);
            $chemins[$sid . '|' . $m] = '/shops/' . $sid . '/statistics/sales/product-category-groups?' . http_build_query(['date_from' => $m . '-01', 'date_to' => $fin]);
        }
    }
    if ($chemins !== [] && class_exists('PanelApi') && PanelApi::configured()) {
        foreach (PanelApi::getParallele($chemins, 6) as $k => $r) {
            if (!is_array($r)) { continue; }
            [$sid, $m] = explode('|', (string) $k, 2);
            $ht = 0.0; $ttc = 0.0;
            foreach (analyseListe($r) as $l) { if (is_array($l)) { $ht += (float) ($l['sales_net'] ?? 0); $ttc += (float) ($l['sales_value'] ?? 0); } }
            $out[$sid][$m] = ['ht' => round($ht, 2), 'ttc' => round($ttc, 2)];
            try { Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['mstCa:' . $sid . ':' . $m, json_encode(['quand' => time(), 'ht' => round($ht, 2), 'ttc' => round($ttc, 2)])]); }
            catch (Throwable $e) { /* relu la prochaine fois */ }
        }
    }
    return $out;
}

/** La note Google de chaque magasin (la fiche du cockpit, Présence Google). */
function mstGoogle(): array
{
    $out = [];
    try {
        foreach (Db::rows('SELECT shop_id, rating_avg, rating_count FROM mar_avis_fiche') as $r) {
            $out[(string) $r['shop_id']] = ['note' => $r['rating_avg'] !== null ? round((float) $r['rating_avg'], 2) : null, 'avis' => (int) $r['rating_count']];
        }
    } catch (Throwable $e) { /* Présence Google absente : pas de note */ }
    return $out;
}

/**
 * Les tâches du mois, magasin par magasin (le relevé du Contrôle des tâches) : demandées, faites, et le nom de celles
 * pas faites. [taches, jours relevés du mois].
 */
function mstTaches(string $mois, string $faite): array
{
    $du = $mois . '-01'; $au = min(date('Y-m-t', strtotime($du)), date('Y-m-d', strtotime('-1 day')));
    if (function_exists('tachesSuiviTables')) { tachesSuiviTables(); }
    $ok = $faite === 'controlee' ? '(fait = 1 AND note IS NOT NULL AND note >= ' . MST_NOTE_CONTROLE . ')' : '(fait = 1)';
    $out = []; $jours = null;
    try {
        foreach (Db::rows('SELECT id_shop, COUNT(*) AS n, SUM(' . $ok . ') AS f FROM con_tache_jour WHERE jour BETWEEN ? AND ? GROUP BY id_shop', [$du, $au]) as $r) {
            $out[(string) $r['id_shop']] = ['attendues' => (int) $r['n'], 'faites' => (int) $r['f'], 'manquees' => []];
        }
        foreach (Db::rows('SELECT id_shop, nom, COUNT(*) AS n FROM con_tache_jour WHERE jour BETWEEN ? AND ? AND NOT ' . $ok . ' GROUP BY id_shop, nom ORDER BY n DESC, nom', [$du, $au]) as $r) {
            $s = (string) $r['id_shop'];
            if (isset($out[$s]) && count($out[$s]['manquees']) < 8) { $out[$s]['manquees'][] = [(string) $r['nom'], (int) $r['n']]; }
        }
        $j = Db::row('SELECT COUNT(*) AS n FROM con_tache_jour_etat WHERE jour BETWEEN ? AND ?', [$du, $au]);
        $jours = ['releves' => (int) ($j['n'] ?? 0), 'total' => $au >= $du ? (int) ((strtotime($au) - strtotime($du)) / 86400) + 1 : 0];
    } catch (Throwable $e) { /* relevé absent */ }
    return [$out, $jours];
}

/** Les visites du cadre du mois, magasin par magasin : attendues et terminées. */
function mstVisites(string $mois): array
{
    $out = [];
    if (!function_exists('vcAttendu')) { return $out; }
    try {
        foreach (vcAttendu($mois) as $l) {
            $s = (string) $l['shop'];
            $out[$s] ??= ['attendu' => 0, 'faites' => 0];
            $out[$s]['attendu'] += (int) $l['attendu'];
            $out[$s]['faites'] += min((int) $l['attendu'], (int) $l['faites']);
        }
    } catch (Throwable $e) { /* module des visites absent */ }
    return $out;
}

/** Le budget de chaque mois de la fenêtre (le budget négocié, à défaut le CA théorique), magasin par magasin. */
function mstBudgets(array $fenetre): array
{
    $out = [];
    $ans = array_values(array_unique(array_map(static fn ($m) => (int) substr($m, 0, 4), $fenetre)));
    try {
        foreach (Db::rows('SELECT shop_id, year, month, revenue_budget, ca_theorique FROM con_shop_month_perf WHERE year IN (' . implode(',', array_fill(0, count($ans), '?')) . ')', $ans) as $r) {
            $m = sprintf('%04d-%02d', (int) $r['year'], (int) $r['month']);
            if (!in_array($m, $fenetre, true)) { continue; }
            $v = (float) ($r['revenue_budget'] ?? 0) > 0 ? (float) $r['revenue_budget'] : ((float) ($r['ca_theorique'] ?? 0) > 0 ? (float) $r['ca_theorique'] : null);
            if ($v !== null) { $out[(string) $r['shop_id']][$m] = $v; }
        }
    } catch (Throwable $e) { /* pas de budget : pas d'objectif */ }
    return $out;
}

/** Tout, pour un mois. */
function mstDonnees(string $mois): array
{
    mstTables();
    $R = mstReglages();
    $F = mstFenetre($mois);
    $mags = mstMagasins();
    [$taches, $jours] = mstTaches($mois, $R['tacheFaite']);
    $chal = [];
    foreach (Db::rows('SELECT shop_id, cp, origine FROM con_master_chalandise ORDER BY shop_id, cp') as $r) { $chal[(string) $r['shop_id']][] = ['cp' => (string) $r['cp'], 'origine' => (string) $r['origine']]; }
    $masters = Db::rows('SELECT * FROM con_master WHERE actif = 1 ORDER BY id');
    foreach ($masters as &$x) { $x['jeton'] = mstJeton((int) $x['id'], (string) $x['sel']); }
    unset($x);
    return mstCalcul(['mois' => $mois, 'fenetre' => $F, 'reglages' => $R, 'magasins' => $mags, 'ventes' => mstVentes(array_keys($mags), $F),
        'google' => mstGoogle(), 'taches' => $taches, 'tachesJours' => $jours, 'visites' => mstVisites($mois), 'budgets' => mstBudgets($F),
        'masters' => $masters, 'cps' => Db::rows('SELECT m.cp, m.master_id, m.origine FROM con_master_cp m JOIN con_master x ON x.id = m.master_id AND x.actif = 1 ORDER BY m.cp'),
        'chalandise' => $chal, 'prevus' => mstPrevus()]) + ['lu' => date('c')];
}

/** Les magasins à ouvrir (con_master_magasin), actifs. */
function mstPrevus(): array
{
    return Db::rows('SELECT id, nom, cp, adresse, ouverture FROM con_master_magasin WHERE actif = 1 ORDER BY nom');
}

/**
 * Pour le CRM (et la carte) : les zones des Masters, les magasins ouverts et à ouvrir avec leur code postal et leur zone
 * de chalandise. Aucun chiffre, aucun lien personnel : le CRM le lit avec le jeton de service.
 */
function mstCarte(): array
{
    mstTables();
    $ms = Db::rows('SELECT id, nom, region, couleur FROM con_master WHERE actif = 1 ORDER BY id');
    $cps = [];
    foreach (Db::rows('SELECT m.cp, m.master_id, m.origine FROM con_master_cp m JOIN con_master x ON x.id = m.master_id AND x.actif = 1 ORDER BY m.cp') as $r) {
        $cps[(int) $r['master_id']][] = ['cp' => (string) $r['cp'], 'origine' => (string) $r['origine']];
    }
    $zone = [];
    foreach ($cps as $id => $L) { foreach ($L as $l) { $zone[$l['cp']] = $id; } }
    $chal = [];
    foreach (Db::rows('SELECT shop_id, cp, origine FROM con_master_chalandise ORDER BY shop_id, cp') as $r) { $chal[(string) $r['shop_id']][] = ['cp' => (string) $r['cp'], 'origine' => (string) $r['origine']]; }
    $mags = [];
    foreach (mstMagasins() as $sid => $m) {
        $mags[] = ['id' => (string) $sid, 'nom' => $m['nom'], 'court' => $m['court'], 'cp' => $m['cp'], 'statut' => 'ouvert',
            'master' => $zone[$m['cp']] ?? null, 'chalandise' => $chal[(string) $sid] ?? []];
    }
    foreach (mstPrevus() as $x) {
        $pid = 'p' . (int) $x['id'];
        $mags[] = ['id' => $pid, 'nom' => (string) $x['nom'], 'court' => (string) $x['nom'], 'cp' => (string) $x['cp'], 'statut' => 'a_ouvrir',
            'adresse' => (string) $x['adresse'], 'ouverture' => $x['ouverture'], 'master' => $zone[(string) $x['cp']] ?? null, 'chalandise' => $chal[$pid] ?? []];
    }
    return ['masters' => array_map(static fn ($x) => ['id' => (int) $x['id'], 'nom' => (string) $x['nom'], 'region' => (string) $x['region'],
        'couleur' => (string) (($x['couleur'] ?? '') ?: MST_COULEURS[max(0, (int) $x['id'] - 1) % count(MST_COULEURS)]), 'cps' => $cps[(int) $x['id']] ?? []], $ms),
        'magasins' => $mags, 'lu' => date('c')];
}

/** Les champs d'un magasin à ouvrir : [valeurs, null] ou [null, message]. */
function mstChampsMagasin(array $b, bool $creation): array
{
    $v = [];
    if ($creation || array_key_exists('nom', $b)) {
        $nom = trim((string) ($b['nom'] ?? ''));
        if ($nom === '' || mb_strlen($nom) > 120) { return [null, 'nom du magasin : de 1 à 120 caractères']; }
        $v['nom'] = $nom;
    }
    if ($creation || array_key_exists('cp', $b)) {
        $cp = trim((string) ($b['cp'] ?? ''));
        if (!preg_match('/^\d{4}$/', $cp)) { return [null, 'code postal du magasin : 4 chiffres']; }
        $v['cp'] = $cp;
    }
    if (array_key_exists('adresse', $b)) {
        $a = trim((string) ($b['adresse'] ?? ''));
        if (mb_strlen($a) > 200) { return [null, 'adresse : 200 caractères au plus']; }
        $v['adresse'] = $a;
    }
    if (array_key_exists('ouverture', $b)) {
        $d = trim((string) ($b['ouverture'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}$/', $d)) { $d .= '-01'; }
        if ($d !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || strtotime($d) === false)) { return [null, 'ouverture prévue : AAAA-MM ou AAAA-MM-JJ']; }
        $v['ouverture'] = $d === '' ? null : $d;
    }
    return [$v, null];
}

/** Un magasin à ouvrir, ajouté. */
function mstAjouterPrevu(array $v): int
{
    Db::exec('INSERT INTO con_master_magasin (nom, cp, adresse, ouverture, actif, cree_le) VALUES (?,?,?,?,1,?)',
        [$v['nom'], $v['cp'], $v['adresse'] ?? '', $v['ouverture'] ?? null, date('Y-m-d H:i:s')]);
    return (int) Db::pdo()->lastInsertId();
}

/** La zone de chalandise d'un magasin (ouvert ou à ouvrir), remplacée. */
function mstPoserChalandise(string $sid, array $L): void
{
    Db::exec('DELETE FROM con_master_chalandise WHERE shop_id = ?', [$sid]);
    $t = date('Y-m-d H:i:s');
    foreach ($L as $cp => $o) { Db::exec('INSERT INTO con_master_chalandise (shop_id, cp, origine, ajoute_le) VALUES (?,?,?,?)', [$sid, (string) $cp, $o, $t]); }
}

/** Les codes déjà pris par un autre Master (aucun Master : $id = 0). */
function mstConflits(int $id, array $L): array
{
    if ($L === []) { return []; }
    return Db::rows('SELECT c.cp, c.master_id, x.nom FROM con_master_cp c JOIN con_master x ON x.id = c.master_id WHERE c.master_id <> ? AND c.cp IN ('
        . implode(',', array_fill(0, count($L), '?')) . ')', array_merge([$id], array_map('strval', array_keys($L))));
}

/** Le nom d'un magasin ouvert ou à ouvrir ; null s'il n'existe pas. */
function mstNomMagasin(string $sid): ?string
{
    if (preg_match('/^p(\d+)$/', $sid, $m)) {
        $x = Db::row('SELECT nom FROM con_master_magasin WHERE id = ? AND actif = 1', [(int) $m[1]]);
        return $x === null ? null : (string) $x['nom'];
    }
    $v = viMagasins();
    return isset($v[$sid]) ? (string) $v[$sid]['court'] : null;
}

/* --- le lien personnel du Master ----------------------------------------------------------------------------------- */

function mstJeton(int $id, string $sel): string
{
    return substr(hash_hmac('sha256', 'master:' . $id . ':' . $sel, (string) setting('mastersJeton', '')), 0, 32);
}

/** Le Master d'un lien, s'il est bon. */
function mstParLien(array $src): ?array
{
    $id = (int) ($src['m'] ?? 0); $jeton = (string) ($src['jeton'] ?? '');
    if ($id <= 0 || !preg_match('/^[a-f0-9]{32}$/', $jeton) || (string) setting('mastersJeton', '') === '') { return null; }
    $x = Db::row('SELECT * FROM con_master WHERE id = ? AND actif = 1', [$id]);
    return $x !== null && hash_equals(mstJeton($id, (string) $x['sel']), $jeton) ? $x : null;
}

/* --- les routes ----------------------------------------------------------------------------------------------------- */

function mstErreur(int $code, string $m, array $plus = []): array
{
    http_response_code($code);
    return ['error' => $m] + $plus;
}

/** Les champs d'un Master envoyés : [valeurs, null] ou [null, message]. */
function mstChamps(array $b, bool $creation): array
{
    $v = [];
    if ($creation || array_key_exists('nom', $b)) {
        $nom = trim((string) ($b['nom'] ?? ''));
        if ($nom === '' || mb_strlen($nom) > 120) { return [null, 'nom : de 1 à 120 caractères']; }
        $v['nom'] = $nom;
    }
    if (array_key_exists('email', $b)) {
        $e = trim((string) ($b['email'] ?? ''));
        if ($e !== '' && (mb_strlen($e) > 160 || filter_var($e, FILTER_VALIDATE_EMAIL) === false)) { return [null, 'e-mail illisible']; }
        $v['email'] = $e === '' ? null : $e;
    }
    if (array_key_exists('region', $b)) {
        $r = trim((string) ($b['region'] ?? ''));
        if (mb_strlen($r) > 120) { return [null, 'nom de la zone : 120 caractères au plus']; }
        $v['region'] = $r;
    }
    if (array_key_exists('couleur', $b)) {
        $c = (string) ($b['couleur'] ?? '');
        if ($c !== '' && !preg_match('/^#[0-9A-Fa-f]{6}$/', $c)) { return [null, 'couleur : #RRGGBB']; }
        $v['couleur'] = $c === '' ? null : strtoupper($c);
    }
    if (array_key_exists('taux', $b)) {
        $t = $b['taux'];
        if ($t === null || $t === '') { $v['taux'] = null; }
        elseif (!is_numeric($t) || (float) $t < 0 || (float) $t > 10) { return [null, 'taux : de 0 à 10 %, ou vide pour le taux général']; }
        else { $v['taux'] = round((float) $t, 2); }
    }
    if (array_key_exists('depuis', $b)) {
        $d = (string) ($b['depuis'] ?? '');
        if ($d !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || strtotime($d) === false)) { return [null, 'depuis : AAAA-MM-JJ']; }
        $v['depuis'] = $d === '' ? null : $d;
    }
    return [$v, null];
}

/** La liste {cp, origine} envoyée, nettoyée : [liste, null] ou [null, message]. */
function mstCodes(mixed $L): array
{
    if (!is_array($L) || !array_is_list($L) || count($L) > 1200) { return [null, 'cps : une liste de 1 200 codes au plus']; }
    $out = [];
    foreach ($L as $x) {
        $cp = is_array($x) ? (string) ($x['cp'] ?? '') : (string) $x;
        $o = is_array($x) ? (string) ($x['origine'] ?? 'manuel') : 'manuel';
        if (!preg_match('/^\d{4}$/', $cp)) { return [null, 'code postal illisible : ' . mb_substr($cp, 0, 12)]; }
        if (!in_array($o, MST_ORIGINES, true)) { $o = 'manuel'; }
        $out[$cp] = $o;
    }
    ksort($out);
    return [$out, null];
}

function mstMasterActif(int $id): ?array
{
    return Db::row('SELECT * FROM con_master WHERE id = ? AND actif = 1', [$id]);
}

/** Les routes du siège /masters… ; null si le chemin n'est pas à elles. */
function mstRoute(string $method, string $path): ?array
{
    if ($path !== '/masters' && !str_starts_with($path, '/masters/')) { return null; }
    mstTables();
    if ($method === 'GET' && $path === '/masters') { return mstDonnees(mstMoisDemande()); }
    if ($method === 'GET' && $path === '/masters/reglages') { return ['reglages' => mstReglages(), 'defaut' => mstReglagesDefaut()]; }
    if ($method === 'PUT' && $path === '/masters/reglages') {
        [$r, $e] = mstValiderReglages(body()['reglages'] ?? null);
        if ($r === null) { return mstErreur(422, $e); }
        Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['mastersReglages', json_encode($r)]);
        journalAdd('Siège', 'Franchisés Master', null, 'Réglages de la rémunération : taux ' . str_replace('.', ',', (string) $r['taux']) . ' %, '
            . implode(', ', array_map(static fn ($c) => MST_CRITERES[$c['k']] . ' ' . $c['poids'] . ' %', $r['criteres'])));
        return ['ok' => true, 'reglages' => $r];
    }
    if ($method === 'POST' && $path === '/masters') {
        [$v, $e] = mstChamps(body(), true);
        if ($v === null) { return mstErreur(422, $e); }
        $n = (int) (Db::row('SELECT COUNT(*) AS n FROM con_master')['n'] ?? 0);
        Db::exec('INSERT INTO con_master (nom, email, region, couleur, taux, depuis, sel, actif, cree_le) VALUES (?,?,?,?,?,?,?,1,?)',
            [$v['nom'], $v['email'] ?? null, $v['region'] ?? '', $v['couleur'] ?? MST_COULEURS[$n % count(MST_COULEURS)], $v['taux'] ?? null,
                $v['depuis'] ?? date('Y-m-d'), bin2hex(random_bytes(8)), date('Y-m-d H:i:s')]);
        $id = (int) Db::pdo()->lastInsertId();
        journalAdd('Siège', 'Franchisés Master', null, 'Master ajouté : ' . $v['nom']);
        return ['ok' => true, 'id' => $id];
    }
    if (preg_match('#^/masters/(\d+)(/zone|/retirer|/lien)?$#', $path, $m)) {
        $id = (int) $m[1]; $quoi = $m[2] ?? '';
        $x = mstMasterActif($id);
        if ($x === null) { return mstErreur(404, 'Master inconnu'); }
        if ($method === 'PUT' && $quoi === '') {
            [$v, $e] = mstChamps(body(), false);
            if ($v === null) { return mstErreur(422, $e); }
            if ($v === []) { return ['ok' => true]; }
            $set = implode(', ', array_map(static fn ($k) => $k . ' = ?', array_keys($v)));
            Db::exec('UPDATE con_master SET ' . $set . ', maj_le = ? WHERE id = ?', array_merge(array_values($v), [date('Y-m-d H:i:s'), $id]));
            journalAdd('Siège', 'Franchisés Master', null, 'Master modifié : ' . ($v['nom'] ?? $x['nom']));
            return ['ok' => true];
        }
        if ($method === 'POST' && $quoi === '/retirer') {
            Db::exec('DELETE FROM con_master_cp WHERE master_id = ?', [$id]);
            Db::exec('UPDATE con_master SET actif = 0, maj_le = ? WHERE id = ?', [date('Y-m-d H:i:s'), $id]);
            journalAdd('Siège', 'Franchisés Master', null, 'Master retiré : ' . $x['nom'] . ' (sa zone est libérée)');
            return ['ok' => true];
        }
        if ($method === 'POST' && $quoi === '/lien') {
            Db::exec('UPDATE con_master SET sel = ?, maj_le = ? WHERE id = ?', [bin2hex(random_bytes(8)), date('Y-m-d H:i:s'), $id]);
            journalAdd('Siège', 'Franchisés Master', null, 'Nouveau lien /masterzone/ pour ' . $x['nom'] . ' (l’ancien ne vaut plus)');
            $y = mstMasterActif($id);
            return ['ok' => true, 'jeton' => mstJeton($id, (string) $y['sel'])];
        }
        if ($method === 'PUT' && $quoi === '/zone') {
            [$L, $e] = mstCodes(body()['cps'] ?? null);
            if ($L === null) { return mstErreur(422, $e); }
            if ($L !== []) {
                $pris = mstConflits($id, $L);
                if ($pris !== []) {
                    return mstErreur(409, count($pris) . ' code' . (count($pris) > 1 ? 's sont' : ' est') . ' déjà dans la zone d’un autre Master',
                        ['conflits' => array_map(static fn ($r) => ['cp' => (string) $r['cp'], 'master' => (string) $r['nom']], $pris)]);
                }
            }
            Db::exec('DELETE FROM con_master_cp WHERE master_id = ?', [$id]);
            $t = date('Y-m-d H:i:s');
            foreach ($L as $cp => $o) { Db::exec('INSERT INTO con_master_cp (cp, master_id, origine, ajoute_le) VALUES (?,?,?,?)', [(string) $cp, $id, $o, $t]); }
            journalAdd('Siège', 'Franchisés Master', null, 'Zone de ' . $x['nom'] . ' : ' . count($L) . ' code' . (count($L) > 1 ? 's' : '') . ' postaux');
            return ['ok' => true, 'codes' => count($L)];
        }
        return mstErreur(405, 'méthode non prise en charge');
    }
    if ($method === 'PUT' && preg_match('#^/masters/chalandise/(\w{1,8})$#', $path, $m)) {
        $sid = $m[1];
        $nom = mstNomMagasin($sid);
        if ($nom === null) { return mstErreur(404, 'magasin inconnu'); }
        [$L, $e] = mstCodes(body()['cps'] ?? null);
        if ($L === null) { return mstErreur(422, $e); }
        mstPoserChalandise($sid, $L);
        journalAdd('Siège', 'Franchisés Master', null, 'Zone de chalandise de ' . $nom . ' : ' . count($L) . ' code' . (count($L) > 1 ? 's' : '') . ' postaux');
        return ['ok' => true, 'codes' => count($L)];
    }
    if ($method === 'GET' && $path === '/masters/carte') { return mstCarte(); }
    if ($method === 'POST' && $path === '/masters/magasins') {
        [$v, $e] = mstChampsMagasin(body(), true);
        if ($v === null) { return mstErreur(422, $e); }
        $pid = mstAjouterPrevu($v);
        journalAdd('Siège', 'Franchisés Master', null, 'Magasin à ouvrir ajouté : ' . $v['nom'] . ' (' . $v['cp'] . ')');
        return ['ok' => true, 'id' => 'p' . $pid];
    }
    if (preg_match('#^/masters/magasins/p(\d+)(/retirer)?$#', $path, $m)) {
        $pid = (int) $m[1];
        $x = Db::row('SELECT * FROM con_master_magasin WHERE id = ? AND actif = 1', [$pid]);
        if ($x === null) { return mstErreur(404, 'magasin à ouvrir inconnu'); }
        if ($method === 'POST' && ($m[2] ?? '') === '/retirer') {
            Db::exec('UPDATE con_master_magasin SET actif = 0, maj_le = ? WHERE id = ?', [date('Y-m-d H:i:s'), $pid]);
            journalAdd('Siège', 'Franchisés Master', null, 'Magasin à ouvrir retiré : ' . $x['nom']);
            return ['ok' => true];
        }
        if ($method === 'PUT' && ($m[2] ?? '') === '') {
            [$v, $e] = mstChampsMagasin(body(), false);
            if ($v === null) { return mstErreur(422, $e); }
            if ($v === []) { return ['ok' => true]; }
            $set = implode(', ', array_map(static fn ($k) => $k . ' = ?', array_keys($v)));
            Db::exec('UPDATE con_master_magasin SET ' . $set . ', maj_le = ? WHERE id = ?', array_merge(array_values($v), [date('Y-m-d H:i:s'), $pid]));
            journalAdd('Siège', 'Franchisés Master', null, 'Magasin à ouvrir modifié : ' . ($v['nom'] ?? $x['nom']));
            return ['ok' => true];
        }
        return mstErreur(405, 'méthode non prise en charge');
    }
    if ($method === 'POST' && $path === '/masters/assistant') { return mstAssistant(body()); }
    return mstErreur(404, 'route inconnue');
}

/**
 * L'assistant « Ajouter un Master », en une transaction : le Master, sa zone, les zones de chalandise des magasins de
 * la zone, les magasins à ouvrir et les leurs. Rien n'est écrit si une partie est refusée.
 */
function mstAssistant(array $b): array
{
    [$v, $e] = mstChamps(is_array($b['master'] ?? null) ? $b['master'] : [], true);
    if ($v === null) { return mstErreur(422, $e); }
    [$L, $e] = mstCodes($b['cps'] ?? []);
    if ($L === null) { return mstErreur(422, $e); }
    $pris = mstConflits(0, $L);
    if ($pris !== []) {
        return mstErreur(409, count($pris) . ' code' . (count($pris) > 1 ? 's sont' : ' est') . ' déjà dans la zone d’un autre Master',
            ['conflits' => array_map(static fn ($r) => ['cp' => (string) $r['cp'], 'master' => (string) $r['nom']], $pris)]);
    }
    $chal = [];
    foreach ((is_array($b['chalandises'] ?? null) ? $b['chalandises'] : []) as $sid => $cps) {
        $sid = (string) $sid;
        if (mstNomMagasin($sid) === null) { return mstErreur(422, 'magasin inconnu : ' . mb_substr($sid, 0, 12)); }
        [$C, $e] = mstCodes($cps);
        if ($C === null) { return mstErreur(422, $e); }
        $chal[$sid] = $C;
    }
    $nouveaux = [];
    $N = $b['nouveaux'] ?? [];
    if (!is_array($N) || !array_is_list($N) || count($N) > 30) { return mstErreur(422, 'nouveaux : une liste de 30 magasins au plus'); }
    foreach ($N as $i => $x) {
        [$w, $e] = mstChampsMagasin(is_array($x) ? $x : [], true);
        if ($w === null) { return mstErreur(422, 'magasin à ouvrir n° ' . ($i + 1) . ' : ' . $e); }
        [$C, $e] = mstCodes(is_array($x) ? ($x['cps'] ?? []) : []);
        if ($C === null) { return mstErreur(422, 'magasin à ouvrir n° ' . ($i + 1) . ' : ' . $e); }
        $nouveaux[] = [$w, $C];
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $n = (int) (Db::row('SELECT COUNT(*) AS n FROM con_master')['n'] ?? 0);
        Db::exec('INSERT INTO con_master (nom, email, region, couleur, taux, depuis, sel, actif, cree_le) VALUES (?,?,?,?,?,?,?,1,?)',
            [$v['nom'], $v['email'] ?? null, $v['region'] ?? '', $v['couleur'] ?? MST_COULEURS[$n % count(MST_COULEURS)], $v['taux'] ?? null,
                $v['depuis'] ?? date('Y-m-d'), bin2hex(random_bytes(8)), date('Y-m-d H:i:s')]);
        $id = (int) $pdo->lastInsertId();
        $t = date('Y-m-d H:i:s');
        foreach ($L as $cp => $o) { Db::exec('INSERT INTO con_master_cp (cp, master_id, origine, ajoute_le) VALUES (?,?,?,?)', [(string) $cp, $id, $o, $t]); }
        foreach ($chal as $sid => $C) { mstPoserChalandise($sid, $C); }
        $ids = [];
        foreach ($nouveaux as [$w, $C]) { $pid = 'p' . mstAjouterPrevu($w); $ids[] = $pid; mstPoserChalandise($pid, $C); }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    journalAdd('Siège', 'Franchisés Master', null, 'Master ajouté par l’assistant : ' . $v['nom'] . ', ' . count($L) . ' codes postaux'
        . ($nouveaux ? ', ' . count($nouveaux) . ' magasin' . (count($nouveaux) > 1 ? 's' : '') . ' à ouvrir' : '')
        . ($chal ? ', ' . count($chal) . ' zone' . (count($chal) > 1 ? 's' : '') . ' de chalandise' : ''));
    $y = mstMasterActif($id);
    return ['ok' => true, 'id' => $id, 'jeton' => mstJeton($id, (string) $y['sel']), 'nouveaux' => $ids];
}

/** La route publique de /masterzone/ : le lien personnel du Master est sa clé ; null si le chemin n'est pas à elle. */
function mstRoutePublique(string $method, string $path): ?array
{
    if ($path !== '/masterzone/public') { return null; }
    if ($method !== 'GET') { return mstErreur(405, 'lecture seule'); }
    mstTables();
    $x = mstParLien($_GET);
    if ($x === null) { return mstErreur(403, 'Ce lien n’est pas (ou plus) valable. Demandez un nouveau lien au siège.', ['lien' => true]); }
    $v = mstVueMaster(mstDonnees(mstMoisDemande()), (int) $x['id']);
    return $v ?? mstErreur(404, 'Master inconnu');
}
