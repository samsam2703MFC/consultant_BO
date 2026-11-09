<?php
/**
 * Réponses des agences : où sont-elles ? — LECTURE SEULE, que des NOMBRES (aucune adresse, aucun nom,
 * aucun objet). Charge l'API du CRM déployée en bibliothèque (CRM_CLI_LIB=1).
 *  1. La relève IMAP : réglée ? dernière relève automatique ?
 *  2. La boîte (ouverte en lecture seule) : par dossier, les e-mails des 30 derniers jours venus d'une agence
 *     connue (adresse d'un contact ou domaine d'agence), et dans INBOX ceux que le CRM n'a JAMAIS relevés.
 *  3. La base : les e-mails reçus d'agences — visibles, masqués (accusé de lecture), rattachés à un candidat,
 *     comptés dans « Retours agences ».
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
require_once "$api/lib/agences.php";
require_once "$api/lib/expansion_retours.php";

$pdo = db();
// adresses et domaines des agences
$adr = [];
$dom = [];
foreach ($pdo->query("SELECT LOWER(TRIM(email)) e FROM crm_agence_contacts WHERE email IS NOT NULL AND email <> '' UNION SELECT LOWER(TRIM(email)) FROM crm_agences WHERE email IS NOT NULL AND email <> ''")->fetchAll(PDO::FETCH_COLUMN) as $e) {
    $adr[(string) $e] = true;
    $d = substr(strrchr((string) $e, '@') ?: '', 1);
    if ($d !== '' && !in_array($d, AG_DOMAINES_PUBLICS, true)) $dom[$d] = true;
}
foreach ($pdo->query("SELECT LOWER(TRIM(domaine)) FROM crm_agences WHERE domaine IS NOT NULL AND domaine <> ''")->fetchAll(PDO::FETCH_COLUMN) as $d)
    if (!in_array((string) $d, AG_DOMAINES_PUBLICS, true)) $dom[(string) $d] = true;
$estAgence = function (string $a) use ($adr, $dom): bool {
    $a = strtolower(trim($a));
    if ($a === '') return false;
    return isset($adr[$a]) || isset($dom[substr(strrchr($a, '@') ?: '', 1)]);
};
echo '  Agences : adresses connues=' . count($adr) . ' · domaines d\'agence=' . count($dom) . "\n";

// Envois
$n = fn (string $q) => (int) $pdo->query($q)->fetchColumn();
try { echo '  Envois suivis (crm_agence_suivi) : ' . $n('SELECT COUNT(*) FROM crm_agence_suivi') . ' · premier ' . ($pdo->query('SELECT MIN(envoye_le) FROM crm_agence_suivi')->fetchColumn() ?: '-') . ' · dernier ' . ($pdo->query('SELECT MAX(envoye_le) FROM crm_agence_suivi')->fetchColumn() ?: '-') . "\n"; } catch (Throwable $e) { echo "  crm_agence_suivi : absente\n"; }
try { echo '  Envois de l\'assistant expansion : ' . $n("SELECT COUNT(*) FROM crm_expansion_agences WHERE statut = 'envoye'") . "\n"; } catch (Throwable $e) { echo "  crm_expansion_agences : absente\n"; }
echo '  E-mails sortants étiquetés Agence : ' . $n("SELECT COUNT(*) FROM crm_messages WHERE direction = 'sortant' AND channel = 'email' AND tags LIKE 'Agence,%'") . "\n";
$deEnvoi = strtolower((string) setting('smtp_from'));
echo '  Adresse d\'envoi = utilisateur IMAP : ' . ($deEnvoi !== '' && $deEnvoi === strtolower((string) (setting('imap_user') ?: setting('smtp_user'))) ? 'oui' : 'NON (les réponses vont à l\'adresse d\'envoi)') . "\n";

// 1. Relève
echo "\n  — Relève IMAP —\n";
echo '  imap_enabled=' . (setting('imap_enabled') === '1' ? 'oui' : 'NON') . ' · extension imap dans PHP=' . (function_exists('imap_open') ? 'oui' : 'NON') . ' · configurée=' . (imap_configured() ? 'oui' : 'NON') . "\n";
echo '  Dernier passage du cron : ' . (setting('cron_last_run') ?: 'jamais') . "\n";
echo '  Dernier e-mail entrant relevé (base) : ' . ($pdo->query("SELECT MAX(created_at) FROM crm_messages WHERE direction = 'entrant' AND channel = 'email' AND ext_uid IS NOT NULL")->fetchColumn() ?: '-') . "\n";
echo '  E-mails entrants relevés sur 30 jours (base) : ' . $n("SELECT COUNT(*) FROM crm_messages WHERE direction = 'entrant' AND channel = 'email' AND ext_uid IS NOT NULL AND created_at > NOW() - INTERVAL 30 DAY") . "\n";

// 2. La boîte
$c = imap_cfg();
if ($c && function_exists('imap_open')) {
    $base = sprintf('{%s:%d/imap/ssl/novalidate-cert}', $c['host'], $c['port']);
    $imap = @imap_open($base . 'INBOX', $c['user'], $c['pass'], OP_READONLY, 1);
    if (!$imap) { echo '  Connexion IMAP impossible : ' . mb_substr((string) imap_last_error(), 0, 120) . "\n"; }
    else {
        $seen = [];
        foreach ($pdo->query('SELECT ext_uid FROM crm_messages WHERE ext_uid IS NOT NULL') as $r) $seen[(string) $r['ext_uid']] = true;
        $since = 'SINCE "' . date('d-M-Y', time() - 30 * 86400) . '"';
        $dossiers = imap_list($imap, $base, '*') ?: [];
        echo '  Dossiers de la boîte : ' . count($dossiers) . "\n";
        foreach ($dossiers as $f) {
            $nomDossier = imap_utf7_decode(substr($f, strlen($base))) ?: substr($f, strlen($base));
            if (!@imap_reopen($imap, $f, OP_READONLY)) continue;
            $ids = imap_search($imap, $since, SE_UID) ?: [];
            $ag = 0; $agManq = 0; $manq = 0; $mdnHdr = 0; $mdnVrai = 0;
            foreach ($ids as $uid) {
                $h = (string) imap_fetchheader($imap, $uid, FT_UID);
                $p = imap_rfc822_parse_headers($h);
                $from = !empty($p->from[0]) ? strtolower(($p->from[0]->mailbox ?? '') . '@' . ($p->from[0]->host ?? '')) : '';
                $connu = isset($seen[$c['host'] . ':' . $c['user'] . ':' . $uid]);
                if (!$connu && $nomDossier === 'INBOX') $manq++;
                if (!$estAgence($from)) continue;
                $ag++;
                if (!$connu) $agManq++;
                if (stripos($h, 'disposition-notification') !== false) $mdnHdr++;
                if (preg_match('/report-type\s*=\s*"?disposition-notification/i', $h)) $mdnVrai++;
            }
            echo sprintf("    %-28s 30 j=%-5d dont agences=%-4d", mb_substr($nomDossier, 0, 28), count($ids), $ag)
                . ($nomDossier === 'INBOX' ? sprintf(' · jamais relevés=%d (dont agences=%d) · 40 relevés au plus par passage', $manq, $agManq) : '')
                . ($ag ? sprintf(' · en-tête « disposition-notification »=%d (vrais accusés=%d)', $mdnHdr, $mdnVrai) : '') . "\n";
        }
        imap_close($imap);
    }
} else echo "  (boîte non lue : relève non configurée)\n";

// 3. La base
echo "\n  — E-mails reçus d'agences, dans la base —\n";
$st = $pdo->query("SELECT id, from_addr, hidden, tags, prospect, subject, created_at FROM crm_messages WHERE direction = 'entrant' AND channel = 'email' AND created_at > NOW() - INTERVAL 60 DAY");
$tot = 0; $vis = 0; $cache = 0; $cacheAccuse = 0; $cacheAccuseRe = 0; $cand = 0;
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $m) {
    if (!$estAgence(exp_adresse((string) $m['from_addr']))) continue;
    $tot++;
    if ((int) $m['hidden'] === 1) {
        $cache++;
        if ((string) $m['tags'] === 'Accusé de lecture') {
            $cacheAccuse++;
            if (preg_match('/^\s*(re|réf|ref|antw|aw|tr|fw|fwd|wg)\s*:/iu', (string) $m['subject'])) $cacheAccuseRe++;
        }
    } else $vis++;
    if (trim((string) $m['prospect']) !== '') $cand++;
}
echo "  60 derniers jours : $tot reçus d'agences · visibles=$vis · masqués=$cache (dont « Accusé de lecture »=$cacheAccuse, dont objet « RE: / TR: » = vraies réponses masquées : $cacheAccuseRe) · rattachés à un candidat=$cand\n";
try { echo '  Comptés dans Retours agences : ' . count(exp_retours_tous()) . "\n"; } catch (Throwable $e) { echo '  Retours agences : ' . $e->getMessage() . "\n"; }
