<?php
/**
 * Optionnel : ce module réutilise automatiquement le config.local.php du CRM
 * présent sur le même serveur (/var/www/crm/public/api/config.local.php) —
 * il n'y a normalement RIEN à configurer ici.
 *
 * Copiez ce fichier en `config.local.php` uniquement si ce module doit se
 * connecter avec d'autres identifiants que le CRM.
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
