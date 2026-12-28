# Perbaikan False Error "Harap isi semua kolom wajib" saat Simpan Urutan DUK

- **Tanggal:** 2026-12-28 17:20 WIB
- **Berkas yang Diubah:**
  - [manage_guru_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/manage_guru_absensi.php)

## Akar Masalah
Handler tambah/edit user pada baris 157 hanya memeriksa `$_SERVER['REQUEST_METHOD'] === 'POST'` tanpa mengecualikan aksi POST lain (`save_sort_order`, `approve_face`, `reject_face`, `reset_face`, `delete`). Akibatnya saat menekan **`Simpan Urutan`**, banner hijau berhasil dan banner merah `Harap isi semua kolom wajib.` tampil bersamaan.

## Perbaikan
Menambahkan pengecualian `!isset($_POST['save_sort_order'])`, `!isset($_POST['approve_face'])`, `!isset($_POST['reject_face'])`, `!isset($_POST['reset_face'])`, dan `!isset($_POST['delete'])` pada handler tambah/edit user.

## Hasil & Verifikasi
- `php -l laporan_harian/admin/manage_guru_absensi.php`: `No syntax errors detected in laporan_harian/admin/manage_guru_absensi.php`
