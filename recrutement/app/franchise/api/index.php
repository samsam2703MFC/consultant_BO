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
 *   La langue de la page (fr|nl|en) voyage avec la demande : elle est posée sur
 *   la fiche CRM (crm_candidates.lang) et l'accusé de réception part dans
 *   cette langue. GET /content, /photos, /videos, /zones acceptent ?lang=nl|en
 *   et complètent les textes que le CRM n'a saisis qu'en français.
 */
declare(strict_types=1);

// Production : jamais d'erreur PHP dans la réponse JSON — tout au log serveur.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);


require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
require_once __DIR__ . '/traduction.php';
require_once __DIR__ . '/meta_graph.php';
$config = require __DIR__ . '/config.php';

const PENDING_ZONE = 'En attente';

/* ---- Langue -----------------------------------------------------------------
 * Le français reste la seule source : le CRM ne saisit que le français (et,
 * pour certains contenus de la page, le néerlandais). L'anglais — et le
 * néerlandais manquant — se déduisent du français par tr_text (traduction.php,
 * partagé à l'identique avec le CRM et l'espace candidat). */

/** Langue demandée par la page (?lang=), 'fr' par défaut. */
function fl_req_lang(): string
{
    return tr_lang($_GET['lang'] ?? 'fr');
}

/**
 * Un texte de la base dans la langue de la page.
 *
 * Choix de performance : une page publique ne doit jamais attendre des
 * dizaines d'appels à l'IA. Le cache (crm_translations) sert tout ce qu'il
 * connaît ; le reste n'a droit qu'à un petit budget d'appels par requête
 * (FL_IA_MAX appels, FL_IA_SECONDES de cumul) — au-delà, le texte part en
 * français. Chaque traduction obtenue est gardée : la page se complète d'elle-
 * même au fil des visites. Pas de tâche de fond sur cet hébergement, d'où ce
 * plafond plutôt qu'un préchauffage asynchrone.
 */
const FL_IA_MAX = 12;
const FL_IA_SECONDES = 6.0;
function fl_tx($fr, string $lang): string
{
    $fr = (string) ($fr ?? '');
    $lang = tr_lang($lang);
    if ($lang === 'fr' || trim($fr) === '') return $fr;
    static $memo = [];
    static $appels = 0;
    static $duree = 0.0;
    $k = $lang . '|' . $fr;
    if (array_key_exists($k, $memo)) return $memo[$k];
    $r = tr_lookup(db(), $fr, $lang);
    if ($r) return $memo[$k] = (string) $r['txt'];
    if ($appels >= FL_IA_MAX || $duree >= FL_IA_SECONDES) return $memo[$k] = $fr;
    $appels++;
    $t0 = microtime(true);
    $out = tr_text(db(), $fr, $lang, true);   // repli français si l'IA échoue
    $duree += microtime(true) - $t0;
    return $memo[$k] = $out;
}

/**
 * Complète un contenu éditable du CRM pour la langue demandée.
 *
 * $champs : liste de [champ français, champ néerlandais, champ anglais]. En
 * anglais, le champ anglais reçoit la traduction du français ; en néerlandais,
 * seul un champ néerlandais LAISSÉ VIDE dans le CRM est complété — une
 * traduction saisie à la main l'emporte toujours.
 */
function fl_fill_lang(array $row, array $champs, string $lang): array
{
    if ($lang === 'fr') return $row;
    foreach ($champs as [$frKey, $nlKey, $enKey]) {
        if (!isset($row[$frKey]) || !is_string($row[$frKey]) || trim($row[$frKey]) === '') continue;
        // Sans lettre (« % », « € ») : rien à traduire, pas d'appel à l'IA.
        if (!preg_match('/\p{L}/u', $row[$frKey])) { if ($lang === 'en') $row[$enKey] = $row[$frKey]; continue; }
        if ($lang === 'en') $row[$enKey] = fl_tx($row[$frKey], 'en');
        elseif (trim((string) ($row[$nlKey] ?? '')) === '') $row[$nlKey] = fl_tx($row[$frKey], 'nl');
    }
    return $row;
}

/** Pose les colonnes `lang` (fiche CRM, compte portail, demande brute) si
 *  la migration du CRM n'est pas encore passée. HORS transaction : un ALTER
 *  TABLE valide implicitement la transaction en cours. */
function fl_lang_ensure(PDO $pdo): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    foreach (['crm_candidates', 'cd_candidates', 'fl_leads'] as $t) {
        try {
            if (!$pdo->query("SHOW COLUMNS FROM `$t` LIKE 'lang'")->fetch()) {
                $pdo->exec("ALTER TABLE `$t` ADD COLUMN lang CHAR(2) NOT NULL DEFAULT 'fr'");
            }
        } catch (Throwable $e) { /* posée entre-temps, ou table absente : sans gravité */ }
    }
}

/**
 * Textes FIXES de l'accusé de réception (bloc {acces_portail}). Relus, jamais
 * traduits par l'IA : il porte un identifiant et un mot de passe, rien ne doit
 * y être déformé. Dictionnaire local — traduction.php reste identique dans
 * les trois applications.
 */
function fl_t(string $key, string $lang, array $vars = []): string
{
    static $d = [
        'acces_titre' => ['fr' => 'Votre espace candidat personnel est ouvert :', 'nl' => 'Uw persoonlijke kandidatenruimte is geopend:', 'en' => 'Your personal candidate area is now open:'],
        'acces_adresse' => ['fr' => '· Adresse : {x}', 'nl' => '· Adres: {x}', 'en' => '· Address: {x}'],
        'acces_login' => ['fr' => '· Identifiant : {x}', 'nl' => '· Gebruikersnaam: {x}', 'en' => '· Username: {x}'],
        'acces_mdp' => ['fr' => '· Mot de passe temporaire : {x}', 'nl' => '· Tijdelijk wachtwoord: {x}', 'en' => '· Temporary password: {x}'],
        'acces_garder' => ['fr' => 'Conservez ce message : vous y suivrez chaque étape de votre parcours.', 'nl' => 'Bewaar dit bericht: u volgt er elke stap van uw traject.', 'en' => 'Keep this message: you will follow every step of your journey there.'],
        'acces_existant' => ['fr' => 'Retrouvez votre dossier à tout moment dans votre espace candidat : {portail} (identifiant : {login}).', 'nl' => 'Raadpleeg uw dossier op elk moment in uw kandidatenruimte: {portail} (gebruikersnaam: {login}).', 'en' => 'You can view your file at any time in your candidate area: {portail} (username: {login}).'],
        'vide' => ['fr' => '—', 'nl' => '—', 'en' => '—'],
        'invalid' => ['fr' => 'Prénom, nom et e-mail valides requis.', 'nl' => 'Geldige voornaam, naam en e-mailadres vereist.', 'en' => 'A valid first name, last name and e-mail address are required.'],
    ];
    $lang = tr_lang($lang);
    $s = $d[$key][$lang] ?? ($d[$key]['fr'] ?? $key);
    foreach ($vars as $k => $v) $s = str_replace('{' . $k . '}', (string) $v, $s);
    return $s;
}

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
    // Bloc d'accès dans la langue du candidat (dictionnaire relu, pas d'IA).
    $lang = tr_lang($v['lang'] ?? 'fr');
    if (!empty($v['accountCreated']) && !empty($v['accountPassword'])) {
        $acces = fl_t('acces_titre', $lang) . "\n"
            . fl_t('acces_adresse', $lang, ['x' => $portal]) . "\n"
            . fl_t('acces_login', $lang, ['x' => $v['email']]) . "\n"
            . fl_t('acces_mdp', $lang, ['x' => $v['accountPassword']]) . "\n"
            . fl_t('acces_garder', $lang);
    } else {
        $acces = fl_t('acces_existant', $lang, ['portail' => $portal, 'login' => $v['email']]);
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
    $origine = trim((string) ($v['origine'] ?? ''));
    if ($v['message'] !== '') {
        lead_log($pdo, [
            'prospect' => $prospect, 'direction' => 'entrant', 'to' => $team,
            'from' => $v['email'], 'subject' => $origine !== '' ? 'Réponses — ' . $origine : 'Message du formulaire franchise',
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
    // Accusé dans la langue de la page : le modèle (français) est traduit
    // AVANT d'y poser les variables — tr_text garde {prenom}, {acces_portail}…
    // intacts, ou rend le français tel quel si la traduction échoue. Seule la
    // première demande en néerlandais ou en anglais attend l'IA (quelques
    // secondes) ; les suivantes lisent le cache.
    $lang = tr_lang($v['lang'] ?? 'fr');
    $ackSubject = tr_text($pdo, $ackSubject, $lang);
    $ackBody    = tr_text($pdo, $ackBody, $lang);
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
    $sent['candidate'] = smtp_send($v['email'], $subject, $body, $err, [], mail_html_for($body, $lang));
    lead_log($pdo, [
        'prospect' => $prospect, 'direction' => 'sortant', 'to' => $v['email'],
        'from' => setting('smtp_from'), 'subject' => $subject, 'body' => $logBody,
        'status' => $sent['candidate'] ? 'envoye' : 'echec',
        'error' => $sent['candidate'] ? null : ($err ?: 'échec SMTP'),
    ]);

    // Notification interne : en français (l'équipe), avec la langue du candidat
    // quand ce n'est pas le français — c'est celle de tous ses e-mails à venir.
    // Le bloc d'accès éventuel y reste en français.
    $team_v = ['lang' => 'fr'] + $v;
    $subject = lead_fill(lead_tpl('lead_notify_subject', LEAD_NOTIFY_SUBJECT), $team_v);
    $body    = lead_fill(lead_tpl('lead_notify_body', LEAD_NOTIFY_BODY), $team_v);
    if ($lang !== 'fr') $body .= "\n\nLangue du candidat : " . tr_lang_label($lang) . '.';
    // Le modèle parle de « la page franchise » : une demande venue d'ailleurs
    // (formulaire Facebook) le dit en tête, sans toucher au modèle réglé.
    if ($origine !== '') $body = "Origine : $origine.\n\n" . $body;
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
                // Le nom reste tel quel (c'est la valeur renvoyée par le
                // formulaire) ; seule l'échéance, du texte libre, se traduit.
                'meta' => trim(trim((string) ($o['surface'] ?? '')) . ' · ' . fl_tx(trim((string) ($o['completion'] ?? '')), fl_req_lang()), ' ·'),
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
    fl_retenir_url_api(db());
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
            'meta' => trim(trim((string) ($r['surface'] ?? '')) . ' · ' . fl_tx(trim((string) ($r['completion'] ?? '')), fl_req_lang()), ' ·'),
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
    $lg = fl_req_lang();
    $photos = array_map(fn ($ph) => fl_fill_lang($ph, [['fr', 'nl', 'en'], ['sfr', 'snl', 'sen']], $lg), landing_photos(db()));
    out(['photos' => $photos, 'ready' => landing_table_ready('fl_photos')]);
}
if ($method === 'GET' && $path === '/videos') {
    $lg = fl_req_lang();
    $videos = array_map(fn ($v) => fl_fill_lang($v, [['fr', 'nl', 'en'], ['sfr', 'snl', 'sen']], $lg), landing_videos(db()));
    out(['videos' => $videos, 'ready' => landing_table_ready('fl_videos')]);
}
if ($method === 'GET' && $path === '/content') {
    // offre / chiffres clés / équipe édités dans le CRM (crm_settings, JSON) ;
    // null = rien d'enregistré, le site garde ses contenus par défaut.
    $dec = function (string $key) {
        $v = setting($key);
        $d = $v !== null ? json_decode($v, true) : null;
        return is_array($d) ? $d : null;
    };
    $offer = $dec('landing_offer');
    $numbers = $dec('landing_numbers');
    $team = $dec('landing_team');
    // Anglais (et néerlandais laissé vide) : déduits du français saisi dans le CRM.
    $lg = fl_req_lang();
    if ($lg !== 'fr') {
        if (is_array($offer)) {
            $offer = array_map(fn ($c) => is_array($c) ? fl_fill_lang($c, [['t', 'tNl', 'tEn'], ['b', 'bNl', 'bEn'], ['label', 'labelNl', 'labelEn']], $lg) : $c, $offer);
        }
        if (is_array($numbers)) {
            $numbers = fl_fill_lang($numbers, [['note', 'noteNl', 'noteEn']], $lg);
            if (isset($numbers['items']) && is_array($numbers['items'])) {
                $numbers['items'] = array_map(fn ($n) => is_array($n) ? fl_fill_lang($n, [['suffix', 'suffixNl', 'suffixEn'], ['label', 'labelNl', 'labelEn']], $lg) : $n, $numbers['items']);
            }
        }
        if (is_array($team)) {
            $team = array_map(function ($g) use ($lg) {
                if (!is_array($g)) return $g;
                $g = fl_fill_lang($g, [['label', 'labelNl', 'labelEn']], $lg);
                if (isset($g['members']) && is_array($g['members'])) {
                    $g['members'] = array_map(fn ($m) => is_array($m) ? fl_fill_lang($m, [['role', 'roleNl', 'roleEn']], $lg) : $m, $g['members']);
                }
                return $g;
            }, $team);
        }
    }
    out(['offer' => $offer, 'numbers' => $numbers, 'team' => $team]);
}

/* =========================================================================
 * Formulaires Facebook / Instagram (Meta Lead Ads) → candidats du CRM.
 *
 * Meta prévient par WEBHOOK (POST /meta/leads) qu'un formulaire vient d'être
 * rempli ; le webhook ne porte qu'un identifiant. On lit alors le lead par la
 * Graph API (jeton de la Page, réglé dans le CRM → Intégrations) et il suit
 * EXACTEMENT le chemin d'une demande de la page franchise
 * (fl_enregistrer_lead) : fiche CRM, compte espace candidat, langue du
 * formulaire, accusé de réception, notification à l'équipe.
 *
 * Garde-fous :
 *  · signature X-Hub-Signature-256 vérifiée avec le secret de l'application
 *    — un POST qui ne vient pas de Meta est refusé ;
 *  · un lead n'est créé qu'UNE fois (fl_meta_leads, clé = id du lead), même
 *    si Meta renvoie le webhook ou si le rattrapage le revoit ;
 *  · rattrapage (POST /meta/sync, jeton du cron du CRM) : relit les leads des
 *    derniers jours, au cas où un webhook se serait perdu ;
 *  · tout est journalisé (reçu, créé, déjà suivi, erreur et sa raison) :
 *    le CRM l'affiche dans Paramètres → Intégrations.
 * ========================================================================= */

/** L'adresse publique de cette API, retenue pour le CRM (il en déduit l'URL de rappel à donner à Meta). */
function fl_retenir_url_api(PDO $pdo): void
{
    $chemin = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    if (!preg_match('#^(.*?/api)(/|$)#', $chemin, $m)) return;
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '' || preg_match('#^(localhost|127\.|\[::1\])#', $host)) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $url = ($https ? 'https' : 'http') . '://' . $host . $m[1];
    if (setting('franchise_api_url') === $url) return;
    try {
        $pdo->prepare('INSERT INTO crm_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)')
            ->execute(['franchise_api_url', $url]);
    } catch (Throwable $e) { /* sans gravité */ }
}

function fl_setting_put(PDO $pdo, string $k, string $v): void
{
    try {
        $pdo->prepare('INSERT INTO crm_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)')->execute([$k, $v]);
    } catch (Throwable $e) { error_log("setting $k: " . $e->getMessage()); }
}

function fl_meta_ensure(PDO $pdo): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS fl_meta_leads (
            leadgen_id    VARCHAR(40)  NOT NULL PRIMARY KEY,
            status        VARCHAR(20)  NOT NULL DEFAULT \'recu\',
            via           VARCHAR(10)  NOT NULL DEFAULT \'webhook\',
            form_id       VARCHAR(40)  NULL,
            form_name     VARCHAR(255) NULL,
            campaign_name VARCHAR(255) NULL,
            ad_name       VARCHAR(255) NULL,
            platform      VARCHAR(20)  NULL,
            name          VARCHAR(200) NULL,
            email         VARCHAR(190) NULL,
            error         TEXT         NULL,
            created_time  DATETIME     NULL,
            received_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            processed_at  DATETIME     NULL,
            INDEX idx_fl_meta_received (received_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { error_log('fl_meta_leads: ' . $e->getMessage()); }
    // La campagne Meta d'une campagne du CRM : c'est par elle qu'un lead se
    // rattache sans dépendre d'un nom qu'on renommerait d'un côté seulement.
    try {
        if (!$pdo->query("SHOW COLUMNS FROM crm_campaigns LIKE 'meta_campaign_id'")->fetch()) {
            $pdo->exec('ALTER TABLE crm_campaigns ADD COLUMN meta_campaign_id VARCHAR(40) NULL');
        }
    } catch (Throwable $e) { /* table des campagnes absente : rattachement ignoré */ }
}

/**
 * La campagne du CRM d'un lead : par l'id Meta, sinon par le nom (et l'id
 * Meta est alors retenu), sinon créée — coût à 0, à compléter dans
 * Paramètres → Campagnes : le coût par lead de l'Analyse en dépend.
 */
function fl_meta_campagne(PDO $pdo, string $metaId, string $nom, string $plateforme): ?int
{
    if ($metaId === '' && $nom === '') return null;
    try {
        if ($metaId !== '') {
            $st = $pdo->prepare('SELECT id FROM crm_campaigns WHERE archived = 0 AND meta_campaign_id = ? LIMIT 1');
            $st->execute([$metaId]);
            $id = $st->fetchColumn();
            if ($id) return (int) $id;
        }
        if ($nom !== '') {
            $st = $pdo->prepare('SELECT id FROM crm_campaigns WHERE archived = 0 AND LOWER(TRIM(name)) = ? LIMIT 1');
            $st->execute([mb_strtolower(trim($nom))]);
            $id = $st->fetchColumn();
            if ($id) {
                if ($metaId !== '') $pdo->prepare('UPDATE crm_campaigns SET meta_campaign_id = ? WHERE id = ? AND meta_campaign_id IS NULL')->execute([$metaId, (int) $id]);
                return (int) $id;
            }
            $pos = (int) $pdo->query('SELECT COALESCE(MAX(position),0)+1 FROM crm_campaigns')->fetchColumn();
            $pdo->prepare('INSERT INTO crm_campaigns (position,name,ctype,platform,spend,created_by,meta_campaign_id) VALUES (?,?,?,?,0,?,?)')
                ->execute([$pos, mb_substr($nom, 0, 160), 'Acquisition', $plateforme, 'Facebook Lead Ads', $metaId !== '' ? $metaId : null]);
            return (int) $pdo->lastInsertId();
        }
    } catch (Throwable $e) { error_log('meta campagne: ' . $e->getMessage()); }
    return null;
}

/**
 * Lit un lead chez Meta et en fait une candidature. Idempotent : un lead déjà
 * traité (« ok », « existant ») n'est jamais recréé ; un lead en erreur est
 * retenté au passage suivant.
 *
 * @return string ok | existant | deja | erreur
 */
function fl_meta_traiter(PDO $pdo, string $leadId, string $via): string
{
    fl_meta_ensure($pdo);
    $leadId = preg_replace('/[^0-9]/', '', $leadId);
    if ($leadId === '') return 'erreur';
    try {
        $pdo->prepare('INSERT IGNORE INTO fl_meta_leads (leadgen_id, status, via) VALUES (?, \'recu\', ?)')->execute([$leadId, $via]);
        // Verrou : seul l'appel qui fait passer le lead à « en cours » le traite
        // (Meta peut envoyer deux fois le même webhook, à quelques ms d'écart).
        $st = $pdo->prepare('UPDATE fl_meta_leads SET status = \'encours\', via = ? WHERE leadgen_id = ? AND (status IN (\'recu\', \'erreur\') OR (status = \'encours\' AND received_at < NOW() - INTERVAL 10 MINUTE))');
        $st->execute([$via, $leadId]);
        if ($st->rowCount() === 0) return 'deja';
    } catch (Throwable $e) { error_log('meta verrou: ' . $e->getMessage()); return 'erreur'; }

    $fin = function (string $status, array $f = []) use ($pdo, $leadId): string {
        $cols = ['status' => $status, 'processed_at' => date('Y-m-d H:i:s')] + $f;
        $set = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($cols)));
        try { $pdo->prepare("UPDATE fl_meta_leads SET $set WHERE leadgen_id = ?")->execute([...array_values($cols), $leadId]); }
        catch (Throwable $e) { error_log('meta journal: ' . $e->getMessage()); }
        return $status;
    };

    $jeton = (string) setting('meta_page_token');
    if ($jeton === '') return $fin('erreur', ['error' => "Jeton de la Page absent (CRM → Paramètres → Intégrations → Facebook)."]);

    // Les champs de la publicité (campagne, annonce) demandent une permission
    // de plus : sans elle, on lit le lead sans eux plutôt que de le perdre.
    // (ads_management, selon la doc Meta) : sans elle, on lit le lead sans eux.
    $r = meta_graph('GET', $leadId, ['fields' => 'created_time,field_data,custom_disclaimer_responses,form_id,ad_id,ad_name,campaign_id,campaign_name,platform,is_organic'], $jeton);
    if (!$r['ok']) $r = meta_graph('GET', $leadId, ['fields' => 'created_time,field_data,custom_disclaimer_responses,form_id,platform,is_organic'], $jeton);
    if (!$r['ok']) return $fin('erreur', ['error' => mb_substr((string) $r['error'], 0, 2000)]);
    $lead = $r['data'];

    $formId = preg_replace('/[^0-9]/', '', (string) ($lead['form_id'] ?? ''));
    $form = $formId !== '' ? meta_graph('GET', $formId, ['fields' => 'name,locale'], $jeton) : ['ok' => false, 'data' => []];
    $formName = $form['ok'] ? trim((string) ($form['data']['name'] ?? '')) : '';
    $lang = meta_lang($form['ok'] ? (string) ($form['data']['locale'] ?? '') : '');
    $plateforme = strtolower((string) ($lead['platform'] ?? '')) === 'ig' ? 'Instagram' : 'Facebook';
    $campagne = trim((string) ($lead['campaign_name'] ?? ''));
    $annonce = trim((string) ($lead['ad_name'] ?? ''));

    [$flat, $qa] = meta_lead_fields((array) ($lead['field_data'] ?? []));
    $email = strtolower(meta_pick($flat, ['email', 'e-mail', 'e_mail', 'work_email', 'adresse_e-mail']));
    $first = meta_pick($flat, ['first_name', 'prénom', 'prenom', 'voornaam']);
    $last = meta_pick($flat, ['last_name', 'nom', 'nom_de_famille', 'achternaam']);
    if ($first === '' && $last === '') {
        $full = preg_split('/\s+/u', meta_pick($flat, ['full_name', 'nom_complet', 'volledige_naam', 'name']), 2) ?: [];
        $first = trim((string) ($full[0] ?? ''));
        $last = trim((string) ($full[1] ?? ''));
    }
    $phone = meta_pick($flat, ['phone_number', 'phone', 'téléphone', 'telephone', 'work_phone_number', 'gsm']);
    $ville = meta_pick($flat, ['city', 'ville', 'gemeente', 'stad']);
    $cp = meta_pick($flat, ['zip', 'zip_code', 'post_code', 'postal_code', 'code_postal', 'postcode']);
    $standard = ['email', 'e-mail', 'e_mail', 'work_email', 'adresse_e-mail', 'first_name', 'prénom', 'prenom', 'voornaam', 'last_name', 'nom', 'nom_de_famille', 'achternaam',
        'full_name', 'nom_complet', 'volledige_naam', 'name', 'phone_number', 'phone', 'téléphone', 'telephone', 'work_phone_number', 'gsm'];
    // L'emplacement visé : une question qui en parle, sinon la ville du profil.
    $zoneWish = '';
    $reponses = [];
    foreach ($qa as [$k, $v]) {
        if (in_array($k, $standard, true) || $v === '') continue;
        if ($zoneWish === '' && preg_match('/emplacement|localisation|locatie|location|commune|gemeente|r[ée]gion|ville_souhait|o[uù]_/u', $k)) $zoneWish = $v;
        $reponses[] = meta_question_label($k) . ' : ' . $v;
    }
    if ($zoneWish === '') $zoneWish = trim($cp . ' ' . $ville);
    // Cases facultatives (consentements) : hors de field_data selon Meta —
    // gardées sur la fiche, c'est la trace de ce que la personne a accepté.
    foreach ((array) ($lead['custom_disclaimer_responses'] ?? []) as $cb) {
        if (!is_array($cb) || empty($cb['checkbox_key'])) continue;
        $reponses[] = 'Case « ' . meta_question_label((string) $cb['checkbox_key']) . ' » : ' . (!empty($cb['is_checked']) ? 'cochée' : 'non cochée');
    }
    $nom = trim($first . ' ' . $last);
    $journal = ['form_id' => $formId ?: null, 'form_name' => $formName !== '' ? mb_substr($formName, 0, 255) : null,
        'campaign_name' => $campagne !== '' ? mb_substr($campagne, 0, 255) : null, 'ad_name' => $annonce !== '' ? mb_substr($annonce, 0, 255) : null,
        'platform' => $plateforme, 'name' => $nom !== '' ? mb_substr($nom, 0, 200) : null, 'email' => $email !== '' ? mb_substr($email, 0, 190) : null,
        'created_time' => !empty($lead['created_time']) ? date('Y-m-d H:i:s', strtotime((string) $lead['created_time']) ?: time()) : null];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return $fin('erreur', $journal + ['error' => "Lead sans e-mail valide : il ne peut pas devenir une fiche. Ajoutez la question « E-mail » au formulaire Meta."]);
    if ($first === '') $first = $nom !== '' ? $nom : strstr($email, '@', true);

    // Un emplacement publié dont le nom est cité : on le prend tel quel.
    $zoneChoisie = '';
    if ($zoneWish !== '') {
        foreach (array_column(landing_zones($pdo), 'name') as $z) {
            if (mb_strtolower(trim($z)) === mb_strtolower($zoneWish) || ($ville !== '' && mb_stripos($z, $ville) === 0)) { $zoneChoisie = $z; break; }
        }
    }
    $campId = fl_meta_campagne($pdo, preg_replace('/[^0-9]/', '', (string) ($lead['campaign_id'] ?? '')), $campagne, $plateforme);
    $origine = "formulaire $plateforme" . ($formName !== '' ? " « $formName »" : '') . ($campagne !== '' ? ", campagne « $campagne »" : '');
    $note = "Lead $plateforme" . ($formName !== '' ? " — formulaire « $formName »" : '')
        . ($campagne !== '' ? "\nCampagne : $campagne" : '') . ($annonce !== '' ? "\nPublicité : $annonce" : '')
        . (!empty($lead['is_organic']) ? "\n(lead organique, sans publicité)" : '')
        . ($reponses ? "\n\n" . implode("\n", $reponses) : '');

    $res = fl_enregistrer_lead($pdo, [
        'first' => $first, 'last' => $last, 'email' => $email, 'phone' => $phone,
        'message' => implode("\n", $reponses), 'zone' => $zoneChoisie, 'zoneWish' => mb_substr($zoneWish, 0, 160),
        // La langue du formulaire est celle dans laquelle la personne a lu
        // l'annonce : un choix, pas une détection.
        'lang' => $lang, 'langExplicit' => $lang !== 'fr',
        'source' => 'facebook', 'auteur' => 'Formulaire ' . $plateforme, 'note' => $note, 'origine' => $origine,
        'crm' => ['phone' => $phone, 'first_name' => $first, 'last_name' => $last, 'source' => $plateforme . ($formName !== '' ? ' — ' . mb_substr($formName, 0, 90) : ''), 'campaign_id' => $campId],
    ]);
    if ($res === null) return $fin('erreur', $journal + ['error' => "Enregistrement impossible (base de données) — sera retenté au prochain rattrapage."]);
    return $fin($res['crmExisting'] ? 'existant' : 'ok', $journal + ['error' => null]);
}

/** Rattrapage : relit les leads des `$jours` derniers jours de tous les formulaires de la Page. */
function fl_meta_rattrapage(PDO $pdo, int $jours): array
{
    fl_meta_ensure($pdo);
    $jeton = (string) setting('meta_page_token');
    $page = preg_replace('/[^0-9]/', '', (string) setting('meta_page_id'));
    if ($jeton === '' || $page === '') return ['ok' => false, 'error' => "ID de la Page ou jeton absent (CRM → Paramètres → Intégrations → Facebook)."];
    $depuis = time() - max(1, min(90, $jours)) * 86400;
    $bilan = ['ok' => true, 'formulaires' => 0, 'vus' => 0, 'crees' => 0, 'existants' => 0, 'deja' => 0, 'erreurs' => 0, 'error' => null];
    $forms = [];
    $r = meta_graph('GET', "$page/leadgen_forms", ['fields' => 'id,name', 'limit' => 100], $jeton);
    for ($n = 0; $r['ok'] && $n < 5; $n++) {
        foreach ((array) ($r['data']['data'] ?? []) as $f) if (!empty($f['id'])) $forms[] = (string) $f['id'];
        $next = (string) ($r['data']['paging']['next'] ?? '');
        if ($next === '') break;
        $r = meta_graph('GET', $next);
    }
    if (!$r['ok']) return ['ok' => false, 'error' => $r['error']] + $bilan;
    $bilan['formulaires'] = count($forms);
    $faits = 0;
    foreach ($forms as $fid) {
        $q = meta_graph('GET', "$fid/leads", ['fields' => 'id,created_time', 'limit' => 100,
            'filtering' => json_encode([['field' => 'time_created', 'operator' => 'GREATER_THAN', 'value' => $depuis]])], $jeton);
        for ($n = 0; $q['ok'] && $n < 10; $n++) {
            foreach ((array) ($q['data']['data'] ?? []) as $l) {
                $id = (string) ($l['id'] ?? '');
                if ($id === '') continue;
                $bilan['vus']++;
                // Plafond par passage : le reste attend le suivant (une page
                // Meta hors d'usage ne doit pas tenir le serveur des minutes).
                if ($faits >= 150) continue;
                $res = fl_meta_traiter($pdo, $id, 'rattrapage');
                if ($res !== 'deja') $faits++;
                $bilan[['ok' => 'crees', 'existant' => 'existants', 'deja' => 'deja', 'erreur' => 'erreurs'][$res] ?? 'erreurs']++;
            }
            $next = (string) ($q['data']['paging']['next'] ?? '');
            if ($next === '') break;
            $q = meta_graph('GET', $next);
        }
        if (!$q['ok'] && $bilan['error'] === null) $bilan['error'] = $q['error'];
    }
    fl_setting_put($pdo, 'meta_sync_last', date('Y-m-d H:i:s'));
    return $bilan;
}

// Meta vérifie l'adresse de rappel par un GET (hub.challenge, rendu tel quel
// si le jeton de vérification est le bon). PHP lit « hub.mode » en hub_mode.
if ($method === 'GET' && $path === '/meta/leads') {
    fl_retenir_url_api(db());
    $attendu = (string) setting('meta_verify_token');
    if (($_GET['hub_mode'] ?? '') === 'subscribe' && $attendu !== '' && hash_equals($attendu, (string) ($_GET['hub_verify_token'] ?? ''))) {
        header('Content-Type: text/plain; charset=utf-8');
        echo preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($_GET['hub_challenge'] ?? ''));
        exit;
    }
    out(['error' => 'forbidden'], 403);
}
if ($method === 'POST' && $path === '/meta/leads') {
    $brut = (string) file_get_contents('php://input');
    if (!meta_signature_ok($brut, (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? ''), (string) setting('meta_app_secret'))) {
        error_log('meta webhook: signature invalide ou secret absent');
        out(['error' => 'bad_signature'], 403);
    }
    $ev = json_decode($brut, true);
    $ids = [];
    foreach ((array) ($ev['entry'] ?? []) as $entry) {
        foreach ((array) ($entry['changes'] ?? []) as $ch) {
            if (($ch['field'] ?? '') === 'leadgen' && !empty($ch['value']['leadgen_id'])) $ids[] = (string) $ch['value']['leadgen_id'];
        }
    }
    // Meta attend sa réponse vite (sinon il renvoie) : on répond d'abord, on
    // traite ensuite. Le journal garde la trace de chaque lead reçu.
    http_response_code(200);
    echo json_encode(['ok' => true, 'leads' => count($ids)]);
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    ignore_user_abort(true);
    foreach ($ids as $id) {
        try { fl_meta_traiter(db(), $id, 'webhook'); } catch (Throwable $e) { error_log('meta lead ' . $id . ': ' . $e->getMessage()); }
    }
    exit;
}
// Rattrapage, appelé par le CRM (bouton, ou son cron) avec le jeton du cron.
if ($method === 'POST' && $path === '/meta/sync') {
    $jeton = (string) ($_SERVER['HTTP_X_SYNC_TOKEN'] ?? '');
    $attendu = (string) setting('cron_token');
    if ($attendu === '' || !hash_equals($attendu, $jeton)) out(['error' => 'forbidden'], 403);
    @set_time_limit(240);
    $b = json_decode(file_get_contents('php://input') ?: '[]', true);
    out(fl_meta_rattrapage(db(), (int) ($b['jours'] ?? 3)));
}

if (!($method === 'POST' && $path === '/lead')) {
    out(['error' => 'not_found', 'path' => $path], 404);
}

$b = json_decode(file_get_contents('php://input') ?: '[]', true);
if (!is_array($b)) $b = $_POST;
$first = trim((string) ($b['first'] ?? ''));
$last  = trim((string) ($b['last'] ?? ''));
$email = strtolower(trim((string) ($b['email'] ?? '')));
// Langue dans laquelle le visiteur a lu la page : celle de tous ses e-mails à
// venir. `langExplicit` = choisie d'un clic (ou mémorisée d'une visite
// précédente), et non déduite du navigateur.
$lang = tr_lang($b['lang'] ?? 'fr');

if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    out(['error' => 'invalid', 'message' => fl_t('invalid', $lang)], 422);
}

$r = fl_enregistrer_lead(db(), [
    'first' => $first, 'last' => $last, 'email' => $email,
    'phone' => trim((string) ($b['phone'] ?? '')),
    'message' => trim((string) ($b['message'] ?? '')),
    'zone' => trim((string) ($b['zone'] ?? '')),
    'zoneWish' => mb_substr(trim((string) ($b['zoneWish'] ?? '')), 0, 160),
    'lang' => $lang, 'langExplicit' => !empty($b['langExplicit']),
    'source' => 'franchise-landing',
]);
if ($r === null) out(['error' => 'server_error'], 500);

// Le mot de passe temporaire ne quitte JAMAIS le serveur par la réponse HTTP :
// il ne part que dans l'e-mail adressé au candidat. Sinon, n'importe qui
// pouvait soumettre le formulaire avec l'adresse d'un tiers, recevoir le mot de
// passe de l'espace ainsi créé et s'y connecter à sa place.
out([
    'ok' => true,
    'zone' => $r['zone'],
    'mails' => $r['mails'],
    // created = compte ouvert et identifiants envoyés · existing = le candidat en
    // avait déjà un · pending = l'e-mail n'est pas parti, l'équipe prend le relais.
    'account' => ['email' => $email, 'status' => $r['status']],
    'portalUrl' => '/espace-candidat/',
]);

/**
 * Enregistre une candidature — LE chemin de toute arrivée de lead : la page
 * franchise (POST /lead) comme les formulaires Facebook / Instagram
 * (POST /meta/leads). Crée, dans UNE transaction :
 *   1. le lead brut          -> fl_leads
 *   2. le compte portail     -> cd_candidates (idempotent sur l'e-mail)
 *   3. la fiche CRM          -> crm_candidates, étape 0 (sauf si déjà suivie)
 * puis pose la langue, la note éventuelle, et envoie l'accusé de réception et
 * la notification à l'équipe — hors transaction : un incident d'envoi ne fait
 * jamais perdre une candidature.
 *
 * $l : first, last, email, phone, message, zone (choix), zoneWish, lang,
 *      langExplicit, source (fl_leads.source) ; facultatifs : note (posée sur
 *      la fiche, nouvelle ou non), auteur (de la note), crm (colonnes de la
 *      fiche à poser à la création : phone, first_name, last_name, source,
 *      campaign_id), origine (dit aux e-mails d'où vient la demande).
 *
 * @return array{zone: string, mails: array, status: string, crmExisting: bool}|null  null = échec base
 */
function fl_enregistrer_lead(PDO $pdo, array $l): ?array
{
    $first = (string) $l['first'];
    $last = (string) ($l['last'] ?? '');
    $email = strtolower((string) $l['email']);
    $phone = (string) ($l['phone'] ?? '');
    $message = (string) ($l['message'] ?? '');
    $zoneChoice = (string) ($l['zone'] ?? '');
    $zoneWish = (string) ($l['zoneWish'] ?? '');
    $lang = tr_lang($l['lang'] ?? 'fr');
    $langExplicit = !empty($l['langExplicit']);
    $auteur = (string) ($l['auteur'] ?? 'Formulaire site');

    // Colonnes `lang` posées AVANT la transaction (un ALTER TABLE la validerait).
    fl_lang_ensure($pdo);

    // Seul un emplacement publié est accepté ; « emplacement de mon choix », vide ou
    // valeur inconnue ⇒ localisation « En attente » (le CRM l'attribuera plus tard).
    $names = array_column(landing_zones($pdo), 'name');
    $zone = in_array($zoneChoice, $names, true) ? $zoneChoice : PENDING_ZONE;
    if ($zone !== PENDING_ZONE) $zoneWish = '';

    $pdo->beginTransaction();
    try {
        // 1. raw lead
        $pdo->prepare('INSERT INTO fl_leads (first_name,last_name,email,phone,message,zone,zone_wish,source,created_at) VALUES (?,?,?,?,?,?,?,?,NOW())')
            ->execute([$first, $last, $email, $phone, $message, $zone, $zoneWish !== '' ? $zoneWish : null, (string) ($l['source'] ?? 'franchise-landing')]);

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
        $crmExisting = (bool) $st->fetchColumn();
        if (!$crmExisting) {
            $pos = (int) $pdo->query('SELECT COALESCE(MAX(position),-1)+1 FROM crm_candidates')->fetchColumn();
            $pdo->prepare(
                'INSERT INTO crm_candidates (position,name,email,zone,stage_idx,waiting,updated_label)
                 VALUES (?,?,?,?,0,0,?)'
            )->execute([$pos, trim($first . ' ' . $last), $email, $zone, "aujourd'hui"]);

            // la commune souhaitée est reprise en annotation pour l'équipe
            if ($zoneWish !== '') {
                $cid = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO crm_notes (candidate_id,position,body,is_private,author,date_label) VALUES (?,0,?,0,?,?)')
                    ->execute([$cid, 'Emplacement souhaité : ' . $zoneWish, $auteur, "aujourd'hui"]);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('franchise api: ' . $e->getMessage());
        return null;
    }

    // Colonnes de la fiche connues de la source (téléphone, campagne…) : posées
    // sur une fiche NOUVELLE seulement — une fiche suivie par l'équipe garde
    // ses réglages. Chaque colonne pour son compte : une colonne absente ne
    // fait rien perdre.
    if (!$crmExisting && !empty($l['crm']) && is_array($l['crm'])) {
        foreach (['phone', 'first_name', 'last_name', 'source', 'campaign_id'] as $col) {
            if (!array_key_exists($col, $l['crm']) || $l['crm'][$col] === null || $l['crm'][$col] === '') continue;
            try { $pdo->prepare("UPDATE crm_candidates SET $col = ? WHERE email = ?")->execute([$l['crm'][$col], $email]); }
            catch (Throwable $e) { error_log("lead crm $col: " . $e->getMessage()); }
        }
    }
    // Note de la source (réponses d'un formulaire Facebook…) : sur la fiche,
    // nouvelle ou non — une seconde demande se lit dans le fil.
    if (!empty($l['note'])) {
        try {
            $st = $pdo->prepare('SELECT id FROM crm_candidates WHERE email = ? LIMIT 1');
            $st->execute([$email]);
            $cid = (int) $st->fetchColumn();
            if ($cid > 0) {
                $pdo->prepare('INSERT INTO crm_notes (candidate_id,position,body,is_private,author,date_label) VALUES (?,0,?,0,?,?)')
                    ->execute([$cid, (string) $l['note'], $auteur, "aujourd'hui"]);
            }
        } catch (Throwable $e) { error_log('lead note: ' . $e->getMessage()); }
    }

    // Langue posée APRÈS l'enregistrement, chaque écriture pour son compte : une
    // colonne absente (droits insuffisants pour la créer) ne doit jamais faire
    // perdre une candidature. Une fiche qui existait déjà ne change de langue que
    // sur un choix explicite — sinon une simple détection du navigateur
    // écraserait un réglage fait par l'équipe.
    try { $pdo->prepare('UPDATE fl_leads SET lang = ? WHERE email = ? ORDER BY id DESC LIMIT 1')->execute([$lang, $email]); }
    catch (Throwable $e) { /* colonne absente : la demande reste enregistrée */ }
    // Fiche créée ou modifiée : la révision d'état du CRM avance. Sinon un
    // onglet CRM ouvert sur l'ancien état ignorerait la fiche, ou réécrirait
    // l'ancienne langue à sa prochaine sauvegarde.
    $bump = !$crmExisting || !empty($l['note']);
    if (!$crmExisting || $langExplicit) {
        try {
            $st = $pdo->prepare('UPDATE crm_candidates SET lang = ? WHERE email = ?');
            $st->execute([$lang, $email]);
            if ($st->rowCount() > 0) $bump = true;
        } catch (Throwable $e) { error_log('franchise lang: ' . $e->getMessage()); }
    }
    if ($bump) {
        try { $pdo->exec("UPDATE crm_settings SET svalue = svalue + 1 WHERE skey = 'state_rev'"); } catch (Throwable $e) { /* sans gravité */ }
    }
    if ($account['created'] || $langExplicit) {
        try { $pdo->prepare('UPDATE cd_candidates SET lang = ? WHERE email = ?')->execute([$lang, $email]); }
        catch (Throwable $e) { /* compte portail sans colonne : la fiche CRM fait foi */ }
    }

    // La demande est enregistrée : les e-mails partent ensuite, hors transaction,
    // pour qu'un incident d'envoi ne fasse jamais perdre une candidature.
    $mails = lead_mails($pdo, [
        'first' => $first, 'last' => $last, 'email' => $email,
        'phone' => $phone, 'message' => $message, 'zone' => $zone,
        'accountCreated' => $account['created'], 'accountPassword' => $account['password'],
        'lang' => $lang, 'origine' => $l['origine'] ?? null,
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
    return ['zone' => $zone, 'mails' => $mails, 'status' => $status, 'crmExisting' => $crmExisting];
}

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
