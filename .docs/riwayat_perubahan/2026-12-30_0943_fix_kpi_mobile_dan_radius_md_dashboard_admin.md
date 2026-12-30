# Perbaikan Grid KPI Mobile & Radius `md` di `dashboard_admin.php`

- **Tanggal:** 2026-12-30 09:43 WIB
- **Judul:** Ubah KPI Mobile Menjadi Grid 2×2 & Standarkan Sudut Membulat ke `radius-md` (`0.375rem`) pada Dashboard Admin

## Latar Belakang
1. Di layar HP, 4 kartu KPI pada `laporan_harian/admin/dashboard_admin.php` (Total Laporan Masuk, Perlu Review, Presensi Guru Hari Ini, Guru Aktif) menumpuk 1 kartu per baris karena aturan `body .stats-grid { grid-template-columns: 1fr !important; }` di [style.css](file:///c:/xampp/htdocs/warukulon/laporan_harian/assets/style.css#L1289-L1294) menimpa `.stats-grid` lokal.
2. Pengguna meminta sudut membulat (`border-radius`) pada elemen dashboard admin diubah menjadi ukuran `md` (`0.375rem` / `6px`).

## Berkas yang Diubah
- [dashboard_admin.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/dashboard_admin.php) — Mengganti `--radius-lg: 0.75rem` menjadi `--radius-md: 0.375rem` pada seluruh kartu/tombol/badge/`.tag-pill`, serta menambahkan override spesifik `body .dashboard-content-area .stats-grid` (`repeat(2, minmax(0, 1fr)) !important`), padding compact, dan `text-align: left !important` untuk kartu KPI di layar HP (`<= 768px`).
- [test_dashboard_render.php](file:///c:/xampp/htdocs/warukulon/tests/test_dashboard_render.php) — Memperbarui asersi `--radius-md: 0.375rem;` dan menambahkan asersi override grid KPI 2 kolom mobile.

## Hasil & Verifikasi
- `php -l laporan_harian/admin/dashboard_admin.php`: `No syntax errors detected`.
- `php tests/test_dashboard_render.php`: sebelum perbaikan gagal (`RED`), sesudah perbaikan `STATUS: 100% PASS`.
- `php tests/test_admin_audit.php`: `Summary: 25 passed, 0 failed.`.
