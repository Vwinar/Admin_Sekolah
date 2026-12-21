# Perbaikan Fatal Error `Undefined constant "SUPERADMIN_DB_PATH"`

- **Tanggal**: 2026-12-21
- **Judul**: Memindahkan Definisi Konstanta Tenant Sebelum `require_once 'app.php'` di `config/tenant.php`

## Latar Belakang
Saat membuka `login.php` dari perangkat dengan cookie *Remember Me* aktif (`eduvay_remember`), terjadi Fatal Error:
`Uncaught Error: Undefined constant "SUPERADMIN_DB_PATH" in config/tenant.php:69`

Akar penyebab adalah `require_once` melingkar:
1. `login.php(6)` memuat `config/tenant.php`.
2. `config/tenant.php(8)` memuat `config/app.php` **sebelum** mendefinisikan `SAAS_DATA_DIR`, `SUPERADMIN_DB_PATH`, dan `SCHOOL_ID_PATTERN`.
3. `config/app.php(252)` langsung memanggil `check_remember_login()` → `auth_cookie.php(223)` → `validate_school_access()` di `tenant.php(69)` yang membaca `SUPERADMIN_DB_PATH` sebelum sempat didefinisikan.

Bug ini sudah ada sebelumnya dari alur *Remember Me*, bukan disebabkan oleh penambahan fitur Dinas Luar (`DL`).

## Berkas yang Diubah
- [`config/tenant.php`](file:///c:/xampp/htdocs/warukulon/config/tenant.php): Memindahkan definisi konstanta `SAAS_DATA_DIR`, `SUPERADMIN_DB_PATH`, dan `SCHOOL_ID_PATTERN` ke atas `require_once __DIR__ . '/app.php';`.
- [`tests/test_tenant_constant_order.php`](file:///c:/xampp/htdocs/warukulon/tests/test_tenant_constant_order.php): Menambahkan test regresi statis dan runtime terisolasi (dengan cookie `eduvay_remember` valid).

## Hasil & Verifikasi
- Reproduksi sebelum perbaikan (status RED): menghasilkan persis `Fatal error: Uncaught Error: Undefined constant "SUPERADMIN_DB_PATH" in .../config/tenant.php:69`.
- `php -l config/tenant.php`: **0 error**.
- `tests/test_tenant_constant_order.php`: **4 passed, 0 failed** (`AUTO_LOGIN_OK:school_001:guru`).
