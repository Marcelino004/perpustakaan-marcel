-- Contoh template seed pengguna lokal (salin menjadi database/seed.local.sql)
-- PENTING: Jangan pernah mengunggah password produksi atau hash akun asli ke GitHub publik.
-- Buat hash bcrypt aman via terminal PHP:
--   php -r "echo password_hash('PASSWORD_KUAT_ANDA', PASSWORD_BCRYPT) . PHP_EOL;"

USE db_perpustakaan_marcel;

INSERT INTO users (kode_anggota, username, nama_lengkap, email, password_hash, role, status) VALUES
('ADM-001', 'admin_contoh', 'Administrator Perpustakaan', 'admin@example.local', 'GANTI_DENGAN_HASH_BCRYPT_PHP', 'admin', 'aktif'),
('ANG-2026-001', 'anggota_contoh', 'Anggota Perpustakaan', 'anggota@example.local', 'GANTI_DENGAN_HASH_BCRYPT_PHP', 'anggota', 'aktif');
