<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_role('anggota');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(base_url('index.php'));
}

verify_csrf();

$pdo = get_db();
$user = current_user();
$bookId = (int)($_POST['book_id'] ?? 0);

if ($bookId <= 0) {
    set_flash('error', 'Buku yang dipilih tidak valid.');
    redirect(base_url('index.php'));
}

try {
    $pdo->beginTransaction();

    // Lock member row first to serialize concurrent borrow requests and verify live active status.
    $userLockStmt = $pdo->prepare('SELECT id, status FROM users WHERE id = ? FOR UPDATE');
    $userLockStmt->execute([(int)$user['id']]);
    $lockedUser = $userLockStmt->fetch();
    if (!$lockedUser || $lockedUser['status'] !== 'aktif') {
        throw new RuntimeException('Akun keanggotaan Anda tidak aktif dan tidak dapat meminjam buku.');
    }

    $activeStmt = $pdo->prepare("SELECT COUNT(*) FROM borrowings WHERE user_id = ? AND status IN ('dipinjam', 'terlambat')");
    $activeStmt->execute([(int)$user['id']]);
    if ((int)$activeStmt->fetchColumn() >= 3) {
        throw new RuntimeException('Anda sudah mencapai batas maksimal 3 peminjaman aktif. Kembalikan buku sebelumnya terlebih dahulu.');
    }

    $dupStmt = $pdo->prepare("SELECT id FROM borrowings WHERE user_id = ? AND book_id = ? AND status IN ('dipinjam', 'terlambat')");
    $dupStmt->execute([(int)$user['id'], $bookId]);
    if ($dupStmt->fetchColumn()) {
        throw new RuntimeException('Anda sedang meminjam judul buku yang sama.');
    }

    $bookStmt = $pdo->prepare('SELECT id, judul, stok_tersedia FROM books WHERE id = ? FOR UPDATE');
    $bookStmt->execute([$bookId]);
    $book = $bookStmt->fetch();

    if (!$book || (int)$book['stok_tersedia'] <= 0) {
        throw new RuntimeException('Maaf, stok buku tersebut baru saja habis.');
    }

    $kodeTrx = generate_transaction_code($pdo);
    $today = date('Y-m-d');
    $dueDate = date('Y-m-d', strtotime('+' . DEFAULT_LOAN_DAYS . ' days'));

    $ins = $pdo->prepare(
        "INSERT INTO borrowings (kode_transaksi, user_id, book_id, tanggal_pinjam, tanggal_jatuh_tempo, status, catatan)
         VALUES (?, ?, ?, ?, ?, 'dipinjam', 'Peminjaman mandiri oleh anggota')"
    );
    $ins->execute([$kodeTrx, (int)$user['id'], $bookId, $today, $dueDate]);

    $upd = $pdo->prepare('UPDATE books SET stok_tersedia = stok_tersedia - 1 WHERE id = ?');
    $upd->execute([$bookId]);

    $pdo->commit();
    set_flash('success', 'Peminjaman berhasil dicatat (' . $kodeTrx . '). Jatuh tempo pengembalian pada ' . format_date_id($dueDate) . '.');
    redirect(base_url('member/index.php'));
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal memproses peminjaman buku.');
    redirect(base_url('index.php'));
}
