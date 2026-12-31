<?php
declare(strict_types=1);
// Page de test : le bandeau des deux listes, avec les vrais fichiers.
require __DIR__.'/../../public/vendor/autoload.php';
define('ROOT','http://sync.test');
echo '<!doctype html><html lang="pl"><meta charset="utf-8"><title>Synchronization fixture</title><body>';
foreach(['orders','complaints'] as $sync_kind){
    require __DIR__.'/../../App/Views/page_components/synchronization_status.view.php';
}
echo '</body></html>';
