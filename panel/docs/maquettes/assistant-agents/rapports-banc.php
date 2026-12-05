#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Le banc des rapports d'agents (05/12/2026) : ce que src/assistant_rapports.php dit à partir des réponses RÉELLES d'un
 * magasin, lues en ligne par GET et rangées dans un dossier — sans base, sans rien écrire.
 *
 *   php panel/docs/maquettes/assistant-agents/rapports-banc.php <dossier>
 *
 * Le dossier contient : offres.json (/exploitation/offres-client?shop=), promos.json (/exploitation/promos-magasin),
 * bundles.json (/assistant/magasin/bundles), cartes.json (/fidelite/cartes), profils.json (/fidelite/profils/magasin),
 * qualite.json (/controles/qualite?shop=), formations.json (/formation/continue/magasin), avant.json (/assistant/magasin/equipe) ;
 * et, pour le Spécialiste vente : bureaux-dev.json (/dashboard/bureaux-dev?shop=), commandes-jour.json
 * (/dashboard/commandes/jour?shop=), commandes-periode.json (/dashboard/commandes/periode?shop=&du=&au=, 7 jours),
 * livraison.json (/dashboard/livraison?shop=), entreprises.json (/dashboard/clients/entreprises?shop=). Ces réponses portent
 * des noms et des coordonnées : le dossier reste hors du dépôt, et le banc n'en sort que des comptes.
 * Il y écrit rapport-<agent>.json (ce que GET /assistant/magasin/rapport répondra) et apres.json (l'équipe avec les
 * nouvelles fonctions), que capturer-rapports.cjs sert à l'écran.
 */

require __DIR__ . '/../../../src/assistant_rapports.php';
date_default_timezone_set('Europe/Brussels');   // l'heure du serveur

$d = rtrim((string) ($argv[1] ?? ''), '/');
if ($d === '' || !is_dir($d)) { fwrite(STDERR, "usage : php rapports-banc.php <dossier>\n"); exit(2); }
$lire = static function (string $f) use ($d): ?array {
    $j = is_file("$d/$f.json") ? json_decode((string) file_get_contents("$d/$f.json"), true) : null;
    return is_array($j) && !isset($j['error']) ? $j : null;
};
$now = time();
$auj = date('Y-m-d', $now);
$mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'][(int) date('n', $now) - 1];
$vente = agrVente($lire('offres')['offres'] ?? null, null, $now);   // aucun magasin n'a allumé le poste (GET /reseau/offres-suivi)
$jour = $lire('commandes-jour');
// Comme agrRapport : refusés aux commandes, les comptes de TF Buddy le sont aux bureaux ; la réponse de la page fait foi sinon.
$liv = is_array($jour) && !empty($jour['tfb']['refus']) ? ['ok' => false, 'refus' => true] : $lire('livraison');
$bur = agrVenteBureaux($lire('bureaux-dev'), $jour, $liv, agrEntreprises($lire('entreprises')), agrSemaine($lire('commandes-periode')), $now);
$R = [
    'specialiste-vente' => ['lignes' => array_merge(agrGroupe('Offres', $vente['lignes']), $bur['lignes']), 'aFaire' => array_merge($bur['urgent'], $vente['aFaire'], $bur['aFaire'])],
    'specialiste-marketing' => agrMarketing($lire('promos'), $lire('bundles'), $lire('cartes'), $lire('profils'), $auj),
    'controle-qualite' => agrQualite($lire('qualite'), preg_replace('/^de ([aeiouéèêh])/iu', 'd’$1', 'de ' . $mois)),
    'formateur' => agrFormation($lire('formations')['dossiers'] ?? null),
];
foreach ($R as $agent => $r) {
    file_put_contents("$d/rapport-$agent.json", json_encode(['agent' => $agent] + $r + ['luLe' => date('H:i', $now)], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    echo "\n== $agent\n";
    foreach ($r['lignes'] as $l) { echo '   ', str_pad($l['libelle'], 36), ' ', $l['valeur'], $l['ton'] !== '' ? ' [' . $l['ton'] . ']' : '', $l['detail'] !== '' ? '  — ' . $l['detail'] : '', "\n"; }
    foreach ($r['aFaire'] as $f) { echo '   à faire : ', $f['faire'], ' (', $f['raison'], ') → ', $f['bouton'], "\n"; }
}
$eq = $lire('avant');
if ($eq !== null) {
    foreach ($eq['agents'] as &$a) { $a['fonction'] = AGT_AGENTS[$a['id']]['fonction'] ?? $a['fonction']; $a['rapport'] = in_array($a['id'], AGT_RAPPORTS, true); }
    unset($a);
    file_put_contents("$d/apres.json", json_encode($eq, JSON_UNESCAPED_UNICODE));
}
