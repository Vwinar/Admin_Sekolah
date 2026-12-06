# Riwayat Perubahan: Perbaikan Error Upload Buku & Redesain Layout Manajemen Buku Linum

**Tanggal:** 2026-11-02 19:05 WIB  
**Judul:** Penanganan Error "table books has no column named publisher", Eliminasi Banner Pexels Raksasa, dan Redesain Layout Dua Kolom Modern pada Manajemen Buku Linum  
**Modul / Folder:** `linum/admin/` & `linum/`  

---

## 1. Latar Belakang Masalah
Ketika Admin mengunggah buku atau berkas PDF di `http://localhost/warukulon/linum/admin/manage_books.php`, sistem memunculkan galat database:
```
Database error: SQLSTATE[HY000]: General error: 1 table books has no column named publisher
```
Selain itu, terdapat keluhan pengguna mengenai aspek visual:
1. Adanya banner foto eksternal dari Pexels yang berukuran sangat besar (lebar 940px) di bagian atas halaman yang mengganggu dan memakan ruang layar.
2. Layout formulir dan tabel daftar buku masih bertumpuk secara vertikal tanpa pemisahan kartu visual yang terstruktur.

---

## 2. Akar Masalah (*Root Cause*)
1. **Perbedaan Skema Database `books` pada Database Multi-Tenant**:
   - Berkas database tenant (`linum.sqlite`) awalnya hanya dibuat dengan kolom `id`, `title`, `author`, `category`, `description`, `cover_image`, `pdf_file`, dan `created_at`.
   - Modul `manage_books.php` dan `edit_book.php` mengeksekusi query `INSERT INTO books (title, author, publisher, link, pdf_path) ...`.
   - Karena kolom `publisher`, `link`, dan `pdf_path` belum ada di tabel `books` database tenant, mesin SQLite melempar exception `no column named publisher`.
2. **Elemen Banner Stok Foto Mengganggu**:
   - Pada baris 150–151 `manage_books.php`, terdapat tag `<img>` yang memuat gambar banner stok berukuran besar dari CDN eksternal Pexels:
     ```html
     <img src="https://images.pexels.com/photos/590493/pexels-photo-590493.jpeg..." class="img-fluid rounded mb-4" />
     ```
   - Gambar ini memperlambat pemuatan halaman, tidak relevan, dan menggeser formulir ke bawah.
3. **Layout Formulir Vertikal yang Monolitik**:
   - Formulir input diletakkan memanjang secara horizontal dan menumpuk di atas tabel, memaksa pengguna menggulir layar (*scrolling*) panjang untuk melihat koleksi buku yang telah ada.

---

## 3. Solusi & Perbaikan yang Diterapkan
1. **Migrasi Otomatis & Kompatibilitas Ganda di [`linum/config.php`](file:///c:/xampp/htdocs/warukulon/linum/config.php)**:
   - Menambahkan migrasi otomatis yang memeriksa skema tabel `books` via `PRAGMA table_info(books)`.
   - Menambahkan kolom `publisher`, `link`, `pdf_path`, dan `updated_at` jika belum ada melalui `ALTER TABLE books ADD COLUMN ...`.
   - Menyinkronkan nilai `pdf_path` dengan `pdf_file` untuk menjamin kompatibilitas mundur.
   - Pada `manage_books.php`, query `INSERT` dan `DELETE` dibuat cerdas mengenali keberadaan kolom `pdf_file` maupun `pdf_path`.
2. **Penghapusan Banner Pexels & Penggantian dengan KPI Summary Row**:
   - Menghapus tag `<img>` eksternal Pexels sepenuhnya.
   - Menggantinya dengan 3 kartu ringkasan KPI mini:
     - **Total Buku**: Jumlah total buku koleksi.
     - **Berkas PDF**: Jumlah buku berformat dokumen PDF.
     - **Tautan Daring**: Jumlah buku berbasis tautan web/e-book luar.
3. **Redesain Arsitektur Layout Dua Kolom (`row g-4`)**:
   - **Kolom Kiri (`col-lg-4`)**: Kartu formulir "Unggah Buku Baru" dengan field berikon (`fas fa-heading`, `fas fa-user-pen`, `fas fa-building`, `fas fa-link`, `fas fa-file-pdf`), petunjuk mikroedukatif, dan tombol simpan modern.
   - **Kolom Kanan (`col-lg-8`)**: Kartu "Daftar Koleksi Buku" dengan badge counter, tabel interaktif (badge PDF merah yang langsung membuka modal penampil PDF.js, badge Link biru, tanggal terformat), serta tombol aksi edit dan hapus.
   - Menambahkan *Empty State* berestetika tinggi jika belum ada buku yang diunggah.
4. **Penerapan Standar Desain Token `--radius-lg: 0.75rem;`**:
   - Seluruh kartu (`.card`), modal (`.modal-content`), input (`.form-control`), dan tombol diselaraskan dengan radius sudut 12px (0.75rem).

---

## 4. Berkas yang Diubah

| Folder / Kelompok Modul | Berkas yang Diubah (Link Markdown `file://`) | Tindakan | Ringkasan Perubahan |
|---|---|---|---|
| `linum/` | [`config.php`](file:///c:/xampp/htdocs/warukulon/linum/config.php) | `[DIUBAH]` | Menambahkan safe auto-migration untuk kolom `publisher`, `link`, `pdf_path`, dan `updated_at` pada tabel `books`. |
| `linum/admin/` | [`manage_books.php`](file:///c:/xampp/htdocs/warukulon/linum/admin/manage_books.php) | `[DIUBAH]` | Menghapus banner pexels raksasa, menerapkan query adaptif pdf_file/pdf_path, menambahkan KPI cards, dan meredesain layout 2 kolom responsif. |
| `tests/` | [`test_manage_books_render.php`](file:///c:/xampp/htdocs/warukulon/tests/test_manage_books_render.php) | `[BARU]` | Test suite otomatis yang memverifikasi penghapusan banner, upload buku, dan integritas skema di seluruh tenant sekolah. |

---

## 5. Hasil & Verifikasi

### Siklus Pengujian (*Before & After Loop*):
- **Sebelum Perbaikan (Status RED):**
  ```
  === TEST RUN RESULT ===
  STATUS: RED (FAIL)
  Found 4 issue(s):
   [1] school_001: Found large disruptive external image banner (pexels)!
   [2] school_001: SQLSTATE[HY000]: General error: 1 table books has no column named publisher!
   [3] school_001: Book insertion failed (success message not found)!
   [4] school_002: table books has no column named publisher!
  ```
- **Pengecekan Sintaks Cepat (*Fast Syntax Sanity Check*):**
  ```
  No syntax errors detected in linum/config.php
  No syntax errors detected in linum/admin/manage_books.php
  ```
- **Sesudah Perbaikan ([`tests/test_manage_books_render.php`](file:///c:/xampp/htdocs/warukulon/tests/test_manage_books_render.php) - Status GREEN):**
  ```
  === TEST 1: Check large disruptive pexels image in GET request ===
  === TEST 2: Simulate Book Insertion (Testing publisher, link, pdf_path columns) ===
  === TEST 3: Check tenants school_002 and school_003 for books schema ===

  === TEST RUN RESULT ===
  STATUS: GREEN (PASS) - manage_books.php renders cleanly with 0 errors and supports book additions across all tenants!
  ```

### Zero-Regression Verification:
- `php tests/test_linum_siswa_dashboard_render.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_manage_db_render.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_linum_dashboard_render.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_review_toast_and_feedback.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_option_a_mapel_kelas.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_managedata_render.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_users_render.php` -> `STATUS: GREEN (PASS)`
- `php tests/test_statistik_render.php` -> `STATUS: GREEN (PASS)`

