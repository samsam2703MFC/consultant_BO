<?php
declare(strict_types=1);

/**
 * Cockpit du siège — Vérification › Frais fixes (05/12/2026, maquette consultant/docs/maquettes/frais-fixes, v3).
 *
 * Sam : « dans le dashboard consultant je dois avoir un poste où je vérifie (et corrige) les frais fixes de chaque
 * magasin » ; « la marque donne la structure et [les franchisés] doivent remplir » ; « ce qui est hors structure, je
 * l'efface à la main via le dashboard consultant ». La structure elle-même (groupes, postes, TVA, publication, calcul
 * d'un mois) est partagée : shared/src/frais_structure.php. Ici, les routes du cockpit, siège seul (`/frais-fixes` n'est
 * pas un écran de magasin, shared/src/acces.php) :
 *
 *   GET  /frais-fixes[?mois=AAAA-MM]             la structure à l'édition, et le mois de chaque magasin face à la structure publiée
 *   PUT  /frais-fixes/structure {structure}      le brouillon gardé
 *   POST /frais-fixes/structure/reprendre {structure, mois}   le brouillon complété des postes vus chez Halle, puis Sombreffe (rien n'est gardé)
 *   POST /frais-fixes/structure/publier {structure}           la structure donnée aux magasins (Trésorerie › Frais du dashboard) ;
 *                                                             ses postes deviennent des types de frais de TF Buddy (ffxTypes)
 *   POST /frais-fixes/corriger {shop, mois, poste, montant}   le montant d'un poste corrigé dans TF Buddy
 *   POST /frais-fixes/rattacher {shop, mois, ligne, poste}    une ligne hors structure prend le nom d'un poste
 *   POST /frais-fixes/cumuler {libelle, poste[, shop]}        « toujours » : le libellé compte dans ce poste, partout (la structure)
 *   POST /frais-fixes/reecrire {shop, mois}                   les lignes du mois prennent le nom et le type de leur poste dans TF Buddy
 *   POST /frais-fixes/effacer {shop, mois, lignes: [id]}      des lignes hors structure supprimées dans TF Buddy
 *   POST /frais-fixes/verifier {shop, mois, verifie}          le mois du magasin marqué vérifié, ou plus
 *
 * Les frais se lisent et s'écrivent par l'API de TF Buddy, avec le compte du cockpit : c'est l'exception voulue (Sam,
 * 05/12/2026) à la règle du dashboard, où les frais ne s'écrivent qu'avec le compte du magasin. Avant chaque écriture, le
 * mois du magasin est relu : seule une ligne qui y est, et du bon côté de la structure, est touchée. Une écriture restée
 * sans réponse est incertaine : rien n'est rejoué, l'écran dit de relire.
 *
 * Tables : `con_frais_fixes_corr` (une correction : ce que le franchisé avait saisi, ce que le siège a retenu — pour le
 * montant barré du cockpit ; le franchisé, lui, ne voit que le montant) et `con_frais_fixes_verif` (un mois vérifié, avec
 * l'empreinte de ce qui a été vérifié : un montant qui change ensuite se voit).
 * Lecture des lignes : les fonctions du dashboard (panel/src/frais.php : phListeDuMagasin, phDetailLignes).
 * Tests : php consultant/bin/tests_frais_fixes.php.
 */

const FFX_EFFACER_MAX = 60;      // lignes effacées d'un geste
const FFX_REPRISE_MOIS = 3;      // « Reprendre de Halle et Sombreffe » : le mois choisi et les deux d'avant
const FFX_REECRIRE_MAX = 60;     // lignes réécrites d'un appel (le reste au suivant)

function ffxTables(): void
{
    static $fait = false;
    if ($fait) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS con_frais_fixes_corr ('
        . 'shop_id VARCHAR(16) NOT NULL,'
        . 'mois CHAR(7) NOT NULL,'
        . 'poste VARCHAR(16) NOT NULL,'           // l'identifiant du poste dans la structure
        . 'saisi DECIMAL(12,2) NULL,'             // ce que le franchisé avait saisi ; NULL : rien
        . 'retenu DECIMAL(12,2) NULL,'            // ce que le siège a écrit dans TF Buddy ; NULL : le poste vidé
        . 'corrige_le DATETIME NOT NULL,'
        . 'corrige_par VARCHAR(120) NULL,'
        . 'PRIMARY KEY (shop_id, mois, poste)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS con_frais_fixes_verif ('
        . 'shop_id VARCHAR(16) NOT NULL,'
        . 'mois CHAR(7) NOT NULL,'
        . 'verifie_le DATETIME NOT NULL,'
        . 'verifie_par VARCHAR(120) NULL,'
        . 'empreinte CHAR(32) NOT NULL,'          // les montants et les lignes hors structure du jour de la vérification
        . 'PRIMARY KEY (shop_id, mois)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

function ffxErreur(int $code, string $m, array $plus = []): array
{
    http_response_code($code);
    return ['ok' => false, 'error' => $m] + $plus;
}

/** Le nom de qui écrit (la session), pour les corrections et le journal. */
function ffxQui(): ?string
{
    $qui = function_exists('accesIdentite') ? accesIdentite() : null;
    return is_array($qui) && isset($qui['nom']) ? mb_substr((string) $qui['nom'], 0, 120) : null;
}

/** Un mois AAAA-MM lisible (de janvier 2020 à décembre de l'année prochaine) ; null sinon. */
function ffxMois(mixed $v): ?string
{
    $m = is_string($v) ? trim($v) : '';
    return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) && $m >= '2020-01' && $m <= ((int) date('Y') + 1) . '-12' ? $m : null;
}

/** Le mois demandé, sinon le dernier mois clos : on vérifie un mois fini. */
function ffxMoisDemande(mixed $v): string
{
    return ffxMois($v) ?? date('Y-m', (int) strtotime(date('Y-m-01') . ' -1 month'));
}

function ffxMoisLib(string $ym): string
{
    $n = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return $n[(int) substr($ym, 5, 2) - 1] . ' ' . substr($ym, 0, 4);
}

/** Les magasins ouverts : [id => nom court] (le cockpit, viMagasins). */
function ffxMagasins(): array
{
    $out = [];
    foreach (function_exists('viMagasins') ? viMagasins() : [] as $sid => $m) {
        if ((int) $sid > 0) { $out[(int) $sid] = (string) ($m['court'] ?? $m['nom'] ?? ('Magasin ' . $sid)); }
    }
    return $out;
}

/** Deux montants égaux au centime (deux absences le sont aussi). */
function ffxEgal(mixed $a, mixed $b): bool
{
    if ($a === null || $b === null) { return $a === null && $b === null; }
    return abs((float) $a - (float) $b) < 0.005;
}

/** L'écriture dans TF Buddy avec le compte du cockpit, à la forme de ffPoserMontant : ['code', 'corps']. */
function ffxEcrire(): Closure
{
    return static function (string $methode, string $chemin, ?array $corps): array {
        $r = PanelApi::requete($methode, $chemin, $corps, 25);
        return ['code' => (int) ($r['code'] ?? 0), 'corps' => $r['data'] ?? null];
    };
}

/** Les lignes d'une réponse de frais de TF Buddy pour un magasin, par liste blanche (phDetailLignes). */
function ffxDetail(mixed $r, int $shop): ?array
{
    return is_array($r) ? phDetailLignes(phListeDuMagasin($r, $shop), $shop) : null;
}

/** L'empreinte de ce qui se vérifie : le montant de chaque poste et les lignes hors structure. */
function ffxEmpreinte(array $vue): string
{
    $p = [];
    foreach ($vue['groupes'] as $g) { foreach ($g['postes'] as $x) { $p[$x['id']] = $x['montant'] === null ? null : number_format((float) $x['montant'], 2, '.', ''); } }
    ksort($p);
    $h = array_map(static fn ($l) => $l['id'] . ':' . number_format((float) $l['montant'], 2, '.', ''), $vue['hors']);
    sort($h);
    return md5((string) json_encode([$p, $h]));
}

/** Les corrections encore vraies posées sur une vue : le poste dont TF Buddy porte toujours le montant retenu. */
function ffxAvecCorrections(array $vue, array $corr): array
{
    foreach ($vue['groupes'] as $i => $g) {
        foreach ($g['postes'] as $j => $p) {
            $c = $corr[$p['id']] ?? null;
            if ($c !== null && ffxEgal($c['retenu'], $p['montant'])) { $vue['groupes'][$i]['postes'][$j]['corrige'] = ['saisi' => $c['saisi'], 'le' => $c['le'], 'par' => $c['par']]; }
        }
    }
    return $vue;
}

/** GET /frais-fixes : la structure à l'édition, les types de TF Buddy, et le mois de chaque magasin face à la structure publiée. */
function ffxDonnees(string $ym): array
{
    $L = ffLire();
    $S = $L['publie'];
    $mag = ffxMagasins();
    $out = ['mois' => $ym, 'moisLib' => ffxMoisLib($ym), 'clos' => ffMoisClos($ym), 'taux' => PH_TAUX,
        'types' => function_exists('phTypesFrais') ? phTypesFrais() : [],
        'structure' => ['edition' => $L['brouillon'] ?? $S ?? ['groupes' => ffGroupesDefaut(), 'postes' => []],
            'brouillon' => $L['brouillon'] !== null, 'publiee' => $S !== null, 'publieLe' => $L['publieLe'], 'publiePar' => $L['publiePar'],
            // Le type de frais de TF Buddy que tient chaque poste publié : un poste renommé renommera son type.
            'tenus' => (object) array_column(array_filter($S['postes'] ?? [], static fn ($p) => !empty($p['retenu']) && (int) ($p['type'] ?? 0) > 0), 'type', 'id')],
        'magasins' => []];
    $lus = [];
    $ca = [];
    if ($S !== null && $mag !== [] && class_exists('PanelApi') && PanelApi::configured()) {
        $ch = [];
        foreach ($mag as $sid => $_) { $ch[(string) $sid] = '/shops/' . $sid . '/costs?period=' . $ym; }
        $lus = PanelApi::getParallele($ch, 6);
        $ca = ffCaHt(array_keys($mag), $ym);
    } elseif ($S !== null) {
        $out['indispo'] = 'compte de TF Buddy non configuré';
    }
    $corr = []; $verif = [];
    if ($S !== null) {
        try {
            ffxTables();
            foreach (Db::rows('SELECT shop_id, poste, saisi, retenu, corrige_le, corrige_par FROM con_frais_fixes_corr WHERE mois = ?', [$ym]) as $r) {
                $corr[(int) $r['shop_id']][(string) $r['poste']] = ['saisi' => $r['saisi'] === null ? null : (float) $r['saisi'], 'retenu' => $r['retenu'] === null ? null : (float) $r['retenu'],
                    'le' => (string) $r['corrige_le'], 'par' => $r['corrige_par'] !== null ? (string) $r['corrige_par'] : null];
            }
            foreach (Db::rows('SELECT shop_id, verifie_le, verifie_par, empreinte FROM con_frais_fixes_verif WHERE mois = ?', [$ym]) as $r) { $verif[(int) $r['shop_id']] = $r; }
        } catch (Throwable $e) { /* sans tables : ni correction ni vérification */ }
    }
    foreach ($mag as $sid => $nom) {
        $m = ['id' => $sid, 'nom' => $nom];
        if ($S !== null) {
            $detail = ffxDetail($lus[(string) $sid] ?? null, $sid);
            $m['lu'] = $detail !== null;
            $m['caHt'] = $ca[$sid] ?? null;
            if ($detail !== null) {
                $vue = ffVue($S, $detail, $m['caHt']);
                $m['aReecrire'] = count(ffAReecrire($S, $detail));   // lignes qui ne portent pas le nom et le type de leur poste
                $v = $verif[$sid] ?? null;
                $m['verif'] = $v === null ? null : ['le' => (string) $v['verifie_le'], 'par' => $v['verifie_par'] !== null ? (string) $v['verifie_par'] : null, 'aJour' => (string) $v['empreinte'] === ffxEmpreinte($vue)];
                $m['vue'] = ffxAvecCorrections($vue, $corr[$sid] ?? []);
            }
        }
        $out['magasins'][] = $m;
    }
    return $out;
}

/**
 * Avant une écriture : la structure publiée, le magasin, le mois, et le mois du magasin relu dans TF Buddy. Rend
 * ['S', 'detail', 'shop', 'mois', 'nom'] ou ['refus' => la réponse].
 */
function ffxAvant(array $b): array
{
    $shop = is_numeric($b['shop'] ?? null) ? (int) $b['shop'] : 0;
    $mois = ffxMois($b['mois'] ?? null);
    if ($shop <= 0 || $mois === null) { return ['refus' => ffxErreur(400, 'Magasin et mois attendus.')]; }
    $mag = ffxMagasins();
    if (!isset($mag[$shop])) { return ['refus' => ffxErreur(404, 'Magasin inconnu.')]; }
    $S = ffPubliee();
    if ($S === null) { return ['refus' => ffxErreur(409, 'La structure n’est pas publiée.')]; }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return ['refus' => ffxErreur(503, 'Compte de TF Buddy non configuré.')]; }
    $detail = ffxDetail(PanelApi::get('/shops/' . $shop . '/costs?period=' . $mois), $shop);
    if ($detail === null) { return ['refus' => ffxErreur(502, 'TF Buddy ne rend pas les frais de ' . ffxMoisLib($mois) . ' : rien n’est écrit. Relisez.')]; }
    return ['S' => $S, 'detail' => $detail, 'shop' => $shop, 'mois' => $mois, 'nom' => $mag[$shop]];
}

/** Après une écriture : les gardes du dashboard et du P&L du magasin pour ce mois se relisent. */
function ffxOublier(int $shop, string $mois): void
{
    if (function_exists('phOublierFrais')) { phOublierFrais($shop, [$mois]); }
}

/** Un refus ou un silence de TF Buddy, dit au siège. */
function ffxEchec(array $r, string $quoi): array
{
    if (!empty($r['incertain'])) { return ffxErreur(504, 'TF Buddy n’a pas répondu : issue incertaine, relisez le mois avant de recommencer.', ['incertain' => true, 'relire' => true]); }
    return ffxErreur(502, 'TF Buddy refuse ' . $quoi . ' (' . (string) ($r['erreur'] ?? 'sans réponse') . ').', ['relire' => true]);
}

function ffxEur(?float $v): string
{
    return $v === null ? 'rien' : number_format($v, 2, ',', ' ') . ' €';
}

/**
 * Les postes retenus deviennent des types de frais de TF Buddy (Sam, 05/12/2026 : « écrire les postes en TF Buddy pour ne
 * pas créer de doublon »). La liste des types est relue, puis pour chaque poste retenu : le type qui porte déjà son nom
 * est repris ; sinon, un poste renommé depuis la dernière publication renomme son type (`PATCH /costs/{id}`) ; sinon le
 * type est créé (`POST /costs {name}`). Jamais deux types du même nom : on cherche avant de créer, et une création restée
 * sans réponse se tranche en relisant la liste. $avant : la structure publiée d'avant (les types que les postes tenaient).
 * Rend ['S' => la structure avec ses types, 'crees' => [noms], 'renommes' => [[avant, après]]] ou ['refus' => réponse] ;
 * après un refus, ce qui est déjà créé reste dans TF Buddy et sera repris par son nom à la publication suivante.
 */
function ffxTypes(array $S, ?array $avant): array
{
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return ['refus' => ffxErreur(503, 'Compte de TF Buddy non configuré : rien n’est publié.')]; }
    $lire = static function (): ?array {
        $r = PanelApi::get('/costs');
        if (!is_array($r)) { return null; }
        $parNom = []; $parId = [];
        foreach (phTypesLus($r) as $t) { if ((int) $t['id'] > 0) { $parNom[phCle((string) $t['nom'])] ??= (int) $t['id']; $parId[(int) $t['id']] = (string) $t['nom']; } }
        return [$parNom, $parId];
    };
    @set_time_limit(180);   // un appel par type à créer ou à renommer
    $T = $lire();
    if ($T === null) { return ['refus' => ffxErreur(502, 'TF Buddy ne rend pas ses types de frais : rien n’est publié.')]; }
    [$parNom, $parId] = $T;
    $tenus = [];
    foreach (is_array($avant['postes'] ?? null) ? $avant['postes'] : [] as $p) { if (!empty($p['retenu']) && (int) ($p['type'] ?? 0) > 0) { $tenus[(string) $p['id']] = (int) $p['type']; } }
    $ecrire = ffxEcrire();
    $crees = []; $renommes = []; $pris = []; $reste = [];
    $refus = static function (int $code, string $m, array $plus = []) use (&$crees, &$renommes): array {
        if ($crees !== [] || $renommes !== []) {
            if (function_exists('phTypesFrais')) { phTypesFrais(true); }
            $fait = ($crees !== [] ? 'créés : ' . implode(', ', $crees) : '') . ($crees !== [] && $renommes !== [] ? ' ; ' : '') . ($renommes !== [] ? 'renommés : ' . implode(', ', array_map(static fn ($x) => $x[0] . ' → ' . $x[1], $renommes)) : '');
            journalAdd('Siège', 'Frais fixes', null, 'Types de frais de TF Buddy, publication interrompue — ' . $fait);
            $m .= ' Déjà dans TF Buddy (' . $fait . ') : ils seront repris à la prochaine publication.';
        }
        return ['refus' => ffxErreur($code, $m, $plus)];
    };
    foreach ($S['postes'] as $i => $p) {
        if (empty($p['retenu'])) { continue; }
        $id = $parNom[phCle((string) $p['nom'])] ?? null;
        if ($id === null) { $reste[] = $i; continue; }
        $S['postes'][$i]['type'] = $id; $pris[$id] = true;
    }
    foreach ($reste as $i) {
        $p = $S['postes'][$i]; $nom = (string) $p['nom'];
        $id = $tenus[(string) $p['id']] ?? null;
        if ($id !== null && isset($parId[$id]) && !isset($pris[$id])) {
            $r = $ecrire('PATCH', '/costs/' . $id, ['name' => $nom]);
            if (!ffOk($r)) {
                return (int) $r['code'] === 0
                    ? $refus(504, 'TF Buddy n’a pas répondu en renommant le type « ' . $parId[$id] . ' » : rien n’est publié, publiez à nouveau.', ['incertain' => true])
                    : $refus(502, 'TF Buddy refuse de renommer le type « ' . $parId[$id] . ' » en « ' . $nom . ' » (' . ffMotif($r) . ') : rien n’est publié.');
            }
            $renommes[] = [$parId[$id], $nom]; $pris[$id] = true; $S['postes'][$i]['type'] = $id;
            continue;
        }
        $r = $ecrire('POST', '/costs', ['name' => $nom]);
        if (!ffOk($r) && (int) $r['code'] !== 0) { return $refus(502, 'TF Buddy refuse de créer le type de frais « ' . $nom . ' » (' . ffMotif($r) . ') : rien n’est publié.'); }
        $c = is_array($r['corps'] ?? null) ? $r['corps'] : [];
        $neuf = null;
        foreach ([$c['inserted_id'] ?? null, $c['id'] ?? null, is_array($c['data'] ?? null) ? ($c['data']['id'] ?? $c['data']['inserted_id'] ?? null) : null] as $v) { if ($neuf === null && is_numeric($v) && (int) $v > 0) { $neuf = (int) $v; } }
        if ($neuf === null || isset($pris[$neuf])) {
            // Sans numéro lisible, ou sans réponse : la liste relue dit si le type existe — jamais une seconde création à l'aveugle.
            $T2 = $lire();
            $neuf = $T2 === null ? null : ($T2[0][phCle($nom)] ?? null);
            if ($neuf === null || isset($pris[$neuf])) {
                return (int) $r['code'] === 0
                    ? $refus(504, 'TF Buddy n’a pas répondu en créant le type de frais « ' . $nom . ' » : rien n’est publié, publiez à nouveau.', ['incertain' => true])
                    : $refus(502, 'Le type de frais « ' . $nom . ' » ne se retrouve pas dans TF Buddy après sa création : rien n’est publié.');
            }
        }
        $crees[] = $nom; $pris[$neuf] = true; $S['postes'][$i]['type'] = $neuf;
    }
    if (($crees !== [] || $renommes !== []) && function_exists('phTypesFrais')) { phTypesFrais(true); }
    return ['S' => $S, 'crees' => $crees, 'renommes' => $renommes];
}

/** POST /frais-fixes/corriger {shop, mois, poste, montant} — le montant d'un poste, écrit dans TF Buddy à la place de celui du franchisé. */
function ffxCorriger(array $b): array
{
    $A = ffxAvant($b);
    if (isset($A['refus'])) { return $A['refus']; }
    $montant = $b['montant'] ?? null;
    if ($montant === '') { $montant = null; }
    if ($montant !== null && (!is_numeric($montant) || (float) $montant < 0 || (float) $montant > FF_MONTANT_MAX)) { return ffxErreur(422, 'Le montant : un nombre positif, ou vide.'); }
    $montant = $montant === null || (float) $montant <= 0 ? null : round((float) $montant, 2);
    $pid = is_string($b['poste'] ?? null) ? $b['poste'] : '';
    $poste = null;
    foreach ($A['S']['postes'] as $p) { if (!empty($p['retenu']) && (string) $p['id'] === $pid) { $poste = $p; } }
    if ($poste === null) { return ffxErreur(404, 'Ce poste n’est pas dans la structure publiée.', ['relire' => true]); }
    $idx = ffIndex($A['S']);
    $lignes = array_values(array_filter($A['detail'], static fn ($l) => (string) (($idx[phCle((string) $l['poste'])] ?? [])['id'] ?? '') === $pid));
    $avant = $lignes === [] ? null : round(array_sum(array_map(static fn ($l) => (float) $l['montant'], $lignes)), 2);
    $r = ffPoserMontant(ffxEcrire(), $A['shop'], $A['mois'], $poste, $lignes, $montant);
    if (!$r['ok']) { if ($r['fait'] !== 'cree' || $r['code'] !== 422) { ffxOublier($A['shop'], $A['mois']); } return ffxEchec($r, 'la correction'); }
    // La correction gardée : ce que le franchisé avait saisi reste celui d'avant la première correction encore vraie.
    ffxTables();
    $c = Db::row('SELECT saisi, retenu FROM con_frais_fixes_corr WHERE shop_id = ? AND mois = ? AND poste = ?', [(string) $A['shop'], $A['mois'], $pid]);
    $origine = $c !== null && ffxEgal($c['retenu'] === null ? null : (float) $c['retenu'], $avant) ? ($c['saisi'] === null ? null : (float) $c['saisi']) : $avant;
    Db::exec('DELETE FROM con_frais_fixes_corr WHERE shop_id = ? AND mois = ? AND poste = ?', [(string) $A['shop'], $A['mois'], $pid]);
    if (!ffxEgal($origine, $montant)) {
        Db::exec('INSERT INTO con_frais_fixes_corr (shop_id, mois, poste, saisi, retenu, corrige_le, corrige_par) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [(string) $A['shop'], $A['mois'], $pid, $origine, $montant, date('Y-m-d H:i:s'), ffxQui()]);
    }
    if ($r['fait'] !== 'rien') {
        ffxOublier($A['shop'], $A['mois']);
        journalAdd('Siège', 'Frais fixes', null, $A['nom'] . ', ' . ffxMoisLib($A['mois']) . ' : « ' . $poste['nom'] . ' » corrigé, ' . ffxEur($avant) . ' → ' . ffxEur($montant));
    }
    return ['ok' => true, 'fait' => $r['fait'], 'reunies' => $r['reunies'],
        'texte' => $r['fait'] === 'rien' ? 'Rien à changer.' : '« ' . $poste['nom'] . ' » : ' . ffxEur($montant) . ' dans TF Buddy' . ($r['reunies'] > 0 ? ' (' . ($r['reunies'] + 1) . ' lignes réunies en une)' : '') . '.'];
}

/** POST /frais-fixes/rattacher {shop, mois, ligne, poste} — une ligne hors structure prend le nom et le type d'un poste. */
function ffxRattacher(array $b): array
{
    $A = ffxAvant($b);
    if (isset($A['refus'])) { return $A['refus']; }
    $id = is_numeric($b['ligne'] ?? null) ? (int) $b['ligne'] : 0;
    $pid = is_string($b['poste'] ?? null) ? $b['poste'] : '';
    $poste = null;
    foreach ($A['S']['postes'] as $p) { if (!empty($p['retenu']) && (string) $p['id'] === $pid) { $poste = $p; } }
    if ($poste === null) { return ffxErreur(404, 'Ce poste n’est pas dans la structure publiée.', ['relire' => true]); }
    $ligne = null;
    foreach (ffVue($A['S'], $A['detail'], null)['hors'] as $l) { if ($l['id'] === $id) { $ligne = $l; } }
    if ($ligne === null) { return ffxErreur(404, 'Cette ligne n’est plus hors structure en ' . ffxMoisLib($A['mois']) . ' : relisez le mois.', ['relire' => true]); }
    $type = $poste['type'] ?? $ligne['type'];
    if ($type === null) { return ffxErreur(422, 'Le poste n’a pas de type TF Buddy.'); }
    $date = is_string($ligne['date']) && str_starts_with($ligne['date'], $A['mois']) ? $ligne['date'] : $A['mois'] . '-01';
    $r = ffxEcrire()('PATCH', '/shops/costs/' . $id, ['id_cost' => (int) $type, 'date' => $date, 'amount' => $ligne['montant'], 'description' => (string) $poste['nom']]);
    if (!ffOk($r)) {
        ffxOublier($A['shop'], $A['mois']);
        return ffxEchec(['incertain' => (int) $r['code'] === 0, 'erreur' => ffMotif($r)], 'le rattachement');
    }
    ffxOublier($A['shop'], $A['mois']);
    journalAdd('Siège', 'Frais fixes', null, $A['nom'] . ', ' . ffxMoisLib($A['mois']) . ' : la ligne « ' . $ligne['description'] . ' » (' . ffxEur($ligne['montant']) . ') rattachée à « ' . $poste['nom'] . ' »');
    return ['ok' => true, 'texte' => '« ' . $ligne['description'] . ' » rattachée à « ' . $poste['nom'] . ' ».'];
}

/**
 * Un libellé cumulé dans un poste d'une structure : [structure, null] ou [null, [code, refus]]. Le libellé d'un poste
 * pas retenu devient celui du poste visé (le poste pas retenu disparaît, ses propres libellés suivent) ; celui d'un poste
 * retenu, ou déjà cumulé ailleurs, est refusé.
 */
function ffxCumulDans(array $S, string $pid, string $libelle, ?string $vuChez): array
{
    $cle = phCle($libelle);
    $ip = null;
    foreach ($S['postes'] as $i => $p) { if (!empty($p['retenu']) && (string) $p['id'] === $pid) { $ip = $i; } }
    if ($ip === null) { return [null, [404, 'Ce poste n’est pas dans la structure.']]; }
    if ($cle === '' || $cle === phCle((string) $S['postes'][$ip]['nom'])) { return [null, [422, '« ' . $libelle . ' » est le nom du poste.']]; }
    $vu = $vuChez !== null ? [$vuChez] : []; $suite = []; $oter = null;
    foreach ($S['postes'] as $i => $p) {
        if ($i !== $ip && phCle((string) $p['nom']) === $cle) {
            if (!empty($p['retenu'])) { return [null, [422, '« ' . $p['nom'] . ' » est un poste de la structure : retirez-le d’abord de la structure.']]; }
            $oter = $i; $libelle = (string) $p['nom'];
            $vu = array_values(array_unique(array_merge(is_array($p['vu'] ?? null) ? $p['vu'] : [], $vu)));
            $suite = is_array($p['aussi'] ?? null) ? $p['aussi'] : [];
        }
        foreach (is_array($p['aussi'] ?? null) ? $p['aussi'] : [] as $a) {
            if (phCle((string) ($a['nom'] ?? '')) !== $cle) { continue; }
            if ($i === $ip) { return [$S, null]; }   // déjà là : rien à faire
            return [null, [409, '« ' . $libelle . ' » est déjà cumulé dans « ' . $p['nom'] . ' » : retirez-le d’abord de ce poste, dans la structure.']];
        }
    }
    $S['postes'][$ip]['aussi'] = array_merge(is_array($S['postes'][$ip]['aussi'] ?? null) ? array_values($S['postes'][$ip]['aussi']) : [], [['nom' => $libelle, 'vu' => $vu]], $suite);
    if ($oter !== null) { array_splice($S['postes'], $oter, 1); }
    [$N, $e] = ffValider($S);
    return $N === null ? [null, [422, (string) $e]] : [$N, null];
}

/**
 * « Toujours » : le libellé d'une ligne hors structure compte désormais dans un poste, dans tous les magasins et tous les
 * mois. Seule la structure change (la publiée, et le brouillon s'il y en a un et qu'il s'y prête) : rien n'est écrit dans
 * TF Buddy.
 */
function ffxCumuler(array $b): array
{
    $libelle = ffTxt($b['libelle'] ?? '', FF_NOM_MAX);
    $pid = is_string($b['poste'] ?? null) ? $b['poste'] : '';
    if ($libelle === '' || $pid === '') { return ffxErreur(400, 'Libellé et poste attendus.'); }
    $L = ffLire(true);
    if ($L['publie'] === null) { return ffxErreur(409, 'La structure n’est pas publiée.'); }
    $mag = ffxMagasins();
    $chez = is_numeric($b['shop'] ?? null) && isset($mag[(int) $b['shop']]) ? $mag[(int) $b['shop']] : null;
    [$S, $refus] = ffxCumulDans($L['publie'], $pid, $libelle, $chez);
    if ($S === null) { return ffxErreur($refus[0], $refus[1], $refus[0] === 404 ? ['relire' => true] : []); }
    $brouillon = $L['brouillon'];
    if ($brouillon !== null) { [$B, $_] = ffxCumulDans($brouillon, $pid, $libelle, $chez); if ($B !== null) { $brouillon = $B; } }
    $nom = '';
    foreach ($S['postes'] as $p) { if ((string) $p['id'] === $pid) { $nom = (string) $p['nom']; } }
    if ($S !== $L['publie'] || $brouillon !== $L['brouillon']) {
        ffEcrire(['brouillon' => $brouillon, 'publie' => $S, 'publieLe' => $L['publieLe'], 'publiePar' => $L['publiePar']]);
        if (function_exists('phPerimerResultat')) { phPerimerResultat(); }   // le P&L range ces lignes dans le poste
        journalAdd('Siège', 'Frais fixes', null, 'Structure de marque : « ' . $libelle . ' » compte désormais dans « ' . $nom . ' », dans tous les magasins');
    }
    return ['ok' => true, 'texte' => '« ' . $libelle . ' » compte désormais dans « ' . $nom . ' », dans tous les magasins.'];
}

/**
 * Réécrire les lignes d'un magasin pour un mois (Sam, 05/12/2026 : « un bouton qui réécrit toutes les lignes ») : chaque
 * ligne qui compte dans un poste sans en porter exactement le nom et le type les prend dans TF Buddy, avec le compte du
 * cockpit ; son montant et sa date ne changent pas, le hors structure n'est pas touché. Le mois est relu avant ; au plus
 * FFX_REECRIRE_MAX lignes par appel (`reste` dit ce qu'il en reste). Une écriture sans réponse arrête tout : incertain.
 */
function ffxReecrire(array $b): array
{
    $A = ffxAvant($b);
    if (isset($A['refus'])) { return $A['refus']; }
    $L = ffAReecrire($A['S'], $A['detail']);
    $lot = array_slice($L, 0, FFX_REECRIRE_MAX);
    @set_time_limit(240);
    $ecrire = ffxEcrire();
    $n = 0;
    $fin = static function (int $n) use ($A): void {
        if ($n === 0) { return; }
        ffxOublier($A['shop'], $A['mois']);
        journalAdd('Siège', 'Frais fixes', null, $A['nom'] . ', ' . ffxMoisLib($A['mois']) . ' : ' . $n . ' ligne' . ($n > 1 ? 's' : '') . ' réécrite' . ($n > 1 ? 's' : '') . ' dans TF Buddy au nom et au type de leur poste');
    };
    foreach ($lot as $x) {
        $l = $x['ligne']; $p = $x['poste'];
        $date = is_string($l['date'] ?? null) && str_starts_with($l['date'], $A['mois']) ? $l['date'] : $A['mois'] . '-01';
        $r = $ecrire('PATCH', '/shops/costs/' . (int) $l['id'], ['id_cost' => (int) $p['type'], 'date' => $date, 'amount' => round((float) $l['montant'], 2), 'description' => (string) $p['nom']]);
        if (!ffOk($r)) {
            $fin($n);
            ffxOublier($A['shop'], $A['mois']);
            $ou = $A['nom'] . ', ' . ffxMoisLib($A['mois']) . ' : ';
            return (int) $r['code'] === 0
                ? ffxErreur(504, $ou . 'TF Buddy n’a pas répondu pour « ' . (string) $l['poste'] . ' » ; ' . $n . ' ligne' . ($n > 1 ? 's' : '') . ' réécrite' . ($n > 1 ? 's' : '') . ' avant. Relisez le mois avant de relancer.', ['incertain' => true, 'relire' => true, 'reecrites' => $n])
                : ffxErreur(502, $ou . 'TF Buddy refuse de réécrire la ligne de « ' . (string) $p['nom'] . ' » (' . ffMotif($r) . ') ; ' . $n . ' réécrite' . ($n > 1 ? 's' : '') . ' avant.', ['relire' => true, 'reecrites' => $n]);
        }
        $n++;
    }
    $fin($n);
    return ['ok' => true, 'reecrites' => $n, 'reste' => count($L) - count($lot), 'magasin' => $A['nom'], 'mois' => $A['mois']];
}

/** POST /frais-fixes/effacer {shop, mois, lignes: [id]} — des lignes hors structure supprimées dans TF Buddy, une à une. */
function ffxEffacer(array $b): array
{
    $A = ffxAvant($b);
    if (isset($A['refus'])) { return $A['refus']; }
    $ids = is_array($b['lignes'] ?? null) ? array_values(array_unique(array_map('intval', array_filter($b['lignes'], 'is_numeric')))) : [];
    if ($ids === [] || count($ids) > FFX_EFFACER_MAX) { return ffxErreur(400, 'Des lignes à effacer attendues (' . FFX_EFFACER_MAX . ' au plus).'); }
    $hors = [];
    foreach (ffVue($A['S'], $A['detail'], null)['hors'] as $l) { $hors[$l['id']] = $l; }
    foreach ($ids as $id) {
        if (!isset($hors[$id])) { return ffxErreur(409, 'Les lignes hors structure de ' . ffxMoisLib($A['mois']) . ' ont changé : relisez avant d’effacer.', ['relire' => true]); }
    }
    $ecrire = ffxEcrire();
    $faits = []; $total = 0.0; $echec = null;
    foreach ($ids as $id) {
        $r = $ecrire('DELETE', '/shops/costs/' . $id, null);
        if (!ffOk($r)) { $echec = ['incertain' => (int) $r['code'] === 0, 'erreur' => ffMotif($r)]; break; }
        $faits[] = $id; $total += (float) $hors[$id]['montant'];
    }
    ffxOublier($A['shop'], $A['mois']);
    if ($faits !== []) {
        $noms = implode(', ', array_map(static fn ($id) => '« ' . $hors[$id]['description'] . ' »', array_slice($faits, 0, 6))) . (count($faits) > 6 ? '…' : '');
        journalAdd('Siège', 'Frais fixes', null, $A['nom'] . ', ' . ffxMoisLib($A['mois']) . ' : ' . count($faits) . ' ligne' . (count($faits) > 1 ? 's' : '') . ' hors structure effacée' . (count($faits) > 1 ? 's' : '')
            . ' dans TF Buddy (' . ffxEur(round($total, 2)) . ') : ' . $noms);
    }
    if ($echec !== null) { return ffxEchec($echec, 'la suppression') + ['effaces' => $faits]; }
    $n = count($faits);
    return ['ok' => true, 'effaces' => $faits, 'texte' => $n . ' ligne' . ($n > 1 ? 's' : '') . ' effacée' . ($n > 1 ? 's' : '') . ' dans TF Buddy (' . ffxEur(round($total, 2)) . ').'];
}

/** POST /frais-fixes/verifier {shop, mois, verifie} — le mois du magasin marqué vérifié (avec ce qui a été vérifié), ou plus. */
function ffxVerifier(array $b): array
{
    $A = ffxAvant($b);
    if (isset($A['refus'])) { return $A['refus']; }
    ffxTables();
    Db::exec('DELETE FROM con_frais_fixes_verif WHERE shop_id = ? AND mois = ?', [(string) $A['shop'], $A['mois']]);
    if (empty($b['verifie'])) { return ['ok' => true, 'verifie' => false]; }
    Db::exec('INSERT INTO con_frais_fixes_verif (shop_id, mois, verifie_le, verifie_par, empreinte) VALUES (?, ?, ?, ?, ?)',
        [(string) $A['shop'], $A['mois'], date('Y-m-d H:i:s'), ffxQui(), ffxEmpreinte(ffVue($A['S'], $A['detail'], null))]);
    journalAdd('Siège', 'Frais fixes', null, $A['nom'] . ' : frais fixes de ' . ffxMoisLib($A['mois']) . ' vérifiés');
    return ['ok' => true, 'verifie' => true];
}

/**
 * POST /frais-fixes/structure/reprendre {structure, mois} — le brouillon complété des postes vus chez les magasins
 * modèles (FF_MODELES : Halle, puis Sombreffe), sur le mois choisi et les deux d'avant. Lecture seule : rien n'est gardé.
 */
function ffxReprendre(array $b): array
{
    [$S, $e] = ffValider($b['structure'] ?? null);
    if ($S === null) { return ffxErreur(422, (string) $e); }
    $ym = ffxMoisDemande($b['mois'] ?? null);
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return ffxErreur(503, 'Compte de TF Buddy non configuré.'); }
    $mag = ffxMagasins();
    $modeles = [];
    foreach (FF_MODELES as $mot) { foreach ($mag as $sid => $nom) { if (str_contains(mb_strtolower($nom), $mot)) { $modeles[$sid] = $nom; break; } } }
    if ($modeles === []) { return ffxErreur(404, 'Ni Halle ni Sombreffe parmi les magasins ouverts.'); }
    $ch = [];
    foreach ($modeles as $sid => $_) {
        for ($i = 0; $i < FFX_REPRISE_MOIS; $i++) { $m = date('Y-m', (int) strtotime($ym . '-01 -' . $i . ' month')); $ch[$sid . '|' . $m] = '/shops/' . $sid . '/costs?period=' . $m; }
    }
    $res = PanelApi::getParallele($ch, 6);
    $par = []; $lus = [];
    foreach ($modeles as $sid => $nom) {
        $par[$nom] = []; $n = 0; $repondu = false;
        foreach ($ch as $k => $_) {
            if (!str_starts_with((string) $k, $sid . '|')) { continue; }
            $d = ffxDetail($res[$k] ?? null, (int) $sid);
            if ($d === null) { continue; }
            $repondu = true; $n += count($d);
            foreach ($d as $l) { $par[$nom][] = $l; }
        }
        $lus[] = ['nom' => $nom, 'lu' => $repondu, 'lignes' => $n];
    }
    if (array_sum(array_column($lus, 'lignes')) === 0) {
        return ffxErreur(502, in_array(true, array_column($lus, 'lu'), true) ? 'Aucun frais saisi chez ' . implode(' ni chez ', array_values($modeles)) . ' sur ces mois.' : 'TF Buddy ne rend pas les frais de ' . implode(' ni de ', array_values($modeles)) . '.');
    }
    $choix = [];
    foreach (phChoixMagasins(array_keys($modeles)) as $sid => $c) { $choix[$modeles[$sid]] = $c; }
    [$N, $ajoutes, $cumules] = ffBrouillonDepuis($S, $par, $choix);
    return ['ok' => true, 'structure' => $N, 'ajoutes' => $ajoutes, 'cumules' => $cumules, 'lus' => $lus];
}

function ffxRoute(string $method, string $path): ?array
{
    if ($path !== '/frais-fixes' && !str_starts_with($path, '/frais-fixes/')) { return null; }
    if ($method === 'GET' && $path === '/frais-fixes') { return ffxDonnees(ffxMoisDemande($_GET['mois'] ?? null)); }
    if ($method === 'PUT' && $path === '/frais-fixes/structure') {
        [$S, $e] = ffValider(body()['structure'] ?? null);
        if ($S === null) { return ffxErreur(422, (string) $e); }
        $L = ffLire(true);
        ffEcrire(['brouillon' => $S, 'publie' => $L['publie'], 'publieLe' => $L['publieLe'], 'publiePar' => $L['publiePar']]);
        return ['ok' => true, 'structure' => $S];
    }
    if ($method === 'POST' && $path === '/frais-fixes/structure/publier') {
        [$S, $e] = ffValider(body()['structure'] ?? null, true);
        if ($S === null) { return ffxErreur(422, (string) $e); }
        $L = ffLire(true);
        $S = ffAnciens($S, $L['publie']);
        // Les postes retenus deviennent des types de frais de TF Buddy ; sans eux, rien n'est publié.
        $T = ffxTypes($S, $L['publie']);
        if (isset($T['refus'])) { return $T['refus']; }
        $S = $T['S'];
        ffEcrire(['brouillon' => null, 'publie' => $S, 'publieLe' => date('c'), 'publiePar' => ffxQui()]);
        if (function_exists('phPerimerResultat')) { phPerimerResultat(); }   // le P&L court prend la TVA de la structure
        $n = count(array_filter($S['postes'], static fn ($p) => !empty($p['retenu'])));
        $ren = array_map(static fn ($x) => $x[0] . ' → ' . $x[1], $T['renommes']);
        journalAdd('Siège', 'Frais fixes', null, 'Structure de marque publiée aux magasins : ' . $n . ' poste' . ($n > 1 ? 's' : '') . ' dans ' . count($S['groupes']) . ' groupes'
            . ($T['crees'] !== [] ? ' ; types de frais créés dans TF Buddy : ' . implode(', ', $T['crees']) : '') . ($ren !== [] ? ' ; renommés : ' . implode(', ', $ren) : ''));
        return ['ok' => true, 'structure' => $S, 'postes' => $n, 'crees' => $T['crees'], 'renommes' => $ren];
    }
    if ($method === 'POST' && $path === '/frais-fixes/structure/reprendre') { return ffxReprendre(body()); }
    if ($method === 'POST' && $path === '/frais-fixes/corriger') { return ffxCorriger(body()); }
    if ($method === 'POST' && $path === '/frais-fixes/rattacher') { return ffxRattacher(body()); }
    if ($method === 'POST' && $path === '/frais-fixes/cumuler') { return ffxCumuler(body()); }
    if ($method === 'POST' && $path === '/frais-fixes/reecrire') { return ffxReecrire(body()); }
    if ($method === 'POST' && $path === '/frais-fixes/effacer') { return ffxEffacer(body()); }
    if ($method === 'POST' && $path === '/frais-fixes/verifier') { return ffxVerifier(body()); }
    return ffxErreur(404, 'Route inconnue.');
}
