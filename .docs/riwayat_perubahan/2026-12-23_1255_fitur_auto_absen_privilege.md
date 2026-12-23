# Fitur Privilege Absen Otomatis untuk Akun Tanpa Perangkat (Penjaga)

- **Tanggal:** 2026-12-23 12:55
- **Judul:** Tambah Privilege `auto_absen` & Lazy Auto-Fill Rekap Absensi

## Latar Belakang
Admin membutuhkan privilege khusus untuk akun penjaga/staf yang tidak memiliki perangkat agar kehadiran (jam datang & jam pulang acak wajar di hari efektif) terisi otomatis mengikuti jadwal sekolah dan tampil normal pada rekap maupun halaman cetak.

## Berkas yang Diubah
- [laporan_harian/utils/auto_absen_helper.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/auto_absen_helper.php) — `[BARU]` Helper `syncAutoAbsenForMonth()` yang mengisi `attendance` untuk user `role = 'guru'` dengan `auto_absen = 1` pada hari efektif sampai hari ini (melewati Minggu, tabel `holidays`, tanggal izin/DL approved, serta tidak menimpa record manual). Jam masuk diacak 0–15 menit sebelum/tepat `settings.waktu_masuk`, jam pulang diacak 0–15 menit sesudah/tepat `settings.waktu_pulang`, lengkap dengan `durasi`.
- [laporan_harian/config/db_connect.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/config/db_connect.php) — Menambahkan migrasi kolom `auto_absen INTEGER DEFAULT 0` pada tabel `users`.
- [laporan_harian/admin/users.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/users.php) — Membersihkan sisa HTML yang menyebabkan parse error di blok POST, menyimpan `auto_absen` pada `add` dan `edit`, menambahkan checkbox privilege di form Tambah & Edit User, serta menampilkan badge `Auto` pada daftar pengguna.
- [laporan_harian/admin/js/admin_users.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/js/admin_users.js) — Memperbarui `toggleSiswaFields()` dan `openEditModal()` untuk menangani status checkbox `auto_absen`.
- [laporan_harian/admin/rekap_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php) — Memanggil `syncAutoAbsenForMonth()` sebelum mengambil data `attendance` sehingga jam datang & pulang langsung tampil di layar dan halaman cetak.
- [tests/test_auto_absen_privilege.php](file:///c:/xampp/htdocs/warukulon/tests/test_auto_absen_privilege.php) — `[BARU]` Pengujian regresi fungsi `syncAutoAbsenForMonth()`.

## Hasil & Verifikasi
- `php -l` lolos tanpa error pada seluruh 5 berkas PHP yang diubah/ditambahkan.
- `php tests/test_auto_absen_privilege.php` → `Summary: 7 passed, 0 failed.`
- `php tests/test_tenant_constant_order.php` → `Summary: 4 passed, 0 failed.`
