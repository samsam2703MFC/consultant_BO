#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du suivi franchisé (formation/src/suivi_franchise) : socle de l'espace de noms et schéma des nouvelles tables.
 *
 *   SF_TEST_DSN='mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=sf_test' SF_TEST_USER=sf SF_TEST_PASS=sf php formation/bin/tests_suivi_franchise.php
 *
 * Sans SF_TEST_DSN, rien n'est testé (une base MySQL de test est exigée). Chaque section remet à zéro ce qu'elle crée.
 */

if ((string) getenv('SF_TEST_DSN') === '') { echo "  (ignoré : SF_TEST_DSN absent)\n"; exit(0); }

ob_start();   // la sortie attend la fin : http_response_code() des routes ne se pose qu'avant toute sortie

// --- doublures du cockpit ----------------------------------------------------------------------------------------
final class Db
{
    public static ?PDO $p = null;
    public static function pdo(): PDO
    {
        if (self::$p === null) {
            self::$p = new PDO((string) getenv('SF_TEST_DSN'), (string) getenv('SF_TEST_USER'), (string) getenv('SF_TEST_PASS'),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        }
        return self::$p;
    }
    public static function config(): array { return []; }
    public static function exec(string $q, array $p = []): int { $s = self::pdo()->prepare($q); $s->execute($p); return $s->rowCount(); }
    public static function rows(string $q, array $p = []): array { $s = self::pdo()->prepare($q); $s->execute($p); return $s->fetchAll(); }
    public static function row(string $q, array $p = []): ?array { $r = self::rows($q, $p); return $r[0] ?? null; }
}
$GLOBALS['REGL'] = []; $GLOBALS['CLES'] = []; $GLOBALS['JOURNAL'] = [];
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['REGL'][$k] ?? $d; }
function settingEcrire(string $k, mixed $v): void { $GLOBALS['REGL'][$k] = $v; }
function journalAdd(string $a, string $k, ?string $p, string $m, ?string $ts = null): void
{
    $GLOBALS['JOURNAL'][] = [$a, $k, $p, $m];
    // Le vrai journal (ceo_journal_entry) quand un test le demande : l'effacement RGPD le pseudonymise.
    if (!empty($GLOBALS['JOURNAL_DB'])) { Db::exec('INSERT INTO ceo_journal_entry (happened_at, actor, kind, project, message) VALUES (NOW(),?,?,?,?)', [$a, $k, $p ?? '—', $m]); }
}
function body(): array { return $GLOBALS['CORPS'] ?? ['x' => 1]; }
function erpCle(string $n): string { return $GLOBALS['CLES'][$n] ?? ''; }
function erpCleEcrire(string $n, string $v, bool $secret, string $integ, string $portail = 'commun'): void { $GLOBALS['CLES'][$n] = $v; $GLOBALS['PORTAIL'][$n] = $portail; }
function erpClesLire(array $noms, string $portail = 'commun'): ?array
{
    $o = [];
    foreach ($noms as $n) { if (isset($GLOBALS['CLES_' . strtoupper($portail)][$n])) { $o[$n] = ['valeur' => $GLOBALS['CLES_' . strtoupper($portail)][$n], 'maj_le' => '']; } }
    return $o;
}
final class Smtp
{
    public static ?string $lastError = null; public static array $envoyes = []; public static bool $ok = true;
    public static function configured(): bool { return true; }
    public static function envoyer(string $a, string $s, string $h, array $pieces = [], string $exp = '', array $copies = []): bool
    { self::$envoyes[] = compact('a', 's', 'h', 'pieces', 'copies'); self::$lastError = self::$ok ? null : 'refusé'; return self::$ok; }
}
function smsPartir(string $b, string $t): array { $GLOBALS['SMS'][] = [$b, $t]; return $GLOBALS['SMS_REP']; }
function smsFournisseur(): ?string { return $GLOBALS['SMS_VIA'] ?? null; }   // shared/src/sms.php : le fournisseur réglé, null = aucun
function rapPdfRendu(string $html, array $meta = []): ?string { $GLOBALS['PDF_HTML'] = $html; return $GLOBALS['PDF_REP']; }
final class Anthropic
{
    public static function configured(): bool { return $GLOBALS['IA_CONF'] ?? true; }
    public static function json(string $s, string $t, array $schema, int $max = 4000, ?string $m = null, int $d = 90): array
    { $GLOBALS['IA_IN'] = json_decode($t, true); return ['json' => $GLOBALS['IA_REP'], 'erreur' => null, 'modele' => 'x', 'usage' => null]; }
}

function accesMode(): string { return $GLOBALS['ACCES_MODE'] ?? 'console'; }
function accesIdentite(): ?array { return $GLOBALS['ACCES_ID'] ?? null; }
function foRefus(int $code, string $msg): array { http_response_code($code); return ['error' => $msg]; }
/** Le jeton de service : JETON_OK le force quand il est posé, sinon la règle du cockpit (en-tête X-Service-Token, temps constant). */
function erpJetonServiceOk(): bool
{
    if (array_key_exists('JETON_OK', $GLOBALS)) { return !empty($GLOBALS['JETON_OK']); }
    $h = (string) ($_SERVER['HTTP_X_SERVICE_TOKEN'] ?? ''); $j = erpCle('erp_jeton_service');
    return $h !== '' && $j !== '' && hash_equals($j, $h);
}

require __DIR__ . '/../../shared/src/doc.php';
require __DIR__ . '/../../shared/src/push.php';
require __DIR__ . '/../src/suivi_franchise/socle.php';
require __DIR__ . '/../src/suivi_franchise/reprise.php';

use function SuiviFranchise\setting as sfSetting;
use function SuiviFranchise\body as sfBody;
use function SuiviFranchise\{setting_put, audit_log, smtp_send, mail_html_for, sms_api_send, push_vapid, docpdf_rendre,
    tr_lookup, tr_store, tr_text, tr_hash, tr_ai_lot, db, webpush_send};

$ok = 0; $ko = 0;
$v = function (string $n, bool $c, string $d = '') use (&$ok, &$ko): void {
    if ($c) { $ok++; echo "  ok  $n\n"; } else { $ko++; echo "  KO  $n" . ($d !== '' ? " — $d" : '') . "\n"; }
};
$tables = ['for_sf_dossiers', 'for_sf_fil', 'for_sf_etapes', 'for_fmt_designations', 'for_sf_traductions', 'for_sf_etape_fichiers'];
$remise = function () use ($tables): void { foreach ($tables as $t) { Db::exec("DROP TABLE IF EXISTS $t"); } };
$vider = function () use ($tables): void { foreach ($tables as $t) { Db::exec("TRUNCATE TABLE $t"); } };

// --- schéma -------------------------------------------------------------------------------------------------------
$remise();
ensureSuiviFranchise(); ensureSuiviFranchise();
$presentes = array_column(Db::rows("SELECT table_name n FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'for\\_%'"), 'n');
foreach ($tables as $t) { $v("table $t créée", in_array($t, $presentes, true)); }
$cols = array_column(Db::rows("SELECT column_name c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'for_sf_dossiers'"), 'c');
$v('traductions : txt en MEDIUMTEXT (comme au CRM)', strtolower((string) (Db::row("SELECT data_type t FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'for_sf_traductions' AND column_name = 'txt'")['t'] ?? '')) === 'mediumtext');
$v('dossiers : colonnes', array_diff(['id','cand_id','nom','email','telephone','lang','opp_id','ville','consultant','signe_le','etape_idx','etape_dates','jalons_etat','statut','motif','cree_le','maj_le'], $cols) === []);
Db::exec("INSERT INTO for_sf_dossiers (cand_id, nom) VALUES (5, 'A')");
try { Db::exec("INSERT INTO for_sf_dossiers (cand_id, nom) VALUES (5, 'B')"); $v('dossiers : cand_id unique', false); }
catch (PDOException $e) { $v('dossiers : cand_id unique', true); }
Db::exec("INSERT INTO for_fmt_designations (dossier_id, bloc, nom) VALUES (1, 2, 'X')");
try { Db::exec("INSERT INTO for_fmt_designations (dossier_id, bloc, nom) VALUES (1, 2, 'Y')"); $v('designations : clé (dossier, bloc)', false); }
catch (PDOException $e) { $v('designations : clé (dossier, bloc)', true); }

// --- réglages, journal, db, body ---------------------------------------------------------------------------------
$v('db() = Db::pdo()', db() === Db::pdo());
$v('body()', sfBody() === ['x' => 1]);
setting_put('x', 'y');
$v('setting_put écrit sous sf.', ($GLOBALS['REGL']['sf.x'] ?? null) === 'y' && sfSetting('x') === 'y');
$v('setting absent = null', sfSetting('nope') === null);
audit_log('countdown_cree', 'countdown', 'Marie', ['projet' => 3]);
$j = end($GLOBALS['JOURNAL']);
$v('audit_log → journal du cockpit', $j[0] === 'suivi-franchise' && $j[2] === 'Marie' && str_contains($j[3], 'countdown_cree') && str_contains($j[3], '"projet":3'));

// --- e-mail ------------------------------------------------------------------------------------------------------
$h = mail_html_for("Bonjour\n\nVoici https://x.be/a");
$v('mail_html_for : habillé et lien', str_contains($h, '<html') && str_contains($h, 'href="https://x.be/a"'));
$err = 'avant';
$r = smtp_send('a@b.be', 'Objet', 'Texte', $err, [['filename' => 'p.pdf', 'mime' => 'application/pdf', 'data' => 'PDF']], null, ['c@d.be', 'a@b.be', 'nul']);
$e = end(Smtp::$envoyes);
$v('smtp_send : envoi, pièces et copies converties', $r === true && $err === null && $e['pieces'] === [['nom' => 'p.pdf', 'type' => 'application/pdf', 'contenu' => 'PDF']] && $e['copies'] === ['c@d.be']);
Smtp::$ok = false;
$r = smtp_send('a@b.be', 'O', 'T', $err);
$v('smtp_send : échec → $err', $r === false && $err === 'refusé');
Smtp::$ok = true;
$r = smtp_send('pas-un-mail', 'O', 'T', $err);
$v('smtp_send : destinataire invalide', $r === false && $err === 'destinataire invalide');

// --- SMS ---------------------------------------------------------------------------------------------------------
$GLOBALS['SMS_REP'] = ['ok' => true, 'a' => '+32470', 'erreur' => null, 'via' => 'smsapi', 'id' => 'M1'];
$r = sms_api_send('0470', 'Salut');
$v('sms_api_send : forme du CRM', $r['ok'] === true && $r['sid'] === 'M1' && $r['error'] === '');
$GLOBALS['SMS_REP'] = ['ok' => false, 'a' => null, 'erreur' => 'aucun fournisseur SMS réglé (x)', 'via' => null];
$v('sms_api_send : non configuré', sms_api_send('0470', 'Salut') === ['ok' => false, 'error' => 'not_configured']);
$v('sms_api_send : whatsapp refusé', sms_api_send('0470', 'S', true) === ['ok' => false, 'error' => 'whatsapp_indisponible']);

// --- push --------------------------------------------------------------------------------------------------------
$GLOBALS['CLES'] = [];
$k = push_vapid();
$v('push_vapid : créé, rangé dans frm', $k !== null && str_contains($k['pem'], 'PRIVATE KEY') && $k['pub'] !== '' && ($GLOBALS['PORTAIL']['sf_vapid_public'] ?? '') === 'frm');
$v('push_vapid : le même ensuite', push_vapid() === $k);
$GLOBALS['CLES'] = ['sf_vapid_private' => 'PEMREPRIS', 'sf_vapid_public' => 'PUBREPRIS'];
$v('push_vapid : une paire présente n\'est jamais écrasée', push_vapid() === ['pem' => 'PEMREPRIS', 'pub' => 'PUBREPRIS']);
$v('webpush_send : endpoint illisible = 0', webpush_send('pas une adresse') === 0);

// --- PDF ---------------------------------------------------------------------------------------------------------
$GLOBALS['PDF_REP'] = '%PDF-1.4 x';
$pdf = docpdf_rendre(['<p>un</p>', '<p>deux</p>'], $err);
$v('docpdf_rendre : plusieurs documents, saut de page', $pdf === '%PDF-1.4 x' && $err === null && substr_count($GLOBALS['PDF_HTML'], 'page-break-before:always') === 1);
$GLOBALS['PDF_REP'] = null;
$v('docpdf_rendre : moteur absent', docpdf_rendre('<p>x</p>', $err) === null && $err !== null);

// --- traductions -------------------------------------------------------------------------------------------------
$vider();
$pdo = db();
tr_store($pdo, 'Bonjour', 'nl', 'Goeiedag');
$v('tr_lookup : trouvée', (tr_lookup($pdo, 'Bonjour', 'nl')['txt'] ?? null) === 'Goeiedag');
$v('tr_lookup : autre langue = null', tr_lookup($pdo, 'Bonjour', 'en') === null);
$v('tr_hash : empreinte du français', tr_hash("a\r\nb") === sha1("a\nb") && Db::row('SELECT h FROM for_sf_traductions')['h'] === tr_hash('Bonjour'));
tr_store($pdo, 'Bonjour', 'nl', 'Relue', 'manuel', 'Pierre');
$l = tr_lookup($pdo, 'Bonjour', 'nl');
$v('tr_store : remplace, origine manuel', $l['txt'] === 'Relue' && $l['origin'] === 'manuel' && $l['updated_by'] === 'Pierre');
$v('tr_text : cache sans IA, français inchangé', tr_text($pdo, 'Bonjour', 'nl', false) === 'Relue' && tr_text($pdo, 'Bonjour', 'fr') === 'Bonjour' && tr_text($pdo, 'Autre', 'nl', false) === 'Autre');
$GLOBALS['IA_REP'] = ['traductions' => ['Hallo {prenom}', 'Gedaan']];
$o = tr_ai_lot($pdo, ['Bonjour {prenom}', 'Fini'], 'nl', 'test');
$v('tr_ai_lot : un lot, gardé en cache', $o === ['Hallo {prenom}', 'Gedaan'] && tr_lookup($pdo, 'Fini', 'nl')['txt'] === 'Gedaan');
$GLOBALS['IA_REP'] = ['traductions' => ['Hallo', 'Gedaan']];
$o = tr_ai_lot($pdo, ['Bonjour {prenom}', 'Sans'], 'nl');
$v('tr_ai_lot : variable perdue = refusée', $o[0] === null && $o[1] === 'Gedaan');
$GLOBALS['IA_REP'] = ['traductions' => ['un']];
$v('tr_ai_lot : liste décalée = rien', tr_ai_lot($pdo, ['a', 'b'], 'nl') === [null, null]);
$GLOBALS['IA_REP'] = ['traductions' => ['Vertaald']];
$v('tr_text : par l\'IA puis gardé', tr_text($pdo, 'Nouveau', 'nl') === 'Vertaald' && tr_lookup($pdo, 'Nouveau', 'nl') !== null);
$vider();

// --- reprise unique ------------------------------------------------------------------------------------------------
require_once __DIR__ . '/../../shared/src/reorg_tables.php';
$cdnP = 'for_cdn_projets'; $fmtF = 'for_fmt_formateurs';
$crm = ['crm_stages', 'crm_candidates', 'crm_users', 'crm_cd_opportunities', 'crm_doc_valeurs', 'crm_settings', 'crm_translations', $cdnP, $fmtF];
$nettoR = function () use ($crm, $vider): void { foreach ($crm as $t) { Db::exec("DROP TABLE IF EXISTS `$t`"); } $vider(); };
$nettoR();
Db::exec("CREATE TABLE crm_stages (id INT AUTO_INCREMENT PRIMARY KEY, position INT, name VARCHAR(160), email_subject VARCHAR(200) DEFAULT '', email_body TEXT, sms_body TEXT, owner_ids VARCHAR(255), jalons TEXT, delai_min SMALLINT NULL, delai_unite VARCHAR(6) DEFAULT 'jours', delai_depuis SMALLINT NULL)");
Db::exec("CREATE TABLE crm_candidates (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(160), email VARCHAR(190), phone VARCHAR(60) DEFAULT '', stage_idx INT DEFAULT 0, closed TINYINT DEFAULT 0, closure_reason VARCHAR(120) NULL, opp_id INT NULL, lang CHAR(2) DEFAULT 'fr', stage_changed_at DATETIME NULL, stage_dates TEXT, jalons_etat MEDIUMTEXT)");
Db::exec("CREATE TABLE crm_users (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120), email VARCHAR(190))");
Db::exec("CREATE TABLE crm_cd_opportunities (id INT AUTO_INCREMENT PRIMARY KEY, city VARCHAR(80))");
Db::exec("CREATE TABLE crm_doc_valeurs (id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(160), var_key VARCHAR(60), valeur TEXT)");
Db::exec("CREATE TABLE crm_settings (skey VARCHAR(64) PRIMARY KEY, svalue TEXT)");
Db::exec("CREATE TABLE crm_translations (id INT AUTO_INCREMENT PRIMARY KEY, src_hash CHAR(40), lang CHAR(2), src MEDIUMTEXT, txt MEDIUMTEXT, origin VARCHAR(10) DEFAULT 'ia', updated_by VARCHAR(160) NULL, UNIQUE KEY uq (src_hash, lang))");
Db::exec("CREATE TABLE `$cdnP` (id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(190) UNIQUE, opp_id INT NULL, nom VARCHAR(190), ouverture DATE NULL, consultant VARCHAR(160) NULL, archive TINYINT DEFAULT 0, pin CHAR(6) NULL, lang CHAR(2) NULL, contact_email VARCHAR(190) NULL, contact_tel VARCHAR(40) NULL)");
Db::exec("CREATE TABLE `$fmtF` (id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(190) UNIQUE, email VARCHAR(190) NULL, token CHAR(32))");
$noms = ['Dossier reçu', 'Premier contact', 'Entretien découverte', 'Prise de contact', 'Immersion', 'Analyse & validation', 'DIP', 'Bail', 'Signature du contract', 'Montage financier', 'Formation', 'Journée Test & Examen', 'Soft Opening', 'Ouverture'];
Db::exec("INSERT INTO crm_users (id, name) VALUES (1, 'Pierre'), (2, 'Loïc')");
foreach ($noms as $i => $n) {
    Db::exec('INSERT INTO crm_stages (position, name, email_subject, email_body, sms_body, owner_ids, jalons, delai_min, delai_depuis) VALUES (?,?,?,?,?,?,?,?,?)',
        [$i, $n, "Objet $n", "Corps $n", "SMS $n", $i === 10 ? '[1,2]' : '[]', $i === 10 ? '[{"k":"a","label":"A","type":"case","requis":true}]' : null, $i === 10 ? 2 : (in_array($i, [11, 12], true) ? 1 : null), $i === 10 ? 9 : ($i === 11 ? 6 : ($i === 12 ? 8 : null))]);
}
Db::exec("INSERT INTO crm_cd_opportunities (id, city) VALUES (5, 'Dour')");
Db::exec("INSERT INTO crm_candidates (name, email, phone, stage_idx, opp_id, lang, stage_dates, jalons_etat) VALUES ('Marie Dupont', 'm1@x.be', '', 10, NULL, 'fr', NULL, NULL), ('Marie Dupont', 'm2@x.be', '', 11, NULL, 'fr', NULL, NULL)");
Db::exec("INSERT INTO crm_candidates (name, email, phone, stage_idx, opp_id, lang, stage_dates, jalons_etat) VALUES ('Claire Test', 'c@x.be', '0470', 10, 5, 'nl', ?, ?)",
    ['{"8":"2026-10-14","9":"2026-11-20"}', '{"3":{"x":{}},"9":{"k":{"at":"2026-11-20"}}}']);
Db::exec("INSERT INTO `$cdnP` (prospect, opp_id, nom, consultant, pin) VALUES ('Marie Dupont', NULL, 'M', 'Pierre', '111111'), ('Claire Test', 5, 'C', 'Loïc', '222222')");
Db::exec("INSERT INTO crm_doc_valeurs (prospect, var_key, valeur) VALUES ('Claire Test', 'formateur_7', 'Anne P.'), ('Claire Test', 'autre', 'x')");
Db::exec("INSERT INTO `$fmtF` (nom, email, token) VALUES ('Anne P.', 'anne@x.be', 'tok')");
Db::exec("INSERT INTO crm_settings (skey, svalue) VALUES ('vapid_public', 'PUB'), ('guides_regles', '{\"formation\":true}'), ('cdn_schema_v', '4')");
Db::exec('INSERT INTO crm_translations (src_hash, lang, src, txt, origin) VALUES (?,?,?,?,?), (?,?,?,?,?)',
    [tr_hash('Corps Formation'), 'nl', 'Corps Formation', 'Inhoud Opleiding', 'manuel', tr_hash('Formation'), 'en', 'Formation', 'Training', 'ia']);
$GLOBALS['CLES_REC'] = ['vapid_private' => 'PRIV', 'cdn_cle' => 'K'];
$GLOBALS['CLES'] = []; $GLOBALS['REGL'] = []; $GLOBALS['PORTAIL'] = [];
$sim = SuiviFranchise\sf_reprise(false);
$v('reprise simulation : 1 dossier, homonyme nommé', ($sim['dossiers'] ?? null) === 1 && ($sim['homonymes'] ?? null) === ['Marie Dupont']);
$v('reprise simulation : rien écrit', Db::row('SELECT COUNT(*) n FROM for_sf_dossiers')['n'] == 0 && Db::row('SELECT COUNT(*) n FROM for_sf_etapes')['n'] == 0 && $GLOBALS['CLES'] === [] && $GLOBALS['REGL'] === []);
$r = SuiviFranchise\sf_reprise(true);
$e = Db::rows('SELECT * FROM for_sf_etapes ORDER BY position');
$v('reprise : 5 étapes, la 1re Montage financier', count($e) === 5 && $e[0]['nom'] === 'Montage financier' && $e[4]['nom'] === 'Ouverture');
$f = array_values(array_filter($e, fn ($x) => $x['nom'] === 'Formation'))[0] ?? [];
$v('reprise : étape Formation (propriétaires, délai, textes)', ($f['owner_noms'] ?? '') === '["Pierre","Loïc"]' && (int) $f['delai_min'] === 2 && (int) $f['delai_depuis'] === 0 && $f['mail_corps'] === 'Corps Formation' && $f['sms_corps'] === 'SMS Formation' && str_contains((string) $f['jalons'], '"k":"a"'));
$v('reprise : traductions NL / EN par empreinte', (tr_lookup(db(), 'Corps Formation', 'nl')['txt'] ?? '') === 'Inhoud Opleiding' && (tr_lookup(db(), 'Corps Formation', 'nl')['origin'] ?? '') === 'manuel' && (tr_lookup(db(), 'Formation', 'en')['txt'] ?? '') === 'Training');
$dd = array_column($e, 'delai_depuis', 'nom');
$v('reprise : delai_depuis > signature = ré-indexé, == signature = -1, < signature = -1 et nommé, NULL à l\'index 0 = -1, NULL ensuite = NULL',
    (int) $dd['Formation'] === 0 && (int) $dd['Soft Opening'] === -1 && (int) $dd['Journée Test & Examen'] === -1 && $r['delais_vers_signature'] === ['Journée Test & Examen']
    && (int) $dd['Montage financier'] === -1 && $dd['Ouverture'] === null);
$v('reprise : paire VAPID écrite ensemble', ($GLOBALS['PORTAIL']['sf_vapid_private'] ?? '') === 'frm' && $r['cles_deja'] === []);
$d = Db::rows('SELECT * FROM for_sf_dossiers');
$c = $d[0] ?? [];
$v('reprise : un seul dossier (Claire)', count($d) === 1 && ($c['nom'] ?? '') === 'Claire Test' && ($r['homonymes'] ?? null) === ['Marie Dupont']);
$v('reprise : dossier repris, pas reçu par le passage de relais (recu_le NULL)', array_key_exists('recu_le', $c) && $c['recu_le'] === null);
$v('reprise : étape, signature et identité', (int) $c['etape_idx'] === 1 && $c['signe_le'] === '2026-10-14' && $c['lang'] === 'nl' && $c['ville'] === 'Dour' && (int) $c['opp_id'] === 5 && $c['email'] === 'c@x.be' && $c['consultant'] === 'Loïc' && $c['statut'] === 'ouvert');
$v('reprise : dates et cases ré-indexées', json_decode((string) $c['etape_dates'], true) === ['0' => '2026-11-20'] && json_decode((string) $c['jalons_etat'], true) === ['0' => ['k' => ['at' => '2026-11-20']]]);
$dg = Db::rows('SELECT * FROM for_fmt_designations');
$v('reprise : formateur désigné avec e-mail', count($dg) === 1 && (int) $dg[0]['bloc'] === 7 && $dg[0]['nom'] === 'Anne P.' && $dg[0]['email'] === 'anne@x.be' && (int) $dg[0]['dossier_id'] === (int) $c['id']);
$v('reprise : clés frm copiées', ($GLOBALS['CLES']['sf_vapid_public'] ?? '') === 'PUB' && ($GLOBALS['CLES']['sf_vapid_private'] ?? '') === 'PRIV' && ($GLOBALS['CLES']['sf_cdn_cle'] ?? '') === 'K' && ($GLOBALS['PORTAIL']['sf_cdn_cle'] ?? '') === 'frm');
$v('reprise : réglages recopiés, drapeau posé', ($GLOBALS['REGL']['sf.guides_regles'] ?? '') === '{"formation":true}' && ($GLOBALS['REGL']['sf.cdn_schema_v'] ?? '') === '4' && ($GLOBALS['REGL']['sf.reprise_2026_12'] ?? '') !== '' && isset($GLOBALS['REGL']['sf.reprise_2026_12_bilan']));
$GLOBALS['CLES']['sf_vapid_public'] = 'AUTRE'; $GLOBALS['REGL']['sf.guides_regles'] = 'MIEN';
// inactif : le CRM fait foi, le dossier est rafraîchi
Db::exec("UPDATE crm_candidates SET stage_idx = 12, email = 'neuf@x.be' WHERE name = 'Claire Test'");
SuiviFranchise\sf_reprise(true);
$c2 = Db::row("SELECT etape_idx, email FROM for_sf_dossiers WHERE nom = 'Claire Test'");
$v('reprise inactive : dossier et étapes rafraîchis', (int) $c2['etape_idx'] === 3 && $c2['email'] === 'neuf@x.be' && Db::row('SELECT COUNT(*) n FROM for_sf_etapes')['n'] == 5);
// inactif : les désignations de formateurs suivent le CRM (changées, ajoutées, retirées)
Db::exec("UPDATE crm_doc_valeurs SET valeur = 'Paul R.' WHERE prospect = 'Claire Test' AND var_key = 'formateur_7'");
Db::exec("INSERT INTO crm_doc_valeurs (prospect, var_key, valeur) VALUES ('Claire Test', 'formateur_3', 'Zoé L.')");
SuiviFranchise\sf_reprise(true);
$dg = array_column(Db::rows('SELECT bloc, nom FROM for_fmt_designations ORDER BY bloc'), 'nom', 'bloc');
$v('reprise inactive : désignations mises à jour et ajoutées', $dg === [3 => 'Zoé L.', 7 => 'Paul R.'], json_encode($dg));
Db::exec("DELETE FROM crm_doc_valeurs WHERE var_key = 'formateur_3'");
Db::exec("UPDATE crm_doc_valeurs SET valeur = 'Anne P.' WHERE prospect = 'Claire Test' AND var_key = 'formateur_7'");
SuiviFranchise\sf_reprise(true);
$dg = Db::rows('SELECT bloc, nom, email FROM for_fmt_designations ORDER BY bloc');
$v('reprise inactive : désignation retirée au CRM retirée ici', count($dg) === 1 && (int) $dg[0]['bloc'] === 7 && $dg[0]['nom'] === 'Anne P.' && $dg[0]['email'] === 'anne@x.be', json_encode($dg));
// les étapes sont remplacées en une transaction : une erreur au milieu ne laisse jamais la liste vide
Db::exec('RENAME TABLE crm_translations TO crm_translations_cache');
$rx = SuiviFranchise\sf_reprise(true);
Db::exec('RENAME TABLE crm_translations_cache TO crm_translations');
$v('reprise : erreur après le retrait des étapes ⇒ annulé, 5 étapes intactes', $rx['erreurs'] !== [] && (int) Db::row('SELECT COUNT(*) n FROM for_sf_etapes')['n'] === 5 && !Db::pdo()->inTransaction());
$GLOBALS['REGL']['sf.actif'] = '1';
Db::exec("UPDATE crm_candidates SET stage_idx = 13 WHERE name = 'Claire Test'"); Db::exec("UPDATE crm_stages SET name = 'Formation 2' WHERE name = 'Formation'");
SuiviFranchise\sf_reprise(true);
$v('reprise active : jamais rafraîchie', (int) Db::row("SELECT etape_idx FROM for_sf_dossiers WHERE nom = 'Claire Test'")['etape_idx'] === 3 && Db::row("SELECT COUNT(*) n FROM for_sf_etapes WHERE nom = 'Formation'")['n'] == 1);
unset($GLOBALS['REGL']['sf.actif']);
Db::exec("UPDATE crm_candidates SET stage_idx = 10 WHERE name = 'Claire Test'"); Db::exec("UPDATE crm_stages SET name = 'Formation' WHERE name = 'Formation 2'");
// paires VAPID
$GLOBALS['CLES'] = ['sf_vapid_private' => 'SEULE']; $GLOBALS['PORTAIL'] = [];
$rb = SuiviFranchise\sf_reprise(true);
$v('VAPID : moitié frm = rien écrit, bilan', !isset($GLOBALS['CLES']['sf_vapid_public']) && $GLOBALS['CLES']['sf_vapid_private'] === 'SEULE' && count($rb['cles_deja']) === 1);
$GLOBALS['CLES'] = []; $GLOBALS['CLES_REC'] = ['cdn_cle' => 'K'];
$rb = SuiviFranchise\sf_reprise(true);
$v('VAPID : privée absente côté CRM = rien écrit, erreur', !isset($GLOBALS['CLES']['sf_vapid_public']) && !isset($GLOBALS['CLES']['sf_vapid_private']) && count($rb['erreurs']) === 1 && ($GLOBALS['CLES']['sf_cdn_cle'] ?? '') === 'K');
$GLOBALS['CLES'] = ['sf_vapid_public' => 'AUTRE']; $GLOBALS['CLES_REC'] = ['vapid_private' => 'PRIV', 'cdn_cle' => 'K'];
SuiviFranchise\sf_reprise(true);
$v('reprise rejouée : rien ne double', Db::row('SELECT COUNT(*) n FROM for_sf_etapes')['n'] == 5 && Db::row('SELECT COUNT(*) n FROM for_sf_dossiers')['n'] == 1 && Db::row('SELECT COUNT(*) n FROM for_fmt_designations')['n'] == 1);
$v('reprise rejouée : clé frm et réglage existants jamais écrasés', $GLOBALS['CLES']['sf_vapid_public'] === 'AUTRE' && $GLOBALS['REGL']['sf.guides_regles'] === 'MIEN');
$v('reprise : aucune table du CRM modifiée', Db::row('SELECT COUNT(*) n FROM crm_candidates')['n'] == 3 && Db::row('SELECT COUNT(*) n FROM crm_settings')['n'] == 3);
// Le Suivi déjà allumé une fois (sf.allume_le, posé par sf_activer), puis éteint (retour en arrière) : une reprise rejouée
// n'écrase plus un dossier existant — ni étape, ni dates, ni cases, ni statut, ni désignations — elle n'ajoute que les manquants.
unset($GLOBALS['REGL']['sf.actif']);
$GLOBALS['REGL']['sf.allume_le'] = '2026-12-20T10:00:00+01:00';
$idC = (int) Db::row("SELECT id FROM for_sf_dossiers WHERE nom = 'Claire Test'")['id'];
Db::exec("UPDATE for_sf_dossiers SET etape_idx = 4, etape_dates = '{\"0\":\"2026-12-21\",\"3\":\"2027-01-05\"}', jalons_etat = '{\"4\":{\"z\":{\"at\":\"2027-01-06\"}}}',
    statut = 'arrete', motif = 'Arrêté au cockpit', email = 'cockpit@x.be' WHERE id = ?", [$idC]);
Db::exec("UPDATE for_fmt_designations SET nom = 'Désigné Cockpit' WHERE dossier_id = ?", [$idC]);
Db::exec("INSERT INTO for_fmt_designations (dossier_id, bloc, nom) VALUES (?, 9, 'Ajouté Cockpit')", [$idC]);
$avantC = Db::row('SELECT etape_idx, etape_dates, jalons_etat, statut, motif, email FROM for_sf_dossiers WHERE id = ?', [$idC]);
$avantD = Db::rows('SELECT bloc, nom FROM for_fmt_designations WHERE dossier_id = ? ORDER BY bloc', [$idC]);
Db::exec("UPDATE crm_candidates SET stage_idx = 9, closed = 0, email = 'crm@x.be' WHERE name = 'Claire Test'");
Db::exec("INSERT INTO crm_candidates (name, email, phone, stage_idx, opp_id, lang, stage_dates, jalons_etat) VALUES ('Nina Nouvelle', 'n@x.be', '', 11, NULL, 'fr', '{\"8\":\"2026-12-22\"}', NULL)");
Db::exec("INSERT INTO crm_doc_valeurs (prospect, var_key, valeur) VALUES ('Nina Nouvelle', 'formateur_2', 'Anne P.')");
// étapes retouchées au cockpit après l'allumage, et l'étape du CRM changée : une reprise rejouée ne les remplace plus
Db::exec("UPDATE for_sf_etapes SET mail_objet = 'Écrit au cockpit', nom = 'Formation (cockpit)' WHERE nom = 'Formation'");
Db::exec("UPDATE crm_stages SET email_subject = 'Objet du CRM' WHERE name = 'Formation'");
$avantE = Db::rows('SELECT id, position, nom, jalons, delai_min, delai_unite, delai_depuis, owner_noms, mail_objet, mail_corps, sms_corps, actif FROM for_sf_etapes ORDER BY id');
$ra = SuiviFranchise\sf_reprise(true);
$v('reprise après un premier allumage : étapes du cockpit gardées telles quelles (mêmes lignes, mêmes textes)',
    Db::rows('SELECT id, position, nom, jalons, delai_min, delai_unite, delai_depuis, owner_noms, mail_objet, mail_corps, sms_corps, actif FROM for_sf_etapes ORDER BY id') === $avantE
    && ($ra['etapes'] ?? null) === 0 && ($ra['etapes_gardees'] ?? null) === true, json_encode($ra, JSON_UNESCAPED_UNICODE));
Db::exec("UPDATE for_sf_etapes SET mail_objet = NULL, nom = 'Formation' WHERE nom = 'Formation (cockpit)'");
Db::exec("UPDATE crm_stages SET email_subject = 'Objet Formation' WHERE name = 'Formation'");
$v('reprise après un premier allumage : le dossier existant n’est pas écrasé (étape, dates, cases, statut, identité)',
    Db::row('SELECT etape_idx, etape_dates, jalons_etat, statut, motif, email FROM for_sf_dossiers WHERE id = ?', [$idC]) === $avantC, json_encode($ra, JSON_UNESCAPED_UNICODE));
$v('reprise après un premier allumage : désignations du dossier existant gardées', Db::rows('SELECT bloc, nom FROM for_fmt_designations WHERE dossier_id = ? ORDER BY bloc', [$idC]) === $avantD);
$nn = Db::row("SELECT * FROM for_sf_dossiers WHERE nom = 'Nina Nouvelle'");
$v('reprise après un premier allumage : le dossier manquant est ajouté, avec ses désignations', $nn !== null && (int) $nn['etape_idx'] === 2 && $nn['statut'] === 'ouvert'
    && Db::row('SELECT nom FROM for_fmt_designations WHERE dossier_id = ? AND bloc = 2', [(int) $nn['id']])['nom'] === 'Anne P.');
$v('reprise après un premier allumage : le bilan le dit (allume_le, gardés, aucune mise à jour)', ($ra['allume_le'] ?? null) === '2026-12-20T10:00:00+01:00'
    && ($ra['gardes'] ?? null) === 1 && ($ra['maj'] ?? null) === 0 && ($ra['dossiers'] ?? null) === 1 && ($ra['erreurs'] ?? null) === [], json_encode($ra, JSON_UNESCAPED_UNICODE));
unset($GLOBALS['REGL']['sf.allume_le']);
Db::exec("DELETE FROM crm_doc_valeurs WHERE prospect = 'Nina Nouvelle'"); Db::exec("DELETE FROM crm_candidates WHERE name = 'Nina Nouvelle'");
$nettoR();
$remise();

// --- migration 008 : tables renommées, vues de compatibilité -------------------------------------------------------
require_once __DIR__ . '/../../shared/src/migrations.php';
require_once __DIR__ . '/../../shared/src/reorg_tables.php';
$m008 = migrationCharger(__DIR__ . '/../../shared/db/migrations/008_suivi_franchise_tables.php');
$ancien = (string) array_search('for_cdn_projets', REORG_TABLES['SF'], true);
$nouveau = 'for_cdn_projets';
$netto = static function () use ($ancien, $nouveau): void {
    foreach (array_keys(REORG_TABLES['SF']) as $a) {
        $y = Db::row('SELECT table_type AS y FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$a])['y'] ?? '';
        if ($y === 'VIEW') { Db::exec("DROP VIEW `$a`"); } elseif ($y !== '') { Db::exec("DROP TABLE `$a`"); }
    }
    foreach (REORG_TABLES['SF'] as $n) { Db::exec("DROP TABLE IF EXISTS `$n`"); }
};
$type = static fn (string $t): string => (string) (Db::row('SELECT table_type AS y FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$t])['y'] ?? '');
$netto();
Db::exec("CREATE TABLE `$ancien` (id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(190) UNIQUE, pin CHAR(6) UNIQUE, ouverture DATE NULL)");
Db::exec("INSERT INTO `$ancien` (prospect, pin) VALUES ('A', '111111')");
$b = ($m008['up'])();
$v('migration : table renommée, 1 ligne', Db::row("SELECT COUNT(*) n FROM `$nouveau`")['n'] == 1 && $type($nouveau) === 'BASE TABLE');
$v('migration : l\'ancien nom est une vue', $type($ancien) === 'VIEW' && $b['vues'] === [$ancien]);
$v('migration : tables absentes passées et dites', count($b['absentes']) === 17);
Db::exec("INSERT INTO `$ancien` (prospect, pin) VALUES ('B', '222222') ON DUPLICATE KEY UPDATE pin = VALUES(pin)");
$v('migration : INSERT … ON DUPLICATE KEY UPDATE à travers la vue + LAST_INSERT_ID', (int) Db::row('SELECT LAST_INSERT_ID() id')['id'] > 0 && Db::row("SELECT COUNT(*) n FROM `$nouveau`")['n'] == 2);
$e = null; try { Db::exec("CREATE TABLE IF NOT EXISTS `$ancien` (id INT)"); } catch (Throwable $x) { $e = $x; }
$v('migration : CREATE TABLE IF NOT EXISTS sur la vue sans erreur', $e === null && $type($ancien) === 'VIEW');
$v('migration : SHOW COLUMNS à travers la vue', in_array('pin', array_column(Db::rows("SHOW COLUMNS FROM `$ancien`"), 'Field'), true));
$b2 = ($m008['up'])();
$v('migration : rejouable, rien de neuf', $b2['vues'] === [] && $b2['renommees'] === [] && $type($ancien) === 'VIEW' && in_array($nouveau, $b2['deja'], true));
$d = ($m008['down'])();
$v('migration : down, vue retirée, table rendue avec ses lignes', $type($ancien) === 'BASE TABLE' && $type($nouveau) === '' && Db::row("SELECT COUNT(*) n FROM `$ancien`")['n'] == 2 && $d['vues_retirees'] === [$ancien]);
$d2 = ($m008['down'])();
$v('migration : down rejoué sans effet', $d2['vues_retirees'] === [] && $type($ancien) === 'BASE TABLE');
$netto();
Db::exec("CREATE TABLE `$ancien` (id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(190) UNIQUE, pin CHAR(6) UNIQUE, ouverture DATE NULL)");
// down avec conflit : l'ancien nom tenu par une vraie table => aucune vue retirée, conflit dit
($m008['up'])();
$autre = (string) array_search('for_cdn_points', REORG_TABLES['SF'], true);
Db::exec("CREATE TABLE `for_cdn_points` (id INT)");
Db::exec("CREATE TABLE `$autre` (id INT)");
$dc = ($m008['down'])();
$v('migration : down en conflit, rien retiré', $type($ancien) === 'VIEW' && $dc['vues_retirees'] === [] && count($dc['conflits']) === 1);
Db::exec("DROP TABLE `$autre`");
Db::exec("DROP TABLE `for_cdn_points`");
$netto();

// --- qui agit, l'équipe, le client du CRM ---------------------------------------------------------------------------
function ep_consultants(): array { return $GLOBALS['ERP_CONS']; }
function accesIdentiteConsole(): ?array { return $GLOBALS['CONSOLE'] ?? null; }
define('SF_TESTS', true);
require_once __DIR__ . '/../src/suivi_franchise/qui.php';
$GLOBALS['CLES']['erp_jeton_service'] = 'jeton-test';
$GLOBALS['CRM_REP'] = [['nom' => 'Pierre B.', 'email' => 'PB@x.be']];
$GLOBALS['SF_CRM_FAUX'] = static function (string $m, string $r, ?array $c) { $GLOBALS['CRM_APPELS'][] = [$m, $r, $c]; return $GLOBALS['CRM_REP']; };
$GLOBALS['ERP_CONS'] = [['nom' => 'Pierre Boseret', 'email' => 'pb@x.be'], ['nom' => 'Nadia K.', 'email' => 'nk@x.be']];
$GLOBALS['CRM_APPELS'] = [];
$eq = SuiviFranchise\sf_equipe();
$v('qui : équipe réunie, Pierre une seule fois (crm)', count($eq) === 2 && $eq[0]['source'] === 'crm' && $eq[0]['email'] === 'pb@x.be' && $eq[1]['nom'] === 'Nadia K.' && $eq[1]['fonction'] === 'Consultant');
$n = count($GLOBALS['CRM_APPELS']); SuiviFranchise\sf_equipe();
$v('qui : cache de 10 minutes, pas de second appel', count($GLOBALS['CRM_APPELS']) === $n);
$GLOBALS['REGL']['sf.equipe_cache'] = json_encode(['lu' => time() - 3600, 'equipe' => [['nom' => 'Ancien', 'email' => 'a@x.be']]]);
$GLOBALS['CRM_REP'] = null;
$eq = SuiviFranchise\sf_equipe();
$v('qui : CRM muet, dernière liste gardée', $eq[0]['nom'] === 'Ancien' && count($eq) === 3);
$GLOBALS['CRM_REP'] = ['crmUrl' => 'https://crm.x.be', 'equipe' => [['nom' => 'Zoé', 'email' => 'z@x.be']]];
$n = count($GLOBALS['CRM_APPELS']); $eq = SuiviFranchise\sf_equipe(); SuiviFranchise\sf_reglages_crm();
$v('qui : CRM muet il y a < 60 s ⇒ pas rappelé, dernière liste servie', count($GLOBALS['CRM_APPELS']) === $n && $eq[0]['nom'] === 'Ancien'
    && (int) (json_decode($GLOBALS['REGL']['sf.equipe_cache'], true)['echec'] ?? 0) > time() - 5);
$GLOBALS['CRM_REP'] = ['error' => 'jeton', '_http' => 401];
$cc = json_decode($GLOBALS['REGL']['sf.equipe_cache'], true); $cc['echec'] = time() - 61; $GLOBALS['REGL']['sf.equipe_cache'] = json_encode($cc);   // une minute plus tard
$eq = SuiviFranchise\sf_equipe();
$v('qui : refus du CRM (4xx) = un échec daté, dernière liste gardée', $eq[0]['nom'] === 'Ancien' && count($GLOBALS['CRM_APPELS']) === $n + 1
    && (int) (json_decode($GLOBALS['REGL']['sf.equipe_cache'], true)['echec'] ?? 0) > time() - 5);
$GLOBALS['CRM_REP'] = ['crmUrl' => 'https://crm.x.be', 'equipe' => [['nom' => 'Zoé', 'email' => 'z@x.be']]];
$cc = json_decode($GLOBALS['REGL']['sf.equipe_cache'], true); $cc['echec'] = time() - 61; $GLOBALS['REGL']['sf.equipe_cache'] = json_encode($cc);
$eq = SuiviFranchise\sf_equipe();
$v('qui : cache périmé relu, adresse du CRM gardée', $eq[0]['nom'] === 'Zoé' && ($GLOBALS['REGL']['sf.crm_public_url'] ?? '') === 'https://crm.x.be');
$n = count($GLOBALS['CRM_APPELS']); $GLOBALS['CRM_REP'] = null;
$v('qui : sf_crm_url, CRM muet + valeur gardée => valeur, zéro appel', SuiviFranchise\sf_crm_url() === 'https://crm.x.be' && count($GLOBALS['CRM_APPELS']) === $n);
$GLOBALS['ERP_CONS'] = [['nom' => 'Sans mail', 'email' => null]]; $GLOBALS['CRM_REP'] = [['nom' => 'sans MAIL', 'email' => '']];
$GLOBALS['REGL']['sf.equipe_cache'] = '';
$v('qui : sans e-mail, dédoublonné par nom', count(SuiviFranchise\sf_equipe()) === 1);

$sans = static function (): void { unset($_GET['de'], $_COOKIE['sf_qui'], $_SERVER['HTTP_REFERER'], $GLOBALS['CONSOLE']); };
$sans();
$bon = SuiviFranchise\sf_jeton_faire('Pierre B.', 'Recrutement & développement', time() + 300);
$_GET['de'] = $bon;
$q = SuiviFranchise\sf_qui();
$v('qui : ?de= signé valide', $q === ['nom' => 'Pierre B.', 'fonction' => 'Recrutement & développement'] && isset($_COOKIE['sf_qui']));
unset($_GET['de']);
$v('qui : le cookie suffit ensuite', SuiviFranchise\sf_qui()['nom'] === 'Pierre B.' && SuiviFranchise\sf_par() === 'Pierre B. · Recrutement & développement');
$sans(); $_GET['de'] = SuiviFranchise\sf_jeton_faire('X', 'Y', time() - 5);
$v('qui : ?de= expiré => Siège', SuiviFranchise\sf_qui() === ['nom' => 'Siège', 'fonction' => ''] && SuiviFranchise\sf_par() === 'Siège');
$_GET['de'] = SuiviFranchise\sf_jeton_faire('X', 'Y', time() + 3600);
$v('qui : ?de= trop lointain (> 10 min) => Siège', SuiviFranchise\sf_qui()['nom'] === 'Siège');
$_GET['de'] = substr($bon, 0, -2) . 'ff';
$v('qui : ?de= HMAC faux => Siège', SuiviFranchise\sf_qui()['nom'] === 'Siège');
$sans(); $_COOKIE['sf_qui'] = SuiviFranchise\sf_jeton_faire('Zed', '', time() + 99999999);
$v('qui : cookie à durée excessive refusé', SuiviFranchise\sf_qui()['nom'] === 'Siège');
$sans(); $GLOBALS['CONSOLE'] = ['role' => 'franchise', 'nom' => 'Boutique'];
$v('qui : console franchisé = pas une identité', SuiviFranchise\sf_qui()['nom'] === 'Siège');
$GLOBALS['CONSOLE'] = ['role' => 'siege', 'nom' => 'Nadia K.'];
$v('qui : console du siège => Consultant', SuiviFranchise\sf_qui() === ['nom' => 'Nadia K.', 'fonction' => 'Consultant']);
$sans(); $_SERVER['HTTP_REFERER'] = 'https://x.be/formation/index.html';
$v('qui : arrivée par le portail Formation', SuiviFranchise\sf_qui() === ['nom' => 'Siège', 'fonction' => 'Formation']);
// priorité du ?de= sur le cookie
$sans(); SuiviFranchise\sf_cookie_poser('Pierre B.', 'Recrutement & développement');
$_GET['de'] = SuiviFranchise\sf_jeton_faire('Nadia K.', 'Consultant', time() + 300); $avant = $_COOKIE['sf_qui'];
$v('qui : ?de= valide l\'emporte sur le cookie, cookie reposé', SuiviFranchise\sf_qui()['nom'] === 'Nadia K.' && $_COOKIE['sf_qui'] !== $avant && SuiviFranchise\sf_jeton_lire($_COOKIE['sf_qui'])['nom'] === 'Nadia K.');
unset($_GET['de']);
// signature forgée, de façon déterministe
$sans(); $j = SuiviFranchise\sf_jeton_faire('A', 'B', time() + 300); $der = substr($j, -1);
$forge = substr($j, 0, -1) . ($der === '0' ? '1' : '0');
$v('qui : signature forgée refusée', SuiviFranchise\sf_jeton_lire($j) !== null && SuiviFranchise\sf_jeton_lire($forge) === null);
// charge utile modifiée, signature d'origine
[$ch, $sg] = explode('.', $j);
$ch2 = SuiviFranchise\sf_b64u(json_encode(['nom' => 'Autre', 'fonction' => 'B', 'exp' => time() + 300]));
$v('qui : charge modifiée refusée', SuiviFranchise\sf_jeton_lire($ch2 . '.' . $sg) === null);
// clé de service vide : tout est refusé
$GLOBALS['CLES']['erp_jeton_service'] = '';
$v('qui : clé de service vide, tout refusé', SuiviFranchise\sf_jeton_lire($j) === null);
$GLOBALS['CLES']['erp_jeton_service'] = 'jeton-test';
// un jeton ?de= (10 min) pris comme cookie ne vaut que jusqu'à son exp
$court = SuiviFranchise\sf_jeton_faire('C', '', time() + 300); $_COOKIE['sf_qui'] = $court;
$v('qui : jeton court en cookie valide avant son exp', SuiviFranchise\sf_qui()['nom'] === 'C');
$_COOKIE['sf_qui'] = SuiviFranchise\sf_jeton_faire('C', '', time() - 1);
$v('qui : jeton court en cookie expiré refusé', SuiviFranchise\sf_qui()['nom'] === 'Siège');
$sans();
unset($GLOBALS['SF_CRM_FAUX'], $GLOBALS['REGL']['sf.equipe_cache'], $GLOBALS['REGL']['sf.crm_public_url']);
$GLOBALS['CLES']['rec_api_url'] = '';
$v('qui : sf_crm sans adresse => null', SuiviFranchise\sf_crm('POST', 'x', ['a' => 1]) === null);
$GLOBALS['CLES']['rec_api_url'] = 'http://evil.be/api';
$v('qui : sf_crm refuse un rec_api_url non https', SuiviFranchise\sf_crm('GET', 'equipe') === null);
$GLOBALS['CLES']['rec_api_url'] = '';
$GLOBALS['CLES']['erp_jeton_service'] = '';

// --- porté : countdown, formation, examens, guides (Task 5) --------------------------------------------------------
// La banque du portail : la fonction du module (pas d'HTTP), doublée ici.
function ensureExamens(): void {}
function ep_ex_banque(): array
{
    $q = static fn (string $c, string $th, bool $bloq = false) => ['code' => $c, 'theme' => $th, 'type' => 'qcm', 'version' => 1,
        'enonce' => ['fr' => "Question $c", 'nl' => ''], 'choix' => [['fr' => 'Oui', 'bon' => true], ['fr' => 'Non']],
        'explication' => ['fr' => 'Parce que.', 'nl' => ''], 'source' => ['type' => 'contrat', 'ref' => '8.2', 'lib' => 'Art. 8.2'], 'bloquante' => $bloq];
    return ['themes' => [['code' => 'MAR', 'nom' => ['fr' => 'La marque', 'nl' => 'Het merk'], 'tirees' => 2, 'seuil' => 80, 'ordre' => 1]],
        'questions' => [$q('Q-MAR-1', 'MAR', true), $q('Q-MAR-2', 'MAR')], 'lu' => date('c')];
}
require_once __DIR__ . '/../src/suivi_franchise/countdown.php';
require_once __DIR__ . '/../src/suivi_franchise/formation.php';
require_once __DIR__ . '/../src/suivi_franchise/examens.php';
require_once __DIR__ . '/../src/suivi_franchise/guides.php';
$sfT = REORG_TABLES['SF'];
$crmP = ['crm_stages', 'crm_candidates', 'crm_users', 'crm_cd_opportunities', 'crm_doc_valeurs', 'crm_settings', 'crm_translations'];
$refT = ['for_ref_po_section', 'for_ref_po_point', 'for_ref_bloc', 'for_ref_item'];
$nettoP = function () use ($sfT, $crmP, $refT, $tables): void {
    foreach (array_merge($crmP, array_values($sfT), $refT, $tables) as $t) { Db::exec("DROP TABLE IF EXISTS `$t`"); }
};
$nettoP();
$GLOBALS['REGL'] = ['rfGuidesReprise_2026_11' => 'test']; $GLOBALS['CLES'] = ['erp_jeton_service' => 'jeton-test']; $GLOBALS['CLES_REC'] = [];
$GLOBALS['REGL']['sf.crm_public_url'] = 'https://crm.test';
$GLOBALS['CLES']['pil_api_url'] = 'https://cockpit.test/consulant_bo/api/cockpit';
$GLOBALS['CRM_APPELS'] = [];
$GLOBALS['SF_CRM_FAUX'] = static function (string $m, string $r, ?array $c) {
    $GLOBALS['CRM_APPELS'][] = [$m, $r, $c];
    if (!empty($GLOBALS['CRM_MUET'])) { return null; }
    if ($r === 'equipe') { return ['crmUrl' => 'https://crm.test', 'equipe' => [['nom' => 'Loïc', 'email' => 'loic@x.be']],
        'reglages' => ['leadMailTo' => 'equipe@x.be', 'franchiseurRepresentant' => 'Madame X', 'formateursReseau' => ['5' => 'Réseau R.']]]; }
    $un = static fn (int $id) => ['contratSigneLe' => '2026-12-01', 'dipValide' => '2026-10-15', 'pieces' => ['contrat-docusign' => ['le' => '2026-12-01', 'id' => 9 + $id]],
        'documents' => [['code' => 'guide-pre-ouverture', 'nom' => 'Guide', 'le' => '2026-12-02', 'id' => 4]]];
    if (str_starts_with($r, 'dossier-documents?cands=')) { $o = []; foreach (explode(',', substr($r, 24)) as $i) { $o[(string) (int) $i] = $un((int) $i); } return $o; }
    if (str_starts_with($r, 'dossier-documents?cand=')) { return $un((int) substr($r, 23)); }
    return ['ok' => true];
};
ensureSuiviFranchise(true);
SuiviFranchise\cdn_schema(); SuiviFranchise\fmt_schema(); SuiviFranchise\exm_schema(); SuiviFranchise\gd_schema();
// Le CRM d'avant la bascule, le temps de la reprise ; supprimé ensuite (le code porté ne lit plus aucune table du CRM).
Db::exec("CREATE TABLE crm_stages (id INT AUTO_INCREMENT PRIMARY KEY, position INT, name VARCHAR(160), email_subject VARCHAR(200) DEFAULT '', email_body TEXT, sms_body TEXT, owner_ids VARCHAR(255), jalons TEXT, delai_min SMALLINT NULL, delai_unite VARCHAR(6) DEFAULT 'jours', delai_depuis SMALLINT NULL)");
Db::exec("CREATE TABLE crm_candidates (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(160), email VARCHAR(190), phone VARCHAR(60) DEFAULT '', stage_idx INT DEFAULT 0, closed TINYINT DEFAULT 0, closure_reason VARCHAR(120) NULL, opp_id INT NULL, lang CHAR(2) DEFAULT 'fr', stage_changed_at DATETIME NULL, stage_dates TEXT, jalons_etat MEDIUMTEXT)");
Db::exec("CREATE TABLE crm_users (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120), email VARCHAR(190))");
Db::exec("CREATE TABLE crm_cd_opportunities (id INT AUTO_INCREMENT PRIMARY KEY, city VARCHAR(80))");
Db::exec("CREATE TABLE crm_doc_valeurs (id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(160), var_key VARCHAR(60), valeur TEXT)");
Db::exec("CREATE TABLE crm_settings (skey VARCHAR(64) PRIMARY KEY, svalue TEXT)");
Db::exec("CREATE TABLE crm_translations (id INT AUTO_INCREMENT PRIMARY KEY, src_hash CHAR(40), lang CHAR(2), src MEDIUMTEXT, txt MEDIUMTEXT, origin VARCHAR(10) DEFAULT 'ia', updated_by VARCHAR(160) NULL)");
foreach (['Signature du contrat', 'Montage financier', 'Formation', 'Journée Test & Examen', 'Ouverture'] as $i => $n) {
    Db::exec('INSERT INTO crm_stages (position, name, owner_ids) VALUES (?,?,?)', [$i, $n, '[]']);
}
Db::exec("INSERT INTO crm_cd_opportunities (id, city) VALUES (5, 'Dour')");
Db::exec("INSERT INTO crm_candidates (name, email, phone, stage_idx, opp_id, lang, stage_dates) VALUES ('Claire Test', 'c@x.be', '0470', 2, 5, 'nl', '{\"0\":\"2026-11-20\"}')");
Db::exec("INSERT INTO crm_candidates (name, email, phone, stage_idx, opp_id, lang, stage_dates) VALUES ('Marc Deux', 'm@x.be', '0471', 1, NULL, 'fr', '{}')");
Db::exec("INSERT INTO crm_doc_valeurs (prospect, var_key, valeur) VALUES ('Claire Test', 'formateur_7', 'Anne P.')");
Db::exec("INSERT INTO crm_translations (src_hash, lang, src, txt, origin, updated_by) VALUES (?, 'nl', 'Confirmation chambre froide', 'Bevestiging koelcel', 'manuel', 'Pierre')",
    [tr_hash('Confirmation chambre froide')]);
Db::exec("INSERT INTO for_fmt_formateurs (nom, email, token, cree_le) VALUES ('Anne P.', 'anne@x.be', '" . str_repeat('a', 32) . "', NOW())");
$rp = SuiviFranchise\sf_reprise(true);
$v('porté : reprise faite (Claire, Marc, formateur du bloc 7)', $rp['dossiers'] === 2 && $rp['formateurs'] === 1 && $rp['erreurs'] === [], json_encode($rp));
$GLOBALS['REGL']['sf.cdn_tr_essai_nl'] = date('Y-m-d');   // pas d'appel à l'IA ici
$trc = SuiviFranchise\cdn_traduire(['points' => [['titre' => 'Confirmation chambre froide', 'description' => '', 'note' => '', 'sous' => [], 'liens' => []]]], 'nl');
$v('porté : traduction relue du CRM reprise, servie par cdn_traduire', ($trc['points'][0]['titre'] ?? '') === 'Bevestiging koelcel' && $trc['trManquants'] === 0
    && (tr_lookup(db(), 'Confirmation chambre froide', 'nl')['origin'] ?? '') === 'manuel' && (tr_lookup(db(), 'Confirmation chambre froide', 'nl')['updated_by'] ?? '') === 'Pierre');
foreach ($crmP as $t) { Db::exec("DROP TABLE `$t`"); }
$GLOBALS['CORPS'] = ['prospect' => 'Claire Test', 'ouverture' => '2027-02-11'];
$c1 = SuiviFranchise\countdown_route('POST', '/countdown/projets', ['name' => 'Test']);
$nPts = (int) Db::row('SELECT COUNT(*) n FROM for_cdn_points')['n'];
$v('porté : countdown créé, PIN de 6 chiffres, points datés depuis le modèle', !empty($c1['id']) && preg_match('/^\d{6}$/', (string) ($c1['pin'] ?? '')) === 1 && $nPts > 0
    && (int) Db::row("SELECT COUNT(*) n FROM for_cdn_points WHERE date IS NOT NULL")['n'] > 0, json_encode($c1));
$v('porté : lien direct à l\'adresse du CRM', ($c1['lien'] ?? '') === 'https://crm.test/app/#pin=' . ($c1['pin'] ?? ''));
$pr = Db::row('SELECT * FROM for_cdn_projets WHERE id = ?', [(int) $c1['id']]);
$v('porté : ville et emplacement lus dans le dossier', (int) $pr['opp_id'] === 5 && $pr['nom'] === "L'Atelier By Dour");
$c2 = SuiviFranchise\countdown_route('POST', '/countdown/projets', ['name' => 'Test']);
$v('porté : rejoué = le même countdown', ($c2['deja'] ?? false) === true && (int) $c2['id'] === (int) $c1['id'] && (int) Db::row('SELECT COUNT(*) n FROM for_cdn_projets')['n'] === 1);
$o = SuiviFranchise\cdn_projet_out((int) $c1['id']);
$v('porté : l\'envoi de l\'accès lit le dossier (NL, e-mail)', $o['envoi']['lang'] === 'nl' && $o['envoi']['email'] === 'c@x.be' && $o['envoi']['tel'] === '0470');
// « Régler l'application » (Task 10, mode MODIFIER) : la langue de l'app et le contact affiché se lisent et se changent.
$v('régler l\'app : langue et contact rendus (vides : ceux du dossier)', ($o['projet']['lang'] ?? 'x') === '' && ($o['projet']['contactEmail'] ?? 'x') === '' && ($o['projet']['contactTel'] ?? 'x') === '',
    json_encode($o['projet']));
$GLOBALS['CORPS'] = ['lang' => 'fr', 'contactEmail' => 'pierre@x.be', 'contactTel' => '+32 470 00 00 00'];
$rg = SuiviFranchise\countdown_route('PUT', '/countdown/projets/' . $c1['id'], ['name' => 'Test']);
$v('régler l\'app : PUT pose langue et contact', ($rg['projet']['lang'] ?? '') === 'fr' && ($rg['projet']['contactEmail'] ?? '') === 'pierre@x.be'
    && ($rg['projet']['contactTel'] ?? '') === '+32 470 00 00 00' && ($rg['envoi']['lang'] ?? '') === 'fr', json_encode($rg['projet'] ?? $rg));
$GLOBALS['CORPS'] = ['contactEmail' => 'pas-une-adresse', 'nom' => 'Autre nom'];
$rk = SuiviFranchise\countdown_route('PUT', '/countdown/projets/' . $c1['id'], ['name' => 'Test']);
$pr2 = Db::row('SELECT nom, contact_email FROM for_cdn_projets WHERE id = ?', [(int) $c1['id']]);
$v('régler l\'app : e-mail illisible refusé (422), rien n\'est écrit', ($rk['error'] ?? '') === 'email' && http_response_code() === 422
    && $pr2['nom'] === "L'Atelier By Dour" && $pr2['contact_email'] === 'pierre@x.be', json_encode([$rk, $pr2]));
http_response_code(200);
$GLOBALS['CORPS'] = ['lang' => '', 'contactEmail' => '', 'contactTel' => ''];
$rv = SuiviFranchise\countdown_route('PUT', '/countdown/projets/' . $c1['id'], ['name' => 'Test']);
$v('régler l\'app : vides = retour à la langue et au contact du dossier', ($rv['projet']['lang'] ?? 'x') === '' && ($rv['projet']['contactEmail'] ?? 'x') === ''
    && ($rv['envoi']['lang'] ?? '') === 'nl' && Db::row('SELECT lang FROM for_cdn_projets WHERE id = ?', [(int) $c1['id']])['lang'] === null, json_encode($rv['projet'] ?? $rv));
$GLOBALS['CORPS'] = ['lang' => 'de', 'nom' => 'Autre nom'];
$rl = SuiviFranchise\countdown_route('PUT', '/countdown/projets/' . $c1['id'], ['name' => 'Test']);
$pr3 = Db::row('SELECT nom, lang FROM for_cdn_projets WHERE id = ?', [(int) $c1['id']]);
$v('régler l\'app : langue inconnue refusée (422 lang), rien n\'est écrit', ($rl['error'] ?? '') === 'lang' && http_response_code() === 422
    && $pr3['nom'] === "L'Atelier By Dour" && $pr3['lang'] === null, json_encode([$rl, $pr3]));
http_response_code(200);
$v('porté : cdn_passe éteint (sf.actif absent)', SuiviFranchise\cdn_passe(true) === ['actif' => false] && (int) Db::row('SELECT COUNT(*) n FROM for_cdn_notifs')['n'] === 0);
$v('porté : gd_passe éteint', SuiviFranchise\gd_passe() === ['actif' => false]);
setting_put('actif', '1');
$n0 = count(Smtp::$envoyes);
$ps = SuiviFranchise\cdn_passe(true);
$v('porté : cdn_passe actif', !array_key_exists('actif', $ps) && ($ps['passe'] ?? false) === true && (int) Db::row('SELECT COUNT(*) n FROM for_cdn_notifs')['n'] > 0);
$mail = Smtp::$envoyes[$n0] ?? null;
// L'écran du countdown de la page (#taches?id=<id>, sf.js) : « #/countdown/… » n'y est pas un écran (l'écran par défaut).
$v('porté : e-mail « en retard » vers l\'écran du countdown de la page (#taches?id=)', $mail !== null
    && str_contains($mail['h'], 'href="https://cockpit.test/consulant_bo/suivi-franchise/#taches?id=' . $c1['id'] . '"')
    && !str_contains($mail['h'], '#/'), json_encode($mail['h'] ?? null));
$v('porté : e-mail « en retard » à lead_mail_to du CRM (GET equipe → reglages)', $mail !== null && $mail['a'] === 'equipe@x.be', json_encode($mail['a'] ?? null));
$v('porté : setting() lit lead_mail_to / franchiseur_representant au CRM, pas en « sf.* »', SuiviFranchise\setting('lead_mail_to') === 'equipe@x.be' && SuiviFranchise\setting('franchiseur_representant') === 'Madame X'
    && !isset($GLOBALS['REGL']['sf.lead_mail_to']));
unset($GLOBALS['REGL']['sf.actif']);
$GLOBALS['CORPS'] = ['mail' => true, 'sms' => false];
$GLOBALS['CRM_APPELS'] = [];
$ac = SuiviFranchise\countdown_route('POST', '/countdown/projets/' . $c1['id'] . '/acces', ['name' => 'Test']);
$fil = Db::rows('SELECT * FROM for_sf_fil');
$post = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($a) => $a[0] === 'POST' && $a[1] === 'fil'));
$v('porté : accès envoyé, trace au fil du dossier et au CRM', ($ac['mail'] ?? '') === 'ok' && count($fil) === 1 && $fil[0]['canal'] === 'email' && $fil[0]['statut'] === 'envoye'
    && count($post) === 1 && (int) $post[0][2]['cand'] > 0 && $post[0][2]['canal'] === 'email' && ($post[0][2]['tags'] ?? null) === ['Countdown']);
$GLOBALS['CORPS'] = [];
$fs = SuiviFranchise\formation_route('GET', '/formation/suivi', ['name' => 'Test']);
$cl = array_values(array_filter($fs['candidats'] ?? [], fn ($c) => $c['nom'] === 'Claire Test'))[0] ?? null;
$b7 = $cl ? (array_values(array_filter($cl['blocs'], fn ($b) => $b['n'] === 7))[0] ?? []) : [];
$v('porté : formation, Claire et son formateur du bloc 7', $cl !== null && ($b7['formateur'] ?? '') === 'Anne P.' && ($b7['email'] ?? '') === 'anne@x.be'
    && str_starts_with((string) ($b7['lien'] ?? ''), 'https://crm.test/formation/#f='), json_encode($b7));
$v('porté : rétro-planning du dossier dans le suivi', (int) ($cl['retro']['id'] ?? 0) === (int) $c1['id']);
$b5 = $cl ? (array_values(array_filter($cl['blocs'], fn ($b) => $b['n'] === 5))[0] ?? []) : [];
$n5 = SuiviFranchise\fmt_noms('Claire Test')[5] ?? [];
$v('porté : bloc 5 sans désignation = formateur du réseau (CRM)', ($b5['formateur'] ?? '') === 'Réseau R.' && ($n5['source'] ?? '') === 'reseau', json_encode($b5));
// le lien envoyé au formateur : sa date dans le suivi (l'écran du dossier dit « lien envoyé le … »)
$GLOBALS['CORPS'] = ['role' => 'f', 'nom' => 'Anne P.'];
$ef = SuiviFranchise\formation_route('POST', '/formation/envoyer', ['name' => 'Test']);
$fs = SuiviFranchise\formation_route('GET', '/formation/suivi', ['name' => 'Test']);
$cl = array_values(array_filter($fs['candidats'] ?? [], fn ($c) => $c['nom'] === 'Claire Test'))[0] ?? null;
$b7 = $cl ? (array_values(array_filter($cl['blocs'], fn ($b) => $b['n'] === 7))[0] ?? []) : [];
$b5 = $cl ? (array_values(array_filter($cl['blocs'], fn ($b) => $b['n'] === 5))[0] ?? []) : [];
$v('porté : suivi — la date du lien envoyé au formateur (envoyeLe), vide sinon', ($ef['ok'] ?? false) === true && preg_match('/^\d{4}-\d{2}-\d{2} /', (string) ($b7['envoyeLe'] ?? '')) === 1
    && ($b5['envoyeLe'] ?? null) === '', json_encode([$b7['envoyeLe'] ?? null, $b5['envoyeLe'] ?? null]));
$GLOBALS['CORPS'] = ['prospect' => 'Claire Test', 'bloc' => 3, 'nom' => 'Paul R.', 'email' => 'paul@x.be'];
SuiviFranchise\formation_route('PUT', '/formation/formateur', ['name' => 'Test']);
$dg = Db::row('SELECT nom, email FROM for_fmt_designations WHERE bloc = 3');
$v('porté : désigner un formateur écrit for_fmt_designations', ($dg['nom'] ?? '') === 'Paul R.' && ($dg['email'] ?? '') === 'paul@x.be');
// Effacer l'e-mail d'un formateur (« Régler l'application », Candidats en formation) : email '' explicite ⇒ effacé.
$GLOBALS['CORPS'] = ['prospect' => 'Claire Test', 'bloc' => 3, 'nom' => 'Paul R.', 'email' => ''];
SuiviFranchise\formation_route('PUT', '/formation/formateur', ['name' => 'Test']);
$fe = Db::row("SELECT email FROM for_fmt_formateurs WHERE nom = 'Paul R.'");
$dg = Db::row('SELECT email FROM for_fmt_designations WHERE bloc = 3');
$fs = SuiviFranchise\formation_route('GET', '/formation/suivi', ['name' => 'Test']);
$cl = array_values(array_filter($fs['candidats'] ?? [], fn ($c) => $c['nom'] === 'Claire Test'))[0] ?? null;
$b3 = $cl ? (array_values(array_filter($cl['blocs'], fn ($b) => $b['n'] === 3))[0] ?? []) : [];
$v('formation : email \'\' explicite efface l\'e-mail du formateur', $fe !== null && $fe['email'] === null && $dg['email'] === null && ($b3['email'] ?? 'x') === '', json_encode([$fe, $dg, $b3['email'] ?? null]));
// La liste des formateurs : la date du dernier lien envoyé (écran Formateurs).
$fa = array_values(array_filter($fs['formateurs'] ?? [], fn ($f) => $f['nom'] === 'Anne P.'))[0] ?? [];
$fp = array_values(array_filter($fs['formateurs'] ?? [], fn ($f) => $f['nom'] === 'Paul R.'))[0] ?? [];
$v('formation : formateurs — envoyeLe du formateur (vide sinon)', preg_match('/^\d{4}-\d{2}-\d{2} /', (string) ($fa['envoyeLe'] ?? '')) === 1 && ($fp['envoyeLe'] ?? null) === '',
    json_encode([$fa, $fp]));
$GLOBALS['CORPS'] = ['prospect' => 'Claire Test'];
SuiviFranchise\examens_route('POST', '/examens/ouvrir', ['name' => 'Test']);
$GLOBALS['CORPS'] = []; $_GET['prospect'] = 'Claire Test';
$ex = SuiviFranchise\examens_route('GET', '/examens/dossier', ['name' => 'Test']);
unset($_GET['prospect']);
$v('porté : examen ouvert, 2 essais, banque lue localement', ($ex['etat']['ouvert'] ?? false) === true && ($ex['etat']['essais'] ?? 0) === 2 && ($ex['etat']['banque'] ?? false) === true);
$a = ['nom' => 'Claire Test', 'projet' => (int) $c1['id'], 'acces' => 1, 'prenom' => 'Claire', 'tok' => 'x'];
$GLOBALS['CORPS'] = ['mode' => 'final'];
$pa = SuiviFranchise\exm_app_route('POST', '/app/examen/commencer', $a, 'fr');
$GLOBALS['CORPS'] = ['id' => $pa['id'] ?? 0, 'reponses' => array_fill(0, count($pa['questions'] ?? []), [])];
$GLOBALS['CRM_APPELS'] = [];
$fin = SuiviFranchise\exm_app_route('POST', '/app/examen/terminer', $a, 'fr');
$note = Db::row("SELECT * FROM for_sf_fil WHERE canal = 'note' ORDER BY id DESC LIMIT 1");
$v('porté : essai final noté au fil (cockpit et CRM)', isset($fin['resultat']) && $note !== null && str_contains((string) $note['objet'], 'Examen théorique')
    && count(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => $x[1] === 'fil' && ($x[2]['tags'] ?? null) === ['Examen théorique'])) === 1);
$st = SuiviFranchise\exm_stats();
$v('porté : exm_stats lit les passages du cockpit', ($st['dossiers'] ?? 0) === 1 && isset($st['questions']->{'Q-MAR-1'}));
SuiviFranchise\gd_documents_crm(-1);
$GLOBALS['CRM_APPELS'] = [];
$gd = SuiviFranchise\guides_route('GET', '/guides', ['name' => 'Test']);
$appDoc = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => str_starts_with($x[1], 'dossier-documents')));
$v('porté : guides, 2 dossiers ⇒ un seul appel dossier-documents?cands=', count($appDoc) === 1 && str_starts_with($appDoc[0][1], 'dossier-documents?cands=') && count($gd['dossiers'] ?? []) === 2,
    json_encode(array_column($appDoc, 1)));
$dc = array_values(array_filter($gd['dossiers'] ?? [], fn ($d) => $d['nom'] === 'Claire Test'))[0] ?? null;
$v('porté : guides, dossier lu avec ses documents du CRM', $dc !== null && $dc['contrat']['signe'] === '2026-12-01' && isset(((array) $dc['guides'])['guide-pre-ouverture'])
    && ($dc['countdown']['id'] ?? 0) === (int) $c1['id'], json_encode($dc));
$v('porté : guides, DIP validé lu au CRM (dipValide)', ($dc['dip']['valide'] ?? '') === '2026-10-15');
SuiviFranchise\gd_documents_crm(-1);
$GLOBALS['CRM_APPELS'] = []; $GLOBALS['CRM_MUET'] = true;
SuiviFranchise\guides_route('GET', '/guides', ['name' => 'Test']);
SuiviFranchise\gd_docs('Claire Test', ['dip']); SuiviFranchise\gd_docs('Marc Deux', ['dip']);
$appDoc = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => str_starts_with($x[1], 'dossier-documents')));
$v('porté : CRM muet ⇒ une seule tentative dans la requête', count($appDoc) === 1);
unset($GLOBALS['CRM_MUET']); SuiviFranchise\gd_documents_crm(-1);
// cdn_signe : la clé du CRM (cdn_cle, portail rec) quand la reprise ne l'a pas encore copiée.
unset($GLOBALS['CLES']['sf_cdn_cle']); $GLOBALS['CLES_REC']['cdn_cle'] = str_repeat('k', 64);
$sg = SuiviFranchise\cdn_signe(1, 2, 3);
$v('porté : cdn_signe reprend cdn_cle du CRM (frm)', $sg === substr(hash_hmac('sha256', 'piece:1:2:3', str_repeat('k', 64)), 0, 40)
    && ($GLOBALS['CLES']['sf_cdn_cle'] ?? '') === str_repeat('k', 64) && ($GLOBALS['PORTAIL']['sf_cdn_cle'] ?? '') === 'frm');
$GLOBALS['PDF_REP'] = '%PDF-1.4 x';
SuiviFranchise\docpdf_rendre(['<!doctype html><html><head><style>.a{color:red}</style></head><body><p>un</p></body></html>',
    '<!doctype html><html><head><style>.b{color:blue}</style></head><body><p>deux</p></body></html>'], $err);
$h = $GLOBALS['PDF_HTML'];
$v('porté : docpdf_rendre, deux documents complets en un seul', substr_count(strtolower($h), '<body') === 1 && str_contains($h, '.a{color:red}') && str_contains($h, '.b{color:blue}')
    && str_contains($h, '<p>un</p>') && str_contains($h, '<p>deux</p>') && substr_count($h, 'page-break-before:always') === 1);
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/sf_port_verifier.php') . ' 2>&1', $vo, $vrc);
$v('porté : sf_port_verifier sort 0', $vrc === 0, implode(' / ', $vo));
// --- routes : session, publiques, intégration, passage de relais -------------------------------------------------------
require_once __DIR__ . '/../src/suivi_franchise/routes.php';
$sec = static fn (string $f): string => (string) file_get_contents(__DIR__ . '/../../shared/src/' . $f);
$v('routes : préfixe seulement', sfRoute('GET', '/formation/suivi/x') === null && sfRoutePublique('GET', '/autre') === null && sfRouteIntegration('GET', '/countdown') === null);
// shared/src/erp_cles.php : la liste blanche du jeton de service (le fichier entier ne se charge pas ici : on teste le motif)
$ecl = $sec('erp_cles.php');
$v('routes : erpRouteIntegration cite les chemins d\'intégration', str_contains($ecl, '/formation/suivi-franchise/integration/') && str_contains($ecl, "'PUT', 'DELETE'"));
$tro = $sec('trooper_service.php');
$v('routes : Trooper — tout /formation/suivi-franchise fermé', substr_count($tro, 'formation/suivi-franchise') >= 2);
// La vraie erpRouteIntegration (shared/src/erp_cles.php), chargée dans un processus à part (ses dépendances sont ici des doublures).
$px = '/formation/suivi-franchise/integration';
$cas = [['POST', "$px/dossiers", 1], ['GET', "$px/dossiers/42", 1], ['PUT', "$px/dossiers/42", 1], ['DELETE', "$px/dossiers/42", 1], ['GET', "$px/emplacement/5", 1],
    ['GET', "$px/guide/42", 1], ['GET', "$px/formateurs/42", 1], ['GET', '/formation/suivi-franchise/countdown', 0], ['POST', '/formation/suivi-franchise/countdown', 0],
    ['GET', "$px/dossiers/42/x", 0], ['PUT', "$px/dossiers", 0], ['POST', "$px/dossiers/42", 0], ['DELETE', "$px/guide/42", 0], ['GET', "$px/dossiers/abc", 0], ['POST', "$px/passe", 1], ['GET', "$px/passe", 0], ['PUT', "$px/passe", 0], ['POST', "$px/passe/x", 0], ['GET', "$px/etat", 1], ['POST', "$px/etat", 0], ['GET', "$px/etat/x", 0]];
$code = 'require ' . var_export(__DIR__ . '/../../shared/src/erp_cles.php', true) . '; foreach (json_decode($argv[1], true) as [$m, $p, $a]) echo (erpRouteIntegration($m, $p) ? 1 : 0) === $a ? "." : "X$m $p
";';
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' ' . escapeshellarg(json_encode($cas)) . ' 2>&1', $eo);
$v('routes : vraie erpRouteIntegration — chaque chemin d\'intégration admis, session et suffixes refusés', implode('', $eo) === str_repeat('.', count($cas)), implode(' | ', $eo));
// PUT /parametres/{clé} (shared/src/writes.php, wr_param_put) refuse les réglages sf.* : processus à part (writes.php définit body()).
$code = 'require ' . var_export(__DIR__ . '/../../shared/src/writes.php', true) . '; foreach (["sf.actif", "SF.crm_public_url", "sf.reprise_2026_12"] as $k) { $r = @wr_param_put($k); echo ($r["error"] ?? "") === "reglage_reserve" ? "." : "X$k "; }';
$eo = [];
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>/dev/null', $eo);
$v('routes : PUT /parametres refuse les réglages sf.* (reglage_reserve)', implode('', $eo) === '...', implode(' | ', $eo));
$I = '/formation/suivi-franchise/integration/dossiers';
$GLOBALS['JETON_OK'] = false; http_response_code(200);
$r = sfRouteIntegration('POST', $I);
$v('routes : sans jeton de service ⇒ 401', http_response_code() === 401 && isset($r['error']));
$GLOBALS['JETON_OK'] = true; http_response_code(200);
$GLOBALS['CORPS'] = ['candId' => 42, 'nom' => 'Karim Benali', 'email' => 'karim@x.be', 'telephone' => '0480', 'lang' => 'nl', 'oppId' => 5, 'ville' => 'Dour',
    'consultant' => 'Pierre', 'signeLe' => '2026-12-01', 'ouverture' => '2027-03-01'];
unset($GLOBALS['REGL']['sf.actif']);
$r = sfRouteIntegration('POST', $I);
$v('routes : actif ≠ 1 ⇒ 409 inactif, rien créé', http_response_code() === 409 && ($r['error'] ?? '') === 'inactif' && Db::row('SELECT id FROM for_sf_dossiers WHERE cand_id = 42') === null);
$GLOBALS['REGL']['sf.actif'] = '1'; http_response_code(200);
$r1 = sfRouteIntegration('POST', $I);
$d = Db::row('SELECT * FROM for_sf_dossiers WHERE cand_id = 42');
$v('routes : dossier créé (etape 0, ouvert, signe_le), PIN, lien', ($r1['cree'] ?? null) === true && http_response_code() === 200 && $d !== null && (int) $d['etape_idx'] === 0
    && $d['statut'] === 'ouvert' && $d['signe_le'] === '2026-12-01' && (int) $d['id'] === $r1['id'] && preg_match('/^\d{6}$/', (string) $r1['pin']) === 1
    && $r1['lien'] === 'https://crm.test/app/#pin=' . $r1['pin'] && $r1['countdownId'] > 0, json_encode($r1));
$v('routes : dossier reçu ⇒ recu_le posé (maintenant)', $d['recu_le'] !== null && abs(strtotime((string) $d['recu_le']) - (int) Db::row('SELECT UNIX_TIMESTAMP(NOW()) t')['t']) < 60, (string) $d['recu_le']);
$cdn = Db::row('SELECT * FROM for_cdn_projets WHERE prospect = ?', ['Karim Benali']);
$v('routes : countdown relié (emplacement, ouverture, langue)', $cdn !== null && (int) $cdn['opp_id'] === 5 && $cdn['ouverture'] === '2027-03-01' && $cdn['lang'] === 'nl' && (int) $cdn['id'] === $r1['countdownId']);
Db::exec("UPDATE for_sf_dossiers SET recu_le = '2026-01-02 03:04:05' WHERE cand_id = 42");
$r2 = sfRouteIntegration('POST', $I);
$v('routes : rejeu ⇒ recu_le inchangé', Db::row('SELECT recu_le FROM for_sf_dossiers WHERE cand_id = 42')['recu_le'] === '2026-01-02 03:04:05');
$vr = SuiviFranchise\sf_dossier_vue((int) $r1['id'], false);
$v('routes : dossier reçu à l’étape 0, rien au fil ⇒ premier e-mail à envoyer', ($vr['premierMail']['aEnvoyer'] ?? null) === true, json_encode($vr['premierMail'] ?? null));
$v('routes : rejeu (même candId) ⇒ même dossier, cree false, même PIN, un seul countdown',
    ($r2['cree'] ?? null) === false && $r2['id'] === $r1['id'] && $r2['pin'] === $r1['pin'] && $r2['countdownId'] === $r1['countdownId']
    && (int) Db::row("SELECT COUNT(*) n FROM for_sf_dossiers WHERE cand_id = 42")['n'] === 1 && (int) Db::row("SELECT COUNT(*) n FROM for_cdn_projets WHERE prospect = 'Karim Benali'")['n'] === 1);
// Un countdown orphelin du même nom : jamais adopté
Db::exec("INSERT INTO for_cdn_projets (prospect, nom) VALUES ('Orphelin Nom', 'x')");
$idOrph = (int) Db::pdo()->lastInsertId();
$GLOBALS['CORPS'] = ['candId' => 77, 'nom' => 'Orphelin Nom']; http_response_code(200);
$ro = sfRouteIntegration('POST', $I);
$v('routes : countdown orphelin du même nom ⇒ 409 countdown_existant, aucun dossier', http_response_code() === 409 && ($ro['error'] ?? '') === 'countdown_existant'
    && ($ro['countdownId'] ?? 0) === $idOrph && Db::row('SELECT id FROM for_sf_dossiers WHERE cand_id = 77') === null && (int) Db::row("SELECT COUNT(*) n FROM for_cdn_projets WHERE prospect = 'Orphelin Nom'")['n'] === 1);
Db::exec('DELETE FROM for_cdn_projets WHERE id = ?', [$idOrph]);
// Le verrou du nom tenu par une autre connexion : l'appel échoue proprement, rien n'est inséré
$autre = new PDO((string) getenv('SF_TEST_DSN'), (string) getenv('SF_TEST_USER'), (string) getenv('SF_TEST_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$nomV = 'Verrou Test';
$autre->prepare('SELECT GET_LOCK(?, 1)')->execute(['sf_nom:' . substr(sha1(mb_strtolower($nomV)), 0, 32)]);
$GLOBALS['SF_VERROU_DELAI'] = 1; $GLOBALS['CORPS'] = ['candId' => 78, 'nom' => $nomV]; http_response_code(200);
$rv = sfRouteIntegration('POST', $I);
$v('routes : nom verrouillé par une autre connexion ⇒ 503 occupé, aucune insertion', http_response_code() === 503 && ($rv['error'] ?? '') === 'occupe' && Db::row('SELECT id FROM for_sf_dossiers WHERE cand_id = 78') === null);
$autre->prepare('SELECT RELEASE_LOCK(?)')->execute(['sf_nom:' . substr(sha1(mb_strtolower($nomV)), 0, 32)]);
http_response_code(200);
$rv = sfRouteIntegration('POST', $I);
$v('routes : verrou relâché ⇒ le dossier se crée (et le verrou est rendu)', ($rv['cree'] ?? null) === true);
sfRouteIntegration('DELETE', $I . '/78'); unset($GLOBALS['SF_VERROU_DELAI']);
$GLOBALS['CORPS'] = ['candId' => 43, 'nom' => 'Karim Benali']; http_response_code(200);
$rh = sfRouteIntegration('POST', $I);
$v('routes : homonyme d\'un autre candidat ⇒ 409, rien créé', http_response_code() === 409 && ($rh['error'] ?? '') === 'homonyme' && Db::row('SELECT id FROM for_sf_dossiers WHERE cand_id = 43') === null);
$GLOBALS['CORPS'] = ['nom' => 'Sans id']; http_response_code(200);
sfRouteIntegration('POST', $I);
$v('routes : sans candId ⇒ 422', http_response_code() === 422);
http_response_code(200);
$g = sfRouteIntegration('GET', $I . '/42');
$nEt = (int) Db::row('SELECT COUNT(*) n FROM for_sf_etapes WHERE actif = 1')['n'];
$v('routes : GET dossier ⇒ étape 0 « Montage financier », total, ouverture', ($g['etapeIdx'] ?? -1) === 0 && ($g['etapeNom'] ?? '') === 'Montage financier' && $g['etape'] === 1
    && $g['total'] === $nEt && $nEt > 0 && $g['ouverture'] === '2027-03-01' && is_int($g['joursRestants']) && $g['statut'] === 'ouvert' && $g['lien'] === $r1['lien'], json_encode($g));
$v('routes : GET dossier ⇒ son id (celui du passage de relais, pour le lien #dossier?id= du CRM)', is_int($g['id'] ?? null) && $g['id'] === $r1['id']
    && $g['id'] === (int) Db::row('SELECT id FROM for_sf_dossiers WHERE cand_id = 42')['id'], json_encode($g));
http_response_code(200); sfRouteIntegration('GET', $I . '/999');
$v('routes : GET dossier inconnu ⇒ 404', http_response_code() === 404);
// Les lectures du CRM
http_response_code(200);
$em = sfRouteIntegration('GET', '/formation/suivi-franchise/integration/emplacement/5');
$v('routes : GET emplacement ⇒ ouverture + countdownId', ($em['ouverture'] ?? null) === '2027-03-01' && ($em['countdownId'] ?? 0) === $r1['countdownId']);
$gu = sfRouteIntegration('GET', '/formation/suivi-franchise/integration/guide/42');
$v('routes : GET guide ⇒ points, lien, PIN, ouverture', count($gu['points'] ?? []) > 0 && $gu['pin'] === $r1['pin'] && $gu['lien'] === $r1['lien'] && $gu['ouverture'] === '2027-03-01');
$prG = Db::row('SELECT consultant, contact_email, contact_tel FROM for_cdn_projets WHERE id = ?', [$r1['countdownId']]);
$v('routes : GET guide ⇒ le consultant du dossier {nom, email, telephone}', ($gu['consultant'] ?? null) === ['nom' => 'Pierre',
    'email' => (string) ($prG['contact_email'] ?? ''), 'telephone' => (string) ($prG['contact_tel'] ?? '')] && (string) $prG['consultant'] === 'Pierre', json_encode([$gu['consultant'] ?? null, $prG]));
Db::exec("UPDATE for_cdn_projets SET contact_email = 'pierre@atelierby.be', contact_tel = NULL WHERE id = ?", [$r1['countdownId']]);
$gu2 = sfRouteIntegration('GET', '/formation/suivi-franchise/integration/guide/42');
$v('routes : GET guide ⇒ contact affiché du countdown, \'\' quand il manque', ($gu2['consultant'] ?? null) === ['nom' => 'Pierre', 'email' => 'pierre@atelierby.be', 'telephone' => ''], json_encode($gu2['consultant'] ?? null));
Db::exec('UPDATE for_cdn_projets SET contact_email = ?, contact_tel = ? WHERE id = ?', [$prG['contact_email'], $prG['contact_tel'], $r1['countdownId']]);
Db::exec("INSERT INTO for_fmt_designations (dossier_id, bloc, nom) VALUES (?, 3, 'Anne P.')", [$r1['id']]);
$fo = sfRouteIntegration('GET', '/formation/suivi-franchise/integration/formateurs/42');
$v('routes : GET formateurs ⇒ {blocs:{3: nom}}', json_encode($fo) === '{"blocs":{"3":"Anne P."}}', json_encode($fo));
// Des lignes rangées par le nom, dans chaque table du domaine
$nm = 'Karim Benali';
Db::exec('INSERT INTO for_fmt_suivis (prospect, token, cree_le) VALUES (?, ?, NOW())', [$nm, str_repeat('b', 32)]);
Db::exec("INSERT INTO for_fmt_validations (prospect, bloc, formateur, valide_le) VALUES (?, 3, 'Anne P.', NOW())", [$nm]);
Db::exec("INSERT INTO for_fmt_photos (prospect, bloc, mime, data, cree_le) VALUES (?, 3, 'image/jpeg', 'x', NOW())", [$nm]);
Db::exec('INSERT INTO for_exam_ouverture (prospect, ouvert_le) VALUES (?, NOW())', [$nm]);
Db::exec("INSERT INTO for_exam_passage (prospect, mode, questions, debut) VALUES (?, 'final', '[]', NOW())", [$nm]);
Db::exec("INSERT INTO for_gd_equipe (prospect, nom, cree_le) VALUES (?, 'Employé', NOW())", [$nm]);
Db::exec("INSERT INTO for_gd_recyclages (prospect, item, le, cree_le) VALUES (?, 'C-1', '2026-12-02', NOW())", [$nm]);
Db::exec("INSERT INTO for_gd_rappels (prospect, item, echeance, envoye_le) VALUES (?, 'C-1', '2027-01-01', NOW())", [$nm]);
Db::exec("INSERT INTO for_sf_fil (dossier_id, sens, canal, objet) VALUES (?, 'note', 'note', 'n')", [$r1['id']]);
// Renommage
$GLOBALS['CORPS'] = ['nom' => 'Karim Benali-Diallo', 'email' => 'k2@x.be']; http_response_code(200);
$pu = sfRouteIntegration('PUT', $I . '/42');
$suit = true; $reste = [];
foreach (SuiviFranchise\SF_TABLES_PAR_NOM as [$t, $col]) {
    if ((int) Db::row("SELECT COUNT(*) n FROM $t WHERE $col = 'Karim Benali-Diallo'")['n'] < 1 || (int) Db::row("SELECT COUNT(*) n FROM $t WHERE $col = 'Karim Benali'")['n'] > 0) { $suit = false; $reste[] = $t; }
}
$v('routes : PUT renomme le dossier et chaque table rangée par le nom', ($pu['ok'] ?? false) === true && $suit && Db::row('SELECT email FROM for_sf_dossiers WHERE cand_id = 42')['email'] === 'k2@x.be'
    && Db::row('SELECT nom FROM for_sf_dossiers WHERE cand_id = 42')['nom'] === 'Karim Benali-Diallo', json_encode($reste));
$v('routes : PUT : le PIN et le lien suivent', sfRouteIntegration('GET', $I . '/42')['lien'] === $r1['lien']);
$GLOBALS['CORPS'] = ['nom' => 'Claire Test']; http_response_code(200);
sfRouteIntegration('PUT', $I . '/42');
$v('routes : PUT vers un nom déjà pris ⇒ 409, rien changé', http_response_code() === 409 && Db::row('SELECT nom FROM for_sf_dossiers WHERE cand_id = 42')['nom'] === 'Karim Benali-Diallo');
Db::exec("INSERT INTO for_gd_equipe (prospect, nom, cree_le) VALUES ('Nom Occupé', 'E', NOW())");
$GLOBALS['CORPS'] = ['nom' => 'Nom Occupé']; http_response_code(200);
sfRouteIntegration('PUT', $I . '/42');
$v('routes : PUT vers un nom déjà rangé ailleurs (for_gd_equipe) ⇒ 409', http_response_code() === 409 && Db::row('SELECT nom FROM for_sf_dossiers WHERE cand_id = 42')['nom'] === 'Karim Benali-Diallo');
Db::exec("DELETE FROM for_gd_equipe WHERE prospect = 'Nom Occupé'");
$GLOBALS['CORPS'] = ['lang' => 'de']; http_response_code(200);
sfRouteIntegration('PUT', $I . '/42');
$v('routes : PUT langue invalide ⇒ 422', http_response_code() === 422);
// Effacement
http_response_code(200); $GLOBALS['CORPS'] = [];
$del = sfRouteIntegration('DELETE', $I . '/42');
$nm = 'Karim Benali-Diallo'; $reste = [];
foreach (SuiviFranchise\SF_TABLES_PAR_NOM as [$t, $col]) { if ((int) Db::row("SELECT COUNT(*) n FROM $t WHERE $col = ?", [$nm])['n'] > 0) { $reste[] = $t; } }
foreach (['for_cdn_points', 'for_cdn_acces', 'for_cdn_push', 'for_cdn_notifs', 'for_cdn_events'] as $t) { if ((int) Db::row("SELECT COUNT(*) n FROM $t WHERE projet_id = ?", [$r1['countdownId']])['n'] > 0) { $reste[] = $t; } }
foreach (['for_fmt_designations', 'for_sf_fil'] as $t) { if ((int) Db::row("SELECT COUNT(*) n FROM $t WHERE dossier_id = ?", [$r1['id']])['n'] > 0) { $reste[] = $t; } }
$v('routes : DELETE efface le dossier et tout ce qui s\'y rattache', ($del['ok'] ?? false) === true && $reste === [] && Db::row('SELECT id FROM for_sf_dossiers WHERE cand_id = 42') === null, json_encode($reste));
http_response_code(200); sfRouteIntegration('DELETE', $I . '/42');
$v('routes : DELETE d\'un dossier inconnu ⇒ 404', http_response_code() === 404);
// Effacement RGPD du CRM (?nom=) : une fiche sans dossier, mais avec des lignes rangées par son nom (formation ajoutée à la main, countdown).
$nmS = 'Olga Sans Dossier';
Db::exec("INSERT INTO for_cdn_projets (prospect, nom) VALUES (?, 'L’Atelier By Olga')", [$nmS]);
$cdS = (int) Db::row('SELECT id FROM for_cdn_projets WHERE prospect = ?', [$nmS])['id'];
Db::exec("INSERT INTO for_cdn_points (projet_id, titre) VALUES (?, 'Point Olga')", [$cdS]);
Db::exec('INSERT INTO for_fmt_suivis (prospect, token, cree_le) VALUES (?, ?, NOW())', [$nmS, str_repeat('c', 32)]);
Db::exec("INSERT INTO for_fmt_validations (prospect, bloc, formateur, valide_le) VALUES (?, 2, 'Anne P.', NOW())", [$nmS]);
Db::exec('INSERT INTO for_exam_ouverture (prospect, ouvert_le) VALUES (?, NOW())', [$nmS]);
$resteS = static function () use ($nmS, $cdS): array {
    $r = [];
    foreach (SuiviFranchise\SF_TABLES_PAR_NOM as [$t, $col]) { if ((int) Db::row("SELECT COUNT(*) n FROM $t WHERE $col = ?", [$nmS])['n'] > 0) { $r[] = $t; } }
    if ((int) Db::row('SELECT COUNT(*) n FROM for_cdn_points WHERE projet_id = ?', [$cdS])['n'] > 0) { $r[] = 'for_cdn_points'; }
    return $r;
};
http_response_code(200); unset($_GET['nom']);
sfRouteIntegration('DELETE', $I . '/77');
$v('routes : DELETE sans dossier ni ?nom= ⇒ 404, rien effacé', http_response_code() === 404 && count($resteS()) === 5, json_encode($resteS()));
http_response_code(200); $_GET['nom'] = 'Claire Test';
sfRouteIntegration('DELETE', $I . '/77');
$v('routes : DELETE ?nom= d\'un nom porté par le dossier d\'une AUTRE fiche ⇒ 409 homonyme, rien effacé', http_response_code() === 409
    && Db::row("SELECT id FROM for_sf_dossiers WHERE nom = 'Claire Test'") !== null);
http_response_code(200); $_GET['nom'] = $nmS;
$delS = sfRouteIntegration('DELETE', $I . '/77');
unset($_GET['nom']);
$v('routes : DELETE ?nom= sans dossier ⇒ {ok, sansDossier}, les lignes rangées par le nom et le countdown effacés', http_response_code() === 200
    && $delS === ['ok' => true, 'sansDossier' => true] && $resteS() === [], json_encode([$delS, $resteS()]));
$v('routes : DELETE ?nom= : les autres dossiers intacts', Db::row("SELECT id FROM for_sf_dossiers WHERE nom = 'Claire Test'") !== null);
$v('routes : autres dossiers intacts', Db::row("SELECT id FROM for_sf_dossiers WHERE nom = 'Claire Test'") !== null);
// Effacement RGPD (?rgpd=1) : le dossier part ET le journal du cockpit est pseudonymisé (le nom, l'ancien nom d'un
// renommage) ; la trace de l'effacement ne porte pas le nom. Sans rgpd (remise au DIP, recommencer) : le journal ne bouge pas.
Db::exec('CREATE TABLE IF NOT EXISTS ceo_journal_entry (id INT AUTO_INCREMENT PRIMARY KEY, happened_at DATETIME NOT NULL, actor VARCHAR(120) NOT NULL,
    kind VARCHAR(120) NOT NULL, project VARCHAR(190) NOT NULL, message TEXT NOT NULL)');
Db::exec('TRUNCATE TABLE ceo_journal_entry');
$GLOBALS['JOURNAL_DB'] = true;
Db::exec("INSERT INTO ceo_journal_entry (happened_at, actor, kind, project, message) VALUES (NOW(), 'CEO', 'Action', 'Autre projet', 'rien à voir')");
$GLOBALS['CORPS'] = ['candId' => 44, 'nom' => 'Rita Rgpd', 'email' => 'rita@x.be']; http_response_code(200);
sfRouteIntegration('POST', $I);
$GLOBALS['CORPS'] = ['nom' => 'Rita Rgpd-Neuve']; http_response_code(200);
sfRouteIntegration('PUT', $I . '/44');
$GLOBALS['CORPS'] = ['candId' => 45, 'nom' => 'Sam Garde', 'email' => 'sam@x.be']; http_response_code(200);
sfRouteIntegration('POST', $I);
$porte = static fn (string $n): int => (int) Db::row('SELECT COUNT(*) n FROM ceo_journal_entry WHERE project = ? OR message LIKE ?', [$n, '%' . $n . '%'])['n'];
$v('rgpd : le journal porte le nom avant (reçu, renommé)', $porte('Rita Rgpd') >= 2 && $porte('Rita Rgpd-Neuve') >= 1, (string) $porte('Rita Rgpd'));
$nSam = $porte('Sam Garde');
$GLOBALS['CORPS'] = []; http_response_code(200);
$_GET['nom'] = 'Rita Rgpd-Neuve'; $_GET['rgpd'] = '1';
$dr = sfRouteIntegration('DELETE', $I . '/44');
unset($_GET['nom'], $_GET['rgpd']);
$v('rgpd : le dossier est effacé', http_response_code() === 200 && ($dr['ok'] ?? false) === true && Db::row('SELECT id FROM for_sf_dossiers WHERE cand_id = 44') === null, json_encode($dr));
$v('rgpd : plus aucune entrée du journal ne porte le nom ni l’ancien nom', $porte('Rita Rgpd') === 0 && $porte('Rita') === 0,
    json_encode(Db::rows("SELECT project, message FROM ceo_journal_entry WHERE message LIKE '%Rita%' OR project LIKE '%Rita%'"), JSON_UNESCAPED_UNICODE));
$tr = Db::row("SELECT project, message FROM ceo_journal_entry WHERE message LIKE 'dossier_efface%' ORDER BY id DESC LIMIT 1");
$v('rgpd : la trace de l’effacement existe, sans le nom', $tr !== null && $tr['project'] === 'candidat effacé' && !str_contains((string) $tr['message'], 'Rita'), json_encode($tr, JSON_UNESCAPED_UNICODE));
$v('rgpd : les entrées pseudonymisées disent « candidat effacé »', (int) Db::row("SELECT COUNT(*) n FROM ceo_journal_entry WHERE project = 'candidat effacé'")['n'] >= 3);
$v('rgpd : les autres entrées intactes (autre dossier, autre projet)', $porte('Sam Garde') === $nSam && $nSam >= 1
    && (int) Db::row("SELECT COUNT(*) n FROM ceo_journal_entry WHERE project = 'Autre projet' AND message = 'rien à voir'")['n'] === 1);
$avantJ = Db::rows('SELECT id, project, message FROM ceo_journal_entry ORDER BY id');
http_response_code(200);
$ds = sfRouteIntegration('DELETE', $I . '/45');
$apresJ = Db::rows('SELECT id, project, message FROM ceo_journal_entry ORDER BY id');
$v('sans rgpd : le dossier part, le journal d’avant ne bouge pas (sa trace porte le nom, comme avant)', ($ds['ok'] ?? false) === true
    && array_slice($apresJ, 0, count($avantJ)) === $avantJ && count($apresJ) === count($avantJ) + 1 && end($apresJ)['project'] === 'Sam Garde', json_encode(end($apresJ), JSON_UNESCAPED_UNICODE));
// RGPD sans dossier (?nom=, lignes rangées par le nom) : le journal du nom est aussi pseudonymisé.
Db::exec("INSERT INTO ceo_journal_entry (happened_at, actor, kind, project, message) VALUES (NOW(), 'suivi-franchise', 'formation_ajout', 'Tina Seule', 'formation_ajout · formation · {\"prospect\":\"Tina Seule\"}')");
Db::exec('INSERT INTO for_fmt_suivis (prospect, token, cree_le) VALUES (?, ?, NOW())', ['Tina Seule', str_repeat('t', 32)]);
http_response_code(200); $_GET['nom'] = 'Tina Seule'; $_GET['rgpd'] = '1';
$dt = sfRouteIntegration('DELETE', $I . '/46');
unset($_GET['nom'], $_GET['rgpd']);
$v('rgpd sans dossier : lignes effacées et journal pseudonymisé', ($dt['sansDossier'] ?? false) === true && $porte('Tina Seule') === 0
    && (int) Db::row("SELECT COUNT(*) n FROM for_fmt_suivis WHERE prospect = 'Tina Seule'")['n'] === 0, json_encode($dt));
unset($GLOBALS['JOURNAL_DB']);
Db::exec('DROP TABLE IF EXISTS ceo_journal_entry');
// « Arrêter » / « Rouvrir » une fiche passée, depuis le CRM (PUT {statut, motif, par}) : le dossier suit, une note au fil
// du cockpit, et RIEN ne repart au CRM (pas de boucle : c'est lui qui le demande).
$GLOBALS['CORPS'] = ['candId' => 47, 'nom' => 'Ugo Arret', 'email' => 'ugo@x.be']; http_response_code(200);
$ru = sfRouteIntegration('POST', $I);
$GLOBALS['CRM_APPELS'] = [];
$statutDe = static fn (): array => Db::row('SELECT statut, motif FROM for_sf_dossiers WHERE cand_id = 47');
$filDe = static fn (): array => array_column(Db::rows('SELECT objet FROM for_sf_fil WHERE dossier_id = ? ORDER BY id', [(int) $ru['id']]), 'objet');
$GLOBALS['CORPS'] = ['statut' => 'arrete']; http_response_code(200);
sfRouteIntegration('PUT', $I . '/47');
$v('statut : arrêt sans motif ⇒ 422, rien changé', http_response_code() === 422 && $statutDe()['statut'] === 'ouvert');
$GLOBALS['CORPS'] = ['statut' => 'gele', 'motif' => 'x']; http_response_code(200);
sfRouteIntegration('PUT', $I . '/47');
$v('statut : valeur inconnue ⇒ 422', http_response_code() === 422 && $statutDe()['statut'] === 'ouvert');
$GLOBALS['CORPS'] = ['statut' => 'arrete', 'motif' => 'Projet abandonné', 'par' => 'Pierre (CRM)']; http_response_code(200);
$pa = sfRouteIntegration('PUT', $I . '/47');
$v('statut : arrêté depuis le CRM (statut, motif, note au fil)', http_response_code() === 200 && ($pa['ok'] ?? false) === true && ($pa['change'] ?? null) === true
    && $statutDe() === ['statut' => 'arrete', 'motif' => 'Projet abandonné'] && in_array('Arrêt parcours', $filDe(), true), json_encode([$pa, $statutDe(), $filDe()], JSON_UNESCAPED_UNICODE));
$v('statut : rien ne repart au CRM (pas de boucle)', array_filter($GLOBALS['CRM_APPELS'], fn ($x) => $x[1] === 'dossier-statut' || $x[1] === 'fil') === [], json_encode($GLOBALS['CRM_APPELS']));
http_response_code(200);
$pa2 = sfRouteIntegration('PUT', $I . '/47');
$v('statut : rejoué ⇒ 200, rien de plus (pas de seconde note)', http_response_code() === 200 && ($pa2['change'] ?? null) === false && count(array_keys($filDe(), 'Arrêt parcours', true)) === 1);
$GLOBALS['CORPS'] = ['statut' => 'ouvert', 'par' => 'Pierre (CRM)']; http_response_code(200);
$po = sfRouteIntegration('PUT', $I . '/47');
$v('statut : rouvert depuis le CRM (motif retiré, note au fil)', http_response_code() === 200 && ($po['change'] ?? null) === true && $statutDe() === ['statut' => 'ouvert', 'motif' => null]
    && in_array('Parcours rouvert', $filDe(), true) && $GLOBALS['CRM_APPELS'] === [], json_encode([$po, $statutDe()]));
Db::exec("UPDATE for_sf_dossiers SET statut = 'abouti' WHERE cand_id = 47");
$GLOBALS['CORPS'] = ['statut' => 'arrete', 'motif' => 'x']; http_response_code(200);
$pb = sfRouteIntegration('PUT', $I . '/47');
$v('statut : arrêter un dossier abouti ⇒ 409 abouti, rien changé', http_response_code() === 409 && ($pb['error'] ?? '') === 'abouti' && $statutDe()['statut'] === 'abouti');
http_response_code(200); $GLOBALS['CORPS'] = ['statut' => 'arrete', 'motif' => 'x'];
sfRouteIntegration('PUT', $I . '/948');
$v('statut : dossier inconnu ⇒ 404', http_response_code() === 404);
$GLOBALS['CORPS'] = []; http_response_code(200);
sfRouteIntegration('DELETE', $I . '/47');
// Publiques
http_response_code(200);
unset($GLOBALS['REGL']['sf.actif']);
$rE1 = sfRoutePublique('POST', '/formation/suivi-franchise/app/connexion'); $cE1 = http_response_code(); http_response_code(200);
$rE2 = sfRoutePublique('GET', '/formation/suivi-franchise/formation-app/vue'); $cE2 = http_response_code(); http_response_code(200);
$v('routes : publiques éteintes (actif ≠ 1) ⇒ 503 suivi_franchise_eteint, jamais 401', $rE1 === ['error' => 'suivi_franchise_eteint'] && $cE1 === 503
    && $rE2 === ['error' => 'suivi_franchise_eteint'] && $cE2 === 503, json_encode([$cE1, $rE1, $cE2, $rE2]));
$GLOBALS['REGL']['sf.actif'] = '1';
$GLOBALS['CORPS'] = ['t' => 'inexistant'];
$pf = sfRoutePublique('GET', '/formation/suivi-franchise/formation-app/vue');
$v('routes : publiques actives — le préfixe est retiré, _code posé', ($pf['error'] ?? '') === 'lien' && !isset($pf['_code']) && http_response_code() === 403, json_encode($pf));
$v('routes : publique inconnue ⇒ null hors app/formation-app', sfRoutePublique('GET', '/formation/suivi-franchise/countdown') === null);
unset($GLOBALS['REGL']['sf.actif']); http_response_code(200);
// Session
$GLOBALS['ACCES_MODE'] = 'console'; $GLOBALS['ACCES_ID'] = ['role' => 'franchise'];
$rf = sfRoute('GET', '/formation/suivi-franchise/equipe');
$v('routes : session franchise ⇒ 403', http_response_code() === 403 && isset($rf['error']));
http_response_code(200);
$GLOBALS['ACCES_ID'] = ['role' => 'siege', 'nom' => 'Pierre']; $GLOBALS['CONSOLE'] = ['role' => 'siege', 'nom' => 'Pierre'];
$eq = sfRoute('GET', '/formation/suivi-franchise/equipe');
$v('routes : siège ⇒ GET /equipe', isset($eq['equipe']) && is_array($eq['equipe']));
$qq = sfRoute('GET', '/formation/suivi-franchise/qui');
$v('routes : siège ⇒ GET /qui', isset($qq['nom'], $qq['fonction']));
$GLOBALS['REGL']['sf.actif'] = '1';
$cl = sfRoute('GET', '/formation/suivi-franchise/countdown');
$v('routes : /countdown → countdown_route', isset($cl['projets']) || isset($cl['modele']) || is_array($cl), json_encode(array_keys((array) $cl)));
$fs = sfRoute('GET', '/formation/suivi-franchise/formation/suivi');
$v('routes : /formation/suivi → formation_route (préfixe retiré)', isset($fs['candidats']), json_encode(array_keys((array) $fs)));
$gdr = sfRoute('GET', '/formation/suivi-franchise/guides');
$v('routes : /guides → guides_route', isset($gdr['dossiers']), json_encode(array_keys((array) $gdr)));
http_response_code(200);
$inc = sfRoute('GET', '/formation/suivi-franchise/inconnu');
$v('routes : route inconnue ⇒ 404', http_response_code() === 404 && isset($inc['error']));
unset($GLOBALS['REGL']['sf.actif']);
http_response_code(200);
$GLOBALS['CORPS'] = ['ecrire' => false];
$rep = sfRoute('POST', '/formation/suivi-franchise/reprise');
$v('routes : POST /reprise (simulation) ⇒ bilan, même éteint', isset($rep['dossiers']) && ($rep['ecrit'] ?? null) === false, json_encode($rep));
http_response_code(200);

// Mode « ouvert » (l'API laisse passer tout le monde) : seule une identité VÉRIFIÉE ouvre les routes de session.
$GLOBALS['ACCES_MODE'] = 'ouvert'; $GLOBALS['ACCES_ID'] = null; unset($GLOBALS['CONSOLE'], $_GET['de'], $_COOKIE['sf_qui']);
$GLOBALS['REGL']['sf.actif'] = '1';
$pid = (int) Db::row('SELECT id FROM for_cdn_projets ORDER BY id LIMIT 1')['id'];
$anon = [['GET', '/countdown'], ['GET', "/countdown/projets/$pid"], ['GET', '/formation/suivi'], ['GET', '/equipe'], ['GET', '/qui'], ['GET', '/guides'],
    ['POST', "/countdown/projets/$pid/pin"], ['POST', "/countdown/projets/$pid/acces"], ['POST', '/countdown/projets'], ['POST', '/reprise'], ['DELETE', '/countdown/acces/1']];
$pinAvant = (string) Db::row('SELECT pin FROM for_cdn_projets WHERE id = ?', [$pid])['pin'];
$GLOBALS['CORPS'] = ['mail' => true, 'sms' => true, 'prospect' => 'Intrus', 'ecrire' => true]; $nMail = count(Smtp::$envoyes);
$codes = [];
foreach ($anon as [$m, $c]) { http_response_code(200); $r = sfRoute($m, '/formation/suivi-franchise' . $c); $codes[] = http_response_code() === 401 && ($r['error'] ?? '') === 'identite' ? '.' : "X$m $c"; }
$v('routes ouvert : anonyme ⇒ 401 identite (lectures et écritures)', implode('', $codes) === str_repeat('.', count($anon)), implode(' ', $codes));
$v('routes ouvert : anonyme ⇒ rien n\'a bougé (PIN, e-mails, countdown)', (string) Db::row('SELECT pin FROM for_cdn_projets WHERE id = ?', [$pid])['pin'] === $pinAvant
    && count(Smtp::$envoyes) === $nMail && Db::row("SELECT id FROM for_cdn_projets WHERE prospect = 'Intrus'") === null);
$_SERVER['HTTP_REFERER'] = 'https://x.be/formation/index.html'; http_response_code(200);
sfRoute('GET', '/formation/suivi-franchise/countdown');
$v('routes ouvert : l\'arrivée par le portail (« Siège » par défaut) n\'est pas une identité', http_response_code() === 401);
unset($_SERVER['HTTP_REFERER']);
$_COOKIE['sf_qui'] = SuiviFranchise\sf_jeton_faire('Pierre B.', 'Recrutement & développement', time() + 3600); http_response_code(200);
$GLOBALS['CORPS'] = [];
$cl = sfRoute('GET', '/formation/suivi-franchise/countdown');
$v('routes ouvert : cookie sf_qui signé ⇒ servi', http_response_code() === 200 && !isset($cl['error']), json_encode(array_keys((array) $cl)));
unset($_COOKIE['sf_qui']); $_GET['de'] = SuiviFranchise\sf_jeton_faire('Nadia K.', 'Consultant', time() + 300); http_response_code(200);
$fs = sfRoute('GET', '/formation/suivi-franchise/formation/suivi');
$v('routes ouvert : lien ?de= signé ⇒ servi, cookie posé', isset($fs['candidats']) && isset($_COOKIE['sf_qui']));
unset($_GET['de']);
$_COOKIE['sf_qui'] = substr($_COOKIE['sf_qui'], 0, -2) . 'zz'; http_response_code(200);
sfRoute('GET', '/formation/suivi-franchise/countdown');
$v('routes ouvert : cookie falsifié ⇒ 401', http_response_code() === 401);
unset($_COOKIE['sf_qui']);
$GLOBALS['CONSOLE'] = ['role' => 'franchise', 'nom' => 'Boutique']; http_response_code(200);
sfRoute('GET', '/formation/suivi-franchise/countdown');
$v('routes ouvert : console d\'un magasin ⇒ 401', http_response_code() === 401);
$GLOBALS['CONSOLE'] = ['role' => 'siege', 'nom' => 'Nadia K.']; http_response_code(200);
sfRoute('GET', '/formation/suivi-franchise/countdown');
$v('routes ouvert : console du siège ⇒ servi', http_response_code() === 200);
// Éteint : seules l'équipe, qui et la reprise répondent (identité toujours exigée).
unset($GLOBALS['REGL']['sf.actif']);
$codes = [];
foreach ([['GET', '/countdown'], ['GET', '/formation/suivi'], ['GET', '/guides'], ['GET', '/examens/dossier'], ['POST', "/countdown/projets/$pid/pin"], ['POST', "/countdown/projets/$pid/acces"]] as [$m, $c]) {
    http_response_code(200); $r = sfRoute($m, '/formation/suivi-franchise' . $c); $codes[] = http_response_code() === 409 && ($r['error'] ?? '') === 'inactif' ? '.' : "X$m $c";
}
$v('routes éteintes : 409 inactif sauf équipe, qui, reprise', implode('', $codes) === '......' && (string) Db::row('SELECT pin FROM for_cdn_projets WHERE id = ?', [$pid])['pin'] === $pinAvant, implode(' ', $codes));
http_response_code(200); $eq = sfRoute('GET', '/formation/suivi-franchise/equipe'); $c1x = http_response_code();
http_response_code(200); $qq = sfRoute('GET', '/formation/suivi-franchise/qui'); $c2x = http_response_code();
http_response_code(200); $GLOBALS['CORPS'] = ['ecrire' => false]; $rep = sfRoute('POST', '/formation/suivi-franchise/reprise'); $c3x = http_response_code();
$v('routes éteintes : équipe, qui, reprise répondent', $c1x === 200 && isset($eq['equipe']) && $c2x === 200 && ($qq['nom'] ?? '') === 'Nadia K.' && $c3x === 200 && isset($rep['dossiers']));
unset($GLOBALS['CONSOLE']); http_response_code(200);
sfRoute('GET', '/formation/suivi-franchise/equipe');
$v('routes éteintes : équipe sans identité ⇒ 401', http_response_code() === 401);
http_response_code(200);
$GLOBALS['ACCES_MODE'] = 'console'; $GLOBALS['ACCES_ID'] = null; $GLOBALS['JETON_OK'] = false; $GLOBALS['CORPS'] = [];

// --- passe : la route du cron ------------------------------------------------------------------------------------------
$GLOBALS['JETON_OK'] = true; http_response_code(200);
$PS = '/formation/suivi-franchise/integration/passe';
$GLOBALS['CORPS'] = ['force' => true];
Db::exec('DELETE FROM for_cdn_notifs');
unset($GLOBALS['REGL']['sf.actif']); unset($GLOBALS['REGL']['sf.cdn_passe_le']); unset($GLOBALS['REGL']['sf.guides_passe_le']);
$r0 = sfRouteIntegration('POST', $PS);
$v('passe : sans sf.actif ⇒ actif false, aucune notification', ($r0['actif'] ?? null) === false && $r0['countdown'] === ['actif' => false]
    && $r0['guides'] === ['actif' => false] && (int) Db::row('SELECT COUNT(*) n FROM for_cdn_notifs')['n'] === 0, json_encode($r0));
$GLOBALS['JETON_OK'] = false;
sfRouteIntegration('POST', $PS);
$v('passe : sans jeton de service ⇒ 401', http_response_code() === 401);
$GLOBALS['JETON_OK'] = true; http_response_code(200);
$GLOBALS['REGL']['sf.actif'] = '1';
$pj = Db::row('SELECT id FROM for_cdn_projets ORDER BY id LIMIT 1');
$hier = date('Y-m-d', strtotime('-1 day'));
Db::exec("UPDATE for_cdn_points SET statut = 'todo', date = NULL, date_manuelle = 0 WHERE projet_id = ?", [(int) $pj['id']]);
$pt = Db::row('SELECT id FROM for_cdn_points WHERE projet_id = ? ORDER BY id LIMIT 1', [(int) $pj['id']]);
Db::exec("UPDATE for_cdn_points SET date = ?, date_manuelle = 1, statut = 'todo', type = 'P' WHERE id = ?", [$hier, (int) $pt['id']]);
$n0 = count(Smtp::$envoyes);
$r1 = sfRouteIntegration('POST', $PS);
$nRet = static fn (): int => (int) Db::row("SELECT COUNT(*) n FROM for_cdn_notifs WHERE kind = 'retard' AND point_id = ?", [(int) $pt['id']])['n'];
$v('passe : actif ⇒ un point en retard = une notification, un e-mail à lead_mail_to', ($r1['actif'] ?? null) === true && ($r1['countdown']['passe'] ?? false) === true
    && $nRet() === 1 && (Smtp::$envoyes[$n0]['a'] ?? '') === 'equipe@x.be', json_encode($r1));
$n1 = count(Smtp::$envoyes);
sfRouteIntegration('POST', $PS);
$v('passe : rejouée ⇒ toujours une notification, aucun e-mail de plus', $nRet() === 1 && count(Smtp::$envoyes) === $n1);
unset($GLOBALS['REGL']['sf.actif']);

// --- revue finale : fil (issue réelle, id SMS), passage de relais (adresse du CRM, consultant), renommage, activation -----
$GLOBALS['CRM_APPELS'] = [];
SuiviFranchise\sf_fil('Claire Test', 'sms', 'SMS', 'Bonjour', '+32470', 'echec', 'Test', 'sortant', ['X'], 'M77');
$f = Db::row('SELECT * FROM for_sf_fil ORDER BY id DESC LIMIT 1');
$cf = end($GLOBALS['CRM_APPELS'])[2] ?? [];
$v('fil : échec gardé ici et envoyé au CRM (statut, smsId)', $f['statut'] === 'echec' && $f['canal'] === 'sms' && ($cf['statut'] ?? '') === 'echec' && ($cf['smsId'] ?? '') === 'M77');
SuiviFranchise\sf_fil('Claire Test', 'note', 'Note', 'Texte');
$cf = end($GLOBALS['CRM_APPELS'])[2] ?? [];
$v('fil : une note part en « envoye », sans smsId', ($cf['statut'] ?? '') === 'envoye' && !isset($cf['smsId']));
$GLOBALS['SMS_REP'] = ['ok' => true, 'a' => '+32470', 'erreur' => null, 'via' => 'smsapi', 'id' => 'M9'];
$GLOBALS['CORPS'] = ['mail' => false, 'sms' => true]; $GLOBALS['CRM_APPELS'] = [];
$pid = (int) Db::row("SELECT id FROM for_cdn_projets WHERE prospect = 'Claire Test'")['id'];
$ac = SuiviFranchise\countdown_route('POST', "/countdown/projets/$pid/acces", ['name' => 'Test']);
$cf = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => $x[1] === 'fil'))[0][2] ?? [];
$v('fil : SMS d\'accès tracé avec son id SMSAPI', ($ac['sms'] ?? '') === 'ok' && ($cf['canal'] ?? '') === 'sms' && ($cf['smsId'] ?? '') === 'M9' && ($cf['statut'] ?? '') === 'envoye'
    && Db::row("SELECT statut FROM for_sf_fil WHERE canal = 'sms' ORDER BY id DESC LIMIT 1")['statut'] === 'envoye');
$GLOBALS['SMS_REP'] = ['ok' => false, 'a' => '+32470', 'erreur' => 'refusé', 'via' => 'smsapi']; $GLOBALS['CRM_APPELS'] = [];
SuiviFranchise\countdown_route('POST', "/countdown/projets/$pid/acces", ['name' => 'Test']);
$cf = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => $x[1] === 'fil'))[0][2] ?? [];
$v('fil : SMS refusé ⇒ « echec », sans smsId', ($cf['statut'] ?? '') === 'echec' && !isset($cf['smsId']));
// Passage de relais : sans adresse publique du CRM, rien n'est créé ; `crmUrl` (https) la pose.
$GLOBALS['JETON_OK'] = true; $GLOBALS['REGL']['sf.actif'] = '1';
unset($GLOBALS['REGL']['sf.crm_public_url'], $GLOBALS['REGL']['sf.equipe_cache']); $GLOBALS['CRM_MUET'] = true;
$GLOBALS['CORPS'] = ['candId' => 90, 'nom' => 'Sans Url', 'consultant' => '']; http_response_code(200);
$r = sfRouteIntegration('POST', $I);
$v('relais : adresse du CRM inconnue ⇒ 409 crm_url, rien créé', http_response_code() === 409 && ($r['error'] ?? '') === 'crm_url' && Db::row('SELECT id FROM for_sf_dossiers WHERE cand_id = 90') === null);
$GLOBALS['CORPS']['crmUrl'] = 'http://crm.x.be'; http_response_code(200);
sfRouteIntegration('POST', $I);
$v('relais : crmUrl en http refusé', http_response_code() === 409 && !isset($GLOBALS['REGL']['sf.crm_public_url']));
$GLOBALS['CORPS']['crmUrl'] = 'https://crm.neuf.be/crm/'; http_response_code(200);
$r = sfRouteIntegration('POST', $I);
$cdx = Db::row("SELECT consultant, created_by FROM for_cdn_projets WHERE prospect = 'Sans Url'");
$v('relais : crmUrl https posé, lien utilisable', ($r['cree'] ?? null) === true && ($GLOBALS['REGL']['sf.crm_public_url'] ?? '') === 'https://crm.neuf.be/crm'
    && str_starts_with((string) $r['lien'], 'https://crm.neuf.be/crm/app/#pin='), json_encode($r));
$v('relais : consultant vide reste vide (l\'auteur n\'est pas un consultant)', $cdx !== null && $cdx['consultant'] === null && $cdx['created_by'] === 'Recrutement (CRM)', json_encode($cdx));
$GLOBALS['CORPS'] = ['candId' => 91, 'nom' => 'Avec Conseil', 'consultant' => 'Loïc']; http_response_code(200);
sfRouteIntegration('POST', $I);
$v('relais : consultant du corps gardé', Db::row("SELECT consultant FROM for_cdn_projets WHERE prospect = 'Avec Conseil'")['consultant'] === 'Loïc');
unset($GLOBALS['CRM_MUET']); $GLOBALS['REGL']['sf.crm_public_url'] = 'https://crm.test';
// Renommage : la casse ou un accent seuls ne sont pas un homonyme ; le nouveau nom est verrouillé.
$GLOBALS['CORPS'] = ['nom' => 'AVEC CONSEIL']; http_response_code(200);
$pu = sfRouteIntegration('PUT', $I . '/91');
$v('renommage : casse seule ⇒ fait (pas de faux 409), tables suivies', ($pu['ok'] ?? false) === true && http_response_code() === 200
    && Db::row('SELECT nom FROM for_sf_dossiers WHERE cand_id = 91')['nom'] === 'AVEC CONSEIL' && Db::row("SELECT prospect FROM for_cdn_projets WHERE prospect = 'AVEC CONSEIL'")['prospect'] === 'AVEC CONSEIL', json_encode($pu));
$GLOBALS['CORPS'] = ['nom' => 'Avéc Conseil']; http_response_code(200);
$pu = sfRouteIntegration('PUT', $I . '/91');
$v('renommage : accent seul ⇒ fait', ($pu['ok'] ?? false) === true && Db::row('SELECT nom FROM for_sf_dossiers WHERE cand_id = 91')['nom'] === 'Avéc Conseil', json_encode($pu));
$GLOBALS['CORPS'] = ['nom' => 'sans url']; http_response_code(200);
sfRouteIntegration('PUT', $I . '/91');
$v('renommage : le nom d\'un autre dossier (casse près) reste refusé', http_response_code() === 409);
$vn = 'sf_nom:' . substr(sha1(mb_strtolower('Nom Verrouillé')), 0, 32);
$autre->prepare('SELECT GET_LOCK(?, 1)')->execute([$vn]);
$GLOBALS['SF_VERROU_DELAI'] = 1; $GLOBALS['CORPS'] = ['nom' => 'Nom Verrouillé']; http_response_code(200);
$ru = sfRouteIntegration('PUT', $I . '/91');
$v('renommage : nouveau nom verrouillé par un passage de relais ⇒ 503, rien changé', http_response_code() === 503 && ($ru['error'] ?? '') === 'occupe'
    && Db::row('SELECT nom FROM for_sf_dossiers WHERE cand_id = 91')['nom'] === 'Avéc Conseil');
$autre->prepare('SELECT RELEASE_LOCK(?)')->execute([$vn]); unset($GLOBALS['SF_VERROU_DELAI']);
sfRouteIntegration('DELETE', $I . '/90'); sfRouteIntegration('DELETE', $I . '/91');
unset($GLOBALS['REGL']['sf.actif']); http_response_code(200);
// Activation : seulement par sf_activer, après la reprise et avec la paire VAPID.
$sauveR = $GLOBALS['REGL']; $sauveC = $GLOBALS['CLES'];
unset($GLOBALS['REGL']['sf.reprise_2026_12'], $GLOBALS['CLES']['sf_vapid_public'], $GLOBALS['CLES']['sf_vapid_private']);
$a = SuiviFranchise\sf_activer();
$v('activer : refusé sans reprise ni VAPID', $a['ok'] === false && $a['manque'] === ['reprise', 'vapid'] && !isset($GLOBALS['REGL']['sf.actif']));
$GLOBALS['REGL']['sf.reprise_2026_12'] = date('c'); $GLOBALS['CLES']['sf_vapid_public'] = 'P';
$a = SuiviFranchise\sf_activer();
$v('activer : refusé avec une moitié de paire VAPID', $a['ok'] === false && $a['manque'] === ['vapid'] && !isset($GLOBALS['REGL']['sf.actif']));
$GLOBALS['CLES']['sf_vapid_private'] = 'K';
$a = SuiviFranchise\sf_activer();
$v('activer : reprise faite et paire VAPID ⇒ sf.actif = 1', $a === ['ok' => true] && ($GLOBALS['REGL']['sf.actif'] ?? '') === '1');
$v('activer : sf.allume_le posé au premier allumage', is_string($GLOBALS['REGL']['sf.allume_le'] ?? null) && strtotime($GLOBALS['REGL']['sf.allume_le']) > time() - 60);
$GLOBALS['REGL']['sf.allume_le'] = '2026-12-20T10:00:00+01:00'; $GLOBALS['REGL']['sf.actif'] = '0';
SuiviFranchise\sf_activer();
$v('activer : sf.allume_le gardé aux allumages suivants', $GLOBALS['REGL']['sf.allume_le'] === '2026-12-20T10:00:00+01:00' && $GLOBALS['REGL']['sf.actif'] === '1');
$GLOBALS['REGL'] = $sauveR; $GLOBALS['CLES'] = $sauveC;
// Le client du CRM : un refus (4xx) rend son corps et `_http` ; un 5xx = muet (null).
unset($GLOBALS['SF_CRM_FAUX']);
$dossierSrv = sys_get_temp_dir() . '/sf_crm_srv_' . getmypid(); @mkdir($dossierSrv);
file_put_contents("$dossierSrv/r.php", '<?php file_put_contents(__DIR__ . "/appels", $_SERVER["REQUEST_URI"] . "\n", FILE_APPEND);'
    . ' header("Content-Type: application/json"); if (str_contains($_SERVER["REQUEST_URI"], "dossier-documents")) { http_response_code(404); echo "{\"error\":\"introuvable\"}"; }'
    . ' elseif (str_contains($_SERVER["REQUEST_URI"], "equipe")) { http_response_code(500); echo "{}"; } else { echo "{\"ok\":true}"; }');
$port = 20000 + getmypid() % 20000;
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$dossierSrv/r.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', $port) === false; $i++) { usleep(100000); }
$GLOBALS['CLES']['rec_api_url'] = "http://127.0.0.1:$port/api"; $GLOBALS['CLES']['erp_jeton_service'] = 'jeton-test';
$r4 = SuiviFranchise\sf_crm('GET', 'dossier-documents?cand=5');
$r5 = SuiviFranchise\sf_crm('GET', 'equipe');
$v('client CRM : 4xx ⇒ corps + _http, 5xx ⇒ null', $r4 === ['error' => 'introuvable', '_http' => 404] && $r5 === null, json_encode($r4));
SuiviFranchise\gd_documents_crm(-1); @unlink("$dossierSrv/appels");
$g5 = SuiviFranchise\gd_documents_crm(5); $g6 = SuiviFranchise\gd_documents_crm(6);
$nAppels = count(file("$dossierSrv/appels") ?: []);
$v('guides : un refus du CRM n\'est pas un CRM muet (chaque dossier demandé)', $g5 === [] && $g6 === [] && $nAppels === 2, (string) $nAppels);
proc_terminate($srv); proc_close($srv); @unlink("$dossierSrv/r.php"); @unlink("$dossierSrv/appels"); @rmdir($dossierSrv);
$GLOBALS['CLES']['rec_api_url'] = ''; SuiviFranchise\gd_documents_crm(-1);

// --- Task 1 — lecture des dossiers (cases, délais, règles d'étape, frise) -------------------------------------------------
require_once __DIR__ . '/../src/suivi_franchise/etapes.php';
foreach (['for_sf_fil', 'for_sf_dossiers', 'for_sf_etapes', 'for_cdn_points', 'for_cdn_projets'] as $t) { Db::exec("DELETE FROM $t"); }
$GLOBALS['ACCES_MODE'] = 'console'; $GLOBALS['ACCES_ID'] = ['role' => 'siege', 'nom' => 'Pierre']; $GLOBALS['CONSOLE'] = ['role' => 'siege', 'nom' => 'Pierre'];
// Les 4 étapes du banc (Task 6)
foreach ([['Montage financier', '[{"k":"a","label":"Offre de crédit","type":"remis","requis":true},{"k":"b","label":"Statuts","type":"remis","requis":true}]', null],
    ['Formation', null, null], ['Journée Test & Examen', null, 7], ['Ouverture', null, null]] as $p => [$n, $j, $dl]) {
    Db::exec('INSERT INTO for_sf_etapes (position, nom, jalons, delai_min, delai_unite, owner_noms) VALUES (?,?,?,?,?,?)', [$p, $n, $j, $dl, $dl ? 'jours' : null, $p === 0 ? '["Pierre B."]' : null]);
}
$derniere = 3;
$auj1 = (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d');
Db::exec("INSERT INTO for_sf_dossiers (cand_id, nom, email, lang, ville, consultant, signe_le, statut, etape_idx) VALUES (501, 'Karim Benali', 'karim@x.be', 'fr', 'Dour', 'Pierre', ?, 'ouvert', 0)",
    [date('Y-m-d', strtotime($auj1 . ' -10 days'))]);
$idKarim = (int) Db::pdo()->lastInsertId();
Db::exec("INSERT INTO for_sf_dossiers (cand_id, nom, statut, motif, signe_le) VALUES (502, 'Arrêté Test', 'arrete', 'Financement refusé', ?)", [date('Y-m-d', strtotime($auj1 . ' -40 days'))]);
$cdK = SuiviFranchise\cdn_projet_creer('Karim Benali', 'Test', ['ouverture' => date('Y-m-d', strtotime($auj1 . ' +60 days'))]);
$ptK = Db::row('SELECT id, titre FROM for_cdn_points WHERE projet_id = ? AND type <> \'J\' ORDER BY id LIMIT 1', [(int) $cdK['id']]);
Db::exec("UPDATE for_cdn_points SET date = ?, date_manuelle = 1, statut = 'todo' WHERE id = ?", [date('Y-m-d', strtotime($auj1 . ' -2 days')), (int) $ptK['id']]);

// GET /config : smsPret = un fournisseur SMS est réglé (la règle de smsPartir) — la case SMS des écrans en dépend.
$GLOBALS['SMS_VIA'] = null; $c0 = SuiviFranchise\sf_config();
$GLOBALS['SMS_VIA'] = 'smsapi'; $c1c = SuiviFranchise\sf_config();
unset($GLOBALS['SMS_VIA']);
$v('config : smsPret faux sans fournisseur SMS, vrai avec', ($c0['smsPret'] ?? null) === false && ($c1c['smsPret'] ?? null) === true, json_encode([$c0['smsPret'] ?? null, $c1c['smsPret'] ?? null]));
// sf_etapes
$et = SuiviFranchise\sf_etapes();
$v('étapes : 4, triées, jalons et délai lus', count($et) === 4 && $et[0]['nom'] === 'Montage financier' && count($et[0]['jalons']) === 2 && $et[0]['jalons'][0]['requis'] === true
    && $et[2]['delaiMin'] === 7 && $et[2]['delaiUnite'] === 'jours' && $et[1]['delaiMin'] === null && $et[0]['owners'] === ['Pierre B.'], json_encode($et[0]));
// sf_delai : mois = même jour du mois suivant, ramené au dernier jour
$d = ['signe_le' => '2027-01-31', 'etape_dates' => '{}'];
$v('délai : 1 mois depuis la signature du 31/01 ⇒ 28/02', SuiviFranchise\sf_delai(['delaiMin' => 1, 'delaiUnite' => 'mois', 'delaiDepuis' => -1], $d, 0)['des'] === '2027-02-28');
$v('délai : NULL à l’étape 0 ⇒ depuis la signature', SuiviFranchise\sf_delai(['delaiMin' => 10, 'delaiUnite' => 'jours', 'delaiDepuis' => null], $d, 0)['des'] === '2027-02-10');
$d2 = ['signe_le' => '2027-01-31', 'etape_dates' => '{"0":"2027-03-01 10:00:00"}'];
$v('délai : NULL à l’étape 1 ⇒ depuis l’étape 0', SuiviFranchise\sf_delai(['delaiMin' => 3, 'delaiUnite' => 'jours', 'delaiDepuis' => null], $d2, 1)['des'] === '2027-03-04');
$v('délai : départ inconnu ⇒ des vide', SuiviFranchise\sf_delai(['delaiMin' => 3, 'delaiUnite' => 'jours', 'delaiDepuis' => 0], ['signe_le' => null, 'etape_dates' => '{}'], 1)['des'] === '');
$v('délai : 2024 bissextile, 31/01 + 1 mois ⇒ 29/02 ; sans délai ⇒ null', SuiviFranchise\sf_delai(['delaiMin' => 1, 'delaiUnite' => 'mois', 'delaiDepuis' => -1], ['signe_le' => '2024-01-31', 'etape_dates' => '{}'], 2)['des'] === '2024-02-29'
    && SuiviFranchise\sf_delai(['delaiMin' => null, 'delaiUnite' => 'jours', 'delaiDepuis' => null], $d, 0) === null);
$v('date d’étape : -1 = signature, absente = vide', SuiviFranchise\sf_date_etape($d2, -1) === '2027-01-31' && SuiviFranchise\sf_date_etape($d2, 0) === '2027-03-01 10:00:00' && SuiviFranchise\sf_date_etape($d2, 3) === '');
// sf_cases : requise non cochée ⇒ blocage nommé ; cochée à la main ⇒ faite
$dc = ['statut' => 'ouvert', 'jalons_etat' => '{"0":{"b":{"at":"2027-01-02","par":"Pierre B. · Recrutement"}}}', 'signe_le' => '2027-01-01', 'etape_dates' => '{}'];
$cs = SuiviFranchise\sf_cases(['jalons' => [['k' => 'a', 'label' => 'Offre de crédit', 'type' => 'remis', 'requis' => true], ['k' => 'b', 'label' => 'Statuts', 'type' => 'remis', 'requis' => true]]] + $dc, 0, []);
$v('cases : b cochée à la main', $cs[1]['fait'] === true && $cs[1]['par'] === 'Pierre B. · Recrutement');
$v('cases : a pas cochée, pas auto', $cs[0]['fait'] === false && $cs[0]['auto'] === false && $cs[0]['k'] === 'a');
$v('blocage : la case manquante nommée', SuiviFranchise\sf_blocage($dc, 0, $cs, null) === 'À cocher : « Offre de crédit ».');
$v('blocage : dossier arrêté ⇒ rien', SuiviFranchise\sf_blocage(['statut' => 'arrete'] + $dc, 0, $cs, null) === '');
// case mail auto : l'e-mail parti à la validation de l'étape précédente (etape_idx = i)
$cm = SuiviFranchise\sf_cases(['jalons' => [['k' => 'm', 'label' => 'E-mail', 'type' => 'mail', 'requis' => true]]] + $dc, 1, [['sens' => 'sortant', 'canal' => 'email', 'statut' => 'envoye', 'etape_idx' => 1, 'cree_le' => '2027-02-01 09:00:00', 'tags' => '']]);
$v('case mail : auto et faite', $cm[0]['auto'] === true && $cm[0]['fait'] === true);
$cm = SuiviFranchise\sf_cases(['jalons' => [['k' => 'm', 'label' => 'E-mail', 'type' => 'mail', 'requis' => true]]] + $dc, 1, [['sens' => 'sortant', 'canal' => 'email', 'statut' => 'echec', 'etape_idx' => 1, 'cree_le' => '2027-02-01 09:00:00', 'tags' => ''],
    ['sens' => 'sortant', 'canal' => 'email', 'statut' => 'envoye', 'etape_idx' => 2, 'cree_le' => '2027-02-01 09:00:00', 'tags' => '']]);
$v('case mail : un échec ou l’e-mail d’une autre étape ne coche pas', $cm[0]['fait'] === false);
$cm = SuiviFranchise\sf_cases(['jalons' => [['k' => 'm', 'label' => 'E-mail', 'type' => 'mail', 'requis' => true]]] + $dc, 0, [['sens' => 'sortant', 'canal' => 'email', 'statut' => 'envoye', 'etape_idx' => null, 'cree_le' => '2027-01-05 09:00:00', 'tags' => '']]);
$cm2 = SuiviFranchise\sf_cases(['jalons' => [['k' => 'm', 'label' => 'E-mail', 'type' => 'mail', 'requis' => true]]] + $dc, 0, [['sens' => 'sortant', 'canal' => 'email', 'statut' => 'envoye', 'etape_idx' => null, 'cree_le' => '2026-12-20 09:00:00', 'tags' => '']]);
$v('case mail, étape 0 : un e-mail parti depuis la signature (pas avant)', $cm[0]['fait'] === true && $cm[0]['at'] === '2027-01-05 09:00:00' && $cm2[0]['fait'] === false);
$cr = SuiviFranchise\sf_cases(['jalons' => [['k' => 'r', 'label' => 'Stage', 'type' => 'resume', 'requis' => false]]] + $dc, 2, [['sens' => 'note', 'canal' => 'note', 'statut' => 'envoye', 'etape_idx' => 2, 'cree_le' => '2027-02-01 09:00:00', 'tags' => 'Résumé,resume:r', 'texte' => 'Stage — Très bien', 'par' => 'Nadia K.']]);
$v('case résumé : la note de l’étape avec resume:<k>', $cr[0]['fait'] === true && $cr[0]['auto'] === false && $cr[0]['mot'] === 'Très bien' && $cr[0]['par'] === 'Nadia K.');
// sf_quoi_guides
$et = [['nom' => 'Montage financier'], ['nom' => 'Formation'], ['nom' => 'Journée Test & Examen'], ['nom' => 'Ouverture']];
$v('quoi : formation / examen / ouverture / rien', SuiviFranchise\sf_quoi_guides($et[1], 1, $et) === 'formation' && SuiviFranchise\sf_quoi_guides($et[2], 2, $et) === 'examen'
    && SuiviFranchise\sf_quoi_guides($et[3], 3, $et) === 'ouverture' && SuiviFranchise\sf_quoi_guides($et[0], 0, $et) === null);
$et2 = [['nom' => 'Information'], ['nom' => 'Formation'], ['nom' => 'Formation continue'], ['nom' => 'Soft Ouverture'], ['nom' => 'JOURNEE TEST']];
$v('quoi : « Information » n’est pas « formation », seule la 1re formation, « Ouverture » en tête seulement, accents ignorés', SuiviFranchise\sf_quoi_guides($et2[0], 0, $et2) === null
    && SuiviFranchise\sf_quoi_guides($et2[2], 2, $et2) === null && SuiviFranchise\sf_quoi_guides($et2[3], 3, $et2) === null && SuiviFranchise\sf_quoi_guides($et2[4], 4, $et2) === 'examen');
// sf_raison_guides : mot pour mot
$etat = ['regles' => ['examen' => true, 'theorique' => true, 'formation' => true, 'ouverture' => true, 'equipe' => true], 'examen' => ['valideLe' => '', 'reussi' => false],
    'theorique' => ['ouvert' => false, 'reussi' => false, 'aRefaire' => [], 'banque' => true], 'formation' => ['requis' => 9, 'valides' => 7, 'manque' => [3, 8]],
    'attestation' => ['complet' => false, 'manque' => []], 'equipe' => ['n' => 0, 'valides' => 0]];
$v('raison formation', SuiviFranchise\sf_raison_guides($etat, 'formation') === 'Blocs de formation d’avant l’ouverture : 7/9 validés (blocs 3, 8 à valider et signer par le formateur).');
$v('raison équipe vide', SuiviFranchise\sf_raison_guides(['regles' => ['ouverture' => false, 'equipe' => true]] + $etat, 'ouverture') === 'Aucun collaborateur dans l’équipe (Équipes des magasins).');
$v('raison examen : bloc 10, puis théorique pas ouvert', SuiviFranchise\sf_raison_guides($etat, 'examen') === 'Le bloc 10 (mise en route · examen) n’est pas encore validé et signé par le formateur.'
    && SuiviFranchise\sf_raison_guides(['examen' => ['valideLe' => '2027-01-01', 'reussi' => true]] + $etat, 'examen') === 'Examen théorique pas encore ouvert (Examens théoriques › « Ouvrir l’examen »).');
$v('raison : attestation, plans de l’équipe, rien', SuiviFranchise\sf_raison_guides(['attestation' => ['complet' => false, 'manque' => ['bloc 3']]] + $etat, 'ouverture') === 'Attestation de fin de formation pas encore délivrée : bloc 3.'
    && SuiviFranchise\sf_raison_guides(['attestation' => ['complet' => true, 'manque' => []], 'equipe' => ['n' => 2, 'valides' => 1]] + $etat, 'ouverture') === 'Plans de formation de l’équipe : 1/2 validés.'
    && SuiviFranchise\sf_raison_guides(['formation' => ['requis' => 9, 'valides' => 9, 'manque' => []]] + $etat, 'formation') === null);
// blocage : délai
$v('blocage : délai à venir et départ inconnu', SuiviFranchise\sf_blocage(['statut' => 'ouvert'], 2, [], ['n' => 7, 'unite' => 'jours', 'ref' => 1, 'depuis' => $auj1, 'des' => date('Y-m-d', strtotime($auj1 . ' +7 days'))])
        === 'Délai : validation possible à partir du ' . date('d/m/Y', strtotime($auj1 . ' +7 days')) . '.'
    && SuiviFranchise\sf_blocage(['statut' => 'ouvert'], 2, [], ['n' => 7, 'unite' => 'jours', 'ref' => 1, 'depuis' => '', 'des' => '']) === 'Délai (7 jours) : date de départ inconnue — saisissez-la dans « À cocher ».'
    && SuiviFranchise\sf_blocage(['statut' => 'ouvert'], 2, [], ['n' => 7, 'unite' => 'jours', 'ref' => 1, 'depuis' => '2020-01-01', 'des' => '2020-01-08']) === '');
// sf_fil : l'étape et les étiquettes gardées
SuiviFranchise\sf_fil('Karim Benali', 'note', 'Note', 'Texte', '', null, 'Test', 'note', ['Résumé', 'resume:x'], '', 2);
$fr = Db::row('SELECT etape_idx, tags FROM for_sf_fil ORDER BY id DESC LIMIT 1');
$v('fil : etape_idx et tags joints par virgules', (int) $fr['etape_idx'] === 2 && $fr['tags'] === 'Résumé,resume:x');
Db::exec('DELETE FROM for_sf_fil');
// GET /config : permise éteinte, actif false
SuiviFranchise\setting_put('actif', '0'); http_response_code(200);
$r = sfRoute('GET', '/formation/suivi-franchise/config');
$v('config : éteint ⇒ 200 et actif false', http_response_code() === 200 && $r['actif'] === false && array_key_exists('crmUrl', $r));
$v('config : migration, qui, cockpit, portail', ($r['migration'] ?? null) === true && ($r['qui']['nom'] ?? '') === 'Pierre' && array_key_exists('cockpit', $r) && str_ends_with((string) ($r['portailFormation'] ?? ''), '/formation/'));
$r = sfRoute('GET', '/formation/suivi-franchise/dossiers');
$v('dossiers : éteint ⇒ 409 inactif', http_response_code() === 409 && ($r['error'] ?? '') === 'inactif');
unset($GLOBALS['CONSOLE']); http_response_code(200);
$r = sfRoute('GET', '/formation/suivi-franchise/config');
$v('config : sans identité ⇒ 200, qui null (l’écran d’identité y lit l’adresse du CRM)', http_response_code() === 200 && is_array($r) && array_key_exists('qui', $r)
    && $r['qui'] === null && array_key_exists('crmUrl', $r) && !isset($r['error']), json_encode($r));
http_response_code(200);
$r = sfRoute('GET', '/formation/suivi-franchise/dossiers');
$v('dossiers : sans identité ⇒ 401 identite', http_response_code() === 401 && ($r['error'] ?? '') === 'identite');
http_response_code(200);
$r = sfRoute('GET', '/formation/suivi-franchise/qui');
$v('qui : sans identité ⇒ 401 identite', http_response_code() === 401 && ($r['error'] ?? '') === 'identite');
$idAvant = $GLOBALS['ACCES_ID'] ?? null; $GLOBALS['ACCES_ID'] = ['role' => 'franchise']; http_response_code(200);
$r = sfRoute('GET', '/formation/suivi-franchise/config');
$v('config : un franchisé (console) ⇒ 403, la garde du siège passe avant', http_response_code() === 403 && !array_key_exists('crmUrl', (array) $r));
$GLOBALS['ACCES_ID'] = $idAvant;
$GLOBALS['CONSOLE'] = ['role' => 'siege', 'nom' => 'Pierre']; http_response_code(200);
// GET /dossiers et /dossiers/{id} sur deux dossiers semés (un ouvert, un arrêté)
SuiviFranchise\setting_put('actif', '1');
$liste = sfRoute('GET', '/formation/suivi-franchise/dossiers?filtre=encours');
$v('dossiers : l’arrêté n’y est pas', count($liste['dossiers']) === 1 && $liste['dossiers'][0]['nom'] === 'Karim Benali');
$lk = $liste['dossiers'][0];
$v('dossiers : la ligne (étape, countdown, prochaine = la raison du blocage)', $lk['id'] === $idKarim && $lk['etape'] === ['i' => 0, 'n' => 4, 'nom' => 'Montage financier', 'couleur' => '']
    && ($lk['countdown']['retard'] ?? 0) >= 1 && $lk['jours'] === 60 && $lk['prochaine'] === 'À cocher : « Offre de crédit », « Statuts ».' && $lk['statut'] === 'ouvert'
    && in_array($lk['examen'], ['—', 'a_ouvrir', 'ouvert', 'reussi'], true) && isset($lk['formation']['requis'], $lk['app']['appareils']), json_encode($lk));
$v('dossiers : kpi et compteurs', ($liste['kpi']['arrives30'] ?? null) === 1 && ($liste['kpi']['retard'] ?? 0) >= 1 && ($liste['kpi']['prochaine']['nom'] ?? '') === 'Karim Benali'
    && ($liste['kpi']['examensAOuvrir'] ?? null) === 0 && ($liste['compteurs']['dossiers'] ?? null) === 1 && ($liste['compteurs']['taches'] ?? 0) >= 1 && isset($liste['compteurs']['renouvellements']), json_encode($liste['kpi']));
$v('dossiers : « ouverts » vide, « tous » sans l’arrêté', count(sfRoute('GET', '/formation/suivi-franchise/dossiers?filtre=ouverts')['dossiers']) === 0
    && count(sfRoute('GET', '/formation/suivi-franchise/dossiers?filtre=tous')['dossiers']) === 1);
$vue = sfRoute('GET', '/formation/suivi-franchise/dossiers/' . $idKarim);
$v('dossier : étape courante et frise', $vue['courante']['i'] === 0 && in_array('ajd', array_column($vue['frise'], 'type'), true));
$fz = $vue['frise'];
$v('dossier : la frise commence à la signature, finit à l’ouverture, le point en retard dedans, triée', $fz[0]['type'] === 'signature' && end($fz)['type'] === 'ouverture'
    && in_array($ptK['titre'], array_column(array_filter($fz, fn ($x) => $x['etat'] === 'retard'), 'titre'), true) && count(array_filter($fz, fn ($x) => $x['type'] === 'etape')) === 4,
    json_encode(array_map(fn ($x) => [$x['date'], $x['type'], $x['titre'], $x['etat']], $fz)));
$dts = array_values(array_filter(array_map(fn ($x) => $x['etat'] === 'retard' ? '' : $x['date'], $fz)));
$trie = $dts; sort($trie);
$v('dossier : dates de la frise dans l’ordre (les retards d’avant la signature viennent juste après elle)', $dts === $trie, json_encode($dts));
$v('dossier : identité, étapes, cases, qui, guides, fil', $vue['dossier']['nom'] === 'Karim Benali' && $vue['dossier']['signeLe'] !== '' && count($vue['etapes']) === 4 && $vue['etapes'][0]['qui'] === 'Pierre B.'
    && count($vue['courante']['cases']) === 2 && $vue['courante']['blocage'] === 'À cocher : « Offre de crédit », « Statuts ».' && isset($vue['guides']['regles']) && $vue['fil'] === []
    && ($vue['countdown']['id'] ?? 0) === (int) $cdK['id']);
sfRoute('GET', '/formation/suivi-franchise/dossiers/999999');
$v('dossier : inconnu ⇒ 404', http_response_code() === 404);
http_response_code(200);
// règle d'étape à l'étape Formation : la raison du formateur (gd_etat)
Db::exec('UPDATE for_sf_dossiers SET etape_idx = 1, etape_dates = ? WHERE id = ?', ['{"0":"' . $auj1 . ' 09:00:00"}', $idKarim]);
$vue = sfRoute('GET', '/formation/suivi-franchise/dossiers/' . $idKarim);
$v('dossier à l’étape Formation : la règle d’étape dit les blocs', $vue['courante']['i'] === 1 && str_starts_with($vue['courante']['blocage'], 'Blocs de formation d’avant l’ouverture : ')
    && $vue['frise'][array_search('Montage financier', array_column($vue['frise'], 'titre'), true)]['etat'] === 'ok', $vue['courante']['blocage']);
// un countdown archivé n'est plus celui du dossier : ni frise, ni retard compté
Db::exec('UPDATE for_cdn_projets SET archive = 1 WHERE id = ?', [(int) $cdK['id']]);
$vue = sfRoute('GET', '/formation/suivi-franchise/dossiers/' . $idKarim);
$liste = sfRoute('GET', '/formation/suivi-franchise/dossiers?filtre=encours');
$v('countdown archivé : écarté (vue, frise, retard, tâches)', $vue['countdown'] === null && !in_array('ouverture', array_column($vue['frise'], 'type'), true)
    && !in_array('Application créée', array_column($vue['frise'], 'titre'), true) && $liste['dossiers'][0]['countdown'] === null
    && $liste['kpi']['retard'] === 0 && $liste['compteurs']['taches'] === 0, json_encode([$liste['kpi'], $liste['compteurs']]));
Db::exec('UPDATE for_cdn_projets SET archive = 0 WHERE id = ?', [(int) $cdK['id']]);
// sf_fil : l'étiquette interne resume:<k> reste au fil du cockpit, jamais envoyée au CRM
$GLOBALS['CRM_APPELS'] = []; $GLOBALS['SF_CRM_FAUX'] = static function (string $m, string $r, ?array $c) { $GLOBALS['CRM_APPELS'][] = [$m, $r, $c]; return ['ok' => true]; };
SuiviFranchise\sf_fil('Karim Benali', 'note', 'Résumé', 'Stage — Bien', '', null, 'Test', 'note', ['Résumé', 'resume:r'], '', 1);
$cf = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => $x[0] === 'POST' && $x[1] === 'fil'))[0][2] ?? [];
$v('fil : resume:<k> gardé ici, retiré du corps envoyé au CRM', ($cf['tags'] ?? null) === ['Résumé']
    && Db::row('SELECT tags FROM for_sf_fil ORDER BY id DESC LIMIT 1')['tags'] === 'Résumé,resume:r', json_encode($cf['tags'] ?? null));

// --- Task 2 — les gestes sur l'étape (cases, date de départ, étape précédente, arrêter, rouvrir) ----------------------------
$u = '/formation/suivi-franchise/dossiers/' . $idKarim;
$par = SuiviFranchise\sf_par();
$etat2 = static fn () => Db::row('SELECT etape_idx, etape_dates, jalons_etat, statut, motif, signe_le FROM for_sf_dossiers WHERE id = ?', [$idKarim]);
Db::exec('UPDATE for_sf_dossiers SET etape_idx = 0, etape_dates = NULL, jalons_etat = NULL WHERE id = ?', [$idKarim]);
$GLOBALS['CRM_APPELS'] = []; $GLOBALS['SF_CRM_FAUX'] = static function (string $m, string $r, ?array $c) { $GLOBALS['CRM_APPELS'][] = [$m, $r, $c]; return ['ok' => true]; };
// cases
http_response_code(200);
$GLOBALS['CORPS'] = ['etape' => 0, 'k' => 'a', 'fait' => true]; $r = sfRoute('PUT', "$u/cases");
$v('case : cochée, par la personne vérifiée', http_response_code() === 200 && $r['courante']['cases'][0]['fait'] === true && $r['courante']['cases'][0]['par'] === $par && $r['courante']['cases'][0]['at'] !== '', json_encode($r['courante']['cases'][0] ?? $r));
$GLOBALS['CORPS'] = ['etape' => 0, 'k' => 'zz', 'fait' => true]; $r = sfRoute('PUT', "$u/cases");
$v('case : inconnue ⇒ 422 case', http_response_code() === 422 && $r['error'] === 'case'); http_response_code(200);
$GLOBALS['CORPS'] = ['etape' => 9, 'k' => 'a', 'fait' => true]; sfRoute('PUT', "$u/cases");
$v('case : étape inconnue ⇒ 422', http_response_code() === 422); http_response_code(200);
$GLOBALS['CORPS'] = ['etape' => 0, 'k' => 'a', 'fait' => false]; $r = sfRoute('PUT', "$u/cases");
$v('case : décochée', $r['courante']['cases'][0]['fait'] === false && $etat2()['jalons_etat'] === null);
// une case calculée ne se retire pas ; un résumé exige un mot et écrit au fil
Db::exec('UPDATE for_sf_etapes SET jalons = ? WHERE position = 1', ['[{"k":"m","label":"E-mail de l\'étape","type":"mail","requis":false},{"k":"r","label":"Stage","type":"resume","requis":false}]']);
Db::exec('DELETE FROM for_sf_fil WHERE dossier_id = ?', [$idKarim]);
SuiviFranchise\sf_fil('Karim Benali', 'email', 'Étape', 'Texte', 'karim@x.be', 'envoye', 'Test', 'sortant', [], '', 1);
$GLOBALS['CORPS'] = ['etape' => 1, 'k' => 'm', 'fait' => false]; $r = sfRoute('PUT', "$u/cases");
$v('case auto : ne se retire pas ⇒ 422 auto', http_response_code() === 422 && $r['error'] === 'auto'); http_response_code(200);
$GLOBALS['CORPS'] = ['etape' => 1, 'k' => 'r', 'fait' => true]; $r = sfRoute('PUT', "$u/cases");
$v('résumé sans mot ⇒ 422 mot, rien d\'écrit', http_response_code() === 422 && $r['error'] === 'mot' && $etat2()['jalons_etat'] === null); http_response_code(200);
$GLOBALS['CORPS'] = ['etape' => 1, 'k' => 'r', 'fait' => true, 'mot' => 'Très bien']; $r = sfRoute('PUT', "$u/cases");
$dk = Db::row('SELECT * FROM for_sf_dossiers WHERE id = ?', [$idKarim]);
$cr = array_values(array_filter(SuiviFranchise\sf_cases($dk, 1, SuiviFranchise\sf_fil_lignes([$idKarim])[$idKarim] ?? []), fn ($c) => $c['k'] === 'r'))[0] ?? [];
$nf = Db::row("SELECT texte, tags, etape_idx, sens FROM for_sf_fil WHERE dossier_id = ? AND tags LIKE '%resume:r%'", [$idKarim]);
$v('résumé : une note au fil (resume:r, étape), la case lue du fil, pas d\'état mort', $etat2()['jalons_etat'] === null && $nf && $nf['texte'] === 'Stage — Très bien' && (int) $nf['etape_idx'] === 1 && $nf['sens'] === 'note' && ($cr['fait'] ?? false) === true && ($cr['mot'] ?? '') === 'Très bien');
Db::exec('DELETE FROM for_sf_fil WHERE dossier_id = ?', [$idKarim]);
Db::exec('UPDATE for_sf_dossiers SET jalons_etat = NULL WHERE id = ?', [$idKarim]);
// montant : la date du versement (jamais à venir) et le montant ; la date n'est lue que pour un montant
$jalonsMr = (string) Db::row('SELECT jalons FROM for_sf_etapes WHERE position = 1')['jalons'];
Db::exec('UPDATE for_sf_etapes SET jalons = ? WHERE position = 1', ['[{"k":"mt","label":"Droit d\'entrée","type":"montant","requis":false},{"k":"c","label":"Case","type":"case","requis":false}]']);
$GLOBALS['CORPS'] = ['etape' => 1, 'k' => 'mt', 'fait' => true, 'at' => '2026-11-03', 'valeur' => '15 000 €']; sfRoute('PUT', "$u/cases");
$em = json_decode((string) $etat2()['jalons_etat'], true)['1']['mt'] ?? [];
$v('montant : la date du versement et le montant', http_response_code() === 200 && ($em['at'] ?? '') === '2026-11-03 12:00:00' && ($em['valeur'] ?? '') === '15 000 €', json_encode($em));
$GLOBALS['CORPS'] = ['etape' => 1, 'k' => 'mt', 'fait' => true, 'at' => '2999-01-01']; $r = sfRoute('PUT', "$u/cases");
$v('montant : une date à venir ⇒ 422 date, rien d\'écrit', http_response_code() === 422 && $r['error'] === 'date'
    && (json_decode((string) $etat2()['jalons_etat'], true)['1']['mt']['at'] ?? '') === '2026-11-03 12:00:00'); http_response_code(200);
$GLOBALS['CORPS'] = ['etape' => 1, 'k' => 'c', 'fait' => true, 'at' => '2026-11-03']; sfRoute('PUT', "$u/cases");
$ec = json_decode((string) $etat2()['jalons_etat'], true)['1']['c'] ?? [];
$v('case : la date fournie n\'est pas lue hors montant', str_starts_with((string) ($ec['at'] ?? ''), $auj1), json_encode($ec));
Db::exec('UPDATE for_sf_etapes SET jalons = ? WHERE position = 1', [$jalonsMr]);
Db::exec('UPDATE for_sf_dossiers SET jalons_etat = NULL WHERE id = ?', [$idKarim]);
// dates
Db::exec('UPDATE for_sf_dossiers SET etape_idx = 2, etape_dates = ? WHERE id = ?', ['{"0":"2027-02-01 09:00:00","1":"2027-03-01 09:00:00"}', $idKarim]);
$d20 = date('Y-m-d', strtotime($auj1 . ' -20 days'));
$GLOBALS['CORPS'] = ['etape' => 0, 'date' => $d20]; $r = sfRoute('PUT', "$u/dates");
$v('date : étape franchie corrigée (heure gardée)', http_response_code() === 200 && SuiviFranchise\sf_json_objet($etat2()['etape_dates'])['0'] === "$d20 09:00:00" && $r['etapes'][0]['date'] === $d20);
foreach ([['etape' => 2, 'date' => $d20], ['etape' => 0, 'date' => '2999-01-01'], ['etape' => 0, 'date' => '2027-02-30'], ['etape' => 0, 'date' => 'hier']] as $mauvais) {
    http_response_code(200); $GLOBALS['CORPS'] = $mauvais; sfRoute('PUT', "$u/dates");
    $v('date : ' . json_encode($mauvais) . ' ⇒ 422', http_response_code() === 422);
}
http_response_code(200);
$GLOBALS['CORPS'] = ['etape' => -1, 'date' => date('Y-m-d', strtotime($auj1 . ' -12 days'))]; sfRoute('PUT', "$u/dates");
$v('date : -1 corrige la signature', substr((string) $etat2()['signe_le'], 0, 10) === date('Y-m-d', strtotime($auj1 . ' -12 days')));
// précédente : dates retirées dès l'étape visée, cases gardées
Db::exec('UPDATE for_sf_dossiers SET etape_dates = ?, jalons_etat = ? WHERE id = ?', ['{"0":"2027-02-01 09:00:00","1":"2027-03-01 09:00:00"}', '{"0":{"a":{"at":"2027-01-02","par":"X"}}}', $idKarim]);
$GLOBALS['CORPS'] = ['vers' => 2]; sfRoute('POST', "$u/precedente");
$v('précédente : vers l\'étape courante ou au-delà ⇒ 422', http_response_code() === 422); http_response_code(200);
$GLOBALS['CORPS'] = ['vers' => 1]; $r = sfRoute('POST', "$u/precedente");
$row = $etat2();
$v('précédente : étape 1, date 1 retirée, date 0 gardée, cases gardées', (int) $row['etape_idx'] === 1 && SuiviFranchise\sf_json_objet($row['etape_dates']) === ['0' => '2027-02-01 09:00:00'] && str_contains((string) $row['jalons_etat'], '"a"') && $r['dossier']['etapeIdx'] === 1);
$nf = Db::row("SELECT objet, texte, tags, sens FROM for_sf_fil WHERE dossier_id = ? AND objet LIKE 'Retour à l%'", [$idKarim]);
$v('précédente : une note au fil, « Retour d\'étape »', $nf && $nf['objet'] === 'Retour à l\'étape 2 — Formation' && $nf['texte'] === 'Le dossier était à l\'étape 3 · Journée Test & Examen. Ramené par ' . $par . '.' && $nf['tags'] === 'Retour d\'étape', json_encode($nf));
$v('précédente : rien envoyé au franchisé (aucun e-mail ni SMS au fil)', (int) Db::row("SELECT COUNT(*) n FROM for_sf_fil WHERE dossier_id = ? AND canal <> 'note'", [$idKarim])['n'] === 0);
$GLOBALS['CORPS'] = ['vers' => 0]; sfRoute('POST', "$u/precedente");
$GLOBALS['CORPS'] = ['vers' => 0]; sfRoute('POST', "$u/precedente");
$v('précédente : vers 0 depuis 0 ⇒ 422', http_response_code() === 422); http_response_code(200);
// arrêter : CRM prévenu, gestes refusés ensuite ; rouvrir
$GLOBALS['CRM_APPELS'] = [];
$GLOBALS['CORPS'] = ['motif' => '']; sfRoute('POST', "$u/arreter");
$v('arrêter : motif requis ⇒ 422, CRM non appelé', http_response_code() === 422 && $GLOBALS['CRM_APPELS'] === []); http_response_code(200);
$GLOBALS['CORPS'] = ['motif' => 'Financement refusé', 'note' => 'Banque']; $r = sfRoute('POST', "$u/arreter");
$ap = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => !str_starts_with($x[1], 'messages')));   // la vue relit le fil (GET messages) : hors du compte
$v('arrêter : statut, motif, CRM (un seul appel dossier-statut)', $r['dossier']['statut'] === 'arrete' && $r['dossier']['motif'] === 'Financement refusé' && $r['crm'] === true && count($ap) === 1
    && $ap[0][1] === 'dossier-statut' && $ap[0][2] === ['cand' => 501, 'statut' => 'arrete', 'par' => $par, 'motif' => 'Financement refusé', 'note' => 'Banque'], json_encode($ap));
$v('arrêter : note « Arrêt parcours » au fil', (int) Db::row("SELECT COUNT(*) n FROM for_sf_fil WHERE dossier_id = ? AND objet = 'Arrêt parcours'", [$idKarim])['n'] === 1);
foreach ([['PUT', 'cases', ['etape' => 0, 'k' => 'a', 'fait' => true]], ['PUT', 'dates', ['etape' => -1, 'date' => $d20]], ['POST', 'precedente', ['vers' => 0]], ['POST', 'arreter', ['motif' => 'x']]] as [$me, $g, $c]) {
    http_response_code(200); $GLOBALS['CORPS'] = $c; $r = sfRoute($me, "$u/$g");
    $v("arrêté : $g refusé 409 arrete", http_response_code() === 409 && $r['error'] === 'arrete');
}
http_response_code(200);
$GLOBALS['CORPS'] = []; $r = sfRoute('POST', "$u/rouvrir");
$v('rouvrir : ouvert, motif vidé, CRM ouvert', $r['dossier']['statut'] === 'ouvert' && $r['dossier']['motif'] === '' && $r['crm'] === true && ($ap2 = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => !str_starts_with($x[1], 'messages')))) && end($ap2)[2] === ['cand' => 501, 'statut' => 'ouvert', 'par' => $par]);
$v('rouvrir : note « Parcours rouvert »', (int) Db::row("SELECT COUNT(*) n FROM for_sf_fil WHERE dossier_id = ? AND objet = 'Parcours rouvert'", [$idKarim])['n'] === 1);
sfRoute('POST', "$u/rouvrir");
$v('rouvrir : dossier ouvert ⇒ 409', http_response_code() === 409); http_response_code(200);
// un dossier abouti refuse aussi les gestes
Db::exec("UPDATE for_sf_dossiers SET statut = 'abouti' WHERE id = ?", [$idKarim]);
foreach ([['PUT', 'cases', ['etape' => 0, 'k' => 'a', 'fait' => true]], ['PUT', 'dates', ['etape' => -1, 'date' => $d20]], ['POST', 'precedente', ['vers' => 0]], ['POST', 'arreter', ['motif' => 'x']]] as [$me, $g, $c]) {
    http_response_code(200); $GLOBALS['CORPS'] = $c; $r = sfRoute($me, "$u/$g");
    $v("abouti : $g refusé 409 abouti", http_response_code() === 409 && $r['error'] === 'abouti');
}
http_response_code(200); $GLOBALS['CORPS'] = []; $r = sfRoute('POST', "$u/rouvrir");
$v('abouti : rouvrir le rend ouvert', $r['dossier']['statut'] === 'ouvert');
// CRM muet : l'arrêt est fait ici, crm false
$GLOBALS['SF_CRM_FAUX'] = static fn () => null;
$GLOBALS['CORPS'] = ['motif' => 'Abandon']; $r = sfRoute('POST', "$u/arreter");
$v('arrêter, CRM muet : fait au cockpit, crm false', $r['dossier']['statut'] === 'arrete' && $r['crm'] === false);
$GLOBALS['SF_CRM_FAUX'] = static fn () => ['error' => 'homonyme', '_http' => 409];
$GLOBALS['CORPS'] = []; $r = sfRoute('POST', "$u/rouvrir");
$v('rouvrir, CRM qui refuse (homonyme) : crm false', $r['dossier']['statut'] === 'ouvert' && $r['crm'] === false);
$GLOBALS['CORPS'] = ['etape' => 0, 'k' => 'a', 'fait' => true]; sfRoute('PUT', '/formation/suivi-franchise/dossiers/999999/cases');
$v('geste sur un dossier inconnu ⇒ 404', http_response_code() === 404); http_response_code(200);

// --- Task 3 — « Valider l'étape » : aperçu, e-mail et SMS de l'étape suivante, dernière étape ---------------------------------
// L'IA n'est jamais appelée ici (aucune clé Anthropic) : un gabarit sans traduction en base reste non traduit.
$GLOBALS['IA_CONF'] = false; $GLOBALS['IA_IN'] = null;
$GLOBALS['CRM_APPELS'] = []; $GLOBALS['SF_CRM_FAUX'] = static function (string $m, string $r, ?array $c) { $GLOBALS['CRM_APPELS'][] = [$m, $r, $c]; return ['ok' => true]; };
$GLOBALS['SMS_REP'] = ['ok' => true, 'a' => '+32470123456', 'erreur' => null, 'via' => 'smsapi', 'id' => 'S77'];
$GLOBALS['SMS'] = []; Smtp::$ok = true;
$GLOBALS['REGL']['sf.crm_public_url'] = 'https://crm.test';
$GLOBALS['REGL']['sf.guides_regles'] = json_encode(['examen' => false, 'theorique' => false, 'formation' => false, 'ouverture' => false, 'equipe' => false]);
$base = count(Smtp::$envoyes) + count($GLOBALS['SMS']);
$envois = static fn () => count(Smtp::$envoyes) + count($GLOBALS['SMS']) - $base;
$etId = static fn (int $p): int => (int) Db::row('SELECT id FROM for_sf_etapes WHERE position = ?', [$p])['id'];
// étape 1 (Formation) : une case requise (Ruling 2), son e-mail et son SMS ; étape 2 : un e-mail et un SMS en français seulement
Db::exec('UPDATE for_sf_etapes SET jalons = ?, mail_objet = ?, mail_corps = ?, sms_corps = ? WHERE position = 1', ['[{"k":"f","label":"Attestation remise","type":"remis","requis":true}]',
    'Votre étape « {etape} »', "Bonjour {prenom},\n\nVotre dossier passe à l’étape « {etape} ».\nVotre application : {lien_app}\n\n{moi}", 'Bonjour {prenom}, votre dossier passe à l’étape {etape}. {moi}']);
Db::exec('UPDATE for_sf_etapes SET mail_objet = ?, mail_corps = ?, sms_corps = ? WHERE position = 2', ['Journée test', "Bonjour {prenom},\n\nRendez-vous le {ouverture}.", 'Journée test, {prenom}.']);
Db::exec('INSERT INTO for_sf_etape_fichiers (etape_id, nom, mime, lang, data) VALUES (?,?,?,NULL,?), (?,?,?,?,?)',
    [$etId(1), 'Guide.pdf', 'application/pdf', '%PDF-guide', $etId(1), 'Plan-fr.pdf', 'application/pdf', 'fr', '%PDF-plan']);
$coches = '{"0":{"a":{"at":"2027-01-02 09:00:00","par":"X"},"b":{"at":"2027-01-02 09:00:00","par":"X"}}}';
Db::exec('DELETE FROM for_sf_fil WHERE dossier_id = ?', [$idKarim]);
Db::exec('UPDATE for_sf_dossiers SET statut = \'ouvert\', motif = NULL, etape_idx = 0, etape_dates = NULL, jalons_etat = ?, telephone = ? WHERE id = ?', [$coches, '0470 12 34 56', $idKarim]);
Db::exec("INSERT INTO for_sf_dossiers (cand_id, nom, email, telephone, lang, ville, statut, etape_idx, jalons_etat, signe_le) VALUES (503, 'Nele Peeters', 'nele@x.be', '0470 99 88 77', 'nl', 'Gent', 'ouvert', 0, ?, ?)",
    [$coches, date('Y-m-d', strtotime($auj1 . ' -5 days'))]);
$idNl = (int) Db::pdo()->lastInsertId();
$pinK = (string) Db::row('SELECT pin FROM for_cdn_projets WHERE id = ?', [(int) $cdK['id']])['pin'];
// numéros : la règle sms_e164 / sms_mobile du CRM
$v('e164 et mobile : 0470… belge mobile, 02… fixe, +33 6 mobile, vide', SuiviFranchise\sf_e164('0470 12 34 56') === '+32470123456' && SuiviFranchise\sf_mobile('+32470123456')
    && SuiviFranchise\sf_e164('02 123 45 67') === '+3221234567' && !SuiviFranchise\sf_mobile('+3221234567') && SuiviFranchise\sf_mobile(SuiviFranchise\sf_e164('+33 6 12 34 56 78'))
    && SuiviFranchise\sf_e164('12') === '' && !SuiviFranchise\sf_mobile(''));
// sf_vars
$rowK = Db::row('SELECT * FROM for_sf_dossiers WHERE id = ?', [$idKarim]);
$vk = SuiviFranchise\sf_vars($rowK, SuiviFranchise\sf_etapes()[1], ['countdown' => SuiviFranchise\sf_countdowns_par_nom()['Karim Benali'] ?? null], false);
$v('vars : prénom, ville, étape, moi, application, PIN, ouverture et date en lettres', $vk['prenom'] === 'Karim' && $vk['nom'] === 'Karim Benali' && $vk['ville'] === 'Dour' && $vk['zone'] === 'Dour'
    && $vk['etape'] === 'Formation' && $vk['moi'] === 'Pierre' && $vk['pin'] === $pinK && $vk['lien_app'] === 'https://crm.test/app/#pin=' . $pinK && $vk['email'] === 'karim@x.be'
    && preg_match('/^\d{1,2}(er)? \p{L}+ \d{4}$/u', $vk['ouverture']) === 1 && preg_match('/^\d{1,2}(er)? \p{L}+ \d{4}$/u', $vk['date']) === 1, json_encode($vk));
$v('vars : date en néerlandais et en anglais', SuiviFranchise\sf_date_longue('2027-03-01', 'nl') === '1 maart 2027' && SuiviFranchise\sf_date_longue('2027-03-01', 'en') === '1 March 2027'
    && SuiviFranchise\sf_date_longue('2027-03-01', 'fr') === '1er mars 2027');
// sf_composer : français, pièces, manques
$ck = SuiviFranchise\sf_composer($rowK, 1, false);
$v('composer : e-mail placé, traduit (fr), pièces toutes langues + fr, sans manque', $ck['mail']['objet'] === 'Votre étape « Formation »' && str_starts_with($ck['mail']['texte'], 'Bonjour Karim,')
    && str_contains($ck['mail']['texte'], '#pin=' . $pinK) && $ck['mail']['traduit'] === true && $ck['mail']['manques'] === [] && $ck['mail']['a'] === 'karim@x.be' && $ck['mail']['lang'] === 'fr'
    && str_contains((string) $ck['mail']['html'], '<html') && array_column($ck['mail']['pieces'], 'nom') === ['Guide.pdf', 'Plan-fr.pdf'] && array_column($ck['mail']['pieces'], 'repli') === [false, false], json_encode($ck['mail']));
$v('composer : SMS placé, mobile', $ck['sms']['texte'] === 'Bonjour Karim, votre dossier passe à l’étape Formation. Pierre' && $ck['sms']['a'] === '+32470123456' && $ck['sms']['mobile'] === true && $ck['sms']['traduit'] === true);
$c2 = SuiviFranchise\sf_composer(['nom' => 'Sans Countdown'] + $rowK, 2, false);
$v('composer : une variable vide (pas de countdown) reste écrite et nommée dans manques', $c2['mail']['manques'] === ['ouverture'] && str_contains($c2['mail']['texte'], '{ouverture}')
    && str_starts_with($c2['mail']['texte'], 'Bonjour Sans,'), json_encode($c2['mail']));
$c3 = SuiviFranchise\sf_composer(['telephone' => '02 123 45 67', 'email' => ''] + $rowK, 1, false);
$v('composer : sans e-mail ⇒ mail null ; fixe ⇒ mobile false', $c3['mail'] === null && $c3['sms']['mobile'] === false);
$v('composer : étape sans gabarit ou hors des étapes ⇒ rien', SuiviFranchise\sf_composer($rowK, 3, false) === ['mail' => null, 'sms' => null] && SuiviFranchise\sf_composer($rowK, 9, false) === ['mail' => null, 'sms' => null]);
$rowNl = Db::row('SELECT * FROM for_sf_dossiers WHERE id = ?', [$idNl]);
$cn = SuiviFranchise\sf_composer($rowNl, 1, false);
$v('composer NL sans traduction : non traduit, pièce fr en repli', $cn['mail']['traduit'] === false && $cn['sms']['traduit'] === false && $cn['mail']['lang'] === 'nl'
    && array_column($cn['mail']['pieces'], 'repli') === [false, true], json_encode($cn['mail']['pieces']));
$tradNl = ['Votre étape « {etape} »' => 'Uw stap „{etape}”', "Bonjour {prenom},\n\nVotre dossier passe à l’étape « {etape} ».\nVotre application : {lien_app}\n\n{moi}" => "Beste {prenom},\n\nUw dossier gaat naar de stap „{etape}”.\nUw app: {lien_app}\n\n{moi}",
    'Bonjour {prenom}, votre dossier passe à l’étape {etape}. {moi}' => 'Beste {prenom}, uw dossier gaat naar de stap {etape}. {moi}'];
foreach ($tradNl as $fr => $nl) { SuiviFranchise\tr_store(Db::pdo(), $fr, 'nl', $nl, 'manuel'); }
$cn = SuiviFranchise\sf_composer($rowNl, 1, false);
$v('composer NL : gabarits traduits mais nom d’étape cité sans traduction ⇒ non traduit', $cn['mail']['traduit'] === false && $cn['sms']['traduit'] === false);
SuiviFranchise\tr_store(Db::pdo(), 'Formation', 'nl', 'Opleiding', 'manuel');
$cn = SuiviFranchise\sf_composer($rowNl, 1, false);
$v('composer NL traduit : le néerlandais, variables placées après', $cn['mail']['traduit'] === true && $cn['mail']['objet'] === 'Uw stap „Opleiding”' && str_starts_with($cn['mail']['texte'], 'Beste Nele,')
    && $cn['sms']['texte'] === 'Beste Nele, uw dossier gaat naar de stap Opleiding. Pierre' && $cn['sms']['traduit'] === true, json_encode($cn));
foreach (array_merge(array_keys($tradNl), ['Formation']) as $fr) { Db::exec('DELETE FROM for_sf_traductions WHERE h = ?', [SuiviFranchise\tr_hash($fr)]); }
$v('composer : l’IA n’a jamais été appelée', $GLOBALS['IA_IN'] === null);
// la route : aperçu
http_response_code(200);
$u = '/formation/suivi-franchise/dossiers/' . $idKarim;
$GLOBALS['CORPS'] = ['etape' => 0, 'apercu' => true]; $r = sfRoute('POST', "$u/valider");
$v('aperçu : e-mail de l’étape suivante, prénom placé, rien écrit', str_starts_with($r['envoi']['mail']['texte'], 'Bonjour Karim,') && $r['suivante']['i'] === 1
    && (int) SuiviFranchise\db()->query("SELECT etape_idx FROM for_sf_dossiers WHERE id = $idKarim")->fetchColumn() === 0 && $envois() === 0, json_encode($r));
$v('aperçu : suivante nommée, SMS composé, aucun fil', $r['suivante']['nom'] === 'Formation' && $r['envoi']['sms']['mobile'] === true
    && (int) Db::row('SELECT COUNT(*) n FROM for_sf_fil WHERE dossier_id = ?', [$idKarim])['n'] === 0);
$GLOBALS['CORPS'] = ['etape' => 1, 'apercu' => true]; $r = sfRoute('POST', "$u/valider");
$v('aperçu : une autre étape ⇒ 409 etape', http_response_code() === 409 && ($r['error'] ?? '') === 'etape'); http_response_code(200);
// valider
$GLOBALS['CRM_APPELS'] = [];
$GLOBALS['CORPS'] = ['etape' => 0, 'apercu' => false, 'mail' => true, 'sms' => true]; $r = sfRoute('POST', "$u/valider");
$v('valider : avance, e-mail et SMS partis, au fil', $r['dossier']['etapeIdx'] === 1 && $r['envois']['mail'] === 'envoye' && $r['envois']['sms'] === 'envoye' && $envois() === 2
    && (int) SuiviFranchise\db()->query("SELECT COUNT(*) FROM for_sf_fil WHERE dossier_id = $idKarim AND etape_idx = 1")->fetchColumn() === 2, json_encode($r['envois'] ?? $r));
$mk = end(Smtp::$envoyes);
$v('valider : l’e-mail porte les deux pièces, l’objet composé', $mk['a'] === 'karim@x.be' && $mk['s'] === 'Votre étape « Formation »' && array_column($mk['pieces'], 'nom') === ['Guide.pdf', 'Plan-fr.pdf']
    && $mk['pieces'][0]['contenu'] === '%PDF-guide' && end($GLOBALS['SMS'])[0] === '+32470123456');
$fl = Db::rows('SELECT canal, statut, tags, a, sens FROM for_sf_fil WHERE dossier_id = ? ORDER BY id', [$idKarim]);
$v('valider : fil = e-mail puis SMS, envoyés, étiquette de l’étape', array_column($fl, 'canal') === ['email', 'sms'] && array_column($fl, 'statut') === ['envoye', 'envoye']
    && array_column($fl, 'tags') === ['Formation', 'Formation'] && array_column($fl, 'sens') === ['sortant', 'sortant'], json_encode($fl));
$crmSms = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => $x[1] === 'fil' && $x[2]['canal'] === 'sms'))[0][2] ?? [];
$v('valider : le SMS au CRM avec son id SMSAPI', ($crmSms['smsId'] ?? '') === 'S77' && ($crmSms['statut'] ?? '') === 'envoye');
$v('valider : date de validation de l’étape 0 posée (aujourd’hui)', substr((string) (SuiviFranchise\sf_json_objet(Db::row('SELECT etape_dates FROM for_sf_dossiers WHERE id = ?', [$idKarim])['etape_dates'])['0'] ?? ''), 0, 10) === $auj1
    && ($r['crm'] ?? null) === true);
$GLOBALS['CORPS'] = ['etape' => 0, 'apercu' => false, 'mail' => true]; $r = sfRoute('POST', "$u/valider");
$v('valider deux fois : 409 etape, rien envoyé de plus', http_response_code() === 409 && ($r['error'] ?? '') === 'etape' && $envois() === 2
    && (int) Db::row('SELECT etape_idx FROM for_sf_dossiers WHERE id = ?', [$idKarim])['etape_idx'] === 1); http_response_code(200);
// NL sans traduction : aperçu le dit, l'e-mail ne part pas, l'étape avance
$un = '/formation/suivi-franchise/dossiers/' . $idNl;
$GLOBALS['CORPS'] = ['etape' => 0, 'apercu' => true]; $r = sfRoute('POST', "$un/valider");
$v('NL : non traduit', $r['envoi']['mail']['traduit'] === false && $r['envoi']['sms']['traduit'] === false);
$GLOBALS['CORPS'] = ['etape' => 0, 'apercu' => false, 'mail' => true, 'sms' => true]; $r = sfRoute('POST', "$un/valider");
$v('NL : étape avancée, e-mail et SMS non partis', $r['dossier']['etapeIdx'] === 1 && $r['envois']['mail'] === 'non_traduit' && $r['envois']['sms'] === 'non_traduit' && $envois() === 2
    && (int) Db::row("SELECT COUNT(*) n FROM for_sf_fil WHERE dossier_id = ? AND canal <> 'note'", [$idNl])['n'] === 0);
$v('NL : l’IA n’a jamais été appelée', $GLOBALS['IA_IN'] === null);
// bloqué : case requise manquante
$GLOBALS['CORPS'] = ['etape' => 1, 'apercu' => false]; $r = sfRoute('POST', "$u/valider");
$v('bloqué : 422 avec la raison', http_response_code() === 422 && ($r['error'] ?? '') === 'bloque' && str_starts_with($r['raison'], 'À cocher') && $envois() === 2
    && (int) Db::row('SELECT etape_idx FROM for_sf_dossiers WHERE id = ?', [$idKarim])['etape_idx'] === 1, json_encode($r)); http_response_code(200);
$GLOBALS['CORPS'] = ['etape' => 1, 'apercu' => true]; sfRoute('POST', "$u/valider");
$v('bloqué : l’aperçu aussi ⇒ 422', http_response_code() === 422); http_response_code(200);
// NL, étape 1 cochée : un texte retouché part même sans traduction (et un échec du serveur d'e-mail est dit) ; le SMS sans texte retouché ne part pas
$GLOBALS['CORPS'] = ['etape' => 1, 'k' => 'f', 'fait' => true]; sfRoute('PUT', "$un/cases");
// « retouché » à l'identique (« ✎ Modifier » sans rien changer) : ce n'est pas une retouche ⇒ non traduit, rien ne part
$GLOBALS['CORPS'] = ['etape' => 1, 'apercu' => true]; $apNl = sfRoute('POST', "$un/valider");
$GLOBALS['CORPS'] = ['etape' => 1, 'apercu' => false, 'mail' => true, 'sms' => true, 'objet' => $apNl['envoi']['mail']['objet'] . ' ', 'texte' => $apNl['envoi']['mail']['texte'] . "\n",
    'smsTexte' => $apNl['envoi']['sms']['texte']]; $r = sfRoute('POST', "$un/valider");
$v('NL : objet et texte identiques au composé ⇒ non traduit, rien parti', ($r['envois'] ?? null) === ['mail' => 'non_traduit', 'sms' => 'non_traduit'] && $envois() === 2
    && (int) Db::row("SELECT COUNT(*) n FROM for_sf_fil WHERE dossier_id = ? AND canal <> 'note'", [$idNl])['n'] === 0, json_encode($r['envois'] ?? $r));
Db::exec('UPDATE for_sf_dossiers SET etape_idx = 1 WHERE id = ?', [$idNl]);
Smtp::$ok = false;
$GLOBALS['CORPS'] = ['etape' => 1, 'apercu' => false, 'mail' => true, 'sms' => true, 'objet' => 'Testdag', 'texte' => "Beste Nele,\n\nTot binnenkort."]; $r = sfRoute('POST', "$un/valider");
$mn = end(Smtp::$envoyes);
$fn = Db::row("SELECT objet, texte, statut, etape_idx FROM for_sf_fil WHERE dossier_id = ? AND canal = 'email'", [$idNl]);
$v('retouché : il part tel quel, échec du serveur dit (envois et fil)', $r['dossier']['etapeIdx'] === 2 && $r['envois']['mail'] === 'echec' && $r['envois']['sms'] === 'non_traduit'
    && $mn['a'] === 'nele@x.be' && $mn['s'] === 'Testdag' && $fn['statut'] === 'echec' && $fn['texte'] === "Beste Nele,\n\nTot binnenkort.\n\n[Non parti : refusé]" && (int) $fn['etape_idx'] === 2 && $envois() === 3, json_encode([$r['envois'] ?? $r, $fn]));
Smtp::$ok = true;
// une étape bloquée (délai) ne compose rien : pas même une traduction demandée à l'IA
Db::exec('UPDATE for_sf_etapes SET mail_objet = ?, mail_corps = ? WHERE position = 3', ['Ouverture', 'Bonjour {prenom}, ouverture.']);
$GLOBALS['IA_CONF'] = true; $GLOBALS['IA_IN'] = null; $GLOBALS['IA_REP'] = ['traductions' => ['Opening']];
$GLOBALS['CORPS'] = ['etape' => 2, 'apercu' => false, 'mail' => true]; $r = sfRoute('POST', "$un/valider");
$v('bloqué (délai) : 422, rien composé (IA jamais appelée)', http_response_code() === 422 && str_starts_with((string) ($r['raison'] ?? ''), 'Délai') && $GLOBALS['IA_IN'] === null, json_encode($r)); http_response_code(200);
$GLOBALS['IA_CONF'] = false; $GLOBALS['IA_IN'] = null;
Db::exec('UPDATE for_sf_etapes SET mail_objet = NULL, mail_corps = NULL WHERE position = 3');
// trous (Ruling 6) : un dossier sans countdown arrive à l'étape 2 (« {ouverture} » vide)
Db::exec('UPDATE for_sf_etapes SET sms_corps = ? WHERE position = 2', ['Journée test le {ouverture}, {prenom}.']);
Db::exec("INSERT INTO for_sf_dossiers (cand_id, nom, email, telephone, lang, ville, statut, etape_idx, jalons_etat, signe_le) VALUES (504, 'Sophie Martin', 'sophie@x.be', '0470 55 66 77', 'fr', 'Namur', 'ouvert', 1, ?, ?)",
    ['{"1":{"f":{"at":"2027-01-02 09:00:00","par":"X"}}}', date('Y-m-d', strtotime($auj1 . ' -5 days'))]);
$idSo = (int) Db::pdo()->lastInsertId();
$us = '/formation/suivi-franchise/dossiers/' . $idSo;
$filSo = static fn (): int => (int) Db::row("SELECT COUNT(*) n FROM for_sf_fil WHERE dossier_id = ? AND canal <> 'note'", [$idSo])['n'];
$GLOBALS['CORPS'] = ['etape' => 1, 'apercu' => true]; $r = sfRoute('POST', "$us/valider"); $apSo = $r;
$v('trous : l’aperçu les nomme (e-mail et SMS)', $r['envoi']['mail']['manques'] === ['ouverture'] && $r['envoi']['sms']['manques'] === ['ouverture'], json_encode($r['envoi'] ?? $r));
$n0 = $envois();
$GLOBALS['CORPS'] = ['etape' => 1, 'apercu' => false, 'mail' => true, 'sms' => true]; $r = sfRoute('POST', "$us/valider");
$v('trous : composé ⇒ manques, rien parti ni au fil, l’étape avance', $r['dossier']['etapeIdx'] === 2 && $r['envois'] === ['mail' => 'manques', 'sms' => 'manques'] && $envois() === $n0 && $filSo() === 0, json_encode($r['envois'] ?? $r));
Db::exec('UPDATE for_sf_dossiers SET etape_idx = 1 WHERE id = ?', [$idSo]);
$GLOBALS['CORPS'] = ['etape' => 1, 'apercu' => false, 'mail' => true, 'sms' => true, 'objet' => $apSo['envoi']['mail']['objet'], 'texte' => $apSo['envoi']['mail']['texte'],
    'smsTexte' => ' ' . $apSo['envoi']['sms']['texte']];
$r = sfRoute('POST', "$us/valider");
$v('trous : objet, texte et SMS identiques au composé ⇒ manques, rien parti ni au fil', ($r['envois'] ?? null) === ['mail' => 'manques', 'sms' => 'manques'] && $envois() === $n0 && $filSo() === 0,
    json_encode($r['envois'] ?? $r));
Db::exec('UPDATE for_sf_dossiers SET etape_idx = 1 WHERE id = ?', [$idSo]);
$GLOBALS['CORPS'] = ['etape' => 1, 'apercu' => false, 'mail' => true, 'sms' => true, 'objet' => 'Journée test', 'texte' => "Bonjour Sophie,\n\nDate : {ouverture}.", 'smsTexte' => 'Journée test le {ouverture}.'];
$r = sfRoute('POST', "$us/valider");
$ms = end(Smtp::$envoyes);
$v('trous : retouché ⇒ part tel quel (e-mail et SMS)', $r['envois'] === ['mail' => 'envoye', 'sms' => 'envoye'] && $envois() === $n0 + 2 && $ms['s'] === 'Journée test'
    && end($GLOBALS['SMS'])[1] === 'Journée test le {ouverture}.' && $filSo() === 2, json_encode($r['envois'] ?? $r));
// numéro fixe ⇒ fixe
Db::exec("UPDATE for_sf_dossiers SET etape_idx = 1, telephone = '02 123 45 67' WHERE id = ?", [$idSo]);
$GLOBALS['CORPS'] = ['etape' => 1, 'apercu' => false, 'sms' => true, 'smsTexte' => 'Bonjour.']; $r = sfRoute('POST', "$us/valider");
$v('numéro fixe : sms = fixe, rien parti', $r['envois']['sms'] === 'fixe' && $r['envois']['mail'] === 'non' && $envois() === $n0 + 2);
Db::exec("UPDATE for_sf_dossiers SET etape_idx = 1, telephone = '12' WHERE id = ?", [$idSo]);
$GLOBALS['CORPS'] = ['etape' => 1, 'apercu' => false, 'sms' => true, 'smsTexte' => 'Bonjour.']; $r = sfRoute('POST', "$us/valider");
$v('numéro illisible : sms = fixe', $r['envois']['sms'] === 'fixe' && $envois() === $n0 + 2);
// dernière étape : abouti + CRM
SuiviFranchise\db()->exec("UPDATE for_sf_dossiers SET etape_idx = $derniere, jalons_etat = '{}' WHERE id = $idKarim");
$GLOBALS['CORPS'] = ['etape' => $derniere, 'apercu' => true]; $r = sfRoute('POST', "$u/valider");
$v('dernière : aperçu sans suivante ni envoi', $r['suivante'] === null && $r['envoi'] === ['mail' => null, 'sms' => null]);
$GLOBALS['CRM_APPELS'] = [];
$GLOBALS['CORPS'] = ['etape' => $derniere, 'apercu' => false, 'mail' => true, 'sms' => true]; $r = sfRoute('POST', "$u/valider");
$appels = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => !str_starts_with($x[1], 'messages')));
$v('dernière : abouti et CRM prévenu', $r['dossier']['statut'] === 'abouti' && end($appels)[2]['statut'] === 'abouti', json_encode($appels));
$v('dernière : appel dossier-statut, rien envoyé, note « Parcours abouti », date posée', end($appels)[1] === 'dossier-statut' && end($appels)[2] === ['cand' => 501, 'statut' => 'abouti', 'par' => $par]
    && $r['crm'] === true && $r['envois'] === ['mail' => 'non', 'sms' => 'non'] && $envois() === 5 && $r['dossier']['etapeIdx'] === $derniere
    && (int) Db::row("SELECT COUNT(*) n FROM for_sf_fil WHERE dossier_id = ? AND objet = 'Parcours abouti' AND sens = 'note'", [$idKarim])['n'] === 1
    && isset(SuiviFranchise\sf_json_objet(Db::row('SELECT etape_dates FROM for_sf_dossiers WHERE id = ?', [$idKarim])['etape_dates'])[(string) $derniere]));
$GLOBALS['CORPS'] = ['etape' => $derniere, 'apercu' => false]; $r = sfRoute('POST', "$u/valider");
$v('abouti : valider refusé 409 abouti', http_response_code() === 409 && ($r['error'] ?? '') === 'abouti'); http_response_code(200);
$GLOBALS['SF_CRM_FAUX'] = static fn () => null;
SuiviFranchise\db()->exec("UPDATE for_sf_dossiers SET statut = 'ouvert' WHERE id = $idKarim");
$GLOBALS['CORPS'] = ['etape' => $derniere, 'apercu' => false]; $r = sfRoute('POST', "$u/valider");
$v('dernière, CRM muet : abouti ici, crm false', $r['dossier']['statut'] === 'abouti' && $r['crm'] === false);
$GLOBALS['CORPS'] = ['etape' => 0, 'apercu' => false]; sfRoute('POST', '/formation/suivi-franchise/dossiers/999999/valider');
$v('valider : dossier inconnu ⇒ 404', http_response_code() === 404); http_response_code(200);
Db::exec('DELETE FROM for_sf_etape_fichiers');
Db::exec('UPDATE for_sf_etapes SET mail_objet = NULL, mail_corps = NULL, sms_corps = NULL');
unset($GLOBALS['IA_CONF'], $GLOBALS['REGL']['sf.guides_regles'], $GLOBALS['REGL']['sf.crm_public_url']);

// --- Plan 4, Task 1 — l'état d'intégration (précontrôle du CRM) et le premier e-mail du suivi --------------------------------
// une base d'avant le plan 4 (sans recu_le) reçoit la colonne
Db::exec('ALTER TABLE for_sf_dossiers DROP COLUMN recu_le');
ensureSuiviFranchise(true);
$v('schéma : recu_le ajoutée à une base d’avant (DATETIME NULL)', (Db::rows("SHOW COLUMNS FROM for_sf_dossiers LIKE 'recu_le'")[0]['Null'] ?? '') === 'YES');
ensureSuiviFranchise(true);
$v('schéma : rejoué sans erreur, une seule colonne recu_le', count(Db::rows("SHOW COLUMNS FROM for_sf_dossiers LIKE 'recu_le'")) === 1);
$ET = '/formation/suivi-franchise/integration/etat';
$GLOBALS['JETON_OK'] = false; http_response_code(200);
$r = sfRouteIntegration('GET', $ET);
$v('état : sans jeton de service ⇒ 401', http_response_code() === 401 && isset($r['error'])); http_response_code(200);
$GLOBALS['JETON_OK'] = true; $GLOBALS['REGL']['sf.crm_public_url'] = 'https://crm.test';
$actifAvant = $GLOBALS['REGL']['sf.actif'] ?? null;
SuiviFranchise\setting_put('actif', '0');
$r = sfRouteIntegration('GET', $ET);
$v('état : éteint ⇒ {actif: false, migration: true, crmUrl}', http_response_code() === 200 && $r === ['actif' => false, 'migration' => true, 'crmUrl' => 'https://crm.test'], json_encode($r));
SuiviFranchise\setting_put('actif', '1');
$r = sfRouteIntegration('GET', $ET);
$v('état : allumé ⇒ actif true', http_response_code() === 200 && ($r['actif'] ?? null) === true && ($r['migration'] ?? null) === true, json_encode($r));
sfRouteIntegration('POST', $ET);
$v('état : POST ⇒ 404', http_response_code() === 404); http_response_code(200);
if ($actifAvant === null) { unset($GLOBALS['REGL']['sf.actif']); } else { $GLOBALS['REGL']['sf.actif'] = $actifAvant; }
// le premier e-mail du suivi : la composition de l'étape 0, envoyée une seule fois
$GLOBALS['IA_CONF'] = false; $GLOBALS['IA_IN'] = null;
$GLOBALS['CRM_APPELS'] = []; $GLOBALS['SF_CRM_FAUX'] = static function (string $m, string $res, ?array $c) { $GLOBALS['CRM_APPELS'][] = [$m, $res, $c]; return ['ok' => true]; };
$GLOBALS['SMS'] = []; $GLOBALS['SMS_REP'] = ['ok' => true, 'a' => '+32470112233', 'erreur' => null, 'via' => 'smsapi', 'id' => 'S91']; Smtp::$ok = true;
$nom0 = (string) Db::row('SELECT nom FROM for_sf_etapes WHERE position = 0')['nom'];
Db::exec('UPDATE for_sf_etapes SET mail_objet = ?, mail_corps = ?, sms_corps = ? WHERE position = 0', ['Bienvenue dans le suivi', "Bonjour {prenom},\n\nBienvenue.", 'Bonjour {prenom}, bienvenue.']);
Db::exec("INSERT INTO for_sf_dossiers (cand_id, nom, email, telephone, lang, ville, statut, etape_idx, signe_le) VALUES (601, 'Lucie Premier', 'lucie@x.be', '0470 11 22 33', 'fr', 'Mons', 'ouvert', 0, ?)", [$auj1]);  // reçu : recu_le posé plus bas
$idLu = (int) Db::pdo()->lastInsertId();
Db::exec("INSERT INTO for_sf_dossiers (cand_id, nom, email, telephone, lang, ville, statut, etape_idx, signe_le) VALUES (602, 'Lotte Eerste', 'lotte@x.be', '0470 44 55 66', 'nl', 'Gent', 'ouvert', 0, ?)", [$auj1]);
$idLo = (int) Db::pdo()->lastInsertId();
Db::exec('UPDATE for_sf_dossiers SET recu_le = NOW() WHERE id IN (?, ?)', [$idLu, $idLo]);
// un dossier repris (reprise unique, recu_le NULL) à l'étape 0, rien au fil : l'e-mail de son étape est parti du CRM
Db::exec("INSERT INTO for_sf_dossiers (cand_id, nom, email, telephone, lang, ville, statut, etape_idx, etape_dates, jalons_etat, signe_le) VALUES (604, 'Rémi Repris', 'remi@x.be', '0470 77 88 99', 'fr', 'Liège', 'ouvert', 0, NULL, NULL, ?)", [$auj1]);
$idRe = (int) Db::pdo()->lastInsertId();
$ul = '/formation/suivi-franchise/dossiers/' . $idLu;
$ulo = '/formation/suivi-franchise/dossiers/' . $idLo;
$nEnv0 = count(Smtp::$envoyes) + count($GLOBALS['SMS']);
$nEnv = static fn (): int => count(Smtp::$envoyes) + count($GLOBALS['SMS']) - $nEnv0;
$filLu = static fn (): array => Db::rows('SELECT canal, statut, sens, etape_idx, tags, objet FROM for_sf_fil WHERE dossier_id = ? ORDER BY id', [$idLu]);
$vre = sfRoute('GET', "/formation/suivi-franchise/dossiers/$idRe");
$GLOBALS['CORPS'] = ['email' => true]; $rre = sfRoute('POST', "/formation/suivi-franchise/dossiers/$idRe/premier-mail");
$v('premier : dossier repris (recu_le NULL) ⇒ pas de carte, 409 premier_deja, rien parti', ($vre['premierMail']['aEnvoyer'] ?? null) === false && http_response_code() === 409
    && ($rre['error'] ?? '') === 'premier_deja' && $nEnv() === 0, json_encode([$vre['premierMail'] ?? null, $rre]));
$GLOBALS['CORPS'] = ['apercu' => true]; sfRoute('POST', "/formation/suivi-franchise/dossiers/$idRe/premier-mail");
$v('premier : dossier repris ⇒ l’aperçu aussi 409', http_response_code() === 409); http_response_code(200);
$vu = sfRoute('GET', $ul);
$v('premier : la vue dit « à envoyer » et nomme l’étape 0', ($vu['premierMail'] ?? null) === ['aEnvoyer' => true, 'etape' => $nom0], json_encode($vu['premierMail'] ?? null));
$GLOBALS['CORPS'] = ['apercu' => true]; $r = sfRoute('POST', "$ul/premier-mail");
$v('premier : aperçu = la composition de l’étape 0, en français, rien parti ni au fil', http_response_code() === 200 && ($r['mail']['objet'] ?? '') === 'Bienvenue dans le suivi'
    && str_starts_with((string) ($r['mail']['texte'] ?? ''), 'Bonjour Lucie,') && $r['mail']['lang'] === 'fr' && $r['mail']['traduit'] === true && $r['sms']['texte'] === 'Bonjour Lucie, bienvenue.'
    && $nEnv() === 0 && $filLu() === [], json_encode($r));
SuiviFranchise\tr_store(Db::pdo(), 'Bienvenue dans le suivi', 'nl', 'Welkom in de opvolging', 'manuel');
SuiviFranchise\tr_store(Db::pdo(), "Bonjour {prenom},\n\nBienvenue.", 'nl', "Beste {prenom},\n\nWelkom.", 'manuel');
$GLOBALS['CORPS'] = ['apercu' => true]; $r = sfRoute('POST', "$ulo/premier-mail");
$v('premier : aperçu dans la langue du dossier (néerlandais)', ($r['mail']['objet'] ?? '') === 'Welkom in de opvolging' && str_starts_with((string) $r['mail']['texte'], 'Beste Lotte,')
    && $r['mail']['lang'] === 'nl' && $r['mail']['traduit'] === true && $r['sms']['traduit'] === false, json_encode($r));
Db::exec('DELETE FROM for_sf_traductions WHERE h IN (?, ?)', [SuiviFranchise\tr_hash('Bienvenue dans le suivi'), SuiviFranchise\tr_hash("Bonjour {prenom},\n\nBienvenue.")]);
$GLOBALS['CORPS'] = []; sfRoute('POST', "$ul/premier-mail");
$v('premier : ni e-mail ni SMS demandé ⇒ 422 canal, rien parti', http_response_code() === 422 && $nEnv() === 0); http_response_code(200);
// un échec du serveur d'e-mail : dit au fil, et le premier e-mail reste à envoyer
Smtp::$ok = false;
$GLOBALS['CORPS'] = ['email' => true]; $r = sfRoute('POST', "$ul/premier-mail");
$v('premier : échec du serveur d’e-mail ⇒ echec, au fil, encore à envoyer', ($r['envois']['mail'] ?? '') === 'echec' && ($r['premierMail']['aEnvoyer'] ?? null) === true
    && array_column($filLu(), 'statut') === ['echec'] && $nEnv() === 1, json_encode($r['envois'] ?? $r));
Smtp::$ok = true;
$GLOBALS['CRM_APPELS'] = [];
$GLOBALS['CORPS'] = ['email' => true]; $r = sfRoute('POST', "$ul/premier-mail");
$fl = $filLu();
$mL = end(Smtp::$envoyes);
$v('premier : e-mail parti, au fil (étape 0, e-mail, sortant, étiquette de l’étape), le dossier reste à l’étape 0', http_response_code() === 200 && ($r['envois'] ?? null) === ['mail' => 'envoye', 'sms' => 'non']
    && ($r['dossier']['etapeIdx'] ?? -1) === 0 && $mL['a'] === 'lucie@x.be' && $mL['s'] === 'Bienvenue dans le suivi' && $nEnv() === 2
    && count($fl) === 2 && $fl[1]['canal'] === 'email' && $fl[1]['statut'] === 'envoye' && $fl[1]['sens'] === 'sortant' && (int) $fl[1]['etape_idx'] === 0 && $fl[1]['tags'] === $nom0
    && (int) Db::row('SELECT etape_idx FROM for_sf_dossiers WHERE id = ?', [$idLu])['etape_idx'] === 0, json_encode([$r['envois'] ?? $r, $fl]));
$v('premier : la vue ne le propose plus ; le CRM a reçu la trace', ($r['premierMail'] ?? null) === ['aEnvoyer' => false, 'etape' => $nom0]
    && count(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => $x[1] === 'fil' && $x[2]['canal'] === 'email' && $x[2]['statut'] === 'envoye')) === 1);
$GLOBALS['CORPS'] = ['email' => true]; $r = sfRoute('POST', "$ul/premier-mail");
$v('premier : un second envoi ⇒ 409 premier_deja, rien de plus', http_response_code() === 409 && ($r['error'] ?? '') === 'premier_deja' && $nEnv() === 2 && count($filLu()) === 2); http_response_code(200);
$GLOBALS['CORPS'] = ['apercu' => true]; $r = sfRoute('POST', "$ul/premier-mail");
$v('premier : l’aperçu aussi ⇒ 409 premier_deja', http_response_code() === 409 && ($r['error'] ?? '') === 'premier_deja'); http_response_code(200);
// un e-mail non traduit ne part pas tel quel ; retouché (objet ET corps), il part ; le SMS aussi
$GLOBALS['CORPS'] = ['email' => true, 'sms' => true]; $r = sfRoute('POST', "$ulo/premier-mail");
$v('premier NL sans traduction : rien ne part, encore à envoyer', ($r['envois'] ?? null) === ['mail' => 'non_traduit', 'sms' => 'non_traduit'] && $r['premierMail']['aEnvoyer'] === true && $nEnv() === 2,
    json_encode($r['envois'] ?? $r));
$GLOBALS['CORPS'] = ['email' => true, 'sms' => true, 'objet' => 'Welkom', 'corps' => "Beste Lotte,\n\nWelkom.", 'smsTexte' => 'Beste Lotte, welkom.']; $r = sfRoute('POST', "$ulo/premier-mail");
$mLo = end(Smtp::$envoyes);
$v('premier NL retouché : e-mail et SMS partent tels quels, au fil d’étape 0', ($r['envois'] ?? null) === ['mail' => 'envoye', 'sms' => 'envoye'] && $mLo['s'] === 'Welkom'
    && end($GLOBALS['SMS'])[1] === 'Beste Lotte, welkom.' && (int) Db::row('SELECT COUNT(*) n FROM for_sf_fil WHERE dossier_id = ? AND etape_idx = 0 AND statut = \'envoye\'', [$idLo])['n'] === 2
    && $r['premierMail']['aEnvoyer'] === false, json_encode($r['envois'] ?? $r));
// pas à l'étape 0 ⇒ deja ; arrêté ⇒ 409 arrete ; inconnu ⇒ 404
Db::exec("INSERT INTO for_sf_dossiers (cand_id, nom, email, lang, statut, etape_idx, recu_le) VALUES (603, 'Paul Deux', 'paul@x.be', 'fr', 'ouvert', 1, NOW())");
$idP = (int) Db::pdo()->lastInsertId();
$GLOBALS['CORPS'] = ['email' => true]; $r = sfRoute('POST', "/formation/suivi-franchise/dossiers/$idP/premier-mail");
$vp = sfRoute('GET', "/formation/suivi-franchise/dossiers/$idP");
$v('premier : dossier à l’étape 1 ⇒ 409 premier_deja, la vue ne le propose pas', ($r['error'] ?? '') === 'premier_deja' && ($vp['premierMail']['aEnvoyer'] ?? null) === false && $nEnv() === 4, json_encode($r));
http_response_code(200);
Db::exec("UPDATE for_sf_dossiers SET statut = 'arrete', etape_idx = 0 WHERE id = ?", [$idP]);
$GLOBALS['CORPS'] = ['email' => true]; $r = sfRoute('POST', "/formation/suivi-franchise/dossiers/$idP/premier-mail");
$vp = sfRoute('GET', "/formation/suivi-franchise/dossiers/$idP");
$v('premier : dossier arrêté ⇒ 409 arrete, la vue ne le propose pas', ($r['error'] ?? '') === 'arrete' && ($vp['premierMail']['aEnvoyer'] ?? null) === false); http_response_code(200);
$GLOBALS['CORPS'] = ['email' => true]; sfRoute('POST', '/formation/suivi-franchise/dossiers/999999/premier-mail');
$v('premier : dossier inconnu ⇒ 404', http_response_code() === 404); http_response_code(200);
$v('premier : l’IA n’a jamais été appelée', $GLOBALS['IA_IN'] === null);
foreach ([$idLu, $idLo, $idP, $idRe] as $x) { Db::exec('DELETE FROM for_sf_fil WHERE dossier_id = ?', [$x]); Db::exec('DELETE FROM for_sf_dossiers WHERE id = ?', [$x]); }
Db::exec('UPDATE for_sf_etapes SET mail_objet = NULL, mail_corps = NULL, sms_corps = NULL WHERE position = 0');
$GLOBALS['SF_CRM_FAUX'] = static fn () => null;
unset($GLOBALS['IA_CONF'], $GLOBALS['REGL']['sf.crm_public_url']); $GLOBALS['CORPS'] = null;

// --- Task 4 — le fil des échanges ---------------------------------------------------------------------------------------------
$mien = static fn (array $r): array => array_values(array_filter($r['fil'], fn ($l) => $l['source'] === 'cockpit'))[0];   // la ligne la plus récente du cockpit (celle du CRM est datée 2099)
Db::exec('DELETE FROM for_sf_fil WHERE dossier_id = ?', [$idKarim]);
Db::exec("UPDATE for_sf_dossiers SET email = 'karim@x.be', telephone = '0470 12 34 56', lang = 'nl', signe_le = '2027-01-15' WHERE id = ?", [$idKarim]);
$GLOBALS['SMS'] = []; $GLOBALS['SMS_REP'] = ['ok' => true, 'a' => '+32470123456', 'erreur' => null, 'via' => 'smsapi', 'id' => 'S88']; $GLOBALS['CRM_APPELS'] = [];
$GLOBALS['SF_CRM_FAUX'] = static function (string $m, string $res, ?array $c) {
    $GLOBALS['CRM_APPELS'][] = [$m, $res, $c];
    return str_starts_with($res, 'messages')
        ? ['messages' => [['id' => 9, 'canal' => 'email', 'de' => 'karim@x.be', 'a' => 'equipe@x.be', 'objet' => 'Re: votre étape', 'texte' => 'Merci', 'le' => '2099-02-02 10:00:00', 'smsStatut' => '', 'smsStatutLe' => '']]]
        : ['ok' => true];
};
$GLOBALS['CORPS'] = ['canal' => 'note', 'texte' => 'Appel avec la banque']; $r = sfRoute('POST', "$u/fil");
$msg = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => $x[0] === 'GET'))[0] ?? [];
$v('fil : POST = fil du cockpit seul, partiel, aucun GET messages', $r['envoi'] === 'note' && $r['filPartiel'] === true && $msg === [] && $r['fil'][0]['texte'] === 'Appel avec la banque' && $r['fil'][0]['par'] === $par && $r['crmErreur'] === null);
$postNote = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => $x[0] === 'POST' && $x[1] === 'fil'))[0][2] ?? [];
$GLOBALS['CRM_APPELS'] = []; $r = sfRoute('GET', "$u/fil");
$msg = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => $x[0] === 'GET'))[0] ?? [];
$v('fil : GET = réponse du CRM, du plus récent, non partiel', $r['filPartiel'] === false && $r['fil'][0]['source'] === 'crm' && $r['fil'][0]['sens'] === 'entrant' && $r['fil'][1]['texte'] === 'Appel avec la banque');
$v('fil : GET messages = cand + depuis (date de signature), sans sauf', ($msg[1] ?? '') === 'messages?cand=501&depuis=2027-01-15');
// gestes VALIDES (200) : aucun GET messages, fil partiel — case cochée (étape 1, case « f »), puis retour à l'étape 0
Db::exec("UPDATE for_sf_dossiers SET statut = 'ouvert', motif = NULL, etape_idx = 1, etape_dates = NULL, jalons_etat = NULL WHERE id = ?", [$idKarim]);
$GLOBALS['CRM_APPELS'] = []; http_response_code(200);
$GLOBALS['CORPS'] = ['etape' => 1, 'k' => 'f', 'fait' => true]; $rc = sfRoute('PUT', "$u/cases"); $c1 = http_response_code();
$GLOBALS['CORPS'] = ['vers' => 0]; $rg = sfRoute('POST', "$u/precedente"); $c2 = http_response_code();
$v('geste : cases et précédente réussis, fil partiel', $c1 === 200 && $c2 === 200 && ($rc['filPartiel'] ?? null) === true && ($rg['filPartiel'] ?? null) === true && ($rg['dossier']['etapeIdx'] ?? -1) === 0, json_encode([$c1, $c2, $rg['error'] ?? '']));
$v('geste : aucun GET messages (la réponse n\'attend pas le CRM)', array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => str_starts_with($x[1], 'messages'))) === []
    && count($GLOBALS['CRM_APPELS']) >= 1);   // le CRM a bien été appelé pour autre chose (la trace du fil)
$GLOBALS['CRM_APPELS'] = [];
Db::exec("UPDATE for_sf_dossiers SET statut = 'abouti', etape_idx = ? WHERE id = ?", [$derniere, $idKarim]);
$GLOBALS['CRM_APPELS'] = []; http_response_code(200);
$post = $postNote;
$v('fil : la note est tracée au CRM', ($post['canal'] ?? '') === 'note' && ($post['cand'] ?? 0) === 501 && ($post['tags'] ?? []) === ['Note']);
$GLOBALS['CORPS'] = ['canal' => 'note', 'texte' => '   ']; sfRoute('POST', "$u/fil");
$v('fil : texte vide ⇒ 422', http_response_code() === 422); http_response_code(200);
$GLOBALS['CORPS'] = ['canal' => 'fax', 'texte' => 'x']; sfRoute('POST', "$u/fil");
$v('fil : canal inconnu ⇒ 422', http_response_code() === 422); http_response_code(200);
sfRoute('POST', '/formation/suivi-franchise/dossiers/999999/fil');
$v('fil : dossier inconnu ⇒ 404', http_response_code() === 404); http_response_code(200);
// e-mail libre : tel quel (aucune traduction, même en NL), statut réel
$n0 = count(Smtp::$envoyes);
$GLOBALS['CORPS'] = ['canal' => 'email', 'objet' => 'Bonjour', 'texte' => 'Un message libre en français']; $r = sfRoute('POST', "$u/fil");
$e = Smtp::$envoyes[$n0] ?? [];
$v('fil : e-mail libre parti tel quel', $r['envoi'] === 'envoye' && ($e['a'] ?? '') === 'karim@x.be' && str_contains((string) ($e['h'] ?? ''), 'message libre en français') && ($e['s'] ?? '') === 'Bonjour'
    && $mien($r)['canal'] === 'email' && $mien($r)['statut'] === 'envoye', json_encode($e));
Smtp::$ok = false; $GLOBALS['CORPS'] = ['canal' => 'email', 'objet' => 'Raté', 'texte' => 'Corps']; $r = sfRoute('POST', "$u/fil"); Smtp::$ok = true;
$v('fil : échec du serveur d\'e-mail dit, gardé au fil', $r['envoi'] === 'echec' && $mien($r)['statut'] === 'echec' && str_contains($mien($r)['texte'], 'Non parti'));
Db::exec("UPDATE for_sf_dossiers SET email = '' WHERE id = ?", [$idKarim]);
$GLOBALS['CORPS'] = ['canal' => 'email', 'texte' => 'x']; sfRoute('POST', "$u/fil");
$v('fil : e-mail sans adresse ⇒ 422', http_response_code() === 422); http_response_code(200);
Db::exec("UPDATE for_sf_dossiers SET email = 'karim@x.be' WHERE id = ?", [$idKarim]);
// SMS : mobile requis, smsId transmis au CRM
$GLOBALS['CRM_APPELS'] = [];
$GLOBALS['CORPS'] = ['canal' => 'sms', 'texte' => 'Bonjour']; $r = sfRoute('POST', "$u/fil");
$post = array_values(array_filter($GLOBALS['CRM_APPELS'], fn ($x) => $x[0] === 'POST' && $x[1] === 'fil'))[0][2] ?? [];
$v('fil : SMS parti vers le mobile, smsId au CRM', $r['envoi'] === 'envoye' && count($GLOBALS['SMS']) === 1 && ($post['smsId'] ?? '') === 'S88' && ($post['canal'] ?? '') === 'sms', json_encode($post));
$nSms = count($GLOBALS['SMS']);
Db::exec("UPDATE for_sf_dossiers SET telephone = '071 12 34 56' WHERE id = ?", [$idKarim]);
$GLOBALS['CORPS'] = ['canal' => 'sms', 'texte' => 'Bonjour']; sfRoute('POST', "$u/fil");
$v('fil : SMS vers un fixe refusé, rien parti', http_response_code() === 422 && count($GLOBALS['SMS']) === $nSms); http_response_code(200);
Db::exec("UPDATE for_sf_dossiers SET telephone = '0470 12 34 56' WHERE id = ?", [$idKarim]);
$GLOBALS['SMS_REP'] = ['ok' => false, 'a' => null, 'erreur' => 'refusé', 'via' => 'smsapi'];
$GLOBALS['CORPS'] = ['canal' => 'sms', 'texte' => 'Bonjour']; $r = sfRoute('POST', "$u/fil");
$v('fil : SMS refusé par le fournisseur ⇒ echec gardé', $r['envoi'] === 'echec' && $mien($r)['statut'] === 'echec');
// CRM muet / refus : le fil du cockpit + l'erreur dite
$GLOBALS['SF_CRM_FAUX'] = static fn () => null; $r = sfRoute('GET', "$u/fil");
$v('fil : CRM muet ⇒ fil du cockpit + erreur dite', $r['crmErreur'] !== null && count($r['fil']) >= 3 && !in_array('crm', array_column($r['fil'], 'source'), true));
$GLOBALS['SF_CRM_FAUX'] = static fn () => ['error' => 'jeton', '_http' => 403]; $r = sfRoute('GET', "$u/fil");
$v('fil : refus 4xx du CRM ⇒ erreur dite', str_contains((string) $r['crmErreur'], '403') && count($r['fil']) >= 3);
// la vue du dossier porte le fil
$GLOBALS['SF_CRM_FAUX'] = static fn () => ['messages' => []]; $vue = sfRoute('GET', $u);
$v('vue du dossier : fil et crmErreur, non partiel', count($vue['fil']) >= 3 && array_key_exists('crmErreur', $vue) && $vue['crmErreur'] === null && $vue['filPartiel'] === false);
$GLOBALS['SF_CRM_FAUX'] = static fn () => ['error' => 'homonyme', '_http' => 409]; $r = sfRoute('GET', "$u/fil");
$v('fil : homonyme au CRM ⇒ erreur nommée', $r['crmErreur'] === 'Deux fiches du CRM portent ce nom : les réponses ne peuvent pas être rattachées.' && count($r['fil']) >= 3);
Db::exec('DELETE FROM for_sf_fil WHERE dossier_id = ?', [$idKarim]);
$GLOBALS['SMS'] = []; $GLOBALS['SMS_REP'] = ['ok' => true, 'a' => '+32470', 'erreur' => null, 'via' => 'smsapi', 'id' => 'M1'];

// --- Task 5 — réglages des étapes (remap des dossiers), annexes d'étape, reprise des annexes, agenda -----------------------
$E = '/formation/suivi-franchise/etapes';
$put = static function (array $etapes) use ($E): ?array { $GLOBALS['CORPS'] = ['etapes' => $etapes]; http_response_code(200); return sfRoute('PUT', $E); };
$corpsDe = static fn (array $e): array => ['id' => $e['id'], 'nom' => $e['nom'], 'jalons' => $e['jalons'], 'owners' => $e['owners']];
$noms = static fn (): array => array_column(SuiviFranchise\sf_etapes(), 'nom');
Db::exec('DELETE FROM for_sf_fil'); Db::exec('DELETE FROM for_sf_etape_fichiers');
Db::exec("UPDATE for_sf_dossiers SET statut = 'ouvert', motif = NULL WHERE id IN ($idKarim, $idNl)");
$ids = array_map('intval', SuiviFranchise\db()->query('SELECT id FROM for_sf_etapes WHERE actif = 1 ORDER BY position, id')->fetchAll(PDO::FETCH_COLUMN));
// GET /etapes : les étapes, leurs annexes, les types de case du CRM
Db::exec('INSERT INTO for_sf_etape_fichiers (etape_id, nom, mime, lang, data) VALUES (?, ?, ?, ?, ?)', [$ids[0], 'Guide.pdf', 'application/pdf', 'nl', '%PDF-1234']);
$fid0 = (int) Db::pdo()->lastInsertId();
$g = sfRoute('GET', $E);
$v('GET /etapes : étapes + annexes (taille) + types du CRM', count($g['etapes']) === 4 && ($g['etapes'][0]['fichiers'][0] ?? null) === ['id' => $fid0, 'nom' => 'Guide.pdf', 'lang' => 'nl', 'taille' => 9]
    && $g['etapes'][1]['fichiers'] === [] && count($g['types']) === 10 && array_column(array_filter($g['types'], fn ($t) => $t['auto']), 'type') === ['mail', 'resume']
    && ($g['types'][0] ?? null) === ['type' => 'case', 'label' => 'Case à cocher', 'auto' => false], json_encode($g['types'][0] ?? null));
// remap : supprimer l'étape 0 de [A, B, C, D] ; Karim (étape 2) garde ses dates rebasées ; Nele (étape 0, supprimée) passe à B (nouvel index 0)
Db::exec('UPDATE for_sf_etapes SET delai_min = 3, delai_unite = \'jours\', delai_depuis = 1 WHERE id = ?', [$ids[3]]);
Db::exec('UPDATE for_sf_etapes SET mail_objet = ? WHERE id = ?', ['Journée test', $ids[2]]);
// la référence d'un délai passe par l'id : les objets du GET renvoyés après un glisser-déposer ne la déplacent pas
$parId = static function (): array { $o = []; foreach (sfRoute('GET', '/formation/suivi-franchise/etapes')['etapes'] as $e) { $o[$e['id']] = $e; } return $o; };
$g = $parId();
$v('GET /etapes : delaiDepuisId = l’id de l’étape de départ', $g[$ids[3]]['delaiDepuisId'] === $ids[1] && $g[$ids[3]]['delaiDepuis'] === 1 && $g[$ids[1]]['delaiDepuisId'] === null);
$put([$g[$ids[1]], $g[$ids[2]], $g[$ids[0]], $g[$ids[3]]]);
$v('délai par l’id : [A,B,C,D] → [B,C,A,D] avec les objets du GET ⇒ D compte toujours depuis B (index 0)', http_response_code() === 200
    && (int) Db::row('SELECT delai_depuis FROM for_sf_etapes WHERE id = ?', [$ids[3]])['delai_depuis'] === 0 && $parId()[$ids[3]]['delaiDepuisId'] === $ids[1]);
$g = $parId();
$avantDd = Db::rows('SELECT id, position, delai_depuis FROM for_sf_etapes ORDER BY id');
$r = $put([$g[$ids[0]], $g[$ids[2]], $g[$ids[3]], $g[$ids[1]]]);
$v('délai par l’id : B placé après D ⇒ 422 delai_depuis, rien écrit', http_response_code() === 422 && ($r['error'] ?? '') === 'delai_depuis' && ($r['index'] ?? null) === 2
    && Db::rows('SELECT id, position, delai_depuis FROM for_sf_etapes ORDER BY id') === $avantDd, json_encode($r));
$r = $put([$g[$ids[1]], $g[$ids[2]], $g[$ids[0]], ['delaiDepuisId' => 999999] + $g[$ids[3]]]);
$v('délai par l’id : id absent de la liste ⇒ 422', http_response_code() === 422 && ($r['error'] ?? '') === 'delai_depuis');
$put([$g[$ids[0]], $g[$ids[1]], $g[$ids[2]], $g[$ids[3]]]);
$v('délai par l’id : ordre rétabli, D depuis B (index 1)', array_map('intval', array_column(SuiviFranchise\sf_etapes(), 'id')) === $ids
    && (int) Db::row('SELECT delai_depuis FROM for_sf_etapes WHERE id = ?', [$ids[3]])['delai_depuis'] === 1);
Db::exec("UPDATE for_sf_dossiers SET etape_idx = 2, etape_dates = '{\"0\":\"2027-01-05 09:00:00\",\"1\":\"2027-02-05 09:00:00\"}', jalons_etat = '{\"1\":{\"a\":{\"at\":\"2027-02-01\"}}}' WHERE id = $idKarim");
Db::exec("UPDATE for_sf_dossiers SET etape_idx = 0, etape_dates = '{}' WHERE id = $idNl");
Db::exec("UPDATE for_sf_dossiers SET etape_idx = 0, etape_dates = NULL, jalons_etat = NULL WHERE nom = 'Arrêté Test'");
SuiviFranchise\sf_fil('Karim Benali', 'note', 'N1', 'sur A', '', null, 'Test', 'note', [], '', 0);
SuiviFranchise\sf_fil('Karim Benali', 'note', 'N2', 'sur B', '', null, 'Test', 'note', [], '', 1);
SuiviFranchise\sf_fil('Karim Benali', 'note', 'N3', 'sans étape', '', null, 'Test', 'note', [], '', null);
$GLOBALS['JOURNAL'] = [];
$r = $put(array_map($corpsDe, array_slice(SuiviFranchise\sf_etapes(), 1)));
$k = SuiviFranchise\db()->query("SELECT etape_idx, etape_dates, jalons_etat FROM for_sf_dossiers WHERE id = $idKarim")->fetch();
$v('remap : index et clés suivent', http_response_code() === 200 && (int) $k['etape_idx'] === 1 && json_decode($k['etape_dates'], true) === ['0' => '2027-02-05 09:00:00']
    && array_keys(json_decode($k['jalons_etat'], true)) === [0], json_encode($k));
$v('remap : dossier sur l’étape supprimée ⇒ la suivante', (int) SuiviFranchise\db()->query("SELECT etape_idx FROM for_sf_dossiers WHERE id = $idNl")->fetchColumn() === 0);
$v('remap : l’étape retirée est désactivée, pas effacée, ses annexes gardées', $noms() === ['Formation', 'Journée Test & Examen', 'Ouverture'] && (int) Db::row('SELECT actif FROM for_sf_etapes WHERE id = ?', [$ids[0]])['actif'] === 0
    && (int) Db::row('SELECT COUNT(*) n FROM for_sf_etape_fichiers WHERE etape_id = ?', [$ids[0]])['n'] === 1 && count($r['etapes'] ?? []) === 3, json_encode($r['deplaces'] ?? null));
$v('remap : seuls les dossiers qui changent sont réécrits (Karim, Nele, Sophie ; l’arrêté sur l’étape 0, sans date, reste tel quel)', ($r['deplaces'] ?? null) === 3
    && Db::row("SELECT etape_dates FROM for_sf_dossiers WHERE nom = 'Arrêté Test'")['etape_dates'] === null);
$v('remap : delai_depuis suit (B : 1 ⇒ 0), délai gardé', (int) Db::row('SELECT delai_depuis FROM for_sf_etapes WHERE id = ?', [$ids[3]])['delai_depuis'] === 0 && SuiviFranchise\sf_etapes()[2]['delaiMin'] === 3);
$fl = array_column(Db::rows("SELECT objet, etape_idx FROM for_sf_fil WHERE dossier_id = $idKarim ORDER BY id"), 'etape_idx', 'objet');
$v('remap : le fil suit (A supprimée ⇒ NULL, B ⇒ 0, sans étape inchangé)', $fl['N1'] === null && (int) $fl['N2'] === 0 && $fl['N3'] === null, json_encode($fl));
$v('remap : audit sf_etapes', str_contains((string) (end($GLOBALS['JOURNAL'])[3] ?? ''), 'sf_etapes'));
// Une étape retirée garde sa ligne (actif = 0) et sa position : les noms et index d'étape des écrans Guides et Formation ne la lisent pas
// (A retirée : Nele sur B = index 0, Karim sur C = index 1 ; une lecture sans actif = 1 aurait dit « A » / « B »).
$gdR = sfRoute('GET', '/formation/suivi-franchise/guides');
$fsR = sfRoute('GET', '/formation/suivi-franchise/formation/suivi');
$nomsA = $noms();
$parNom = static fn (array $l): array => array_column(array_map(fn ($d) => ['nom' => $d['nom'], 'e' => [$d['etape'], $d['etapeNom']]], $l), 'e', 'nom');
$gdN = $parNom($gdR['dossiers'] ?? []); $fsN = $parNom($fsR['candidats'] ?? []);
$v('étape retirée : GET /guides — étapes et noms des dossiers lus parmi les actives', ($gdR['etapes'] ?? null) !== null
    && $gdR['etapes']['formation'] === 0 && $gdR['etapes']['examen'] === 1 && $gdR['etapes']['ouverture'] === 2
    && ($gdN['Karim Benali'] ?? null) === [1, $nomsA[1]] && ($gdN['Nele Peeters'] ?? null) === [0, $nomsA[0]], json_encode([$gdR['etapes'] ?? null, $gdN]));
$v('étape retirée : GET /formation/suivi — le nom de l’étape de chaque candidat lu parmi les actives', ($fsN['Karim Benali'] ?? null) === [1, $nomsA[1]]
    && ($fsN['Nele Peeters'] ?? null) === [0, $nomsA[0]] && $nomsA[1] === 'Journée Test & Examen', json_encode($fsN));
$v('étape retirée : sf_etapes_noms = sf_etapes', SuiviFranchise\sf_etapes_noms() === $nomsA);
// validation : 422, rien écrit
$avant = Db::rows('SELECT id, position, nom, actif FROM for_sf_etapes ORDER BY id');
$cur = array_map($corpsDe, SuiviFranchise\sf_etapes());
$refus = [
    'nom vide' => [[['nom' => '', 'jalons' => [], 'owners' => []]], 'nom'],
    '21 cases' => [[['nom' => 'X', 'jalons' => array_fill(0, 21, ['label' => 'L', 'type' => 'case', 'requis' => false]), 'owners' => []]], 'jalons'],
    'type inconnu' => [[['nom' => 'X', 'jalons' => [['label' => 'L', 'type' => 'fax', 'requis' => false]], 'owners' => []]], 'jalon'],
    'délai depuis une étape placée après' => [[['delaiDepuisId' => $cur[1]['id']] + $cur[0], $cur[1]], 'delai_depuis'],
    'delaiUnite inconnue' => [[['delaiMin' => 2, 'delaiUnite' => 'semaines'] + $cur[0]], 'delaiUnite'],
    'id inconnu' => [[['id' => 999999] + $cur[0]], 'id'],
    'id en double' => [[$cur[0], $cur[0]], 'id'],
    'liste vide' => [[], 'etapes'],
    'couleur illisible' => [[['couleur' => 'red;x'] + $cur[0]], 'couleur'],
    'qui pas une liste' => [[['owners' => 'Pierre'] + $cur[0]], 'owners'],
    'clé de case illisible' => [[['jalons' => [['k' => 'A b', 'label' => 'L', 'type' => 'case']]] + $cur[0]], 'jalon'],
];
foreach ($refus as $nomR => [$liste, $err]) {
    $r = $put($liste);
    $v("réglages : $nomR ⇒ 422 $err, rien écrit", http_response_code() === 422 && ($r['error'] ?? '') === $err && Db::rows('SELECT id, position, nom, actif FROM for_sf_etapes ORDER BY id') === $avant
        && count(SuiviFranchise\sf_etapes()) === 3, json_encode($r));
}
$v('réglages : le refus nomme l’étape', ($put([$cur[0], ['nom' => '  '] + $cur[1]])['index'] ?? null) === 1);
// déplacer + insérer : [C, B, Nouvelle, D] depuis [B, C, D] ; une case sans clé reçoit « j » + 6 caractères, une clé donnée reste
$cur = SuiviFranchise\sf_etapes();
$r = $put([$corpsDe($cur[1]), ['jalons' => [['k' => 'f', 'label' => 'Attestation', 'type' => 'remis', 'requis' => true], ['label' => 'Nouvelle case', 'type' => 'mail', 'requis' => false]]] + $corpsDe($cur[0]),
    ['nom' => 'Stage', 'couleur' => '#8D1D2C', 'jalons' => [], 'owners' => ['Nadia K.'], 'delaiMin' => 5, 'delaiUnite' => 'mois', 'delaiDepuisId' => -1, 'mailObjet' => 'Objet', 'mailCorps' => 'Corps', 'smsCorps' => 'SMS'],
    $corpsDe($cur[2])]);
$et = SuiviFranchise\sf_etapes();
$k = Db::row('SELECT etape_idx, etape_dates FROM for_sf_dossiers WHERE id = ?', [$idKarim]);
$v('réordonner : ordre, nouvelle étape et ses champs', array_column($et, 'nom') === ['Journée Test & Examen', 'Formation', 'Stage', 'Ouverture'] && $et[2]['owners'] === ['Nadia K.']
    && $et[2]['delaiMin'] === 5 && $et[2]['delaiUnite'] === 'mois' && $et[2]['delaiDepuis'] === -1 && $et[2]['mailObjet'] === 'Objet' && $et[2]['smsCorps'] === 'SMS' && $et[2]['couleur'] === '#8D1D2C', json_encode($et[2]));
$v('réordonner : Karim (C) passe à 0, la date de B à 1', (int) $k['etape_idx'] === 0 && json_decode($k['etape_dates'], true) === ['1' => '2027-02-05 09:00:00'], json_encode($k));
$jk = array_column($et[1]['jalons'], 'k');
$v('réordonner : clé gardée, clé neuve j + 6', $jk[0] === 'f' && preg_match('/^j[a-z0-9]{6}$/', (string) $jk[1]) === 1);
$put(array_map(fn ($e) => ['jalons' => null] + $corpsDe($e), $et));
$v('jalons null = cases gardées', array_column(SuiviFranchise\sf_etapes()[1]['jalons'], 'k') === $jk);
$v('réordonner : delai_depuis de D (B : 0 ⇒ 1) suit, clé absente = gardée', $et[3]['delaiDepuis'] === 1 && $et[3]['delaiMin'] === 3);
$v('réordonner : textes non envoyés = gardés', $et[0]['nom'] === 'Journée Test & Examen' && Db::row('SELECT mail_objet FROM for_sf_etapes WHERE id = ?', [$ids[2]])['mail_objet'] === 'Journée test');
// supprimer la dernière étape avec un dossier dessus ⇒ la dernière qui reste
Db::exec('UPDATE for_sf_dossiers SET etape_idx = 3 WHERE id = ?', [$idNl]);
$put(array_map($corpsDe, array_slice(SuiviFranchise\sf_etapes(), 0, 3)));
$v('remap : dernière étape supprimée ⇒ la nouvelle dernière', (int) Db::row('SELECT etape_idx FROM for_sf_dossiers WHERE id = ?', [$idNl])['etape_idx'] === 2);
// fonctions pures du remap
$v('sf_remap_index : suivante, dernière, -1 inchangé', SuiviFranchise\sf_remap_index(1, [0 => 0, 1 => null, 2 => null, 3 => 1], 2) === 1 && SuiviFranchise\sf_remap_index(2, [0 => 0, 1 => 1, 2 => null], 2) === 1
    && SuiviFranchise\sf_remap_index(-1, [0 => null], 1) === -1);
// annexes d'étape : dépôt (signature, langue, taille), changer la langue, lire, retirer
$etId0 = SuiviFranchise\sf_etapes()[0]['id'];
$tmp = tempnam(sys_get_temp_dir(), 'sfp');
$deposer = static function (string $contenu, string $nom, string $lang, ?int $taille = null) use ($tmp, $E, $etId0): ?array {
    file_put_contents($tmp, $contenu);
    $_FILES = ['fichier' => ['name' => $nom, 'tmp_name' => $tmp, 'size' => $taille ?? strlen($contenu), 'error' => UPLOAD_ERR_OK, 'type' => 'x']];
    $_POST = ['lang' => $lang]; http_response_code(200);
    $r = sfRoute('POST', "$E/$etId0/fichiers");
    $_FILES = []; $_POST = [];
    return $r;
};
$r = $deposer("%PDF-1.4 plan", 'Plan NL.pdf', 'nl');
$fid = (int) ($r['fichier']['id'] ?? 0);
$v('annexe : PDF déposé, langue nl', http_response_code() === 200 && $fid > 0 && $r['fichier'] === ['id' => $fid, 'nom' => 'Plan NL.pdf', 'lang' => 'nl', 'taille' => 13]
    && Db::row('SELECT mime, data, etape_id FROM for_sf_etape_fichiers WHERE id = ?', [$fid]) === ['mime' => 'application/pdf', 'data' => '%PDF-1.4 plan', 'etape_id' => $etId0], json_encode($r));
$r = $deposer("\x89PNG\r\n\x1a\nxx", 'logo.png', '');
$v('annexe : PNG toutes langues', ($r['fichier']['lang'] ?? 'x') === '' && Db::row('SELECT mime, lang FROM for_sf_etape_fichiers WHERE id = ?', [(int) $r['fichier']['id']]) === ['mime' => 'image/png', 'lang' => null]);
$r = $deposer("\xFF\xD8\xFFjpeg", 'photo.jpg', 'fr');
$v('annexe : JPEG', Db::row('SELECT mime FROM for_sf_etape_fichiers WHERE id = ?', [(int) ($r['fichier']['id'] ?? 0)])['mime'] === 'image/jpeg');
$n0 = (int) Db::row('SELECT COUNT(*) n FROM for_sf_etape_fichiers')['n'];
$r = $deposer('PK-pas-un-pdf', 'x.pdf', ''); $c = http_response_code();
$r2 = $deposer('%PDF-gros', 'gros.pdf', '', 8 * 1024 * 1024 + 1); $c2 = http_response_code();
$r3 = $deposer('%PDF-x', 'x.pdf', 'de'); $c3 = http_response_code();
$http0 = http_response_code(200); $_FILES = ['fichier' => ['name' => 'x.pdf', 'tmp_name' => $tmp, 'size' => 1, 'error' => UPLOAD_ERR_OK]]; $_POST = [];
$r4 = sfRoute('POST', "$E/999999/fichiers"); $c4 = http_response_code(); $_FILES = [];
$v('annexe : signature inconnue, > 8 Mo, langue inconnue ⇒ 422 ; étape inconnue ⇒ 404 ; rien écrit', $c === 422 && ($r['error'] ?? '') === 'type' && $c2 === 422 && ($r2['error'] ?? '') === 'taille'
    && $c3 === 422 && ($r3['error'] ?? '') === 'lang' && $c4 === 404 && (int) Db::row('SELECT COUNT(*) n FROM for_sf_etape_fichiers')['n'] === $n0, json_encode([$c, $c2, $c3, $c4]));
@unlink($tmp);
$GLOBALS['CORPS'] = ['lang' => 'en']; http_response_code(200); $GLOBALS['JOURNAL'] = []; $r = sfRoute('PUT', "$E/fichiers/$fid");
$v('annexe : langue changée, tracée avec qui', http_response_code() === 200 && $r['fichier'] === ['id' => $fid, 'nom' => 'Plan NL.pdf', 'lang' => 'en', 'taille' => 13]
    && Db::row('SELECT lang FROM for_sf_etape_fichiers WHERE id = ?', [$fid])['lang'] === 'en'
    && str_contains((string) (end($GLOBALS['JOURNAL'])[3] ?? ''), 'sf_etape_fichier_langue') && str_contains((string) (end($GLOBALS['JOURNAL'])[3] ?? ''), SuiviFranchise\sf_par()));
$GLOBALS['CORPS'] = ['lang' => 'xx']; sfRoute('PUT', "$E/fichiers/$fid");
$v('annexe : langue inconnue ⇒ 422', http_response_code() === 422 && Db::row('SELECT lang FROM for_sf_etape_fichiers WHERE id = ?', [$fid])['lang'] === 'en'); http_response_code(200);
$GLOBALS['CORPS'] = ['lang' => '']; sfRoute('PUT', "$E/fichiers/$fid");
$v('annexe : « toutes langues » = NULL', Db::row('SELECT lang FROM for_sf_etape_fichiers WHERE id = ?', [$fid])['lang'] === null);
$f = SuiviFranchise\sf_etape_fichier($fid, true);
$v('annexe : lue pour être servie (type, nom, contenu)', ($f['mime'] ?? '') === 'application/pdf' && ($f['nom'] ?? '') === 'Plan NL.pdf' && ($f['data'] ?? '') === '%PDF-1.4 plan');
$f = SuiviFranchise\sf_etape_fichier($fid);
$v('annexe : lue sans son contenu hors du service', !array_key_exists('data', $f ?? ['data' => 1]) && (int) $f['taille'] === 13);
http_response_code(200); $r = sfRoute('GET', "$E/fichiers/999999");
$v('annexe : lire une annexe inconnue ⇒ 404', http_response_code() === 404 && SuiviFranchise\sf_etape_fichier(999999) === null); http_response_code(200);
$r = sfRoute('DELETE', "$E/fichiers/$fid");
$v('annexe : retirée', http_response_code() === 200 && ($r['ok'] ?? false) === true && Db::row('SELECT COUNT(*) n FROM for_sf_etape_fichiers WHERE id = ?', [$fid])['n'] == 0);
sfRoute('DELETE', "$E/fichiers/$fid");
$v('annexe : retirer deux fois ⇒ 404', http_response_code() === 404); http_response_code(200);
// agenda : ouvertures du mois et points des countdowns (sans « Pas nécessaire »), reliés aux dossiers
$GLOBALS['CORPS'] = null;
Db::exec("UPDATE for_cdn_projets SET ouverture = '2027-02-11', archive = 0 WHERE prospect = 'Karim Benali'");
$prK = (int) Db::row("SELECT id FROM for_cdn_projets WHERE prospect = 'Karim Benali'")['id'];
$pts = Db::rows("SELECT id FROM for_cdn_points WHERE projet_id = ? AND type <> 'J' ORDER BY id LIMIT 3", [$prK]);
Db::exec("UPDATE for_cdn_points SET date = '2027-02-03', date_manuelle = 1, rec_j = NULL, statut = 'todo', titre = 'Point A' WHERE id = ?", [(int) $pts[0]['id']]);
Db::exec("UPDATE for_cdn_points SET date = '2027-02-04', date_manuelle = 1, rec_j = NULL, statut = 'na', titre = 'Point NA' WHERE id = ?", [(int) $pts[1]['id']]);
Db::exec("UPDATE for_cdn_points SET date = '2020-01-04', date_manuelle = 1, rec_j = NULL, statut = 'todo', titre = 'Point vieux' WHERE id = ?", [(int) $pts[2]['id']]);
Db::exec("INSERT INTO for_cdn_projets (prospect, nom, ouverture, archive) VALUES ('Archivé X', 'X', '2027-02-12', 1), ('Sans dossier', 'Y', '2027-02-13', 0)");
$r = sfRoute('GET', '/formation/suivi-franchise/agenda?mois=2027-02');
$v('agenda : l’ouverture du mois', in_array('Karim Benali', array_column($r['ouvertures'], 'nom'), true) && $r['mois'] === '2027-02'
    && ($r['ouvertures'][0] ?? null) === ['dossierId' => $idKarim, 'nom' => 'Karim Benali', 'ville' => 'Dour', 'date' => '2027-02-11'] && count($r['ouvertures']) === 1, json_encode($r['ouvertures']));
$pa = array_values(array_filter($r['points'], fn ($p) => $p['titre'] === 'Point A'))[0] ?? null;
$v('agenda : les points du mois, sans « Pas nécessaire », sans le jalon d’ouverture', $pa !== null && $pa['dossierId'] === $idKarim && $pa['nom'] === 'Karim Benali' && ($pa['ville'] ?? null) === 'Dour' && $pa['date'] === '2027-02-03'
    && $pa['statut'] === 'todo' && $pa['retard'] === false && !in_array('Point NA', array_column($r['points'], 'titre'), true) && !in_array('J', array_column($r['points'], 'type'), true)
    && array_filter($r['points'], fn ($p) => $p['date'] < '2027-02-01' || $p['date'] > '2027-02-28') === [], json_encode($pa));
$r = sfRoute('GET', '/formation/suivi-franchise/agenda?mois=2020-01');
$pv = array_values(array_filter($r['points'], fn ($p) => $p['titre'] === 'Point vieux'))[0] ?? null;
$v('agenda : un point passé non fait est en retard', $pv !== null && $pv['retard'] === true);
$r = sfRoute('GET', '/formation/suivi-franchise/agenda?mois=2027-13');
$v('agenda : mois invalide ⇒ le mois courant', $r['mois'] === (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m'));
Db::exec("DELETE FROM for_cdn_projets WHERE prospect IN ('Archivé X', 'Sans dossier')");
// reprise des annexes d'étape depuis le CRM (crm_stage_files)
$dossierUp = sys_get_temp_dir() . '/sf_up_' . getmypid(); @mkdir($dossierUp); file_put_contents("$dossierUp/plan.pdf", '%PDF-disque'); putenv("CRM_UPLOADS_DIR=$dossierUp");
Db::exec('DROP TABLE IF EXISTS crm_stages'); Db::exec('DROP TABLE IF EXISTS crm_stage_files');
Db::exec("CREATE TABLE crm_stages (id INT AUTO_INCREMENT PRIMARY KEY, position INT, name VARCHAR(160))");
Db::exec("CREATE TABLE crm_stage_files (id INT AUTO_INCREMENT PRIMARY KEY, stage_idx INT, name VARCHAR(200), file_path VARCHAR(255), mime VARCHAR(100), created_at DATETIME DEFAULT CURRENT_TIMESTAMP, data LONGBLOB NULL, lang CHAR(2) NULL)");
foreach (['Dossier reçu', 'Signature du contrat', 'Montage', 'Formation', 'Ouverture'] as $p => $n) { Db::exec('INSERT INTO crm_stages (position, name) VALUES (?, ?)', [$p, $n]); }
Db::exec("INSERT INTO crm_stage_files (stage_idx, name, file_path, mime, data, lang) VALUES
    (0, 'Avant', '', 'application/pdf', '%PDF-avant', NULL), (2, 'Guide', 'guide.pdf', 'application/pdf', '%PDF-guide', ''),
    (3, 'Plan NL', 'plan.pdf', 'application/pdf', NULL, 'nl'), (3, 'Absent', 'absent.pdf', 'application/pdf', NULL, NULL), (9, 'Hors', '', 'application/pdf', '%PDF-hors', NULL)");
// le type du CRM n'est pas repris : lu à la signature (une photo déclarée text/html), un autre contenu refusé
Db::exec('INSERT INTO crm_stage_files (stage_idx, name, file_path, mime, data, lang) VALUES (?,?,?,?,?,NULL), (?,?,?,?,?,NULL)',
    [2, 'Zip', '', 'application/pdf', "PK\x03\x04pas un pdf", 2, 'Photo', 'photo.jpg', 'text/html', "\xFF\xD8\xFFjpeg"]);
Db::exec('DELETE FROM for_sf_etape_fichiers'); Db::exec('UPDATE for_sf_etapes SET actif = 0');
foreach (['Montage', 'Formation', 'Ouverture'] as $p => $n) { Db::exec('INSERT INTO for_sf_etapes (position, nom) VALUES (?, ?)', [$p, $n]); }
$etR = SuiviFranchise\sf_etapes();
unset($GLOBALS['REGL']['sf.reprise_fichiers_2026_12']);
$sim = SuiviFranchise\sf_reprise_fichiers(false);
$v('reprise annexes, simulation : 3 copiées, absent, refusé et sans étape nommés, rien écrit', $sim['fichiers'] === 3 && $sim['absents'] === ['Absent'] && $sim['refuses'] === ['Zip'] && $sim['sansEtape'] === ['Hors'] && $sim['erreurs'] === []
    && (int) Db::row('SELECT COUNT(*) n FROM for_sf_etape_fichiers')['n'] === 0 && !isset($GLOBALS['REGL']['sf.reprise_fichiers_2026_12']), json_encode($sim));
$rf = SuiviFranchise\sf_reprise_fichiers(true);
$fs = Db::rows('SELECT etape_id, nom, mime, lang, data FROM for_sf_etape_fichiers ORDER BY id');
$v('reprise annexes (active, 1re fois) : contenu en base ou lu sur le disque, langue, étape par index, type lu à la signature', $rf['fichiers'] === 3 && count($fs) === 3
    && $fs[0] === ['etape_id' => $etR[0]['id'], 'nom' => 'Guide.pdf', 'mime' => 'application/pdf', 'lang' => null, 'data' => '%PDF-guide']
    && $fs[1] === ['etape_id' => $etR[0]['id'], 'nom' => 'Photo.jpg', 'mime' => 'image/jpeg', 'lang' => null, 'data' => "\xFF\xD8\xFFjpeg"]
    && $fs[2] === ['etape_id' => $etR[1]['id'], 'nom' => 'Plan NL.pdf', 'mime' => 'application/pdf', 'lang' => 'nl', 'data' => '%PDF-disque']
    && ($GLOBALS['REGL']['sf.reprise_fichiers_2026_12'] ?? '') !== '', json_encode($fs, JSON_INVALID_UTF8_SUBSTITUTE));
Db::exec("UPDATE crm_stage_files SET data = '%PDF-guide2' WHERE name = 'Guide'");
$rf = SuiviFranchise\sf_reprise_fichiers(true);
$v('reprise annexes (active) : rejouée = rien (drapeau)', $rf['deja'] === true && (int) Db::row('SELECT COUNT(*) n FROM for_sf_etape_fichiers')['n'] === 3
    && Db::row("SELECT data FROM for_sf_etape_fichiers WHERE nom = 'Guide.pdf'")['data'] === '%PDF-guide');
SuiviFranchise\setting_put('actif', '0');
$rf = SuiviFranchise\sf_reprise_fichiers(true);
$v('reprise annexes (éteint) : rafraîchie, rien ne double', $rf['deja'] === false && (int) Db::row('SELECT COUNT(*) n FROM for_sf_etape_fichiers')['n'] === 3
    && Db::row("SELECT data FROM for_sf_etape_fichiers WHERE nom = 'Guide.pdf'")['data'] === '%PDF-guide2');
// premier allumage passé (sf.allume_le), éteint : les annexes retouchées au cockpit ne sont plus remplacées
$GLOBALS['REGL']['sf.allume_le'] = '2026-12-20T10:00:00+01:00';
Db::exec("UPDATE for_sf_etape_fichiers SET data = '%PDF-cockpit' WHERE nom = 'Guide.pdf'");
Db::exec("UPDATE crm_stage_files SET data = '%PDF-guide3' WHERE name = 'Guide'");
$avantF = Db::rows('SELECT id, etape_id, nom, mime, lang, data FROM for_sf_etape_fichiers ORDER BY id');
$rf = SuiviFranchise\sf_reprise_fichiers(true);
$v('reprise annexes après un premier allumage (éteint) : rien remplacé, le bilan le dit', $rf['deja'] === true && ($rf['allume_le'] ?? null) === '2026-12-20T10:00:00+01:00'
    && Db::rows('SELECT id, etape_id, nom, mime, lang, data FROM for_sf_etape_fichiers ORDER BY id') === $avantF, json_encode($rf));
unset($GLOBALS['REGL']['sf.allume_le']);
Db::exec("UPDATE crm_stage_files SET data = '%PDF-guide2' WHERE name = 'Guide'");
Db::exec("UPDATE for_sf_etapes SET nom = 'Formation bis' WHERE nom = 'Formation' AND actif = 1");
$rf = SuiviFranchise\sf_reprise_fichiers(true);
$v('reprise annexes : étape de nom différent ⇒ nommée, rien rattaché à la mauvaise étape', in_array('Plan NL', $rf['sansEtape'], true) && (int) Db::row('SELECT COUNT(*) n FROM for_sf_etape_fichiers')['n'] === 2);
$GLOBALS['CORPS'] = ['ecrire' => false]; http_response_code(200);
$r = sfRoute('POST', '/formation/suivi-franchise/reprise');
$v('POST /reprise : le bilan des annexes sous « fichiers »', isset($r['fichiers']['fichiers'], $r['fichiers']['absents']) && array_key_exists('dossiers', $r), json_encode(array_keys($r ?? [])));
SuiviFranchise\setting_put('actif', '1');
Db::exec('DROP TABLE crm_stages'); Db::exec('DROP TABLE crm_stage_files'); @unlink("$dossierUp/plan.pdf"); @rmdir($dossierUp); putenv('CRM_UPLOADS_DIR');
Db::exec('DELETE FROM for_sf_etape_fichiers');

$GLOBALS['CORPS'] = null;
Db::exec('UPDATE for_sf_etapes SET jalons = NULL WHERE position = 1');
unset($GLOBALS['SF_CRM_FAUX']);
SuiviFranchise\setting_put('actif', '0');
foreach (['for_sf_fil', 'for_sf_dossiers', 'for_sf_etapes', 'for_cdn_points', 'for_cdn_projets'] as $t) { Db::exec("DELETE FROM $t"); }
unset($GLOBALS['CONSOLE']); $GLOBALS['ACCES_ID'] = null; http_response_code(200);

$nettoP();
$GLOBALS['CORPS'] = null;

// --- migration 008 : droit CREATE VIEW sondé, table vide recréée par le CRM, migration en attente --------------------------
$netto();
Db::exec("CREATE TABLE `$ancien` (id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(190) UNIQUE, pin CHAR(6) UNIQUE, ouverture DATE NULL)");
Db::exec("INSERT INTO `$ancien` (prospect, pin) VALUES ('A', '111111')");
// migration pas encore passée : rien du module ne crée de table for_*, les routes répondent 503
$v('attente : sf_migration_faite faux tant qu\'un ancien nom est une vraie table', SuiviFranchise\sf_migration_faite(true) === false);
$e = null; try { SuiviFranchise\sf_exiger_migration(); } catch (SuiviFranchise\SfMigration $x) { $e = $x; }
$v('attente : sf_exiger_migration lève SfMigration', $e !== null);
$st0 = SuiviFranchise\exm_stats();
$v('attente : exm_stats lit sans créer (statistiques vides, aucune table for_exam_*)', $st0['dossiers'] === 0 && $type('for_exam_passage') === '' && $type('for_exam_ouverture') === '');
$GLOBALS['ACCES_MODE'] = 'ouvert'; $GLOBALS['REGL']['sf.actif'] = '1'; $_COOKIE['sf_qui'] = SuiviFranchise\sf_jeton_faire('Pierre', '', time() + 600); http_response_code(200);
$rm = sfRoute('GET', '/formation/suivi-franchise/countdown');
$c1m = http_response_code(); http_response_code(200);
$GLOBALS['JETON_OK'] = true; $rm2 = sfRouteIntegration('GET', $I . '/42'); $c2m = http_response_code(); http_response_code(200);
$rmE = sfRouteIntegration('GET', '/formation/suivi-franchise/integration/etat'); $c4m = http_response_code(); http_response_code(200);
$v('attente : l’état d’intégration répond quand même (migration false)', $c4m === 200 && ($rmE['migration'] ?? null) === false && ($rmE['actif'] ?? null) === true, json_encode($rmE));
$rm3 = sfRoutePublique('GET', '/formation/suivi-franchise/formation-app/vue'); $c3m = http_response_code(); http_response_code(200);
$v('attente : session, intégration et publiques ⇒ 503 migration', $c1m === 503 && ($rm['error'] ?? '') === 'migration' && $c2m === 503 && ($rm2['error'] ?? '') === 'migration'
    && $c3m === 503 && ($rm3['error'] ?? '') === 'migration' && $type('for_cdn_projets') === '');
unset($GLOBALS['REGL']['sf.actif'], $_COOKIE['sf_qui']); $GLOBALS['ACCES_MODE'] = 'console';
$rp0 = sfRouteIntegration('POST', '/formation/suivi-franchise/integration/passe');
$v('attente : passe éteinte ⇒ actif false (pas d\'erreur pour le cron)', ($rp0['actif'] ?? null) === false && http_response_code() === 200);
// le droit CREATE VIEW manque : rien n'est renommé
$GLOBALS['SF_M008_SONDE'] = static fn (): ?string => 'CREATE VIEW command denied';
$e = null; try { ($m008['up'])(); } catch (Throwable $x) { $e = $x; }
unset($GLOBALS['SF_M008_SONDE']);
$v('m008 : sans CREATE VIEW ⇒ erreur claire, rien renommé', $e !== null && str_contains($e->getMessage(), 'CREATE VIEW') && $type($ancien) === 'BASE TABLE' && $type($nouveau) === ''
    && Db::row("SELECT COUNT(*) n FROM `$ancien`")['n'] == 1, $e ? $e->getMessage() : '');
// course : le CRM recrée une table VIDE à l'ancien nom entre le renommage et la vue
$GLOBALS['SF_M008_APRES'] = static function () use ($ancien): void { Db::exec("CREATE TABLE IF NOT EXISTS `$ancien` (id INT)"); };
$b = ($m008['up'])();
unset($GLOBALS['SF_M008_APRES']);
$v('m008 : table vide recréée ⇒ retirée, vue posée', $type($ancien) === 'VIEW' && $type($nouveau) === 'BASE TABLE' && $b['vides_retirees'] === [$ancien] && $b['vues'] === [$ancien]
    && Db::row("SELECT COUNT(*) n FROM `$ancien`")['n'] == 1, json_encode($b));
$v('attente : migration passée ⇒ sf_migration_faite vrai', SuiviFranchise\sf_migration_faite(true) === true);
// rejeu après une course : la vue a disparu, une table vide l'a remplacée
Db::exec("DROP VIEW `$ancien`"); Db::exec("CREATE TABLE `$ancien` (id INT)");
$v('attente : une table vide à l\'ancien nom ⇒ migration en attente', SuiviFranchise\sf_migration_faite(true) === false);
$b = ($m008['up'])();
$v('m008 : rejeu, table vide retirée avant tout, vue reposée', $type($ancien) === 'VIEW' && $b['vides_retirees'] === [$ancien] && $b['vues'] === [$ancien] && $b['renommees'] === []);
// une table AVEC des lignes à l'ancien nom : jamais effacée, la migration s'arrête et la nomme
Db::exec("DROP VIEW `$ancien`"); Db::exec("CREATE TABLE `$ancien` (id INT)"); Db::exec("INSERT INTO `$ancien` VALUES (1)");
$e = null; try { ($m008['up'])(); } catch (Throwable $x) { $e = $x; }
$v('m008 : table pleine à l\'ancien nom ⇒ arrêt, nommée, rien effacé', $e !== null && str_contains($e->getMessage(), $ancien) && $type($ancien) === 'BASE TABLE'
    && Db::row("SELECT COUNT(*) n FROM `$ancien`")['n'] == 1 && $type($nouveau) === 'BASE TABLE', $e ? $e->getMessage() : '');
// la même, recréée pendant la migration (entre renommage et vue) : arrêt, nommée
$netto();
Db::exec("CREATE TABLE `$ancien` (id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(190))");
$GLOBALS['SF_M008_APRES'] = static function () use ($ancien): void { Db::exec("CREATE TABLE `$ancien` (id INT)"); Db::exec("INSERT INTO `$ancien` VALUES (7)"); };
$e = null; try { ($m008['up'])(); } catch (Throwable $x) { $e = $x; }
unset($GLOBALS['SF_M008_APRES']);
$v('m008 : table pleine recréée pendant la migration ⇒ arrêt, nommée, rien effacé', $e !== null && str_contains($e->getMessage(), $ancien) && Db::row("SELECT COUNT(*) n FROM `$ancien`")['n'] == 1);
$netto();
SuiviFranchise\sf_migration_faite(true);

// --- Plan 3, Task 3 — l'adresse et le protocole du client derrière le relais du CRM ---------------------------------------
// Le relais du CRM appelle le cockpit par la boucle locale, avec le jeton de service et X-Forwarded-For / -Proto. Ces
// en-têtes ne sont crus qu'à ces deux conditions ; envoyés directement par n'importe qui, ils sont ignorés.
/** Pose $_SERVER (et le jeton de service réel : JETON_OK retiré), appelle $f, restaure. */
$avecServeur = static function (array $server, callable $f): mixed {
    $avant = $_SERVER; $jetonAvant = $GLOBALS['JETON_OK'] ?? null; $avaitJeton = array_key_exists('JETON_OK', $GLOBALS);
    $clesAvant = $GLOBALS['CLES']['erp_jeton_service'] ?? null;
    unset($GLOBALS['JETON_OK']); $GLOBALS['CLES']['erp_jeton_service'] = 'jeton-relais';
    foreach (['REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_SERVICE_TOKEN', 'HTTPS'] as $k) { unset($_SERVER[$k]); }
    $_SERVER = $server + $_SERVER;
    try { return $f(); } finally {
        $_SERVER = $avant;
        if ($avaitJeton) { $GLOBALS['JETON_OK'] = $jetonAvant; }
        if ($clesAvant === null) { unset($GLOBALS['CLES']['erp_jeton_service']); } else { $GLOBALS['CLES']['erp_jeton_service'] = $clesAvant; }
    }
};
$sf_ip_avec = static fn (array $server): string => $avecServeur($server, static fn (): string => SuiviFranchise\sf_ip_client());
$sf_https_avec = static fn (array $server): bool => $avecServeur($server, static fn (): bool => SuiviFranchise\sf_https());
$jeton = 'jeton-relais';
$v('IP directe', $sf_ip_avec(['REMOTE_ADDR' => '203.0.113.5']) === '203.0.113.5');
$v('XFF forgé depuis Internet ignoré', $sf_ip_avec(['REMOTE_ADDR' => '203.0.113.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9']) === '203.0.113.5');
$v('XFF forgé depuis Internet, même avec le jeton, ignoré', $sf_ip_avec(['REMOTE_ADDR' => '203.0.113.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9', 'HTTP_X_SERVICE_TOKEN' => $jeton]) === '203.0.113.5');
$v('XFF en boucle locale sans jeton ignoré', $sf_ip_avec(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9']) === '127.0.0.1');
$v('XFF en boucle locale avec un faux jeton ignoré', $sf_ip_avec(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9', 'HTTP_X_SERVICE_TOKEN' => 'faux']) === '127.0.0.1');
$v('XFF du relais (boucle locale + jeton) retenu', $sf_ip_avec(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9, 10.0.0.1', 'HTTP_X_SERVICE_TOKEN' => $jeton]) === '198.51.100.9');
$v('XFF du relais par ::1 retenu (IPv6)', $sf_ip_avec(['REMOTE_ADDR' => '::1', 'HTTP_X_FORWARDED_FOR' => '2001:db8::7', 'HTTP_X_SERVICE_TOKEN' => $jeton]) === '2001:db8::7');
$v('XFF illisible : REMOTE_ADDR', $sf_ip_avec(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => 'n-importe', 'HTTP_X_SERVICE_TOKEN' => $jeton]) === '127.0.0.1');
$v('XFF vide : REMOTE_ADDR', $sf_ip_avec(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '', 'HTTP_X_SERVICE_TOKEN' => $jeton]) === '127.0.0.1');
$v('sans REMOTE_ADDR : chaîne vide', $sf_ip_avec([]) === '');
$v('https : HTTPS du serveur', $sf_https_avec(['REMOTE_ADDR' => '203.0.113.5', 'HTTPS' => 'on']) === true);
$v('https : HTTPS=off', $sf_https_avec(['REMOTE_ADDR' => '203.0.113.5', 'HTTPS' => 'off']) === false);
$v('https : X-Forwarded-Proto forgé depuis Internet ignoré', $sf_https_avec(['REMOTE_ADDR' => '203.0.113.5', 'HTTP_X_FORWARDED_PROTO' => 'https']) === false);
$v('https : X-Forwarded-Proto en boucle locale sans jeton ignoré', $sf_https_avec(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'https']) === false);
$v('https : X-Forwarded-Proto du relais retenu', $sf_https_avec(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'HTTPS', 'HTTP_X_SERVICE_TOKEN' => $jeton]) === true);
$v('https : X-Forwarded-Proto http du relais', $sf_https_avec(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'http', 'HTTP_X_SERVICE_TOKEN' => $jeton]) === false);

// --- Plan 3, Task 2 — les adresses des API des deux applications, par le VRAI routeur (shared/public/router.php) ----------
// /suivi-franchise/api/app/… et /suivi-franchise/api/formation-app/… : un serveur PHP (php -S) sur le routeur et l'API du
// cockpit, branché sur la base de TEST (SF_TEST_DSN). Sa première requête y installe le cockpit ; le test y sème sf.actif
// et un countdown (son PIN, par cdn_projet_creer), puis retire ce qu'il a créé : les lignes du countdown, les essais de PIN
// de ses connexions, et les tables apparues pendant la section (l'installation du cockpit).
$dsnTest = (string) getenv('SF_TEST_DSN');
$partDsn = static function (string $cle) use ($dsnTest): string { return preg_match('/(?:^mysql:|;)' . $cle . '=([^;]*)/', $dsnTest, $mm) ? $mm[1] : ''; };
$envTest = ['COCKPIT_DB_HOST' => $partDsn('host') ?: 'localhost', 'COCKPIT_DB_PORT' => $partDsn('port') ?: '3306', 'COCKPIT_DB_NAME' => $partDsn('dbname'),
    'COCKPIT_DB_USER' => (string) getenv('SF_TEST_USER'), 'COCKPIT_DB_PASSWORD' => (string) getenv('SF_TEST_PASS')];
$tablesDe = static fn (): array => array_column(Db::rows('SELECT table_name n, table_type y FROM information_schema.tables WHERE table_schema = DATABASE()'), 'y', 'n');
$tablesAvant = $tablesDe();
$projetR = 0; $essaisAvant = []; $srvR = null; $nettoyeR = false; $jetonPose = false;
$ipLocal = hash('sha256', 'cdn-ip:127.0.0.1');   // l'adresse que le serveur du test voit (cdn_pin_connexion)
$ipsRelais = [hash('sha256', 'cdn-ip:198.51.100.9'), hash('sha256', 'cdn-ip:198.51.100.10')];   // les clients « derrière le relais »
/** Retire un countdown du test et ses lignes. */
$retirerProjet = static function (int $id) use ($tablesDe): void {
    $existe = $tablesDe();
    foreach (['for_cdn_acces', 'for_cdn_events', 'for_cdn_push', 'for_cdn_notifs', 'for_cdn_points'] as $t) {
        if (isset($existe[$t])) { Db::exec("DELETE FROM `$t` WHERE projet_id = ?", [$id]); }
    }
    if (isset($existe['for_cdn_projets'])) { Db::exec('DELETE FROM for_cdn_projets WHERE id = ?', [$id]); }
};
$nettoyerR = static function () use (&$srvR, &$projetR, &$essaisAvant, &$nettoyeR, &$jetonPose, $tablesAvant, $tablesDe, $ipLocal, $ipsRelais, $retirerProjet): void {
    if ($nettoyeR) { return; }
    $nettoyeR = true;
    if (is_resource($srvR)) { proc_terminate($srvR); proc_close($srvR); }
    if ($projetR > 0) { $retirerProjet($projetR); }
    $existe = $tablesDe();
    if (isset($existe['for_cdn_pin_essais'])) {   // les essais de PIN des connexions du test (absents avant elles)
        foreach (Db::rows('SELECT id FROM for_cdn_pin_essais WHERE ip_hash IN (?, ?, ?)', [$ipLocal, ...$ipsRelais]) as $e) {
            if (!isset($essaisAvant[(int) $e['id']])) { Db::exec('DELETE FROM for_cdn_pin_essais WHERE id = ?', [(int) $e['id']]); }
        }
    }
    if ($jetonPose && isset($existe['erp_cles']) && isset($tablesAvant['erp_cles'])) { Db::exec("DELETE FROM erp_cles WHERE cle = 'erp_jeton_service'"); }
    // Les tables apparues pendant la section (l'installation du cockpit) : vues d'abord, puis tables.
    Db::exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ([['VIEW', 'VIEW'], ['BASE TABLE', 'TABLE']] as [$genre, $mot]) {
        foreach ($existe as $t => $y) { if ($y === $genre && !isset($tablesAvant[$t])) { Db::exec("DROP $mot IF EXISTS `$t`"); } }
    }
    Db::exec('SET FOREIGN_KEY_CHECKS = 1');
};
register_shutdown_function($nettoyerR);   // une erreur fatale de la section ne laisse ni serveur ni countdown
// Un port libre : réservé par le système, relâché, repris par le serveur.
$sockR = stream_socket_server('tcp://127.0.0.1:0');
$portR = (int) substr((string) strrchr((string) stream_socket_get_name($sockR, false), ':'), 1);
fclose($sockR);
$srvR = proc_open([PHP_BINARY, '-S', "127.0.0.1:$portR", '-t', 'shared/public', 'shared/public/router.php'],
    [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pr, dirname(__DIR__, 2), array_merge(getenv(), $envTest));
$enLigne = false;
for ($i = 0; $i < 100 && is_resource($srvR); $i++) { $sk = @fsockopen('127.0.0.1', $portR); if ($sk !== false) { fclose($sk); $enLigne = true; break; } usleep(100000); }
/** Un appel au serveur : [code, en-têtes, corps]. */
$appel = static function (string $methode, string $uri, ?array $corps = null, string $entetes = '') use ($portR): array {
    $ctx = stream_context_create(['http' => ['method' => $methode, 'ignore_errors' => true, 'timeout' => 120, 'follow_location' => 0,
        'header' => "Content-Type: application/json\r\n" . $entetes, 'content' => $corps === null ? '' : json_encode($corps)]]);
    $b = @file_get_contents("http://127.0.0.1:$portR$uri", false, $ctx);
    $h = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
    return [preg_match('#^HTTP/\S+ (\d{3})#', (string) ($h[0] ?? ''), $mm) ? (int) $mm[1] : 0, $h, (string) $b];
};
$code = static fn (string $methode, string $uri): int => $appel($methode, $uri)[0];
$setCookie = static function (string $methode, string $uri, array $corps) use ($appel): string {
    foreach ($appel($methode, $uri, $corps)[1] as $l) { if (stripos($l, 'Set-Cookie:') === 0) { return trim(substr($l, 11)); } }
    return '';
};
$v('adresses des applications : le serveur PHP du test démarre (routeur du cockpit, base de test)', $enLigne, "port $portR");
// L'installation du cockpit dans la base de test (première requête, comme banc.php) : une réponse JSON.
$inst = $enLigne ? $appel('GET', '/api/cockpit/acces/moi') : [0, [], ''];
$installe = is_array(json_decode(trim($inst[2]), true)) && isset($tablesDe()['ceo_app_setting']);
$v('adresses des applications : le cockpit s’installe dans la base de test', $installe, mb_substr($inst[2], 0, 200));
if ($installe) {
    $poserActif = static function (string $brut): void {
        Db::exec("INSERT INTO ceo_app_setting (`key`, value) VALUES ('sf.actif', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", [$brut]);
    };
    $v('adresses des applications : migration 008 passée dans la base de test', SuiviFranchise\sf_migration_faite(true));
    // Les tables du suivi : créées par le serveur à sa première route publique (sf_schemas ; dans ce processus, les
    // schémas sont déjà marqués faits par les sections précédentes).
    $poserActif('"1"');
    $appel('GET', '/suivi-franchise/api/app/projet');
    foreach (Db::rows('SELECT id FROM for_cdn_projets WHERE prospect = ?', ['Test routeur']) as $vieux) { $retirerProjet((int) $vieux['id']); }   // reste d'une exécution interrompue
    do { $pinVoulu = sprintf('%06d', random_int(100000, 999999)); } while (Db::row('SELECT 1 x FROM for_cdn_projets WHERE pin = ?', [$pinVoulu]) !== null);
    $crR = SuiviFranchise\cdn_projet_creer('Test routeur', 'Test', ['pin' => $pinVoulu]);
    $projetR = (int) ($crR['id'] ?? 0);
    $pinBanc = (string) (Db::row('SELECT pin FROM for_cdn_projets WHERE id = ?', [$projetR])['pin'] ?? '');
    $essaisAvant = array_fill_keys(array_map('intval', array_column(Db::rows('SELECT id FROM for_cdn_pin_essais'), 'id')), true);
    $v('adresses des applications : countdown semé avec son PIN', $projetR > 0 && $pinBanc === $pinVoulu, json_encode($crR));

    $poserActif('"0"');
    $cD = $code('GET', '/api/cockpit/acces/moi');
    $v('témoin : /api/cockpit/acces/moi répond 200 en direct', $cD === 200, (string) $cD);
    // Module éteint : 503 {"error":"suivi_franchise_eteint"}, jamais 401 (l'application efface son jeton à la moindre 401),
    // par l'adresse des applications comme par celle que vise le relais du CRM (/api/cockpit/formation/suivi-franchise/…).
    $eteint = static function (string $methode, string $uri) use ($appel): string {
        [$c, , $b] = $appel($methode, $uri, $methode === 'POST' ? ['pin' => '000000'] : null);
        return $c . ' ' . (string) (json_decode($b, true)['error'] ?? '');
    };
    foreach (['GET /suivi-franchise/api/app/projet', 'POST /suivi-franchise/api/app/connexion', 'GET /suivi-franchise/api/formation-app/vue?t=x',
              'GET /api/cockpit/formation/suivi-franchise/app/projet', 'POST /api/cockpit/formation/suivi-franchise/app/connexion',
              'GET /api/cockpit/formation/suivi-franchise/formation-app/vue?t=x', 'GET /api/cockpit/formation/suivi-franchise/app/notif'] as $req) {
        [$m, $u] = explode(' ', $req, 2);
        $rep = $eteint($m, $u);
        $v("éteint : $req → 503 suivi_franchise_eteint (pas 401)", $rep === '503 suivi_franchise_eteint', $rep);
    }
    $poserActif('"1"');
    $c1 = $code('GET', '/suivi-franchise/api/app/projet');
    $v('app sans session : 401', $c1 === 401, (string) $c1);
    $c2 = $code('GET', '/suivi-franchise/api/formation-app/vue?t=x');
    $v('formation-app sans jeton : 4xx JSON', in_array($c2, [400, 401, 403, 404], true), (string) $c2);
    $sc = $setCookie('POST', '/suivi-franchise/api/app/connexion', ['pin' => $pinBanc]);
    $v('connexion par PIN : cookie au chemin des applications', str_contains($sc, 'path=/suivi-franchise/api/app/'), $sc === '' ? '(aucun Set-Cookie)' : (explode(';', $sc)[1] ?? ''));
    // Limite des essais de PIN derrière le relais du CRM (boucle locale + jeton de service + X-Forwarded-For) : par client.
    $jetonRelais = (string) (Db::row("SELECT valeur FROM erp_cles WHERE cle = 'erp_jeton_service'")['valeur'] ?? '');
    if ($jetonRelais === '') {
        Db::exec("CREATE TABLE IF NOT EXISTS erp_cles (cle VARCHAR(80) NOT NULL PRIMARY KEY, valeur MEDIUMTEXT NULL, secret TINYINT(1) NOT NULL DEFAULT 1,"
            . " indice VARCHAR(12) NULL, portail VARCHAR(20) NOT NULL DEFAULT 'commun', integration VARCHAR(60) NULL, maj_le DATETIME NOT NULL,"
            . ' maj_par VARCHAR(160) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $jetonRelais = 'jeton-relais-' . bin2hex(random_bytes(6));
        Db::exec("INSERT INTO erp_cles (cle, valeur, secret, portail, maj_le) VALUES ('erp_jeton_service', ?, 1, 'commun', NOW())", [$jetonRelais]);
        $jetonPose = true;
    }
    $parRelais = static fn (string $ip): string => "X-Forwarded-For: $ip, 10.0.0.1\r\nX-Service-Token: $jetonRelais\r\n";
    $pinFaux = '000000';   // jamais tiré (cdn_pin_neuf écarte les chiffres répétés)
    $codes9 = [];
    for ($i = 0; $i < 5; $i++) { $codes9[] = $appel('POST', '/suivi-franchise/api/app/connexion', ['pin' => $pinFaux], $parRelais('198.51.100.9'))[0]; }
    $v('relais : 5 PIN faux de 198.51.100.9 → 401 chacun', $codes9 === [401, 401, 401, 401, 401], json_encode($codes9));
    $c6e = $appel('POST', '/suivi-franchise/api/app/connexion', ['pin' => $pinFaux], $parRelais('198.51.100.9'))[0];
    $v('relais : le 6e essai de 198.51.100.9 → 429', $c6e === 429, (string) $c6e);
    $c10 = $appel('POST', '/suivi-franchise/api/app/connexion', ['pin' => $pinFaux], $parRelais('198.51.100.10'))[0];
    $v('relais : 198.51.100.10 n’est pas bloqué par 198.51.100.9 (401, pas 429)', $c10 === 401, (string) $c10);
    $n9 = (int) Db::row('SELECT COUNT(*) n FROM for_cdn_pin_essais WHERE ip_hash = ?', [$ipsRelais[0]])['n'];
    $v('relais : les essais sont comptés à l’adresse du client', $n9 === 5, (string) $n9);
    $nLocal = static fn (): int => (int) Db::row('SELECT COUNT(*) n FROM for_cdn_pin_essais WHERE ip_hash = ?', [$ipLocal])['n'];
    $avantForge = $nLocal();
    $cF = $appel('POST', '/suivi-franchise/api/app/connexion', ['pin' => $pinFaux], "X-Forwarded-For: 198.51.100.10\r\nX-Service-Token: faux\r\n")[0];
    $v('XFF sans le bon jeton : compté à l’adresse vue (127.0.0.1), pas au client annoncé', $cF === 401 && $nLocal() === $avantForge + 1
        && (int) Db::row('SELECT COUNT(*) n FROM for_cdn_pin_essais WHERE ip_hash = ?', [$ipsRelais[1]])['n'] === 1, (string) $cF);
    // Par l'adresse du relais, module allumé : une route que l'application n'a pas est un 404 JSON, jamais le contrôle de
    // session du cockpit (401 auth).
    foreach (['/api/cockpit/formation/suivi-franchise/app',
              '/api/cockpit/formation/suivi-franchise/formation-app', '/api/cockpit/formation/suivi-franchise/%61pp/projet',
              '/api/cockpit/formation/suivi-franchise//app/projet'] as $u) {
        $cR = $code('GET', $u);
        $v("relais, allumé : GET $u → 404 (pas 401)", $cR === 404, (string) $cR);
    }
    // Sans session, l'application elle-même répond (son refus), jamais le contrôle de session du cockpit (« identite »).
    foreach (['/api/cockpit/formation/suivi-franchise/app/projet', '/api/cockpit/formation/suivi-franchise/app/inconnue'] as $u) {
        [$cRp, , $bRp] = $appel('GET', $u);
        $eRp = (string) (json_decode($bRp, true)['error'] ?? '');
        $v("relais, allumé : GET $u sans session → refus de l’application, pas du cockpit", $cRp === 401 && $eRp !== '' && !in_array($eRp, ['identite', 'auth'], true), "$cRp $eRp");
    }
    $c3 = $code('GET', '/suivi-franchise/api/autre');
    $v('une autre adresse sous /suivi-franchise/api/ reste 404', $c3 === 404, (string) $c3);
    $c4 = $code('GET', '/suivi-franchise/api/app');
    $v('/suivi-franchise/api/app seul : 404 (aucune autre route du cockpit par cette adresse)', $c4 === 404, (string) $c4);
    // Apache sert le chemin DÉCODÉ, barres obliques fusionnées : par un « a » encodé ou une barre doublée, la route du
    // cockpit /acces/moi (le témoin, 200 en direct) n'est pas atteinte ; la réponse est celle de l'adresse de l'application
    // écrite simplement (son contrôle de session : 401).
    $cRef = $code('GET', '/suivi-franchise/api/app/x/api/cockpit/acces/moi');
    $c5 = $code('GET', '/suivi-franchise/api/%61pp/x/api/cockpit/acces/moi');
    $v('/suivi-franchise/api/%61pp/x/api/cockpit/<route> : traitée comme l’application, pas la route du cockpit', $c5 === $cRef && $cRef === 401, "$c5 / $cRef");
    $c6 = $code('GET', '/suivi-franchise/api//app/x/api/cockpit/acces/moi');
    $v('/suivi-franchise/api//app/x/api/cockpit/<route> : traitée comme l’application, pas la route du cockpit', $c6 === $cRef && $cRef === 401, "$c6 / $cRef");
}
$nettoyerR();
$tablesApres = $tablesDe(); ksort($tablesApres); ksort($tablesAvant);
$v('adresses des applications : la base de test rendue comme avant la section', $tablesApres === $tablesAvant,
    json_encode(array_keys(array_diff_key($tablesApres, $tablesAvant))));

echo "\n$ok ok, $ko KO\n";
exit($ko === 0 ? 0 : 1);
