<?php
declare(strict_types=1);

/**
 * La caméra du comptoir (28/12/2026, docs/superpowers/specs/2026-12-28-camera-comptoir-recuisson-design.md ; Sam : « vérifier
 * le visuel du produit, la quantité en magasin, et en fonction de ça vérifier les stocks et relancer les alertes de recuisson »).
 *
 * Le chemin d'une photo :
 *   1. elle arrive : dépôt SFTP de la caméra (/srv/comptoir/cam-N/depot) ou POST /comptoir-camera/photo avec le jeton de la
 *      caméra ; les deux finissent dans une file de fichiers ;
 *   2. l'horloge (chaque minute, panel/bin/comptoir_cron.sh) garde la plus récente de chaque tranche de 5 minutes ;
 *   3. chaque bac est recadré, l'originale est effacée, l'IA compte et juge le visuel (comptoir_ia.php) ;
 *   4. le nombre est comparé aux ventes, une alerte part s'il faut enfourner (comptoir_calcul.php) ;
 *   5. le magasin peut envoyer le nombre au stock de TF Buddy (pdtCompterStock, l'unique écrivain du stock).
 *
 * Le MAPPAGE : une caméra → des bacs (une zone de l'image) → un produit du catalogue, et les autres produits qui se vendent
 * depuis le même bac (« Croissants (x4) » = 4 pièces). Réglé au siège, jamais par un magasin.
 *
 * Les droits : /dashboard/comptoir/… au magasin (le sien) ; /comptoir-camera/… au siège ; POST /comptoir-camera/photo à la
 * caméra, par son jeton (seule son empreinte est gardée). Les photos vivent dans le dossier privé, jamais sous uploads/.
 */

require_once __DIR__ . '/comptoir_calcul.php';
require_once __DIR__ . '/comptoir_ia.php';
require_once __DIR__ . '/comptoir_photos.php';

const CAM_PAS = 300;                 // une photo par tranche de 5 minutes
const CAM_RELIRE = 1800;             // un bac qui ne bouge pas est relu au moins toutes les 30 minutes
const CAM_GARDE_PHOTOS = 30;         // jours
const CAM_SFTP = '/srv/comptoir';    // posé par panel/bin/comptoir_compte_sftp.sh
const CAM_FILE_MAX = 400;            // fichiers regardés par caméra et par passage

function camTables(): void
{
    static $fait = false;
    if ($fait) { return; }
    foreach (camDdl() as $s) { Db::exec($s); }
    $fait = true;
}

function camDdl(): array
{
    $fin = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    $id = 'id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, ';
    return [
        camBiblioDdl(),
        'CREATE TABLE IF NOT EXISTS panel_cam_camera (' . $id . "shop_id INT NOT NULL, nom VARCHAR(80) NOT NULL, jeton_hash CHAR(64) NULL, actif TINYINT NOT NULL DEFAULT 1,"
            . "photo_le DATETIME NULL, photo_etat VARCHAR(40) NOT NULL DEFAULT '', creneau INT NOT NULL DEFAULT 0, reglage_jusqua DATETIME NULL, reglage_le DATETIME NULL, cree_le DATETIME NOT NULL,"
            . 'KEY k_cam_shop (shop_id)' . $fin,
        'CREATE TABLE IF NOT EXISTS panel_cam_bac (' . $id . "camera_id INT NOT NULL, shop_id INT NOT NULL, nom VARCHAR(80) NOT NULL, produit_id INT NOT NULL, produit_nom VARCHAR(190) NOT NULL DEFAULT '',"
            . "autres TEXT NOT NULL, zone VARCHAR(200) NOT NULL, de VARCHAR(5) NOT NULL DEFAULT '06:00', a VARCHAR(5) NOT NULL DEFAULT '19:00', actif TINYINT NOT NULL DEFAULT 1,"
            . "alertes TINYINT NOT NULL DEFAULT 0, etat MEDIUMTEXT NULL, version INT NOT NULL DEFAULT 0, empreinte TEXT NULL, lu_le DATETIME NULL, lectures INT NOT NULL DEFAULT 0, lectures_jour DATE NULL,"
            . 'cree_le DATETIME NOT NULL, KEY k_bac_cam (camera_id), KEY k_bac_shop (shop_id)' . $fin,
        'CREATE TABLE IF NOT EXISTS panel_cam_releve (' . $id . "bac_id INT NOT NULL, shop_id INT NOT NULL, le DATETIME NOT NULL, quantite INT NULL, empile TINYINT NOT NULL DEFAULT 0, reserve INT NOT NULL DEFAULT 0,"
            . "attendu DECIMAL(8,1) NULL, vendu DECIMAL(8,1) NULL, visuel VARCHAR(10) NOT NULL DEFAULT '', raison VARCHAR(20) NOT NULL DEFAULT '', note VARCHAR(300) NOT NULL DEFAULT '', confiance VARCHAR(8) NOT NULL DEFAULT '',"
            . "retenu TINYINT NOT NULL DEFAULT 0, refus VARCHAR(20) NOT NULL DEFAULT '', repris TINYINT NOT NULL DEFAULT 0, modele VARCHAR(60) NOT NULL DEFAULT '', jetons_lus INT NOT NULL DEFAULT 0, jetons_ecrits INT NOT NULL DEFAULT 0,"
            . 'photo VARCHAR(80) NULL, KEY k_rel_bac (bac_id, le), KEY k_rel_le (le)' . $fin,
        'CREATE TABLE IF NOT EXISTS panel_cam_alerte (' . $id . "bac_id INT NOT NULL, shop_id INT NOT NULL, sorte VARCHAR(10) NOT NULL, le DATETIME NOT NULL, texte VARCHAR(200) NOT NULL, quantite INT NOT NULL DEFAULT 0,"
            . "stock INT NOT NULL DEFAULT 0, rappel_le DATETIME NULL, reponse VARCHAR(10) NOT NULL DEFAULT '', reponse_q INT NULL, ferme_le DATETIME NULL, fin VARCHAR(12) NOT NULL DEFAULT '', KEY k_al_bac (bac_id, le)" . $fin,
        'CREATE TABLE IF NOT EXISTS panel_cam_fournee (' . $id . "bac_id INT NOT NULL, shop_id INT NOT NULL, sorte VARCHAR(10) NOT NULL, quantite INT NOT NULL, le DATETIME NOT NULL, prevue_le DATETIME NULL,"
            . "etat VARCHAR(10) NOT NULL DEFAULT 'vue', KEY k_fo_bac (bac_id, le)" . $fin,
        'CREATE TABLE IF NOT EXISTS panel_cam_comptage (' . $id . 'bac_id INT NOT NULL, shop_id INT NOT NULL, sorte VARCHAR(10) NOT NULL, nombre INT NOT NULL, vu INT NULL, le DATETIME NOT NULL, KEY k_co_bac (bac_id, le)' . $fin,
        'CREATE TABLE IF NOT EXISTS panel_cam_envoi (' . $id . "bac_id INT NOT NULL, shop_id INT NOT NULL, produit_id INT NOT NULL, quantite INT NOT NULL, avant DECIMAL(14,2) NULL, cle VARCHAR(100) NOT NULL, etat VARCHAR(10) NOT NULL,"
            . "message VARCHAR(300) NOT NULL DEFAULT '', le DATETIME NOT NULL, UNIQUE KEY u_env_cle (cle)" . $fin,
    ];
}

/* ── Petites aides ──────────────────────────────────────────────────────────── */

function camMal(string $m, int $code = 400): array { http_response_code($code); return ['error' => $m]; }
/** L'heure du module ; les tests la fixent. */
function camMaintenant(): int { return (int) ($GLOBALS['cam_maintenant'] ?? time()); }
function camDate(int $ts): string { return date('Y-m-d H:i:s', $ts); }
function camH(int $ts): float { return (int) date('G', $ts) + (int) date('i', $ts) / 60; }
function camReglages(): array { $r = setting('camReglages'); $r = is_array($r) ? $r : []; return ['regles' => camRegles($r['regles'] ?? null), 'modele' => (string) ($r['modele'] ?? '')]; }

/** Le dossier privé du module (créé au besoin). Les tests posent le leur dans $GLOBALS['cam_dossier']. */
function camDossier(string $sous = ''): string
{
    $d = ($GLOBALS['cam_dossier'] ?? null) ?? profilDossier() . '/comptoir';
    if ($sous !== '') { $d .= '/' . $sous; }
    if (!is_dir($d) && !@mkdir($d, 0700, true) && !is_dir($d)) { throw new RuntimeException('dossier privé du comptoir impossible à créer'); }
    return $d;
}

function camBac(int $id, int $shop = 0): ?array
{
    if ($id <= 0) { return null; }
    $b = $shop > 0 ? Db::row('SELECT * FROM panel_cam_bac WHERE id = ? AND shop_id = ?', [$id, $shop]) : Db::row('SELECT * FROM panel_cam_bac WHERE id = ?', [$id]);
    return $b === null ? null : camBacLu($b);
}

function camBacLu(array $b): array
{
    foreach (['autres', 'zone'] as $k) { $b[$k] = json_decode((string) $b[$k], true) ?: []; }
    foreach (['id', 'camera_id', 'shop_id', 'produit_id', 'actif', 'alertes', 'version', 'lectures'] as $k) { $b[$k] = (int) $b[$k]; }
    $b['etat'] = json_decode((string) $b['etat'], true);
    return $b;
}

/** Les produits d'un bac : [pid => pièces par vente]. */
function camProduits(array $bac): array
{
    $o = [$bac['produit_id'] => 1.0];
    foreach ($bac['autres'] as $x) { if ((int) ($x['id'] ?? 0) > 0) { $o[(int) $x['id']] = (float) ($x['pieces'] ?? 1); } }
    return $o;
}

/**
 * L'état d'un bac changé sans écraser une écriture faite entre-temps (l'horloge et le magasin écrivent tous deux) : le
 * changement est refait sur l'état relu tant que la version a bougé. `$f` : fn(array $etat, array $bac): array [état, résultat].
 */
function camChanger(int $bacId, int $ts, callable $f): mixed
{
    for ($i = 0; $i < 5; $i++) {
        $b = camBac($bacId);
        if ($b === null) { throw new RuntimeException('bac introuvable'); }
        [$e, $r] = $f(camEtatDuJour($b['etat'], date('Y-m-d', $ts)), $b);
        if (Db::exec('UPDATE panel_cam_bac SET etat = ?, version = version + 1 WHERE id = ? AND version = ?', [json_encode($e, JSON_UNESCAPED_UNICODE), $bacId, $b['version']]) === 1) { return $r; }
    }
    throw new RuntimeException('état du bac occupé');
}

/* ── Ce que le cockpit sait déjà : ventes, pertes, prévision ─────────────────── */

/** Les données d'un magasin pour la journée, lues une fois par passage ; null si la production ou les ventes ne se lisent pas. */
function camDonnees(int $shop, string $jour): ?array
{
    static $memo = [];
    $k = $shop . '|' . $jour . '|' . intdiv(camMaintenant(), 60);
    if (array_key_exists($k, $memo)) { return $memo[$k]; }
    try {
        $cout = 0; $budget = defined('SV_BUDGET_DEMANDE') ? SV_BUDGET_DEMANDE : 500;
        $K = pfCalcul($shop, $jour, $cout, $budget);
        $V = pfVentesJour($shop, $jour, $cout, $budget, $K['A']);
        if ($V === null) { return $memo[$k] = null; }
        $jete = [];
        if (function_exists('invLignes')) { foreach ((array) invLignes($shop, $jour, $jour) as $l) { $jete[(int) $l['pid']][0] = ($jete[(int) $l['pid']][0] ?? 0.0) + (float) $l['pieces']; } }
        return $memo[$k] = ['K' => $K, 'V' => $V, 'jete' => $jete];
    } catch (Throwable $e) { error_log('comptoir_camera : données du magasin ' . $shop . ' illisibles : ' . $e->getMessage()); return $memo[$k] = null; }
}

/**
 * Ces données ramenées à un bac : pièces vendues et jetées jusqu'à maintenant, prévision par heure, réglages de cuisson.
 * Les commandes à retirer plus tard dans la journée s'ajoutent à la prévision : elles sortent du même comptoir.
 */
function camDonneesBac(array $bac, array $D, float $t): array
{
    $P = camProduits($bac); $K = $D['K']; $V = $D['V']; $pid = $bac['produit_id'];
    $h = [];
    foreach ($P as $p => $f) {
        foreach ((array) ($K['base']['produits'][$p]['h'] ?? []) as $hh => $q) { $h[(int) $hh] = ($h[(int) $hh] ?? 0.0) + (float) $q * $f; }
        foreach ((array) ($V['hRetraits'][$p] ?? []) as $hh => $q) { if ((int) $hh > (int) floor($t)) { $h[(int) $hh] = ($h[(int) $hh] ?? 0.0) + (float) $q * $f; } }
    }
    $max = isset($K['pf']['heureMax'][$pid]) ? gpHeure($K['pf']['heureMax'][$pid]) : null;
    if ($max !== null) { foreach ($h as $hh => $q) { $h[$hh] = $q * max(0.0, min(1.0, $max - $hh)); } }
    ksort($h);
    $cle = (string) ($K['base']['produits'][$pid]['catCle'] ?? '');
    $cat = (array) ($K['jp']['params']['categories'][$cle] ?? []);
    $cuissons = [];
    foreach ((array) ($K['jp']['params']['cuissons'] ?? []) as $c) { if (in_array($c['id'], (array) ($cat['cuissons'] ?? []), true) && ($x = gpHeure($c['de'])) !== null) { $cuissons[] = $x; } }
    $lim = gpHeure($cat['limite'] ?? null);
    if ($max !== null) { $lim = min($lim ?? 24.0, $max); }
    return ['vendu' => camCumul($V['h'], $P) + camCumul((array) ($V['hRetraits'] ?? []), $P, (int) floor($t)), 'jete' => camCumul($D['jete'], $P), 'h' => $h,
        'p' => ['avance' => (int) ($K['gp']['regles']['avance'] ?? 45), 'smin' => (int) ($K['smin'][$pid]['q'] ?? 0), 'limite' => $lim, 'plaque' => (int) ($cat['plaque'] ?? 0) ?: null, 'cuissons' => $cuissons]];
}

/* ── La réception ───────────────────────────────────────────────────────────── */

/** La caméra d'un jeton : en-tête X-Camera-Jeton, ou mot de passe HTTP (ce que savent envoyer les caméras). */
function camDuJeton(): ?array
{
    $j = (string) ($_SERVER['HTTP_X_CAMERA_JETON'] ?? $_SERVER['PHP_AUTH_PW'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $j)) { return null; }
    camTables();
    return Db::row('SELECT * FROM panel_cam_camera WHERE jeton_hash = ? AND actif = 1', [hash('sha256', $j)]);
}

/** POST /comptoir-camera/photo : le corps est l'image, ou un formulaire avec un fichier. La photo attend l'horloge. */
function camRecevoir(?string $bin = null): array
{
    $c = camDuJeton();
    if ($c === null) { return camMal('jeton de caméra inconnu', 401); }
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > CAM_OCTETS_MAX + 4096) { return camMal('photo trop lourde (12 Mo au plus)', 413); }
    if ($bin === null) {
        $f = $_FILES === [] ? null : reset($_FILES);
        if (is_array($f) && is_string($f['tmp_name'] ?? null)) { $bin = is_uploaded_file($f['tmp_name']) ? (string) file_get_contents($f['tmp_name']) : ''; }
        else { $bin = (string) file_get_contents('php://input', false, null, 0, CAM_OCTETS_MAX + 1); }
    }
    if (strlen($bin) > CAM_OCTETS_MAX) { return camMal('photo trop lourde (12 Mo au plus)', 413); }
    $t = @getimagesizefromstring($bin);
    if (!is_array($t) || !in_array($t[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) { return camMal('image JPEG, PNG ou WebP attendue', 422); }
    $d = camDossier('arrivee/' . (int) $c['id']);
    if (count(glob($d . '/*.jpg') ?: []) >= 60) { return camMal('trop de photos en attente', 429); }
    $n = camMaintenant() . '-' . bin2hex(random_bytes(4));
    // Écrite sous un nom provisoire, puis renommée : l'horloge ne lit jamais une photo à moitié arrivée.
    if (@file_put_contents("$d/$n.tmp", $bin) !== strlen($bin) || !rename("$d/$n.tmp", "$d/$n.jpg")) { @unlink("$d/$n.tmp"); return camMal('photo non enregistrée', 500); }
    @touch("$d/$n.jpg", camMaintenant());
    http_response_code(202);
    return ['ok' => true, 'recue' => camDate(camMaintenant())];
}

/**
 * Les photos en attente d'une caméra : [[chemin, heure], …], la plus ancienne d'abord. Un lien symbolique n'est jamais suivi :
 * le compte SFTP pourrait en poser un vers un fichier du serveur. Un fichier encore en train d'arriver attend.
 */
function camFile(int $cam): array
{
    $o = [];
    foreach ([camDossier('arrivee/' . $cam), ($GLOBALS['cam_sftp'] ?? CAM_SFTP) . '/cam-' . $cam . '/depot'] as $d) {
        if (!is_dir($d) || is_link($d)) { continue; }
        try {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST, RecursiveIteratorIterator::CATCH_GET_CHILD);
            foreach ($it as $f) {
                $p = $f->getPathname();
                if ($f->isLink()) { @unlink($p); continue; }
                if ($f->isDir()) { if ($f->getMTime() < camMaintenant() - 3600) { @rmdir($p); } continue; }   // un dossier vide seulement
                if (preg_match('/\.(jpe?g|png|webp)$/i', $p)) { if ($f->getMTime() <= camMaintenant() - 5) { $o[] = [$p, $f->getMTime()]; } }
                elseif ($f->getMTime() < camMaintenant() - 3600) { @unlink($p); }   // vidéos, index : rien à en faire
                if (count($o) >= CAM_FILE_MAX) { break; }
            }
        } catch (Throwable $e) { error_log('comptoir_camera : dépôt de la caméra ' . $cam . ' illisible : ' . $e->getMessage()); }
    }
    usort($o, static fn ($a, $b) => $a[1] <=> $b[1]);
    return $o;
}

/** La dernière photo de la dernière tranche ; tout le reste est effacé. Une photo vieille de plus de 15 minutes ne dit plus rien. */
function camTrier(array $file, int $creneau): ?array
{
    $garde = null;
    foreach ($file as $f) {
        if ($garde !== null) { @unlink($garde[0]); $garde = null; }
        if (intdiv($f[1], CAM_PAS) > $creneau && $f[1] > camMaintenant() - 900 && $f[1] <= camMaintenant() + 60) { $garde = $f; } else { @unlink($f[0]); }
    }
    return $garde;
}

/* ── Une photo, ses bacs ────────────────────────────────────────────────────── */

/** Une photo d'une caméra : réglage, recadrage, lecture. L'originale est effacée quoi qu'il arrive. */
function camPhoto(array $cam, string $chemin, int $ts): array
{
    $bilan = ['camera' => (int) $cam['id'], 'bacs' => []]; $debut = time();
    try {
        $im = filesize($chemin) <= CAM_OCTETS_MAX ? camImage((string) file_get_contents($chemin)) : null;
        Db::exec('UPDATE panel_cam_camera SET photo_le = ?, photo_etat = ?, creneau = ? WHERE id = ?', [camDate($ts), $im === null ? 'illisible' : 'lue', intdiv($ts, CAM_PAS), $cam['id']]);
        if ($im === null) { return $bilan + ['erreur' => 'photo illisible']; }
        if ($cam['reglage_jusqua'] !== null && $cam['reglage_jusqua'] >= camDate($ts)) { camPoserReglage((int) $cam['id'], $im, $ts); }
        foreach (Db::rows('SELECT * FROM panel_cam_bac WHERE camera_id = ? AND actif = 1', [$cam['id']]) as $b) {
            $b = camBacLu($b); $z = camZone($b['zone']);
            // L'IA lente ou en panne : le reste attend la photo suivante, l'horloge n'est pas retenue.
            if (time() - $debut > 200) { $bilan['bacs'][$b['id']] = 'temps'; continue; }
            if ($z === null || camH($ts) < (gpHeure($b['de']) ?? 0) || camH($ts) > (gpHeure($b['a']) ?? 24)) { continue; }
            try { $bilan['bacs'][$b['id']] = camLireBac($b, camRecadre($im, $z), $ts); }
            catch (Throwable $e) { error_log('comptoir_camera : bac ' . $b['id'] . ' : ' . $e->getMessage()); $bilan['bacs'][$b['id']] = 'erreur'; }
        }
    } finally { @unlink($chemin); }
    return $bilan;
}

/** Lit un bac recadré : 'sombre', 'plafond', 'repris', 'retenu', ou la raison du refus. */
function camLireBac(array $b, GdImage $im, int $ts): string
{
    $R = camReglages(); $e = camEmpreinte($im); $jour = date('Y-m-d', $ts);
    $noter = static function (array $x) use ($b, $ts): int {
        $x += ['bac_id' => $b['id'], 'shop_id' => $b['shop_id'], 'le' => camDate($ts)];
        Db::exec('INSERT INTO panel_cam_releve (' . implode(',', array_keys($x)) . ') VALUES (' . implode(',', array_fill(0, count($x), '?')) . ')', array_values($x));
        return (int) Db::pdo()->lastInsertId();
    };
    if (camLumiere($e) < 22) { $noter(['refus' => 'sombre']); return 'sombre'; }
    // Rien n'a bougé depuis la dernière lecture retenue : le même nombre, sans appel à l'IA.
    $d = Db::row('SELECT * FROM panel_cam_releve WHERE bac_id = ? AND repris = 0 ORDER BY id DESC LIMIT 1', [$b['id']]);
    if ($d !== null && (int) $d['retenu'] === 1 && $b['lu_le'] !== null && $b['lu_le'] > camDate($ts - CAM_RELIRE) && substr((string) $b['lu_le'], 0, 10) === $jour && camPareil((string) $b['empreinte'], $e)) {
        $id = $noter(['quantite' => (int) $d['quantite'], 'empile' => (int) $d['empile'], 'visuel' => $d['visuel'], 'raison' => $d['raison'], 'note' => $d['note'], 'confiance' => $d['confiance'], 'retenu' => 1, 'repris' => 1]);
        camSuite($b['id'], $id, (int) $d['quantite'], (string) $d['visuel'], (string) $d['raison'], $ts);
        return 'repris';
    }
    $n = $b['lectures_jour'] === $jour ? $b['lectures'] : 0;
    if ($n >= $R['regles']['lecturesJour']) { $noter(['refus' => 'plafond']); return 'plafond'; }
    Db::exec('UPDATE panel_cam_bac SET lectures = ?, lectures_jour = ?, empreinte = ?, lu_le = ? WHERE id = ?', [$n + 1, $jour, $e, camDate($ts), $b['id']]);
    $jpeg = camJpeg($im);
    $r = camCompter($jpeg, $b['produit_nom'] !== '' ? $b['produit_nom'] : $b['nom'], camExemples($b['produit_id'], $b['id']), $R['modele']);
    $u = ['modele' => mb_substr((string) $r['modele'], 0, 60), 'jetons_lus' => (int) ($r['usage']['input_tokens'] ?? 0), 'jetons_ecrits' => (int) ($r['usage']['output_tokens'] ?? 0)];
    if ($r['lecture'] === null) { $noter(['refus' => 'ia', 'note' => mb_substr((string) $r['erreur'], 0, 300)] + $u); return 'ia'; }
    $l = $r['lecture'];
    [$ok, $refus] = camRetenu($l);
    // Une personne reconnaissable : la photo n'est pas gardée.
    $photo = null;
    if (!$l['personne_visible']) {
        $photo = $jour . '/' . $b['id'] . '-' . date('His', $ts) . '-' . bin2hex(random_bytes(3)) . '.jpg';
        camDossier('photos/' . $jour);
        if (@file_put_contents(camDossier('photos') . '/' . $photo, $jpeg) === false) { $photo = null; }
    }
    $id = $noter(['quantite' => $ok ? $l['quantite'] : null, 'empile' => (int) $l['empile'], 'visuel' => $ok ? $l['visuel'] : '', 'raison' => $ok ? $l['raison'] : '', 'note' => $l['personne_visible'] ? '' : $l['note'],
        'confiance' => $l['confiance'], 'retenu' => (int) $ok, 'refus' => $refus, 'photo' => $photo] + $u);
    if (!$ok) { return $refus; }
    camSuite($b['id'], $id, $l['quantite'], $l['visuel'], $l['raison'], $ts);
    return 'retenu';
}

/* ── La suite d'un comptage : écart, alerte ─────────────────────────────────── */

/** Les fournées annoncées encore attendues ; celles dont l'heure est passée depuis trop longtemps sont oubliées. */
function camAnnonces(int $bac, int $ts, array $R): array
{
    Db::exec("UPDATE panel_cam_fournee SET etat = 'oubliee' WHERE bac_id = ? AND etat = 'attente' AND prevue_le < ?", [$bac, camDate($ts - $R['grace'] * 60)]);
    return array_map(static fn ($f) => ['t' => camH((int) strtotime((string) $f['prevue_le'])), 'q' => (int) $f['quantite']],
        Db::rows("SELECT prevue_le, quantite FROM panel_cam_fournee WHERE bac_id = ? AND etat = 'attente' ORDER BY prevue_le", [$bac]));
}

/** Une fournée est là : la plus ancienne annoncée est tenue pour arrivée. */
function camArrivee(int $bac): void
{
    $f = Db::row("SELECT id FROM panel_cam_fournee WHERE bac_id = ? AND etat = 'attente' ORDER BY prevue_le LIMIT 1", [$bac]);
    if ($f !== null) { Db::exec("UPDATE panel_cam_fournee SET etat = 'vue' WHERE id = ?", [$f['id']]); }
}

function camAlerteOuverte(int $bac, string $sorte): ?array
{
    return Db::row('SELECT * FROM panel_cam_alerte WHERE bac_id = ? AND sorte = ? AND ferme_le IS NULL ORDER BY id DESC LIMIT 1', [$bac, $sorte]);
}

function camFermer(int $bac, string $sorte, string $fin, int $ts): void
{
    Db::exec('UPDATE panel_cam_alerte SET ferme_le = ?, fin = ? WHERE bac_id = ? AND sorte = ? AND ferme_le IS NULL', [camDate($ts), $fin, $bac, $sorte]);
}

/** Une alerte : notée, puis envoyée aux appareils du magasin. Tant que le bac est en silence (les premiers jours), notée seulement. */
function camAlerter(array $b, string $sorte, string $texte, int $q, int $stock, int $ts): void
{
    $muet = $b['alertes'] !== 1;
    Db::exec('INSERT INTO panel_cam_alerte (bac_id, shop_id, sorte, le, texte, quantite, stock, ferme_le, fin) VALUES (?,?,?,?,?,?,?,?,?)',
        [$b['id'], $b['shop_id'], $sorte, camDate($ts), $texte, $q, $stock, $muet ? camDate($ts) : null, $muet ? 'silence' : '']);
    if (!$muet) { camPousser($b, $texte); }
}

function camPousser(array $b, string $texte): void
{
    if (!function_exists('pushDiffuser')) { return; }
    // Un quart d'heure : une alerte de 10 h ne doit pas arriver à midi.
    try { pushDiffuser((string) $b['shop_id'], ['titre' => 'Comptoir', 'corps' => $texte, 'url' => '../comptoir/?shop=' . $b['shop_id'], 'tag' => 'comptoir-' . $b['id'], 'ttl' => 900]); }
    catch (Throwable $e) { error_log('comptoir_camera : alerte non envoyée : ' . $e->getMessage()); }
}

/** Un comptage retenu : face aux ventes, puis l'alerte. */
function camSuite(int $bacId, int $releve, int $compte, string $visuel, string $raison, int $ts): void
{
    $R = camReglages()['regles']; $t = camH($ts);
    $b = camBac($bacId);
    $D = camDonnees($b['shop_id'], date('Y-m-d', $ts));
    if ($D === null) {
        // Les ventes ou la prévision ne se lisent pas : le nombre seul, ni écart ni alerte.
        camChanger($bacId, $ts, static function (array $e) use ($compte, $t): array { $e['dernier'] = ['t' => $t, 'q' => $compte]; $e['besoin'] = null; return [$e, null]; });
        return;
    }
    $d = camDonneesBac($b, $D, $t);
    $annonces = camAnnonces($bacId, $ts, $R);
    $ouverte = camAlerteOuverte($bacId, 'cuisson') !== null;
    $x = camChanger($bacId, $ts, static function (array $e) use ($compte, $t, $d, $R, $annonces, $ouverte, $visuel, $raison): array {
        [$e, $faits] = camRapproche($e, $compte, $t, $d['vendu'], $d['jete'], $R);
        $attendu = camAttendu($e, $d['vendu'], $d['jete']);
        // Une fournée vue remplace la plus ancienne annoncée : elle ne compte pas deux fois.
        if (in_array('fournee', array_column($faits, 'sorte'), true)) { array_shift($annonces); $e['visuel']['dit'] = ''; }
        $stock = $compte + (int) $e['reserve'];
        $besoin = camBesoin((float) $stock, $d['h'], $annonces, $t, $d['p'], $R) + ['avance' => $d['p']['avance']];
        [$e, $partir, $fermer] = camDecideAlerte($e, $besoin, $t, $ouverte, $R);
        [$e, $revoir] = camDecideVisuel($e, $visuel, $raison);
        return [$e, ['faits' => $faits, 'attendu' => $attendu, 'stock' => $stock, 'reserve' => (int) $e['reserve'], 'besoin' => $besoin, 'partir' => $partir, 'fermer' => $fermer, 'revoir' => $revoir]];
    });
    Db::exec('UPDATE panel_cam_releve SET attendu = ?, vendu = ?, reserve = ? WHERE id = ?', [$x['attendu'], $d['vendu'], $x['reserve'], $releve]);
    foreach ($x['faits'] as $f) {
        if ($f['sorte'] === 'fournee') {
            Db::exec("INSERT INTO panel_cam_fournee (bac_id, shop_id, sorte, quantite, le, etat) VALUES (?,?,'vue',?,?,'vue')", [$bacId, $b['shop_id'], $f['q'], camDate($ts)]);
            camArrivee($bacId); camFermer($bacId, 'visuel', 'fournee', $ts);
        }
        if ($f['sorte'] === 'recompte') { camAlerter($b, 'recompte', $b['nom'] . ' : ' . $compte . ' au comptoir, ' . (int) round((float) $x['attendu']) . ' attendus. Recomptez.', 0, $x['stock'], $ts); }
        if ($f['sorte'] === 'recompte_fin') { camFermer($bacId, 'recompte', 'resolu', $ts); }
    }
    if ($x['fermer']) { camFermer($bacId, 'cuisson', 'remonte', $ts); }
    if ($x['partir']) {
        camAlerter($b, 'cuisson', $b['nom'] . ' : il en reste ' . $x['stock'] . ($x['reserve'] > 0 ? ' dont ' . $x['reserve'] . ' en réserve' : '') . ', enfourner ' . $x['besoin']['enfourner'] . '.', $x['besoin']['enfourner'], $x['stock'], $ts);
        // En silence, une alerte notée ne se répète pas toutes les cinq minutes.
        if ($b['alertes'] !== 1) { camChanger($bacId, $ts, static function (array $e) use ($t, $R): array { $e['silence'] = $t + $R['silence'] / 60; return [$e, null]; }); }
    }
    if ($visuel !== 'a_revoir') { camFermer($bacId, 'visuel', 'conforme', $ts); }
    if ($x['revoir']) { camAlerter($b, 'visuel', $b['nom'] . ' : à revoir, ' . (CAM_RAISONS[$raison] ?? $raison) . '.', 0, $x['stock'], $ts); }
}

/* ── L'horloge ──────────────────────────────────────────────────────────────── */

/** GET /comptoir-camera/cron?jeton= — chaque minute (panel/bin/comptoir_cron.sh). Un seul passage à la fois. */
function ep_cam_cron(): array
{
    $j = (string) ($_GET['jeton'] ?? '');
    if ($j === '' || !hash_equals((string) setting('visitesJeton', ''), $j)) { return camMal('jeton invalide', 403); }
    @set_time_limit(280);
    $v = @fopen(camDossier() . '/horloge.lock', 'c');
    if ($v === false || !flock($v, LOCK_EX | LOCK_NB)) { return ['ok' => true, 'occupe' => true]; }
    try { return camPassage(); } finally { flock($v, LOCK_UN); fclose($v); }
}

function camPassage(): array
{
    camTables();
    $ts = camMaintenant(); $debut = time(); $o = ['ok' => true, 'photos' => []];
    foreach (Db::rows('SELECT * FROM panel_cam_camera WHERE actif = 1 ORDER BY photo_le') as $c) {
        if (time() - $debut > 200) { break; }   // la suite au passage suivant, la caméra la moins servie d'abord
        $f = camTrier(camFile((int) $c['id']), (int) $c['creneau']);
        if ($f !== null) { $o['photos'][] = camPhoto($c, $f[0], $f[1]); }
    }
    $o['rappels'] = camRappels($ts);
    if ((int) date('i', $ts) === 0 || !empty($GLOBALS['cam_menage'])) { $o['menage'] = camMenage($ts); }
    return $o;
}

/** Un seul rappel d'une alerte de recuisson restée sans réponse ; les alertes de la veille sont closes. */
function camRappels(int $ts): int
{
    Db::exec("UPDATE panel_cam_alerte SET ferme_le = ?, fin = 'jour' WHERE ferme_le IS NULL AND le < ?", [camDate($ts), date('Y-m-d 00:00:00', $ts)]);
    $R = camReglages()['regles']; $n = 0;
    foreach (Db::rows("SELECT * FROM panel_cam_alerte WHERE sorte = 'cuisson' AND ferme_le IS NULL AND rappel_le IS NULL AND le <= ?", [camDate($ts - $R['rappel'] * 60)]) as $a) {
        $b = camBac((int) $a['bac_id']);
        Db::exec('UPDATE panel_cam_alerte SET rappel_le = ? WHERE id = ?', [camDate($ts), $a['id']]);
        // Sans comptage récent, le rappel répéterait un vieux nombre.
        $e = $b === null ? null : camEtatDuJour($b['etat'], date('Y-m-d', $ts));
        if ($e === null || $e['dernier'] === null || (camH($ts) - $e['dernier']['t']) * 60 > $R['perime']) { continue; }
        camPousser($b, 'Rappel. ' . $a['texte']); $n++;
    }
    return $n;
}

/** Les photos de plus de 30 jours, la photo de réglage de plus de 24 heures : effacées. Les chiffres restent. */
function camMenage(int $ts): int
{
    $n = 0; $lim = date('Y-m-d', $ts - CAM_GARDE_PHOTOS * 86400);
    foreach (glob(camDossier('photos') . '/*', GLOB_ONLYDIR) ?: [] as $d) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', basename($d)) || basename($d) >= $lim) { continue; }
        foreach (glob($d . '/*.jpg') ?: [] as $f) { if (@unlink($f)) { $n++; } }
        @rmdir($d);
    }
    Db::exec('UPDATE panel_cam_releve SET photo = NULL WHERE photo IS NOT NULL AND le < ?', [$lim . ' 00:00:00']);
    foreach (Db::rows('SELECT id FROM panel_cam_camera WHERE reglage_le IS NOT NULL AND reglage_le < ?', [camDate($ts - 86400)]) as $c) {
        @unlink(camDossier('reglage') . '/' . (int) $c['id'] . '.jpg');
        Db::exec('UPDATE panel_cam_camera SET reglage_le = NULL WHERE id = ?', [$c['id']]); $n++;
    }
    return $n;
}

/* ── Le magasin : /dashboard/comptoir/… ─────────────────────────────────────── */

/** GET /dashboard/comptoir/etat?shop= — chaque bac : combien, le visuel, ce qu'il faut faire, la journée. */
function ep_cam_etat(int $shop): array
{
    $ts = camMaintenant(); $t = camH($ts); $jour = date('Y-m-d', $ts); $R = camReglages()['regles']; $o = [];
    foreach (Db::rows('SELECT b.*, c.photo_le FROM panel_cam_bac b JOIN panel_cam_camera c ON c.id = b.camera_id WHERE b.shop_id = ? AND b.actif = 1 AND c.actif = 1 ORDER BY b.nom', [$shop]) as $b) {
        $photoLe = $b['photo_le']; $b = camBacLu($b); $e = camEtatDuJour($b['etat'], $jour);
        $L = Db::rows('SELECT id, le, quantite, reserve, attendu, visuel, raison, retenu, refus, repris, photo FROM panel_cam_releve WHERE bac_id = ? AND le >= ? ORDER BY le, id', [$b['id'], $jour . ' 00:00:00']);
        $ret = array_values(array_filter($L, static fn ($r) => (int) $r['retenu'] === 1));
        $d = $ret === [] ? null : end($ret);
        $ph = array_values(array_filter($L, static fn ($r) => $r['photo'] !== null)); $ph = $ph === [] ? null : end($ph);
        $frais = $e['dernier'] !== null && ($t - $e['dernier']['t']) * 60 <= $R['perime'] + 0.01;
        $al = [];
        foreach (Db::rows('SELECT id, sorte, le, texte, quantite FROM panel_cam_alerte WHERE bac_id = ? AND ferme_le IS NULL AND le >= ? ORDER BY id', [$b['id'], $jour . ' 00:00:00']) as $a) {
            $al[] = ['id' => (int) $a['id'], 'sorte' => $a['sorte'], 'heure' => substr((string) $a['le'], 11, 5), 'texte' => $a['texte'], 'quantite' => (int) $a['quantite']];
        }
        $bs = $frais ? $e['besoin'] : null;
        $o[] = ['id' => $b['id'], 'nom' => $b['nom'], 'produit' => $b['produit_id'], 'quantite' => $frais ? (int) $e['dernier']['q'] : null, 'comptageLe' => $e['dernier'] !== null ? camHeure($e['dernier']['t']) : null,
            'photoLe' => $photoLe !== null && substr($photoLe, 0, 10) === $jour ? substr($photoLe, 11, 5) : null, 'reserve' => (int) $e['reserve'], 'attendu' => $frais && $d !== null && $d['attendu'] !== null ? (int) round((float) $d['attendu']) : null,
            'visuel' => $frais && $d !== null ? $d['visuel'] : null, 'raison' => $d !== null && $d['raison'] !== '' ? (CAM_RAISONS[$d['raison']] ?? $d['raison']) : null, 'photo' => $ph !== null ? (int) $ph['id'] : null, 'photoHeure' => $ph !== null ? substr($ph['le'], 11, 5) : null,
            'manqueVers' => $bs !== null && $bs['manque'] !== null ? camHeure($bs['manque']) : null, 'enfourner' => $bs['enfourner'] ?? 0, 'tropTard' => !empty($bs['tard']), 'recompter' => $e['recompte'] !== null, 'alertesActives' => $b['alertes'] === 1, 'alertes' => $al,
            'fournees' => array_map(static fn ($f) => ['quantite' => (int) $f['quantite'], 'pour' => substr((string) $f['prevue_le'], 11, 5)], Db::rows("SELECT quantite, prevue_le FROM panel_cam_fournee WHERE bac_id = ? AND etat = 'attente' AND prevue_le >= ? ORDER BY prevue_le", [$b['id'], camDate($ts - $R['grace'] * 60)])),
            'jour' => array_map(static fn ($r) => [substr((string) $r['le'], 11, 5), (int) $r['retenu'] === 1 ? (int) $r['quantite'] : null], $L)];
    }
    return ['shop' => $shop, 'maintenant' => date('H:i', $ts), 'bacs' => $o];
}

/** Un nombre de pièces saisi : 0 à 500, sinon null. */
function camNombre(mixed $v): ?int { return is_scalar($v) && preg_match('/^\d{1,3}$/', trim((string) $v)) && (int) $v <= 500 ? (int) $v : null; }

/** Les ventes et pertes du bac à l'instant, pour un nouveau départ ; null si elles ne se lisent pas. */
function camVentesBac(array $b, int $ts): ?array
{
    $D = camDonnees($b['shop_id'], date('Y-m-d', $ts));
    return $D === null ? null : camDonneesBac($b, $D, camH($ts));
}

/** POST /dashboard/comptoir/{reserve|recompter|controle|fournee|repondre} — ce que le magasin saisit. */
function wr_cam_magasin(string $action, array $p): array
{
    $shop = (int) ($p['shop'] ?? 0); $ts = camMaintenant(); $t = camH($ts);
    if ($shop <= 0) { return camMal('shop manquant'); }
    $al = null;
    if ($action === 'repondre') {
        $al = Db::row('SELECT * FROM panel_cam_alerte WHERE id = ? AND shop_id = ?', [(int) ($p['alerte'] ?? 0), $shop]);
        if ($al === null) { return camMal('alerte introuvable', 404); }
        if ($al['ferme_le'] !== null) { return camMal('cette alerte est déjà close', 409); }
        $p['bac'] = (int) $al['bac_id'];
    }
    $b = camBac((int) ($p['bac'] ?? 0), $shop);
    if ($b === null) { return camMal('bac introuvable', 404); }
    $n = camNombre($p['quantite'] ?? null);
    $trace = static fn (string $sorte, int $q, ?int $vu = null) => Db::exec('INSERT INTO panel_cam_comptage (bac_id, shop_id, sorte, nombre, vu, le) VALUES (?,?,?,?,?,?)', [$b['id'], $shop, $sorte, $q, $vu, camDate($ts)]);
    if ($action === 'repondre' && ($p['reponse'] ?? '') === 'non') {
        Db::exec("UPDATE panel_cam_alerte SET reponse = 'non', ferme_le = ?, fin = 'reponse' WHERE id = ?", [camDate($ts), $al['id']]);
        if ($al['sorte'] === 'cuisson') { $s = camReglages()['regles']['silence'] / 60; camChanger($b['id'], $ts, static function (array $e) use ($t, $s): array { $e['silence'] = $t + $s; $e['manque'] = 0; return [$e, null]; }); }
        return ['ok' => true];
    }
    if ($n === null) { return camMal('un nombre de pièces entre 0 et 500'); }
    if ($action === 'fournee' || $action === 'repondre') {
        if ($action === 'repondre' && (($p['reponse'] ?? '') !== 'four' || $al['sorte'] !== 'cuisson')) { return camMal('réponse inconnue'); }
        if ($n < 1) { return camMal('combien de pièces au four ?'); }
        $avance = (int) (camEtatDuJour($b['etat'], date('Y-m-d', $ts))['besoin']['avance'] ?? 45);
        Db::exec("INSERT INTO panel_cam_fournee (bac_id, shop_id, sorte, quantite, le, prevue_le, etat) VALUES (?,?,'annoncee',?,?,?,'attente')", [$b['id'], $shop, $n, camDate($ts), camDate($ts + $avance * 60)]);
        Db::exec("UPDATE panel_cam_alerte SET reponse = 'four', reponse_q = ?, ferme_le = ?, fin = 'reponse' WHERE bac_id = ? AND sorte = 'cuisson' AND ferme_le IS NULL", [$n, camDate($ts), $b['id']]);
        camChanger($b['id'], $ts, static function (array $e): array {
            // Le besoin d'avant la fournée ne vaut plus : la photo suivante le recalcule.
            $e['manque'] = 0; if (is_array($e['besoin'])) { $e['besoin'] = ['manque' => null, 'enfourner' => 0, 'du' => false] + $e['besoin']; }
            return [$e, null];
        });
        return ['ok' => true, 'pour' => date('H:i', $ts + $avance * 60)];
    }
    if ($action === 'reserve') {
        $avant = camChanger($b['id'], $ts, static function (array $e) use ($n): array { $x = (int) $e['reserve']; $e['reserve'] = $n; return [$e, $x]; });
        $trace('reserve', $n);
        // La fournée annoncée est sortie et attend en réserve : elle ne compte pas deux fois.
        if ($n - $avant >= 3 && Db::row("SELECT id FROM panel_cam_fournee WHERE bac_id = ? AND etat = 'attente' AND prevue_le <= ?", [$b['id'], camDate($ts + 600)]) !== null) { camArrivee($b['id']); }
        return ['ok' => true];
    }
    if ($action === 'controle') {
        // Le comptage de contrôle mesure la caméra : il ne la corrige pas. Comparé seulement à un comptage de moins de 6 minutes.
        $r = Db::row('SELECT quantite FROM panel_cam_releve WHERE bac_id = ? AND retenu = 1 AND le >= ? ORDER BY id DESC LIMIT 1', [$b['id'], camDate($ts - 360)]);
        $trace('controle', $n, $r === null ? null : (int) $r['quantite']);
        // Sa photo et le vrai nombre : proposés à la bibliothèque du produit, que le siège valide.
        if ($r !== null) { camRangerControle($b, $n, $ts); }
        return ['ok' => true, 'compare' => $r !== null];
    }
    if ($action === 'recompter') {
        $d = camVentesBac($b, $ts);
        if ($d === null) { return camMal('les ventes ne se lisent pas pour l’instant : réessayez dans quelques minutes', 503); }
        camChanger($b['id'], $ts, static fn (array $e): array => [camRecompte($e, $n, $t, $d['vendu'], $d['jete']), null]);
        $trace('recompte', $n); camFermer($b['id'], 'recompte', 'compte', $ts);
        return ['ok' => true];
    }
    return camMal('action inconnue', 404);
}

/* ── L'envoi au stock de TF Buddy ───────────────────────────────────────────── */

/** Ce qui partirait : comptoir + réserve, d'un comptage frais. [quantité, erreur]. */
function camAEnvoyer(array $b, int $ts): array
{
    $e = camEtatDuJour($b['etat'], date('Y-m-d', $ts));
    if ($e['dernier'] === null || (camH($ts) - $e['dernier']['t']) * 60 > camReglages()['regles']['perime'] + 0.01) { return [null, 'Pas de comptage récent : rien à envoyer.']; }
    if ($e['recompte'] !== null) { return [null, 'Recomptez d’abord : le nombre ne colle pas aux ventes.']; }
    return [(int) $e['dernier']['q'] + (int) $e['reserve'], null];
}

/** GET /dashboard/comptoir/stock?shop=&bac= — le stock de TF Buddy aujourd'hui, et ce qui le remplacerait. */
function ep_cam_stock(int $shop): array
{
    $b = camBac((int) ($_GET['bac'] ?? 0), $shop);
    if ($b === null) { return camMal('bac introuvable', 404); }
    [$q, $err] = camAEnvoyer($b, camMaintenant());
    if ($q === null) { return camMal($err, 409); }
    [$L, $r] = pdtStockLu($shop);
    if ($L === null) { return achIllisible($r, 'le stock des produits'); }
    foreach ($L as $s) {
        if ($s['id'] !== $b['produit_id']) { continue; }
        if (!$s['piece']) { return camMal('un produit vendu au poids ne s’envoie pas d’ici', 422); }
        return ['ok' => true, 'bac' => $b['id'], 'nom' => $b['produit_nom'], 'avant' => $s['stock'], 'apres' => $q, 'attendu' => $s['stock'], 'attenduInit' => $s['initialise'], 'attenduMouvement' => $s['mouvement'], 'cle' => 'comptoir-' . bin2hex(random_bytes(16))];
    }
    return camMal('ce produit n’est pas dans le stock du magasin', 404);
}

/**
 * POST /dashboard/comptoir/stock {shop, bac, quantite, attendu, attenduInit, attenduMouvement, cle, confirme} — le nombre part
 * au stock de TF Buddy, avec le compte du magasin. Une personne confirme toujours : l'horloge n'a pas de compte TF Buddy, et un
 * stock à zéro peut fermer la vente du produit. Le nombre confirmé doit être celui que le serveur enverrait.
 */
function wr_cam_stock(array $p): array
{
    $shop = (int) ($p['shop'] ?? 0); $ts = camMaintenant();
    $b = $shop > 0 ? camBac((int) ($p['bac'] ?? 0), $shop) : null;
    if ($b === null) { return camMal('bac introuvable', 404); }
    [$q, $err] = camAEnvoyer($b, $ts);
    if ($q === null) { return camMal($err, 409); }
    if (!is_scalar($p['quantite'] ?? null) || (string) $p['quantite'] !== (string) $q) { return camMal('le comptage a changé (' . $q . ') : relisez avant d’envoyer', 409); }
    $cle = (string) ($p['cle'] ?? '');
    if (!preg_match('/^comptoir-[a-f0-9]{32}$/', $cle)) { return camMal('clé d’envoi manquante'); }
    if (Db::row('SELECT id FROM panel_cam_envoi WHERE cle = ?', [$cle]) !== null) { return camMal('cet envoi est déjà parti', 409); }
    $r = pdtCompterStock($shop, $b['produit_id'], array_intersect_key($p, array_flip(['attendu', 'attenduInit', 'attenduMouvement', 'confirme', 'cle'])) + ['compte' => (string) $q]);
    $etat = !empty($r['ok']) ? 'envoye' : (!empty($r['incertain']) ? 'incertain' : 'refuse');
    Db::exec('INSERT INTO panel_cam_envoi (bac_id, shop_id, produit_id, quantite, avant, cle, etat, message, le) VALUES (?,?,?,?,?,?,?,?,?)',
        [$b['id'], $shop, $b['produit_id'], $q, is_numeric($p['attendu'] ?? null) ? $p['attendu'] : null, $cle, $etat, mb_substr((string) ($r['texte'] ?? $r['error'] ?? ''), 0, 300), camDate($ts)]);
    return $r;
}

/* ── Le siège : /comptoir-camera/… (caméras, mappage, mesure) ───────────────── */

/** GET /comptoir-camera/reglages — les caméras, leurs bacs, la mesure du test. */
function ep_cam_reglages(): array
{
    $ts = camMaintenant(); $R = camReglages(); $C = [];
    foreach (Db::rows('SELECT * FROM panel_cam_camera ORDER BY shop_id, id') as $c) {
        $C[] = ['id' => (int) $c['id'], 'shop' => (int) $c['shop_id'], 'nom' => $c['nom'], 'compte' => 'cam-' . $c['id'], 'actif' => (int) $c['actif'] === 1, 'jeton' => $c['jeton_hash'] !== null, 'photoLe' => $c['photo_le'],
            'enPanne' => (int) $c['actif'] === 1 && $c['photo_le'] !== null && $c['photo_le'] < camDate($ts - $R['regles']['sansPhoto'] * 60), 'photoEtat' => $c['photo_etat'], 'reglageLe' => $c['reglage_le'], 'reglageAttendu' => $c['reglage_jusqua'] !== null && $c['reglage_jusqua'] >= camDate($ts),
            'bacs' => array_map(static function (array $b) use ($ts): array {
                $b = camBacLu($b);
                return ['id' => $b['id'], 'nom' => $b['nom'], 'produit' => $b['produit_id'], 'produitNom' => $b['produit_nom'], 'autres' => $b['autres'], 'zone' => $b['zone'], 'de' => $b['de'], 'a' => $b['a'], 'actif' => $b['actif'] === 1, 'alertes' => $b['alertes'] === 1, 'mesure' => camMesure($b['id'], $ts)];
            }, Db::rows('SELECT * FROM panel_cam_bac WHERE camera_id = ? ORDER BY id', [$c['id']]))];
    }
    $M = [];
    if (function_exists('accesMagasins')) { foreach (accesMagasins() as $id => $nom) { $M[] = ['id' => (int) $id, 'nom' => $nom]; } }
    return ['cameras' => $C, 'magasins' => $M, 'regles' => $R['regles'], 'modele' => $R['modele'], 'modeleParametres' => Anthropic::config()['modele'], 'iaPrete' => Anthropic::configured()];
}

/** La mesure d'un bac sur 14 jours : justesse, photos comptées, alertes suivies, jetons. */
function camMesure(int $bac, int $ts): array
{
    $du = camDate($ts - 14 * 86400);
    $co = []; foreach (Db::rows("SELECT vu, nombre FROM panel_cam_comptage WHERE bac_id = ? AND sorte = 'controle' AND vu IS NOT NULL AND le >= ?", [$bac, $du]) as $x) { $co[] = [(int) $x['vu'], (int) $x['nombre']]; }
    $r = Db::row("SELECT COUNT(*) n, SUM(retenu) ok, SUM(CASE WHEN modele <> '' THEN 1 ELSE 0 END) ia, SUM(jetons_lus) lus, SUM(jetons_ecrits) ecrits FROM panel_cam_releve WHERE bac_id = ? AND le >= ?", [$bac, $du]);
    $a = Db::row("SELECT COUNT(*) n, SUM(CASE WHEN reponse = 'four' THEN 1 ELSE 0 END) four, SUM(CASE WHEN reponse = 'non' THEN 1 ELSE 0 END) non, SUM(CASE WHEN fin = 'silence' THEN 1 ELSE 0 END) muettes FROM panel_cam_alerte WHERE bac_id = ? AND sorte = 'cuisson' AND le >= ?", [$bac, $du]);
    return ['justesse' => camJustesse($co), 'photos' => (int) $r['n'], 'comptees' => (int) $r['ok'], 'lecturesIa' => (int) $r['ia'], 'jetonsLus' => (int) $r['lus'], 'jetonsEcrits' => (int) $r['ecrits'],
        'alertes' => (int) $a['n'], 'four' => (int) $a['four'], 'non' => (int) $a['non'], 'muettes' => (int) $a['muettes']];
}

function camCamera(int $id): ?array { return $id > 0 ? Db::row('SELECT * FROM panel_cam_camera WHERE id = ?', [$id]) : null; }

/** La photo de réglage : l'image entière, au siège seulement, effacée après 24 heures. */
function camPoserReglage(int $cam, GdImage $im, int $ts): void
{
    $o = camRecadre($im, ['x' => 0.0, 'y' => 0.0, 'l' => 1.0, 'h' => 1.0]);
    if (@file_put_contents(camDossier('reglage') . '/' . $cam . '.jpg', camJpeg($o, 88)) === false) { return; }
    Db::exec('UPDATE panel_cam_camera SET reglage_le = ?, reglage_jusqua = NULL WHERE id = ?', [camDate($ts), $cam]);
}

/** Une photo envoyée par l'écran (data-URL) → image GD, ou null. */
function camDataUrl(mixed $s): ?GdImage
{
    if (!is_string($s) || strlen($s) > CAM_OCTETS_MAX * 1.4 || !preg_match('#^data:image/(jpeg|png|webp);base64,#', $s, $m)) { return null; }
    $b = base64_decode(substr($s, strlen($m[0])), true);
    return $b === false ? null : camImage($b);
}

/** Le catalogue : [pid => nom], pour choisir et pour l'IA. */
function camCatalogue(): array
{
    $o = [];
    foreach ((array) (gpCatalogue()['produits'] ?? []) as $pid => $x) { if (($x['nom'] ?? '') !== '') { $o[(int) $pid] = (string) $x['nom']; } }
    asort($o, SORT_NATURAL | SORT_FLAG_CASE);
    return $o;
}

/** Un bac envoyé par l'écran du siège, vérifié : [colonnes, erreur]. */
function camBacVerifie(array $p, array $cat): array
{
    $nom = trim((string) ($p['nom'] ?? '')); $pid = (int) ($p['produit'] ?? 0); $z = camZone($p['zone'] ?? null);
    if (!isset($cat[$pid])) { return [null, 'choisissez un produit du catalogue']; }
    if ($nom === '') { $nom = $cat[$pid]; }
    if ($z === null) { return [null, '« ' . $nom . ' » : dessinez la zone du bac sur la photo']; }
    $au = [];
    foreach ((array) ($p['autres'] ?? []) as $x) {
        $i = (int) ($x['id'] ?? 0); $n = $x['pieces'] ?? null;
        if (!isset($cat[$i]) || $i === $pid || isset($au[$i])) { return [null, '« ' . $nom . ' » : un autre produit est inconnu ou en double']; }
        if (!is_numeric($n) || $n <= 0 || $n > 100) { return [null, '« ' . $nom . ' » : combien de pièces par vente (1 à 100) ?']; }
        $au[$i] = ['id' => $i, 'nom' => $cat[$i], 'pieces' => round((float) $n, 2)];
    }
    $de = gpHeure($p['de'] ?? '06:00'); $a = gpHeure($p['a'] ?? '19:00');
    if ($de === null || $a === null || $de >= $a) { return [null, '« ' . $nom . ' » : des heures valables, le début avant la fin']; }
    return [['nom' => mb_substr($nom, 0, 80), 'produit_id' => $pid, 'produit_nom' => mb_substr($cat[$pid], 0, 190), 'autres' => json_encode(array_values($au), JSON_UNESCAPED_UNICODE), 'zone' => json_encode($z),
        'de' => gpHhmm($de), 'a' => gpHhmm($a), 'actif' => empty($p['actif']) ? 0 : 1, 'alertes' => empty($p['alertes']) ? 0 : 1], null];
}

/**
 * PUT /comptoir-camera/cameras/{id}/bacs {bacs: […]} — le mappage d'une caméra. Tout est vérifié avant d'écrire. Un bac absent
 * de la liste est éteint, jamais effacé : son historique reste. Changer de produit ou de zone remet le comptage à zéro.
 */
function wr_cam_bacs(array $c, array $p): array
{
    $cat = camCatalogue(); $V = []; $pids = [];
    if ($cat === []) { return camMal('le catalogue de TF Buddy ne se lit pas : réessayez', 503); }
    if (!is_array($p['bacs'] ?? null) || count($p['bacs']) > 12) { return camMal('douze bacs au plus par caméra'); }
    foreach ($p['bacs'] as $x) {
        [$v, $err] = camBacVerifie((array) $x, $cat);
        if ($err !== null) { return camMal($err, 422); }
        $id = (int) ($x['id'] ?? 0);
        if ($id > 0 && (($b = camBac($id)) === null || $b['camera_id'] !== (int) $c['id'])) { return camMal('bac introuvable', 404); }
        // Un produit vendu depuis deux bacs : ses ventes seraient déduites deux fois.
        if ($v['actif']) { foreach (array_merge([$v['produit_id']], array_column(json_decode($v['autres'], true), 'id')) as $i) { if (isset($pids[$i])) { return camMal('« ' . $cat[$i] . ' » est dans deux bacs : ses ventes compteraient deux fois', 422); } $pids[$i] = true; } }
        $V[] = [$id, $v];
    }
    foreach (Db::rows('SELECT * FROM panel_cam_bac WHERE shop_id = ? AND camera_id <> ? AND actif = 1', [$c['shop_id'], $c['id']]) as $b) {
        foreach (array_keys(camProduits(camBacLu($b))) as $i) { if (isset($pids[$i])) { return camMal('« ' . $cat[$i] . ' » est déjà suivi par une autre caméra du magasin', 422); } }
    }
    $vus = [];
    foreach ($V as [$id, $v]) {
        if ($id > 0) {
            $b = camBac($id); $neuf = $b['produit_id'] !== $v['produit_id'] || json_encode($b['zone']) !== $v['zone'];
            Db::exec('UPDATE panel_cam_bac SET ' . implode(', ', array_map(static fn ($k) => $k . ' = ?', array_keys($v))) . ($neuf ? ', etat = NULL, empreinte = NULL, lu_le = NULL, version = version + 1' : '') . ' WHERE id = ?', [...array_values($v), $id]);
        } else {
            $v += ['camera_id' => $c['id'], 'shop_id' => $c['shop_id'], 'cree_le' => camDate(camMaintenant())];
            Db::exec('INSERT INTO panel_cam_bac (' . implode(',', array_keys($v)) . ') VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')', array_values($v));
            $id = (int) Db::pdo()->lastInsertId();
        }
        $vus[] = $id;
    }
    Db::exec('UPDATE panel_cam_bac SET actif = 0 WHERE camera_id = ?' . ($vus !== [] ? ' AND id NOT IN (' . implode(',', $vus) . ')' : ''), [$c['id']]);
    camJournal('mappage de la caméra « ' . $c['nom'] . ' » (magasin ' . $c['shop_id'] . ') : ' . count($vus) . ' bac(s)');
    return ['ok' => true, 'bacs' => $vus];
}

function camJournal(string $m): void { if (function_exists('journalAdd')) { try { journalAdd('comptoir', 'comptoir', null, $m); } catch (Throwable $e) { /* le journal ne bloque pas */ } } }

/** Les écritures du siège. */
function wr_cam_siege(string $method, string $reste, array $p): array
{
    $ts = camMaintenant();
    if ($method === 'POST' && $reste === 'cameras') {
        $shop = (int) ($p['shop'] ?? 0); $nom = trim((string) ($p['nom'] ?? ''));
        if ($shop <= 0 || $nom === '' || mb_strlen($nom) > 80) { return camMal('le magasin et le nom de la caméra'); }
        if (function_exists('accesMagasins') && accesMagasins() !== [] && !isset(accesMagasins()[(string) $shop])) { return camMal('magasin inconnu'); }
        Db::exec('INSERT INTO panel_cam_camera (shop_id, nom, cree_le) VALUES (?,?,?)', [$shop, $nom, camDate($ts)]);
        $id = (int) Db::pdo()->lastInsertId(); camJournal('caméra « ' . $nom . ' » ajoutée au magasin ' . $shop);
        return ['ok' => true, 'id' => $id];
    }
    if ($method === 'PUT' && $reste === 'reglages') {
        $m = trim((string) ($p['modele'] ?? ''));
        if ($m !== '' && !preg_match('/^claude-[a-z0-9.-]{3,50}$/', $m)) { return camMal('modèle inconnu'); }
        Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['camReglages', json_encode(['regles' => camRegles($p['regles'] ?? null), 'modele' => $m], JSON_UNESCAPED_UNICODE)]);
        return ['ok' => true];
    }
    if (preg_match('#^cameras/(\d+)(?:/(jeton|photo-reglage|proposer|bacs))?$#', $reste, $m)) {
        $c = camCamera((int) $m[1]); $a = $m[2] ?? '';
        if ($c === null) { return camMal('caméra introuvable', 404); }
        if ($method === 'PUT' && $a === '') {
            $nom = trim((string) ($p['nom'] ?? $c['nom']));
            if ($nom === '' || mb_strlen($nom) > 80) { return camMal('le nom de la caméra'); }
            Db::exec('UPDATE panel_cam_camera SET nom = ?, actif = ? WHERE id = ?', [$nom, array_key_exists('actif', $p) ? (empty($p['actif']) ? 0 : 1) : (int) $c['actif'], $c['id']]);
            return ['ok' => true];
        }
        if ($method === 'PUT' && $a === 'bacs') { return wr_cam_bacs($c, $p); }
        if ($method === 'POST' && $a === 'jeton') {
            // Montré une fois ; seule son empreinte est gardée. En faire un nouveau coupe l'ancien.
            $j = bin2hex(random_bytes(32));
            Db::exec('UPDATE panel_cam_camera SET jeton_hash = ? WHERE id = ?', [hash('sha256', $j), $c['id']]); camJournal('nouveau jeton pour la caméra « ' . $c['nom'] . ' »');
            return ['ok' => true, 'jeton' => $j];
        }
        if ($method === 'POST' && $a === 'photo-reglage') {
            if (!isset($p['photo'])) { Db::exec('UPDATE panel_cam_camera SET reglage_jusqua = ? WHERE id = ?', [camDate($ts + 1800), $c['id']]); return ['ok' => true, 'attendue' => true]; }
            $im = camDataUrl($p['photo']);
            if ($im === null) { return camMal('photo illisible : JPEG, PNG ou WebP, 12 Mo au plus', 422); }
            camPoserReglage((int) $c['id'], $im, $ts);
            return ['ok' => true];
        }
        if ($method === 'POST' && $a === 'proposer') {
            $f = camDossier('reglage') . '/' . (int) $c['id'] . '.jpg';
            if (!is_file($f)) { return camMal('prenez d’abord une photo de réglage', 409); }
            $cat = camCatalogue(); if ($cat === []) { return camMal('le catalogue de TF Buddy ne se lit pas : réessayez', 503); }
            @set_time_limit(120);
            $r = camProposer((string) file_get_contents($f), $cat, camReglages()['modele']);
            return $r['bacs'] === null ? camMal('L’IA n’a pas répondu : ' . $r['erreur'], 502) : ['ok' => true, 'bacs' => $r['bacs']];
        }
    }
    if (preg_match('#^bacs/(\d+)/essai$#', $reste, $m)) {
        $b = camBac((int) $m[1]);
        if ($b === null) { return camMal('bac introuvable', 404); }
        if ($method === 'POST') {
            // La photo envoyée est celle du bac ; sans photo, la zone du bac sur la photo de réglage.
            if (isset($p['photo'])) { $im = camDataUrl($p['photo']); }
            else { $f = camDossier('reglage') . '/' . $b['camera_id'] . '.jpg'; $im = is_file($f) ? camImage((string) file_get_contents($f)) : null; if ($im !== null) { $im = camRecadre($im, $b['zone']); } }
            if ($im === null) { return camMal('aucune photo à lire : prenez une photo de réglage ou envoyez-en une', 422); }
            $j = camJpeg(camRecadre($im, ['x' => 0.0, 'y' => 0.0, 'l' => 1.0, 'h' => 1.0]));
            @set_time_limit(120);
            $r = camCompter($j, $b['produit_nom'], camExemples($b['produit_id'], $b['id']), camReglages()['modele']);
            if ($r['lecture'] === null) { return camMal('L’IA n’a pas répondu : ' . $r['erreur'], 502); }
            [$ok, $refus] = camRetenu($r['lecture']);
            return ['ok' => true, 'lecture' => $r['lecture'], 'retenu' => $ok, 'refus' => $refus, 'modele' => $r['modele'], 'jetonsLus' => (int) ($r['usage']['input_tokens'] ?? 0), 'jetonsEcrits' => (int) ($r['usage']['output_tokens'] ?? 0)];
        }
    }
    return camMal('route inconnue', 404);
}

/** Le siège, revérifié : ces réglages ne sont jamais à un magasin. */
function camSiege(): bool
{
    $id = function_exists('accesIdentite') ? accesIdentite() : null;
    return $id === null ? !function_exists('accesMode') || accesMode() === 'ouvert' : ($id['role'] ?? '') === 'siege';
}

/** Une image du dossier privé : sort le fichier, puis s'arrête. */
function camSortir(?string $f): never
{
    if ($f === null || !is_file($f)) { http_response_code(404); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => 'photo introuvable']); exit; }
    header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($f)); header('Cache-Control: private, no-store'); header('X-Content-Type-Options: nosniff');
    readfile($f); exit;
}

/* ── Les routes ─────────────────────────────────────────────────────────────── */

function camRoute(string $method, string $path): ?array
{
    if (str_starts_with($path, '/dashboard/comptoir/')) {
        camTables(); $r = substr($path, strlen('/dashboard/comptoir/'));
        if ($method === 'GET') {
            $shop = (int) ($_GET['shop'] ?? 0);
            if ($shop <= 0) { return camMal('shop manquant'); }
            if ($r === 'etat') { return ep_cam_etat($shop); }
            if ($r === 'stock') { return ep_cam_stock($shop); }
            if ($r === 'photo') {
                $x = Db::row('SELECT photo FROM panel_cam_releve WHERE id = ? AND shop_id = ? AND photo IS NOT NULL', [(int) ($_GET['releve'] ?? 0), $shop]);
                camSortir($x === null ? null : camReleveFichier($x));
            }
        }
        if ($method === 'POST') { return $r === 'stock' ? wr_cam_stock(body()) : wr_cam_magasin($r, body()); }
        return camMal('route inconnue', 404);
    }
    if (str_starts_with($path, '/comptoir-camera/')) {
        $r = substr($path, strlen('/comptoir-camera/'));
        if ($method === 'GET' && $r === 'cron') { return ep_cam_cron(); }
        if (!camSiege()) { return camMal('Ces réglages sont ceux du siège.', 403); }
        camTables();
        if ($method === 'GET') {
            if ($r === 'reglages') { return ep_cam_reglages(); }
            if ($r === 'produits') { $o = []; foreach (camCatalogue() as $id => $nom) { $o[] = ['id' => $id, 'nom' => $nom]; } return ['produits' => $o]; }
            if (preg_match('#^cameras/(\d+)/photo-reglage$#', $r, $m)) { camSortir(camDossier('reglage') . '/' . (int) $m[1] . '.jpg'); }
            if ($r === 'bibliotheque') { return ep_cam_biblio(); }
            if (preg_match('#^bibliotheque/(\d+)$#', $r, $m)) { return ep_cam_biblio_produit((int) $m[1]); }
            if (preg_match('#^exemples/(\d+)/photo$#', $r, $m)) { $x = Db::row('SELECT photo FROM panel_cam_exemple WHERE id = ?', [(int) $m[1]]); camSortir($x === null ? null : camExempleFichier($x)); }
            if (preg_match('#^lectures/(\d+)/photo$#', $r, $m)) { $x = Db::row('SELECT photo FROM panel_cam_releve WHERE id = ?', [(int) $m[1]]); camSortir($x === null ? null : camReleveFichier($x)); }
            return camMal('route inconnue', 404);
        }
        return wr_cam_biblio($method, $r, body()) ?? wr_cam_siege($method, $r, body());
    }
    return null;
}
