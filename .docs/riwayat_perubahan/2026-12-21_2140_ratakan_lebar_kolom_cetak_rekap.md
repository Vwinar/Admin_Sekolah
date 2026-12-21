# Penyeragaman Lebar Kolom Cetak Ringkasan Absensi

- **Tanggal**: 2026-12-21
- **Judul**: Meratakan Lebar Kolom Angka pada Mode Cetak `#summaryTable`

## Latar Belakang
Pada hasil cetak tab **Ringkasan Statistik** (`rekap_absensi.php`), kolom angka (`TEPAT WAKTU`, `TERLAMBAT`, `IZIN`, `DL`, `LIBUR`, `TIDAK ABSEN`, `TOTAL`) memiliki lebar tidak merata karena tabel belum memakai `table-layout: fixed` saat `@media print` sehingga browser mengikuti panjang teks header.

## Berkas yang Diubah
- [`laporan_harian/admin/rekap_absensi.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php): Menambahkan aturan `@media print` untuk `#summaryTable` dengan `table-layout: fixed`, lebar kolom proporsional (`No 4%`, `Nama Guru 24%`, 7 kolom rekap masing-masing `8%`, `TTD 16%`), `white-space: normal`, dan `font-size: 9px; letter-spacing: normal` pada header agar label panjang membungkus rapi tanpa memotong kata.

## Hasil & Verifikasi
- Validasi sintaks `php -l laporan_harian/admin/rekap_absensi.php`: **0 error**.
- `tests/test_dinas_luar.php`: **23 passed, 0 failed**.
- `tests/test_rekap_auto_days.php`: **10 passed, 0 failed**.
