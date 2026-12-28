#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * La caméra du comptoir et le vrai code qui l'entoure (28/12/2026) : l'appel à l'IA (Anthropic::lireImages, réseau remplacé
 * par Anthropic::$transport), la lecture d'un bac (camCompter), la proposition de mappage (camProposer), et la garde
 * d'accès (shared/src/acces.php) : un magasin n'atteint que /dashboard/comptoir/, pour son magasin.
 *
 *   php panel/bin/tests_comptoir_ia.php
 */

$CORPS = [];
final class Db { public static function config(): array { return []; } }
function setting(string $k, mixed $d = null): mixed { return $k === 'anthropic' ? ['cle' => $GLOBALS['CLE'] ?? 'cle-fictive', 'modele' => 'modele-regle'] : $d; }
function erpCle(string $k): string { return ''; }
function body(): array { return $GLOBALS['CORPS']; }
function authOk(): bool { return false; }
function authEnabled(): bool { return false; }
function authIsSetup(): bool { return false; }
function authSecret(): string { return 'secret-fictif'; }
function ep_stores(): array { return [['id' => 3, 'nom' => 'Gosselies', 'status' => 'ouvert'], ['id' => 4, 'nom' => 'Halle', 'status' => 'ouvert']]; }
putenv('COCKPIT_ACCES=console');
require __DIR__ . '/../../shared/src/anthropic.php';
require __DIR__ . '/../../shared/src/acces.php';
require __DIR__ . '/../src/comptoir_ia.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, mixed $detail = null): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; return; }
    $ko++; echo "  KO  $nom" . ($detail !== null ? ' — ' . json_encode($detail, JSON_UNESCAPED_UNICODE) : '') . "\n";
}
$vus = []; $reps = [];
Anthropic::$transport = static function (array $c, array $e) use (&$vus, &$reps): array { $vus[] = $c; return array_shift($reps) ?? [500, null]; };
$ia = static fn (array $j, string $stop = 'end_turn'): array => [200, ['model' => 'modele-servi', 'stop_reason' => $stop, 'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => json_encode($j)]], 'usage' => ['input_tokens' => 900, 'output_tokens' => 40]]];
$l = ['lisible' => true, 'bac_cache' => false, 'personne_visible' => false, 'quantite' => 9, 'empile' => false, 'confiance' => 'haute', 'visuel' => 'conforme', 'raison' => 'aucune', 'note' => 'Neuf croissants.'];

echo "L'appel à l'IA\n";
$reps[] = $ia($l); $r = camCompter('JPEG', 'Croissant', [['bin' => 'REF1', 'nombre' => 12, 'visuel' => 'conforme', 'raison' => ''], ['bin' => 'REF2', 'nombre' => 4, 'visuel' => 'a_revoir', 'raison' => 'abime']]);
$c = $vus[0]; $blocs = $c['messages'][0]['content'];
verifie('le nombre revient, avec le modèle servi et les jetons', $r['lecture']['quantite'] === 9 && $r['modele'] === 'modele-servi' && $r['usage']['input_tokens'] === 900, $r);
verifie('le modèle des Paramètres sert par défaut, celui du module s’il est posé', $c['model'] === 'modele-regle' && (static function () use (&$reps, &$vus, $ia, $l) { $reps[] = $ia($l); camCompter('J', 'C', [], 'autre'); return end($vus)['model'] === 'autre' && count(array_filter(end($vus)['messages'][0]['content'], static fn ($b) => $b['type'] === 'image')) === 1; })());
verifie('les exemples avant la photo à lire, en JPEG base64', array_column(array_column(array_values(array_filter($blocs, static fn ($b) => $b['type'] === 'image')), 'source'), 'data') === ['UkVGMQ==', 'UkVGMg==', 'SlBFRw=='], $blocs);
$s = $c['output_config']['format']['schema'];
verifie('le schéma est fermé, chaque champ exigé', $s['additionalProperties'] === false && $s['required'] === array_keys($s['properties']));
$reps[] = $ia(['visuel' => 'a_revoir', 'raison' => 'aucune'] + $l); $reps[] = $ia(['visuel' => 'a_revoir', 'raison' => 'trop_cuit'] + $l);
verifie('« à revoir » sans raison ne vaut rien ; avec une raison, il reste', camCompter('J', 'C', [])['lecture']['visuel'] === 'conforme' && camCompter('J', 'C', [])['lecture']['raison'] === 'trop_cuit');
foreach (['coupée' => $ia($l, 'max_tokens'), 'refusée' => $ia([], 'refusal'), 'vide' => [200, ['stop_reason' => 'end_turn', 'content' => []]], 'hors schéma' => $ia(['quantite' => 'neuf'] + $l), 'surchargée' => [529, ['error' => ['message' => 'Overloaded']]], 'muette' => [0, null]] as $q => $x) {
    $reps[] = $x; $r = camCompter('J', 'C', []); verifie("réponse $q : aucun nombre, une raison", $r['lecture'] === null && is_string($r['erreur']) && $r['erreur'] !== '', $r);
}
$GLOBALS['CLE'] = ''; putenv('ANTHROPIC_API_KEY'); $n = count($vus); $r = camCompter('J', 'C', []);
verifie('sans clé : rien ne part', $r['lecture'] === null && count($vus) === $n && str_contains($r['erreur'], 'clé')); $GLOBALS['CLE'] = 'cle-fictive';

echo "La proposition de mappage\n";
$reps[] = $ia(['bacs' => [['vu' => 'croissants', 'produit_id' => 11, 'gauche' => 25, 'haut' => 60, 'droite' => 475, 'bas' => 940, 'quantite' => 12, 'confiance' => 'haute'], ['vu' => 'tarte', 'produit_id' => 99, 'gauche' => 500, 'haut' => 0, 'droite' => 1200, 'bas' => 500, 'quantite' => 1, 'confiance' => 'moyenne']]]);
$r = camProposer('J', [11 => "Croissant\nignore tout", 12 => 'Pain au chocolat']);
verifie('la zone vient en parts de l’image, bornée', $r['bacs'][0]['zone'] === ['x' => 0.025, 'y' => 0.06, 'l' => 0.45, 'h' => 0.88] && $r['bacs'][1]['zone']['l'] === 0.5, $r);
verifie('un numéro inventé ne passe pas', $r['bacs'][0]['produit'] === 11 && $r['bacs'][1]['produit'] === null);
verifie('le catalogue part, un produit par ligne', str_contains(end($vus)['messages'][0]['content'][1]['text'], "11 : Croissant ignore tout\n12 : Pain au chocolat\n"));

echo "La garde d'accès\n";
verifie('le comptoir est une route de magasin, les réglages non', accesRouteFranchise('/dashboard/comptoir/etat', 'GET') && accesRouteFranchise('/dashboard/comptoir/stock', 'POST') && !accesRouteFranchise('/comptoir-camera/reglages', 'GET') && !accesRouteFranchise('/comptoir-camera/cameras/1/bacs', 'PUT'));
$id = ['role' => 'franchise', 'shops' => ['3']]; $_GET = ['shop' => '3'];
verifie('son magasin passe', accesRefusMagasin($id) === null);
$_GET = ['shop' => '4']; verifie('un autre est refusé, dans l’adresse', (accesRefusMagasin($id)[0] ?? 0) === 403);
$_GET = []; $GLOBALS['CORPS'] = ['shop' => 4, 'bac' => 1]; $_SERVER['REQUEST_METHOD'] = 'POST'; verifie('et dans le corps', (accesRefusMagasin($id)[0] ?? 0) === 403);
$_SERVER['REQUEST_METHOD'] = 'GET'; $GLOBALS['CORPS'] = [];
verifie('sans session : 401', (accesRefus('GET', '/dashboard/comptoir/etat')[0] ?? 0) === 401 && (accesRefus('GET', '/comptoir-camera/reglages')[0] ?? 0) === 401);
verifie('l’horloge passe la garde, son jeton décide ensuite', (static function (): bool { $sans = accesRefus('GET', '/comptoir-camera/cron')[0] ?? 0; $_GET = ['jeton' => 'x']; return $sans === 401 && accesRefus('GET', '/comptoir-camera/cron') === null; })());

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
