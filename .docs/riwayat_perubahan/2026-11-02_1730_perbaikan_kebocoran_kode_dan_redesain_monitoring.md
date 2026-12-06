# Riwayat Perubahan: Perbaikan Kebocoran Kode & Redesain Halaman Monitoring Laporan

## Tanggal & Waktu
- **Tanggal**: 2 November 2026
- **Waktu**: 17:30 WIB
- **Modul**: `laporan_harian/admin/monitoring.php`

---

## 1. Latar Belakang & Akar Permasalahan

### 1.1 Kebocoran Kode (`{: }` / `'); }`) di Pojok Kiri Atas
- **Penyebab**:
  - Pada berkas `laporan_harian/admin/monitoring.php`, blok tag `<style>` pada `<head>` ditutup secara keliru menggunakan `</script>` (bukan `</style>`).
  - Akibatnya parser browser menganggap seluruh konten HTML berikutnya hingga skrip anti-flicker di baris `document.write('<style>...` tetap berada di dalam blok style CSS.
  - Begitu string `'<style>...</style>'` di dalam `document.write` dibaca parser HTML, token `</style>` menutup tag `<style>` prematur, dan sisa karakter JavaScript `'); } </script>` tumpah (*leaked*) ke dalam `<body>` sebagai teks mentah yang terlihat di pojok kiri atas antarmuka pengguna.
  - Selain itu, terdapat tag pembuka `<script>` yang menggantung (*dangling unclosed script*) sebelum pemanggilan berkas JavaScript eksternal di bagian bawah halaman.

### 1.2 Data Laporan Kosong / Tersembunyi (Orphan Report)
- **Penyebab**:
  - Query awal `SELECT r.*, u.full_name as teacher_name FROM reports r JOIN users u ON r.user_id = u.id` menggunakan `INNER JOIN`.
  - Jika terdapat laporan dari guru yang akunnya telah dimutasi atau dihapus dari tabel `users`, laporan tersebut secara otomatis tersembunyi dari monitoring, sehingga tabel menampilkan status palsu *"Tidak ada laporan pembelajaran"*.

---

## 2. Tindakan Perbaikan yang Dilakukan

1. **Eliminasi Kebocoran Kode & Koreksi Tag HTML**:
   - Memperbaiki penutupan tag `<style>` dengan `</style>` yang valid.
   - Menghapus tag pembuka `<script>` yang menggantung.
   - Menghilangkan `document.write` inline yang tidak aman agar tidak mengotori parsing DOM.

2. **Perbaikan Query Defensif (Anti-Orphan)**:
   - Mengubah `JOIN users` menjadi `LEFT JOIN users u ON r.user_id = u.id`.
   - Menggunakan fallback `COALESCE(u.full_name, 'Guru Terhapus (ID #' || r.user_id || ')') as teacher_name`.

3. **Penerapan Standar Frontend Taste & Data-Grid Craft**:
   - **Radius Standar**: Mengadopsi `--radius-lg: 0.75rem` (12px) secara merata pada seluruh komponen (`.card`, `.kpi-card`, `.filter-tab`, `.search-input`, `.chip-item`, `.chip-status`, `.btn-action`, dan modal dialog konfirmasi).
   - **Kartu Ringkasan KPI**: Menambahkan 4 kartu metrik di bagian atas monitoring (*Total Laporan*, *Perlu Review*, *Sudah Disetujui*, *Revisi / Tindakan*).
   - **Toolbar Interaktif**: Filter tab instan (*Semua*, *Menunggu*, *Disetujui*, *Revisi/Ditolak*) dan pencarian realtime berbasis nama guru atau tanggal KBM tanpa reload halaman.
   - **Tabel Data-Grid Berpresisi Tinggi**:
     - Kolom Nama Guru dilengkapi avatar inisial berwarna emerald dan tag peran.
     - Tanggal KBM diformat dalam Bahasa Indonesia lengkap dengan ikon kalender.
     - Keterangan bagian KBM menggunakan chip pill lembut bergradasi tematik.
     - Status review menggunakan badge pill kontras tinggi yang jelas.
     - Tombol Aksi Detail & Hapus yang rapi dan ergonomis.
   - **Keadaan Kosong (Empty State)**: Dilengkapi ilustrasi kotak informatif saat belum ada data laporan atau saat pencarian tidak menemukan hasil.

---

## 3. Berkas yang Diubah

| No | Berkas | Status | Ringkasan Perubahan |
|---|---|---|---|
| 1 | [`laporan_harian/admin/monitoring.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/monitoring.php) | `[DIUBAH]` | Memperbaiki penutupan tag style, menghapus unclosed script, query defensif `LEFT JOIN`, implementasi KPI cards, toolbar filter/search, dan redesain tabel dengan `radius: lg`. |
| 2 | [`tests/test_monitoring_render.php`](file:///c:/xampp/htdocs/warukulon/tests/test_monitoring_render.php) | `[BARU]` | Test suite otomatis untuk verifikasi render monitoring, eliminasi kebocoran kode, dan validasi data lintas tenant. |

---

## 4. Hasil Verifikasi & Pengujian

- **Fast Syntax Sanity Check**:
  ```
  php -l c:\xampp\htdocs\warukulon\laporan_harian\admin\monitoring.php
  No syntax errors detected in c:\xampp\htdocs\warukulon\laporan_harian\admin\monitoring.php
  ```
- **Automated Test Suite (`test_monitoring_render.php`)**:
  ```
  === RUNNING TEST SCENARIO A: school_001 (With Normal Reports) ===
  === RUNNING TEST SCENARIO B: school_003 (Empty Reports - Sonoadi) ===
  === RUNNING TEST SCENARIO C: Orphan Report Defense Check ===

  === TEST SUITE SUMMARY ===
  STATUS: GREEN (PASS) - All checks passed successfully across all tenant scenarios!
  ```
- **Regression Check**:
  - `test_dashboard_render.php`: 100% PASS
  - `test_sidebar_logo.php`: 100% PASS

