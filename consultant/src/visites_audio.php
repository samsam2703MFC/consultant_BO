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
 *   - Le FICHIER (repli de la visio) : `POST /visites/{id}/audio/fichier?depot=&index=&total=`, en morceaux de 5 Mo au plus
 *     (corps brut, le navigateur découpe le fichier), rangés en segment `f1`, index 0 à total − 1 ; à transcrire quand tous
 *     les morceaux sont là. Un autre `depot` remplace le fichier déposé avant lui.
 *
 * Le dossier : `/var/lib/consulant_bo/prive/visites-audio/<visite>/` (hors web, hors livraison, créé par shared/bin/deploy.sh),
 * ou le réglage `visitesAudioDossier` (bancs). L'audio n'y reste pas après usage : effacé dès la transcription faite, au plus
 * tard après `visitesAudioJours` (7 jours) ; le dossier d'une visite effacée part avec elle.
 *
 *   - La TRANSCRIPTION (Task 2) : l'horloge `GET /visites/audio/cron?jeton=` (bin/visites_audio_cron.sh, toutes les 5
 *     minutes) prend **une** visite prête par passage (vaPrete : terminée avec tous ses segments, ou dernière tranche il y a
 *     plus de 2 h, ou un fichier déposé, la visite finie), envoie chaque segment, tranches mises bout à bout, à ElevenLabs Scribe
 *     (shared/src/elevenlabs.php), garde le texte et les segments par locuteur (`s1:speaker_0`), puis efface le dossier.
 *     Deux échecs : statut `echec`, journalisé ; l'audio attend la purge.
 *   - Le BROUILLON (Task 3) : dans le même passage, la plus ancienne visite `transcrite` (vaABrouillonner) part à l'IA
 *     (shared/src/anthropic.php, sorties structurées) avec la transcription numérotée, le bilan de la checklist, le dossier
 *     de la visite et les plans ouverts (vaBrouillonDemande), rédigé dans la langue du magasin (suLangue). Ce qu'elle rend
 *     (vaBrouillonAppliquer) : chaque champ de suRapportContenu proposé, écrit dans le rapport s'il est vide, à côté s'il
 *     est rempli (jamais écrasé) — clé `brouillon` de `con_visite.rapport` ; les plans en `propose`, décochés ; les rôles
 *     des voix dans `con_visite_transcription.brouillon`. Deux échecs : statut `echec`, journalisé.
 *
 * Table `con_visite_transcription` (ensureVisitesAudio) : une ligne par visite, l'état de l'enregistrement et de sa
 * transcription. Banc : php consultant/bin/tests_visites_rapport_auto.php.
 */

// La transcription par ElevenLabs Scribe (le client partagé, la clé par erpCle).
require_once __DIR__ . '/../../shared/src/elevenlabs.php';
// Le brouillon par l'IA (le client partagé ; l'API le charge déjà, un banc peut avoir sa doublure de la classe).
if (!class_exists('Anthropic', false)) { require_once __DIR__ . '/../../shared/src/anthropic.php'; }

/** Le dossier de l'audio, sans le réglage `visitesAudioDossier`. */
const VA_DOSSIER = '/var/lib/consulant_bo/prive/visites-audio';
/** Une tranche pèse 5 Mo au plus (une minute d'Opus en pèse moins d'un). */
const VA_TRANCHE_MAX = 5 * 1048576;
/** La taille maximale par défaut d'un fichier déposé, en Mo (réglage `visitesAudioFichierMo`). */
const VA_FICHIER_MO = 1024;
/** Les sortes de son d'une tranche, et leur extension. */
const VA_TRANCHE_TYPES = ['audio/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mp4' => 'mp4'];
/** L'état d'un enregistrement et de sa transcription. */
const VA_STATUTS = ['enregistrement', 'a_transcrire', 'transcrite', 'brouillon', 'echec'];
/** Les segments `f<n>` sont réservés au fichier déposé (`f1`) : une tranche n'en prend jamais le nom. */
const VA_SEGMENT_FICHIER = '/^f\d+\z/';
/** La sorte de son envoyée à Scribe, d'après l'extension du fichier gardé. */
const VA_EXT_MIME = ['webm' => 'audio/webm', 'ogg' => 'audio/ogg', 'opus' => 'audio/ogg', 'mp4' => 'audio/mp4', 'mp3' => 'audio/mpeg',
    'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'wav' => 'audio/wav', 'flac' => 'audio/flac', '3gp' => 'audio/3gpp', 'amr' => 'audio/amr',
    'aiff' => 'audio/aiff', 'wma' => 'audio/x-ms-wma', 'caf' => 'audio/x-caf', 'mka' => 'audio/x-matroska', '3g2' => 'audio/3gpp2',
    'awb' => 'audio/amr-wb', 'au' => 'audio/basic'];
/** Un fichier d'audio gardé : `<segment>-<index sur 5 chiffres>.<ext>`. */
const VA_FICHIER_NOM = '/^([a-z0-9]{1,16})-(\d{5})\.([a-z0-9]{1,5})\z/';
/** Le prix de Scribe : 0,40 $ par heure d'audio. */
const VA_PRIX_HEURE_USD = 0.40;
/** Sans fin reçue, une visite qui ne tourne plus (terminée, annulée…) est prête 2 h après sa dernière tranche. */
const VA_PRETE_SANS_FIN_S = 2 * 3600;
/** Une visite encore en cours, 12 h après sa dernière tranche : une pause de midi ne coupe rien, une visite jamais close passe. */
const VA_PRETE_EN_COURS_S = 12 * 3600;
/** Deux échecs de transcription : la visite passe en `echec` (l'envoi du rapport se débloque). Le brouillon a les siens. */
const VA_ESSAIS_MAX = 2;
/** Les champs du rapport que l'IA propose (ceux de suRapportContenu), dans l'ordre de l'écran. */
const VA_BROUILLON_CHAMPS = ['phrase', 'positif', 'sentiment', 'execution', 'clients', 'causes', 'diagnostic', 'reco'];
/** Les champs de texte et leur longueur (celles de wr_suivi_rapport). */
const VA_BROUILLON_TEXTES = ['phrase' => 600, 'positif' => 2000, 'diagnostic' => 4000, 'reco' => 4000];
/** Qui parle : le rôle que l'IA donne à chaque voix de la transcription. */
const VA_ROLES_VOIX = ['consultant', 'franchise', 'equipe', 'inconnu'];
/** L'auteur des plans proposés par l'IA (`con_visite_action.cree_par`, et l'événement). */
const VA_IA_PAR = 'IA (enregistrement)';
/** La réponse de l'IA : 8000 jetons au plus, 180 s d'attente. */
const VA_IA_JETONS = 8000;
const VA_IA_DELAI_S = 180;
/** Les langues du rapport (SU_LANGUES), nommées pour la consigne. */
const VA_LANGUES_NOM = ['fr' => 'français', 'nl' => 'néerlandais', 'en' => 'anglais', 'de' => 'allemand'];

/**
 * Les extensions des sortes de son connues d'un fichier déposé, variantes des navigateurs et des systèmes comprises
 * (11/12/2026 : `audio/x-aac`, `audio/aiff`… partaient en `.audio`, annoncés `audio/webm` à Scribe). Une autre sorte
 * `audio/*` prend l'extension tirée de son nom (vaFichierExt) et part à Scribe sans sorte annoncée.
 */
const VA_FICHIER_EXT = ['audio/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/opus' => 'opus', 'audio/mp4' => 'mp4', 'video/mp4' => 'mp4',
    'audio/mpeg' => 'mp3', 'audio/mp3' => 'mp3', 'audio/mpeg3' => 'mp3', 'audio/x-mpeg-3' => 'mp3', 'audio/x-mp3' => 'mp3', 'audio/mpg' => 'mp3',
    'audio/x-m4a' => 'm4a', 'audio/m4a' => 'm4a', 'audio/x-mp4' => 'm4a',
    'audio/aac' => 'aac', 'audio/x-aac' => 'aac', 'audio/aacp' => 'aac', 'audio/x-hx-aac-adts' => 'aac', 'audio/vnd.dlna.adts' => 'aac',
    'audio/wav' => 'wav', 'audio/x-wav' => 'wav', 'audio/wave' => 'wav', 'audio/vnd.wave' => 'wav', 'audio/x-pn-wav' => 'wav',
    'audio/flac' => 'flac', 'audio/x-flac' => 'flac', 'audio/aiff' => 'aiff', 'audio/x-aiff' => 'aiff',
    'audio/3gpp' => '3gp', 'audio/3gpp2' => '3g2', 'audio/amr' => 'amr', 'audio/amr-wb' => 'awb',
    'audio/x-ms-wma' => 'wma', 'audio/x-caf' => 'caf', 'audio/x-matroska' => 'mka', 'audio/basic' => 'au'];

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

/** Les fichiers d'audio d'une visite (`<segment>-<index>.<ext>`, triés), sans créer le dossier. */
function vaFichiers(int $visite): array
{
    $d = vaChemin($visite);
    if (!is_dir($d)) { return []; }
    $f = array_values(array_filter(scandir($d) ?: [], static fn (string $f): bool => preg_match(VA_FICHIER_NOM, $f) === 1));
    sort($f, SORT_STRING);
    return $f;
}

/** Les tranches reçues d'une visite (ses fichiers `<segment>-<index>.<ext>`), sans créer le dossier. */
function vaTranches(int $visite): int
{
    return count(vaFichiers($visite));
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
        // Au nom de l'utilisateur du cockpit (`qui`, comme les autres écritures de la visite) ; le franchisé dans le texte.
        journalAdd(viQui(body() + ['qui' => ((string) ($v['consultant_nom'] ?? '')) ?: 'Consultant']), 'Visite', null,
            'Visite ' . (int) $v['id'] . ' : accord d’enregistrement donné par ' . $par);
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
    if (preg_match(VA_SEGMENT_FICHIER, $segment) === 1) { http_response_code(422); return ['error' => 'segment réservé au fichier déposé (f1, f2…)']; }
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
    // La transcription est faite, ou l'audio déjà effacé : une tranche en retard n'est plus gardée (l'audio ne reste pas
    // sur le serveur après usage) ; 200, pour que la tablette la retire de sa file.
    $t = vaTranscription($vid);
    if ($t !== null && (in_array($t['statut'], ['transcrite', 'brouillon'], true) || !empty($t['audio_efface_le']))) {
        return ['ok' => true, 'ignoree' => true, 'raison' => 'transcription faite : l’audio n’est plus gardé'];
    }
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
    // La première tranche crée la ligne en `enregistrement` ; une tranche en retard ne change jamais le statut (« à
    // transcrire » d'un fichier déposé, « echec » après deux essais).
    vaMaj($vid, ['derniere_tranche_le' => date('Y-m-d H:i:s')]);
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
    // Une tablette ne parle que de ses segments : ceux qu'elle envoie prennent son compte, les autres restent attendus —
    // le fichier déposé (`f1`) et les segments d'une autre tablette sur la même visite (Sam, 12/12/2026 : la fin de la
    // seconde faisait oublier ceux de la première).
    $avant = json_decode((string) (vaTranscription((int) $v['id'])['segments_attendus'] ?? ''), true);
    vaMaj((int) $v['id'], ['segments_attendus' => json_encode(array_merge(is_array($avant) ? $avant : [], $attendus))]);
    return ['ok' => true, 'segments' => $attendus];
}

/** L'extension d'un fichier déposé d'après sa sorte (VA_FICHIER_EXT, ou tirée du nom d'une sorte audio/* inconnue). */
function vaFichierExt(string $mime): string
{
    if (isset(VA_FICHIER_EXT[$mime])) { return VA_FICHIER_EXT[$mime]; }
    // audio/x-nouveau-son → « nouve » : lettres et chiffres du nom, sans « x- », 5 au plus (VA_FICHIER_NOM).
    $nom = preg_replace('/[^a-z0-9]/', '', (string) preg_replace('/^x-/', '', (string) substr($mime, strpos($mime, '/') + 1)));
    return substr((string) $nom, 0, 5) ?: 'audio';
}

/** Un son accepté en fichier : audio/*, ou video/mp4 (l'export d'un outil de visio). */
function vaMimeAccepte(string $mime): bool
{
    return str_starts_with($mime, 'audio/') || $mime === 'video/mp4';
}

/** Le dépôt en cours d'une visite (le fichier `.depot` de son dossier : « <depot> <total> »), sinon null. */
function vaDepot(string $dossier): ?array
{
    $x = @file_get_contents($dossier . '/.depot');
    return is_string($x) && preg_match('/^([a-z0-9]{1,16}) (\d{1,5})\z/', trim($x), $m) === 1 ? ['depot' => $m[1], 'total' => (int) $m[2]] : null;
}

/** Les index des morceaux du fichier déposé (`f1-<index>.<ext>`) présents dans le dossier. */
function vaMorceaux(int $visite): array
{
    $out = [];
    foreach (vaFichiers($visite) as $f) { if (preg_match(VA_FICHIER_NOM, $f, $m) === 1 && $m[1] === 'f1') { $out[(int) $m[2]] = true; } }
    return array_keys($out);
}

/**
 * POST /visites/{id}/audio/fichier?depot=&index=&total= — un morceau du fichier déposé (le repli de la visio : un export
 * de Meet, Teams, Zoom… de 30 à plusieurs centaines de Mo). Le navigateur le découpe en morceaux de 5 Mo au plus
 * (Blob.slice) envoyés l'un après l'autre en corps brut (`Content-Type` audio/* ou video/mp4). Mêmes règles qu'une tranche :
 * 5 Mo au plus, un morceau déjà reçu répond 200 sans rien réécrire, 409 sans accord. Rangés en segment `f1`, index 0 à
 * total − 1 (`f1-<index>.<ext>`) : la transcription les met bout à bout comme les tranches d'un segment. Quand les `total`
 * morceaux sont là, la visite passe `a_transcrire`. `depot` (a-z, 0-9, 16 au plus, tiré au sort par l'écran) nomme le
 * dépôt : un autre `depot` remplace le fichier déposé avant lui (ses morceaux effacés, la visite plus à transcrire tant
 * que le nouveau n'est pas complet). `$corps` et `$type` : ceux de la requête, ou donnés par le banc.
 */
function wr_visites_audio_fichier(string $id, ?string $corps = null, ?string $type = null): array
{
    vaSchema();
    $v = viVisiteParId($id);
    if (($refus = vaRefus($v)) !== null) { return $refus; }
    $depot = (string) ($_GET['depot'] ?? ''); $index = (string) ($_GET['index'] ?? ''); $total = (string) ($_GET['total'] ?? '');
    if (preg_match('/^[a-z0-9]{1,16}\z/', $depot) !== 1) { http_response_code(422); return ['error' => 'dépôt illisible (a-z et 0-9, 16 au plus)']; }
    if (preg_match('/^\d{1,5}\z/', $total) !== 1 || (int) $total < 1) { http_response_code(422); return ['error' => 'total illisible (1 à 99999 morceaux)']; }
    if (preg_match('/^\d{1,5}\z/', $index) !== 1 || (int) $index >= (int) $total) { http_response_code(422); return ['error' => 'index illisible (0 à total − 1)']; }
    $i = (int) $index; $n = (int) $total;
    // La taille maximale d'un fichier déposé (Sam, 11/12/2026) : réglage `visitesAudioFichierMo`, 1 Go par défaut ; le total
    // annoncé suffit (chaque morceau fait 5 Mo au plus, un total changé en cours de dépôt est refusé), rien n'est lu ni écrit.
    $maxMo = max(1, (int) setting('visitesAudioFichierMo', VA_FICHIER_MO));
    if ($n * VA_TRANCHE_MAX > $maxMo * 1048576) {
        http_response_code(413);
        return ['error' => 'fichier trop lourd : ' . ($maxMo % 1024 === 0 ? ($maxMo / 1024) . ' Go' : $maxMo . ' Mo') . ' au plus'];
    }
    $trop = ['error' => 'morceau trop lourd : ' . (VA_TRANCHE_MAX / 1048576) . ' Mo au plus'];
    if ($corps === null) {
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > VA_TRANCHE_MAX) { http_response_code(413); return $trop; }
        $corps = (string) file_get_contents('php://input', false, null, 0, VA_TRANCHE_MAX + 1);
    }
    if (strlen($corps) > VA_TRANCHE_MAX) { http_response_code(413); return $trop; }
    $mime = strtolower(trim(explode(';', (string) ($type ?? $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''))[0]));
    if (!vaMimeAccepte($mime)) { http_response_code(415); return ['error' => 'sorte de fichier refusée (' . ($mime ?: 'inconnue') . ') : un son, ou une vidéo mp4']; }
    if ($corps === '') { http_response_code(422); return ['error' => 'morceau vide']; }
    $ext = vaFichierExt($mime);
    $vid = (int) $v['id'];
    // Deux dépôts en même temps sur la même visite (deux onglets, deux personnes) : un verrou par visite, le temps de lire
    // et d'écrire le dépôt en cours, pour que l'un ne lise pas le .depot pendant que l'autre le remplace.
    $verrou = @fopen(sys_get_temp_dir() . '/cockpit-visite-depot-' . $vid . '.lock', 'c');
    if ($verrou !== false) { @flock($verrou, LOCK_EX); }
    try {
        return vaDeposerMorceau($vid, $depot, $i, $n, $corps, $ext);
    } finally {
        if ($verrou !== false) { @flock($verrou, LOCK_UN); @fclose($verrou); }
    }
}

/**
 * Le morceau `$i` sur `$n` du dépôt `$depot` de la visite `$vid` (route wr_visites_audio_fichier, sous son verrou). Un
 * nouveau dépôt remplace le fichier précédent ; un morceau d'un dépôt remplacé est refusé (409 `remplace`) au lieu
 * d'effacer à son tour celui qui l'a remplacé (Sam, 11/12/2026 : deux dépôts en même temps s'effaçaient l'un l'autre).
 */
function vaDeposerMorceau(int $vid, string $depot, int $i, int $n, string $corps, string $ext): array
{
    $dossier = vaChemin($vid);
    $courant = vaDepot($dossier);
    if ($courant !== null && $courant['depot'] === $depot && $courant['total'] !== $n) {
        http_response_code(422); return ['error' => 'total changé en cours de dépôt (' . $courant['total'] . ' morceaux annoncés)'];
    }
    if ($courant === null || $courant['depot'] !== $depot) {
        $t = vaTranscription($vid);
        // Un morceau en retard d'un dépôt déjà transcrit (son dossier effacé) : 200, rien de gardé.
        if ($i > 0 && $t !== null && (in_array($t['statut'], ['transcrite', 'brouillon'], true) || !empty($t['audio_efface_le']))) {
            return ['ok' => true, 'ignoree' => true, 'raison' => 'transcription faite : l’audio n’est plus gardé'];
        }
        // Un morceau suivant d'un dépôt qu'un autre a remplacé (l'écran envoie les morceaux dans l'ordre : un dépôt commence
        // par le morceau 0) : refusé, le dépôt en cours reste.
        if ($i > 0 && $courant !== null) {
            http_response_code(409);
            return ['error' => 'Un autre fichier a été déposé pour cette visite pendant l’envoi : celui-ci n’est pas gardé.', 'remplace' => true];
        }
        // Un nouveau dépôt : l'ancien fichier déposé part, la visite n'est plus à transcrire tant que celui-ci n'est pas complet.
        $dossier = vaDossier($vid);
        foreach (glob($dossier . '/f1-*') ?: [] as $f) { @unlink($f); }
        if (@file_put_contents($dossier . '/.depot', $depot . ' ' . $n) === false) { http_response_code(500); return ['error' => 'le serveur n’a pas pu garder le fichier']; }
        @chmod($dossier . '/.depot', 0600);
        $attendus = json_decode((string) ($t['segments_attendus'] ?? ''), true);
        vaMaj($vid, ['statut' => 'enregistrement', 'audio_efface_le' => null, 'segments_attendus' => json_encode(['f1' => $n] + (is_array($attendus) ? $attendus : []))]);
    }
    $nom = sprintf('f1-%05d', $i);
    $deja = glob($dossier . '/' . $nom . '.*') ?: [];
    if ($deja !== []) {
        $out = ['ok' => true, 'deja' => true, 'fichier' => basename($deja[0])];
    } else {
        $cible = $dossier . '/' . $nom . '.' . $ext;
        $tmp = $dossier . '/.' . $nom . '.' . bin2hex(random_bytes(4)) . '.part';
        if (@file_put_contents($tmp, $corps) !== strlen($corps) || !@chmod($tmp, 0600) || !@rename($tmp, $cible)) {
            @unlink($tmp);
            http_response_code(500); return ['error' => 'le serveur n’a pas pu garder le morceau'];
        }
        vaMaj($vid, ['derniere_tranche_le' => date('Y-m-d H:i:s')]);
        $out = ['ok' => true, 'fichier' => basename($cible), 'octets' => strlen($corps)];
    }
    $recus = count(array_filter(vaMorceaux($vid), static fn (int $k): bool => $k < $n));
    $complet = $recus === $n;
    // Le dernier morceau : un nouvel audio à transcrire ; l'effacement et les essais d'un audio précédent ne valent plus pour lui.
    if ($complet && (vaTranscription($vid)['statut'] ?? null) === 'enregistrement') {
        vaMaj($vid, ['statut' => 'a_transcrire', 'derniere_tranche_le' => date('Y-m-d H:i:s'), 'audio_efface_le' => null, 'essais' => 0, 'erreur' => null]);
    }
    return $out + ['recus' => $recus, 'total' => $n, 'complet' => $complet];
}

/* --- la transcription (Task 2) ---------------------------------------------------- */

/**
 * Les mots-clés d'une visite pour Scribe : le magasin (nom et nom court), son franchisé, qui a donné l'accord, le
 * consultant, les produits de la checklist de la visite (le libellé avant « — » : « Pain blanc »).
 */
function vaMotsCles(array $v): array
{
    $mag = viMagasins()[(string) $v['shop_id']] ?? [];
    $mots = [(string) ($mag['nom'] ?? ''), (string) ($mag['court'] ?? ''), (string) ($mag['fr'] ?? ''),
        (string) ($v['enreg_accord_par'] ?? ''), (string) ($v['consultant_nom'] ?? '')];
    foreach (function_exists('viChecklistVisite') ? viChecklistVisite($v) : [] as $m) {
        if (!is_array($m) || ($m['id'] ?? '') !== 'produit') { continue; }
        foreach ((array) ($m['points'] ?? []) as $p) {
            if (is_array($p) && ($l = trim((string) ($p['libelle'] ?? ''))) !== '') { $mots[] = trim(explode(' — ', $l)[0]); }
        }
    }
    return ElevenLabs::mots($mots);
}

/**
 * Les mots d'un segment réunis par locuteur : les mots consécutifs du même locuteur font un segment {locuteur, debut, fin,
 * texte}, décalé de `$decalage` secondes (la durée des segments d'enregistrement d'avant).
 */
function vaSegmentsParLocuteur(array $mots, float $decalage): array
{
    $out = [];
    foreach ($mots as $m) {
        $loc = (string) ($m['locuteur'] ?? ''); $t = trim((string) ($m['texte'] ?? ''));
        if ($t === '') { continue; }
        $d = (float) ($m['debut'] ?? 0) + $decalage; $f = (float) ($m['fin'] ?? 0) + $decalage;
        $n = count($out) - 1;
        if ($n >= 0 && $out[$n]['locuteur'] === $loc) { $out[$n]['texte'] .= ' ' . $t; $out[$n]['fin'] = max($out[$n]['fin'], $f); continue; }
        $out[] = ['locuteur' => $loc, 'debut' => $d, 'fin' => $f, 'texte' => $t];
    }
    return $out;
}

/**
 * Une visite est prête à transcrire quand : un fichier a été déposé (`a_transcrire`), la visite n'étant plus en cours (en
 * cours : 12 h après le dépôt, comme ci-dessous) ; ou elle est terminée et chaque
 * segment attendu (`/audio/fin`) a ses tranches et chaque segment reçu a sa fin (deux tablettes : celle qui enregistre encore
 * fait attendre) ; ou la fin n'est jamais arrivée : dernière tranche de plus de 2 h pour
 * une visite qui ne tourne plus (terminée, annulée…), de plus de 12 h pour une visite encore `en_cours` (une pause
 * d'enregistrement ne coupe pas la visite, une visite que personne ne clôt est transcrite quand même).
 * `$t` : la ligne de transcription, avec `visite_statut` (le statut de la visite) ; `$fichiers` : vaFichiers.
 */
function vaPrete(array $t, array $fichiers, int $maintenant): bool
{
    if ($fichiers === [] || !empty($t['audio_efface_le'])) { return false; }
    $statut = (string) ($t['statut'] ?? '');
    $enCours = ($t['visite_statut'] ?? '') === 'en_cours';
    if ($statut === 'a_transcrire') {
        // Un fichier déposé en pleine visite attend sa fin (revue finale) : un brouillon écrit avant « terminer » serait
        // repassé par les champs vides de la tablette. Une visite que personne ne clôt passe quand même, 12 h après le dépôt.
        if (!$enCours) { return true; }
        $depot = ($t['derniere_tranche_le'] ?? null) ?: (($t['maj_le'] ?? null) ?: null);
        $le = $depot !== null ? strtotime((string) $depot) : false;
        return $le !== false && $maintenant - $le > VA_PRETE_EN_COURS_S;
    }
    if ($statut !== 'enregistrement') { return false; }
    $der = !empty($t['derniere_tranche_le']) ? strtotime((string) $t['derniere_tranche_le']) : false;
    if ($der !== false && $maintenant - $der > ($enCours ? VA_PRETE_EN_COURS_S : VA_PRETE_SANS_FIN_S)) { return true; }
    if (($t['visite_statut'] ?? '') !== 'terminee') { return false; }
    $attendus = json_decode((string) ($t['segments_attendus'] ?? ''), true);
    if (!is_array($attendus) || $attendus === []) { return false; }
    $recues = [];
    foreach ($fichiers as $f) { if (preg_match(VA_FICHIER_NOM, $f, $m) === 1) { $recues[$m[1]] = ($recues[$m[1]] ?? 0) + 1; } }
    foreach ($attendus as $seg => $n) { if (($recues[(string) $seg] ?? 0) < (int) $n) { return false; } }
    // Un segment reçu sans sa fin : une autre tablette enregistre encore (ou n'a pas encore envoyé sa fin) — on l'attend,
    // jusqu'aux 2 h sans tranche ci-dessus (Sam, 12/12/2026).
    foreach (array_keys($recues) as $seg) { if (!array_key_exists((string) $seg, $attendus)) { return false; } }
    return true;
}

/**
 * Les segments reçus d'une visite, dans l'ordre de l'écoute : `f1` (le fichier déposé), puis `s1…`, `s2…` par numéro, puis
 * par la part tirée au sort qui suit le numéro (`s1k2x9` : deux tablettes, ou une tablette qui a perdu son compteur, ouvrent
 * chacune leur `s1` sans se confondre). Un ancien nom sans cette part (`s1`) se range avant les autres de son numéro.
 */
function vaSegments(int $visite): array
{
    $segs = [];
    foreach (vaFichiers($visite) as $f) {
        if (preg_match(VA_FICHIER_NOM, $f, $m) === 1) { $segs[$m[1]][(int) $m[2]] = $f; }
    }
    uksort($segs, static function (string $a, string $b): int {
        $cle = static fn (string $s): array => preg_match('/^([a-z]*?)(\d+)([a-z0-9]*)\z/', $s, $m) === 1
            ? [$m[1] === 'f' ? 0 : 1, (int) $m[2], $m[3], $s] : [1, PHP_INT_MAX, $s, $s];
        return $cle($a) <=> $cle($b);
    });
    foreach ($segs as &$t) { ksort($t); }
    return $segs;
}

/** Efface le dossier d'audio d'une visite (tout ce qu'il contient). Rend vrai s'il n'existe plus. */
function vaEffacer(int $visite): bool
{
    $d = vaChemin($visite);
    if (!is_dir($d)) { return true; }
    foreach (scandir($d) ?: [] as $f) {
        if ($f === '.' || $f === '..') { continue; }
        is_dir($d . '/' . $f) && !is_link($d . '/' . $f) ? @rmdir($d . '/' . $f) : @unlink($d . '/' . $f);
    }
    return @rmdir($d) || !is_dir($d);
}

/**
 * Transcrit une visite : chaque segment, tranches mises bout à bout dans l'ordre, part à Scribe ; ses mots, décalés de la
 * durée des segments d'avant, sont réunis par locuteur (`s1:speaker_0` : deux segments sont deux sessions, leurs
 * locuteurs ne se confondent pas). Écrit texte, segments, locuteurs, langue, durée, modèle et coût, statut `transcrite`,
 * puis efface le dossier (`audio_efface_le`). Un échec compte un essai ; au deuxième, statut `echec`, journalisé, et
 * l'audio attend la purge.
 *
 * L'essai est compté AVANT l'appel à Scribe (jusqu'à 15 minutes, payé) : si la connexion à la base tombe pendant l'appel
 * et que rien ne peut s'écrire après, l'essai est déjà compté, et une visite qui a ses deux essais passe en `echec` au
 * passage suivant sans rappeler Scribe — jamais un appel payé toutes les 5 minutes.
 */
function vaTranscrire(int $visite): array
{
    vaSchema();
    $v = Db::row('SELECT * FROM con_visite WHERE id = ?', [$visite]);
    $t = vaTranscription($visite);
    $avant = (int) ($t['essais'] ?? 0);
    // Ses deux essais déjà comptés (le second n'a pas pu écrire son échec) : l'échec, sans rappeler Scribe.
    if ($avant >= VA_ESSAIS_MAX) {
        $msg = (string) (($t['erreur'] ?? '') ?: 'deux essais sans réponse écrite');
        vaEchec($visite, $v, $avant, $msg);
        return ['ok' => false, 'erreur' => $msg];
    }
    $essais = $avant + 1;
    try { vaMaj($visite, ['essais' => $essais]); }
    catch (Throwable $e) { return ['ok' => false, 'erreur' => 'essai non compté, Scribe pas appelé : ' . mb_substr($e->getMessage(), 0, 300)]; }
    // Un appel à Scribe dure jusqu'à 15 minutes : la connexion MySQL l'attend (sans effet sous SQLite).
    try { Db::exec('SET SESSION wait_timeout = 3600'); } catch (Throwable $e) { /* pas MySQL */ }
    $assembles = [];
    try {
        if ($v === null) { throw new RuntimeException('visite inconnue'); }
        $segs = vaSegments($visite);
        if ($segs === []) { throw new RuntimeException('aucun audio reçu'); }
        $mots = vaMotsCles($v);
        $dossier = vaChemin($visite);
        $textes = []; $segments = []; $locuteurs = []; $langues = []; $decalage = 0.0;
        foreach ($segs as $seg => $tranches) {
            $ext = (string) pathinfo((string) reset($tranches), PATHINFO_EXTENSION);
            // Les tranches d'un segment ne se lisent que bout à bout (sans en-tête WebM, une tranche seule ne se lit pas).
            $fichier = $dossier . '/.' . $seg . '-assemble.' . $ext;
            $assembles[] = $fichier;
            $out = @fopen($fichier, 'wb');
            if ($out === false) { throw new RuntimeException('le serveur n’a pas pu assembler ' . $seg); }
            foreach ($tranches as $f) {
                $in = @fopen($dossier . '/' . $f, 'rb');
                if ($in === false) { fclose($out); throw new RuntimeException('tranche illisible : ' . $f); }
                stream_copy_to_stream($in, $out); fclose($in);
            }
            fclose($out); @chmod($fichier, 0600);
            // Une extension inconnue (une sorte audio/* rare, vaFichierExt) : aucune sorte annoncée, Scribe lit le contenu.
            $r = ElevenLabs::transcrire($fichier, VA_EXT_MIME[$ext] ?? 'application/octet-stream', $mots);
            @unlink($fichier);
            $ms = array_map(static fn (array $m): array => ['locuteur' => $seg . ':' . $m['locuteur']] + $m, $r['mots']);
            foreach (vaSegmentsParLocuteur($ms, $decalage) as $s) {
                $segments[] = $s;
                if (!in_array($s['locuteur'], $locuteurs, true)) { $locuteurs[] = $s['locuteur']; }
            }
            if ($r['texte'] !== '') { $textes[] = $r['texte']; }
            if ($r['langue'] !== '') { $langues[$r['langue']] = ($langues[$r['langue']] ?? 0) + 1; }
            $decalage += (float) $r['duree'];
        }
        arsort($langues);
        vaMaj($visite, ['statut' => 'transcrite', 'texte' => implode("\n\n", $textes),
            'segments' => json_encode($segments, JSON_UNESCAPED_UNICODE), 'locuteurs' => json_encode($locuteurs, JSON_UNESCAPED_UNICODE),
            'langue' => $langues !== [] ? mb_substr((string) array_key_first($langues), 0, 8) : null, 'duree_s' => (int) round($decalage),
            'modele' => ElevenLabs::MODELE, 'cout_usd' => round($decalage / 3600 * VA_PRIX_HEURE_USD, 3), 'essais' => 0, 'erreur' => null]);
        // L'audio ne reste pas après usage. Pas effacé (un fichier qui résiste) : la purge le reprend et pose la date.
        if (vaEffacer($visite)) { vaMaj($visite, ['audio_efface_le' => date('Y-m-d H:i:s')]); }
        return ['ok' => true, 'erreur' => null];
    } catch (Throwable $e) {
        foreach ($assembles as $f) { @unlink($f); }
        $msg = mb_substr($e->getMessage(), 0, 500);
        // La base peut être tombée pendant l'appel : l'essai est déjà compté, l'échec s'écrit s'il le peut.
        try {
            if ($essais >= VA_ESSAIS_MAX) { vaEchec($visite, $v, $essais, $msg); }
            else { vaMaj($visite, ['erreur' => $msg]); }
        } catch (Throwable $e2) { /* rien ne s'écrit : le passage suivant conclura sur l'essai compté */ }
        return ['ok' => false, 'erreur' => $msg];
    }
}

/**
 * L'échec de la transcription (ElevenLabs) ou du brouillon (`$ia`) : statut `echec`, l'erreur gardée, journalisé (l'envoi du
 * rapport se débloque).
 */
function vaEchec(int $visite, ?array $v, int $essais, string $msg, bool $ia = false): void
{
    vaMaj($visite, ['statut' => 'echec', 'essais' => $essais, 'erreur' => mb_substr($msg, 0, 500)]);
    if (function_exists('journalAdd')) {
        $court = $v !== null ? (viMagasins()[(string) $v['shop_id']]['court'] ?? (string) $v['shop_id']) : '';
        journalAdd('Horloge', 'Visite', null, 'Visite ' . $visite . ($court !== '' ? ' (' . $court . ')' : '') . ' : '
            . ($ia ? 'le brouillon a échoué ' . $essais . ' fois (IA)' : 'la transcription a échoué ' . $essais . ' fois (ElevenLabs)')
            . ', pas de brouillon : à rédiger à la main — ' . $msg);
    }
}

/** Les dossiers d'audio rangés sous la racine : visite => chemin (les noms qui ne sont pas un numéro sont laissés). */
function vaDossiersVisites(): array
{
    $r = vaRacine(); $out = [];
    if (!is_dir($r)) { return []; }
    foreach (scandir($r) ?: [] as $f) {
        if (ctype_digit($f) && is_dir($r . '/' . $f) && !is_link($r . '/' . $f)) { $out[(int) $f] = $r . '/' . $f; }
    }
    return $out;
}

/**
 * La purge : efface le dossier d'une visite qui n'existe plus, ou déjà transcrite (une tranche arrivée pendant la
 * transcription), quel que soit son âge, et celui dont le dernier fichier a plus de `visitesAudioJours` jours (7 par
 * défaut) ; pose `audio_efface_le`. Rend le nombre de dossiers effacés.
 */
function vaPurger(int $maintenant): int
{
    vaSchema();
    $jours = (int) setting('visitesAudioJours', 7);
    $limite = $maintenant - max(1, $jours) * 86400;
    $n = 0;
    foreach (vaDossiersVisites() as $id => $d) {
        $existe = Db::row('SELECT id FROM con_visite WHERE id = ?', [$id]) !== null;
        $faite = in_array(vaTranscription($id)['statut'] ?? null, ['transcrite', 'brouillon'], true);
        if ($existe && !$faite) {
            $age = (int) @filemtime($d);
            foreach (scandir($d) ?: [] as $f) { if ($f !== '.' && $f !== '..') { $age = max($age, (int) @filemtime($d . '/' . $f)); } }
            if ($age >= $limite) { continue; }
        }
        if (!vaEffacer($id)) { continue; }
        $n++;
        if (vaTranscription($id) !== null) { vaMaj($id, ['audio_efface_le' => date('Y-m-d H:i:s', $maintenant)]); }
    }
    return $n;
}

/** La visite dont le brouillon est à écrire : la plus ancienne au statut `transcrite` (dernière tranche), sinon null. */
function vaABrouillonner(): ?int
{
    vaSchema();
    $r = Db::row('SELECT t.visite_id FROM con_visite_transcription t JOIN con_visite v ON v.id = t.visite_id
        WHERE t.statut = \'transcrite\' ORDER BY t.derniere_tranche_le, t.visite_id LIMIT 1');
    return $r !== null ? (int) $r['visite_id'] : null;
}

/* --- le brouillon par l'IA (Task 3) -------------------------------------------------- */

/** Les segments par locuteur d'une transcription ({locuteur, debut, fin, texte}), dans l'ordre. */
function vaSegmentsLus(array $t): array
{
    $s = json_decode((string) ($t['segments'] ?? ''), true);
    return is_array($s) ? array_values(array_filter($s, 'is_array')) : [];
}

/** Les voix d'une transcription (`s1:speaker_0`…) : la colonne `locuteurs`, complétée par celles des segments. */
function vaVoix(array $t, array $segments): array
{
    $voix = [];
    $l = json_decode((string) ($t['locuteurs'] ?? ''), true);
    foreach (array_merge(is_array($l) ? array_values($l) : [], array_column($segments, 'locuteur')) as $x) {
        if (is_string($x) && $x !== '' && !in_array($x, $voix, true)) { $voix[] = $x; }
    }
    return $voix;
}

/** Un champ du rapport est-il déjà rempli ? Ni null, ni '', ni [] ; le sentiment : ni null ni 0 (Ruling B). */
function vaRempli(string $champ, mixed $valeur): bool
{
    if ($champ === 'sentiment') { return $valeur !== null && (int) $valeur !== 0; }
    return $valeur !== null && $valeur !== '' && $valeur !== [];
}

/**
 * La valeur proposée d'un champ, contrôlée : un texte non vide (coupé à la longueur de wr_suivi_rapport), un sentiment de
 * 1 à 5, une exécution et des clients parmi les valeurs de la tablette, des causes parmi les clés de viCausesDiag (les
 * autres retirées). Hors de ces valeurs : null, le champ est ignoré (ni écrit, ni proposé).
 */
function vaBrouillonValeur(string $champ, mixed $x): mixed
{
    if (isset(VA_BROUILLON_TEXTES[$champ])) {
        if (!is_string($x) || trim($x) === '') { return null; }
        return mb_substr(trim($x), 0, VA_BROUILLON_TEXTES[$champ]);
    }
    if ($champ === 'sentiment') {
        $n = is_int($x) ? $x : (is_string($x) && ctype_digit($x) ? (int) $x : null);
        return $n !== null && $n >= 1 && $n <= 5 ? $n : null;
    }
    if ($champ === 'execution') { return is_string($x) && $x !== '' && in_array($x, VI_EXECUTION, true) ? $x : null; }
    if ($champ === 'clients') { return is_string($x) && $x !== '' && in_array($x, VI_CLIENTS, true) ? $x : null; }
    if ($champ === 'causes') {
        if (!is_array($x)) { return null; }
        $c = array_values(array_unique(array_filter($x, static fn ($k): bool => is_string($k) && array_key_exists($k, viCausesDiag()))));
        return $c !== [] ? $c : null;
    }
    return null;
}

/** Les passages cités : des numéros de la transcription (0 à n−1), sans doublon, triés, 50 au plus. */
function vaPassages(mixed $x, int $n): array
{
    $out = [];
    foreach (is_array($x) ? $x : [] as $p) {
        $i = is_int($p) ? $p : (is_string($p) && ctype_digit($p) ? (int) $p : -1);
        if ($i >= 0 && $i < $n) { $out[$i] = $i; }
    }
    sort($out);
    return array_slice(array_values($out), 0, 50);
}

/** Une ligne de texte du dossier, sans retour à la ligne (une ligne de la demande = une chose). */
function vaLigne(mixed $x, int $max = 400): string
{
    return mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $x)), 0, $max);
}

/**
 * La demande à l'IA pour le brouillon d'une visite `$v` dont `$t` est la transcription : la consigne (`system`, rédiger
 * dans la langue du magasin, suLangue), le texte (la visite, la transcription numérotée — un passage par ligne,
 * `[n] locuteur mm:ss texte`, n à partir de 0 —, le bilan de la checklist, le dossier de la visite, les plans ouverts du
 * magasin, ce que le consultant a déjà écrit) et le schéma des sorties structurées : `champs` (ceux de
 * suRapportContenu, chacun {valeur, passages}, valeurs fermées de la tablette), `plans` ({titre, detail, priorite,
 * echeanceJours, passages}), `locuteurs` (le rôle de chaque voix de la transcription).
 *
 * @return array{system:string, texte:string, schema:array}
 */
function vaBrouillonDemande(array $v, array $t): array
{
    $shop = (string) $v['shop_id'];
    $langue = suLangue($shop);
    $nomLangue = VA_LANGUES_NOM[$langue] ?? VA_LANGUES_NOM['fr'];
    $segments = vaSegmentsLus($t);
    $voix = vaVoix($t, $segments);
    $mag = viMagasins()[$shop] ?? [];
    $causes = viCausesDiag();

    $l = [];
    $l[] = 'VISITE : ' . suTypeNom((string) (($v['type_code'] ?? '') ?: 'reguliere'), 'fr') . ' du ' . (string) $v['prevu_le']
        . ' — magasin ' . (string) (($mag['nom'] ?? '') ?: $shop) . (($mag['fr'] ?? '') !== '' ? ', franchisé ' . $mag['fr'] : '')
        . ', consultant ' . ((string) ($v['consultant_nom'] ?? '') ?: 'inconnu') . '.';
    $l[] = '';
    $l[] = 'TRANSCRIPTION (un passage par ligne : [numéro] voix mm:ss texte)';
    foreach ($segments as $i => $s) {
        $sec = max(0, (int) floor((float) ($s['debut'] ?? 0)));
        $l[] = sprintf('[%d] %s %02d:%02d %s', $i, (string) ($s['locuteur'] ?? ''), intdiv($sec, 60), $sec % 60, vaLigne($s['texte'] ?? '', 20000));
    }
    if ($segments === []) { $l[] = '(aucun passage)'; }

    $ck = suChecklistBilan($v);
    $l[] = '';
    $l[] = 'BILAN DE LA CHECKLIST : ' . $ck['ok'] . ' / ' . $ck['total'] . ' points conformes, ' . $ck['ko'] . ' non conforme(s), ' . $ck['na'] . ' sans objet.';
    foreach ($ck['ecarts'] as $e) {
        $d = [];
        if ($e['note'] !== null) { $d[] = 'note ' . $e['note'] . '/5'; }
        if ($e['valeur'] !== null) { $d[] = $e['valeur'] . ' %'; }
        if (($e['reponse'] ?? '') !== '') { $d[] = 'réponse : ' . vaLigne($e['reponse']); }
        if (($e['commentaire'] ?? '') !== '' && $e['commentaire'] !== null) { $d[] = vaLigne($e['commentaire']); }
        $l[] = '- ' . vaLigne($e['libelle']) . ' (' . $e['module'] . ')' . ($d !== [] ? ' : ' . implode(' ; ', $d) : '');
    }

    $prep = suPrep($v);
    $l[] = '';
    $l[] = 'DOSSIER DE LA VISITE';
    foreach ($prep['dossier'] as $b) {
        if (!is_array($b) || !empty($b['interne'])) { continue; }
        $lignes = array_map('vaLigne', array_filter((array) ($b['lignes'] ?? []), 'is_string'));
        if ($lignes !== []) { $l[] = '- ' . vaLigne($b['titre'] ?? ($b['cle'] ?? '')) . ' : ' . implode(' ; ', $lignes); }
    }
    foreach ($prep['points'] as $p) { $l[] = '- point du bureau : ' . vaLigne($p['libelle']); }
    if (trim($prep['note']) !== '') { $l[] = '- note du bureau : ' . vaLigne($prep['note'], 2000); }

    $l[] = '';
    $l[] = 'PLANS D’ACTION OUVERTS DU MAGASIN';
    $plans = Db::rows('SELECT titre, priorite, statut, echeance FROM con_visite_action WHERE shop_id = ? AND statut IN (\'ouvert\', \'attente\', \'reprendre\', \'escalade\', \'propose\') ORDER BY priorite, id LIMIT 40', [$shop]);
    foreach ($plans as $p) { $l[] = '- ' . $p['priorite'] . ' · ' . vaLigne($p['titre']) . ' (' . $p['statut'] . ($p['echeance'] ? ', échéance ' . $p['echeance'] : '') . ')'; }
    if ($plans === []) { $l[] = '(aucun)'; }

    $contenu = suRapportContenu($v);
    $deja = [];
    foreach (VA_BROUILLON_CHAMPS as $c) {
        if (!vaRempli($c, $contenu[$c])) { continue; }
        $deja[] = '- ' . $c . ' : ' . vaLigne(is_array($contenu[$c]) ? implode(', ', $contenu[$c]) : (string) $contenu[$c], 2000);
    }
    if ($deja !== []) { $l[] = ''; $l[] = 'DÉJÀ ÉCRIT PAR LE CONSULTANT (son texte reste ; ta proposition s’affichera à côté)'; array_push($l, ...$deja); }

    $listeCauses = implode(', ', array_map(static fn ($k, $n) => $k . ' (' . $n . ')', array_keys($causes), $causes));
    $system = 'Tu rédiges le brouillon du rapport de visite d’un consultant du réseau de franchise L’Atelier By (boulangeries-pâtisseries), '
        . 'd’après la transcription de la visite, le bilan de sa checklist, son dossier et les plans d’action ouverts. '
        . 'Rédige chaque texte en ' . $nomLangue . ' : le rapport part au franchisé dans cette langue. '
        . 'N’écris que ce que la visite dit ; un champ dont elle ne dit rien n’est pas rendu (laisse-le hors de « champs »). '
        . 'Pour chaque champ et chaque plan, « passages » donne les numéros [n] des passages de la transcription qui le justifient. '
        . 'Les champs : phrase (une phrase de synthèse de la visite), positif (ce qui va bien), sentiment (l’impression d’ensemble, de 1 à 5), '
        . 'execution (standards : les standards sont appliqués ; raccourcis : quelques raccourcis ; ecarts : des écarts fréquents), '
        . 'clients (satisfaits, mitiges ou insatisfaits : ce qu’on voit des clients à la sortie), causes (les causes du problème, parmi : ' . $listeCauses . '), '
        . 'diagnostic (le vrai problème, quand le chiffre ou la qualité baisse), reco (la recommandation du consultant). '
        . 'Les plans : des actions concrètes que le consultant a demandées pendant la visite, P0 urgent, P1 important, P2 à suivre, '
        . 'echeanceJours = dans combien de jours ; ne reprends pas un plan déjà ouvert. '
        . 'Les locuteurs : pour chaque voix, qui parle (consultant ; franchise pour le franchisé ; equipe pour un membre de l’équipe ; inconnu si tu ne sais pas). '
        . 'Le rapport sera relu par une personne du bureau avant de partir.';

    $passages = ['type' => 'array', 'items' => ['type' => 'integer']];
    $champ = static fn (array $valeur): array => ['type' => 'object', 'properties' => ['valeur' => $valeur, 'passages' => $passages],
        'required' => ['valeur', 'passages'], 'additionalProperties' => false];
    $texte = ['type' => 'string'];
    $locuteurs = [];
    foreach ($voix as $x) { $locuteurs[$x] = ['type' => 'string', 'enum' => VA_ROLES_VOIX]; }
    $schema = [
        'type' => 'object',
        'properties' => [
            'champs' => ['type' => 'object', 'properties' => [
                'phrase' => $champ($texte), 'positif' => $champ($texte),
                'sentiment' => $champ(['type' => 'integer', 'enum' => [1, 2, 3, 4, 5]]),
                'execution' => $champ(['type' => 'string', 'enum' => array_values(array_filter(VI_EXECUTION))]),
                'clients' => $champ(['type' => 'string', 'enum' => array_values(array_filter(VI_CLIENTS))]),
                'causes' => $champ(['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys($causes)]]),
                'diagnostic' => $champ($texte), 'reco' => $champ($texte)], 'additionalProperties' => false],
            'plans' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                'titre' => $texte, 'detail' => $texte, 'priorite' => ['type' => 'string', 'enum' => VI_PRIORITES],
                'echeanceJours' => ['type' => 'integer'], 'passages' => $passages],
                'required' => ['titre', 'detail', 'priorite', 'echeanceJours', 'passages'], 'additionalProperties' => false]],
            // Un objet vide s'écrit {} en JSON (un tableau PHP vide partirait en []).
            'locuteurs' => ['type' => 'object', 'properties' => $locuteurs ?: new stdClass(), 'required' => array_keys($locuteurs), 'additionalProperties' => false],
        ],
        'required' => ['champs', 'plans', 'locuteurs'],
        'additionalProperties' => false,
    ];
    return ['system' => $system, 'texte' => implode("\n", $l), 'schema' => $schema];
}

/**
 * Écrit le brouillon `$b` rendu par l'IA (la forme du schéma de vaBrouillonDemande), en une transaction :
 *   - `con_visite.rapport` › `brouillon` : {champ: {valeur, passages, statut, par: null, le: null}} pour chaque champ dont
 *     la valeur passe vaBrouillonValeur. `a_cote` quand le champ est déjà rempli (vaRempli) par une personne, ou validé :
 *     sa valeur n'est pas touchée ; sinon `propose`, et la valeur est écrite dans le champ (la phrase dans le rapport, les
 *     autres dans leur colonne). Un champ dont l'entrée est encore `propose` (jamais validée) compte vide.
 *     Les champs d'un brouillon précédent que celui-ci ne propose pas restent dans la clé.
 *   - les plans : `con_visite_action` (statut `propose`, `cree_par` VA_IA_PAR, assignés au franchisé, échéance à
 *     `$maintenant` + echeanceJours), un événement « proposé d'après l'enregistrement », `rapport.plans[id] = false`
 *     (décochés). Un plan `propose` de l'IA du même titre déjà là n'est pas doublé (un fichier redéposé, Ruling J).
 *   - `con_visite_transcription` : statut `brouillon`, et dans `brouillon` les rôles des voix ({voix: rôle}, celles de la
 *     transcription) et les passages des plans ({id: passages}).
 * Un rapport déjà envoyé n'est plus touché : tout va à côté, aucun plan n'est créé. `$v` ne sert qu'à nommer la visite :
 * tout se décide sur la ligne relue dans la transaction (le bureau a pu écrire ou envoyer pendant l'appel à l'IA).
 */
function vaBrouillonAppliquer(array $v, array $b, string $maintenant): void
{
    $id = (int) $v['id'];
    $t = vaTranscription($id) ?? [];
    $segments = vaSegmentsLus($t);
    $n = count($segments);
    $voix = vaVoix($t, $segments);
    $roles = [];
    foreach (is_array($b['locuteurs'] ?? null) ? $b['locuteurs'] : [] as $x => $role) {
        if (in_array((string) $x, $voix, true) && in_array($role, VA_ROLES_VOIX, true)) { $roles[(string) $x] = $role; }
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        // La visite relue DANS la transaction, verrouillée sous MySQL : `$v` a été lue avant l'appel à l'IA (jusqu'à
        // 3 minutes), pendant lequel le bureau a pu écrire le rapport ou l'envoyer. Ce qui est rempli, envoyé, coché se
        // décide sur la ligne d'aujourd'hui, jamais sur celle d'avant l'appel.
        $v = Db::row('SELECT * FROM con_visite WHERE id = ?' . vaPourMaj(), [$id]);
        if ($v === null) { throw new RuntimeException('visite effacée pendant le brouillon'); }
        $envoye = ($v['rapport_statut'] ?? null) === 'envoye';
        $r = suJson($v['rapport'] ?? null);
        $contenu = suRapportContenu($v);
        $brouillon = is_array($r['brouillon'] ?? null) ? $r['brouillon'] : [];
        $set = []; $args = [];
        foreach (VA_BROUILLON_CHAMPS as $c) {
            $p = $b['champs'][$c] ?? null;
            if (!is_array($p) || ($val = vaBrouillonValeur($c, $p['valeur'] ?? null)) === null) { continue; }
            // Une proposition d'un brouillon précédent que personne n'a validée ni corrigée compte vide : la nouvelle la
            // remplace et reste à valider (spec §3, rien de l'IA ne part sans relecture).
            $rempli = $envoye || (vaRempli($c, $contenu[$c]) && ($brouillon[$c]['statut'] ?? null) !== 'propose');
            $brouillon[$c] = ['valeur' => $val, 'passages' => vaPassages($p['passages'] ?? [], $n), 'statut' => $rempli ? 'a_cote' : 'propose', 'par' => null, 'le' => null];
            if ($rempli) { continue; }
            if ($c === 'phrase') { $r['phrase'] = $val; }
            else { $set[] = $c . ' = ?'; $args[] = vaColonne($c, $val); }
        }
        $r['brouillon'] = $brouillon;
        if (!is_array($r['plans'] ?? null)) { $r['plans'] = []; }
        $plansPassages = [];
        foreach ($envoye || !is_array($b['plans'] ?? null) ? [] : $b['plans'] as $p) {
            if (!is_array($p) || !is_string($p['titre'] ?? null) || ($titre = mb_substr(trim($p['titre']), 0, 190)) === '') { continue; }
            $ex = Db::row('SELECT id FROM con_visite_action WHERE visite_id = ? AND statut = \'propose\' AND cree_par = ? AND titre = ?', [$id, VA_IA_PAR, $titre]);
            if ($ex !== null) {
                $pid = (int) $ex['id'];
                // Déjà proposé par un brouillon précédent : coché ou non par le bureau, il le reste.
                if (!array_key_exists((string) $pid, $r['plans'])) { $r['plans'][(string) $pid] = false; }
            } else {
                $jours = (int) ($p['echeanceJours'] ?? 0);
                $echeance = $jours > 0 ? date('Y-m-d', strtotime($maintenant . ' +' . min($jours, 365) . ' days')) : null;
                Db::exec('INSERT INTO con_visite_action (client_id, shop_id, visite_id, point_ref, titre, detail, priorite, assigne, echeance, statut, cree_par, cree_le, maj_le) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [null, (string) $v['shop_id'], $id, null, $titre, mb_substr(trim((string) (is_string($p['detail'] ?? null) ? $p['detail'] : '')), 0, 2000) ?: null,
                     in_array($p['priorite'] ?? null, VI_PRIORITES, true) ? $p['priorite'] : 'P1', 'franchise', $echeance, 'propose', VA_IA_PAR, $maintenant, $maintenant]);
                $pid = (int) $pdo->lastInsertId();
                Db::exec('INSERT INTO con_visite_action_evt (plan_id, quand, qui, de_statut, vers_statut, commentaire) VALUES (?,?,?,?,?,?)',
                    [$pid, $maintenant, VA_IA_PAR, null, 'propose', 'proposé d’après l’enregistrement']);
                // Décoché : rien d'écrit par l'IA ne part sans qu'une personne l'ait choisi (spec §3).
                $r['plans'][(string) $pid] = false;
            }
            $plansPassages[(string) $pid] = vaPassages($p['passages'] ?? [], $n);
        }
        $set[] = 'rapport = ?'; $args[] = json_encode($r, JSON_UNESCAPED_UNICODE);
        // Le rapport d'une visite terminée attend au bureau (comme wr_suivi_rapport) ; une visite pas encore close le
        // recevra à sa fin (suApresTerminee, qui prévient alors le bureau).
        if (($v['rapport_statut'] ?? null) === null && ($v['statut'] ?? '') === 'terminee') { $set[] = 'rapport_statut = ?'; $args[] = 'brouillon'; }
        $set[] = 'maj_le = ?'; $args[] = $maintenant; $args[] = $id;
        Db::exec('UPDATE con_visite SET ' . implode(', ', $set) . ' WHERE id = ?', $args);
        vaMaj($id, ['statut' => 'brouillon', 'essais' => 0, 'erreur' => null,
            'brouillon' => json_encode(['locuteurs' => $roles ?: new stdClass(), 'plans' => $plansPassages ?: new stdClass(), 'le' => $maintenant], JSON_UNESCAPED_UNICODE)]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
}

/**
 * Le brouillon d'une visite `transcrite` : la demande (vaBrouillonDemande) part à l'IA (Anthropic::json, VA_IA_JETONS
 * jetons, VA_IA_DELAI_S secondes), sa réponse s'écrit (vaBrouillonAppliquer). Comme pour la transcription, l'essai est
 * compté AVANT l'appel payé : deux essais comptés sans brouillon → `echec` (vaEchec, journalisé) sans rappeler l'IA, et
 * vaABrouillonner passe à la visite suivante (jamais de famine). Une visite qui n'est pas `transcrite` : rien.
 *
 * @return array{ok:bool, erreur:?string}
 */
function vaBrouillon(int $visite): array
{
    vaSchema();
    if (function_exists('ensureSuivi')) { ensureSuivi(); }
    $t = vaTranscription($visite);
    if ($t === null || $t['statut'] !== 'transcrite') { return ['ok' => false, 'erreur' => 'pas de transcription à brouillonner']; }
    $v = Db::row('SELECT * FROM con_visite WHERE id = ?', [$visite]);
    $avant = (int) $t['essais'];
    if ($avant >= VA_ESSAIS_MAX) {
        $msg = (string) (($t['erreur'] ?? '') ?: 'deux essais sans réponse écrite');
        vaEchec($visite, $v, $avant, $msg, true);
        return ['ok' => false, 'erreur' => $msg];
    }
    $essais = $avant + 1;
    try { vaMaj($visite, ['essais' => $essais]); }
    catch (Throwable $e) { return ['ok' => false, 'erreur' => 'essai non compté, IA pas appelée : ' . mb_substr($e->getMessage(), 0, 300)]; }
    // L'appel peut durer 3 minutes : la connexion MySQL l'attend (sans effet sous SQLite).
    try { Db::exec('SET SESSION wait_timeout = 3600'); } catch (Throwable $e) { /* pas MySQL */ }
    try {
        if ($v === null) { throw new RuntimeException('visite inconnue'); }
        $d = vaBrouillonDemande($v, $t);
        $rep = Anthropic::json($d['system'], $d['texte'], $d['schema'], VA_IA_JETONS, null, VA_IA_DELAI_S);
        if (!is_array($rep['json'] ?? null)) { throw new RuntimeException((string) (($rep['erreur'] ?? '') ?: 'réponse vide de l’IA')); }
        vaBrouillonAppliquer($v, $rep['json'], date('Y-m-d H:i:s'));
        return ['ok' => true, 'erreur' => null];
    } catch (Throwable $e) {
        $msg = mb_substr($e->getMessage(), 0, 500);
        try {
            if ($essais >= VA_ESSAIS_MAX) { vaEchec($visite, $v, $essais, $msg, true); }
            else { vaMaj($visite, ['erreur' => $msg]); }
        } catch (Throwable $e2) { /* rien ne s'écrit : le passage suivant conclura sur l'essai compté */ }
        return ['ok' => false, 'erreur' => $msg];
    }
}

/* --- la relecture du brouillon, le garde-fou de l'envoi (Task 4) ------------------------ */

/** Sans brouillon 24 h après la dernière tranche reçue, l'envoi se débloque : « pas de brouillon : à rédiger à la main ». */
const VA_ATTENTE_BROUILLON_S = 24 * 3600;

/** La relecture d'une ligne de con_visite à écrire : verrouillée sous MySQL (FOR UPDATE), telle quelle sous SQLite (bancs). */
function vaPourMaj(): string
{
    return Db::pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
}

/** Les entrées du brouillon d'une visite (clé `brouillon` de con_visite.rapport) : {champ: {valeur, passages, statut, par, le}}. */
function vaBrouillonEntrees(array $v): array
{
    $r = json_decode((string) ($v['rapport'] ?? ''), true);
    return is_array($r) && is_array($r['brouillon'] ?? null) ? array_filter($r['brouillon'], 'is_array') : [];
}

/** Le nombre de champs encore `propose` (écrits par l'IA, ni validés ni corrigés). */
function vaProposes(array $v): int
{
    return count(array_filter(vaBrouillonEntrees($v), static fn (array $e): bool => ($e['statut'] ?? null) === 'propose'));
}

/**
 * Où en est l'enregistrement d'une visite pour l'envoi de son rapport : `attend` (la transcription ou le brouillon sont en
 * route : l'envoi attend) et `sans` (aucun brouillon ne viendra : à rédiger à la main). Sans rapport automatique ni accord :
 * ni l'un ni l'autre. Accord donné mais rien reçu (pas de ligne, ou aucune tranche et rien à transcrire, Ruling C) : rien
 * n'attend. `echec` (deux échecs, ElevenLabs ou IA) : rien n'attend. Sinon, l'attente dure 24 h après la dernière tranche
 * reçue (VA_ATTENTE_BROUILLON_S) ; au-delà, sans brouillon, l'envoi se débloque.
 *
 * @return array{attend:bool, sans:bool}
 */
function vaAttente(array $v, int $maintenant): array
{
    if (empty($v['rapport_auto']) || empty($v['enreg_accord_le'])) { return ['attend' => false, 'sans' => false]; }
    try { $t = vaTranscription((int) $v['id']); } catch (Throwable $e) { $t = null; /* table pas encore créée : rien de reçu */ }
    if ($t === null) { return ['attend' => false, 'sans' => true]; }
    $statut = (string) $t['statut'];
    if ($statut === 'brouillon') { return ['attend' => false, 'sans' => false]; }
    if ($statut === 'echec') { return ['attend' => false, 'sans' => true]; }
    // Un fichier déposé pose sa date de dépôt ; à défaut, la dernière écriture de la ligne.
    $der = ($t['derniere_tranche_le'] ?? null) ?: ($statut === 'a_transcrire' ? (($t['maj_le'] ?? null) ?: null) : null);
    $le = $der !== null ? strtotime((string) $der) : false;
    if ($le === false || $maintenant - $le >= VA_ATTENTE_BROUILLON_S) { return ['attend' => false, 'sans' => true]; }
    return ['attend' => true, 'sans' => false];
}

/**
 * Le garde-fou de l'envoi du rapport (suRapportEnvoyer : le bouton et l'horloge) : null quand l'envoi est libre, sinon la
 * raison — « <n> champs proposés à valider » (« 1 champ proposé à valider ») tant qu'un champ écrit par l'IA n'est ni
 * validé ni corrigé ; « transcription en cours » tant que le brouillon est attendu (vaAttente). Un rapport déjà envoyé
 * n'est jamais bloqué (« Renvoyer le courriel »).
 */
function vaEnvoiBloque(array $v, int $maintenant): ?string
{
    if (($v['rapport_statut'] ?? null) === 'envoye') { return null; }
    $n = vaProposes($v);
    if ($n > 0) { return $n === 1 ? '1 champ proposé à valider' : $n . ' champs proposés à valider'; }
    return vaAttente($v, $maintenant)['attend'] ? 'transcription en cours' : null;
}

/** Pour l'écran : l'enregistrement accepté n'a pas donné de brouillon (échec, ou 24 h sans) — « pas de brouillon : à rédiger à la main ». */
function vaSansBrouillon(array $v, int $maintenant): bool
{
    return vaAttente($v, $maintenant)['sans'] && vaBrouillonEntrees($v) === [];
}

/**
 * La transcription telle que l'étape 5 la montre : {statut, segments ({locuteur, debut, fin, texte}), locuteurs (le rôle de
 * chaque voix, donné par l'IA avec le brouillon : con_visite_transcription.brouillon › locuteurs), duree (s), langue,
 * audioEffaceLe, derniereTrancheLe (la dernière tranche reçue, ou le dépôt du fichier : d'où comptent les 24 h de vaAttente)}. Null sans rapport automatique, sans accord ou sans rien reçu.
 */
function vaTranscriptionVue(array $v): ?array
{
    if (empty($v['rapport_auto']) || empty($v['enreg_accord_le'])) { return null; }
    try { $t = vaTranscription((int) $v['id']); } catch (Throwable $e) { return null; }
    if ($t === null) { return null; }
    $b = json_decode((string) ($t['brouillon'] ?? ''), true);
    $roles = is_array($b) && is_array($b['locuteurs'] ?? null) ? $b['locuteurs'] : [];
    // La dernière tranche reçue (un fichier déposé : sa date de dépôt), celle d'où vaAttente compte les 24 h : l'écran dit
    // quand l'envoi se débloque sans brouillon.
    $der = ($t['derniere_tranche_le'] ?? null) ?: ((string) $t['statut'] === 'a_transcrire' ? (($t['maj_le'] ?? null) ?: null) : null);
    return ['statut' => (string) $t['statut'], 'segments' => vaSegmentsLus($t), 'locuteurs' => $roles ?: new stdClass(),
        'duree' => $t['duree_s'] !== null ? (int) $t['duree_s'] : null, 'langue' => ($t['langue'] ?? null) ?: null, 'audioEffaceLe' => ($t['audio_efface_le'] ?? null) ?: null,
        'derniereTrancheLe' => $der];
}

/** La valeur d'un champ du rapport telle qu'elle se compare (suRapportContenu) : causes triées, sentiment 0 = vide. */
function vaValeurComparee(string $champ, mixed $x): mixed
{
    if ($champ === 'sentiment') { return $x !== null && (int) $x !== 0 ? (int) $x : null; }
    if ($champ === 'causes') { $c = array_map('strval', is_array($x) ? array_values($x) : []); sort($c); return $c; }
    return (string) ($x ?? '');
}

/**
 * La relecture par une personne (`$qui`, à `$le`) des entrées du brouillon `$brouillon`, `$apres` étant le contenu du
 * rapport après son écriture (suRapportContenu) : chaque champ de `$valides` (validé tel quel, ou une proposition reprise)
 * passe `valide` ; un champ encore `propose` que la personne a écrit (`$ecrits`) et qui ne porte plus la valeur proposée
 * aussi — corriger un champ proposé le valide (Ruling L). Renvoyer la valeur proposée telle quelle (le formulaire entier)
 * ne valide rien, le vider non plus (revue finale : vaProposesVides remet la proposition dans le champ), sauf vidé et validé dans le même envoi du bureau (wr_suivi_rapport) : il reste vide. Les autres entrées ne bougent pas ; une entrée déjà validée garde qui l'a validée.
 *
 * La comparaison se fait avec la valeur proposée, pas avec la valeur d'avant l'écriture : un brouillon écrit par l'IA
 * entre la lecture et l'écriture d'une route sans transaction (la tablette) n'est jamais validé par un champ que la
 * personne n'a pas touché.
 */
function vaRelu(array $brouillon, array $apres, array $ecrits, array $valides, string $qui, string $le): array
{
    foreach (VA_BROUILLON_CHAMPS as $c) {
        if (!is_array($brouillon[$c] ?? null)) { continue; }
        $statut = $brouillon[$c]['statut'] ?? null;
        // Vider un champ proposé n'est pas le corriger (revue finale) : la tablette qui termine renvoie ses champs vides.
        $corrige = $statut === 'propose' && in_array($c, $ecrits, true) && vaRempli($c, $apres[$c] ?? null)
            && vaValeurComparee($c, $apres[$c] ?? null) !== vaValeurComparee($c, $brouillon[$c]['valeur'] ?? null);
        if (!$corrige && !(in_array($c, $valides, true) && $statut !== 'valide')) { continue; }
        $brouillon[$c] = ['statut' => 'valide', 'par' => mb_substr($qui, 0, 120), 'le' => $le] + $brouillon[$c];
    }
    return $brouillon;
}

/**
 * Les champs encore `propose` qu'une écriture (`$ecrits`) a vidés, `$apres` étant le contenu du rapport après elle
 * (suRapportContenu) : champ => la valeur proposée. Vider n'est pas corriger (revue finale) : la tablette qui termine une
 * visite renvoie les champs de son état local, vides quand le brouillon est arrivé après ; la colonne reprend la
 * proposition et l'entrée reste `propose`, à valider au bureau.
 */
function vaProposesVides(array $brouillon, array $apres, array $ecrits): array
{
    $out = [];
    foreach (VA_BROUILLON_CHAMPS as $c) {
        $e = $brouillon[$c] ?? null;
        if (!is_array($e) || ($e['statut'] ?? null) !== 'propose' || !array_key_exists('valeur', $e) || !in_array($c, $ecrits, true)) { continue; }
        if (!vaRempli($c, $apres[$c] ?? null) && vaRempli($c, $e['valeur'])) { $out[$c] = $e['valeur']; }
    }
    return $out;
}

/** La valeur d'un champ proposé telle qu'elle s'écrit dans sa colonne de con_visite (les causes en JSON). */
function vaColonne(string $champ, mixed $valeur): mixed
{
    if ($champ === 'causes') { return is_array($valeur) && $valeur !== [] ? json_encode(array_values($valeur)) : null; }
    return $champ === 'sentiment' ? (int) $valeur : $valeur;
}

/** Une liste de champs du brouillon reçue du bureau (`valides`, `repris`) : ceux de VA_BROUILLON_CHAMPS, les autres ignorés. */
function vaChampsListe(mixed $x): array
{
    return is_array($x) ? array_values(array_intersect(VA_BROUILLON_CHAMPS, array_filter($x, 'is_string'))) : [];
}

/**
 * Après une écriture d'une personne hors de l'étape 5 (la tablette, PUT /visites/{id}) dans les champs `$ecrits` de la
 * visite `$id` : relit la visite dans une transaction (verrouillée sous MySQL), remet sa proposition dans chaque champ
 * proposé que l'écriture a vidé (vaProposesVides) et valide, au nom de `$qui`, chaque champ proposé écrit qui ne porte plus
 * la valeur proposée (vaRelu). Rien à faire sans champ écrit ni champ proposé.
 */
function vaReluApresEcriture(int $id, array $ecrits, string $qui): void
{
    $ecrits = vaChampsListe($ecrits);
    if ($ecrits === []) { return; }
    $v = Db::row('SELECT rapport FROM con_visite WHERE id = ?', [$id]);
    if ($v === null || vaProposes($v) === 0) { return; }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $v = Db::row('SELECT * FROM con_visite WHERE id = ?' . vaPourMaj(), [$id]);
        $r = $v !== null ? suJson($v['rapport'] ?? null) : [];
        if ($v !== null && is_array($r['brouillon'] ?? null)) {
            // Un champ proposé que l'écriture a vidé reprend sa proposition (vaProposesVides) : rien de l'IA n'est perdu.
            $vides = vaProposesVides($r['brouillon'], suRapportContenu($v), $ecrits);
            $set = []; $args = [];
            foreach ($vides as $c => $val) {
                if ($c === 'phrase') { $r['phrase'] = (string) $val; continue; }
                $set[] = $c . ' = ?'; $args[] = vaColonne($c, $val); $v[$c] = vaColonne($c, $val);
            }
            $b = vaRelu($r['brouillon'], suRapportContenu(array_merge($v, ['rapport' => json_encode($r, JSON_UNESCAPED_UNICODE)])), $ecrits, [], $qui, date('Y-m-d H:i:s'));
            if ($b !== $r['brouillon'] || $vides !== []) {
                $r['brouillon'] = $b;
                $set[] = 'rapport = ?'; $args[] = json_encode($r, JSON_UNESCAPED_UNICODE); $args[] = $id;
                Db::exec('UPDATE con_visite SET ' . implode(', ', $set) . ' WHERE id = ?', $args);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
}

/**
 * L'horloge de la transcription (GET /visites/audio/cron?jeton=, toutes les 5 minutes), en un passage : **une** visite à
 * transcrire, la plus ancienne prête (un appel à Scribe dure jusqu'à 15 minutes) ; puis **un** brouillon, celui de la plus
 * ancienne visite `transcrite` (vaABrouillonner, éventuellement celle qui vient de l'être), par `vaBrouillon(int $visite):
 * array{ok, erreur}` quand elle existe ; puis la purge. Un seul passage à la fois (GET_LOCK ; sans verrou sous SQLite).
 */
function vaHorloge(): array
{
    vaSchema();
    $verrou = true; $pris = false;
    try { $l = Db::row('SELECT GET_LOCK(\'visites_audio\', 0) AS l'); $verrou = $l === null || (int) $l['l'] === 1; $pris = $verrou; } catch (Throwable $e) { /* sans verrou (SQLite) */ }
    if (!$verrou) { return ['ok' => true, 'rien' => 'un passage tourne déjà']; }
    // Scribe (15 minutes au plus) puis l'IA (3 minutes au plus) dans le même passage.
    @set_time_limit(1300);
    ignore_user_abort(true);
    try {
        $maintenant = time();
        $choisie = null;
        $lignes = Db::rows('SELECT t.*, v.statut AS visite_statut FROM con_visite_transcription t JOIN con_visite v ON v.id = t.visite_id
            WHERE t.statut IN (\'enregistrement\', \'a_transcrire\') AND t.audio_efface_le IS NULL ORDER BY t.derniere_tranche_le, t.visite_id');
        foreach ($lignes as $t) {
            if (vaPrete($t, vaFichiers((int) $t['visite_id']), $maintenant)) { $choisie = (int) $t['visite_id']; break; }
        }
        $out = ['ok' => true, 'transcrite' => null];
        if ($choisie !== null) { $out['transcrite'] = $choisie; $out['resultat'] = vaTranscrire($choisie); }
        if (function_exists('vaBrouillon') && ($b = vaABrouillonner()) !== null) { $out['brouillonDe'] = $b; $out['brouillon'] = vaBrouillon($b); }
        $out['purges'] = vaPurger(time());
        return $out;
    } finally {
        if ($pris) { try { Db::row('SELECT RELEASE_LOCK(\'visites_audio\') AS l'); } catch (Throwable $e) { /* rien à rendre */ } }
    }
}

/** GET /visites/audio/cron?jeton= — l'horloge de la transcription (le jeton des visites, comme les autres horloges). */
function ep_visites_audio_cron(): array
{
    $jeton = (string) ($_GET['jeton'] ?? '');
    if ($jeton === '' || !hash_equals((string) setting('visitesJeton', ''), $jeton)) { http_response_code(403); return ['error' => 'jeton invalide']; }
    return vaHorloge();
}
