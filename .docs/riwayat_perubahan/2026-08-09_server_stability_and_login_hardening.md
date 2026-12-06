# Riwayat Perubahan: Hardening Auth Redirect, Buffer Handling, & Diagnostik Server

## Tanggal
2026-08-09

## Judul
Peningkatan Keandalan Redirection Login, Output Buffering, Null-Safety, dan Skrip Diagnostik Server (`check_env.php`)

## Latar Belakang
Pada lingkungan server live (`https://edu.eduvay.my.id`), pengaksesan langsung ke halaman yang membutuhkan sesi login tanpa melalui halaman login dapat berisiko menampilkan layar putih (*Blank Screen*) jika pembentukan `login_url()` terganggu alias/symlink `DOCUMENT_ROOT` atau jika buffer output PHP tertahan saat error `display_errors = Off`.

## Berkas yang Diubah & Dibuat
- [app.php](file:///c:/xampp/htdocs/warukulon/config/app.php) *(Dimodifikasi: Peningkatan fallback deteksi `BASE_URL` dan `login_url()` menggunakan `SCRIPT_NAME` regex)*
- [check_env.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/check_env.php) *(Dibuat: Skrip diagnostik mandiri untuk mengecek SQLite permission, status PHP & sesi)*
- [dashboard_admin.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/dashboard_admin.php) *(Dimodifikasi: Penambahan `ob_start()`, `ob_end_flush()`, dan null coalescing pada `htmlspecialchars()`)*
- [laporan_baru.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/laporan_baru.php) *(Dimodifikasi: Penambahan `ob_start()` dan `ob_end_flush()`)*

## Deskripsi Perubahan
1. Memperbarui `config/app.php` dengan fallback cerdas `SCRIPT_NAME` untuk mendeteksi `BASE_URL` dan memastikan `login_url()` selalu menunjuk ke URL login terpadu (`/login.php`).
2. Menambahkan utilitas diagnostik [check_env.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/check_env.php) di folder `utils/` untuk memberikan tampilan laporan status izin folder database `laporan.db`, ekstensi SQLite, dan sesi.
3. Menambahkan penanganan `ob_start()` dan `ob_end_flush()` pada `dashboard_admin.php` dan `laporan_baru.php` agar respon HTTP tidak tertahan.
4. Menambahkan null coalescing (`?? ''`) pada `htmlspecialchars()` agar bebas dari warning PHP 8.1+.

## Hasil & Verifikasi
- **PHP Lint:** Seluruh berkas yang diubah diverifikasi menggunakan `php -l` dengan hasil `No syntax errors detected`.
- **Diagnostik:** Skrip `check_env.php` dapat diakses langsung untuk mendiagnosis kendala izin folder di VPS.
