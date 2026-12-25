# 2026-12-25 Optimasi Storage, Kompresi Foto, Auto-Prune 60 Hari & Isolasi Lintas Tenant

**Tanggal:** 2026-12-25 20:20

**Judul:** Optimasi Performa Absensi, Kompresi Gambar Server-Side (GD), Cron Cleanup Lintas Tenant (60 Hari), SQLite WAL & Index Tanggal, serta Penghapusan Kode Lama

**Latar Belakang:**
- Retensi foto absensi tetap dipertahankan **60 hari**.
- Library & model `face-api.js` sebelumnya selalu diunduh di `<head>` / `window.onload` meski guru hanya membuka tab `Rekap` atau wajah belum terdaftar.
- Jalur fallback `$_FILES['foto']` dan `school_logo` belum memiliki kompresi server-side, `acceptPhotoDirectly()` tidak mengosongkan `input.value`, dan `pending_face_photo` / `school_logo` lama tidak dihapus saat diganti.
- Aksi manual `clear_uploads_absensi.php` & `reset_absensi_data.php` memakai `glob("*.*")` pada folder bersama lintas tenant sehingga berisiko menghapus foto tenant lain.
- `school_003` masih memiliki 168 baris referensi foto basi (>60 hari) karena auto-prune sebelumnya hanya berjalan *lazy* saat halaman diakses guru.
- Panduan update VPS belum mengecualikan `laporan_harian/uploads`, `linum/uploads`, `Journal/journal.db`, dan `linum/database.sqlite`.

**Berkas yang Diubah / Dibuat / Dihapus:**
- [app.php](file:///c:/xampp/htdocs/warukulon/config/app.php) — `[DIUBAH]` Menambah helper `compress_and_save_image()` berbasis PHP GD (koreksi EXIF JPEG, resize proporsional, dukungan transparansi PNG/WebP).
- [cron_cleanup_photos.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/cron_cleanup_photos.php) — `[BARU]` Script CLI-only lintas tenant (retensi default 60 hari, opsi `--dry-run`, `--days=N`, `--clean-orphans` fail-closed).
- [attendance_logic.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/attendance_logic.php) — `[DIUBAH]` Fallback `$_FILES['foto']` pada `absen_masuk`, `absen_pulang`, dan `izin` kini dikompres ke JPEG maks 600×600 px q=70 via GD.
- [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php) — `[DIUBAH]` Menghapus tag `<script src="...face-api.js">` statis dari `<head>`.
- [guru_absensi.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/js/guru_absensi.js) — `[DIUBAH]` Muat library & model `face-api.js` on-demand hanya saat tab `Masuk`/`Pulang` dibuka dan wajah terdaftar; menambah `input.value = ''` pada `acceptPhotoDirectly()`.
- [profil.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/profil.php) — `[DIUBAH]` Menghapus `pending_face_photo` lama saat guru mengunggah ulang foto wajah pending.
- [settings_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/settings_absensi.php) — `[DIUBAH]` Kompres `school_logo` ke maks 512×512 px (pertahankan transparansi PNG/WebP) dan hapus file logo lama saat diganti.
- [clear_uploads_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/clear_uploads_absensi.php) — `[DIUBAH]` Hanya menghapus file yang direferensikan oleh DB tenant aktif serta meng-`NULL`-kan kolom foto di `attendance` dan `izin`.
- [reset_absensi_data.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/reset_absensi_data.php) — `[DIUBAH]` Hanya menghapus file yang direferensikan oleh DB tenant aktif sebelum `DELETE FROM attendance` & `izin`.
- [db_connect.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/config/db_connect.php) — `[DIUBAH]` Mengaktifkan `PRAGMA journal_mode = WAL;` dan menambahkan index `idx_attendance_date` serta `idx_izin_date`.
- [PANDUAN_UPDATE_VPS_WARUKULON.md](file:///c:/xampp/htdocs/warukulon/.docs/PANDUAN_UPDATE_VPS_WARUKULON.md) — `[DIUBAH]` Menambahkan `--exclude` untuk `laporan_harian/uploads`, `linum/uploads`, `Journal/journal.db`, dan `linum/database.sqlite`.
- `laporan_harian/guru/absensi_preview.php` & `laporan_harian/assets/blazeface/` — `[DIHAPUS]` Kode lama tidak terpakai (hemat ~1,85 MB di `assets/`).
- [test_absensi_session_notice.php](file:///c:/xampp/htdocs/warukulon/tests/test_absensi_session_notice.php), [test_laporan_harian_ui.php](file:///c:/xampp/htdocs/warukulon/tests/test_laporan_harian_ui.php), [test_no_hardcoded_school_name.php](file:///c:/xampp/htdocs/warukulon/tests/test_no_hardcoded_school_name.php) — `[DIUBAH]` Menghapus referensi `absensi_preview.php`.
- [test_storage_and_absensi_optimization.php](file:///c:/xampp/htdocs/warukulon/tests/test_storage_and_absensi_optimization.php) — `[BARU]` Regression test (RED 1/18 → GREEN 21/21).

**Pembersihan Lokal yang Dijalankan:**
- `cron_cleanup_photos.php --days=60 --clean-orphans`: **168 record basi di `school_003` di-NULL-kan**, **7 file orphan di `uploads/absensi/`** dan **3 file orphan di `uploads/face_references/`** dihapus (total 10 file orphan).
- **2 PNG duplikat orphan** (`6a2522b8dac23_Logo-Tut-Wuri-Handayani-PNG-Warna.png` & `6a2522c03eee1_Logo-Tut-Wuri-Handayani-PNG-Warna.png`, 385,8 KB) dihapus.
- **Catatan kendala**: `laporan_harian/uploads/6ae8038bc1e76_Gemini_Generated_Image_l5shujl5shujl5sh.jpg` (2,17 MB) gagal dikompresi karena **Access is denied / Permission denied** dari ACL Windows lokal (file tidak diubah).
- Penggunaan disk `laporan_harian/uploads/`: `8,83 MB (49 file)` → `7,95 MB (37 file)`.
- Penggunaan disk `laporan_harian/assets/`: `1,90 MB (8 file)` → `0,05 MB (3 file)`.

**Hasil & Verifikasi:**
- `php -l` lulus pada seluruh 14 berkas PHP yang diubah/dibuat.
- `node --check laporan_harian/guru/js/guru_absensi.js` lulus tanpa syntax error.
- Seluruh 6 test suite lulus: **91 passed, 0 failed**.
- `git rm --cached` dan `git push` **tidak dijalankan** sesuai kesepakatan.
