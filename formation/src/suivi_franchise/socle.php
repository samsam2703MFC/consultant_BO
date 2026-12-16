<?php
declare(strict_types=1);

namespace SuiviFranchise;

/**
 * Suivi franchisé — le socle de l'espace de noms.
 *
 * Le code du CRM (countdown, formation, examens, guides) est recopié tel quel dans cet espace de noms. Il appelle des
 * fonctions du CRM (db(), setting(), smtp_send()…) : elles sont redéfinies ICI, avec les mêmes signatures et les mêmes
 * formes de retour que dans le CRM, sur les services du cockpit (Db, Smtp, smsPartir, pushJeton, rapPdfRendu, erp_cles).
 * Rien d'autre ne les définit : un appel non qualifié dans l'espace de noms atteint d'abord ces fonctions.
 */

require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/crm.php';

/** La connexion unique du cockpit. */
function db(): \PDO
{
    return \Db::pdo();
}

/** Le corps JSON de la requête. */
function body(): array
{
    return \body();
}

/* ---- le client derrière le relais du CRM ------------------------------------------------------------------------- */

/**
 * Vrai quand la requête vient du relais du CRM : par la boucle locale (même serveur) ET avec le jeton de service. Seulement
 * alors X-Forwarded-For et X-Forwarded-Proto sont crus ; envoyés directement par n'importe qui, ils sont ignorés.
 */
function sf_par_relais(): bool
{
    return in_array((string) ($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true) && \erpJetonServiceOk();
}

/** L'adresse du client : REMOTE_ADDR, ou la première de X-Forwarded-For posée par le relais du CRM (une IP valide). */
function sf_ip_client(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (!sf_par_relais()) { return $ip; }
    $premiere = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
    return filter_var($premiere, FILTER_VALIDATE_IP) !== false ? $premiere : $ip;
}

/** La requête du client est-elle en https : HTTPS du serveur, ou X-Forwarded-Proto posé par le relais du CRM. */
function sf_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') { return true; }
    return sf_par_relais() && strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https';
}

/* ---- la migration 008 (tables crm_ → for_) ---------------------------------------------------------------------- */

/** Une table du domaine demandée alors que la migration 008 n'est pas passée : les routes répondent 503 {error: migration}. */
final class SfMigration extends \RuntimeException {}

/**
 * Vrai quand la migration 008 est passée : aucun ancien nom du groupe SF (shared/src/reorg_tables.php) n'est encore une
 * VRAIE table. Avant (le code est copié avant que les migrations ne tournent), rien du module ne doit créer de table for_* :
 * la migration verrait les deux noms et s'arrêterait. Mémorisé une fois vrai (`$relire` : les tests).
 */
function sf_migration_faite(bool $relire = false): bool
{
    static $faite = false;
    if ($faite && !$relire) { return true; }
    require_once dirname(__DIR__, 3) . '/shared/src/reorg_tables.php';
    $anciens = array_keys(\REORG_TABLES['SF']);
    $st = db()->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' AND table_name IN ("
        . implode(',', array_fill(0, count($anciens), '?')) . ')');
    $st->execute($anciens);
    return $faite = ((int) $st->fetchColumn() === 0);
}

/** Lève SfMigration tant que la migration 008 n'est pas passée (appelée par chaque création de tables du module). */
function sf_exiger_migration(): void
{
    if (!sf_migration_faite()) { throw new SfMigration('migration 008 pas encore passée : aucune table for_* n’est créée'); }
}

/** Une table de la base existe-t-elle (table ou vue) ? */
function sf_table_existe(string $t): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $st->execute([$t]);
    return (int) $st->fetchColumn() > 0;
}

/**
 * Le SEUL chemin qui allume le suivi franchisé (sf.actif = '1') — le plan 4 (bascule) l'appellera ; aucune route pour
 * l'instant. Refuse tant que la reprise unique n'a pas réussi (réglage `reprise_2026_12`) ou que la paire VAPID du suivi
 * (sf_vapid_public / sf_vapid_private, erp_cles) n'existe pas. Rend {ok: true} ou {ok: false, error: 'conditions', manque: […]}.
 */
function sf_activer(): array
{
    $manque = [];
    if (setting('reprise_2026_12') === null) { $manque[] = 'reprise'; }
    if (\erpCle('sf_vapid_public') === '' || \erpCle('sf_vapid_private') === '') { $manque[] = 'vapid'; }
    if ($manque !== []) { return ['ok' => false, 'error' => 'conditions', 'manque' => $manque]; }
    setting_put('actif', '1');
    // Le premier allumage, une fois pour toutes : une reprise rejouée ensuite (retour en arrière) n'écrase plus les dossiers.
    if (setting('allume_le') === null) { setting_put('allume_le', date('c')); }
    audit_log('suivi_active', 'suivi', '', ['par' => 'sf_activer']);
    return ['ok' => true];
}

/* ---- réglages : toujours sous le préfixe « sf. » de ceo_app_setting ----------------------------------------------- */

/** Les réglages que le CRM garde et que le suivi lit par l'API (GET equipe → reglages) : jamais copiés en « sf.* ». */
const SF_REGLAGES_CRM = ['lead_mail_to' => 'leadMailTo', 'franchiseur_representant' => 'franchiseurRepresentant'];

/** Un réglage du suivi (texte), ou null. Le CRM rend null pour une valeur absente ou vide. */
function setting(string $key): ?string
{
    if (isset(SF_REGLAGES_CRM[$key])) {
        require_once __DIR__ . '/qui.php';
        $v = sf_reglages_crm()[SF_REGLAGES_CRM[$key]] ?? null;
        if (is_array($v)) { $v = implode(', ', array_map('strval', $v)); }
        $v = is_scalar($v) ? trim((string) $v) : '';
        return $v !== '' ? $v : null;
    }
    $v = \setting('sf.' . $key, null);
    if ($v === null || $v === '' || $v === false) { return null; }
    return is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE);
}

function setting_put(string $key, string $value): void
{
    \settingEcrire('sf.' . $key, $value);
}

/** Une trace au journal du cockpit (le CRM écrit dans son journal d'audit). */
function audit_log(string $action, string $entityType = '', string $entityRef = '', $detail = null, ?array $actor = null): void
{
    try {
        $det = is_array($detail) ? json_encode($detail, JSON_UNESCAPED_UNICODE) : ($detail !== null ? (string) $detail : '');
        \journalAdd('suivi-franchise', $action, $entityRef !== '' ? $entityRef : null,
            trim($action . ($entityType !== '' ? ' · ' . $entityType : '') . ($det !== '' ? ' · ' . $det : '')));
    } catch (\Throwable $e) { /* le journal ne bloque jamais */ }
}

/* ---- e-mail ------------------------------------------------------------------------------------------------------ */

function smtp_configured(): bool
{
    return \Smtp::configured();
}

/**
 * Un texte brut en HTML : paragraphes et sauts de ligne, liens cliquables.
 */
function sf_texte_en_html(string $texte): string
{
    $h = htmlspecialchars($texte, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $h = (string) preg_replace('#(https?://[^\s<]+)#', '<a href="$1">$1</a>', $h);
    $paras = preg_split("/\n{2,}/", trim(str_replace("\r\n", "\n", $h))) ?: [];
    return implode('', array_map(static fn ($p) => '<p style="margin:0 0 12px">' . nl2br($p, false) . '</p>', $paras));
}

/** La version HTML habillée d'un corps texte (mise en page e-mail du cockpit, § 13.6). */
function mail_html_for(string $bodyText, string $lang = 'fr'): ?string
{
    return \docMail(['sujet' => '', 'corps' => sf_texte_en_html($bodyText), 'pied' => \docMailPied('')]);
}

/**
 * Envoie un e-mail. Pièces jointes au format du CRM : ['filename', 'mime', 'data'] ; `$err` reçoit la raison d'un échec,
 * `$reply` la réponse du serveur.
 */
function smtp_send(string $to, string $subject, string $bodyText, ?string &$err, array $attachments = [], ?string $htmlBody = null, array $cc = [], ?string &$reply = null): bool
{
    $err = null;
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $err = 'destinataire invalide'; return false; }
    $cc = array_values(array_unique(array_filter(array_map('trim', $cc),
        static fn ($c) => filter_var($c, FILTER_VALIDATE_EMAIL) && strcasecmp($c, $to) !== 0)));
    $pieces = [];
    foreach ($attachments as $a) {
        $pieces[] = ['nom' => (string) ($a['filename'] ?? 'piece-jointe'), 'type' => (string) ($a['mime'] ?? 'application/octet-stream'),
            'contenu' => (string) ($a['data'] ?? '')];
    }
    $html = $htmlBody !== null && $htmlBody !== '' ? $htmlBody : mail_html_for($bodyText);
    $ok = \Smtp::envoyer($to, $subject, (string) $html, $pieces, '', $cc);
    if (!$ok) { $err = \Smtp::$lastError ?: 'envoi impossible'; }
    $reply = $ok ? 'ok' : null;
    return $ok;
}

/* ---- SMS --------------------------------------------------------------------------------------------------------- */

/** @return array{ok: bool, error?: string, sid?: string, suivi?: bool} les clés de sms_api_envoyer du CRM */
function sms_api_send(string $to, string $text, bool $whatsapp = false, bool $suivi = false): array
{
    if ($whatsapp) { return ['ok' => false, 'error' => 'whatsapp_indisponible']; }
    if (trim($text) === '') { return ['ok' => false, 'error' => 'empty_text']; }
    $r = \smsPartir($to, $text);
    if (empty($r['ok'])) {
        $e = (string) ($r['erreur'] ?? 'échec');
        return ['ok' => false, 'error' => str_starts_with($e, 'aucun fournisseur') ? 'not_configured' : ($e !== '' ? $e : 'échec')];
    }
    return ['ok' => true, 'sid' => (string) ($r['id'] ?? ''), 'error' => '', 'suivi' => false];
}

/** Un SMS peut-il partir ? La règle de smsPartir : un fournisseur réglé (smsFournisseur, shared/src/sms.php). GET /config → smsPret. */
function sf_sms_pret(): bool
{
    return function_exists('smsFournisseur') && \smsFournisseur() !== null;
}

/* ---- Web Push ---------------------------------------------------------------------------------------------------- */

/**
 * Le couple VAPID du suivi franchisé : ['pem' => clé privée, 'pub' => clé publique base64url]. Il vit dans erp_cles
 * (portail frm) ; créé à la première demande s'il n'existe pas — jamais écrasé s'il existe.
 */
function push_vapid(): ?array
{
    $pem = \erpCle('sf_vapid_private');
    $pub = \erpCle('sf_vapid_public');
    if ($pem !== '' && $pub !== '') { return ['pem' => $pem, 'pub' => $pub]; }
    if (!function_exists('openssl_pkey_new')) { return null; }
    $res = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    if (!$res) { return null; }
    $pem = '';
    openssl_pkey_export($res, $pem);
    $d = openssl_pkey_get_details($res);
    if (!isset($d['ec']['x'], $d['ec']['y'])) { return null; }
    $pub = \pushB64("\x04" . str_pad($d['ec']['x'], 32, "\x00", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\x00", STR_PAD_LEFT));
    \erpCleEcrire('sf_vapid_private', $pem, true, 'Suivi franchisé', 'frm');
    \erpCleEcrire('sf_vapid_public', $pub, false, 'Suivi franchisé', 'frm');
    return ['pem' => $pem, 'pub' => $pub];
}

/** Une notification SANS contenu (le service worker lit ensuite /app/notif) ; rend le code HTTP, 0 si rien n'est parti. */
function webpush_send(string $endpoint): int
{
    $v = push_vapid();
    if ($v === null) { return 0; }
    $u = parse_url($endpoint);
    if (!isset($u['scheme'], $u['host'])) { return 0; }
    $jeton = \pushJeton($u['scheme'] . '://' . $u['host'], ['pem' => $v['pem'], 'publique' => $v['pub']]);
    if ($jeton === null) { return 0; }
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: vapid t=' . $jeton . ', k=' . $v['pub'], 'TTL: 2419200', 'Urgency: normal', 'Content-Length: 0']]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code;
}

/** Une notification chiffrée (RFC 8291) à un abonnement ['endpoint', 'p256dh', 'auth'] ; rend [code HTTP, message]. */
function webpush_send_charge(array $ab, array $charge): array
{
    $v = push_vapid();
    return \pushEnvoyerAvec($ab, $charge, $v === null ? null : ['pem' => $v['pem'], 'publique' => $v['pub']]);
}

/* ---- PDF --------------------------------------------------------------------------------------------------------- */

/**
 * Le PDF d'un HTML (ou d'une liste de documents, chacun sur de nouvelles pages) ; null + `$err` si le moteur manque.
 * Le moteur est celui du cockpit (rapPdfRendu : wkhtmltopdf, sinon Chromium). Des documents COMPLETS (<html>…<body>)
 * deviennent un seul document : leurs styles dans l'en-tête, leurs corps l'un après l'autre (attestation + rapport).
 */
function docpdf_rendre(string|array $html, ?string &$err = null, ?string &$moteur = null, array $num = []): ?string
{
    $err = null;
    if (!function_exists('rapPdfRendu')) { $err = 'moteur PDF indisponible'; return null; }
    $docs = is_array($html) ? array_values($html) : [$html];
    if (count($docs) > 1) {
        $complets = (bool) array_filter($docs, static fn ($d) => stripos((string) $d, '<body') !== false);
        $styles = ''; $lang = '';
        $corps = [];
        foreach ($docs as $d) {
            $d = (string) $d;
            if ($complets) {
                if ($lang === '' && preg_match('#<html\b[^>]*\blang="([a-z]{2})"#i', $d, $l)) { $lang = $l[1]; }
                if (preg_match_all('#<style\b[^>]*>.*?</style>#si', $d, $m)) { $styles .= implode('', $m[0]); }
                $d = preg_match('#<body\b[^>]*>(.*)</body>#si', $d, $b) ? $b[1] : (string) preg_replace('#<style\b[^>]*>.*?</style>#si', '', $d);
            }
            $corps[] = $d;
        }
        $un = implode('', array_map(static fn ($d, $i) => '<div' . ($i > 0 ? ' style="page-break-before:always"' : '') . '>' . $d . '</div>', $corps, array_keys($corps)));
        if ($complets) { $un = '<!doctype html><html' . ($lang !== '' ? ' lang="' . $lang . '"' : '') . '><head><meta charset="utf-8">' . $styles . '</head><body>' . $un . '</body></html>'; }
    } else {
        $un = (string) ($docs[0] ?? '');
    }
    $pdf = \rapPdfRendu($un, []);
    if ($pdf === null || $pdf === '') { $err = 'Aucun moteur PDF sur le serveur (wkhtmltopdf ou Chromium).'; return null; }
    $moteur = 'cockpit';
    return $pdf;
}

/** Les images relatives des PDF de formation (logo) intégrées en data: : le document est rendu depuis un fichier temporaire. */
function docpdf_integrer(string $html): string
{
    $logo = dirname(__DIR__, 3) . '/shared/public/assets/img/logo.png';
    if (!str_contains($html, 'src="img/logo.png"') || !is_file($logo)) { return $html; }
    return str_replace('src="img/logo.png"', 'src="data:image/png;base64,' . base64_encode((string) file_get_contents($logo)) . '"', $html);
}

/* ---- réponse JSON immédiate (le out() du CRM) ------------------------------------------------------------------- */

/** Répond en JSON et s'arrête (le code porté l'appelle pour un refus au milieu d'une route). */
function out($d, int $c = 200): void
{
    $j = json_encode($d, JSON_UNESCAPED_UNICODE);
    if ($j === false) {
        error_log('suivi franchisé : réponse JSON réparée (' . json_last_error_msg() . ')');
        $j = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($j === false) { $c = 500; $j = '{"error":"encodage"}'; }
    }
    if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); }
    http_response_code($c); echo $j; exit;
}

/* ---- le dossier, son fil, l'adresse du cockpit, le référentiel du portail -------------------------------------- */

/** Le dossier d'un franchisé par son NOM (la clé `prospect` du code porté), ou null. */
function sf_dossier(string $nom): ?array
{
    ensureSuiviFranchise();
    $st = db()->prepare('SELECT * FROM for_sf_dossiers WHERE nom = ? ORDER BY id DESC LIMIT 1');
    $st->execute([$nom]);
    $r = $st->fetch(\PDO::FETCH_ASSOC);
    return $r ?: null;
}

/**
 * Une trace au fil du dossier (for_sf_fil) ET au fil de la fiche du CRM (`POST fil`, étiquette « Suivi franchisé ») :
 * le CRM écrivait dans sa messagerie. Rien si le dossier est inconnu ; un CRM muet ne bloque rien. `$etape` = l'étape du
 * parcours que la ligne concerne (etape_idx : la règle des cases « mail » et « résumé », etapes.php).
 */
function sf_fil_local(string $prospect, string $canal, string $objet, string $texte, string $a = '', ?string $statut = null, string $par = '', string $sens = 'sortant', array $tags = [], ?int $etape = null): ?array
{
    $d = sf_dossier($prospect);
    if ($d === null) { return null; }
    $tags = array_values(array_filter(array_map(fn ($t) => trim((string) $t), $tags), fn ($t) => $t !== ''));
    try {
        db()->prepare('INSERT INTO for_sf_fil (dossier_id, sens, canal, objet, texte, a, statut, par, etape_idx, tags) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([(int) $d['id'], $sens, $canal, mb_substr($objet, 0, 255), $texte, $a !== '' ? mb_substr($a, 0, 190) : null, $statut, $par !== '' ? mb_substr($par, 0, 160) : null,
                $etape, $tags !== [] ? mb_substr(implode(',', $tags), 0, 255) : null]);
    } catch (\Throwable $e) { error_log('suivi franchisé : fil — ' . $e->getMessage()); }
    return ['dossier' => $d, 'tags' => $tags];
}

/** Voir sf_fil_local : l'écriture au fil du cockpit seule (sans miroir CRM). */
function sf_fil(string $prospect, string $canal, string $objet, string $texte, string $a = '', ?string $statut = null, string $par = '', string $sens = 'sortant', array $tags = [], string $smsId = '', ?int $etape = null): void
{
    $l = sf_fil_local($prospect, $canal, $objet, $texte, $a, $statut, $par, $sens, $tags, $etape);
    if ($l === null) { return; }
    $d = $l['dossier']; $tags = $l['tags'];
    // Contrat POST fil : `statut` = l'issue réelle (envoye | echec | brouillon ; une note : envoye), `smsId` = l'id SMSAPI
    // d'un SMS parti (le CRM y rattache ses accusés de réception).
    $st = in_array($statut, ['envoye', 'echec', 'brouillon'], true) ? $statut : 'envoye';
    $corps = ['cand' => (int) $d['cand_id'], 'canal' => $canal, 'objet' => $objet, 'texte' => $texte, 'a' => $a, 'par' => $par, 'statut' => $st,
        'tags' => array_values(array_filter($tags, fn ($t) => !str_starts_with($t, 'resume:')))];   // resume:<k> : étiquette interne du cockpit (règle des cases)
    if ($canal === 'sms' && trim($smsId) !== '') { $corps['smsId'] = mb_substr(trim($smsId), 0, 40); }
    try { sf_crm('POST', 'fil', $corps); }
    catch (\Throwable $e) { error_log('suivi franchisé : fil du CRM — ' . $e->getMessage()); }
}

/** Une adresse de l'interface du cockpit (« https://<nom>/consulant_bo/<chemin> »), d'après pil_api_url ; relative sinon. */
function sf_cockpit_url(string $chemin): string
{
    $base = (string) preg_replace('#/api/cockpit/?$#', '', rtrim(\erpCle('pil_api_url'), '/'));
    return $base . '/' . ltrim($chemin, '/');
}

/**
 * Le référentiel des deux guides, lu sur place (le module Formation est dans ce portail : formation/src/referentiel_guides.php)
 * au lieu de GET /formation/ref : preouverture, blocs, poles — la forme que lisait le CRM (mo_ref_guides).
 */
function mo_ref_guides(): array
{
    static $g = null;
    if ($g !== null) { return $g; }
    $r = null; $err = '';
    try {
        if (!function_exists('rgRef')) { require_once dirname(__DIR__) . '/referentiel_guides.php'; }
        \ensureRefGuides();
        $r = \rgRef(false);
    } catch (\Throwable $e) { $err = $e->getMessage(); error_log('suivi franchisé : référentiel des guides illisible — ' . $err); }
    $ok = is_array($r);
    return $g = [
        'preouverture' => $ok ? ($r['preouverture'] ?? null) : null,
        'blocs' => $ok ? ($r['blocs'] ?? null) : null,
        'poles' => $ok ? ($r['poles'] ?? null) : null,
        'lu' => date('c'), 'perime' => !$ok, 'erreur' => $err, 'cockpitFormation' => sf_cockpit_url('formation/'),
    ];
}

/** D'où vient un guide, pour l'écran : `cockpit` (le référentiel du portail) ou `local` (repli : rien de lisible). */
function mo_ref_guides_source(string $partie): array
{
    $g = mo_ref_guides();
    return ['source' => $g[$partie] !== null ? 'cockpit' : 'local', 'lu' => $g['lu'], 'perime' => $g['perime'], 'erreur' => $g['erreur'], 'cockpitFormation' => $g['cockpitFormation']];
}

/* ---- traductions : for_sf_traductions, clé = l'empreinte du français (la règle du CRM) --------------------------- */

function tr_lang($v): string
{
    $v = strtolower(substr(trim((string) $v), 0, 2));
    return in_array($v, ['nl', 'en'], true) ? $v : 'fr';
}

/** Empreinte d'un texte source (fins de ligne normalisées). */
function tr_hash(string $fr): string
{
    return sha1(str_replace("\r\n", "\n", $fr));
}

function tr_ensure(\PDO $pdo): void
{
    ensureSuiviFranchise();
}

/** La traduction connue d'un texte : ['txt' => …, 'origin' => 'ia'|'manuel', 'updated_by', 'updated_at'] ou null. */
function tr_lookup(\PDO $pdo, string $fr, string $lang): ?array
{
    tr_ensure($pdo);
    try {
        $st = $pdo->prepare('SELECT txt, origine AS origin, par AS updated_by, maj_le AS updated_at FROM for_sf_traductions WHERE h = ? AND lang = ?');
        $st->execute([tr_hash($fr), tr_lang($lang)]);
        $r = $st->fetch(\PDO::FETCH_ASSOC);
        return $r ?: null;
    } catch (\Throwable $e) { return null; }
}

/** Enregistre une traduction ('manuel' = relue par l'équipe). */
function tr_store(\PDO $pdo, string $fr, string $lang, string $txt, string $origin = 'ia', ?string $by = null): void
{
    tr_ensure($pdo);
    $lang = tr_lang($lang);
    if ($lang === 'fr') { return; }
    try {
        $pdo->prepare('INSERT INTO for_sf_traductions (h, lang, src, txt, origine, par) VALUES (?,?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE txt = VALUES(txt), origine = VALUES(origine), par = VALUES(par), src = VALUES(src)')
            ->execute([tr_hash($fr), $lang, $fr, $txt, $origin === 'manuel' ? 'manuel' : 'ia', $by]);
    } catch (\Throwable $e) { error_log('tr_store: ' . $e->getMessage()); }
}

/** Ce qui ne doit pas changer d'une langue à l'autre : variables {x}, liens, adresses e-mail. */
function tr_invariants(string $s): array
{
    preg_match_all('/\{[^{}\s]+\}|https?:\/\/[^\s<>"]+|[\w.+-]+@[\w-]+\.[\w.-]+/u', $s, $m);
    $l = $m[0];
    sort($l);
    return $l;
}

/**
 * Un lot de libellés par l'IA (un appel), dans l'ordre ; null = non traduit. Au plus 40 par appel : le reste
 * reste en français jusqu'au passage suivant. Chaque traduction obtenue est gardée.
 *
 * @return array<int, ?string>
 */
function tr_ai_lot(\PDO $pdo, array $frs, string $lang, string $contexte = ''): array
{
    $frs = array_values(array_map('strval', $frs));
    $out = array_fill(0, count($frs), null);
    $lang = tr_lang($lang);
    if ($frs === [] || $lang === 'fr' || !\Anthropic::configured()) { return $out; }
    $lot = array_slice($frs, 0, 40, true);
    $cible = $lang === 'nl' ? 'le néerlandais de Belgique (Flandre)' : "l'anglais (britannique)";
    $system = "Tu traduis des libellés courts du français vers $cible." . ($contexte !== '' ? " Contexte : $contexte" : '')
        . " Un libellé traduit par libellé, dans le même ordre. Garde à l'identique les variables entre accolades, les liens, les adresses e-mail, les noms propres, les chiffres et les unités.";
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['traductions'],
        'properties' => ['traductions' => ['type' => 'array', 'items' => ['type' => 'string']]]];
    $r = \Anthropic::json($system, json_encode(array_values($lot), JSON_UNESCAPED_UNICODE), $schema, 8000);
    $liste = $r['json']['traductions'] ?? null;
    // Une liste qui n'a pas la bonne longueur est décalée : pas une ligne n'est sûre.
    if (!is_array($liste) || count($liste) !== count($lot)) { return $out; }
    foreach (array_values($liste) as $j => $t) {
        $i = array_keys($lot)[$j];
        if (!is_string($t) || trim($t) === '' || tr_invariants($t) !== tr_invariants($frs[$i])) { continue; }
        $out[$i] = trim($t);
        tr_store($pdo, $frs[$i], $lang, $out[$i], 'ia');
    }
    return $out;
}

/**
 * Le texte dans la langue demandée ; français, texte vide ou traduction impossible : le français. `$ia` = false :
 * le cache seulement.
 */
function tr_text(\PDO $pdo, string $fr, $lang, bool $ia = true, string $genre = ''): string
{
    $lang = tr_lang($lang);
    if ($lang === 'fr' || trim($fr) === '') { return $fr; }
    $r = tr_lookup($pdo, $fr, $lang);
    if ($r) { return (string) $r['txt']; }
    if (!$ia) { return $fr; }
    $out = tr_ai_lot($pdo, [$fr], $lang, $genre === 'sms' ? 'un SMS, aussi bref que le français' : '')[0] ?? null;
    return $out ?? $fr;
}

/** La traduction est-elle réellement disponible (pas de repli français) ? */
function tr_available(\PDO $pdo, string $fr, $lang): bool
{
    $lang = tr_lang($lang);
    return $lang === 'fr' || trim($fr) === '' || tr_lookup($pdo, $fr, $lang) !== null;
}
