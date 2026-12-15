#!/usr/bin/env bash
# ==============================================================================
# DEPLOY PRODUKSI: SISTEM INFORMASI PERPUSTAKAAN (PUSTAKA)
# Alamat Publik : https://igts.my.id/perpustakaan-marcel/
# Webroot       : /var/www/perpustakaan-marcel
# Database Baru : db_perpustakaan_marcel (User khusus: pustaka_user)
# ==============================================================================

set -euo pipefail

STAGE_DIR="${1:-/tmp/perpustakaan-marcel-stage}"
RESET_DB="${2:-}"
WEB_ROOT="/var/www/perpustakaan-marcel"
DB_NAME="db_perpustakaan_marcel"
DB_USER="pustaka_user"
NGINX_APPS_DIR="/etc/nginx/igts-apps"
NGINX_SNIPPET="${NGINX_APPS_DIR}/perpustakaan-marcel.conf"
IGTS_SITE="/etc/nginx/sites-available/igts"

echo "============================================================"
echo " [1/4] Menyalin berkas produksi ke ${WEB_ROOT}"
echo "============================================================"
sudo mkdir -p "${WEB_ROOT}" "${WEB_ROOT}/config"

for item in index.php login.php logout.php register.php admin api assets includes member; do
    if [ -e "${STAGE_DIR}/${item}" ]; then
        sudo rm -rf "${WEB_ROOT:?}/${item}"
        sudo cp -r "${STAGE_DIR}/${item}" "${WEB_ROOT}/"
    fi
done

if [ -f "${STAGE_DIR}/config/database.php" ]; then
    sudo cp "${STAGE_DIR}/config/database.php" "${WEB_ROOT}/config/database.php"
fi

# Pastikan tidak ada berkas non-produksi atau SQL tertinggal di webroot
sudo rm -rf "${WEB_ROOT}/database" "${WEB_ROOT}/deploy" "${WEB_ROOT}/docs" "${WEB_ROOT}/.git"
sudo rm -f "${WEB_ROOT}/router.php"
sudo find "${WEB_ROOT}" -type f \( -iname '*.sql' -o -iname '*.sh' -o -iname '*.bat' -o -iname '*.md' -o -iname '*.bak' -o -iname '*.pdf' -o -iname '*.docx' \) -delete

echo "============================================================"
echo " [2/4] Menyiapkan Database Baru MariaDB (${DB_NAME})"
echo "============================================================"
sudo systemctl enable --now mariadb
sudo mysql -e "CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

if [ ! -f "${WEB_ROOT}/config/db.local.php" ]; then
    DB_GEN_PASS="$(openssl rand -hex 24)"
    sudo mysql -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_GEN_PASS}';"
    sudo mysql -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_GEN_PASS}';"
    sudo mysql -e "ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_GEN_PASS}';"
    sudo mysql -e "ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_GEN_PASS}';"
    sudo mysql -e "GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';"
    sudo mysql -e "GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';"
    sudo mysql -e "FLUSH PRIVILEGES;"

    sudo tee "${WEB_ROOT}/config/db.local.php" > /dev/null <<PHPDB
<?php
declare(strict_types=1);
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', '${DB_NAME}');
define('DB_USER', '${DB_USER}');
define('DB_PASS', '${DB_GEN_PASS}');
PHPDB
    echo "  -> Kredensial MariaDB acak dibuat di ${WEB_ROOT}/config/db.local.php (chmod 640)."
else
    echo "  -> ${WEB_ROOT}/config/db.local.php sudah ada; kredensial database dipertahankan."
fi

TABLE_COUNT=$(sudo mysql -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${DB_NAME}';")
if [ "${TABLE_COUNT}" -eq 0 ] || [ "${RESET_DB}" = "--reset-db" ]; then
    if [ -f "${STAGE_DIR}/database/schema.sql" ]; then
        sudo mysql < "${STAGE_DIR}/database/schema.sql"
        echo "  -> Skema database ${DB_NAME} berhasil diimpor."
    fi
    if [ -f "${STAGE_DIR}/database/seed.local.sql" ]; then
        sudo mysql < "${STAGE_DIR}/database/seed.local.sql"
        echo "  -> Data pengguna dan transaksi awal berhasil diimpor."
    fi
else
    echo "  -> Database ${DB_NAME} sudah memiliki ${TABLE_COUNT} tabel; data lama dipertahankan."
    echo "     (Gunakan argumen --reset-db jika ingin menginisialisasi ulang database.)"
fi

echo "============================================================"
echo " [3/4] Mengatur Hak Akses Berkas Produksi"
echo "============================================================"
sudo chown -R www-data:www-data "${WEB_ROOT}"
sudo find "${WEB_ROOT}" -type d -exec chmod 755 {} +
sudo find "${WEB_ROOT}" -type f -exec chmod 644 {} +
sudo chown root:www-data "${WEB_ROOT}/config" "${WEB_ROOT}/config/"*.php
sudo chmod 750 "${WEB_ROOT}/config"
sudo chmod 640 "${WEB_ROOT}/config/"*.php

echo "============================================================"
echo " [4/4] Mengaktifkan Routing Nginx /perpustakaan-marcel/"
echo "============================================================"
PHP_SOCK=$(ls /run/php/php*-fpm.sock | head -n 1)
if [ -z "${PHP_SOCK}" ]; then
    echo "[GAGAL] Socket PHP-FPM tidak ditemukan di /run/php/!"
    exit 1
fi

sudo mkdir -p "${NGINX_APPS_DIR}"
sudo cp "${STAGE_DIR}/deploy/nginx-perpustakaan-marcel.conf" "${NGINX_SNIPPET}"
sudo sed -i 's/\r$//' "${NGINX_SNIPPET}"
sudo sed -i "s|__PHP_SOCK__|${PHP_SOCK}|g" "${NGINX_SNIPPET}"
sudo chmod 644 "${NGINX_SNIPPET}"

if [ -f "${IGTS_SITE}" ]; then
    if ! grep -q "include /etc/nginx/igts-apps/\*.conf;" "${IGTS_SITE}"; then
        sudo cp "${IGTS_SITE}" "${IGTS_SITE}.bak.perpustakaan"
        sudo python3 - "${IGTS_SITE}" <<'PYEOF'
import sys
path = sys.argv[1]
with open(path, 'r', encoding='utf-8') as f:
    text = f.read()
inc_line = "    # Sub-aplikasi modular (termasuk /perpustakaan-marcel/)\n    include /etc/nginx/igts-apps/*.conf;\n\n"
markers = [
    "    # Static Assets Long-term Caching",
    "    location ~* \\.(webp|jpg|jpeg|png|gif|svg|ico|woff|woff2|ttf|eot)$ {",
    "    location / {",
]
inserted = False
for m in markers:
    idx = text.find(m)
    if idx != -1:
        text = text[:idx] + inc_line + text[idx:]
        inserted = True
        break
if not inserted:
    raise SystemExit("Tidak menemukan posisi include di nginx sites-available/igts")
with open(path, 'w', encoding='utf-8') as f:
    f.write(text)
PYEOF
    fi
fi

# Juga sinkronkan ke template IGTS di /var/www/igts/config/nginx-igts.conf bila ada
if [ -f "/var/www/igts/config/nginx-igts.conf" ] && ! grep -q "include /etc/nginx/igts-apps/\*.conf;" "/var/www/igts/config/nginx-igts.conf"; then
    sudo python3 - "/var/www/igts/config/nginx-igts.conf" <<'PYEOF'
import sys
path = sys.argv[1]
with open(path, 'r', encoding='utf-8') as f:
    text = f.read()
inc_line = "    # Sub-aplikasi modular (termasuk /perpustakaan-marcel/)\n    include /etc/nginx/igts-apps/*.conf;\n\n"
idx = text.find("    # Static Assets Long-term Caching")
if idx == -1:
    idx = text.find("    location / {")
if idx != -1:
    text = text[:idx] + inc_line + text[idx:]
    with open(path, 'w', encoding='utf-8') as f:
        f.write(text)
PYEOF
fi

if ! sudo nginx -t; then
    echo "[GAGAL] Validasi nginx -t gagal! Mengembalikan cadangan konfigurasi IGTS..."
    if [ -f "${IGTS_SITE}.bak.perpustakaan" ]; then
        sudo mv "${IGTS_SITE}.bak.perpustakaan" "${IGTS_SITE}"
    fi
    exit 1
fi

sudo rm -f "${IGTS_SITE}.bak.perpustakaan"
sudo systemctl reload nginx

# Bersihkan staging & file SQL sementara dari /tmp
rm -rf "${STAGE_DIR}"

echo "============================================================"
echo " DEPLOY SELESAI!"
echo " Live URL : https://igts.my.id/perpustakaan-marcel/"
echo " Database : ${DB_NAME} (MariaDB lokal, kredensial di db.local.php)"
echo "============================================================"
