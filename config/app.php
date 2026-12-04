<?php
// Sanitary Shop Management System — configuration.
// MySQL is the default (cloud sync). SQLite is the local fallback
// when MySQL is not available, so the app works fully offline.
// Override with environment variables or storage/config.local.php (git-ignored).
$local = __DIR__ . '/../storage/config.local.php';
if (file_exists($local)) {
    $localCfg = require $local;
    if (is_array($localCfg)) {
        foreach ($localCfg as $k => $v) {
            $_ENV[$k] = $v;
            // getenv() reads the real process env, NOT $_ENV. Mirror local
            // config into it (without clobbering real env vars, which win).
            if (getenv($k) === false && is_scalar($v)) { putenv($k . '=' . $v); }
        }
    }
}
return [
    'app_name' => 'Sanitary Shop',
    'driver' => getenv('SANITARY_DB_DRIVER') ?: 'mysql', // mysql | sqlite
    'mysql' => [
        'host' => getenv('SANITARY_DB_HOST') ?: '127.0.0.1',
        'port' => (int)(getenv('SANITARY_DB_PORT') ?: 3306),
        'name' => getenv('SANITARY_DB_NAME') ?: 'sanitary_shop',
        'user' => getenv('SANITARY_DB_USER') ?: 'root',
        'pass' => getenv('SANITARY_DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],
    'sqlite_path' => __DIR__ . '/../storage/sanitary_shop.sqlite',
    // Initial admin password. Change it on first login (forced).
    'admin_password' => getenv('SANITARY_ADMIN_PASSWORD') ?: 'admin12345',
    'admin_username' => 'admin',
    'session_name' => 'sanitary_shop_session',
    'currency' => 'Rs',
];
