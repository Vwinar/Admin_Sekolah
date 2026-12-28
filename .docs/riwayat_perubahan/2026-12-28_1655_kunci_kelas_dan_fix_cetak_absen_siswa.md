# Kunci Akses Kelas Wali Kelas & Perbaikan Cetak A4 Landscape `absen_siswa.php`

- **Tanggal:** 2026-12-28 16:55 WIB
- **Berkas yang Diubah:**
  - [absen_siswa.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absen_siswa.php)

## Akar Masalah
1. **Guru kelas `Lima` bisa mengakses absen kelas lain (`Dua`)**: Baris `$_GET['class']` dipercaya langsung dan dropdown memuat seluruh kelas, bertolak belakang dengan handler `POST` yang sudah mengunci ke `$teacher['assigned_class']`.
2. **Hasil cetak tertutup abu-abu gelap dan tabel bertumpuk**:
   - `.dashboard-layout::before` (backdrop gelap modal sidebar mobile di `style.css`) tidak disembunyikan di `@media print`.
   - Lebar kolom piksel kaku (`col-no: 22px`, `col-name: 145px`, `col-sum: 22px`, `col-pct: 34px`) memaksa header `No`/`Nama Siswa`, tanggal 2 digit, dan `100%` saling bertumpuk/terpotong.
3. Tombol `.btn-flat-primary` masih menggunakan hitam pekat `#131416`.

## Ringkasan Perubahan
- Mengunci `$selected_class` dan `$class_post` ke `$teacher['assigned_class']` bagi wali kelas (mengabaikan manipulasi `?class=` di URL) dan menampilkan field kelas `readonly` + hidden input. Guru mapel tanpa `assigned_class` tetap dapat memilih semua kelas.
- Menambahkan `.dashboard-layout::before, .dashboard-layout::after { display: none !important; content: none !important; }` di `@media print` agar latar cetak putih bersih.
- Mengganti lebar kolom cetak `.matrix-table` menjadi persentase proporsional tepat 100% (`No: 2.6%`, `Nama Siswa: 17.4%`, `1..days_in_month: 64%`, `H/S/I/A: 4 × 2.8%`, `%: 4.8%`) dengan font `6.75pt` rapi.
- Mengubah `.btn-flat-primary` dari `#131416` ke teal Eduvay `#1b6c80` (hover `#145363`).

## Hasil & Verifikasi
- `php -l laporan_harian/guru/absen_siswa.php`: `No syntax errors detected in laporan_harian/guru/absen_siswa.php`
