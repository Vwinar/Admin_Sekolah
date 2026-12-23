# Sinkronisasi Kalender Libur Nasional Indonesia & Cuti Bersama

- **Tanggal:** 2026-12-23 13:12
- **Judul:** Tambah Dataset Libur Indonesia (2025–2027), Sinkronisasi Otomatis, dan UI Kelola Libur di Rekap Absensi

## Latar Belakang
Admin membutuhkan sinkronisasi cepat hari libur nasional Indonesia dan cuti bersama (misal 25 Desember Natal & cuti bersama) agar otomatis ditandai libur di rekap absensi dan dilewati oleh fitur `auto_absen`.

## Berkas yang Diubah
- [laporan_harian/config/indonesia_holidays.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/config/indonesia_holidays.php) — `[BARU]` Dataset Hari Libur Nasional & Cuti Bersama Indonesia (SKB 3 Menteri) tahun 2025, 2026, dan 2027 dengan label singkat ramah cetak.
- [laporan_harian/utils/auto_absen_helper.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/auto_absen_helper.php) — Menambahkan `ensureHolidaysTable()`, `syncIndonesiaHolidays()`, `addCustomHoliday()`, dan `deleteHoliday()`. Saat tanggal libur ditambahkan/disinkronkan, record `attendance` ber-`keterangan = 'Hadir Otomatis (Privilege)'` pada tanggal tersebut otomatis dibersihkan.
- [laporan_harian/admin/rekap_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php) — Menambahkan endpoint POST (`sync_indonesia_holidays`, `add_holiday`, `delete_holiday`), tombol **Libur Nasional**, dan modal kelola/sinkron hari libur beserta opsi sertakan cuti bersama.
- [tests/test_indonesia_holidays.php](file:///c:/xampp/htdocs/warukulon/tests/test_indonesia_holidays.php) — `[BARU]` Pengujian regresi sinkronisasi libur nasional, cuti bersama, pembersihan `auto_absen`, serta tambah/hapus libur manual.

## Hasil & Verifikasi
- `php -l` lolos tanpa error pada seluruh 4 berkas PHP.
- `php tests/test_indonesia_holidays.php` → `Summary: 9 passed, 0 failed.`
- `php tests/test_auto_absen_privilege.php` → `Summary: 7 passed, 0 failed.`
- `php tests/test_tenant_constant_order.php` → `Summary: 4 passed, 0 failed.`
