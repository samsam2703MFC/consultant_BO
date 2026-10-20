<?php
/**
 * Messages envoyés aux candidats et leurs traductions — LECTURE SEULE.
 *
 * Pour chaque étape : son nom, l'objet et le corps de son e-mail, son SMS et
 * le texte de relance, tels que l'envoi les traduit (sans blancs autour, la clé
 * du cache crm_translations), et pour chacun s'il a déjà une version NL / EN.
 * Une ligne « TXT » JSON par texte. Sert à fournir les traductions manquantes
 * quand l'IA ne peut pas les produire (crédit Anthropic épuisé, oct. 2026).
 */
$cfg = @include '/var/www/crm/public/api/config.local.php';
if (!is_array($cfg) || empty($cfg['db'])) { echo "  config.local.php illisible.\n"; exit; }
$d = $cfg['db'];
try {
    $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Throwable $e) { echo '  connexion MySQL KO : ' . $e->getMessage() . "\n"; exit; }

$tr = $pdo->prepare('SELECT lang, origin, txt FROM crm_translations WHERE src_hash = ?');
$n = ['textes' => 0, 'nl' => 0, 'en' => 0];
$voir = function (string $fr, string $ou) use ($tr, &$n) {
    if (trim($fr) === '') return;
    $tr->execute([sha1(str_replace("\r\n", "\n", $fr))]);
    $t = [];
    foreach ($tr->fetchAll(PDO::FETCH_ASSOC) as $x) { $t[$x['lang']] = $x['origin'] . ':' . $x['txt']; if (isset($n[$x['lang']])) $n[$x['lang']]++; }
    $n['textes']++;
    echo 'TXT ' . json_encode(['ou' => $ou, 'fr' => $fr, 'nl' => $t['nl'] ?? null, 'en' => $t['en'] ?? null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};
try {
    $etapes = $pdo->query('SELECT position, name, email_subject, email_body, sms_body, remind_subject, remind_body FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { echo '  crm_stages illisible : ' . $e->getMessage() . "\n"; exit; }
foreach ($etapes as $i => $e) {
    $k = 'étape ' . ($i + 1);
    $voir((string) $e['name'], "$k · nom");
    $voir(trim((string) $e['email_subject']), "$k · objet");
    $voir(trim((string) $e['email_body']), "$k · e-mail");
    $voir(trim((string) $e['sms_body']), "$k · SMS");
    $voir(trim((string) ($e['remind_subject'] ?? '')), "$k · objet relance");
    $voir(trim((string) ($e['remind_body'] ?? '')), "$k · relance");
}
$cand = $pdo->query("SELECT COALESCE(NULLIF(lang, ''), 'fr') l, COUNT(*) n FROM crm_candidates WHERE closed = 0 GROUP BY l")->fetchAll(PDO::FETCH_KEY_PAIR);
printf("  %d textes · déjà traduits : NL %d · EN %d · dossiers ouverts par langue : %s\n", $n['textes'], $n['nl'], $n['en'], json_encode($cand));
