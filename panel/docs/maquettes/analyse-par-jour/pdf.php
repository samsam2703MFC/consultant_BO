<?php
declare(strict_types=1);
/**
 * L'export PDF de « Tous les produits » (Vendre › Analyse, 04/12/2026), pour les captures : la page que compose la route
 * GET /dashboard/analyse/document (daDocumentHtml de panel/src/dashboard_analyse.php, gabarit A4 de doc_magasin.php), sur
 * la réponse de /dashboard/analyse/periode passée par fichier (FICTIVE ici : fausse API des vidéos).
 *   php pdf.php <periode.json> "<magasin>"   → la page HTML sur la sortie (capturer.cjs l'imprime en PDF)
 */
require __DIR__ . '/../../../src/dashboard_analyse.php';

$D = json_decode((string) file_get_contents($argv[1] ?? ''), true);
if (!is_array($D) || !isset($D['produits'])) { fwrite(STDERR, "periode.json attendu\n"); exit(2); }
echo daDocumentHtml($D, (string) ($argv[2] ?? 'Magasin'));
