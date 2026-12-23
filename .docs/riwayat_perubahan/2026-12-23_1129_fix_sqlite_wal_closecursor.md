# Perbaikan Konkurensi SQLite (WAL & closeCursor) pada Superadmin/Tenant

- **Tanggal:** 2026-12-23 11:29
- **Judul:** Aktifkan SQLite WAL mode, `busy_timeout`, dan `closeCursor()` pada operasi `superadmin.db`

## Latar Belakang
Perubahan lokal pada modul tenant dan superadmin untuk mengurangi risiko `database is locked` saat pengecekan/reservasi username dan penambahan sekolah baru.

## Berkas yang Diubah
- [config/tenant.php](file:///c:/xampp/htdocs/warukulon/config/tenant.php) — Menambahkan `PRAGMA journal_mode = WAL` pada `ensure_global_usernames_registry()` serta `closeCursor()` dan pelepasan statement PDO pada `check_username_availability_globally()`.
- [superadmin/add_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/add_school.php) — Menambahkan `closeCursor()` di dalam loop pengecekan `school_code` dan melepas `$checkCodeStmt`.
- [superadmin/config/superadmin_db.php](file:///c:/xampp/htdocs/warukulon/superadmin/config/superadmin_db.php) — Menambahkan `PRAGMA busy_timeout = 5000` dan `PRAGMA journal_mode = WAL`.

## Hasil & Verifikasi
- Validasi sintaks PHP: `php -l` lolos tanpa error pada ketiga berkas.
- Di-commit dan di-push ke `origin/main` (file database `*.db` dan `error_log` sengaja tidak ikut di-commit).
