# Perbaikan Pengurutan Username Natural Case-Insensitive pada Rekap Absensi

- **Tanggal:** 2026-12-23 13:06
- **Judul:** Gunakan `uksort(..., 'strnatcasecmp')` pada Rekap Absensi Guru

## Latar Belakang
Pada `rekap_absensi.php`, username yang menggunakan huruf kapital/kecil atau angka (mis. `KBN010` vs `kbn009`) sebelumnya terurut berdasarkan ASCII (`ORDER BY username` & `ksort()`), sehingga `KBN010` muncul di atas `kbn009`.

## Berkas yang Diubah
- [laporan_harian/admin/rekap_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php) — Mengurutkan `$guru_users`, `$daily_summary`, dan `$summary` menggunakan `uksort(..., 'strnatcasecmp')` agar urutan username natural dan case-insensitive di semua tab dan halaman cetak.

## Hasil & Verifikasi
- `php -l laporan_harian/admin/rekap_absensi.php` → `No syntax errors detected`.
- Verifikasi `uksort($a, 'strnatcasecmp')` pada `['KBN010', 'kbn009', 'kbn001', 'kbn10', 'kbn9']` menghasilkan `kbn001,kbn009,KBN010,kbn9,kbn10`.
