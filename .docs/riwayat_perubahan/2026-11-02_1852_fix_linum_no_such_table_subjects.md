# Riwayat Perubahan: Penanganan Error "no such table: subjects" pada Dashboard Siswa Linum

**Tanggal:** 2026-11-02 18:52 WIB  
**Judul:** Integrasi Cross-Database ATTACH & TEMP VIEW untuk Master Data Mata Pelajaran dan Pengguna pada Modul Linum  
**Modul / Folder:** `linum/` & `linum/siswa/`  

---

## 1. Latar Belakang Masalah
Ketika siswa mengakses dashboard Literasi dan Numerasi di `http://localhost/warukulon/linum/siswa/dashboard.php`, sistem mengalami *Fatal error* dengan jejak stack trace:
```
Fatal error: Uncaught PDOException: SQLSTATE[HY000]: General error: 1 no such table: subjects in C:\xampp\htdocs\warukulon\linum\siswa\dashboard.php:10
Stack trace:
#0 C:\xampp\htdocs\warukulon\linum\siswa\dashboard.php(10): PDO->query('SELECT * FROM s...')
#1 {main} thrown in C:\xampp\htdocs\warukulon\linum\siswa\dashboard.php on line 10
```

---

## 2. Akar Masalah (*Root Cause*)
1. **Pemisahan Database dalam Arsitektur SaaS Multi-Tenant**:
   - Modul Literasi/Numerasi menggunakan database `linum.sqlite` (`$pdo`) untuk menyimpan data buku, catatan membaca, dan rangkuman (`summaries`).
   - Sementara itu, data master terpusat sekolah seperti Mata Pelajaran (`subjects`), Akun Pengguna (`users`), dan Kelas (`classes`) disimpan di `laporan.db` (`$laporanPdo`).
2. **Query Langsung ke `$pdo` Tanpa Relasi Lintas Database**:
   - Pada baris 10 `linum/siswa/dashboard.php`, kode memanggil:
     ```php
     $stmt = $pdo->query("SELECT * FROM subjects ORDER BY name");
     ```
   - Pada baris 14–18, kode juga melakukan relasi:
     ```php
     SELECT s.*, sub.name as subject_name FROM summaries s JOIN subjects sub ON s.subject_id = sub.id ...
     ```
   - Karena tabel `subjects` berada di `laporan.db` dan belum dikaitkan ke `$pdo`, mesin SQLite menghentikan proses dengan error *no such table: subjects*.
   - Hal yang sama berpotensi terjadi pada skrip lain seperti `view_summary.php` yang melakukan `JOIN subjects` sekaligus `JOIN users`.

---

## 3. Solusi & Perbaikan yang Diterapkan
1. **Penerapan SQLite Cross-Database `ATTACH` & `TEMP VIEW` di [`linum/config.php`](file:///c:/xampp/htdocs/warukulon/linum/config.php)**:
   - Mengaitkan database utama `laporan.db` ke koneksi `$pdo` secara in-process menggunakan perintah SQLite `ATTACH DATABASE`:
     ```php
     if (file_exists($laporanDbFile)) {
         $cleanLaporanPath = str_replace('\\', '/', realpath($laporanDbFile) ?: $laporanDbFile);
         $pdo->exec("ATTACH DATABASE '{$cleanLaporanPath}' AS laporan");

         // Sediakan TEMP VIEW agar query tabel subjects dan users berjalan transparan
         if ($laporanPdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='subjects'")->fetch()) {
             $pdo->exec("CREATE TEMP VIEW IF NOT EXISTS subjects AS SELECT * FROM laporan.subjects");
         }
         if ($laporanPdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")->fetch()) {
             $pdo->exec("CREATE TEMP VIEW IF NOT EXISTS users AS SELECT * FROM laporan.users");
         }
     }
     ```
   - **Keunggulan Arsitektur**: Single Source of Truth. Seluruh perubahan atau penambahan mata pelajaran dari Data Master otomatis tersinkronisasi secara real-time ke modul Linum tanpa perlu membuat duplikasi data fisik.
2. **Pengamanan Defensif & LEFT JOIN pada [`linum/siswa/dashboard.php`](file:///c:/xampp/htdocs/warukulon/linum/siswa/dashboard.php)**:
   - Membungkus pengambilan `$subjects` dan `$summaries` dalam blok `try...catch` agar tidak pernah memicu crash fatal.
   - Mengubah `JOIN subjects` menjadi `LEFT JOIN subjects` agar data rangkuman siswa tidak hilang jika terdapat catatan mata pelajaran yang dinonaktifkan.
   - Menyelaraskan CSS dengan standar `--radius-lg: 0.75rem;`.

---

## 4. Berkas yang Diubah

| Folder / Kelompok Modul | Berkas yang Diubah (Link Markdown `file://`) | Tindakan | Ringkasan Perubahan |
|---|---|---|---|
| `linum/` | [`config.php`](file:///c:/xampp/htdocs/warukulon/linum/config.php) | `[DIUBAH]` | Mengaitkan database `laporan.db` via `ATTACH DATABASE` dan membuat `TEMP VIEW` untuk `subjects` dan `users`. |
| `linum/siswa/` | [`dashboard.php`](file:///c:/xampp/htdocs/warukulon/linum/siswa/dashboard.php) | `[DIUBAH]` | Try-catch defensif untuk query mata pelajaran & rangkuman, `LEFT JOIN` relasi subjek, dan implementasi token `--radius-lg`. |
| `tests/` | [`test_linum_siswa_dashboard_render.php`](file:///c:/xampp/htdocs/warukulon/tests/test_linum_siswa_dashboard_render.php) | `[BARU]` | Test suite otomatis yang memverifikasi render dashboard siswa Linum di seluruh tenant (`school_001`, `school_002`, `school_003`). |

---

## 5. Hasil & Verifikasi

### Pengujian Test Suite Otomatis (`tests/test_linum_siswa_dashboard_render.php`)
```
=== TEST 1: Rendering linum/siswa/dashboard.php for school_001 ===
=== TEST 2: Rendering for school_002 ===
=== TEST 3: Rendering for school_003 ===

=== TEST RUN RESULT ===
STATUS: GREEN (PASS) - linum/siswa/dashboard.php renders cleanly with 0 errors across all tenants!
```

### Zero-Regression Verification
- `php tests/test_manage_db_render.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_linum_dashboard_render.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_review_toast_and_feedback.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_option_a_mapel_kelas.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_managedata_render.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_users_render.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_statistik_render.php` -> `STATUS: GREEN (PASS)`

