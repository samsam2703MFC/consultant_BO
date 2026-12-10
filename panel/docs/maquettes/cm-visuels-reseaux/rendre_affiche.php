<?php
// Banc (10/12/2026) : php rendre_affiche.php <buche.jpg> <dossier de sortie>. Une affiche au format de Troop (viewBox 1240 × 1754), rendue par tr_visuel_rsvg (même moteur, mêmes polices).
define('TROOPER', 1);
$R = realpath(__DIR__ . '/../../../..');
require "$R/trooper/src/visuel.php";
$b = 'data:image/jpeg;base64,' . base64_encode(file_get_contents($argv[1] ?? ''));
$l = 'data:image/png;base64,' . base64_encode(file_get_contents("$R/shared/public/assets/img/logo.png"));
$svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 1240 1754">
  <rect width="1240" height="1754" fill="#F5EFE4"/>
  <rect x="47" y="47" width="1146" height="1660" rx="18" fill="none" stroke="#8D1D2C" stroke-width="3"/>
  <image href="$l" x="410" y="122" width="420" height="72" preserveAspectRatio="xMidYMid meet"/>
  <text x="620" y="246" text-anchor="middle" font-family="Gotham Medium" font-size="22" letter-spacing="7" fill="#8D1D2C">CORBAIS</text>
  <rect x="587" y="280" width="66" height="3" fill="#8D1D2C"/>
  <text x="620" y="420" text-anchor="middle" font-family="GC VANK" font-size="120" fill="#8D1D2C">BÛCHES DE FÊTES</text>
  <text x="620" y="490" text-anchor="middle" font-family="Gotham Light" font-size="40" fill="#78554B">Praliné, chocolat, framboise</text>
  <image href="$b" x="170" y="560" width="900" height="560" preserveAspectRatio="xMidYMid slice"/>
  <text x="620" y="1230" text-anchor="middle" font-family="Gotham Medium" font-size="24" letter-spacing="6.7" fill="#78554B">COMMANDEZ LA VÔTRE AVANT LE</text>
  <text x="620" y="1420" text-anchor="middle" font-family="Gotham Medium" font-size="190" letter-spacing="-4" fill="#8D1D2C">22.12</text>
  <text x="620" y="1510" text-anchor="middle" font-family="Gotham Light" font-size="36" fill="#3A2A26">en magasin ou sur latelierby.be</text>
  <text x="620" y="1640" text-anchor="middle" font-family="Gotham Light" font-size="26" fill="#78554B">Atelier by · Corbais</text>
</svg>
SVG;
file_put_contents(($argv[2] ?? '.') . '/affiche.png', tr_visuel_rsvg($svg, 'png', 0.5));
file_put_contents(($argv[2] ?? '.') . '/affiche.pdf', tr_visuel_rsvg(tr_visuel_dimensions($svg, '594mm', '841mm'), 'pdf'));
echo "ok\n";
