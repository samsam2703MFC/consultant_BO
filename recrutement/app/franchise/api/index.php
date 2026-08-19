<?php
/**
 * Franchise Landing — API.
 *   GET  /zones : emplacements disponibles publiés par le CRM (liste déroulante).
 *   POST /lead  : contact form. Creates, in ONE transaction:
 *     1. a raw lead      -> fl_leads
 *     2. a portal account -> cd_candidates (Niveau 1, e-mail + mot de passe)
 *     3. a CRM candidate  -> crm_candidates (étape « Dossier reçu »)
 *   All three share the e-mail, so the same person flows landing → CRM → portail.
 *   Sans emplacement choisi, la localisation est notée « En attente » côté CRM.
 */
declare(strict_types=1);

// Production : jamais d'erreur PHP dans la réponse JSON — tout au log serveur.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);


require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
$config = require __DIR__ . '/config.php';

const PENDING_ZONE = 'En attente';

/** Modèle d'e-mail réglé dans le CRM, ou valeur par défaut si rien n'est saisi. */
function lead_tpl(string $key, string $default): string
{
    $v = setting($key);
    return $v !== null && trim($v) !== '' ? $v : $default;
}

/** URL publique de l'espace candidat : réglage CRM, sinon déduite de la requête. */
function portal_url(): string
{
    $v = setting('portal_url');
    if ($v !== null && trim($v) !== '') return trim($v);
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host . '/espace-candidat/';
}

/**
 * Remplace {prenom}, {nom}, {email}, {telephone}, {emplacement}, {message},
 * {portail}, {login} et {acces_portail} (bloc d'accès complet, avec le mot de
 * passe temporaire quand le compte vient d'être créé).
 */
function lead_fill(string $tpl, array $v): string
{
    $portal = portal_url();
    if (!empty($v['accountCreated']) && !empty($v['accountPassword'])) {
        $acces = "Votre espace candidat personnel est ouvert :\n"
            . '· Adresse : ' . $portal . "\n"
            . '· Identifiant : ' . $v['email'] . "\n"
            . '· Mot de passe temporaire : ' . $v['accountPassword'] . "\n"
            . 'Conservez ce message : vous y suivrez chaque étape de votre parcours.';
    } else {
        $acces = 'Retrouvez votre dossier à tout moment dans votre espace candidat : '
            . $portal . ' (identifiant : ' . $v['email'] . ').';
    }
    return strtr($tpl, [
        '{prenom}' => $v['first'], '{nom}' => $v['last'], '{email}' => $v['email'],
        '{telephone}' => $v['phone'] !== '' ? $v['phone'] : '—',
        '{emplacement}' => $v['zone'], '{message}' => $v['message'] !== '' ? $v['message'] : '—',
        '{portail}' => $portal, '{login}' => $v['email'],
        // Même vocabulaire que les modèles d'étape du CRM : {mdp} y désigne le
        // mot de passe de l'espace candidat. Sans lui, un modèle écrit dans le
        // CRM et envoyé par la page franchise laissait passer « {mdp} » tel quel.
        '{mdp}' => (string) ($v['accountPassword'] ?? ''),
        '{acces_portail}' => $acces,
    ]);
}

/** E-mail de la 1re étape du parcours CRM (« Dossier reçu ») — source unique de
 *  l'accusé envoyé au candidat, pour fusionner l'ancien « demande d'information »
 *  et l'étape « Dossier reçu » en une seule et même étape. */
function first_stage_email(PDO $pdo): ?array
{
    try {
        $r = $pdo->query('SELECT email_subject, email_body FROM crm_stages ORDER BY position LIMIT 1')->fetch();
        $sujet = trim((string) ($r['email_subject'] ?? ''));
        $corps = trim((string) ($r['email_body'] ?? ''));
        // Le repli sur l'ancien accusé ne vaut que si l'étape 1 n'a AUCUN
        // modèle. Ne regarder que le sujet faisait basculer en silence sur
        // « Votre demande d'information » dès qu'il était vidé — le candidat
        // recevait alors un autre message que celui réglé dans le parcours.
        if ($r && ($sujet !== '' || $corps !== '')) {
            return ['subject' => $sujet !== '' ? $sujet : LEAD_ACK_SUBJECT, 'body' => $corps];
        }
    } catch (Throwable $e) { /* crm_stages absente : repli sur l'accusé par défaut */ }
    return null;
}

/**
 * Trace un échange dans la messagerie du CRM (table crm_messages, liée au
 * prospect par son nom). Best-effort : table absente = aucun effet.
 */
function lead_log(PDO $pdo, array $r): void
{
    try {
        $pdo->prepare(
            'INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, error, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            mb_substr((string) $r['prospect'], 0, 200), $r['direction'], 'email',
            $r['to'] ?? null, $r['from'] ?? null,
            mb_substr((string) $r['subject'], 0, 255), $r['body'],
            $r['status'], $r['error'] ?? null, 'Formulaire site',
        ]);
    } catch (Throwable $e) {
        // messagerie non installée sur cette base : la demande reste prioritaire
    }
}

/**
 * Accusé de réception au candidat + notification à l'équipe, chacun tracé dans
 * la messagerie du CRM (le mot de passe temporaire n'y est jamais écrit).
 * Best-effort : une erreur d'envoi ne doit jamais faire échouer la demande,
 * qui est déjà enregistrée. Sans SMTP configuré dans le CRM, rien ne part mais
 * l'échec est visible dans la messagerie.
 */
function lead_mails(PDO $pdo, array $v): array
{
    $sent = ['candidate' => false, 'team' => false];
    if (setting('lead_mail_enabled') === '0') return $sent;

    // Nom de fiche CRM réel pour ce candidat (la fiche peut préexister sous un
    // autre libellé) — c'est la clé qui relie le fil de la messagerie.
    $prospect = trim($v['first'] . ' ' . $v['last']);
    try {
        $st = $pdo->prepare('SELECT name FROM crm_candidates WHERE email = ? LIMIT 1');
        $st->execute([$v['email']]);
        $n = $st->fetchColumn();
        if (is_string($n) && trim($n) !== '') $prospect = trim($n);
    } catch (Throwable $e) {
    }
    $team = setting('lead_mail_to') ?: 'franchise@atelierby.be';

    // Le message laissé dans le formulaire entre dans le fil comme « reçu ».
    if ($v['message'] !== '') {
        lead_log($pdo, [
            'prospect' => $prospect, 'direction' => 'entrant', 'to' => $team,
            'from' => $v['email'], 'subject' => 'Message du formulaire franchise',
            'body' => $v['message'], 'status' => 'recu',
        ]);
    }

    // Accusé unique = e-mail de la 1re étape « Dossier reçu » (fin du doublon
    // avec « demande d'information »). Le bloc d'accès à l'espace candidat n'y
    // est plus accroché d'office : le modèle de l'étape décide seul de ce qu'il
    // contient, en posant {acces_portail} ou {portail} s'il le veut. C'était le
    // dernier endroit où l'accès partait sans qu'aucun réglage ne le demande.
    $stage0 = first_stage_email($pdo);
    $ackSubject = $stage0 ? $stage0['subject'] : lead_tpl('lead_ack_subject', LEAD_ACK_SUBJECT);
    $ackBody    = $stage0 ? $stage0['body'] : lead_tpl('lead_ack_body', LEAD_ACK_BODY);
    $subject = lead_fill($ackSubject, $v);
    $body    = lead_fill($ackBody, $v);
    // Version journalisée : le mot de passe temporaire est masqué.
    $logBody = !empty($v['accountPassword'])
        ? str_replace($v['accountPassword'], '••••••••', $body) : $body;

    if (!smtp_configured()) {
        lead_log($pdo, [
            'prospect' => $prospect, 'direction' => 'sortant', 'to' => $v['email'],
            'from' => null, 'subject' => $subject, 'body' => $logBody,
            'status' => 'echec', 'error' => 'SMTP non configuré (CRM → Paramètres → E-mail)',
        ]);
        return $sent;
    }

    $err = null;
    $sent['candidate'] = smtp_send($v['email'], $subject, $body, $err, [], mail_html_for($body));
    lead_log($pdo, [
        'prospect' => $prospect, 'direction' => 'sortant', 'to' => $v['email'],
        'from' => setting('smtp_from'), 'subject' => $subject, 'body' => $logBody,
        'status' => $sent['candidate'] ? 'envoye' : 'echec',
        'error' => $sent['candidate'] ? null : ($err ?: 'échec SMTP'),
    ]);

    $subject = lead_fill(lead_tpl('lead_notify_subject', LEAD_NOTIFY_SUBJECT), $v);
    $body    = lead_fill(lead_tpl('lead_notify_body', LEAD_NOTIFY_BODY), $v);
    foreach (array_filter(array_map('trim', explode(',', $team))) as $addr) {
        if (smtp_send($addr, $subject, $body, $err, [], mail_html_for($body))) $sent['team'] = true;
    }
    return $sent;
}

const LEAD_ACK_SUBJECT = "Votre demande d'information — L'Atelier By";
const LEAD_ACK_BODY = "Bonjour {prenom},\n\n"
    . "Nous avons bien reçu votre demande concernant la franchise L'Atelier By, et nous vous en remercions.\n\n"
    . "Un membre de notre équipe vous contactera dans les 48 heures pour en discuter avec vous.\n\n"
    . "Récapitulatif de votre demande :\n"
    . "· Emplacement souhaité : {emplacement}\n"
    . "· Téléphone : {telephone}\n\n"
    . "{acces_portail}\n\n"
    . "À très bientôt,\nL'équipe L'Atelier By\nfranchise@atelierby.be — 0486.13.25.77";
const LEAD_NOTIFY_SUBJECT = 'Nouvelle demande franchise — {prenom} {nom}';
const LEAD_NOTIFY_BODY = "Une nouvelle demande vient d'arriver par la page franchise.\n\n"
    . "· Nom : {prenom} {nom}\n· E-mail : {email}\n· Téléphone : {telephone}\n"
    . "· Emplacement souhaité : {emplacement}\n\nMessage :\n{message}\n\n"
    . "La fiche est déjà créée dans le CRM, à l'étape « Dossier reçu ».";

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = array_map('trim', explode(',', (string) ($config['cors_origins'] ?? '')));
if ($origin && in_array($origin, $allowed, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
}
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }

function out($d, int $c = 200): void { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

/**
 * Opportunités disponibles cochées « proposé sur la page franchise » dans le CRM.
 * Source : cd_opportunities, la table qui liste déjà les emplacements et leur statut.
 * Retourne [] si la colonne n'existe pas encore — la landing garde sa liste de secours.
 */
/**
 * Cache de géocodage de la landing (adresse → coordonnées).
 *
 * Nominatim (OpenStreetMap) impose une requête par seconde et n'aime pas qu'on
 * lui redemande sans cesse la même adresse. On garde donc chaque réponse, y
 * compris les échecs (ok = 0) : une adresse introuvable ne doit pas relancer un
 * appel réseau à chaque visite de la page.
 */
function fl_geo_ensure(PDO $pdo): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS fl_geo_cache (
            id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            query      VARCHAR(190) NOT NULL,
            lat        DECIMAL(9,6) NULL,
            lng        DECIMAL(9,6) NULL,
            ok         TINYINT(1)   NOT NULL DEFAULT 0,
            created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_fl_geo_query (query)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { /* sans cache, la carte se limitera au budget réseau */ }
}

/**
 * Adresse → ['lat','lng'], le cache d'abord. $budget est décrémenté à chaque
 * appel réseau réellement lancé : une page qui découvre trente magasins d'un
 * coup n'attendra pas trente secondes, elle en résoudra quelques-uns et les
 * suivants viendront aux visites d'après, une fois le cache rempli.
 */
/**
 * GET tout simple, par cURL d'abord.
 *
 * Beaucoup d'hébergements mutualisés désactivent `allow_url_fopen` : sur ces
 * serveurs, `file_get_contents('https://…')` échoue toujours, sans un mot, et
 * le géocodage n'aurait jamais pu aboutir. cURL est presque toujours là ;
 * `file_get_contents` reste le filet de sécurité. Rend null en cas d'échec.
 */
function fl_http_get(string $url, int $timeout = 6): ?string
{
    $ua = 'AtelierBy-Landing/1.0 (recrutement@atelierby.be)';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => $ua,
        ]);
        $out = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (is_string($out) && $code >= 200 && $code < 300) return $out;
        return null;
    }
    if (!ini_get('allow_url_fopen')) return null;
    $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'header' => 'User-Agent: ' . $ua . "\r\n"]]);
    $raw = @file_get_contents($url, false, $ctx);
    return is_string($raw) && $raw !== '' ? $raw : null;
}

function fl_geo_lookup(PDO $pdo, string $q, int &$budget): ?array
{
    static $dernier = 0.0;
    $q = mb_substr(trim(preg_replace('/\s+/', ' ', $q)), 0, 190);
    if ($q === '') return null;
    fl_geo_ensure($pdo);
    $aRetenter = false;
    try {
        $st = $pdo->prepare('SELECT lat, lng, ok, created_at FROM fl_geo_cache WHERE query = ?');
        $st->execute([$q]);
        if ($r = $st->fetch()) {
            if ((int) $r['ok'] === 1 && $r['lat'] !== null) return ['lat' => (float) $r['lat'], 'lng' => (float) $r['lng']];
            // Un échec n'est pas définitif : coupure réseau, service momentanément
            // indisponible, adresse corrigée depuis. On retente au bout d'une
            // semaine plutôt que de condamner l'adresse pour toujours.
            if (strtotime((string) $r['created_at']) > time() - 7 * 86400) return null;
            $aRetenter = true;
        }
    } catch (Throwable $e) { return null; }
    if ($budget <= 0) return null;
    $budget--;
    // Politesse Nominatim : au plus une requête réseau par seconde.
    $attente = 1.05 - (microtime(true) - $dernier);
    if ($attente > 0) usleep((int) ($attente * 1000000));
    $dernier = microtime(true);
    $url = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=be&q=' . rawurlencode($q);
    $lat = null; $lng = null; $ok = 0;
    try {
        $raw = fl_http_get($url);
        $d = $raw !== null ? json_decode($raw, true) : null;
        if (is_array($d) && isset($d[0]['lat'], $d[0]['lon'])) { $lat = (float) $d[0]['lat']; $lng = (float) $d[0]['lon']; $ok = 1; }
    } catch (Throwable $e) { /* réseau : on mémorise l'échec */ }
    try {
        if ($aRetenter) {
            $pdo->prepare('UPDATE fl_geo_cache SET lat = ?, lng = ?, ok = ?, created_at = NOW() WHERE query = ?')
                ->execute([$lat, $lng, $ok, $q]);
        } else {
            $pdo->prepare('INSERT IGNORE INTO fl_geo_cache (query, lat, lng, ok) VALUES (?,?,?,?)')->execute([$q, $lat, $lng, $ok]);
        }
    } catch (Throwable $e) { /* cache best-effort */ }
    return $ok ? ['lat' => $lat, 'lng' => $lng] : null;
}

/**
 * Magasins ouverts du réseau, lus dans la table maison `shops`.
 *
 * Elle n'appartient pas à ce projet : ses colonnes peuvent porter d'autres
 * noms que les nôtres. On cherche donc les candidats habituels pour chaque
 * information, et on se tait si la table manque — une carte incomplète vaut
 * mieux qu'une carte fausse ou qu'une page en erreur.
 *
 * Cette table ne porte PAS de coordonnées : elle a une ligne d'adresse. On
 * géocode donc l'adresse (résultat mis en cache définitivement), tout en
 * acceptant des colonnes lat/lng si elles apparaissent un jour.
 */
function landing_shops(PDO $pdo, int &$budget): array
{
    // La table peut vivre dans une autre base sur le même serveur.
    $tables = ['shops', 'atelier_db.shops'];
    foreach ($tables as $table) {
        try {
            $cols = [];
            foreach ($pdo->query('SHOW COLUMNS FROM ' . $table) as $c) $cols[strtolower((string) $c['Field'])] = (string) $c['Field'];
            if (!$cols) continue;
            $trouve = function (array $noms) use ($cols) {
                foreach ($noms as $n) if (isset($cols[$n])) return $cols[$n];
                return null;
            };
            /** Repêchage par motif : `address_line`, `adresse_ligne_1`, `zip_code`… */
            $contient = function (array $motifs) use ($cols) {
                foreach ($cols as $bas => $vrai) {
                    foreach ($motifs as $m) if (strpos($bas, $m) !== false) return $vrai;
                }
                return null;
            };
            $lat = $trouve(['lat', 'latitude']);
            $lng = $trouve(['lng', 'lon', 'longitude']);
            $nom = $trouve(['name', 'nom', 'shop', 'magasin', 'title', 'libelle']);
            $ville = $trouve(['city', 'ville', 'commune', 'town']) ?? $contient(['city', 'ville', 'commune']);
            $cp = $trouve(['zip', 'postal_code', 'postcode', 'cp', 'code_postal']) ?? $contient(['zip', 'postal', 'postcode']);
            $adresse = $trouve(['address_line', 'address_line_1', 'addressline', 'adresse_ligne', 'address', 'adresse', 'street', 'rue'])
                ?? $contient(['address', 'adresse', 'street', 'rue']);
            $actif = $trouve(['active', 'actif', 'is_active', 'is_open', 'opened', 'published', 'visible', 'en_ligne']);
            if (!$adresse && !$ville && !$lat) return [];   // rien qui permette de situer un magasin

            $sel = [];
            $sel[] = ($lat ? $lat : 'NULL') . ' AS la';
            $sel[] = ($lng ? $lng : 'NULL') . ' AS lo';
            $sel[] = ($nom ? $nom : "''") . ' AS nom';
            $sel[] = ($ville ? $ville : "''") . ' AS ville';
            $sel[] = ($cp ? $cp : "''") . ' AS cp';
            $sel[] = ($adresse ? $adresse : "''") . ' AS adresse';
            $sql = 'SELECT ' . implode(', ', $sel) . ' FROM ' . $table
                 . ($actif ? ' WHERE ' . $actif . ' = 1' : '');
            $lignes = $pdo->query($sql)->fetchAll();
            $out = [];
            foreach ($lignes as $r) {
                $ville = trim((string) $r['ville']);
                $nomMag = trim((string) $r['nom']);
                $adr = trim((string) $r['adresse']);
                $cpv = trim((string) $r['cp']);
                $la = $r['la']; $lo = $r['lo'];
                if ($la === null || $lo === null) {
                    // « rue, 1000 Ville, Belgique » — sans rue, la ville suffit à
                    // poser le magasin au bon endroit sur une carte du pays.
                    $q = trim(implode(', ', array_filter([$adr, trim($cpv . ' ' . $ville), 'Belgique'])), ' ,');
                    $pt = $q === '' ? null : fl_geo_lookup($pdo, $q, $budget);
                    if (!$pt) continue;                 // pas encore résolue : elle viendra
                    $la = $pt['lat']; $lo = $pt['lng'];
                }
                $out[] = [
                    'ville' => $ville !== '' ? $ville : $nomMag,
                    'lieu' => ($ville !== '' && $nomMag !== '' && $nomMag !== $ville) ? $nomMag : '',
                    'meta' => trim($adr),
                    'famille' => 'ouvert',
                    'lat' => (float) $la, 'lng' => (float) $lo,
                ];
            }
            return $out;
        } catch (Throwable $e) { continue; }        // table absente ici : on essaie la suivante
    }
    return [];
}

/**
 * Implantations du CRM (`crm_loc`) : les points de vente autres qu'ouverts.
 *
 * C'est cette table qui porte le statut du dossier, donc la couleur de la
 * punaise. Elle est repérée par son code postal (`crm_loc_code_postal`) —
 * une implantation en négociation n'a pas toujours d'adresse arrêtée, mais
 * elle a toujours sa commune.
 *
 * `ferme` n'apparaît pas : un magasin fermé n'est pas le réseau qu'on montre.
 */
function landing_implantations(PDO $pdo, int &$budget): array
{
    // Statut du dossier → famille de la carte (couleur + libellé de la légende).
    $FAMILLES = [
        'ouvert' => 'ouvert',
        'signe' => 'bientot', 'signé' => 'bientot', 'en_travaux' => 'bientot', 'travaux' => 'bientot',
        'prospect' => 'recherche',
    ];
    try {
        $rows = $pdo->query(
            'SELECT crm_loc_statut, crm_loc_code_postal, crm_loc_ville, crm_loc_nom,
                    crm_loc_adresse, crm_loc_latitude, crm_loc_longitude, crm_loc_opp_id
               FROM crm_loc ORDER BY crm_loc_ville, crm_loc_code'
        )->fetchAll();
    } catch (Throwable $e) { return []; }   // table absente : la carte se passe d'elle
    $out = [];
    foreach ($rows as $r) {
        $statut = strtolower(trim((string) ($r['crm_loc_statut'] ?? '')));
        $famille = $FAMILLES[$statut] ?? null;
        if ($famille === null) continue;
        $cp = trim((string) ($r['crm_loc_code_postal'] ?? ''));
        $ville = trim((string) ($r['crm_loc_ville'] ?? ''));
        $nom = trim((string) ($r['crm_loc_nom'] ?? ''));
        $la = $r['crm_loc_latitude']; $lo = $r['crm_loc_longitude'];
        if ($la === null || $lo === null) {
            $q = trim($cp . ' ' . $ville);
            if ($q === '') continue;                    // ni code postal ni commune
            $pt = fl_geo_lookup($pdo, $q . ', Belgique', $budget);
            if (!$pt) continue;                         // pas encore résolue : elle viendra
            $la = $pt['lat']; $lo = $pt['lng'];
        }
        $out[] = [
            'ville' => $ville !== '' ? $ville : ($cp !== '' ? $cp : $nom),
            'lieu' => ($nom !== '' && $nom !== $ville) ? $nom : '',
            'meta' => trim((string) ($r['crm_loc_adresse'] ?? '')),
            'famille' => $famille,
            'lat' => (float) $la, 'lng' => (float) $lo,
            // sert au dédoublonnage : un emplacement déjà publié côté CRM
            'oppId' => $r['crm_loc_opp_id'] !== null ? (int) $r['crm_loc_opp_id'] : null,
            'cle' => mb_strtolower($cp . '|' . $ville),
        ];
    }
    return $out;
}

/**
 * Emplacements qu'un candidat peut choisir : la liste de la landing ET la
 * liste déroulante du formulaire.
 *
 * Deux sources, comme la carte : les opportunités publiées depuis l'écran
 * « Emplacements » (cd_opportunities) et les implantations en prospection
 * (crm_loc, statut `prospect`). La liste ne lisait que la première — la carte
 * montrait donc des punaises bordeaux qu'on ne retrouvait ni dans la liste ni
 * dans le menu déroulant, et le visiteur ne pouvait pas les demander.
 */
function landing_zones(PDO $pdo): array
{
    $out = [];
    $vusOpp = [];
    $vusNom = [];
    try {
        $rows = $pdo->query(
            "SELECT * FROM cd_opportunities
              WHERE kind = 'avail' AND on_landing = 1 AND archived = 0 ORDER BY position"
        )->fetchAll();
        foreach ($rows as $o) {
            $nom = trim(trim((string) $o['city']) . ' — ' . trim((string) $o['spot']), ' —');
            if ($nom === '') continue;
            $vusOpp[(int) $o['id']] = true;
            $vusNom[mb_strtolower($nom)] = true;
            $out[] = [
                'name' => $nom,
                'meta' => trim(trim((string) ($o['surface'] ?? '')) . ' · ' . trim((string) ($o['completion'] ?? '')), ' ·'),
                // coordonnées pour la carte (null tant qu'elles ne sont pas renseignées)
                'lat' => isset($o['lat']) && $o['lat'] !== null ? (float) $o['lat'] : null,
                'lng' => isset($o['lng']) && $o['lng'] !== null ? (float) $o['lng'] : null,
            ];
        }
    } catch (Throwable $e) { /* table absente : on continue avec les implantations */ }

    try {
        $rows = $pdo->query(
            "SELECT crm_loc_nom, crm_loc_ville, crm_loc_code_postal, crm_loc_adresse,
                    crm_loc_latitude, crm_loc_longitude, crm_loc_opp_id
               FROM crm_loc
              WHERE LOWER(crm_loc_statut) = 'prospect'
              ORDER BY crm_loc_ville, crm_loc_code"
        )->fetchAll();
        foreach ($rows as $r) {
            // Déjà publiée depuis l'écran « Emplacements » : une seule entrée.
            if ($r['crm_loc_opp_id'] !== null && isset($vusOpp[(int) $r['crm_loc_opp_id']])) continue;
            $ville = trim((string) ($r['crm_loc_ville'] ?? ''));
            $lieu = trim((string) ($r['crm_loc_nom'] ?? ''));
            $cp = trim((string) ($r['crm_loc_code_postal'] ?? ''));
            $nom = $ville !== '' && $lieu !== '' && $lieu !== $ville ? $ville . ' — ' . $lieu : ($ville !== '' ? $ville : $lieu);
            if ($nom === '' || isset($vusNom[mb_strtolower($nom)])) continue;
            $vusNom[mb_strtolower($nom)] = true;
            $out[] = [
                'name' => $nom,
                'meta' => trim((string) ($r['crm_loc_adresse'] ?? '')) ?: $cp,
                'lat' => $r['crm_loc_latitude'] !== null ? (float) $r['crm_loc_latitude'] : null,
                'lng' => $r['crm_loc_longitude'] !== null ? (float) $r['crm_loc_longitude'] : null,
            ];
        }
    } catch (Throwable $e) { /* table absente : la liste garde les opportunités */ }
    return $out;
}

/**
 * Diapositives du carrousel « En images » (fl_photos, gérées depuis le CRM).
 * Retourne [] si la table n'existe pas encore — la landing garde sa liste de secours.
 */
/** La table du carrousel existe-t-elle (migration importée) ? */
function landing_table_ready(string $table): bool
{
    try {
        db()->query('SELECT 1 FROM `' . $table . '` LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function landing_photos(PDO $pdo): array
{
    try {
        $rows = $pdo->query(
            'SELECT src, tint, img_w, title_fr, sub_fr, title_nl, sub_nl
               FROM fl_photos WHERE active = 1 ORDER BY position, id'
        )->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    return array_map(fn($r) => [
        'src' => (string) $r['src'], 'tint' => (string) ($r['tint'] ?? ''), 'w' => (string) ($r['img_w'] ?? ''),
        'fr' => (string) $r['title_fr'], 'sfr' => (string) ($r['sub_fr'] ?? ''),
        'nl' => (string) ($r['title_nl'] ?? ''), 'snl' => (string) ($r['sub_nl'] ?? ''),
    ], $rows);
}

/**
 * Vidéos du carrousel « En vidéo » (fl_videos, gérées depuis le CRM, 5 max).
 * Retourne [] si la table n'existe pas encore — la landing garde sa liste de secours.
 */
function landing_videos(PDO $pdo): array
{
    try {
        // SELECT * : la colonne « portrait » peut manquer tant que la
        // migration landing-videos-portrait.sql n'est pas importée.
        $rows = $pdo->query(
            'SELECT * FROM fl_videos WHERE active = 1 ORDER BY position, id LIMIT 5'
        )->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    return array_map(fn($r) => [
        'url' => (string) ($r['url'] ?? ''),
        'fr' => (string) $r['title_fr'], 'sfr' => (string) ($r['sub_fr'] ?? ''),
        'nl' => (string) ($r['title_nl'] ?? ''), 'snl' => (string) ($r['sub_nl'] ?? ''),
        'portrait' => (bool) ($r['portrait'] ?? 0),
    ], $rows);
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = preg_replace('#^.*/api#', '', $path);
$path = '/' . trim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET' && $path === '/zones') {
    out(['zones' => landing_zones(db())]);
}
/**
 * Carte du réseau : les magasins ouverts et les emplacements en recherche.
 *
 * Deux familles, une seule requête, et seulement ce que le CRM a choisi de
 * publier (« Sur le site ») et su géolocaliser — un point sans coordonnées ne
 * se place nulle part, l'omettre vaut mieux que le poser au hasard.
 */
/**
 * Auto-diagnostic de la carte (`/map?diag=1`).
 *
 * Une carte vide peut l'être pour cinq raisons — table absente, aucune ligne,
 * statut hors périmètre, adresse jamais géocodée, appels réseau interdits par
 * l'hébergeur. De l'extérieur elles se ressemblent toutes. Cette réponse les
 * distingue en un coup d'œil : uniquement des compteurs, aucune adresse ni
 * nom de client.
 */
function landing_map_diag(PDO $pdo): array
{
    $d = ['reseau' => [
        'curl' => function_exists('curl_init'),
        'allow_url_fopen' => (bool) ini_get('allow_url_fopen'),
    ]];
    // Un appel réel : c'est la seule preuve qui vaille.
    $t = microtime(true);
    $essai = fl_http_get('https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=be&q=' . rawurlencode('1000 Bruxelles, Belgique'));
    $d['reseau']['appel_test'] = $essai !== null ? 'ok' : 'échec';
    $d['reseau']['ms'] = (int) ((microtime(true) - $t) * 1000);

    foreach (['shops', 'atelier_db.shops'] as $t2) {
        try {
            $n = (int) $pdo->query('SELECT COUNT(*) FROM ' . $t2)->fetchColumn();
            $cols = [];
            foreach ($pdo->query('SHOW COLUMNS FROM ' . $t2) as $c) $cols[] = strtolower((string) $c['Field']);
            $d['shops'] = ['table' => $t2, 'lignes' => $n, 'colonnes' => $cols];
            break;
        } catch (Throwable $e) { /* table absente ici */ }
    }
    if (!isset($d['shops'])) $d['shops'] = ['table' => null];

    try {
        $st = $pdo->query('SELECT crm_loc_statut s, COUNT(*) n,
                                  SUM(crm_loc_code_postal IS NULL OR crm_loc_code_postal = "") sans_cp
                             FROM crm_loc GROUP BY crm_loc_statut');
        $d['crm_loc'] = [];
        foreach ($st as $r) $d['crm_loc'][(string) $r['s']] = ['lignes' => (int) $r['n'], 'sans_code_postal' => (int) $r['sans_cp']];
    } catch (Throwable $e) { $d['crm_loc'] = 'table absente'; }

    try {
        $d['cache_geo'] = [
            'total' => (int) $pdo->query('SELECT COUNT(*) FROM fl_geo_cache')->fetchColumn(),
            'resolus' => (int) $pdo->query('SELECT COUNT(*) FROM fl_geo_cache WHERE ok = 1')->fetchColumn(),
        ];
    } catch (Throwable $e) { $d['cache_geo'] = 'cache absent'; }

    try {
        $d['emplacements_publies'] = (int) $pdo->query('SELECT COUNT(*) FROM cd_opportunities WHERE on_landing = 1 AND archived = 0')->fetchColumn();
    } catch (Throwable $e) { $d['emplacements_publies'] = 'colonne absente'; }
    return $d;
}

if ($method === 'GET' && $path === '/map') {
    // Les deux sources sont indépendantes : un CRM sans colonnes de coordonnées
    // ne doit pas effacer les magasins ouverts de la carte, et l'inverse non
    // plus. Chacune échoue pour son compte, en rendant une liste vide.
    try {
        $rows = db()->query(
            "SELECT id, city, spot, surface, completion, kind, lat, lng
               FROM cd_opportunities
              WHERE on_landing = 1 AND archived = 0
                AND lat IS NOT NULL AND lng IS NOT NULL
              ORDER BY city, position"
        )->fetchAll();
    } catch (Throwable $e) { $rows = []; }

    // Budget d'appels de géocodage pour CETTE visite, partagé par les sources :
    // une page qui découvre trente adresses d'un coup n'attendra pas trente
    // secondes, elle en résoudra quelques-unes et le cache fera le reste.
    $budget = 4;
    $points = [];
    // Le réseau ouvert vit dans sa propre table (atelier_db.shops), tenue hors
    // du CRM : c'est elle qui fait foi pour « nos magasins ». On la lit telle
    // qu'elle est — noms de colonnes détectés, table absente tolérée — plutôt
    // que d'exiger qu'elle ressemble à ce que le CRM attendrait.
    $magasins = landing_shops(db(), $budget);
    foreach ($magasins as $s) $points[] = $s;
    // Villes déjà tenues par `shops` : une implantation « ouvert » qui y
    // correspond ferait doublon avec le magasin réellement en activité.
    $villesOuvertes = [];
    foreach ($magasins as $s) $villesOuvertes[mb_strtolower(trim((string) $s['ville']))] = true;

    // Les autres punaises viennent des implantations du CRM : c'est leur statut
    // (crm_loc_statut) qui donne la couleur — prospect, bail signé, travaux.
    $vusOpp = [];
    foreach (landing_implantations(db(), $budget) as $i) {
        if ($i['famille'] === 'ouvert' && isset($villesOuvertes[mb_strtolower(trim((string) $i['ville']))])) continue;
        if ($i['oppId'] !== null) $vusOpp[$i['oppId']] = true;
        unset($i['oppId'], $i['cle']);
        $points[] = $i;
    }

    foreach ($rows as $r) {
        // Emplacement publié depuis l'écran « Emplacements » et sans fiche
        // d'implantation : sinon la même ville porterait deux punaises.
        if (isset($vusOpp[(int) $r['id']])) continue;
        $kind = (string) ($r['kind'] ?? '');
        // « Bail signé » et « travaux » sont des magasins à venir : ils ont leur
        // place sur la carte du réseau, mais pas la même couleur qu'un magasin
        // qui ouvre ses portes aujourd'hui.
        // Les magasins OUVERTS ne viennent pas d'ici : ils vivent dans `shops`.
        // Un emplacement du CRM est soit une ouverture engagée, soit une
        // recherche en cours.
        $famille = ($kind === 'signed' || $kind === 'works') ? 'bientot' : 'recherche';
        $points[] = [
            'ville' => trim((string) $r['city']),
            'lieu' => trim((string) ($r['spot'] ?? '')),
            'meta' => trim(trim((string) ($r['surface'] ?? '')) . ' · ' . trim((string) ($r['completion'] ?? '')), ' ·'),
            'famille' => $famille,
            'lat' => (float) $r['lat'], 'lng' => (float) $r['lng'],
        ];
    }
    if (!empty($_GET['diag'])) out(['points' => count($points), 'diag' => landing_map_diag(db())]);
    out(['points' => $points, 'ready' => true]);
}
if ($method === 'GET' && $path === '/photos') {
    // ready=false tant que la migration landing-photos.sql n'est pas importée :
    // le site garde alors ses visuels de secours au lieu d'une section vide.
    out(['photos' => landing_photos(db()), 'ready' => landing_table_ready('fl_photos')]);
}
if ($method === 'GET' && $path === '/videos') {
    out(['videos' => landing_videos(db()), 'ready' => landing_table_ready('fl_videos')]);
}
if ($method === 'GET' && $path === '/content') {
    // offre / chiffres clés / équipe édités dans le CRM (crm_settings, JSON) ;
    // null = rien d'enregistré, le site garde ses contenus par défaut.
    $dec = function (string $key) {
        $v = setting($key);
        $d = $v !== null ? json_decode($v, true) : null;
        return is_array($d) ? $d : null;
    };
    out(['offer' => $dec('landing_offer'), 'numbers' => $dec('landing_numbers'), 'team' => $dec('landing_team')]);
}

if (!($method === 'POST' && $path === '/lead')) {
    out(['error' => 'not_found', 'path' => $path], 404);
}

$b = json_decode(file_get_contents('php://input') ?: '[]', true);
if (!is_array($b)) $b = $_POST;
$first = trim((string) ($b['first'] ?? ''));
$last  = trim((string) ($b['last'] ?? ''));
$email = strtolower(trim((string) ($b['email'] ?? '')));
$phone = trim((string) ($b['phone'] ?? ''));
$message = trim((string) ($b['message'] ?? ''));
$zoneChoice = trim((string) ($b['zone'] ?? ''));
$zoneWish = mb_substr(trim((string) ($b['zoneWish'] ?? '')), 0, 160);

if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    out(['error' => 'invalid', 'message' => 'Prénom, nom et e-mail valides requis.'], 422);
}

$pdo = db();

// Seul un emplacement publié est accepté ; « emplacement de mon choix », vide ou
// valeur inconnue ⇒ localisation « En attente » (le CRM l'attribuera plus tard).
$names = array_column(landing_zones($pdo), 'name');
$zone = in_array($zoneChoice, $names, true) ? $zoneChoice : PENDING_ZONE;
if ($zone !== PENDING_ZONE) $zoneWish = '';

$pdo->beginTransaction();
try {
    // 1. raw lead
    $pdo->prepare('INSERT INTO fl_leads (first_name,last_name,email,phone,message,zone,zone_wish,source,created_at) VALUES (?,?,?,?,?,?,?,?,NOW())')
        ->execute([$first, $last, $email, $phone, $message, $zone, $zoneWish !== '' ? $zoneWish : null, 'franchise-landing']);

    // 2. portal account (idempotent on e-mail)
    $st = $pdo->prepare('SELECT id FROM cd_candidates WHERE email = ?');
    $st->execute([$email]);
    $existing = $st->fetchColumn();
    $account = ['email' => $email, 'created' => false, 'password' => null];
    if (!$existing) {
        $password = gen_password();
        $pdo->prepare(
            'INSERT INTO cd_candidates
               (first_name,last_name,email,password_hash,zone,level,current_step,completion,applied_on,interlocutor)
             VALUES (?,?,?,?,?,1,2,20,CURDATE(),?)'
        )->execute([$first, $last, $email, password_hash($password, PASSWORD_BCRYPT), $zone, 'Pierre Boseret']);
        $account = ['email' => $email, 'created' => true, 'password' => $password];
    }

    // 3. CRM candidate at stage 0 (skip if this e-mail is already tracked)
    $st = $pdo->prepare('SELECT 1 FROM crm_candidates WHERE email = ? LIMIT 1');
    $st->execute([$email]);
    if (!$st->fetchColumn()) {
        $pos = (int) $pdo->query('SELECT COALESCE(MAX(position),-1)+1 FROM crm_candidates')->fetchColumn();
        $pdo->prepare(
            'INSERT INTO crm_candidates (position,name,email,zone,stage_idx,waiting,updated_label)
             VALUES (?,?,?,?,0,0,?)'
        )->execute([$pos, trim($first . ' ' . $last), $email, $zone, "aujourd'hui"]);

        // la commune souhaitée est reprise en annotation pour l'équipe
        if ($zoneWish !== '') {
            $cid = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO crm_notes (candidate_id,position,body,is_private,author,date_label) VALUES (?,0,?,0,?,?)')
                ->execute([$cid, 'Emplacement souhaité : ' . $zoneWish, 'Formulaire site', "aujourd'hui"]);
        }
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('franchise api: ' . $e->getMessage());
    out(['error' => 'server_error'], 500);
}

// La demande est enregistrée : les e-mails partent ensuite, hors transaction,
// pour qu'un incident d'envoi ne fasse jamais perdre une candidature.
$mails = lead_mails($pdo, [
    'first' => $first, 'last' => $last, 'email' => $email,
    'phone' => $phone, 'message' => $message, 'zone' => $zone,
    'accountCreated' => $account['created'], 'accountPassword' => $account['password'],
]);

// Le mot de passe n'existant nulle part ailleurs que dans cet e-mail, un envoi
// qui échoue laisserait un espace candidat auquel personne ne peut se connecter.
// Dans ce cas on retire le compte tout juste créé : la candidature reste
// enregistrée (fl_leads + fiche CRM) et l'équipe voit l'échec dans la
// Messagerie. Le compte sera recréé au prochain envoi réussi.
$status = $account['created'] ? 'created' : 'existing';
if ($account['created'] && !$mails['candidate']) {
    try {
        $pdo->prepare('DELETE FROM cd_candidates WHERE email = ?')->execute([$email]);
        $status = 'pending';
    } catch (Throwable $e) { /* on garde le compte plutôt que de perdre la trace */ }
}

// Le mot de passe temporaire ne quitte JAMAIS le serveur par la réponse HTTP :
// il ne part que dans l'e-mail adressé au candidat. Sinon, n'importe qui
// pouvait soumettre le formulaire avec l'adresse d'un tiers, recevoir le mot de
// passe de l'espace ainsi créé et s'y connecter à sa place.
out([
    'ok' => true,
    'zone' => $zone,
    'mails' => $mails,
    // created = compte ouvert et identifiants envoyés · existing = le candidat en
    // avait déjà un · pending = l'e-mail n'est pas parti, l'équipe prend le relais.
    'account' => ['email' => $email, 'status' => $status],
    'portalUrl' => '/espace-candidat/',
]);

function gen_password(): string
{
    // Mot de passe temporaire lisible mais imprévisible : 10 signes tirés d'un
    // alphabet sans O/0/I/1 (~50 bits). L'ancien format « atelier-4821 » ne
    // comptait que 10 000 possibilités — tous les comptes du portail étaient
    // ouverts à qui les essayait.
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < 10; $i++) $out .= $alphabet[random_int(0, 31)];
    return $out;
}
