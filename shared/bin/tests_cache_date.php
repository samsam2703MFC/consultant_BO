#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Un cache relu identique ne se réécrit pas (shared/src/cache_date.php, 05/12/2026), en mode console, sans base ni
 * réseau : une doublure de la base garde `ceo_app_setting` en mémoire et compte ce qui s'y écrit. Le vrai code est
 * chargé : `setting()` et `rcServi()` (shared/src/endpoints.php), `mfCache` / `mfGarder` (panel/src/matiere_fiche.php),
 * `vfCache` / `vfGarder` (consultant/src/verification.php), et les lecteurs directs de la date d'un Résultat gardé.
 *
 *   php shared/bin/tests_cache_date.php
 *
 * Ce qui doit rester vrai :
 *  - une valeur relue identique n'est pas réécrite : seule part une ligne `le:<clé>` de quelques octets, et le cache
 *    est frais de nouveau ;
 *  - dès que la valeur change, est périmée en reculant sa date (phPerimerResultat) ou est effacée (vrcOublier), sa
 *    date à elle fait foi : la ligne `le:` d'avant ne la rend jamais fraîche ;
 *  - une clé trop longue pour le préfixe (VARCHAR(60)) se réécrit entière, comme avant ;
 *  - « identique » se juge tel qu'un lecteur relira la valeur (JSON décodé) ; un `ttl` changé est un changement ;
 *  - le Résultat (rcServi) ne se recalcule pas en boucle après l'adoption d'une pondération (pjAdopteTs), et les
 *    lecteurs directs (cron du suivi, CA du jour de Mon équipe, relevés de la concurrence) lisent la date qui vaut.
 */

final class Db
{
    /** @var array<string, string> ceo_app_setting : clé → valeur (JSON) */
    public static array $t = [];
    /** @var list<array{0: string, 1: int}> chaque écriture : [clé, octets] */
    public static array $ecrits = [];
    /** Verrous demandés (GET_LOCK) : rcServi n'en prend que pour calculer. */
    public static int $verrous = 0;
    public static function config(): array { return []; }
    public static function row(string $q, array $p = []): ?array
    {
        if (str_starts_with($q, 'SELECT value FROM ceo_app_setting')) { return isset(self::$t[$p[0]]) ? ['value' => self::$t[$p[0]]] : null; }
        if (str_contains($q, 'GET_LOCK(')) { self::$verrous++; }
        if (str_contains($q, '_LOCK(')) { return ['l' => 1]; }
        return null;
    }
    public static function rows(string $q, array $p = []): array { return []; }
    public static function exec(string $q, array $p = []): int
    {
        if (str_starts_with($q, 'INSERT INTO ceo_app_setting')) { self::$t[(string) $p[0]] = (string) $p[1]; self::$ecrits[] = [(string) $p[0], strlen((string) $p[1])]; return 1; }
        if (str_starts_with($q, 'DELETE FROM ceo_app_setting')) { unset(self::$t[(string) $p[0]]); return 1; }
        return 0;
    }
}
// La pondération des jours adoptée (shared/src/ponderation.php, non chargé ici) : rcServi tient pour périmé ce qui est gardé avant.
$GLOBALS['pjTs'] = 0;
function pjAdopteTs(): int { return (int) $GLOBALS['pjTs']; }

$racine = dirname(__DIR__, 2);
require $racine . '/shared/src/endpoints.php';
require $racine . '/panel/src/matiere_fiche.php';
require $racine . '/consultant/src/verification.php';
require $racine . '/panel/src/frais.php';
require $racine . '/panel/src/equipe.php';
require $racine . '/panel/src/assistant_vente.php';

$ok = 0; $ko = 0;
function verifie(string $quoi, bool $vrai, string $detail = ''): void
{
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ok  $quoi\n"; } else { $ko++; echo "  KO  $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
/** Les écritures faites par `$f` : [clé, octets]. */
function ecrits(callable $f): array { Db::$ecrits = []; $f(); return Db::$ecrits; }
/** Le temps passe de `$s` secondes pour le cache `$cle` : sa valeur et sa ligne `le:` vieillissent ensemble. */
function vieillir(string $cle, int $s): void
{
    $v = json_decode(Db::$t[$cle], true); $v['le'] -= $s; Db::$t[$cle] = json_encode($v, JSON_UNESCAPED_UNICODE);
    if (isset(Db::$t['le:' . $cle])) { $d = json_decode(Db::$t['le:' . $cle], true); Db::$t['le:' . $cle] = json_encode(['le' => $d['le'] - $s, 'de' => $d['de'] - $s]); }
}
function leDe(string $cle): int { return (int) (json_decode(Db::$t[$cle], true)['le'] ?? 0); }
/** `$v` tel qu'un lecteur le relit du cache : passé par le JSON (25.0 y devient 25). */
function relu(array $v): array { return json_decode((string) json_encode($v, JSON_UNESCAPED_UNICODE), true); }
/** Une liste de prix d'environ 170 Ko, comme celles du serveur. */
function grosse(int $graine = 0): array
{
    $l = [];
    for ($i = 0; $i < 900; $i++) { $l['SKU' . $i] = ['nom' => 'Matière première n° ' . $i . ' — farine de blé T65, sac', 'prix' => 12.5 + $i / 8 + $graine, 'taille' => 25.0, 'tailleUnite' => 'kg', 'tva' => 6.0, 'depuis' => '2026-11-01', 'actif' => true, 'mappe' => null]; }
    return ['c' => $l, 'l' => [], 'lu' => true];
}

echo "cacheGarder / cacheDate\n";
$t0 = time() - 900;
$e = ecrits(static fn () => cacheGarder('k', ['le' => $t0, 'v' => ['a' => 1, 'b' => [1.0, 'é']]]));
verifie('première garde : la valeur s\'écrit, pas de ligne le:', count($e) === 1 && $e[0][0] === 'k' && !isset(Db::$t['le:k']), json_encode($e));
verifie('sans ligne le:, la date est celle de la valeur', cacheDate('k', $t0) === $t0);
$avant = Db::$t['k'];
$e = ecrits(static fn () => cacheGarder('k', ['le' => $t0 + 600, 'v' => ['a' => 1, 'b' => [1.0, 'é']]]));
verifie('relue identique : seule la ligne le:k part, la valeur n\'est pas touchée', count($e) === 1 && $e[0][0] === 'le:k' && $e[0][1] < 60 && Db::$t['k'] === $avant, json_encode($e));
verifie('la date qui vaut est celle de la relecture', cacheDate('k', $t0) === $t0 + 600);
$e = ecrits(static fn () => cacheGarder('k', ['le' => $t0 + 700, 'v' => ['a' => 2, 'b' => [1.0, 'é']]]));
verifie('valeur changée : elle se réécrit', count($e) === 1 && $e[0][0] === 'k' && leDe('k') === $t0 + 700, json_encode($e));
verifie('… et la ligne le: d\'avant ne compte plus', cacheDate('k', $t0 + 700) === $t0 + 700);
cacheGarder('k', ['le' => $t0 + 800, 'v' => ['a' => 2, 'b' => [1.0, 'é']]]);
verifie('relue identique de nouveau : la date avance', cacheDate('k', leDe('k')) === $t0 + 800);
$v = json_decode(Db::$t['k'], true); $v['le'] = $t0 + 100; Db::$t['k'] = json_encode($v);
verifie('périmée en reculant sa date : c\'est cette date qui vaut, pas la ligne le:', cacheDate('k', $t0 + 100) === $t0 + 100);
$longue = str_repeat('x', 58);
$e = ecrits(static function () use ($longue, $t0): void { cacheGarder($longue, ['le' => $t0, 'v' => [1]]); cacheGarder($longue, ['le' => $t0 + 60, 'v' => [1]]); });
verifie('clé de 58 caractères (le: n\'y tient pas) : réécrite entière, sans ligne le:', count($e) === 2 && $e[0][0] === $longue && $e[1][0] === $longue && cacheDate($longue, $t0 + 60) === $t0 + 60, json_encode($e));
cacheGarder('o', ['le' => $t0, 'v' => ['vide' => (object) [], 'n' => 3.0]]);
$e = ecrits(static fn () => cacheGarder('o', ['le' => $t0 + 60, 'v' => ['vide' => (object) [], 'n' => 3.0]]));
verifie('identique tel qu\'un lecteur le relira ((object) [], 3.0) : date seule', count($e) === 1 && $e[0][0] === 'le:o', json_encode($e));
$e = ecrits(static fn () => cacheGarder('o', ['le' => $t0 + 120, 'v' => ['n' => 3.0, 'vide' => (object) []]]));
verifie('le même contenu dans un autre ordre est un changement : réécrit', count($e) === 1 && $e[0][0] === 'o', json_encode($e));
cacheGarder('r', ['le' => $t0, 'ttl' => 300, 'r' => ['x' => 1]]);
$e = ecrits(static fn () => cacheGarder('r', ['le' => $t0 + 60, 'ttl' => 60, 'r' => ['x' => 1]]));
verifie('un ttl changé est un changement : réécrit', count($e) === 1 && $e[0][0] === 'r' && json_decode(Db::$t['r'], true)['ttl'] === 60, json_encode($e));
$e = ecrits(static function () use (&$rendu, $t0): void { $rendu = cacheGarder('bad', ['le' => $t0, 'v' => ["\xB1\x31"]]); });
verifie('une valeur qui ne s\'encode pas : faux, rien d\'écrit', $rendu === false && $e === [] && !isset(Db::$t['bad']));

echo "mfCache / mfGarder (listes de prix, matières)\n";
$cle = 'listePrix:1:5'; $prix = grosse(); $prixLu = relu($prix); $prix1Lu = relu(grosse(1));
$e = ecrits(static fn () => mfGarder($cle, $prix));
verifie('une liste de prix se garde (plus de 100 Ko)', count($e) === 1 && $e[0][0] === $cle && $e[0][1] > 100000, json_encode($e));
verifie('fraîche : mfCache la rend', mfCache($cle, false, MF_SEC_PRIX) === $prixLu);
vieillir($cle, 600);
verifie('dix minutes plus tard : périmée (une minute de garde)', mfCache($cle, false, MF_SEC_PRIX) === null);
$e = ecrits(static fn () => mfGarder($cle, $prix));
verifie('relue identique : quelques octets au lieu de la liste entière', count($e) === 1 && $e[0][0] === 'le:' . $cle && $e[0][1] < 60, json_encode($e));
$le = null; $lu = mfCache($cle, false, MF_SEC_PRIX, $le);
verifie('… et elle est fraîche de nouveau, à la date de la relecture', $lu === $prixLu && $le !== null && time() - $le <= 2, json_encode($le));
vieillir($cle, 600);
verifie('… puis périme comme avant', mfCache($cle, false, MF_SEC_PRIX) === null);
$e = ecrits(static fn () => mfGarder($cle, grosse(1)));
verifie('un prix a changé : la liste se réécrit', count($e) === 1 && $e[0][0] === $cle && mfCache($cle, false, MF_SEC_PRIX) === $prix1Lu, json_encode($e));
vieillir($cle, 600); mfGarder($cle, grosse(1));
Db::exec('DELETE FROM ceo_app_setting WHERE `key` = ?', [$cle]);   // vrcOublier('listePrix:…')
verifie('effacée (vrcOublier) : plus rien à servir, même avec une ligne le: fraîche', isset(Db::$t['le:' . $cle]) && mfCache($cle, false, MF_SEC_PRIX) === null);
$e = ecrits(static fn () => mfGarder($cle, grosse(1)));
verifie('… et la relecture suivante la réécrit entière', count($e) === 1 && $e[0][0] === $cle && mfCache($cle, false, MF_SEC_PRIX) === $prix1Lu, json_encode($e));
verifie('« frais » ne lit jamais le cache', mfCache($cle, true, MF_SEC_PRIX) === null);

echo "vfCache / vfGarder (Vérification)\n";
$analyse = ['lignes' => [['pid' => 12, 'shops' => [2, 3], 'regle' => 'sans'], ['pid' => 15, 'shops' => [4], 'regle' => 'marge']], 'total' => 2];
vfGarder('vfAnalyse', $analyse);
vieillir('vfAnalyse', 7200);
verifie('l\'analyse de deux heures est périmée (une heure de garde)', vfCache('vfAnalyse', VF_SEC_ANALYSE) === null);
$e = ecrits(static fn () => vfGarder('vfAnalyse', $analyse));
$c = vfCache('vfAnalyse', VF_SEC_ANALYSE);
verifie('recalculée identique : date seule, et vfCache rend la date de la relecture', count($e) === 1 && $e[0][0] === 'le:vfAnalyse' && is_array($c) && $c['v'] === $analyse && time() - $c['le'] <= 2, json_encode($e));
verifie('la valeur garde la forme lue ailleurs (vmSignales : setting(\'vfAnalyse\')[\'v\'])', (setting('vfAnalyse')['v'] ?? null) === $analyse);
$e = ecrits(static fn () => vfGarder('vfAnalyse', ['lignes' => [], 'total' => 0]));
verifie('analyse changée : réécrite', count($e) === 1 && $e[0][0] === 'vfAnalyse' && vfCache('vfAnalyse', VF_SEC_ANALYSE)['v'] === ['lignes' => [], 'total' => 0], json_encode($e));

echo "rcServi (le Résultat gardé)\n";
$n = 0; $rep = ['magasins' => [['shopId' => 4, 'ca' => 1200.5, 'projection' => 2400.0]], 'total' => 1200.5];
$calc = static function () use (&$n, &$rep): array { $n++; return $rep; };
$ttl = static fn (array $r): int => 300;
$r1 = rcServi('exTest', $calc, $ttl);
verifie('premier appel : calculé et gardé', $n === 1 && ($r1['cache']['frais'] ?? null) === true && isset(Db::$t['exTest']));
$r2 = rcServi('exTest', $calc, $ttl);
verifie('frais : servi du cache, sans calcul', $n === 1 && $r2['total'] === 1200.5);
vieillir('exTest', 4000);
$e = ecrits(static function () use (&$r3, $calc, $ttl): void { $r3 = rcServi('exTest', $calc, $ttl); });
verifie('périmé : recalculé ; identique, seule la date part', $n === 2 && count($e) === 1 && $e[0][0] === 'le:exTest' && $e[0][1] < 60, json_encode($e));
$v0 = Db::$verrous; $r4 = rcServi('exTest', $calc, $ttl);
verifie('… puis servi du cache, à la date du recalcul', $n === 2 && ($r4['cache']['frais'] ?? null) === true && ($r4['cache']['age'] ?? 99) <= 2, json_encode($r4['cache'] ?? null));
verifie('… sans prendre le verrou du calcul', Db::$verrous === $v0, (string) (Db::$verrous - $v0));
$e = ecrits(static function () use ($calc, $ttl): void { rcServi('exTest', $calc, $ttl, true); });
verifie('« rafraîchir » recalcule toujours ; identique, seule la date part', $n === 3 && count($e) === 1 && $e[0][0] === 'le:exTest', json_encode($e));
vieillir('exTest', 4000); $rep['total'] = 1300.0;
$e = ecrits(static function () use ($calc, $ttl): void { rcServi('exTest', $calc, $ttl); });
verifie('réponse changée : la valeur se réécrit', $n === 4 && count($e) === 1 && $e[0][0] === 'exTest' && (float) rcServi('exTest', $calc, $ttl)['total'] === 1300.0 && $n === 4, json_encode($e));
// Une pondération des jours adoptée après la garde : recalculé UNE fois, pas à chaque appel.
vieillir('exTest', 200); $GLOBALS['pjTs'] = time() - 100;
rcServi('exTest', $calc, $ttl);
verifie('gardé avant l\'adoption d\'une pondération : recalculé', $n === 5);
rcServi('exTest', $calc, $ttl); rcServi('exTest', $calc, $ttl);
verifie('… une seule fois, même si la réponse est restée la même', $n === 5);
$GLOBALS['pjTs'] = 0;

echo "phPerimerResultat (un frais corrigé périme le Résultat du jour)\n";
$auj = date('Y-m-d'); $cleJ = 'exJour:' . $auj;
$m = 0; $calcJ = static function () use (&$m, &$rep): array { $m++; return $rep; };
rcServi($cleJ, $calcJ, $ttl);
vieillir($cleJ, 4000); rcServi($cleJ, $calcJ, $ttl);
verifie('le Résultat du jour, recalculé identique, est frais par sa ligne le:', $m === 2 && isset(Db::$t['le:' . $cleJ]) && (float) rcServi($cleJ, $calcJ, $ttl)['total'] === (float) $rep['total'] && $m === 2);
phPerimerResultat();
rcServi($cleJ, $calcJ, $ttl);
verifie('périmé par phPerimerResultat : recalculé au prochain appel, malgré la ligne le:', $m === 3);

echo "les lecteurs directs de la date\n";
[$ca, $src] = eqpCaDuJour(4, $auj, $auj, 900.0, null);
verifie('Mon équipe › CA du jour : la projection du Résultat frais', $src === 'projection' && $ca === 2400.0, json_encode([$ca, $src]));
vieillir($cleJ, 2 * 3600);
[, $src] = eqpCaDuJour(4, $auj, $auj, 900.0, null);
verifie('… plus de projection quand il a deux heures', $src !== 'projection', json_encode($src));
rcServi($cleJ, $calcJ, $ttl);   // recalculé identique : la valeur garde sa date de deux heures, la ligne le: dit maintenant
[$ca, $src] = eqpCaDuJour(4, $auj, $auj, 900.0, null);
verifie('… et de nouveau la projection après un recalcul identique', leDe($cleJ) < time() - 7000 && $src === 'projection' && $ca === 2400.0, json_encode([$ca, $src, time() - leDe($cleJ)]));
$cleB = 'rcG:' . md5('/benchmarks/magasin?shop=4'); $bench = ['observations' => [['enseigne' => 'Voisin', 'prix' => 2.4]]];
$b = 0; $calcB = static function () use (&$b, $bench): array { $b++; return $bench; };
rcServi($cleB, $calcB, $ttl);
vieillir($cleB, 8 * 86400);
rcServi($cleB, $calcB, $ttl);
verifie('Spécialiste vente : un relevé de la concurrence relu identique sert, même si sa valeur a plus d\'une semaine', $b === 2 && leDe($cleB) < time() - 7 * 86400 && aivBenchmark(4) === $bench);
$source = (string) file_get_contents($racine . '/consultant/src/suivi.php');
verifie('cron du suivi : l\'âge du scoring gardé se lit par cacheDate', preg_match('/\$sc = setting\(\'suScoring\'\);[\s\S]{0,400}cacheDate\(\'suScoring\'/', $source) === 1);

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
