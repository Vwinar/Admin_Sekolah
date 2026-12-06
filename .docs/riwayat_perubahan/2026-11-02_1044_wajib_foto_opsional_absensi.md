# Riwayat Perubahan: Fleksibilitas Wajib Foto Kamera dan Pendaftaran Wajah Opsional pada Presensi Guru

**Tanggal:** 2026-11-02  
**Judul:** Sinkronisasi Pengaturan Wajib Foto Kamera Admin dengan Form Absensi Guru (Mode Opsional & Mode Biometrik)  
**Dilakukan oleh:** AI Assistant / Antigravity

---

## 📌 Latar Belakang
Sebelumnya, pada halaman presensi guru ([laporan_harian/guru/absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php)), guru yang belum mendaftarkan wajah di profilnya selalu diblokir total (*hard locked*). Kotak peringatan merah *"Wajah Belum Terdaftar"* selalu ditampilkan dan tombol *"Kirim Absen"* dinonaktifkan (`disabled`), terlepas dari apakah Admin Sekolah mencentang atau tidak mencentang opsi *"Wajibkan Foto Kamera"* pada [settings_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/settings_absensi.php).

Akibatnya, sekolah yang ingin menerapkan presensi fleksibel (hanya berbasis radius GPS tanpa membebani guru dengan keharusan verifikasi biometrik wajah) tidak dapat melakukannya karena guru yang belum meregistrasikan wajah tetap tidak bisa melakukan absensi.

---

## 📂 Berkas yang Diubah

1. **[laporan_harian/guru/absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php)**
   - Mendefinisikan status variabel `$is_wajib_foto = ($settings['wajib_foto'] ?? 0) == 1;`.
   - Menyesuaikan blok tampilan kamera selfie Absen Masuk dan Absen Pulang: Form kamera dirender jika `$registered_face_descriptor` terisi **ATAU** jika `$is_wajib_foto == false`.
   - Kotak peringatan merah *"Wajah Belum Terdaftar"* hanya ditampilkan apabila Admin **mewajibkan foto kamera** (`$is_wajib_foto == true`) dan wajah guru belum terdaftar.
   - Tombol *"Kirim Absen Masuk"* dan *"Kirim Absen Pulang"* hanya di-disable akibat ketiadaan data wajah jika `$is_wajib_foto == true`. Jika opsi tidak dicentang, tombol langsung aktif (hanya bergantung pada batasan radius GPS sekolah).
   - Menyelaraskan teks label badge kamera menjadi `Opsional` ketika mode bebas biometrik aktif.

2. **[laporan_harian/guru/js/guru_absensi.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/js/guru_absensi.js)**
   - Pada `previewFoto()`: Mengizinkan pengambilan foto selfie tanpa melempar peringatan penolakan jika `WAJIB_FOTO === false` dan wajah belum terdaftar (foto langsung diterima sebagai dokumentasi dasar).
   - Pada `validateForm()`: Pengecekan guard `!registeredDescriptorStr` hanya memblokir pengiriman formulir jika `WAJIB_FOTO === true`. Jika opsional, form langsung membuka modal konfirmasi.
   - Pada aktivasi tombol berbasis GPS: Tombol submit hanya diblokir oleh ketiadaan descriptor jika `WAJIB_FOTO === true`.
   - Pada `updateFaceDetectionStatus()`: Menampilkan badge `Foto: Opsional` dan label tombol `Ambil Selfie (Opsional)` ketika pendaftaran wajah belum dilakukan dan foto tidak diwajibkan.

---

## 🧪 Hasil & Verifikasi

1. **Fast Syntax Sanity Check:**
   - PHP: `php -l laporan_harian/guru/absensi.php` -> `No syntax errors detected in laporan_harian/guru/absensi.php`.
   - JS: `node -c laporan_harian/guru/js/guru_absensi.js` -> `0 errors`.
2. **Pre-flight Baseline Check (Status RED):**
   - Terbukti sebelum perbaikan bahwa kode memblokir submit button dan kamera hanya berdasarkan `empty($registered_face_descriptor)` tanpa mengecek `wajib_foto`.
3. **Post-Fix Integration Test (Status GREEN / 5 Skenario):**
   - Skenario 1 (`wajib_foto=1` & wajah kosong): Terblokir, kotak merah "Wajah Belum Terdaftar" muncul, tombol disabled -> **PASS**.
   - Skenario 2 (`wajib_foto=0` & wajah kosong): Kotak merah disembunyikan, form kamera opsional terbuka, tombol submit aktif -> **PASS**.
   - Skenario 3 (`wajib_foto=1` & wajah terdaftar): Kamera biometrik aktif, tombol submit aktif -> **PASS**.
   - Skenario 4 (`wajib_foto=0` & wajah terdaftar): Kamera biometrik aktif, tombol submit aktif -> **PASS**.
   - Skenario 5 (JS config pass-through): Parameter `wajibFoto` dioper secara akurat ke client -> **PASS**.
   - **Hasil Akhir: 100% Lulus (ALL 5 SCENARIOS PASSED)**.

