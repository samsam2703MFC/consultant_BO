<?php
declare(strict_types=1);

namespace SuiviFranchise;

/**
 * Suivi franchisé — les réglages des étapes d'après la signature (lecture, enregistrement de la liste complète avec le
 * remap des dossiers), les annexes d'étape et l'agenda des ouvertures. Routes : GET|PUT /etapes,
 * POST /etapes/{id}/fichiers, GET|PUT|DELETE /etapes/fichiers/{fid}, GET /agenda?mois=AAAA-MM.
 *
 * Remap : `$map[ancien index] = nouvel index | null` (étape retirée). Les dossiers gardent leurs dates et leurs cases
 * indexées par étape (`etape_dates`, `jalons_etat`) ; le fil garde l'étape d'une ligne (`for_sf_fil.etape_idx`) ; une étape
 * peut compter son délai depuis une étape précédente (`delai_depuis`). Tout suit le nouvel ordre dans la transaction qui
 * enregistre les étapes : aucune date ne reste rattachée à la mauvaise étape.
 */

/** Les types de case (ceux du CRM, `JALON_TYPES`) ; `auto` : coché tout seul dans le cockpit (e-mail parti, résumé au fil). */
const SF_JALON_TYPES = [
    ['type' => 'case', 'label' => 'Case à cocher', 'auto' => false],
    ['type' => 'mail', 'label' => "E-mail de l'étape parti", 'auto' => true],
    ['type' => 'rdv', 'label' => 'Rendez-vous posé', 'auto' => false],
    ['type' => 'presence', 'label' => 'Présent / annulé', 'auto' => false],
    ['type' => 'resume', 'label' => 'Résumé à rédiger', 'auto' => true],
    ['type' => 'remis', 'label' => 'Document remis', 'auto' => false],
    ['type' => 'montant', 'label' => 'Date + montant', 'auto' => false],
    ['type' => 'formulaire', 'label' => 'Questionnaire rempli', 'auto' => false],
    ['type' => 'immersion', 'label' => 'Évaluations d’immersion', 'auto' => false],
    ['type' => 'franchises', 'label' => 'Appels aux franchisés', 'auto' => false],
];
const SF_JALONS_MAX = 20;
const SF_FICHIER_MAX = 8 * 1024 * 1024;
const SF_FICHIER_LANGS = ['', 'fr', 'nl', 'en'];

/* ---- lire ---------------------------------------------------------------------------------------------------------- */

/** Une annexe telle que l'écran la lit. */
function sf_fichier_out(array $r): array
{
    return ['id' => (int) $r['id'], 'nom' => (string) $r['nom'], 'lang' => (string) ($r['lang'] ?? ''), 'taille' => (int) $r['taille']];
}

/** GET /etapes : les étapes actives (avec leurs annexes, sans le contenu) et les types de case. */
function sf_reglages_etapes(): array
{
    $par = [];
    foreach (db()->query('SELECT id, etape_id, nom, lang, LENGTH(data) AS taille FROM for_sf_etape_fichiers ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC) as $f) {
        $par[(int) $f['etape_id']][] = sf_fichier_out($f);
    }
    $etapes = sf_etapes();
    $out = [];
    foreach ($etapes as $i => $e) {
        // La référence du délai par l'ID (l'index change quand l'écran réordonne) : -1 = la signature, null = l'étape précédente.
        $dd = $e['delaiDepuis'];
        $ddId = $dd === -1 ? -1 : ($dd !== null && $dd >= 0 && $dd < $i ? $etapes[$dd]['id'] : null);
        $out[] = $e + ['delaiDepuisId' => $ddId, 'fichiers' => $par[$e['id']] ?? []];
    }
    return ['etapes' => $out, 'types' => SF_JALON_TYPES];
}

/* ---- le remap -------------------------------------------------------------------------------------------------------- */

/**
 * Le nouvel index d'une étape d'ancien index $i : son nouvel index ; retirée (ou inconnue), celui de la première étape
 * suivante qui survit, sinon la dernière des $n étapes. Un index négatif (pas encore à la première étape) reste tel quel.
 */
function sf_remap_index(int $i, array $map, int $n): int
{
    if ($i < 0) { return $i; }
    if (($map[$i] ?? null) !== null) { return (int) $map[$i]; }
    $suivantes = array_filter($map, fn ($nv, $anc) => (int) $anc > $i && $nv !== null, ARRAY_FILTER_USE_BOTH);
    if ($suivantes !== []) { ksort($suivantes); return (int) reset($suivantes); }
    return max(0, $n - 1);
}

/** Un objet indexé par étape, ses clés réécrites ; l'entrée d'une étape retirée (ou d'un index inconnu) est retirée. */
function sf_remap_cles(array $o, array $map): array
{
    $out = [];
    foreach ($o as $k => $v) {
        if (!is_numeric($k)) { continue; }
        $j = $map[(int) $k] ?? null;
        if ($j !== null) { $out[(string) $j] = $v; }
    }
    ksort($out, SORT_NUMERIC);
    return $out;
}

/**
 * Chaque dossier et chaque ligne du fil suivent le remap (dans la transaction de l'appelant : les lignes sont verrouillées).
 * $n = le nombre d'étapes après l'enregistrement (la « dernière » d'un dossier dont l'étape et les suivantes sont retirées).
 * Rend le nombre de dossiers réécrits.
 */
function sf_remap_dossier(array $map, ?int $n = null): int
{
    $n ??= $map === [] ? 0 : max(array_map(fn ($v) => $v === null ? -1 : (int) $v, $map)) + 1;
    $pdo = db();
    $up = $pdo->prepare('UPDATE for_sf_dossiers SET etape_idx = ?, etape_dates = ?, jalons_etat = ? WHERE id = ?');
    $faits = 0;
    foreach ($pdo->query('SELECT id, etape_idx, etape_dates, jalons_etat FROM for_sf_dossiers FOR UPDATE')->fetchAll(\PDO::FETCH_ASSOC) as $d) {
        $dates = sf_json_objet($d['etape_dates']);
        $etat = sf_json_objet($d['jalons_etat']);
        $i = sf_remap_index((int) $d['etape_idx'], $map, $n);
        $dates2 = sf_remap_cles($dates, $map);
        $etat2 = sf_remap_cles($etat, $map);
        if ($i === (int) $d['etape_idx'] && $dates2 == $dates && $etat2 == $etat) { continue; }
        $up->execute([$i, json_encode((object) $dates2, JSON_UNESCAPED_UNICODE), json_encode((object) $etat2, JSON_UNESCAPED_UNICODE), (int) $d['id']]);
        $faits++;
    }
    // Le fil : l'étape d'une ligne suit ; celle d'une étape retirée n'en a plus (NULL).
    $cas = [];
    $vals = [];
    foreach ($map as $anc => $nv) {
        if ($nv === null) { continue; }
        $cas[] = 'WHEN ? THEN ?';
        array_push($vals, (int) $anc, (int) $nv);
    }
    $pdo->prepare('UPDATE for_sf_fil SET etape_idx = ' . ($cas === [] ? 'NULL' : 'CASE etape_idx ' . implode(' ', $cas) . ' ELSE NULL END') . ' WHERE etape_idx >= 0')->execute($vals);
    return $faits;
}

/* ---- enregistrer la liste des étapes ------------------------------------------------------------------------------ */

/** Une clé de case neuve, unique dans l'étape : « j » + 6 caractères. */
function sf_jalon_cle_neuve(array $prises): string
{
    do { $k = 'j' . substr(bin2hex(random_bytes(4)), 0, 6); } while (isset($prises[$k]));
    return $k;
}

/** Un entier lu dans le corps (entier, ou texte de chiffres avec un signe), sinon null. */
function sf_entier($v): ?int
{
    if (is_int($v)) { return $v; }
    return is_string($v) && preg_match('/^-?\d{1,9}$/', trim($v)) === 1 ? (int) trim($v) : null;
}

/**
 * Une étape du corps, nettoyée et contrôlée : [propre, null] ou [null, refus]. `$ancienne` = la ligne de la base (étape
 * existante) : une clé absente du corps garde sa valeur. Le délai se compte depuis `delaiDepuisId` (l'id d'une étape placée
 * AVANT elle dans la liste envoyée, -1 = la signature, null = l'étape précédente), résolu en index de la nouvelle liste ;
 * `delaiDepuis` (un index) est ignoré ; clé `delaiDepuisId` absente = la valeur gardée, remappée (`$map`). `$ids` = l'id de
 * chaque étape de la liste envoyée (null = nouvelle).
 */
function sf_etape_lue(array $e, int $i, ?array $ancienne, array $map, array $ids): array
{
    $non = static fn (string $champ, array $plus = []): array => [null, sf_refus(422, $champ, ['index' => $i] + $plus)];
    $a = $ancienne ?? [];
    $nom = trim((string) ($e['nom'] ?? ''));
    if ($nom === '' || mb_strlen($nom) > 160) { return $non('nom'); }

    if (array_key_exists('couleur', $e)) {
        $couleur = trim((string) ($e['couleur'] ?? ''));
        if ($couleur !== '' && preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $couleur) !== 1) { return $non('couleur'); }
    } else { $couleur = (string) ($a['couleur_phase'] ?? ''); }

    // `jalons` absent ou null : les cases gardées.
    if (!is_array($e['jalons'] ?? []) || !array_is_list($e['jalons'] ?? [])) { return $non('jalons'); }
    $brut = isset($e['jalons']) ? (array) $e['jalons'] : sf_jalons_propres($a['jalons'] ?? null);
    if (count($brut) > SF_JALONS_MAX) { return $non('jalons'); }
    $types = array_column(SF_JALON_TYPES, 'type');
    $prises = [];
    foreach ($brut as $j) { if (is_array($j) && is_string($j['k'] ?? null) && trim($j['k']) !== '') { $prises[trim($j['k'])] = true; } }
    $jalons = [];
    $vus = [];
    foreach ($brut as $n => $j) {
        $label = is_array($j) ? trim((string) ($j['label'] ?? '')) : '';
        $type = is_array($j) ? (string) ($j['type'] ?? 'case') : '';
        $k = is_array($j) ? trim((string) ($j['k'] ?? '')) : '';
        if ($label === '' || mb_strlen($label) > 120 || !in_array($type, $types, true)) { return $non('jalon', ['jalon' => $n]); }
        if ($k === '') { $k = sf_jalon_cle_neuve($prises); $prises[$k] = true; }
        elseif (preg_match('/^[a-z0-9]{1,12}$/', $k) !== 1 || isset($vus[$k])) { return $non('jalon', ['jalon' => $n]); }
        $vus[$k] = true;
        $jalons[] = ['k' => $k, 'label' => $label, 'type' => $type, 'requis' => !empty($j['requis'])];
    }

    if (array_key_exists('delaiMin', $e)) {
        $dm = $e['delaiMin'];
        if ($dm === null || $dm === '' || $dm === 0 || $dm === '0') { $delaiMin = null; }
        else {
            $dm = sf_entier($dm);
            if ($dm === null || $dm < 0) { return $non('delaiMin'); }
            $delaiMin = min(365, $dm);
        }
    } else { $delaiMin = isset($a['delai_min']) && (int) $a['delai_min'] > 0 ? (int) $a['delai_min'] : null; }
    if (array_key_exists('delaiUnite', $e) && $e['delaiUnite'] !== null) {
        if (!in_array($e['delaiUnite'], ['jours', 'mois'], true)) { return $non('delaiUnite'); }
        $unite = $e['delaiUnite'];
    } else { $unite = ($a['delai_unite'] ?? '') === 'mois' ? 'mois' : 'jours'; }

    if (array_key_exists('delaiDepuisId', $e)) {
        if ($e['delaiDepuisId'] === null) { $depuis = null; }
        else {
            $ref = sf_entier($e['delaiDepuisId']);
            $pos = $ref !== null && $ref > 0 ? array_search($ref, $ids, true) : false;
            if ($ref === -1) { $depuis = -1; }
            elseif ($pos === false || $pos >= $i) { return $non('delai_depuis'); }   // absente de la liste, ou placée après l'étape
            else { $depuis = (int) $pos; }
        }
    } else {
        $old = isset($a['delai_depuis']) && $a['delai_depuis'] !== null ? (int) $a['delai_depuis'] : null;
        $depuis = $old === null || $old === -1 ? $old : ($map[$old] ?? null);
        if ($depuis !== null && $depuis >= $i) { $depuis = null; }   // la référence est passée après l'étape : l'étape précédente
    }

    if (array_key_exists('owners', $e)) {
        if (!is_array($e['owners'])) { return $non('owners'); }
        $owners = [];
        foreach ($e['owners'] as $o) {
            $o = is_string($o) ? trim($o) : '';
            if ($o !== '' && mb_strlen($o) <= 160 && !in_array($o, $owners, true)) { $owners[] = $o; }
        }
    } else { $owners = array_values(array_filter(array_map('strval', sf_json_objet($a['owner_noms'] ?? null)), fn ($x) => trim($x) !== '')); }

    $textes = [];
    foreach (['mailObjet' => 'mail_objet', 'mailCorps' => 'mail_corps', 'smsCorps' => 'sms_corps'] as $cle => $col) {
        if (array_key_exists($cle, $e)) {
            if ($e[$cle] !== null && !is_string($e[$cle])) { return $non($cle); }
            $t = (string) ($e[$cle] ?? '');
            $textes[$col] = trim($t) === '' ? null : $t;
        } else { $textes[$col] = $a[$col] ?? null; }
    }
    if ($textes['mail_objet'] !== null && mb_strlen($textes['mail_objet']) > 255) { return $non('mailObjet'); }

    return [['nom' => $nom, 'couleur' => $couleur === '' ? null : $couleur, 'jalons' => $jalons, 'delai_min' => $delaiMin, 'delai_unite' => $unite,
        'delai_depuis' => $depuis, 'owners' => $owners] + $textes, null];
}

/**
 * PUT /etapes {etapes: [...]} : la liste COMPLÈTE dans le nouvel ordre (une étape absente est retirée : actif = 0, ses annexes
 * gardées). Tout est contrôlé avant d'écrire (422 + `index`, rien d'écrit) ; puis, dans la même transaction, les dossiers,
 * le fil et les délais suivent (sf_remap_dossier). Rend la lecture de GET /etapes + `deplaces` (dossiers réécrits).
 */
function sf_etapes_ecrire(array $b): array
{
    ensureSuiviFranchise();
    $liste = $b['etapes'] ?? null;
    if (!is_array($liste) || $liste === [] || !array_is_list($liste)) { return sf_refus(422, 'etapes'); }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $anciennes = $pdo->query('SELECT * FROM for_sf_etapes WHERE actif = 1 ORDER BY position, id FOR UPDATE')->fetchAll(\PDO::FETCH_ASSOC);
        $ancIdx = [];
        foreach ($anciennes as $i => $r) { $ancIdx[(int) $r['id']] = $i; }
        // Le remap d'abord (il ne dépend que des ids) : un délai gardé se lit à travers lui.
        $ids = [];
        foreach ($liste as $i => $e) {
            if (!is_array($e)) { $pdo->rollBack(); return sf_refus(422, 'etapes', ['index' => $i]); }
            if (($e['id'] ?? null) === null) { $ids[$i] = null; continue; }
            $id = sf_entier($e['id']);
            if ($id === null || !isset($ancIdx[$id]) || in_array($id, $ids, true)) { $pdo->rollBack(); return sf_refus(422, 'id', ['index' => $i]); }
            $ids[$i] = $id;
        }
        $map = array_fill(0, count($anciennes), null);
        foreach ($ids as $i => $id) { if ($id !== null) { $map[$ancIdx[$id]] = $i; } }
        $propres = [];
        foreach ($liste as $i => $e) {
            [$p, $refus] = sf_etape_lue($e, $i, $ids[$i] !== null ? $anciennes[$ancIdx[$ids[$i]]] : null, $map, $ids);
            if ($refus !== null) { $pdo->rollBack(); return $refus; }
            $propres[$i] = $p;
        }
        $cols = 'position = ?, nom = ?, couleur_phase = ?, jalons = ?, delai_min = ?, delai_unite = ?, delai_depuis = ?, owner_noms = ?, mail_objet = ?, mail_corps = ?, sms_corps = ?';
        $maj = $pdo->prepare("UPDATE for_sf_etapes SET $cols, actif = 1 WHERE id = ?");
        $ins = $pdo->prepare("INSERT INTO for_sf_etapes SET $cols, actif = 1");
        foreach ($propres as $i => $p) {
            $v = [$i, $p['nom'], $p['couleur'], json_encode($p['jalons'], JSON_UNESCAPED_UNICODE), $p['delai_min'], $p['delai_unite'], $p['delai_depuis'],
                json_encode($p['owners'], JSON_UNESCAPED_UNICODE), $p['mail_objet'], $p['mail_corps'], $p['sms_corps']];
            if ($ids[$i] !== null) { $maj->execute([...$v, $ids[$i]]); } else { $ins->execute($v); }
        }
        $retirees = [];
        foreach ($anciennes as $i => $r) {
            if ($map[$i] === null) {
                $pdo->prepare('UPDATE for_sf_etapes SET actif = 0 WHERE id = ?')->execute([(int) $r['id']]);
                $retirees[] = (string) $r['nom'];
            }
        }
        $identite = true;
        foreach ($map as $anc => $nv) { if ($nv !== $anc) { $identite = false; break; } }
        $deplaces = $identite ? 0 : sf_remap_dossier($map, count($propres));
        $pdo->commit();
    } catch (\Throwable $ex) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $ex; }
    audit_log('sf_etapes', 'etapes', '', ['etapes' => array_column($propres, 'nom'), 'retirees' => $retirees, 'deplaces' => $deplaces, 'par' => sf_par()]);
    return sf_reglages_etapes() + ['deplaces' => $deplaces];
}

/* ---- les annexes d'étape -------------------------------------------------------------------------------------------- */

/** Le type d'un fichier reconnu à sa signature (PDF, JPEG, PNG), sinon ''. */
function sf_fichier_type(string $data): string
{
    if (str_starts_with($data, '%PDF-')) { return 'application/pdf'; }
    if (str_starts_with($data, "\xFF\xD8\xFF")) { return 'image/jpeg'; }
    if (str_starts_with($data, "\x89PNG\r\n\x1a\n")) { return 'image/png'; }
    return '';
}

/** Une langue d'annexe lue : '' (toutes) · fr · nl · en, sinon null. */
function sf_fichier_lang($v): ?string
{
    $l = is_string($v) ? strtolower(trim($v)) : ($v === null ? '' : null);
    return $l !== null && in_array($l, SF_FICHIER_LANGS, true) ? $l : null;
}

/** POST /etapes/{id}/fichiers (multipart `fichier`, `lang`). */
function sf_etape_fichier_deposer(int $etapeId): array
{
    $st = db()->prepare('SELECT id, nom FROM for_sf_etapes WHERE id = ? AND actif = 1');
    $st->execute([$etapeId]);
    $etape = $st->fetch(\PDO::FETCH_ASSOC);
    if (!$etape) { return sf_refus(404, 'introuvable'); }
    $lang = sf_fichier_lang($_POST['lang'] ?? '');
    if ($lang === null) { return sf_refus(422, 'lang'); }
    $f = $_FILES['fichier'] ?? null;
    if (!is_array($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_file((string) ($f['tmp_name'] ?? ''))) {
        $gros = is_array($f) && in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        return sf_refus(422, $gros ? 'taille' : 'fichier');
    }
    if ((int) ($f['size'] ?? 0) > SF_FICHIER_MAX || (int) filesize((string) $f['tmp_name']) > SF_FICHIER_MAX) { return sf_refus(422, 'taille'); }
    $data = (string) file_get_contents((string) $f['tmp_name']);
    $mime = sf_fichier_type($data);
    if ($mime === '') { return sf_refus(422, 'type'); }
    $nom = mb_substr(trim((string) preg_replace('/[\x00-\x1f\/\\\\]/u', '', (string) ($f['name'] ?? ''))) ?: 'annexe', 0, 200);
    db()->prepare('INSERT INTO for_sf_etape_fichiers (etape_id, nom, mime, lang, data) VALUES (?,?,?,?,?)')->execute([$etapeId, $nom, $mime, $lang === '' ? null : $lang, $data]);
    $id = (int) db()->lastInsertId();
    audit_log('sf_etape_fichier', 'etape', (string) $etapeId, ['etape' => $etape['nom'], 'fichier' => $nom, 'lang' => $lang, 'par' => sf_par()]);
    return ['fichier' => ['id' => $id, 'nom' => $nom, 'lang' => $lang, 'taille' => strlen($data)]];
}

/** Une annexe, ou null : sans son contenu (`taille` seulement), sauf `$contenu` (la servir). */
function sf_etape_fichier(int $fid, bool $contenu = false): ?array
{
    $st = db()->prepare('SELECT id, etape_id, nom, mime, lang, LENGTH(data) AS taille' . ($contenu ? ', data' : '') . ' FROM for_sf_etape_fichiers WHERE id = ?');
    $st->execute([$fid]);
    return $st->fetch(\PDO::FETCH_ASSOC) ?: null;
}

/** Sert une annexe et s'arrête (type, en ligne, nom). */
function sf_etape_fichier_servir(array $f): void
{
    header('Content-Type: ' . $f['mime']);
    header('Content-Length: ' . strlen((string) $f['data']));
    header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode((string) $f['nom']));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=300');
    echo $f['data'];
    exit;
}

/* ---- l'agenda -------------------------------------------------------------------------------------------------------- */

/**
 * GET /agenda?mois=AAAA-MM : les ouvertures du mois et les points du countdown datés dans le mois (occurrences d'un point
 * récurrent comprises ; chaque point porte la ville de son dossier), des countdowns non archivés reliés à un dossier (par
 * le nom). Sans les points « Pas nécessaire » (`na`) ni le jalon d'ouverture (type J : c'est l'ouverture). `retard` : pas
 * fait et sa dernière date passée (la règle de cdn_projets). Mois illisible = le mois courant (Bruxelles).
 */
function sf_agenda(string $mois): array
{
    if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mois) !== 1) { $mois = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Brussels')))->format('Y-m'); }
    $auj = cdn_auj();
    $pdo = db();
    $dossiers = [];
    foreach ($pdo->query('SELECT id, nom, ville FROM for_sf_dossiers ORDER BY id DESC')->fetchAll(\PDO::FETCH_ASSOC) as $d) {
        $dossiers[(string) $d['nom']] ??= $d;
    }
    $ouvertures = [];
    $points = [];
    $q = $pdo->prepare("SELECT * FROM for_cdn_points WHERE projet_id = ? AND statut <> 'na' AND type <> 'J'");
    foreach ($pdo->query('SELECT id, prospect, ouverture FROM for_cdn_projets WHERE archive = 0')->fetchAll(\PDO::FETCH_ASSOC) as $pr) {
        $d = $dossiers[(string) $pr['prospect']] ?? null;
        if ($d === null) { continue; }
        $ouv = $pr['ouverture'] ?: null;
        if ($ouv !== null && substr((string) $ouv, 0, 7) === $mois) {
            $ouvertures[] = ['dossierId' => (int) $d['id'], 'nom' => (string) $d['nom'], 'ville' => (string) ($d['ville'] ?? ''), 'date' => (string) $ouv];
        }
        $q->execute([(int) $pr['id']]);
        foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $p) {
            $o = cdn_point_out($p, $ouv);
            $dates = $o['rec'] ?: ($o['date'] ? [$o['date']] : []);
            if ($dates === []) { continue; }
            $retard = $o['statut'] !== 'done' && max($dates) < $auj;
            foreach ($dates as $date) {
                if (substr((string) $date, 0, 7) !== $mois) { continue; }
                $points[] = ['dossierId' => (int) $d['id'], 'nom' => (string) $d['nom'], 'ville' => (string) ($d['ville'] ?? ''), 'date' => (string) $date, 'titre' => $o['titre'], 'type' => $o['type'],
                    'statut' => $o['statut'], 'retard' => $retard];
            }
        }
    }
    usort($ouvertures, fn ($a, $b) => [$a['date'], $a['nom']] <=> [$b['date'], $b['nom']]);
    usort($points, fn ($a, $b) => [$a['date'], $a['nom'], $a['titre']] <=> [$b['date'], $b['nom'], $b['titre']]);
    return ['mois' => $mois, 'ouvertures' => $ouvertures, 'points' => $points];
}

/* ---- routes ---------------------------------------------------------------------------------------------------------- */

/** Les routes des réglages des étapes et de l'agenda (le chemin peut porter sa requête : « /agenda?mois=2027-02 »). */
function sf_reglages_route(string $method, string $reste, array $user): ?array
{
    [$chemin, $qs] = array_pad(explode('?', $reste, 2), 2, '');
    parse_str($qs, $q);
    if ($chemin === '/agenda') { return $method === 'GET' ? sf_agenda((string) ($q['mois'] ?? $_GET['mois'] ?? '')) : null; }
    if ($chemin === '/etapes') {
        if ($method === 'GET') { return sf_reglages_etapes(); }
        if ($method === 'PUT') { return sf_etapes_ecrire(\body()); }
        return null;
    }
    if (preg_match('#^/etapes/(\d+)/fichiers$#', $chemin, $m) === 1) { return $method === 'POST' ? sf_etape_fichier_deposer((int) $m[1]) : null; }
    if (preg_match('#^/etapes/fichiers/(\d+)$#', $chemin, $m) === 1) {
        $fid = (int) $m[1];
        $f = sf_etape_fichier($fid);
        if ($f === null) { return in_array($method, ['GET', 'PUT', 'DELETE'], true) ? sf_refus(404, 'introuvable') : null; }
        if ($method === 'GET') { sf_etape_fichier_servir(sf_etape_fichier($fid, true) ?? $f); }
        if ($method === 'PUT') {
            $b = \body();
            $lang = array_key_exists('lang', $b) ? sf_fichier_lang($b['lang']) : null;
            if ($lang === null) { return sf_refus(422, 'lang'); }
            db()->prepare('UPDATE for_sf_etape_fichiers SET lang = ? WHERE id = ?')->execute([$lang === '' ? null : $lang, $fid]);
            audit_log('sf_etape_fichier_langue', 'etape', (string) $f['etape_id'], ['fichier' => $f['nom'], 'lang' => $lang, 'par' => sf_par()]);
            return ['fichier' => ['id' => $fid, 'nom' => (string) $f['nom'], 'lang' => $lang, 'taille' => (int) $f['taille']]];
        }
        if ($method === 'DELETE') {
            db()->prepare('DELETE FROM for_sf_etape_fichiers WHERE id = ?')->execute([$fid]);
            audit_log('sf_etape_fichier_retire', 'etape', (string) $f['etape_id'], ['fichier' => $f['nom'], 'par' => sf_par()]);
            return ['ok' => true];
        }
    }
    return null;
}
