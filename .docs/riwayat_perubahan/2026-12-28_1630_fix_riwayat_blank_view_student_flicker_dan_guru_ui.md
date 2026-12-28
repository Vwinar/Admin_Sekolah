# Perbaikan Bug Blank `riwayat.php`, Modal Berkedip `view_student.php`, & Penyelarasan `dashboard_guru.php`, `laporan_baru.php`, `administrasi.php`

- **Tanggal:** 2026-12-28 16:30 WIB
- **Berkas yang Diubah:**
  - [riwayat.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/riwayat.php)
  - [dashboard_guru.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/dashboard_guru.php)
  - [laporan_baru.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/laporan_baru.php)
  - [administrasi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/administrasi.php)
  - [view_student.php](file:///c:/xampp/htdocs/warukulon/linum/admin/view_student.php)

## Ringkasan Akar Penyebab & Perbaikan
1. **`riwayat.php` kosong saat pertama dibuka:** Baris 95 sebelumnya memakai `in_array($_GET['tab'] ?? 'tab1', ..., true) ? $_GET['tab'] : 'tab1'` yang menghasilkan `null` dan warning `Undefined array key "tab"` ketika `?tab` tidak dikirim, sehingga tidak ada tab/panel yang mendapat kelas `active`. Diperbaiki menggunakan `$rawTab = $_GET['tab'] ?? 'tab1';`, plus memuat `admin_antislop.css` di `<head>` dan merapikan gaya active tab & aksi.
2. **`linum/admin/view_student.php?id=47` berkedip-kedip:** Modal `#deleteSummaryModal...` diletakkan di dalam `<td>` dalam `.card` sementara `.card:hover` memiliki `transform: translateY(-5px)`, yang menciptakan *stacking context / containing block* baru bagi elemen `position: fixed` sehingga modal terjebak/berkedip di belakang backdrop. Diperbaiki dengan memindahkan konfirmasi hapus menjadi **1 reusable modal di luar `.card`**, menghapus `transform` hover & bayangan pada `.card`, menambahkan `AND user_id = ?` pada query `DELETE`, mengganti avatar `ui-avatars.com` dengan monogram lokal `#e6f1f4`/`#134e5c`, dan merapikan KPI menjadi 1 *stats-strip* datar tanpa ikon besar/uppercase.
3. **`dashboard_guru.php`:** Memuat `admin_antislop.css` di `<head>`, mengganti 3 KPI card `border-top: 4px` menjadi 1 *stats-strip* datar rata kiri (`tabular-nums`), menerjemahkan label status ke bahasa Indonesia baku (`Disetujui`, `Menunggu`, `Perlu Revisi`, `Ditolak`), mengganti tombol hitam `LIHAT` menjadi tombol outline `Lihat`, menambah tautan `Lihat semua`, dan menggunakan `mb_strimwidth()` untuk pemotongan UTF-8 aman.
4. **`laporan_baru.php`:** Menambahkan `admin_antislop.css` di `<head>` agar konsisten dan bebas FOUC.
5. **`administrasi.php`:** Memuat `admin_antislop.css` & FontAwesome 6.4.0 di `<head>`, mengganti variabel CSS undefined (`--border-color`, `--primary-color`, `--text-dark`), menghapus kotak ikon `#eef2ff`, hover `translateY(-2px)`, dan `box-shadow` pada kartu & tabel.

## Verifikasi
- `php -l` lulus pada kelima berkas tanpa error.
- Pengujian unit logika `$activeTab` mengonfirmasi `[] => tab1`, `["tab"=>"tab2"] => tab2`, `["tab"=>"invalid"] => tab1` tanpa warning.
- `audit_scan.js`: 0 `purple:`, 0 `grad:`, 0 `glass:`, 0 `borderL:`, 0 `upper:`, 0 `emoji:` pada kelima berkas.
