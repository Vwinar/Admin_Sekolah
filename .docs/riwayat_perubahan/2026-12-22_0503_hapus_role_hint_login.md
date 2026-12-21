# Hapus Daftar Akun (Role Hint) pada Halaman Login

- **Tanggal:** 2026-12-22 05:03
- **Judul:** Hapus Daftar Akun (Role Hint) pada `/login.php`

## Latar Belakang
Pengguna meminta agar bagian petunjuk role (`Akun: Superadmin, Kepala Sekolah, Guru, Siswa`) di bawah tombol login pada `/login.php` tidak ditampilkan.

## Berkas yang Diubah
- [login.php](file:///c:/xampp/htdocs/warukulon/login.php) — Menghapus blok `<div class="role-hint">` beserta label dan chip role (`Superadmin`, `Kepala Sekolah`, `Guru`, `Siswa`). Class CSS `.role-chip` tetap dipertahankan karena masih dipakai pada modal pemilihan sekolah saat ditemukan akun ganda.

## Hasil & Verifikasi
- Validasi sintaks PHP: `php -l login.php` → `No syntax errors detected in login.php`.
- `git diff login.php` menunjukkan tepat 9 baris yang dihapus tanpa perubahan lain.
