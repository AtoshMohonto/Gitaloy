<?php
/**
 * Database connection.
 *
 * Do not write passwords here. On the live server copy config.sample.php to
 * config.local.php and fill it in. Environment variables (DB_HOST, DB_PORT,
 * DB_NAME, DB_USER, DB_PASS) also work and win over the file.
 */
require_once dirname(__DIR__) . '/includes/migrations.php';

date_default_timezone_set('Asia/Dhaka');

function appConfig(string $key, string $default = ''): string
{
    static $file = null;
    if ($file === null) {
        $path = __DIR__ . '/config.local.php';
        $file = is_file($path) ? (array) require $path : [];
    }
    $env = getenv($key);
    return $env !== false && $env !== '' ? $env : (string) ($file[$key] ?? $default);
}

// Visitors never see PHP errors; they go to the server's error log.
ini_set('display_errors', appConfig('APP_DEBUG') === '1' ? '1' : '0');
ini_set('log_errors', '1');

function getDbConnection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = appConfig('DB_HOST', '127.0.0.1');
    $port = appConfig('DB_PORT', '3306');
    $name = appConfig('DB_NAME', 'gitaloy');
    $user = appConfig('DB_USER', 'root');
    $pass = appConfig('DB_PASS');
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ];

    try {
        try {
            $db = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, $options);
        } catch (PDOException $e) {
            if ((int) $e->getCode() !== 1049) { // 1049 = this database does not exist yet
                throw $e;
            }
            $db = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, $options);
            $db->exec('CREATE DATABASE `' . str_replace('`', '', $name) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $db->exec('USE `' . str_replace('`', '', $name) . '`');
        }
        $db->exec("SET time_zone = '+06:00'");
        if (installedSchemaVersion($db) < SCHEMA_VERSION) {
            runMigrations($db);
        }
    } catch (Throwable $e) {
        error_log('Gitaloy database: ' . $e->getMessage());
        showDatabaseError();
    }

    return $pdo = $db;
}

function showDatabaseError(): never
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Database not available; see the error log.\n");
        exit(1);
    }
    http_response_code(503);
    header('Retry-After: 60');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="bn"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Gitaloy</title>'
        . '<body style="font-family:sans-serif;max-width:32rem;margin:15vh auto;padding:0 1.5rem;line-height:1.7;color:#064e3b">'
        . '<h1>ডাটাবেসে সংযোগ হচ্ছে না</h1><p>একটু পরে আবার চেষ্টা করুন। আপনি সাইটের মালিক হলে <b>config/config.local.php</b> ফাইলের ডাটাবেসের তথ্য মিলিয়ে দেখুন।</p>'
        . '<p>The database is not available. Please try again shortly.</p></body></html>';
    exit;
}
