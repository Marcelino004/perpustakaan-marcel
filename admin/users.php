<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$pdo = get_db();
$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create_user') {
            $username = trim((string)($_POST['username'] ?? ''));
            $nama = trim((string)($_POST['nama_lengkap'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $role = ($_POST['role'] ?? 'anggota') === 'admin' ? 'admin' : 'anggota';
            $telepon = trim((string)($_POST['telepon'] ?? ''));
            $alamat = trim((string)($_POST['alamat'] ?? ''));

            if (!preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $username) || mb_strlen($nama) < 3 || mb_strlen($nama) > 100 || mb_strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6 || strlen($password) > 128) {
                throw new RuntimeException('Username (3-30 karakter), nama lengkap (3-100 karakter), email valid, dan kata sandi (6-128 karakter) wajib diisi.');
            }
            if (mb_strlen($telepon) > 20 || mb_strlen($alamat) > 500) {
                throw new RuntimeException('Nomor telepon maksimal 20 karakter dan alamat maksimal 500 karakter.');
            }

            $kode = generate_member_code($pdo, $role);
            $stmt = $pdo->prepare(
                'INSERT INTO users (kode_anggota, username, nama_lengkap, email, password_hash, role, telepon, alamat, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $kode, $username, $nama, $email, password_hash($password, PASSWORD_BCRYPT, PASSWORD_HASH_OPTIONS),
                $role, $telepon !== '' ? $telepon : null, $alamat !== '' ? $alamat : null, 'aktif',
            ]);
            set_flash('success', 'Pengguna "' . $nama . '" (@' . $username . ') berhasil ditambahkan dengan kode ' . $kode . '.');
        } elseif ($action === 'update_user') {
            $id = (int)($_POST['user_id'] ?? 0);
            $username = trim((string)($_POST['username'] ?? ''));
            $nama = trim((string)($_POST['nama_lengkap'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $role = ($_POST['role'] ?? 'anggota') === 'admin' ? 'admin' : 'anggota';
            $status = ($_POST['status'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';
            $telepon = trim((string)($_POST['telepon'] ?? ''));
            $alamat = trim((string)($_POST['alamat'] ?? ''));
            $newPass = (string)($_POST['new_password'] ?? '');

            if ($id <= 0 || !preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $username) || mb_strlen($nama) < 3 || mb_strlen($nama) > 100 || mb_strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Username (3-30 karakter), nama lengkap (3-100 karakter), dan alamat email valid wajib diisi.');
            }
            if (mb_strlen($telepon) > 20 || mb_strlen($alamat) > 500) {
                throw new RuntimeException('Nomor telepon maksimal 20 karakter dan alamat maksimal 500 karakter.');
            }
            if ($me && $id === (int)$me['id'] && ($role !== 'admin' || $status !== 'aktif')) {
                throw new RuntimeException('Anda tidak dapat menonaktifkan atau mencabut hak akses admin pada akun sendiri.');
            }

            if ($newPass !== '') {
                if (strlen($newPass) < 6 || strlen($newPass) > 128) {
                    throw new RuntimeException('Kata sandi baru harus antara 6 sampai 128 karakter.');
                }
                $stmt = $pdo->prepare(
                    'UPDATE users SET username = ?, nama_lengkap = ?, email = ?, role = ?, status = ?, telepon = ?, alamat = ?, password_hash = ? WHERE id = ?'
                );
                $stmt->execute([
                    $username, $nama, $email, $role, $status,
                    $telepon !== '' ? $telepon : null,
                    $alamat !== '' ? $alamat : null,
                    password_hash($newPass, PASSWORD_BCRYPT, PASSWORD_HASH_OPTIONS),
                    $id,
                ]);
                if ($me && $id === (int)$me['id']) {
                    session_regenerate_id(true);
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                }
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE users SET username = ?, nama_lengkap = ?, email = ?, role = ?, status = ?, telepon = ?, alamat = ? WHERE id = ?'
                );
                $stmt->execute([
                    $username, $nama, $email, $role, $status,
                    $telepon !== '' ? $telepon : null,
                    $alamat !== '' ? $alamat : null,
                    $id,
                ]);
            }

            set_flash('success', 'Data pengguna "' . $nama . '" berhasil diperbarui.');
        } elseif ($action === 'delete_user') {
            $id = (int)($_POST['user_id'] ?? 0);
            if ($id <= 0) {
                throw new RuntimeException('ID pengguna tidak valid.');
            }
            if ($me && $id === (int)$me['id']) {
                throw new RuntimeException('Akun admin yang sedang digunakan tidak dapat dihapus.');
            }
            $check = $pdo->prepare('SELECT COUNT(*) FROM borrowings WHERE user_id = ?');
            $check->execute([$id]);
            if ((int)$check->fetchColumn() > 0) {
                throw new RuntimeException('Pengguna tidak dapat dihapus karena masih memiliki riwayat peminjaman. Ubah status ke nonaktif sebagai gantinya.');
            }

            $del = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $del->execute([$id]);
            if ($del->rowCount() === 0) {
                throw new RuntimeException('Akun pengguna tidak ditemukan.');
            }
            set_flash('success', 'Akun pengguna berhasil dihapus.');
        }
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            set_flash('error', 'Username atau alamat email sudah terdaftar pada akun lain.');
        } else {
            set_flash('error', 'Terjadi kesalahan database saat memperbarui data pengguna.');
        }
    } catch (RuntimeException $e) {
        set_flash('error', $e->getMessage());
    }

    redirect(base_url('admin/users.php'));
}

$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
$roleFilter = (string)($_GET['role'] ?? 'all');

$where = [];
$params = [];
if ($q !== '') {
    $where[] = "(username LIKE ? ESCAPE '!' OR nama_lengkap LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!' OR kode_anggota LIKE ? ESCAPE '!' OR telepon LIKE ? ESCAPE '!')";
    $like = '%' . escape_like($q) . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($roleFilter === 'admin' || $roleFilter === 'anggota') {
    $where[] = 'role = ?';
    $params[] = $roleFilter;
}

$sql = 'SELECT u.*,
        (SELECT COUNT(*) FROM borrowings br WHERE br.user_id = u.id AND br.status IN ("dipinjam", "terlambat")) AS active_loans
        FROM users u';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY FIELD(u.role, "admin", "anggota"), u.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$pageTitle = 'Manajemen Pengguna';
require __DIR__ . '/../includes/header.php';
?>

<section class="editorial-header" aria-labelledby="usersHeading">
  <div>
    <h1 class="page-title" id="usersHeading">Manajemen Pengguna &amp; Anggota</h1>
    <p class="page-subtitle">Kelola akun petugas admin dan anggota perpustakaan, hak akses peran, serta status keaktifan keanggotaan.</p>
  </div>
  <div class="d-flex justify-content-lg-end">
    <button type="button" class="btn-pro btn-pro-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">Tambah Pengguna</button>
  </div>
</section>

<section class="filter-bar" aria-label="Pencarian pengguna">
  <form method="get" action="<?= e(base_url('admin/users.php')) ?>">
    <div class="filter-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
      <div>
        <label class="form-label-pro" for="userSearchInput">Cari Username, Nama, Kode, atau Email</label>
        <input type="search" id="userSearchInput" name="q" class="input-pro" value="<?= e($q) ?>" placeholder="Contoh: ANG-2026 atau username">
      </div>
      <div>
        <label class="form-label-pro" for="userRoleSelect">Hak Akses</label>
        <select id="userRoleSelect" name="role" class="select-pro">
          <option value="all" <?= $roleFilter === 'all' ? 'selected' : '' ?>>Semua peran</option>
          <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
          <option value="anggota" <?= $roleFilter === 'anggota' ? 'selected' : '' ?>>Anggota</option>
        </select>
      </div>
      <div class="d-flex gap-2 align-items-end">
        <button type="submit" class="btn-pro btn-pro-primary">Saring</button>
        <a class="btn-pro btn-pro-secondary" href="<?= e(base_url('admin/users.php')) ?>">Reset</a>
      </div>
    </div>
  </form>
</section>

<section class="surface-panel mt-4" aria-label="Tabel daftar pengguna">
  <div class="panel-header">
    <h2 class="section-heading">Daftar Akun (<?= count($users) ?> pengguna)</h2>
  </div>

  <?php if (!$users): ?>
    <div class="state-box" role="status">
      <p class="state-title">Pengguna tidak ditemukan</p>
      <p class="state-desc">Tidak ada akun yang cocok dengan filter pencarian saat ini.</p>
      <a class="btn-pro btn-pro-secondary btn-pro-sm" href="<?= e(base_url('admin/users.php')) ?>">Tampilkan Semua</a>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table class="data-table">
        <thead>
          <tr>
            <th>Kode</th>
            <th>Nama &amp; Kontak</th>
            <th>Peran</th>
            <th>Status</th>
            <th>Pinjaman Aktif</th>
            <th>Tindakan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td class="mono-code"><?= e($u['kode_anggota']) ?></td>
              <td>
                <div class="fw-semibold"><?= e($u['nama_lengkap']) ?> <span class="mono-code">@<?= e($u['username']) ?></span></div>
                <div class="small" style="color: var(--text-secondary);">
                  <?= e($u['email']) ?><?= $u['telepon'] ? ' | ' . e($u['telepon']) : '' ?>
                </div>
              </td>
              <td>
                <span class="status-tag <?= $u['role'] === 'admin' ? 'status-warn' : 'status-neutral' ?>">
                  <?= $u['role'] === 'admin' ? 'Admin' : 'Anggota' ?>
                </span>
              </td>
              <td>
                <span class="status-tag <?= $u['status'] === 'aktif' ? 'status-ok' : 'status-danger' ?>">
                  <?= $u['status'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?>
                </span>
              </td>
              <td><?= (int)$u['active_loans'] ?> buku</td>
              <td>
                <div class="table-actions">
                  <button
                    type="button"
                    class="btn-pro btn-pro-secondary btn-pro-sm"
                    data-bs-toggle="modal"
                    data-bs-target="#editUserModal"
                    data-edit-user="<?= e(json_encode([
                      'id' => $u['id'],
                      'username' => $u['username'],
                      'nama_lengkap' => $u['nama_lengkap'],
                      'email' => $u['email'],
                      'role' => $u['role'],
                      'status' => $u['status'],
                      'telepon' => $u['telepon'],
                      'alamat' => $u['alamat'],
                    ], JSON_UNESCAPED_UNICODE)) ?>"
                  >Edit</button>
                  <?php if (!$me || (int)$u['id'] !== (int)$me['id']): ?>
                    <form method="post" action="<?= e(base_url('admin/users.php')) ?>" class="m-0" data-confirm="Hapus akun pengguna &quot;<?= e($u['nama_lengkap']) ?>&quot;?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_user">
                      <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                      <button type="submit" class="btn-pro btn-pro-danger btn-pro-sm">Hapus</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="post" action="<?= e(base_url('admin/users.php')) ?>" data-validate novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_user">
        <div class="modal-header">
          <h2 class="modal-title fs-5" id="addUserTitle">Tambah Pengguna Baru</h2>
          <button type="button" class="btn-close-pro" data-bs-dismiss="modal" aria-label="Tutup form tambah pengguna">×</button>
        </div>
        <div class="modal-body">
          <div class="row g-3 mb-3">
            <div class="col-sm-5">
              <label class="form-label-pro" for="add_user_username">Username</label>
              <input type="text" id="add_user_username" name="username" class="input-pro" placeholder="nama_pengguna" pattern="[A-Za-z0-9_.\-]{3,30}" required>
            </div>
            <div class="col-sm-7">
              <label class="form-label-pro" for="add_user_nama">Nama Lengkap</label>
              <input type="text" id="add_user_nama" name="nama_lengkap" class="input-pro" placeholder="Masukkan nama lengkap" required>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label-pro" for="add_user_email">Alamat Email</label>
            <input type="email" id="add_user_email" name="email" class="input-pro" placeholder="nama@email.com" required>
          </div>
          <div class="row g-3 mb-3">
            <div class="col-sm-6">
              <label class="form-label-pro" for="add_user_pass">Kata Sandi</label>
              <input type="password" id="add_user_pass" name="password" class="input-pro" placeholder="Minimal 6 karakter" minlength="6" required>
            </div>
            <div class="col-sm-6">
              <label class="form-label-pro" for="add_user_role">Peran Hak Akses</label>
              <select id="add_user_role" name="role" class="select-pro">
                <option value="anggota">Anggota</option>
                <option value="admin">Admin</option>
              </select>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label-pro" for="add_user_telp">Nomor Telepon</label>
            <input type="tel" id="add_user_telp" name="telepon" class="input-pro" placeholder="08xxxxxxxxxx">
          </div>
          <div class="mb-0">
            <label class="form-label-pro" for="add_user_alamat">Alamat</label>
            <textarea id="add_user_alamat" name="alamat" class="textarea-pro" placeholder="Alamat domisili atau unit"></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-pro btn-pro-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn-pro btn-pro-primary">Simpan Pengguna</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="editUserModal" tabindex="-1" aria-labelledby="editUserTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="post" action="<?= e(base_url('admin/users.php')) ?>" data-validate novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_user">
        <input type="hidden" name="user_id" id="edit_user_id" value="">
        <div class="modal-header">
          <h2 class="modal-title fs-5" id="editUserTitle">Edit Data Pengguna</h2>
          <button type="button" class="btn-close-pro" data-bs-dismiss="modal" aria-label="Tutup form edit pengguna">×</button>
        </div>
        <div class="modal-body">
          <div class="row g-3 mb-3">
            <div class="col-sm-5">
              <label class="form-label-pro" for="edit_username">Username</label>
              <input type="text" id="edit_username" name="username" class="input-pro" pattern="[A-Za-z0-9_.\-]{3,30}" required>
            </div>
            <div class="col-sm-7">
              <label class="form-label-pro" for="edit_nama_lengkap">Nama Lengkap</label>
              <input type="text" id="edit_nama_lengkap" name="nama_lengkap" class="input-pro" required>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label-pro" for="edit_email">Alamat Email</label>
            <input type="email" id="edit_email" name="email" class="input-pro" required>
          </div>
          <div class="row g-3 mb-3">
            <div class="col-sm-6">
              <label class="form-label-pro" for="edit_role">Peran</label>
              <select id="edit_role" name="role" class="select-pro">
                <option value="anggota">Anggota</option>
                <option value="admin">Admin</option>
              </select>
            </div>
            <div class="col-sm-6">
              <label class="form-label-pro" for="edit_status">Status Akun</label>
              <select id="edit_status" name="status" class="select-pro">
                <option value="aktif">Aktif</option>
                <option value="nonaktif">Nonaktif</option>
              </select>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label-pro" for="edit_new_password">Reset Kata Sandi (Opsional)</label>
            <input type="password" id="edit_new_password" name="new_password" class="input-pro" placeholder="Kosongkan jika tidak ingin mengubah">
          </div>
          <div class="mb-3">
            <label class="form-label-pro" for="edit_telepon">Nomor Telepon</label>
            <input type="tel" id="edit_telepon" name="telepon" class="input-pro">
          </div>
          <div class="mb-0">
            <label class="form-label-pro" for="edit_alamat">Alamat</label>
            <textarea id="edit_alamat" name="alamat" class="textarea-pro"></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-pro btn-pro-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn-pro btn-pro-primary">Simpan Perubahan</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
