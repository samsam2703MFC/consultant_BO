<?php
/**
 * Diagnostic Meta — LECTURE SEULE (GET uniquement, rien n'est écrit, ni chez
 * nous ni chez Meta). Envoyé au serveur par le workflow « Diagnostic des
 * données » (stdin). Rejoue les appels du CRM avec les vrais réglages et
 * affiche la réponse COMPLÈTE de Meta (code, sous-code, message « utilisateur »)
 * — l'écran du CRM n'en montre qu'une ligne (« (200) API access blocked »).
 * N'affiche JAMAIS un jeton ni la clé secrète.
 */

$cfg = @include '/var/www/crm/public/api/config.local.php';
if (!is_array($cfg) || empty($cfg['db'])) { echo "  config.local.php illisible.\n"; exit; }
$d = $cfg['db'];
try {
    $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Throwable $e) { echo '  connexion MySQL KO : ' . $e->getMessage() . "\n"; exit; }

// Clés d'intégration chiffrées (crm_keys) : la lib du CRM déployé, lue si l'utilisateur peut lire la clé maîtresse.
@include_once '/var/www/crm/public/api/lib/cles.php';
$r = function (string $k) use ($pdo): string {
    if (function_exists('cles_lire') && cles_est($k) && ($c = cles_lire($pdo, $k)) !== null) return trim($c);
    $st = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
    $st->execute([$k]);
    return trim((string) ($st->fetchColumn() ?: ''));
};
$app = $r('meta_app_id'); $secret = $r('meta_app_secret'); $page = $r('meta_page_id'); $jeton = $r('meta_page_token');
printf("  app : %s · page : %s · clé secrète : %s · jeton de page : %s\n", $app ?: '(vide)', $page ?: '(vide)', $secret ? 'présente' : 'ABSENTE', $jeton ? 'présent (' . strlen($jeton) . ' car.)' : 'ABSENT');
printf("  cron (dernier passage) : %s\n", $r('cron_last_run') ?: 'jamais');
$sd = json_decode($r('meta_sonde'), true);
if (is_array($sd)) printf("  sonde du CRM : %s depuis le %s · dernier passage %s\n", $sd['etat'] ?? '?', $sd['depuis'] ?? '?', $sd['at'] ?? '?');
else echo "  sonde du CRM : pas encore passée (cron horaire, ou à l'ouverture de l'écran Leads)\n";
if (!$app || !$page || !$jeton) { echo "  Réglages Meta incomplets : rien à interroger.\n"; exit; }

$base = 'https://graph.facebook.com/v25.0/';
$get = function (string $chemin, array $q) use ($base): array {
    $ch = curl_init($base . $chemin . '?' . http_build_query($q));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
    $corps = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, is_string($corps) ? (json_decode($corps, true) ?: ['brut' => mb_substr($corps, 0, 300)]) : ['brut' => 'pas de réponse']];
};
$montre = function (string $titre, array $res) {
    [$code, $j] = $res;
    echo "\n  ▸ $titre — HTTP $code\n";
    if (isset($j['error'])) {
        $e = $j['error'];
        foreach (['message', 'type', 'code', 'error_subcode', 'error_user_title', 'error_user_msg', 'is_transient', 'fbtrace_id'] as $k) {
            if (isset($e[$k]) && $e[$k] !== '') printf("      %-17s %s\n", $k . ' :', is_bool($e[$k]) ? ($e[$k] ? 'oui' : 'non') : $e[$k]);
        }
        return;
    }
    $txt = json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    echo '      OK : ' . mb_substr((string) $txt, 0, 500) . "\n";
};

$appJeton = $secret ? $app . '|' . $secret : '';
if ($appJeton) {
    $res = $get('debug_token', ['input_token' => $jeton, 'access_token' => $appJeton]);
    $dt = $res[1]['data'] ?? null;
    if (is_array($dt)) {
        echo "\n  ▸ Jeton de page (debug_token) — HTTP {$res[0]}\n";
        printf("      valide : %s · type : %s · app du jeton : %s%s\n", !empty($dt['is_valid']) ? 'oui' : 'NON', $dt['type'] ?? '?', $dt['app_id'] ?? '?', ($dt['app_id'] ?? '') !== $app ? '  ⚠ AUTRE APPLICATION' : '');
        printf("      expire : %s · données jusqu'au : %s\n", empty($dt['expires_at']) ? 'jamais' : date('Y-m-d H:i', (int) $dt['expires_at']), empty($dt['data_access_expires_at']) ? '—' : date('Y-m-d H:i', (int) $dt['data_access_expires_at']));
        printf("      permissions : %s\n", implode(', ', (array) ($dt['scopes'] ?? [])) ?: '(aucune)');
        if (isset($dt['error'])) printf("      erreur du jeton : (%s) %s\n", $dt['error']['code'] ?? '?', $dt['error']['message'] ?? '');
    } else $montre('Jeton de page (debug_token)', $res);
    $montre("L'application ($app)", $get($app, ['fields' => 'name,link,category', 'access_token' => $appJeton]));
}
$montre("La Page ($page)", $get($page, ['fields' => 'name', 'access_token' => $jeton]));
printf("\n  ▸ Adresse de rappel figée (meta_callback_url) : %s\n", $r('meta_callback_url') ?: '(aucune — « Connecter et tester » jamais réussi)');
if ($appJeton) $montre("Abonnement de l'APPLICATION à l'adresse de rappel (/{app}/subscriptions)", $get($app . '/subscriptions', ['access_token' => $appJeton]));
$montre('Formulaires de la Page (leadgen_forms)', $get($page . '/leadgen_forms', ['fields' => 'id,name,status', 'limit' => 2, 'access_token' => $jeton]));
$montre("Abonnement de la Page à l'application (subscribed_apps)", $get($page . '/subscribed_apps', ['access_token' => $jeton]));

/* ---- Les derniers leads : sont-ils devenus des fiches ? (aucune donnée
   personnelle : ni nom, ni e-mail, ni téléphone) ---- */
echo "\n  ▸ Derniers leads Meta (crm_fl_meta_leads) — reçu le · par · statut · plateforme · formulaire · fiche CRM\n";
try {
    $rows = $pdo->query("SELECT l.received_at, l.created_time, l.via, l.status, l.platform, l.form_name,
                                (SELECT c.id FROM crm_candidates c WHERE l.email IS NOT NULL AND l.email <> '' AND CONVERT(LOWER(c.email) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(LOWER(l.email) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIMIT 1) AS fiche
                         FROM crm_fl_meta_leads l ORDER BY l.received_at DESC LIMIT 15")->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) echo "      (aucun lead Meta reçu à ce jour)\n";
    foreach ($rows as $l) printf("      %s · %-8s · %-10s · %-9s · %-28s · %s\n", $l['received_at'], $l['via'], $l['status'], $l['platform'] ?: '—',
        mb_substr((string) ($l['form_name'] ?: '—'), 0, 28), $l['fiche'] ? 'fiche #' . $l['fiche'] : 'pas de fiche');
    foreach ($pdo->query("SELECT status, via, COUNT(*) n, MAX(received_at) dernier FROM crm_fl_meta_leads GROUP BY status, via ORDER BY dernier DESC") as $s)
        printf("      total %-10s par %-8s : %4d (dernier le %s)\n", $s['status'], $s['via'], $s['n'], $s['dernier']);
} catch (Throwable $e) { echo '      ERREUR ' . $e->getMessage() . "\n"; }
echo "\n  ▸ Dernières demandes de la page franchise (crm_fl_leads) — le · source · fiche CRM\n";
try {
    foreach ($pdo->query("SELECT f.created_at, f.source,
                                 (SELECT c.id FROM crm_candidates c WHERE CONVERT(LOWER(c.email) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(LOWER(f.email) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIMIT 1) AS fiche
                          FROM crm_fl_leads f ORDER BY f.id DESC LIMIT 10") as $f)
        printf("      %s · %-22s · %s\n", $f['created_at'], mb_substr((string) $f['source'], 0, 22), $f['fiche'] ? 'fiche #' . $f['fiche'] : 'PAS DE FICHE');
} catch (Throwable $e) { echo '      ERREUR ' . $e->getMessage() . "\n"; }
echo "\n  ▸ Fiches nées d'un lead (lead_at), par mois\n";
try {
    foreach ($pdo->query("SELECT DATE_FORMAT(lead_at, '%Y-%m') m, COUNT(*) n FROM crm_candidates WHERE lead_at IS NOT NULL GROUP BY m ORDER BY m DESC LIMIT 6") as $m)
        printf("      %s : %d\n", $m['m'], $m['n']);
} catch (Throwable $e) { echo '      ERREUR ' . $e->getMessage() . "\n"; }
