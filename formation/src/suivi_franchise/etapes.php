<?php
declare(strict_types=1);

namespace SuiviFranchise;

/**
 * Suivi franchisé — lire les dossiers : les étapes après la signature (for_sf_etapes), la règle des cases, des délais et
 * des règles d'étape (au CRM : `casesPour`, `delaiEtape`, `bloqueFeuille`, `raisonGuides` — dans le navigateur), la frise
 * d'un dossier et la liste des dossiers. Routes : GET /dossiers?filtre=, GET /dossiers/{id} ; les gestes
 * PUT /dossiers/{id}/cases|dates, POST /dossiers/{id}/precedente|arreter|rouvrir|valider.
 *
 * Un dossier (for_sf_dossiers) garde `etape_dates` {i: date de validation} et `jalons_etat` {i: {k: {at, par, mot?, valeur?}}}
 * (cases cochées à la main) ; `signe_le` = la signature du contrat (référence -1 d'un délai).
 */

/** Un objet JSON (texte de la base ou tableau déjà lu) ; [] sinon. */
function sf_json_objet($v): array
{
    if (is_array($v)) { return $v; }
    $d = is_string($v) && $v !== '' ? json_decode($v, true) : null;
    return is_array($d) ? $d : [];
}

/** Minuscules sans accents (comparer des noms d'étapes). */
function sf_sans_accents(string $s): string
{
    $s = mb_strtolower($s, 'UTF-8');
    if (class_exists('\Normalizer')) {
        $n = \Normalizer::normalize($s, \Normalizer::FORM_D);
        if (is_string($n)) { $s = (string) preg_replace('/\p{Mn}+/u', '', $n); }
    }
    return strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
        'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae']);
}

/** Aujourd'hui (Bruxelles), AAAA-MM-JJ. */
function sf_auj(): string
{
    return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Brussels')))->format('Y-m-d');
}

/** AAAA-MM-JJ → JJ/MM/AAAA. */
function sf_jma(string $d): string
{
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $d, $m) ? "$m[3]/$m[2]/$m[1]" : $d;
}

/** Jours d'aujourd'hui à une date (négatif = passée). */
function sf_jours_jusqua(string $date): int
{
    return (int) (new \DateTimeImmutable(sf_auj()))->diff(new \DateTimeImmutable(substr($date, 0, 10)))->format('%r%a');
}

/* ---- les étapes --------------------------------------------------------------------------------------------------- */

/** Les cases d'une étape, nettoyées : [{k, label, type, requis}]. */
function sf_jalons_propres($v): array
{
    $out = [];
    foreach (sf_json_objet($v) as $j) {
        if (!is_array($j) || trim((string) ($j['k'] ?? '')) === '') { continue; }
        $out[] = ['k' => trim((string) $j['k']), 'label' => (string) ($j['label'] ?? ''), 'type' => (string) (($j['type'] ?? '') ?: 'case'), 'requis' => !empty($j['requis'])];
    }
    return $out;
}

/** Les étapes actives triées (position, id). */
function sf_etapes(): array
{
    ensureSuiviFranchise();
    $out = [];
    foreach (db()->query('SELECT * FROM for_sf_etapes WHERE actif = 1 ORDER BY position, id')->fetchAll(\PDO::FETCH_ASSOC) as $r) {
        $out[] = [
            'id' => (int) $r['id'], 'nom' => (string) $r['nom'], 'couleur' => (string) ($r['couleur_phase'] ?? ''), 'jalons' => sf_jalons_propres($r['jalons'] ?? null),
            'delaiMin' => $r['delai_min'] === null ? null : (int) $r['delai_min'], 'delaiUnite' => ($r['delai_unite'] ?? '') === 'mois' ? 'mois' : 'jours',
            'delaiDepuis' => $r['delai_depuis'] === null ? null : (int) $r['delai_depuis'],
            'owners' => array_values(array_filter(array_map('strval', sf_json_objet($r['owner_noms'] ?? null)), fn ($n) => trim($n) !== '')),
            'mailObjet' => (string) ($r['mail_objet'] ?? ''), 'mailCorps' => (string) ($r['mail_corps'] ?? ''), 'smsCorps' => (string) ($r['sms_corps'] ?? ''),
        ];
    }
    return $out;
}

/**
 * Les noms des étapes actives, dans l'ordre : le SEUL lecteur des noms et des index d'étape hors d'ici et des Réglages
 * (une étape retirée garde sa ligne, `actif = 0`, et son ancienne position : la lire décalerait les index qui suivent).
 */
function sf_etapes_noms(): array
{
    return array_map('strval', array_column(sf_etapes(), 'nom'));
}

/** « Pierre B. · Loïc » : qui s'occupe d'une étape. */
function sf_qui_etape(array $etape): string
{
    return implode(' · ', (array) ($etape['owners'] ?? []));
}

/** La date de validation de l'étape $i (`etape_dates[$i]`, '' si absente) ; $i = -1 : la signature (`signe_le`). */
function sf_date_etape(array $dossier, int $i): string
{
    if ($i === -1) { return (string) ($dossier['signe_le'] ?? ''); }
    $v = sf_json_objet($dossier['etape_dates'] ?? null)[(string) $i] ?? '';
    return is_scalar($v) ? (string) $v : '';
}

/**
 * Le délai minimum de l'étape $i : null sans délai ; sinon {n, unite, ref, depuis, des} (dates AAAA-MM-JJ, '' si la date
 * de départ est inconnue). Référence : `delaiDepuis` ≥ 0 et < $i ⇒ cette étape ; -1 ⇒ la signature ; sinon l'étape
 * précédente (la signature à l'étape 0). Un mois = le même jour du mois suivant, ramené au dernier jour du mois.
 */
function sf_delai(array $etape, array $dossier, int $i): ?array
{
    $n = (int) ($etape['delaiMin'] ?? 0);
    if ($n <= 0) { return null; }
    $unite = ($etape['delaiUnite'] ?? '') === 'mois' ? 'mois' : 'jours';
    $dd = $etape['delaiDepuis'] ?? null;
    $ref = $dd !== null && (int) $dd === -1 ? -1 : ($dd !== null && (int) $dd >= 0 && (int) $dd < $i ? (int) $dd : $i - 1);
    $depuis = substr(sf_date_etape($dossier, $ref), 0, 10);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $depuis) !== 1) { return ['n' => $n, 'unite' => $unite, 'ref' => $ref, 'depuis' => '', 'des' => '']; }
    $d0 = new \DateTimeImmutable($depuis);
    if ($unite === 'mois') {
        $premier = $d0->modify('first day of this month')->modify('+' . $n . ' months');
        $jour = min((int) $d0->format('j'), (int) $premier->format('t'));
        $des = $premier->setDate((int) $premier->format('Y'), (int) $premier->format('n'), $jour);
    } else {
        $des = $d0->modify('+' . $n . ' days');
    }
    return ['n' => $n, 'unite' => $unite, 'ref' => $ref, 'depuis' => $depuis, 'des' => $des->format('Y-m-d')];
}

/* ---- les cases ----------------------------------------------------------------------------------------------------- */

/** Les étiquettes d'une ligne du fil (texte « a,b » ou liste). */
function sf_tags_de($t): array
{
    $l = is_array($t) ? $t : explode(',', (string) $t);
    return array_values(array_filter(array_map(fn ($x) => trim((string) $x), $l), fn ($x) => $x !== ''));
}

/**
 * Les cases de l'étape $i d'un dossier : [{k, label, type, requis, fait, auto, at, par, mot, valeur}]. Jalons :
 * `$dossier['jalons']` s'il est donné, sinon ceux de l'étape. `$fil` = les lignes du fil du dossier (for_sf_fil).
 *   - `mail` (auto) : l'e-mail de l'étape $i, parti à la validation de l'étape $i - 1 (ligne sortante, e-mail, envoyée,
 *     etape_idx = $i) ; à l'étape 0, un e-mail sortant parti depuis la signature. Se coche aussi à la main.
 *   - `resume` : une note du fil d'etape_idx = $i portant l'étiquette « resume:<k> ».
 *   - les autres (case, presence, remis, montant, rdv, formulaire, immersion, franchises) : cochées à la main.
 */
function sf_cases(array $dossier, int $i, array $fil): array
{
    $jalons = array_key_exists('jalons', $dossier) ? sf_jalons_propres($dossier['jalons']) : (sf_etapes()[$i]['jalons'] ?? []);
    $etat = sf_json_objet($dossier['jalons_etat'] ?? null)[(string) $i] ?? [];
    $etat = is_array($etat) ? $etat : [];
    $signe = substr((string) ($dossier['signe_le'] ?? ''), 0, 10);
    $idx = static fn (array $l): ?int => isset($l['etape_idx']) && $l['etape_idx'] !== null && $l['etape_idx'] !== '' ? (int) $l['etape_idx'] : null;
    $plusRecente = static function (array $lignes): ?array {
        usort($lignes, fn ($a, $b) => strcmp((string) ($b['cree_le'] ?? ''), (string) ($a['cree_le'] ?? '')));
        return $lignes[0] ?? null;
    };
    $out = [];
    foreach ($jalons as $j) {
        $base = ['k' => $j['k'], 'label' => $j['label'], 'type' => $j['type'], 'requis' => $j['requis'], 'fait' => false, 'auto' => false, 'at' => '', 'par' => '', 'mot' => '', 'valeur' => ''];
        $m = is_array($etat[$j['k']] ?? null) ? $etat[$j['k']] : null;
        $main = $m === null ? null : ['fait' => true, 'auto' => false, 'at' => (string) ($m['at'] ?? ''), 'par' => (string) ($m['par'] ?? ''),
            'mot' => (string) ($m['mot'] ?? ''), 'valeur' => is_scalar($m['valeur'] ?? null) ? (string) $m['valeur'] : ''];
        if ($j['type'] === 'mail') {
            $partis = array_filter($fil, fn ($l) => ($l['sens'] ?? '') === 'sortant' && ($l['canal'] ?? '') === 'email' && in_array($l['statut'] ?? '', ['envoye', 'sent'], true)
                && ($i === 0 ? ($signe === '' || substr((string) ($l['cree_le'] ?? ''), 0, 10) >= $signe) : $idx($l) === $i));
            $l = $plusRecente(array_values($partis));
            if ($l !== null) { $out[] = array_merge($base, ['fait' => true, 'auto' => true, 'at' => (string) ($l['cree_le'] ?? ''), 'par' => (string) ($l['par'] ?? '')]); continue; }
        } elseif ($j['type'] === 'resume') {
            $notes = array_filter($fil, fn ($l) => (($l['sens'] ?? '') === 'note' || ($l['canal'] ?? '') === 'note') && $idx($l) === $i
                && in_array('resume:' . $j['k'], sf_tags_de($l['tags'] ?? ''), true));
            $l = $plusRecente(array_values($notes));
            if ($l !== null) {
                $t = (string) ($l['texte'] ?? '');
                $pre = $j['label'] . ' — ';
                $out[] = array_merge($base, ['fait' => true, 'at' => (string) ($l['cree_le'] ?? ''), 'par' => (string) ($l['par'] ?? ''),
                    'mot' => str_starts_with($t, $pre) ? substr($t, strlen($pre)) : $t]);
            } else { $out[] = $base; }
            continue;
        }
        $out[] = $main !== null ? array_merge($base, $main) : $base;
    }
    return $out;
}

/* ---- les règles d'étape (au CRM : raisonGuides) ------------------------------------------------------------------- */

/**
 * La règle d'étape qui s'applique à l'étape $i : 'examen' (« examen » ou « journée test » dans le nom), 'ouverture' (nom qui
 * commence par « Ouverture »), 'formation' (la PREMIÈRE étape dont le nom contient le mot « formation »), sinon null.
 */
function sf_quoi_guides(array $etape, int $i, array $etapes): ?string
{
    $n = sf_sans_accents((string) ($etape['nom'] ?? ''));
    if (preg_match('/\bexamen\b|\bjournee test\b/u', $n) === 1) { return 'examen'; }
    if (preg_match('/^\s*ouverture\b/u', $n) === 1) { return 'ouverture'; }
    foreach (array_values($etapes) as $j => $e) {
        if (preg_match('/\bformation\b/u', sf_sans_accents((string) ($e['nom'] ?? ''))) === 1) { return $j === $i ? 'formation' : null; }
    }
    return null;
}

/** La raison qui grise « Valider l'étape » d'après l'état de gd_etat() (traduction de raisonGuides du CRM), sinon null. */
function sf_raison_guides(array $etat, string $quoi): ?string
{
    $rg = (array) ($etat['regles'] ?? []);
    $fo = $etat['formation'] ?? null;
    if ($quoi === 'formation' && ($rg['formation'] ?? true) !== false && is_array($fo) && (int) ($fo['requis'] ?? 0) > 0 && (int) ($fo['valides'] ?? 0) < (int) $fo['requis']) {
        $m = array_map('strval', (array) ($fo['manque'] ?? []));
        return 'Blocs de formation d’avant l’ouverture : ' . (int) $fo['valides'] . '/' . (int) $fo['requis'] . ' validés'
            . ($m ? ' (' . (count($m) > 1 ? 'blocs' : 'bloc') . ' ' . implode(', ', $m) . ' à valider et signer par le formateur)' : '') . '.';
    }
    $ex = (array) ($etat['examen'] ?? []);
    if ($quoi === 'examen' && !empty($rg['examen'])) {
        if ((string) ($ex['valideLe'] ?? '') === '') { return 'Le bloc 10 (mise en route · examen) n’est pas encore validé et signé par le formateur.'; }
        if (empty($ex['reussi'])) { return 'Une compétence bloquante du bloc 10 n’est pas réussie : examen à refaire.'; }
    }
    $th = $etat['theorique'] ?? null;
    if ($quoi === 'examen' && ($rg['theorique'] ?? true) !== false && is_array($th) && !empty($th['banque']) && empty($th['reussi'])) {
        $ar = (array) ($th['aRefaire'] ?? []);
        return !empty($th['ouvert']) ? 'Examen théorique pas encore réussi' . ($ar ? ' (' . count($ar) . ' thème(s) à refaire)' : '') . '.'
            : 'Examen théorique pas encore ouvert (Examens théoriques › « Ouvrir l’examen »).';
    }
    if ($quoi === 'ouverture') {
        $at = (array) ($etat['attestation'] ?? []);
        $eq = (array) ($etat['equipe'] ?? []);
        $manque = array_map('strval', (array) ($at['manque'] ?? []));
        if (!empty($rg['ouverture']) && empty($at['complet'])) { return 'Attestation de fin de formation pas encore délivrée' . ($manque ? ' : ' . implode(', ', $manque) : '') . '.'; }
        $n = (int) ($eq['n'] ?? 0); $v = (int) ($eq['valides'] ?? 0);
        if (!empty($rg['equipe']) && ($n === 0 || $v < $n)) {
            return $n === 0 ? 'Aucun collaborateur dans l’équipe (Équipes des magasins).' : 'Plans de formation de l’équipe : ' . $v . '/' . $n . ' validés.';
        }
    }
    return null;
}

/**
 * Pourquoi « Valider l'étape » est grisé : '' si rien ; sinon les raisons jointes par une espace (cases requises, délai,
 * règle d'étape). Un dossier arrêté ou abouti : ''. `$guides` = gd_etat() déjà lu (sinon lu ici, seulement quand une
 * règle d'étape s'applique et que le dossier porte son nom).
 */
function sf_blocage(array $dossier, int $i, array $cases, ?array $delai, ?array $guides = null): string
{
    if (in_array((string) ($dossier['statut'] ?? 'ouvert'), ['arrete', 'abouti'], true)) { return ''; }
    $raisons = [];
    $manque = array_map(fn ($c) => '« ' . $c['label'] . ' »', array_values(array_filter($cases, fn ($c) => !empty($c['requis']) && empty($c['fait']))));
    if ($manque) { $raisons[] = 'À cocher : ' . implode(', ', $manque) . '.'; }
    if ($delai !== null) {
        $n = (int) $delai['n'];
        if ((string) $delai['des'] === '') {
            $raisons[] = 'Délai (' . $n . ' ' . ($delai['unite'] === 'mois' ? 'mois' : ($n > 1 ? 'jours' : 'jour')) . ') : date de départ inconnue — saisissez-la dans « À cocher ».';
        } elseif ((string) $delai['des'] > sf_auj()) {
            $raisons[] = 'Délai : validation possible à partir du ' . sf_jma((string) $delai['des']) . '.';
        }
    }
    $etapes = sf_etapes();
    $quoi = isset($etapes[$i]) ? sf_quoi_guides($etapes[$i], $i, $etapes) : null;
    $nom = (string) ($dossier['nom'] ?? '');
    if ($quoi !== null && ($guides !== null || $nom !== '')) {
        $g = sf_raison_guides($guides ?? gd_etat($nom), $quoi);
        if ($g !== null) { $raisons[] = $g; }
    }
    return implode(' ', $raisons);
}

/* ---- un dossier ---------------------------------------------------------------------------------------------------- */

/** Les lignes du fil de plusieurs dossiers : [dossier_id => [lignes]]. */
function sf_fil_lignes(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
    if ($ids === []) { return []; }
    $st = db()->prepare('SELECT id, dossier_id, sens, canal, objet, texte, a, statut, par, cree_le, etape_idx, tags FROM for_sf_fil WHERE dossier_id IN ('
        . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY cree_le, id');
    $st->execute($ids);
    $out = [];
    foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $l) { $out[(int) $l['dossier_id']][] = $l; }
    return $out;
}

/** Les countdowns NON archivés de cdn_projets(), par nom de dossier (un archivé n'est plus celui du dossier). */
function sf_countdowns_par_nom(): array
{
    $out = [];
    foreach (cdn_projets()['projets'] as $p) {
        if (!$p['archive']) { $out[(string) $p['prospect']] = $p; }
    }
    return $out;
}

/** L'étape courante d'un dossier : {i, nom, cases, delai, blocage, qui}, ou null (index hors des étapes). */
function sf_etape_courante(array $d, array $etapes, array $fil, ?array $guides = null): ?array
{
    $i = (int) $d['etape_idx'];
    $e = $etapes[$i] ?? null;
    if ($e === null) { return null; }
    $cases = sf_cases(['jalons' => $e['jalons']] + $d, $i, $fil);
    $delai = sf_delai($e, $d, $i);
    return ['i' => $i, 'nom' => $e['nom'], 'cases' => $cases, 'delai' => $delai, 'blocage' => sf_blocage($d, $i, $cases, $delai, $guides), 'qui' => sf_qui_etape($e)];
}

/**
 * La frise datée : signature, application créée, chaque étape, points du countdown en retard ou dans les 30 jours,
 * « Aujourd'hui », ouverture — triée par date ; une étape sans date garde sa place dans l'ordre des étapes ; un point en
 * retard daté d'avant la signature vient juste après elle.
 * Entrées {date, type, titre, sous, etat} (etat : ok · cur · avenir · retard).
 */
function sf_frise(array $d, array $etapes, ?array $cd): array
{
    $auj = sf_auj();
    $dans30 = (new \DateTimeImmutable($auj))->modify('+30 days')->format('Y-m-d');
    $idx = (int) $d['etape_idx'];
    $abouti = (string) $d['statut'] === 'abouti';
    $points = $cd !== null ? (gd_countdown((string) $d['nom'])['points'] ?? []) : [];
    $points = array_values(array_filter($points, fn ($p) => ($p['statut'] ?? '') !== 'na' && ($p['type'] ?? '') !== 'J'));
    $lignes = [];
    $seq = 0;
    $poser = static function (string $date, string $cle, string $type, string $titre, string $sous, string $etat) use (&$lignes, &$seq): void {
        $lignes[] = ['date' => $date, 'type' => $type, 'titre' => $titre, 'sous' => $sous, 'etat' => $etat,
            '_k' => $cle, '_r' => $etat === 'ok' ? 0 : ($type === 'ajd' ? 1 : 2), '_s' => $seq++];
    };
    $signe = substr((string) ($d['signe_le'] ?? ''), 0, 10);
    if ($signe !== '') { $poser($signe, $signe, 'signature', 'Contrat signé', 'venu du CRM', 'ok'); }
    if ($cd !== null && (string) ($cd['creeLe'] ?? '') !== '') {
        $c = substr((string) $cd['creeLe'], 0, 10);
        $poser($c, $c, 'point', 'Application créée', !empty($cd['accesEnvoye']) ? 'accès envoyé le ' . sf_jma(substr((string) $cd['accesEnvoye'], 0, 10)) : 'accès pas encore envoyé', 'ok');
    }
    $prec = $signe;
    foreach ($etapes as $i => $e) {
        $etat = $abouti || $i < $idx ? 'ok' : ($i === $idx ? 'cur' : 'avenir');
        $date = $etat === 'ok' ? substr(sf_date_etape($d, $i), 0, 10) : '';
        if ($etat !== 'ok') {
            // pas encore franchie : la date des points du countdown qui la concernent (le nom de l'étape, en mots entiers, dans leur titre)
            $motif = '/(^|\W)' . preg_quote(sf_sans_accents($e['nom']), '/') . '($|\W)/u';
            $dates = [];
            foreach ($points as $p) {
                if (trim($e['nom']) !== '' && (string) ($p['date'] ?? '') !== '' && preg_match($motif, sf_sans_accents((string) $p['titre'])) === 1) { $dates[] = (string) $p['date']; }
            }
            $date = $dates ? min($dates) : '';
        }
        $cle = $date !== '' ? $date : ($etat === 'cur' ? max($prec, $auj) : $prec);
        $prec = $cle;
        $poser($date, $cle, 'etape', $e['nom'], sf_qui_etape($e), $etat);
    }
    foreach ($points as $p) {
        if (($p['statut'] ?? '') === 'done') { continue; }
        $dates = $p['rec'] ?: ((string) ($p['date'] ?? '') !== '' ? [(string) $p['date']] : []);
        if (!$dates) { continue; }
        $sous = 'countdown · ' . cdn_resp_libelle($p);
        // un point en retard daté d'avant la signature se range juste après elle (la frise commence au contrat signé)
        if (max($dates) < $auj) { $poser(max($dates), max(max($dates), $signe), 'point', (string) $p['titre'], $sous, 'retard'); continue; }
        $proch = min(array_filter($dates, fn ($x) => $x >= $auj));
        if ($proch <= $dans30) { $poser($proch, $proch, 'point', (string) $p['titre'], $sous, 'avenir'); }
    }
    $poser($auj, $auj, 'ajd', 'Aujourd’hui', '', 'cur');
    $ouv = (string) ($cd['ouverture'] ?? '');
    if ($ouv !== '') {
        $j = sf_jours_jusqua($ouv);
        $poser($ouv, $ouv, 'ouverture', 'Ouverture', $j >= 0 ? 'J-' . $j : 'ouvert depuis ' . -$j . ' j', $ouv < $auj ? 'ok' : 'avenir');
    }
    usort($lignes, fn ($a, $b) => [$a['_k'], $a['_r'], $a['_s']] <=> [$b['_k'], $b['_r'], $b['_s']]);
    return array_map(fn ($l) => array_diff_key($l, ['_k' => 1, '_r' => 1, '_s' => 1]), $lignes);
}

/**
 * Le dossier, pour l'écran « Le dossier » : identité, étapes, étape courante, countdown, guides, frise, `premierMail`
 * {aEnvoyer, etape : le nom de l'étape 0} (sf_premier_mail_a_envoyer), puis le fil.
 */
function sf_dossier_vue(int $id, bool $crm = true): ?array
{
    ensureSuiviFranchise();
    $st = db()->prepare('SELECT * FROM for_sf_dossiers WHERE id = ?');
    $st->execute([$id]);
    $d = $st->fetch(\PDO::FETCH_ASSOC);
    if (!$d) { return null; }
    $nom = (string) $d['nom'];
    $etapes = sf_etapes();
    $fil = sf_fil_lignes([$id])[$id] ?? [];
    $cd = sf_countdowns_par_nom()[$nom] ?? null;
    $guides = gd_etat($nom);
    return [
        'dossier' => ['id' => (int) $d['id'], 'candId' => (int) $d['cand_id'], 'nom' => $nom, 'email' => (string) ($d['email'] ?? ''), 'telephone' => (string) ($d['telephone'] ?? ''),
            'lang' => (string) $d['lang'], 'ville' => (string) ($d['ville'] ?? ''), 'oppId' => $d['opp_id'] === null ? null : (int) $d['opp_id'],
            'consultant' => (string) ($d['consultant'] ?? ''), 'signeLe' => (string) ($d['signe_le'] ?? ''), 'statut' => (string) $d['statut'], 'motif' => (string) ($d['motif'] ?? ''),
            'etapeIdx' => (int) $d['etape_idx']],
        'etapes' => array_map(fn ($e, $i) => ['i' => $i, 'nom' => $e['nom'], 'couleur' => $e['couleur'], 'date' => substr(sf_date_etape($d, $i), 0, 10), 'qui' => sf_qui_etape($e)],
            $etapes, array_keys($etapes)),
        'courante' => sf_etape_courante($d, $etapes, $fil, $guides),
        'countdown' => $cd,
        'guides' => $guides,
        'frise' => sf_frise($d, $etapes, $cd),
        'premierMail' => ['aEnvoyer' => sf_premier_mail_a_envoyer($d, $fil), 'etape' => (string) ($etapes[0]['nom'] ?? '')],
    ] + sf_fil_lire($d, $crm);
}

/* ---- la liste des dossiers ----------------------------------------------------------------------------------------- */

/**
 * La liste des dossiers (`encours` : ouverts · `ouverts` : aboutis · `tous` : sans les arrêtés), les indicateurs et les
 * compteurs du rail (calculés sur les dossiers ouverts, quel que soit le filtre).
 */
function sf_dossiers_liste(string $filtre): array
{
    ensureSuiviFranchise();
    $filtre = in_array($filtre, ['encours', 'ouverts', 'tous'], true) ? $filtre : 'encours';
    $etapes = sf_etapes();
    $nEtapes = count($etapes);
    $iExamen = null;
    foreach ($etapes as $i => $e) { if (sf_quoi_guides($e, $i, $etapes) === 'examen') { $iExamen = $i; break; } }
    $rows = db()->query("SELECT * FROM for_sf_dossiers WHERE statut <> 'arrete' ORDER BY nom")->fetchAll(\PDO::FETCH_ASSOC);
    $cds = sf_countdowns_par_nom();
    $fils = sf_fil_lignes(array_column($rows, 'id'));
    $err = null;
    $banque = exm_banque($err);
    $auj = sf_auj();
    $il30 = (new \DateTimeImmutable($auj))->modify('-30 days')->format('Y-m-d');
    $lignes = [];
    $kpi = ['arrives30' => 0, 'retard' => 0, 'formation' => ['valides' => 0, 'requis' => 0], 'examensAOuvrir' => 0, 'prochaine' => null];
    $cpt = ['dossiers' => 0, 'taches' => 0, 'formation' => 0, 'examens' => 0, 'renouvellements' => 0];
    foreach ($rows as $d) {
        $nom = (string) $d['nom'];
        $ouvert = (string) $d['statut'] === 'ouvert';
        $i = (int) $d['etape_idx'];
        $e = $etapes[$i] ?? null;
        $cd = $cds[$nom] ?? null;
        $quoi = $e !== null ? sf_quoi_guides($e, $i, $etapes) : null;
        // gd_etat (formation, examen, équipe) n'est lu que pour un dossier ouvert dont l'étape courante porte une règle d'étape.
        $guides = $quoi !== null && $ouvert ? gd_etat($nom) : null;
        $cour = sf_etape_courante($d, $etapes, $fils[(int) $d['id']] ?? [], $guides);
        $fo = gd_formation_pre(fmt_validations($nom));
        $th = exm_etat($nom, $banque);
        $examen = $banque === null ? '—' : ($th['reussi'] ? 'reussi' : ($th['ouvert'] ? 'ouvert' : ($iExamen !== null && $i >= $iExamen ? 'a_ouvrir' : '—')));
        $ouv = $cd !== null ? (string) ($cd['ouverture'] ?? '') : '';
        if ($cour !== null && $cour['blocage'] !== '') { $prochaine = $cour['blocage']; }
        elseif ($cour !== null && $ouvert) { $prochaine = 'Valider « ' . $cour['nom'] . ' »'; }
        elseif (!empty($cd['prochain'])) { $prochaine = $cd['prochain']['titre'] . ' · ' . sf_jma((string) $cd['prochain']['date']); }
        else { $prochaine = ''; }
        $ligne = [
            'id' => (int) $d['id'], 'nom' => $nom, 'ville' => (string) ($d['ville'] ?? ''), 'signeLe' => (string) ($d['signe_le'] ?? ''),
            'ouverture' => $ouv !== '' ? $ouv : null, 'jours' => $ouv !== '' ? sf_jours_jusqua($ouv) : null,
            'etape' => ['i' => $i, 'n' => $nEtapes, 'nom' => (string) ($e['nom'] ?? ''), 'couleur' => (string) ($e['couleur'] ?? '')],
            'countdown' => $cd !== null ? ['id' => (int) $cd['id'], 'retard' => (int) $cd['retard'], 'adater' => (int) $cd['adater'], 'faits' => (int) $cd['faits'], 'total' => (int) $cd['total']] : null,
            'formation' => ['valides' => $fo['valides'], 'requis' => $fo['requis']], 'examen' => $examen,
            'app' => ['appareils' => (int) ($cd['appareils'] ?? 0), 'accesEnvoye' => $cd['accesEnvoye'] ?? null],
            'prochaine' => $prochaine, 'statut' => (string) $d['statut'],
        ];
        if ($ouvert) {
            $cpt['dossiers']++;
            if (substr((string) $d['cree_le'], 0, 10) >= $il30) { $kpi['arrives30']++; }
            $kpi['retard'] += (int) ($cd['retard'] ?? 0);
            $kpi['formation']['valides'] += $fo['valides'];
            $kpi['formation']['requis'] += $fo['requis'];
            if ($fo['requis'] > 0 && $fo['valides'] < $fo['requis']) { $cpt['formation']++; }
            if ($quoi === 'examen' && !$th['ouvert'] && !$th['reussi']) { $kpi['examensAOuvrir']++; }
            if ($ouv !== '' && $ouv >= $auj && ($kpi['prochaine'] === null || $ouv < $kpi['prochaine']['date'])) {
                $kpi['prochaine'] = ['nom' => $nom, 'ville' => (string) ($d['ville'] ?? ''), 'date' => $ouv, 'jours' => sf_jours_jusqua($ouv)];
            }
        }
        if ($filtre === 'tous' || ($filtre === 'encours' && $ouvert) || ($filtre === 'ouverts' && (string) $d['statut'] === 'abouti')) { $lignes[] = $ligne; }
    }
    usort($lignes, fn ($a, $b) => [$a['ouverture'] === null ? 1 : 0, (string) $a['ouverture'], $a['nom']] <=> [$b['ouverture'] === null ? 1 : 0, (string) $b['ouverture'], $b['nom']]);
    $cpt['taches'] = $kpi['retard'];
    $cpt['examens'] = $kpi['examensAOuvrir'];
    $cpt['renouvellements'] = count(array_filter(gd_renouvellements(), fn ($r) => $r['jours'] <= 30));
    return ['dossiers' => $lignes, 'kpi' => $kpi, 'compteurs' => $cpt];
}

/* ---- routes -------------------------------------------------------------------------------------------------------- */

/** L'adresse du portail de formation, d'après la requête (schéma + hôte) ; relative sans hôte lisible. */
function sf_portail_formation(): string
{
    $hote = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($hote === '' || preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $hote) !== 1) { return '/formation/'; }
    $https = sf_https();
    return ($https ? 'https' : 'http') . '://' . $hote . '/formation/';
}

/** GET /config : ce que la page lit avant tout (servie même éteinte et sans identité, `qui` null alors ; ne lit aucune table for_*). */
function sf_config(): array
{
    return ['actif' => setting('actif') === '1', 'migration' => sf_migration_faite(), 'qui' => sf_qui_verifie(), 'crmUrl' => sf_crm_url(),
        'cockpit' => \Db::config()['cockpitUrl'] ?? null, 'portailFormation' => sf_portail_formation(), 'smsPret' => sf_sms_pret()];
}

/* ---- les gestes sur l'étape ------------------------------------------------------------------------------------------ */

/** Une erreur de route : {error, …} avec son code HTTP. */
function sf_refus(int $code, string $erreur, array $plus = []): array
{
    return ['_code' => $code, 'error' => $erreur] + $plus;
}

/**
 * Un geste sur un dossier, sous verrou : la ligne est relue `FOR UPDATE` dans une transaction, `$f($d)` écrit et rend
 * null (ou une erreur `_code`, rien n'est alors écrit) ou {apres: callable} exécuté APRÈS la validation (fil, CRM) ;
 * rend la vue du dossier (+ ce que rend `apres`). Un dossier arrêté ou abouti (409 `arrete` / `abouti`) refuse tout sauf si `$arrete` est vrai (arrêter, rouvrir).
 */
function sf_geste(int $id, callable $f, bool $arrete = false): array
{
    ensureSuiviFranchise();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM for_sf_dossiers WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $d = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$d) { $pdo->rollBack(); return sf_refus(404, 'introuvable'); }
        if (!$arrete && $d['statut'] !== 'ouvert') { $pdo->rollBack(); return sf_refus(409, (string) $d['statut']); }
        $r = $f($d);
        if (isset($r['_code'])) { $pdo->rollBack(); return $r; }
        $pdo->commit();
    } catch (\Throwable $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
    $plus = isset($r['apres']) && is_callable($r['apres']) ? ($r['apres'])() : [];
    return (sf_dossier_vue($id, false) ?? []) + (is_array($plus) ? $plus : []);
}

/** Cocher ou décocher une case de l'étape `etape` (`mot`, `valeur` ; un montant : `at` = AAAA-MM-JJ du versement). */
function sf_geste_case(int $id, array $b): array
{
    $etapes = sf_etapes();
    $i = (int) ($b['etape'] ?? -1);
    $k = trim((string) ($b['k'] ?? ''));
    $jalon = null;
    foreach ($etapes[$i]['jalons'] ?? [] as $j) { if ($j['k'] === $k) { $jalon = $j; } }
    if ($jalon === null) { return sf_refus(422, 'case'); }
    $fait = !empty($b['fait']);
    $mot = trim((string) ($b['mot'] ?? ''));
    if ($fait && $jalon['type'] === 'resume' && $mot === '') { return sf_refus(422, 'mot'); }
    // Un montant porte la date du versement (au CRM : « Saisir la date et le montant »), jamais à venir ; ailleurs, l'heure du geste.
    $jour = '';
    if ($fait && $jalon['type'] === 'montant' && isset($b['at']) && (string) $b['at'] !== '') {
        $jour = (string) $b['at'];
        $okJour = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $jour, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && $jour <= sf_auj();
        if (!$okJour) { return sf_refus(422, 'date'); }
    }
    return sf_geste($id, function (array $d) use ($etapes, $i, $k, $jalon, $fait, $mot, $b, $jour): ?array {
        // Les étapes relues sous le verrou du dossier (les Réglages le prennent aussi) : réordonnées entre-temps, la case
        // irait sous un autre index.
        if (sf_etapes() !== $etapes) { return sf_refus(409, 'etape'); }
        $etat = sf_json_objet($d['jalons_etat']);
        $cases = sf_cases($d, $i, sf_fil_lignes([(int) $d['id']])[(int) $d['id']] ?? []);
        $actuelle = array_values(array_filter($cases, fn ($c) => $c['k'] === $k))[0] ?? null;
        $par = sf_par();
        if (!$fait) {
            // Une case calculée (e-mail parti, résumé du fil) ne se retire pas d'ici : sa preuve est au fil.
            if ($actuelle !== null && ($actuelle['auto'] || $jalon['type'] === 'resume')) { return sf_refus(422, 'auto'); }
            unset($etat[(string) $i][$k]);
            if (empty($etat[(string) $i])) { unset($etat[(string) $i]); }
        } else {
            $ligne = ['at' => $jour !== '' ? $jour . ' 12:00:00' : (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s'), 'par' => $par];
            if ($mot !== '') { $ligne['mot'] = mb_substr($mot, 0, 500); }
            if (isset($b['valeur']) && is_scalar($b['valeur']) && trim((string) $b['valeur']) !== '') { $ligne['valeur'] = mb_substr(trim((string) $b['valeur']), 0, 200); }
            if ($jalon['type'] !== 'resume') { $etat[(string) $i][$k] = $ligne; }   // un résumé : la note du fil est la preuve
        }
        db()->prepare('UPDATE for_sf_dossiers SET jalons_etat = ? WHERE id = ?')->execute([$etat === [] ? null : json_encode($etat, JSON_UNESCAPED_UNICODE), (int) $d['id']]);
        $apres = null;
        if ($fait && $jalon['type'] === 'resume') {
            $apres = function () use ($d, $jalon, $k, $mot, $par, $i): array {
                sf_fil((string) $d['nom'], 'note', 'Résumé', $jalon['label'] . ' — ' . $mot, '', null, $par, 'note', ['Résumé', 'resume:' . $k], '', $i);
                return [];
            };
        }
        return ['apres' => $apres];
    });
}

/** Corriger la date de validation d'une étape franchie (`etape` -1 : la signature du contrat). */
function sf_geste_date(int $id, array $b): array
{
    $i = (int) ($b['etape'] ?? -2);
    $date = (string) ($b['date'] ?? '');
    $ok = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && $date <= sf_auj();
    if (!$ok || $i < -1) { return sf_refus(422, 'date'); }
    return sf_geste($id, function (array $d) use ($i, $date): ?array {
        if ($i === -1) {
            db()->prepare('UPDATE for_sf_dossiers SET signe_le = ? WHERE id = ?')->execute([$date, (int) $d['id']]);
            return null;
        }
        if ($i >= (int) $d['etape_idx']) { return sf_refus(422, 'etape'); }
        $dates = sf_json_objet($d['etape_dates']);
        $heure = preg_match('/\s(\d{2}:\d{2}:\d{2})$/', (string) ($dates[(string) $i] ?? ''), $h) === 1 ? $h[1] : '12:00:00';
        $dates[(string) $i] = "$date $heure";
        db()->prepare('UPDATE for_sf_dossiers SET etape_dates = ? WHERE id = ?')->execute([json_encode($dates), (int) $d['id']]);
        return null;
    });
}

/** Ramener le dossier à une étape précédente : dates retirées dès cette étape, cases gardées, rien d'envoyé. */
function sf_geste_precedente(int $id, array $b): array
{
    $vers = (int) ($b['vers'] ?? -1);
    return sf_geste($id, function (array $d) use ($vers): ?array {
        $de = (int) $d['etape_idx'];
        if ($vers < 0 || $vers >= $de) { return sf_refus(422, 'vers'); }
        $etapes = sf_etapes();
        $dates = array_filter(sf_json_objet($d['etape_dates']), fn ($j) => (int) $j < $vers, ARRAY_FILTER_USE_KEY);
        db()->prepare('UPDATE for_sf_dossiers SET etape_idx = ?, etape_dates = ? WHERE id = ?')->execute([$vers, $dates === [] ? null : json_encode($dates), (int) $d['id']]);
        $par = sf_par();
        $nom = fn (int $j): string => (string) ($etapes[$j]['nom'] ?? '');
        return ['apres' => function () use ($d, $vers, $de, $par, $nom): array {
            sf_fil((string) $d['nom'], 'note', 'Retour à l\'étape ' . ($vers + 1) . ' — ' . $nom($vers),
                'Le dossier était à l\'étape ' . ($de + 1) . ' · ' . $nom($de) . '. Ramené par ' . $par . '.', '', null, $par, 'note', ['Retour d\'étape'], '', $vers);
            return [];
        }];
    });
}

/** Arrêter (`arrete`) ou rouvrir (`ouvert`) le parcours : le cockpit, puis le CRM (`crm` dit s'il a suivi). */
function sf_geste_statut(int $id, string $statut, array $b): array
{
    $motif = trim((string) ($b['motif'] ?? ''));
    $note = trim((string) ($b['note'] ?? ''));
    if ($statut === 'arrete' && $motif === '') { return sf_refus(422, 'motif'); }
    return sf_geste($id, function (array $d) use ($statut, $motif, $note): ?array {
        if ($statut === 'arrete' && $d['statut'] !== 'ouvert') { return sf_refus(409, $d['statut']); }
        if ($statut === 'ouvert' && $d['statut'] === 'ouvert') { return sf_refus(409, 'ouvert'); }
        db()->prepare('UPDATE for_sf_dossiers SET statut = ?, motif = ? WHERE id = ?')->execute([$statut, $statut === 'arrete' ? mb_substr($motif, 0, 255) : null, (int) $d['id']]);
        $par = sf_par();
        $texte = $statut === 'arrete' ? 'Motif : ' . $motif . ($note !== '' ? "\n" . $note : '') . "\nArrêté par " . $par . '.' : 'Rouvert par ' . $par . '.';
        sf_fil_local((string) $d['nom'], 'note', $statut === 'arrete' ? 'Arrêt parcours' : 'Parcours rouvert', $texte, '', 'envoye', $par, 'note', [$statut === 'arrete' ? 'Arrêt parcours' : 'Parcours rouvert'], (int) $d['etape_idx']);
        return ['apres' => function () use ($d, $statut, $motif, $note, $par): array {
            $corps = ['cand' => (int) $d['cand_id'], 'statut' => $statut, 'par' => $par];
            if ($statut === 'arrete') { $corps += ['motif' => $motif, 'note' => $note]; }
            try { $r = sf_crm('POST', 'dossier-statut', $corps); } catch (\Throwable $e) { $r = null; }
            return ['crm' => $r !== null && !isset($r['_http'])];
        }];
    }, $statut === 'ouvert');
}

/* ---- valider l'étape : l'e-mail et le SMS de l'étape suivante --------------------------------------------------------- */

/**
 * Numéro → E.164 (« 0470 12 34 56 » → « +32470123456 ») ; '' s'il ne peut pas être lu. La règle `sms_e164` du CRM.
 */
function sf_e164(string $raw, string $defaultCc = '32'): string
{
    $t = preg_replace('/[^\d+]/', '', trim($raw)) ?? '';
    if ($t === '') { return ''; }
    if (str_starts_with($t, '+')) { return strlen($t) >= 9 ? $t : ''; }
    if (str_starts_with($t, '00')) { $t = substr($t, 2); return strlen($t) >= 8 ? '+' . $t : ''; }
    if (str_starts_with($t, '0')) { $t = substr($t, 1); }
    if (strlen($t) < 8) { return ''; }
    return '+' . $defaultCc . $t;
}

/**
 * Un SMS peut-il arriver à ce numéro ? Belgique, France, Pays-Bas, Luxembourg : seuls les mobiles ; ailleurs, on tente.
 * La règle `sms_mobile` du CRM.
 */
function sf_mobile(string $e164): bool
{
    if (str_starts_with($e164, '+32')) { return (bool) preg_match('/^\+324\d{8}$/', $e164); }
    if (str_starts_with($e164, '+33')) { return (bool) preg_match('/^\+33[67]\d{8}$/', $e164); }
    if (str_starts_with($e164, '+31')) { return (bool) preg_match('/^\+316\d{8}$/', $e164); }
    if (str_starts_with($e164, '+352')) { return (bool) preg_match('/^\+3526\d{8}$/', $e164); }
    return $e164 !== '';
}

/** Une date en toutes lettres dans la langue (« 1er mars 2027 », « 1 maart 2027 », « 1 March 2027 ») ; '' si illisible. */
function sf_date_longue(string $d, string $lang): string
{
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $d, $m) !== 1) { return ''; }
    $mois = [
        'fr' => ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
        'nl' => ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'],
        'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    ][tr_lang($lang)];
    $j = (int) $m[3];
    return ($j === 1 && tr_lang($lang) === 'fr' ? '1er' : (string) $j) . ' ' . $mois[(int) $m[2] - 1] . ' ' . $m[1];
}

/**
 * Les variables des envois d'étape pour un dossier (ligne de for_sf_dossiers) : prenom, nom, email, zone et ville, etape
 * (le nom de `$etape`, traduit), date (aujourd'hui), ouverture (du countdown, '' sans), lien_app et pin (l'application du
 * countdown, '' sans), moi (le prénom de qui valide). `$vue['countdown']` = le countdown du dossier (sf_countdowns_par_nom).
 * `$ia` = false : les traductions connues seulement.
 */
function sf_vars(array $dossier, array $etape, array $vue, bool $ia = true): array
{
    $lang = tr_lang($dossier['lang'] ?? 'fr');
    $nom = trim((string) ($dossier['nom'] ?? ''));
    $ville = trim((string) ($dossier['ville'] ?? ''));
    $cd = is_array($vue['countdown'] ?? null) ? $vue['countdown'] : null;
    $pin = '';
    if ($cd !== null && (int) ($cd['id'] ?? 0) > 0) {
        $st = db()->prepare('SELECT pin FROM for_cdn_projets WHERE id = ?');
        $st->execute([(int) $cd['id']]);
        $pin = (string) ($st->fetchColumn() ?: '');
    }
    $etapeNom = (string) ($etape['nom'] ?? '');
    return [
        'prenom' => (string) (preg_split('/\s+/u', $nom)[0] ?? ''), 'nom' => $nom, 'email' => trim((string) ($dossier['email'] ?? '')),
        'zone' => $ville, 'ville' => $ville,
        'etape' => $etapeNom !== '' ? tr_text(db(), $etapeNom, $lang, $ia) : '',
        'date' => sf_date_longue(sf_auj(), $lang),
        'ouverture' => sf_date_longue((string) ($cd['ouverture'] ?? ''), $lang),
        'lien_app' => preg_match('/^\d{6}$/', $pin) === 1 ? cdn_lien_direct($pin) : '',
        'pin' => $pin,
        'moi' => (string) (preg_split('/\s+/u', trim(sf_qui()['nom']))[0] ?? ''),
    ];
}

/** Les variables d'un gabarit placées ; une variable vide ou inconnue reste écrite telle quelle et rejoint `$manques`. */
function sf_placer(string $gabarit, array $vars, array &$manques): string
{
    return (string) preg_replace_callback('/\{([a-z_]+)\}/', function (array $m) use ($vars, &$manques): string {
        $val = (string) ($vars[$m[1]] ?? '');
        if ($val === '') { $manques[$m[1]] = true; return $m[0]; }
        return $val;
    }, $gabarit);
}

/** Les fichiers de l'étape pour une langue : « toutes langues » + ceux de la langue, sinon les français (`repli`). */
function sf_etape_pieces(int $etapeId, string $lang): array
{
    $st = db()->prepare('SELECT id, nom, lang FROM for_sf_etape_fichiers WHERE etape_id = ? ORDER BY id');
    $st->execute([$etapeId]);
    $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
    $de = static fn (string $l): array => array_values(array_filter($rows, fn ($r) => (string) ($r['lang'] ?? '') === $l));
    $propres = $de($lang);
    $repli = $propres === [] && $lang !== 'fr';
    $choisis = array_merge($de(''), $repli ? $de('fr') : $propres);
    usort($choisis, fn ($a, $b) => (int) $a['id'] <=> (int) $b['id']);
    return array_map(fn ($r) => ['id' => (int) $r['id'], 'nom' => (string) $r['nom'], 'lang' => (string) ($r['lang'] ?? ''),
        'repli' => $repli && (string) ($r['lang'] ?? '') === 'fr'], $choisis);
}

/**
 * Ce qui part quand le dossier ARRIVE à l'étape `$vers` : {mail, sms}. Le gabarit est traduit AVANT d'y placer les
 * variables ; `traduit` = le dossier est en français, ou chaque gabarit (et le nom de l'étape s'il est cité) a sa version
 * dans la langue du dossier — sinon le texte rendu est le français et il ne part pas tel quel. `manques` (e-mail et SMS) =
 * les variables restées écrites. `mail` null sans objet ou sans corps à l'étape ou sans e-mail au dossier ; `sms` null sans
 * texte ou sans téléphone.
 */
function sf_composer(array $dossier, int $vers, bool $ia = true): array
{
    $etapes = sf_etapes();
    $e = $etapes[$vers] ?? null;
    if ($e === null) { return ['mail' => null, 'sms' => null]; }
    $pdo = db();
    $lang = tr_lang($dossier['lang'] ?? 'fr');
    $vars = sf_vars($dossier, $e, ['countdown' => sf_countdowns_par_nom()[(string) ($dossier['nom'] ?? '')] ?? null], $ia);
    // Les traductions sont demandées d'abord (tr_text les garde), puis leur présence est relue.
    $traduit = static function (array $gabarits) use ($pdo, $lang, $e): bool {
        if ($lang === 'fr') { return true; }
        foreach ($gabarits as $g) {
            if (!tr_available($pdo, $g, $lang)) { return false; }
            if (str_contains($g, '{etape}') && !tr_available($pdo, (string) $e['nom'], $lang)) { return false; }
        }
        return true;
    };
    $mail = null;
    $email = trim((string) ($dossier['email'] ?? ''));
    $objFr = trim($e['mailObjet']);
    $corpsFr = trim($e['mailCorps']);
    if ($objFr !== '' && $corpsFr !== '' && $email !== '') {
        $obj = tr_text($pdo, $objFr, $lang, $ia);
        $corps = tr_text($pdo, $corpsFr, $lang, $ia);
        $manques = [];
        $objet = sf_placer($obj, $vars, $manques);
        $texte = sf_placer($corps, $vars, $manques);
        $mail = ['a' => $email, 'objet' => $objet, 'texte' => $texte, 'html' => mail_html_for($texte, $lang), 'lang' => $lang,
            'traduit' => $traduit([$objFr, $corpsFr]), 'manques' => array_keys($manques), 'pieces' => sf_etape_pieces((int) $e['id'], $lang)];
    }
    $sms = null;
    $tel = trim((string) ($dossier['telephone'] ?? ''));
    $smsFr = trim($e['smsCorps']);
    if ($smsFr !== '' && $tel !== '') {
        $manques = [];
        $e164 = sf_e164($tel);
        $sms = ['a' => $e164 !== '' ? $e164 : $tel, 'texte' => sf_placer(tr_text($pdo, $smsFr, $lang, $ia, 'sms'), $vars, $manques), 'lang' => $lang,
            'traduit' => $traduit([$smsFr]), 'mobile' => sf_mobile($e164), 'manques' => array_keys($manques)];
    }
    return ['mail' => $mail, 'sms' => $sms];
}

/**
 * POST /dossiers/{id}/valider : `etape` = l'étape que l'écran croit courante (une autre ⇒ 409 `etape`, rien d'écrit ni
 * d'envoyé), refus 422 `bloque` + `raison` si l'étape ne se valide pas encore. `apercu` : ce qui partirait ; sinon, sous
 * verrou, la date de validation, l'étape suivante (ou « abouti » à la dernière), puis — après la validation — l'e-mail et
 * le SMS de l'étape suivante, chacun seulement s'il est demandé et possible (SMS : un mobile, sinon `fixe`). Un e-mail
 * retouché = objet ET texte fournis dont l'un diffère du composé, un SMS retouché = `smsTexte` fourni et différent du
 * composé : il part tel quel (un texte identique au composé n'est pas une retouche). Un texte composé non traduit ne
 * part pas (`non_traduit`), ni un texte composé qui a des trous (`manques` : rien au fil, l'étape avance quand même).
 * Rend la vue + `envois` {mail, sms : envoye · echec · non · non_traduit · manques · fixe (SMS)} + `crm` (le CRM a suivi
 * l'« abouti » ; vrai hors de la dernière étape : rien à lui dire).
 */
function sf_geste_valider(int $id, array $b): array
{
    ensureSuiviFranchise();
    $attendue = isset($b['etape']) && is_numeric($b['etape']) ? (int) $b['etape'] : -1;
    $etapes = sf_etapes();
    // La règle, relue sous le verrou : la bonne étape, puis ce qui la bloque.
    $controle = static function (array $d) use ($attendue, $etapes): ?array {
        if ($attendue !== (int) $d['etape_idx'] || !isset($etapes[$attendue])) { return sf_refus(409, 'etape'); }
        $e = $etapes[$attendue];
        $fil = sf_fil_lignes([(int) $d['id']])[(int) $d['id']] ?? [];
        $raison = sf_blocage($d, $attendue, sf_cases(['jalons' => $e['jalons']] + $d, $attendue, $fil), sf_delai($e, $d, $attendue));
        return $raison !== '' ? sf_refus(422, 'bloque', ['raison' => $raison]) : null;
    };
    $st = db()->prepare('SELECT * FROM for_sf_dossiers WHERE id = ?');
    $st->execute([$id]);
    $d0 = $st->fetch(\PDO::FETCH_ASSOC);
    if (!$d0) { return sf_refus(404, 'introuvable'); }
    if ($d0['statut'] !== 'ouvert') { return sf_refus(409, (string) $d0['statut']); }
    $suivante = $etapes[$attendue + 1] ?? null;
    if (!empty($b['apercu'])) {
        $refus = $controle($d0);
        if ($refus !== null) { return $refus; }
        return ['suivante' => $suivante !== null ? ['i' => $attendue + 1, 'nom' => $suivante['nom']] : null, 'envoi' => sf_composer($d0, $attendue + 1)];
    }
    // Avant le verrou (une traduction peut prendre du temps) : une autre étape ou une étape bloquée est refusée sans rien
    // composer ; le contrôle est rejoué sous le verrou.
    $refus = $controle($d0);
    if ($refus !== null) { return $refus; }
    $veutMail = !empty($b['mail']);
    $veutSms = !empty($b['sms']);
    $envoi = $suivante !== null && ($veutMail || $veutSms) ? sf_composer($d0, $attendue + 1) : ['mail' => null, 'sms' => null];
    $par = sf_par();
    return sf_geste($id, function (array $d) use ($etapes, $controle, $attendue, $suivante, $envoi, $veutMail, $veutSms, $b, $par): ?array {
        // Les étapes relues sous le verrou du dossier : changées dans les Réglages depuis la composition, rien n'est validé.
        if (sf_etapes() !== $etapes) { return sf_refus(409, 'etape'); }
        $refus = $controle($d);
        if ($refus !== null) { return $refus; }
        $dates = sf_json_objet($d['etape_dates']);
        $dates[(string) $attendue] = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s');
        $nom = (string) $d['nom'];
        if ($suivante === null) {
            db()->prepare("UPDATE for_sf_dossiers SET statut = 'abouti', motif = NULL, etape_dates = ? WHERE id = ?")->execute([json_encode($dates), (int) $d['id']]);
            sf_fil_local($nom, 'note', 'Parcours abouti', 'Dernière étape validée par ' . $par . '.', '', 'envoye', $par, 'note', ['Parcours abouti'], $attendue);
            return ['apres' => function () use ($d, $par): array {
                try { $r = sf_crm('POST', 'dossier-statut', ['cand' => (int) $d['cand_id'], 'statut' => 'abouti', 'par' => $par]); } catch (\Throwable $e) { $r = null; }
                return ['envois' => ['mail' => 'non', 'sms' => 'non'], 'crm' => $r !== null && !isset($r['_http'])];
            }];
        }
        db()->prepare('UPDATE for_sf_dossiers SET etape_idx = ?, etape_dates = ? WHERE id = ?')->execute([$attendue + 1, json_encode($dates), (int) $d['id']]);
        return ['apres' => fn (): array => ['envois' => sf_envoyer_etape($nom, $attendue + 1, (string) $suivante['nom'], $envoi, $veutMail, $veutSms, $b, $par), 'crm' => true]];
    });
}

/**
 * L'envoi de l'e-mail et du SMS d'une étape (la composition `$envoi` de sf_composer pour l'étape `$vers`), chacun seulement
 * s'il est demandé et possible (SMS : un mobile, sinon `fixe`) ; trace au fil (`etape_idx` = `$vers`, étiquette = le nom
 * de l'étape). Un e-mail retouché = `objet` ET `texte` de `$b` fournis dont l'un diffère du composé, un SMS retouché =
 * `smsTexte` fourni et différent du composé : il part tel quel. Un texte composé non traduit ne part pas (`non_traduit`),
 * ni un texte composé qui a des trous (`manques`). Rend {mail, sms : envoye · echec · non · non_traduit · manques · fixe}.
 * Le chemin commun de « Valider l'étape » et du premier e-mail du suivi.
 */
function sf_envoyer_etape(string $nom, int $vers, string $etapeNom, array $envoi, bool $veutMail, bool $veutSms, array $b, string $par): array
{
    $tags = [$etapeNom];
    $texteFourni = static fn (string $k): string => isset($b[$k]) && is_string($b[$k]) ? trim($b[$k]) : '';
    $envois = ['mail' => 'non', 'sms' => 'non'];
    $m = $envoi['mail'] ?? null;
    if ($veutMail && $m !== null) {
        $objet = $texteFourni('objet'); $texte = $texteFourni('texte');
        // Retouché = objet ET texte fournis, et l'un des deux diffère vraiment du composé (« ✎ Modifier » sans rien
        // changer n'est pas une retouche : un e-mail non traduit ou à trous ne part pas pour autant).
        $retouche = $objet !== '' && $texte !== '' && ($objet !== trim((string) $m['objet']) || $texte !== trim((string) $m['texte']));
        if (!$m['traduit'] && !$retouche) { $envois['mail'] = 'non_traduit'; }
        elseif (!$retouche && $m['manques'] !== []) { $envois['mail'] = 'manques'; }
        else {
            $objet = $objet !== '' ? $objet : $m['objet'];
            $texte = $texte !== '' ? $texte : $m['texte'];
            $pieces = [];
            $ids = array_column($m['pieces'], 'id');
            if ($ids !== []) {
                $st = db()->prepare('SELECT nom, mime, data FROM for_sf_etape_fichiers WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id');
                $st->execute($ids);
                foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $f) { $pieces[] = ['filename' => (string) $f['nom'], 'mime' => (string) $f['mime'], 'data' => (string) $f['data']]; }
            }
            $err = null;
            $ok = smtp_send((string) $m['a'], $objet, $texte, $err, $pieces, mail_html_for($texte, (string) $m['lang']));
            $envois['mail'] = $ok ? 'envoye' : 'echec';
            sf_fil($nom, 'email', $objet, $texte . ($ok ? '' : "\n\n[Non parti : " . (string) $err . ']'), (string) $m['a'], $envois['mail'], $par, 'sortant', $tags, '', $vers);
        }
    }
    $s = $envoi['sms'] ?? null;
    if ($veutSms && $s !== null && !$s['mobile']) { $envois['sms'] = 'fixe'; }
    elseif ($veutSms && $s !== null) {
        $texte = $texteFourni('smsTexte');
        if ($texte === trim((string) $s['texte'])) { $texte = ''; }   // identique au composé : pas une retouche
        if (!$s['traduit'] && $texte === '') { $envois['sms'] = 'non_traduit'; }
        elseif ($texte === '' && $s['manques'] !== []) { $envois['sms'] = 'manques'; }
        else {
            $texte = $texte !== '' ? $texte : $s['texte'];
            $r = sms_api_send((string) $s['a'], $texte, false, true);
            $envois['sms'] = !empty($r['ok']) ? 'envoye' : 'echec';
            sf_fil($nom, 'sms', 'SMS', $texte . (!empty($r['ok']) ? '' : "\n\n[Non parti : " . (string) ($r['error'] ?? '') . ']'), (string) $s['a'], $envois['sms'], $par, 'sortant', $tags,
                (string) ($r['sid'] ?? ''), $vers);
        }
    }
    return $envois;
}

/* ---- le premier e-mail du suivi (l'étape 0, celle où arrive le dossier passé par le CRM) ---------------------------------- */

/**
 * Le premier e-mail du suivi reste-t-il à envoyer ? Le dossier a été REÇU par le passage de relais (`recu_le` posé : un
 * dossier repris du CRM par la reprise unique a déjà reçu au CRM l'e-mail de son étape, jamais deux fois), il est à
 * l'étape 0, ouvert, et aucune ligne SORTANTE du fil d'`etape_idx` 0 n'est partie (`envoye`) — un échec ne compte pas.
 * `$fil` = les lignes du dossier (sf_fil_lignes).
 */
function sf_premier_mail_a_envoyer(array $d, array $fil): bool
{
    if (($d['recu_le'] ?? null) === null || (int) $d['etape_idx'] !== 0 || (string) $d['statut'] !== 'ouvert') { return false; }
    foreach ($fil as $l) {
        if ((string) ($l['sens'] ?? '') === 'sortant' && isset($l['etape_idx']) && (int) $l['etape_idx'] === 0
            && (string) ($l['statut'] ?? '') === 'envoye') { return false; }
    }
    return true;
}

/**
 * POST /dossiers/{id}/premier-mail {apercu?, email?, sms?, objet?, corps?, smsTexte?} : l'e-mail et le SMS de l'étape 0
 * (sf_composer), qui n'avancent PAS l'étape. `apercu` : la composition ; sinon l'envoi (le chemin de « Valider l'étape »,
 * sf_envoyer_etape ; `corps` = le texte retouché), puis la vue + `envois`. Refus : dossier inconnu 404, arrêté ou abouti
 * 409 `arrete` / `abouti`, dossier repris (pas reçu par le passage de relais), plus à l'étape 0 ou premier envoi déjà parti
 * 409 `premier_deja`, rien de demandé 422 `canal`. Un seul envoi à la fois par dossier (verrou nommé ; tenu ailleurs :
 * 503 `occupe`), la règle relue sous le verrou.
 */
function sf_geste_premier_mail(int $id, array $b): array
{
    ensureSuiviFranchise();
    $lire = static function () use ($id): ?array {
        $st = db()->prepare('SELECT * FROM for_sf_dossiers WHERE id = ?');
        $st->execute([$id]);
        $d = $st->fetch(\PDO::FETCH_ASSOC);
        return $d ?: null;
    };
    $controle = static function (?array $d) use ($id): ?array {
        if ($d === null) { return sf_refus(404, 'introuvable'); }
        if ($d['statut'] !== 'ouvert') { return sf_refus(409, (string) $d['statut']); }
        return sf_premier_mail_a_envoyer($d, sf_fil_lignes([$id])[$id] ?? []) ? null : sf_refus(409, 'premier_deja');
    };
    $d0 = $lire();
    $refus = $controle($d0);
    if ($refus !== null) { return $refus; }
    if (!empty($b['apercu'])) { return sf_composer($d0, 0); }
    $veutMail = !empty($b['email']);
    $veutSms = !empty($b['sms']);
    if (!$veutMail && !$veutSms) { return sf_refus(422, 'canal'); }
    $envoi = sf_composer($d0, 0);   // avant le verrou : une traduction peut prendre du temps
    $pdo = db();
    $verrou = 'sf_premier_mail:' . $id;
    $st = $pdo->prepare('SELECT GET_LOCK(?, ?)');
    $st->execute([$verrou, sf_verrou_delai()]);
    if ((int) $st->fetchColumn() !== 1) { return sf_refus(503, 'occupe'); }
    try {
        $d = $lire();
        $refus = $controle($d);
        if ($refus !== null) { return $refus; }
        $retouche = ['objet' => $b['objet'] ?? null, 'texte' => $b['corps'] ?? null, 'smsTexte' => $b['smsTexte'] ?? null];
        $envois = sf_envoyer_etape((string) $d['nom'], 0, (string) (sf_etapes()[0]['nom'] ?? ''), $envoi, $veutMail, $veutSms, $retouche, sf_par());
    } finally { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$verrou]); }
    return (sf_dossier_vue($id, false) ?? []) + ['envois' => $envois];
}

/** Les routes des dossiers (le chemin peut porter sa requête : « /dossiers?filtre=encours »). */
function sf_dossiers_route(string $method, string $reste, array $user): ?array
{
    [$chemin, $qs] = array_pad(explode('?', $reste, 2), 2, '');
    parse_str($qs, $q);
    if ($method === 'GET' && $chemin === '/dossiers') { return sf_dossiers_liste((string) ($q['filtre'] ?? $_GET['filtre'] ?? 'encours')); }
    if ($method === 'GET' && preg_match('#^/dossiers/(\d+)$#', $chemin, $m) === 1) { return sf_dossier_vue((int) $m[1]) ?? ['_code' => 404, 'error' => 'introuvable']; }
    if (preg_match('#^/dossiers/(\d+)/fil$#', $chemin, $m) === 1) {
        if ($method === 'GET') { return sf_fil_vue((int) $m[1]); }
        if ($method === 'POST') { return sf_fil_ecrire((int) $m[1], \body()); }
        return null;
    }
    if ($method === 'POST' && preg_match('#^/dossiers/(\d+)/premier-mail$#', $chemin, $m) === 1) { return sf_geste_premier_mail((int) $m[1], \body()); }
    if (preg_match('#^/dossiers/(\d+)/(cases|dates|precedente|arreter|rouvrir|valider)$#', $chemin, $m) === 1) {
        $id = (int) $m[1];
        $b = \body();
        $gestes = ['cases' => 'PUT', 'dates' => 'PUT', 'precedente' => 'POST', 'arreter' => 'POST', 'rouvrir' => 'POST', 'valider' => 'POST'];
        if ($gestes[$m[2]] !== $method) { return null; }
        return match ($m[2]) {
            'cases' => sf_geste_case($id, $b),
            'dates' => sf_geste_date($id, $b),
            'precedente' => sf_geste_precedente($id, $b),
            'arreter' => sf_geste_statut($id, 'arrete', $b),
            'rouvrir' => sf_geste_statut($id, 'ouvert', $b),
            'valider' => sf_geste_valider($id, $b),
        };
    }
    return null;
}
