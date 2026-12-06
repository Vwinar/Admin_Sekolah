# 2026-06-18 Photo Cleanup Feature

**Tanggal:** 2026-06-18

**Judul:** Implementasi dan Pengujian Penghapusan Foto Absensi Lama

**Latar Belakang:**
- Foto absensi yang lebih lama dari 60 hari menumpuk di server, memakan ruang penyimpanan.
- Dibutuhkan mekanisme otomatis untuk menghapus foto lama serta men‑null-kan referensi di database.

**Berkas yang Diubah:**
- [cleanup_photos.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/cleanup_photos.php)
- [attendance_logic.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/attendance_logic.php)
- [test_cleanup_photos.php](file:///C:/Users/LENOVO/.gemini/antigravity-ide/brain/7aa41304-48e9-46c9-abc0-51cafdead886/test_cleanup_photos.php)

**Hasil & Verifikasi:**
- Fungsi `maybeRunDailyPhotoCleanup` dipanggil dari `attendance_logic.php` dan dijalankan maksimal satu kali per hari.
- Unit test `test_cleanup_photos.php` berhasil men‑null‑kan kolom `foto_masuk` di tabel `attendance` serta menghapus file fisik pada sistem.
- Output unit test:
```json
{
    "dbPhotoAfter": null,
    "fileExists": false
}
```
- Semua tes lulus tanpa error.
