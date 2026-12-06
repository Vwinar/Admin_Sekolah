# Perbaikan Bug Upsert Hari Libur / Paksa Jam & Penyelarasan UI `daily_recap.php`

- **Tanggal:** 2026-12-06 15:45 WIB
- **Status:** Selesai & Terverifikasi (GREEN)

## Latar Belakang
1. Pada [daily_recap.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/daily_recap.php), aksi tambah/edit hari libur sebelumnya memakai `INSERT ... ON CONFLICT(user_id, date) DO UPDATE` tanpa `try/catch` maupun transaksi. Pada SQLite versi lama (< 3.24) atau tabel yang belum memiliki `UNIQUE INDEX idx_attendance_user_date`, aksi ini melempar `PDOException` fatal ketika guru sudah memiliki data pada tanggal tersebut.
2. Pada mode Bulk Edit (`save_bulk_attendance`), apabila admin mengisi jam masuk/pulang tanpa mengubah dropdown `Status`, baris justru terhapus/terabaikan karena `empty($status)` dianggap Alpa.
3. Tampilan `daily_recap.php` masih menggunakan header gelap `bg-gray-900`, `shadow-2xl`, serta warna generik biru/hijau yang belum selaras dengan sistem desain **Eduvay Framed Sheet**.

## Berkas yang Diubah
- [daily_recap.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/daily_recap.php) `[DIUBAH]`
  - Menambahkan helper `upsertAttendanceRecord(PDO $db, ...)` berbasis `SELECT` + pembersihan duplikat + `UPDATE`/`INSERT` yang berjalan stabil di seluruh versi SQLite (dengan maupun tanpa `UNIQUE INDEX`).
  - Membungkus seluruh mutasi (`save_bulk_attendance`, `add_holiday_attendance`, `update_holiday_attendance`, `delete_holiday_attendance`) dengan transaksi database dan `try/catch`.
  - Memperbaiki mode Bulk Edit agar saat jam/keterangan diisi tanpa memilih status dropdown, status otomatis ditentukan (`Libur` untuk kode libur, `Hadir` untuk jam kerja).
  - Memperbaiki pencocokan `NULL` dengan `COALESCE(..., '')` pada query hapus, edit, dan AJAX `get_holiday_gurus`, serta memindahkan `require_once '../config/db_connect.php'` sebelum `session_start()`.
  - Merombak tampilan ke **Eduvay Framed Sheet** (`#f5f7f6` ground, `#ffffff` inset sheet, `#131416` primary ink/CTA, `#1b6c80` teal, `IBM Plex Sans` + `IBM Plex Mono`).
- [test_daily_recap_upsert.php](file:///c:/xampp/htdocs/warukulon/tests/test_daily_recap_upsert.php) `[BARU]`
  - Test reproduksi dan verifikasi (RED → GREEN) untuk skenario menimpa data guru eksisting saat input hari libur dan paksa jam, baik dengan maupun tanpa `UNIQUE INDEX`.

## Hasil & Verifikasi
- `php -l laporan_harian/utils/daily_recap.php`: `No syntax errors detected`
- `php tests/test_daily_recap_upsert.php`: **15 passed, 0 failed** (berbalik dari 1 passed, 7 failed)
- `php tests/test_admin_audit.php`: **25 passed, 0 failed**
- `php tests/test_rekap_sunday_logic.php`: **ALL ASSERTIONS PASSED! STATUS: GREEN (100% PASS)**
