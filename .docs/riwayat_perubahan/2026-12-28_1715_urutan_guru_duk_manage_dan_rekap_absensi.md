# Urutan Guru DUK (`sort_order`) pada `manage_guru_absensi.php` & `rekap_absensi.php`

- **Tanggal:** 2026-12-28 17:15 WIB
- **Berkas yang Diubah:**
  - [db_connect.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/config/db_connect.php)
  - [manage_guru_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/manage_guru_absensi.php)
  - [rekap_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php)

## Ringkasan Perubahan
- **`db_connect.php`**: Menambahkan migrasi kolom aditif aman `sort_order INTEGER DEFAULT 0` pada tabel `users`.
- **`manage_guru_absensi.php`**:
  - Menambahkan handler `POST save_sort_order` (terproteksi CSRF) untuk menyimpan nomor urut DUK setiap guru/admin dalam satu transaksi database.
  - Mengubah query daftar akun agar mengurutkan berdasarkan `CASE WHEN COALESCE(sort_order, 0) > 0 THEN 0 ELSE 1 END ASC, COALESCE(sort_order, 0) ASC, id ASC` (guru yang sudah diberi urutan DUK tampil paling atas sesuai nomor, guru baru yang belum diatur `0` berada di bagian bawah berdasar `id ASC`).
  - Menambahkan kolom **`Urut DUK`** (input angka + tombol geser **`↑` / `↓`** otomatis menomori ulang) dan tombol **`Simpan Urutan`** di header tabel.
- **`rekap_absensi.php`**:
  - Mengambil `sort_order` dan mengurutkan `$guru_users`, `$daily_summary`, serta `$summary` menggunakan comparator `$sortByDuk` (menggantikan `uksort(..., 'strnatcasecmp')` berdasarkan `username`), sehingga urutan di layar dan hasil cetak rekap absensi **selalu sama persis** dengan `manage_guru_absensi.php`.

## Hasil & Verifikasi
- `php -l` lolos pada seluruh 3 berkas PHP.
- Uji urutan `test_duk_sort.php` lolos (`PASS: DUK order=["m_guru","a_guru","z_guru","b_guru"]`, `users has sort_order=yes`).
