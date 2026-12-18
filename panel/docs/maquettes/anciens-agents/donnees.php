<?php
// Les valeurs réelles de GET /assistant/coachs (réglage absent : les valeurs de départ du code), sans base de données.
final class Db { public static function __callStatic($n, $a) { return in_array($n, ['all', 'rows', 'fetchAll'], true) ? [] : null; } }
require __DIR__ . '/../../../src/assistant_magasin.php';
echo json_encode(ep_assistant_coachs(), JSON_UNESCAPED_UNICODE);
