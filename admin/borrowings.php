<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$pdo = get_db();
$admin = current_user();
sync_overdue_borrowings($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $redirectTarget = (string)($_POST['redirect_to'] ?? 'admin/borrowings.php');
    if (!in_array($redirectTarget, ['admin/borrowings.php', 'admin/index.php'], true)) {
        $redirectTarget = 'admin/borrowings.php';
    }

    try {
        if ($action === 'create_borrowing') {
            $userId = (int)($_POST['user_id'] ?? 0);
            $bookId = (int)($_POST['book_id'] ?? 0);
            $tglPinjam = validate_iso_date(trim((string)($_POST['tanggal_pinjam'] ?? date('Y-m-d'))));
            $tglTempo = validate_iso_date(trim((string)($_POST['tanggal_jatuh_tempo'] ?? date('Y-m-d', strtotime('+' . DEFAULT_LOAN_DAYS . ' days')))));
            $catatan = mb_substr(trim((string)($_POST['catatan'] ?? '')), 0, 255);

            if ($userId <= 0 || $bookId <= 0 || $tglPinjam === null || $tglTempo === null || $tglTempo < $tglPinjam) {
                throw new RuntimeException('Pilih anggota aktif, buku yang tersedia, serta tanggal pinjam dan jatuh tempo yang valid.');
            }

            $pdo->beginTransaction();

            $memberStmt = $pdo->prepare('SELECT id, role, status FROM users WHERE id = ? FOR UPDATE');
            $memberStmt->execute([$userId]);
            $member = $memberStmt->fetch();
            if (!$member || $member['status'] !== 'aktif') {
                throw new RuntimeException('Anggota tidak ditemukan atau sedang berstatus nonaktif.');
            }

            $bookStmt = $pdo->prepare('SELECT id, judul, stok_tersedia FROM books WHERE id = ? FOR UPDATE');
            $bookStmt->execute([$bookId]);
            $book = $bookStmt->fetch();
            if (!$book || (int)$book['stok_tersedia'] <= 0) {
                throw new RuntimeException('Stok buku yang dipilih sedang habis.');
            }

            $kodeTrx = generate_transaction_code($pdo);
            $status = $tglTempo < date('Y-m-d') ? 'terlambat' : 'dipinjam';

            $ins = $pdo->prepare(
                'INSERT INTO borrowings (kode_transaksi, user_id, book_id, petugas_id, tanggal_pinjam, tanggal_jatuh_tempo, status, catatan)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $kodeTrx,
                $userId,
                $bookId,
                $admin['id'] ?? null,
                $tglPinjam,
                $tglTempo,
                $status,
                $catatan !== '' ? $catatan : null,
            ]);

            $upd = $pdo->prepare('UPDATE books SET stok_tersedia = stok_tersedia - 1 WHERE id = ?');
            $upd->execute([$bookId]);

            $pdo->commit();
            set_flash('success', 'Peminjaman ' . $kodeTrx . ' untuk buku "' . $book['judul'] . '" berhasil dicatat.');
        } elseif ($action === 'return') {
            $borrowingId = (int)($_POST['borrowing_id'] ?? 0);
            $tglKembali = validate_iso_date(trim((string)($_POST['tanggal_kembali'] ?? date('Y-m-d'))));
            $bayarSekarang = isset($_POST['bayar_sekarang']) && $_POST['bayar_sekarang'] === '1';

            if ($borrowingId <= 0 || $tglKembali === null) {
                throw new RuntimeException('Data pengembalian atau format tanggal kembali tidak valid.');
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare('SELECT * FROM borrowings WHERE id = ? FOR UPDATE');
            $stmt->execute([$borrowingId]);
            $loan = $stmt->fetch();

            if (!$loan || $loan['status'] === 'dikembalikan') {
                throw new RuntimeException('Transaksi tidak ditemukan atau sudah berstatus dikembalikan.');
            }
            if ($tglKembali < $loan['tanggal_pinjam']) {
                throw new RuntimeException('Tanggal pengembalian tidak boleh lebih awal dari tanggal peminjaman.');
            }

            $updLoan = $pdo->prepare(
                "UPDATE borrowings SET tanggal_kembali = ?, status = 'dikembalikan', petugas_id = ? WHERE id = ?"
            );
            $updLoan->execute([$tglKembali, $admin['id'] ?? null, $borrowingId]);

            $updStock = $pdo->prepare(
                'UPDATE books SET stok_tersedia = LEAST(stok_total, stok_tersedia + 1) WHERE id = ?'
            );
            $updStock->execute([(int)$loan['book_id']]);

            $overdueDays = calculate_overdue_days($loan['tanggal_jatuh_tempo'], $tglKembali);
            $totalFine = $overdueDays * FINE_RATE_PER_DAY;

            if ($overdueDays > 0) {
                $fineStmt = $pdo->prepare(
                    'INSERT INTO fines (borrowing_id, hari_terlambat, tarif_per_hari, total_denda, status_bayar, tanggal_bayar)
                     VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       hari_terlambat = VALUES(hari_terlambat),
                       total_denda = VALUES(total_denda),
                       status_bayar = VALUES(status_bayar),
                       tanggal_bayar = VALUES(tanggal_bayar)'
                );
                $fineStmt->execute([
                    $borrowingId,
                    $overdueDays,
                    FINE_RATE_PER_DAY,
                    $totalFine,
                    $bayarSekarang ? 'lunas' : 'belum_lunas',
                    $bayarSekarang ? date('Y-m-d H:i:s') : null,
                ]);
            }

            $pdo->commit();
            $msg = 'Pengembalian ' . $loan['kode_transaksi'] . ' berhasil diproses.';
            if ($overdueDays > 0) {
                $msg .= ' Keterlambatan ' . $overdueDays . ' hari, denda ' . format_rupiah($totalFine)
                    . ($bayarSekarang ? ' (sudah lunas).' : ' (belum lunas).');
            }
            set_flash('success', $msg);
        } elseif ($action === 'pay_fine') {
            $fineId = (int)($_POST['fine_id'] ?? 0);
            if ($fineId <= 0) {
                throw new RuntimeException('ID tagihan denda tidak valid.');
            }
            $stmt = $pdo->prepare(
                "UPDATE fines SET status_bayar = 'lunas', tanggal_bayar = NOW() WHERE id = ? AND status_bayar = 'belum_lunas'"
            );
            $stmt->execute([$fineId]);
            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('Tagihan denda tidak ditemukan atau sudah berstatus lunas.');
            }
            set_flash('success', 'Pembayaran denda berhasil ditandai lunas.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal memproses transaksi sirkulasi.');
    }

    redirect(base_url($redirectTarget));
}

$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
$statusFilter = (string)($_GET['status'] ?? 'all');

$where = [];
$params = [];
if ($q !== '') {
    $where[] = "(br.kode_transaksi LIKE ? ESCAPE '!' OR u.nama_lengkap LIKE ? ESCAPE '!' OR u.kode_anggota LIKE ? ESCAPE '!' OR b.judul LIKE ? ESCAPE '!')";
    $like = '%' . escape_like($q) . '%';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($statusFilter, ['dipinjam', 'terlambat', 'dikembalikan'], true)) {
    $where[] = 'br.status = ?';
    $params[] = $statusFilter;
}

$sql = "SELECT br.*, u.kode_anggota, u.nama_lengkap, b.kode_buku, b.judul,
               f.id AS fine_id, f.hari_terlambat, f.total_denda, f.status_bayar, f.tanggal_bayar
        FROM borrowings br
        INNER JOIN users u ON u.id = br.user_id
        INNER JOIN books b ON b.id = br.book_id
        LEFT JOIN fines f ON f.borrowing_id = br.id";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= " ORDER BY FIELD(br.status, 'terlambat', 'dipinjam', 'dikembalikan'), br.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$borrowings = $stmt->fetchAll();

$activeMembers = $pdo->query("SELECT id, kode_anggota, nama_lengkap FROM users WHERE role = 'anggota' AND status = 'aktif' ORDER BY nama_lengkap ASC")->fetchAll();
$availableBooks = $pdo->query('SELECT id, kode_buku, judul, stok_tersedia FROM books WHERE stok_tersedia > 0 ORDER BY judul ASC')->fetchAll();

$pageTitle = 'Sirkulasi & Denda';
require __DIR__ . '/../includes/header.php';
?>

<section class="editorial-header" aria-labelledby="borrowingsHeading">
  <div>
    <h1 class="page-title" id="borrowingsHeading">Sirkulasi Peminjaman, Pengembalian &amp; Denda</h1>
    <p class="page-subtitle">Catat peminjaman buku baru, proses pengembalian dengan perhitungan denda otomatis, serta verifikasi pelunasan denda anggota.</p>
  </div>
  <div class="d-flex justify-content-lg-end">
    <button type="button" class="btn-pro btn-pro-primary" data-bs-toggle="modal" data-bs-target="#addBorrowingModal">Catat Peminjaman</button>
  </div>
</section>

<section class="filter-bar" aria-label="Pencarian transaksi sirkulasi">
  <form method="get" action="<?= e(base_url('admin/borrowings.php')) ?>">
    <div class="filter-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
      <div>
        <label class="form-label-pro" for="trxSearchInput">Cari Transaksi, Anggota, atau Buku</label>
        <input type="search" id="trxSearchInput" name="q" class="input-pro" value="<?= e($q) ?>" placeholder="Contoh: TRX-2026 atau nama peminjam">
      </div>
      <div>
        <label class="form-label-pro" for="trxStatusSelect">Status Sirkulasi</label>
        <select id="trxStatusSelect" name="status" class="select-pro">
          <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Semua status</option>
          <option value="terlambat" <?= $statusFilter === 'terlambat' ? 'selected' : '' ?>>Terlambat</option>
          <option value="dipinjam" <?= $statusFilter === 'dipinjam' ? 'selected' : '' ?>>Dipinjam</option>
          <option value="dikembalikan" <?= $statusFilter === 'dikembalikan' ? 'selected' : '' ?>>Dikembalikan</option>
        </select>
      </div>
      <div class="d-flex gap-2 align-items-end">
        <button type="submit" class="btn-pro btn-pro-primary">Saring</button>
        <a class="btn-pro btn-pro-secondary" href="<?= e(base_url('admin/borrowings.php')) ?>">Reset</a>
      </div>
    </div>
  </form>
</section>

<section class="surface-panel mt-4" aria-label="Tabel transaksi peminjaman">
  <div class="panel-header">
    <h2 class="section-heading">Daftar Transaksi (<?= count($borrowings) ?> catatan)</h2>
  </div>

  <?php if (!$borrowings): ?>
    <div class="state-box" role="status">
      <p class="state-title">Belum ada transaksi sesuai filter</p>
      <p class="state-desc">Ubah penyaringan status atau catat peminjaman buku baru.</p>
      <a class="btn-pro btn-pro-secondary btn-pro-sm" href="<?= e(base_url('admin/borrowings.php')) ?>">Tampilkan Semua</a>
    </div>
  <?php else: ?>
    <div class="table-scroll">
      <table class="data-table">
        <thead>
          <tr>
            <th>Transaksi</th>
            <th>Peminjam</th>
            <th>Buku</th>
            <th>Jadwal</th>
            <th>Status</th>
            <th>Denda</th>
            <th>Tindakan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($borrowings as $row): ?>
            <?php
              $liveOverdue = $row['status'] !== 'dikembalikan' ? calculate_overdue_days($row['tanggal_jatuh_tempo']) : 0;
              $liveFine = $liveOverdue * FINE_RATE_PER_DAY;
            ?>
            <tr>
              <td class="mono-code"><?= e($row['kode_transaksi']) ?></td>
              <td>
                <div class="fw-semibold"><?= e($row['nama_lengkap']) ?></div>
                <div class="mono-code"><?= e($row['kode_anggota']) ?></div>
              </td>
              <td>
                <div class="fw-medium"><?= e($row['judul']) ?></div>
                <div class="mono-code"><?= e($row['kode_buku']) ?></div>
              </td>
              <td class="small">
                <div>Pinjam: <?= e(format_date_id($row['tanggal_pinjam'])) ?></div>
                <div>Tempo: <?= e(format_date_id($row['tanggal_jatuh_tempo'])) ?></div>
                <?php if ($row['tanggal_kembali']): ?>
                  <div>Kembali: <?= e(format_date_id($row['tanggal_kembali'])) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($row['status'] === 'dikembalikan'): ?>
                  <span class="status-tag status-ok">Dikembalikan</span>
                <?php elseif ($row['status'] === 'terlambat'): ?>
                  <span class="status-tag status-danger">Terlambat (<?= $liveOverdue ?> hr)</span>
                <?php else: ?>
                  <span class="status-tag status-warn">Dipinjam</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($row['fine_id']): ?>
                  <div class="fw-semibold"><?= e(format_rupiah((int)$row['total_denda'])) ?></div>
                  <span class="status-tag <?= $row['status_bayar'] === 'lunas' ? 'status-ok' : 'status-danger' ?>">
                    <?= $row['status_bayar'] === 'lunas' ? 'Lunas' : 'Belum Lunas' ?>
                  </span>
                <?php elseif ($liveOverdue > 0): ?>
                  <div class="small fw-semibold" style="color: var(--status-danger);">Est. <?= e(format_rupiah($liveFine)) ?></div>
                  <div class="small" style="color: var(--text-secondary);">Berjalan</div>
                <?php else: ?>
                  <span class="mono-code">Rp 0</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="table-actions">
                  <?php if ($row['status'] !== 'dikembalikan'): ?>
                    <button
                      type="button"
                      class="btn-pro btn-pro-primary btn-pro-sm"
                      data-bs-toggle="modal"
                      data-bs-target="#returnBookModal"
                      data-return-borrowing="<?= e(json_encode([
                        'id' => $row['id'],
                        'kode_transaksi' => $row['kode_transaksi'],
                        'judul' => $row['judul'],
                        'nama_lengkap' => $row['nama_lengkap'],
                        'kode_anggota' => $row['kode_anggota'],
                        'tanggal_jatuh_tempo' => $row['tanggal_jatuh_tempo'],
                      ], JSON_UNESCAPED_UNICODE)) ?>"
                    >Kembalikan</button>
                  <?php elseif ($row['fine_id'] && $row['status_bayar'] === 'belum_lunas'): ?>
                    <form method="post" action="<?= e(base_url('admin/borrowings.php')) ?>" class="m-0">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="pay_fine">
                      <input type="hidden" name="fine_id" value="<?= (int)$row['fine_id'] ?>">
                      <button type="submit" class="btn-pro btn-pro-secondary btn-pro-sm">Tandai Lunas</button>
                    </form>
                  <?php else: ?>
                    <span class="small" style="color: var(--text-secondary);">Selesai</span>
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

<div class="modal fade" id="addBorrowingModal" tabindex="-1" aria-labelledby="addBorrowingTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="post" action="<?= e(base_url('admin/borrowings.php')) ?>" data-validate novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_borrowing">
        <div class="modal-header">
          <h2 class="modal-title fs-5" id="addBorrowingTitle">Catat Peminjaman Buku</h2>
          <button type="button" class="btn-close-pro" data-bs-dismiss="modal" aria-label="Tutup form peminjaman">×</button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label-pro" for="borrow_user_id">Anggota Peminjam</label>
            <select id="borrow_user_id" name="user_id" class="select-pro" required>
              <option value="">Pilih anggota aktif</option>
              <?php foreach ($activeMembers as $m): ?>
                <option value="<?= (int)$m['id'] ?>"><?= e($m['kode_anggota'] . ' - ' . $m['nama_lengkap']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label-pro" for="borrow_book_id">Buku Tersedia</label>
            <select id="borrow_book_id" name="book_id" class="select-pro" required>
              <option value="">Pilih buku</option>
              <?php foreach ($availableBooks as $bk): ?>
                <option value="<?= (int)$bk['id'] ?>">
                  <?= e($bk['kode_buku'] . ' - ' . $bk['judul'] . ' (Stok: ' . $bk['stok_tersedia'] . ')') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="row g-3 mb-3">
            <div class="col-sm-6">
              <label class="form-label-pro" for="borrow_date">Tanggal Pinjam</label>
              <input type="date" id="borrow_date" name="tanggal_pinjam" class="input-pro" value="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="col-sm-6">
              <label class="form-label-pro" for="borrow_due_date">Tanggal Jatuh Tempo</label>
              <input type="date" id="borrow_due_date" name="tanggal_jatuh_tempo" class="input-pro" value="<?= e(date('Y-m-d', strtotime('+' . DEFAULT_LOAN_DAYS . ' days'))) ?>" required>
            </div>
          </div>
          <div class="mb-0">
            <label class="form-label-pro" for="borrow_notes">Catatan (Opsional)</label>
            <input type="text" id="borrow_notes" name="catatan" class="input-pro" placeholder="Kondisi buku atau keperluan">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-pro btn-pro-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn-pro btn-pro-primary">Simpan Transaksi</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="returnBookModal" tabindex="-1" aria-labelledby="returnBookTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="post" action="<?= e(base_url('admin/borrowings.php')) ?>" data-validate novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="return">
        <input type="hidden" name="redirect_to" value="admin/borrowings.php">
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
