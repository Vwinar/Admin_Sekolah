# Perbaikan Konteks Modal Di Luar Jangkauan (`Masuk` vs `Pulang`) pada Absensi Guru

- **Tanggal:** 2026-12-30 10:00 WIB
- **Judul:** Sembunyikan Shortcut Izin saat User Sudah Absen Masuk (Tab Pulang) & Perbaiki Tombol Cari Ulang Lokasi

## Latar Belakang
Ketika guru sudah absen masuk dan kemudian membuka tab **Pulang** di luar radius sekolah:
- Backend `attendance_logic.php` memang menolak `POST action=izin` untuk tanggal yang sudah ada absen masuk (`Anda sudah melakukan absensi pada tanggal tersebut.`), dan tab `Izin / DL` sudah di-`disabled`.
- Namun modal `#radiusWarningModal` tetap menampilkan tombol **"Ajukan Izin / Dinas Luar"** yang mem-bypass `disabled` tab lewat `switchToIzinFromRadius()`, serta tombol **"Cari Ulang Lokasi"** masih di-hardcode `setLocation('Masuk')`.

## Berkas yang Diubah
- [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php) — Menambahkan `id="radiusIzinBtn"`, `id="radiusActionHint"`, serta mengubah tombol **Cari Ulang Lokasi** ke `retryLocationFromRadius()`.
- [guru_absensi.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/js/guru_absensi.js) — Meneruskan `section` ke `showRadiusWarning(distance, section)`, menyembunyikan shortcut Izin dan menampilkan penjelasan ketika `section === 'Pulang'` (atau `tab_izin.disabled`), menambahkan `retryLocationFromRadius()`, serta mengamankan `switchToIzinFromRadius()` agar tidak mem-bypass tab Izin yang terkunci.
- [test_absensi_radius_modal_logic.php](file:///c:/xampp/htdocs/warukulon/tests/test_absensi_radius_modal_logic.php) — Test regresi baru untuk memverifikasi perilaku modal radius pada konteks `Masuk` vs `Pulang`.

## Hasil & Verifikasi
- `php -l laporan_harian/guru/absensi.php`: `No syntax errors detected`.
- `node --check laporan_harian/guru/js/guru_absensi.js`: `EXIT=0`.
- `php tests/test_absensi_radius_modal_logic.php`: sebelum perbaikan 9 failures (`RED`), sesudah perbaikan `Total failures: 0` (`GREEN`).
- `php tests/test_absensi_session_notice.php`: `Summary: 2 passed, 0 failed.`.
