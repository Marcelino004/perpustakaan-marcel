<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'init.php') {
    http_response_code(403);
    exit('403 Forbidden');
}

if (PHP_SAPI !== 'cli') {
    if (DIRECTORY_SEPARATOR !== '\\') {
        ini_set('display_errors', '0');
    }
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
    }
}

function base_url(string $path = ''): string
{
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $base = preg_replace('#/(admin|member|api)$#', '', rtrim($scriptDir, '/'));
    $base = rtrim((string)$base, '/');
    $clean = ltrim($path, '/');

    if ($clean === '') {
        return $base === '' ? '/' : $base . '/';
    }

    $query = '';
    if (str_contains($clean, '?')) {
        [$clean, $queryPart] = explode('?', $clean, 2);
        $query = '?' . $queryPart;
    }

    static $cleanRoutes = [
        'index.php' => 'katalog',
        'login.php' => 'masuk',
        'register.php' => 'daftar',
        'logout.php' => 'keluar',
        'admin/index.php' => 'admin/dashboard',
        'admin/books.php' => 'admin/buku',
        'admin/users.php' => 'admin/pengguna',
        'admin/borrowings.php' => 'admin/sirkulasi',
        'admin/reports.php' => 'admin/laporan',
        'member/index.php' => 'anggota/peminjaman',
        'member/profile.php' => 'anggota/profil',
        'member/borrow.php' => 'anggota/pinjam',
        'api/books.php' => 'api/books',
    ];

    if (isset($cleanRoutes[$clean])) {
        $clean = $cleanRoutes[$clean];
    }

    return ($base === '' ? '' : $base) . '/' . $clean . $query;
}

function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    return (int)($_SERVER['SERVER_PORT'] ?? 80) === 443;
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_name('PUSTAKA_SESSID');
    session_set_cookie_params([
        'path' => base_url(),
        'httponly' => true,
        'secure' => is_https_request(),
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/database.php';

const FINE_RATE_PER_DAY = 2000;
const DEFAULT_LOAN_DAYS = 7;

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        http_response_code(403);
        set_flash('error', 'Sesi formulir tidak valid atau kedaluwarsa. Muat ulang halaman lalu coba lagi.');
        redirect($_SERVER['HTTP_REFERER'] ?? base_url());
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $user = current_user();
    return $user !== null && $user['role'] === 'admin';
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('error', 'Silakan masuk terlebih dahulu untuk mengakses halaman tersebut.');
        redirect(base_url('login.php'));
    }
}

function require_role(string $role): void
{
    require_login();
    $user = current_user();
    if ($user === null || $user['role'] !== $role) {
        http_response_code(403);
        set_flash('error', 'Anda tidak memiliki hak akses ke halaman tersebut.');
        redirect($user && $user['role'] === 'admin' ? base_url('admin/index.php') : base_url('member/index.php'));
    }
}

function format_rupiah(int|float $amount): string
{
    return 'Rp ' . number_format((float)$amount, 0, ',', '.');
}

function format_date_id(?string $date): string
{
    if (!$date) {
        return '-';
    }

    $months = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    $ts = strtotime($date);
    if ($ts === false) {
        return $date;
    }

    $m = (int)date('n', $ts);
    return date('d', $ts) . ' ' . ($months[$m] ?? date('M', $ts)) . ' ' . date('Y', $ts);
}

function calculate_overdue_days(string $dueDate, ?string $referenceDate = null): int
{
    $due = new DateTimeImmutable($dueDate);
    $ref = new DateTimeImmutable($referenceDate ?? date('Y-m-d'));

    if ($ref <= $due) {
        return 0;
    }

    return (int)$due->diff($ref)->days;
}

function user_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    if (count($parts) === 0) {
        return 'PS';
    }
    if (count($parts) === 1) {
        return strtoupper(substr($parts[0], 0, 2));
    }

    return strtoupper(substr($parts[0], 0, 1) . substr($parts[count($parts) - 1], 0, 1));
}

function generate_member_code(PDO $pdo, string $role): string
{
    $prefix = $role === 'admin' ? 'ADM' : 'ANG';
    $year = date('Y');
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role = ?');
    $stmt->execute([$role]);
    $seq = (int)$stmt->fetchColumn() + 1;

    do {
        $code = $role === 'admin'
            ? sprintf('%s-%03d', $prefix, $seq)
            : sprintf('%s-%s-%03d', $prefix, $year, $seq);
        $check = $pdo->prepare('SELECT id FROM users WHERE kode_anggota = ?');
        $check->execute([$code]);
        $exists = (bool)$check->fetchColumn();
        $seq++;
    } while ($exists);

    return $code;
}

function generate_transaction_code(PDO $pdo): string
{
    $ym = date('Ym');
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM borrowings WHERE kode_transaksi LIKE ?');
    $stmt->execute(["TRX-{$ym}-%"]);
    $seq = (int)$stmt->fetchColumn() + 1;

    do {
        $code = sprintf('TRX-%s-%03d', $ym, $seq);
        $check = $pdo->prepare('SELECT id FROM borrowings WHERE kode_transaksi = ?');
        $check->execute([$code]);
        $exists = (bool)$check->fetchColumn();
        $seq++;
    } while ($exists);

    return $code;
}

// Keep active borrowings marked overdue once the due date passes.
function sync_overdue_borrowings(PDO $pdo): void
{
    $pdo->exec(
        "UPDATE borrowings
         SET status = 'terlambat'
         WHERE status = 'dipinjam' AND tanggal_jatuh_tempo < CURDATE()"
    );
}

function is_nav_active(string $targetPath): bool
{
    $current = str_replace('\\', '/', $_SERVER['PHP_SELF'] ?? '');
    return str_ends_with($current, '/' . ltrim($targetPath, '/'));
}
