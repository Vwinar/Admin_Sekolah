# Riwayat Perubahan: Pemisahan PHP & JavaScript Absensi Guru

## Tanggal
2026-08-09

## Judul
Refactoring Pemisahan Kode PHP dan JavaScript pada Absensi Guru (`absensi.php` -> `js/guru_absensi.js`)

## Latar Belakang
Halaman `absensi.php` sebelumnya memiliki blok kode JavaScript inline yang sangat panjang (~820 baris). Untuk meningkatkan keterbacaan kode (Clean Code & Separation of Concerns), efisiensi caching browser, dan konsistensi arsitektur dengan modul lainnya, kode JavaScript dipisahkan ke dalam file `.js` tersendiri.

## Berkas yang Diubah & Dibuat
- [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php) *(Dimodifikasi: Penghapusan script inline, ditambahkan `window.ABSENSI_CONFIG` & tag script eksternal)*
- [guru_absensi.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/js/guru_absensi.js) *(Dibuat: Menampung seluruh logika modal, GPS Leaflet map, Face API & Fallback Selfie, Toast, jam digital, serta heartbeat)*

## Deskripsi Perubahan
1. Memindahkan seluruh fungsi JavaScript client-side ke `laporan_harian/guru/js/guru_absensi.js`.
2. Menyisipkan variabel konfigurasi dari PHP (`registered_face_descriptor`, `latitude`, `longitude`, `radiusSetting`, `wajib_foto`) ke objek global `window.ABSENSI_CONFIG`.
3. Membaca variabel `window.ABSENSI_CONFIG` secara aman pada `guru_absensi.js`.
4. Menghubungkan berkas JavaScript eksternal menggunakan `<script src="js/guru_absensi.js"></script>`.

## Hasil & Verifikasi
- **PHP Lint:** Command `php -l absensi.php` mengecek dan mengonfirmasi `No syntax errors detected`.
- **Modul JS:** `guru_absensi.js` berdiri sendiri dengan pola terpisah dan siap dicache oleh browser.
