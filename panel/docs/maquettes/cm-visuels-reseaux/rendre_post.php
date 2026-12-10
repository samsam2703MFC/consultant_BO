<?php
// Banc de la maquette « En faire un post » (10/12/2026) : php rendre_post.php <buche.jpg> <dossier de sortie>.
// La même affiche déclinée au format des réseaux (4:5, viewBox 1080 × 1350, structure du modèle annonce-4x5 de Troop),
// rendue par tr_visuel_rsvg (même moteur, mêmes polices). Texte, prix et date fictifs : la forme, pas un rendu de Troop.
define('TROOPER', 1);
$R = realpath(__DIR__ . '/../../../..');
require "$R/trooper/src/visuel.php";
$b = 'data:image/jpeg;base64,' . base64_encode(file_get_contents($argv[1] ?? ''));
$l = 'data:image/png;base64,' . base64_encode(file_get_contents("$R/shared/public/assets/img/logo.png"));
$svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 1080 1350">
  <rect width="1080" height="1350" fill="#F5EFE4"/>
  <rect x="30" y="30" width="1020" height="1290" rx="12" fill="none" stroke="#8D1D2C" stroke-width="2"/>
  <image href="$l" x="375" y="76" width="330" height="56" preserveAspectRatio="xMidYMid meet"/>
  <text x="540" y="172" text-anchor="middle" font-family="Gotham Medium" font-size="17" letter-spacing="5.4" fill="#8D1D2C">CORBAIS</text>
  <rect x="512" y="198" width="56" height="2" fill="#8D1D2C"/>
  <text x="540" y="300" text-anchor="middle" font-family="GC VANK" font-size="96" fill="#8D1D2C">BÛCHES DE FÊTES</text>
  <text x="540" y="356" text-anchor="middle" font-family="Gotham Light" font-size="32" fill="#78554B">Praliné, chocolat, framboise</text>
  <image href="$b" x="140" y="400" width="800" height="500" preserveAspectRatio="xMidYMid slice"/>
  <text x="540" y="975" text-anchor="middle" font-family="Gotham Medium" font-size="20" letter-spacing="5.6" fill="#78554B">COMMANDEZ LA VÔTRE AVANT LE</text>
  <text x="540" y="1120" text-anchor="middle" font-family="Gotham Medium" font-size="150" letter-spacing="-3" fill="#8D1D2C">22.12</text>
  <text x="540" y="1190" text-anchor="middle" font-family="Gotham Light" font-size="30" fill="#3A2A26">en magasin ou sur latelierby.be</text>
  <text x="540" y="1270" text-anchor="middle" font-family="Gotham Light" font-size="22" fill="#78554B">Atelier by · Corbais</text>
</svg>
SVG;
file_put_contents(($argv[2] ?? '.') . '/post.png', tr_visuel_rsvg($svg, 'png', 0.5));
echo "ok\n";
