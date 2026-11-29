<?php
// Un faux cockpit pour les tests (php -S … faux_cockpit.php) : garde chaque requête dans $FAUX_COCKPIT_JOURNAL.
$j = getenv('FAUX_COCKPIT_JOURNAL') ?: sys_get_temp_dir() . '/faux_cockpit.jsonl';
file_put_contents($j, json_encode(['methode' => $_SERVER['REQUEST_METHOD'], 'uri' => $_SERVER['REQUEST_URI'], 'cookie' => $_COOKIE['cockpit_s'] ?? '', 'service' => $_SERVER['HTTP_X_MARKETING_SERVICE'] ?? '',
    'corps' => json_decode((string) file_get_contents('php://input'), true)]) . "\n", FILE_APPEND);
header('Content-Type: application/json');
$listes = [
    '/consulant_bo/api/cockpit/stores' => [['id' => '12', 'code' => 'HAL', 'nom' => 'Halle', 'fr' => 'Alain Dubois SRL', 'zone' => 'Halle'], ['id' => '14', 'code' => 'WAT', 'nom' => 'Waterloo', 'fr' => '', 'zone' => 'Brabant wallon']],
    '/consulant_bo/api/cockpit/consultants' => [['id' => 'u3', 'nom' => 'Sophie Lambert', 'role' => 'Consultant réseau']],
    '/consulant_bo/api/cockpit/fournisseurs' => [['id' => 1, 'nom' => 'Puratos', 'perim' => 'farines']],
    '/consulant_bo/api/cockpit/produits/parametrage/liste' => ['produits' => [['pid' => 1, 'nom' => 'Croissant pur beurre', 'cat' => 'Viennoiseries', 'actif' => true],
        ['pid' => 2, 'nom' => 'Pain d\'antan', 'cat' => 'Pains', 'actif' => false]], 'magasins' => [['id' => '12', 'nom' => 'Halle']]],
];
$chemin = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// Le résultat de la semaine (objectif du jour, réalisé) : 870 € sur 1 000 € aujourd'hui.
if ($chemin === '/consulant_bo/api/cockpit/exploitation/periode') {
    echo json_encode(['reseau' => ['jours' => [['date' => date('Y-m-d', strtotime('-1 day')), 'objectif' => 900, 'ca' => 950, 'passe' => true, 'aujourdhui' => false],
        ['date' => date('Y-m-d'), 'objectif' => 1000, 'ca' => 870, 'passe' => true, 'aujourdhui' => true]]]]);
    exit;
}
// Le reporting du cockpit (consultant/src/rapports.php) : un aperçu, puis son HTML.
if ($chemin === '/consulant_bo/api/cockpit/rapports/apercu' && $_SERVER['REQUEST_METHOD'] === 'POST') { echo json_encode(['ok' => true, 'runId' => 77, 'statut' => 'genere', 'resume' => '2 tâches sous le seuil']); exit; }
if ($chemin === '/consulant_bo/api/cockpit/rapports/run/77') {
    header('Content-Type: text/html; charset=UTF-8');
    echo '<html><head><style>td{color:red}</style></head><body><h2>Bilan des tâches de la période</h2><table><tr><th>Magasin</th><th>Faites</th><th>Contrôlées</th></tr>'
        . '<tr><td>Halle</td><td>92 %</td><td>88 %</td></tr><tr><td>Waterloo</td><td>61 %</td><td>40 %</td></tr></table><p>Waterloo &amp; ses photos en retard.</p></body></html>';
    exit;
}
if (isset($listes[$chemin])) { echo json_encode($listes[$chemin], JSON_UNESCAPED_UNICODE); exit; }
echo json_encode(['ok' => true, 'sops' => [['code' => 'SOP-001', 'titre' => 'Ouverture du magasin']]]);
