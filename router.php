<?php
declare(strict_types=1);

/**
 * Router untuk PHP built-in development server (VS Code terminal):
 *   php -S 127.0.0.1:8000 router.php
 */
if (PHP_SAPI !== 'cli-server') {
    http_response_code(403);
    exit('403 Forbidden');
}

$uriPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/');
$trimmed = trim($uriPath, '/');

// Blokir akses langsung ke folder internal
if (preg_match('#^(config|database|includes|deploy|docs)(/|$)#i', $trimmed)) {
    http_response_code(403);
    exit('403 Forbidden');
}

// Layani aset statis secara langsung
$fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $trimmed);
if ($trimmed !== '' && is_file($fullPath) && !str_ends_with(strtolower($trimmed), '.php')) {
    return false;
}

$routes = [
    '' => 'index.php',
    'katalog' => 'index.php',
    'masuk' => 'login.php',
    'daftar' => 'register.php',
    'keluar' => 'logout.php',
    'admin' => 'admin/index.php',
    'admin/dashboard' => 'admin/index.php',
    'admin/buku' => 'admin/books.php',
    'admin/pengguna' => 'admin/users.php',
    'admin/sirkulasi' => 'admin/borrowings.php',
    'admin/laporan' => 'admin/reports.php',
    'anggota' => 'member/index.php',
    'anggota/peminjaman' => 'member/index.php',
    'anggota/profil' => 'member/profile.php',
    'anggota/pinjam' => 'member/borrow.php',
    'api/books' => 'api/books.php',
];

if (isset($routes[$trimmed])) {
    $target = $routes[$trimmed];
    $_SERVER['SCRIPT_NAME'] = '/' . $target;
    $_SERVER['PHP_SELF'] = '/' . $target;
    require __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $target);
    return true;
}

http_response_code(404);
exit('404 Not Found');
