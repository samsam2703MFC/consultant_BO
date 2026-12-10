#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Le garde-fou des couleurs en dur des AUTRES feuilles du dashboard magasin (panel/public/dashboard/*.css sauf
 * dashboard.css, qui a le sien : tests_couleurs_dashboard.php). Décision 24b de l'audit complet, 09/12/2026 (Sam : « oui
 * fais les autres feuilles aussi ») ; l'étude : panel/docs/maquettes/decisions-audit-complet/24b-autres-feuilles/.
 * Sans base, sans réseau, sans navigateur.
 *
 *   php panel/bin/tests_couleurs_feuilles.php
 *
 * Chaque feuille a son fichier de données, panel/bin/couleurs_feuilles/<feuille>.php, qui renvoie
 *   ['lot' => 'A'|'B'|'C', 'faite' => bool, 'permises' => [valeur => raison], 'retirees' => [classe => raison]]
 * ('retirees', facultatif : les classes des règles mortes retirées, qui ne doivent pas revenir). Un lot n'écrit que les
 * fichiers de ses feuilles : deux lots travaillent en parallèle sans se toucher. La règle est celle de dashboard.css
 * (couleurs_commun.php, ccdDeTrop) : une feuille faite ne garde en dur que
 *   - le blanc, et le blanc en transparence ;
 *   - une autre opacité d'un jeton, écrite en rgba() avec les trois nombres du jeton (dont le survol d'un bouton
 *     destructeur du §3, rgba(179, 38, 30, 0.07), qui n'a pas de jeton) ;
 *   - les valeurs de ses PERMISES (la clé : #RRGGBB en capitales, ou rgba(r, g, b, a) comme ccdCle), chacune avec sa raison ;
 * et jamais color-mix() (une tablette d'avant 2023 perdrait la couleur). Une feuille pas encore faite est seulement
 * comptée. Pour marquer une feuille faite : 'faite' => true dans son fichier, ses PERMISES avec leur raison, et ce test vert.
 */

$racine = dirname(__DIR__, 2);
require __DIR__ . '/couleurs_commun.php';

const CCF_DOSSIER = 'panel/public/dashboard';
const CCF_DONNEES = 'panel/bin/couleurs_feuilles';

/** Les couleurs de trop d'une feuille : [{ligne, selecteur, propriete, valeur, pourquoi}]. */
function ccfInterdites(string $css, array $brut, array $J, array $permises): array
{
    $L = []; $derivees = ccdDeriveesAvecJeton($brut);
    foreach (ccdRegles($css) as $r) {
        foreach ($r['decls'] as $d) {
            foreach (ccdCouleurs($d['val']) as $c) {
                $pourquoi = ccdDeTrop($d['val'], $c, $brut, $J, $derivees);
                if ($pourquoi === null) { continue; }
                if (isset($permises[ccdCle($c['rgba'])]) && !str_starts_with($pourquoi, 'le repli')) { continue; }
                $L[] = ['ligne' => $d['ligne'], 'selecteur' => $r['sel'], 'propriete' => $d['prop'], 'valeur' => $c['texte'], 'pourquoi' => $pourquoi];
            }
        }
    }
    return $L;
}
/** Les valeurs de PERMISES qui ne sont plus dans la feuille (à retirer de la liste). */
function ccfPermisesSansObjet(string $css, array $permises): array
{
    $vues = [];
    foreach (ccdRegles($css) as $r) { foreach ($r['decls'] as $d) { foreach (ccdCouleurs($d['val']) as $c) { $vues[ccdCle($c['rgba'])] = true; } } }
    return array_values(array_filter(array_keys($permises), static fn ($v) => !isset($vues[$v])));
}
/** Une classe écrite dans un sélecteur de la feuille (hors commentaires). */
function ccfClasseEcrite(string $css, string $classe): bool
{
    return (bool) preg_match('/\.' . preg_quote(ltrim($classe, '.'), '/') . '(?![\w-])/', ccdSansCommentaires($css));
}

$global = (string) file_get_contents("$racine/shared/public/assets/ds/global.css");
[$brut, $J] = ccdJetons($global);

echo "La règle elle-même, sur une feuille d'essai\n";
$essai = ".a{color:#5c5852}.b{color:var(--muted-2,#5c5852)}.c{background:rgba(141,29,44,.05)}.d{border:1px solid rgba(63,122,82,.25)}"
    . ".e{background:#fff;border-color:rgba(255,255,255,.4)}.f{background:rgba(179,38,30,.07)}.g{color:#2a2622}.h{color:rgba(0,0,0,.3)}.i{color:#6f1622}";
$I = ccfInterdites($essai, $brut, $J, []);
verifie('égale à un jeton, repli inutile, dérivée à jeton, presque jeton, noir, survol bordeaux : 6 de trop ; opacité d’un jeton, blanc, survol destructeur : rien',
    array_column($I, 'selecteur') === ['.a', '.b', '.c', '.g', '.h', '.i'], json_encode(array_column($I, 'selecteur')));
verifie('une valeur permise ne compte plus, sauf un repli', count(ccfInterdites($essai, $brut, $J, ['#2A2622' => 'essai', 'rgba(0, 0, 0, 0.3)' => 'essai', '#5C5852' => 'essai'])) === 3);

echo "Les feuilles et leurs fichiers de données\n";
$feuilles = array_map(static fn ($f) => basename($f, '.css'), array_filter(glob("$racine/" . CCF_DOSSIER . '/*.css') ?: [], static fn ($f) => basename($f) !== 'dashboard.css'));
$fichiers = array_map(static fn ($f) => basename($f, '.php'), glob("$racine/" . CCF_DONNEES . '/*.php') ?: []);
sort($feuilles); sort($fichiers);
verifie('chaque feuille a son fichier de données (couleurs_feuilles/<feuille>.php)', array_diff($feuilles, $fichiers) === [], implode(', ', array_diff($feuilles, $fichiers)));
verifie('chaque fichier de données a sa feuille', array_diff($fichiers, $feuilles) === [], implode(', ', array_diff($fichiers, $feuilles)));

$D = []; $formes = [];
foreach (array_intersect($feuilles, $fichiers) as $f) {
    $x = require "$racine/" . CCF_DONNEES . "/$f.php";
    $bon = is_array($x) && is_bool($x['faite'] ?? null) && is_array($x['permises'] ?? null) && in_array($x['lot'] ?? null, ['A', 'B', 'C'], true)
        && is_array($x['retirees'] ?? []) && array_filter(array_merge($x['permises'], $x['retirees'] ?? []), static fn ($r) => !is_string($r) || trim($r) === '') === [];
    if (!$bon) { $formes[] = $f; continue; }
    $D[$f] = $x;
}
verifie('chaque fichier renvoie lot, faite, permises (et retirees), chaque valeur avec sa raison', $formes === [], implode(', ', $formes));
$clesMal = [];
foreach ($D as $f => $x) { foreach (array_keys($x['permises']) as $v) { if (!preg_match('/^(#[0-9A-F]{6}|rgba\(\d{1,3}, \d{1,3}, \d{1,3}, (0|1|0\.\d{1,3})\))$/', $v)) { $clesMal[] = "$f : $v"; } } }
verifie('chaque valeur permise est écrite comme ccdCle (#RRGGBB, rgba(r, g, b, a))', $clesMal === [], implode(' | ', $clesMal));

$faites = array_keys(array_filter($D, static fn ($x) => $x['faite']));
foreach (['A', 'B', 'C'] as $lot) {
    $L = array_keys(array_filter($D, static fn ($x) => $x['lot'] === $lot));
    echo "\nLot $lot : " . count(array_intersect($L, $faites)) . ' feuille(s) faite(s) sur ' . count($L) . "\n";
    foreach ($L as $f) {
        $css = (string) file_get_contents("$racine/" . CCF_DOSSIER . "/$f.css");
        $x = $D[$f];
        if (!$x['faite']) {
            $n = count(ccfInterdites($css, $brut, $J, $x['permises']));
            echo "  ..  $f.css : pas encore faite ($n couleur(s) de trop aujourd’hui)\n";
            continue;
        }
        $I = ccfInterdites($css, $brut, $J, $x['permises']);
        verifie("$f.css : aucune couleur en dur de trop", $I === [],
            implode("\n      ", array_map(static fn ($c) => "$f.css:{$c['ligne']}  {$c['selecteur']} { {$c['propriete']}: {$c['valeur']} }  [{$c['pourquoi']}]", array_slice($I, 0, 30))) . (count($I) > 30 ? "\n      … " . count($I) . ' en tout' : ''));
        $so = ccfPermisesSansObjet($css, $x['permises']);
        if ($x['permises']) { verifie("$f.css : chaque valeur permise est encore dans la feuille (sinon : la retirer)", $so === [], implode(' | ', $so)); }
        verifie("$f.css : pas de color-mix()", !str_contains(ccdSansCommentaires($css), 'color-mix('));
        $rev = array_values(array_filter(array_keys($x['retirees'] ?? []), static fn ($cl) => ccfClasseEcrite($css, $cl)));
        if (!empty($x['retirees'])) { verifie("$f.css : les règles mortes retirées ne reviennent pas", $rev === [], implode(', ', $rev)); }
    }
}

echo "\ndashboard.css : les règles mortes retirées en 24b\n";
$dash = (string) file_get_contents("$racine/" . CCF_DOSSIER . '/dashboard.css');
// La journée au téléphone : la légende .jm-leg, la rangée .jm-r et les cuissons .jm-c puis .jm-cl (retirées de dashboard.js
// le 19/11/2026), qu'aucun script n'écrit plus ; la preuve est dans la NOTE de 24b.
foreach (['jm-leg', 'jm-r', 'jm-c', 'jm-cl'] as $cl) {
    verifie(".$cl (la journée au téléphone, qu’aucun script n’écrit) ne revient pas", !ccfClasseEcrite($dash, $cl));
}

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
