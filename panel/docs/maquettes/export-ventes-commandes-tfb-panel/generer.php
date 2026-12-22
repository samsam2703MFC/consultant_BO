<?php
// php generer.php <autoload de TFB-Panel> <sortie.xlsx> : l'onglet proposé, écrit par le vrai XlsxWriter du panel. Commandes FICTIVES.
require $argv[1];
use App\User\Services\Report\XlsxWriter;
$j = static fn (int $d, int $h, int $m) => ['value' => intdiv(gmmktime(0, 0, 0, 12, $d, 2026), 86400) + 25569 + ($h * 60 + $m) / 1440, 'format' => 'datetime'];
$d = static fn (int $d) => ['value' => intdiv(gmmktime(0, 0, 0, 12, $d, 2026), 86400) + 25569, 'format' => 'date'];
$rows = [
    [4101, $j(15, 8, 0), 'Bureau Delta SRL', 900, 'Entreprise', 'Comptoir', 'Remise', 'Différé', 'T1501', $d(15), 86.40],
    [4107, $j(16, 12, 0), 'Camille Exemple', 31, 'Particulier', 'Webshop', 'Remise', 'Webshop', 'T1388', $d(13), 24.60],
    [4112, $j(17, 9, 30), 'Dominique Essai', 44, 'Particulier', 'Comptoir', 'Remise', 'Carte', 'T1622', $d(17), 42.00],
    [4115, $j(18, 7, 45), 'Atelier Fictif SA', 912, 'Entreprise', 'Comptoir', 'Nouvelle', null, null, null, 118.00],
    [4120, $j(19, 10, 0), 'Sacha Modèle', 58, 'Particulier', 'Webshop', 'Remise', 'Webshop', 'T1709', $d(19), 31.90],
    [4126, $j(20, 11, 15), 'Alix Test', 63, 'Particulier', 'Comptoir', 'Nouvelle', null, null, null, 27.50],
    [4131, $j(21, 16, 0), 'Camille Exemple', 31, 'Particulier', 'Comptoir', 'Remise', 'Espèces', 'T1840', $d(21), 18.70],
];
$vide = array_fill(0, 9, null);
file_put_contents($argv[2], XlsxWriter::write([[
    'name' => 'Commandes', 'title' => 'L’Atelier By Gosselies · mardi 15 décembre 2026 – lundi 21 décembre 2026 · Commandes',
    'note' => 'Les commandes prévues dans la période. Avec un ticket, elles sont déjà dans les ventes, à la date du ticket.',
    'headers' => ['N° commande', 'Prévue le', 'Client', 'N° client', 'Type', 'Canal', 'État', 'Paiement', 'N° ticket', 'Date du ticket', 'Montant TTC'],
    'rows' => $rows, 'formats' => [10 => 'money'], 'widths' => [13, 17, 24, 10, 12, 11, 11, 11, 11, 15, 14],
    'total' => ['Total', ...$vide, 349.10],
    'after' => [['type' => 'row', 'values' => ['Avec un ticket (5) : déjà dans les ventes', ...$vide, ['value' => 203.60, 'format' => 'money']]],
        ['type' => 'row', 'values' => ['Sans ticket (2) : pas dans les ventes', ...$vide, ['value' => 145.50, 'format' => 'money']]]],
]], '€'));
