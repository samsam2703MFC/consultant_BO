<?php
declare(strict_types=1);

/**
 * « ↻ Relire » relit tout (05/12/2026, Sam : « dans le refresh du dashboard faire un reload de tout le dashboard, de toutes
 * les sections de l'opérationnel », « parfait qu'il relise les photos aussi »). Le code du dashboard, lu comme source : le
 * bouton passe par relireTout, la relecture complète demande un calcul neuf et relit les photos, la relecture automatique
 * ne change pas. Les gestes se mesurent au navigateur : panel/docs/maquettes/relire-tout/mesurer.cjs et autres-pages.cjs.
 * php panel/bin/tests_relire_tout.php
 */

$ko = 0;
function verifie(string $quoi, bool $ok): void
{
    global $ko;
    echo ($ok ? 'ok   ' : 'ÉCHEC') . " $quoi\n";
    if (!$ok) { $ko++; }
}
/** Le corps d'une fonction du fichier, de son nom à la première ligne « } » au même retrait. */
function corps(string $js, string $nom): string
{
    return preg_match('/^  function ' . preg_quote($nom, '/') . '\(.*?^  \}$/ms', $js, $m) === 1 ? $m[0] : '';
}

$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');

// Le bouton.
verifie('« ↻ Relire » ([data-recharger]) appelle relireTout',
    preg_match("/\\[data-recharger\\]'\\)\\.forEach\\(b => b\\.addEventListener\\('click', relireTout\\)\\)/", $js) === 1);
verifie('aucun autre geste ne garde l\'ancien « charger(true) » sur [data-recharger]',
    preg_match("/\\[data-recharger\\][^\\n]*charger\\(true\\)/", $js) === 0);

// La relecture complète.
$rt = corps($js, 'relireTout');
verifie('relireTout existe', $rt !== '');
verifie('une relecture complète par minute au plus', str_contains($rt, '>= 60000') && str_contains($rt, 'S.toutA'));
verifie('ce que les pages ont en mémoire est marqué à relire (aux, res, st)',
    str_contains($rt, "S.vieux['a|' + k]") && str_contains($rt, "S.vieux['r|' + k]") && str_contains($rt, "S.vieux['s|' + k]"));
verifie('NEUF ne vaut que le temps de charger(true) : remis à faux quoi qu\'il arrive',
    preg_match('/NEUF = complet;\s*try \{ charger\(true\); \} finally \{ NEUF = false; \}/', $rt) === 1);
verifie('rien n\'est vidé : ni S.aux, ni S.res, ni S.st', preg_match('/delete S\.(aux|res|st)\b|S\.(aux|res|st) = \{\}/', $rt) === 0);

// Le calcul neuf.
verifie('avecNeuf ajoute rafraichir=1, une seule fois, hors des longues séries',
    preg_match("/const avecNeuf = \\(cle, path\\) => NEUF && !NEUF_SAUF\\.includes\\(String\\(cle\\)\\.split\\('\\|'\\)\\[0\\]\\) && !\\/\\[\\?&\\]rafraichir=\\/\\.test\\(path\\)/", $js) === 1);
verifie('les longues séries gardent leur lecture : 30 mois de ventes, frise, seuils, note Google',
    preg_match("/const NEUF_SAUF = \\['valo', 'frJ', 'meta', 'avis'\\];/", $js) === 1);
$la = corps($js, 'lireAux');
verifie('lireAux relit une clé marquée à relire, puis ôte la marque',
    str_contains($la, "S.vieux['a|' + cle]") && str_contains($la, "delete S.vieux['a|' + cle]"));
verifie('lireAux passe par avecNeuf', str_contains($la, 'lire(avecNeuf(cle, avecCache(cle, path)))'));
verifie('le Résultat d\'une période passe par avecNeuf et sa marque', str_contains($js, "lire(avecNeuf('res', p))") && str_contains($js, "delete S.vieux['r|' + kr]"));
verifie('les ventes de la période suivent leur marque', str_contains($js, "delete S.vieux['s|' + ks]"));
verifie('l\'état de départ porte vieux et toutA', preg_match('/\bvieux: \{\}, toutA: 0,/', $js) === 1);

// Les photos.
$op = corps($js, 'opCharger');
verifie('Opérationnel : les photos se relisent en relecture complète (cqRelire, liens neufs)', str_contains($op, 'if (NEUF) { cqRelire(); }'));
verifie('Opérationnel : hors relecture complète, les photos gardent leur règle (lues une fois, puis au quart d\'heure)',
    str_contains($op, 'lireAux(cleCQ(), cheminCQ(), force && !S.aux[cleCQ()]);'));
$cq = corps($js, 'cqRelire');
verifie('cqRelire : jamais deux fois dans la même minute, sans le cache partagé', str_contains($cq, '< 60000') && str_contains($cq, "'&rafraichir=1'"));

// La relecture automatique ne change pas.
preg_match_all('/setInterval\([^\n]*/', $js, $m);
$auto = implode("\n", $m[0]);
verifie('les relectures automatiques appellent charger(true), jamais relireTout', str_contains($auto, 'charger(true)') && !str_contains($auto, 'relireTout'));
verifie('NEUF n\'est posé qu\'à un seul endroit', preg_match_all('/\bNEUF = (?!false)/', $js) === 1);

echo $ko === 0 ? "\nTout passe.\n" : "\n$ko échec(s).\n";
exit($ko === 0 ? 0 : 1);
