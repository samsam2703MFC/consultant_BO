<?php
declare(strict_types=1);

/**
 * LA STRUCTURE DE MARQUE DES FRAIS FIXES (05/12/2026, maquette consultant/docs/maquettes/frais-fixes, v3).
 *
 * Sam : « la marque donne la structure et [les franchisés] doivent remplir (sur la base de Halle complétée avec
 * Sombreffe), et je corrige dans le formulaire » ; « dans le cockpit franchisé ils ne pourront remplir que les postes
 * retenus par la marque » ; « la TVA est seulement pour que les frais soient calculés HT par rapport au CA HT » ; « ce qui
 * est hors structure, je l'efface à la main via le dashboard consultant ».
 *
 * La structure : des groupes (un nom, un repère en % du CA hors TVA) et des postes (un nom, « TVA comprise ? » et le
 * taux, retenu ou non). Elle se prépare au cockpit (le brouillon) et se publie ; publiée, le dashboard du magasin ne
 * montre plus que ses postes (Trésorerie › Frais), et le P&L court prend leur TVA.
 *
 * Les postes sont des types de frais de TF Buddy (Sam, 05/12/2026 : « écrire les postes en TF Buddy pour ne pas créer de
 * doublon ») : à la publication, chaque poste retenu reçoit en `type` le type de TF Buddy qui porte son nom — repris
 * s'il existe, créé sinon (`POST /costs`), renommé si le poste l'est (consultant/src/frais_fixes.php, ffxTypes). Une
 * seule liste de postes, celle de TF Buddy ; les groupes, les repères et la TVA restent ici, TF Buddy n'ayant qu'un nom.
 *
 * Rien n'est gardé des montants : un poste d'un mois, ce sont les lignes de frais de TF Buddy dont le type est celui du
 * poste, ou dont la description porte son nom (`phCle` ; sans description, la catégorie) — le nom d'abord, pour les
 * lignes saisies avant la structure (ffNomDeLigne). « Aligner », c'est donner à la ligne le type et le nom du poste.
 * Une ligne d'aucun poste retenu est « hors structure ». Un poste renommé garde ses anciens noms (`anciens`) : les
 * lignes des mois déjà saisis le suivent.
 *
 * Standardiser (Sam, 05/12/2026 : « cumule les items qui se ressemblent : bail commercial, loyer… ») : un poste « cumule
 * aussi » des libellés (`aussi` : [{nom, vu}]) — une ligne qui porte l'un d'eux compte dans le poste, dans tous les
 * magasins. À la reprise, le cockpit propose (ffRessemble : les mêmes mots) et Sam retire ce qui ne va pas ; rien ne se
 * cumule sans être écrit dans la structure. Un bouton réécrit les lignes dans TF Buddy au nom et au type de leur poste
 * (ffAReecrire ; consultant/src/frais_fixes.php, ffxReecrire) : le montant et la date ne changent pas.
 *
 * Ce fichier est partagé : le cockpit (consultant/src/frais_fixes.php), le dashboard (panel/src/frais.php) et le P&L
 * hors TVA (shared/src/pnl_ht.php, phChoix) le lisent. Réglage `fraisStructure` (ceo_app_setting) :
 * {brouillon, publie, publieLe, publiePar}.
 */

const FF_CLE = 'fraisStructure';
const FF_MODELES = ['halle', 'sombreffe'];   // le brouillon : Halle, complété avec Sombreffe
const FF_NOM_MAX = 120;
const FF_POSTES_MAX = 80;
const FF_GROUPES_MAX = 20;
const FF_AUSSI_MAX = 30;                     // libellés cumulés dans un poste
const FF_MONTANT_MAX = 1000000.0;
const FF_CA_TTL = 3600;                      // le CA hors TVA du mois en cours : relu passée l'heure

/** Les groupes de départ et leur repère, en % du CA hors TVA (Sam, 05/12/2026 : « oui pour le départ c'est bon »). */
function ffGroupesDefaut(): array
{
    return [
        ['id' => 'loyer', 'nom' => 'Loyer et charges locatives', 'repere' => 7.0],
        ['id' => 'energie', 'nom' => 'Énergie', 'repere' => 5.0],
        ['id' => 'credit', 'nom' => 'Crédit et leasing du matériel', 'repere' => 5.0],
        ['id' => 'gestion', 'nom' => 'Gestion et assurances', 'repere' => 3.0],
        ['id' => 'marque', 'nom' => 'Redevances de marque', 'repere' => 3.5],
        ['id' => 'marketing', 'nom' => 'Marketing du réseau', 'repere' => 1.5],
        ['id' => 'entretien', 'nom' => 'Entretien et maintenance', 'repere' => 1.0],
    ];
}

/** Le réglage : ['brouillon' => ?S, 'publie' => ?S, 'publieLe' => ?string, 'publiePar' => ?string]. */
function ffLire(bool $relire = false): array
{
    static $memo = null;
    if ($memo !== null && !$relire) { return $memo; }
    $g = null;
    try { $g = setting(FF_CLE); } catch (Throwable $e) { /* sans réglages : pas de structure */ }
    $s = static fn (mixed $x): ?array => is_array($x) && is_array($x['groupes'] ?? null) && is_array($x['postes'] ?? null) ? $x : null;
    return $memo = ['brouillon' => $s($g['brouillon'] ?? null), 'publie' => $s($g['publie'] ?? null),
        'publieLe' => is_string($g['publieLe'] ?? null) ? $g['publieLe'] : null, 'publiePar' => is_string($g['publiePar'] ?? null) ? $g['publiePar'] : null];
}

/** Le réglage écrit, puis relu. */
function ffEcrire(array $v): void
{
    Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [FF_CLE, json_encode($v, JSON_UNESCAPED_UNICODE)]);
    ffLire(true);
}

/** La structure publiée, celle que les magasins remplissent ; null tant que rien n'est publié. */
function ffPubliee(): ?array
{
    return ffLire()['publie'];
}

/** Un texte saisi, en texte : balises ôtées, espaces réduits. */
function ffTxt(mixed $v, int $max): string
{
    return is_scalar($v) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $v))), 0, $max) : '';
}

/**
 * Une structure contrôlée et remise en forme : [structure, null] ou [null, le refus]. Pour publier ($pourPublier) : au
 * moins un poste retenu. Le type de TF Buddy d'un poste (`type`) n'est pas choisi : la publication le pose (ffxTypes).
 */
function ffValider(mixed $s, bool $pourPublier = false): array
{
    if (!is_array($s) || !is_array($s['groupes'] ?? null) || !is_array($s['postes'] ?? null)) { return [null, 'Structure attendue : des groupes et des postes.']; }
    if (count($s['groupes']) > FF_GROUPES_MAX) { return [null, FF_GROUPES_MAX . ' groupes au plus.']; }
    if (count($s['postes']) > FF_POSTES_MAX) { return [null, FF_POSTES_MAX . ' postes au plus.']; }
    $id = static fn (mixed $v): ?string => is_string($v) && preg_match('/^[a-z0-9]{1,12}$/', $v) ? $v : null;
    $G = [];
    foreach ($s['groupes'] as $g) {
        $gid = is_array($g) ? $id($g['id'] ?? null) : null;
        if ($gid === null || isset($G[$gid])) { return [null, 'Groupe illisible, ou en double.']; }
        $nom = ffTxt($g['nom'] ?? '', 80);
        if ($nom === '') { return [null, 'Chaque groupe porte un nom.']; }
        $rep = $g['repere'] ?? null;
        if ($rep === '') { $rep = null; }
        if ($rep !== null && (!is_numeric($rep) || (float) $rep < 0 || (float) $rep > 100)) { return [null, 'Le repère de « ' . $nom . ' » : un pourcentage entre 0 et 100.']; }
        $G[$gid] = ['id' => $gid, 'nom' => $nom, 'repere' => $rep === null ? null : round((float) $rep, 2)];
    }
    $P = []; $ids = []; $noms = []; $retenus = 0;
    foreach ($s['postes'] as $p) {
        $pid = is_array($p) ? $id($p['id'] ?? null) : null;
        if ($pid === null || isset($ids[$pid])) { return [null, 'Poste illisible, ou en double.']; }
        $ids[$pid] = true;
        $nom = ffTxt($p['nom'] ?? '', FF_NOM_MAX);
        if ($nom === '') { return [null, 'Chaque poste porte un nom.']; }
        $cle = phCle($nom);
        if (isset($noms[$cle])) { return [null, 'Deux postes portent le nom « ' . $nom . ' ».']; }
        $noms[$cle] = true;
        $retenu = !empty($p['retenu']);
        $gid = $id($p['groupe'] ?? null);
        if ($gid !== null && !isset($G[$gid])) { $gid = null; }
        if ($retenu && $gid === null) { return [null, 'Le poste « ' . $nom . ' » n’a pas de groupe.']; }
        $type = isset($p['type']) && is_numeric($p['type']) && (int) $p['type'] > 0 ? (int) $p['type'] : null;
        $tva = !empty($p['tva']);
        $taux = $p['taux'] ?? null;
        if ($taux !== null && $taux !== '' && (!is_numeric($taux) || (float) $taux < 0 || (float) $taux > 30)) { return [null, 'Le taux de TVA de « ' . $nom . ' » : entre 0 et 30 %.']; }
        $taux = !$tva ? 0.0 : ($taux === null || $taux === '' ? PH_TAUX_OUI : round((float) $taux, 2));
        $vu = [];
        foreach (is_array($p['vu'] ?? null) ? $p['vu'] : [] as $v) { if (($v = ffTxt($v, 40)) !== '' && !in_array($v, $vu, true) && count($vu) < 12) { $vu[] = $v; } }
        $anciens = [];
        foreach (is_array($p['anciens'] ?? null) ? $p['anciens'] : [] as $a) { if (is_string($a) && ($a = phCle($a)) !== '' && $a !== $cle && !in_array($a, $anciens, true) && count($anciens) < 10) { $anciens[] = $a; } }
        // Les libellés que le poste cumule : [{nom, vu}] ; son propre nom n'en est pas un.
        $aussi = []; $vusA = [];
        foreach (is_array($p['aussi'] ?? null) ? $p['aussi'] : [] as $a) {
            $an = ffTxt(is_array($a) ? ($a['nom'] ?? '') : $a, FF_NOM_MAX);
            $ac = phCle($an);
            if ($an === '' || $ac === $cle || isset($vusA[$ac])) { continue; }
            if (count($aussi) >= FF_AUSSI_MAX) { return [null, '« ' . $nom . ' » cumule trop de libellés (' . FF_AUSSI_MAX . ' au plus).']; }
            $av = [];
            foreach (is_array($a) && is_array($a['vu'] ?? null) ? $a['vu'] : [] as $x) { if (($x = ffTxt($x, 40)) !== '' && !in_array($x, $av, true) && count($av) < 12) { $av[] = $x; } }
            $vusA[$ac] = true;
            $aussi[] = ['nom' => $an, 'vu' => $av];
        }
        if ($retenu) { $retenus++; }
        $P[] = ['id' => $pid, 'groupe' => $gid, 'nom' => $nom, 'type' => $type, 'tva' => $tva, 'taux' => $taux, 'retenu' => $retenu, 'vu' => $vu, 'anciens' => $anciens, 'aussi' => $aussi];
    }
    // Un libellé cumulé est à un seul poste, et n'est le nom d'aucun.
    $pris = [];
    foreach ($P as $p) {
        foreach ($p['aussi'] as $a) {
            $ac = phCle($a['nom']);
            if (isset($noms[$ac])) { return [null, '« ' . $a['nom'] . ' » est un poste : il ne peut pas être cumulé dans « ' . $p['nom'] . ' ».']; }
            if (isset($pris[$ac])) { return [null, '« ' . $a['nom'] . ' » est cumulé dans « ' . $pris[$ac] . ' » et dans « ' . $p['nom'] . ' ».']; }
            $pris[$ac] = $p['nom'];
        }
    }
    // Un ancien nom repris par un autre poste, ou cumulé quelque part, n'est plus un ancien nom.
    foreach ($P as $i => $p) { $P[$i]['anciens'] = array_values(array_filter($p['anciens'], static fn ($a) => !isset($noms[$a]) && !isset($pris[$a]))); }
    if ($pourPublier && $retenus === 0) { return [null, 'Aucun poste dans la structure : rien à publier.']; }
    return [['groupes' => array_values($G), 'postes' => $P], null];
}

/** À la publication : un poste renommé garde son nom d'avant (`anciens`), pour les lignes des mois déjà saisis. */
function ffAnciens(array $S, ?array $avant): array
{
    if ($avant === null) { return $S; }
    $vieux = [];
    foreach ($avant['postes'] as $p) { $vieux[(string) $p['id']] = $p; }
    $noms = [];
    foreach ($S['postes'] as $p) {
        $noms[phCle((string) $p['nom'])] = true;
        foreach (is_array($p['aussi'] ?? null) ? $p['aussi'] : [] as $a) { $noms[phCle((string) ($a['nom'] ?? ''))] = true; }
    }
    foreach ($S['postes'] as $i => $p) {
        $v = $vieux[(string) $p['id']] ?? null;
        if ($v === null) { continue; }
        foreach (array_merge([phCle((string) $v['nom'])], is_array($v['anciens'] ?? null) ? $v['anciens'] : []) as $a) {
            if ($a !== '' && !isset($noms[$a]) && !in_array($a, $S['postes'][$i]['anciens'], true) && count($S['postes'][$i]['anciens']) < 10) { $S['postes'][$i]['anciens'][] = $a; }
        }
    }
    return $S;
}

/** Les postes retenus d'une structure, par la clé de leur nom (`phCle`), des libellés qu'ils cumulent, puis de leurs anciens noms. */
function ffIndex(array $S): array
{
    $idx = [];
    foreach ($S['postes'] as $p) { if (!empty($p['retenu'])) { $idx[phCle((string) $p['nom'])] = $p; } }
    foreach ($S['postes'] as $p) {
        if (empty($p['retenu'])) { continue; }
        foreach (is_array($p['aussi'] ?? null) ? $p['aussi'] : [] as $a) { $idx[phCle((string) ($a['nom'] ?? ''))] ??= $p; }
    }
    foreach ($S['postes'] as $p) {
        if (empty($p['retenu'])) { continue; }
        foreach (is_array($p['anciens'] ?? null) ? $p['anciens'] : [] as $a) { $idx[(string) $a] ??= $p; }
    }
    return $idx;
}

/**
 * Le nom sous lequel une ligne de frais de TF Buddy se range (05/12/2026). Le nom d'abord : une ligne qui porte le nom
 * d'un poste de la structure publiée, retenu ou pas, garde sa description — « Leasing voiture » au type « Loyer » reste
 * au leasing. Sinon elle porte le nom du poste retenu qui cumule ce libellé (`aussi`) ou dont c'est l'ancien nom, ou
 * dont elle a le type de TF Buddy : « bail commercial » au type « Loyer » compte dans « Loyer ». Sert les lignes de l'écran (phDetailLignes) et celles du
 * P&L (phLignesPanel) : le cockpit, le dashboard et le P&L rangent pareil.
 */
function ffNomDeLigne(string $desc, ?int $type, string $typeNom): string
{
    $S = ffPubliee();
    if ($S === null) { return $desc; }
    // Le nom d'abord : une ligne qui porte le nom d'un poste, retenu ou pas, suit ce nom.
    $cle = phCle($desc !== '' ? $desc : $typeNom);
    foreach ($S['postes'] as $p) { if (phCle((string) $p['nom']) === $cle) { return $desc; } }
    // Un libellé que le poste cumule, l'ancien nom d'un poste renommé, puis le type de frais que tient un poste : la ligne
    // porte le nom du poste.
    $p = ffIndex($S)[$cle] ?? null;
    if ($p !== null) { return (string) $p['nom']; }
    if ($type === null || $type <= 0) { return $desc; }
    foreach ($S['postes'] as $p) { if (!empty($p['retenu']) && (int) ($p['type'] ?? 0) === $type) { return (string) $p['nom']; } }
    return $desc;
}

/**
 * La TVA des postes de la structure publiée, pour le P&L hors TVA (phChoix) : [clé du poste => ['tva', 'taux']]. Elle est
 * la même pour tous les magasins et passe devant le choix du magasin (Sam, 05/12/2026).
 */
function ffChoixTva(): array
{
    $S = ffPubliee();
    if ($S === null) { return []; }
    $out = [];
    foreach (ffIndex($S) as $cle => $p) { $out[$cle] = ['tva' => !empty($p['tva']), 'taux' => (float) ($p['taux'] ?? 0)]; }
    return $out;
}

/** Un mois est-il clos (son dernier jour est passé) ? */
function ffMoisClos(string $ym): bool
{
    return date('Y-m-t', (int) strtotime($ym . '-01')) < date('Y-m-d');
}

/**
 * Les frais d'un mois d'un magasin face à la structure. $detail : les lignes du mois par liste blanche (phDetailLignes).
 * Rend les groupes (leurs postes : montant saisi — la somme des lignes qui portent son nom —, hors TVA ; leur part du CA
 * hors TVA face au repère), les lignes hors structure, les totaux, les postes à remplir.
 */
function ffVue(array $S, array $detail, ?float $caHt): array
{
    $idx = ffIndex($S);
    $par = []; $hors = []; $horsTotal = 0.0;
    foreach ($detail as $l) {
        $p = $idx[phCle((string) ($l['poste'] ?? ''))] ?? null;
        if ($p !== null) { $par[(string) $p['id']][] = $l; continue; }
        $hors[] = ['id' => (int) $l['id'], 'description' => (string) ($l['poste'] ?? ''), 'type' => $l['type'] ?? null, 'typeNom' => (string) ($l['typeNom'] ?? ''),
            'date' => $l['date'] ?? null, 'montant' => round((float) $l['montant'], 2)];
        $horsTotal += (float) $l['montant'];
    }
    $pct = static fn (float $v): ?float => $caHt !== null && $caHt > 0 ? round($v / $caHt * 100, 1) : null;
    $G = []; $saisi = 0.0; $ht = 0.0; $n = 0; $remplis = 0; $aRemplir = []; $repere = 0.0; $avecRepere = false;
    foreach ($S['groupes'] as $g) {
        $postes = []; $gHt = 0.0; $gRemplis = 0;
        foreach ($S['postes'] as $p) {
            if (empty($p['retenu']) || (string) ($p['groupe'] ?? '') !== (string) $g['id']) { continue; }
            $L = $par[(string) $p['id']] ?? [];
            $m = $L === [] ? null : round(array_sum(array_map(static fn ($l) => (float) $l['montant'], $L)), 2);
            $h = $m === null ? null : round(phHt($m, !empty($p['tva']), (float) ($p['taux'] ?? 0)), 2);
            $n++;
            if ($m === null) { $aRemplir[] = (string) $p['nom']; } else { $remplis++; $gRemplis++; $saisi += $m; $ht += $h; $gHt += $h; }
            // Ce que le poste cumule ce mois-ci : le libellé que le magasin a donné à chaque ligne et son montant, dès
            // qu'une ligne ne porte pas le nom du poste (un libellé cumulé, un ancien nom, une ligne à son type).
            $cumul = []; $autre = false;
            foreach ($L as $l) {
                $d = trim((string) ($l['description'] ?? ''));
                if ($d === '') { $d = (string) $p['nom']; }
                $k = phCle($d);
                if ($k !== phCle((string) $p['nom'])) { $autre = true; }
                if (isset($cumul[$k])) { $cumul[$k]['montant'] = round($cumul[$k]['montant'] + (float) $l['montant'], 2); }
                elseif (count($cumul) < 8) { $cumul[$k] = ['nom' => $d, 'montant' => round((float) $l['montant'], 2)]; }
            }
            $postes[] = ['id' => (string) $p['id'], 'nom' => (string) $p['nom'], 'tva' => !empty($p['tva']), 'taux' => (float) ($p['taux'] ?? 0),
                'montant' => $m, 'ht' => $h, 'lignes' => array_map(static fn ($l) => (int) $l['id'], $L), 'cumul' => $autre ? array_values($cumul) : []];
        }
        if ($postes === []) { continue; }
        $gp = $gRemplis > 0 ? $pct($gHt) : null;
        $rep = $g['repere'] ?? null;
        if ($rep !== null) { $repere += (float) $rep; $avecRepere = true; }
        $G[] = ['id' => (string) $g['id'], 'nom' => (string) $g['nom'], 'repere' => $rep === null ? null : (float) $rep, 'ht' => round($gHt, 2), 'remplis' => $gRemplis,
            'pct' => $gp, 'haut' => $gp !== null && $rep !== null && $gp > (float) $rep, 'postes' => $postes];
    }
    $tp = $remplis > 0 ? $pct($ht) : null;
    $repere = $avecRepere ? round($repere, 2) : null;
    return ['groupes' => $G, 'postes' => $n, 'remplis' => $remplis, 'aRemplir' => $aRemplir, 'saisi' => round($saisi, 2), 'ht' => round($ht, 2), 'tva' => round($saisi - $ht, 2),
        'caHt' => $caHt, 'pct' => $tp, 'repere' => $repere, 'haut' => $tp !== null && $repere !== null && $tp > $repere,
        'hors' => $hors, 'horsTotal' => round($horsTotal, 2), 'lignes' => count($detail)];
}

/** Le groupe probable d'un poste d'après son nom et sa catégorie de TF Buddy : l'identifiant d'un groupe de départ, ou null. */
function ffGroupeDevine(string $nom, string $type): ?string
{
    $t = mb_strtolower($nom . ' ' . $type);
    $regles = [
        'marque' => '/royalt|redevance|assistance|franchise/u',
        'marketing' => '/marketing|publicit|sponsor/u',
        'loyer' => '/loyer|locati|\bbail\b|pr[ée]compte/u',
        'energie' => '/[ée]lectri|[ée]nergie|mazout|(?<!\pL)(eau|gaz)(?!\pL)/u',
        'credit' => '/cr[ée]dit|leasing|emprunt|(?<!\pL)pr[êe]t(?!\pL)|financement|amortissement/u',
        'entretien' => '/entretien|nettoyage|maintenance|r[ée]paration|d[ée]chet/u',
        'gestion' => '/comptab|assurance|secr[ée]tariat|t[ée]l[ée]phon|t[ée]l[ée]com|internet|caisse|banc|banque|terminal|terminaux|honoraire|logiciel/u',
    ];
    foreach ($regles as $g => $re) { if (preg_match($re, $t)) { return $g; } }
    return null;
}

/** La TVA probable d'un poste d'après son nom (le brouillon ; Sam la règle ensuite) : ['tva', 'taux']. */
function ffTvaDevinee(string $nom, string $type): array
{
    $t = mb_strtolower($nom . ' ' . $type);
    if (preg_match('/loyer|locati|\bbail\b|pr[ée]compte|assurance|cr[ée]dit|emprunt|(?<!\pL)pr[êe]t(?!\pL)|banc|banque|taxe/u', $t)) { return ['tva' => false, 'taux' => 0.0]; }
    if (preg_match('/(?<!\pL)eau(?!\pL)/u', $t)) { return ['tva' => true, 'taux' => 6.0]; }
    return ['tva' => true, 'taux' => PH_TAUX_OUI];
}

/**
 * Le brouillon repris des magasins modèles (Halle, complété avec Sombreffe). $parMagasin : [nom du magasin => lignes de
 * ses mois (phDetailLignes)], dans l'ordre ; $choix : [nom du magasin => ses choix de TVA (phChoix)]. Un poste déjà dans
 * la structure (son nom, un ancien nom) y gagne « vu chez » ; un poste nouveau entre retenu, dans le groupe deviné, avec
 * la TVA que le magasin avait indiquée, sinon devinée. Rend [structure, nombre de postes ajoutés].
 */
function ffBrouillonDepuis(array $courant, array $parMagasin, array $choix = []): array
{
    $S = ['groupes' => is_array($courant['groupes'] ?? null) && $courant['groupes'] !== [] ? array_values($courant['groupes']) : ffGroupesDefaut(),
        'postes' => is_array($courant['postes'] ?? null) ? array_values($courant['postes']) : []];
    $groupes = array_column($S['groupes'], 'id');
    // Où est déjà un libellé : [indice du poste, indice du libellé cumulé ou null].
    $ou = [];
    foreach ($S['postes'] as $i => $p) {
        $ou[phCle((string) $p['nom'])] = [$i, null];
        foreach (is_array($p['aussi'] ?? null) ? $p['aussi'] : [] as $j => $a) { $ou[phCle((string) ($a['nom'] ?? ''))] ??= [$i, $j]; }
        foreach (is_array($p['anciens'] ?? null) ? $p['anciens'] : [] as $a) { $ou[(string) $a] ??= [$i, null]; }
    }
    $ids = array_column($S['postes'], 'id');
    $ajoutes = 0; $cumules = 0;
    $voir = static function (array $vu, string $magasin): array { if (!in_array($magasin, $vu, true)) { $vu[] = $magasin; } return $vu; };
    foreach ($parMagasin as $magasin => $lignes) {
        foreach ($lignes as $l) {
            $nom = ffTxt($l['poste'] ?? '', FF_NOM_MAX);
            if ($nom === '') { continue; }
            $cle = phCle($nom);
            if (isset($ou[$cle])) {
                [$i, $j] = $ou[$cle];
                if ($j !== null) { $S['postes'][$i]['aussi'][$j]['vu'] = $voir(is_array($S['postes'][$i]['aussi'][$j]['vu'] ?? null) ? $S['postes'][$i]['aussi'][$j]['vu'] : [], (string) $magasin); continue; }
                $S['postes'][$i]['vu'] = $voir(is_array($S['postes'][$i]['vu'] ?? null) ? $S['postes'][$i]['vu'] : [], (string) $magasin);
                if (($S['postes'][$i]['type'] ?? null) === null && isset($l['type'])) { $S['postes'][$i]['type'] = (int) $l['type']; }
                continue;
            }
            // Il ressemble à un poste, et à un seul : proposé en « cumule aussi » de ce poste (Sam retire ce qui ne va pas).
            $proches = [];
            foreach ($S['postes'] as $i => $p) { if (ffRessemble($nom, (string) $p['nom'])) { $proches[] = $i; } }
            if (count($proches) === 1 && count(is_array($S['postes'][$proches[0]]['aussi'] ?? null) ? $S['postes'][$proches[0]]['aussi'] : []) < FF_AUSSI_MAX) {
                $i = $proches[0];
                $S['postes'][$i]['aussi'] = is_array($S['postes'][$i]['aussi'] ?? null) ? array_values($S['postes'][$i]['aussi']) : [];
                $S['postes'][$i]['aussi'][] = ['nom' => $nom, 'vu' => [(string) $magasin]];
                $ou[$cle] = [$i, count($S['postes'][$i]['aussi']) - 1];
                $cumules++;
                continue;
            }
            if (count($S['postes']) >= FF_POSTES_MAX) { continue; }
            $g = ffGroupeDevine($nom, (string) ($l['typeNom'] ?? ''));
            if ($g === null || !in_array($g, $groupes, true)) {
                if (!in_array('aclasser', $groupes, true)) { $S['groupes'][] = ['id' => 'aclasser', 'nom' => 'À classer', 'repere' => null]; $groupes[] = 'aclasser'; }
                $g = 'aclasser';
            }
            $c = $choix[$magasin][$cle] ?? null;
            $tva = is_array($c) && is_bool($c['tva'] ?? null) ? ['tva' => $c['tva'], 'taux' => $c['tva'] ? (float) ($c['taux'] ?? PH_TAUX_OUI) : 0.0] : ffTvaDevinee($nom, (string) ($l['typeNom'] ?? ''));
            $sel = 0;
            do { $id = 'p' . substr(md5($cle . '|' . $sel++), 0, 8); } while (in_array($id, $ids, true));
            $ids[] = $id;
            $S['postes'][] = ['id' => $id, 'groupe' => $g, 'nom' => $nom, 'type' => isset($l['type']) ? (int) $l['type'] : null, 'tva' => $tva['tva'], 'taux' => $tva['taux'],
                'retenu' => true, 'vu' => [(string) $magasin], 'anciens' => [], 'aussi' => []];
            $ou[$cle] = [count($S['postes']) - 1, null];
            $ajoutes++;
        }
    }
    return [$S, $ajoutes, $cumules];
}

/** Les mots qui comptent d'un libellé : sans accents ni pluriel, sans mots vides, quelques synonymes ramenés à un seul mot. */
function ffMots(string $nom): array
{
    $t = strtr(mb_strtolower($nom), ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'œ' => 'oe', '’' => ' ', "'" => ' ']);
    $vides = ['de', 'du', 'des', 'la', 'le', 'les', 'et', 'ou', 'au', 'aux', 'en', 'pour', 'sur', 'par', 'un', 'une', 'frais', 'magasin', 'boutique', 'mensuel', 'mensuelle', 'mois'];
    $memes = ['bail' => 'loyer', 'compta' => 'comptable', 'comptabilite' => 'comptable', 'elec' => 'electricite', 'energie' => 'electricite', 'tel' => 'telephone', 'gsm' => 'telephone',
        'assureur' => 'assurance', 'nettoyant' => 'nettoyage'];
    $out = [];
    foreach (preg_split('/[^a-z0-9]+/', $t) ?: [] as $m) {
        if (strlen($m) < 2 || in_array($m, $vides, true)) { continue; }
        if (strlen($m) > 3 && (str_ends_with($m, 's') || str_ends_with($m, 'x'))) { $m = substr($m, 0, -1); }
        $m = $memes[$m] ?? $m;
        if (!in_array($m, $vides, true)) { $out[$m] = true; }
    }
    return array_keys($out);
}

/** Deux libellés se ressemblent : les mots de l'un sont tous dans l'autre (« Loyer magasin » et « Loyer », « Bail » et « Loyer »). */
function ffRessemble(string $a, string $b): bool
{
    $A = ffMots($a); $B = ffMots($b);
    if ($A === [] || $B === []) { return false; }
    return array_diff($A, $B) === [] || array_diff($B, $A) === [];
}

/**
 * Les lignes d'un mois à réécrire dans TF Buddy : celles qui comptent dans un poste retenu sans en porter exactement le
 * nom et le type. [['ligne' => ligne de phDetailLignes, 'poste' => poste]] ; le hors structure n'y est jamais.
 */
function ffAReecrire(array $S, array $detail): array
{
    $idx = ffIndex($S);
    $out = [];
    foreach ($detail as $l) {
        $p = $idx[phCle((string) ($l['poste'] ?? ''))] ?? null;
        if ($p === null || (int) ($p['type'] ?? 0) <= 0) { continue; }
        if ((string) ($l['description'] ?? '') === (string) $p['nom'] && (int) ($l['type'] ?? 0) === (int) $p['type']) { continue; }
        $out[] = ['ligne' => $l, 'poste' => $p];
    }
    return $out;
}

/** Une réponse 2xx de TF Buddy, et pas un `success: false`. */
function ffOk(array $r): bool
{
    $c = is_array($r['corps'] ?? null) ? $r['corps'] : [];
    return (int) ($r['code'] ?? 0) >= 200 && (int) $r['code'] < 300 && !(array_key_exists('success', $c) && $c['success'] === false);
}

/** Ce que TF Buddy dit d'un refus : son code, et le nom de son erreur. */
function ffMotif(array $r): string
{
    $c = is_array($r['corps'] ?? null) ? $r['corps'] : [];
    $nom = is_scalar($c['description'] ?? $c['message'] ?? null) ? trim((string) ($c['description'] ?? $c['message'])) : '';
    return 'HTTP ' . (int) ($r['code'] ?? 0) . ($nom !== '' ? ' : ' . mb_substr($nom, 0, 200) : '');
}

/**
 * Le montant d'un poste posé dans TF Buddy pour un mois. $ecrire : (méthode, chemin, corps) → ['code', 'corps'] — le
 * compte du magasin (le dashboard) ou celui du cockpit (la correction du siège). $lignes : les lignes du mois qui portent
 * déjà le poste (phDetailLignes). Sans ligne, elle est créée (POST /shops/{s}/costs, au 1er du mois) ; avec une ligne,
 * elle prend le montant, le nom et le type du poste (PATCH /shops/costs/{id}) ; les lignes en plus du même poste sont
 * supprimées, pour que le poste vaille ce montant. Un montant nul ou vide supprime les lignes : le poste est à remplir.
 * Une écriture restée sans réponse (code 0) est incertaine : rien d'autre ne part, rien n'est rejoué.
 * Rend ['ok', 'fait' => cree|modifie|efface|rien, 'reunies' => lignes en plus supprimées, 'incertain', 'erreur', 'code'].
 */
function ffPoserMontant(callable $ecrire, int $shop, string $ym, array $poste, array $lignes, ?float $montant): array
{
    $rendre = static function (bool $ok, string $fait, int $reunies, ?array $r) : array {
        $code = $r === null ? 200 : (int) ($r['code'] ?? 0);
        return ['ok' => $ok, 'fait' => $fait, 'reunies' => $reunies, 'incertain' => !$ok && $code === 0, 'erreur' => $ok ? null : ($code === 0 ? 'TF Buddy n’a pas répondu' : ffMotif($r)), 'code' => $code];
    };
    usort($lignes, static fn ($a, $b) => (int) $a['id'] <=> (int) $b['id']);
    $vide = $montant === null || $montant <= 0;
    if ($vide) {
        if ($lignes === []) { return $rendre(true, 'rien', 0, null); }
        foreach ($lignes as $l) {
            $r = $ecrire('DELETE', '/shops/costs/' . (int) $l['id'], null);
            if (!ffOk($r)) { return $rendre(false, 'efface', 0, $r); }
        }
        return $rendre(true, 'efface', 0, null);
    }
    $montant = round($montant, 2);
    $type = $poste['type'] ?? null;
    if ($lignes === []) {
        if ($type === null) { return ['ok' => false, 'fait' => 'cree', 'reunies' => 0, 'incertain' => false, 'erreur' => 'le poste n’a pas de type TF Buddy', 'code' => 422]; }
        $r = $ecrire('POST', '/shops/' . $shop . '/costs', ['id_cost' => (int) $type, 'date' => $ym . '-01', 'amount' => $montant, 'description' => (string) $poste['nom']]);
        return $rendre(ffOk($r), 'cree', 0, $r);
    }
    $l = array_shift($lignes);
    $t = $type ?? ($l['type'] ?? null);
    if ($t === null) { return ['ok' => false, 'fait' => 'modifie', 'reunies' => 0, 'incertain' => false, 'erreur' => 'le poste n’a pas de type TF Buddy', 'code' => 422]; }
    $date = is_string($l['date'] ?? null) && str_starts_with($l['date'], $ym) ? $l['date'] : $ym . '-01';
    $inchange = abs((float) $l['montant'] - $montant) < 0.005 && phCle((string) ($l['description'] ?? '')) === phCle((string) $poste['nom']) && (int) ($l['type'] ?? 0) === (int) $t;
    if (!$inchange) {
        $r = $ecrire('PATCH', '/shops/costs/' . (int) $l['id'], ['id_cost' => (int) $t, 'date' => $date, 'amount' => $montant, 'description' => (string) $poste['nom']]);
        if (!ffOk($r)) { return $rendre(false, 'modifie', 0, $r); }
    }
    $reunies = 0;
    foreach ($lignes as $x) {
        $r = $ecrire('DELETE', '/shops/costs/' . (int) $x['id'], null);
        if (!ffOk($r)) { return $rendre(false, 'modifie', $reunies, $r); }
        $reunies++;
    }
    return $rendre(true, $inchange && $reunies === 0 ? 'rien' : 'modifie', $reunies, null);
}

/**
 * Le CA hors TVA du mois de chaque magasin : [sid => ?float], la somme des `sales_net` des groupes de catégories de
 * TF Buddy (/shops/{id}/statistics/sales/product-category-groups), du 1er à la fin du mois (à aujourd'hui pour le mois en
 * cours). Gardé dans `ffCa:{shop}:{mois}` : un mois clos lu après sa fin ne se relit plus, le mois en cours après une heure.
 */
function ffCaHt(array $sids, string $ym): array
{
    $auj = date('Y-m-d');
    $finMois = date('Y-m-t', (int) strtotime($ym . '-01'));
    $out = []; $ch = [];
    foreach ($sids as $sid) {
        $sid = (int) $sid;
        $out[$sid] = null;
        if ($ym > date('Y-m')) { continue; }
        $g = null;
        try { $g = setting('ffCa:' . $sid . ':' . $ym); } catch (Throwable $e) { /* sans réglages */ }
        if (is_array($g) && isset($g['ht'], $g['q']) && is_numeric($g['ht'])) {
            $out[$sid] = (float) $g['ht'];
            $apresLaFin = $finMois < $auj && (int) $g['q'] > strtotime($finMois . ' 23:59:59') + 86400;
            if ($apresLaFin || (int) $g['q'] > time() - FF_CA_TTL) { continue; }
        }
        $ch[(string) $sid] = '/shops/' . $sid . '/statistics/sales/product-category-groups?' . http_build_query(['date_from' => $ym . '-01', 'date_to' => min($finMois, $auj)]);
    }
    if ($ch === [] || !class_exists('PanelApi') || !PanelApi::configured()) { return $out; }
    foreach (PanelApi::getParallele($ch, 6) as $k => $r) {
        if (!is_array($r)) { continue; }
        $ht = 0.0;
        foreach (phListePanel($r) as $l) { if (is_array($l)) { $ht += (float) ($l['sales_net'] ?? 0); } }
        $out[(int) $k] = round($ht, 2);
        try { Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['ffCa:' . (int) $k . ':' . $ym, json_encode(['q' => time(), 'ht' => round($ht, 2)])]); }
        catch (Throwable $e) { /* relu la prochaine fois */ }
    }
    return $out;
}
