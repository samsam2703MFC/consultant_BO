#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code(), sans en-têtes déjà partis

/**
 * Tests des QR codes du magasin (panel/src/qr_magasin.php, 03/12/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_qr_codes.php
 *
 * L'adresse du webshop (réglée ou non, avec `{shop}` ou un `?` déjà là), les liens Google tirés de la fiche que rend la
 * réputation (cid, placeId, paramètres de suivi retirés), puis la route : un magasin raccordé, sans fiche, absent, la
 * réputation indisponible, un shop invalide.
 */

// --- doublures -----------------------------------------------------------------------
final class Db
{
    public static array $config = [];
    public static function config(): array { return self::$config; }
}
$GLOBALS['cles'] = [];
function erpCle(string $nom): string { return $GLOBALS['cles'][$nom] ?? ''; }
$GLOBALS['reputation'] = [];
function ep_reputation(): array { return $GLOBALS['reputation']; }

require __DIR__ . '/../src/qr_magasin.php';

$ok = 0; $ko = 0;
function verifie(string $quoi, bool $vrai): void
{
    global $ok, $ko;
    if ($vrai) { $ok++; return; }
    $ko++; fwrite(STDERR, "ÉCHEC : $quoi\n");
}

// --- le webshop ------------------------------------------------------------------------
putenv('WEBSHOP_URL');
verifie('rien de réglé : l’adresse d’aujourd’hui', qrmWebshopBase() === 'https://webshop.atelierby.be');
verifie('le magasin en ?shop=', qrmLienWebshop('https://webshop.atelierby.be', '3') === 'https://webshop.atelierby.be/?shop=3');
verifie('une adresse avec un chemin', qrmLienWebshop('https://exemple.be/boutique/', '3') === 'https://exemple.be/boutique/?shop=3');
verifie('un ? déjà là : &shop=', qrmLienWebshop('https://webshop.atelierby.be/?lang=fr', '5') === 'https://webshop.atelierby.be/?lang=fr&shop=5');
verifie('{shop} remplacé', qrmLienWebshop('https://webshop.atelierby.be/m/{shop}', '4') === 'https://webshop.atelierby.be/m/4');
putenv('WEBSHOP_URL=https://env.exemple.be');
verifie('la variable d’environnement', qrmWebshopBase() === 'https://env.exemple.be');
Db::$config = ['webshopUrl' => 'https://config.exemple.be'];
verifie('config.php avant l’environnement', qrmWebshopBase() === 'https://config.exemple.be');
$GLOBALS['cles']['webshop_url'] = 'https://cle.exemple.be';
verifie('la clé erp_cles avant tout', qrmWebshopBase() === 'https://cle.exemple.be');
$GLOBALS['cles']['webshop_url'] = 'webshop sans adresse';
verifie('une valeur qui n’est pas une adresse : le défaut', qrmWebshopBase() === 'https://webshop.atelierby.be');
$GLOBALS['cles'] = []; Db::$config = []; putenv('WEBSHOP_URL');

// --- les liens Google ----------------------------------------------------------------------
$fiche = ['id' => '3', 'nom' => 'Atelier by Max & Sandra - Gosselies', 'ville' => 'Gosselies', 'note' => 4.5, 'avis' => 158,
    'placeId' => 'ChIJM9lpb6EvwkcRM2c-LVCbk_8',
    'url' => 'https://maps.google.com/?cid=18416234069906843443&g_mp=CiVnb29nbGUubWFwcy5wbGFjZXMudjEuUGxhY2VzLkdldFBsYWNlEAIYBCAA'];
$g = qrmLiensGoogle($fiche);
verifie('Maps : la fiche (?cid=), sans le suivi g_mp', $g['maps'] === 'https://maps.google.com/?cid=18416234069906843443');
verifie('l’avis : « Laisser un avis » de la fiche', $g['avis'] === 'https://search.google.com/local/writereview?placeid=ChIJM9lpb6EvwkcRM2c-LVCbk_8');
$g = qrmLiensGoogle(['nom' => 'Atelier by - Halle', 'placeId' => 'ChIJYfiSJtHJw0cRF9vyw1GdFMM', 'url' => null]);
verifie('sans cid : la recherche par placeId', $g['maps'] === 'https://www.google.com/maps/search/?api=1&query=Atelier%20by%20-%20Halle&query_place_id=ChIJYfiSJtHJw0cRF9vyw1GdFMM');
verifie('sans placeId : rien', qrmLiensGoogle(['url' => 'https://maps.google.com/?cid=1']) === null);
verifie('un placeId qui n’en est pas un : rien', qrmLiensGoogle(['placeId' => 'abc"><script>']) === null);

// --- la route -------------------------------------------------------------------------------
$GLOBALS['reputation'] = ['cible' => 4.6, 'magasins' => [$fiche, ['id' => '5', 'nom' => 'Atelier by Harmonie - Sombreffe', 'placeId' => null, 'url' => null, 'note' => null, 'avis' => 0]]];
$_GET = ['shop' => '3'];
$r = ep_dashboard_qr_codes();
verifie('le magasin', $r['magasin'] === ['id' => '3', 'nom' => 'Atelier by Max & Sandra - Gosselies', 'ville' => 'Gosselies']);
verifie('son webshop', $r['webshop']['url'] === 'https://webshop.atelierby.be/?shop=3');
verifie('ses liens Google, sa note', $r['google']['maps'] === 'https://maps.google.com/?cid=18416234069906843443' && $r['google']['note'] === 4.5 && $r['google']['nbAvis'] === 158 && $r['raison'] === null);

$_GET = ['shop' => '5'];
$r = ep_dashboard_qr_codes();
verifie('sans fiche : le webshop seul, la raison', $r['webshop']['url'] === 'https://webshop.atelierby.be/?shop=5' && $r['google'] === null && str_contains((string) $r['raison'], 'pas raccordée'));

$_GET = ['shop' => '9'];
$r = ep_dashboard_qr_codes();
verifie('un magasin absent de la réputation : le webshop, pas de Google', $r['google'] === null && $r['magasin']['nom'] === '' && $r['raison'] !== null);

$GLOBALS['reputation'] = ['indispo' => true, 'raison' => 'Les tables de réputation sont absentes de cette base.'];
$_GET = ['shop' => '3'];
$r = ep_dashboard_qr_codes();
verifie('réputation indisponible : sa raison', $r['google'] === null && $r['raison'] === 'Les tables de réputation sont absentes de cette base.');

foreach (['', 'abc', '0', '3 OR 1=1', '1234567'] as $mauvais) {
    $_GET = ['shop' => $mauvais];
    $r = ep_dashboard_qr_codes();
    verifie('shop invalide refusé : « ' . $mauvais . ' »', ($r['error'] ?? '') === 'shop manquant' && http_response_code() === 400);
    http_response_code(200);
}

// Audit complet du 05/12/2026, part 8 (le navigateur) : lus dans le source de qrcodes.js et qrcodes.css.
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/qrcodes.js');
verifie('B19 : « Lien copié » seulement si la copie a réussi ; sinon le lien sélectionné, à copier', str_contains($js, "ok = document.execCommand('copy') === true;") && str_contains($js, 'if (ok) { fait(); return; }') && str_contains($js, 'Copie refusée : copiez-le (Ctrl+C).'));
verifie('B20 : l’échec d’un PNG précédent est retiré au suivant', str_contains($js, "st.err = null;\n    st.enCours = cle + '|' + format;") && str_contains($js, 'if (!blob) {'));
verifie('D1 : pas de bouton primaire sur les trois cartes', !str_contains($js, 'btn--primary'));
verifie('D3 : la carte à 12 px', str_contains((string) file_get_contents(__DIR__ . '/../public/dashboard/qrcodes.css'), 'border-radius: 12px; background: #fff; text-align: center;'));

echo "QR codes : $ok vérifications passées" . ($ko ? ", $ko en échec" : '') . "\n";
exit($ko ? 1 : 0);
