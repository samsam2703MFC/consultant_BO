<?php
/**
 * L'Atelier By — Espace Candidat : configuration.
 *
 * Values are read from environment variables when present (recommended in
 * production, e.g. via Apache SetEnv or the system environment), and fall
 * back to sane local-dev defaults otherwise.
 */

$config = [
    'db' => [
        'host'    => getenv('DB_HOST')    ?: '127.0.0.1',
        'port'    => getenv('DB_PORT')    ?: '3306',
        'name'    => getenv('DB_NAME')    ?: 'atelier_candidat',
        'user'    => getenv('DB_USER')    ?: 'root',
        'pass'    => getenv('DB_PASS')    ?: '',
        'charset' => 'utf8mb4',
    ],
    // Comma-separated list of allowed origins for CORS during development.
    // In production the SPA is served from the same origin, so this is unused.
    'cors_origins' => getenv('CORS_ORIGINS') ?: 'http://localhost:5173',
    // Demo mode: auto-authenticates candidate #1 so the portal works without
    // a login screen (mirrors the prototype). Set to '0' to require login.
    'demo_mode'    => getenv('DEMO_MODE') === '0' ? false : true,
    'demo_candidate_id' => 1,
    // NB: consultant access to the CRM is managed by the `crm_users` table
    // (per-account e-mail + bcrypt password), not by config here.
    // Break-glass code that authorises setting/resetting a consultant password
    // from the login form (POST /reset-password). Prefer CRM_ADMIN_CODE_HASH
    // (a bcrypt hash) in production; CRM_ADMIN_CODE (plaintext) is a dev default.
    'crm_admin_code'      => getenv('CRM_ADMIN_CODE') ?: 'atelier-admin',
    'crm_admin_code_hash' => getenv('CRM_ADMIN_CODE_HASH') ?: '',
];

// Optional local override (NOT committed) — put DB credentials here on hosts
// without environment variables. See config.local.example.php.
$localFile = __DIR__ . '/config.local.php';
if (is_file($localFile)) {
    $local = require $localFile;
    if (is_array($local)) {
        if (isset($local['db']) && is_array($local['db'])) {
            $config['db'] = array_merge($config['db'], $local['db']);
        }
        foreach (['cors_origins', 'demo_mode', 'demo_candidate_id', 'crm_admin_code', 'crm_admin_code_hash'] as $k) {
            if (array_key_exists($k, $local)) {
                $config[$k] = $local[$k];
            }
        }
    }
}

return $config;
