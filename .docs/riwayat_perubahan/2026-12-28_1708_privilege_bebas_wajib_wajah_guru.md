# Privilege Bebas Wajib Wajah / Foto (Sementara atau Tanpa Batas Waktu)

- **Tanggal:** 2026-12-28 17:08 WIB
- **Berkas yang Diubah:**
  - [db_connect.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/config/db_connect.php)
  - [users.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/users.php)
  - [admin_users.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/js/admin_users.js)
  - [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php)
  - [attendance_logic.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/attendance_logic.php)

## Ringkasan Perubahan
- **`db_connect.php`**: Menambahkan migrasi kolom otomatis aman pada tabel `users` (`exempt_foto INTEGER DEFAULT 0`, `exempt_foto_until TEXT DEFAULT NULL`) serta helper `is_user_exempt_foto(?array $user, ?string $today = null): bool` (kosong = tanpa batas waktu / permanen hingga dinonaktifkan admin; terisi tanggal = aktif sampai tanggal tersebut inklusif).
- **`admin/users.php` & `admin/js/admin_users.js`**:
  - Menambahkan opsi **`Privilege Bebas Wajib Wajah / Foto (HP Rusak / Error)`** di form tambah & edit guru beserta input opsional **`Berlaku sampai tanggal (kosongkan = tanpa batas waktu)`**.
  - Menampilkan badge **`Bebas Wajah`** pada tabel user jika privilege sedang aktif (dengan tooltip batas tanggal atau `tanpa batas`).
  - Menambahkan cache-busting `filemtime` pada `js/admin_users.js`.
- **`guru/absensi.php` & `utils/attendance_logic.php`**:
  - Mengubah pengecekan wajib foto menjadi `($settings['wajib_foto'] ?? 0) == 1 && !$is_exempt_foto` di frontend (`$is_wajib_foto` + `window.ABSENSI_CONFIG.wajibFoto`) maupun backend (`absen_masuk` dan `izin`).
  - **Validasi GPS & radius sekolah tetap 100% wajib.**
  - Saat guru yang dikecualikan melakukan absen masuk tanpa foto ketika mode wajib foto sekolah aktif, `attendance.keterangan` dicatat sebagai `Tepat Waktu (Tanpa Wajah)` atau `Terlambat (Tanpa Wajah)` untuk transparansi rekap admin.

## Hasil & Verifikasi
- `php -l` lolos pada seluruh 4 berkas PHP yang diubah; `node --check` lolos pada `admin_users.js`.
- Uji helper `is_user_exempt_foto()` (`test_exempt_foto.php`): 7/7 skenario lolos (`normal_user`, `permanent_exempt`, `permanent_null`, `valid_today`, `valid_future`, `expired`, `bad_date_string`).
