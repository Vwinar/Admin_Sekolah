# Optimasi Mobile Satu Jempol & Tombol Ikon Saja di `absen_siswa.php`

- **Tanggal:** 2026-12-28 17:02 WIB
- **Berkas yang Diubah:**
  - [absen_siswa.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absen_siswa.php)

## Ringkasan Perubahan
- **Tombol Ikon Saja di HP (`<= 768px`)**: Tombol **`Cetak Rekap Bulanan`**, **`Tambah Siswa`**, **`Tandai Semua Hadir`**, dan **`Cetak (A4 Landscape)`** otomatis berubah menjadi tombol kotak ikon **`38×38px`** dengan `title`/`aria-label` lengkap agar header dan toolbar tetap 1 baris lega.
- **Absensi Kartu Satu Jempol (`H / S / I / A`)**: Pada layar `<= 768px`, tabel absensi harian berubah otomatis menjadi kartu vertikal tanpa *horizontal scroll*, dengan 4 tombol pilihan lebar penuh setinggi **`42px`** (`H`, `S`, `I`, `A`) yang langsung berganti warna lembut & border tegas saat dipilih (hijau Hadir, amber Sakit, teal Izin, merah Alpha).
- **Filter & Tombol Simpan Mobile**: Filter tertata rapi **2 kolom** (`Tampilkan` penuh di bawah) dan tombol **`Simpan Absensi`** melebar penuh (`44px`) di bawah daftar siswa.
- **Sidebar Toggle Mobile**: Memperbaiki `syncToggleIcon()` agar ikon `☰` tampil benar saat drawer tertutup dan `X` hanya saat terbuka.

## Hasil & Verifikasi
- `php -l laporan_harian/guru/absen_siswa.php`: `No syntax errors detected in laporan_harian/guru/absen_siswa.php`
