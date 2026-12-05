#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du manuel « L'équipe IA » (formation/src/equipe_ia.php, 05/12/2026) — sans MySQL ni réseau : une base SQLite en
 * mémoire tient lieu de Db, et la réponse de Troop est la VRAIE (son code, lancé à part sur une base neuve : les valeurs
 * d'origine, rien de façonné pour le test).
 *
 *   php formation/bin/tests_equipe_ia.php
 *
 * Ce qui doit rester vrai : le manuel suit la rangée du dashboard et ne porte que ce que Troop et le dashboard disent ;
 * un point changé chez Troop est au manuel ; Troop muet, la dernière réponse lue sert, dite ancienne ; jamais lue : 503 ;
 * tout texte des réglages a son néerlandais au semis ; une traduction écrite par la routine prime, et sa passe est datée ;
 * l'écriture est au siège.
 */

// --- Troop, à part : `php tests_equipe_ia.php --troop` rend sa réponse « manuel » sur une base neuve ---------------------
if (($argv[1] ?? '') === '--troop') {
    $tmp = sys_get_temp_dir() . '/tests-equipe-ia-troop-' . getmypid();
    @mkdir("$tmp/donnees", 0770, true);
    file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
    putenv("TROOPER_CONFIG=$tmp/config.php"); putenv('TROOPER_SANS_SYNCHRO_AUTO=1'); putenv('TROOPER_COCKPIT_URL=http://127.0.0.1:9');
    register_shutdown_function(static function () use ($tmp): void { exec('rm -rf ' . escapeshellarg($tmp)); });
    require __DIR__ . '/../../trooper/src/tout.php';
    tr_controles_graine();
    echo json_encode(tr_eqb_manuel(['client' => 'atelier-by']), JSON_UNESCAPED_UNICODE);
    exit(0);
}

$tmp = sys_get_temp_dir() . '/tests-equipe-ia-' . bin2hex(random_bytes(4));
@mkdir($tmp, 0775, true);
register_shutdown_function(static function () use ($tmp): void { exec('rm -rf ' . escapeshellarg($tmp)); });

// --- doublures ----------------------------------------------------------------------------------------------------
final class Db
{
    public static ?PDO $p = null;
    public static function config(): array { return ['prive' => $GLOBALS['tmp']]; }
    public static function pdo(): PDO
    {
        if (self::$p === null) { self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); self::$p->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC); }
        return self::$p;
    }
    private static function sql(string $q): string { return (string) preg_replace('/\) ENGINE=.*$/', ')', $q); }
    public static function exec(string $q, array $p = []): int { $s = self::pdo()->prepare(self::sql($q)); $s->execute($p); return $s->rowCount(); }
    public static function rows(string $q, array $p = []): array { $s = self::pdo()->prepare(self::sql($q)); $s->execute($p); return $s->fetchAll(); }
}
$GLOBALS['tmp'] = $tmp;
$GLOBALS['CORPS'] = [];
$GLOBALS['ROLE'] = 'siege';
function body(): array { return $GLOBALS['CORPS']; }
function accesMode(): string { return 'console'; }
function accesIdentite(): ?array { return $GLOBALS['ROLE'] ? ['role' => $GLOBALS['ROLE'], 'nom' => 'Test'] : null; }

require __DIR__ . '/../../panel/src/assistant_agents.php';
require __DIR__ . '/../../panel/src/offres_agent.php';
require __DIR__ . '/../../panel/src/assistant_rapports.php';
require __DIR__ . '/../src/equipe_ia.php';

ob_start();   // la sortie attend la fin : http_response_code() reste lisible d'un test à l'autre
$ok = 0; $ko = 0;
$v = function (string $n, bool $c, string $d = '') use (&$ok, &$ko): void {
    if ($c) { $ok++; echo "  ok  $n\n"; } else { $ko++; echo "  KO  $n" . ($d !== '' ? " — $d" : '') . "\n"; }
};
$code = static function (): int { $c = http_response_code(); http_response_code(200); return is_int($c) ? $c : 200; };

// --- la réponse de Troop -------------------------------------------------------------------------------------------
echo "La réponse de Troop\n";
$brut = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --troop 2>/dev/null');
$troop = json_decode($brut, true);
$v('Troop rend ses postes', is_array($troop) && count($troop['postes'] ?? []) >= 12, mb_substr($brut, 0, 200));
if (!is_array($troop)) { echo "\n$ok réussis, " . ($ko) . " échoués\n"; exit(1); }
$v('la pente et la garde de la jauge', (float) ($troop['pente'] ?? 0) > 0 && (int) ($troop['garde'] ?? 0) > 0);

// --- le manuel assemblé --------------------------------------------------------------------------------------------
echo "Le manuel assemblé\n";
$doc = eiaAssembler($troop);
$ids = array_column($doc['agents'], 'id');
$v('la rangée du dashboard, dans son ordre', array_slice($ids, 0, count(AGT_AGENTS)) === array_keys(AGT_AGENTS), implode(',', $ids));
$v('aucun poste de Troop perdu', count($ids) === count($troop['postes']) && count(array_unique($ids)) === count($ids));
$v('cinq humeurs, la pente, la garde, les « à faire »', count($doc['humeurs']) === 5 && $doc['pente'] == $troop['pente'] && $doc['garde'] === (int) $troop['garde'] && $doc['aFaireMax'] === AGT_A_FAIRE_MAX);
$parId = array_column($doc['agents'], null, 'id');
$tp = array_column($troop['postes'], null, 'id');
$complet = true; $portraits = true; $demandes = true;
foreach ($doc['agents'] as $a) {
    $complet = $complet && $a['nom'] !== '' && $a['mission'] === trim((string) $tp[$a['id']]['mission']) && $a['doit'] === array_values($tp[$a['id']]['responsabilites']) && count($a['echelle']) === 5;
    foreach ($a['portraits'] as $img) { $portraits = $portraits && is_file(__DIR__ . '/../../trooper/public' . $img); }
    $demandes = $demandes && $a['demandes'] === array_values(AGT_AGENTS[$a['id']]['questions'] ?? []);
}
$v('chaque agent : son nom, sa mission et ce qu’il doit faire, tels que Troop les rend', $complet);
$v('les cinq portraits de chaque agent existent', $portraits);
$v('ses questions toutes prêtes sont celles du dashboard', $demandes);
$nq = 0; $bornes = true; $regles = true;
foreach ($doc['agents'] as $a) {
    foreach ($a['questions'] as $i => $q) {
        $nq++;
        $o = array_values($tp[$a['id']]['questions'])[$i];
        if ($q['sorte'] === 'chiffre') { $bornes = $bornes && $q['haut'] == $o['haut'] && $q['bas'] == $o['bas'] && $q['poids'] == $o['poids']; }
        $r = agtRegle($o);
        $regles = $regles && $q['pourMagasin'] === ($r !== null) && ($r === null || (string) $r[0] === '' || ($q['faire']['texte'] ?? null) === (string) $r[0]);
    }
}
$v("les points et le poids de chaque question ($nq)", $nq > 0 && $bornes);
$v('l’« à faire » du magasin est la règle du dashboard', $regles);
$v('le Spécialiste vente porte les offres, lui seul', ($parId['specialiste-vente']['offres']['relanceSms'] ?? null) === OA_JOURS_SMS
    && $parId['specialiste-vente']['offres']['modes'] === array_values(OA_MODES) && count(array_filter(array_column($doc['agents'], 'offres'))) === 1);
$avec = array_keys(array_filter(array_column($doc['agents'], 'rapportMagasin', 'id')));
sort($avec); $attendus = AGT_RAPPORTS; sort($attendus);
$v('le rapport propre au magasin : les agents d’AGT_RAPPORTS, avec les libellés de l’écran', $avec === $attendus
    && in_array('Offres', $parId['specialiste-vente']['rapportMagasin'], true) && !in_array('pas lu', array_merge(...array_column($doc['agents'], 'rapportMagasin')), true));
$v('un rapport : son titre à part, ses lignes ensuite', array_filter($doc['agents'], static fn ($a) => $a['siege']['rapportTitre'] !== '' && $a['siege']['rapport'] !== []) !== []);
$change = $troop;
foreach ($change['postes'] as &$p) { foreach ($p['questions'] as &$q) { if (($q['sorte'] ?? '') !== 'ouinon') { $q['haut'] = 4242; break 2; } } }
unset($p, $q);
$v('un point haut changé chez Troop est au manuel', str_contains(json_encode(eiaAssembler($change)), '"haut":4242') && !str_contains(json_encode($doc), '"haut":4242'));
$v('un nombre entier part entier', eiaNombre('15.0') === 15 && eiaNombre(3.25) === 3.25 && eiaNombre('x') === null);

// --- Troop gardé dix minutes ---------------------------------------------------------------------------------------
echo "Troop, gardé\n";
$n = 0;
$repond = function (array $corps) use (&$n, $troop): array { $n++; return [200, $troop]; };
$muet = function (array $corps) use (&$n): array { $n++; return [0, null]; };
$d = $tmp . '/garde'; mkdir($d);
$v('jamais lu et Troop muet : rien', eiaTroop(false, $muet, $d) === null);
$t = eiaTroop(false, $repond, $d);
$v('lu : la demande porte « manuel », la réponse est gardée', $t !== null && $t['ancien'] === false && is_file("$d/manuel.json"));
$n = 0; $t = eiaTroop(false, $muet, $d);
$v('dans les dix minutes : pas de nouvelle demande', $n === 0 && $t !== null && $t['ancien'] === false);
$n = 0; $t = eiaTroop(true, $repond, $d);
$v('?rafraichir : Troop est relu', $n === 1 && $t['ancien'] === false);
$g = json_decode((string) file_get_contents("$d/manuel.json"), true); $g['lu'] = time() - EIA_GARDE - 5; file_put_contents("$d/manuel.json", json_encode($g));
$t = eiaTroop(false, $muet, $d);
$v('garde passée et Troop muet : la dernière réponse, dite ancienne', $t !== null && $t['ancien'] === true && $t['lu'] === $g['lu']);
$t = eiaTroop(false, static fn (array $c): array => [200, ['postes' => []]], $d);
$v('une réponse sans poste ne remplace pas la garde', $t !== null && $t['ancien'] === true);

// --- le néerlandais ------------------------------------------------------------------------------------------------
echo "Le néerlandais\n";
$semis = eiaSemis();
$textes = eiaTextes($doc);
$manque = array_values(array_filter($textes, static fn (string $fr): bool => !isset($semis[$fr])));
// Un texte changé au dashboard ou chez Troop depuis le semis n'est pas une faute : il se lit en français, la réponse le nomme
// et la routine du matin le traduit (dans la table, pas dans le semis). Le semis doit seulement rester le gros du manuel.
$v('le semis couvre le manuel (' . (count($textes) - count($manque)) . ' textes sur ' . count($textes) . ')', $textes !== [] && count($manque) * 10 <= count($textes), implode(' | ', array_slice($manque, 0, 3)));
echo $manque === [] ? '' : '      à traduire par la routine : ' . implode(' | ', $manque) . "\n";
$v('le nom de chaque agent est à traduire ; ses questions toutes prêtes ne le sont pas',
    array_diff(array_column($doc['agents'], 'nom'), $textes) === [] && array_intersect($textes, array_merge(...array_column($doc['agents'], 'demandes'))) === []);
$v('un semis illisible : aucun texte, pas d’erreur', eiaSemis($tmp . '/absent.json') === []);

// --- les routes ----------------------------------------------------------------------------------------------------
echo "Les routes\n";
// agtTroopAppel est celle du dashboard : sans jeton de service (pas d'erpCle ici), rien ne part vers Troop. La route lit
// donc la garde du dossier privé, ou rien.
@unlink($tmp . '/equipe-ia/manuel.json');
$r = eiaRoute('GET', '/formation/equipe-ia');
$v('Troop jamais lu : 503, une erreur dite', $code() === 503 && isset($r['error']));
@mkdir($tmp . '/equipe-ia', 0700, true);
file_put_contents($tmp . '/equipe-ia/manuel.json', json_encode(['troop' => $troop, 'lu' => time()], JSON_UNESCAPED_UNICODE));
$r = eiaRoute('GET', '/formation/equipe-ia');
$v('GET : le manuel, ses traductions, ce qui reste à traduire, pas de passe', $code() === 200 && count($r['agents']) === count($doc['agents']) && $r['aTraduire'] === $manque && $r['passe'] === null && $r['ancien'] === false
    && count((array) $r['nl']) === count($textes) - count($manque));
$v('une route inconnue n’est pas prise', eiaRoute('GET', '/formation/equipe-ia/autre') === null && eiaRoute('DELETE', '/formation/equipe-ia') === null);

$un = $textes[0];
$GLOBALS['ROLE'] = 'franchise'; $GLOBALS['CORPS'] = ['textes' => [['fr' => $un, 'nl' => 'x']]];
$r = eiaRoute('PUT', '/formation/equipe-ia/textes');
$v('PUT d’un magasin : 403', $code() === 403 && isset($r['error']));
$GLOBALS['ROLE'] = 'siege';
foreach ([['textes' => 'non'], ['textes' => [['fr' => $un]]], ['textes' => [['fr' => $un, 'nl' => str_repeat('a', EIA_TEXTE_MAX + 1)]]], ['textes' => array_fill(0, EIA_TEXTES_MAX + 1, ['fr' => 'a', 'nl' => 'b'])]] as $i => $mauvais) {
    $GLOBALS['CORPS'] = $mauvais; $r = eiaRoute('PUT', '/formation/equipe-ia/textes');
    $v('PUT refusé (' . ($i + 1) . ') : 422', $code() === 422 && isset($r['error']));
}
$GLOBALS['CORPS'] = ['textes' => [['fr' => $un, 'nl' => 'Vertaling van de routine']], 'par' => 'Routine du matin', 'resume' => 'un texte traduit'];
$r = eiaRoute('PUT', '/formation/equipe-ia/textes');
$v('PUT au siège : écrit, la passe datée', $code() === 200 && ($r['ok'] ?? false) === true && $r['ecrits'] === 1 && $r['passe']['par'] === 'Routine du matin');
$r = eiaRoute('GET', '/formation/equipe-ia');
$v('la traduction de la routine prime sur le semis', ((array) $r['nl'])[$un] === 'Vertaling van de routine' && $r['passe']['resume'] === 'un texte traduit');
$GLOBALS['CORPS'] = ['textes' => [['fr' => $un, 'nl' => 'Tweede vertaling']]];
eiaRoute('PUT', '/formation/equipe-ia/textes'); $code();
$r = eiaRoute('GET', '/formation/equipe-ia');
$v('réécrite : une seule ligne, la dernière', ((array) $r['nl'])[$un] === 'Tweede vertaling' && (int) Db::rows('SELECT COUNT(*) n FROM for_equipe_ia_texte')[0]['n'] === 2);
$GLOBALS['CORPS'] = ['textes' => []];
$r = eiaRoute('PUT', '/formation/equipe-ia/textes');
$v('une passe sans rien à traduire se date aussi', $code() === 200 && $r['ecrits'] === 0 && ((array) eiaRoute('GET', '/formation/equipe-ia')['nl'])[$un] === 'Tweede vertaling');
// un texte neuf chez Troop : il se lit en français et la réponse le nomme
$neuf = $troop; $neuf['postes'][0]['mission'] = 'Une mission que personne n’a encore traduite.';
file_put_contents($tmp . '/equipe-ia/manuel.json', json_encode(['troop' => $neuf, 'lu' => time()], JSON_UNESCAPED_UNICODE));
$r = eiaRoute('GET', '/formation/equipe-ia');
$v('un texte neuf chez Troop est nommé dans aTraduire', in_array('Une mission que personne n’a encore traduite.', $r['aTraduire'], true) && count($r['aTraduire']) === count($manque) + 1);

echo "\n$ok réussis, $ko échoués\n";
exit($ko === 0 ? 0 : 1);
