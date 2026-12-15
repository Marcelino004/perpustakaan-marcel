<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$pdo = get_db();
sync_overdue_borrowings($pdo);

$defaultStart = date('Y-m-d', strtotime('-30 days'));
$defaultEnd = date('Y-m-d');
$startDate = validate_iso_date(isset($_GET['start_date']) ? trim((string)$_GET['start_date']) : null) ?? $defaultStart;
$endDate = validate_iso_date(isset($_GET['end_date']) ? trim((string)$_GET['end_date']) : null) ?? $defaultEnd;
if ($startDate > $endDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
}
$status = (string)($_GET['status'] ?? 'all');

$where = ['br.tanggal_pinjam BETWEEN ? AND ?'];
$params = [$startDate, $endDate];
if (in_array($status, ['dipinjam', 'terlambat', 'dikembalikan'], true)) {
    $where[] = 'br.status = ?';
    $params[] = $status;
}

$sql = "SELECT br.kode_transaksi, br.tanggal_pinjam, br.tanggal_jatuh_tempo, br.tanggal_kembali, br.status,
               u.kode_anggota, u.nama_lengkap, b.kode_buku, b.judul, c.nama_kategori,
               COALESCE(f.hari_terlambat, 0) AS hari_terlambat,
               COALESCE(f.total_denda, 0) AS total_denda,
               COALESCE(f.status_bayar, '-') AS status_bayar
        FROM borrowings br
        INNER JOIN users u ON u.id = br.user_id
        INNER JOIN books b ON b.id = br.book_id
        INNER JOIN categories c ON c.id = b.category_id
        LEFT JOIN fines f ON f.borrowing_id = br.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY br.tanggal_pinjam DESC, br.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

if (($_GET['export'] ?? '') === 'csv') {
    $safeFilename = 'laporan-sirkulasi-' . $startDate . '-sd-' . $endDate . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Kode Transaksi', 'Tanggal Pinjam', 'Jatuh Tempo', 'Tanggal Kembali', 'Status', 'Kode Anggota', 'Nama Peminjam', 'Kode Buku', 'Judul Buku', 'Kategori', 'Hari Terlambat', 'Total Denda', 'Status Denda']);
    foreach ($rows as $r) {
        fputcsv($out, [
            csv_safe_cell($r['kode_transaksi']),
            csv_safe_cell($r['tanggal_pinjam']),
            csv_safe_cell($r['tanggal_jatuh_tempo']),
            csv_safe_cell($r['tanggal_kembali'] ?? '-'),
            csv_safe_cell($r['status']),
            csv_safe_cell($r['kode_anggota']),
            csv_safe_cell($r['nama_lengkap']),
            csv_safe_cell($r['kode_buku']),
            csv_safe_cell($r['judul']),
            csv_safe_cell($r['nama_kategori']),
            csv_safe_cell($r['hari_terlambat']),
            csv_safe_cell($r['total_denda']),
            csv_safe_cell($r['status_bayar']),
        ]);
    }
    fclose($out);
    exit;
}

$totalLoans = count($rows);
$returnedCount = 0;
$overdueCount = 0;
$paidFines = 0;
$unpaidFines = 0;

foreach ($rows as $r) {
    if ($r['status'] === 'dikembalikan') {
        $returnedCount++;
    }
    if ($r['status'] === 'terlambat') {
        $overdueCount++;
    }
    if ($r['status_bayar'] === 'lunas') {
        $paidFines += (int)$r['total_denda'];
    } elseif ($r['status_bayar'] === 'belum_lunas') {
        $unpaidFines += (int)$r['total_denda'];
    }
}

$topBooksStmt = $pdo->prepare(
    "SELECT b.kode_buku, b.judul, b.penulis, COUNT(br.id) AS total_dipinjam
     FROM borrowings br
     INNER JOIN books b ON b.id = br.book_id
     WHERE br.tanggal_pinjam BETWEEN ? AND ?
     GROUP BY b.id, b.kode_buku, b.judul, b.penulis
     ORDER BY total_dipinjam DESC, b.judul ASC
     LIMIT 5"
);
$topBooksStmt->execute([$startDate, $endDate]);
$topBooks = $topBooksStmt->fetchAll();

$pageTitle = 'Laporan Rekapitulasi';
require __DIR__ . '/../includes/header.php';
?>

<section class="editorial-header" aria-labelledby="reportsHeading">
  <div>
    <h1 class="page-title" id="reportsHeading">Laporan &amp; Rekapitulasi Sirkulasi</h1>
    <p class="page-subtitle">
      Rekapitulasi transaksi peminjaman, pengembalian, buku terpopuler, dan penerimaan denda berdasarkan periode tanggal yang dipilih.
    </p>
  </div>
  <div class="d-flex flex-wrap gap-2 justify-content-lg-end no-print">
    <a class="btn-pro btn-pro-secondary" href="<?= e(base_url('admin/reports.php?' . http_build_query(['start_date' => $startDate, 'end_date' => $endDate, 'status' => $status, 'export' => 'csv']))) ?>">Unduh CSV</a>
    <button type="button" class="btn-pro btn-pro-primary" data-print-page>Cetak Laporan</button>
  </div>
</section>

<section class="filter-bar no-print" aria-label="Filter periode laporan">
  <form method="get" action="<?= e(base_url('admin/reports.php')) ?>">
    <div class="filter-grid">
      <div>
        <label class="form-label-pro" for="reportStart">Tanggal Mulai</label>
        <input type="date" id="reportStart" name="start_date" class="input-pro" value="<?= e($startDate) ?>" required>
      </div>
      <div>
        <label class="form-label-pro" for="reportEnd">Tanggal Selesai</label>
        <input type="date" id="reportEnd" name="end_date" class="input-pro" value="<?= e($endDate) ?>" required>
      </div>
      <div>
        <label class="form-label-pro" for="reportStatus">Status</label>
        <select id="reportStatus" name="status" class="select-pro">
          <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua status</option>
          <option value="dipinjam" <?= $status === 'dipinjam' ? 'selected' : '' ?>>Dipinjam</option>
          <option value="terlambat" <?= $status === 'terlambat' ? 'selected' : '' ?>>Terlambat</option>
          <option value="dikembalikan" <?= $status === 'dikembalikan' ? 'selected' : '' ?>>Dikembalikan</option>
        </select>
      </div>
      <div>
        <button type="submit" class="btn-pro btn-pro-primary">Terapkan</button>
      </div>
    </div>
  </form>
</section>

<section class="ledger-panel mt-4" aria-label="Ringkasan periode laporan">
  <dl class="ledger-list">
    <div class="ledger-item">
      <dt class="ledger-label">Total Transaksi</dt>
      <dd class="ledger-value"><?= $totalLoans ?></dd>
      <span class="ledger-note"><?= e(format_date_id($startDate)) ?> s.d. <?= e(format_date_id($endDate)) ?></span>
    </div>
    <div class="ledger-item">
      <dt class="ledger-label">Sudah Dikembalikan</dt>
      <dd class="ledger-value"><?= $returnedCount ?></dd>
      <span class="ledger-note">Terlambat aktif: <?= $overdueCount ?></span>
    </div>
    <div class="ledger-item">
      <dt class="ledger-label">Denda Lunas</dt>
      <dd class="ledger-value" style="font-size: 1.3rem;"><?= e(format_rupiah($paidFines)) ?></dd>
      <span class="ledger-note">Tercatat sudah dibayar</span>
    </div>
    <div class="ledger-item">
      <dt class="ledger-label">Denda Belum Lunas</dt>
      <dd class="ledger-value" style="font-size: 1.3rem;"><?= e(format_rupiah($unpaidFines)) ?></dd>
      <span class="ledger-note">Menunggu pelunasan</span>
    </div>
  </dl>
</section>

<div class="workspace-grid">
  <section class="surface-panel" aria-labelledby="detailReportHeading">
    <div class="panel-header">
      <h2 class="section-heading" id="detailReportHeading">Rincian Transaksi Sirkulasi</h2>
    </div>

    <?php if (!$rows): ?>
      <div class="state-box" role="status">
        <p class="state-title">Tidak ada transaksi pada periode ini</p>
        <p class="state-desc">Perluas rentang tanggal laporan untuk melihat data peminjaman dan pengembalian.</p>
      </div>
    <?php else: ?>
      <div class="table-scroll">
        <table class="data-table">
          <thead>
            <tr>
              <th>Kode</th>
              <th>Tanggal Pinjam</th>
              <th>Peminjam</th>
              <th>Buku</th>
              <th>Status</th>
              <th>Denda</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td class="mono-code"><?= e($r['kode_transaksi']) ?></td>
                <td><?= e(format_date_id($r['tanggal_pinjam'])) ?></td>
                <td>
                  <div class="fw-medium"><?= e($r['nama_lengkap']) ?></div>
                  <div class="mono-code"><?= e($r['kode_anggota']) ?></div>
                </td>
                <td><?= e($r['judul']) ?></td>
                <td>
                  <span class="status-tag <?= $r['status'] === 'dikembalikan' ? 'status-ok' : ($r['status'] === 'terlambat' ? 'status-danger' : 'status-warn') ?>">
                    <?= e(ucfirst($r['status'])) ?>
                  </span>
                </td>
                <td>
                  <?= (int)$r['total_denda'] > 0 ? e(format_rupiah((int)$r['total_denda'])) . ' (' . e($r['status_bayar']) . ')' : 'Rp 0' ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <aside class="surface-panel" aria-labelledby="topBooksHeading">
    <div class="panel-header">
      <h2 class="section-heading" id="topBooksHeading">Buku Paling Sering Dipinjam</h2>
    </div>

    <?php if (!$topBooks): ?>
      <div class="state-box" role="status">
        <p class="state-title">Belum ada data peringkat</p>
        <p class="state-desc">Peringkat akan muncul otomatis ketika terdapat transaksi pada rentang tanggal terpilih.</p>
      </div>
    <?php else: ?>
      <ul class="compact-list">
        <?php foreach ($topBooks as $tb): ?>
          <li class="compact-list-item">
            <div>
              <div class="mono-code"><?= e($tb['kode_buku']) ?></div>
              <div class="fw-semibold mt-1"><?= e($tb['judul']) ?></div>
              <div class="small" style="color: var(--text-secondary);"><?= e($tb['penulis']) ?></div>
            </div>
            <span class="status-tag status-neutral"><?= (int)$tb['total_dipinjam'] ?>x</span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
