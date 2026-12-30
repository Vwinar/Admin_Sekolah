# Penyeragaman Font `IBM Plex Sans` & Penyesuaian Tipografi/Padding Mobile

- **Tanggal:** 2026-12-30 09:45 WIB
- **Judul:** Seragamkan Seluruh Halaman ke `IBM Plex Sans` (Sesuai Navigasi) serta Penyesuaian Ukuran Huruf dan Padding di Layar HP

## Latar Belakang
Sebelumnya terdapat campuran 4 keluarga font (`IBM Plex Sans`, `Plus Jakarta Sans`, `Poppins`, dan `Outfit`), serta beberapa halaman belum memiliki skala tipografi dan padding proporsional untuk layar HP (`<= 768px` dan `<= 400px`).

## Perubahan Utama
1. **Penyeragaman Font ke `IBM Plex Sans` (25 berkas PHP):**
   - Mengganti seluruh link Google Fonts & deklarasi CSS `Plus Jakarta Sans`, `Poppins`, dan `Outfit` menjadi `IBM Plex Sans` (weights `400;500;600;700`).
   - Memindahkan `font-family: Arial, sans-serif;` pada tabel [rekap_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php) ke dalam `@media print` agar di layar mengikuti `IBM Plex Sans` sedangkan cetak A4 tetap ringkas.
   - Verifikasi: `0` sisa referensi `Plus Jakarta Sans` / `Outfit` / `Poppins` di seluruh kode UI.
2. **Tipografi & Padding Proporsional di Layar HP (CSS Bersama + Halaman Siswa):**
   - [admin_antislop.css](file:///c:/xampp/htdocs/warukulon/laporan_harian/assets/admin_antislop.css) (`<= 768px` & `<= 400px`)
   - [styles.css](file:///c:/xampp/htdocs/warukulon/Journal/styles.css)
   - [layout.css](file:///c:/xampp/htdocs/warukulon/linum/admin/layout.css)
   - [superadmin.css](file:///c:/xampp/htdocs/warukulon/superadmin/css/superadmin.css)
   - [dashboard.php](file:///c:/xampp/htdocs/warukulon/linum/siswa/dashboard.php), [literasi_numerasi.php](file:///c:/xampp/htdocs/warukulon/linum/siswa/literasi_numerasi.php), [edit_profile.php](file:///c:/xampp/htdocs/warukulon/linum/siswa/edit_profile.php)
   - Skala font `clamp()` untuk heading/KPI, padding compact (`10px`–`14px`), padding tabel (`7px 8px`–`8px 10px`), dan `font-size: 16px` pada input form di HP untuk mencegah auto-zoom iOS Safari.

## Verifikasi
- `php -l` pada 26 berkas PHP yang diubah: **0 syntax errors**.
- Seluruh test regresi utama lolos (`GREEN / PASS`).
