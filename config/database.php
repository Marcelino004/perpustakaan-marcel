<?php
declare(strict_types=1);

// Cegah akses langsung ke file config/database.php melalui URL browser
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'database.php') {
    http_response_code(403);
    exit('403 Forbidden');
}

// Muat konfigurasi kredensial lokal (gitignored, chmod 640 di server produksi)
$localDbConfig = __DIR__ . '/db.local.php';
if (is_file($localDbConfig) && is_readable($localDbConfig)) {
    require_once $localDbConfig;
}

if (!defined('DB_HOST')) {
    define('DB_HOST', getenv('PUSTAKA_DB_HOST') ?: '127.0.0.1');
}
if (!defined('DB_PORT')) {
    define('DB_PORT', getenv('PUSTAKA_DB_PORT') ?: '3306');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', getenv('PUSTAKA_DB_NAME') ?: 'db_perpustakaan_marcel');
}
if (!defined('DB_USER')) {
    $envUser = getenv('PUSTAKA_DB_USER');
    $isLocalDev = (DIRECTORY_SEPARATOR === '\\' || PHP_SAPI === 'cli');
    define('DB_USER', $envUser !== false && $envUser !== '' ? $envUser : ($isLocalDev ? 'root' : ''));
}
if (!defined('DB_PASS')) {
    $envPass = getenv('PUSTAKA_DB_PASS');
    define('DB_PASS', $envPass !== false ? $envPass : '');
}

function get_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (DB_USER === '') {
        http_response_code(500);
        exit('Konfigurasi koneksi database belum tersedia.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT,
        DB_NAME
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        exit('Koneksi database sedang tidak tersedia. Silakan coba beberapa saat lagi.');
    }

    return $pdo;
}
