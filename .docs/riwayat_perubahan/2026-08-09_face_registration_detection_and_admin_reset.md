# Riwayat Perubahan: Penjelasan Registrasi Wajah & Fitur Reset Wajah Admin

## Tanggal
2026-08-09

## Judul
Penjelasan Mekanisme Registrasi Wajah Fallback dan Penambahan Fitur "Reset Wajah" pada Panel Admin (`manage_guru_absensi.php`)

## Latar Belakang
Pengguna menanyakan:
1. Apakah registrasi sampel wajah tetap dapat mendeteksi wajah di perangkat dengan kendala unduh model biometrik?
2. Bagaimana seluruh pendaftaran sampel wajah dikumpulkan dan bagaimana Admin dapat menghapus/me-reset sampel wajah guru?

## Berkas yang Diubah & Dibuat
- [manage_guru_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/manage_guru_absensi.php) *(Dimodifikasi: Penambahan handler `reset_face` pada backend PHP dan pemicu tombol "Reset Wajah" pada tabel akun guru)*

## Deskripsi Perubahan & Mekanisme Kerja
1. **Deteksi Wajah saat Registrasi (Mode Fallback):**
   - Pada halaman `profil.php`, registrasi wajah menggunakan `face-api.js`.
   - Apabila perangkat berada pada mode fallback (misalnya memori minim atau gagal mengunduh model pembanding 128-vektor), deteksi wajah (*Face Detection*) tetap aktif untuk mendeteksi keberadaan objek wajah pada kamera secara visual.
   - Hasil foto dan data pengajuan disimpan sebagai `pending_face_descriptor` dan `pending_face_photo`.

2. **Pengumpulan & Manajemen Pendaftaran Wajah di Admin:**
   - Seluruh pengajuan registrasi wajah guru dikumpulkan di halaman Admin: **Kelola Guru & Absensi** (`laporan_harian/admin/manage_guru_absensi.php`).
   - Admin memiliki **Kartu Antrean Persetujuan Wajah (Pending Approval)** di bagian atas halaman untuk meninjau foto dan menekan **Setujui** atau **Tolak**.
   - Admin kini memiliki tombol **Reset Wajah** pada tabel akun guru untuk menghapus foto referensi (`face_photo` & `pending_face_photo`) dari disk serta mengosongkan vektor wajah di database jika guru perlu melakukan registrasi ulang dari awal.

## Hasil & Verifikasi
- **PHP Lint:** Command `php -l manage_guru_absensi.php` terverifikasi bersih (`No syntax errors detected`).
