# Riwayat Perubahan: Perbaikan Error no such table: users pada Manajemen Database Linum

**Tanggal:** 2026-11-02 18:45 WIB  
**Judul:** Penanganan Error "no such table: users" dan Undefined Variable $total_students/$total_admins pada Manajemen Database Linum  
**Modul / Folder:** `linum/admin/` & `tests/`  

---

## 1. Latar Belakang Masalah
Ketika Admin membuka menu Manajemen Database di `http://localhost/warukulon/linum/admin/manage_db.php`, muncul pesan galat merah:
```
Error fetching statistics: SQLSTATE[HY000]: General error: 1 no such table: users
```
Disertai peringatan PHP pada kartu statistik:
```
Warning: Undefined variable $total_students in C:\xampp\htdocs\warukulon\linum\admin\manage_db.php on line 372
Warning: Undefined variable $total_admins in C:\xampp\htdocs\warukulon\linum\admin\manage_db.php on line 383
```

---

## 2. Akar Masalah (*Root Cause*)
1. **Query Tabel Pengguna ke Database yang Keliru**:
   - Pada baris 104–110 `linum/admin/manage_db.php`, query penghitungan jumlah siswa dan admin memanggil `$pdo`:
     ```php
     $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'siswa'");
     $total_students = $stmt->fetchColumn();
     $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'");
     $total_admins = $stmt->fetchColumn();
     ```
   - Objek `$pdo` terhubung ke database `linum.sqlite` yang khusus menyimpan data Literasi/Numerasi (`books`, `summaries`, dll). Dalam arsitektur multi-tenant aplikasi ini, seluruh data otentikasi dan akun pengguna (`users`) disimpan secara terpusat di `laporan.db` (`$laporanPdo`).
   - Akibatnya, query melempar eksepsi `SQLSTATE[HY000]: General error: 1 no such table: users` yang ditangkap blok `catch` dan mengisi `$error_message`.
2. **Ketiadaan Inisialisasi Variabel Statistik Awal**:
   - Karena eksekusi terhenti di baris 105 saat melempar eksepsi, variabel `$total_students`, `$total_admins`, `$upload_size`, dan `$books_size` belum sempat terdefinisi.
   - Saat template HTML dirender, baris 372 dan 383 memicu PHP Notice `Warning: Undefined variable`.
3. **Potensi Error Sekunder pada Tindakan Maintenance Database**:
   - Pada aksi `truncate_users`, query penghapusan mengeksekusi `DELETE FROM users WHERE role != 'admin'` pada `$pdo`.
   - Pada aksi `clean_uploads`, query memeriksa kolom `photo` dari `users` pada `$pdo`, dan kolom `pdf_path` pada tabel `books` (padahal skema riil menggunakan `pdf_file` dan `profile_photo`).

---

## 3. Solusi & Perbaikan yang Diterapkan
1. **Pemisahan Database Resolver pada [`linum/admin/manage_db.php`](file:///c:/xampp/htdocs/warukulon/linum/admin/manage_db.php)**:
   - Mengarahkan query statistik pengguna (`role = 'siswa'` dan `role = 'admin'`) ke database akun pengguna (`$laporanPdo` dengan fallback aman ke `$pdo`).
   - Memastikan pengecekan keberadaan tabel `users`, `summaries`, dan `books` via `sqlite_master` sebelum menjalankan query agregasi.
2. **Inisialisasi Nilai Default Statistik**:
   - Mendefinisikan nilai awal `$total_summaries = 0; $total_books = 0; $total_students = 0; $total_admins = 0; $upload_size = 0; $books_size = 0;` sebelum blok `try...catch` dieksekusi, sehingga kartu statistik tidak akan pernah memunculkan *undefined variable warning*.
3. **Pengamanan Aksi Maintenance (`truncate_users` & `clean_uploads`)**:
   - Memperbaiki `truncate_users` agar hanya menargetkan akun siswa (`role = 'siswa'`) pada `$laporanPdo`, melindungi akun admin dan guru agar tidak terhapus secara tidak sengaja.
   - Memperbaiki `clean_uploads` agar mendeteksi nama kolom foto (`profile_photo` atau `photo`) dan nama kolom PDF buku (`pdf_file` atau `pdf_path`) secara adaptif.
4. **Penerapan Standar Desain `--radius-lg: 0.75rem;`**:
   - Mengubah properti CSS kartu (`.card`), peringatan (`.alert`), dan modal dialog (`.modal-content`) menggunakan variabel `--radius-lg: 0.75rem` (12px).

---

## 4. Berkas yang Diubah

| Folder / Kelompok Modul | Berkas yang Diubah (Link Markdown `file://`) | Tindakan | Ringkasan Perubahan |
|---|---|---|---|
| `linum/admin/` | [`manage_db.php`](file:///c:/xampp/htdocs/warukulon/linum/admin/manage_db.php) | `[DIUBAH]` | Mengarahkan query user ke `$laporanPdo`, inisialisasi default variabel statistik, mengamankan aksi truncate/clean, dan menerapkan `--radius-lg`. |
| `tests/` | [`test_manage_db_render.php`](file:///c:/xampp/htdocs/warukulon/tests/test_manage_db_render.php) | `[BARU]` | Test suite otomatis yang mereproduksi bug (RED) dan memverifikasi kelulusan perbaikan (GREEN) lintas semua tenant. |

---

## 5. Hasil & Verifikasi

### Siklus Uji Sebelum dan Sesudah Perbaikan (The Before & After Loop):
- **Sebelum Perbaikan (Baseline Status RED):**
  ```
  === TEST RUN RESULT ===
  STATUS: RED (FAIL)
  Found 5 issue(s):
   [1] school_001: Error fetching statistics (no such table: users)!
   [2] school_001: Warning undefined variable $total_students!
   [3] school_001: Warning undefined variable $total_admins!
   [4] school_002: Error fetching statistics or undefined variable!
   [5] school_003: Error fetching statistics or undefined variable!
  ```
- **Pengecekan Sintaks Cepat (`Fast Syntax Sanity Check`):**
  ```
  No syntax errors detected in linum/admin/manage_db.php
  ```
- **Sesudah Perbaikan (Post-Fix Verification Status GREEN):**
  ```
  === TEST 1: Rendering linum/admin/manage_db.php for school_001 ===
  === TEST 2: Rendering for school_002 ===
  === TEST 3: Rendering for school_003 ===

  === TEST RUN RESULT ===
  STATUS: GREEN (PASS) - manage_db.php renders cleanly with 0 errors across all tenants!
  ```

### Verifikasi Zero-Regression Test Suite:
- `php tests/test_linum_dashboard_render.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_review_toast_and_feedback.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_option_a_mapel_kelas.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_managedata_render.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_users_render.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_statistik_render.php` -> `STATUS: GREEN (PASS)`

