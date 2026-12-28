# Rekap Absensi Bulanan & Responsivitas HP `dashboard_guru.php`

- **Tanggal:** 2026-12-28 16:35 WIB
- **Berkas yang Diubah:**
  - [dashboard_guru.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/dashboard_guru.php)

## Ringkasan Perubahan
- **Rekap Absen Bulanan Guru** (deduplikasi per tanggal dari tabel `attendance` dan `izin`, mendukung navigasi bulan sebelumnya/berikutnya via `?bulan=YYYY-MM`):
  - Menghitung `Hadir` (`Hadir` + `Tepat Waktu` + `Terlambat`), rincian `tepat waktu`, `Terlambat` (+ persentase dari hadir), `Izin`, dan `Dinas Luar`, tanpa memasukkan `Libur` ke hitungan Hadir.
  - Menampilkan strip status **hari ini** (`Masuk HH:MM · Pulang HH:MM`, `Belum absen pulang`, `Izin`, `Dinas Luar`, atau `Belum absen hari ini`) + tautan cepat ke `absensi.php`.
- **Responsivitas HP**:
  - Header menumpuk rapi di layar `<= 768px` tanpa tombol absolut yang menimpa judul; kedua tombol (`Absen` outline & `Buat Laporan` teal `#1b6c80`) melebar simetris dengan tinggi `40px`.
  - Strip rekap absen otomatis berubah dari 4 kolom (desktop) menjadi grid **2×2** rapi di HP (`<= 768px`).
  - Tabel **Laporan terakhir** berubah menjadi **daftar kartu bertumpuk bersih** di layar `<= 640px` (tanpa scroll horizontal berdesakan).
- **Konsistensi Multi-Mapel**:
  - Menambahkan `Jam ke-X` dan tautan **`Lanjutkan`** menuju tab pertama yang belum lengkap pada setiap laporan terbaru.
  - Menghapus aset eksternal Leaflet yang tidak terpakai pada halaman dashboard agar loading di HP lebih ringan.

## Hasil & Verifikasi
- `php -l laporan_harian/guru/dashboard_guru.php`: `No syntax errors detected in laporan_harian/guru/dashboard_guru.php`
- Uji query read-only terhadap data riil `saas_data/school_001/laporan.db` (`test_dashboard_rekap.php`) lolos dan akurat.
