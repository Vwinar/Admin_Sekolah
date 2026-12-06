# Riwayat Perubahan: Keterangan dan Langkah Jika Wajah Belum Terdaftar

## Tanggal
19 Juni 2026

## Judul
Implementasi Peringatan Estetik dan Langkah Panduan Pendaftaran Wajah pada Halaman Absensi Guru

## Latar Belakang
Untuk meningkatkan kenyamanan pengguna (*user experience*) dan mencegah kebingungan guru yang baru masuk atau belum disetujui datanya oleh Admin Sekolah, halaman absensi (`absensi.php`) perlu mendeteksi status registrasi wajah pengguna. Jika wajah belum terdaftar atau sedang dalam status menunggu persetujuan (*pending approval*), sistem harus menyembunyikan opsi kamera selfie absen, memberikan instruksi visual terstruktur tentang langkah-langkah yang harus dilakukan, serta menonaktifkan tombol kirim absensi agar tidak terjadi kegagalan sistem.

## Berkas yang Diubah
- [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php)

## Hasil & Verifikasi

### Fitur yang Diimplementasikan
1. **Pendeteksian Status Wajah**:
   - Jika `$registered_face_descriptor` terisi, kamera dan tombol berfungsi normal.
   - Jika `$registered_face_descriptor` kosong namun `$pending_face_descriptor` terisi, guru dikategorikan dalam status **Menunggu Persetujuan Admin**.
   - Jika keduanya kosong, guru dikategorikan dalam status **Wajah Belum Terdaftar**.

2. **Tampilan Alert Box Estetik (Tailwind CSS)**:
   - **Status Pending (Amber/Kuning)**: Menampilkan ikon jam pasir berkedip (`fa-clock animate-pulse`) dengan latar belakang kuning hangat, menjelaskan langkah menghubungi admin sekolah dan tombol pintas isi ulang halaman.
   - **Status Belum Terdaftar (Rose/Merah)**: Menampilkan ikon tanda tanya peringatan (`fa-exclamation-triangle`) dengan latar belakang merah lembut, merinci 4 langkah pendaftaran wajah (ke halaman profil, ambil foto, simpan, dan tunggu persetujuan) dilengkapi link aktif ke menu Profil.

3. **Keamanan Formulir (Submit Button Lock)**:
   - Tombol "Kirim Absen Masuk" dan "Kirim Absen Pulang" dinonaktifkan (`disabled`) secara otomatis jika wajah belum siap, dengan perubahan warna menjadi abu-abu (`bg-slate-400 opacity-50 cursor-not-allowed`) untuk kenyamanan visual.
