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
echo '  imap_enabled=' . (setting('imap_enabled') === '1' ? 'oui' : 'NON') . ' · client IMAP du CRM (TLS)=' . (imap_disponible() ? 'oui' : 'NON') . ' · configurée=' . (imap_configured() ? 'oui' : 'NON') . "\n";
echo '  Dernière relève : ' . (setting('imap_dernier') ?: 'jamais (depuis ce correctif)') . "\n";
echo '  Dernier passage du cron : ' . (setting('cron_last_run') ?: 'jamais') . "\n";
echo '  Dernier e-mail entrant relevé (base) : ' . ($pdo->query("SELECT MAX(created_at) FROM crm_messages WHERE direction = 'entrant' AND channel = 'email' AND ext_uid IS NOT NULL")->fetchColumn() ?: '-') . "\n";
echo '  E-mails entrants relevés sur 30 jours (base) : ' . $n("SELECT COUNT(*) FROM crm_messages WHERE direction = 'entrant' AND channel = 'email' AND ext_uid IS NOT NULL AND created_at > NOW() - INTERVAL 30 DAY") . "\n";

// 2. La boîte (client IMAP du CRM, lib/imap_client.php : lecture seule)
$c = imap_cfg();
if ($c && imap_disponible()) {
    require_once "$api/lib/imap_client.php";
    $imap = imapc_ouvrir($c['host'], $c['port'], $c['user'], $c['pass']);
    if (!is_array($imap)) { echo '  Connexion IMAP impossible : ' . mb_substr((string) $imap, 0, 120) . "\n"; }
    else {
        $seen = [];
        foreach ($pdo->query('SELECT ext_uid FROM crm_messages WHERE ext_uid IS NOT NULL') as $r) $seen[(string) $r['ext_uid']] = true;
        [, $rep] = imapc_cmd($imap, 'LIST "" "*"');
        $dossiers = [];
        foreach (preg_split('/\r?\n/', $rep) as $l) if (preg_match('/^\* LIST \(([^)]*)\) (?:"[^"]*"|NIL) (?:"((?:[^"\\\\]|\\\\.)*)"|(\S+))$/i', trim($l), $m) && stripos($m[1], 'noselect') === false) $dossiers[] = $m[2] !== '' ? stripcslashes($m[2]) : $m[3];
        echo '  Dossiers de la boîte : ' . count($dossiers) . "\n";
        echo '  Domaine de l\'adresse d\'envoi : ' . substr(strrchr((string) setting('smtp_from'), '@') ?: '', 1) . ' · serveur IMAP : ' . $c['host'] . "\n";
        foreach ($dossiers as $f) {
            [$ok, $rx] = imapc_cmd($imap, 'EXAMINE ' . imapc_chaine($f));
            if (!$ok) continue;
            $exists = preg_match('/^\* (\d+) EXISTS/mi', $rx, $mx) ? (int) $mx[1] : -1;
            [$okA, $ra] = imapc_cmd($imap, 'UID SEARCH ALL');
            $tousUid = [];
            foreach (preg_split('/\r?\n/', $ra) as $l) if (preg_match('/^\* SEARCH\s*(.*)$/i', trim($l), $mm)) foreach (preg_split('/\s+/', trim($mm[1])) as $u) if (ctype_digit($u)) $tousUid[] = (int) $u;
            $plusRecent = '-';
            if ($tousUid) {
                [, $rd] = imapc_cmd($imap, 'UID FETCH ' . max($tousUid) . ' (INTERNALDATE)');
                if (preg_match('/INTERNALDATE "([^"]+)"/i', $rd, $md)) $plusRecent = date('Y-m-d', strtotime($md[1]) ?: 0);
            }
            echo sprintf("    %-28s total=%d (EXISTS %d) · le plus récent arrivé le %s · recherche %s\n", mb_substr($f, 0, 28), count($tousUid), $exists, $plusRecent, $okA ? 'ok' : 'REFUSÉE');
            $ids = imapc_chercher($imap, time() - 30 * 86400);
            $ag = 0; $agManq = 0; $manq = 0; $mdnHdr = 0; $mdnVrai = 0;
            foreach ($ids as $uid) {
                [, $rh] = imapc_cmd($imap, "UID FETCH $uid (BODY.PEEK[HEADER])");
                $from = imapc_adresse(imapc_entete($rh, 'From'));
                $connu = isset($seen[$c['host'] . ':' . $c['user'] . ':' . $uid]);
                if (!$connu && strtoupper($f) === 'INBOX') $manq++;
                if (!$estAgence($from)) continue;
                $ag++;
                if (!$connu) $agManq++;
                if (stripos($rh, 'disposition-notification') !== false) $mdnHdr++;
                if (preg_match('/report-type\s*=\s*"?disposition-notification/i', $rh)) $mdnVrai++;
            }
            echo sprintf("    %-28s 30 j=%-5d dont agences=%-4d", mb_substr($f, 0, 28), count($ids), $ag)
                . (strtoupper($f) === 'INBOX' ? sprintf(' · jamais relevés=%d (dont agences=%d)', $manq, $agManq) : '')
                . ($ag ? sprintf(' · « disposition-notification »=%d (vrais accusés=%d)', $mdnHdr, $mdnVrai) : '') . "\n";
        }
        imapc_fermer($imap);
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
