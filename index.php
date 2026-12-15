<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

$pdo = get_db();

$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
$categoryId = max(0, (int)($_GET['category_id'] ?? 0));
$availability = (string)($_GET['availability'] ?? 'all');
$sort = (string)($_GET['sort'] ?? 'title_asc');

$categories = $pdo->query(
    "SELECT c.id, c.kode_kategori, c.nama_kategori, c.deskripsi,
            COUNT(b.id) AS total_titles,
            COALESCE(SUM(b.stok_tersedia), 0) AS available_copies
     FROM categories c
     LEFT JOIN books b ON b.category_id = c.id
     GROUP BY c.id, c.kode_kategori, c.nama_kategori, c.deskripsi
     ORDER BY c.nama_kategori ASC"
)->fetchAll();

$where = [];
$params = [];

if ($q !== '') {
    $where[] = "(b.judul LIKE ? ESCAPE '!' OR b.penulis LIKE ? ESCAPE '!' OR b.kode_buku LIKE ? ESCAPE '!' OR b.isbn LIKE ? ESCAPE '!' OR b.penerbit LIKE ? ESCAPE '!')";
    $like = '%' . escape_like($q) . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

if ($categoryId > 0) {
    $where[] = 'b.category_id = ?';
    $params[] = $categoryId;
}

if ($availability === 'available') {
    $where[] = 'b.stok_tersedia > 0';
} elseif ($availability === 'unavailable') {
    $where[] = 'b.stok_tersedia = 0';
}

$orderMap = [
    'title_asc' => 'b.judul ASC',
    'year_desc' => 'b.tahun_terbit DESC, b.judul ASC',
    'stock_desc' => 'b.stok_tersedia DESC, b.judul ASC',
];
$orderSql = $orderMap[$sort] ?? $orderMap['title_asc'];

$sql = 'SELECT b.*, c.nama_kategori, c.kode_kategori
        FROM books b
        INNER JOIN categories c ON c.id = b.category_id';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY ' . $orderSql . ' LIMIT 300';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$books = $stmt->fetchAll();

// Live database totals displayed inside the hero frosted glass ledger.
$stats = $pdo->query(
    "SELECT
      COUNT(*) AS total_titles,
      COALESCE(SUM(stok_total), 0) AS total_copies,
      COALESCE(SUM(stok_tersedia), 0) AS available_copies,
      (SELECT COUNT(*) FROM categories) AS total_categories
     FROM books"
)->fetch();

$user = current_user();
$canBorrow = $user !== null && $user['role'] === 'anggota';
$pageTitle = 'Katalog Perpustakaan';

require __DIR__ . '/includes/header.php';
?>

<section class="hero-showcase" aria-labelledby="catalogHeading">
  <div class="hero-copy hero-enter">
    <h1 class="hero-title" id="catalogHeading">Temukan buku, cek rak, dan kelola <em>sirkulasi</em> dalam satu ruang baca.</h1>
    <p class="hero-lead">
      Pustaka menyatukan pencarian koleksi, status ketersediaan eksemplar, pencatatan peminjaman, hingga perhitungan denda keterlambatan secara langsung dari pangkalan data perpustakaan.
    </p>

    <form id="heroQuickSearchForm" class="hero-search-form hero-enter hero-enter-delay-1" role="search" aria-label="Pencarian cepat katalog">
      <label class="sr-only" for="heroQuickSearchInput">Cari judul buku, penulis, atau ISBN</label>
      <input
        type="search"
        id="heroQuickSearchInput"
        class="hero-search-input"
        placeholder="Cari judul buku, penulis, atau nomor ISBN..."
        value="<?= e($q) ?>"
      >
      <button type="submit" class="btn-pro btn-pro-primary">Cari Koleksi</button>
    </form>

    <div class="hero-cta-row hero-enter hero-enter-delay-2">
      <a class="btn-pro btn-pro-secondary" href="#katalog-koleksi">Lihat Semua Buku</a>
      <?php if (!$user): ?>
        <a class="btn-pro btn-pro-secondary" href="<?= e(base_url('register.php')) ?>">Daftar Jadi Anggota</a>
      <?php elseif ($user['role'] === 'anggota'): ?>
        <a class="btn-pro btn-pro-secondary" href="<?= e(base_url('member/index.php')) ?>">Peminjaman Saya</a>
      <?php else: ?>
        <a class="btn-pro btn-pro-secondary" href="<?= e(base_url('admin/index.php')) ?>">Dashboard Admin</a>
      <?php endif; ?>
    </div>
    <p class="hero-meta-note hero-enter hero-enter-delay-2">
      Masa pinjam standar <?= DEFAULT_LOAN_DAYS ?> hari per buku, maksimal 3 buku aktif per anggota, tarif keterlambatan <?= e(format_rupiah(FINE_RATE_PER_DAY)) ?>/hari.
    </p>
  </div>

  <div class="hero-visual-frame hero-enter hero-enter-delay-1">
    <img
      src="<?= e(base_url('assets/images/hero-library.jpg')) ?>"
      alt="Ruang baca perpustakaan modern dengan rak kayu terang, koleksi buku tertata rapi, dan pencahayaan alami"
      class="hero-photo"
      width="1376"
      height="768"
      fetchpriority="high"
    >
    <aside class="hero-glass-ledger" aria-label="Ringkasan koleksi aktif dari database">
      <dl class="hero-glass-grid">
        <div class="hero-glass-item">
          <dt>Judul Terdaftar</dt>
          <dd><?= (int)$stats['total_titles'] ?></dd>
        </div>
        <div class="hero-glass-item">
          <dt>Eksemplar Tersedia</dt>
          <dd><?= (int)$stats['available_copies'] ?> / <?= (int)$stats['total_copies'] ?></dd>
        </div>
        <div class="hero-glass-item">
          <dt>Kategori Rak</dt>
          <dd><?= (int)$stats['total_categories'] ?></dd>
        </div>
        <div class="hero-glass-item">
          <dt>Masa Pinjam</dt>
          <dd><?= DEFAULT_LOAN_DAYS ?> Hari</dd>
        </div>
      </dl>
    </aside>
  </div>
</section>

<section class="shelf-band reveal" aria-labelledby="shelfExplorerHeading">
  <div class="section-bar">
    <div>
      <h2 class="section-heading" id="shelfExplorerHeading">Jelajahi Berdasarkan Bidang Ilmu</h2>
      <p class="mb-0 small" style="color: var(--text-secondary);">Pilih salah satu klasifikasi rak untuk menyaring daftar koleksi di bawah secara langsung.</p>
    </div>
    <a class="btn-pro btn-pro-secondary btn-pro-sm" href="#katalog-koleksi">Semua Koleksi</a>
  </div>

  <div class="shelf-grid">
    <?php foreach ($categories as $cat): ?>
      <button
        type="button"
        class="shelf-card <?= $categoryId === (int)$cat['id'] ? 'is-selected' : '' ?>"
        data-shelf-category="<?= (int)$cat['id'] ?>"
        aria-pressed="<?= $categoryId === (int)$cat['id'] ? 'true' : 'false' ?>"
      >
        <span class="shelf-code"><?= e($cat['kode_kategori']) ?></span>
        <span class="shelf-name"><?= e($cat['nama_kategori']) ?></span>
        <span class="shelf-count"><?= (int)$cat['total_titles'] ?> judul, <?= (int)$cat['available_copies'] ?> siap pinjam</span>
      </button>
    <?php endforeach; ?>
  </div>
</section>

<section class="reading-feature reveal" aria-labelledby="serviceFlowHeading">
  <div class="reading-media-frame">
    <img
      src="<?= e(base_url('assets/images/reading-desk.jpg')) ?>"
      alt="Meja baca perpustakaan terang dengan buku akademik terbuka dan tumpukan koleksi referensi"
      class="reading-photo"
      width="1376"
      height="768"
      loading="lazy"
    >
  </div>

  <div>
    <h2 class="section-heading" id="serviceFlowHeading">Sirkulasi tertib dari rak hingga pengembalian</h2>
    <p class="mt-2 mb-0" style="color: var(--text-secondary);">
      Setiap perubahan stok peminjaman dan pengembalian tercatat langsung ke basis data sehingga informasi ketersediaan selalu sesuai kondisi rak.
    </p>

    <div class="workflow-vertical">
      <div class="workflow-row">
        <span class="workflow-num">01</span>
        <div>
          <h3 class="workflow-title">Cek posisi rak dan status eksemplar</h3>
          <p class="workflow-text">Cari judul, penulis, atau nomor ISBN untuk memastikan buku tersedia sebelum mengambilnya di rak.</p>
        </div>
      </div>
      <div class="workflow-row">
        <span class="workflow-num">02</span>
        <div>
          <h3 class="workflow-title">Pinjam mandiri atau melalui pustakawan</h3>
          <p class="workflow-text">Anggota aktif dapat mengajukan peminjaman langsung dari katalog dengan tenggat standar <?= DEFAULT_LOAN_DAYS ?> hari.</p>
        </div>
      </div>
      <div class="workflow-row">
        <span class="workflow-num">03</span>
        <div>
          <h3 class="workflow-title">Pengembalian dan hitungan denda transparan</h3>
          <p class="workflow-text">Keterlambatan dihitung otomatis sebesar <?= e(format_rupiah(FINE_RATE_PER_DAY)) ?> per hari lengkap dengan status pelunasan.</p>
        </div>
      </div>
    </div>
  </div>
</section>

<section id="katalog-koleksi" class="catalog-section reveal" aria-labelledby="catalogListHeading">
  <div class="section-bar">
    <div>
      <h2 class="section-heading" id="catalogListHeading">Katalog Koleksi Buku</h2>
      <p class="mb-0 small" style="color: var(--text-secondary);">Saring koleksi berdasarkan kata kunci, kategori bidang ilmu, ketersediaan, atau urutan tampilan.</p>
    </div>

    <div class="catalog-toolbar-meta">
      <p class="mb-0 mono-code" id="catalogResultCount">Menampilkan <?= count($books) ?> judul buku</p>
      <div class="view-switcher" role="group" aria-label="Mode tampilan katalog">
        <button type="button" class="view-switch-btn is-active" data-catalog-view="grid" aria-pressed="true">Grid</button>
        <button type="button" class="view-switch-btn" data-catalog-view="list" aria-pressed="false">Daftar</button>
      </div>
    </div>
  </div>

  <div class="filter-bar" role="search" aria-label="Pencarian dan penyaringan buku">
    <form id="catalogFilterForm" method="get" action="<?= e(base_url('index.php')) ?>" data-api-url="<?= e(base_url('api/books.php')) ?>">
      <div class="filter-grid">
        <div>
          <label class="form-label-pro" for="searchQuery">Cari Judul, Penulis, Kode, atau ISBN</label>
          <input
            type="search"
            id="searchQuery"
            name="q"
            class="input-pro"
            value="<?= e($q) ?>"
            placeholder="Contoh: Basis Data, PHP, atau 978-602"
          >
        </div>

        <div>
          <label class="form-label-pro" for="categoryFilter">Kategori</label>
          <select id="categoryFilter" name="category_id" class="select-pro">
            <option value="0">Semua kategori</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= (int)$cat['id'] ?>" <?= $categoryId === (int)$cat['id'] ? 'selected' : '' ?>>
                <?= e($cat['nama_kategori']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label class="form-label-pro" for="availabilityFilter">Ketersediaan</label>
          <select id="availabilityFilter" name="availability" class="select-pro">
            <option value="all" <?= $availability === 'all' ? 'selected' : '' ?>>Semua status</option>
            <option value="available" <?= $availability === 'available' ? 'selected' : '' ?>>Tersedia dipinjam</option>
            <option value="unavailable" <?= $availability === 'unavailable' ? 'selected' : '' ?>>Sedang habis</option>
          </select>
        </div>

        <div>
          <label class="form-label-pro" for="sortFilter">Urutkan</label>
          <select id="sortFilter" name="sort" class="select-pro">
            <option value="title_asc" <?= $sort === 'title_asc' ? 'selected' : '' ?>>Judul (A - Z)</option>
            <option value="year_desc" <?= $sort === 'year_desc' ? 'selected' : '' ?>>Terbitan Terbaru</option>
            <option value="stock_desc" <?= $sort === 'stock_desc' ? 'selected' : '' ?>>Stok Terbanyak</option>
          </select>
        </div>

        <div class="d-flex gap-2">
          <button type="submit" class="btn-pro btn-pro-primary">Cari</button>
          <button type="button" id="catalogResetBtn" class="btn-pro btn-pro-secondary">Reset</button>
        </div>
      </div>
    </form>
  </div>

  <div id="catalogState" class="mt-4" <?= count($books) > 0 ? 'hidden' : '' ?>>
    <?php if (count($books) === 0): ?>
      <div class="state-box" role="status">
        <p class="state-title">Tidak ada buku yang cocok</p>
        <p class="state-desc">Tidak ditemukan koleksi untuk filter yang dipilih. Atur ulang filter untuk melihat seluruh buku perpustakaan.</p>
        <a class="btn-pro btn-pro-secondary" href="<?= e(base_url('index.php')) ?>">Tampilkan Semua Buku</a>
      </div>
    <?php endif; ?>
  </div>

  <div
    id="catalogGrid"
    class="catalog-grid mt-4"
    aria-label="Daftar koleksi buku"
    data-can-borrow="<?= $canBorrow ? '1' : '0' ?>"
    data-csrf="<?= e(csrf_token()) ?>"
    data-borrow-url="<?= e(base_url('member/borrow.php')) ?>"
    <?= count($books) === 0 ? 'hidden' : '' ?>
  >
    <?php foreach ($books as $book): ?>
      <?php
        $available = (int)$book['stok_tersedia'] > 0;
        $tone = (((int)$book['category_id'] - 1) % 6) + 1;
      ?>
      <article class="book-card">
        <div class="book-cover-band" data-tone="<?= $tone ?>">
          <div class="book-card-head">
            <span class="mono-code"><?= e($book['kode_buku']) ?></span>
            <span class="status-tag <?= $available ? 'status-ok' : 'status-danger' ?>">
              <?= $available
                ? 'Tersedia (' . (int)$book['stok_tersedia'] . '/' . (int)$book['stok_total'] . ')'
                : 'Habis (0/' . (int)$book['stok_total'] . ')' ?>
            </span>
          </div>
          <div>
            <h3 class="book-title"><?= e($book['judul']) ?></h3>
            <p class="book-author"><?= e($book['penulis']) ?></p>
          </div>
        </div>

        <div class="book-card-body">
          <dl class="book-specs">
            <div>
              <dt>Kategori</dt>
              <dd><?= e($book['nama_kategori']) ?></dd>
            </div>
            <div>
              <dt>Lokasi Rak</dt>
              <dd><?= e($book['lokasi_rak']) ?></dd>
            </div>
            <div>
              <dt>Penerbit</dt>
              <dd><?= e($book['penerbit']) ?></dd>
            </div>
            <div>
              <dt>Tahun</dt>
              <dd><?= e((string)$book['tahun_terbit']) ?></dd>
            </div>
          </dl>

          <div class="book-card-foot">
            <span class="mono-code">ISBN <?= e($book['isbn']) ?></span>
            <div class="d-flex gap-2">
              <button
                type="button"
                class="btn-pro btn-pro-secondary btn-pro-sm"
                data-open-book-detail
                data-book="<?= e(json_encode($book, JSON_UNESCAPED_UNICODE)) ?>"
              >Detail</button>
              <?php if ($canBorrow && $available): ?>
                <form method="post" action="<?= e(base_url('member/borrow.php')) ?>" class="m-0">
                  <?= csrf_field() ?>
                  <input type="hidden" name="book_id" value="<?= (int)$book['id'] ?>">
                  <button type="submit" class="btn-pro btn-pro-primary btn-pro-sm">Pinjam</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<div class="modal fade" id="bookDetailModal" tabindex="-1" aria-labelledby="detailBookTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <span class="mono-code d-block" id="detailBookCode"></span>
          <h2 class="modal-title fs-4 mt-1" id="detailBookTitle" style="font-family: var(--font-serif);"></h2>
        </div>
        <button type="button" class="btn-close-pro" data-bs-dismiss="modal" aria-label="Tutup detail buku">×</button>
      </div>
      <div class="modal-body">
        <dl class="row g-3 mb-3">
          <div class="col-sm-6">
            <dt class="text-secondary small">Penulis</dt>
            <dd class="mb-0 fw-medium" id="detailBookAuthor"></dd>
          </div>
          <div class="col-sm-6">
            <dt class="text-secondary small">Penerbit dan Tahun</dt>
            <dd class="mb-0 fw-medium" id="detailBookPublisher"></dd>
          </div>
          <div class="col-sm-6">
            <dt class="text-secondary small">Nomor ISBN</dt>
            <dd class="mb-0 mono-code" id="detailBookIsbn"></dd>
          </div>
          <div class="col-sm-6">
            <dt class="text-secondary small">Kategori</dt>
            <dd class="mb-0 fw-medium" id="detailBookCategory"></dd>
          </div>
          <div class="col-12">
            <dt class="text-secondary small">Ketersediaan Stok</dt>
            <dd class="mb-0 fw-medium" id="detailBookStock"></dd>
          </div>
        </dl>
        <div class="pt-3" style="border-top: 1px solid var(--border-subtle);">
          <p class="small fw-semibold mb-1" style="color: var(--text-secondary);">Ringkasan Koleksi</p>
          <p class="mb-0" id="detailBookDesc"></p>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-pro btn-pro-secondary" data-bs-dismiss="modal">Tutup</button>
        <?php if ($canBorrow): ?>
          <form method="post" action="<?= e(base_url('member/borrow.php')) ?>" id="detailBorrowForm" class="m-0">
            <?= csrf_field() ?>
            <input type="hidden" name="book_id" id="detailBorrowBookId" value="">
            <button type="submit" class="btn-pro btn-pro-primary">Pinjam Buku Ini</button>
          </form>
        <?php elseif (!$user): ?>
          <a class="btn-pro btn-pro-primary" href="<?= e(base_url('login.php')) ?>">Masuk untuk Meminjam</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
