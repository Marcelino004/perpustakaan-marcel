# Pustaka - Sistem Informasi Perpustakaan Berbasis Web

Aplikasi web pengelolaan perpustakaan untuk manajemen katalog buku, kategori klasifikasi, pengguna berbasis peran (Admin & Anggota), transaksi sirkulasi peminjaman dan pengembalian berbasis transaksi PDO ACID, perhitungan denda keterlambatan otomatis (Rp 2.000/hari), serta laporan rekapitulasi dan ekspor CSV.

## Alamat Produksi & Clean URL

- **Katalog Publik**: `https://igts.my.id/perpustakaan-marcel/katalog`
- **Masuk Akun**: `https://igts.my.id/perpustakaan-marcel/masuk`
- **Daftar Anggota**: `https://igts.my.id/perpustakaan-marcel/daftar`
- **Panel Admin**: `/admin/dashboard`, `/admin/buku`, `/admin/pengguna`, `/admin/sirkulasi`, `/admin/laporan`
- **Panel Anggota**: `/anggota/peminjaman`, `/anggota/profil`

## Teknologi

| Lapisan | Teknologi |
| --- | --- |
| Struktur & Gaya | HTML5, CSS3 (Light Mode full putih & Dark Mode WCAG AA, frosted glass selektif) |
| Interaktivitas | JavaScript ES6+ (Fetch API, localStorage, IntersectionObserver) |
| Framework UI | Bootstrap 5.3.3 (bundel lokal) |
| Backend | PHP 8 (strict types, PDO prepared statements, bcrypt, CSRF, RBAC) |
| Database | MySQL 8 / MariaDB 10+ (InnoDB, 5 tabel relasional) |
| Server Produksi | Ubuntu Server (Nginx + PHP-FPM + MariaDB + Cloudflare Tunnel) |

## Fitur Utama

1. **Katalog Publik Interaktif**: Pencarian langsung (tanpa reload), filter kategori rak, filter ketersediaan, pengurutan, tampilan Grid/Daftar, modal detail buku, serta mode Terang dan Gelap.
2. **Autentikasi & Hak Akses (RBAC)**: Login menggunakan **Username atau Email** dengan verifikasi `password_verify` (bcrypt), registrasi anggota mandiri, proteksi token CSRF, dan pemisahan peran Pengunjung, Anggota, dan Admin.
3. **Manajemen Koleksi & Pengguna**: CRUD buku, kategori rak, dan akun pengguna lengkap dengan validasi integritas referensial.
4. **Sirkulasi & Denda Otomatis**: Pencatatan peminjaman dan pengembalian berbasis transaksi ACID (`SELECT ... FOR UPDATE`), batas 3 pinjaman aktif per anggota, tenggat 7 hari, serta kalkulasi denda keterlambatan otomatis Rp 2.000/hari.
5. **Laporan & Rekapitulasi**: Filter rentang tanggal dan status, buku paling sering dipinjam, cetak laporan, dan ekspor CSV.

## Instalasi Lokal (Laragon / VS Code)

1. Impor skema basis data pada MySQL/MariaDB:
   ```bash
   mysql -u root < database/schema.sql
   ```
2. Salin `config/db.local.php.example` menjadi `config/db.local.php` lalu sesuaikan kredensial database lokal Anda.
3. Salin `database/seed.example.sql` menjadi `database/seed.local.sql`, isi hash bcrypt yang dibuat melalui `php -r "echo password_hash('...', PASSWORD_BCRYPT);"`, lalu impor ke `db_perpustakaan_marcel`.
4. Jalankan melalui Apache Laragon (`http://localhost/perpustakaan-marcel/katalog`) atau terminal VS Code:
   ```bash
   php -S 127.0.0.1:8000 router.php
   ```

## Keamanan Repositori Publik

- Seluruh kredensial database lokal (`config/db.local.php`), target SSH server (`config/server-deploy.local.bat`), dan seed akun produksi (`database/seed.local.sql`) dikecualikan melalui `.gitignore`.
- Akses langsung ke direktori `config/`, `database/`, `includes/`, `deploy/`, serta berkas `.sql`, `.sh`, `.bat`, dan `.env` diblokir oleh aturan Nginx dan `.htaccess`.
- Cookie sesi diberi atribut `HttpOnly`, `SameSite=Lax`, `Secure` otomatis pada HTTPS, dan diisolasi pada path `/perpustakaan-marcel/`.
