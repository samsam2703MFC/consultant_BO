<?php
declare(strict_types=1);

/*
 * Espace investisseurs : les règles, sans base ni réseau (testées par invest/bin/tests_invest.php).
 *   - qui voit les chiffres de quel magasin (accord écrit du franchisé) ;
 *   - ce qui est réuni pour un magasin, ce qu'un prêt rapporte, son prochain paiement ;
 *   - le résultat et la valeur d'un magasin, ses objectifs.
 * Un chiffre inconnu vaut null : il s'affiche « pas encore de donnée », jamais zéro.
 */

/** Les conditions fixées par la marque (page Gestion › Conditions). Décisions de Sam, décembre 2026. */
function investReglagesDefaut(): array
{
    return [
        'taux' => 10.0, 'duree' => 5, 'min' => 5000, 'but' => 75000, 'partMarque' => 25000, 'multiple' => 3.0,
        // Les actions : rien tant que la marque n'a pas fixé son prix et la société belge.
        'prixAction' => null, 'nbActions' => null, 'dividende' => null, 'partAsima' => 51.0, 'histoPrix' => [],
        // Le financement type d'un magasin (page publique).
        'apport' => 15000, 'leasing' => 115000, 'banque' => 133300,
        // Ce qu'un magasin paie à la marque.
        'pctMarque' => 2.0, 'pctAssistance' => 2.0, 'pctMarketing' => 2.0, 'caisse' => 350, 'monnayeur' => 150, 'droitEntree' => 15000,
        // Le questionnaire de la page d'appel : fermé tant que l'avocat ne l'a pas relu (Sam, 02/01/2027).
        'questionnaire' => false,
        // Les objectifs d'un magasin.
        'objMatieres' => 38.0, 'objPersonnel' => 25.0, 'objGoogle' => 4.5, 'objTaches' => 95.0, 'objVisite' => 80.0,
    ];
}

/** Des conditions reçues : [valeurs, null] ou [null, message]. Un champ absent garde sa valeur. */
function investReglagesValider(array $b, array $avant): array
{
    $bornes = ['taux' => [0, 25], 'duree' => [1, 15], 'min' => [100, 50000], 'but' => [10000, 1000000], 'partMarque' => [0, 1000000], 'multiple' => [0.5, 15],
        'prixAction' => [0.01, 1000000], 'nbActions' => [1, 100000000], 'dividende' => [0, 1000000], 'partAsima' => [50.01, 100],
        'apport' => [0, 1000000], 'leasing' => [0, 1000000], 'banque' => [0, 2000000],
        'pctMarque' => [0, 20], 'pctAssistance' => [0, 20], 'pctMarketing' => [0, 20], 'caisse' => [0, 5000], 'monnayeur' => [0, 5000], 'droitEntree' => [0, 200000],
        'objMatieres' => [5, 90], 'objPersonnel' => [5, 90], 'objGoogle' => [1, 5], 'objTaches' => [1, 100], 'objVisite' => [1, 100]];
    $v = $avant;
    foreach ($bornes as $k => [$min, $max]) {
        if (!array_key_exists($k, $b)) { continue; }
        if (in_array($k, ['prixAction', 'nbActions', 'dividende'], true) && ($b[$k] === null || $b[$k] === '')) { $v[$k] = null; continue; }
        if (!is_numeric($b[$k]) || (float) $b[$k] < $min || (float) $b[$k] > $max) { return [null, "« $k » : entre $min et $max"]; }
        $v[$k] = in_array($k, ['duree', 'nbActions'], true) ? (int) $b[$k] : (float) $b[$k];
    }
    if (array_key_exists('questionnaire', $b)) { $v['questionnaire'] = (bool) $b['questionnaire']; }
    if ($v['partMarque'] >= $v['but']) { return [null, 'La part de la marque doit rester sous le montant à réunir.']; }
    if ($v['min'] > $v['but'] - $v['partMarque']) { return [null, 'Le montant minimum dépasse la part des investisseurs.']; }
    return [$v, null];
}

/**
 * Les magasins dont un investisseur voit les chiffres : ceux où il a prêté, et ceux dont le franchisé a donné son accord
 * écrit. Si UN seul reste caché, son chiffre se déduirait du total : les magasins seulement accordés se cachent avec lui.
 * S'il n'y en a aucun à cacher avec lui, c'est le total du réseau qui ne se montre pas.
 * @return array{montres: list<string>, caches: list<string>, total: bool}
 */
function investVisibles(array $sids, array $accords, array $prets): array
{
    $sids = array_map('strval', $sids); $accords = array_map('strval', $accords); $prets = array_map('strval', $prets);
    $caches = array_values(array_diff($sids, $accords, $prets));
    if (count($caches) === 1) { $caches = array_values(array_diff($sids, $prets)); }
    return ['montres' => array_values(array_diff($sids, $caches)), 'caches' => $caches, 'total' => count($caches) !== 1];
}

/** Ce qui est réuni pour un magasin : la part de la marque et les prêts au contrat ou versés (un intérêt ne compte pas). */
function investReuni(array $R, array $placements): array
{
    $inv = 0.0;
    foreach ($placements as $p) { if (in_array($p['statut'], ['contrat', 'en_cours', 'termine'], true)) { $inv += (float) $p['montant']; } }
    $but = (float) $R['but']; $mq = (float) $R['partMarque'];
    return ['but' => $but, 'marque' => $mq, 'investisseurs' => $inv, 'reste' => max(0.0, $but - $mq - $inv)];
}

/** Une date plus N ans ; le 29 février tombe le 28. */
function investPlusAns(string $d, int $n): string
{
    [$a, $m, $j] = array_map('intval', explode('-', $d));
    return sprintf('%04d-%02d-%02d', $a + $n, $m, min($j, (int) date('t', mktime(0, 0, 0, $m, 1, $a + $n))));
}

/** L'échéancier d'un prêt : les intérêts chaque année, le capital à la fin. */
function investEcheancier(array $p): array
{
    $an = round((float) $p['montant'] * (float) $p['taux'] / 100, 2); $n = (int) $p['duree']; $out = [];
    for ($i = 1; $i <= $n; $i++) { $out[] = ['le' => $p['debut'] ? investPlusAns((string) $p['debut'], $i) : null, 'an' => $i, 'interets' => $an, 'capital' => $i === $n ? (float) $p['montant'] : 0.0]; }
    return $out;
}

/** La prochaine échéance d'un prêt en cours : la première dont la date n'est pas passée. */
function investProchain(array $p, string $auj): ?array
{
    if ($p['nature'] !== 'pret' || $p['statut'] !== 'en_cours' || empty($p['debut'])) { return null; }
    foreach (investEcheancier($p) as $e) { if ($e['le'] >= $auj) { return $e; } }
    return null;
}

/** La situation d'un investisseur : placé, valeur, gain payé, hausse des actions (jamais additionnés ensemble). */
function investSituation(array $placements, ?float $prixAction, string $auj): array
{
    $s = ['place' => 0.0, 'valeur' => 0.0, 'gain' => 0.0, 'hausse' => null, 'prochain' => null];
    foreach ($placements as $p) {
        foreach ($p['paiements'] ?? [] as $x) { if ($x['genre'] !== 'capital') { $s['gain'] += (float) $x['montant']; } }
        if ($p['statut'] !== 'en_cours') { continue; }
        $m = (float) $p['montant']; $s['place'] += $m;
        if ($p['nature'] === 'actions') {
            $v = $prixAction !== null ? (int) $p['nbActions'] * $prixAction : $m;
            $s['valeur'] += $v;
            if ($prixAction !== null) { $s['hausse'] = ($s['hausse'] ?? 0.0) + $v - $m; }
            continue;
        }
        $rendu = 0.0;
        foreach ($p['paiements'] ?? [] as $x) { if ($x['genre'] === 'capital') { $rendu += (float) $x['montant']; } }
        $s['valeur'] += max(0.0, $m - $rendu);
        $e = investProchain($p, $auj);
        if ($e !== null && ($s['prochain'] === null || $e['le'] < $s['prochain']['le'])) { $s['prochain'] = $e + ['libelle' => $p['libelle'] ?? '']; }
    }
    return $s;
}

/** Les `$n` mois qui finissent au mois `$fin` (AAAA-MM), du plus ancien au plus récent. */
function investMois(string $fin, int $n): array
{
    $out = [];
    for ($i = $n - 1; $i >= 0; $i--) { $out[] = date('Y-m', strtotime($fin . '-01 -' . $i . ' months')); }
    return $out;
}

/** Un mois d'un magasin : ventes hors TVA et coûts du panel. Un coût manquant laisse le résultat inconnu. */
function investMoisMagasin(?float $ht, ?array $c): ?array
{
    if ($ht === null || $ht <= 0) { return null; }
    $lu = static fn (string $k): ?float => is_array($c) && empty($c['indispo']) && (float) ($c[$k] ?? 0) > 0 && (int) ($c['sansValeur'][$k] ?? 0) === 0 ? round((float) $c[$k], 2) : null;
    return ['ca' => round($ht, 2), 'matieres' => $lu('matiere'), 'personnel' => $lu('labour'), 'frais' => $lu('overhead')];
}

/** Le compte de résultat d'une suite de mois ; `mois` : ceux qui ont des ventes. Un coût absent d'un mois reste inconnu. */
function investCompte(array $serie, array $mois): ?array
{
    $t = ['ca' => 0.0, 'matieres' => 0.0, 'personnel' => 0.0, 'frais' => 0.0]; $n = 0;
    foreach ($mois as $m) {
        $x = $serie[$m] ?? null;
        if ($x === null) { continue; }
        $n++;
        foreach ($t as $k => $v) { $t[$k] = $v === null || $x[$k] === null ? null : $v + $x[$k]; }
    }
    if ($n === 0) { return null; }
    $res = $t['matieres'] === null || $t['personnel'] === null || $t['frais'] === null ? null : $t['ca'] - $t['matieres'] - $t['personnel'] - $t['frais'];
    return $t + ['resultat' => $res, 'mois' => $n];
}

/** La valeur d'un magasin : le multiple de son résultat de douze mois pleins ; inconnue s'il manque un mois ou un coût. */
function investValeur(array $serie, string $fin, float $multiple): ?float
{
    $c = investCompte($serie, investMois($fin, 12));
    return $c === null || $c['mois'] < 12 || $c['resultat'] === null ? null : round(max(0.0, $c['resultat']) * $multiple, -3);
}

/** Les objectifs d'un magasin : [nom, mesuré, objectif, atteint (null : pas de donnée), unité]. */
function investObjectifs(array $R, ?array $compte, ?float $caTtc, ?float $budget, array $mes): array
{
    $pct = static fn (?float $v): ?float => $v === null || $compte === null || $compte['ca'] <= 0 ? null : round($v / $compte['ca'] * 100, 1);
    $L = [
        ['Ventes', $caTtc, $budget, 'eur', 1], ['Matières', $pct($compte['matieres'] ?? null), (float) $R['objMatieres'], 'pct', -1],
        ['Personnel', $pct($compte['personnel'] ?? null), (float) $R['objPersonnel'], 'pct', -1], ['Note Google', $mes['google'] ?? null, (float) $R['objGoogle'], 'note', 1],
        ['Tâches faites', $mes['taches'] ?? null, (float) $R['objTaches'], 'pct', 1], ['Visite de la marque', $mes['visite'] ?? null, (float) $R['objVisite'], 'cent', 1],
    ];
    return array_map(static fn (array $l): array => ['nom' => $l[0], 'mesure' => $l[1], 'objectif' => $l[2], 'unite' => $l[3],
        'atteint' => $l[1] === null || $l[2] === null ? null : ($l[4] > 0 ? $l[1] >= $l[2] : $l[1] <= $l[2])], $L);
}

/** Le score d'un magasin sur 20 : la moyenne de la note Google, des tâches faites et de la visite ; null s'il en manque une. */
function investScore(array $mes): ?float
{
    if (!isset($mes['google'], $mes['taches'], $mes['visite'])) { return null; }
    return round(($mes['google'] / 5 + $mes['taches'] / 100 + $mes['visite'] / 100) / 3 * 20, 1);
}

/** Ce que la marque reçoit des magasins sur des mois, selon le contrat (pas ses comptes) : [nom, calcul, montant]. */
function investRedevances(array $R, float $ventes, int $moisMagasins): array
{
    return [['Marque', $R['pctMarque'], $ventes * $R['pctMarque'] / 100], ['Assistance et formation', $R['pctAssistance'], $ventes * $R['pctAssistance'] / 100],
        ['Marketing', $R['pctMarketing'], $ventes * $R['pctMarketing'] / 100], ['Caisse et webshop', null, $R['caisse'] * $moisMagasins], ['Monnayeur', null, $R['monnayeur'] * $moisMagasins]];
}

const INVEST_CHAMPS_PRES = ['age' => 20, 'metier' => 120, 'mot' => 300, 'presentation' => 1500, 'formation' => 200, 'langues' => 120, 'projet' => 1500, 'video' => 300];

/** La présentation envoyée par un candidat : [valeurs, null] ou [null, message]. Seuls ces champs existent. */
function investPresentationValider(array $b): array
{
    $v = [];
    foreach (INVEST_CHAMPS_PRES as $k => $max) {
        $x = trim(is_scalar($b[$k] ?? '') ? (string) ($b[$k] ?? '') : '');
        if (mb_strlen($x) > $max) { return [null, "Un texte est trop long ($max caractères au plus)."]; }
        $v[$k] = $x;
    }
    if ($v['video'] !== '' && (!preg_match('#^https://#i', $v['video']) || filter_var($v['video'], FILTER_VALIDATE_URL) === false)) { return [null, 'Le lien de la vidéo doit commencer par https://']; }
    $v['experience'] = [];
    foreach (array_slice(is_array($b['experience'] ?? null) ? $b['experience'] : [], 0, 8) as $x) {
        $p = mb_substr(trim((string) (is_array($x) && is_scalar($x[0] ?? null) ? $x[0] : '')), 0, 60); $q = mb_substr(trim((string) (is_array($x) && is_scalar($x[1] ?? null) ? $x[1] : '')), 0, 200);
        if ($p !== '' || $q !== '') { $v['experience'][] = [$p, $q]; }
    }
    return [$v, null];
}

/** Un mot de passe : dix caractères au moins. null, ou le message. */
function investMdpRefus(string $m): ?string
{
    return mb_strlen($m) < 10 ? 'Dix caractères au moins.' : (strlen($m) > 72 ? 'Mot de passe trop long.' : null);
}

/* --- le mobile et le code par SMS ---------------------------------------------------------------------------------------- */

/** Un mobile au format international (+32470123456), ou null. Un numéro belge doit être un mobile : le SMS n'arrive pas sur un fixe. */
function investMobile(mixed $v): ?string
{
    $n = (string) preg_replace('/[^\d+]/', '', str_replace('(0)', '', is_scalar($v) ? (string) $v : ''));
    if (str_starts_with($n, '00')) { $n = '+' . substr($n, 2); }
    elseif (str_starts_with($n, '0')) { $n = '+32' . substr($n, 1); }
    elseif ($n !== '' && $n[0] !== '+') { $n = '+' . $n; }
    if (str_starts_with($n, '+320')) { $n = '+32' . substr($n, 4); }
    return preg_match(str_starts_with($n, '+32') ? '/^\+324\d{8}$/' : '/^\+[1-9]\d{7,14}$/', $n) ? $n : null;
}

/** Le texte FIXE du SMS. Le CRM n'en laisse partir aucun autre (recrutement/app/crm/api/index.php, sms-connexion) : changer les deux. */
function investTexteSms(string $code): string
{
    return "L'Atelier By : votre code pour ouvrir votre espace est " . substr($code, 0, 3) . ' ' . substr($code, 3) . '. Il vaut 10 minutes. Ne le donnez à personne.';
}

/* --- le questionnaire ---------------------------------------------------------------------------------------------------- */

/** Les réponses permises : [question => [plusieurs choix ?, valeurs]]. */
const INVEST_QUESTIONS = [
    'vie' => [true, ['salarie', 'indep', 'retraite', 'autre']], 'exp' => [true, ['non', 'bourse', 'immo', 'ent']],
    'type' => [false, ['regulier', 'batisseur', 'deux', 'sais']], 'perte' => [false, ['ok', 'dur', 'non']], 'temps' => [false, ['avant', 'apres']],
    'gout' => [true, ['pres', 'cand', 'chif', 'marque', 'pain', 'disc']], 'montant' => [false, ['m25', 'm50', 'plus', 'nsp']],
    'appel' => [true, ['matin', 'midi', 'aprem', 'soir']],
];

/** Les réponses reçues, nettoyées ; null s'il en manque une ou si une valeur est inconnue. */
function investReponses(mixed $b): ?array
{
    if (!is_array($b)) { return null; }
    $o = [];
    foreach (INVEST_QUESTIONS as $k => [$plusieurs, $permis]) {
        $v = $b[$k] ?? null;
        if (!is_array($v) || $v === [] || array_filter($v, static fn (mixed $x): bool => !in_array($x, $permis, true)) !== []) { return null; }
        $v = array_values(array_unique($v));
        if (!$plusieurs && count($v) !== 1) { return null; }
        $o[$k] = $v;
    }
    if (in_array('non', $o['exp'], true) && count($o['exp']) > 1) { return null; }
    $mot = is_string($b['mot'] ?? null) ? trim($b['mot']) : '';
    return mb_strlen($mot) > 600 ? null : $o + ['mot' => $mot];
}

/**
 * Ce qui colle aux réponses : 'attendre' (il ne peut pas perdre cet argent, ou en a besoin avant la fin), 'pret', 'actions' ou
 * 'deux'. Les actions ne se proposent que si la marque en vend, et jamais à qui une perte ferait mal.
 */
function investProposition(array $r, bool $actions): string
{
    if ($r['perte'][0] === 'non' || $r['temps'][0] === 'avant') { return 'attendre'; }
    if (!$actions || $r['perte'][0] === 'dur') { return 'pret'; }
    return match ($r['type'][0]) {
        'batisseur' => 'actions', 'deux' => 'deux', 'regulier' => 'pret',
        default => in_array('marque', $r['gout'], true) && !in_array('cand', $r['gout'], true) ? 'actions' : 'pret',
    };
}
