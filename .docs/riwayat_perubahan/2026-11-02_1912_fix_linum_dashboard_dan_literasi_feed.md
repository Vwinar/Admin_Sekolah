# Riwayat Perubahan: Perbaikan Data Feed Rangkuman Linum Admin Dashboard & Literasi Numerasi

**Tanggal:** 2026-11-02 19:12 WIB  
**Judul:** Sinkronisasi Data Rangkuman Siswa ke Linum Admin Dashboard dan Literasi Numerasi serta Multi-Tenant Resolver Kelas Guru

---

## 1. Latar Belakang Masalah
1. **Rangkuman Siswa Tidak Muncul di Admin Dashboard & Literasi Numerasi**:
   - Siswa (Dirga, kelas Lima) telah membuat rangkuman pembelajaran di modul Linum (`saas_data/school_001/linum.sqlite`), namun saat admin atau guru membuka [dashboard.php](file:///c:/xampp/htdocs/warukulon/linum/admin/dashboard.php) dan [literasi_numerasi.php](file:///c:/xampp/htdocs/warukulon/linum/admin/literasi_numerasi.php), tidak ada feed aktivitas rangkuman maupun indikator rangkuman siswa yang terlihat.
2. **Lockout Guru Non-Wali Kelas (`AND 1=0`)**:
   - Fungsi `getGuruClass($userId)` pada [functions.php](file:///c:/xampp/htdocs/warukulon/linum/functions.php) masih memiliki hardcoded path ke `../laporan_harian/database/laporan.db` yang tidak valid pada arsitektur multi-tenant SaaS (`saas_data/<school_id>/laporan.db`).
   - Ketika `getGuruClass` mengembalikan `null` (misal untuk guru bidang studi seperti Guru PAI/PJOK atau guru tanpa kelas binaan), script mengeksekusi `$sqlUsers .= " AND 1=0"`, yang mengosongkan seluruh daftar siswa dengan pesan *"Belum ada siswa terdaftar"*.
3. **Absennya Tabel Feed Rangkuman Terbaru**:
   - Pada `dashboard.php`, tampilan sebelumnya hanya menyajikan grid foto profil siswa tanpa tabel rangkuman terbaru yang merinci mata pelajaran, materi, cuplikan ringkasan, dan tanggal pengiriman rangkuman.

---

## 2. Berkas yang Diubah
| No | Berkas | Status | Ringkasan Perubahan |
|---|---|---|---|
| 1 | [linum/functions.php](file:///c:/xampp/htdocs/warukulon/linum/functions.php) | `[DIUBAH]` | Mendukung multi-tenant resolver kelas guru melalui `$_SESSION['assigned_class']`, global `$laporanPdo`, dan resolusi path `saas_data/<school_id>/laporan.db`. |
| 2 | [linum/admin/dashboard.php](file:///c:/xampp/htdocs/warukulon/linum/admin/dashboard.php) | `[DIUBAH]` | Menghapus penguncian `AND 1=0` bagi guru tanpa kelas; menambahkan query feed rangkuman terbaru lintas database; menambahkan card tabel **"Aktivitas Rangkuman Pembelajaran Terbaru"** dengan badge materi, mata pelajaran, dan waktu; mempercantik card profil siswa dengan badge kelas dan desain berstandar token `--radius-lg: 0.75rem`. |
| 3 | [linum/admin/literasi_numerasi.php](file:///c:/xampp/htdocs/warukulon/linum/admin/literasi_numerasi.php) | `[DIUBAH]` | Menghapus penguncian `AND 1=0` untuk filter kelas guru; menambahkan agregasi hitungan `summary_count` dan `reading_count` per siswa; meredesain kartu siswa dengan badge jumlah rangkuman & buku dibaca serta tombol aksi *"Buka Catatan Siswa"*. |
| 4 | [tests/test_linum_dashboard_and_literasi_feed.php](file:///c:/xampp/htdocs/warukulon/tests/test_linum_dashboard_and_literasi_feed.php) | `[BARU]` | Automated regression test suite untuk mereproduksi skenario awal (RED) dan memverifikasi perbaikan (GREEN) untuk admin dan guru mata pelajaran. |

---

## 3. Hasil & Verifikasi

### A. Fast Syntax Sanity Check
```bash
php -l linum/functions.php; php -l linum/admin/dashboard.php; php -l linum/admin/literasi_numerasi.php
```
Hasil:
- `No syntax errors detected in linum/functions.php`
- `No syntax errors detected in linum/admin/dashboard.php`
- `No syntax errors detected in linum/admin/literasi_numerasi.php`

### B. Verifikasi Test Suite Khusus
```bash
php tests/test_linum_dashboard_and_literasi_feed.php
```
Hasil:
```text
=== TEST 1: Admin viewing dashboard.php (Must show Dirga's summary and table feed) ===
=== TEST 2: Guru Mata Pelajaran viewing dashboard.php (Should not be blocked by 1=0) ===
=== TEST 3: Admin viewing literasi_numerasi.php (Should show student summary indicators) ===

=== TEST RUN RESULT ===
STATUS: GREEN (PASS) - dashboard.php and literasi_numerasi.php display data accurately!
```

### C. Zero-Regression Test Suite
Seluruh 9 modul uji coba regresi lolos 100%:
1. `tests/test_manage_books_render.php` -> PASS
2. `tests/test_linum_siswa_dashboard_render.php` -> PASS
3. `tests/test_manage_db_render.php` -> PASS
4. `tests/test_linum_dashboard_render.php` -> PASS
5. `tests/test_review_toast_and_feedback.php` -> PASS
6. `tests/test_option_a_mapel_kelas.php` -> PASS
7. `tests/test_managedata_render.php` -> PASS
8. `tests/test_users_render.php` -> PASS
9. `tests/test_statistik_render.php` -> PASS

