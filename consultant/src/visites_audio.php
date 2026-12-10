<?php
declare(strict_types=1);

/**
 * Le rapport automatique des visites — l'accord et l'audio reçu (10/12/2026, lot 3, Task 1 ; conception
 * docs/superpowers/specs/2026-12-09-visites-types-controles-rapport-design.md §5.3, préfixe `va`).
 *
 * Ne vaut que pour une visite dont le type a `rapportAuto`, figé dans la visite à sa création (`con_visite.rapport_auto`,
 * visites.php, wr_visites_post). Sans accord, rien ne s'enregistre et la visite se fait comme avant.
 *
 *   - L'ACCORD : `POST /visites/{id}/accord` {par} pose `enreg_accord_le` et `enreg_accord_par` ; rejoué, la première
 *     heure (et le premier nom) restent.
 *   - Les TRANCHES : `POST /visites/{id}/audio?segment=&index=`, le son en corps brut (audio/webm, ogg ou mp4), 5 Mo au plus.
 *     Rangée sous `<segment>-<index sur 5 chiffres>.<ext>` dans le dossier de la visite ; une tranche déjà reçue (la tablette
 *     rejoue après une coupure) répond 200 sans rien réécrire. Un segment est une session d'enregistrement : ses tranches ne
 *     se lisent que bout à bout (sans en-tête WebM, une tranche seule ne se lit pas).
 *   - La FIN : `POST /visites/{id}/audio/fin` {segments: {s1: 63}} — combien de tranches chaque segment doit avoir.
 *   - Le FICHIER (repli de la visio) : `POST /visites/{id}/audio/fichier`, multipart `fichier`, rangé en segment `f1`, index 0.
 *
 * Le dossier : `/var/lib/consulant_bo/prive/visites-audio/<visite>/` (hors web, hors livraison, créé par shared/bin/deploy.sh),
 * ou le réglage `visitesAudioDossier` (bancs). L'audio n'y reste pas après usage : effacé dès la transcription faite, au plus
 * tard après `visitesAudioJours` (tâches suivantes du lot).
 *
 * Table `con_visite_transcription` (ensureVisitesAudio) : une ligne par visite, l'état de l'enregistrement et de sa
 * transcription. Banc : php consultant/bin/tests_visites_rapport_auto.php.
 */

/** Le dossier de l'audio, sans le réglage `visitesAudioDossier`. */
const VA_DOSSIER = '/var/lib/consulant_bo/prive/visites-audio';
/** Une tranche pèse 5 Mo au plus (une minute d'Opus en pèse moins d'un). */
const VA_TRANCHE_MAX = 5 * 1048576;
/** Les sortes de son d'une tranche, et leur extension. */
const VA_TRANCHE_TYPES = ['audio/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mp4' => 'mp4'];
/** L'état d'un enregistrement et de sa transcription. */
const VA_STATUTS = ['enregistrement', 'a_transcrire', 'transcrite', 'brouillon', 'echec'];
/** Les extensions des sortes de son connues d'un fichier déposé (une autre sorte audio/* prend celle de son nom). */
const VA_FICHIER_EXT = ['audio/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/opus' => 'opus', 'audio/mp4' => 'mp4', 'video/mp4' => 'mp4',
    'audio/mpeg' => 'mp3', 'audio/mp3' => 'mp3', 'audio/x-m4a' => 'm4a', 'audio/m4a' => 'm4a', 'audio/aac' => 'aac',
    'audio/wav' => 'wav', 'audio/x-wav' => 'wav', 'audio/wave' => 'wav', 'audio/flac' => 'flac', 'audio/x-flac' => 'flac',
    'audio/3gpp' => '3gp', 'audio/amr' => 'amr'];

/* --- schéma ------------------------------------------------------------------ */

function ensureVisitesAudio(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    Db::exec('CREATE TABLE IF NOT EXISTS con_visite_transcription (
        visite_id INT PRIMARY KEY,
        statut VARCHAR(16) NOT NULL DEFAULT \'enregistrement\',
        segments_attendus TEXT NULL,
        derniere_tranche_le DATETIME NULL,
        texte MEDIUMTEXT NULL,
        segments MEDIUMTEXT NULL,
        locuteurs TEXT NULL,
        langue VARCHAR(8) NULL,
        duree_s INT NULL,
        cout_usd DECIMAL(8,3) NULL,
        modele VARCHAR(40) NULL,
        brouillon MEDIUMTEXT NULL,
        essais INT NOT NULL DEFAULT 0,
        erreur VARCHAR(500) NULL,
        audio_efface_le DATETIME NULL,
        cree_le DATETIME NOT NULL,
        maj_le DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

/** La visite (con_visite et ses colonnes du cadre) et la table des transcriptions, prêtes. */
function vaSchema(): void
{
    ensureVisites();
    if (function_exists('ensureVisitesCadre')) { ensureVisitesCadre(); }
    ensureVisitesAudio();
}

/* --- le dossier ---------------------------------------------------------------- */

/** La racine des dossiers d'audio : le réglage `visitesAudioDossier`, sinon VA_DOSSIER. */
function vaRacine(): string
{
    $d = setting('visitesAudioDossier', null);
    return is_string($d) && trim($d) !== '' ? rtrim(trim($d), '/') : VA_DOSSIER;
}

/** Le dossier d'une visite, sans le créer. */
function vaChemin(int $visite): string
{
    return vaRacine() . '/' . $visite;
}

/** Le dossier d'une visite, créé au besoin, fermé aux autres (0700). */
function vaDossier(int $visite): string
{
    $d = vaChemin($visite);
    if (!is_dir($d)) { @mkdir($d, 0700, true); }
    @chmod($d, 0700);
    return $d;
}

/** Un nom de segment : lettres minuscules et chiffres, 16 au plus (il entre dans un nom de fichier). */
function vaSegmentValide(string $s): bool
{
    return preg_match('/^[a-z0-9]{1,16}\z/', $s) === 1;
}

/** Les tranches reçues d'une visite (ses fichiers `<segment>-<index>.<ext>`), sans créer le dossier. */
function vaTranches(int $visite): int
{
    $d = vaChemin($visite);
    if (!is_dir($d)) { return 0; }
    return count(array_filter(scandir($d) ?: [], static fn (string $f): bool => preg_match('/^[a-z0-9]{1,16}-\d{5}\.[a-z0-9]{1,5}\z/', $f) === 1));
}

/* --- la ligne de transcription ------------------------------------------------- */

function vaTranscription(int $visite): ?array
{
    return Db::row('SELECT * FROM con_visite_transcription WHERE visite_id = ?', [$visite]);
}

/** Écrit des colonnes de la ligne d'une visite, créée au besoin (statut `enregistrement` par défaut). */
function vaMaj(int $visite, array $champs): void
{
    $now = date('Y-m-d H:i:s');
    $champs['maj_le'] = $now;
    if (vaTranscription($visite) === null) {
        $c = array_merge(['visite_id' => $visite, 'statut' => 'enregistrement', 'cree_le' => $now], $champs);
        try {
            Db::exec('INSERT INTO con_visite_transcription (' . implode(', ', array_keys($c)) . ') VALUES (' . implode(', ', array_fill(0, count($c), '?')) . ')', array_values($c));
            return;
        } catch (Throwable $e) { /* une autre tranche l'a créée entre-temps : on la met à jour */ }
    }
    Db::exec('UPDATE con_visite_transcription SET ' . implode(', ', array_map(static fn (string $k): string => $k . ' = ?', array_keys($champs))) . ' WHERE visite_id = ?',
        [...array_values($champs), $visite]);
}

/** Ce que la ligne d'une visite dit de l'enregistrement (viVisiteLigne) : l'accord, l'état, les tranches reçues. */
function vaEnreg(array $v): array
{
    $le = ($v['enreg_accord_le'] ?? null) ?: null;
    $out = ['accordLe' => $le, 'accordPar' => ($v['enreg_accord_par'] ?? null) ?: null, 'statut' => null, 'tranches' => 0];
    if (empty($v['rapport_auto']) || $le === null) { return $out; }
    try { $out['statut'] = vaTranscription((int) $v['id'])['statut'] ?? null; } catch (Throwable $e) { /* table pas encore créée : rien de reçu */ }
    $out['tranches'] = vaTranches((int) $v['id']);
    return $out;
}

/** Le refus d'un envoi d'audio, sinon null : 404 visite inconnue, 409 sans accord (ou sans rapport automatique). */
function vaRefus(?array $v): ?array
{
    if ($v === null) { http_response_code(404); return ['error' => 'visite inconnue']; }
    if (empty($v['rapport_auto']) || empty($v['enreg_accord_le'])) { http_response_code(409); return ['error' => 'Pas d’accord d’enregistrement pour cette visite']; }
    return null;
}

/* --- les routes ----------------------------------------------------------------- */

/** POST /visites/{id}/accord {par} — l'accord d'enregistrement ; rejoué, la première heure reste. */
function wr_visites_accord(string $id): array
{
    vaSchema();
    $v = viVisiteParId($id);
    if ($v === null) { http_response_code(404); return ['error' => 'visite inconnue']; }
    if (empty($v['rapport_auto'])) { http_response_code(422); return ['error' => 'Cette visite n’a pas de rapport automatique']; }
    $par = mb_substr(trim((string) (body()['par'] ?? '')), 0, 120);
    if ($par === '') { http_response_code(422); return ['error' => 'Qui donne l’accord ?']; }
    $now = date('Y-m-d H:i:s');
    // La première heure gagne, même entre deux envois simultanés : la condition est dans l'écriture.
    $pose = Db::exec('UPDATE con_visite SET enreg_accord_le = ?, enreg_accord_par = ?, maj_le = ? WHERE id = ? AND enreg_accord_le IS NULL',
        [$now, $par, $now, (int) $v['id']]) > 0;
    if ($pose) {
        journalAdd($par, 'Visite', null, 'Visite ' . (int) $v['id'] . ' : accord d’enregistrement donné par ' . $par);
    }
    return ['ok' => true, 'deja' => !$pose, 'visite' => viVisiteLigne(Db::row('SELECT * FROM con_visite WHERE id = ?', [(int) $v['id']]))];
}

/**
 * POST /visites/{id}/audio?segment=&index= — une tranche, en corps brut. `$corps` et `$type` : ceux de la requête
 * (php://input, Content-Type), ou donnés par le banc.
 */
function wr_visites_audio_post(string $id, ?string $corps = null, ?string $type = null): array
{
    vaSchema();
    $v = viVisiteParId($id);
    if (($refus = vaRefus($v)) !== null) { return $refus; }
    $segment = (string) ($_GET['segment'] ?? '');
    $index = (string) ($_GET['index'] ?? '');
    if (!vaSegmentValide($segment)) { http_response_code(422); return ['error' => 'segment illisible (a-z et 0-9, 16 au plus)']; }
    if (preg_match('/^\d{1,5}\z/', $index) !== 1) { http_response_code(422); return ['error' => 'index illisible (0 à 99999)']; }
    $trop = ['error' => 'tranche trop lourde : ' . (VA_TRANCHE_MAX / 1048576) . ' Mo au plus'];
    if ($corps === null) {
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > VA_TRANCHE_MAX) { http_response_code(413); return $trop; }
        $corps = (string) file_get_contents('php://input', false, null, 0, VA_TRANCHE_MAX + 1);
    }
    if (strlen($corps) > VA_TRANCHE_MAX) { http_response_code(413); return $trop; }
    $mime = strtolower(trim(explode(';', (string) ($type ?? $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''))[0]));
    $ext = VA_TRANCHE_TYPES[$mime] ?? null;
    if ($ext === null) { http_response_code(415); return ['error' => 'sorte de son refusée (audio/webm, audio/ogg ou audio/mp4)']; }
    if ($corps === '') { http_response_code(422); return ['error' => 'tranche vide']; }
    $vid = (int) $v['id'];
    $nom = sprintf('%s-%05d', $segment, (int) $index);
    $dossier = vaDossier($vid);
    // Déjà reçue (la tablette rejoue après une coupure) : 200, rien de réécrit, rien de compté deux fois.
    $deja = glob($dossier . '/' . $nom . '.*') ?: [];
    if ($deja !== []) { return ['ok' => true, 'deja' => true, 'fichier' => basename($deja[0])]; }
    // Écrite à côté puis renommée : une tranche coupée en route ne laisse jamais un fichier à moitié sous son nom.
    $cible = $dossier . '/' . $nom . '.' . $ext;
    $tmp = $dossier . '/.' . $nom . '.' . bin2hex(random_bytes(4)) . '.part';
    if (@file_put_contents($tmp, $corps) !== strlen($corps) || !@chmod($tmp, 0600) || !@rename($tmp, $cible)) {
        @unlink($tmp);
        http_response_code(500); return ['error' => 'le serveur n’a pas pu garder la tranche'];
    }
    // Une transcription déjà faite n'est pas remise en attente par une tranche en retard.
    $t = vaTranscription($vid);
    $champs = ['derniere_tranche_le' => date('Y-m-d H:i:s')];
    if (!in_array($t['statut'] ?? null, ['transcrite', 'brouillon'], true)) { $champs['statut'] = 'enregistrement'; }
    vaMaj($vid, $champs);
    return ['ok' => true, 'fichier' => basename($cible), 'octets' => strlen($corps)];
}

/** POST /visites/{id}/audio/fin {segments: {s1: 63, s2: 6}} — combien de tranches chaque segment doit avoir. */
function wr_visites_audio_fin(string $id): array
{
    vaSchema();
    $v = viVisiteParId($id);
    if (($refus = vaRefus($v)) !== null) { return $refus; }
    $s = body()['segments'] ?? null;
    if (!is_array($s) || $s === [] || count($s) > 100) { http_response_code(422); return ['error' => 'segments requis : {segment: nombre de tranches}']; }
    $attendus = [];
    foreach ($s as $seg => $n) {
        $ok = is_int($n) || (is_string($n) && ctype_digit($n));
        if (!vaSegmentValide((string) $seg) || !$ok || (int) $n < 0 || (int) $n > 100000) { http_response_code(422); return ['error' => 'segment illisible : ' . mb_substr((string) $seg, 0, 20)]; }
        $attendus[(string) $seg] = (int) $n;
    }
    vaMaj((int) $v['id'], ['segments_attendus' => json_encode($attendus)]);
    return ['ok' => true, 'segments' => $attendus];
}

/** La sorte de son d'un fichier déposé : celle que le fichier dit (finfo), ou, s'il ne dit rien, celle de l'envoi. */
function vaMimeFichier(string $chemin, string $declare): string
{
    $lu = '';
    if (function_exists('finfo_open') && ($fi = finfo_open(FILEINFO_MIME_TYPE)) !== false) { $lu = strtolower((string) finfo_file($fi, $chemin)); finfo_close($fi); }
    $declare = strtolower(trim(explode(';', $declare)[0]));
    return $lu !== '' && $lu !== 'application/octet-stream' ? $lu : $declare;
}

/** Un son accepté en fichier : audio/*, ou video/mp4 (l'export d'un outil de visio). */
function vaMimeAccepte(string $mime): bool
{
    return str_starts_with($mime, 'audio/') || $mime === 'video/mp4';
}

/**
 * Range un fichier déposé en segment `f1`, index 0 (il remplace un dépôt précédent), et met la visite à transcrire.
 * `$televerse` : le chemin vient d'un envoi HTTP (move_uploaded_file), sinon il est copié. Rend {fichier, octets}, null si
 * le serveur n'a pas pu l'écrire.
 */
function vaGarderFichier(int $visite, string $chemin, string $mime, string $nom, bool $televerse): ?array
{
    $ext = VA_FICHIER_EXT[$mime] ?? null;
    if ($ext === null) {
        $e = strtolower((string) pathinfo($nom, PATHINFO_EXTENSION));
        $ext = preg_match('/^[a-z0-9]{1,5}\z/', $e) === 1 ? $e : 'audio';
    }
    $dossier = vaDossier($visite);
    $cible = $dossier . '/f1-00000.' . $ext;
    $ok = $televerse ? @move_uploaded_file($chemin, $cible) : @copy($chemin, $cible);
    if (!$ok) { return null; }
    @chmod($cible, 0600);
    foreach (glob($dossier . '/f1-00000.*') ?: [] as $ancien) { if ($ancien !== $cible) { @unlink($ancien); } }
    vaMaj($visite, ['statut' => 'a_transcrire', 'derniere_tranche_le' => date('Y-m-d H:i:s')]);
    return ['fichier' => basename($cible), 'octets' => (int) filesize($cible)];
}

/** POST /visites/{id}/audio/fichier (multipart `fichier`) — le repli de la visio : un fichier audio exporté. */
function wr_visites_audio_fichier(string $id): array
{
    vaSchema();
    $v = viVisiteParId($id);
    if (($refus = vaRefus($v)) !== null) { return $refus; }
    $max = function_exists('docMaxOctets') ? docMaxOctets() : VA_TRANCHE_MAX;
    $trop = ['error' => 'fichier trop lourd : ' . round($max / 1048576) . ' Mo au plus'];
    $f = $_FILES['fichier'] ?? null;
    if (!is_array($f) || is_array($f['name'] ?? null)) {
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && $_POST === [] && $_FILES === []) { http_response_code(413); return $trop; }
        http_response_code(422); return ['error' => 'aucun fichier reçu'];
    }
    $err = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE); $tmp = (string) ($f['tmp_name'] ?? ''); $octets = (int) ($f['size'] ?? 0);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || ($err === UPLOAD_ERR_OK && $octets > $max)) { http_response_code(413); return $trop; }
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) { http_response_code(422); return ['error' => 'envoi interrompu, réessayez']; }
    $mime = vaMimeFichier($tmp, (string) ($f['type'] ?? ''));
    if (!vaMimeAccepte($mime)) { http_response_code(415); return ['error' => 'sorte de fichier refusée (' . ($mime ?: 'inconnue') . ') : un son, ou une vidéo mp4']; }
    $g = vaGarderFichier((int) $v['id'], $tmp, $mime, (string) ($f['name'] ?? ''), true);
    if ($g === null) { http_response_code(500); return ['error' => 'le serveur n’a pas pu garder le fichier']; }
    return ['ok' => true] + $g;
}
