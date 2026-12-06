# 2026-06-19 Perbaikan Kontras Tombol Registrasi Wajah

**Tanggal:** 2026-06-19

**Judul:** Perbaikan Kontras Teks pada Tombol "Ambil Foto Wajah" di Profil Guru

**Latar Belakang:**
- Tombol "Ambil Foto Wajah" pada halaman profil guru (`laporan_harian/guru/profil.php`) memiliki latar belakang warna ungu (`#4f46e5`) yang diatur lewat gaya inline.
- Namun, warna teks tombol tersebut tidak ditentukan secara eksplisit, sehingga mewarisi warna teks biru tua (`#2e5192`) dari kelas `.chip-btn-blue`.
- Hal ini menyebabkan kontras teks sangat rendah dan tulisan "Ambil Foto Wajah" menjadi tidak terlihat/sulit dibaca oleh pengguna.

**Berkas yang Diubah:**
- [profil.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/profil.php)

**Hasil & Verifikasi:**
- Gaya inline pada tombol "Ambil Foto Wajah" diperbarui dengan menambahkan `color: #ffffff;` (teks warna putih).
- Perubahan ini memastikan tombol memiliki kontras yang optimal dan teks terbaca dengan sangat jelas di atas latar belakang ungu.
