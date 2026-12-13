# Dokumentasi API — SIRUP BKK BANTEN

Base URL: `http://127.0.0.1:8000/api`  
Autentikasi: `Authorization: Bearer <sanctum_token>` + Header `X-Fiscal-Year-Id: <id>`

> **Catatan Keamanan:** Token Sanctum terikat pada `fiscal_year_id` saat login (`ability: fy:{id}`). Jika header `X-Fiscal-Year-Id` tidak sesuai dengan token atau pengguna tidak memiliki entri di `user_year_access`, server mengembalikan `403 Forbidden`.

---

## 1. Autentikasi & Sesi
| Method | Endpoint | Akses | Deskripsi |
|---|---|---|---|
| `GET` | `/auth/fiscal-years` | Publik | Daftar tahun anggaran aktif untuk dropdown login |
| `POST` | `/auth/login` | Publik (Throttle 5/mnt) | Login dengan `username`, `password`, `fiscal_year_id` |
| `POST` | `/auth/switch-year` | Auth + Active User | Beralih tahun anggaran secara resmi & menerbitkan token baru |
| `GET` | `/auth/me` | Auth + Fiscal Year | Profil user, role, permission, dan tahun anggaran aktif |
| `POST` | `/auth/logout` | Auth + Fiscal Year | Logout & cabut token |

## 2. Dashboard
| Method | Endpoint | Permission | Deskripsi |
|---|---|---|---|
| `GET` | `/dashboard` | `dashboard.view` | Statistik utama, grafik penyusunan RUP, dan antrean sesuai role |

## 3. Import RKA Excel (Superadmin)
| Method | Endpoint | Permission | Deskripsi |
|---|---|---|---|
| `GET` | `/rka-imports` | `rka.import` | Riwayat import RKA pada tahun anggaran aktif |
| `POST` | `/rka-imports/preview` | `rka.import` | Upload `.xlsx`/`.xls`, validasi 44 kolom, cek duplikat, simpan preview |
| `GET` | `/rka-imports/{id}` | `rka.import` | Detail hasil validasi per baris |
| `POST` | `/rka-imports/{id}/commit` | `rka.import` | Simpan data valid ke `rka_items` & `budget_accounts` (DB transaction) |
| `GET` | `/rka-imports/{id}/download` | `rka.import` | Download hasil validasi import dalam `.xlsx` |
| `POST` | `/rka-imports/{id}/rollback` | `rka.rollback` | Rollback import (ditolak jika sudah digunakan pada paket RUP) |

## 4. Data Anggaran RKA
| Method | Endpoint | Permission | Deskripsi |
|---|---|---|---|
| `GET` | `/budget-accounts` | `budget.view` | Tabel anggaran filterable/sortable + total pagu terfilter |
| `GET` | `/budget-accounts/{id}` | `budget.view` | Detail anggaran lengkap beserta `pok1`–`pok12` dan alokasi RUP |
| `GET` | `/budget-accounts/export` | `budget.export` | Export Excel data anggaran sesuai filter |
| `GET` | `/rka-items` | `rka.view` | Daftar mentah `rka_items` (termasuk baris header) |

## 5. Penyusunan Paket RUP & Persetujuan
| Method | Endpoint | Permission | Deskripsi |
|---|---|---|---|
| `GET` | `/rup/masters` | `rup.view` | Master jenis, metode, tipe swakelola, dan daftar PPK |
| `GET` | `/rup-packages/monitoring` | `rup.monitor` | Monitoring pagu RKA vs teralokasi vs sisa & % penyusunan |
| `GET` | `/rup-packages` | `rup.view` | Daftar paket RUP (otomatis terfilter kewenangan PPK/KPA) |
| `POST` | `/rup-packages` | `rup.create` | Buat paket RUP draft + alokasi pagu (transaksional `FOR UPDATE`) |
| `GET` | `/rup-packages/{id}` | `rup.view` | Detail paket, alokasi, riwayat revisi, dan timeline persetujuan |
| `PUT` | `/rup-packages/{id}` | `rup.update` | Edit paket (hanya status `draft`, `revision_ppk`, `revision_kpa`) |
| `DELETE` | `/rup-packages/{id}` | `rup.create` | Hapus draft & kembalikan pagu ke `budget_accounts` |
| `GET` | `/approvals/queue` | `rup.view` | Antrean pemeriksaan sesuai role |
| `GET` | `/approvals/history` | `rup.view` | Riwayat seluruh aksi persetujuan & revisi |
| `POST` | `/rup-packages/{id}/submit` | `rup.submit` | Tim Kerja mengajukan paket ke PPK |
| `POST` | `/rup-packages/{id}/approve-ppk` | `rup.approve_ppk` | PPK menyetujui & meneruskan ke KPA |
| `POST` | `/rup-packages/{id}/revise-ppk` | `rup.revise_ppk` | PPK mengembalikan paket ke Tim Kerja (catatan wajib) |
| `POST` | `/rup-packages/{id}/approve-kpa` | `rup.approve_kpa` | KPA menyetujui akhir -> status `ready_for_publication` |
| `POST` | `/rup-packages/{id}/revise-kpa` | `rup.revise_kpa` | KPA mengembalikan paket ke Tim Kerja (catatan wajib) |

## 6. Laporan & Integrasi SiRUP LKPP
| Method | Endpoint | Permission | Deskripsi |
|---|---|---|---|
| `GET` | `/reports/catalog` | `reports.view` | Daftar 12 jenis laporan |
| `GET` | `/reports/{type}` | `reports.view` | Generate data laporan JSON |
| `GET` | `/reports/{type}/export-excel` | `reports.export` | Export laporan ke `.xlsx` |
| `GET` | `/reports/{type}/export-pdf` | `reports.export` | Export laporan ke `.pdf` (A4 Landscape) |
| `GET` | `/sirup-lkpp` | `sirup_lkpp.manage` | Daftar paket `Siap Publikasi` & status staging LKPP |
| `GET` | `/sirup-lkpp/export` | `sirup_lkpp.manage` | Export batch Excel terpetakan SiRUP LKPP |
| `POST` | `/sirup-lkpp/{package}/revalidate` | `sirup_lkpp.manage` | Validasi ulang kelengkapan SiRUP |
| `POST` | `/sirup-lkpp/{publication}/mark-published` | `sirup_lkpp.manage` | Catat ID RUP LKPP pasca publikasi manual |

## 7. Administrasi Sistem (Superadmin)
| Method | Endpoint | Permission | Deskripsi |
|---|---|---|---|
| `GET/POST/PUT/DELETE` | `/users`, `/users/{id}/toggle-active` | `users.manage` | Manajemen akun pengguna |
| `GET/PUT` | `/roles`, `/roles/{id}/permissions` | `roles.manage` | Manajemen matriks role & permission |
| `GET/POST/PUT` | `/fiscal-years`, `/fiscal-years/{id}/users` | `fiscal_years.manage` | Manajemen tahun anggaran & akses pengguna |
| `GET/PUT` | `/settings` | `settings.manage` | Pengaturan identitas & aturan alokasi |
| `GET` | `/audit-logs` | `audit_logs.view` | Log audit aktivitas sistem |
