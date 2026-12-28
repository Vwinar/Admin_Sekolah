# Perbaikan Background Putih Cetak & Input Manual Lokasi/Tanggal `absen_siswa.php`

- **Tanggal:** 2026-12-28 16:58 WIB
- **Berkas yang Diubah:**
  - [admin_antislop.css](file:///c:/xampp/htdocs/warukulon/laporan_harian/assets/admin_antislop.css)
  - [absen_siswa.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absen_siswa.php)

## Ringkasan Perubahan
- **`admin_antislop.css`**: Menambahkan blok `@media print` global agar `html, body, .dashboard-layout, .main-content` selalu putih bersih (`#ffffff !important`, tanpa margin/border/radius/shadow) dan `.dashboard-layout::before` / `::after` disembunyikan pada hasil cetak.
- **`absen_siswa.php`**: Menambahkan modal **`Lokasi & Tanggal Cetak`** saat menekan **`Cetak Rekap Bulanan`** atau **`Cetak (A4 Landscape)`**:
  - Input manual **Lokasi / Tempat** (disimpan otomatis di `localStorage` agar tidak perlu mengetik ulang).
  - Input manual **Tanggal tanda tangan** (teks bebas, default tanggal cetak saat ini).
  - Pratinjau langsung baris tanda tangan (mis. `Warukulon, 28 Desember 2026`) sebelum menekan **`Cetak Sekarang`**.

## Hasil & Verifikasi
- `php -l laporan_harian/guru/absen_siswa.php`: `No syntax errors detected in laporan_harian/guru/absen_siswa.php`
