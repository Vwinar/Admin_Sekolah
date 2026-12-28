# Perbaikan Sidebar Mobile Terbuka Otomatis & KPI Absen 1 Baris di `dashboard_guru.php`

- **Tanggal:** 2026-12-28 16:45 WIB
- **Berkas yang Diubah:**
  - [user_sidebar.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/layout/user_sidebar.php)
  - [dashboard_guru.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/dashboard_guru.php)

## Akar Masalah
1. **Sidebar otomatis terbuka di HP saat selesai login**: Pada [style.css](file:///c:/xampp/htdocs/warukulon/laporan_harian/assets/style.css#L633-L672), di viewport `<= 768px` drawer `.sidebar` tampil (`translateX(0)`) beserta backdrop gelap secara default kecuali `.dashboard-layout` memiliki kelas `sidebar-collapsed`. Sebelumnya JS hanya menambahkan `sidebar-collapsed` jika `localStorage.sidebarCollapsed === 'true'` dari desktop.
2. **Ikon hamburger terbalik menjadi `X` saat drawer tertutup**: Saat menambahkan `sidebar-collapsed`, JS ikut menambahkan kelas `active` pada `#sidebarToggle`.
3. **KPI Absen Bulanan memakan 2 baris di HP**: `.rekap-grid` sebelumnya beralih ke `2×2` dengan teks tambahan yang memakan ruang vertikal di layar sempit.

## Ringkasan Perubahan
- **`user_sidebar.php`**: Menambahkan skrip inisialisasi sinkron 7 baris setelah `</aside>` agar di layar `<= 768px` sidebar **selalu tertutup sejak render pertama** (tanpa flash / overlay setelah login di seluruh halaman guru).
- **`dashboard_guru.php`**:
  - Memperbaiki sinkronisasi ikon hamburger (`syncSidebarToggleIcon()`): menampilkan `X` hanya ketika drawer terbuka di HP, dan `☰` saat tertutup; serta tidak mencampur state collapse HP ke `localStorage` desktop.
  - Mengubah `.rekap-grid` agar tetap **1 baris (4 kolom: `Hadir`, `Telat`, `Izin`, `DL`)** di HP dengan tinggi kompak, angka tabular jelas, dan strip status hari ini satu baris rapi (`Belum absen hari ini` | `Buka absensi →`).
  - Merapikan kontrol navigasi bulan dan kartu **Laporan terakhir** di HP (topik 1 baris terpotong rapi, tombol `Lanjutkan` & `Lihat` sejajar).

## Hasil & Verifikasi
- `php -l laporan_harian/layout/user_sidebar.php`: `No syntax errors detected in laporan_harian/layout/user_sidebar.php`
- `php -l laporan_harian/guru/dashboard_guru.php`: `No syntax errors detected in laporan_harian/guru/dashboard_guru.php`
