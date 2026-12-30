# Perbaikan Geser Horizontal Daftar Pengguna Mobile & Dukungan PWA Standalone iOS

- **Tanggal:** 2026-12-30 09:25 WIB
- **Judul:** Perbaikan Geser Horizontal `users.php` di Layar HP dan Penambahan Manifest + Meta Tag PWA Standalone untuk iPhone Home Screen

## Latar Belakang
1. Pada halaman `laporan_harian/admin/users.php`, daftar pengguna tidak dapat digeser secara horizontal di layar HP. Media query `@media (max-width: 1100px)` menggunakan `grid-template-columns: 1fr;` (setara `minmax(auto, 1fr)`) tanpa `min-width: 0` pada item grid, sehingga `.table-card` dan `.table-responsive` melebar mengikuti lebar penuh tabel lalu terpotong oleh `overflow-x: hidden`.
2. Saat aplikasi ditambahkan ke Home Screen di iPhone, hanya `laporan_harian/guru/absensi.php` yang memiliki `<meta name="apple-mobile-web-app-capable" content="yes" />` dan belum ada `manifest.json` di seluruh repositori, sehingga halaman lain tetap menampilkan address bar, tombol `X`, dan toolbar navigasi Safari.

## Berkas yang Diubah
- [users.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/users.php) — Menambahkan `.users-main-layout > * { min-width: 0; }`, mengubah breakpoint `@media (max-width: 1100px)` menjadi `grid-template-columns: minmax(0, 1fr);`, dan menyertakan `config/pwa_head.php`.
- [manifest.json](file:///c:/xampp/htdocs/warukulon/manifest.json) — Web App Manifest baru dengan `display: "standalone"`, `start_url: "./login.php"`, `scope: "./"`, serta ikon `192x192` dan `512x512`.
- [pwa_head.php](file:///c:/xampp/htdocs/warukulon/config/pwa_head.php) — Partial bersama untuk meta tag PWA/iOS standalone, `theme-color`, `<link rel="manifest">`, dan `<link rel="apple-touch-icon">` dengan deteksi path otomatis (root VPS & subfolder XAMPP).
- [apple-touch-icon.png](file:///c:/xampp/htdocs/warukulon/assets/images/apple-touch-icon.png), [icon-192.png](file:///c:/xampp/htdocs/warukulon/assets/images/icon-192.png), [icon-512.png](file:///c:/xampp/htdocs/warukulon/assets/images/icon-512.png) — Ikon PNG persegi berlatar putih yang dibuat dari `assets/images/tutwuri_handayani.png`.
- [index.php](file:///c:/xampp/htdocs/warukulon/index.php), [login.php](file:///c:/xampp/htdocs/warukulon/login.php), [layout_shell.php](file:///c:/xampp/htdocs/warukulon/superadmin/includes/layout_shell.php), [header.php](file:///c:/xampp/htdocs/warukulon/linum/admin/header.php), [profile.php](file:///c:/xampp/htdocs/warukulon/linum/admin/profile.php) — Menyertakan `config/pwa_head.php` di `<head>`.
- Seluruh halaman `laporan_harian/admin/*.php` (22 berkas), `laporan_harian/guru/*.php` (8 berkas, termasuk mengganti meta tag duplikat di [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php)), `linum/siswa/*.php` (3 berkas), dan `Journal/*.php` (3 berkas) — Menyertakan `config/pwa_head.php` di `<head>`.
- [test_users_mobile_scroll_and_pwa.php](file:///c:/xampp/htdocs/warukulon/tests/test_users_mobile_scroll_and_pwa.php) — Test regresi otomatis baru untuk memverifikasi CSS Grid mobile `users.php`, validitas `manifest.json`, keberadaan ikon, dan integrasi `config/pwa_head.php`.

## Hasil & Verifikasi
- `php -l` pada seluruh 42 berkas PHP terkait: **0 syntax errors**.
- `php tests/test_users_mobile_scroll_and_pwa.php`: **25 passed, 0 failures** (sebelum perbaikan: 18 failures / RED).
- `php tests/test_users_render.php`: **GREEN (PASS)**.
- `php tests/test_admin_audit.php`: **25 passed, 0 failed**.
- `php tests/test_dashboard_render.php`: **100% PASS**.
- `php tests/test_superadmin_audit.php`: **34 passed, 1 failed** (failure lama pada `login.php` terkait `?school=superadmin`, di luar cakupan perubahan ini).
- Catatan deployment iPhone: setelah perubahan ini naik ke VPS, hapus shortcut Home Screen lama di iPhone lalu lakukan **Add to Home Screen** ulang agar iOS memuat konfigurasi `standalone` terbaru.
