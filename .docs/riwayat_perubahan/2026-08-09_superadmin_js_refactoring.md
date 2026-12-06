## Tanggal
2026-08-09

## Judul
Refactoring Skrip Client-Side JavaScript ke Berkas Eksternal (.js) pada Modul Superadmin

## Latar Belakang
Restrukturisasi dan modularisasi kode JavaScript dari yang sebelumnya menyatu secara *inline* di dalam berkas PHP dipindahkan ke berkas eksternal JavaScript terpisah di folder `superadmin/js/`. Pemisahan ini menjaga kode PHP backend tetap murni mengurusi logika database & permintaan HTTP, sekaligus meningkatkan modularitas, kemudahan pemeliharaan, serta performa *caching* browser.

## Berkas yang Dibuat & Diubah
### Berkas JavaScript Baru:
- [theme.js](file:///c:/xampp/htdocs/warukulon/superadmin/js/theme.js)
  - Menangani pencegahan FOUC (*Flash of Unstyled Content*) serta *toggle event listener* Dark/Light Mode.
- [schools.js](file:///c:/xampp/htdocs/warukulon/superadmin/js/schools.js)
  - Menangani dialog modal konfirmasi hapus sekolah.
- [reset_password.js](file:///c:/xampp/htdocs/warukulon/superadmin/js/reset_password.js)
  - Menangani filter pencarian pengguna, filter role, pemilihan pengguna, pengujian kekuatan password, kesesuaian password, dan toggle visibilitas password.
- [migrate.js](file:///c:/xampp/htdocs/warukulon/superadmin/js/migrate.js)
  - Menangani pengalihan mode migrasi (Server Lokal vs Upload File `.db` / `.sqlite`) dan status tombol *loading*.

### Berkas PHP yang Diperbarui:
- [dashboard.php](file:///c:/xampp/htdocs/warukulon/superadmin/dashboard.php)
- [schools.php](file:///c:/xampp/htdocs/warukulon/superadmin/schools.php)
- [add_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/add_school.php)
- [edit_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/edit_school.php)
- [backup.php](file:///c:/xampp/htdocs/warukulon/superadmin/backup.php)
- [reports.php](file:///c:/xampp/htdocs/warukulon/superadmin/reports.php)
- [reset_password.php](file:///c:/xampp/htdocs/warukulon/superadmin/reset_password.php)
- [migrate.php](file:///c:/xampp/htdocs/warukulon/superadmin/migrate.php)

## Hasil & Verifikasi
- Validasi sintaks PHP pada 8 berkas superadmin dilakukan dengan `php -l` dengan hasil **No syntax errors detected**.
- Seluruh fungsi client-side (Dark/Light mode, modal dialog, filter user, password checker, dan mode migrasi) berjalan dengan lancar via berkas eksternal `.js`.
- Logika backend PHP tetap aman dan tidak mengalami perubahan struktur penanganan data.
