<?php
/**
 * Fichiers des projets — le « Drive » de chaque emplacement (client, oct. 2026 :
 * « par projet tous les business plans à date, les derniers plans
 * d'implantation… ça devrait ressembler à un drive, dans l'application »).
 *
 * Une seule copie depuis le retrait de l'espace candidat (lot 2 de l'audit,
 * 7 nov. 2026) : la règle de qui reçoit quoi, et quand un candidat « a signé ».
 *
 * Un projet = un emplacement (crm_cd_opportunities.id) ; 0 = « Réseau » (modèles,
 * dossier type — jamais montré à un candidat). Six dossiers FIXES. Trois
 * sortes de fichiers, une seule liste :
 *   · `pf:<id>`  déposé ici (crm_proj_files, rangé hors du site public) ;
 *   · `lf:<id>`  pièce d'une implantation (crm_loc_files : devis, photos,
 *                annexes) — LE MÊME fichier que l'écran Implantations ;
 *   · `om:<opp>:pre|full|cert|photo`  étude de marché / photo de l'emplacement.
 * Dossier et visibilité des deux dernières sortes : table crm_proj_meta.
 *
 * Visibilité : `equipe` (défaut) · `candidats` (les candidats du lieu le voient
 * dans leur espace) · `signature` (seulement une fois l'étape « Signature »
 * validée). Un PLAN n'est jamais `candidats` : au mieux `signature` (client :
 * « pas besoin de communiquer quoi que ce soit aux candidats franchisés avant
 * d'avoir leur signature »).
 */

const PROJ_DOSSIERS = ['bp', 'plans', 'etudes', 'devis', 'photos', 'autres'];
const PROJ_VISIBLES = ['equipe', 'candidats', 'signature'];

function proj_schema(PDO $pdo): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS crm_proj_files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            opp_id INT NOT NULL DEFAULT 0,
            dossier VARCHAR(16) NOT NULL DEFAULT 'autres',
            nom VARCHAR(190) NOT NULL,
            chemin VARCHAR(120) NOT NULL,
            mime VARCHAR(120) NOT NULL DEFAULT 'application/octet-stream',
            taille BIGINT NOT NULL DEFAULT 0,
            visible VARCHAR(12) NOT NULL DEFAULT 'equipe',
            cree_par VARCHAR(160) NOT NULL DEFAULT '',
            cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            envoye_le DATETIME NULL,
            INDEX idx_proj_opp (opp_id, dossier)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS crm_proj_meta (
            ref VARCHAR(40) PRIMARY KEY,
            dossier VARCHAR(16) NULL,
            visible VARCHAR(12) NULL,
            envoye_le DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) { /* droits / déjà là : les lectures diront le reste */ }
}

/**
 * Où vivent les fichiers déposés : d'abord HORS du site public
 * (/var/www/crm/prive/projets en production — rien ne peut les servir sans
 * passer par une route qui vérifie la session), à défaut sous uploads/projets
 * (protégé par .htaccess et des noms aléatoires). `$crmUploads` = le dossier
 * uploads du CRM (/var/www/crm/public/uploads ; app/crm/uploads en local).
 */
function proj_racines(string $crmUploads): array
{
    // Chemin résolu d'abord : « api/../uploads » donnerait « api/.. » pour parent.
    $parent = realpath(dirname($crmUploads)) ?: dirname($crmUploads);
    $up = $parent . '/' . basename(rtrim($crmUploads, '/'));
    $prive = getenv('CRM_PROJETS_DIR') ?: ((basename($parent) === 'public' ? dirname($parent) : $parent) . '/prive/projets');
    return [rtrim($prive, '/'), $up . '/projets'];
}

/** Chemin absolu d'un fichier déposé (`chemin` relatif « <opp>/<nom> »), ou null. */
function proj_fichier_abs(string $crmUploads, string $chemin): ?string
{
    if (!preg_match('#^\d+/[0-9a-f]{32}\.[a-z0-9]{1,5}$#', $chemin)) return null;
    foreach (proj_racines($crmUploads) as $r) {
        if (is_file("$r/$chemin")) return "$r/$chemin";
    }
    return null;
}

/** Mime d'après l'extension (liste fermée : on ne sert que ce qu'on accepte). */
function proj_mime(string $nom): string
{
    $m = [
        'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'webp' => 'image/webp', 'gif' => 'image/gif', 'heic' => 'image/heic',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'xlsm' => 'application/vnd.ms-excel.sheet.macroEnabled.12',
        'xls' => 'application/vnd.ms-excel', 'csv' => 'text/csv', 'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'doc' => 'application/msword',
        'odt' => 'application/vnd.oasis.opendocument.text', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'ppt' => 'application/vnd.ms-powerpoint', 'odp' => 'application/vnd.oasis.opendocument.presentation',
        'txt' => 'text/plain', 'zip' => 'application/zip', 'dwg' => 'image/vnd.dwg', 'dxf' => 'image/vnd.dxf',
        // vidéos (publicité de l'assistant d'expansion)
        'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'm4v' => 'video/mp4',
    ];
    return $m[strtolower(pathinfo($nom, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
}

/** Position (0-based, ordre du parcours) de l'étape « Signature », ou null s'il n'y en a pas. */
function proj_etape_signature(PDO $pdo): ?int
{
    static $memo = false;
    if ($memo !== false) return $memo;
    $memo = null;
    try {
        $noms = $pdo->query('SELECT name FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) { return $memo; }
    foreach ($noms as $i => $n) {
        $plat = strtolower(strtr((string) $n, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'É' => 'e', 'à' => 'a', 'ç' => 'c']));
        if (preg_match('/\bsignature\b/', $plat)) { $memo = (int) $i; break; }
    }
    return $memo;
}

/**
 * Le candidat a-t-il signé ? Oui une fois l'étape « Signature » VALIDÉE (son
 * étape courante est au-delà), ou dossier passé au Suivi franchisé (plan 4 :
 * il reste sur l'étape « Signature »), ou parcours abouti (boutique ouverte). Un
 * dossier arrêté sans aboutir : non. Pas d'étape « Signature » : personne.
 * `$c` : ligne crm_candidates (stage_idx, closed, closure_reason, suivi_franchise_le).
 */
function proj_a_signe(PDO $pdo, ?array $c): bool
{
    if (!$c) return false;
    $sig = proj_etape_signature($pdo);
    if ($sig === null) return false;
    if ((int) ($c['closed'] ?? 0) === 1) return preg_match('/abouti|ouverte/i', (string) ($c['closure_reason'] ?? '')) === 1;
    // Passée au Suivi franchisé du cockpit (plan 4) : signée, même restée sur l'étape « Signature ».
    if (trim((string) ($c['suivi_franchise_le'] ?? '')) !== '') return true;
    return (int) ($c['stage_idx'] ?? 0) > $sig;
}

/** Visibilité effective : un plan ne descend jamais à « candidats » ; le Réseau reste à l'équipe. */
function proj_visible_effectif(string $dossier, ?string $v, int $oppId): string
{
    if ($oppId === 0) return 'equipe';
    $v = in_array($v, PROJ_VISIBLES, true) ? $v : ($dossier === 'plans' ? 'signature' : 'equipe');
    if ($dossier === 'plans' && $v === 'candidats') $v = 'signature';
    return $v;
}

/**
 * Tous les fichiers d'un projet, quelle que soit leur origine, du plus récent au
 * plus ancien : [{ref, dossier, nom, mime, taille, at, par, visible, source,
 * origine, envoyeLe, _disque}] — `_disque` (chemin absolu ou null) reste côté serveur.
 */
function proj_entrees(PDO $pdo, int $oppId, string $crmUploads): array
{
    proj_schema($pdo);
    $meta = [];
    try {
        foreach ($pdo->query('SELECT ref, dossier, visible, envoye_le FROM crm_proj_meta')->fetchAll() as $r) $meta[(string) $r['ref']] = $r;
    } catch (Throwable $e) {}
    $out = [];
    $ajoute = function (string $ref, string $dossierDefaut, string $nom, int $taille, string $at, string $par, string $source, string $origine, ?string $abs, ?string $visDefaut = null, ?string $envoye = null) use (&$out, $meta, $oppId) {
        $m = $meta[$ref] ?? null;
        $dossier = in_array($m['dossier'] ?? null, PROJ_DOSSIERS, true) ? (string) $m['dossier'] : $dossierDefaut;
        $out[] = [
            'ref' => $ref, 'dossier' => $dossier, 'nom' => $nom, 'mime' => proj_mime($nom), 'taille' => $taille,
            'at' => $at, 'par' => $par, 'visible' => proj_visible_effectif($dossier, $m['visible'] ?? $visDefaut, $oppId),
            'source' => $source, 'origine' => $origine, 'envoyeLe' => (string) ($m['envoye_le'] ?? $envoye ?? ''), '_disque' => $abs,
        ];
    };
    // 1. Déposés ici.
    try {
        $st = $pdo->prepare('SELECT * FROM crm_proj_files WHERE opp_id = ? ORDER BY cree_le DESC, id DESC');
        $st->execute([$oppId]);
        foreach ($st->fetchAll() as $r) {
            $ajoute('pf:' . $r['id'], in_array($r['dossier'], PROJ_DOSSIERS, true) ? (string) $r['dossier'] : 'autres', (string) $r['nom'], (int) $r['taille'],
                (string) $r['cree_le'], (string) $r['cree_par'], 'depose', '', proj_fichier_abs($crmUploads, (string) $r['chemin']), (string) $r['visible'], $r['envoye_le'] !== null ? (string) $r['envoye_le'] : null);
        }
    } catch (Throwable $e) {}
    if ($oppId > 0) {
        // 2. Pièces des implantations de ce lieu (devis, photos, annexes).
        try {
            $st = $pdo->prepare('SELECT f.*, l.crm_loc_nom FROM crm_loc_files f JOIN crm_loc l ON l.crm_loc_id = f.crm_loc_file_loc_id WHERE l.crm_loc_opp_id = ? ORDER BY f.crm_loc_file_created_at DESC');
            $st->execute([$oppId]);
            foreach ($st->fetchAll() as $r) {
                $k = (string) $r['crm_loc_file_key'];
                $dos = $k === 'photo' ? 'photos' : ($k !== '' ? 'devis' : 'autres');
                $orig = $k === 'photo' ? 'Photo du dossier d’implantation' : ($k !== '' ? 'Devis joint au dossier d’implantation' : 'Annexe du dossier d’implantation');
                $p = (string) $r['crm_loc_file_path'];
                $abs = rtrim($crmUploads, '/') . '/implantations/' . basename(dirname($p)) . '/' . basename($p);
                $nom = (string) $r['crm_loc_file_name'];
                if (!pathinfo($nom, PATHINFO_EXTENSION)) $nom .= '.' . pathinfo($p, PATHINFO_EXTENSION);
                $ajoute('lf:' . $r['crm_loc_file_id'], $dos, $nom, (int) $r['crm_loc_file_size'], (string) $r['crm_loc_file_created_at'], '',
                    'implantation', $orig, is_file($abs) ? $abs : null);
            }
        } catch (Throwable $e) { /* écran Implantations jamais ouvert : pas de table */ }
        // 3. Études de marché et photo de l'emplacement.
        try {
            $st = $pdo->prepare('SELECT * FROM crm_cd_opportunities WHERE id = ?');
            $st->execute([$oppId]);
            $o = $st->fetch();
            if ($o) {
                foreach (['pre' => ['market_pre_file', 'etudes', 'Pré-étude de marché'], 'full' => ['market_full_file', 'etudes', 'Étude de marché complète'], 'cert' => ['market_cert_file', 'etudes', 'Étude de marché certifiée'], 'photo' => ['photo', 'photos', 'Photo de présentation']] as $slot => [$col, $dos, $lib]) {
                    $p = (string) ($o[$col] ?? '');
                    if ($p === '' || strpos($p, '/uploads/opportunities/') === false) continue;
                    $abs = rtrim($crmUploads, '/') . '/opportunities/' . basename($p);
                    $taille = is_file($abs) ? (int) filesize($abs) : 0;
                    $at = is_file($abs) ? date('Y-m-d H:i:s', (int) filemtime($abs)) : '';
                    $ajoute("om:$oppId:$slot", $dos, $lib . '.' . (pathinfo($p, PATHINFO_EXTENSION) ?: 'pdf'), $taille, $at, '', 'emplacement',
                        $lib . ' de l’emplacement', is_file($abs) ? $abs : null);
                }
            }
        } catch (Throwable $e) {}
    }
    usort($out, fn($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
    return $out;
}

/** Le projet (id d'emplacement) auquel appartient un fichier, ou null. */
function proj_opp_de(PDO $pdo, string $ref): ?int
{
    try {
        if (preg_match('/^pf:(\d+)$/', $ref, $m)) {
            $st = $pdo->prepare('SELECT opp_id FROM crm_proj_files WHERE id = ?'); $st->execute([(int) $m[1]]);
            $v = $st->fetchColumn(); return $v === false ? null : (int) $v;
        }
        if (preg_match('/^lf:(\d+)$/', $ref, $m)) {
            $st = $pdo->prepare('SELECT l.crm_loc_opp_id FROM crm_loc_files f JOIN crm_loc l ON l.crm_loc_id = f.crm_loc_file_loc_id WHERE f.crm_loc_file_id = ?');
            $st->execute([(int) $m[1]]);
            $v = $st->fetchColumn(); return $v === false || $v === null ? null : (int) $v;
        }
        if (preg_match('/^om:(\d+):(pre|full|cert|photo)$/', $ref, $m)) return (int) $m[1];
    } catch (Throwable $e) {}
    return null;
}

/** Un fichier par sa clé (`pf:` / `lf:` / `om:`), avec son projet ; null si inconnu ou absent du disque. */
function proj_trouver(PDO $pdo, string $ref, string $crmUploads): ?array
{
    $opp = proj_opp_de($pdo, $ref);
    if ($opp === null) return null;
    foreach (proj_entrees($pdo, $opp, $crmUploads) as $e) {
        if ($e['ref'] === $ref) return $e['_disque'] !== null ? $e + ['opp' => $opp] : null;
    }
    return null;
}

/** Sert un fichier (lecture en flux : un plan de 50 Mo ne passe pas par la mémoire). */
function proj_servir(array $e, bool $telecharger): void
{
    $abs = (string) $e['_disque'];
    header('Content-Type: ' . $e['mime']);
    header('Content-Length: ' . filesize($abs));
    header('Content-Disposition: ' . ($telecharger ? 'attachment' : 'inline') . "; filename*=UTF-8''" . rawurlencode((string) $e['nom']));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    // Pas de sandbox sur un PDF : la visionneuse de Chrome refuse alors de l'afficher.
    if (strpos((string) $e['mime'], 'text/') === 0) header('Content-Security-Policy: sandbox');
    readfile($abs);
    exit;
}

/**
 * Ce qu'un candidat voit de son projet : les fichiers `candidats`, et les
 * `signature` une fois signé ; le reste verrouillé est COMPTÉ par dossier
 * (« Plans d'implantation — disponibles après la signature »), jamais nommé.
 */
function proj_pour_candidat(PDO $pdo, int $oppId, ?array $cand, string $crmUploads): array
{
    $signe = proj_a_signe($pdo, $cand);
    $vus = []; $verrous = [];
    foreach (proj_entrees($pdo, $oppId, $crmUploads) as $e) {
        if ($e['visible'] === 'equipe' || $e['_disque'] === null) continue;
        if ($e['visible'] === 'signature' && !$signe) { $verrous[$e['dossier']] = ($verrous[$e['dossier']] ?? 0) + 1; continue; }
        $vus[] = $e;
    }
    return ['fichiers' => $vus, 'verrous' => $verrous, 'signe' => $signe];
}
