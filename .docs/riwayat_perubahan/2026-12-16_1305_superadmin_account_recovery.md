# Penambahan Fitur Pemulihan Akun Sekolah di Panel Superadmin (Edit Username & Buat Admin Baru)

- **Tanggal**: 2026-12-16 13:05 WIB
- **Latar Belakang**:
  Sebelumnya halaman `superadmin/reset_password.php` hanya mendukung reset password (username bersifat `readonly`), hanya menampilkan sekolah berstatus `active`, dan belum menyediakan fitur pembuatan akun admin pengganti apabila akun admin sekolah terhapus atau terkunci.

## Berkas yang Diubah
- [reset_password.php](file:///c:/xampp/htdocs/warukulon/superadmin/reset_password.php) —
  - Mengubah form reset menjadi **Edit Username & Reset Password** (bisa ubah username saja, password saja, atau keduanya sekaligus) dengan reservasi atomik `reserve_global_username()` + `finalize_global_username()`, sinkronisasi `schools.admin_username`, pencabutan `remember_tokens`, dan pencatatan `school_activity_log`.
  - Menambahkan panel & handler `create_school_admin` (**Buat Akun Admin Baru — Pemulihan**) untuk membuat akun `role='admin'` baru pada sekolah mana pun dengan proteksi keunikan username global.
  - Memuat seluruh sekolah terdaftar (termasuk nonaktif/suspended) dan menyegarkan daftar pengguna setelah POST.
- [reset_password.js](file:///c:/xampp/htdocs/warukulon/superadmin/js/reset_password.js) — Menambahkan validasi real-time ke `../api/check_username.php` untuk form edit username & buat admin baru, pencarian berdasarkan nama sekolah, serta validasi fleksibel (`validateResetForm`).
- [test_superadmin_account_recovery.php](file:///c:/xampp/htdocs/warukulon/tests/test_superadmin_account_recovery.php) — Test verifikasi untuk fitur pemulihan akun di Superadmin.

## Hasil & Verifikasi
- `php -l superadmin/reset_password.php` & `tests/test_superadmin_account_recovery.php`: **0 syntax errors**.
- `php tests/test_superadmin_account_recovery.php`: **9/9 PASS (GREEN)** (sebelum implementasi: 9 FAIL / RED).
- `php tests/test_global_username_integrity.php`: **21/21 PASS (GREEN)** (zero regression).
