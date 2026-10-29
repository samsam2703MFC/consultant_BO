<?php
/**
 * Textes des newsletters PAS ENCORE ENVOYÉES — LECTURE SEULE.
 *
 * Pour chaque édition en préparation : les textes que l'envoi traduit
 * (nl_textes, la liste du bloc « 🌐 Traductions » de l'éditeur) et, pour
 * chacun, sa traduction NL / EN dans le cache (crm_translations). Une ligne
 * « TXT » JSON par texte.
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
$cfg = @include "$api/config.local.php";
if (!is_array($cfg) || empty($cfg['db'])) { echo "  config.local.php illisible.\n"; exit; }
$d = $cfg['db'];
try {
    $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Throwable $e) { echo '  connexion MySQL KO : ' . $e->getMessage() . "\n"; exit; }
require "$api/lib/newsletters.php";

try {
    $eds = $pdo->query('SELECT id, titre, objet, blocs, statut FROM crm_nl_editions WHERE envoyee_le IS NULL ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { echo '  crm_nl_editions illisible : ' . $e->getMessage() . "\n"; exit; }
$tr = $pdo->prepare('SELECT lang, origin, txt FROM crm_translations WHERE src_hash = ?');
foreach ($eds as $ed) {
    $blocs = json_decode((string) $ed['blocs'], true);
    $textes = nl_textes(is_array($blocs) ? $blocs : [], (string) $ed['objet']);
    $n = ['nl' => 0, 'en' => 0];
    foreach ($textes as $t) {
        $tr->execute([sha1(str_replace("\r\n", "\n", $t['fr']))]);
        $x = [];
        foreach ($tr->fetchAll(PDO::FETCH_ASSOC) as $r) { $x[$r['lang']] = $r['origin'] . ':' . $r['txt']; if (isset($n[$r['lang']])) $n[$r['lang']]++; }
        echo 'TXT ' . json_encode(['ed' => (int) $ed['id'], 'label' => $t['label'], 'fr' => $t['fr'], 'nl' => $x['nl'] ?? null, 'en' => $x['en'] ?? null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }
    printf("  Édition %d « %s » (%s) : %d textes · traduits NL %d · EN %d\n", $ed['id'], $ed['titre'], $ed['statut'], count($textes), $n['nl'], $n['en']);
}
