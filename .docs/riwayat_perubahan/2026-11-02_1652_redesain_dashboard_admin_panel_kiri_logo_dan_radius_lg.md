# Redesain Dashboard Admin: Penambahan Panel Kiri Logo Sekolah, Tata Letak Anti-Slop & Standardisasi Radius LG

**Tanggal:** 02 November 2026  
**Judul:** Penambahan Panel Kiri Profil & Operasional Sekolah dengan Logo Dinamis dan Standardisasi Radius LG Anti-Slop pada Dashboard Admin  
**Status:** Selesai & Terverifikasi (100% Pass)

---

## 1. Latar Belakang & Kebutuhan
Halaman dashboard admin utama ([`laporan_harian/admin/dashboard_admin.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/dashboard_admin.php)) sebelumnya menyajikan tata letak kartu vertikal sederhana tanpa identitas visual lembaga sekolah dan memiliki variasi radius komponen yang tidak konsisten (`0.375rem`, `0.5rem`, `0.75rem`).

Pengguna meminta perbaikan tampilan dengan prinsip:
1. Menambahkan **panel kiri** yang memuat gambar logo sekolah dan informasi operasional/kelembagaan sekolah yang relevan.
2. Memastikan desain bersih dari **AI slop** (tanpa ornamen berlebihan, tanpa gradien mencolok, tanpa ikon melingkar warna-warni yang tidak fungsional).
3. Menerapkan ukuran kelengkungan sudut **`radius: lg` (`0.75rem` / `12px`)** secara konsisten pada seluruh komponen dashboard (kartu, panel, badge, tombol, frame logo, pill tanggal).

---

## 2. Solusi & Implementasi Teknis (Berdasarkan Panduan Taste & Impeccable)

### A. Resolusi Identitas & Logo Sekolah Dinamis (Backend)
- **Cascading Logo Resolution:**
  - Prioritas 1: Membaca berkas logo kustom sekolah dari tabel `settings` database tenant aktif (`saas_data/{school_code}/laporan.db`).
  - Prioritas 2: Fallback ke aset resolusi tinggi Tut Wuri Handayani (`assets/images/tutwuri_handayani.png`) jika sekolah belum mengunggah logo atau berkas fisik tidak ditemukan.
- **Ekstraksi Informasi Kelembagaan Multi-Tenant:**
  - Membaca metadata resmi sekolah dari `saas_data/superadmin.db` (`school_name`, `school_level`, `school_npsn`, `school_address`).
  - Mengambil parameter operasional presensi harian (`waktu_masuk`, `waktu_pulang`, `radius`, `wajib_foto`).
  - Menghitung statistik ekosistem sekolah secara dinamis (Total Guru Aktif, Total Siswa Terdaftar, dan Total Rombel/Kelas).

### B. Arsitektur Tata Letak Dua Kolom (Anti-Slop Grid)
- **Panel Kiri (`.dashboard-aside`)**:
  - **Frame Logo Sekolah:** Kontainer proporsional `92x92px` dengan latar putih bersih, garis tepi 1px halus, dan `border-radius: var(--radius-lg)` (0.75rem).
  - **Identitas Lembaga:** Judul nama sekolah, badge jenjang (`SD/SMP`) dan NPSN dengan warna data tenang.
  - **Daftar Operasional Harian:** Kotak informasi jam operasional presensi, radius validasi GPS, mode verifikasi foto, dan kode tenant.
  - **Matriks Ekosistem:** Kotak 3 kolom ringkas yang menampilkan perbandingan jumlah Guru, Siswa, dan Rombel.
  - **Tautan Konfigurasi:** Tombol akses cepat ke pengaturan sekolah & presensi.
- **Panel Kanan (`.dashboard-content-area`)**:
  - **Header & Date Pill:** Judul percaya diri dengan penunjuk tanggal lokal Indonesia lengkap ("Senin, 02 November 2026").
  - **Grid 4 Kartu KPI Utama:** Total Laporan Masuk, Laporan Perlu Review (akses peringatan terukur), Presensi Guru Hadir Hari Ini, dan Guru Aktif.
  - **Aksi Cepat (Quick Action Chips):** Navigasi instan ke Manajemen Absensi, Data Guru, Laporan Lengkap, dan Rekap Absensi.
  - **Data Grid Tabel Laporan Pending:** Tabel bersih tanpa *zebra striping*, padding terukur, badge tab rencana pembelajaran, serta tombol Review responsif.

### C. Penegakan Disiplin Radius LG (`0.75rem` / `12px`)
- Seluruh komponen antarmuka (`.card`, `.stat-card`, `.dashboard-aside`, `.chip-btn`, `.badge`, `.btn-review`, `.school-logo-frame`, `.ecosystem-box`, `.date-pill`, `.btn-aside`, `.op-item`) dikunci ke nilai `--radius-lg: 0.75rem !important;`.

---

## 3. Berkas yang Diubah & Ditambahkan

| Folder / Kelompok Modul | Berkas yang Diubah / Ditambahkan | Tindakan | Ringkasan Perubahan |
| :--- | :--- | :---: | :--- |
| `laporan_harian/admin/` | [`dashboard_admin.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/dashboard_admin.php) | `[DIUBAH]` | Menambahkan panel kiri profil & logo sekolah, tata letak grid anti-slop, dan standarisasi radius LG. |
| `tests/` | [`test_dashboard_admin_panel.php`](file:///c:/xampp/htdocs/warukulon/tests/test_dashboard_admin_panel.php) | `[BARU]` | Test script verifikasi struktur kontainer, logo, dan ketiadaan radius usang. |
| `tests/` | [`test_dashboard_render.php`](file:///c:/xampp/htdocs/warukulon/tests/test_dashboard_render.php) | `[BARU]` | Test rendering simulasi session admin, integritas HTML, dan kepatuhan anti-slop. |
| `tests/` | [`test_school_scenarios.php`](file:///c:/xampp/htdocs/warukulon/tests/test_school_scenarios.php) | `[BARU]` | Test multi-tenant scenarios (`school_001` kustom dan `school_002` fallback logo). |
| `.docs/riwayat_perubahan/` | [`2026-11-02_1652_redesain_dashboard_admin_panel_kiri_logo_dan_radius_lg.md`](file:///c:/xampp/htdocs/warukulon/.docs/riwayat_perubahan/2026-11-02_1652_redesain_dashboard_admin_panel_kiri_logo_dan_radius_lg.md) | `[BARU]` | Dokumentasi lengkap arsitektur perubahan dan hasil verifikasi. |

---

## 4. Hasil & Verifikasi Pengujian
1. **Fast Syntax Sanity Check:**
   - Perintah: `php -l laporan_harian/admin/dashboard_admin.php`
   - Hasil: `No syntax errors detected in c:\xampp\htdocs\warukulon\laporan_harian\admin\dashboard_admin.php`.
2. **Pre-flight Baseline Check:**
   - Kondisi awal terbukti **RED** (panel kiri dan grid belum ada, radius lama 0.375rem masih tersebar).
3. **Post-Fix Verification Loop:**
   - `php tests/test_dashboard_admin_panel.php`: **GREEN** (Semua komponen panel kiri, logo, dan grid terdeteksi).
   - `php tests/test_dashboard_render.php`: **100% PASS** (Render HTML mulus tanpa notice/error, verifikasi ketiadaan AI slop).
   - `php tests/test_school_scenarios.php`: **100% PASS** (Multi-tenant terisolasi dan fallback Tut Wuri Handayani bekerja otomatis).

