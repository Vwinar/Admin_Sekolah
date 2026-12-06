# Perbaikan Inkonsistensi Data Laporan Pending (Orphan Report Bug)

**Tanggal:** 02 November 2026  
**Judul:** Penanganan Data Laporan Pending Yatim (Orphan Report) Menggunakan Defensive LEFT JOIN  
**Status:** Selesai & Terverifikasi (100% Pass)

---

## 1. Latar Belakang & Gejala Bug
Pada dashboard admin sekolah Sonoadi (`school_003`), kartu KPI statistik menampilkan **1 Laporan Perlu Review** dan badge di atas tabel menampilkan **1 Laporan Pending**. Namun, pada tabel daftar di bawahnya tidak ada baris data yang muncul dan justru menampilkan pesan:
> *"Semua laporan pembelajaran telah selesai direview. Kerja bagus!"*

---

## 2. Investigasi & Akar Masalah (Root Cause)
1. **Data Laporan Yatim (*Orphan Record*)**:
   - Di tabel `reports` database tenant Sonoadi (`saas_data/school_003/laporan.db`), terdapat record ID 2 dengan `user_id = 4` dan status `pending`.
   - Namun di tabel `users`, akun pengguna dengan `id = 4` tidak ada (hanya ada ID 1 untuk admin dan ID 32–40 untuk guru).
2. **Inkonsistensi Logika Query**:
   - Query KPI kartu: `SELECT COUNT(*) FROM reports WHERE status = 'pending'` menghitung langsung dari tabel `reports` tanpa join, sehingga menghasilkan angka `1`.
   - Query tabel daftar: `SELECT r.*, u.full_name FROM reports r JOIN users u ON r.user_id = u.id ...` menggunakan `INNER JOIN`. Karena `user_id = 4` tidak ada di tabel `users`, SQLite otomatis mendepak baris tersebut sehingga tabel menjadi kosong.
3. **Kendala pada Halaman Review:**
   - Pada `review_laporan.php`, query pemuatan laporan awal juga menggunakan `INNER JOIN users`, sehingga jika diakses langsung menghasilkan `die("Laporan tidak ditemukan.")`.

---

## 3. Solusi yang Diterapkan (Tanpa Perubahan Skema Database)
1. **Penerapan Defensive `LEFT JOIN` pada Dashboard:**
   - Mengubah query pada [`laporan_harian/admin/dashboard_admin.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/dashboard_admin.php) menjadi `LEFT JOIN users u ON r.user_id = u.id` dengan penanganan fallback nama:
     ```sql
     SELECT r.*, COALESCE(u.full_name, 'Guru Terhapus (ID #' || r.user_id || ')') as teacher_name 
     FROM reports r 
     LEFT JOIN users u ON r.user_id = u.id 
     WHERE r.status = 'pending' 
     ORDER BY r.report_date ASC
     ```
2. **Penerapan Defensive `LEFT JOIN` pada Halaman Review:**
   - Memperbarui [`laporan_harian/admin/review_laporan.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/review_laporan.php) agar laporan yatim tetap bisa dibuka dan di-review/dikelola oleh Kepala Sekolah.
3. **Preservasi Integritas Skema:**
   - Skema database produksi tetap 100% utuh tanpa penambahan tabel atau kolom baru.

---

## 4. Berkas yang Diubah & Ditambahkan

| Folder / Kelompok Modul | Berkas yang Diubah / Ditambahkan | Tindakan | Ringkasan Perubahan |
| :--- | :--- | :---: | :--- |
| `laporan_harian/admin/` | [`dashboard_admin.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/dashboard_admin.php) | `[DIUBAH]` | Mengubah query `JOIN` menjadi defensive `LEFT JOIN` dengan fallback label guru terhapus. |
| `laporan_harian/admin/` | [`review_laporan.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/review_laporan.php) | `[DIUBAH]` | Mengubah query `JOIN` menjadi defensive `LEFT JOIN` agar laporan dapat dibuka. |
| `tests/` | [`test_orphan_report_bug.php`](file:///c:/xampp/htdocs/warukulon/tests/test_orphan_report_bug.php) | `[BARU]` | Test script reproduksi bug (RED sebelum fix) dan validasi kelulusan (GREEN setelah fix). |
| `.docs/riwayat_perubahan/` | [`2026-11-02_1716_fix_inkonsistensi_orphan_report_pending_review.md`](file:///c:/xampp/htdocs/warukulon/.docs/riwayat_perubahan/2026-11-02_1716_fix_inkonsistensi_orphan_report_pending_review.md) | `[BARU]` | Dokumentasi teknis akar masalah dan verifikasi penanganan bug orphan report. |

---

## 5. Hasil & Verifikasi Pengujian
1. **Pre-flight Baseline Check:**
   - Status **RED** terbukti sebelum perbaikan: KPI menunjukkan 1 laporan pending, namun tabel kosong dan baris ID 2 tidak muncul.
2. **Fast Syntax Sanity Check:**
   - `php -l laporan_harian/admin/dashboard_admin.php` -> No syntax errors.
   - `php -l laporan_harian/admin/review_laporan.php` -> No syntax errors.
3. **Post-Fix Verification Loop:**
   - `php tests/test_orphan_report_bug.php` -> **100% GREEN / PASS**:
     - Laporan ID 2 berhasil muncul di tabel dashboard dengan label guru informatif.
     - Halaman review laporan berhasil memuat detail laporan tanpa error.
4. **Zero Regression Test:**
   - Seluruh rangkaian test suite (`test_dashboard_render.php`, `test_school_scenarios.php`, `test_sidebar_logo.php`, `test_sidebar_render.php`) lulus 100%.

