# Warna Pembeda Minggu & Hari Libur saat Cetak `rekap_absensi.php`

- **Tanggal:** 2026-12-28 17:40 WIB
- **Berkas yang Diubah:**
  - [rekap_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php)

## Akar Masalah
Blok `@media print` menghapus seluruh warna latar dan memaksa teks menjadi hitam, serta `getCellColorStyle()` menyatukan hari Minggu (`Ming`) dan hari libur nasional (`CB`/`PHBN`) ke dalam satu kelas `status-libur`.

## Ringkasan Perubahan
- Memisahkan kelas **`status-minggu`** / **`th-minggu`** (latar `#fde8e8`, teks `#831c1e`) dan **`status-libur`** / **`th-libur`** (latar `#e6f1f4`, teks `#134e5c`), termasuk pada baris `TTD` agar kolom Minggu dan libur terbaca utuh dari atas ke bawah.
- Mengaktifkan `print-color-adjust: exact !important;` pada `@media print` serta menambahkan tint halus untuk `IZIN`, `DL`, `ABS` (abu redup), `status-tepat`, dan `status-lambat`.
- Memperbarui teks **Keterangan** cetak agar menjelaskan kode `Ming`, `CB`, dan `PHBN`.

## Hasil & Verifikasi
- `php -l laporan_harian/admin/rekap_absensi.php`: `No syntax errors detected in laporan_harian/admin/rekap_absensi.php`
