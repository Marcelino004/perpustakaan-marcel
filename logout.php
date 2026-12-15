<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
send_private_headers();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(base_url('index.php'));
}

verify_csrf();

unset($_SESSION['user'], $_SESSION['csrf_token'], $_SESSION['last_activity']);
session_regenerate_id(true);

set_flash('success', 'Anda telah keluar dari sistem perpustakaan.');
redirect(base_url('login.php'));
