# Peningkatan Aman (Non-Breaking) Sistem Absensi & Rekap

- **Tanggal**: 2026-12-21
- **Judul**: Penambahan `busy_timeout`, Ambang Jam Dinamis, Info Cetak, Filter Log, dan Pilihan Galeri Izin/DL

## Latar Belakang
Pengguna menyetujui penerapan seluruh perbaikan berisiko sangat rendah yang tidak mengubah skema database, tidak mengganggu data produksi, dan tidak mengubah alur eksisting.

## Berkas yang Diubah
- [`laporan_harian/config/db_connect.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/config/db_connect.php): Menambahkan `PRAGMA busy_timeout = 5000;` setelah membuka koneksi PDO SQLite untuk mengurangi risiko `database is locked` pada akses bersamaan.
- [`laporan_harian/admin/rekap_absensi.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php):
  - Mengganti teks KPI hardcoded `07:00` dengan `$waktu_masuk_label` dari pengaturan sekolah.
  - Memperbarui `getCellColorStyle($val, $thresholdTs = null)` agar memakai `$on_time_threshold` dinamis.
  - Menambahkan baris judul periode bulan (`BULAN: ...`) pada header cetak Matrix & Ringkasan serta legenda singkatan (`DTG`, `PLG`, `TTD`, `IZIN`, `DL`, `ABS`, `Ming`) di bawah Matrix.
  - Menambahkan dropdown `#logStatusFilter` dan atribut `data-status` pada setiap baris tab Log Detail.
- [`laporan_harian/admin/js/admin_rekap_absensi.js`](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/js/admin_rekap_absensi.js): Menggabungkan pencarian teks dan filter status pada `filterLogTable()`.
- [`laporan_harian/guru/absensi.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php): Menghapus atribut `capture="environment"` pada `#fotoIzin` agar guru dapat memilih foto bukti dari galeri atau mengambil foto kamera (label diubah menjadi `Pilih / Ambil Foto`).
- [`tests/test_safe_absensi_improvements.php`](file:///c:/xampp/htdocs/warukulon/tests/test_safe_absensi_improvements.php): Test suite reproduksi dan verifikasi seluruh peningkatan aman ini.

## Hasil & Verifikasi
- Validasi sintaks PHP (`php -l`) & JS (`node --check`): **0 error**.
- `tests/test_safe_absensi_improvements.php`: **8 passed, 0 failed** *(sebelum perbaikan: 0 passed, 8 failed)*.
- `tests/test_dinas_luar.php`: **23 passed, 0 failed**.
- `tests/test_daily_recap_upsert.php`: **15 passed, 0 failed**.
- `tests/test_rekap_sunday_logic.php`: **ALL ASSERTIONS PASSED**.
- `tests/test_rekap_auto_days.php`: **10 passed, 0 failed**.
