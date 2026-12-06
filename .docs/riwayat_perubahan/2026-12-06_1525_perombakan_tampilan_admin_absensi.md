# Perombakan Tampilan `admin_absensi.php` (Anti-AI-Slop — Framed Sheet)

**Tanggal:** 2026-12-06  
**Latar Belakang:** Halaman `laporan_harian/admin/admin_absensi.php` sebelumnya masih memuat sidebar gradien hijau tua, banner hero gradien dengan 2 lingkaran blur dekoratif (`blur-2xl`/`blur-xl`), 4 kartu KPI berborder kiri warna-warni & kotak ikon berwarna, 4 kartu navigasi berikon kotak berwarna, serta 2 tombol FAB melayang untuk aksi destruktif (kosongkan uploads & reset database).

## Berkas yang Diubah
- [laporan_harian/admin/admin_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_absensi.php) `[DIUBAH]` — Perombakan total ke sistem desain *Framed Sheet* (`#f5f7f6` + `#ffffff`, `IBM Plex Sans`, aksen teal `#1b6c80`, tombol primer `#131416`):
  - Sidebar terang netral seragam dengan `rekap_absensi.php`.
  - Menghapus banner hero gradien & lingkaran blur, diganti baris judul datar `Dashboard Presensi` + ringkasan angka kehadiran hari ini.
  - Mengganti 4 kartu KPI berwarna menjadi *Divided 4-Column Hairline KPI Strip* berbasis tipografi `tabular-nums`.
  - Mengganti 4 kartu berikon kotak berwarna menjadi daftar direktori modul datar beraturan.
  - Memindahkan 2 aksi destruktif dari FAB melayang ke seksi khusus **Pemeliharaan & Reset Data** di bagian bawah halaman, dengan modal konfirmasi datar bebas `backdrop-blur` sambil mempertahankan 100% `window.CSRF_TOKEN` dan handler `js/admin_absensi.js`.

## Hasil & Verifikasi
- `php -l laporan_harian/admin/admin_absensi.php`: **No syntax errors detected**.
- `php tests/test_admin_audit.php`: **25 passed, 0 failed**.
- Verifikasi render CLI `admin_absensi.php`: `12800+ bytes`, bebas gradien, bebas blur, bebas FAB melayang, `window.CSRF_TOKEN` & kedua modal konfirmasi utuh.
