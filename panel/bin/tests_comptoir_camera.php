#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start();

/**
 * Tests de la caméra du comptoir (panel/src/comptoir_calcul.php, comptoir_ia.php, comptoir_photos.php, comptoir_camera.php, 28/12/2026) — sans
 * réseau, base SQLite en mémoire, horloge fixée, IA et TF Buddy en doublure.
 *
 *   php panel/bin/tests_comptoir_camera.php
 *
 * Le calcul (comptage retenu, réassort, fournée, écart, besoin, alerte, visuel, justesse) ; les images (recadrage, empreinte,
 * refus) ; puis le chemin entier : la caméra dépose une photo, l'horloge la lit, le stock est comparé, l'alerte part, le
 * magasin répond, recompte, envoie au stock ; le mappage du siège ; les droits ; le ménage.
 */

date_default_timezone_set('Europe/Brussels');
if (!extension_loaded('pdo_sqlite') || !extension_loaded('gd')) { fwrite(STDERR, "pdo_sqlite et gd sont nécessaires\n"); exit(1); }

// --- doublures -----------------------------------------------------------------------
final class Db
{
    private static ?PDO $p = null;
    public static function pdo(): PDO
    {
        if (self::$p === null) { self::$p = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
        return self::$p;
    }
    private static function go(string $q, array $a): PDOStatement
    {
        // Le SQL de création de MySQL, ramené à celui de SQLite.
        if (str_starts_with($q, 'CREATE TABLE')) {
            $q = preg_replace(['/ ENGINE=.*$/', '/INT NOT NULL AUTO_INCREMENT PRIMARY KEY/', '/,\s*UNIQUE KEY \w+ (\([^)]*\))/', '/,\s*KEY \w+ \([^)]*\)/'], ['', 'INTEGER PRIMARY KEY AUTOINCREMENT', ', UNIQUE $1', ''], $q);
        }
        $s = self::pdo()->prepare($q); $s->execute($a); return $s;
    }
    public static function rows(string $q, array $a = []): array { return self::go($q, $a)->fetchAll(); }
    public static function row(string $q, array $a = []): ?array { $r = self::go($q, $a)->fetch(); return $r === false ? null : $r; }
    public static function exec(string $q, array $a = []): int
    {
        if (str_starts_with($q, 'INSERT INTO ceo_app_setting')) { $GLOBALS['reglages'][$a[0]] = json_decode($a[1], true); return 1; }
        return self::go($q, $a)->rowCount();
    }
}
final class Anthropic
{
    public static array $rep = []; public static array $vus = [];
    public static function config(): array { return ['modele' => 'essai']; }
    public static function configured(): bool { return true; }
    public static function lireImages(array $c, array $s, string $m = '', int $max = 6000, string $e = 'medium', int $d = 60): array
    {
        self::$vus[] = $c;
        $r = array_shift(self::$rep);
        if (is_string($r)) { return ['json' => null, 'erreur' => $r, 'modele' => 'essai', 'usage' => null]; }
        return ['json' => $r, 'erreur' => null, 'modele' => 'essai', 'usage' => ['input_tokens' => 1000, 'output_tokens' => 50]];
    }
}
$GLOBALS['reglages'] = ['visitesJeton' => 'horloge']; $GLOBALS['push'] = []; $GLOBALS['ident'] = null; $GLOBALS['mode'] = 'ouvert'; $GLOBALS['stockTfb'] = []; $GLOBALS['panne'] = false;
$GLOBALS['ventes'] = []; $GLOBALS['retraits'] = []; $GLOBALS['jete'] = []; $GLOBALS['smin'] = 0; $GLOBALS['limite'] = null; $GLOBALS['corps'] = [];
$GLOBALS['prev'] = [7 => 10, 8 => 10, 9 => 10, 10 => 12, 11 => 12, 12 => 12, 13 => 6, 14 => 6, 15 => 6, 16 => 6, 17 => 4];
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['reglages'][$k] ?? $d; }
function body(): array { return $GLOBALS['corps']; }
function pushDiffuser(string $shop, array $c): array { $GLOBALS['push'][] = [$shop, $c]; return []; }
function accesIdentite(): ?array { return $GLOBALS['ident']; }
function accesMode(): string { return $GLOBALS['mode']; }
function accesMagasins(): array { return ['3' => 'Gosselies', '4' => 'Halle']; }
function gpHeure(mixed $t): ?float { return is_string($t) && preg_match('/^(\d{1,2}):(\d{2})$/', $t, $m) ? (int) $m[1] + (int) $m[2] / 60 : null; }
function gpHhmm(float $h): string { $m = (int) round($h * 60); return sprintf('%02d:%02d', intdiv($m, 60), $m % 60); }
function gpCatalogue(): array { return ['produits' => [1610006 => ['nom' => 'Croissant'], 1610009 => ['nom' => 'Croissants (x4)'], 1500001 => ['nom' => 'Pain au chocolat']]]; }
function pfCalcul(int $s, string $j, int &$c, int $b): array
{
    if ($GLOBALS['panne']) { throw new RuntimeException('panel muet'); }
    return ['A' => null, 'base' => ['produits' => [1610006 => ['h' => $GLOBALS['prev'], 'catCle' => 'vien']]], 'pf' => ['heureMax' => []], 'gp' => ['regles' => ['avance' => 45]],
        'smin' => $GLOBALS['smin'] > 0 ? [1610006 => ['q' => $GLOBALS['smin'], 'limite' => null]] : [],
        'jp' => ['params' => ['cuissons' => [['id' => 'a', 'de' => '06:00'], ['id' => 'b', 'de' => '11:00'], ['id' => 'c', 'de' => '14:00']], 'categories' => ['vien' => ['cuissons' => ['a', 'b', 'c'], 'plaque' => 10, 'limite' => $GLOBALS['limite']]]]]];
}
function pfVentesJour(int $s, string $j, int &$c, int $b, ?array $A = null): ?array { return ['h' => $GLOBALS['ventes'], 'hRetraits' => $GLOBALS['retraits']]; }
function invLignes(int $s, string $d, string $a): array { return $GLOBALS['jete']; }
function pdtStockLu(int $s): array { return [$GLOBALS['stockTfb'], null]; }
function achIllisible($r, string $q): array { http_response_code(502); return ['error' => $q]; }
function pdtCompterStock(int $s, int $id, array $b): array { $GLOBALS['envoye'][] = [$s, $id, $b]; return $GLOBALS['repStock'] ?? ['ok' => true, 'stock' => (float) $b['compte']]; }

require __DIR__ . '/../src/comptoir_camera.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, mixed $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; } else { $ko++; echo "  KO  $nom" . ($detail !== '' ? ' — ' . (is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE)) : '') . "\n"; }
}
$R = CAM_REGLES;

echo "Le comptage retenu\n";
$bon = ['lisible' => true, 'bac_cache' => false, 'personne_visible' => false, 'quantite' => 12, 'empile' => false, 'confiance' => 'haute', 'visuel' => 'conforme', 'raison' => 'aucune', 'note' => ''];
verifie('une photo nette compte, un bac vide aussi', camRetenu($bon) === [true, ''] && camRetenu(['quantite' => 0] + $bon) === [true, '']);
verifie('illisible, caché, peu sûr, nombre absurde : écartés, avec la raison', camRetenu(['lisible' => false] + $bon)[1] === 'illisible' && camRetenu(['bac_cache' => true] + $bon)[1] === 'cache'
    && camRetenu(['confiance' => 'faible'] + $bon)[1] === 'confiance' && camRetenu(['quantite' => -1] + $bon)[1] === 'nombre' && camRetenu(['quantite' => 900] + $bon)[1] === 'nombre');

echo "Le nombre face aux ventes\n";
$suite = static function (array $pas, array $e) use ($R): array { $tous = []; foreach ($pas as [$c, $t, $v]) { [$e, $f] = camRapproche($e, $c, $t, $v, 0.0, $R); $x = []; foreach ($f as $k) { $x[$k['sorte']] = $k['q'] ?? null; } $tous[] = $x;   // un fait sans quantité compte aussi
     } return [$e, $tous]; };
[$e, $f] = $suite([[24, 7.0, 0], [20, 7.5, 4], [15, 8.0, 9]], camEtatNeuf('j'));
verifie('vendu = parti : aucun fait, l’attendu suit les tickets', $f === [[], [], []] && camAttendu($e, 9, 0) === 15.0);
verifie('le jeté se déduit aussi', camAttendu($e, 9, 3) === 12.0);
[$e, $f] = $suite([[24, 7.0, 0], [16, 7.1, 0], [16, 7.2, 0], [16, 7.3, 8], [16, 7.4, 8]], camEtatNeuf('j'));
verifie('des tickets en retard de dix minutes : ni écart, ni fausse fournée', $f === [[], [], [], [], []] && $e['recompte'] === null && $e['ecart'] === 0, $f);
[$e, $f] = $suite([[24, 7.0, 0], [14, 7.1, 0], [14, 7.2, 0], [14, 7.3, 0]], camEtatNeuf('j'));
verifie('dix pièces parties sans vente, trois comptages de suite : on demande de recompter, une fois', array_keys($f[3]) === ['recompte'] && $e['recompte'] === 7.3 && $f[2] === [], $f);
[$e2, $f2] = $suite([[14, 7.4, 10]], $e);
verifie('les tickets arrivent : la demande s’efface', $e2['recompte'] === null && $e2['ecart'] === 0);
[$e3] = $suite([[14, 7.6, 0], [14, 7.81, 0]], $e);
verifie('sans réponse après 30 minutes, le nombre de la caméra devient le départ', $e3['recompte'] === null && camAttendu($e3, 0, 0) === 14.0, $e3);
$e4 = camRecompte($e, 22, 7.5, 1, 0);
verifie('le recomptage à la main devient le départ', camAttendu($e4, 3, 0) === 20.0 && $e4['recompte'] === null);
[$e, $f] = $suite([[8, 10.0, 40], [28, 10.1, 40]], camEtatNeuf('j'));
verifie('le nombre bondit : une fournée est arrivée', $f[1] === ['fournee' => 20], $f);
[$e, $f] = $suite([[8, 10.0, 40], [28, 10.1, 40]], ['reserve' => 12] + camEtatNeuf('j'));
verifie('le bond prend d’abord dans la réserve', $f[1] === ['reserve' => 12, 'fournee' => 8] && $e['reserve'] === 0, $f);
[$e, $f] = $suite([[20, 9.0, 0], [21, 9.1, 0], [20, 9.2, 0], [22, 9.3, 0]], camEtatNeuf('j'));
verifie('une ou deux pièces de tremblement ne font pas une fournée', $f === [[], [], [], []]);
verifie('un nouveau jour repart à zéro', camEtatDuJour(['jour' => 'hier', 'reserve' => 9] + camEtatNeuf('hier'), 'j')['reserve'] === 0 && camEtatDuJour(['reserve' => 9] + camEtatNeuf('j'), 'j')['reserve'] === 9);

echo "Faut-il enfourner ?\n";
$h = [9 => 10, 10 => 12, 11 => 12, 12 => 12, 13 => 6, 14 => 6, 15 => 6]; $p = ['avance' => 45, 'smin' => 0, 'limite' => null, 'plaque' => 10, 'cuissons' => [6.0, 11.0, 14.0]];
$b = camBesoin(6, $h, [], 10.0, $p, $R);
verifie('6 au comptoir à 10 h, 12 vendus par heure : manque vers 10 h 30, il est temps', $b['du'] && abs($b['manque'] - 10.5) < 0.09, $b);
verifie('la quantité couvre jusqu’à la cuisson suivante, arrondie à la plaque', $b['enfourner'] === 40 && $b['plaques'] === 4 && $b['pour'] === 14.0, $b);
verifie('sans plaque réglée : le nombre juste', camBesoin(6, $h, [], 10.0, ['plaque' => null] + $p, $R)['enfourner'] === 34, camBesoin(6, $h, [], 10.0, ['plaque' => null] + $p, $R));
$b = camBesoin(30, $h, [], 9.0, $p, $R);
verifie('le manque est à plus d’une heure : prévu, pas encore dit', !$b['du'] && $b['manque'] !== null && $b['manque'] > 11, $b);
verifie('assez jusqu’au soir : rien', camBesoin(80, $h, [], 10.0, $p, $R)['manque'] === null);
verifie('une fournée annoncée qui couvre le manque : pas d’alerte', !camBesoin(12, $h, [['t' => 10.75, 'q' => 60]], 10.0, $p, $R)['du']);
verifie('annoncée trop tard pour le manque : l’alerte reste, la quantité en tient compte', ($x = camBesoin(6, $h, [['t' => 10.75, 'q' => 20]], 10.0, $p, $R))['du'] && $x['enfourner'] < 40, $x);
verifie('le stock minimum avance l’alerte', camBesoin(20, $h, [], 10.0, ['smin' => 8] + $p, $R)['manque'] < camBesoin(20, $h, [], 10.0, $p, $R)['manque']);
$b = camBesoin(2, $h, [], 15.0, ['limite' => 14.5] + $p, $R);
verifie('après la dernière recuisson : le manque se dit, rien à enfourner', $b['tard'] && $b['enfourner'] === 0 && !$b['du'], $b);
verifie('la fournée sortirait après la dernière vente : rien à enfourner', camBesoin(0, $h, [], 15.5, $p, $R)['enfourner'] === 0);
verifie('sans prévision ou après la dernière vente : rien', camBesoin(0, [], [], 10.0, $p, $R)['manque'] === null && camBesoin(0, $h, [], 16.0, $p, $R)['manque'] === null);

echo "L'alerte et le visuel\n";
$du = ['du' => true, 'manque' => 10.5, 'enfourner' => 20]; $rien = ['du' => false, 'manque' => null, 'enfourner' => 0];
[$e, $a1] = camDecideAlerte(camEtatNeuf('j'), $du, 10.0, false, $R); [$e, $a2] = camDecideAlerte($e, $du, 10.1, false, $R);
verifie('elle part au deuxième manque de suite', !$a1 && $a2);
verifie('déjà ouverte, en silence, ou à recompter : elle ne part pas', !camDecideAlerte($e, $du, 10.2, true, $R)[1] && !camDecideAlerte(['silence' => 11.0] + $e, $du, 10.2, false, $R)[1] && !camDecideAlerte(['recompte' => 10.0] + $e, $du, 10.2, false, $R)[1]);
verifie('le silence finit', camDecideAlerte(['silence' => 11.0] + $e, $du, 11.0, false, $R)[1]);
verifie('le stock remonte : elle se ferme', camDecideAlerte($e, $rien, 10.3, true, $R)[2] === true);
$v = camEtatNeuf('j'); $s = []; foreach ([['a_revoir', 'trop_cuit'], ['a_revoir', 'trop_cuit'], ['a_revoir', 'trop_cuit'], ['conforme', ''], ['a_revoir', 'trop_cuit'], ['a_revoir', 'trop_cuit']] as [$x, $y]) { [$v, $z] = camDecideVisuel($v, $x, $y); $s[] = $z; }
verifie('le visuel se dit à la deuxième lecture, une seule fois', $s === [false, true, false, false, false, false], $s);
$j = camJustesse([[12, 12], [11, 12], [10, 12], [22, 20], [23, 20]]);
verifie('la justesse : une pièce près jusqu’à 12, 10 % au-delà', $j['n'] === 5 && $j['justes'] === 3 && $j['pct'] === 60, $j);
verifie('les heures se lisent', camHeure(10.25) === '10 h 15' && camHeure(9.0) === '9 h');

echo "Les images\n";
/** Un bac : un fond, des croissants (des ronds). $sauf : ceux qui manquent. */
$bac = static function (int $n, int $clair = 0): GdImage {
    $i = imagecreatetruecolor(800, 600); imagefill($i, 0, 0, imagecolorallocate($i, 90 + $clair, 80 + $clair, 70 + $clair));
    for ($k = 0; $k < $n; $k++) { imagefilledellipse($i, 80 + ($k % 6) * 128, 80 + intdiv($k, 6) * 110, 100, 60, imagecolorallocate($i, 200 + min(40, $clair), 140 + $clair, 60 + $clair)); }
    return $i;
};
verifie('le même bac, un peu plus de lumière : pareil', camPareil(camEmpreinte($bac(12)), camEmpreinte($bac(12))) && camPareil(camEmpreinte($bac(12)), camEmpreinte($bac(12, 8))));
verifie('un seul croissant en moins sur 24 : différent', !camPareil(camEmpreinte($bac(24)), camEmpreinte($bac(23))));
verifie('sans empreinte d’avant : différent', !camPareil('', camEmpreinte($bac(1))));
$z = camRecadre($bac(12), ['x' => 0.5, 'y' => 0.0, 'l' => 0.5, 'h' => 0.5]);
verifie('le recadrage garde la zone seule', imagesx($z) === 400 && imagesy($z) === 300);
$g = imagecreatetruecolor(3288, 1850); $gz = camRecadre($g, ['x' => 0.0, 'y' => 0.0, 'l' => 1.0, 'h' => 1.0]);
verifie('une grande photo est réduite', imagesx($gz) === CAM_COTE_IA);
verifie('ce qui n’est pas une image est refusé', camImage(str_repeat('x', 500)) === null && camImage('') === null && camImage("<?php echo 1;" . str_repeat(' ', 200)) === null);
verifie('une zone hors de l’image, trop petite ou incomplète est refusée', camZone(['x' => 0.9, 'y' => 0, 'l' => 0.3, 'h' => 0.3]) === null && camZone(['x' => 0, 'y' => 0, 'l' => 0.01, 'h' => 0.5]) === null && camZone(['x' => 0]) === null && camZone('non') === null);

echo "Le siège : caméra, mappage\n";
$tmp = sys_get_temp_dir() . '/comptoir-' . bin2hex(random_bytes(5)); mkdir($tmp . '/sftp', 0700, true);
$GLOBALS['cam_dossier'] = $tmp . '/prive'; $GLOBALS['cam_sftp'] = $tmp . '/sftp';
$a = static fn (string $hm): int => (int) strtotime('2026-12-14 ' . $hm . ':00');
$regle = static function (string $hm) use ($a): int { return $GLOBALS['cam_maintenant'] = $a($hm); };
$appel = static function (string $m, string $p, array $corps = [], array $get = []) { http_response_code(200); $GLOBALS['corps'] = $corps; $_GET = $get; $r = camRoute($m, $p); return [http_response_code() ?: 200, $r]; };
$regle('07:00');
[, $r] = $appel('POST', '/comptoir-camera/cameras', ['shop' => 3, 'nom' => 'Viennoiseries']); $cam = $r['id'] ?? 0;
verifie('une caméra s’ajoute', $cam === 1, $r);
verifie('ni magasin inconnu, ni nom vide', isset($appel('POST', '/comptoir-camera/cameras', ['shop' => 99, 'nom' => 'x'])[1]['error']) && isset($appel('POST', '/comptoir-camera/cameras', ['shop' => 3, 'nom' => ' '])[1]['error']));
$du = 'data:image/jpeg;base64,' . base64_encode(camJpeg($bac(12)));
verifie('la photo de réglage envoyée par l’écran est gardée', ($appel('POST', "/comptoir-camera/cameras/$cam/photo-reglage", ['photo' => $du])[1]['ok'] ?? false) && is_file($tmp . "/prive/reglage/$cam.jpg"));
Anthropic::$rep[] = ['bacs' => [['vu' => 'croissants', 'produit_id' => 1610006, 'gauche' => 0, 'haut' => 0, 'droite' => 1000, 'bas' => 1000, 'quantite' => 12, 'confiance' => 'haute'],
    ['vu' => 'inconnu', 'produit_id' => 777, 'gauche' => 100, 'haut' => 100, 'droite' => 400, 'bas' => 400, 'quantite' => 3, 'confiance' => 'faible'], ['vu' => 'vide', 'produit_id' => 0, 'gauche' => 500, 'haut' => 500, 'droite' => 500, 'bas' => 500, 'quantite' => 0, 'confiance' => 'faible']]];
$r = $appel('POST', "/comptoir-camera/cameras/$cam/proposer")[1];
verifie('l’IA propose les bacs ; un produit hors catalogue reste à choisir, une zone vide est écartée', count($r['bacs'] ?? []) === 2 && $r['bacs'][0]['produit'] === 1610006 && $r['bacs'][1]['produit'] === null, $r);
verifie('la proposition n’enregistre rien', Db::rows('SELECT id FROM panel_cam_bac') === []);
$croissant = ['nom' => 'Croissants', 'produit' => 1610006, 'autres' => [['id' => 1610009, 'pieces' => 4]], 'zone' => ['x' => 0, 'y' => 0, 'l' => 1, 'h' => 1], 'de' => '06:00', 'a' => '19:00', 'actif' => true, 'alertes' => true];
$put = static fn (array $l) => $appel('PUT', "/comptoir-camera/cameras/$cam/bacs", ['bacs' => $l]);
verifie('refusés : produit inconnu, sans zone, heures à l’envers, pièces nulles', $put([['produit' => 5] + $croissant])[0] === 422 && $put([['zone' => null] + $croissant])[0] === 422 && $put([['de' => '20:00'] + $croissant])[0] === 422 && $put([['autres' => [['id' => 1610009, 'pieces' => 0]]] + $croissant])[0] === 422);
verifie('un produit dans deux bacs est refusé : ses ventes compteraient deux fois', $put([$croissant, ['nom' => 'B', 'produit' => 1610009, 'autres' => []] + $croissant])[0] === 422 && Db::rows('SELECT id FROM panel_cam_bac') === []);
$r = $put([$croissant])[1]; $bid = $r['bacs'][0] ?? 0;
verifie('le mappage s’enregistre', $bid === 1 && camProduits(camBac($bid)) === [1610006 => 1.0, 1610009 => 4.0], $r);
$ranger = static fn (array $x, int $pid = 1610006) => $appel('POST', "/comptoir-camera/bibliotheque/$pid", $x);
verifie('une photo entre dans la bibliothèque depuis la photo de réglage, une seule fois', ($ranger(['bac' => $bid, 'nombre' => 12, 'montree' => true])[1]['ok'] ?? false) && $ranger(['bac' => $bid, 'nombre' => 12])[0] === 409);
verifie('refusés : sans nombre, « à revoir » sans raison, produit hors catalogue, pas une image', $ranger(['photo' => $du])[0] === 422 && $ranger(['photo' => $du, 'nombre' => 3, 'visuel' => 'a_revoir'])[0] === 422 && $ranger(['photo' => $du, 'nombre' => 3], 5)[0] === 404 && $ranger(['photo' => 'data:image/jpeg;base64,eHh4', 'nombre' => 3])[0] === 422);
$photo = static fn (int $n) => 'data:image/jpeg;base64,' . base64_encode(camJpeg($bac($n)));
foreach ([5, 6, 7, 8] as $n) { $ranger(['photo' => $photo($n), 'nombre' => $n, 'montree' => true] + ($n === 8 ? ['visuel' => 'a_revoir', 'raison' => 'trop_cuit'] : [])); }
$ranger(['photo' => $photo(9), 'nombre' => 9]); $ranger(['photo' => $photo(2), 'nombre' => 2, 'montree' => true], 1500001);
$x = camExemples(1610006, $bid);
verifie('quatre exemples au plus par lecture, celui du même bac d’abord, le produit seul', count($x) === 4 && array_column($x, 'nombre') === [12, 8, 7, 6] && $x[1]['raison'] === 'trop_cuit', array_column($x, 'nombre'));
$t9 = (int) Db::row('SELECT id FROM panel_cam_exemple WHERE nombre = 9')['id']; $t12 = (int) Db::row('SELECT id FROM panel_cam_exemple WHERE nombre = 12')['id'];
Anthropic::$rep[] = ['quantite' => 8] + $bon; $r = $appel('POST', "/comptoir-camera/exemples/$t9/essai")[1];
$j = array_column($appel('GET', '/comptoir-camera/bibliotheque')[1]['produits'], null, 'id')[1610006];
verifie('un témoin se vérifie : le nombre de l’IA contre le vrai', $r['ia'] === 8 && $r['nombre'] === 9 && $j['photos'] === 6 && $j['montrees'] === 5 && $j['justesse']['n'] === 1 && $j['justesse']['pct'] === 100, $j);
Anthropic::$vus = []; Anthropic::$rep[] = $bon; $appel('POST', "/comptoir-camera/exemples/$t12/essai");
$b64 = base64_encode(file_get_contents($tmp . '/prive/bibliotheque/' . Db::row('SELECT photo FROM panel_cam_exemple WHERE id = ?', [$t12])['photo']));
verifie('une photo vérifiée n’est pas aussi montrée en exemple', count(array_filter(Anthropic::$vus[0], static fn ($b) => $b['type'] === 'image' && $b['source']['data'] === $b64)) === 1);
verifie('une photo se corrige et se retire, fichier compris', $appel('PUT', "/comptoir-camera/exemples/$t9", ['nombre' => 10])[0] === 200 && (int) Db::row('SELECT nombre n FROM panel_cam_exemple WHERE id = ?', [$t9])['n'] === 10 && $appel('PUT', "/comptoir-camera/exemples/$t9", ['nombre' => 'x'])[0] === 422
    && ($np = count(glob("$tmp/prive/bibliotheque/*/*.jpg"))) === 7 && $appel('DELETE', "/comptoir-camera/exemples/$t9")[0] === 200 && count(glob("$tmp/prive/bibliotheque/*/*.jpg")) === 6 && $appel('DELETE', "/comptoir-camera/exemples/$t9")[0] === 404);
Anthropic::$rep[] = ['quantite' => 11] + $bon; $r = $appel('POST', "/comptoir-camera/bacs/$bid/essai", ['photo' => $du])[1];
verifie('l’essai compte sans rien enregistrer', ($r['lecture']['quantite'] ?? null) === 11 && $r['retenu'] && Db::rows('SELECT id FROM panel_cam_releve') === []);
$GLOBALS['ident'] = ['role' => 'franchise', 'shops' => ['3']];
verifie('un magasin n’entre pas dans les réglages', $appel('GET', '/comptoir-camera/reglages')[0] === 403 && $appel('PUT', "/comptoir-camera/cameras/$cam/bacs", ['bacs' => []])[0] === 403 && $ranger(['photo' => $du, 'nombre' => 3])[0] === 403 && $appel('GET', '/comptoir-camera/exemples/1/photo')[0] === 403);
$GLOBALS['ident'] = null; $GLOBALS['mode'] = 'console';
verifie('personne non plus sans session, hors du mode ouvert', $appel('GET', '/comptoir-camera/reglages')[0] === 403);
$GLOBALS['mode'] = 'ouvert';

echo "La réception\n";
$jeton = $appel('POST', "/comptoir-camera/cameras/$cam/jeton")[1]['jeton'];
verifie('le jeton n’est gardé qu’en empreinte', strlen($jeton) === 64 && Db::row('SELECT jeton_hash h FROM panel_cam_camera WHERE id = 1')['h'] === hash('sha256', $jeton));
$poster = static function (string $bin, string $j) { http_response_code(200); $_SERVER['HTTP_X_CAMERA_JETON'] = $j; $r = camRecevoir($bin); unset($_SERVER['HTTP_X_CAMERA_JETON']); return [http_response_code(), $r]; };
verifie('mauvais jeton : 401 ; pas une image : 422 ; une image : 202', $poster(camJpeg($bac(3)), str_repeat('a', 64))[0] === 401 && $poster(str_repeat('x', 300), $jeton)[0] === 422 && $poster(camJpeg($bac(3)), $jeton)[0] === 202);
$_SERVER['PHP_AUTH_PW'] = $jeton; $r = camRecevoir(camJpeg($bac(3))); unset($_SERVER['PHP_AUTH_PW']);
verifie('le jeton passe aussi en mot de passe HTTP', !empty($r['ok']));
foreach (glob("$tmp/prive/arrivee/1/*") as $x) { unlink($x); }
$depot = "$tmp/sftp/cam-1/depot"; mkdir("$depot/2026-12-14/001", 0700, true);
/** La caméra dépose une photo à une heure donnée. */
$deposer = static function (string $hm, GdImage $im, string $nom = 'p.jpg') use ($depot, $a): string { $f = "$depot/2026-12-14/001/$nom"; file_put_contents($f, camJpeg($im)); touch($f, $a($hm)); return $f; };
$secret = "$tmp/secret.jpg"; file_put_contents($secret, camJpeg($bac(5))); symlink($secret, "$depot/lien.jpg");
$regle('07:06'); $f1 = $deposer('07:01', $bac(20), 'a.jpg'); $f2 = $deposer('07:04', $bac(24), 'b.jpg');
Anthropic::$vus = []; Anthropic::$rep = [['quantite' => 24] + $bon]; $GLOBALS['ventes'] = []; $r = camPassage();
verifie('l’horloge garde la dernière photo et efface tout le dépôt', count(Anthropic::$vus) === 1 && !is_file($f1) && !is_file($f2) && ($r['photos'][0]['bacs'][1] ?? '') === 'retenu', $r);
verifie('un lien posé dans le dépôt est retiré, jamais suivi', !is_link("$depot/lien.jpg") && is_file($secret));
$x = Db::row('SELECT * FROM panel_cam_releve ORDER BY id DESC LIMIT 1');
verifie('le relevé est noté, la photo du bac gardée, les jetons comptés', (int) $x['quantite'] === 24 && (int) $x['retenu'] === 1 && is_file("$tmp/prive/photos/" . $x['photo']) && (int) $x['jetons_lus'] === 1000);
verifie('les exemples partent avec la photo, avec leur vrai nombre', count(array_filter(Anthropic::$vus[0], static fn ($b) => $b['type'] === 'image')) === 5 && str_contains(Anthropic::$vus[0][0]['text'], '12 pièce(s), conforme') && str_contains(Anthropic::$vus[0][2]['text'], '8 pièce(s), à revoir (trop_cuit)'));
$regle('07:07'); $deposer('07:04', $bac(1)); camPassage();
verifie('une seule photo par tranche de cinq minutes', count(Anthropic::$vus) === 1);
$regle('08:00'); $deposer('07:10', $bac(1)); camPassage();
verifie('une photo vieille de plus d’un quart d’heure est jetée', count(Anthropic::$vus) === 1 && glob("$depot/2026-12-14/001/*") === []);

echo "La journée\n";
/** Un passage de l'horloge : la caméra voit $n pièces à $hm. */
$passe = static function (string $hm, int $n, array $plus = []) use ($regle, $deposer, $bac, $bon): string {
    $t = $regle($hm); $GLOBALS['cam_maintenant'] = $t + 30; $deposer($hm, $bac($n)); Anthropic::$rep = [$plus + ['quantite' => $n] + $bon];
    $r = camPassage(); return (string) ($r['photos'][0]['bacs'][1] ?? '?');
};
$etat = static fn () => $appel('GET', '/dashboard/comptoir/etat', [], ['shop' => '3'])[1]['bacs'][0];
$GLOBALS['push'] = []; $GLOBALS['ventes'] = [1610006 => [7 => 2], 1610009 => [7 => 2]];
$passe('08:05', 14); $x = $etat();
verifie('24 le matin, 2 vendus et 2 paquets de quatre : 14 attendus, 14 vus', $x['quantite'] === 14 && $x['attendu'] === 14 && !$x['recompter'], $x);
verifie('le manque prévu se lit', $x['manqueVers'] !== null && $x['enfourner'] > 0, $x);
$n = count(Anthropic::$vus); $r = $passe('08:10', 14);
verifie('rien n’a bougé : le nombre est repris sans appel à l’IA', $r === 'repris' && count(Anthropic::$vus) === $n);
$GLOBALS['ventes'][1610006][8] = 6;
$passe('08:15', 8); verifie('au premier manque proche, rien ne part', $GLOBALS['push'] === [], $GLOBALS['push']);
$GLOBALS['ventes'][1610006][8] = 7; $passe('08:20', 7); $al = $etat()['alertes'][0] ?? null;
verifie('au deuxième : « il en reste 7, enfourner N », avec un lien et une durée courte', count($GLOBALS['push']) === 1 && $al !== null && $GLOBALS['push'][0][0] === '3' && $GLOBALS['push'][0][1]['corps'] === 'Croissants : il en reste 7, enfourner ' . $al['quantite'] . '.' && $al['quantite'] % 10 === 0 && $GLOBALS['push'][0][1]['ttl'] === 900, $GLOBALS['push']);
$GLOBALS['ventes'][1610006][8] = 8; $passe('08:25', 6); verifie('elle ne se répète pas', count($GLOBALS['push']) === 1);
$GLOBALS['ventes'][1610006][8] = 9; $passe('08:41', 5); $passe('08:46', 5); $passe('08:51', 5);
verifie('un seul rappel après vingt minutes', count($GLOBALS['push']) === 2 && str_starts_with($GLOBALS['push'][1][1]['corps'], 'Rappel.'), array_column(array_column($GLOBALS['push'], 1), 'corps'));
verifie('un autre magasin ne peut pas répondre', $appel('POST', '/dashboard/comptoir/repondre', ['shop' => 4, 'alerte' => $al['id'], 'reponse' => 'four', 'quantite' => 20])[0] === 404);
$r = $appel('POST', '/dashboard/comptoir/repondre', ['shop' => 3, 'alerte' => $al['id'], 'reponse' => 'four', 'quantite' => 20]);
verifie('« C’est au four » annonce la fournée et ferme l’alerte', ($r[1]['pour'] ?? '') === '09:36' && $etat()['alertes'] === [] && $etat()['fournees'] === [['quantite' => 20, 'pour' => '09:36']] && $etat()['manqueVers'] === null, $r);
verifie('une alerte close ne se répond plus', $appel('POST', '/dashboard/comptoir/repondre', ['shop' => 3, 'alerte' => $al['id'], 'reponse' => 'four', 'quantite' => 20])[0] === 409);
$GLOBALS['ventes'][1610006][9] = 3; $passe('09:30', 2); $r = $passe('09:35', 22);
verifie('la fournée arrive : vue par la caméra, plus attendue', $etat()['fournees'] === [] && Db::row("SELECT quantite q FROM panel_cam_fournee WHERE sorte = 'vue'")['q'] == 20 && $etat()['quantite'] === 22 && !$etat()['recompter'], $etat());

echo "Les photos qui ne comptent pas\n";
$passe('09:40', 21, ['bac_cache' => true, 'quantite' => 4]); $x = $etat();
verifie('une main devant le bac : le nombre d’avant reste, la photo est notée « pas comptée »', $x['quantite'] === 22 && end($x['jour'])[1] === null, $x['jour']);
$passe('09:45', 20, ['personne_visible' => true]);
verifie('une personne reconnaissable : le nombre sert, la photo n’est pas gardée', ($l = Db::row('SELECT photo, retenu, note FROM panel_cam_releve ORDER BY id DESC LIMIT 1'))['photo'] === null && (int) $l['retenu'] === 1);
$t = $regle('09:50'); $GLOBALS['cam_maintenant'] = $t + 30; $deposer('09:50', $bac(19)); Anthropic::$rep = ['HTTP 529']; camPassage();
verifie('l’IA en panne : noté, rien ne casse, rien n’est rejoué', Db::row('SELECT refus FROM panel_cam_releve ORDER BY id DESC LIMIT 1')['refus'] === 'ia');
$noir = imagecreatetruecolor(800, 600); $n = count(Anthropic::$vus); $t = $regle('09:55'); $GLOBALS['cam_maintenant'] = $t + 30; $deposer('09:55', $noir); camPassage();
verifie('trop sombre : pas d’appel à l’IA', count(Anthropic::$vus) === $n && Db::row('SELECT refus FROM panel_cam_releve ORDER BY id DESC LIMIT 1')['refus'] === 'sombre');
$regle('10:15'); $x = $etat();
verifie('sans comptage depuis un quart d’heure : pas de nombre, l’heure du dernier', $x['quantite'] === null && $x['comptageLe'] === '9 h 45' && $x['manqueVers'] === null, $x);
$GLOBALS['reglages']['camReglages'] = ['regles' => ['lecturesJour' => 1]]; $n = count(Anthropic::$vus); $passe('10:20', 17);
verifie('le plafond du jour arrête les appels', count(Anthropic::$vus) === $n && Db::row('SELECT refus FROM panel_cam_releve ORDER BY id DESC LIMIT 1')['refus'] === 'plafond');
unset($GLOBALS['reglages']['camReglages']);
$GLOBALS['panne'] = true; $np = count($GLOBALS['push']); $passe('10:25', 1); $passe('10:30', 0);
verifie('les ventes ne se lisent pas : le nombre seul, aucune alerte', $etat()['quantite'] === 0 && count($GLOBALS['push']) === $np && $etat()['manqueVers'] === null);
$GLOBALS['panne'] = false;

echo "Recompter, contrôler, réserve, visuel\n";
Db::exec('UPDATE panel_cam_bac SET etat = NULL'); $GLOBALS['push'] = []; $GLOBALS['prev'] = [10 => 2, 11 => 2, 12 => 2];
$passe('11:00', 24); foreach (['11:05', '11:10', '11:15'] as $k => $hm) { $passe($hm, 12 - ($k % 2)); }
verifie('douze pièces disparues sans vente : « Recomptez », sans ordre de cuisson', count($GLOBALS['push']) === 1 && str_contains($GLOBALS['push'][0][1]['corps'], '24 attendus. Recomptez') && $etat()['recompter'], $GLOBALS['push']);
$r = $appel('GET', '/dashboard/comptoir/stock', [], ['shop' => '3', 'bac' => '1']);
verifie('rien ne part au stock tant que le recomptage est attendu', $r[0] === 409, $r);
$r = $appel('POST', '/dashboard/comptoir/controle', ['shop' => 3, 'bac' => 1, 'quantite' => 13])[1];
verifie('le contrôle se compare à la caméra sans la corriger', $r['compare'] === true && $etat()['recompter'] && camMesure(1, camMaintenant())['justesse']['n'] === 1);
$x = Db::row("SELECT * FROM panel_cam_exemple WHERE source = 'controle'");
verifie('le contrôle propose sa photo à la bibliothèque : elle attend le siège, l’IA ne la voit pas', $x !== null && (int) $x['nombre'] === 13 && (int) $x['valide'] === 0 && !in_array(13, array_column(camExemples(1610006, 1), 'nombre'), true) && array_column($appel('GET', '/comptoir-camera/bibliotheque')[1]['produits'], 'aValider', 'id')[1610006] === 1, $x);
$appel('PUT', '/comptoir-camera/exemples/' . $x['id'], ['montree' => true]);
verifie('validée et montrée par le siège, elle sert', in_array(13, array_column(camExemples(1610006, 1), 'nombre'), true));
$l = $appel('GET', '/comptoir-camera/bibliotheque/1610006')[1]['lectures'];
verifie('une lecture de la caméra s’ajoute avec le nombre corrigé, au bon produit seulement', count($l) > 5 && ($ranger(['lecture' => $l[3]['id'], 'nombre' => 7])[1]['ok'] ?? false) && $ranger(['lecture' => $l[4]['id'], 'nombre' => 7], 1500001)[0] === 404);
$appel('POST', '/dashboard/comptoir/recompter', ['shop' => 3, 'bac' => 1, 'quantite' => 12]);
verifie('le recomptage clôt la demande et fait le nouveau départ', !$etat()['recompter'] && $etat()['alertes'] === [] && $etat()['quantite'] === 12);
foreach (['', '-1', '501', 'dix', '1.5', null, [3]] as $x) { if ($appel('POST', '/dashboard/comptoir/reserve', ['shop' => 3, 'bac' => 1, 'quantite' => $x])[0] !== 400) { verifie('nombre refusé : ' . json_encode($x), false); } }
$appel('POST', '/dashboard/comptoir/fournee', ['shop' => 3, 'bac' => 1, 'quantite' => 10]); $regle('11:58');
$appel('POST', '/dashboard/comptoir/reserve', ['shop' => 3, 'bac' => 1, 'quantite' => 10]);
verifie('la fournée annoncée posée en réserve ne compte pas deux fois', $etat()['reserve'] === 10 && $etat()['fournees'] === []);
$GLOBALS['push'] = []; $passe('12:05', 12, ['visuel' => 'a_revoir', 'raison' => 'trop_cuit']); $passe('12:10', 11, ['visuel' => 'a_revoir', 'raison' => 'trop_cuit']); $passe('12:15', 10, ['visuel' => 'a_revoir', 'raison' => 'trop_cuit']);
verifie('le visuel à revoir se dit une fois', count($GLOBALS['push']) === 1 && $GLOBALS['push'][0][1]['corps'] === 'Croissants : à revoir, trop cuits.', $GLOBALS['push']);
$passe('12:20', 9); verifie('redevenu conforme : l’alerte se ferme', $etat()['alertes'] === []);

echo "L'envoi au stock de TF Buddy\n";
$GLOBALS['stockTfb'] = [['id' => 1610006, 'piece' => true, 'stock' => 99999660.0, 'initialise' => null, 'mouvement' => '501', 'nom' => 'Croissant']]; $GLOBALS['envoye'] = [];
$r = $appel('GET', '/dashboard/comptoir/stock', [], ['shop' => '3', 'bac' => '1'])[1];
verifie('l’aperçu montre l’avant et l’après (comptoir + réserve)', $r['avant'] === 99999660.0 && $r['apres'] === 19, $r);
$p = ['shop' => 3, 'bac' => 1, 'quantite' => 19, 'confirme' => true] + array_intersect_key($r, array_flip(['attendu', 'attenduInit', 'attenduMouvement', 'cle']));
verifie('un nombre qui n’est plus celui du comptage est refusé', $appel('POST', '/dashboard/comptoir/stock', ['quantite' => 40] + $p)[0] === 409 && $GLOBALS['envoye'] === []);
$r = $appel('POST', '/dashboard/comptoir/stock', $p);
verifie('l’envoi part une fois, avec le stock lu et sa clé', ($r[1]['ok'] ?? false) && count($GLOBALS['envoye']) === 1 && $GLOBALS['envoye'][0][2]['compte'] === '19' && $GLOBALS['envoye'][0][2]['attenduMouvement'] === '501' && $GLOBALS['envoye'][0][2]['confirme'] === true, $GLOBALS['envoye']);
verifie('le même envoi ne repart pas', $appel('POST', '/dashboard/comptoir/stock', $p)[0] === 409 && count($GLOBALS['envoye']) === 1);
$GLOBALS['repStock'] = ['ok' => false, 'incertain' => true, 'error' => 'TF Buddy n’a pas répondu']; $appel('POST', '/dashboard/comptoir/stock', ['cle' => 'comptoir-' . str_repeat('b', 32)] + $p);
verifie('sans réponse de TF Buddy : noté incertain, jamais rejoué', Db::row('SELECT etat FROM panel_cam_envoi ORDER BY id DESC LIMIT 1')['etat'] === 'incertain' && count($GLOBALS['envoye']) === 2);
$regle('13:00'); verifie('sans comptage récent, rien ne part', $appel('POST', '/dashboard/comptoir/stock', ['cle' => 'comptoir-' . str_repeat('c', 32)] + $p)[0] === 409 && count($GLOBALS['envoye']) === 2);
verifie('un bac d’un autre magasin est introuvable', $appel('GET', '/dashboard/comptoir/stock', [], ['shop' => '4', 'bac' => '1'])[0] === 404 && $appel('POST', '/dashboard/comptoir/reserve', ['shop' => 4, 'bac' => 1, 'quantite' => 1])[0] === 404 && $appel('GET', '/dashboard/comptoir/etat', [], ['shop' => '4'])[1]['bacs'] === []);

echo "En silence, l'horloge, le ménage\n";
Db::exec('UPDATE panel_cam_bac SET etat = NULL, alertes = 0'); Db::exec('DELETE FROM panel_cam_fournee'); $GLOBALS['push'] = []; $GLOBALS['prev'] = [13 => 12, 14 => 12, 15 => 12, 16 => 12]; $GLOBALS['ventes'] = [];
foreach (['13:05', '13:10', '13:15', '13:20'] as $k => $hm) { $passe($hm, 5 - $k % 2); }
verifie('les premiers jours : l’alerte est notée une fois, pas envoyée', $GLOBALS['push'] === [] && (int) Db::row("SELECT COUNT(*) n FROM panel_cam_alerte WHERE fin = 'silence' AND sorte = 'cuisson'")['n'] === 1);
$n = $etat(); verifie('elle n’apparaît pas au magasin', $n['alertes'] === [] && $n['alertesActives'] === false);
verifie('l’horloge refuse un mauvais jeton', $appel('GET', '/comptoir-camera/cron', [], ['jeton' => 'faux'])[0] === 403 && ($appel('GET', '/comptoir-camera/cron', [], ['jeton' => 'horloge'])[1]['ok'] ?? false));
Db::exec("UPDATE panel_cam_bac SET version = 0"); $b = camBac(1); $tours = 0;
camChanger(1, camMaintenant(), static function (array $e) use (&$tours): array { if ($tours++ === 0) { Db::exec('UPDATE panel_cam_bac SET version = version + 1'); } $e['reserve'] = 7; return [$e, null]; });
verifie('deux écritures en même temps : la seconde repart de l’état relu', $tours === 2 && camBac(1)['etat']['reserve'] === 7);
$np = count(glob("$tmp/prive/photos/*/*.jpg")); $GLOBALS['cam_maintenant'] = (int) strtotime('2027-01-20 03:00:00'); $k = camMenage(camMaintenant());
verifie('après 30 jours les photos partent, les chiffres restent', $np > 0 && glob("$tmp/prive/photos/*/*.jpg") === [] && !is_file("$tmp/prive/reglage/1.jpg") && Db::row('SELECT COUNT(*) n FROM panel_cam_releve WHERE photo IS NOT NULL')['n'] == 0 && Db::row('SELECT COUNT(*) n FROM panel_cam_releve WHERE quantite IS NOT NULL')['n'] > 10);
verifie('la bibliothèque reste', count(glob("$tmp/prive/bibliotheque/*/*.jpg")) === 8);
$put([]); verifie('un bac retiré du mappage est éteint, son historique reste', camBac(1)['actif'] === 0 && Db::row('SELECT COUNT(*) n FROM panel_cam_releve')['n'] > 10);
verifie('une route inconnue rend 404, une autre application passe', $appel('GET', '/dashboard/comptoir/rien', [], ['shop' => '3'])[0] === 404 && camRoute('GET', '/dashboard/produits/stock') === null);

(static function (string $d): void { $i = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($i as $f) { $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname()); } rmdir($d); })($tmp);
echo "\n$ok ok, $ko KO\n";
ob_end_flush();
exit($ko > 0 ? 1 : 0);
