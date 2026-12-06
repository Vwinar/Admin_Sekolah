# Audit, Perbaikan Modul Superadmin, dan Dokumentasi Login Superadmin

**Tanggal:** 2026-12-06  
**Latar Belakang:** Dilakukan audit menyeluruh terhadap modul `superadmin/` serta alur autentikasi superadmin di `login.php`, ditemukan beberapa bug fungsional kritis (gagal hapus sekolah karena CSRF hilang, link sidebar dummy di dashboard, deadlock bootstrap `superadmin.db` pada fresh install, parameter `?school=superadmin` dibuang), celah keamanan CSRF/SQL/XSS, dan urutan `session_start()` yang melewati hardening cookie.

## Berkas yang Diubah & Ditambahkan

- **Autentikasi & Entry Point**
  - [login.php](file:///c:/xampp/htdocs/warukulon/login.php) — Memindahkan `require_once config/tenant.php` sebelum `session_start()`, menambahkan auto-bootstrap `superadmin_db.php` bila `superadmin.db` belum ada, mempertahankan parameter `?school=superadmin`, serta mencatat log `superadmin_login` di seluruh jalur login superadmin.
  - [superadmin/index.php](file:///c:/xampp/htdocs/warukulon/superadmin/index.php) — Memuat `config/app.php` agar cookie Remember Me dipulihkan otomatis, dan mengarahkan ke `login_url(['school' => 'superadmin'])`.
  - [superadmin/config/auth.php](file:///c:/xampp/htdocs/warukulon/superadmin/config/auth.php) — Mengarahkan redirect unauthenticated ke `login_url(['school' => 'superadmin', 'error' => 'superadmin'])`.
  - [superadmin/config/superadmin_db.php](file:///c:/xampp/htdocs/warukulon/superadmin/config/superadmin_db.php) — Memastikan direktori `saas_data/` dibuat otomatis bila belum ada.

- **Modul `superadmin/`**
  - [superadmin/dashboard.php](file:///c:/xampp/htdocs/warukulon/superadmin/dashboard.php) — Mengganti link dummy alert `Backup Data` & `Laporan Sistem` menjadi tautan aktif ke `backup.php` & `reports.php`, menambahkan menu `Reset Password` & `Migrasi Data Lama`, serta memperbaiki urutan `session_start()`.
  - [superadmin/schools.php](file:///c:/xampp/htdocs/warukulon/superadmin/schools.php) — Menambahkan `csrf_field()` pada modal `#deleteForm` yang sebelumnya selalu gagal HTTP 403, serta memperbaiki urutan `session_start()`.
  - [superadmin/add_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/add_school.php) — Menambahkan `require_csrf_token()` & `csrf_field()`, mengubah pengecekan kode unik ke prepared statement, escaping XSS pada `$school_name`, dan memperbaiki urutan `session_start()`.
  - [superadmin/edit_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/edit_school.php) — Menambahkan `require_csrf_token()` & `csrf_field()`, prepared statement untuk `SELECT`, validasi whitelist `$status`, melengkapi navigasi sidebar, menutup tag `</div>` `.main`, dan memperbaiki urutan `session_start()`.
  - [superadmin/backup.php](file:///c:/xampp/htdocs/warukulon/superadmin/backup.php) — Menghapus query interpolasi SQL kedua untuk `id` sekolah, memulihkan teks tombol unduh setelah timeout, dan memperbaiki urutan `session_start()`.
  - [superadmin/reports.php](file:///c:/xampp/htdocs/warukulon/superadmin/reports.php) — Menambahkan label aksi untuk `password_reset`, `superadmin_password_change`, dan `migration`, serta memperbaiki urutan `session_start()`.
  - [superadmin/reset_password.php](file:///c:/xampp/htdocs/warukulon/superadmin/reset_password.php) — Menambahkan `require_csrf_token()` & `csrf_field()` pada kedua form, mencabut `remember_tokens` lama saat password diubah, dan memperbaiki urutan `session_start()`.
  - [superadmin/migrate.php](file:///c:/xampp/htdocs/warukulon/superadmin/migrate.php) — Menambahkan `require_csrf_token()` & `csrf_field()`, menyelaraskan default `school_code`, memperbaiki cleanup dotfile (`.htaccess`) saat gagal, dan memperbaiki urutan `session_start()`.

- **Pengujian & Dokumentasi**
  - [tests/test_superadmin_audit.php](file:///c:/xampp/htdocs/warukulon/tests/test_superadmin_audit.php) — Menambahkan 35 skenario verifikasi otomatis (sebelum perbaikan: 2 pass / 33 fail; sesudah perbaikan: 35 pass / 0 fail).
  - [.docs/PANDUAN_LOGIN_SUPERADMIN.md](file:///c:/xampp/htdocs/warukulon/.docs/PANDUAN_LOGIN_SUPERADMIN.md) — Dokumentasi lengkap panduan login, kredensial default, fitur panel, perubahan password, dan troubleshooting Superadmin.

## Hasil & Verifikasi
- `php -l` pada seluruh 13 berkas PHP terkait: **0 syntax errors**.
- `php tests/test_superadmin_audit.php`: **35 passed, 0 failed**.
- Render test CLI `superadmin/dashboard.php`: **31122 bytes**, seluruh link sidebar (`backup.php`, `reports.php`, `reset_password.php`, `migrate.php`) terverifikasi hadir.
