<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$pdo = get_db();
sync_overdue_borrowings($pdo);

$summary = $pdo->query(
    "SELECT
      (SELECT COUNT(*) FROM books) AS total_books,
      (SELECT COALESCE(SUM(stok_total), 0) FROM books) AS total_copies,
      (SELECT COALESCE(SUM(stok_tersedia), 0) FROM books) AS available_copies,
      (SELECT COUNT(*) FROM users WHERE role = 'anggota' AND status = 'aktif') AS active_members,
      (SELECT COUNT(*) FROM borrowings WHERE status IN ('dipinjam', 'terlambat')) AS active_loans,
      (SELECT COUNT(*) FROM borrowings WHERE status = 'terlambat') AS overdue_loans,
      (SELECT COALESCE(SUM(total_denda), 0) FROM fines WHERE status_bayar = 'belum_lunas') AS unpaid_fines"
)->fetch();

$availabilityPct = (int)$summary['total_copies'] > 0
    ? (int)round(((int)$summary['available_copies'] / (int)$summary['total_copies']) * 100)
    : 0;

$priorityLoans = $pdo->query(
    "SELECT br.id, br.kode_transaksi, br.tanggal_pinjam, br.tanggal_jatuh_tempo, br.status,
            u.kode_anggota, u.nama_lengkap, b.kode_buku, b.judul
     FROM borrowings br
     INNER JOIN users u ON u.id = br.user_id
     INNER JOIN books b ON b.id = br.book_id
     WHERE br.status IN ('terlambat', 'dipinjam')
     ORDER BY FIELD(br.status, 'terlambat', 'dipinjam'), br.tanggal_jatuh_tempo ASC
     LIMIT 10"
)->fetchAll();

$lowStockBooks = $pdo->query(
    "SELECT b.id, b.kode_buku, b.judul, b.lokasi_rak, b.stok_tersedia, b.stok_total, c.nama_kategori
     FROM books b
     INNER JOIN categories c ON c.id = b.category_id
     WHERE b.stok_tersedia <= 2
     ORDER BY b.stok_tersedia ASC, b.judul ASC
     LIMIT 6"
)->fetchAll();

$pageTitle = 'Dashboard Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="editorial-header" aria-labelledby="adminDashboardHeading">
  <div>
    <h1 class="page-title" id="adminDashboardHeading">Ringkasan Operasional Pustaka</h1>
    <p class="page-subtitle">
      Pantau sirkulasi buku yang sedang dipinjam, tindak lanjuti keterlambatan pengembalian, dan periksa ketersediaan stok rak dari satu tampilan kerja.
    </p>
    <div class="d-flex flex-wrap gap-2 mt-3">
      <a class="btn-pro btn-pro-primary btn-pro-sm" href="<?= e(base_url('admin/borrowings.php')) ?>">Kelola Sirkulasi</a>
      <a class="btn-pro btn-pro-secondary btn-pro-sm" href="<?= e(base_url('admin/books.php')) ?>">Kelola Buku</a>
      <a class="btn-pro btn-pro-secondary btn-pro-sm" href="<?= e(base_url('admin/reports.php')) ?>">Buka Laporan</a>
    </div>
  </div>

  <aside class="ledger-panel" aria-label="Ringkasan data real-time dari MySQL">
    <dl class="ledger-list">
      <div class="ledger-item">
        <dt class="ledger-label">Peminjaman Aktif</dt>
        <dd class="ledger-value"><?= (int)$summary['active_loans'] ?></dd>
        <span class="ledger-note"><?= (int)$summary['overdue_loans'] ?> melewati jatuh tempo</span>
      </div>
      <div class="ledger-item">
        <dt class="ledger-label">Koleksi Buku</dt>
        <dd class="ledger-value"><?= (int)$summary['total_books'] ?></dd>
        <span class="ledger-note"><?= (int)$summary['available_copies'] ?> eksemplar tersedia</span>
      </div>
      <div class="ledger-item">
        <dt class="ledger-label">Anggota Aktif</dt>
        <dd class="ledger-value"><?= (int)$summary['active_members'] ?></dd>
        <span class="ledger-note">Terdaftar di sistem</span>
      </div>
      <div class="ledger-item">
        <dt class="ledger-label">Denda Belum Lunas</dt>
        <dd class="ledger-value" style="font-size: 1.25rem;"><?= e(format_rupiah((int)$summary['unpaid_fines'])) ?></dd>
        <span class="ledger-note">Tarif <?= e(format_rupiah(FINE_RATE_PER_DAY)) ?>/hari</span>
      </div>
    </dl>
  </aside>
</section>

<div class="workspace-grid">
  <section class="surface-panel" aria-labelledby="priorityQueueHeading">
    <div class="panel-header">
      <div>
        <h2 class="section-heading" id="priorityQueueHeading">Antrean Pengembalian Aktif</h2>
        <p class="mb-0 small" style="color: var(--text-secondary);">Transaksi terlambat ditampilkan paling atas untuk segera diproses.</p>
      </div>
      <a class="btn-pro btn-pro-secondary btn-pro-sm" href="<?= e(base_url('admin/borrowings.php')) ?>">Semua Transaksi</a>
    </div>

    <?php if (!$priorityLoans): ?>
      <div class="state-box" role="status">
        <p class="state-title">Tidak ada peminjaman aktif</p>
        <p class="state-desc">Seluruh buku saat ini berada di rak. Catat peminjaman baru melalui menu Sirkulasi.</p>
        <a class="btn-pro btn-pro-primary btn-pro-sm" href="<?= e(base_url('admin/borrowings.php')) ?>">Catat Peminjaman</a>
      </div>
    <?php else: ?>
      <div class="table-scroll">
        <table class="data-table">
          <thead>
            <tr>
              <th>Transaksi</th>
              <th>Peminjam</th>
              <th>Buku</th>
              <th>Jatuh Tempo</th>
              <th>Status</th>
              <th>Tindakan</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($priorityLoans as $loan): ?>
              <?php
                $overdueDays = calculate_overdue_days($loan['tanggal_jatuh_tempo']);
                $estFine = $overdueDays * FINE_RATE_PER_DAY;
              ?>
              <tr>
                <td class="mono-code"><?= e($loan['kode_transaksi']) ?></td>
                <td>
                  <div class="fw-semibold"><?= e($loan['nama_lengkap']) ?></div>
                  <div class="mono-code"><?= e($loan['kode_anggota']) ?></div>
                </td>
                <td>
                  <div class="fw-medium"><?= e($loan['judul']) ?></div>
                  <div class="mono-code"><?= e($loan['kode_buku']) ?></div>
                </td>
                <td>
                  <div><?= e(format_date_id($loan['tanggal_jatuh_tempo'])) ?></div>
                  <?php if ($overdueDays > 0): ?>
                    <div class="small fw-semibold" style="color: var(--status-danger);">
                      Lewat <?= $overdueDays ?> hari (<?= e(format_rupiah($estFine)) ?>)
                    </div>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="status-tag <?= $loan['status'] === 'terlambat' ? 'status-danger' : 'status-warn' ?>">
                    <?= $loan['status'] === 'terlambat' ? 'Terlambat' : 'Dipinjam' ?>
                  </span>
                </td>
                <td>
                  <button
                    type="button"
                    class="btn-pro btn-pro-primary btn-pro-sm"
                    data-bs-toggle="modal"
                    data-bs-target="#returnBookModal"
                    data-return-borrowing="<?= e(json_encode($loan, JSON_UNESCAPED_UNICODE)) ?>"
                  >Kembalikan</button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <aside class="surface-panel" aria-labelledby="lowStockHeading">
    <div class="panel-header">
      <div>
        <h2 class="section-heading" id="lowStockHeading">Ketersediaan &amp; Stok Terbatas</h2>
        <p class="mb-0 small" style="color: var(--text-secondary);">Rasio eksemplar di rak dan buku dengan sisa 2 eksemplar atau kurang.</p>
      </div>
    </div>

    <div class="capacity-block">
      <div class="d-flex justify-content-between align-items-baseline small">
        <span class="fw-semibold">Ketersediaan Eksemplar di Rak</span>
        <span class="mono-code"><?= $availabilityPct ?>%</span>
      </div>
      <div class="capacity-track" role="progressbar" aria-valuenow="<?= $availabilityPct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Persentase eksemplar tersedia di rak">
        <div class="capacity-fill" style="width: <?= $availabilityPct ?>%;"></div>
      </div>
      <div class="small" style="color: var(--text-secondary);">
        <?= (int)$summary['available_copies'] ?> tersedia dari <?= (int)$summary['total_copies'] ?> total eksemplar.
      </div>
    </div>

    <?php if (!$lowStockBooks): ?>
      <div class="state-box" role="status">
        <p class="state-title">Semua stok buku mencukupi</p>
        <p class="state-desc">Tidak ada koleksi dengan sisa eksemplar di bawah batas pantau.</p>
      </div>
    <?php else: ?>
      <ul class="compact-list">
        <?php foreach ($lowStockBooks as $item): ?>
          <li class="compact-list-item">
            <div>
              <div class="mono-code"><?= e($item['kode_buku']) ?> / <?= e($item['lokasi_rak']) ?></div>
              <div class="fw-semibold mt-1"><?= e($item['judul']) ?></div>
              <div class="small" style="color: var(--text-secondary);"><?= e($item['nama_kategori']) ?></div>
            </div>
            <span class="status-tag <?= (int)$item['stok_tersedia'] === 0 ? 'status-danger' : 'status-warn' ?>">
              Sisa <?= (int)$item['stok_tersedia'] ?>/<?= (int)$item['stok_total'] ?>
            </span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </aside>
</div>

<div class="modal fade" id="returnBookModal" tabindex="-1" aria-labelledby="returnBookTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="post" action="<?= e(base_url('admin/borrowings.php')) ?>" data-validate novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="return">
        <input type="hidden" name="redirect_to" value="admin/index.php">
        <input type="hidden" name="borrowing_id" id="return_borrowing_id" value="">
        <input type="hidden" id="return_due_date" value="">

        <div class="modal-header">
          <h2 class="modal-title fs-5" id="returnBookTitle">Proses Pengembalian Buku</h2>
          <button type="button" class="btn-close-pro" data-bs-dismiss="modal" aria-label="Tutup dialog pengembalian">×</button>
        </div>
        <div class="modal-body">
          <dl class="row g-2 mb-3 small">
            <div class="col-5 text-secondary">Kode Transaksi</div>
            <div class="col-7 mono-code" id="returnSummaryCode"></div>
            <div class="col-5 text-secondary">Judul Buku</div>
            <div class="col-7 fw-semibold" id="returnSummaryBook"></div>
            <div class="col-5 text-secondary">Peminjam</div>
            <div class="col-7" id="returnSummaryMember"></div>
            <div class="col-5 text-secondary">Jatuh Tempo</div>
            <div class="col-7 mono-code" id="returnSummaryDue"></div>
          </dl>

          <div class="mb-3">
            <label class="form-label-pro" for="return_tanggal_kembali">Tanggal Pengembalian</label>
            <input type="date" id="return_tanggal_kembali" name="tanggal_kembali" class="input-pro" value="<?= e(date('Y-m-d')) ?>" required>
          </div>

          <div class="mb-3 p-3 rounded" style="background: var(--bg-subtle); border: 1px solid var(--border-subtle);">
            <p class="mb-0 small fw-semibold" id="returnFinePreview">Menghitung estimasi denda...</p>
          </div>

          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="returnPayNow" name="bayar_sekarang" value="1">
            <label class="form-check-label" for="returnPayNow">Tandai denda langsung lunas saat pengembalian</label>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-pro btn-pro-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn-pro btn-pro-primary">Konfirmasi Pengembalian</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
