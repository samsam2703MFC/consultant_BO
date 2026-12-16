<?php
/**
 * La connexion de ce module : `config.local.php` à côté de index.php. Sur le
 * serveur, le déploiement le pose UNE fois (copie de celui du CRM) puis ne le
 * touche plus ; ce module ne lit pas la configuration d'une autre application.
 */
return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => '3306',
        'name' => 'atelierby_db',
        'user' => 'sam',
        'pass' => 'CHANGE_ME',
    ],
];
