<?php
declare(strict_types=1);

/**
 * La bibliothèque de photos des produits (28/12/2026 ; Sam : « rajouter pour chaque produit la bibliothèque d'entraînement des
 * photos »). Par produit, pour tout le réseau : des photos de bacs dont le nombre exact et le visuel sont connus.
 *
 * L'IA en ligne ne s'entraîne pas : elle reçoit des exemples. Les photos servent donc à deux choses :
 *   - MONTRÉES : jointes à chaque lecture du produit, quatre au plus, celles du même bac d'abord (camExemples) ;
 *   - TÉMOINS (les autres) : l'IA les compte sans les avoir vues, et son nombre est comparé au vrai (camEssayer).
 *
 * Elles viennent de la caméra (une lecture corrigée), de la photo de réglage, d'un fichier, ou du comptage de contrôle d'un
 * magasin : celles-là attendent la validation du siège, un magasin n'écrit pas pour le réseau. Elles ne partent pas après 30
 * jours, contrairement aux photos de tous les jours ; une lecture où une personne était reconnaissable n'a pas de photo.
 */

const CAM_EXEMPLES = 4;              // photos jointes à une lecture, au plus
const CAM_BIBLIO_MAX = 200;          // photos par produit

function camBiblioDdl(): string
{
    return 'CREATE TABLE IF NOT EXISTS panel_cam_exemple (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, produit_id INT NOT NULL, bac_id INT NULL, shop_id INT NULL, source VARCHAR(10) NOT NULL,'
        . "nombre INT NOT NULL, visuel VARCHAR(10) NOT NULL DEFAULT 'conforme', raison VARCHAR(20) NOT NULL DEFAULT '', valide TINYINT NOT NULL DEFAULT 1, montree TINYINT NOT NULL DEFAULT 0, photo VARCHAR(80) NOT NULL,"
        . 'empreinte CHAR(40) NOT NULL, ia_nombre INT NULL, ia_visuel VARCHAR(10) NULL, ia_le DATETIME NULL, cree_le DATETIME NOT NULL, UNIQUE KEY u_ex (produit_id, empreinte), KEY k_ex_produit (produit_id, valide)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
}

function camExempleFichier(array $x): ?string
{
    if (!preg_match('#^\d+/[a-f0-9]{40}\.jpg$#', (string) $x['photo'])) { return null; }
    $f = camDossier('bibliotheque') . '/' . $x['photo'];
    return is_file($f) ? $f : null;
}

/** Les exemples d'une lecture : ['bin', 'nombre', 'visuel', 'raison']. `$sauf` : la photo qu'on est en train de vérifier. */
function camExemples(int $produit, int $bac = 0, int $sauf = 0): array
{
    $o = [];
    foreach (Db::rows('SELECT * FROM panel_cam_exemple WHERE produit_id = ? AND valide = 1 AND montree = 1 AND id <> ? ORDER BY CASE WHEN bac_id = ? THEN 0 ELSE 1 END, id DESC LIMIT ' . CAM_EXEMPLES, [$produit, $sauf, $bac]) as $x) {
        $f = camExempleFichier($x);
        if ($f !== null) { $o[] = ['bin' => (string) file_get_contents($f), 'nombre' => (int) $x['nombre'], 'visuel' => $x['visuel'], 'raison' => $x['raison']]; }
    }
    return $o;
}

/** Le visuel saisi : [visuel, raison], ou null. « à revoir » demande une raison. */
function camVisuelSaisi(array $p): ?array
{
    $v = (string) ($p['visuel'] ?? 'conforme'); $r = (string) ($p['raison'] ?? '');
    if ($v === 'conforme') { return ['conforme', '']; }
    return $v === 'a_revoir' && isset(CAM_RAISONS[$r]) ? [$v, $r] : null;
}

/** Range une photo dans la bibliothèque. Rend ['ok', 'id'] ou une erreur ; la même photo n'y entre qu'une fois. */
function camRanger(int $produit, string $jpeg, int $nombre, string $visuel, string $raison, string $source, ?array $bac, bool $valide, bool $montree): array
{
    $e = sha1($jpeg);
    if (Db::row('SELECT id FROM panel_cam_exemple WHERE produit_id = ? AND empreinte = ?', [$produit, $e]) !== null) { return camMal('cette photo est déjà dans la bibliothèque', 409); }
    if ((int) Db::row('SELECT COUNT(*) n FROM panel_cam_exemple WHERE produit_id = ?', [$produit])['n'] >= CAM_BIBLIO_MAX) { return camMal(CAM_BIBLIO_MAX . ' photos au plus par produit : retirez-en d’abord', 409); }
    camDossier('bibliotheque/' . $produit); $n = $produit . '/' . $e . '.jpg';
    if (@file_put_contents(camDossier('bibliotheque') . '/' . $n, $jpeg) !== strlen($jpeg)) { return camMal('photo non enregistrée', 500); }
    Db::exec('INSERT INTO panel_cam_exemple (produit_id, bac_id, shop_id, source, nombre, visuel, raison, valide, montree, photo, empreinte, cree_le) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$produit, $bac['id'] ?? null, $bac['shop_id'] ?? null, $source, $nombre, $visuel, $raison, (int) $valide, (int) $montree, $n, $e, camDate(camMaintenant())]);
    return ['ok' => true, 'id' => (int) Db::pdo()->lastInsertId()];
}

/** Le comptage de contrôle d'un magasin : sa photo et son nombre, à valider au siège. Sans photo, rien. */
function camRangerControle(array $b, int $nombre, int $ts): bool
{
    // Un nombre repris n'a pas de photo à lui : le bac n'a pas bougé depuis la dernière gardée.
    $r = Db::row('SELECT photo, visuel, raison FROM panel_cam_releve WHERE bac_id = ? AND retenu = 1 AND repris = 0 AND le >= ? ORDER BY id DESC LIMIT 1', [$b['id'], camDate($ts - CAM_RELIRE - CAM_PAS)]);
    $f = $r === null ? null : camReleveFichier($r);
    return $f !== null && !empty(camRanger($b['produit_id'], (string) file_get_contents($f), $nombre, $r['visuel'] === 'a_revoir' ? 'a_revoir' : 'conforme', (string) $r['raison'], 'controle', $b, false, false)['ok']);
}

function camReleveFichier(array $r): ?string
{
    $f = preg_match('#^\d{4}-\d{2}-\d{2}/[\w-]+\.jpg$#', (string) ($r['photo'] ?? '')) ? camDossier('photos') . '/' . $r['photo'] : null;
    return $f !== null && is_file($f) ? $f : null;
}

/** GET /comptoir-camera/bibliotheque — chaque produit qui a des photos : combien, et la justesse sur les témoins. */
function ep_cam_biblio(): array
{
    $o = [];
    foreach (Db::rows('SELECT produit_id, valide, montree, nombre, ia_nombre FROM panel_cam_exemple') as $x) {
        $p = &$o[(int) $x['produit_id']]; $p ??= ['photos' => 0, 'aValider' => 0, 'montrees' => 0, 'couples' => []];
        if ((int) $x['valide'] !== 1) { $p['aValider']++; unset($p); continue; }
        $p['photos']++; $p['montrees'] += (int) $x['montree'];
        if ((int) $x['montree'] === 0 && $x['ia_nombre'] !== null) { $p['couples'][] = [(int) $x['ia_nombre'], (int) $x['nombre']]; }
        unset($p);
    }
    $L = [];
    foreach ($o as $id => $p) { $L[] = ['id' => $id, 'photos' => $p['photos'], 'aValider' => $p['aValider'], 'montrees' => $p['montrees'], 'justesse' => camJustesse($p['couples'])]; }
    return ['produits' => $L, 'raisons' => CAM_RAISONS, 'parLecture' => CAM_EXEMPLES];
}

/** GET /comptoir-camera/bibliotheque/{produit} — ses photos, et les dernières lectures de la caméra à y ajouter. */
function ep_cam_biblio_produit(int $produit): array
{
    $P = array_map(static fn ($x) => ['id' => (int) $x['id'], 'nombre' => (int) $x['nombre'], 'visuel' => $x['visuel'], 'raison' => $x['raison'], 'valide' => (int) $x['valide'] === 1, 'montree' => (int) $x['montree'] === 1, 'source' => $x['source'],
        'shop' => $x['shop_id'] === null ? null : (int) $x['shop_id'], 'le' => $x['cree_le'], 'ia' => $x['ia_nombre'] === null ? null : (int) $x['ia_nombre'], 'iaVisuel' => $x['ia_visuel']],
        Db::rows('SELECT * FROM panel_cam_exemple WHERE produit_id = ? ORDER BY valide, id DESC', [$produit]));
    $R = array_map(static fn ($x) => ['id' => (int) $x['id'], 'shop' => (int) $x['shop_id'], 'le' => $x['le'], 'nombre' => $x['quantite'] === null ? null : (int) $x['quantite'], 'visuel' => $x['visuel'] === 'a_revoir' ? 'a_revoir' : 'conforme', 'raison' => $x['raison']],
        Db::rows('SELECT r.id, r.shop_id, r.le, r.quantite, r.visuel, r.raison FROM panel_cam_releve r JOIN panel_cam_bac b ON b.id = r.bac_id WHERE b.produit_id = ? AND r.photo IS NOT NULL ORDER BY r.id DESC LIMIT 24', [$produit]));
    return ['produit' => $produit, 'photos' => $P, 'lectures' => $R];
}

/** Les écritures de la bibliothèque (siège) ; null : pas une route d'ici. */
function wr_cam_biblio(string $method, string $reste, array $p): ?array
{
    if ($method === 'POST' && preg_match('#^bibliotheque/(\d+)$#', $reste, $m)) {
        $pid = (int) $m[1]; $cat = camCatalogue();
        if (!isset($cat[$pid])) { return $cat === [] ? camMal('le catalogue de TF Buddy ne se lit pas : réessayez', 503) : camMal('produit inconnu', 404); }
        $n = camNombre($p['nombre'] ?? null); $v = camVisuelSaisi($p);
        if ($n === null) { return camMal('combien de pièces sur la photo (0 à 500) ?', 422); }
        if ($v === null) { return camMal('« à revoir » : dites pourquoi', 422); }
        $bac = null; $source = 'envoi';
        if (isset($p['photo'])) {
            $im = camDataUrl($p['photo']);
            if ($im === null) { return camMal('photo illisible : JPEG, PNG ou WebP, 12 Mo au plus', 422); }
            // Réenregistrée : la photo perd ses données cachées (lieu, appareil).
            $j = camJpeg(camRecadre($im, ['x' => 0.0, 'y' => 0.0, 'l' => 1.0, 'h' => 1.0]));
        } elseif (isset($p['lecture'])) {
            $r = Db::row('SELECT * FROM panel_cam_releve WHERE id = ?', [(int) $p['lecture']]); $bac = $r === null ? null : camBac((int) $r['bac_id']);
            $f = $r === null ? null : camReleveFichier($r);
            if ($f === null || $bac === null || $bac['produit_id'] !== $pid) { return camMal('photo introuvable', 404); }
            $j = (string) file_get_contents($f); $source = 'camera';
        } else {
            $bac = camBac((int) ($p['bac'] ?? 0)); $f = $bac === null ? '' : camDossier('reglage') . '/' . $bac['camera_id'] . '.jpg';
            if ($bac === null || $bac['produit_id'] !== $pid) { return camMal('bac introuvable', 404); }
            $im = is_file($f) ? camImage((string) file_get_contents($f)) : null;
            if ($im === null) { return camMal('prenez d’abord une photo de réglage', 409); }
            $j = camJpeg(camRecadre($im, $bac['zone'])); $source = 'reglage';
        }
        return camRanger($pid, $j, $n, $v[0], $v[1], $source, $bac, true, !empty($p['montree']));
    }
    if (!preg_match('#^exemples/(\d+)(/essai)?$#', $reste, $m)) { return null; }
    $x = Db::row('SELECT * FROM panel_cam_exemple WHERE id = ?', [(int) $m[1]]);
    if ($x === null) { return camMal('photo introuvable', 404); }
    if ($method === 'POST' && isset($m[2])) { return camEssayer($x); }
    if (isset($m[2])) { return null; }
    if ($method === 'PUT') {
        $n = camNombre($p['nombre'] ?? $x['nombre']); $v = camVisuelSaisi($p + ['visuel' => $x['visuel'], 'raison' => $x['raison']]);
        if ($n === null) { return camMal('un nombre de pièces entre 0 et 500', 422); }
        if ($v === null) { return camMal('« à revoir » : dites pourquoi', 422); }
        $montree = array_key_exists('montree', $p) ? !empty($p['montree']) : (int) $x['montree'] === 1;
        Db::exec('UPDATE panel_cam_exemple SET nombre = ?, visuel = ?, raison = ?, montree = ?, valide = 1 WHERE id = ?', [$n, $v[0], $v[1], (int) $montree, $x['id']]);
        return ['ok' => true];
    }
    if ($method === 'DELETE') {
        $f = camExempleFichier($x); if ($f !== null) { @unlink($f); }
        Db::exec('DELETE FROM panel_cam_exemple WHERE id = ?', [$x['id']]);
        return ['ok' => true];
    }
    return null;
}

/** L'IA compte une photo de la bibliothèque, avec les exemples du produit mais jamais avec elle-même. */
function camEssayer(array $x): array
{
    $f = camExempleFichier($x); $nom = camCatalogue()[(int) $x['produit_id']] ?? null;
    if ($f === null) { return camMal('photo introuvable', 404); }
    if ($nom === null) { return camMal('le catalogue de TF Buddy ne se lit pas : réessayez', 503); }
    @set_time_limit(120);
    $r = camCompter((string) file_get_contents($f), $nom, camExemples((int) $x['produit_id'], (int) $x['bac_id'], (int) $x['id']), camReglages()['modele']);
    if ($r['lecture'] === null) { return camMal('L’IA n’a pas répondu : ' . $r['erreur'], 502); }
    $l = $r['lecture'];
    Db::exec('UPDATE panel_cam_exemple SET ia_nombre = ?, ia_visuel = ?, ia_le = ? WHERE id = ?', [$l['quantite'], $l['visuel'], camDate(camMaintenant()), $x['id']]);
    return ['ok' => true, 'ia' => $l['quantite'], 'iaVisuel' => $l['visuel'], 'nombre' => (int) $x['nombre'], 'note' => $l['note'], 'retenu' => camRetenu($l)[0]];
}
