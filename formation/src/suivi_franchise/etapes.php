<?php
declare(strict_types=1);

namespace SuiviFranchise;

/**
 * Suivi franchisé — lire les dossiers : les étapes après la signature (for_sf_etapes), la règle des cases, des délais et
 * des règles d'étape (au CRM : `casesPour`, `delaiEtape`, `bloqueFeuille`, `raisonGuides` — dans le navigateur), la frise
 * d'un dossier et la liste des dossiers. Routes : GET /config, GET /dossiers?filtre=, GET /dossiers/{id}.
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

/** Les countdowns de cdn_projets(), par nom de dossier (un non archivé l'emporte). */
function sf_countdowns_par_nom(): array
{
    $out = [];
    foreach (cdn_projets()['projets'] as $p) {
        $k = (string) $p['prospect'];
        if (!isset($out[$k]) || ($out[$k]['archive'] && !$p['archive'])) { $out[$k] = $p; }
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

/** Le dossier, pour l'écran « Le dossier » : identité, étapes, étape courante, countdown, guides, frise (fil : plus tard). */
function sf_dossier_vue(int $id): ?array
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
        'fil' => [],
    ];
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
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    return ($https ? 'https' : 'http') . '://' . $hote . '/formation/';
}

/** GET /config : ce que la page lit avant tout (servie même éteinte ; ne lit aucune table for_*). */
function sf_config(): array
{
    return ['actif' => setting('actif') === '1', 'migration' => sf_migration_faite(), 'qui' => sf_qui(), 'crmUrl' => sf_crm_url(),
        'cockpit' => \Db::config()['cockpitUrl'] ?? null, 'portailFormation' => sf_portail_formation()];
}

/** Les routes des dossiers (le chemin peut porter sa requête : « /dossiers?filtre=encours »). */
function sf_dossiers_route(string $method, string $reste, array $user): ?array
{
    [$chemin, $qs] = array_pad(explode('?', $reste, 2), 2, '');
    parse_str($qs, $q);
    if ($method === 'GET' && $chemin === '/config') { return sf_config(); }
    if ($method === 'GET' && $chemin === '/dossiers') { return sf_dossiers_liste((string) ($q['filtre'] ?? $_GET['filtre'] ?? 'encours')); }
    if ($method === 'GET' && preg_match('#^/dossiers/(\d+)$#', $chemin, $m) === 1) { return sf_dossier_vue((int) $m[1]) ?? ['_code' => 404, 'error' => 'introuvable']; }
    return null;
}
