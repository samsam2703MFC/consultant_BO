<?php
/**
 * Banc de capture de la maquette « magasin sans Instagram » (17/12/2026). Le banc de l'éditeur unique au magasin
 * (../../editeur-unique-magasin/banc/router.php : session du gérant de Halle, base *_test seulement), avec en plus,
 * pour la capture « avant », la Page Facebook et le compte Instagram de Halle marqués reliés : l'espace boutique
 * montre alors tout ce qu'il fait aujourd'hui avec Instagram. PAS du module.
 */
declare(strict_types=1);
if (!preg_match('/_test$/', (string) getenv('COCKPIT_DB_NAME'))) { http_response_code(500); echo 'Banc : base de test seulement.'; return true; }
$uri = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (!str_contains($uri, '/api/v1/social')) { return false; }
require_once dirname(__DIR__, 4) . '/api/social/src/api.php';
socShopPut('4', ['ig' => '@latelierby.halle', 'conn' => ['fb' => 'connected', 'igs' => 'connected', 'ads' => 'connected', 'at' => date('Y-m-d H:i:s')]]);
return require dirname(__DIR__, 2) . '/editeur-unique-magasin/banc/router.php';
