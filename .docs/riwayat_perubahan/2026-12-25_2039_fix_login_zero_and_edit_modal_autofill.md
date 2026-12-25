# 2026-12-25 Fix Login `'0'` & Stale Autofill/Race Condition di Modal Edit User

**Tanggal:** 2026-12-25 20:39

**Judul:** Perbaikan Bug Falsy `'0'` pada Login & Edit Password serta Pencegahan Autofill/Race Condition di `users.php`

**Latar Belakang:**
- Akun guru `id=38` di VPS `school_001` memiliki `username='0'` dan password `'0'`, namun tidak dapat login karena `if (!$username || !$password)` di `login.php` menganggap string `'0'` sebagai kosong.
- Saat admin mengedit user di `laporan_harian/admin/users.php`, `if (!empty($new_password))` juga mengabaikan password baru `'0'`.
- Pada modal edit user, input password tidak memakai `autocomplete="new-password"` (rawan diisi otomatis oleh Password Manager browser dengan username admin `vaywinar`), dan `openEditModal()` / `closeEditModal()` di `admin_users.js` tidak membatalkan timer debounce/request `fetch` sebelumnya.

**Berkas yang Diubah / Dibuat:**
- [login.php](file:///c:/xampp/htdocs/warukulon/login.php) — `[DIUBAH]` Mengganti `if (!$username || !$password)` menjadi `if ($username === '' || $password === '')`.
- [users.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/users.php) — `[DIUBAH]` Mengganti `if (!empty($new_password))` menjadi `if ($new_password !== '')`; menambahkan `autocomplete="new-password"` pada `#editPassword` & `#addPassword` serta `data-lpignore="true" data-1p-ignore="true"` pada input username/password modal.
- [admin_users.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/js/admin_users.js) — `[DIUBAH]` Membatalkan `debounceTimer` dan request `fetch` lama (`AbortController`) saat `openEditModal()` / `closeEditModal()` dipanggil, serta mengabaikan response bila `input.value.trim() !== val`.
- [test_login_zero_and_user_edit.php](file:///c:/xampp/htdocs/warukulon/tests/test_login_zero_and_user_edit.php) — `[BARU]` Regression test (RED `3/9` → GREEN `9/9`).

**Hasil & Verifikasi:**
- `php -l` lulus pada `login.php`, `laporan_harian/admin/users.php`, dan `tests/test_login_zero_and_user_edit.php`.
- `node --check laporan_harian/admin/js/admin_users.js` lulus tanpa error.
- Test suite (`test_login_zero_and_user_edit.php`, `test_users_render.php`, `test_login_auto_branding_and_cookie.php`, `test_global_username_integrity.php`) diverifikasi 100% lulus.
- Dipush ke GitHub dan di-deploy aman ke VPS `38.101.58.133:/opt/warukulon` tanpa menyentuh `saas_data/`.
