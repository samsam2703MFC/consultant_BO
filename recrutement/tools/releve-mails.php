<?php
/**
 * Relève des e-mails reçus, lancée depuis GitHub (workflow « Relever les e-mails ») : la MÊME relève que
 * « ↻ Rafraîchir » (imap_fetch, boîte ouverte en lecture seule — EXAMINE, rien n'est marqué lu), passages
 * enchaînés tant qu'il en reste (8 au plus). N'affiche que des NOMBRES : ni adresse, ni nom, ni objet.
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";

if (!imap_disponible()) { echo "  Relève impossible : client IMAP indisponible (openssl).\n"; exit(1); }
if (!imap_configured()) { echo "  Relève impossible : boîte de réception non réglée (Paramètres → Connexions → E-mail).\n"; exit(1); }

$total = 0;
for ($i = 1; $i <= 8; $i++) {
    $r = imap_fetch();
    $total += (int) ($r['added'] ?? 0);
    echo sprintf("  Passage %d : %d e-mail(s) lu(s), %d ajouté(s), %d restant(s)\n", $i, (int) ($r['fetched'] ?? 0), (int) ($r['added'] ?? 0), (int) ($r['restants'] ?? 0));
    if ((int) ($r['restants'] ?? 0) === 0) break;
}
echo "  Total ajouté au CRM : $total\n";
try {
    $n = (int) db()->query("SELECT COUNT(*) FROM crm_messages WHERE direction = 'entrant' AND channel = 'email' AND ext_uid IS NOT NULL AND created_at > NOW() - INTERVAL 7 DAY")->fetchColumn();
    echo "  E-mails reçus relevés sur 7 jours : $n\n";
    echo '  Dernier e-mail reçu relevé : ' . (db()->query("SELECT MAX(created_at) FROM crm_messages WHERE direction = 'entrant' AND channel = 'email' AND ext_uid IS NOT NULL")->fetchColumn() ?: '-') . "\n";
    echo '  Non lus dans la Messagerie : ' . msgs_unread_count() . "\n";
} catch (Throwable $e) { echo '  Bilan : ' . $e->getMessage() . "\n"; }
