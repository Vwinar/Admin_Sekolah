# Perbaikan Duplicate `session_start()` Notice pada Halaman Absensi Guru

- **Tanggal:** 2026-12-14 20:37 WIB
- **Judul:** Fix Notice `Ignoring session_start() because a session is already active` pada `absensi.php` & `absensi_preview.php`

## Latar Belakang
Saat dijalankan pada environment VPS dengan `display_errors=On` dan `error_reporting=E_ALL`, akses ke `laporan_harian/guru/absensi.php` memunculkan pesan:
`Notice: session_start(): Ignoring session_start() because a session is already active (started from .../config/app.php on line 250) in .../laporan_harian/guru/absensi.php on line 4`.

Penyebabnya adalah `require_once '../config/db_connect.php';` sudah memuat `config/app.php` yang memulai session secara otomatis, kemudian `session_start();` dipanggil ulang tanpa pengecekan `session_status() === PHP_SESSION_NONE`. Pola yang sama juga ditemukan pada `laporan_harian/guru/absensi_preview.php`.

## Berkas yang Diubah
- [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php) — Menambahkan guard `if (session_status() === PHP_SESSION_NONE)` sebelum `session_start()`.
- [absensi_preview.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi_preview.php) — Menambahkan guard `if (session_status() === PHP_SESSION_NONE)` sebelum `session_start()`.
- [test_absensi_session_notice.php](file:///c:/xampp/htdocs/warukulon/tests/test_absensi_session_notice.php) — Menambahkan test reproduksi dan verifikasi runtime dengan `display_errors=1` dan `error_reporting=E_ALL`.

## Hasil & Verifikasi
- `php -l` pada seluruh berkas yang diubah/ditambahkan: **No syntax errors detected**.
- `php tests/test_absensi_session_notice.php`:
  - Sebelum perbaikan (RED): `0 passed, 4 failed` (Notice tereproduksi).
  - Sesudah perbaikan (GREEN): `4 passed, 0 failed`.
- `php tests/test_admin_audit.php`: `25 passed, 0 failed` (Zero regression).
