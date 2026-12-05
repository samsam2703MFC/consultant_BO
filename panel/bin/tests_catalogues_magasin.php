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

echo "\n" . ($ko === 0 ? "Tout passe ($ok)." : "$ko échec(s) sur " . ($ok + $ko) . '.') . "\n";
exit($ko === 0 ? 0 : 1);
