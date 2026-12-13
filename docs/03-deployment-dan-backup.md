# Panduan Deployment Server, Keamanan & Backup Database

## 1. Persiapan Server Produksi
- **Web Server:** Nginx atau Apache2 dengan PHP-FPM 8.2 / 8.3 / 8.4.
- **Database:** MySQL 8.0+ atau MariaDB 10.4+ (`utf8mb4_unicode_ci`).
- **Node.js:** 20+ (hanya saat build frontend `npm run build`).
- **SSL/TLS:** Wajib menggunakan HTTPS pada domain resmi instansi (mis. `https://sirup.bkkbanten.go.id`).

## 2. Langkah Deployment Backend (Laravel)
```bash
cd backend
cp .env.example .env
# Sesuaikan .env: APP_ENV=production, APP_DEBUG=false, APP_URL, FRONTEND_URL, DB_*
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan db:seed --class=RolePermissionSeeder --force
php artisan db:seed --class=ProcurementMasterSeeder --force
php artisan db:seed --class=AppSettingSeeder --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```
Pastikan hak akses folder `backend/storage` dan `backend/bootstrap/cache` writable oleh user web server (`www-data`).

## 3. Langkah Build Frontend (React + Vite)
```bash
cd frontend
cp .env.example .env.production
# Atur VITE_API_BASE_URL=https://api.domain-anda/api (atau /api jika satu origin reverse-proxy)
npm ci
npm run build
```
Arahkan web server ke folder `frontend/dist` dengan fallback SPA (`try_files $uri $uri/ /index.html;`) dan reverse proxy `/api` ke Laravel backend.

## 4. Hardening Keamanan Produksi
1. Pastikan `APP_DEBUG=false` di `backend/.env`.
2. Segera ubah password akun default hasil seeder (`superadmin`, `timkerja`, `ppk`, `kpa`) setelah instalasi awal.
3. Aktifkan HTTPS dan batasi `CORS_ALLOWED_ORIGINS` hanya pada domain frontend resmi.
4. Aktifkan firewall (hanya buka port 80/443; tutup port 3306 dari akses publik).

## 5. Backup & Restore Database MySQL

### Backup Harian (mysqldump)
```bash
mysqldump -h 127.0.0.1 -u root -p --single-transaction --routines --triggers sirup_bkk_banten_app > backup_sirup_$(date +%Y%m%d_%H%M%S).sql
```
Di Windows PowerShell:
```powershell
& "C:\Program Files\MySQL\MySQL Workbench 8.0 CE\mysqldump.exe" -h 127.0.0.1 -u root sirup_bkk_banten_app > "D:\backup_sirup_$(Get-Date -Format 'yyyyMMdd_HHmmss').sql"
```

### Restore Database
1. Buat database kosong (jika belum ada):
   ```sql
   CREATE DATABASE IF NOT EXISTS sirup_bkk_banten_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
2. Jalankan restore:
   ```powershell
   Get-Content "D:\backup_sirup_20270101_000000.sql" | & "C:\Program Files\MySQL\MySQL Workbench 8.0 CE\mysql.exe" -h 127.0.0.1 -u root sirup_bkk_banten_app
   ```
3. Bersihkan cache Laravel setelah restore:
   ```bash
   php artisan cache:clear
   php artisan permission:cache-reset
   ```
