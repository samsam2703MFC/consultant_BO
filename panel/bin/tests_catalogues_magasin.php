#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du relais « Mon catalogue » (panel/src/catalogues_magasin.php) — sans base, sans réseau : les adresses des
 * fichiers du Marketing récrites pour le navigateur du dashboard (29/11/2026 : la couverture, l'illustration d'Épiphanie
 * et les pictogrammes manquaient au dashboard de Corbais, l'adresse composée par le Marketing ne valant pas pour le
 * navigateur). Les photos du webshop (un autre hôte) ne bougent pas.
 */

require __DIR__ . '/../src/catalogues_magasin.php';
require __DIR__ . '/../src/dashboard_marketing.php';
ob_start(); // header() et http_response_code() de dsRoute, sans en-têtes déjà partis

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; } else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

$bonne = 'http://185.180.206.46/marketing';
$r2 = 'https://pub-fc35ffe3a6ef44d0a562b4776c00e211.r2.dev/webshop/products/1210009/7f936ce16cd280b2df0ff3c66329d1d0.webp';
/** Un document comme le Marketing le compose, sur une base donnée. */
$doc = static fn (string $b): array => ['success' => true, 'data' => ['pages' => [
    ['kind' => 'cover', 'drawing' => 'img/print/noel.png', 'drawingUrl' => $b . '/img/print/noel.png', 'imageUrl' => null],
    ['kind' => 'products', 'drawing' => 'img/print/noel.png', 'drawingUrl' => $b . '/img/print/noel.png', 'familyDrawingUrl' => $b . '/img/bread-1.png',
        'filler' => ['kind' => 'photo', 'imageUrl' => $b . '/uploads/media/2026/11/sapin.jpg', 'drawing' => null, 'drawingUrl' => null],
        'products' => [['id' => 1, 'imageUrl' => $r2]]],
    ['kind' => 'presentation', 'design' => ['photos' => [['url' => $b . '/img/print/epiphanie.png', 'kind' => 'illustration']],
        'drawing' => 'img/print/epiphanie.png', 'drawingUrl' => $b . '/img/print/epiphanie.png']],
], 'title' => 'https://exemple.be/pas-une-image'], 'meta' => []];

echo "Le chemin du module et l'adresse que joint le navigateur\n";
verifie('…/marketing/api → /marketing', cmCheminModule('http://127.0.0.1/marketing/api') === '/marketing');
verifie('…/marketing/api/ → /marketing', cmCheminModule('https://atelier.example.be/marketing/api/') === '/marketing');
verifie('un module à la racine de son hôte → vide', cmCheminModule('https://marketing.example.be/api') === '');
$_SERVER['HTTP_HOST'] = '185.180.206.46'; unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
verifie('page du dashboard en http sur l’IP', cmBasePublique('https://atelier.example.be/marketing/api') === $bonne, cmBasePublique('https://atelier.example.be/marketing/api'));
$_SERVER['HTTPS'] = 'on'; $_SERVER['HTTP_HOST'] = 'cockpit.example.be';
verifie('page du dashboard en https sur un nom', cmBasePublique('http://127.0.0.1/marketing/api') === 'https://cockpit.example.be/marketing');
$_SERVER['HTTP_HOST'] = 'mal formé/x';
verifie('hôte illisible : pas de réécriture', cmBasePublique('http://127.0.0.1/marketing/api') === '');
unset($_SERVER['HTTPS']);

echo "Les adresses récrites, quelle que soit la pièce fausse\n";
foreach ([
    'https sur l’IP servie en http' => 'https://185.180.206.46/marketing',
    'chemin sans /marketing'        => 'http://185.180.206.46',
    'un autre nom (adresse publique du module)' => 'https://marketing.example.be',
    'l’hôte interne de l’appel'     => 'http://127.0.0.1/marketing',
] as $cas => $fausse) {
    $j = cmAdressesPourLeNavigateur($doc($fausse), $bonne, '/marketing');
    $p = $j['data']['pages'];
    verifie("$cas : la couverture", $p[0]['drawingUrl'] === $bonne . '/img/print/noel.png', (string) $p[0]['drawingUrl']);
    verifie("$cas : le pictogramme et le dessin de famille", $p[1]['drawingUrl'] === $bonne . '/img/print/noel.png' && $p[1]['familyDrawingUrl'] === $bonne . '/img/bread-1.png', (string) $p[1]['familyDrawingUrl']);
    verifie("$cas : la photo de la médiathèque", $p[1]['filler']['imageUrl'] === $bonne . '/uploads/media/2026/11/sapin.jpg', (string) $p[1]['filler']['imageUrl']);
    verifie("$cas : l’illustration de la présentation", $p[2]['design']['photos'][0]['url'] === $bonne . '/img/print/epiphanie.png' && $p[2]['design']['drawingUrl'] === $bonne . '/img/print/epiphanie.png');
    verifie("$cas : la photo du webshop ne bouge pas", $p[1]['products'][0]['imageUrl'] === $r2);
    verifie("$cas : le reste ne bouge pas", $j['data']['title'] === 'https://exemple.be/pas-une-image' && $j['success'] === true && $p[1]['filler']['drawingUrl'] === null);
}
verifie('déjà juste : rien ne change', cmAdressesPourLeNavigateur($doc($bonne), $bonne, '/marketing') === $doc($bonne));
verifie('sans adresse joignable : rien ne change', cmAdressesPourLeNavigateur($doc('https://185.180.206.46/marketing'), '', '/marketing') === $doc('https://185.180.206.46/marketing'));

echo "Un nom de fichier avec des espaces (adresse encodée)\n";
$j = cmAdressesPourLeNavigateur(['data' => ['drawing' => 'img/print/saint nicolas.png', 'drawingUrl' => 'https://185.180.206.46/marketing/img/print/saint%20nicolas.png']], $bonne, '/marketing');
verifie('saint nicolas', $j['data']['drawingUrl'] === $bonne . '/img/print/saint%20nicolas.png', (string) $j['data']['drawingUrl']);

echo "Sans dessin dans la réponse (la médiathèque)\n";
$j = cmAdressesPourLeNavigateur(['data' => [['webUrl' => 'https://185.180.206.46/marketing/uploads/media/a.jpg'], ['webUrl' => $r2], ['webUrl' => 'https://185.180.206.46/marketingc/a.jpg']]], $bonne, '/marketing');
verifie('une adresse sous /marketing change de schéma et d’hôte', $j['data'][0]['webUrl'] === $bonne . '/uploads/media/a.jpg', (string) $j['data'][0]['webUrl']);
verifie('un autre hôte ne bouge pas', $j['data'][1]['webUrl'] === $r2);
verifie('un chemin qui commence seulement pareil ne bouge pas', $j['data'][2]['webUrl'] === 'https://185.180.206.46/marketingc/a.jpg');

echo "Le bon de la boutique : avec ou sans la description (Marketing v1.32, 04/12/2026)\n";
verifie('le PUT du bon et son aperçu laissent passer « descriptions »', in_array('descriptions', CM_CHAMPS_BON, true));
verifie('rien d’autre n’est ajouté au bon', CM_CHAMPS_BON === ['title', 'langs', 'products', 'descriptions']);

echo "Audit complet du 05/12/2026, part 8\n";
// B4 : les produits du bon (22 à 25 s au Marketing) attendent 45 s ; les autres appels gardent 25 s.
$src = (string) file_get_contents(__DIR__ . '/../src/catalogues_magasin.php');
$pAppel = (new ReflectionFunction('cmAppel'))->getParameters();
verifie('B4 : cmAppel prend un délai, 25 s par défaut', count($pAppel) === 5 && $pAppel[4]->getName() === 'delai' && $pAppel[4]->getDefaultValue() === 25);
verifie('B4 : 45 s pour …/bon/produits, passées à cmAppel', CM_DELAI_PRODUITS_BON === 45 && str_contains($src, "\$requete = ['direct' => 1];\n        // Le Marketing met 22 à 25 s") && str_contains($src, '$delai = CM_DELAI_PRODUITS_BON;')
    && str_contains($src, 'cmAppel($url, $method, $corps, $jeton, $delai)') && str_contains($src, 'CURLOPT_TIMEOUT => $delai'));
// 10/12/2026 : les produits de Mon catalogue font la même lecture directe que ceux du bon : 45 s aussi.
verifie('…/produits : 45 s, comme les produits du bon', str_contains($src, "\$cible = '/catalogue-products';\n        \$delai = CM_DELAI_PRODUITS_BON;"));
// Ce que le Marketing compose à partir des produits lus à l'instant attend autant (10/12/2026, « La vérification n'a pas pu être faite »).
foreach (["'/checks';", "'/order-form/document';", "\$m[2] . '/order-form';", "'/catalogues/' . \$m[1] . '/document';", "'/brand-catalogues/' . \$m[1] . '/document';"] as $c) {
    verifie('45 s : ' . $c, preg_match('#' . preg_quote($c, '#') . "\\s+\\\$requete = \\['lang'[^\\n]+\\n\\s+\\\$delai = CM_DELAI_PRODUITS_BON;#", $src) === 1);
}
// Une requête partie et restée sans réponse n'est jamais renvoyée, lecture comprise depuis le 10/12/2026 (le second essai :
// rien n'est parti) — sinon une lecture lente attendait deux délais, 90 s, au-delà des 60 s du serveur web.
verifie('requête sans réponse : pas de second essai, lecture comprise', str_contains($src, "if (\$code === 0 && !\$parti) {")
    && !str_contains($src, "\$methode === 'GET' || !\$parti")
    && cmSansReponse('PUT', '/order-form', true)[0] === 'ISSUE_INCERTAINE' && str_contains($src, 'cmSansReponse($method, $cible, $parti)'));
$r = cmAppel('http://127.0.0.1:9/rien', 'PUT', ['a' => 1], 'jeton-de-test', 2);
verifie('écriture vers un port fermé : code 0, rien n’est parti', count($r) === 4 && $r[0] === 0 && $r[3] === false);
// B3, B4, B17, B18, D2 (le navigateur) : lus dans le source du bon.
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/bon.js');
verifie('B4 : le bon et ses conditions d’abord, les produits à part avec leur « Relire »', str_contains($js, 'function lireProduits(S)') && str_contains($js, "data-b=\"relireProd\"")
    && !str_contains($js, "appel('GET', '/conditions' + qs(S)), appel('GET', '/bon/produits' + qs(S))])"));
verifie('B4 : chaque lecture ratée dit ce qui manque', str_contains($js, 'Les conditions du bon (retrait, acompte, contact…) n’ont pas pu être lues') && str_contains($js, 'Les produits du webshop n’ont pas pu être lus'));
verifie('B3 : le PDF repart d’un message vide ; l’échec se dit', str_contains($js, "S.msg = null;\n    const w = window.open('', '_blank');") && str_contains($js, 'Le bon ne s’est pas ouvert — ') && !str_contains($js, "&& !S.msg) {"));
verifie('B17 : les frais, un montant entier (« 12abc » refusé)', str_contains($js, '/^\\d+([.,]\\d{1,2})?$/.test(ft)'));
verifie('B18 : l’acompte de 0 à 100 % avant l’envoi ; « Bon enregistré, conditions refusées »', str_contains($js, "err.push('Acompte : de 0 à 100 %.')") && str_contains($js, 'Bon enregistré, conditions refusées — ') && str_contains($js, "depositPct: 'Acompte'"));
verifie('D2 : plus de cm-btn, cm-seg, cm-sw, cm-lien dans le bon', !preg_match('/cm-(btn|seg|sw|lien)\b/', $js) && str_contains($js, 'class="switch bdcp-sw') && str_contains($js, '<div class="seg">'));
$css = (string) file_get_contents(__DIR__ . '/../public/dashboard/bon.css');
verifie('D2 : graisses 400, pas d’ombre sur l’aperçu', !str_contains($css, 'font-weight:600') && !str_contains($css, 'font:600') && !str_contains($css, '0 8px 24px'));
// D5 : les questions de Mon catalogue dans la page ; D4 : les états en couleur de texte, sans fond.
$jc = (string) file_get_contents(__DIR__ . '/../public/dashboard/catalogue.js');
verifie('D5 : plus de window.confirm dans Mon catalogue ; Non / Oui dans la page', !str_contains($jc, 'window.confirm(') && str_contains($jc, 'function demander(S, texte, oui, faire)') && str_contains($jc, 'data-cm="confOui"'));
$cc = (string) file_get_contents(__DIR__ . '/../public/dashboard/catalogue.css');
verifie('D4 : les états du catalogue sans fond teinté', !preg_match('/\.cm-et(\.\w+)?\{[^}]*background/', $cc));
$mc = (string) file_get_contents(__DIR__ . '/../public/dashboard/marketing.css');
verifie('D4 : les états de Mon marketing sans fond teinté', !preg_match('/\.mm-(etat|statut|st|res)[^{]*\{[^}]*background/', $mc));
// B15 : « seulement votre magasin », « 1 magasin ».
$jm = (string) file_get_contents(__DIR__ . '/../public/dashboard/marketing.js');
verifie('B15 : une campagne d’un seul magasin : « seulement votre magasin »', str_contains($jm, "nM === 1 ? 'seulement votre magasin'") && str_contains($jm, "(nM > 1 ? ' magasins' : ' magasin')"));
// A2 : l'espace des réseaux sociaux s'ouvre par un POST ; un GET est refusé avant tout appel au Marketing.
http_response_code(200);
$r = dsRoute('GET', '/dashboard/social/ouvrir');
verifie('A2 : GET /dashboard/social/ouvrir → 405, rien ne part', isset($r['error']) && http_response_code() === 405);
verifie('A2 : le dashboard l’ouvre par un POST', str_contains((string) file_get_contents(__DIR__ . '/../public/dashboard/reseaux.js'), "'/dashboard/social/ouvrir?shop=' + encodeURIComponent(st.shop) + '&page=' + encodeURIComponent(d[2]), { method: 'POST'"));

echo "L'aperçu du bon resté sans réponse (09/12/2026, maquette bon-apercu-sans-reponse)\n";
// L'aperçu part en POST mais n'enregistre rien : sans réponse, ce n'est pas une écriture incertaine.
verifie('l’aperçu n’est pas une écriture', cmEcrit('POST', '/order-form/previews') === false);
verifie('le PUT du bon, un POST de catalogue, un DELETE : des écritures', cmEcrit('PUT', '/order-form') && cmEcrit('POST', '/catalogues') && cmEcrit('DELETE', '/catalogues/4'));
verifie('un GET n’est pas une écriture', cmEcrit('GET', '/order-form') === false);
verifie('l’aperçu d’un catalogue (Marketing v1.35) n’est pas une écriture ; son PUT, si', cmEcrit('POST', '/catalogues/18/previews') === false && cmEcrit('PUT', '/catalogues/18'));
verifie('aperçu parti, sans réponse : « n’a pas répondu à temps », pas d’enregistrement évoqué',
    cmSansReponse('POST', '/order-form/previews', true) === ['DEPENDENCY_UNAVAILABLE', 'Le Marketing n’a pas répondu à temps.']);
[$c, $m] = cmSansReponse('PUT', '/order-form', true);
verifie('écriture partie, sans réponse : issue incertaine, message inchangé', $c === 'ISSUE_INCERTAINE'
    && $m === 'Le Marketing n’a pas répondu : l’enregistrement a pu se faire. Relisez la page avant de recommencer.');
verifie('un POST de catalogue parti, sans réponse : issue incertaine', cmSansReponse('POST', '/catalogues', true)[0] === 'ISSUE_INCERTAINE');
$muet = ['DEPENDENCY_UNAVAILABLE', 'Le Marketing ne répond pas. Réessayez dans un instant ; si cela dure, prévenez le siège.'];
verifie('rien n’est parti (écriture, aperçu) ou une lecture : « ne répond pas »', cmSansReponse('PUT', '/order-form', false) === $muet
    && cmSansReponse('POST', '/order-form/previews', false) === $muet && cmSansReponse('GET', '/catalogue-products', true) === $muet);
$src = (string) file_get_contents(__DIR__ . '/../src/catalogues_magasin.php');
verifie('l’aperçu attend 45 s, comme les produits à cocher (la même lecture directe de TF Buddy)',
    preg_match("#\\\$cible = '/order-form/previews';\\s+\\\$delai = CM_DELAI_PRODUITS_BON;#", $src) === 1);
verifie('cmRoute passe par cmSansReponse', str_contains($src, 'cmSansReponse($method, $cible, $parti)'));
// Un Marketing qui accepte la connexion et ne répond jamais : code 0, la requête est partie, et un seul essai.
$muette = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr((string) strrchr((string) stream_socket_get_name($muette, false), ':'), 1);
$r = cmAppel('http://127.0.0.1:' . $port . '/v1/x/order-form/previews', 'POST', ['title' => 'Noël'], 'jeton-de-test', 1);
verifie('aperçu sans réponse dans le délai : code 0, parti', $r[0] === 0 && $r[3] === true);
$n = 0;
while (($cx = @stream_socket_accept($muette, 0)) !== false) { $n++; fclose($cx); }
verifie('… et un seul envoi (pas de second essai)', $n === 1, (string) $n);
fclose($muette);
// L'écran : « Réessayer » relance l'aperçu ; « tel qu'il est à l'écran » ne s'écrit pas sous un aperçu en échec.
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/bon.js');
verifie('l’écran : « Réessayer » sous l’aperçu en échec', str_contains($js, 'data-b="apRelire">Réessayer</button>') && str_contains($js, "if (a === 'apRelire') { apercu(S); return; }"));
verifie('l’écran : pas de « tel qu’il est à l’écran » sous un aperçu pas à jour', str_contains($js, "(S.modifie && !S.apErr ? '<p class=\"note\">Aperçu du bon tel"));

echo "\nUne réponse du Marketing sans enveloppe : ce qui est arrivé se lit (10/12/2026, « Réponse illisible du Marketing (HTTP 200) »)\n";
$m = cmReponseIllisible(200, '/catalogue-products', '');
verifie('200 vide : « sans contenu », le siège prévenu', str_contains($m, 'sans contenu (HTTP 200)') && str_contains($m, 'siège'), $m);
$m = cmReponseIllisible(200, '/catalogue-products', "<br />\n<b>Warning</b>:  Undefined array key \"x\" in <b>/var/www/a.php</b>\n{\"success\":true}");
verifie('200 précédé d’un avertissement : son début, sans balises', str_contains($m, '« Warning: Undefined array key "x" in /var/www/a.php {"success":true} »'), $m);
$m = cmReponseIllisible(200, '/catalogue-products', 'refus jeton-secret-123 ' . str_repeat('x', 300), 'jeton-secret-123');
verifie('le jeton de service retiré, l’extrait coupé à 140', !str_contains($m, 'jeton-secret-123') && str_contains($m, '[jeton]') && str_contains($m, '…'), $m);
verifie('un octet qui n’est pas de l’UTF-8 ne casse pas le message', json_encode(cmReponseIllisible(200, '/x', "caf\xe9 cass\xe9")) !== false);
verifie('404 : l’adresse du Marketing', str_contains(cmReponseIllisible(404, '/catalogue-products', ''), 'mar_api_url'));
verifie('404 de la carte de visite : la mise à jour à déployer', str_contains(cmReponseIllisible(404, '/business-card', ''), 'v1.33'));
verifie('aucun tiret cadratin dans les messages', !str_contains(cmReponseIllisible(200, '/x', '') . cmReponseIllisible(200, '/x', 'a'), "\u{2014}"));

echo "\n" . ($ko === 0 ? "Tout passe ($ok)." : "$ko échec(s) sur " . ($ok + $ko) . '.') . "\n";
exit($ko === 0 ? 0 : 1);
