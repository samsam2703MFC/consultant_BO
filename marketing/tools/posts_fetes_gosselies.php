<?php
declare(strict_types=1);

/*
 * Les posts des fêtes 2026 de L'Atelier By Gosselies (Max & Sandra), versés dans le module Social du Marketing
 * (21/12/2026, Sam : « utiliser le module social et marketing du community manager pour les posts »).
 *
 * Même chemin que le community manager de Troop : l'API d'intégration du Social (marketing/app/api/social/src/troop.php),
 * au jeton de service d'erp_cles (`erp_jeton_service`, lu par erpCle, l'accesseur du cockpit) :
 *   GET  /integration/pages                     la Page de Gosselies, et si elle est reliée à Facebook ;
 *   POST /integration/posts                     un brouillon par post (texte, visuel PNG data:, la seule Page de Gosselies) ;
 *   POST /integration/posts/{id}/programmer     programmé à sa date et son heure (la file le publie à l'heure dite).
 *
 * Tourne sur le serveur du cockpit :
 *   php -- /var/www/consulant_bo <dossier des posts> < marketing/tools/posts_fetes_gosselies.php
 * Le dossier contient posts.json, ordre.json et les visuels post-<id>.png (marketing/docs/posts/gosselies-fetes-2026/).
 * ordre.json : {"mode": "essai"} — lit les Pages, ne crée rien ; {"mode": "programmer"} — crée et programme chaque post.
 * Sortie 0 : fait ; 1 : un post refusé ; 2 : rien n'a pu être fait.
 */

$dir = rtrim((string) ($argv[1] ?? '/var/www/consulant_bo'), '/');
$lot = rtrim((string) ($argv[2] ?? ''), '/');
$posts = json_decode((string) @file_get_contents("$lot/posts.json"), true);
$ordre = json_decode((string) @file_get_contents("$lot/ordre.json"), true);
if (!is_array($posts) || !is_array($ordre) || !in_array($ordre['mode'] ?? '', ['essai', 'programmer'], true)) { echo "ARRÊT : posts.json ou ordre.json illisible.\n"; exit(2); }

$index = "$dir/shared/public/api/index.php";
if (!is_file($index)) { echo "ARRÊT : $index introuvable.\n"; exit(2); }
$_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REQUEST_URI'] = '/outil';
preg_match_all("#^\s*require(?:_once)?\s+__DIR__\s*\.\s*'([^']+)'\s*;#m", (string) file_get_contents($index), $m);
foreach ($m[1] as $rel) { require_once dirname($index) . $rel; }
if (!function_exists('erpCle')) { echo "ARRÊT : erpCle absent.\n"; exit(2); }

$jeton = trim(erpCle('erp_jeton_service'));
if ($jeton === '') { echo "ARRÊT : jeton de service introuvable (erp_cles « erp_jeton_service »).\n"; exit(2); }
$base = 'http://127.0.0.1/marketing/social/api/v1/social';

$social = static function (string $methode, string $chemin, ?array $corps = null) use ($base, $jeton): array {
    $ch = curl_init($base . $chemin);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'User-Agent: posts-fetes-gosselies', 'X-Service-Token: ' . $jeton]]);
    if ($corps !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); }
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) { return [0, ['error' => 'module Social injoignable : ' . $err]]; }
    $d = json_decode((string) $r, true);
    return [$code, is_array($d) ? $d : ['error' => mb_substr(str_replace($jeton, '[jeton]', (string) $r), 0, 300)]];
};

echo 'Serveur : ' . date('Y-m-d H:i T') . "\n";
[$code, $d] = $social('GET', '/integration/pages');
if ($code !== 200) { echo "ARRÊT : pages HTTP $code " . ($d['error'] ?? '') . "\n"; exit(2); }
$voulu = (string) ($posts['magasin'] ?? 'Gosselies');
$page = null;
foreach ((array) ($d['pages'] ?? []) as $p) {
    echo '  Page ' . $p['id'] . ' · ' . $p['nom'] . ' · ' . (!empty($p['facebook']) ? 'Facebook relié' : 'sans Page Facebook') . "\n";
    if (empty($p['marque']) && stripos((string) $p['nom'], $voulu) !== false) { $page = $p; }
}
if ($page === null) { echo "ARRÊT : aucune Page « $voulu ».\n"; exit(2); }
if (empty($page['facebook'])) { echo "ARRÊT : « {$page['nom']} » n'a pas de Page Facebook reliée dans le module Social.\n"; exit(2); }
echo "Page retenue : {$page['id']} · {$page['nom']} · langues " . implode(', ', (array) ($page['langues'] ?? [])) . "\n";

if ($ordre['mode'] === 'essai') { echo "Essai : rien n'est créé.\n"; exit(0); }

$ko = 0;
foreach ((array) ($posts['posts'] ?? []) as $p) {
    $id = (string) $p['id'];
    $png = "$lot/post-$id.png";
    if (!is_file($png)) { echo "  $id : visuel absent, ignoré.\n"; $ko++; continue; }
    $titre = 'Fêtes 2026 Gosselies — ' . (string) $p['titre'] . (isset($p['jour']) ? ' (' . $p['jour'] . ')' : '');
    [$c1, $b1] = $social('POST', '/integration/posts', ['titre' => $titre, 'texte' => (string) $p['texte'],
        'image' => 'data:image/png;base64,' . base64_encode((string) file_get_contents($png)), 'pages' => [(string) $page['id']]]);
    $pid = (string) ($b1['post']['id'] ?? '');
    if ($c1 !== 201 || $pid === '') { echo "  $id : brouillon refusé, HTTP $c1 " . ($b1['error'] ?? '') . "\n"; $ko++; continue; }
    [$c2, $b2] = $social('POST', '/integration/posts/' . rawurlencode($pid) . '/programmer', ['date' => $p['programme']['date'], 'heure' => $p['programme']['heure']]);
    if ($c2 !== 200) { echo "  $id : brouillon $pid créé, programmation refusée, HTTP $c2 " . ($b2['error'] ?? '') . "\n"; $ko++; continue; }
    echo "  $id : $pid · " . ($b2['post']['statut'] ?? '?') . ' · ' . ($b2['post']['programmeLe'] ?? '?') . "\n";
    foreach ((array) ($b2['apercu']['pages'] ?? []) as $ap) {
        echo '    ' . $ap['nom'] . ' · image ' . ($ap['image'] ?? '—') . "\n    « " . str_replace("\n", ' ⏎ ', (string) $ap['message']) . " »\n";
    }
}
exit($ko > 0 ? 1 : 0);
