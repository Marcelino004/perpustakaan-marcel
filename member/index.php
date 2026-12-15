<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_role('anggota');

$pdo = get_db();
$user = current_user();
sync_overdue_borrowings($pdo);

$stmt = $pdo->prepare(
    "SELECT br.*, b.kode_buku, b.judul, b.penulis, b.lokasi_rak,
            f.hari_terlambat, f.total_denda, f.status_bayar
     FROM borrowings br
     INNER JOIN books b ON b.id = br.book_id
     LEFT JOIN fines f ON f.borrowing_id = br.id
     WHERE br.user_id = ?
     ORDER BY FIELD(br.status, 'terlambat', 'dipinjam', 'dikembalikan'), br.id DESC"
);
$stmt->execute([(int)$user['id']]);
$loans = $stmt->fetchAll();

$activeCount = 0;
$overdueCount = 0;
$unpaidFineTotal = 0;
foreach ($loans as $l) {
    if ($l['status'] !== 'dikembalikan') {
        $activeCount++;
        $od = calculate_overdue_days($l['tanggal_jatuh_tempo']);
        if ($od > 0) {
            $overdueCount++;
            $unpaidFineTotal += $od * FINE_RATE_PER_DAY;
        }
    } elseif ($l['status_bayar'] === 'belum_lunas') {
        $unpaidFineTotal += (int)$l['total_denda'];
    }
}

$pageTitle = 'Peminjaman Saya';
require __DIR__ . '/../includes/header.php';
?>

<section class="editorial-header" aria-labelledby="memberDashHeading">
  <div>
    <h1 class="page-title" id="memberDashHeading">Peminjaman &amp; Riwayat Anggota</h1>
    <p class="page-subtitle">
      Halo, <?= e($user['nama_lengkap']) ?> (<span class="mono-code"><?= e($user['kode_anggota']) ?></span>). Pantau tenggat pengembalian buku dan status denda Anda di sini.
    </p>
    <div class="d-flex flex-wrap gap-2 mt-3">
      <a class="btn-pro btn-pro-primary btn-pro-sm" href="<?= e(base_url('index.php')) ?>">Pinjam dari Katalog</a>
      <a class="btn-pro btn-pro-secondary btn-pro-sm" href="<?= e(base_url('member/profile.php')) ?>">Kelola Profil</a>
    </div>
  </div>

  <aside class="ledger-panel" aria-label="Ringkasan akun anggota">
    <dl class="ledger-list">
      <div class="ledger-item">
        <dt class="ledger-label">Pinjaman Aktif</dt>
        <dd class="ledger-value"><?= $activeCount ?> / 3</dd>
        <span class="ledger-note">Batas maksimal 3 buku</span>
      </div>
      <div class="ledger-item">
        <dt class="ledger-label">Terlambat</dt>
        <dd class="ledger-value"><?= $overdueCount ?></dd>
        <span class="ledger-note">Segera kembalikan ke meja layanan</span>
      </div>
      <div class="ledger-item">
        <dt class="ledger-label">Total Riwayat</dt>
        <dd class="ledger-value"><?= count($loans) ?></dd>
        <span class="ledger-note">Transaksi tercatat</span>
      </div>
      <div class="ledger-item">
        <dt class="ledger-label">Tanggungan Denda</dt>
        <dd class="ledger-value" style="font-size: 1.25rem;"><?= e(format_rupiah($unpaidFineTotal)) ?></dd>
        <span class="ledger-note">Termasuk estimasi berjalan</span>
      </div>
    </dl>
  </aside>
</section>

<section class="surface-panel mt-4" aria-labelledby="memberLoansHeading">
  <div class="panel-header">
    <h2 class="section-heading" id="memberLoansHeading">Daftar Peminjaman Anda</h2>
  </div>

  <?php if (!$loans): ?>
    <div class="state-box" role="status">
      <p class="state-title">Belum ada riwayat peminjaman</p>
      <p class="state-desc">Anda belum meminjam buku apa pun. Kunjungi katalog untuk mencari judul yang tersedia.</p>
      <a class="btn-pro btn-pro-primary btn-pro-sm" href="<?= e(base_url('index.php')) ?>">Buka Katalog Buku</a>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table class="data-table">
        <thead>
          <tr>
            <th>Kode Transaksi</th>
            <th>Buku</th>
            <th>Tanggal Pinjam</th>
            <th>Jatuh Tempo</th>
            <th>Status</th>
            <th>Denda</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($loans as $l): ?>
            <?php $od = $l['status'] !== 'dikembalikan' ? calculate_overdue_days($l['tanggal_jatuh_tempo']) : 0; ?>
            <tr>
              <td class="mono-code"><?= e($l['kode_transaksi']) ?></td>
              <td>
                <div class="fw-semibold"><?= e($l['judul']) ?></div>
                <div class="small" style="color: var(--text-secondary);"><?= e($l['penulis']) ?> | <?= e($l['lokasi_rak']) ?></div>
              </td>
              <td><?= e(format_date_id($l['tanggal_pinjam'])) ?></td>
              <td>
                <div><?= e(format_date_id($l['tanggal_jatuh_tempo'])) ?></div>
                <?php if ($l['tanggal_kembali']): ?>
                  <div class="small" style="color: var(--text-secondary);">Kembali: <?= e(format_date_id($l['tanggal_kembali'])) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($l['status'] === 'dikembalikan'): ?>
                  <span class="status-tag status-ok">Dikembalikan</span>
                <?php elseif ($l['status'] === 'terlambat'): ?>
                  <span class="status-tag status-danger">Terlambat (<?= $od ?> hari)</span>
                <?php else: ?>
                  <span class="status-tag status-warn">Dipinjam</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($l['total_denda'] !== null): ?>
                  <?= e(format_rupiah((int)$l['total_denda'])) ?>
                  <span class="status-tag ms-1 <?= $l['status_bayar'] === 'lunas' ? 'status-ok' : 'status-danger' ?>">
                    <?= $l['status_bayar'] === 'lunas' ? 'Lunas' : 'Belum Lunas' ?>
                  </span>
                <?php elseif ($od > 0): ?>
                  <span class="fw-semibold" style="color: var(--status-danger);">Est. <?= e(format_rupiah($od * FINE_RATE_PER_DAY)) ?></span>
                <?php else: ?>
                  <span class="mono-code">Rp 0</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
