<?php
// « Par agent » tel que le serveur le rend (amParAgent), sur les nombres d'exemple de la maquette, sans base de données.
final class Db { public static function __callStatic($n, $a) { return in_array($n, ['all', 'rows', 'fetchAll'], true) ? [] : null; } }
require __DIR__ . '/../../../src/assistant_magasin.php';
$rangs = [['k' => 'pierre', 'n' => 118], ['k' => 'specialiste-vente', 'n' => 96], ['k' => 'coach', 'n' => 61], ['k' => 'vente', 'n' => 44],
    ['k' => 'directeur-financier', 'n' => 38], ['k' => 'community-manager', 'n' => 31], ['k' => 'formateur', 'n' => 24]];
echo json_encode(amParAgent($rangs), JSON_UNESCAPED_UNICODE);
