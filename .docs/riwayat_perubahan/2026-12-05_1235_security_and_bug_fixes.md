# Audit Keamanan & Perbaikan Bug Menyeluruh

**Tanggal:** 2026-12-05  
**Latar Belakang:** Dilakukan audit menyeluruh terhadap seluruh modul aplikasi (`config/`, `api/`, `login.php`, `index.php`, `Journal/`, `linum/`, `superadmin/`, `laporan_harian/`) dan ditemukan beberapa celah keamanan kritis, bug otorisasi/IDOR, SQL injection, unrestricted file upload, XSS, serta bug logika.

## Berkas yang Diubah

- **Root & Konfigurasi Inti**
  - [.htaccess](file:///C:/xampp/htdocs/warukulon/.htaccess) — Menambahkan proteksi file `.db`/`.sqlite`/`.sql`/`.log` untuk Apache 2.4 & 2.2.
  - [config/app.php](file:///C:/xampp/htdocs/warukulon/config/app.php) — Menambahkan session cookie hardening (`use_strict_mode`, `httponly`, `samesite=Lax`), helper CSRF (`csrf_token`, `csrf_field`, `verify_csrf_token`, `require_csrf_token`), validasi upload (`validate_uploaded_image`, `validate_uploaded_document`), dan `haversine_meters()`.
  - [config/auth_cookie.php](file:///C:/xampp/htdocs/warukulon/config/auth_cookie.php) — Memperbaiki timezone UTC (`gmdate`), menambah `session_regenerate_id(true)`, dan memvalidasi `validate_school_access()` saat auto-login remember-me.
  - [config/tenant.php](file:///C:/xampp/htdocs/warukulon/config/tenant.php) — Menolak `school_id` tidak valid di `get_school_db_path()`, memvalidasi `school_code` di `provision_school_database()`, memperbarui `.htaccess` tenant ke Apache 2.4, dan memperbaiki dead code di `is_username_exists_globally()`.
  - [login.php](file:///C:/xampp/htdocs/warukulon/login.php) — Menghapus eksposur password plaintext di DOM multi-account picker, menambah CSRF & `session_regenerate_id(true)`, memvalidasi `validate_school_access()`, memperbaiki opsi dropdown Superadmin, merender `$info_msg`, dan mencegah DOM XSS pada `logoUrl`.
  - [index.php](file:///C:/xampp/htdocs/warukulon/index.php) — Memperbaiki parameter `event` pada `switchPortal()`.
  - [api/check_username.php](file:///C:/xampp/htdocs/warukulon/api/check_username.php) — Mewajibkan sesi terautentikasi.

- **Modul `Journal/`**
  - [Journal/add_subjects.php](file:///C:/xampp/htdocs/warukulon/Journal/add_subjects.php) — Mewajibkan sesi `admin`.
  - [Journal/db.php](file:///C:/xampp/htdocs/warukulon/Journal/db.php) — Menambahkan whitelist kolom pada `getDistinctValues()`.
  - [Journal/get_templates.php](file:///C:/xampp/htdocs/warukulon/Journal/get_templates.php) — Validasi `subject` tidak kosong.
  - [Journal/index.php](file:///C:/xampp/htdocs/warukulon/Journal/index.php) — Memperbaiki key array `array_values(array_intersect(...))`, null-safe `$_SESSION['full_name']`, escaping XSS pada `$error`, `loadTemplates()`, `showDeleteModal()`, dan `mb_substr` sebelum `htmlspecialchars`.
  - [Journal/print.php](file:///C:/xampp/htdocs/warukulon/Journal/print.php) — Menyaring berdasarkan `assigned_class` dan membatasi rentang loop tanggal.

- **Modul `linum/`**
  - [linum/functions.php](file:///C:/xampp/htdocs/warukulon/linum/functions.php) — Menghapus auto-login `user_id = 1` pada `ensureSession()` dan memperbaiki `checkLogin()`/`checkRole()`.
  - [linum/index.php](file:///C:/xampp/htdocs/warukulon/linum/index.php) — Mengarahkan melalui `ensureSession()` alih-alih redirect ke `setup_sqlite.php` yang tidak ada.
  - [linum/admin/edit_user.php](file:///C:/xampp/htdocs/warukulon/linum/admin/edit_user.php) & [linum/admin/manage_users.php](file:///C:/xampp/htdocs/warukulon/linum/admin/manage_users.php) — Membatasi `guru` hanya ke `siswa` di kelasnya dan mencegah eskalasi role ke `admin`.
  - [linum/admin/manage_db.php](file:///C:/xampp/htdocs/warukulon/linum/admin/manage_db.php) — Membatasi akses hanya untuk `admin`.
  - [linum/admin/view_literasi_numerasi.php](file:///C:/xampp/htdocs/warukulon/linum/admin/view_literasi_numerasi.php) & [linum/admin/view_summary.php](file:///C:/xampp/htdocs/warukulon/linum/admin/view_summary.php) — Menambah validasi kepemilikan kelas untuk `guru`.
  - [linum/admin/manage_books.php](file:///C:/xampp/htdocs/warukulon/linum/admin/manage_books.php), [linum/admin/edit_book.php](file:///C:/xampp/htdocs/warukulon/linum/admin/edit_book.php), [linum/admin/profile.php](file:///C:/xampp/htdocs/warukulon/linum/admin/profile.php), [linum/siswa/edit_profile.php](file:///C:/xampp/htdocs/warukulon/linum/siswa/edit_profile.php) — Memperketat validasi upload PDF/gambar.
  - [linum/admin/get_book_pdf.php](file:///C:/xampp/htdocs/warukulon/linum/admin/get_book_pdf.php) & [linum/siswa/get_book_pdf.php](file:///C:/xampp/htdocs/warukulon/linum/siswa/get_book_pdf.php) — Memperbaiki pengecekan `realpath` dengan trailing separator dan ekstensi `.pdf`.
  - [linum/admin/sidebar.php](file:///C:/xampp/htdocs/warukulon/linum/admin/sidebar.php), [linum/admin/literasi_numerasi.php](file:///C:/xampp/htdocs/warukulon/linum/admin/literasi_numerasi.php), [linum/admin/view_student.php](file:///C:/xampp/htdocs/warukulon/linum/admin/view_student.php), [linum/siswa/literasi_numerasi.php](file:///C:/xampp/htdocs/warukulon/linum/siswa/literasi_numerasi.php) — Memperbaiki path foto profil, query tabel `literasi`, posisi inisialisasi CSRF, serta sanitasi DOM/URL.

- **Modul `superadmin/`**
  - [superadmin/reports.php](file:///C:/xampp/htdocs/warukulon/superadmin/reports.php) — Memperbaiki SQL injection filter tanggal menggunakan prepared statement.
  - [superadmin/migrate.php](file:///C:/xampp/htdocs/warukulon/superadmin/migrate.php) — Menyelaraskan format `school_\d{3,6}`, menutup `$testDb` sebelum `move_uploaded_file()`, menginisialisasi `laporan.db` dengan `init_laporan_db()`, dan menghapus blok preview duplikat.
  - [superadmin/schools.php](file:///C:/xampp/htdocs/warukulon/superadmin/schools.php) — Menambahkan CSRF, memperbaiki penghapusan `.htaccess` sebelum `rmdir()`, escaping XSS, dan argumen `confirmDelete()`.
  - [superadmin/reset_password.php](file:///C:/xampp/htdocs/warukulon/superadmin/reset_password.php) — Memvalidasi `school_code` agar tidak fallback ke `default` dan escaping output XSS.

- **Modul `laporan_harian/`**
  - [laporan_harian/utils/serve_pdf.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/utils/serve_pdf.php) & [laporan_harian/utils/get_pdf_content.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/utils/get_pdf_content.php) — Mengaktifkan autentikasi sesi, mengunci path ke `uploads/` via `realpath`, dan membatasi ekstensi `.pdf`.
  - [laporan_harian/utils/check_env.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/utils/check_env.php) — Mewajibkan sesi `admin` / `superadmin`.
  - [laporan_harian/utils/attendance_logic.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/utils/attendance_logic.php) — Validasi gambar upload/base64, perhitungan jarak Haversine di server, dan guard durasi auto-pulang.
  - [laporan_harian/utils/daily_recap.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/utils/daily_recap.php) & [laporan_harian/utils/cleanup_photos.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/utils/cleanup_photos.php) — `ON CONFLICT` untuk hari libur, `json_encode` untuk toast, dan perbaikan hitungan `deleted_files`.
  - [laporan_harian/print/get_notulen_print.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/print/get_notulen_print.php), [get_pembinaan_print.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/print/get_pembinaan_print.php), [get_supervisiakademik_print.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/print/get_supervisiakademik_print.php) — Menambahkan pengecekan autentikasi & kepemilikan data.
  - [laporan_harian/guru/administrasi.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/guru/administrasi.php), [absen_siswa.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/guru/absen_siswa.php), [laporan_detail.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/guru/laporan_detail.php), [profil.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/guru/profil.php), [absensi.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php) — Menambahkan scoping kelas/kepemilikan (anti-IDOR), validasi upload base64 & JSON descriptor, dan `json_encode` config JS.
  - [laporan_harian/admin/reset_absensi_data.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/admin/reset_absensi_data.php), [clear_uploads_absensi.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/admin/clear_uploads_absensi.php), [manage_guru_absensi.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/admin/manage_guru_absensi.php), [monitoring.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/admin/monitoring.php), [admin_absensi.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/admin/admin_absensi.php), serta JS terkait — Mengubah endpoint destruktif dari `GET` menjadi `POST` + CSRF dan cascade delete user.
  - [laporan_harian/admin/admin_master_plan.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/admin/admin_master_plan.php), [rekap_absensi.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php), [admin_settings.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/admin/admin_settings.php), [settings_absensi.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/admin/settings_absensi.php), [admin_administrasi_managedata.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/admin/admin_administrasi_managedata.php), [admin_supervisi_akademik.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/admin/admin_supervisi_akademik.php), [users.php](file:///C:/xampp/htdocs/warukulon/laporan_harian/admin/users.php), [admin_rekap_absensi.js](file:///C:/xampp/htdocs/warukulon/laporan_harian/admin/js/admin_rekap_absensi.js) — Memperbaiki bug edit ruangan, `tanggal_cetak`, `settings` row check, validasi upload, dan XSS.

## Hasil & Verifikasi
- Validasi sintaks PHP (`php -l`) pada seluruh berkas PHP setelah edit terakhir: **Total PHP syntax errors: 0**.
