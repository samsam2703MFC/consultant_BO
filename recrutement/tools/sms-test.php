<?php
/**
 * SMS de test « je viens de vous envoyer un e-mail » (client, oct. 2026 :
 * « quand j'envoie le premier mail, j'aimerais envoyer un SMS disant que je
 * viens d'envoyer un mail, avec mon SMS en copie et le prénom de la personne
 * — envoie-moi un test »).
 *
 * Envoyé au serveur par le workflow « SMS de test » (stdin, aucun fichier
 * déposé) : `php /dev/stdin <numéro> [prénom]`. Il envoie DEUX SMS, tous deux
 * au numéro donné, avec les réglages SMSAPI du CRM (Paramètres → Intégrations
 * → SMS) :
 *   1. le SMS tel que le CANDIDAT le recevrait (prénom d'exemple) ;
 *   2. la COPIE telle que le numéro de supervision la recevrait.
 * Rien n'est écrit en base. Le jeton n'est jamais affiché. Affiche aussi les
 * réglages SMS utiles (plateforme, expéditeur, copie) et ce que SMSAPI a
 * facturé (nombre de SMS par message, points) — pour trancher la longueur.
 */

$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
$cfg = @include "$api/config.local.php";
if (!is_array($cfg) || empty($cfg['db'])) { echo "config.local.php illisible — impossible de joindre la base.\n"; exit(1); }
$d = $cfg['db'];
try {
    $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4",
        $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Throwable $e) { echo 'connexion MySQL KO : ' . $e->getMessage() . "\n"; exit(1); }

// Clés d'intégration chiffrées (crm_keys) : la lib du CRM déployé, lue si l'utilisateur peut lire la clé maîtresse.
@include_once '/var/www/crm/public/api/lib/cles.php';
function reglage(string $k): ?string
{
    global $pdo;
    if (function_exists('cles_lire') && cles_est($k) && ($c = cles_lire($pdo, $k)) !== null) return $c;
    $st = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
    $st->execute([$k]);
    $v = $st->fetchColumn();
    return $v === false ? null : (string) $v;
}

$numero = preg_replace('/[^\d+]/', '', (string) ($argv[1] ?? '')) ?? '';
if (str_starts_with($numero, '00')) $numero = '+' . substr($numero, 2);
if (!preg_match('/^\+\d{9,15}$/', $numero)) { echo "Numéro attendu au format international (+48…, +32…).\n"; exit(1); }
$prenom = trim(preg_replace('/[^A-Za-z-]/', '', (string) ($argv[2] ?? '')) ?? '') ?: 'Marie';
$nom = $prenom . ' Dupont';

$jeton = trim((string) reglage('smsapi_token'));
$region = strtolower(trim((string) (reglage('smsapi_region') ?: 'com'))) === 'pl' ? 'pl' : 'com';
$deuxVoies = reglage('sms_reponses') === '1' && trim((string) reglage('sms_reponse_from')) !== '';
$from = $deuxVoies ? trim((string) reglage('sms_reponse_from')) : trim((string) reglage('smsapi_from'));
$bcc = reglage('sms_bcc');

echo "— Réglages SMS du CRM —\n";
echo '  Jeton SMSAPI : ' . ($jeton !== '' ? 'présent' : 'ABSENT') . "\n";
echo "  Plateforme : smsapi.$region\n";
echo '  Expéditeur : ' . ($from !== '' ? $from : '(vide)') . ($deuxVoies ? ' (numéro 2-way : réponses activées)' : '') . "\n";
echo '  Copie de supervision : ' . ($bcc === null ? '+48725038049 (valeur d\'usine, jamais réglée)' : ($bcc === '' ? 'désactivée' : $bcc)) . "\n";
try {
    foreach ($pdo->query('SELECT position, name, notify_sms, sms_body FROM crm_stages ORDER BY position LIMIT 1') as $e) {
        echo '  SMS de l\'étape 1 « ' . $e['name'] . ' » : ' . ((int) $e['notify_sms'] ? 'coché' : 'non coché')
            . ' — « ' . str_replace("\n", ' ⏎ ', trim((string) $e['sms_body'])) . " »\n";
    }
    $n = $pdo->query("SELECT COUNT(*) FROM crm_messages WHERE channel = 'note' AND subject LIKE 'SMS envoyé au %'")->fetchColumn();
    $der = $pdo->query("SELECT created_at FROM crm_messages WHERE channel = 'note' AND subject LIKE 'SMS envoyé au %' ORDER BY id DESC LIMIT 1")->fetchColumn();
    echo "  SMS déjà envoyés depuis le CRM : $n" . ($der ? " (dernier le $der)" : '') . "\n";
} catch (Throwable $e) { echo '  (lecture des étapes impossible : ' . $e->getMessage() . ")\n"; }
echo "\n";
if ($jeton === '' || $from === '') { echo "SMS non configuré dans le CRM : rien n'est envoyé.\n"; exit(1); }

// Texte proposé : tout en GSM-7 (é et è en font partie, pas « à » majuscule ni
// « ç » minuscule) et sous 160 caractères avec un prénom long — UN seul SMS.
$texte = "Bonjour $prenom, je viens de vous envoyer un e-mail pour la suite de votre projet. "
    . "Introuvable ? Regardez vos indésirables. Pierre - L'Atelier By";
// La copie : qui, à quel numéro, puis le texte. Sans « · » (hors GSM-7 : tout
// le message passerait à 70 caractères par SMS).
$copie = "Copie - $nom +32470123456 : " . $texte;

/** Longueur au sens GSM-7 (alphabet de base + extension) ; null = hors GSM-7 (unicode). */
function gsm7(string $t): ?int
{
    $base = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
    $ext = "^{}\\[~]|€";
    $n = 0;
    foreach (mb_str_split($t) as $c) {
        if (mb_strpos($base, $c) !== false) $n++;
        elseif (mb_strpos($ext, $c) !== false) $n += 2;
        else return null;
    }
    return $n;
}

function envoyer(string $jeton, string $region, string $from, string $to, string $texte): void
{
    $g = gsm7($texte);
    echo '  Texte (' . mb_strlen($texte) . ' car., ' . ($g === null ? 'unicode : 70 par SMS' : "GSM-7 : $g/160") . ") :\n  « $texte »\n";
    // Essais locaux : SMSAPI_BASE vers un faux serveur (comme le CRM).
    $base = trim((string) getenv('SMSAPI_BASE'));
    $ch = curl_init(($base !== '' ? rtrim($base, '/') : "https://api.smsapi.$region") . '/sms.do');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'to' => ltrim($to, '+'), 'from' => $from, 'message' => $texte,
            'format' => 'json', 'encoding' => 'utf-8',
        ]),
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $jeton],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($res === false) { echo "  → ÉCHEC réseau : $err\n\n"; return; }
    $j = json_decode((string) $res, true);
    if (is_array($j) && isset($j['error'])) {
        echo '  → REFUSÉ par SMSAPI : ' . ($j['message'] ?? '') . ' (code ' . $j['error'] . ')';
        if ((int) $j['error'] === 112) echo ' — pays du destinataire bloqué sur le compte SMSAPI (Paramètres → « Limitation des pays d\'envoi »)';
        echo "\n\n";
        return;
    }
    $l = $j['list'][0] ?? [];
    echo "  → HTTP $code · statut " . ($l['status'] ?? '?') . ' · ' . ($l['parts'] ?? '?') . ' SMS facturé(s) · '
        . ($l['points'] ?? '?') . " point(s)\n\n";
}

$affiche = substr($numero, 0, 3) . ' … ' . substr($numero, -3);
echo "— 1. Le SMS du candidat (envoyé à $affiche) —\n";
envoyer($jeton, $region, $from, $numero, $texte);
sleep(2);
echo "— 2. La copie de supervision (envoyée à $affiche) —\n";
envoyer($jeton, $region, $from, $numero, $copie);
