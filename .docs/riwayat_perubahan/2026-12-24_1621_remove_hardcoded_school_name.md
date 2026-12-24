# Penghapusan Hardcode Nama Sekolah & Wilayah pada Modul Absensi dan Portal SaaS

**Tanggal:** 2026-12-24 16:21

## Latar Belakang
Ditemukan teks hardcode `Guru Warukulon` pada header halaman absensi guru (`laporan_harian/guru/absensi.php` dan `laporan_harian/guru/absensi_preview.php`), hardcode `PEMERINTAH KABUPATEN LAMONGAN` serta `Lamongan, ...` pada kop cetak dan tanda tangan `laporan_harian/admin/rekap_absensi.php`, dan hardcode `Warukulon, Lamongan, Jawa Timur` pada footer `index.php`. Selain itu, saat pendaftaran sekolah baru di `superadmin/add_school.php`, `provision_school_database()` sebelumnya mengisi `settings.school_name` dengan nilai statis `'Sekolah Baru'`.

## Berkas yang Diubah
- [config/tenant.php](file:///c:/xampp/htdocs/warukulon/config/tenant.php): Menambahkan helper `resolve_tenant_school_name()` dan meneruskan parameter opsional `$school_name` ke `provision_school_database()` & `init_laporan_db()`.
- [superadmin/add_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/add_school.php): Mengirimkan `$school_name` ke `provision_school_database()`.
- [laporan_harian/guru/absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php): Mengganti `Guru Warukulon` dengan `Guru · <?= htmlspecialchars($school_name) ?>` berbasis `resolve_tenant_school_name()`.
- [laporan_harian/guru/absensi_preview.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi_preview.php): Mengganti `Guru Warukulon` dengan `Guru · <?= htmlspecialchars($school_name) ?>`.
- [laporan_harian/admin/rekap_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php): Menggunakan `resolve_tenant_school_name()` untuk `$school_name`, serta menghapus hardcode `PEMERINTAH KABUPATEN LAMONGAN` dan `Lamongan, ` (diganti dinamis mengikuti `$settings['school_city']` jika tersedia).
- [index.php](file:///c:/xampp/htdocs/warukulon/index.php): Menghapus hardcode `Warukulon, Lamongan, Jawa Timur` pada footer dan menyesuaikannya dengan data tenant aktif.
- [tests/test_no_hardcoded_school_name.php](file:///c:/xampp/htdocs/warukulon/tests/test_no_hardcoded_school_name.php): Menambahkan test verifikasi bebas hardcode dan resolusi nama sekolah tenant.

## Hasil & Verifikasi
- `php -l` pada seluruh berkas PHP yang diubah: 0 syntax error.
- `php tests/test_no_hardcoded_school_name.php`: 17 passed, 0 failed.
- `php tests/test_absensi_session_notice.php`: 4 passed, 0 failed.
- `php tests/test_rekap_korwil_signature.php`: 8 passed, 0 failed.
- `php tests/test_safe_absensi_improvements.php`: 8 passed, 0 failed.
- `php tests/test_global_username_integrity.php`: 21 passed, 0 failed.
