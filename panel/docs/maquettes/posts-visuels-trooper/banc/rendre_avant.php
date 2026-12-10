<?php
// Banc : le vrai moteur des modèles du Marketing (socVisSvg / socVisRendre) sur les modèles livrés.
class HttpError extends Exception { function __construct(int $c, string $m) { parent::__construct($m, $c); } }
function socMediaType(string $b): ?string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : null; }
$D = $argv[1];
require $D . '/src/visuel.php';
require_once $D . '/src/franchise.php';
$out = $argv[2]; $photo = $argv[3];
$tpls = []; foreach (sfModelesDefaut() as $t) $tpls[$t['id']] = $t;
$img = socVisImagePrete(file_get_contents($photo));
$cas = [
  'produit' => [$tpls['fp-produit'], ['product' => ['name' => 'Bûche praliné', 'nameNl' => '', 'price' => '19,90'], 'discount' => null, 'offer' => null, 'promoPrice' => null, 'from' => null, 'to' => null, 'free' => ''], true],
  'remise' => [$tpls['fp-remise'], ['product' => ['name' => 'Bûche praliné', 'nameNl' => '', 'price' => '19,90'], 'discount' => 20, 'offer' => null, 'promoPrice' => null, 'from' => '2026-12-14', 'to' => '2026-12-20', 'free' => ''], true],
  'evenement' => [$tpls['fp-evenement'], ['product' => null, 'discount' => null, 'offer' => null, 'promoPrice' => null, 'from' => null, 'to' => null, 'free' => 'dégustation de bûches et de galettes, samedi et dimanche à 11 h'], false],
];
foreach ($cas as $nom => [$tpl, $c, $avec]) {
  $v = socVisReglages($tpl, $c, 'fr', $avec ? ['src' => 'x', 'cut' => false] : null); $v['title'] = str_replace('{ville}', 'Halle', $v['title']);
  $d = socVisModele($v, $avec ? $img : null);
  file_put_contents("$out/$nom.jpg", base64_decode(substr($d, strpos($d, ',') + 1)));
  echo "$nom ok\n";
}
