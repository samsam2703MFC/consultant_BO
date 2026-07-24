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
    // NB: CRM consultant accounts live in the `crm_users` table, not here.
    // Create one with a bcrypt password:
    //   php -r "echo password_hash('votre-mot-de-passe', PASSWORD_BCRYPT), PHP_EOL;"
    //   INSERT INTO crm_users (email, password_hash, name, role)
    //     VALUES ('vous@latelierby.be', '<hash>', 'Votre Nom', 'admin');
    //
    // Code administrateur qui autorise la (ré)initialisation d'un mot de passe
    // depuis l'écran de login. Changez-le ! (bcrypt de préférence)
    'crm_admin_code_hash' => '',   // php -r "echo password_hash('votre-code', PASSWORD_BCRYPT);"
    // 'crm_admin_code'   => 'CHANGE_ME',   // ou en clair (ignoré si le hash est défini)
];
