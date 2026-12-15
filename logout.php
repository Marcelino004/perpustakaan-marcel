<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

unset($_SESSION['user'], $_SESSION['csrf_token']);
session_regenerate_id(true);

set_flash('success', 'Anda telah keluar dari sistem perpustakaan.');
redirect(base_url('login.php'));
