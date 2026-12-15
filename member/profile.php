<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_role('anggota');

$pdo = get_db();
$sessionUser = current_user();

$stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
$stmt->execute([(int)$sessionUser['id']]);
$profile = $stmt->fetch();

if (!$profile) {
    redirect(base_url('logout.php'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        $nama = trim((string)($_POST['nama_lengkap'] ?? ''));
        $telepon = trim((string)($_POST['telepon'] ?? ''));
        $alamat = trim((string)($_POST['alamat'] ?? ''));

        if (mb_strlen($nama) < 3 || mb_strlen($nama) > 100) {
            set_flash('error', 'Nama lengkap harus antara 3 sampai 100 karakter.');
        } elseif (mb_strlen($telepon) > 20) {
            set_flash('error', 'Nomor telepon maksimal 20 karakter.');
        } elseif (mb_strlen($alamat) > 500) {
            set_flash('error', 'Alamat maksimal 500 karakter.');
        } else {
            $upd = $pdo->prepare('UPDATE users SET nama_lengkap = ?, telepon = ?, alamat = ? WHERE id = ?');
            $upd->execute([$nama, $telepon !== '' ? $telepon : null, $alamat !== '' ? $alamat : null, (int)$profile['id']]);
            $_SESSION['user']['nama_lengkap'] = $nama;
            set_flash('success', 'Profil anggota berhasil diperbarui.');
        }
        redirect(base_url('member/profile.php'));
    }

    if ($action === 'change_password') {
        $oldPass = (string)($_POST['old_password'] ?? '');
        $newPass = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $pwBucket = 'chgpw:' . (int)$profile['id'] . ':' . get_client_ip();
        $pwLimit = rate_limit_status($pdo, $pwBucket, 8, 900);

        if ($pwLimit['blocked']) {
            $retryMin = (int)ceil($pwLimit['retry_after'] / 60);
            set_flash('error', 'Terlalu banyak percobaan penggantian kata sandi yang gagal. Coba lagi dalam ' . $retryMin . ' menit.');
        } elseif (!password_verify($oldPass, $profile['password_hash'])) {
            rate_limit_hit($pdo, $pwBucket, 900);
            set_flash('error', 'Kata sandi saat ini tidak sesuai.');
        } elseif (strlen($newPass) < 6 || strlen($newPass) > 128) {
            set_flash('error', 'Kata sandi baru harus antara 6 sampai 128 karakter.');
        } elseif ($newPass !== $confirm) {
            set_flash('error', 'Konfirmasi kata sandi baru tidak cocok.');
        } else {
            rate_limit_clear($pdo, $pwBucket);
            $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $upd->execute([password_hash($newPass, PASSWORD_BCRYPT, PASSWORD_HASH_OPTIONS), (int)$profile['id']]);
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            set_flash('success', 'Kata sandi akun berhasil diperbarui.');
        }
        redirect(base_url('member/profile.php'));
    }
}

$pageTitle = 'Profil Anggota';
require __DIR__ . '/../includes/header.php';
?>

<section class="editorial-header" aria-labelledby="profileHeading">
  <div>
    <h1 class="page-title" id="profileHeading">Profil &amp; Keamanan Akun</h1>
    <p class="page-subtitle">Perbarui informasi kontak keanggotaan Anda atau ganti kata sandi akun secara berkala.</p>
  </div>
  <div class="ledger-panel">
    <div class="mono-code">Nomor Anggota</div>
    <div class="ledger-value mt-1"><?= e($profile['kode_anggota']) ?></div>
    <div class="small mt-1" style="color: var(--text-secondary);">Username: @<?= e($profile['username']) ?> | Email: <?= e($profile['email']) ?></div>
  </div>
</section>

<div class="workspace-grid">
  <section class="surface-panel" aria-labelledby="profileDataHeading">
    <h2 class="section-heading mb-3" id="profileDataHeading">Data Keanggotaan</h2>
    <form method="post" action="<?= e(base_url('member/profile.php')) ?>" data-validate novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_profile">

      <div class="mb-3">
        <label class="form-label-pro" for="profNama">Nama Lengkap</label>
        <input type="text" id="profNama" name="nama_lengkap" class="input-pro" value="<?= e($profile['nama_lengkap']) ?>" required>
      </div>

      <div class="mb-3">
        <label class="form-label-pro" for="profTelepon">Nomor Telepon</label>
        <input type="tel" id="profTelepon" name="telepon" class="input-pro" value="<?= e($profile['telepon']) ?>" placeholder="08xxxxxxxxxx">
      </div>

      <div class="mb-4">
        <label class="form-label-pro" for="profAlamat">Alamat</label>
        <textarea id="profAlamat" name="alamat" class="textarea-pro" placeholder="Alamat domisili"><?= e($profile['alamat']) ?></textarea>
      </div>

      <button type="submit" class="btn-pro btn-pro-primary">Simpan Perubahan Profil</button>
    </form>
  </section>

  <section class="surface-panel" aria-labelledby="profilePassHeading">
    <h2 class="section-heading mb-3" id="profilePassHeading">Ubah Kata Sandi</h2>
    <form method="post" action="<?= e(base_url('member/profile.php')) ?>" data-validate novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">

      <div class="mb-3">
        <label class="form-label-pro" for="oldPassword">Kata Sandi Saat Ini</label>
        <input type="password" id="oldPassword" name="old_password" class="input-pro" required>
      </div>

      <div class="mb-3">
        <label class="form-label-pro" for="newPassword">Kata Sandi Baru</label>
        <input type="password" id="newPassword" name="new_password" class="input-pro" minlength="6" required>
      </div>

      <div class="mb-4">
        <label class="form-label-pro" for="confirmPassword">Konfirmasi Kata Sandi Baru</label>
        <input type="password" id="confirmPassword" name="confirm_password" class="input-pro" minlength="6" required>
      </div>

      <button type="submit" class="btn-pro btn-pro-secondary">Perbarui Kata Sandi</button>
    </form>
  </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
