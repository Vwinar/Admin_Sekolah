# Perbaikan Alur Multi-Mapel Harian & Rencana Besok Mandiri

- **Tanggal:** 2026-12-28 16:25 WIB
- **Berkas yang Diubah:**
  - [db_connect.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/config/db_connect.php)
  - [laporan_baru.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/laporan_baru.php)
  - [riwayat.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/riwayat.php)
  - [laporan_detail.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/laporan_detail.php)
  - [monitoring.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/monitoring.php)
  - [review_laporan.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/review_laporan.php)

## Latar Belakang
Guru dapat mengajar beberapa mapel dalam satu hari (misal 4 mapel = 4 sesi laporan), dan setiap sesi perlu tetap terlihat serta dapat dilanjutkan dalam satu alur (`Rencana Hari Ini → KBM Hari Ini → Evaluasi Diri → Rencana Besok`). Sementara itu, Rencana Besok harus bebas memilih tanggal, mata pelajaran, dan kelas tanpa menimpa data laporan hari ini.

## Ringkasan Perubahan
- **`db_connect.php`**: Menambahkan migrasi kolom otomatis aman (`next_plan_date`, `next_plan_subject`, `next_plan_class`) pada tabel `reports` agar berjalan otomatis di seluruh tenant SaaS maupun database default.
- **`laporan_baru.php`**:
  - Menghapus pembatasan `$showOnlyOne` sehingga ke-4 tab selalu terlihat dan dapat dilanjutkan dalam satu alur.
  - Menambahkan strip **Sesi Laporan** di atas form yang menampilkan seluruh laporan guru pada tanggal aktif (contoh: 4 mapel lengkap dengan `Jam ke-X`, kelas, progres `X/4`, serta penanda tahap `Rencana`, `KBM`, `Evaluasi`, `Besok`) + tombol `+ Tambah Mapel Baru`.
  - Memisahkan penyimpanan Tab 4 (`Rencana Besok`) ke `next_plan_date`, `next_plan_subject`, dan `next_plan_class` agar tidak pernah menimpa `report_date`, `subject`, maupun `class_name` laporan hari ini.
  - Saat Tab 1 disimpan dan `material_taught` masih kosong, header laporan (`report_date`, `subject`, `class_name`) ikut tersinkronisasi; Tab 2 & Tab 3 mem-prefill `subject`/`class_name` dari `plan_subject`/`plan_class`.
  - Menambahkan indikator cek/kosong pada tiap tombol tab dan subjudul konteks sesi aktif.
- **`riwayat.php`**:
  - Mengurutkan laporan per tanggal terbaru, lalu `Jam ke-X` menaik.
  - Menambahkan tombol `+ Buat Laporan` di header.
  - Menampilkan `Jam ke-X` di Tab 1 & Tab 2 serta tombol **`Lanjutkan`** otomatis menuju tab pertama yang belum terisi.
  - Memperbarui Tab 4 (`Rencana Besok`) agar menampilkan `Target Tanggal & Mapel` dari kolom `next_plan_*` (dengan fallback data lama).
- **`laporan_detail.php`**:
  - Menjaga status dan komentar admin tetap terikat pada `id` laporan yang sedang dibuka (tidak lagi menarik komentar dari laporan mapel lain di tanggal yang sama).
  - Menambahkan tombol **`Lanjutkan`** bagi guru jika laporan belum lengkap dan menampilkan `plan_time` di subjudul.
  - Menampilkan metadata `Target tanggal besok`, `Mata pelajaran besok`, dan `Kelas besok` pada Tab 4.
- **`admin/monitoring.php` & `admin/review_laporan.php`**:
  - Memperbaiki tabrakan multi-mapel di sisi admin: `monitoring.php` kini menampilkan setiap sesi laporan secara terpisah lengkap dengan `Mapel · Kelas · Jam ke-X` dan pencarian mencakup mapel/kelas/jam; hapus hanya menghapus sesi laporan tersebut.
  - `review_laporan.php` tidak lagi menggabungkan semua laporan guru di tanggal yang sama menjadi satu objek; ditambahkan switcher **Sesi lain guru ini pada tanggal yang sama** agar admin dapat mereview ke-4 mapel secara independen tanpa tertimpa.

## Hasil & Verifikasi
- `php -l` dijalankan pada 6 berkas PHP yang diubah (lolos tanpa error).
- Uji fungsional SQLite terisolasi (`test_multi_mapel.php`) membuktikan 4 sesi mapel pada tanggal yang sama tetap terpisah, terurut `Jam ke-1..7`, dan penyimpanan Rencana Besok berbeda tanggal/mapel/kelas tidak menimpa `report_date`, `subject`, maupun `class_name` laporan hari ini.
