# Riwayat Perubahan: Indikator Loading Spinner Selfie & Face Matching

## Tanggal
2026-08-09

## Judul
Penambahan & Peningkatan Indikator Loading Spinner Interaktif saat Ambil Selfie & Pencocokan Wajah pada Absensi Guru

## Latar Belakang
Pengguna membutuhkan indikator visual yang jelas ketika sistem sedang membaca berkas foto selfie, memuat model Face API dari CDN, serta melakukan pencocokan biometrik biometrik wajah atau deteksi keberadaan wajah, sehingga pengguna mengetahui bahwa proses sedang berlangsung.

## Berkas yang Diubah
- [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php) *(Peningkatan komponen modal `#loadingSpinner` dengan animasi dual-ring & icon)*
- [guru_absensi.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/js/guru_absensi.js) *(Fungsi helper `showLoadingSpinner()` & `hideLoadingSpinner()` dengan pembaruan status bertahap)*

## Deskripsi Perubahan
1. **Helper Functions & Dynamic Text**:
   - `showLoadingSpinner(title, subtitle)`: Menampilkan modal spinner dengan judul dan deskripsi sub-status sesuai tahap proses.
   - Status bertahap yang ditampilkan:
     1. `"Membaca Foto Selfie..."`
     2. `"Mengunduh Model Wajah..."` (Jika model belum diunduh)
     3. `"Memuat Model Pendeteksi..."`
     4. `"Pencocokan Biometrik Wajah..."` (Saat membandingkan descriptor)
     5. `"Mendeteksi Wajah Selfie..."` (Saat mode fallback deteksi aktif)
2. **Auto Cleanup**:
   - `hideLoadingSpinner()` dipanggil di seluruh titik keluar (sukses, gagal cocok, wajah tidak terdeteksi, maupun error pembacaan gambar).
3. **Desain Modal Premium**:
   - Menggunakan animasi ring spinner melingkar dengan ikon `fa-user-check` di tengah dan latar belakang backdrop blur.

## Hasil & Verifikasi
- **Sintaks PHP:** `php -l absensi.php` terverifikasi bersih (`No syntax errors detected`).
- **User Experience:** Pengguna kini mendapatkan kepastian visual dan informasi tahap demi tahap selama proses verifikasi foto selfie.
