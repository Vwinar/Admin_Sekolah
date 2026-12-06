# Sinkronisasi Otomatis Input `jumlah_hari` dengan Bulan Terpilih (Opsi 1)

- **Tanggal:** 2026-12-06 15:50 WIB
- **Status:** Selesai & Terverifikasi (GREEN)

## Latar Belakang
Saat admin mengganti filter bulan pada [rekap_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php) maupun [daily_recap.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/daily_recap.php), input `jumlah_hari` sebelumnya tetap menyimpan nilai bulan lama sehingga harus diubah manual dan rawan merender tanggal di luar kalender bulan tersebut (mis. 30–31 Februari).

## Berkas yang Diubah
- [rekap_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php) `[DIUBAH]` — Menghitung `$days_in_month` dari `$month_filter . '-01'`, melakukan clamp `$jumlah_hari` dan `$jumlah_hari_int` ke `1..$days_in_month` (mengganti batas keras `31`), serta menambahkan `min="1" max="<?= $days_in_month ?>"` pada input `jumlah_hari`.
- [admin_rekap_absensi.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/js/admin_rekap_absensi.js) `[DIUBAH]` — Menambahkan listener `change` pada `input[name="month"]` yang otomatis memperbarui nilai dan batas `max` pada `input[name="jumlah_hari"]` menggunakan `new Date(y, m, 0).getDate()` (mendukung tahun kabisat).
- [daily_recap.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/daily_recap.php) `[DIUBAH]` — Menerapkan clamp `$days_in_month`, atribut `min`/`max` dinamis, serta sinkronisasi otomatis JavaScript yang konsisten saat filter bulan diganti.
- [test_rekap_auto_days.php](file:///c:/xampp/htdocs/warukulon/tests/test_rekap_auto_days.php) `[BARU]` — Test verifikasi sinkronisasi otomatis dan clamp `$days_in_month` pada `rekap_absensi.php`, `admin_rekap_absensi.js`, dan `daily_recap.php`.

## Hasil & Verifikasi
- Penambahan proteksi backend `prev_month` pada `rekap_absensi.php` & `daily_recap.php`, cache-busting `?v=filemtime(...)` pada `admin_rekap_absensi.js`, serta event `input` + `change` agar perpindahan dari bulan pendek (mis. Feb 28) ke bulan panjang (Jan 31) selalu reset otomatis ke 31 meski JS ter-cache browser.
- `php -l laporan_harian/admin/rekap_absensi.php` & `laporan_harian/utils/daily_recap.php`: `No syntax errors detected`
- `node --check laporan_harian/admin/js/admin_rekap_absensi.js`: exit 0
- `php tests/test_rekap_auto_days.php`: **10 passed, 0 failed** (berbalik dari 7 passed, 3 failed)
- `php tests/test_rekap_sunday_logic.php`: **ALL ASSERTIONS PASSED! STATUS: GREEN (100% PASS)**
