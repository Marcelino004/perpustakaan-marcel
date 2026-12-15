<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
send_private_headers();

if (is_logged_in()) {
    redirect(is_admin() ? base_url('admin/index.php') : base_url('member/index.php'));
}

$error = '';
$identifierInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identifierInput = mb_substr(trim((string)($_POST['identifier'] ?? $_POST['email'] ?? '')), 0, 120);
    $password = (string)($_POST['password'] ?? '');

    if ($identifierInput === '' || $password === '') {
        $error = 'Username atau email serta kata sandi wajib diisi.';
    } elseif (strlen($password) > 128) {
        $error = 'Username, email, atau kata sandi tidak sesuai. Periksa kembali kredensial Anda.';
    } else {
        $pdo = get_db();
        $ip = get_client_ip();
        $ipBucket = 'login_ip:' . $ip;
        $idBucket = 'login_id:' . $ip . ':' . strtolower($identifierInput);

        $ipLimit = rate_limit_status($pdo, $ipBucket, 25, 900);
        $idLimit = rate_limit_status($pdo, $idBucket, 8, 900);

        if ($ipLimit['blocked'] || $idLimit['blocked']) {
            $retrySec = max($ipLimit['retry_after'], $idLimit['retry_after']);
            $retryMin = (int)ceil($retrySec / 60);
            http_response_code(429);
            header('Retry-After: ' . $retrySec);
            $error = 'Terlalu banyak percobaan masuk yang gagal. Silakan coba kembali dalam ' . $retryMin . ' menit.';
        } else {
            $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1');
            $stmt->execute([$identifierInput, $identifierInput]);
            $account = $stmt->fetch();

            // Constant-cost fallback hash prevents timing-based account enumeration.
            $dummyHash = '$2y$12$' . str_repeat('A', 53);
            $hashToCheck = $account ? (string)$account['password_hash'] : $dummyHash;
            $passwordValid = password_verify($password, $hashToCheck);

            if (!$account || !$passwordValid) {
                rate_limit_hit($pdo, $ipBucket, 900);
                rate_limit_hit($pdo, $idBucket, 900);
                $error = 'Username, email, atau kata sandi tidak sesuai. Periksa kembali kredensial Anda.';
            } elseif ($account['status'] !== 'aktif') {
                rate_limit_hit($pdo, $idBucket, 900);
                $error = 'Akun Anda sedang berstatus nonaktif. Hubungi petugas perpustakaan.';
            } else {
                rate_limit_clear($pdo, $idBucket);

                if (password_needs_rehash((string)$account['password_hash'], PASSWORD_BCRYPT, PASSWORD_HASH_OPTIONS)) {
                    $rehashStmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                    $rehashStmt->execute([
                        password_hash($password, PASSWORD_BCRYPT, PASSWORD_HASH_OPTIONS),
                        (int)$account['id'],
                    ]);
                }

                session_regenerate_id(true);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $_SESSION['last_activity'] = time();
                $_SESSION['user'] = [
                    'id' => (int)$account['id'],
                    'kode_anggota' => $account['kode_anggota'],
                    'username' => $account['username'],
                    'nama_lengkap' => $account['nama_lengkap'],
                    'email' => $account['email'],
                    'role' => $account['role'],
                ];

                set_flash('success', 'Selamat datang, ' . $account['nama_lengkap'] . '.');
                redirect($account['role'] === 'admin' ? base_url('admin/index.php') : base_url('member/index.php'));
            }
        }
    }
}

$pageTitle = 'Masuk Akun';
require __DIR__ . '/includes/header.php';
?>

<section class="auth-split hero-enter" aria-labelledby="loginHeading">
  <div class="auth-visual">
    <img
      src="<?= e(base_url('assets/images/hero-library.jpg')) ?>"
      alt="Interior ruang baca perpustakaan Pustaka dengan pencahayaan alami"
      class="auth-visual-img"
      width="1376"
      height="768"
      fetchpriority="high"
    >
    <div class="auth-visual-caption">
      <p class="auth-visual-title">Akses layanan sirkulasi dan riwayat pinjaman dalam satu akun.</p>
      <p class="auth-visual-meta">Masa pinjam standar <?= DEFAULT_LOAN_DAYS ?> hari, batas 3 buku aktif per anggota.</p>
    </div>
  </div>

  <div class="auth-form-pane">
    <div class="auth-form-inner">
      <h1 class="page-title" id="loginHeading" style="font-size: clamp(1.75rem, 2.6vw, 2.2rem);">Masuk ke Pustaka</h1>
      <p class="page-subtitle mb-4">Gunakan username atau alamat email serta kata sandi akun terdaftar Anda.</p>

      <?php if ($error !== ''): ?>
        <div class="flash-banner flash-error" role="alert">
          <span><?= e($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= e(base_url('login.php')) ?>" data-validate novalidate>
        <?= csrf_field() ?>

        <div class="mb-3">
          <label class="form-label-pro" for="loginIdentifier">Username atau Email</label>
          <input
            type="text"
            id="loginIdentifier"
            name="identifier"
            class="input-pro"
            value="<?= e($identifierInput) ?>"
            placeholder="Masukkan username atau email"
            autocomplete="username"
            required
          >
        </div>

        <div class="mb-4">
          <label class="form-label-pro" for="loginPassword">Kata Sandi</label>
          <div class="password-field">
            <input
              type="password"
              id="loginPassword"
              name="password"
              class="input-pro"
              placeholder="Masukkan kata sandi"
              autocomplete="current-password"
              required
            >
            <button
              type="button"
              class="password-toggle-btn"
              data-toggle-password="loginPassword"
              aria-pressed="false"
              aria-label="Tampilkan kata sandi"
            >Lihat</button>
          </div>
        </div>

        <button type="submit" class="btn-pro btn-pro-primary w-100">Masuk ke Sistem</button>
      </form>

      <p class="mt-4 mb-0 text-center" style="font-size: 0.88rem; color: var(--text-secondary);">
        Belum memiliki akun anggota?
        <a href="<?= e(base_url('register.php')) ?>" style="color: var(--accent); font-weight: 600;">Daftar anggota baru</a>
      </p>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
