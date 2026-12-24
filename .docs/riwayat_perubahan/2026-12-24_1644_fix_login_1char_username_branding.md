# Perbaikan Lookup Branding Sekolah untuk Username 1 Karakter & Autofill pada Login

**Tanggal:** 2026-12-24 16:44

## Latar Belakang
Pada halaman login (`login.php`), saat memasukkan atau ter-autofill username 1 karakter (misalnya `2` milik `SD Negeri Warukulon`), badge nama sekolah tidak berubah dari sekolah yang tersimpan di `localStorage` (`eduvay_last_school_branding`). Penyebabnya:
1. `login.php` dan `api/lookup_school_branding.php` membatasi panjang username minimal 2 karakter (`< 2`), sehingga username `2` tidak pernah di-lookup.
2. Autofill browser setelah logout tidak selalu memicu event `input`.

## Berkas yang Diubah
- [api/lookup_school_branding.php](file:///c:/xampp/htdocs/warukulon/api/lookup_school_branding.php): Menghapus syarat `strlen($username) < 2` agar username 1 karakter tetap dilayani.
- [login.php](file:///c:/xampp/htdocs/warukulon/login.php): Mengubah ambang lookup dari `val.length < 2` menjadi `val.length < 1`, menambahkan listener `change`, serta pengecekan ulang 150ms setelah load untuk menangkap autofill browser.

## Hasil & Verifikasi
- `php -l api/lookup_school_branding.php` dan `php -l login.php`: 0 syntax error.
- `php tests/test_login_auto_branding_and_cookie.php`: `Passed: 11 | Failed: 0`.
- Simulasi `api/lookup_school_branding.php?username=2`: mengembalikan `{"found":true,"school_name":"SD Negeri Warukulon",...}`.
