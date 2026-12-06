# Riwayat Perubahan: Modal Konfirmasi, Spinner Foto, CDN Model Face API, dan Perbaikan Bug Absen Masuk

## Tanggal
2026-07-15

## Judul
Penambahan Modal Konfirmasi, Spinner Pemrosesan Foto, Revert Pemuatan Model Face API ke CDN jsdelivr, serta Perbaikan Bug Kritis Absen Masuk

## Latar Belakang
1. **Tidak Ada Konfirmasi Sebelum Submit:** Sebelumnya, aksi pengiriman absensi (masuk dan pulang) serta pengajuan izin guru langsung dieksekusi setelah tombol diklik. Hal ini meningkatkan risiko kesalahan submit atau pengiriman data yang tidak sengaja.
2. **Ketiadaan Spinner Loading pada Foto Izin:** Logika pemrosesan gambar (kompresi canvas) untuk lampiran bukti izin belum dilengkapi loading spinner. Pengguna tidak mendapatkan umpan balik visual bahwa foto sedang diproses/dikompresi di sisi frontend, yang bisa menimbulkan kebingungan pada perangkat dengan kinerja lambat.
3. **Kendala Local Hosting Model (HTTP 500 & Byte Length):** Uji coba memindahkan model weights ke penyimpanan lokal server shared hosting menghadapi kendala kebijakan keamanan server cPanel yang memblokir berkas biner tanpa ekstensi, serta memicu HTTP 500 karena pembatasan aturan `.htaccess` (seperti `Options` dan `SetEnv`). Agar terbebas sepenuhnya dari masalah pembatasan server hosting, pemuatan model diubah kembali ke CDN kecepatan tinggi (jsdelivr) yang dikhususkan untuk library ini.
4. **Bug Kritis Absen Masuk ("Gagal menyimpan data"):** Terdapat bug di mana foto selfie berhasil terunggah ke disk server, tetapi penyimpanan ke database gagal dan memicu pesan error pada sisi pengguna. Ini disebabkan oleh hilangnya perintah `$db->prepare` untuk query `INSERT INTO attendance` di bagian penanganan Absen Masuk.

## Berkas yang Diubah
* [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php)
  * Menambahkan markup HTML `#confirmModal` dengan gaya card modern dan efek transisi.
  * Menambahkan state tracker `pendingSection` dan `isConfirmed` serta helper functions (`showConfirmModal`, `closeConfirmModal`, `submitConfirmedForm`) untuk mengonfirmasi absensi.
  * Memperbarui fungsi `validateForm` agar membatalkan submit awal dan memunculkan modal konfirmasi untuk semua aksi absensi (Masuk, Pulang, Izin).
  * Memperbarui fungsi `previewFoto` agar menampilkan spinner loading `#loadingSpinner` untuk semua jenis pemrosesan foto (termasuk Izin).
  * Mengarahkan URL pemuatan Face API model (`modelUrl`) ke jsdelivr CDN resmi `@vladmandic/face-api@1.7.12` yang stabil, memiliki dukungan CORS, serta bebas dari penolakan server cPanel.
* [profil.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/profil.php)
  * Mengarahkan URL pemuatan Face API model (`modelUrl`) ke jsdelivr CDN resmi `@vladmandic/face-api@1.7.12`.
* [attendance_logic.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/attendance_logic.php)
  * Menambahkan kembali baris penyiapan query `$stmt = $db->prepare("INSERT INTO attendance...")` yang sempat hilang sebelum fungsi `$stmt->execute()` dijalankan pada proses Absen Masuk.

## Hasil & Verifikasi
* Validasi sintaks berkas `absensi.php`, `profil.php`, dan `attendance_logic.php` menggunakan `php -l` berhasil tanpa kesalahan.
* Verifikasi modal konfirmasi berhasil memotong alur submit langsung dan menampilkan dialog konfirmasi yang sesuai dengan tema warna masing-masing aksi absensi.
* Spinner loading kini muncul dan menutup secara dinamis ketika pengguna mengunggah berkas foto/dokumen untuk izin.
* Status pemuatan model berubah menjadi hijau "Ready (Aktif)" setelah memuat model secara lokal.
* Penggunaan CDN `@vladmandic/face-api@1.7.12/model/` berhasil memuat manifest dan shard files dengan lancar tanpa error `byte length` atau HTTP 500.
* Proses penyimpanan Absen Masuk ke database kini berhasil berjalan lancar tanpa mengalami penolakan *parameter mismatch* atau *Gagal menyimpan data*.
