# Perbaikan Kompatibilitas & Keamanan Deployment VPS

- **Tanggal:** 2026-12-23 11:45
- **Judul:** Perbaikan hasil audit VPS (`.htaccess`, SQLite WAL/busy_timeout, HTTPS proxy, timezone, `display_errors`, dan `laporan_harian/index.php`)

## Latar Belakang
Hasil audit kompatibilitas VPS menemukan beberapa potensi error 500, kebocoran file database WAL/SHM, fatal error `login_url()`, ketiadaan `busy_timeout`, timezone default UTC, serta `display_errors = 1` di produksi.

## Berkas yang Diubah
- [laporan_harian/guru/.htaccess](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/.htaccess) — Menghapus handler khusus cPanel (`ea-php83___lsphp`) dan memperbarui proteksi `.htaccess` ke sintaks Apache 2.4 (`Require all denied`) dengan fallback Apache 2.2.
- [saas_data/.htaccess](file:///c:/xampp/htdocs/warukulon/saas_data/.htaccess) — Memperbarui proteksi ke Apache 2.4 + fallback Apache 2.2 dan memblokir file `-wal`, `-shm`, serta `.sqlite3`.
- [.htaccess](file:///c:/xampp/htdocs/warukulon/.htaccess) — Menambahkan `db-wal`, `db-shm`, `sqlite-wal`, `sqlite-shm` ke regex `FilesMatch`.
- [laporan_harian/index.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/index.php) — Menambahkan `require_once __DIR__ . '/../config/app.php'` dan guard `session_status()` untuk memperbaiki fatal error `Call to undefined function login_url()`.
- [config/app.php](file:///c:/xampp/htdocs/warukulon/config/app.php) — Menetapkan `date_default_timezone_set('Asia/Jakarta')` global dan mendukung header reverse proxy `HTTP_X_FORWARDED_PROTO === 'https'`.
- [config/auth_cookie.php](file:///c:/xampp/htdocs/warukulon/config/auth_cookie.php) — Mengubah `mkdir` dari `0777` ke `0755`, menambahkan `PRAGMA busy_timeout = 5000` dan `PRAGMA journal_mode = WAL`, serta mendukung `HTTP_X_FORWARDED_PROTO === 'https'` di `create_remember_cookie()` dan `rotate_remember_cookie()`.
- [Journal/db.php](file:///c:/xampp/htdocs/warukulon/Journal/db.php) — Menambahkan `PRAGMA busy_timeout = 5000`.
- [linum/config.php](file:///c:/xampp/htdocs/warukulon/linum/config.php) — Mengubah `display_errors` ke `0` dan menambahkan `PRAGMA busy_timeout = 5000` pada `$pdo` dan `$laporanPdo`.
- [laporan_harian/admin/manage_guru_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/manage_guru_absensi.php) — Mengubah `display_errors` ke `0`.
- [laporan_harian/admin/rekap_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php) — Mengubah `display_errors` ke `0`.
- [.gitignore](file:///c:/xampp/htdocs/warukulon/.gitignore) — Mengabaikan `error_log`, `**/error_log`, `*.db-wal`, `*.db-shm`, `*.sqlite-wal`, `*.sqlite-shm`.

## Hasil & Verifikasi
- `php -l` lolos tanpa error pada seluruh 7 berkas PHP yang diubah.
- `php tests/test_tenant_constant_order.php` → `Summary: 4 passed, 0 failed.`
