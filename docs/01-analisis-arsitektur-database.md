# Tahap 1: Analisis Kebutuhan, Pemeriksaan Excel RKA, Arsitektur, dan Desain Database
**Aplikasi:** SIRUP BKK BANTEN (Sistem Informasi Penyusunan Rencana Umum Pengadaan)  
**Instansi:** Balai Kekarantinaan Kesehatan Kelas I Banten  

---

## 1. Hasil Pemeriksaan Lingkungan Pengembangan

| Komponen | Hasil Pemeriksaan | Lokasi / Versi |
|---|---|---|
| PHP | Tersedia (CLI) | `C:\Users\ahmad\.config\herd-lite\bin\php.exe` — PHP 8.4.0 |
| Composer | Tersedia | `C:\Users\ahmad\.config\herd-lite\bin\composer.bat` — Composer 2.8.9 |
| Node.js & npm | Tersedia | Node v24.4.0, npm 11.4.2 |
| Database Server | Tersedia & berjalan di `127.0.0.1:3306` | MariaDB `10.4.32-MariaDB` |
| MySQL Client | Tersedia | `C:\Program Files\MySQL\MySQL Workbench 8.0 CE\mysql.exe` (8.0.34) |
| Ekstensi PHP | Lengkap | `bcmath`, `fileinfo`, `gd`, `mbstring`, `pdo_mysql`, `xml`, `zip`, `zlib` |
| Catatan DB Eksisting | Ditemukan database `sirup_bkk_banten` | 12 tabel eksisting (1 user, 1 fiscal_year, 0 data RKA/RUP) |

---

## 2. Hasil Analisis File Excel `data_mentah_2027.xlsx`

Pemeriksaan langsung dilakukan terhadap file `d:\SIRUP\data_mentah_2027.xlsx`:

- **Nama Worksheet:** `m_item02405004159502`
- **Jumlah Baris:** 317 baris (1 baris header + 316 baris data)
- **Jumlah Kolom:** 44 kolom (`thang` s.d. `pok12`)
- **Tahun Anggaran (`thang`):** `2027` (seluruh 316 baris)
- **Kode Satker (`kdsatker`):** `415950` (Balai Kekarantinaan Kesehatan Kelas I Banten)
- **Kode K/L & Eselon:** `kdkl = 24` (Kemenkes), `kdes = 5`
- **Total Nilai `jmlang`:** **Rp 14.026.713.000**

### 2.1 Klasifikasi Baris Data (Temuan Kritis)
1. **44 Baris Sub-Header / Grouping (`header6 = '1'`):**
   - Memiliki `jmlang = 0`, `totvol = 0`, `hrgsat = 0`, `satuan = ''`.
   - Berfungsi sebagai judul sub-kegiatan/kelompok di dalam suatu `kdakun` (contoh: `RAPAT KOORDINASI DAN SOSIALISASI KEKARANTINAAN KEPADA LP/LS`).
   - Harus tetap disimpan di tabel `rka_items` dengan penanda `is_header = true` untuk menjaga keutuhan struktur RKA, namun **tidak** dijadikan sumber dana yang dapat dialokasikan di `budget_accounts`.
2. **272 Baris Item Belanja Riil (`header6 = ''`):**
   - Seluruhnya memiliki `jmlang > 0` dan `satuan` terisi.
   - Total penjumlahan `jmlang` dari 272 baris ini tepat **Rp 14.026.713.000**.
   - Setiap baris dipetakan 1-ke-1 ke `budget_accounts` sebagai sumber anggaran yang sah untuk penyusunan paket RUP.

### 2.2 Konsistensi Numerik & Struktur Kode
- **Rencana Penarikan Bulanan (`pok1`–`pok12`):** Pada seluruh 316 baris, `SUM(pok1..pok12) == jmlang` (0 ketidaksesuaian).
- **Volume × Harga Satuan vs `jmlang`:** Ditemukan 3 baris dengan selisih pembulatan RKAKL (baris 17, 193, dan 274). Karena itu, `jmlang` wajib digunakan sebagai nilai pagu resmi, bukan dihitung ulang dari `totvol * hrgsat`.
- **Unik Composite Key:** Kombinasi `(thang, kdsatker, kdprog, kdkeg, kdkro, kdro, kdkomponen, kdsubkomponen, kdakun, kdsd, kditem)` unik untuk seluruh 316 baris.
- **Catatan Spasi:** Kolom `kdsubkomponen` memiliki spasi awal (mis. `' A'`), sehingga sistem menyimpan nilai asli di `rka_items` dan melakukan trim terkontrol saat pencocokan/filtering.
- **Distribusi Program:** `DZ` (218 baris, Rp 2.867.154.000) dan `WA` (98 baris, Rp 11.159.559.000).
- **Distribusi Sumber Dana (`kdsd`):** `D` / Rupiah Murni (244 baris, Rp 3.689.392.000) dan `A` / PNBP (72 baris, Rp 10.337.321.000).

### 2.3 Daftar 44 Kolom Asli Excel
`thang`, `kdsatker`, `kdkl`, `kdes`, `kdprog`, `kdkeg`, `kdkro`, `kdro`, `kdkomponen`, `kdsubkomponen`, `kdakun`, `kdsd`, `header1`, `header2`, `header3`, `header4`, `header5`, `header6`, `kditem`, `rincian`, `vol1`, `sat1`, `vol2`, `sat2`, `vol3`, `sat3`, `vol4`, `sat4`, `totvol`, `satuan`, `hrgsat`, `jmlang`, `pok1`, `pok2`, `pok3`, `pok4`, `pok5`, `pok6`, `pok7`, `pok8`, `pok9`, `pok10`, `pok11`, `pok12`.

---

## 3. Arsitektur Aplikasi

### 3.1 Stack Teknologi
- **Backend:** Laravel 11 / 12 REST API (PHP 8.4), Laravel Sanctum (Bearer Token + SPA/API auth), Spatie Laravel Permission (RBAC), Maatwebsite Laravel Excel 3.1 (`phpoffice/phpspreadsheet`), Barryvdh DomPDF (export PDF laporan).
- **Frontend:** React 18/19 + Vite, React Router DOM, Axios (interceptor token + header `X-Fiscal-Year-Id`), Tailwind CSS, Lucide React (ikon), Recharts / Chart SVG responsif untuk visualisasi dashboard.
- **Database:** MySQL / MariaDB (`InnoDB`, `utf8mb4_unicode_ci`).

### 3.2 Lapisan Arsitektur Backend
```
Routes (routes/api.php)
  └── Middleware (auth:sanctum, fiscal.year, role/permission, throttle)
        └── FormRequest Validation
              └── Thin Controller
                    └── Service Layer (ImportRkaService, RupAllocationService, ApprovalWorkflowService, ReportService, SirupLkppService, AuditLogService)
                          └── Eloquent Models + DB Transactions (SELECT ... FOR UPDATE)
```

### 3.3 Isolasi Tahun Anggaran (Multi-Year Isolation)
- Setiap pengguna memiliki daftar tahun anggaran yang diizinkan di tabel `user_year_access`.
- Saat login (`POST /api/auth/login`), pengguna wajib mengirim `username`, `password`, dan `fiscal_year_id`.
- Backend memvalidasi kredensial, status aktif akun (`is_active`), status aktif tahun anggaran, serta kepemilikan akses pada `user_year_access`.
- Token Sanctum menyimpan metadata/kemampuan atau terikat pada sesi login tahun anggaran, dan middleware `EnsureFiscalYearAccess` memverifikasi setiap request API terhadap `fiscal_year_id` yang dipilih (baik dari token/session maupun header `X-Fiscal-Year-Id`) serta menerapkan query scope agar data lintas tahun tidak pernah bocor.

---

## 4. Desain Database (22 Tabel MySQL)

1. `users` — akun pengguna (`id`, `name`, `username` unique, `email` unique, `nip`, `jabatan`, `password`, `is_active`, `last_login_at`, timestamps, softDeletes).
2. `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` — tabel standar Spatie Laravel Permission.
3. `fiscal_years` — master tahun anggaran (`id`, `year` unique, `name`, `is_active`, `is_default`, `description`, timestamps).
4. `user_year_access` — relasi many-to-many akses user ke tahun anggaran (`id`, `user_id`, `fiscal_year_id`, `granted_by`, unique(`user_id`, `fiscal_year_id`)).
5. `rka_imports` — header riwayat import Excel (`id`, `fiscal_year_id`, `user_id`, `filename`, `stored_path`, `sheet_name`, `file_size`, `file_hash`, `total_rows`, `valid_rows`, `invalid_rows`, `duplicate_rows`, `total_amount`, `status` [`preview`, `completed`, `failed`, `rolled_back`], `validation_summary` JSON, `rolled_back_at`, `rolled_back_by`, timestamps).
6. `rka_import_details` — log baris per proses import (`id`, `rka_import_id`, `row_number`, `row_hash`, `status` [`valid`, `invalid`, `duplicate`], `error_messages` JSON, `raw_data` JSON, timestamps).
7. `rka_items` — data mentah RKA mempertahankan **44 kolom asli** + metadata (`id`, `fiscal_year_id`, `rka_import_id`, `row_number`, `is_header`, `row_hash`, seluruh 44 kolom `thang`..`pok12`, timestamps, softDeletes).
8. `budget_accounts` — sumber anggaran aktif untuk alokasi RUP (`id`, `fiscal_year_id`, `rka_item_id` unique, `account_code`, `program_code`, `activity_code`, `kro_code`, `ro_code`, `component_code`, `subcomponent_code`, `item_code`, `source_of_fund_code`, `description`, `volume`, `unit`, `unit_price`, `pagu_amount`, `allocated_amount`, `remaining_amount`, `is_active`, timestamps, softDeletes).
9. `procurement_types` — master jenis pengadaan (Barang, Pekerjaan Konstruksi, Jasa Konsultansi, Jasa Lainnya).
10. `procurement_methods` — master metode pemilihan sesuai aturan Perpres Pengadaan (E-Purchasing, Pengadaan Langsung, Penunjukan Langsung, Tender, Tender Cepat, Seleksi, Dikecualikan/Swakelola) beserta relasi/aturan kompatibilitas jenis & cara pengadaan.
11. `self_managed_types` — tipe swakelola (Tipe I, II, III, IV).
12. `rup_packages` — master paket RUP (`id`, `fiscal_year_id`, `package_code` unique per year, `name`, `program_code`, `activity_code`, `kro_code`, `ro_code`, `component_code`, `subcomponent_code`, `account_code`, `source_of_fund`, `procurement_way` [`penyedia`, `swakelola`], `procurement_type_id`, `procurement_method_id`, `self_managed_type_id`, `total_pagu`, `volume`, `unit`, `specification`, `location`, `selection_schedule`, `execution_schedule`, `ppk_user_id`, `created_by`, `status` [`draft`, `submitted_to_ppk`, `revision_ppk`, `approved_ppk`, `submitted_to_kpa`, `revision_kpa`, `approved_kpa`, `ready_for_publication`], `notes`, `submitted_at`, `approved_ppk_at`, `approved_kpa_at`, timestamps, softDeletes).
13. `rup_package_budgets` — tabel pivot alokasi anggaran paket RUP (`id`, `rup_package_id`, `budget_account_id`, `fiscal_year_id`, `allocated_amount`, `notes`, timestamps).
14. `rup_approvals` — jejak persetujuan & pengembalian revisi (`id`, `rup_package_id`, `fiscal_year_id`, `user_id`, `role_name`, `action` [`submit`, `approve`, `reject_revision`, `resubmit`], `from_status`, `to_status`, `notes`, `acted_at`, timestamps).
15. `rup_histories` — snapshot riwayat perubahan/revisi paket RUP (`id`, `rup_package_id`, `fiscal_year_id`, `user_id`, `version`, `change_type`, `snapshot_before` JSON, `snapshot_after` JSON, `notes`, timestamps).
16. `activity_logs` — audit trail seluruh aktivitas sistem (`id`, `fiscal_year_id`, `user_id`, `action`, `module`, `subject_type`, `subject_id`, `description`, `properties` JSON, `ip_address`, `user_agent`, timestamps).
17. `attachments` — lampiran pendukung paket/import/publikasi (`id`, `fiscal_year_id`, `attachable_type`, `attachable_id`, `uploaded_by`, `original_name`, `stored_path`, `mime_type`, `file_size`, timestamps).
18. `rup_publications` — modul kesiapan integrasi & publikasi SiRUP LKPP (`id`, `rup_package_id`, `fiscal_year_id`, `batch_code`, `lkpp_rup_id`, `integration_status` [`not_synced`, `ready_to_export`, `exported`, `published_manual`, `sync_failed`], `mapped_payload` JSON, `validation_errors` JSON, `is_complete`, `exported_by`, `exported_at`, `published_at`, `sync_notes`, timestamps).

---

## 5. Workflow Status & Transisi Paket RUP

```
[Draft] ──(Tim Kerja: Submit)──> [Diajukan ke PPK]
   ▲                                    │
   │                    ┌───────────────┴───────────────┐
   │             (PPK: Revisi)                   (PPK: Setujui)
   ▼                    │                               │
[Revisi PPK] <──────────┘                               ▼
   │                                            [Disetujui PPK]
   └──(Tim Kerja: Edit & Ajukan Ulang)──>               │
                                          (Sistem/PPK: Teruskan ke KPA)
                                                        ▼
[Revisi KPA] <────(KPA: Revisi)────────────── [Diajukan ke KPA]
   │                                                    │
   └──(Tim Kerja: Edit & Ajukan Ulang)           (KPA: Setujui)
                                                        ▼
                                                [Disetujui KPA]
                                                        │
                                                        ▼
                                                [Siap Publikasi]
```
*(Catatan: Tidak ada role yang diizinkan melompati tahapan. Setelah KPA menyetujui, status menjadi `ready_for_publication` ("Siap Publikasi"), sedangkan publikasi resmi ke SiRUP LKPP dicatat terpisah pada tabel `rup_publications`.)*
