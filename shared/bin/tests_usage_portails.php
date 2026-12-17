#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Les compteurs des sept portails (17/12/2026, docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md,
 * « Les compteurs ») : la clé d'un écran, son portail, ce que le jeton des portails peut compter, la fusion des rails
 * déclarés et les entrées encore déclarées (shared/src/usage_portails.php). Sans base : les réglages sont en mémoire.
 *
 *   php shared/bin/tests_usage_portails.php   (0 : tout passe ; 1 : la liste des échecs)
 */

// Les réglages (ceo_app_setting) en mémoire, comme setting() / settingEcrire() du cockpit.
$GLOBALS['reglages'] = [];
$GLOBALS['corps'] = [];
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['reglages'][$k] ?? $d; }
function settingEcrire(string $k, mixed $v): void { $GLOBALS['reglages'][$k] = json_decode((string) json_encode($v, JSON_UNESCAPED_UNICODE), true); }
function body(): array { return $GLOBALS['corps']; }
// L'identité de la session et le jeton des portails, comme shared/src/acces.php et shared/src/erp_cles.php.
$GLOBALS['identite'] = ['role' => 'siege', 'source' => 'telephone', 'nom' => 'Pierre Boseret'];
$GLOBALS['jeton'] = false;
function accesIdentite(): ?array { return $GLOBALS['identite']; }
function erpJetonServiceOk(): bool { return $GLOBALS['jeton']; }

require __DIR__ . '/../src/usage_portails.php';

$echecs = [];
function verifier(string $nom, $obtenu, $attendu): void
{
    global $echecs;
    if ($obtenu !== $attendu) {
        $echecs[] = $nom . ' — attendu ' . json_encode($attendu, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            . ', obtenu ' . json_encode($obtenu, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}

/* --- la clé d'un écran --- */
verifier('clé gardée', usageCle('formation-accueil'), 'formation-accueil');
verifier('clé nettoyée', usageCle('a b:c/d'), 'abcd');
verifier('clé tronquée à 40', strlen(usageCle(str_repeat('x', 60))), 40);

/* --- son portail --- */
verifier('portail formation', usagePortailDe('formation-accueil'), 'formation');
verifier('portail marketing', usagePortailDe('marketing-social-cal'), 'marketing');
verifier('sans préfixe : Pilotage', usagePortailDe('resultatJour'), 'pilotage');
verifier('pilotage- : Pilotage', usagePortailDe('pilotage-x'), 'pilotage');
verifier('préfixe inconnu : Pilotage', usagePortailDe('inconnu-x'), 'pilotage');
verifier('portail agents', usagePortailDe('agents-journal'), 'agents');

/* --- ce que chacun peut compter --- */
verifier('siège : toute clé', usageCleAdmise('formation-accueil', 'siege'), true);
verifier('service : marketing', usageCleAdmise('marketing-dashboard', 'service'), true);
verifier('service : recrutement', usageCleAdmise('recrutement-parcours', 'service'), true);
verifier('service : pas formation', usageCleAdmise('formation-accueil', 'service'), false);
verifier('service : pas le Pilotage', usageCleAdmise('resultatJour', 'service'), false);
verifier('magasin : rien', usageCleAdmise('formation-accueil', 'magasin'), false);

/* --- le mode et l'acteur d'une ouverture --- */
$tel = ['role' => 'siege', 'source' => 'telephone', 'nom' => 'Pierre Boseret'];
$mdp = ['role' => 'siege', 'source' => 'motdepasse', 'nom' => 'Siège'];
$mag = ['role' => 'franchise', 'source' => 'code', 'nom' => 'Namur'];
verifier('mode : téléphone = siège', usageVueMode($tel, false), 'siege');
verifier('mode : jeton sans identité = service', usageVueMode(null, true), 'service');
verifier('mode : identité avant jeton', usageVueMode($mdp, true), 'siege');
verifier('mode : sans identité ni jeton = siège (mode ouvert)', usageVueMode(null, false), 'siege');
verifier('mode : magasin', usageVueMode($mag, false), 'magasin');
verifier('acteur : le nom de la session', usageVueActeur($tel, 'Autre'), 'Pierre Boseret');
verifier('acteur : le corps sinon', usageVueActeur($mdp, '  Sam Admin '), 'Sam Admin');
verifier('acteur : le corps au jeton', usageVueActeur(null, 'Julie'), 'Julie');
verifier('acteur : 80 caractères', mb_strlen(usageVueActeur(null, str_repeat('é', 100))), 80);

/* --- la fusion des rails déclarés --- */
$ancien = [
    'a' => ['label' => 'A', 'groupe' => 'G', 'ecrans' => ['a'], 'ordre' => 0, 'vu' => '2026-12-01'],
    'b' => ['label' => 'B', 'groupe' => 'G', 'ecrans' => ['b'], 'ordre' => 1, 'vu' => '2026-12-01'],
];
$recu = [
    'a' => ['label' => 'A neuf', 'groupe' => 'G', 'ecrans' => ['a', 'a2'], 'ordre' => 0],
    'c' => ['label' => 'C', 'groupe' => 'H', 'ecrans' => ['c'], 'ordre' => 1],
];
$r = usageRailFusionner($ancien, $recu, '2026-12-17');
verifier('fusion : libellé neuf', $r['a']['label'] ?? null, 'A neuf');
verifier('fusion : écrans neufs', $r['a']['ecrans'] ?? null, ['a', 'a2']);
verifier('fusion : a vu aujourd’hui', $r['a']['vu'] ?? null, '2026-12-17');
verifier('fusion : c vu aujourd’hui', $r['c']['vu'] ?? null, '2026-12-17');
verifier('fusion : b garde son jour', $r['b']['vu'] ?? null, '2026-12-01');
verifier('fusion : b n’est pas effacée', isset($r['b']), true);

// Une entrée non redéclarée depuis plus de 30 jours sort du réglage à la fusion (relecture finale, M-3) : sans cela
// rail:<portail> grossit de chaque entrée retirée, pour toujours. 30 jours pile : gardée.
$vieux = ['x' => ['label' => 'X', 'groupe' => 'G', 'ecrans' => ['x'], 'ordre' => 2, 'vu' => '2026-11-16'],
    'y' => ['label' => 'Y', 'groupe' => 'G', 'ecrans' => ['y'], 'ordre' => 3, 'vu' => '2026-11-17'],
    'z' => ['label' => 'Z', 'groupe' => 'G', 'ecrans' => ['z'], 'ordre' => 4]];
$rv = usageRailFusionner($vieux + $ancien, $recu, '2026-12-17');
verifier('fusion : vue il y a 31 jours, retirée', isset($rv['x']), false);
verifier('fusion : vue il y a 30 jours, gardée', isset($rv['y']), true);
verifier('fusion : sans jour, retirée', isset($rv['z']), false);
verifier('fusion : le reste inchangé', array_keys($rv), ['y', 'a', 'b', 'c']);
// Une entrée redéclarée garde ses écrans alias (relecture finale, I-1).
$ra = usageRailFusionner([], ['cat' => ['label' => 'Catalogue', 'groupe' => 'P', 'ecrans' => ['cat', 'anaprod'], 'alias' => ['anaprod'], 'ordre' => 0]], '2026-12-17');
verifier('fusion : alias gardés', $ra['cat']['alias'] ?? null, ['anaprod']);

/* --- les personnes d'un écran (relecture finale, M-1) : un acteur vide n'est personne --- */
verifier('personnes : sans les acteurs vides', function_exists('usagePersonnes') ? usagePersonnes(['' => 4, 'Sam' => 1, '  ' => 2, 'Léa' => 1]) : 'absente', 2);
verifier('personnes : aucun', function_exists('usagePersonnes') ? usagePersonnes([]) : 'absente', 0);

/* --- les entrées encore déclarées --- */
verifier('actif : a et c (b vue il y a 16 jours)', array_keys(usageRailActif($r, '2026-12-17')), ['a', 'c']);
$r['d'] = ['label' => 'D', 'groupe' => 'H', 'ecrans' => ['d'], 'ordre' => -1, 'vu' => '2026-12-11'];
$r['e'] = ['label' => 'E', 'groupe' => 'H', 'ecrans' => ['e'], 'ordre' => 5, 'vu' => '2026-12-10'];
verifier('actif : 7 jours inclus, triées par ordre', array_keys(usageRailActif($r, '2026-12-17')), ['d', 'a', 'c']);

/* --- POST /ecrans/rail --- */
function railAppel(array $corps): array { $GLOBALS['corps'] = $corps; http_response_code(200); $x = wr_ecran_rail(); return [http_response_code(), $x]; }
[$c, $x] = railAppel(['portail' => 'inconnu', 'entrees' => [['id' => 'a', 'label' => 'A', 'groupe' => 'G']]]);
verifier('rail : portail inconnu 422', $c, 422);
verifier('rail : rien d’écrit', $GLOBALS['reglages'], []);
[$c, $x] = railAppel(['portail' => 'formation', 'entrees' => 'x']);
verifier('rail : entrées attendues 422', $c, 422);
[$c, $x] = railAppel(['portail' => 'formation', 'entrees' => [
    ['id' => 'formation-accueil', 'label' => 'Accueil', 'groupe' => 'Quotidien'],
    ['id' => 'formation-videos', 'label' => str_repeat('v', 120), 'groupe' => 'Contenus', 'ecrans' => ['formation-videos', 'formation-media x']],
    ['id' => '', 'label' => 'sans id'],
    'pas un objet',
]]);
verifier('rail : 200', $c, 200);
verifier('rail : {ok, n}', $x, ['ok' => true, 'n' => 2]);
$g = $GLOBALS['reglages']['rail:formation'] ?? [];
verifier('rail : rangé sous rail:formation', array_keys($g), ['formation-accueil', 'formation-videos']);
verifier('rail : libellé ≤ 80', mb_strlen($g['formation-videos']['label'] ?? ''), 80);
verifier('rail : écrans nettoyés', $g['formation-videos']['ecrans'] ?? null, ['formation-videos', 'formation-mediax']);
verifier('rail : écrans par défaut = l’id', $g['formation-accueil']['ecrans'] ?? null, ['formation-accueil']);
verifier('rail : ordre reçu', [$g['formation-accueil']['ordre'] ?? null, $g['formation-videos']['ordre'] ?? null], [0, 1]);
verifier('rail : vu aujourd’hui', $g['formation-accueil']['vu'] ?? null, date('Y-m-d'));
[$c, $x] = railAppel(['portail' => 'pilotage', 'entrees' => [
    ['id' => 'catalogue', 'label' => 'Catalogue', 'groupe' => 'Produits', 'ecrans' => ['catalogue', 'anaprod', 'manque'], 'alias' => ['anaprod', 'manque', 'autre', 'ana prod']],
    ['id' => 'benchmark', 'label' => 'Benchmark', 'groupe' => 'Produits', 'alias' => 'x'],
]]);
$gp = $GLOBALS['reglages']['rail:pilotage'] ?? [];
verifier('rail : alias gardés, parmi les écrans seulement', $gp['catalogue']['alias'] ?? null, ['anaprod', 'manque']);
verifier('rail : sans alias, une liste vide', $gp['benchmark']['alias'] ?? null, []);
unset($GLOBALS['reglages']['rail:pilotage']);
// Un vieil onglet redéclare une liste plus courte : l'entrée neuve reste.
railAppel(['portail' => 'formation', 'entrees' => [['id' => 'formation-accueil', 'label' => 'Accueil', 'groupe' => 'Quotidien']]]);
verifier('rail : vieil onglet, entrée neuve gardée', array_keys($GLOBALS['reglages']['rail:formation'] ?? []), ['formation-accueil', 'formation-videos']);
$beaucoup = [];
for ($i = 0; $i < 250; $i++) { $beaucoup[] = ['id' => 'pilotage-e' . $i, 'label' => 'E' . $i, 'groupe' => 'G']; }
[$c, $x] = railAppel(['portail' => 'pilotage', 'entrees' => $beaucoup]);
verifier('rail : 200 entrées au plus', $x['n'] ?? null, 200);
// Au jeton des portails (sans identité) : le Marketing et le Recrutement seulement ; un magasin, jamais.
$GLOBALS['identite'] = null; $GLOBALS['jeton'] = true;
verifier('rail : jeton, marketing', railAppel(['portail' => 'marketing', 'entrees' => [['id' => 'marketing-dashboard', 'label' => 'Tableau de bord', 'groupe' => 'G']]])[0], 200);
verifier('rail : jeton, formation refusé', railAppel(['portail' => 'formation', 'entrees' => []])[0], 403);
$GLOBALS['identite'] = ['role' => 'franchise', 'source' => 'code', 'nom' => 'Namur']; $GLOBALS['jeton'] = false;
verifier('rail : magasin refusé', railAppel(['portail' => 'formation', 'entrees' => []])[0], 403);

/* --- GET /ecrans/vues : la vraie ep_ecran_vues (endpoints.php), dans un processus à part (le cockpit y définit
       setting() et body()) ; la base est une doublure qui rend des lignes fixes. --- */
$code = <<<'PHP'
final class Db {
    public static function config(): array { return []; }
    public static function exec(string $q, array $p = []): int { return 0; }
    public static function row(string $q, array $p = []): ?array {
        $h = date('Y-m-d');
        $rail = ['formation-accueil' => ['label' => 'Accueil', 'groupe' => 'Q', 'ecrans' => ['formation-accueil'], 'ordre' => 1, 'vu' => $h],
            'formation-vieux' => ['label' => 'Vieux', 'groupe' => 'Q', 'ecrans' => ['formation-vieux'], 'ordre' => 0, 'vu' => '2020-01-01'],
            'formation-videos' => ['label' => 'Vidéos', 'groupe' => 'C', 'ecrans' => ['formation-videos'], 'ordre' => 0, 'vu' => $h]];
        return ($p[0] ?? '') === 'rail:formation' ? ['value' => json_encode($rail)] : null;
    }
    public static function rows(string $q, array $p = []): array {
        $h = date('Y-m-d'); $v = date('Y-m-d', strtotime('-2 days'));
        if (str_contains($q, 'GROUP BY ecran, jour')) {
            return [['ecran' => 'formation-accueil', 'jour' => $v, 'n' => 2], ['ecran' => 'formation-accueil', 'jour' => $h, 'n' => 3],
                ['ecran' => 'resultatJour', 'jour' => $h, 'n' => 4], ['ecran' => 'marketing-social-cal', 'jour' => $v, 'n' => 1]];
        }
        return [['ecran' => 'formation-accueil', 'acteur' => 'Pierre', 'n' => 4], ['ecran' => 'formation-accueil', 'acteur' => 'Fanny', 'n' => 1],
            ['ecran' => 'formation-accueil', 'acteur' => '', 'n' => 2],
            ['ecran' => 'resultatJour', 'acteur' => 'Sam', 'n' => 4], ['ecran' => 'marketing-social-cal', 'acteur' => 'Julie', 'n' => 1]];
    }
}
PHP;
$code .= 'require ' . var_export(__DIR__ . '/../src/endpoints.php', true) . '; require ' . var_export(__DIR__ . '/../src/usage_portails.php', true) . ';'
    . '$_GET = ["jours" => "30"]; $sans = ep_ecran_vues();'
    . '$_GET = ["jours" => "30", "portail" => "formation"]; $f = ep_ecran_vues();'
    . '$_GET = ["portail" => "pilotage"]; $p = ep_ecran_vues();'
    . '$_GET = ["portail" => "rien"]; $x = ep_ecran_vues(); $xc = http_response_code();'
    . 'echo json_encode(["sans" => $sans, "f" => $f, "p" => $p, "x" => $x, "xc" => $xc,'
    . ' "railVide" => json_encode($p["rail"]), "railPlein" => substr(json_encode($f["rail"]), 0, 1)]);';
$eo = [];
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $eo);
$v = json_decode(implode("\n", $eo), true);
verifier('vues : la lecture répond', is_array($v), true);
$v = is_array($v) ? $v : [];
$cles = static fn (array $r): array => array_column($r['ecrans'] ?? [], 'ecran');
verifier('vues sans portail : tous les écrans', $cles($v['sans'] ?? []), ['formation-accueil', 'resultatJour', 'marketing-social-cal']);
verifier('vues sans portail : la forme d’avant', array_keys($v['sans'] ?? []), ['depuis', 'joursListe', 'ecrans', 'acteurs', 'total']);
verifier('vues sans portail : une ligne d’avant', array_keys($v['sans']['ecrans'][0] ?? []), ['ecran', 'total', 'jours']);
verifier('vues formation : ses écrans', $cles($v['f'] ?? []), ['formation-accueil']);
verifier('vues formation : le portail', $v['f']['portail'] ?? null, 'formation');
verifier('vues formation : total', $v['f']['total'] ?? null, 5);
verifier('vues formation : personnes (sans l’acteur vide)', $v['f']['ecrans'][0]['personnes'] ?? null, 2);
verifier('vues formation : dernier jour', $v['f']['ecrans'][0]['dernier'] ?? null, date('Y-m-d'));
verifier('vues formation : acteurs du portail', array_keys($v['f']['acteurs'] ?? []), ['formation-accueil']);
verifier('vues formation : le rail actif, par ordre', array_keys($v['f']['rail'] ?? []), ['formation-videos', 'formation-accueil']);
verifier('vues pilotage : les clés sans préfixe', $cles($v['p'] ?? []), ['resultatJour']);
verifier('vues pilotage : rail vide', $v['p']['rail'] ?? null, []);
verifier('vues : rail vide encodé en objet JSON', $v['railVide'] ?? null, '{}');
verifier('vues : rail plein encodé en objet JSON', $v['railPlein'] ?? null, '{');
verifier('vues : portail inconnu 422', [$v['xc'] ?? null, $v['x']['error'] ?? null], [422, 'portail inconnu']);

if ($echecs) { fwrite(STDERR, "ÉCHEC\n - " . implode("\n - ", $echecs) . "\n"); exit(1); }
echo "OK — usage des portails\n";
