# Riwayat Perubahan: Perbaikan Fatal Error pada Dashboard Admin Linum

**Tanggal:** 2026-11-02 18:35 WIB  
**Judul:** Penanganan Database Connection Failed (no such table: users & summaries) pada Dashboard Admin Linum  
**Modul / Folder:** `linum/` & `tests/`  

---

## 1. Latar Belakang Masalah
Ketika Admin mengakses halaman `http://localhost/warukulon/linum/admin/dashboard.php`, sistem langsung menghentikan proses (*die*) dan menampilkan pesan fatal:
```
Database Connection Failed: SQLSTATE[HY000]: General error: 1 no such table: users
```

---

## 2. Akar Masalah (*Root Cause*)
1. **Pemeriksaan Skema Tabel `users` pada Database yang Salah di `linum/config.php`**:
   - Pada baris 40–43 `linum/config.php`, terdapat kode migrasi otomatis:
     ```php
     $cols = $pdo->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_COLUMN, 1);
     if (!in_array('class', $cols)) {
         $pdo->exec("ALTER TABLE users ADD COLUMN class TEXT");
     }
     ```
   - Objek `$pdo` terhubung ke database Literasi/Numerasi tenant (`linum.sqlite`). Dalam arsitektur SaaS multi-tenant, tabel akun pengguna (`users`) disimpan di database `laporan.db` (`$laporanPdo`), bukan di `linum.sqlite`.
   - Karena tabel `users` tidak ada di `linum.sqlite`, `PRAGMA table_info(users)` mengembalikan array kosong. Kondisi `!in_array('class', [])` menghasilkan `true`, sehingga sistem mengeksekusi `ALTER TABLE users ADD COLUMN class TEXT` pada `$pdo`.
   - Hal ini memicu exception `SQLSTATE[HY000]: General error: 1 no such table: users` yang langsung ditangkap blok catch dan memicu `die()`.
2. **Ketiadaan Tabel `summaries` pada Tenant Database**:
   - Pada `linum/admin/dashboard.php` baris 42–44, sistem menghitung total rangkuman dengan query `SELECT user_id, COUNT(*) as count FROM summaries GROUP BY user_id`.
   - Pada `linum.sqlite` database tenant, tabel `summaries` belum dibuat saat inisialisasi awal tenant. Hal ini memicu error sekunder `SQLSTATE[HY000]: General error: 1 no such table: summaries`.

---

## 3. Solusi & Perbaikan yang Diterapkan
1. **Pengamanan Migrasi Skema di [`linum/config.php`](file:///c:/xampp/htdocs/warukulon/linum/config.php)**:
   - Mengecek terlebih dahulu apakah tabel `users` ada di `$pdo` via `sqlite_master` sebelum mencoba menjalankan `PRAGMA table_info(users)`.
   - Menambahkan auto-init tabel `summaries` pada `linum.sqlite` jika belum ada:
     ```sql
     CREATE TABLE IF NOT EXISTS summaries (
         id INTEGER PRIMARY KEY AUTOINCREMENT,
         user_id INTEGER NOT NULL,
         subject_id INTEGER,
         content TEXT NOT NULL,
         materi TEXT,
         rating INTEGER DEFAULT 0,
         notes TEXT,
         created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
         updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
     );
     ```
   - Mengamankan panggilan `session_start()` agar tidak memicu notice sesi ganda.
2. **Graceful Handling pada [`linum/admin/dashboard.php`](file:///c:/xampp/htdocs/warukulon/linum/admin/dashboard.php)**:
   - Membungkus query penghitungan jumlah rangkuman dalam blok `try...catch` dengan fallback ke `reading_records` atau array kosong jika tabel belum memiliki entri data.

---

## 4. Berkas yang Diubah

| Folder / Kelompok Modul | Berkas yang Diubah (Link Markdown `file://`) | Tindakan | Ringkasan Perubahan |
|---|---|---|---|
| `linum/` | [`config.php`](file:///c:/xampp/htdocs/warukulon/linum/config.php) | `[DIUBAH]` | Mengamankan alter tabel `users`, auto-create tabel `summaries`, dan guard `session_start()`. |
| `linum/admin/` | [`dashboard.php`](file:///c:/xampp/htdocs/warukulon/linum/admin/dashboard.php) | `[DIUBAH]` | Menambahkan graceful fallback try-catch untuk query rangkuman membaca siswa. |
| `tests/` | [`test_linum_dashboard_render.php`](file:///c:/xampp/htdocs/warukulon/tests/test_linum_dashboard_render.php) | `[BARU]` | Test suite otomatis yang memverifikasi render dashboard admin Linum di seluruh tenant (`school_001`, `school_002`, `school_003`). |

---

## 5. Hasil & Verifikasi

### Pengujian Test Suite Otomatis (`tests/test_linum_dashboard_render.php`)
```
=== TEST 1: Rendering linum/admin/dashboard.php for school_001 ===
=== TEST 2: Rendering for school_002 ===
=== TEST 3: Rendering for school_003 ===

=== TEST RUN RESULT ===
STATUS: GREEN (PASS) - Linum Admin Dashboard renders successfully across all tenants!
```

### Zero-Regression Verification:
- `php tests/test_review_toast_and_feedback.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_option_a_mapel_kelas.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_managedata_render.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_dashboard_render.php` -> `STATUS: 100% PASS`

