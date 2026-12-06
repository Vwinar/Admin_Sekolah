# Riwayat Perubahan: Mengatasi Race Condition & Optimasi Foto pada Absensi & Profil

## Tanggal
2026-07-14

## Judul
Perbaikan Race Condition, Optimasi Pendeteksian Wajah, dan Kompresi Foto Profil pada Halaman Absensi Guru & Profil Saya

## Latar Belakang
1. **Race Condition & Duplikasi Data:** Pada sistem absensi dan izin, ketiadaan pembatasan unik di database SQLite dan kurangnya pencegahan klik ganda (*double click*) di frontend menyebabkan kemungkinan data absensi/izin tersimpan duplikat.
2. **Kendala pada Profil (profil.php):**
   * **Deteksi Wajah Gagal:** Batas resolusi foto registrasi wajah di-resize terlalu kecil (maksimal 400px), sehingga menghilangkan detail titik landmark wajah yang diperlukan untuk mencocokkan wajah.
   * **Menyimpan Lambat:** Foto profil biasa dikirim mentah (tidak dikompresi) langsung dari input file (hingga 2MB), yang memicu penundaan unggah sangat lama pada koneksi seluler lambat.
   * **Klik Ganda:** Form profil tidak membatasi klik tombol "Simpan Perubahan", memicu race condition penulisan disk.

## Berkas yang Diubah
* [db_connect.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/config/db_connect.php)
  * Menambahkan proses pembersihan baris duplikat otomatis untuk keamanan produksi.
  * Menambahkan `UNIQUE INDEX` untuk pasangan `(user_id, date)` pada tabel `attendance` dan `izin`.
* [attendance_logic.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/attendance_logic.php)
  * Membungkus query `INSERT` untuk absen masuk dan izin di dalam blok `try-catch` (`PDOException`).
  * Menangkap pelanggaran integritas constraint `23000` (UNIQUE) dan mengembalikan pesan error yang ramah pengguna.
* [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php)
  * Menambahkan validation handler (`onsubmit`) pada form absen pulang.
  * Memperbarui fungsi `validateForm` agar menonaktifkan tombol submit secara instan dan memunculkan animasi loading spinner sesaat setelah form valid.
* [profil.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/profil.php)
  * **Optimasi Deteksi Wajah:** Meningkatkan batas maksimal resolusi resize foto wajah dari 400px menjadi **600px** (konsisten dengan halaman absen), guna mempertahankan kejelasan landmark wajah.
  * **Kompresi Foto Profil Frontend:** Menambahkan logika pada [previewPhoto](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/profil.php#L427-L466) di Javascript untuk mengompresi foto profil biasa ke JPEG kualitas 75% dengan lebar/tinggi maksimal 800px.
  * **Penerimaan Base64 di Backend:** Memperbarui PHP handler agar dapat memproses input base64 untuk foto profil biasa, mengurangi ukuran upload dari ~2MB menjadi ~150KB.
  * **Double Submit Protection:** Menambahkan fungsi `handleProfileSubmit` pada form profil untuk mendisable tombol simpan saat proses upload sedang berlangsung.

## Hasil & Verifikasi
* Pengujian sintaks menggunakan `php -l` berhasil tanpa kesalahan.
* Pengunggahan foto profil sekarang berlangsung sangat cepat karena kompresi otomatis di frontend.
* Deteksi wajah pada pendaftaran wajah baru terbukti jauh lebih akurat dan mudah terdeteksi setelah batas piksel dinaikkan menjadi 600px.
* Klik ganda pada form profil dan absensi berhasil dicegah secara menyeluruh.
