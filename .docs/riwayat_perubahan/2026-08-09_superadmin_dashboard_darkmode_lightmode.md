## Tanggal
2026-08-09

## Judul
Penambahan Fitur Dark Mode & Light Mode pada Seluruh Halaman Superadmin

## Latar Belakang
Permintaan dari pengguna untuk mendukung opsi tampilan mode gelap (Dark Mode) dan mode terang (Light Mode) pada seluruh halaman Superadmin (`dashboard.php`, `schools.php`, `add_school.php`, `edit_school.php`, `backup.php`, `reports.php`, `reset_password.php`, dan `migrate.php`). Fitur ini memungkinkan Superadmin beralih tema tampilan secara fleksibel dengan tombol toggle yang responsif serta menyimpan preferensi tema pengguna secara otomatis di `localStorage`.

## Berkas yang Diubah
- [dashboard.php](file:///c:/xampp/htdocs/warukulon/superadmin/dashboard.php)
  - Skrip FOUC prevention di `<head>` membaca `localStorage` / `prefers-color-scheme`.
  - CSS Custom Properties untuk `:root, [data-theme="dark"]` dan `[data-theme="light"]`.
  - Tombol theme toggle di `.topbar-right` & JavaScript persistence.
- [schools.php](file:///c:/xampp/htdocs/warukulon/superadmin/schools.php)
  - Penambahan `<html lang="id" data-theme="dark">` dan skrip FOUC prevention.
  - CSS Variables untuk tema light/dark pada tabel sekolah, modal, form input, dan status badges.
  - Topbar right theme toggle button & JS persistence script.
- [add_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/add_school.php)
  - Support mode gelap/terang pada form tambah sekolah, input text, select options, alert box, dan tombol.
  - Topbar right theme toggle button & JS persistence script.
- [edit_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/edit_school.php)
  - Support mode gelap/terang pada form edit sekolah, input text, textarea, info chip, dan tombol.
  - Topbar right theme toggle button & JS persistence script.
- [backup.php](file:///c:/xampp/htdocs/warukulon/superadmin/backup.php)
  - Support mode gelap/terang pada statistik backup, kartu database SQLite sekolah, info box, dan tombol unduh.
  - Topbar right theme toggle button & JS persistence script.
- [reports.php](file:///c:/xampp/htdocs/warukulon/superadmin/reports.php)
  - Support mode gelap/terang pada stat cards, ringkasan sekolah, tabel activity log, filter bar, dan status badges.
  - Topbar right theme toggle button & JS persistence script.
- [reset_password.php](file:///c:/xampp/htdocs/warukulon/superadmin/reset_password.php)
  - Support mode gelap/terang pada daftar pengguna, input pencarian, filter chips, panel reset password, dan indikator kekuatan password.
  - Topbar right theme toggle button & JS persistence script.
- [migrate.php](file:///c:/xampp/htdocs/warukulon/superadmin/migrate.php)
  - Support mode gelap/terang pada step flow migrasi, kartu preview database, preview detail sekolah, dan form konfirmasi migrasi.
  - Topbar right theme toggle button & JS persistence script.

## Hasil & Verifikasi
- Validasi sintaks PHP pada 8 file superadmin dilakukan dengan `php -l`:
  - `dashboard.php` -> No syntax errors
  - `schools.php` -> No syntax errors
  - `add_school.php` -> No syntax errors
  - `edit_school.php` -> No syntax errors
  - `backup.php` -> No syntax errors
  - `reports.php` -> No syntax errors
  - `reset_password.php` -> No syntax errors
  - `migrate.php` -> No syntax errors
- Beralih tema (*toggle*) berhasil mengubah atribut `data-theme` pada elemen `<html>` antara `dark` dan `light`.
- Preferensi tema tersimpan di `localStorage` dan dipertahankan secara konsisten di seluruh navigasi halaman Superadmin tanpa FOUC (*Flash of Unstyled Content*).
