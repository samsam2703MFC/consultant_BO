#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code(), sans en-têtes déjà partis

/**
 * Tests de Marketing › Cartes de visite (10/12/2026) — sans base, sans le vrai Marketing.
 *
 *   php panel/bin/tests_cartes_visite.php
 *
 * Le relais (`/dashboard/catalogues/carte-visite`, panel/src/catalogues_magasin.php), de bout en bout : la vraie route
 * cmRoute et le vrai appel HTTP, face à un Marketing simulé (`php -S` sur 127.0.0.1, qui note chaque demande). Le chemin
 * d'intégration et le jeton de service, le magasin de la session (jamais celui du corps), le corps du PUT réduit au logo et aux choix de la carte,
 * les adresses du Marketing récrites pour le navigateur, un Marketing plus ancien (404 sans enveloppe : « mise à jour à
 * déployer »), une méthode inconnue. Puis la page (panel/public/dashboard/cartes.js) et son branchement, lus comme texte.
 */

// --- le Marketing simulé ----------------------------------------------------------------------------------------------
$dir = sys_get_temp_dir() . '/cartes-visite-' . getmypid();
@mkdir($dir);
$journal = "$dir/journal.jsonl";
@unlink($journal);
file_put_contents("$dir/routeur.php", <<<'PHP'
<?php
$uri = $_SERVER['REQUEST_URI'];
$corps = file_get_contents('php://input');
file_put_contents(__DIR__ . '/journal.jsonl', json_encode(['m' => $_SERVER['REQUEST_METHOD'], 'uri' => $uri,
    'jeton' => $_SERVER['HTTP_X_SERVICE_TOKEN'] ?? null, 'corps' => $corps]) . "\n", FILE_APPEND);
header('Content-Type: application/json');
$hote = 'http://' . $_SERVER['HTTP_HOST'];
if (preg_match('#^/marketing/api/v1/integration/marketing/shops/3/business-card$#', $uri)) {
    $logo = 'logo-gosselies.png';
    $options = ['color' => 'primary', 'font' => 'vank', 'illustrationMediaId' => 11, 'illustrationPlace' => 'recto',
        'lines' => ['name' => true, 'phone' => true, 'phone2' => true, 'email' => true, 'hours' => true, 'web' => true]];
    if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
        $b = json_decode($corps, true);
        if (array_key_exists('logoMediaId', $b)) { $logo = $b['logoMediaId'] === null ? null : 'media-' . (int) $b['logoMediaId'] . '.png'; }
        if (isset($b['options'])) { $options = array_replace($options, $b['options']); }
    }
    $illu = $options['illustrationMediaId'] === null ? null : ['id' => $options['illustrationMediaId'], 'name' => 'Motif', 'url' => $hote . '/marketing/media/illu-' . $options['illustrationMediaId'] . '.png'];
    echo json_encode(['success' => true, 'data' => ['shop' => ['erpShopId' => 3, 'name' => 'Gosselies', 'address' => 'Rue du Pircha 202, 6041 Gosselies',
        'hours' => '6h00–18h00', 'hoursNl' => null, 'phone' => '071.218.001', 'phone2' => null, 'email' => 'gosselies@atelierby.be',
        'openingHoursFr' => null, 'openingHoursNl' => null, 'logoMediaId' => $logo ? 12 : null, 'logoUrl' => $logo ? $hote . '/marketing/media/' . $logo : null,
        'qrUrl' => 'https://webshop.atelierby.be/?shop=3', 'mapsUrl' => 'https://maps.google.com/?cid=18416234069906843443', 'missing' => [], 'error' => null],
        'colors' => ['primary' => '#8D1D2C', 'secondary' => '#F5EFE4', 'accent' => '#B0792A', 'ink' => '#241C1A', 'rule' => '#F2C9A0'],
        'options' => $options, 'illustration' => $illu], 'meta' => []]);
    return true;
}
// Un Marketing plus ancien que la v1.33 : sa réponse à une route qu'il ne connaît pas (Response::notFound, sans enveloppe).
http_response_code(404);
echo json_encode(['error' => 'Ressource introuvable.']);
return true;
PHP);
$port = 0;
$s = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr((string) strrchr((string) stream_socket_get_name($s, false), ':'), 1);
fclose($s);
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$dir/routeur.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $tuyaux);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) { usleep(100000); }
register_shutdown_function(static function () use ($proc, $dir): void {
    proc_terminate($proc);
    array_map('unlink', glob("$dir/*") ?: []);
    @rmdir($dir);
});

// --- doublures du cockpit -----------------------------------------------------------------------------------------------
$GLOBALS['marketing'] = "http://127.0.0.1:$port/marketing/api";
final class Db
{
    public static function rows(string $sql, array $a = []): array
    {
        return str_contains($sql, 'FROM erp_cles') ? [['cle' => 'erp_jeton_service', 'valeur' => 'jeton-de-l-essai'], ['cle' => 'mar_api_url', 'valeur' => $GLOBALS['marketing']]] : [];
    }
    public static function config(): array { return []; }
}
$GLOBALS['identite'] = ['shops' => [3]];
function accesMode(): string { return 'session'; }
function accesIdentite(): ?array { return $GLOBALS['identite']; }
function body(): array { return $GLOBALS['corps'] ?? []; }

$racine = dirname(__DIR__, 2);
require $racine . '/shared/src/erp_cles.php';
require $racine . '/panel/src/catalogues_magasin.php';
ini_set('error_log', '/dev/null');

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; } else { $ko++; echo "  KO  $nom" . ($detail !== '' ? "\n      $detail" : '') . "\n"; }
}
function lireJournal(string $f): array
{
    $l = is_file($f) ? array_filter(explode("\n", (string) file_get_contents($f))) : [];
    @unlink($f);
    return array_values(array_map(static fn ($x) => json_decode($x, true), $l));
}
$_SERVER['HTTP_HOST'] = 'cockpit.test';

echo "Le relais, face au Marketing simulé\n";
$_GET = ['shop' => '3'];
$r = cmRoute('GET', '/dashboard/catalogues/carte-visite');
$j = lireJournal($journal);
verifie('GET : 200 et la carte du Marketing', http_response_code() === 200 && ($r['success'] ?? false) === true && ($r['data']['shop']['name'] ?? '') === 'Gosselies', json_encode($r));
verifie('GET : une demande, au chemin d’intégration du magasin de la session', count($j) === 1 && $j[0]['m'] === 'GET' && $j[0]['uri'] === '/marketing/api/v1/integration/marketing/shops/3/business-card', json_encode($j));
verifie('GET : le jeton de service d’erp_cles en X-Service-Token', ($j[0]['jeton'] ?? null) === 'jeton-de-l-essai');
verifie('GET : aucun corps ne part', ($j[0]['corps'] ?? 'x') === '');
verifie('GET : le logo récrit vers l’adresse que joint le navigateur', ($r['data']['shop']['logoUrl'] ?? '') === 'http://cockpit.test/marketing/media/logo-gosselies.png', (string) ($r['data']['shop']['logoUrl'] ?? ''));
verifie('GET : le webshop et Google Maps restent tels quels', ($r['data']['shop']['qrUrl'] ?? '') === 'https://webshop.atelierby.be/?shop=3' && str_starts_with((string) ($r['data']['shop']['mapsUrl'] ?? ''), 'https://maps.google.com/'));
verifie('GET : les couleurs de la charte publiée', ($r['data']['colors']['primary'] ?? '') === '#8D1D2C');
verifie('GET : les choix gardés passent, l’illustration récrite vers l’adresse que joint le navigateur (le masque CSS veut la même origine)',
    ($r['data']['options']['font'] ?? '') === 'vank' && ($r['data']['illustration']['url'] ?? '') === 'http://cockpit.test/marketing/media/illu-11.png', json_encode($r['data']['illustration'] ?? null));

$GLOBALS['corps'] = ['logoMediaId' => 27, 'shop' => 9, 'name' => 'Autre', 'address' => 'ailleurs'];
$r = cmRoute('PUT', '/dashboard/catalogues/carte-visite');
$j = lireJournal($journal);
verifie('PUT : 200, la carte relue avec son nouveau logo', http_response_code() === 200 && ($r['data']['shop']['logoUrl'] ?? '') === 'http://cockpit.test/marketing/media/media-27.png', json_encode($r));
verifie('PUT : le corps réduit au logo (ni magasin, ni nom, ni adresse)', count($j) === 1 && $j[0]['m'] === 'PUT' && json_decode((string) $j[0]['corps'], true) === ['logoMediaId' => 27], json_encode($j));
verifie('PUT : toujours au magasin de la session', ($j[0]['uri'] ?? '') === '/marketing/api/v1/integration/marketing/shops/3/business-card');

$choix = ['color' => 'accent', 'font' => 'playwrite', 'illustrationMediaId' => 9, 'illustrationPlace' => 'verso', 'lines' => ['phone2' => false]];
$GLOBALS['corps'] = ['options' => $choix, 'shop' => 9, 'logoUrl' => 'http://ailleurs/x.png'];
$r = cmRoute('PUT', '/dashboard/catalogues/carte-visite');
$j = lireJournal($journal);
verifie('PUT {options} : les choix partent tels quels, seuls (ni magasin, ni adresse de logo), au magasin de la session',
    count($j) === 1 && json_decode((string) $j[0]['corps'], true) === ['options' => $choix] && ($j[0]['uri'] ?? '') === '/marketing/api/v1/integration/marketing/shops/3/business-card', json_encode($j));
verifie('PUT {options} : la carte relue, illustration au verso, récrite', http_response_code() === 200 && ($r['data']['options']['illustrationPlace'] ?? '') === 'verso'
    && ($r['data']['illustration']['url'] ?? '') === 'http://cockpit.test/marketing/media/illu-9.png', json_encode($r));

$GLOBALS['corps'] = ['logoMediaId' => null];
$r = cmRoute('PUT', '/dashboard/catalogues/carte-visite');
$j = lireJournal($journal);
verifie('PUT {logoMediaId: null} : le logo retiré part tel quel', ($j[0]['corps'] ?? '') === '{"logoMediaId":null}' && array_key_exists('logoUrl', $r['data']['shop'] ?? []) && $r['data']['shop']['logoUrl'] === null, json_encode($j));

$GLOBALS['corps'] = [];
$_GET = ['shop' => '4'];
$r = cmRoute('GET', '/dashboard/catalogues/carte-visite');
$j = lireJournal($journal);
verifie('un autre magasin que celui de la session : 403, rien ne part', http_response_code() === 403 && ($r['error']['code'] ?? '') === 'PERM_SHOP_FORBIDDEN' && $j === [], json_encode([$r, $j]));

$GLOBALS['identite'] = ['shops' => [4]];
$r = cmRoute('GET', '/dashboard/catalogues/carte-visite');
lireJournal($journal);
verifie('un Marketing d’avant la v1.33 (404 sans enveloppe) : 502 « mise à jour à déployer »', http_response_code() === 502 && ($r['error']['code'] ?? '') === 'DEPENDENCY_UNAVAILABLE'
    && str_contains((string) ($r['error']['message'] ?? ''), 'mise à jour à déployer'), json_encode($r));
$r = cmRoute('GET', '/dashboard/catalogues/bon');
lireJournal($journal);
verifie('… et les autres routes gardent leur message (l’adresse du Marketing)', str_contains((string) ($r['error']['message'] ?? ''), 'mar_api_url'), json_encode($r));

$_GET = ['shop' => '4'];
$r = cmRoute('POST', '/dashboard/catalogues/carte-visite');
$j = lireJournal($journal);
verifie('POST : route inconnue (404), rien ne part', http_response_code() === 404 && ($r['error']['code'] ?? '') === 'RESOURCE_NOT_FOUND' && $j === []);

echo "La page et son branchement\n";
$d = "$racine/panel/public/dashboard";
$js = (string) file_get_contents("$d/cartes.js");
$dash = (string) file_get_contents("$d/dashboard.js");
$index = (string) file_get_contents("$d/index.html");
verifie('index.html charge cartes.css et cartes.js', str_contains($index, '<link rel="stylesheet" href="cartes.css">') && str_contains($index, '<script src="cartes.js"></script>'));
verifie('le rail : « Cartes de visite » juste après QR codes, dans Marketing', str_contains($dash, "['qr', 'QR codes', 'qr'], ['cartes', 'Cartes de visite', 'cartes']"));
verifie('son icône', (bool) preg_match("/\\n\\s*cartes: 'M[^']+',/", $dash));
verifie('la vue rendue par DashCartes, avec allerVers', str_contains($dash, "window.DashCartes.racine(S.shop, { apiBase: API, aller: allerVers })"));
verifie('« Relire » relit la carte', str_contains($dash, "if (S.vue === 'cartes') { rendre(); if (force && window.DashCartes) { window.DashCartes.relire(); } return; }"));
verifie('la vue est permise à l’adresse (liste des vues)', (bool) preg_match("/'bon', 'qr', 'cartes', 'tresorerie', 'frais', 'assistant'/", $dash));
preg_match_all("#appel\\('(GET|PUT|POST)', '(/[^'?]+)#", $js, $m);
verifie('cartes.js lit et écrit par le relais du magasin, rien d’autre',
    array_values(array_unique($m[2])) === ['/dashboard/catalogues/carte-visite', '/dashboard/catalogues/medias'], json_encode($m[2]));
verifie('le PUT n’envoie que le logo, ou les choix', (bool) preg_match("#appel\\('PUT', '/dashboard/catalogues/carte-visite' \\+ qs\\(\\), \\{ logoMediaId: [^}]+\\}\\)#", $js)
    && str_contains($js, "appel('PUT', '/dashboard/catalogues/carte-visite' + qs(), { options: versServeur() })"));
verifie('les choix gardés : couleur de la charte, trois polices, illustration recto ou verso, six lignes (ni nom ni adresse)',
    str_contains($js, "const LIGNES = { nom: 'name', tel: 'phone', tel2: 'phone2', email: 'email', horaires: 'hours', web: 'web' };")
        && str_contains($js, "['primary', 'accent', 'ink'].includes(op.color)") && str_contains($js, "['vank', 'gotham', 'playwrite'].includes(op.font)")
        && str_contains($js, "['recto', 'verso'].includes(op.illustrationPlace)"));
verifie('un Marketing d’avant la v1.34 (sans options) : rien n’est envoyé, l’écran le dit', str_contains($js, "if (st.ancien) { st.garde = { ko: false, t: 'Le Marketing ne garde pas encore ces choix (v1.34) : mise à jour à déployer."));
verifie('l’illustration attendue avant d’imprimer, la police manuscrite dans la fenêtre d’impression',
    str_contains($js, '<img class="cvc-pre" src=') && str_contains($js, "face('CvScript', 'PlaywriteDEVA-Regular.ttf', 400)"));
verifie('les interrupteurs du design system, pas de case à cocher', str_contains($js, 'class="switch cv-sw') && !str_contains($js, 'data-cv-c='));
verifie('sans logo du magasin, aucune impression (et le logo de la charte n’est jamais mis à sa place)', str_contains($js, "if (!m.logoUrl) { st.note = { ko: true") && !str_contains($js, 'assets/img/logo'));
verifie('le texte qui dépasse sort du PDF de l’imprimeur, pas de la planche', str_contains($js, "if (imprimeur && st.deborde)"));
verifie('« la signaler au siège » ouvre une nouvelle demande d’Assistance', str_contains($js, "st.aller('assistance', { onglet: 'demandes', nouvelle: true })"));
verifie('pas de window.confirm ni de window.prompt', !preg_match('/window\.(confirm|prompt)\(/', $js));
verifie('les mesures du Marketing : 85 × 55 mm, 3 mm de fond perdu, 7 mm de traits, 2 × 5 sur A4',
    str_contains($js, "const CARTE = { w: 85, h: 55 }, FP = 3, TRAITS = 7, A4 = { w: 210, h: 297 }, GRILLE = { c: 2, l: 5 };"));
verifie('les libellés du QR en français et en néerlandais', str_contains($js, "nl ? 'Bestel online' : 'Commander en ligne'") && str_contains($js, "nl ? 'Kom langs' : 'Venir au magasin'"));

echo "\n$ok ok, $ko KO\n";
exit($ko === 0 ? 0 : 1);
