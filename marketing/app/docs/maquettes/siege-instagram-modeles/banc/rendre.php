<?php
declare(strict_types=1);
/**
 * Banc des modèles Instagram du siège (17/12/2026) : dessine les trois modèles par le code du serveur
 * (api/social/src/visuel_instagram.php), avec les photos du design system, sans base ni réseau.
 *   php docs/maquettes/siege-instagram-modeles/banc/rendre.php <dossier de sortie>
 * Les données (le magasin, le produit, son prix) sont celles de la maquette : c'est un banc, pas le module.
 */
putenv('SOCIAL_SANS_CONNEXION=1');
require __DIR__ . '/../../../../api/social/src/api.php';
$sortie = $argv[1] ?? sys_get_temp_dir();
$photos = __DIR__ . '/../../../design-system/carrousel-bilan/assets/photos';
$lire = static function (string $f): array {
    $gd = imagecreatefromstring((string) file_get_contents($f));
    imagealphablending($gd, false); imagesavealpha($gd, true);
    ob_start(); imagepng($gd); $png = (string) ob_get_clean();
    return ['data' => 'data:image/png;base64,' . base64_encode($png), 'w' => imagesx($gd), 'h' => imagesy($gd)];
};
$shop = ['id' => '4', 'name' => 'Halle', 'langs' => ['nl'], 'hours' => '7u00–19u00', 'hoursNl' => '7u00–19u00', 'address' => 'Basiliekstraat 12, 1500 Halle', 'phone' => ''];
$tpl = ['visual' => ['eyebrow' => 'Vandaag in de etalage', 'eyebrowNl' => 'Vandaag in de etalage'], 'promo' => ['kind' => 'aucune']];
$prods = [
    [['id' => 'c', 'name' => 'Croissant au beurre', 'nameNl' => 'Botercroissant', 'price' => '1.40', 'gamme' => 'Viennoiseries'], 'produit-croissant.webp'],
    [['id' => 'k', 'name' => 'Couque au chocolat', 'nameNl' => 'Chocoladekoek', 'price' => '2.10', 'gamme' => 'Viennoiseries'], 'produit-chocoladekoek.webp'],
    [['id' => 'm', 'name' => 'Mini croissant', 'nameNl' => 'Minicroissant', 'price' => '0.90', 'gamme' => 'Viennoiseries'], 'produit-minicroissant.webp'],
];
$jour = date('Y-m-d', strtotime('next friday'));
$cas = [
    'edito' => [[$prods[0]], ['jour' => $jour], 'Elke ochtend vers.', null],
    'edito-photo' => [[$prods[0]], ['jour' => $jour], 'Elke ochtend vers.', 'halle-1207.jpg'],
    'carrousel' => [[$prods[0]], ['jour' => $jour], 'Krokant. Luchtig. Vers.', 'halle-1209.jpg'],
    'gamme' => [$prods, ['jour' => $jour], 'Onze viennoiserie van de week', null],
    'annonce' => [[$prods[1]], ['jour' => $jour, 'du' => $jour, 'au' => $jour], 'Nieuw in de etalage.', null],
];
foreach ($cas as $nom => [$liste, $n, $phrase, $brute]) {
    $L = 'nl';
    $prod = $liste[0][0];
    $d = socVaDonnees($shop, $tpl, $prod, $n, $L);
    $d['igPhrase'] = $phrase;
    $ims = [];
    foreach ($liste as [$q, $f]) {
        $ph = $lire("$photos/$f");
        $im = socIgImage(['img' => $ph, 'cut' => false, 'detoure' => true], $q, $L, false);
        if ($brute !== null) { $im['brute'] = $lire("$photos/$brute"); }
        $ims[] = $im;
    }
    if ($nom === 'edito-photo') { $ims[0]['detoure'] = false; }
    $noms = array_map(static fn ($x) => (string) $x[0]['nameNl'], $liste);
    $modele = in_array($nom, ['carrousel', 'gamme'], true) ? 'carrousel' : (str_starts_with($nom, 'edito') ? 'edito' : 'annonce');
    $nb = $modele === 'carrousel' ? (count($ims) > 1 ? count($ims) + 2 : 3) : 1;
    $d = socIgDessin($d, $ims, $noms, $phrase, $phrase, $shop, $L);
    $svgs = socIgSvgs($d, $modele);
    foreach ($svgs as $k => $svg) {
        $j = socVisRendre($svg);
        file_put_contents("$sortie/$nom-" . ($k + 1) . '.jpg', base64_decode(substr($j, strpos($j, ',') + 1)));
    }
    $leg = socIgLegende($d, $shop, $L, $noms, $modele, $nb);
    file_put_contents("$sortie/$nom.txt", $leg['texte'] . "\n\nALT: " . $leg['alt'] . "\nLIEU: " . $leg['lieu'] . "\n");
}
echo "ok\n";
