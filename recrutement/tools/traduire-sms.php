<?php
/**
 * Traduit les SMS des étapes du parcours qui ne le sont pas encore.
 *
 * Envoyé au serveur par le workflow « Traduire les SMS d'étape » (stdin,
 * aucun fichier déposé) : `php /dev/stdin nl` (langues en arguments, nl par
 * défaut). Même couche que le CRM (lib/traduction.php, même cache
 * crm_translations, même prompt « SMS » que le bouton « ✨ Traduire ») :
 *
 *  · n'écrit QUE les traductions manquantes, origine « ia » — à relire dans
 *    Paramètres → Étapes du parcours → 2. Envois → SMS → « 🌐 Traductions » ;
 *  · une traduction existante, relue ou automatique, n'est jamais touchée ;
 *  · le texte traduit est le SMS tel que l'envoi le lit (sans blancs autour),
 *    plus le nom de l'étape quand le SMS le cite ({etape}).
 *
 * Affiche chaque SMS en français et dans la langue, avec sa longueur.
 */

// CRM_API_DIR : un autre dossier de l'API du CRM (essais en local).
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
$cfg = @include "$api/config.local.php";
if (!is_array($cfg) || empty($cfg['db'])) { echo "config.local.php illisible — impossible de joindre la base.\n"; exit(1); }
$d = $cfg['db'];
try {
    $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4",
        $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Throwable $e) { echo 'connexion MySQL KO : ' . $e->getMessage() . "\n"; exit(1); }

// La clé et le modèle de l'IA, lus comme le CRM les lit (ai_key / ai_model).
// Clés d'intégration chiffrées (crm_keys) : la lib du CRM déployé, lue si l'utilisateur peut lire la clé maîtresse.
@include_once '/var/www/crm/public/api/lib/cles.php';
function crm_reglage(string $k): ?string
{
    global $pdo;
    if (function_exists('cles_lire') && cles_est($k) && ($c = cles_lire($pdo, $k)) !== null) return $c;
    $st = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
    $st->execute([$k]);
    $v = $st->fetchColumn();
    return $v === false || $v === null || $v === '' ? null : (string) $v;
}
function ai_key(): ?string
{
    global $cfg;
    return crm_reglage('anthropic_api_key') ?: (getenv('ANTHROPIC_API_KEY') ?: null) ?: ($cfg['anthropic_api_key'] ?? null);
}
function ai_model(): string
{
    global $cfg;
    return crm_reglage('ai_model') ?: ($cfg['ai_model'] ?? 'claude-opus-5');
}
require "$api/lib/traduction.php";

$langues = array_values(array_unique(array_filter(array_map('tr_lang', array_slice($argv, 1)), fn ($l) => $l !== 'fr'))) ?: ['nl'];
echo 'Langues : ' . implode(', ', $langues) . ' · IA : ' . (ai_key() ? 'configurée (' . ai_model() . ')' : 'NON configurée') . "\n\n";

$etapes = $pdo->query('SELECT position, name, notify_sms, sms_body FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_ASSOC);
$bilan = ['deja' => 0, 'traduit' => 0, 'echec' => 0];
foreach ($etapes as $e) {
    $sms = trim((string) ($e['sms_body'] ?? ''));
    if ($sms === '') continue;
    printf("— Étape %d · %s%s —\n", (int) $e['position'] + 1, $e['name'], (int) $e['notify_sms'] ? ' (SMS coché)' : ' (SMS non coché : sert au renvoi)');
    printf("  FR (%d car.) : %s\n", mb_strlen($sms), str_replace("\n", ' ⏎ ', $sms));
    $aTraduire = [['SMS', $sms, 'sms']];
    if (preg_match('/\{\{?\s*etape\s*\}?\}/u', $sms)) $aTraduire[] = ["nom de l'étape", (string) $e['name'], ''];
    foreach ($langues as $l) {
        foreach ($aTraduire as [$quoi, $fr, $genre]) {
            if (trim($fr) === '') continue;
            $r = tr_lookup($pdo, $fr, $l);
            if ($r) {
                $bilan['deja']++;
                printf("  %s %s — déjà là (%s) : %s\n", strtoupper($l), $quoi, $r['origin'] === 'manuel' ? 'relue' : 'automatique', str_replace("\n", ' ⏎ ', (string) $r['txt']));
                continue;
            }
            $t = tr_ai($pdo, $fr, $l, $genre);
            if ($t === null) {
                $bilan['echec']++;
                printf("  %s %s — ÉCHEC (IA absente, ou variables/liens perdus) : rien écrit\n", strtoupper($l), $quoi);
                continue;
            }
            tr_store($pdo, $fr, $l, $t, 'ia', 'traduction des SMS (outil)');
            $bilan['traduit']++;
            printf("  %s %s — TRADUIT (%d car.) : %s\n", strtoupper($l), $quoi, mb_strlen($t), str_replace("\n", ' ⏎ ', $t));
        }
    }
    echo "\n";
}
printf("Bilan : %d traduit(s), %d déjà là, %d échec(s).\n", $bilan['traduit'], $bilan['deja'], $bilan['echec']);
exit($bilan['echec'] ? 2 : 0);
