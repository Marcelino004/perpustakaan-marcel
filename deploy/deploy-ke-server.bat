@echo off
setlocal
title Deploy Pustaka ke https://igts.my.id/perpustakaan-marcel/
color 0A

set "PROJECT_DIR=%~dp0.."
set "CFG_FILE=%PROJECT_DIR%\config\server-deploy.local.bat"
if exist "%CFG_FILE%" call "%CFG_FILE%"
if "%SERVER_USER%"=="" set /p SERVER_USER="Username SSH Ubuntu Server: "
if "%SERVER_IP%"=="" set /p SERVER_IP="IP Tailscale/LAN Ubuntu Server: "

set "RESET_FLAG=%~1"
set "BUNDLE_FILE=%TEMP%\perpustakaan-marcel-bundle.tar.gz"

echo ============================================================================
echo   DEPLOY PRODUKSI PUSTAKA KE UBUNTU SERVER (%SERVER_USER%@%SERVER_IP%)
echo   Target URL : https://igts.my.id/perpustakaan-marcel/
echo   Database   : db_perpustakaan_marcel (terpisah dari database IGTS)
echo ============================================================================
echo.

if not exist "%PROJECT_DIR%\database\seed.local.sql" (
    echo [PERINGATAN] File database\seed.local.sql tidak ditemukan.
    echo              Hanya database\schema.sql yang akan disertakan.
)

echo [1/3] Mengemas berkas produksi (tanpa .git, PDF, DOCX, dan file sampah)...
if exist "%BUNDLE_FILE%" del /f /q "%BUNDLE_FILE%" >nul 2>&1

pushd "%PROJECT_DIR%"
if exist "database\seed.local.sql" (
    tar -czf "%BUNDLE_FILE%" ^
      --exclude="*.bak" --exclude="*.tmp" --exclude="Thumbs.db" --exclude=".DS_Store" ^
      --exclude="config/db.local.php" --exclude="config/server-deploy.local.bat" ^
      index.php login.php logout.php register.php ^
      admin api assets includes member config/database.php ^
      database/schema.sql database/seed.local.sql ^
      deploy/nginx-perpustakaan-marcel.conf deploy/deploy-ubuntu.sh
) else (
    tar -czf "%BUNDLE_FILE%" ^
      --exclude="*.bak" --exclude="*.tmp" --exclude="Thumbs.db" --exclude=".DS_Store" ^
      --exclude="config/db.local.php" --exclude="config/server-deploy.local.bat" ^
      index.php login.php logout.php register.php ^
      admin api assets includes member config/database.php ^
      database/schema.sql ^
      deploy/nginx-perpustakaan-marcel.conf deploy/deploy-ubuntu.sh
)
set "TAR_ERR=%errorlevel%"
popd

if not "%TAR_ERR%"=="0" (
    echo [GAGAL] Gagal membuat arsip deploy!
    if exist "%BUNDLE_FILE%" del /f /q "%BUNDLE_FILE%" >nul 2>&1
    pause
    exit /b 1
)

echo [2/3] Mengirim paket terkompresi ke Ubuntu Server via SCP...
echo       (Ketik kata sandi SSH Anda jika diminta)
scp "%BUNDLE_FILE%" %SERVER_USER%@%SERVER_IP%:/tmp/perpustakaan-marcel-bundle.tar.gz
set "SCP_ERR=%errorlevel%"
if exist "%BUNDLE_FILE%" del /f /q "%BUNDLE_FILE%" >nul 2>&1

if not "%SCP_ERR%"=="0" (
    echo [GAGAL] Pengiriman paket via SCP gagal. Periksa koneksi Tailscale/SSH.
    pause
    exit /b 1
)

echo.
echo [3/3] Mengekstrak paket, menyiapkan MariaDB ^& mengaktifkan Nginx...
echo       (Ketik kata sandi SSH dan sudo Anda jika diminta)
ssh -t %SERVER_USER%@%SERVER_IP% "rm -rf /tmp/perpustakaan-marcel-stage && mkdir -p /tmp/perpustakaan-marcel-stage && tar -xzf /tmp/perpustakaan-marcel-bundle.tar.gz -C /tmp/perpustakaan-marcel-stage && rm -f /tmp/perpustakaan-marcel-bundle.tar.gz && sed -i 's/\r$//' /tmp/perpustakaan-marcel-stage/deploy/deploy-ubuntu.sh && chmod +x /tmp/perpustakaan-marcel-stage/deploy/deploy-ubuntu.sh && sudo bash /tmp/perpustakaan-marcel-stage/deploy/deploy-ubuntu.sh /tmp/perpustakaan-marcel-stage %RESET_FLAG%"
if errorlevel 1 (
    echo [GAGAL] Terjadi kesalahan saat menjalankan deploy di server.
    pause
    exit /b 1
)

echo.
echo ============================================================================
echo   BERHASIL! Aplikasi aktif di: https://igts.my.id/perpustakaan-marcel/
echo ============================================================================
pause
