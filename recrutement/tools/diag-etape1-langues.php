<?php
/**
 * Étape 1 (« Dossier reçu ») dans chaque langue — LECTURE SEULE.
 *
 * Tout ce que l'accusé automatique, l'envoi groupé du 1er e-mail et
 * « Renvoyer l'étape 1 » envoient à un candidat NL / EN : objet et corps de
 * l'e-mail (sans eux, rien ne part : fl_premier_mail → non_traduit), le SMS
 * « je viens de vous envoyer un e-mail », les annexes de l'étape par langue,
 * et les textes du questionnaire relié à l'étape. Clés = celles de l'envoi
 * (crm_translations, empreinte du français tel que l'envoi le lit).
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
$cfg = @include "$api/config.local.php";
if (!is_array($cfg) || empty($cfg['db'])) { echo "  config.local.php illisible.\n"; exit; }
$d = $cfg['db'];
try {
    $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Throwable $e) { echo '  connexion MySQL KO : ' . $e->getMessage() . "\n"; exit; }
require "$api/lib/sms.php";

$tr = $pdo->prepare('SELECT lang, origin, txt FROM crm_translations WHERE src_hash = ?');
$trad = function (string $fr) use ($tr): array {
    $tr->execute([sha1(str_replace("\r\n", "\n", $fr))]);
    $t = [];
    foreach ($tr->fetchAll(PDO::FETCH_ASSOC) as $x) $t[$x['lang']] = ['o' => $x['origin'], 't' => $x['txt']];
    return $t;
};
// Variables, liens et adresses : la traduction doit garder exactement les mêmes.
$inv = function (string $s): array {
    preg_match_all('/\{\{?\s*[A-Za-z0-9_]+\s*\}?\}|https?:\/\/[^\s<>"\']+|[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/u', $s, $m);
    $v = array_map('trim', $m[0]); sort($v); return $v;
};
$ligne = function (string $quoi, string $fr) use ($trad, $inv) {
    $t = $trad($fr);
    foreach (['nl', 'en'] as $l) {
        if (!isset($t[$l])) { printf("  %-22s %s : MANQUANTE\n", $quoi, strtoupper($l)); continue; }
        $ok = $inv($fr) === $inv($t[$l]['t']);
        printf("  %-22s %s : présente (%s)%s\n", $quoi, strtoupper($l), $t[$l]['o'] === 'manuel' ? 'relue' : 'à relire', $ok ? '' : ' — ⚠ variables/liens différents du français');
    }
    echo 'TXT ' . json_encode(['quoi' => $quoi, 'fr' => $fr, 'nl' => $t['nl']['t'] ?? null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

$e = $pdo->query('SELECT position, name, email_subject, email_body, attach_stage_files FROM crm_stages ORDER BY position LIMIT 1')->fetch(PDO::FETCH_ASSOC);
if (!$e) { echo "  pas d'étape.\n"; exit; }
echo "  Étape 1 « {$e['name']} »\n";
$ligne('Objet', trim((string) $e['email_subject']));
$ligne('Corps de l\'e-mail', trim((string) $e['email_body']));
if (strpos((string) $e['email_body'], '{etape}') !== false) $ligne('Nom de l\'étape', (string) $e['name']);

$modele = sms_premier_modele($pdo);
$t = $trad($modele);
echo '  SMS du 1er e-mail       ' . ($modele === SMS_PREMIER_DEFAUT ? '(texte d\'usine)' : '(texte personnalisé)') . "\n";
foreach (['nl', 'en'] as $l) {
    if (isset($t[$l])) printf("  %-22s %s : présente (%s)\n", 'SMS', strtoupper($l), $t[$l]['o'] === 'manuel' ? 'relue' : 'à relire');
    elseif ($modele === SMS_PREMIER_DEFAUT && isset(SMS_PREMIER_DEFAUT_TRAD[$l])) printf("  %-22s %s : version écrite posée au premier envoi\n", 'SMS', strtoupper($l));
    else printf("  %-22s %s : MANQUANTE — le SMS ne partira pas\n", 'SMS', strtoupper($l));
}
echo 'TXT ' . json_encode(['quoi' => 'SMS', 'fr' => $modele, 'nl' => $t['nl']['t'] ?? (($modele === SMS_PREMIER_DEFAUT) ? (SMS_PREMIER_DEFAUT_TRAD['nl'] ?? null) : null)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

try {
    $st = $pdo->prepare("SELECT name, COALESCE(lang, '') lang FROM crm_stage_files WHERE stage_idx = ? ORDER BY id");
    $st->execute([(int) $e['position']]);
    $ann = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $x) { $ann = []; }
echo '  Annexes de l\'étape' . ((int) ($e['attach_stage_files'] ?? 1) === 1 ? '' : ' (DÉSACTIVÉES : aucune ne part)') . ' : ' . (count($ann) ?: 'aucune') . "\n";
foreach ($ann as $a) echo '    · ' . $a['name'] . ' — ' . ($a['lang'] === '' ? 'toutes langues' : strtoupper($a['lang'])) . "\n";
$langs = array_column($ann, 'lang');
if ($ann && array_filter($langs)) foreach (['nl', 'en'] as $l) if (!in_array($l, $langs, true) && !in_array('', $langs, true)) echo '    ⚠ pas de version ' . strtoupper($l) . " : la version française part\n";

$st = $pdo->prepare("SELECT config FROM crm_stage_modules WHERE stage_idx = ? AND module_key = 'questionnaire' AND enabled = 1 ORDER BY position, id LIMIT 1");
$st->execute([(int) $e['position']]);
$c = json_decode((string) ($st->fetchColumn() ?: ''), true);
$fid = (int) (is_array($c) ? ($c['formId'] ?? 0) : 0);
if ($fid <= 0) echo "  Questionnaire de l'étape : aucun\n";
else {
    $f = $pdo->prepare('SELECT name, intro FROM crm_forms WHERE id = ?'); $f->execute([$fid]); $f = $f->fetch(PDO::FETCH_ASSOC) ?: ['name' => '', 'intro' => ''];
    $textes = [$f['name'], $f['intro']];
    $q = $pdo->prepare('SELECT label, help, options FROM crm_form_fields WHERE form_id = ? ORDER BY position, id'); $q->execute([$fid]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $textes[] = $r['label']; $textes[] = $r['help'];
        $o = $r['options'] !== null && $r['options'] !== '' ? json_decode((string) $r['options'], true) : null;
        foreach (is_array($o) ? $o : [] as $x) $textes[] = (string) $x;
    }
    $textes = array_values(array_unique(array_filter(array_map('strval', $textes), fn ($s) => trim($s) !== '')));
    $manq = ['nl' => [], 'en' => []];
    foreach ($textes as $s) { $t = $trad($s); foreach (['nl', 'en'] as $l) if (!isset($t[$l])) $manq[$l][] = $s; }
    printf("  Questionnaire « %s » (n° %d) : %d textes · NL manquants %d · EN manquants %d\n", $f['name'], $fid, count($textes), count($manq['nl']), count($manq['en']));
    foreach (array_slice($manq['nl'], 0, 15) as $s) echo '    NL manquant : ' . mb_substr(str_replace("\n", ' ', $s), 0, 90) . "\n";
}
$n = $pdo->query("SELECT COALESCE(NULLIF(lang, ''), 'fr') l, SUM(stage_idx = 0) e1, COUNT(*) n FROM crm_candidates WHERE closed = 0 AND COALESCE(auto_archived, 0) = 0 GROUP BY l")->fetchAll(PDO::FETCH_ASSOC);
foreach ($n as $r) printf("  Dossiers ouverts %s : %d (dont %d à l'étape 1)\n", strtoupper($r['l']), $r['n'], $r['e1']);
