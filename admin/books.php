<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create_book') {
            $kode = trim((string)($_POST['kode_buku'] ?? ''));
            $isbn = trim((string)($_POST['isbn'] ?? ''));
            $judul = trim((string)($_POST['judul'] ?? ''));
            $penulis = trim((string)($_POST['penulis'] ?? ''));
            $penerbit = trim((string)($_POST['penerbit'] ?? ''));
            $tahun = (int)($_POST['tahun_terbit'] ?? date('Y'));
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $rak = trim((string)($_POST['lokasi_rak'] ?? ''));
            $stokTotal = max(1, min(10000, (int)($_POST['stok_total'] ?? 1)));
            $deskripsi = trim((string)($_POST['deskripsi'] ?? ''));
            $maxYear = (int)date('Y') + 1;

            if ($kode === '' || $isbn === '' || $judul === '' || $penulis === '' || $penerbit === '' || $categoryId <= 0 || $rak === '') {
                throw new RuntimeException('Semua kolom wajib buku harus dilengkapi.');
            }
            if ($tahun < 1901 || $tahun > $maxYear) {
                throw new RuntimeException('Tahun terbit harus berada antara 1901 hingga ' . $maxYear . '.');
            }
            if (mb_strlen($kode) > 25 || mb_strlen($isbn) > 25 || mb_strlen($judul) > 180 || mb_strlen($penulis) > 120 || mb_strlen($penerbit) > 100 || mb_strlen($rak) > 30) {
                throw new RuntimeException('Panjang data buku melebihi batas kolom yang diizinkan.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO books (kode_buku, isbn, judul, penulis, penerbit, tahun_terbit, category_id, lokasi_rak, stok_total, stok_tersedia, deskripsi)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $kode, $isbn, $judul, $penulis, $penerbit, $tahun,
                $categoryId, $rak, $stokTotal, $stokTotal,
                $deskripsi !== '' ? $deskripsi : null,
            ]);
            set_flash('success', 'Buku "' . $judul . '" berhasil ditambahkan ke katalog.');
        } elseif ($action === 'update_book') {
            $id = (int)($_POST['book_id'] ?? 0);
            $kode = trim((string)($_POST['kode_buku'] ?? ''));
            $isbn = trim((string)($_POST['isbn'] ?? ''));
            $judul = trim((string)($_POST['judul'] ?? ''));
            $penulis = trim((string)($_POST['penulis'] ?? ''));
            $penerbit = trim((string)($_POST['penerbit'] ?? ''));
            $tahun = (int)($_POST['tahun_terbit'] ?? date('Y'));
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $rak = trim((string)($_POST['lokasi_rak'] ?? ''));
            $stokTotal = max(1, min(10000, (int)($_POST['stok_total'] ?? 1)));
            $stokTersedia = max(0, min($stokTotal, (int)($_POST['stok_tersedia'] ?? 0)));
            $deskripsi = trim((string)($_POST['deskripsi'] ?? ''));
            $maxYear = (int)date('Y') + 1;

            if ($id <= 0 || $kode === '' || $isbn === '' || $judul === '' || $penulis === '' || $penerbit === '' || $categoryId <= 0 || $rak === '') {
                throw new RuntimeException('Data pembaruan buku tidak lengkap.');
            }
            if ($tahun < 1901 || $tahun > $maxYear) {
                throw new RuntimeException('Tahun terbit harus berada antara 1901 hingga ' . $maxYear . '.');
            }
            if (mb_strlen($kode) > 25 || mb_strlen($isbn) > 25 || mb_strlen($judul) > 180 || mb_strlen($penulis) > 120 || mb_strlen($penerbit) > 100 || mb_strlen($rak) > 30) {
                throw new RuntimeException('Panjang data buku melebihi batas kolom yang diizinkan.');
            }

            $stmt = $pdo->prepare(
                'UPDATE books
                 SET kode_buku = ?, isbn = ?, judul = ?, penulis = ?, penerbit = ?, tahun_terbit = ?,
                     category_id = ?, lokasi_rak = ?, stok_total = ?, stok_tersedia = ?, deskripsi = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                $kode, $isbn, $judul, $penulis, $penerbit, $tahun,
                $categoryId, $rak, $stokTotal, $stokTersedia,
                $deskripsi !== '' ? $deskripsi : null, $id,
            ]);
            set_flash('success', 'Data buku "' . $judul . '" berhasil diperbarui.');
        } elseif ($action === 'delete_book') {
            $id = (int)($_POST['book_id'] ?? 0);
            if ($id <= 0) {
                throw new RuntimeException('ID buku tidak valid.');
            }
            $check = $pdo->prepare('SELECT COUNT(*) FROM borrowings WHERE book_id = ?');
            $check->execute([$id]);
            if ((int)$check->fetchColumn() > 0) {
                throw new RuntimeException('Buku tidak dapat dihapus karena masih tercatat pada riwayat transaksi peminjaman.');
            }

            $del = $pdo->prepare('DELETE FROM books WHERE id = ?');
            $del->execute([$id]);
            if ($del->rowCount() === 0) {
                throw new RuntimeException('Data buku tidak ditemukan.');
            }
            set_flash('success', 'Data buku berhasil dihapus dari katalog.');
        } elseif ($action === 'create_category') {
            $kodeKat = strtoupper(trim((string)($_POST['kode_kategori'] ?? '')));
            $namaKat = trim((string)($_POST['nama_kategori'] ?? ''));
            $descKat = trim((string)($_POST['deskripsi_kategori'] ?? ''));
            if ($kodeKat === '' || $namaKat === '' || mb_strlen($kodeKat) > 15 || mb_strlen($namaKat) > 80 || mb_strlen($descKat) > 255) {
                throw new RuntimeException('Kode (maks. 15 karakter) dan nama kategori (maks. 80 karakter) wajib diisi dengan benar.');
            }
            $stmt = $pdo->prepare('INSERT INTO categories (kode_kategori, nama_kategori, deskripsi) VALUES (?, ?, ?)');
            $stmt->execute([$kodeKat, $namaKat, $descKat !== '' ? $descKat : null]);
            set_flash('success', 'Kategori "' . $namaKat . '" berhasil ditambahkan.');
        }
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            set_flash('error', 'Kode buku, ISBN, atau kode kategori sudah digunakan. Gunakan nilai yang unik.');
        } else {
            set_flash('error', 'Terjadi gangguan saat menyimpan data ke database.');
        }
    } catch (RuntimeException $e) {
        set_flash('error', $e->getMessage());
    }

    redirect(base_url('admin/books.php'));
}

$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
$categoryId = max(0, (int)($_GET['category_id'] ?? 0));

$categories = $pdo->query('SELECT * FROM categories ORDER BY nama_kategori ASC')->fetchAll();

$where = [];
$params = [];
if ($q !== '') {
    $where[] = "(b.judul LIKE ? ESCAPE '!' OR b.penulis LIKE ? ESCAPE '!' OR b.kode_buku LIKE ? ESCAPE '!' OR b.isbn LIKE ? ESCAPE '!')";
    $like = '%' . escape_like($q) . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($categoryId > 0) {
    $where[] = 'b.category_id = ?';
    $params[] = $categoryId;
}

$sql = 'SELECT b.*, c.nama_kategori FROM books b INNER JOIN categories c ON c.id = b.category_id';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY b.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$books = $stmt->fetchAll();

$pageTitle = 'Manajemen Buku';
require __DIR__ . '/../includes/header.php';
?>

<section class="editorial-header" aria-labelledby="booksManageHeading">
  <div>
    <h1 class="page-title" id="booksManageHeading">Manajemen Koleksi Buku</h1>
    <p class="page-subtitle">Tambah judul baru, perbarui informasi rak dan stok, atau hapus koleksi yang tidak memiliki riwayat transaksi.</p>
  </div>
  <div class="d-flex flex-wrap gap-2 justify-content-lg-end">
    <button type="button" class="btn-pro btn-pro-secondary" data-bs-toggle="modal" data-bs-target="#addCategoryModal">Tambah Kategori</button>
    <button type="button" class="btn-pro btn-pro-primary" data-bs-toggle="modal" data-bs-target="#addBookModal">Tambah Buku</button>
  </div>
</section>

<section class="filter-bar" aria-label="Pencarian buku">
  <form method="get" action="<?= e(base_url('admin/books.php')) ?>">
    <div class="filter-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
      <div>
        <label class="form-label-pro" for="adminBookSearch">Kata Kunci</label>
        <input type="search" id="adminBookSearch" name="q" class="input-pro" value="<?= e($q) ?>" placeholder="Judul, penulis, kode, atau ISBN">
      </div>
      <div>
        <label class="form-label-pro" for="adminBookCategory">Kategori</label>
        <select id="adminBookCategory" name="category_id" class="select-pro">
          <option value="0">Semua kategori</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int)$cat['id'] ?>" <?= $categoryId === (int)$cat['id'] ? 'selected' : '' ?>>
              <?= e($cat['nama_kategori']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="d-flex gap-2 align-items-end">
        <button type="submit" class="btn-pro btn-pro-primary">Saring</button>
        <a class="btn-pro btn-pro-secondary" href="<?= e(base_url('admin/books.php')) ?>">Reset</a>
      </div>
    </div>
  </form>
</section>

<section class="surface-panel mt-4" aria-label="Tabel koleksi buku">
  <div class="panel-header">
    <h2 class="section-heading">Daftar Buku (<?= count($books) ?> judul)</h2>
  </div>

  <?php if (!$books): ?>
    <div class="state-box" role="status">
      <p class="state-title">Data buku tidak ditemukan</p>
      <p class="state-desc">Belum ada buku yang sesuai dengan kata kunci atau kategori yang dipilih.</p>
      <a class="btn-pro btn-pro-secondary btn-pro-sm" href="<?= e(base_url('admin/books.php')) ?>">Tampilkan Semua</a>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table class="data-table">
        <thead>
          <tr>
            <th>Kode &amp; ISBN</th>
            <th>Judul &amp; Penulis</th>
            <th>Kategori</th>
            <th>Rak</th>
            <th>Stok</th>
            <th>Tindakan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($books as $book): ?>
            <tr>
              <td>
                <div class="mono-code fw-semibold"><?= e($book['kode_buku']) ?></div>
                <div class="mono-code"><?= e($book['isbn']) ?></div>
              </td>
              <td>
                <div class="fw-semibold"><?= e($book['judul']) ?></div>
                <div class="small" style="color: var(--text-secondary);">
                  <?= e($book['penulis']) ?> | <?= e($book['penerbit']) ?> (<?= e((string)$book['tahun_terbit']) ?>)
                </div>
              </td>
              <td><?= e($book['nama_kategori']) ?></td>
              <td class="mono-code"><?= e($book['lokasi_rak']) ?></td>
              <td>
                <span class="status-tag <?= (int)$book['stok_tersedia'] > 0 ? 'status-ok' : 'status-danger' ?>">
                  <?= (int)$book['stok_tersedia'] ?> / <?= (int)$book['stok_total'] ?>
                </span>
              </td>
              <td>
                <div class="table-actions">
                  <button
                    type="button"
                    class="btn-pro btn-pro-secondary btn-pro-sm"
                    data-bs-toggle="modal"
                    data-bs-target="#editBookModal"
                    data-edit-book="<?= e(json_encode($book, JSON_UNESCAPED_UNICODE)) ?>"
                  >Edit</button>
                  <form method="post" action="<?= e(base_url('admin/books.php')) ?>" class="m-0" data-confirm="Hapus buku &quot;<?= e($book['judul']) ?>&quot; dari katalog?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_book">
                    <input type="hidden" name="book_id" value="<?= (int)$book['id'] ?>">
                    <button type="submit" class="btn-pro btn-pro-danger btn-pro-sm">Hapus</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<div class="modal fade" id="addBookModal" tabindex="-1" aria-labelledby="addBookTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <form method="post" action="<?= e(base_url('admin/books.php')) ?>" data-validate novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_book">
        <div class="modal-header">
          <h2 class="modal-title fs-5" id="addBookTitle">Tambah Buku Baru</h2>
          <button type="button" class="btn-close-pro" data-bs-dismiss="modal" aria-label="Tutup form tambah buku">×</button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label-pro" for="add_kode_buku">Kode Buku</label>
              <input type="text" id="add_kode_buku" name="kode_buku" class="input-pro" placeholder="BK-005-011" required>
            </div>
            <div class="col-md-6">
              <label class="form-label-pro" for="add_isbn">Nomor ISBN</label>
              <input type="text" id="add_isbn" name="isbn" class="input-pro" placeholder="978-602-xxx-xxx-x" required>
            </div>
            <div class="col-12">
              <label class="form-label-pro" for="add_judul">Judul Buku</label>
              <input type="text" id="add_judul" name="judul" class="input-pro" placeholder="Masukkan judul lengkap buku" required>
            </div>
            <div class="col-md-6">
              <label class="form-label-pro" for="add_penulis">Penulis</label>
              <input type="text" id="add_penulis" name="penulis" class="input-pro" placeholder="Nama penulis" required>
            </div>
            <div class="col-md-6">
              <label class="form-label-pro" for="add_penerbit">Penerbit</label>
              <input type="text" id="add_penerbit" name="penerbit" class="input-pro" placeholder="Nama penerbit" required>
            </div>
            <div class="col-md-4">
              <label class="form-label-pro" for="add_tahun">Tahun Terbit</label>
              <input type="number" id="add_tahun" name="tahun_terbit" class="input-pro" min="1950" max="<?= date('Y') ?>" value="<?= date('Y') ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label-pro" for="add_kategori">Kategori</label>
              <select id="add_kategori" name="category_id" class="select-pro" required>
                <option value="">Pilih kategori</option>
                <?php foreach ($categories as $cat): ?>
                  <option value="<?= (int)$cat['id'] ?>"><?= e($cat['nama_kategori']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label-pro" for="add_rak">Lokasi Rak</label>
              <input type="text" id="add_rak" name="lokasi_rak" class="input-pro" placeholder="Rak A-04" required>
            </div>
            <div class="col-md-4">
              <label class="form-label-pro" for="add_stok">Jumlah Stok</label>
              <input type="number" id="add_stok" name="stok_total" class="input-pro" min="1" value="3" required>
            </div>
            <div class="col-12">
              <label class="form-label-pro" for="add_deskripsi">Ringkasan Deskripsi (Opsional)</label>
              <textarea id="add_deskripsi" name="deskripsi" class="textarea-pro" placeholder="Ringkasan singkat isi buku"></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-pro btn-pro-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn-pro btn-pro-primary">Simpan Buku</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="editBookModal" tabindex="-1" aria-labelledby="editBookTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <form method="post" action="<?= e(base_url('admin/books.php')) ?>" data-validate novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_book">
        <input type="hidden" name="book_id" id="edit_book_id" value="">
        <div class="modal-header">
          <h2 class="modal-title fs-5" id="editBookTitle">Edit Data Buku</h2>
          <button type="button" class="btn-close-pro" data-bs-dismiss="modal" aria-label="Tutup form edit buku">×</button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label-pro" for="edit_kode_buku">Kode Buku</label>
              <input type="text" id="edit_kode_buku" name="kode_buku" class="input-pro" required>
            </div>
            <div class="col-md-6">
              <label class="form-label-pro" for="edit_isbn">Nomor ISBN</label>
              <input type="text" id="edit_isbn" name="isbn" class="input-pro" required>
            </div>
            <div class="col-12">
              <label class="form-label-pro" for="edit_judul">Judul Buku</label>
              <input type="text" id="edit_judul" name="judul" class="input-pro" required>
            </div>
            <div class="col-md-6">
              <label class="form-label-pro" for="edit_penulis">Penulis</label>
              <input type="text" id="edit_penulis" name="penulis" class="input-pro" required>
            </div>
            <div class="col-md-6">
              <label class="form-label-pro" for="edit_penerbit">Penerbit</label>
              <input type="text" id="edit_penerbit" name="penerbit" class="input-pro" required>
            </div>
            <div class="col-md-4">
              <label class="form-label-pro" for="edit_tahun_terbit">Tahun Terbit</label>
              <input type="number" id="edit_tahun_terbit" name="tahun_terbit" class="input-pro" min="1950" max="<?= date('Y') ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label-pro" for="edit_category_id">Kategori</label>
              <select id="edit_category_id" name="category_id" class="select-pro" required>
                <?php foreach ($categories as $cat): ?>
                  <option value="<?= (int)$cat['id'] ?>"><?= e($cat['nama_kategori']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label-pro" for="edit_lokasi_rak">Lokasi Rak</label>
              <input type="text" id="edit_lokasi_rak" name="lokasi_rak" class="input-pro" required>
            </div>
            <div class="col-md-6">
              <label class="form-label-pro" for="edit_stok_total">Stok Total</label>
              <input type="number" id="edit_stok_total" name="stok_total" class="input-pro" min="1" required>
            </div>
            <div class="col-md-6">
              <label class="form-label-pro" for="edit_stok_tersedia">Stok Tersedia</label>
              <input type="number" id="edit_stok_tersedia" name="stok_tersedia" class="input-pro" min="0" required>
            </div>
            <div class="col-12">
              <label class="form-label-pro" for="edit_deskripsi">Ringkasan Deskripsi</label>
              <textarea id="edit_deskripsi" name="deskripsi" class="textarea-pro"></textarea>
            </div>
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

<div class="modal fade" id="addCategoryModal" tabindex="-1" aria-labelledby="addCategoryTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="post" action="<?= e(base_url('admin/books.php')) ?>" data-validate novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_category">
        <div class="modal-header">
          <h2 class="modal-title fs-5" id="addCategoryTitle">Tambah Kategori Koleksi</h2>
          <button type="button" class="btn-close-pro" data-bs-dismiss="modal" aria-label="Tutup form kategori">×</button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label-pro" for="add_kode_kategori">Kode Kategori</label>
            <input type="text" id="add_kode_kategori" name="kode_kategori" class="input-pro" placeholder="005-AI" required>
          </div>
          <div class="mb-3">
            <label class="form-label-pro" for="add_nama_kategori">Nama Kategori</label>
            <input type="text" id="add_nama_kategori" name="nama_kategori" class="input-pro" placeholder="Kecerdasan Buatan" required>
          </div>
          <div class="mb-0">
            <label class="form-label-pro" for="add_desc_kategori">Deskripsi Singkat</label>
            <textarea id="add_desc_kategori" name="deskripsi_kategori" class="textarea-pro" placeholder="Ruang lingkup topik kategori"></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-pro btn-pro-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn-pro btn-pro-primary">Simpan Kategori</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
