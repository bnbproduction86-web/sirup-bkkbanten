# SIRUP BKK BANTEN
**Sistem Informasi Penyusunan Rencana Umum Pengadaan**  
**Balai Kekarantinaan Kesehatan Kelas I Banten**

Aplikasi full-stack untuk pengelolaan RKA-K/L dari file Excel, penyusunan paket pengadaan RUP dengan kontrol pagu otomatis, workflow persetujuan berjenjang (Tim Kerja → PPK → KPA), pelaporan (Excel & PDF), serta kesiapan integrasi publikasi SiRUP LKPP.

---

## Teknologi yang Digunakan
- **Backend:** Laravel 11 (PHP 8.4), Laravel Sanctum, Spatie Laravel Permission, Maatwebsite Laravel Excel, Barryvdh Laravel DomPDF
- **Frontend:** React 19, Vite 6, React Router DOM, Axios, Tailwind CSS v4, Lucide Icons
- **Database:** MySQL / MariaDB (`InnoDB`, `utf8mb4_unicode_ci`)

## Struktur Proyek
```
SIRUP/
├── backend/                 # Laravel REST API
│   ├── app/
│   ├── config/
│   ├── database/
│   ├── resources/views/     # Template PDF laporan
│   ├── routes/api.php
│   └── tests/Feature/
├── frontend/                # ReactJS + Vite + Tailwind CSS
│   └── src/
│       ├── components/
│       ├── contexts/
│       ├── layouts/
│       ├── pages/
│       ├── services/
│       └── utils/
├── docs/
│   ├── 01-analisis-arsitektur-database.md
│   ├── 02-dokumentasi-api.md
│   └── 03-deployment-dan-backup.md
├── data_mentah_2027.xlsx    # Data RKA referensi TA 2027 (316 baris, Rp14.026.713.000)
└── README.md
```

---

## Panduan Instalasi Lengkap (Lokal)

### 1. Prasyarat
- PHP >= 8.2 (ekstensi: `pdo_mysql`, `mbstring`, `xml`, `zip`, `gd`, `bcmath`, `fileinfo`)
- Composer >= 2.6
- Node.js >= 20 & npm
- MySQL 8.0+ atau MariaDB 10.4+

### 2. Buat Database MySQL
```sql
CREATE DATABASE IF NOT EXISTS sirup_bkk_banten_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS sirup_bkk_banten_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 3. Setup Backend Laravel
```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
```
Pastikan konfigurasi database di `backend/.env` sesuai dengan MySQL lokal Anda (`DB_DATABASE=sirup_bkk_banten_app`), lalu jalankan migrasi dan seeder:
```bash
php artisan migrate
php artisan db:seed
```

### 4. Setup Frontend ReactJS
```bash
cd frontend
cp .env.example .env
npm install
```

### 5. Menjalankan Aplikasi
Buka dua terminal:

**Terminal 1 (Backend API):**
```bash
cd backend
php artisan serve --host=127.0.0.1 --port=8000
```

**Terminal 2 (Frontend Vite):**
```bash
cd frontend
npm run dev
```
Akses aplikasi melalui browser di `http://localhost:5173`.

---

## Akun Bawaan Hasil Seeder
Seluruh akun awal memiliki akses ke **TA 2026** dan **TA 2027** (default):

| Role | Username | Password | Kewenangan |
|---|---|---|---|
| **Superadmin** | `superadmin` | `Password123!` | Akses penuh, Import RKA, Manajemen User/Role/TA, Audit Log |
| **Tim Kerja** | `timkerja` | `Password123!` | Lihat RKA, Susun & Edit Draft Paket RUP, Ajukan ke PPK |
| **PPK** | `ppk` | `Password123!` | Periksa paket kewenangannya, Setujui / Kembalikan Revisi |
| **KPA** | `kpa` | `Password123!` | Pemeriksaan akhir, Setujui Siap Publikasi, Laporan & SiRUP LKPP |

> **Penting:** Segera ubah password bawaan sebelum digunakan di lingkungan produksi.

---

## Menjalankan Pengujian Otomatis
```bash
cd backend
php artisan test
```
Pengujian mencakup login berhasil/gagal, isolasi tahun anggaran, pembatasan role, import nyata `data_mentah_2027.xlsx` (316 baris / Rp14.026.713.000), validasi header & duplikat, kontrol alokasi pagu RUP, persetujuan/revisi PPK & KPA, audit trail, dan export laporan Excel/PDF.
