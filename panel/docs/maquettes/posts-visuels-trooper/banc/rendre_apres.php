<?php
// Banc de la maquette : trois posts au dessin de Trooper (modèles produit-4x5 et annonce-4x5 de Troop), rendus par
// tr_visuel_rsvg (même moteur, mêmes polices). Textes, prix et dates fictifs : la forme, pas un rendu de Troop.
define('TROOPER', 1);
$R = '/home/user/consultant_BO';
require "$R/trooper/src/visuel.php";
$V = __DIR__;
$d = fn ($f, $t) => "data:$t;base64," . base64_encode(file_get_contents($f));
$logo = $d("$R/shared/public/assets/img/logo.png", 'image/png');
$buche = $d("$V/buche-detouree.png", 'image/png');
$fac = $d("$V/facade-detouree.png", 'image/png');
$cadre = '<rect width="1080" height="1350" fill="#F5EFE4"/><rect x="30" y="30" width="1020" height="1290" rx="12" fill="none" stroke="#8D1D2C" stroke-width="2"/>'
  . "<image href=\"$logo\" x=\"375\" y=\"76\" width=\"330\" height=\"56\" preserveAspectRatio=\"xMidYMid meet\"/>";
$pied = '<text x="540" y="1282" text-anchor="middle" font-family="Gotham Light" font-size="19" letter-spacing="1" fill="#78554B">Rue de l’Église 2 · 1435 Corbais<tspan dx="12" fill="#8D1D2C">|</tspan><tspan dx="12">latelierby.be</tspan></text>';
$piedH = '<text x="540" y="1282" text-anchor="middle" font-family="Gotham Light" font-size="19" letter-spacing="1" fill="#78554B">Auguste Demaeghtlaan 227 · 1500 Halle<tspan dx="12" fill="#8D1D2C">|</tspan><tspan dx="12">latelierby.be</tspan></text>';
$produit = fn ($accroche, $pastille, $sous, $bandeau) => <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350">$cadre
  <text x="540" y="172" text-anchor="middle" font-family="Gotham Medium" font-size="17" letter-spacing="5.4" fill="#8D1D2C">CORBAIS</text>
  <rect x="512" y="198" width="56" height="2" fill="#8D1D2C"/>
  <text x="540" y="262" text-anchor="middle" font-family="Playwrite DE VA Light" font-size="34" fill="#8D1D2C">$accroche</text>
  <text x="540" y="368" text-anchor="middle" font-family="GC VANK" font-size="104" fill="#8D1D2C">BÛCHE PRALINÉ</text>
  <text x="540" y="420" text-anchor="middle" font-family="Gotham Light" font-size="30" fill="#232220">$sous</text>
  <image href="$buche" x="80" y="430" width="920" height="680" preserveAspectRatio="xMidYMid meet"/>
  $pastille
  <rect x="250" y="1130" width="580" height="74" rx="10" fill="#F2C9A0"/>
  <text x="540" y="1176" text-anchor="middle" font-family="Gotham Medium" font-size="22" letter-spacing="1.3" fill="#6B4420">$bandeau</text>
  $pied
</svg>
SVG;
$prix = '<g transform="rotate(-8 880 520)"><circle cx="880" cy="520" r="100" fill="#8D1D2C"/><text x="880" y="540" text-anchor="middle" font-family="GC VANK" font-size="58" fill="#FFFFFF">19,90 €</text></g>';
$remise = '<g transform="rotate(-8 880 520)"><circle cx="880" cy="520" r="104" fill="#8D1D2C"/><text x="880" y="546" text-anchor="middle" font-family="GC VANK" font-size="80" fill="#FFFFFF">-20 %</text></g>';
$posts = [
  'apres-produit' => $produit('Pour les fêtes', $prix, 'Praliné et noisettes, pour 6 personnes', 'EN VITRINE · OUVERT DE 7 H À 18 H 30'),
  'apres-remise' => $produit('Une semaine seulement', $remise, '15,92 € au lieu de 19,90 €', 'DU LUNDI 14 AU DIMANCHE 20 DÉCEMBRE'),
  'apres-evenement' => <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350">$cadre
  <text x="540" y="172" text-anchor="middle" font-family="Gotham Medium" font-size="17" letter-spacing="5.4" fill="#8D1D2C">HALLE</text>
  <rect x="512" y="198" width="56" height="2" fill="#8D1D2C"/>
  <text x="540" y="300" text-anchor="middle" font-family="GC VANK" font-size="104" fill="#8D1D2C">PROEVERIJ</text>
  <text x="540" y="352" text-anchor="middle" font-family="Gotham Light" font-size="32" fill="#232220">Dégustation de bûches et de galettes</text>
  <text x="540" y="424" text-anchor="middle" font-family="Gotham Medium" font-size="20" letter-spacing="5.4" fill="#78554B">ZATERDAG · ZONDAG — SAMEDI · DIMANCHE</text>
  <text x="540" y="580" text-anchor="middle" font-family="Gotham Medium" font-size="176" letter-spacing="-3.5" fill="#8D1D2C">11:00</text>
  <rect x="215" y="626" width="650" height="80" rx="10" fill="#F2C9A0"/>
  <text x="540" y="676" text-anchor="middle" font-family="Gotham Light" font-size="25" fill="#6B4420">Kom proeven · <tspan font-family="Gotham Medium">Venez goûter</tspan></text>
  <text x="540" y="770" text-anchor="middle" font-family="Playwrite DE VA Light" font-size="28" fill="#8D1D2C">Tot dan · À très vite</text>
  <svg x="60" y="830" width="960" height="400" viewBox="0 230 1448 600" preserveAspectRatio="xMidYMid slice"><image href="$fac" x="0" y="0" width="1448" height="1086"/></svg>
  $piedH
</svg>
SVG,
];
foreach ($posts as $nom => $svg) { file_put_contents("$V/$nom.png", tr_visuel_rsvg($svg, 'png', 1.0)); echo "$nom\n"; }
