## Tanggal
2026-08-09

## Judul
Pemisahan Skrip Client-Side JavaScript ke Berkas Eksternal (.js) pada Halaman Supervisi Akademik & Catatan Khusus

## Latar Belakang
Lanjutan proses refactoring modularisasi berkas JavaScript untuk halaman admin `admin_supervisi_akademik.php` dan `admin_catatan_khusus.php`. Pemisahan skrip ini memisahkan kalkulasi skor otomatis, manipulasi tabel dinamis, serta rendering PDF.js dari kode PHP backend.

## Berkas yang Dibuat & Diubah
### Berkas JavaScript Baru:
- [admin_supervisi_akademik.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/js/admin_supervisi_akademik.js)
  - Menangani pengalihan tab pra-observasi/observasi/pasca-observasi, kalkulasi otomatis total skor & persentase serta rekomendasi otomatis, autofill data guru, modal unggah PDF, dan preview PDF.js.
- [admin_catatan_khusus.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/js/admin_catatan_khusus.js)
  - Menangani saklar entitas (guru/siswa/lainnya), penambahan/penghapusan baris tabel tindakan secara dinamis (`addActionRow`), serialisasi JSON form, modal upload/edit catatan guru, dan viewer PDF.js.

### Berkas PHP yang Diperbarui:
- [admin_supervisi_akademik.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_supervisi_akademik.php)
- [admin_catatan_khusus.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_catatan_khusus.php)

## Hasil & Verifikasi
- Sintaks PHP divalidasi dengan `php -l` dengan hasil **No syntax errors detected**.
- Kalkulasi otomatis skor supervisi dan penambahan tabel dinamis catatan khusus berjalan lancar melalui berkas eksternal `.js`.
