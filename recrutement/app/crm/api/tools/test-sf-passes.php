<?php
/**
 * Tests de la garde des passes quotidiennes du CRM (countdown, guides) quand le cockpit porte les deux applications
 * — sans base : `setting()` et `setting_put()` sont des doublures.
 *   php app/crm/api/tools/test-sf-passes.php
 * Relais allumé (sf_apps_cockpit = '1') : cdn_passe() et gd_passe() rendent tout de suite, sans rien lire d'autre ni
 * rien écrire (le cockpit envoie les rappels ; deux passes = deux fois chaque rappel). Éteint : leur chemin habituel.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$REGLAGES = [];
$LUS = [];
$ECRITS = [];
function setting(string $k, $defaut = null): ?string { global $REGLAGES, $LUS; $LUS[] = $k; return $REGLAGES[$k] ?? $defaut; }
function setting_put(string $k, ?string $v): void { global $REGLAGES, $ECRITS; $ECRITS[] = $k; $REGLAGES[$k] = $v; }
function db(): PDO { throw new RuntimeException('base lue'); }
require __DIR__ . '/../lib/countdown.php';
require __DIR__ . '/../lib/guides.php';
require_once __DIR__ . '/../lib/sf_relais.php';

$reussis = 0; $rates = 0;
function ok(string $nom, bool $v, string $detail = ''): void
{
    global $reussis, $rates;
    if ($v) { $reussis++; echo "  ok   $nom\n"; } else { $rates++; echo "  RATÉ $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
/** Remet les doublures : la passe du jour déjà faite (le chemin habituel s'arrête là, sans base). */
function remettre(?string $relais): void
{
    global $REGLAGES, $LUS, $ECRITS;
    $auj = (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d');
    $REGLAGES = ['cdn_schema_v' => '4', 'cdn_passe_le' => $auj, 'guides_passe_le' => $auj];
    if ($relais !== null) $REGLAGES['sf_apps_cockpit'] = $relais;
    $LUS = []; $ECRITS = [];
}

echo "Garde\n";
remettre(null);
ok('sf_passes_au_cockpit() : faux sans réglage', sf_passes_au_cockpit() === false);
remettre('0');
ok('sf_passes_au_cockpit() : faux à 0', sf_passes_au_cockpit() === false);
remettre('1');
ok('sf_passes_au_cockpit() : vrai à 1', sf_passes_au_cockpit() === true);

echo "Relais allumé : rien ne part\n";
foreach ([false, true] as $force) {
    remettre('1');
    $r = cdn_passe($force);
    ok('cdn_passe(' . ($force ? 'force' : '') . ') : rend tout de suite, marquée « cockpit »', $r === ['passe' => false, 'cockpit' => true], json_encode($r));
    ok('cdn_passe(' . ($force ? 'force' : '') . ') : seul sf_apps_cockpit est lu, rien n’est écrit', $LUS === ['sf_apps_cockpit'] && $ECRITS === [], json_encode([$LUS, $ECRITS]));
}
remettre('1');
$r = gd_passe();
ok('gd_passe() : rend tout de suite, marquée « cockpit »', $r === ['passe' => false, 'cockpit' => true], json_encode($r));
ok('gd_passe() : seul sf_apps_cockpit est lu, rien n’est écrit', $LUS === ['sf_apps_cockpit'] && $ECRITS === [], json_encode([$LUS, $ECRITS]));

echo "Relais éteint : le chemin habituel\n";
foreach ([null, '0'] as $relais) {
    $nom = $relais === null ? 'absent' : "« $relais »";
    remettre($relais);
    $r = cdn_passe();
    ok("cdn_passe(), relais $nom : passe habituelle (avant 8 h ou déjà faite aujourd’hui)", $r === ['passe' => false], json_encode($r));
    remettre($relais);
    $r = gd_passe();
    ok("gd_passe(), relais $nom : passe habituelle (déjà faite aujourd’hui)", $r === ['passe' => false], json_encode($r));
    ok("gd_passe(), relais $nom : son propre réglage du jour est lu", in_array('guides_passe_le', $LUS, true), json_encode($LUS));
}
remettre(null);
$REGLAGES['cdn_passe_le'] = '2000-01-01';
$base = false;
try { cdn_passe(true); } catch (RuntimeException $e) { $base = $e->getMessage() === 'base lue'; }
ok('cdn_passe(force), relais éteint : la passe part (elle va à la base)', $base && in_array('cdn_passe_le', $ECRITS, true), json_encode($ECRITS));

echo "\n$reussis réussis, $rates ratés\n";
exit($rates === 0 ? 0 : 1);
