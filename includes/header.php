<?php
declare(strict_types=1);

$pageTitle = isset($pageTitle) ? $pageTitle . ' | Pustaka' : 'Pustaka | Sistem Informasi Perpustakaan';
$user = current_user();
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <script src="<?= e(asset_url('assets/js/theme-init.js')) ?>"></script>
  <link rel="stylesheet" href="<?= e(asset_url('assets/vendor/bootstrap/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
</head>
<body>
  <a href="#main-content" class="skip-link">Lewati ke konten utama</a>

  <header class="site-header">
    <nav class="floating-nav" aria-label="Navigasi utama">
      <a class="brand-wordmark" href="<?= e(base_url('index.php')) ?>">
        <span class="brand-name">Pustaka</span>
        <span class="brand-index">020</span>
      </a>

      <ul class="nav-links">
        <li>
          <a class="nav-link-item <?= is_nav_active('index.php') && !str_contains($_SERVER['PHP_SELF'] ?? '', '/admin/') && !str_contains($_SERVER['PHP_SELF'] ?? '', '/member/') ? 'is-active' : '' ?>"
             href="<?= e(base_url('index.php')) ?>">Katalog</a>
        </li>

        <?php if ($user && $user['role'] === 'admin'): ?>
          <li>
            <a class="nav-link-item <?= is_nav_active('admin/index.php') ? 'is-active' : '' ?>"
               href="<?= e(base_url('admin/index.php')) ?>">Dashboard</a>
          </li>
          <li>
            <a class="nav-link-item <?= is_nav_active('admin/books.php') ? 'is-active' : '' ?>"
               href="<?= e(base_url('admin/books.php')) ?>">Buku</a>
          </li>
          <li>
            <a class="nav-link-item <?= is_nav_active('admin/users.php') ? 'is-active' : '' ?>"
               href="<?= e(base_url('admin/users.php')) ?>">Pengguna</a>
          </li>
          <li>
            <a class="nav-link-item <?= is_nav_active('admin/borrowings.php') ? 'is-active' : '' ?>"
               href="<?= e(base_url('admin/borrowings.php')) ?>">Sirkulasi</a>
          </li>
          <li>
            <a class="nav-link-item <?= is_nav_active('admin/reports.php') ? 'is-active' : '' ?>"
               href="<?= e(base_url('admin/reports.php')) ?>">Laporan</a>
          </li>
        <?php elseif ($user && $user['role'] === 'anggota'): ?>
          <li>
            <a class="nav-link-item <?= is_nav_active('member/index.php') ? 'is-active' : '' ?>"
               href="<?= e(base_url('member/index.php')) ?>">Peminjaman Saya</a>
          </li>
          <li>
            <a class="nav-link-item <?= is_nav_active('member/profile.php') ? 'is-active' : '' ?>"
               href="<?= e(base_url('member/profile.php')) ?>">Profil</a>
          </li>
        <?php else: ?>
          <li>
            <a class="nav-link-item <?= is_nav_active('login.php') ? 'is-active' : '' ?>"
               href="<?= e(base_url('login.php')) ?>">Masuk</a>
          </li>
          <li>
            <a class="nav-link-item <?= is_nav_active('register.php') ? 'is-active' : '' ?>"
               href="<?= e(base_url('register.php')) ?>">Daftar Anggota</a>
          </li>
        <?php endif; ?>
      </ul>

      <div class="nav-actions">
        <button type="button" class="theme-toggle" id="themeToggleBtn" aria-pressed="false" aria-label="Aktifkan mode gelap">
          <svg data-icon="moon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"></path>
          </svg>
          <svg data-icon="sun" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden>
            <circle cx="12" cy="12" r="4"></circle>
            <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"></path>
          </svg>
          <span class="theme-toggle-text">Gelap</span>
        </button>

        <?php if ($user): ?>
          <a class="nav-user-chip" href="<?= e($user['role'] === 'admin' ? base_url('admin/index.php') : base_url('member/profile.php')) ?>">
            <span class="avatar-initials" aria-hidden="true"><?= e(user_initials($user['nama_lengkap'])) ?></span>
            <span><?= e($user['nama_lengkap']) ?></span>
          </a>
          <form method="post" action="<?= e(base_url('logout.php')) ?>" class="m-0 d-none d-lg-inline-flex">
            <?= csrf_field() ?>
            <button type="submit" class="btn-pro btn-pro-secondary btn-pro-sm">Keluar</button>
          </form>
        <?php else: ?>
          <a class="btn-pro btn-pro-primary btn-pro-sm d-none d-lg-inline-flex" href="<?= e(base_url('login.php')) ?>">Masuk</a>
        <?php endif; ?>

        <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-expanded="false" aria-controls="mobileDrawer">
          Menu
        </button>
      </div>
    </nav>

    <div class="mobile-drawer" id="mobileDrawer" hidden>
      <ul class="mobile-drawer-list">
        <li>
          <a class="mobile-drawer-link <?= is_nav_active('index.php') && !str_contains($_SERVER['PHP_SELF'] ?? '', '/admin/') && !str_contains($_SERVER['PHP_SELF'] ?? '', '/member/') ? 'is-active' : '' ?>"
             href="<?= e(base_url('index.php')) ?>">Katalog Buku</a>
        </li>

        <?php if ($user && $user['role'] === 'admin'): ?>
          <li><a class="mobile-drawer-link <?= is_nav_active('admin/index.php') ? 'is-active' : '' ?>" href="<?= e(base_url('admin/index.php')) ?>">Dashboard Admin</a></li>
          <li><a class="mobile-drawer-link <?= is_nav_active('admin/books.php') ? 'is-active' : '' ?>" href="<?= e(base_url('admin/books.php')) ?>">Manajemen Buku</a></li>
          <li><a class="mobile-drawer-link <?= is_nav_active('admin/users.php') ? 'is-active' : '' ?>" href="<?= e(base_url('admin/users.php')) ?>">Manajemen Pengguna</a></li>
          <li><a class="mobile-drawer-link <?= is_nav_active('admin/borrowings.php') ? 'is-active' : '' ?>" href="<?= e(base_url('admin/borrowings.php')) ?>">Sirkulasi dan Denda</a></li>
          <li><a class="mobile-drawer-link <?= is_nav_active('admin/reports.php') ? 'is-active' : '' ?>" href="<?= e(base_url('admin/reports.php')) ?>">Laporan Rekapitulasi</a></li>
          <li class="mobile-drawer-divider"></li>
          <li>
            <form method="post" action="<?= e(base_url('logout.php')) ?>" class="m-0">
              <?= csrf_field() ?>
              <button type="submit" class="mobile-drawer-link">Keluar (<?= e($user['nama_lengkap']) ?>)</button>
            </form>
          </li>
        <?php elseif ($user && $user['role'] === 'anggota'): ?>
          <li><a class="mobile-drawer-link <?= is_nav_active('member/index.php') ? 'is-active' : '' ?>" href="<?= e(base_url('member/index.php')) ?>">Peminjaman Saya</a></li>
          <li><a class="mobile-drawer-link <?= is_nav_active('member/profile.php') ? 'is-active' : '' ?>" href="<?= e(base_url('member/profile.php')) ?>">Profil Anggota</a></li>
          <li class="mobile-drawer-divider"></li>
          <li>
            <form method="post" action="<?= e(base_url('logout.php')) ?>" class="m-0">
              <?= csrf_field() ?>
              <button type="submit" class="mobile-drawer-link">Keluar (<?= e($user['nama_lengkap']) ?>)</button>
            </form>
          </li>
        <?php else: ?>
          <li class="mobile-drawer-divider"></li>
          <li><a class="mobile-drawer-link <?= is_nav_active('login.php') ? 'is-active' : '' ?>" href="<?= e(base_url('login.php')) ?>">Masuk Akun</a></li>
          <li><a class="mobile-drawer-link <?= is_nav_active('register.php') ? 'is-active' : '' ?>" href="<?= e(base_url('register.php')) ?>">Daftar Anggota Baru</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </header>

  <main id="main-content" tabindex="-1">
    <div class="page-shell">
      <?php if ($flash): ?>
        <div class="flash-banner <?= $flash['type'] === 'success' ? 'flash-success' : 'flash-error' ?>" role="alert">
          <span><?= e($flash['message']) ?></span>
          <button type="button" class="flash-close" data-dismiss-flash aria-label="Tutup notifikasi">×</button>
        </div>
      <?php endif; ?>
