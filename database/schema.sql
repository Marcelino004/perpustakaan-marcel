-- Sistem Informasi Perpustakaan Berbasis Web (Pustaka)
-- Database: db_perpustakaan_marcel
-- Engine: MySQL 8.0+ / MariaDB 10.4+
-- Catatan: Berkas ini hanya memuat struktur tabel dan katalog buku contoh
--          tanpa kredensial pengguna produksi.

CREATE DATABASE IF NOT EXISTS db_perpustakaan_marcel
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_perpustakaan_marcel;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS fines;
DROP TABLE IF EXISTS borrowings;
DROP TABLE IF EXISTS books;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kode_anggota VARCHAR(20) NOT NULL,
  username VARCHAR(50) NOT NULL,
  nama_lengkap VARCHAR(100) NOT NULL,
  email VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin', 'anggota') NOT NULL DEFAULT 'anggota',
  telepon VARCHAR(20) DEFAULT NULL,
  alamat TEXT DEFAULT NULL,
  status ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_kode (kode_anggota),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kode_kategori VARCHAR(15) NOT NULL,
  nama_kategori VARCHAR(80) NOT NULL,
  deskripsi VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categories_kode (kode_kategori)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE books (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kode_buku VARCHAR(25) NOT NULL,
  isbn VARCHAR(25) NOT NULL,
  judul VARCHAR(180) NOT NULL,
  penulis VARCHAR(120) NOT NULL,
  penerbit VARCHAR(100) NOT NULL,
  tahun_terbit YEAR NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  lokasi_rak VARCHAR(30) NOT NULL,
  stok_total INT UNSIGNED NOT NULL DEFAULT 1,
  stok_tersedia INT UNSIGNED NOT NULL DEFAULT 1,
  deskripsi TEXT DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_books_kode (kode_buku),
  UNIQUE KEY uq_books_isbn (isbn),
  KEY idx_books_category (category_id),
  KEY idx_books_judul (judul),
  KEY idx_books_penulis (penulis),
  CONSTRAINT fk_books_category
    FOREIGN KEY (category_id) REFERENCES categories (id)
    ON DELETE RESTRICT
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE borrowings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kode_transaksi VARCHAR(25) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  book_id INT UNSIGNED NOT NULL,
  petugas_id INT UNSIGNED DEFAULT NULL,
  tanggal_pinjam DATE NOT NULL,
  tanggal_jatuh_tempo DATE NOT NULL,
  tanggal_kembali DATE DEFAULT NULL,
  status ENUM('dipinjam', 'dikembalikan', 'terlambat') NOT NULL DEFAULT 'dipinjam',
  catatan VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_borrowings_kode (kode_transaksi),
  KEY idx_borrowings_user (user_id),
  KEY idx_borrowings_book (book_id),
  KEY idx_borrowings_petugas (petugas_id),
  KEY idx_borrowings_status (status),
  KEY idx_borrowings_tanggal (tanggal_pinjam, tanggal_jatuh_tempo),
  CONSTRAINT fk_borrowings_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE RESTRICT
    ON UPDATE CASCADE,
  CONSTRAINT fk_borrowings_book
    FOREIGN KEY (book_id) REFERENCES books (id)
    ON DELETE RESTRICT
    ON UPDATE CASCADE,
  CONSTRAINT fk_borrowings_petugas
    FOREIGN KEY (petugas_id) REFERENCES users (id)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fines (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  borrowing_id INT UNSIGNED NOT NULL,
  hari_terlambat INT UNSIGNED NOT NULL DEFAULT 0,
  tarif_per_hari INT UNSIGNED NOT NULL DEFAULT 2000,
  total_denda INT UNSIGNED NOT NULL DEFAULT 0,
  status_bayar ENUM('belum_lunas', 'lunas') NOT NULL DEFAULT 'belum_lunas',
  tanggal_bayar DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_fines_borrowing (borrowing_id),
  KEY idx_fines_status (status_bayar),
  CONSTRAINT fk_fines_borrowing
    FOREIGN KEY (borrowing_id) REFERENCES borrowings (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data awal kategori klasifikasi koleksi
INSERT INTO categories (kode_kategori, nama_kategori, deskripsi) VALUES
('005-WEB', 'Pemrograman Web', 'HTML, CSS, JavaScript, PHP, arsitektur web, dan layanan API.'),
('005-DB', 'Basis Data', 'Perancangan ERD, normalisasi, SQL, administrasi MySQL dan PostgreSQL.'),
('004-RPL', 'Rekayasa Perangkat Lunak', 'Analisis sistem, UML, pengujian perangkat lunak, dan arsitektur aplikasi.'),
('004-JAR', 'Jaringan dan Keamanan', 'Protokol TCP/IP, keamanan web, kriptografi dasar, dan administrasi server.'),
('006-DS', 'Data dan Algoritma', 'Struktur data, algoritma komputasi, statistika terapan, dan analisis data.'),
('658-MAN', 'Manajemen Informasi', 'Tata kelola sistem informasi, proyek TI, dan dokumentasi teknis.');

-- Data awal koleksi buku
INSERT INTO books (kode_buku, isbn, judul, penulis, penerbit, tahun_terbit, category_id, lokasi_rak, stok_total, stok_tersedia, deskripsi) VALUES
('BK-005-001', '978-602-04-8112-1', 'Pemrograman Web Modern dengan PHP 8 dan MySQL', 'Budi Raharjo', 'Informatika Bandung', 2024, 1, 'Rak A-01', 5, 5, 'Membahas arsitektur aplikasi web sisi server menggunakan PHP 8, PDO, keamanan sesi, dan integrasi MySQL.'),
('BK-005-002', '978-602-6232-90-4', 'Desain Antarmuka Responsif dengan HTML5, CSS3, dan Bootstrap 5', 'Eko Kurniawan', 'Andi Offset', 2024, 1, 'Rak A-02', 4, 4, 'Panduan praktis membangun tata letak semantik, sistem grid responsif, tipografi, dan aksesibilitas antarmuka web.'),
('BK-005-003', '978-1-492-05220-3', 'JavaScript: The Definitive Guide', 'David Flanagan', 'O Reilly Media', 2020, 1, 'Rak A-03', 3, 3, 'Referensi menyeluruh bahasa JavaScript modern, manipulasi DOM, pemrograman asinkron, dan standar ECMAScript.'),
('BK-005-004', '978-623-01-2241-8', 'Sistem Basis Data Relasional dan Optimasi Query SQL', 'Abdul Kadir', 'Andi Offset', 2023, 2, 'Rak B-01', 4, 4, 'Mengulas pemodelan ERD, normalisasi hingga bentuk ketiga, indeks B-Tree, transaksi ACID, serta praktik MySQL.'),
('BK-005-005', '978-1-449-37332-0', 'Designing Data-Intensive Applications', 'Martin Kleppmann', 'O Reilly Media', 2017, 2, 'Rak B-02', 2, 2, 'Membahas prinsip keandalan, skalabilitas, penyimpanan data, replikasi, dan konsistensi sistem terdistribusi.'),
('BK-004-006', '978-602-1514-88-7', 'Rekayasa Perangkat Lunak Terstruktur dan Berorientasi Objek', 'Rosa A. S. dan M. Shalahuddin', 'Informatika Bandung', 2023, 3, 'Rak C-01', 6, 6, 'Panduan perancangan perangkat lunak dengan UML (Use Case, Activity, Sequence), flowchart, dan pengujian Black Box.'),
('BK-004-007', '978-0-13-235088-4', 'Clean Code: A Handbook of Agile Software Craftsmanship', 'Robert C. Martin', 'Prentice Hall', 2008, 3, 'Rak C-02', 3, 3, 'Prinsip penulisan kode yang mudah dibaca, modular, teruji, serta teknik refactoring untuk tim pengembang.'),
('BK-004-008', '978-1-119-68449-1', 'Web Application Security: Exploitation and Countermeasures', 'Andrew Hoffman', 'O Reilly Media', 2020, 4, 'Rak D-01', 2, 2, 'Pembahasan kerentanan OWASP seperti SQL Injection, XSS, CSRF, beserta teknik mitigasi pada aplikasi web.'),
('BK-006-009', '978-0-262-04630-5', 'Introduction to Algorithms (4th Edition)', 'Thomas H. Cormen dkk.', 'MIT Press', 2022, 5, 'Rak E-01', 3, 3, 'Buku rujukan struktur data, analisis kompleksitas waktu, pengurutan, graf, dan pemrograman dinamis.'),
('BK-658-010', '978-623-7131-55-2', 'Analisis dan Perancangan Sistem Informasi', 'Jogiyanto Hartono', 'Andi Offset', 2022, 6, 'Rak F-01', 4, 4, 'Konsep siklus hidup pengembangan sistem (SDLC), studi kelayakan, spesifikasi kebutuhan, dan evaluasi sistem.');
