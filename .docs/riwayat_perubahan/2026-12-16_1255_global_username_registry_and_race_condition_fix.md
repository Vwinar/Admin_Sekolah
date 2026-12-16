# Perbaikan Keunikan Username Global, Anti Race-Condition Lintas-Tenant SQLite, dan Validasi Real-Time

- **Tanggal**: 2026-12-16 12:55 WIB
- **Latar Belakang**:
  Pada arsitektur multi-tenant dengan database SQLite terpisah per sekolah (`saas_data/school_*/laporan.db`), username kembar antar sekolah dapat memicu layar pilih sekolah di `login.php` dan berisiko membuat pengguna salah memilih sekolah saat absensi. Audit kode menemukan 5 celah:
  1. Auto-seeding akun `vaywinar` di `db_connect.php` berjalan di setiap tenant SaaS sehingga menciptakan akun kembar di semua sekolah.
  2. Pengecekan lintas-DB di `is_username_exists_globally()` bersifat *fail-open* saat salah satu SQLite terkunci/gagal diakses dan berpotensi mengalami *race condition* lintas-tenant.
  3. Bug `$exclude_school = null` vs `'default'` saat edit user di mode fallback.
  4. Pesan error tidak membedakan konflik di sekolah sendiri, sekolah lain, atau superadmin.
  5. Belum ada validasi real-time di form tambah/edit user pada `laporan_harian/admin/users.php`.

## Berkas yang Diubah
- [tenant.php](file:///c:/xampp/htdocs/warukulon/config/tenant.php) — Menambahkan registry terpusat `global_usernames` (di `superadmin.db`) dengan transaksi `BEGIN IMMEDIATE`, `reserve_global_username()`, `finalize_global_username()`, `release_global_username()`, `release_school_global_usernames()`, `check_username_availability_globally()` (fail-closed), serta perbaikan normalisasi `null` -> `'default'`.
- [superadmin_db.php](file:///c:/xampp/htdocs/warukulon/superadmin/config/superadmin_db.php) — Menambahkan skema tabel `global_usernames`.
- [db_connect.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/config/db_connect.php) — Membatasi auto-seed `vaywinar` hanya untuk mode single-tenant fallback (`!$is_saas_tenant`).
- [check_username.php](file:///c:/xampp/htdocs/warukulon/api/check_username.php) — Menggunakan `check_username_availability_globally()` agar mengembalikan `scope` dan pesan spesifik.
- [users.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/users.php) — Menggunakan reservasi atomik pada Tambah/Edit, pelepasan username pada Hapus/Rollback, serta elemen feedback validasi real-time.
- [admin_users.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/js/admin_users.js) — Menambahkan pengecekan real-time (debounced fetch ke `api/check_username.php`) pada form Tambah dan Edit user.
- [manage_guru_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/manage_guru_absensi.php), [manage_users.php](file:///c:/xampp/htdocs/warukulon/linum/admin/manage_users.php), [edit_user.php](file:///c:/xampp/htdocs/warukulon/linum/admin/edit_user.php), [add_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/add_school.php), [schools.php](file:///c:/xampp/htdocs/warukulon/superadmin/schools.php) — Integrasi `reserve_global_username()`, `finalize_global_username()`, `release_global_username()`, dan `release_school_global_usernames()`.
- [test_global_username_integrity.php](file:///c:/xampp/htdocs/warukulon/tests/test_global_username_integrity.php) — Test suite isolasi untuk memverifikasi seluruh skenario perbaikan.

## Hasil & Verifikasi
- `php -l` pada seluruh 11 berkas PHP: **0 syntax errors**.
- `php tests/test_global_username_integrity.php`: **21/21 PASS (GREEN)** (sebelum perbaikan: 11 FAIL / RED).
- `php tests/test_users_render.php`: **GREEN (PASS)** (zero regression).
