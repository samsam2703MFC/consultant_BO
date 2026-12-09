<?php
declare(strict_types=1);

/**
 * LES PHOTOS GUIDES DES TÂCHES (09/12/2026, Sam : « rajouter pour chaque tâche la possibilité de rajouter une ou
 * plusieurs photos avec un ou plusieurs textes (illimité), juste un bouton +, pour expliquer ce qui devrait être sur
 * la photo »).
 *
 * Un guide : une photo (ou aucune) et ses textes, posés par le consultant pour un SUJET — la clé d'un rayon pour une
 * photo de comptoir (ses variantes matin et après-midi partagent donc les guides), sinon « tache:<nom> », comme les
 * sujets de l'assistant d'entraînement (src/ia_assistant.php, iaTypeTache). Nombre de guides et de textes illimité.
 * L'IA reçoit tous les textes et les IA_GUIDES_ENVOYES premières photos avec chaque photo à noter (ep_ia_note) ; le
 * volet de notation les montre (ep_pwa_task_detail). Les magasins ne les voient pas.
 *
 * Table `con_cq_guide` ; photos sous uploads/rayons/guides/.
 * Routes : GET /ia/guides, POST /ia/guides, PUT /ia/guides/{id}, DELETE /ia/guides/{id}.
 */

const IA_GUIDES_ENVOYES = 6;      // photos de guide envoyées à l'IA avec une photo à noter
const IA_GUIDE_TEXTE_MAX = 1000;  // caractères au plus par texte
const IA_GUIDE_SUJET_MAX = 200;   // caractères au plus d'un sujet (la colonne `sujet`)
const IA_GUIDE_POIDS_MAX = 5 * 1024 * 1024; // octets au plus d'une photo envoyée à l'IA (le plafond d'Anthropic::noterPhoto)

function ensureIaGuides(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    Db::exec('CREATE TABLE IF NOT EXISTS con_cq_guide ('
        . 'id INT AUTO_INCREMENT PRIMARY KEY,'
        // Clé du rayon, ou « tache:<nom> », comparée octet par octet : « commande » et « commandé » sont deux tâches.
        . 'sujet VARCHAR(200) COLLATE utf8mb4_bin NOT NULL,'
        . 'photo VARCHAR(255) NULL,'                // chemin sous public/ ; NULL : un guide de textes seuls
        . 'textes MEDIUMTEXT NOT NULL,'             // JSON : une liste de textes
        . 'ordre INT NOT NULL,'
        . 'par VARCHAR(120) NULL,'
        . 'le DATETIME NOT NULL,'
        . 'KEY sujet (sujet)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

/** Une ligne de la table, telle que l'écran et l'IA la lisent. */
function iaGuideLigne(array $r): array
{
    $t = json_decode((string) ($r['textes'] ?? '[]'), true);
    return ['id' => (int) $r['id'], 'sujet' => (string) $r['sujet'], 'photo' => $r['photo'] !== null && $r['photo'] !== '' ? (string) $r['photo'] : null,
        'textes' => is_array($t) ? array_values(array_map('strval', $t)) : [], 'ordre' => (int) $r['ordre']];
}

/**
 * Les guides d'un sujet, dans l'ordre où ils ont été posés. Gardés le temps de l'appel : le détail de la tâche puis ce
 * que reçoit l'IA les lisent une seule fois (ep_ia_note) ; une écriture de ce module les oublie (iaGuidesOublier).
 */
function iaGuidesPour(string $sujet): array
{
    $cache = &iaGuidesCache();
    if (array_key_exists($sujet, $cache)) { return $cache[$sujet]; }
    try {
        ensureIaGuides();
        return $cache[$sujet] = array_map('iaGuideLigne', Db::rows('SELECT * FROM con_cq_guide WHERE sujet = ? ORDER BY ordre, id', [$sujet]));
    } catch (PDOException $e) { return []; }
}

/** @internal Les guides déjà lus pendant l'appel, par sujet. */
function &iaGuidesCache(): array
{
    static $c = [];
    return $c;
}

function iaGuidesOublier(): void
{
    $c = &iaGuidesCache();
    $c = [];
}

/** Le fichier d'une photo de guide, sous public/ (les essais posent $GLOBALS['IA_GUIDE_RACINE']). */
function iaGuideFichier(string $photo): string
{
    return (isset($GLOBALS['IA_GUIDE_RACINE']) ? (string) $GLOBALS['IA_GUIDE_RACINE'] : __DIR__ . '/../../public') . '/' . $photo;
}

/**
 * Les guides d'une tâche pour son détail (ep_pwa_task_detail) : au siège seulement — le dashboard des magasins lit la
 * même route, et les magasins ne voient pas les guides (Sam, 09/12/2026 : « sans les magasins pour l'instant »).
 */
function iaGuidesDetail(string $tache): array
{
    $id = function_exists('accesIdentite') ? accesIdentite() : null;
    if (!is_array($id) || ($id['role'] ?? '') !== 'siege' || trim($tache) === '' || !function_exists('iaTypeTache')) { return []; }
    return array_map(static fn (array $g) => ['photo' => $g['photo'], 'textes' => $g['textes']], iaGuidesPour((string) iaTypeTache($tache)['cle']));
}

/**
 * Les textes saisis, nettoyés (espaces aux bords, vides écartés) ; une chaîne, le message d'erreur, si ce n'est pas une
 * liste de textes ou si l'un dépasse IA_GUIDE_TEXTE_MAX — rien ne s'écrit alors, rien ne s'efface.
 */
function iaGuideTextes(mixed $textes): array|string
{
    if (!is_array($textes) || !array_is_list($textes)) { return '« textes » : une liste de textes'; }
    $out = [];
    foreach ($textes as $t) {
        if (!is_string($t) && !is_int($t) && !is_float($t)) { return '« textes » : une liste de textes'; }
        $t = trim((string) $t);
        if ($t === '') { continue; }
        if (mb_strlen($t) > IA_GUIDE_TEXTE_MAX) { return 'un texte dépasse ' . IA_GUIDE_TEXTE_MAX . ' caractères'; }
        $out[] = $t;
    }
    return $out;
}

/** Efface un fichier de guide (les essais posent $GLOBALS['IA_GUIDE_EFFACER']). */
function iaGuideEffacer(?string $photo): void
{
    if ($photo === null || $photo === '') { return; }
    if (isset($GLOBALS['IA_GUIDE_EFFACER']) && is_callable($GLOBALS['IA_GUIDE_EFFACER'])) { ($GLOBALS['IA_GUIDE_EFFACER'])($photo); return; }
    $f = iaGuideFichier($photo);
    if (is_file($f)) { @unlink($f); }
}

/** Écrit la photo d'un guide : ['chemin' => …] ou ['code' => …, 'error' => …]. */
function iaGuideImage(string $sujet, string $data): array
{
    $cle = function_exists('rvCle') ? rvCle(str_starts_with($sujet, 'tache:') ? substr($sujet, 6) : $sujet) : 'guide';
    return psImage($data, 'uploads/rayons/guides/' . ($cle !== '' ? $cle : 'guide') . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(2)));
}

function iaGuideJournal(string $sujet, string $quoi): void
{
    if (!function_exists('journalAdd')) { return; }
    $s = function_exists('iaSujet') ? iaSujet($sujet) : null;
    journalAdd('CEO', 'Assistant de notation', 'Guide « ' . ($s['nom'] ?? $sujet) . ' »', $quoi . ' (' . (function_exists('psAuteur') ? psAuteur() : 'CEO') . ')');
}

/** GET /ia/guides — tous les guides, par sujet. */
function ep_ia_guides(): array
{
    ensureIaGuides();
    $g = [];
    foreach (Db::rows('SELECT * FROM con_cq_guide ORDER BY sujet, ordre, id') as $r) { $l = iaGuideLigne($r); $g[$l['sujet']][] = $l; }
    return ['guides' => (object) $g, 'envoyes' => IA_GUIDES_ENVOYES, 'texteMax' => IA_GUIDE_TEXTE_MAX];
}

/** POST /ia/guides — {sujet, data?, textes?} : un guide de plus, à la fin. Il lui faut une photo ou un texte. */
function wr_ia_guide_creer(): array
{
    $b = body();
    $sujet = trim((string) ($b['sujet'] ?? ''));
    if ($sujet === '' || !function_exists('iaSujet') || iaSujet($sujet) === null) {
        http_response_code(400);
        return ['error' => 'sujet inconnu : un rayon, ou « tache:<nom> »'];
    }
    if (mb_strlen($sujet) > IA_GUIDE_SUJET_MAX) {
        http_response_code(422);
        return ['error' => 'nom de tâche trop long pour un guide (' . (IA_GUIDE_SUJET_MAX - 6) . ' caractères au plus)'];
    }
    $textes = iaGuideTextes($b['textes'] ?? []);
    if (is_string($textes)) { http_response_code(422); return ['error' => $textes]; }
    $data = (string) ($b['data'] ?? '');
    if ($data === '' && $textes === []) { http_response_code(422); return ['error' => 'une photo ou un texte, au moins']; }
    ensureIaGuides();
    $photo = null;
    if ($data !== '') {
        $f = iaGuideImage($sujet, $data);
        if (isset($f['error'])) { http_response_code((int) $f['code']); return ['error' => $f['error']]; }
        $photo = $f['chemin'];
    }
    $ordre = (int) (Db::row('SELECT MAX(ordre) AS m FROM con_cq_guide WHERE sujet = ?', [$sujet])['m'] ?? 0) + 1;
    try {
        Db::exec('INSERT INTO con_cq_guide (sujet, photo, textes, ordre, par, le) VALUES (?,?,?,?,?,?)',
            [$sujet, $photo, json_encode($textes, JSON_UNESCAPED_UNICODE), $ordre, function_exists('psAuteur') ? psAuteur() : 'CEO', date('Y-m-d H:i:s')]);
    } catch (Throwable $e) { iaGuideEffacer($photo); throw $e; }   // pas de photo orpheline
    iaGuidesOublier();
    $id = (int) Db::pdo()->lastInsertId();
    iaGuideJournal($sujet, 'Guide ajouté' . ($photo !== null ? ', avec sa photo' : '') . ' — ' . count($textes) . ' texte' . (count($textes) > 1 ? 's' : ''));
    return ep_ia_guides() + ['ok' => true, 'id' => $id];
}

/**
 * PUT /ia/guides/{id} — {textes?} remplace la liste des textes, {data?} la photo (l'ancienne est effacée). Un guide
 * sans photo qui n'a plus de texte est supprimé : il ne dirait plus rien.
 */
function wr_ia_guide_modifier(int $id): array
{
    ensureIaGuides();
    $r = Db::row('SELECT * FROM con_cq_guide WHERE id = ?', [$id]);
    if ($r === null) { http_response_code(404); return ['error' => 'guide introuvable']; }
    $g = iaGuideLigne($r);
    $b = body();
    $textes = $g['textes'];
    if (array_key_exists('textes', $b)) {
        $textes = iaGuideTextes($b['textes']);
        if (is_string($textes)) { http_response_code(422); return ['error' => $textes]; }
    }
    $photo = $g['photo'];
    if (($b['data'] ?? '') !== '') {
        $f = iaGuideImage($g['sujet'], (string) $b['data']);
        if (isset($f['error'])) { http_response_code((int) $f['code']); return ['error' => $f['error']]; }
        $photo = $f['chemin'];
    }
    iaGuidesOublier();
    if ($photo === null && $textes === []) {
        Db::exec('DELETE FROM con_cq_guide WHERE id = ?', [$id]);
        iaGuideJournal($g['sujet'], 'Guide retiré (plus de texte)');
        return ep_ia_guides() + ['ok' => true];
    }
    // L'ancienne photo ne s'efface qu'une fois la ligne enregistrée ; une panne efface la nouvelle, pas l'ancienne.
    try {
        Db::exec('UPDATE con_cq_guide SET photo = ?, textes = ?, par = ?, le = ? WHERE id = ?',
            [$photo, json_encode($textes, JSON_UNESCAPED_UNICODE), function_exists('psAuteur') ? psAuteur() : 'CEO', date('Y-m-d H:i:s'), $id]);
    } catch (Throwable $e) {
        if ($photo !== $g['photo']) { iaGuideEffacer($photo); }
        throw $e;
    }
    if ($photo !== $g['photo']) { iaGuideEffacer($g['photo']); }
    iaGuideJournal($g['sujet'], $photo !== $g['photo'] ? 'Photo du guide remplacée' : 'Textes du guide enregistrés (' . count($textes) . ')');
    return ep_ia_guides() + ['ok' => true];
}

/** DELETE /ia/guides/{id} — retire le guide et efface sa photo. */
function wr_ia_guide_retirer(int $id): array
{
    ensureIaGuides();
    $r = Db::row('SELECT * FROM con_cq_guide WHERE id = ?', [$id]);
    if ($r === null) { http_response_code(404); return ['error' => 'guide introuvable']; }
    $g = iaGuideLigne($r);
    Db::exec('DELETE FROM con_cq_guide WHERE id = ?', [$id]);
    iaGuidesOublier();
    iaGuideEffacer($g['photo']);
    iaGuideJournal($g['sujet'], 'Guide retiré');
    return ep_ia_guides() + ['ok' => true];
}

/**
 * Ce que l'IA reçoit des guides d'un sujet (ep_ia_note) : `textes`, tous les textes de tous les guides, sous un titre
 * ('' s'il n'y en a pas) ; `refs`, les IA_GUIDES_ENVOYES premiers guides dont la photo peut partir (son fichier est là,
 * IA_GUIDE_POIDS_MAX au plus : sinon le suivant prend la place), chacune annoncée avec ses textes (la forme des
 * références locales d'Anthropic::noterPhoto).
 */
function iaGuidesRegles(string $sujet): array
{
    $tous = []; $refs = []; $n = 0;
    foreach (iaGuidesPour($sujet) as $g) {
        foreach ($g['textes'] as $t) { $tous[] = $t; }
        if ($g['photo'] === null || count($refs) >= IA_GUIDES_ENVOYES) { continue; }
        $f = iaGuideFichier($g['photo']);
        if (!is_file($f) || filesize($f) > IA_GUIDE_POIDS_MAX) { continue; }
        $n++;
        $refs[] = ['chemin' => $f,
            'lib' => 'Photo GUIDE ' . $n . ' du consultant' . ($g['textes'] !== [] ? ' — elle montre : ' . implode(' ; ', $g['textes']) : ' (ce que la photo doit montrer)') . ' :'];
    }
    return ['textes' => $tous !== [] ? "Ce que la photo doit montrer (consultant) :\n- " . implode("\n- ", $tous) : '', 'refs' => $refs];
}
