# Penyegaran Tombol Soft Teal & UX Radius/Jarak `absensi.php`

- **Tanggal:** 2026-12-28 16:50 WIB
- **Berkas yang Diubah:**
  - [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php)
  - [guru_absensi.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/js/guru_absensi.js)

## Ringkasan Perubahan
- **Tombol Utama Soft Teal + Border Tegas (`.btn-absen-primary`)**: Menggunakan background `#e6f1f4`, border `1.5px solid #1b6c80`, dan teks `#134e5c` (rasio kontras tinggi > 7:1) pada tombol `Kirim Absen Masuk`, `Kirim Absen Pulang`, `Ajukan Izin Sekarang`, serta modal konfirmasi & CTA peringatan wajah. Kondisi `disabled` tampil jelas abu-abu netral `#f4f6f8` / `#d6d9dc` / `#8a8f93`.
- **Status Radius Akurat**: Mengganti badge `Aktif` hijau yang menyesatkan di `guru_absensi.js` menjadi `Dalam radius` (hijau), `Di luar radius` (merah), atau `GPS siap` (netral untuk tab Izin/DL).
- **Menghilangkan Duplikasi Baris Jarak**: Menggabungkan `#gpsInfo*` (`Akurasi ±XX m` + tombol `Ulangi`) langsung ke dalam baris `Jarak dari sekolah` di ketiga tab (`Masuk`, `Pulang`, `Izin / DL`) sehingga angka jarak hanya tampil sekali.
- **Merapikan Copy & Kerapatan Vertikal**: Mengganti `Face Matching: Ready (Aktif)` dan `Ambil Selfie (Aktif)` menjadi `Wajah siap` dan `Ambil selfie` dengan badge netral tenang, serta memadatkan tinggi peta (`185px` mobile / `230px` desktop) dan kotak selfie (`96px`) agar lebih mudah dijangkau 1 layar HP.

## Hasil & Verifikasi
- `php -l laporan_harian/guru/absensi.php`: `No syntax errors detected in laporan_harian/guru/absensi.php`
- `node --check laporan_harian/guru/js/guru_absensi.js`: exit code `0` (tanpa error sintaks).
