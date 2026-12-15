<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
send_private_headers();

if (is_logged_in()) {
    redirect(is_admin() ? base_url('admin/index.php') : base_url('member/index.php'));
}

$errors = [];
$old = [
    'username' => '',
    'nama_lengkap' => '',
    'email' => '',
    'telepon' => '',
    'alamat' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    // Anti-bot honeypot field (hidden from real users).
    $honeypot = trim((string)($_POST['website_url'] ?? ''));
    if ($honeypot !== '') {
        http_response_code(400);
        $errors[] = 'Permintaan pendaftaran tidak valid. Silakan coba lagi.';
    } else {
        $pdo = get_db();
        $ip = get_client_ip();
        $regBucket = 'register_ip:' . $ip;
        $regLimit = rate_limit_status($pdo, $regBucket, 5, 900);

        if ($regLimit['blocked']) {
            $retryMin = (int)ceil($regLimit['retry_after'] / 60);
            http_response_code(429);
            header('Retry-After: ' . $regLimit['retry_after']);
            $errors[] = 'Terlalu banyak pendaftaran dari jaringan Anda. Coba kembali dalam ' . $retryMin . ' menit.';
        } else {
            $old['username'] = trim((string)($_POST['username'] ?? ''));
            $old['nama_lengkap'] = trim((string)($_POST['nama_lengkap'] ?? ''));
            $old['email'] = trim((string)($_POST['email'] ?? ''));
            $old['telepon'] = trim((string)($_POST['telepon'] ?? ''));
            $old['alamat'] = trim((string)($_POST['alamat'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $confirm = (string)($_POST['password_confirm'] ?? '');

            $reservedUsernames = [
                'admin', 'administrator', 'root', 'superuser', 'system',
                'pustaka', 'pustakawan', 'petugas', 'moderator', 'operator', 'support',
            ];

            if (!preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $old['username'])) {
                $errors[] = 'Username harus 3 sampai 30 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).';
            } elseif (in_array(strtolower($old['username']), $reservedUsernames, true)) {
                $errors[] = 'Username tersebut tidak tersedia. Silakan pilih username lain.';
            }
            if (mb_strlen($old['nama_lengkap']) < 3 || mb_strlen($old['nama_lengkap']) > 100) {
                $errors[] = 'Nama lengkap harus antara 3 sampai 100 karakter.';
            }
            if (mb_strlen($old['email']) > 120 || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Format alamat email tidak valid.';
            }
            if (mb_strlen($old['telepon']) > 20) {
                $errors[] = 'Nomor telepon maksimal 20 karakter.';
            }
            if (mb_strlen($old['alamat']) > 500) {
                $errors[] = 'Alamat maksimal 500 karakter.';
            }
            if (strlen($password) < 6 || strlen($password) > 128) {
                $errors[] = 'Kata sandi harus antara 6 sampai 128 karakter.';
            }
            if ($password !== $confirm) {
                $errors[] = 'Konfirmasi kata sandi tidak sama.';
            }

            if (!$errors) {
                $exists = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
                $exists->execute([$old['username'], $old['email']]);
                $found = $exists->fetch();

                if ($found) {
                    rate_limit_hit($pdo, $regBucket, 900);
                    $errors[] = 'Username atau alamat email sudah terdaftar. Gunakan kombinasi lain atau silakan masuk.';
                } else {
                    rate_limit_hit($pdo, $regBucket, 900);
                    $kode = generate_member_code($pdo, 'anggota');
                    $stmt = $pdo->prepare(
                        'INSERT INTO users (kode_anggota, username, nama_lengkap, email, password_hash, role, telepon, alamat, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([
                        $kode,
                        $old['username'],
                        $old['nama_lengkap'],
                        $old['email'],
                        password_hash($password, PASSWORD_BCRYPT, PASSWORD_HASH_OPTIONS),
                        'anggota',
                        $old['telepon'] !== '' ? $old['telepon'] : null,
                        $old['alamat'] !== '' ? $old['alamat'] : null,
                        'aktif',
                    ]);

                    set_flash('success', 'Pendaftaran berhasil dengan nomor anggota ' . $kode . '. Silakan masuk menggunakan username atau email Anda.');
                    redirect(base_url('login.php'));
                }
            }
        }
    }
}

$pageTitle = 'Daftar Anggota Baru';
require __DIR__ . '/includes/header.php';
?>

<section class="auth-split hero-enter" aria-labelledby="registerHeading">
  <div class="auth-visual">
    <img
      src="<?= e(base_url('assets/images/reading-desk.jpg')) ?>"
      alt="Meja baca perpustakaan dengan buku akademik terbuka"
      class="auth-visual-img"
      width="1376"
      height="768"
      fetchpriority="high"
    >
    <div class="auth-visual-caption">
      <p class="auth-visual-title">Dapatkan nomor anggota otomatis untuk meminjam koleksi secara langsung.</p>
      <p class="auth-visual-meta">Pantau status peminjaman, jadwal jatuh tempo, dan riwayat baca Anda kapan saja.</p>
    </div>
  </div>

  <div class="auth-form-pane">
    <div class="auth-form-inner" style="max-width: 480px;">
      <h1 class="page-title" id="registerHeading" style="font-size: clamp(1.7rem, 2.5vw, 2.15rem);">Pendaftaran Anggota</h1>
      <p class="page-subtitle mb-4">Lengkapi data diri berikut untuk membuat akun anggota perpustakaan.</p>

      <?php if ($errors): ?>
        <div class="flash-banner flash-error" role="alert">
          <div>
            <?php foreach ($errors as $err): ?>
              <div><?= e($err) ?></div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= e(base_url('register.php')) ?>" data-validate novalidate>
        <?= csrf_field() ?>
        <div class="hp-field" hidden style="display:none !important;" aria-hidden="true">
          <label for="regWebsite">Website</label>
          <input type="text" id="regWebsite" name="website_url" tabindex="-1" autocomplete="off">
        </div>

        <div class="row g-3 mb-3">
          <div class="col-sm-5">
            <label class="form-label-pro" for="regUsername">Username</label>
            <input type="text" id="regUsername" name="username" class="input-pro" value="<?= e($old['username']) ?>" placeholder="nama_pengguna" pattern="[A-Za-z0-9_.\-]{3,30}" autocomplete="username" required>
          </div>
          <div class="col-sm-7">
            <label class="form-label-pro" for="regName">Nama Lengkap</label>
            <input type="text" id="regName" name="nama_lengkap" class="input-pro" value="<?= e($old['nama_lengkap']) ?>" placeholder="Masukkan nama lengkap" required>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label-pro" for="regEmail">Alamat Email</label>
          <input type="email" id="regEmail" name="email" class="input-pro" value="<?= e($old['email']) ?>" placeholder="nama@email.com" autocomplete="email" required>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-sm-6">
            <label class="form-label-pro" for="regPass">Kata Sandi</label>
            <div class="password-field">
              <input type="password" id="regPass" name="password" class="input-pro" placeholder="Minimal 6 karakter" minlength="6" autocomplete="new-password" required>
              <button type="button" class="password-toggle-btn" data-toggle-password="regPass" aria-pressed="false" aria-label="Tampilkan kata sandi">Lihat</button>
            </div>
          </div>
          <div class="col-sm-6">
            <label class="form-label-pro" for="regPassConfirm">Ulangi Kata Sandi</label>
            <input type="password" id="regPassConfirm" name="password_confirm" class="input-pro" placeholder="Ulangi kata sandi" minlength="6" autocomplete="new-password" required>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label-pro" for="regPhone">Nomor Telepon (Opsional)</label>
          <input type="tel" id="regPhone" name="telepon" class="input-pro" value="<?= e($old['telepon']) ?>" placeholder="08xxxxxxxxxx">
        </div>

        <div class="mb-4">
          <label class="form-label-pro" for="regAddress">Alamat (Opsional)</label>
          <textarea id="regAddress" name="alamat" class="textarea-pro" placeholder="Alamat domisili atau fakultas"><?= e($old['alamat']) ?></textarea>
        </div>

        <button type="submit" class="btn-pro btn-pro-primary w-100">Buat Akun Anggota</button>
      </form>

      <p class="mt-4 mb-0 text-center" style="font-size: 0.88rem; color: var(--text-secondary);">
        Sudah terdaftar?
        <a href="<?= e(base_url('login.php')) ?>" style="color: var(--accent); font-weight: 600;">Masuk sekarang</a>
      </p>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
