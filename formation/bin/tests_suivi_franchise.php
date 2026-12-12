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
function journalAdd(string $a, string $k, ?string $p, string $m, ?string $ts = null): void { $GLOBALS['JOURNAL'][] = [$a, $k, $p, $m]; }
function body(): array { return ['x' => 1]; }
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
function rapPdfRendu(string $html, array $meta = []): ?string { $GLOBALS['PDF_HTML'] = $html; return $GLOBALS['PDF_REP']; }
final class Anthropic
{
    public static function configured(): bool { return true; }
    public static function json(string $s, string $t, array $schema, int $max = 4000, ?string $m = null, int $d = 90): array
    { $GLOBALS['IA_IN'] = json_decode($t, true); return ['json' => $GLOBALS['IA_REP'], 'erreur' => null, 'modele' => 'x', 'usage' => null]; }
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
$tables = ['for_sf_dossiers', 'for_sf_fil', 'for_sf_etapes', 'for_fmt_designations', 'for_sf_traductions'];
$remise = function () use ($tables): void { foreach ($tables as $t) { Db::exec("DROP TABLE IF EXISTS $t"); } };
$vider = function () use ($tables): void { foreach ($tables as $t) { Db::exec("TRUNCATE TABLE $t"); } };

// --- schéma -------------------------------------------------------------------------------------------------------
$remise();
ensureSuiviFranchise(); ensureSuiviFranchise();
$presentes = array_column(Db::rows("SELECT table_name n FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'for\\_%'"), 'n');
foreach ($tables as $t) { $v("table $t créée", in_array($t, $presentes, true)); }
$cols = array_column(Db::rows("SELECT column_name c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'for_sf_dossiers'"), 'c');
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

echo "\n$ok ok, $ko KO\n";
exit($ko === 0 ? 0 : 1);
