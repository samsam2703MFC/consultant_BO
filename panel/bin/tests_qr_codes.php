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
 * Décision 22 de l'audit complet (05/12/2026) : la route lit la fiche d'UN magasin (reputationFiche, le vrai code de
 * shared/src/endpoints.php, sur une base en mémoire qui note chaque requête) ; sa réponse est celle d'avant à l'octet
 * (la route d'avant, sur ep_reputation, est gardée ici pour la comparaison), sans écriture ; la « Note Google » du rail
 * (GET /dashboard/marketing/note-google) rend ce que le rail tirait de la réputation du réseau.
 */

// --- doublures -----------------------------------------------------------------------
/** La base, en mémoire : les tables lues par la réputation (une table absente lève PDOException), chaque requête notée. */
final class Db
{
    public static array $config = [];
    /** @var array<string, list<array>> */
    public static array $t = [];
    public static array $journal = [];
    public static function config(): array { return self::$config; }
    private static function table(string $nom): array
    {
        if (!isset(self::$t[$nom])) { throw new PDOException("Table '$nom' doesn't exist"); }
        return self::$t[$nom];
    }
    /** `id = ?` comme MySQL : une colonne d'entiers compare des nombres (« 03 » trouve le 3), une colonne de texte des chaînes. */
    private static function egal(mixed $col, string $v): bool { return is_int($col) ? (is_numeric($v) && $col === (int) $v) : (string) $col === $v; }
    public static function rows(string $q, array $p = []): array
    {
        self::$journal[] = $q = (string) preg_replace('/\s+/', ' ', trim($q));
        if ($q === 'SELECT * FROM mar_avis_fiche') { return self::table('mar_avis_fiche'); }
        if ($q === 'SELECT * FROM mar_avis_fiche WHERE shop_id = ?') { return array_values(array_filter(self::table('mar_avis_fiche'), static fn ($r) => self::egal($r['shop_id'], (string) $p[0]))); }
        if (str_starts_with($q, 'SELECT id, name, city, zone, region FROM shops WHERE active = 1')) {
            $L = array_values(array_filter(self::table('shops'), static fn ($r) => (int) $r['active'] === 1));
            if (str_ends_with($q, 'AND id = ?')) { return array_values(array_filter($L, static fn ($r) => self::egal($r['id'], (string) $p[0]))); }
            if (!str_ends_with($q, 'ORDER BY name')) { throw new LogicException('requête inattendue : ' . $q); }
            usort($L, static fn ($a, $b) => strcmp($a['name'], $b['name']));
            return array_map(static fn ($r) => array_diff_key($r, ['active' => 1]), $L);
        }
        if (str_starts_with($q, "SELECT id, name, zone FROM ceo_shop WHERE status = 'Ouvert'")) {
            $L = array_values(array_filter(self::table('ceo_shop'), static fn ($r) => $r['status'] === 'Ouvert'));
            if (str_ends_with($q, 'AND id = ?')) { $L = array_values(array_filter($L, static fn ($r) => self::egal($r['id'], (string) $p[0]))); }
            elseif (!str_ends_with($q, 'ORDER BY name')) { throw new LogicException('requête inattendue : ' . $q); }
            else { usort($L, static fn ($a, $b) => strcmp($a['name'], $b['name'])); }
            return array_map(static fn ($r) => ['id' => $r['id'], 'name' => $r['name'], 'zone' => $r['zone']], $L);
        }
        if ($q === 'SELECT value FROM ceo_app_setting WHERE `key` = ?') { return array_values(array_filter(self::table('ceo_app_setting'), static fn ($r) => $r['key'] === $p[0])); }
        if (str_starts_with($q, 'SELECT cle, valeur FROM erp_cles WHERE portail IN (')) { return self::table('erp_cles'); }
        if (str_contains($q, 'FROM mar_avis WHERE')) { self::table('mar_avis'); return []; }   // les avis rapatriés : hors de la fiche
        throw new LogicException('requête inattendue : ' . $q);
    }
    public static function row(string $q, array $p = []): ?array { return self::rows($q, $p)[0] ?? null; }
    public static function exec(string $q, array $p = []): int { self::$journal[] = (string) preg_replace('/\s+/', ' ', trim($q)); throw new LogicException('écriture inattendue : ' . $q); }
}
/** Une clé d'erp_cles (le vrai erpCle de shared/src/erp_cles.php les lit toutes une fois, puis les garde : relues ici). */
function cles(array $c): void { Db::$t['erp_cles'] = array_map(static fn ($k, $v) => ['cle' => $k, 'valeur' => $v], array_keys($c), $c); erpCle(''); }
// Ce qu'ep_reputation() demande en plus de la base (l'état de la clé Google et du connecteur) : hors de la fiche.
final class GoogleApi { public static function statut(): array { return ['configure' => false]; } }
function connecteurEtat(string $id): ?array { return null; }

require __DIR__ . '/../../shared/src/endpoints.php';   // reputationFiche, reputationCible, ep_reputation, erpCle : le vrai code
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
cles(['webshop_url' => 'https://cle.exemple.be']);
verifie('la clé erp_cles avant tout', qrmWebshopBase() === 'https://cle.exemple.be');
cles(['webshop_url' => 'webshop sans adresse']);
verifie('une valeur qui n’est pas une adresse : le défaut', qrmWebshopBase() === 'https://webshop.atelierby.be');
cles([]); Db::$config = []; putenv('WEBSHOP_URL');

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
/** La base de la réputation : les magasins (dans `shops`, ou dans le miroir `ceo_shop` si `shops` manque), les fiches. */
function base(bool $shops = true, bool $fiches = true): void
{
    $M = [[2, 'Atelier by Exemplebourg', 'Exemplebourg', 1], [3, 'Atelier by Max & Sandra - Gosselies', 'Gosselies', 1],
        [4, 'Atelier by Autreville', '', 1], [5, 'Atelier by Harmonie - Sombreffe', 'Sombreffe', 1], [6, 'Atelier by Fermé', 'Ailleurs', 0]];
    Db::$t = ['ceo_app_setting' => [['key' => 'reputationCible', 'value' => '4.6']], 'mar_avis' => [], 'erp_cles' => []];
    erpCle('');
    if ($shops) { Db::$t['shops'] = array_map(static fn ($m) => ['id' => $m[0], 'name' => $m[1], 'city' => $m[2], 'zone' => 'Zone ' . $m[0], 'region' => 'Région', 'active' => $m[3]], $M); }
    Db::$t['ceo_shop'] = array_map(static fn ($m) => ['id' => (string) $m[0], 'name' => $m[1], 'zone' => $m[2], 'status' => $m[3] ? 'Ouvert' : 'Fermé'], $M);
    if ($fiches) {
        Db::$t['mar_avis_fiche'] = [
            ['shop_id' => '2', 'place_id' => 'ChIJbancFictif0000000002', 'profile_url' => null, 'rating_avg' => '4.40', 'rating_count' => 96, 'synced_at' => '2026-12-04 06:00:00'],
            ['shop_id' => '3', 'place_id' => 'ChIJM9lpb6EvwkcRM2c-LVCbk_8', 'profile_url' => 'https://maps.google.com/?cid=18416234069906843443&g_mp=CiVnb29nbGUubWFwcy5wbGFjZXMudjEuUGxhY2VzLkdldFBsYWNlEAIYBCAA', 'rating_avg' => '4.50', 'rating_count' => 158, 'synced_at' => '2026-12-04 06:00:00'],
            ['shop_id' => '4', 'place_id' => 'ChIJbancFictif0000000004', 'profile_url' => 'https://maps.google.com/?cid=1234567890123456784', 'rating_avg' => null, 'rating_count' => 0, 'synced_at' => null],
            ['shop_id' => '6', 'place_id' => 'ChIJbancFictif0000000006', 'profile_url' => null, 'rating_avg' => '3.90', 'rating_count' => 12, 'synced_at' => '2026-12-04 06:00:00'],
        ];   // le 5 : pas de fiche ; le 6 : une fiche, mais le magasin est fermé
    }
}
/** La route d'avant le 05/12/2026, mot pour mot (ep_reputation, tout le réseau, puis une ligne) : la référence de la comparaison. */
function qrAvant(): array
{
    $shop = trim((string) ($_GET['shop'] ?? ''));
    if (!preg_match('/^\d{1,6}$/', $shop) || (int) $shop <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    $r = function_exists('ep_reputation') ? ep_reputation() : ['indispo' => true, 'raison' => 'La réputation n’est pas chargée.'];
    $m = null;
    foreach (($r['magasins'] ?? []) as $x) { if (is_array($x) && (string) ($x['id'] ?? '') === $shop) { $m = $x; break; } }
    $google = null; $raison = null;
    if (!empty($r['indispo'])) { $raison = (string) ($r['raison'] ?? 'Les avis Google sont indisponibles.'); }
    elseif ($m === null) { $raison = 'Ce magasin n’est pas dans la liste des magasins ouverts.'; }
    elseif (($g = qrmLiensGoogle($m)) === null) { $raison = 'La fiche Google du magasin n’est pas raccordée (Marketing › Avis Google).'; }
    else { $google = $g + ['note' => isset($m['note']) ? (float) $m['note'] : null, 'nbAvis' => (int) ($m['avis'] ?? 0)]; }
    return ['magasin' => ['id' => $shop, 'nom' => $m !== null ? (string) ($m['nom'] ?? '') : '', 'ville' => $m !== null ? (string) ($m['ville'] ?? '') : ''],
        'webshop' => ['url' => qrmLienWebshop(qrmWebshopBase(), $shop)], 'google' => $google, 'raison' => $raison];
}
/** Les requêtes faites par `$f`, comme sur une requête HTTP neuve (les clés d'erp_cles ne sont pas encore lues). */
function requetes(callable $f): array { erpCle(''); Db::$journal = []; $f(); return Db::$journal; }

base();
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
verifie('un magasin absent de la réputation : le webshop, pas de Google', $r['google'] === null && $r['magasin']['nom'] === '' && $r['raison'] === 'Ce magasin n’est pas dans la liste des magasins ouverts.');

base(true, false);
$_GET = ['shop' => '3'];
$r = ep_dashboard_qr_codes();
verifie('réputation indisponible : sa raison', $r['google'] === null && $r['raison'] === 'Les tables de réputation sont absentes de cette base.');
base();

foreach (['', 'abc', '0', '3 OR 1=1', '1234567'] as $mauvais) {
    $_GET = ['shop' => $mauvais];
    $r = ep_dashboard_qr_codes();
    verifie('shop invalide refusé : « ' . $mauvais . ' »', ($r['error'] ?? '') === 'shop manquant' && http_response_code() === 400);
    http_response_code(200);
}

// --- décision 22 : la fiche d'un seul magasin, la même réponse ---------------------------------
// 2, 3 : une fiche ; 4 : une fiche sans note ; 5 : pas de fiche ; 6 : fermé ; 99 : inconnu ; 03 : un autre écrit du 3.
$CAS = ['2', '3', '4', '5', '6', '99', '03'];
$HUIT = ['id', 'nom', 'ville', 'note', 'avis', 'placeId', 'url', 'synchro'];
foreach ([['shops', true], ['ceo_shop (shops manque)', false]] as [$nomBase, $avecShops]) {
    base($avecShops);
    $reseau = ep_reputation();
    foreach ($CAS as $id) {
        $ligne = null;
        foreach ($reseau['magasins'] as $x) { if ($x['id'] === $id) { $ligne = array_intersect_key($x, array_flip($HUIT)); } }
        $f = reputationFiche($id);
        verifie("reputationFiche($id) = la ligne d’ep_reputation, les huit clés, dans l’ordre ($nomBase)", $f === $ligne && ($f === null || array_keys($f) === $HUIT));
        $_GET = ['shop' => $id];
        verifie("la réponse de la route, à l’octet, magasin $id ($nomBase)", json_encode(ep_dashboard_qr_codes()) === json_encode(qrAvant()));
    }
}
verifie('un magasin ouvert a sa fiche, un fermé ou un inconnu n’en a pas', reputationFiche('3') !== null && reputationFiche('6') === null && reputationFiche('99') === null && reputationFiche('03') === null);
foreach ([[true, false], [false, false]] as [$avecShops, $avecFiches]) {
    base($avecShops, $avecFiches);
    foreach (['3', '99'] as $id) {
        $_GET = ['shop' => $id];
        $r = ep_dashboard_qr_codes();
        verifie("tables de réputation absentes, magasin $id : la même réponse, la même raison", json_encode($r) === json_encode(qrAvant()) && $r['raison'] === 'Les tables de réputation sont absentes de cette base.');
    }
}
base();
$_GET = ['shop' => '3'];
$avant = requetes('qrAvant'); $apres = requetes('ep_dashboard_qr_codes');
$CLES = 'SELECT cle, valeur FROM erp_cles WHERE portail IN (' . implode(', ', array_fill(0, count(ERP_CLES_PORTAILS), '?')) . ')';
verifie('la route : trois lectures (la fiche du magasin, le magasin, l’adresse du webshop dans erp_cles)', $apres === ['SELECT * FROM mar_avis_fiche WHERE shop_id = ?', 'SELECT id, name, city, zone, region FROM shops WHERE active = 1 AND id = ?', $CLES]);
verifie('avant : toutes les fiches, tous les magasins, les avis du réseau', in_array('SELECT * FROM mar_avis_fiche', $avant, true) && count(array_filter($avant, static fn ($q) => str_contains($q, 'FROM mar_avis WHERE'))) === 5 && count($avant) > count($apres));
base(false);
verifie('sans `shops` : le miroir ceo_shop, une ligne', requetes('ep_dashboard_qr_codes') === ['SELECT * FROM mar_avis_fiche WHERE shop_id = ?', 'SELECT id, name, city, zone, region FROM shops WHERE active = 1 AND id = ?', "SELECT id, name, zone FROM ceo_shop WHERE status = 'Ouvert' AND id = ?", $CLES]);
$src = (string) file_get_contents(__DIR__ . '/../src/qr_magasin.php');
$fn = (string) file_get_contents(__DIR__ . '/../../shared/src/endpoints.php');
$corps = substr($fn, (int) strpos($fn, 'function reputationFiche('), 1700);
verifie('aucune écriture : ni la route ni reputationFiche n’appellent ep_reputation, Db::exec ou le connecteur',
    !preg_match('/\bep_reputation\(\)|Db::exec|connecteur|settingEcrire/', (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $src))
    && !preg_match('/Db::exec|connecteurEtat|GoogleApi|INSERT|UPDATE|DELETE|CREATE/', substr($corps, 0, (int) strpos($corps, "\n}\n"))));

// --- décision 22, le rail : GET /dashboard/marketing/note-google --------------------------------
foreach ([['shops', true], ['ceo_shop', false]] as [$nomBase, $avecShops]) {
    base($avecShops);
    $reseau = ep_reputation();
    foreach ($CAS as $id) {
        // Ce que le rail tirait de /marketing/avis : la ligne du magasin (note, avis) et la cible du réseau.
        $m = null; foreach ($reseau['magasins'] as $x) { if ($x['id'] === $id) { $m = $x; } }
        $_GET = ['shop' => $id];
        $r = ep_dashboard_note_google();
        verifie("la note du rail, magasin $id ($nomBase) : la note, les avis et la cible de la réputation, rien d’autre",
            $r === ['note' => $m['note'] ?? null, 'avis' => $m['avis'] ?? 0, 'cible' => $reseau['cible']]);
    }
}
base();
$_GET = ['shop' => '3'];
verifie('magasin 3 : 4,5 sur 158 avis, cible 4,6', ep_dashboard_note_google() === ['note' => 4.5, 'avis' => 158, 'cible' => 4.6]);
verifie('trois lectures, aucune écriture', requetes('ep_dashboard_note_google') === ['SELECT * FROM mar_avis_fiche WHERE shop_id = ?', 'SELECT id, name, city, zone, region FROM shops WHERE active = 1 AND id = ?', 'SELECT value FROM ceo_app_setting WHERE `key` = ?']);
Db::$t['ceo_app_setting'] = [['key' => 'reputationCible', 'value' => '7']];
verifie('une cible hors de 1 à 5 : 4,5, comme la réputation', ep_dashboard_note_google()['cible'] === 4.5 && ep_reputation()['cible'] === 4.5);
Db::$t['ceo_app_setting'] = [];
verifie('aucune cible réglée : 4,5', reputationCible() === 4.5);
base(true, false);
$r = ep_dashboard_note_google(); $reseau = ep_reputation();
verifie('tables de réputation absentes : indispo et la raison de la réputation', $r === ['indispo' => true, 'raison' => $reseau['raison'], 'note' => null, 'avis' => 0, 'cible' => 4.6] && $reseau['indispo'] === true);
base();
foreach (['', 'abc', '0', '3 OR 1=1', '1234567'] as $mauvais) {
    $_GET = $mauvais === '' ? [] : ['shop' => $mauvais];
    $r = ep_dashboard_note_google();
    verifie('note du rail, shop invalide refusé : « ' . $mauvais . ' »', $r === ['error' => 'shop manquant'] && http_response_code() === 400);
    http_response_code(200);
}
$dm = (string) file_get_contents(__DIR__ . '/../src/dashboard_marketing.php');
verifie('la route est sous /dashboard/marketing (dmRoute), en GET', str_contains($dm, "if (\$method === 'GET' && \$path === '/dashboard/marketing/note-google') { return ep_dashboard_note_google(); }"));
$dash = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');
verifie('le rail lit la note de son magasin, plus la réputation du réseau', !str_contains($dash, "'/marketing/avis'")
    && str_contains($dash, "function cheminNoteG() { return '/dashboard/marketing/note-google?shop=' + encodeURIComponent(S.shop); }")
    && str_contains($dash, 'if (avecRail()) {') && str_contains($dash, 'lireAux(cleNoteG(), cheminNoteG(), force);'));
verifie('la carte du rail dit les mêmes choses', str_contains($dash, "m.indispo ? esc(m.raison || 'réputation indisponible') : 'pas de fiche Google raccordée'")
    && str_contains($dash, '<div class="k">Note Google<em>${fN(m.avis || 0)} avis</em></div><div class="v">${nf(m.note, 1)}'));
verifie('GET /marketing/avis reste au Marketing (ep_reputation)', str_contains((string) file_get_contents(__DIR__ . '/../../shared/public/api/index.php'), "\$path === '/marketing/avis'                    => ep_reputation(),"));

// Audit complet du 05/12/2026, part 8 (le navigateur) : lus dans le source de qrcodes.js et qrcodes.css.
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/qrcodes.js');
verifie('B19 : « Lien copié » seulement si la copie a réussi ; sinon le lien sélectionné, à copier', str_contains($js, "ok = document.execCommand('copy') === true;") && str_contains($js, 'if (ok) { fait(); return; }') && str_contains($js, 'Copie refusée : copiez-le (Ctrl+C).'));
verifie('B20 : l’échec d’un PNG précédent est retiré au suivant', str_contains($js, "st.err = null;\n    st.enCours = cle + '|' + format;") && str_contains($js, 'if (!blob) {'));
verifie('D1 : pas de bouton primaire sur les trois cartes', !str_contains($js, 'btn--primary'));
verifie('D3 : la carte à 12 px', str_contains((string) file_get_contents(__DIR__ . '/../public/dashboard/qrcodes.css'), 'border-radius: 12px; background: #fff; text-align: center;'));

echo "QR codes : $ok vérifications passées" . ($ko ? ", $ko en échec" : '') . "\n";
exit($ko ? 1 : 0);
