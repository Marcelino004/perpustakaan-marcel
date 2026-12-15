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
        header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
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

function asset_url(string $path): string
{
    $clean = ltrim($path, '/');
    $fullPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
    $ver = is_file($fullPath) ? (string)filemtime($fullPath) : '1';
    return base_url($clean . '?v=' . $ver);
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
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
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
const PASSWORD_HASH_OPTIONS = ['cost' => 12];
const SESSION_IDLE_TIMEOUT = 3600;

function send_private_headers(): void
{
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
    }
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function escape_like(string $value): string
{
    return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
}

function validate_iso_date(?string $date): ?string
{
    if ($date === null || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
        return null;
    }
    if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return null;
    }
    return $date;
}

function csv_safe_cell(mixed $value): string
{
    $str = (string)($value ?? '');
    if ($str !== '' && preg_match('/^[\s\x00-\x1F]*[=+\-@]/u', $str)) {
        return "'" . $str;
    }
    return $str;
}

function get_client_ip(): string
{
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    if (in_array($remote, ['127.0.0.1', '::1'], true)) {
        $cfIp = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP) !== false) {
            return $cfIp;
        }
    }
    return filter_var($remote, FILTER_VALIDATE_IP) !== false ? $remote : '0.0.0.0';
}

function ensure_rate_limit_table(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS pustaka_rate_limits (
            bucket_key CHAR(64) NOT NULL,
            hits INT UNSIGNED NOT NULL DEFAULT 0,
            reset_at INT UNSIGNED NOT NULL,
            PRIMARY KEY (bucket_key),
            KEY idx_rate_reset_at (reset_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $ensured = true;
}

/**
 * Check whether a rate-limit bucket is currently blocked.
 *
 * @return array{blocked: bool, retry_after: int, hits: int}
 */
function rate_limit_status(PDO $pdo, string $bucket, int $maxAttempts, int $windowSeconds): array
{
    try {
        ensure_rate_limit_table($pdo);
        $now = time();
        $key = hash('sha256', $bucket);

        $stmt = $pdo->prepare('SELECT hits, reset_at FROM pustaka_rate_limits WHERE bucket_key = ? LIMIT 1');
        $stmt->execute([$key]);
        $row = $stmt->fetch();

        if (!$row || (int)$row['reset_at'] <= $now) {
            return ['blocked' => false, 'retry_after' => 0, 'hits' => 0];
        }

        $hits = (int)$row['hits'];
        $retry = max(1, (int)$row['reset_at'] - $now);
        return [
            'blocked' => $hits >= $maxAttempts,
            'retry_after' => $retry,
            'hits' => $hits,
        ];
    } catch (Throwable $e) {
        return ['blocked' => false, 'retry_after' => 0, 'hits' => 0];
    }
}

function rate_limit_hit(PDO $pdo, string $bucket, int $windowSeconds): void
{
    try {
        ensure_rate_limit_table($pdo);
        $now = time();
        $resetAt = $now + $windowSeconds;
        $key = hash('sha256', $bucket);

        $stmt = $pdo->prepare(
            'INSERT INTO pustaka_rate_limits (bucket_key, hits, reset_at)
             VALUES (?, 1, ?)
             ON DUPLICATE KEY UPDATE
               hits = IF(reset_at <= ?, 1, hits + 1),
               reset_at = IF(reset_at <= ?, ?, reset_at)'
        );
        $stmt->execute([$key, $resetAt, $now, $now, $resetAt]);

        if (random_int(1, 50) === 1) {
            $prune = $pdo->prepare('DELETE FROM pustaka_rate_limits WHERE reset_at <= ?');
            $prune->execute([$now]);
        }
    } catch (Throwable $e) {
        // Non-fatal fallback if rate-limit table write fails.
    }
}

function rate_limit_clear(PDO $pdo, string $bucket): void
{
    try {
        ensure_rate_limit_table($pdo);
        $stmt = $pdo->prepare('DELETE FROM pustaka_rate_limits WHERE bucket_key = ?');
        $stmt->execute([hash('sha256', $bucket)]);
    } catch (Throwable $e) {
        // Ignore cleanup errors.
    }
}

function safe_same_origin_referer(): string
{
    $fallback = base_url();
    $referer = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
    if ($referer === '') {
        return $fallback;
    }

    $parsed = parse_url($referer);
    if (!is_array($parsed)) {
        return $fallback;
    }

    $scheme = strtolower((string)($parsed['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return $fallback;
    }

    $refHost = strtolower((string)($parsed['host'] ?? ''));
    $currentHostHeader = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $currentHost = preg_replace('/:\d+$/', '', $currentHostHeader);
    if ($refHost === '' || $currentHost === '' || $refHost !== $currentHost) {
        return $fallback;
    }

    $path = (string)($parsed['path'] ?? '/');
    if ($path === '' || str_starts_with($path, '//') || !str_starts_with($path, $fallback)) {
        return $fallback;
    }

    $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?' . $parsed['query'] : '';
    return $path . $query;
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
        redirect(safe_same_origin_referer());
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
    $safeUrl = str_replace(["\r", "\n"], '', $url);
    header('Location: ' . $safeUrl);
    exit;
}

function clear_user_session(): void
{
    unset($_SESSION['user'], $_SESSION['last_activity']);
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

function current_user(): ?array
{
    static $verified = false;

    if (empty($_SESSION['user']) || !is_array($_SESSION['user']) || empty($_SESSION['user']['id'])) {
        return null;
    }

    if (!$verified) {
        $verified = true;

        $lastActivity = (int)($_SESSION['last_activity'] ?? 0);
        if ($lastActivity > 0 && (time() - $lastActivity) > SESSION_IDLE_TIMEOUT) {
            clear_user_session();
            set_flash('error', 'Sesi login Anda telah berakhir karena tidak ada aktivitas. Silakan masuk kembali.');
            return null;
        }

        try {
            $pdo = get_db();
            $stmt = $pdo->prepare(
                'SELECT id, kode_anggota, username, nama_lengkap, email, role, status
                 FROM users
                 WHERE id = ?
                 LIMIT 1'
            );
            $stmt->execute([(int)$_SESSION['user']['id']]);
            $row = $stmt->fetch();

            if (!$row || $row['status'] !== 'aktif') {
                clear_user_session();
                return null;
            }

            $_SESSION['user'] = [
                'id' => (int)$row['id'],
                'kode_anggota' => $row['kode_anggota'],
                'username' => $row['username'],
                'nama_lengkap' => $row['nama_lengkap'],
                'email' => $row['email'],
                'role' => $row['role'],
            ];
            $_SESSION['last_activity'] = time();
        } catch (Throwable $e) {
            return null;
        }
    }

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
    send_private_headers();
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
