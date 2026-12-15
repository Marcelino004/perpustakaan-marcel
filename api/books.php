<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = get_db();

    $q = trim((string)($_GET['q'] ?? ''));
    $categoryId = (int)($_GET['category_id'] ?? 0);
    $availability = (string)($_GET['availability'] ?? 'all');
    $sort = (string)($_GET['sort'] ?? 'title_asc');

    $where = [];
    $params = [];

    if ($q !== '') {
        $where[] = '(b.judul LIKE ? OR b.penulis LIKE ? OR b.kode_buku LIKE ? OR b.isbn LIKE ? OR b.penerbit LIKE ?)';
        $like = '%' . $q . '%';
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

    $sql = 'SELECT b.id, b.kode_buku, b.isbn, b.judul, b.penulis, b.penerbit,
                   b.tahun_terbit, b.category_id, b.lokasi_rak,
                   b.stok_total, b.stok_tersedia, b.deskripsi,
                   c.nama_kategori, c.kode_kategori
            FROM books b
            INNER JOIN categories c ON c.id = b.category_id';

    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY ' . $orderSql;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    echo json_encode([
        'ok' => true,
        'count' => $stmt->rowCount(),
        'data' => $stmt->fetchAll(),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Terjadi kesalahan saat membaca data katalog.',
    ], JSON_UNESCAPED_UNICODE);
}
