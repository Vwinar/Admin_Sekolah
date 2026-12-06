# Riwayat Perubahan: Fallback Mode Selfie & Face Matching Absensi Guru

## Tanggal
2026-08-09

## Judul
Implementasi Multi-Tier Graceful Fallback Mode Selfie dan Face Matching pada Absensi Guru (`absensi.php`)

## Latar Belakang
Pada perangkat mobile dengan koneksi jaringan lambat, keterbatasan hardware, atau gangguan CDN, pengunduhan model biometrik `face-api.js` (`ssdMobilenetv1`, `faceLandmark68Net`, `faceRecognitionNet`) dapat gagal atau mengalami timeout. Sebelumnya, jika pengunduhan model biometrik gagal, sistem mereset input foto dan menampilkan error Javascript, sehingga guru sama sekali tidak bisa melakukan presensi absensi.

## Berkas yang Diubah
- [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php)

## Deskripsi Perubahan
1. **Multi-Tier Model Preloading (`loadFaceModels`)**:
   - **Tier 1 (Face Matching):** Memuat model `ssdMobilenetv1` + `faceLandmark68Net` + `faceRecognitionNet`.
   - **Tier 2 (Deteksi Wajah / Selfie Detector):** Jika model biometrik landmark/recognition gagal, mencoba memuat `ssdMobilenetv1` atau `tinyFaceDetector` sebagai cadangan pendeteksi wajah.
   - **Tier 3 (Mode Selfie Dasar):** Jika pengunduhan CDN gagal total, beralih ke mode selfie dasar perangkat tanpa memblokir form atau mereset foto.
2. **Multi-Tier Photo Verification (`previewFoto`)**:
   - Jika Face Matching aktif: Melakukan pencocokan biometrik presisi dengan wajah terdaftar (Euclidean Distance ≤ 0.6).
   - Jika Deteksi Wajah aktif (Fallback): Memastikan foto memuat minimal 1 wajah ("yang penting ada wajahnya").
   - Jika Mode Selfie Dasar aktif: Langsung mengompresi dan menerima foto selfie pengguna.
3. **Indicator Status UI (`updateFaceDetectionStatus`)**:
   - Badge Hijau (`bg-emerald-50 text-emerald-600`): `Face Matching: Ready (Aktif)`
   - Badge Teal (`bg-teal-50 text-teal-600`): `Deteksi Wajah: Ready (Fallback Selfie)`
   - Badge Amber (`bg-amber-50 text-amber-600`): `Mode Selfie: Ready (Fallback Perangkat)`

## Hasil & Verifikasi
- **Sintaks PHP:** `php -l absensi.php` terverifikasi bersih (`No syntax errors detected`).
- **Logika Browser:** Berhasil menangani skenario normal, partial fallback, dan total offline/CDN error tanpa throw Javascript error.
