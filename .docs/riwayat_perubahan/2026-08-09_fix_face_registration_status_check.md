# Riwayat Perubahan: Perbaikan Logika Status Registrasi Wajah pada Panel Admin

## Tanggal
2026-08-09

## Judul
Perbaikan Logika Pengecekan Status Registrasi Wajah Guru (`manage_guru_absensi.php`) Mengutamakan Vektor Biometrik Database

## Latar Belakang
Pada halaman Admin `manage_guru_absensi.php`, status "Terdaftar" sebelumnya hanya muncul jika berkas foto fisik berhasil dibaca oleh `file_exists()`. Akibatnya, pada server produksi Linux atau database yang memiliki data `face_descriptor` biometrik tanpa foto thumbnail (atau karena perbedaan case-sensitivity ekstensi file `.jpg` / `.PNG`), status guru keliru menampilkan "Belum Terdaftar" padahal biometriknya sudah terdaftar aktif.

## Berkas yang Diubah
- [manage_guru_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/manage_guru_absensi.php) *(Dimodifikasi: Memperbarui logika penentuan status registrasi wajah dengan mengutamakan keberadaan `face_descriptor` atau `face_photo` dari database)*

## Deskripsi Perubahan
1. Memperbarui variabel `$isRegistered` di baris 587 agar bernilai TRUE jika `!empty($user['face_descriptor'])` atau `!empty($user['face_photo'])`.
2. Jika berkas foto thumbnail ada di server, thumbnail foto akan dipasang. Jika foto fisik tidak ditemukan/case-mismatch di Linux, sistem tetap menampilkan badge hijau **Terdaftar** dengan ikon avatar biometrik (`fa-user-check`).

## Hasil & Verifikasi
- **PHP Lint:** Command `php -l manage_guru_absensi.php` terverifikasi bersih (`No syntax errors detected`).
- **Verifikasi Status:** Pengguna dengan biometrik terdaftar di database kini dijamin selalu menampilkan badge hijau **Terdaftar**.
