<?php
// Bootstrap: sessions, security headers, config, DB, helpers, auth.
$config = require __DIR__ . '/../config/app.php';
ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') { ini_set('session.cookie_secure', '1'); }
session_name($config['session_name']);
if (session_status() === PHP_SESSION_NONE) { session_start(); }
// Idle timeout: 2 hours.
if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > 7200) {
    session_unset(); session_destroy(); session_start();
}
$_SESSION['last_activity'] = time();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') { header('Strict-Transport-Security: max-age=31536000'); }
require __DIR__ . '/Core/helpers.php';
require __DIR__ . '/Core/db.php';
require __DIR__ . '/Core/auth.php';
try {
    $db = db_connect($config);
    db_init($db, $config);
    $dbDriver = db_driver($db);
} catch (Throwable $e) {
    http_response_code(500);
    die('Database connection failed. Check MySQL settings in storage/config.local.php or use the SQLite fallback. Error: ' . htmlspecialchars($e->getMessage()));
}
