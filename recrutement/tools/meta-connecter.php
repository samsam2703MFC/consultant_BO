<?php
/**
 * Une seule application Meta pour l'ERP, celle de Social (client, 7 nov. 2026). Social publie son application
 * dans la connexion commune d'erp_cles (socMetaPartager) ; ce script, envoyé par le workflow « Meta — connecter
 * l'application commune » (stdin, aucun fichier déposé), termine côté CRM :
 *   php /dev/stdin [etat|connecter]
 * « etat » (défaut) : LECTURE seule — application commune et qui l'a écrite, à quelle application appartiennent
 * le jeton de la Page et celui de l'utilisateur système (debug_token), abonnement de l'application (adresse de
 * rappel, champs), dernière connexion réussie. « connecter » : meta_connecter() = LE « Connecter et tester » du
 * bloc Meta (jeton de la Page tiré du jeton système, Page abonnée aux leads, application abonnée à l'adresse de
 * l'API franchise — ses autres champs gardés). Aucun secret n'est affiché.
 */
$connecter = strtolower(trim((string) ($argv[1] ?? ''))) === 'connecter';
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
if (!is_file("$api/index.php")) { echo "API du CRM introuvable ($api).\n"; exit(1); }
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
if (is_file("$api/lib/expansion.php")) require_once "$api/lib/expansion.php";   // les Publicités Meta (mads_*)
if (!function_exists('meta_connecter')) { echo "index.php n'a pas rendu meta_connecter (CRM pas encore déployé ?).\n"; exit(1); }

$ligne = static function (string $cle): array {
    $r = cles_ligne(db(), $cle);
    return $r ? ['ok' => trim((string) $r['valeur']) !== '', 'le' => (string) $r['maj_le'], 'par' => (string) ($r['maj_par'] ?? '')] : ['ok' => false, 'le' => '', 'par' => ''];
};
$etat = static function () use ($ligne): void {
    $app = trim((string) setting('meta_app_id'));
    $a = $ligne('meta_app_id');
    echo "Application commune : " . ($app !== '' ? $app : '(aucune)') . ($a['par'] !== '' ? " — écrite par {$a['par']} le {$a['le']}" : '') . "\n";
    foreach (['meta_app_secret' => 'clé secrète', 'meta_system_token' => 'jeton système', 'meta_page_token' => 'jeton de Page', 'meta_page_id' => 'ID de la Page', 'meta_avant_social' => 'ancienne connexion gardée'] as $k => $lib) {
        $l = $ligne($k);
        echo sprintf("  %-26s %s\n", $lib, $l['ok'] ? "présent ({$l['par']}, {$l['le']})" : 'absent');
    }
    echo "  dernière connexion réussie : " . (trim((string) setting('meta_connecte_app')) ?: '(pas notée)') . "\n";
    echo "  à reconnecter : " . (meta_a_reconnecter() ? 'OUI' : 'non') . "\n";
    $secret = trim((string) setting('meta_app_secret'));
    if ($app === '' || $secret === '') return;
    $appTok = "$app|$secret";
    foreach (['meta_system_token' => 'Jeton système', 'meta_page_token' => 'Jeton de Page'] as $k => $lib) {
        $t = trim((string) setting($k));
        if ($t === '') continue;
        $d = meta_graph('GET', 'debug_token', ['input_token' => $t], $appTok);
        $i = $d['ok'] ? (array) ($d['data']['data'] ?? []) : [];
        echo "$lib : " . ($d['ok'] ? ((!empty($i['is_valid']) ? 'valide' : 'INVALIDE') . ', type ' . ($i['type'] ?? '?') . ', application ' . ($i['app_id'] ?? '?')
            . (($i['app_id'] ?? '') === $app ? ' (la commune)' : ' (UNE AUTRE)') . ', expire ' . (empty($i['expires_at']) ? 'jamais' : date('Y-m-d', (int) $i['expires_at']))) : 'lecture impossible — ' . $d['error']) . "\n";
    }
    // Les Publicités Meta lisent la même application (mads_config) : le jeton a-t-il le compte et la Page ?
    if (function_exists('mads_etat')) {
        $m = mads_etat(true);
        $comptes = array_column((array) ($m['comptes'] ?? []), 'id');
        $pages = array_column((array) ($m['pages'] ?? []), 'id');
        echo 'Publicités Meta : application ' . ($m['appId'] ?: '?') . ', compte ' . ($m['act'] ?: '(aucun)')
            . ($m['act'] !== '' ? (in_array($m['act'], $comptes, true) ? ' (accessible)' : ' (PAS parmi les comptes du jeton)') : '')
            . ', Page ' . ($m['pageId'] ?: '(aucune)') . ($m['pageId'] !== '' ? (in_array($m['pageId'], $pages, true) ? ' (accessible)' : ' (PAS parmi les Pages du jeton)') : '')
            . (!empty($m['jeton']['manque']) ? ', permissions manquantes : ' . implode(', ', $m['jeton']['manque']) : '')
            . (!empty($m['erreur']) ? ' — ' . $m['erreur'] : '') . ' · ' . count($comptes) . ' compte(s) publicitaire(s) lisible(s)' . "\n";
    }
    $s = meta_graph('GET', "$app/subscriptions", [], $appTok);
    if (!$s['ok']) { echo "Abonnements de l'application : lecture impossible — {$s['error']}\n"; return; }
    $subs = (array) ($s['data']['data'] ?? []);
    if (!$subs) echo "Abonnements de l'application : aucun\n";
    foreach ($subs as $sub) {
        if (!is_array($sub)) continue;
        $ch = array_map(fn ($c) => is_array($c) ? (string) ($c['name'] ?? '') : (string) $c, (array) ($sub['fields'] ?? []));
        echo "Abonnement « " . ($sub['object'] ?? '?') . " » → " . ($sub['callback_url'] ?? '?') . ' · ' . implode(', ', $ch) . (!empty($sub['active']) ? '' : ' (inactif)') . "\n";
    }
};

echo 'Mode : ' . ($connecter ? 'CONNECTER' : 'état (lecture seule)') . "\n\n";
$etat();
if (!$connecter) exit(0);
echo "\n— Connecter et tester —\n";
$r = meta_connecter();
foreach ($r['etapes'] as $e) echo ($e['ok'] ? (!empty($e['alerte']) ? '✓!' : '✓ ') : '✗ ') . ' ' . $e['titre'] . ' : ' . $e['detail'] . "\n";
echo "\nRésultat : " . ($r['ok'] ? 'connecté' : 'ÉCHEC') . "\n\n";
$etat();
exit($r['ok'] ? 0 : 2);
