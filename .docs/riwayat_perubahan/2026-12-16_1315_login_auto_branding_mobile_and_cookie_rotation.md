# Pembaruan Login Otomatis Tanpa Pilih Sekolah, Logo Dinamis, Tampilan Mobile, dan Rotasi Cookie Remember Me

- **Tanggal**: 2026-12-16 13:15 WIB
- **Latar Belakang**:
  Karena username kini unik secara global lintas semua sekolah & superadmin, dropdown pemilih sekolah di `login.php` tidak lagi diperlukan. Selain itu, tampilan login di HP sebelumnya menyisakan area kosong besar di bagian bawah, dan dibutuhkan perubahan logo otomatis sesuai sekolah pemilik username serta perpanjangan otomatis sesi Remember Me yang aman bagi pengguna aktif harian.

## Berkas yang Diubah
- [login.php](file:///c:/xampp/htdocs/warukulon/login.php) —
  - Menghapus dropdown pemilihan sekolah (`#schoolDropdown`, `toggleSchoolDropdown`, `selectSchool`).
  - Tetap mendukung `?school=school_XXX` khusus untuk branding awal; saat submit, autentikasi selalu memindai otomatis berdasarkan username.
  - Menampilkan pesan error jelas jika akun cocok di sekolah yang berstatus `inactive` atau `suspended`.
  - Mempertahankan layar fallback `$multiple_accounts_found` khusus untuk pengaman data lama yang kembar.
  - Menambahkan lookup logo & nama sekolah otomatis saat mengetik username (`api/lookup_school_branding.php`, debounce 400ms) serta cache branding non-sensitif di `localStorage` (`eduvay_last_school_branding`).
  - Memperbaiki tampilan mobile dengan kartu putih terpusat secara vertikal (`.mobile-login-card` + `justify-content: center`) agar proporsional tanpa area kosong berlebih.
- [lookup_school_branding.php](file:///c:/xampp/htdocs/warukulon/api/lookup_school_branding.php) — Endpoint baru berbasis `global_usernames` dengan rate limiting (25 req/60 detik per sesi), menyembunyikan akun `superadmin`, dan hanya mengembalikan `school_name` & `logo_url`.
- [auth_cookie.php](file:///c:/xampp/htdocs/warukulon/config/auth_cookie.php) — Menambahkan `rotate_remember_cookie()` untuk rotasi validator SHA-256 dan perpanjangan otomatis 30 hari (*sliding expiration*) setiap kali auto-login berhasil.
- [test_login_auto_branding_and_cookie.php](file:///c:/xampp/htdocs/warukulon/tests/test_login_auto_branding_and_cookie.php) — Test suite verifikasi fitur baru.

## Hasil & Verifikasi
- `php -l` pada seluruh 4 berkas PHP: **0 syntax errors**.
- `php tests/test_login_auto_branding_and_cookie.php`: **11/11 PASS (GREEN)** (sebelum perbaikan: 7 FAIL / RED).
- Regression tests (`test_global_username_integrity.php` & `test_superadmin_account_recovery.php`): **21/21 & 9/9 PASS (GREEN)**.
