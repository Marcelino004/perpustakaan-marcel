<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
send_private_headers();
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode([
        'ok' => false,
        'error' => 'Metode permintaan tidak diizinkan.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Gate same-origin SPA requests and reject direct browser navigation or cross-site scraping.
$secFetchMode = strtolower((string)($_SERVER['HTTP_SEC_FETCH_MODE'] ?? ''));
$secFetchDest = strtolower((string)($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''));
$secFetchSite = strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
$requestedWith = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
$hostHeader = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));

$originHost = '';
foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $hdr) {
    $raw = trim((string)($_SERVER[$hdr] ?? ''));
    if ($raw !== '') {
        $originHost = strtolower((string)(parse_url($raw, PHP_URL_HOST) ?? ''));
        break;
    }
}

$isDirectNavigate = $secFetchMode === 'navigate' || $secFetchDest === 'document';
$isCrossSite = $secFetchSite !== '' && !in_array($secFetchSite, ['same-origin', 'same-site'], true);
$isBadOrigin = $originHost !== '' && $hostHeader !== '' && $originHost !== $hostHeader;
$isSameOriginBrowserFetch = ($secFetchSite === 'same-origin')
    && in_array($secFetchMode, ['cors', 'same-origin'], true)
    && !$isDirectNavigate;
$isSameOriginXhr = ($requestedWith === 'xmlhttprequest')
    && ($secFetchSite === 'same-origin' || ($originHost !== '' && $originHost === $hostHeader) || in_array($hostHeader, ['localhost', '127.0.0.1'], true));

if ($isDirectNavigate || $isCrossSite || $isBadOrigin || (!$isSameOriginBrowserFetch && !$isSameOriginXhr)) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => 'Akses langsung ke endpoint katalog tidak diizinkan.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo = get_db();

    $ip = get_client_ip();
    $limit = rate_limit_status($pdo, 'api_books:' . $ip, 90, 60);
    if ($limit['blocked']) {
        http_response_code(429);
        header('Retry-After: ' . $limit['retry_after']);
        echo json_encode([
            'ok' => false,
            'error' => 'Terlalu banyak permintaan. Coba kembali dalam beberapa detik.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    rate_limit_hit($pdo, 'api_books:' . $ip, 60);

    $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
    $categoryId = max(0, (int)($_GET['category_id'] ?? 0));
    $availability = (string)($_GET['availability'] ?? 'all');
    $sort = (string)($_GET['sort'] ?? 'title_asc');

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

    $sql = 'SELECT b.id, b.kode_buku, b.isbn, b.judul, b.penulis, b.penerbit,
                   b.tahun_terbit, b.category_id, b.lokasi_rak,
                   b.stok_total, b.stok_tersedia, b.deskripsi,
                   c.nama_kategori, c.kode_kategori
            FROM books b
            INNER JOIN categories c ON c.id = b.category_id';

    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY ' . $orderSql . ' LIMIT 200';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    echo json_encode([
        'ok' => true,
        'count' => count($rows),
        'data' => $rows,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Terjadi kesalahan saat membaca data katalog.',
    ], JSON_UNESCAPED_UNICODE);
}
