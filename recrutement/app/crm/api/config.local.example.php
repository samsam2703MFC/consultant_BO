<?php
/**
 * Copy this file to `config.local.php` on the server and fill in real values.
 * `config.local.php` is git-ignored so credentials never reach the repo.
 *
 * Only the keys you set here override the defaults in config.php.
 */
return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => '3306',
        'name' => 'atelierby_db',
        'user' => 'sam',
        'pass' => 'CHANGE_ME',
    ],
    // Same-origin in production; leave as-is unless the API is on another host.
    'cors_origins' => '',
    // true = auto-login the demo candidate (no login screen).
    'demo_mode' => true,
];
