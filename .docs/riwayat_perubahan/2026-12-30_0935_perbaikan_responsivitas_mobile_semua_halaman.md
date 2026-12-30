# Audit & Perbaikan Responsivitas Layar HP (Batch 1, 2, dan 3)

- **Tanggal:** 2026-12-30 09:35 WIB
- **Judul:** Perbaikan Responsivitas Mobile, Scroll Tabel Horizontal, dan Penataan Tombol di Seluruh Modul (Admin, Guru, Linum, Journal, Superadmin, Index)

## Latar Belakang
Hasil audit menyeluruh pada 53 halaman UI menemukan 16 halaman berstatus kritis dan 16 halaman perlu perapian di layar HP (`<= 768px`), termasuk contoh yang dilaporkan pengguna pada `rekap_absensi.php` (susunan 4 tombol header acak, filter bar tidak simetris, scrollbar vertikal pada tab navigasi).

## Ringkasan Perubahan
### Batch 1 — Bug Kritis & Contoh Screenshot
- [rekap_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php): Grid 2×2 tombol header, grid 2 kolom simetris filter `Bulan`/`Jumlah hari`/`Terapkan`/`Muat ulang`, tab bar `overflow-y-hidden no-scrollbar`, `<main>` tambah `min-w-0`.
- [admin_administrasi_notulen.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_administrasi_notulen.php): Menutup tag `</script>` sebelum modal upload, `.table-responsive` aktif di semua viewport, wrapper flex tombol peserta, ukuran modal `92%`.
- [admin_catatan_khusus.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_catatan_khusus.php): Menghapus kurung kurawal tutup nyasar `}`, `flex-wrap` pada `.identity-type-tabs`, `.card-header-actions`, dan tombol modal upload.
- [admin_supervisi_akademik.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_supervisi_akademik.php): Perbaikan `#uploadModal .modal-content` dari `width:40%` ke `width:92%; max-width:500px;`, scroll horizontal `.nav-tabs`, `flex-wrap` `.save-bar`, dan hapus karakter `>` nyasar.
- [reset_password.php](file:///c:/xampp/htdocs/warukulon/superadmin/reset_password.php): Memindahkan inline `grid-template-columns:minmax(0,1fr) 380px;` ke class `.reset-layout-grid` dengan breakpoint `<= 1024px`.
- [riwayat.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/riwayat.php): Menghapus `position: absolute` pada `.header-right` mobile → grid 2 kolom rapi di bawah judul.
- [templates.php](file:///c:/xampp/htdocs/warukulon/Journal/templates.php): Menghapus `position: absolute` pada `.header-right` mobile → grid 3 kolom rapi di bawah judul, `.templates-layout` pakai `minmax(0, 1fr)`, `.bulk-actions-bar` diberi `max-width: calc(100vw - 2rem)`.
- [print.php](file:///c:/xampp/htdocs/warukulon/Journal/print.php): Membungkus `<table class="entry-table">` dengan `.table-container` dan menghapus inline `display: flex` pada `.signature-section`.
- [dashboard.php](file:///c:/xampp/htdocs/warukulon/linum/siswa/dashboard.php): Menambahkan `navbar-toggler` + `.collapse.navbar-collapse` dan `flex-wrap gap-2` pada modal footer.

### Batch 2 — CSS Bersama, Scroll Tabel & Inline Grids
- [style.css](file:///c:/xampp/htdocs/warukulon/laporan_harian/assets/style.css) & [styles.css](file:///c:/xampp/htdocs/warukulon/Journal/styles.css): `grid-template-columns: minmax(0, 1fr)` di mobile dan `min-width: 0` pada `.main-content`.
- [admin_master_plan.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_master_plan.php): Membungkus 2 tabel dengan `.table-container`, menambahkan `@media (max-width: 768px)`, scroll horizontal `.nav-tabs`, dan `overflow-y: auto` pada `.modal`.
- [admin_statistik.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_statistik.php), [admin_diary_ks.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_diary_ks.php), [admin_pembinaan_guru.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_pembinaan_guru.php), [admin_supervisi_admin.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_supervisi_admin.php): Membatasi aturan tombol ikon `2.25rem` hanya ke `.header-actions .btn` agar tombol berteks tidak rusak; scroll tabel `.stats-table`, `#programTable`, `#progressTable`; kolaps grid form mobile ke `minmax(0, 1fr)`.
- [administrasi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/administrasi.php): Kolaps inline grid 2/3/4 kolom & `1fr 2fr` ke `minmax(0, 1fr)` di `<= 768px`.
- [laporan_detail.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/laporan_detail.php): Menghapus inline `grid-template-columns: repeat(3, 1fr)` pada 2 `.meta-grid`.

### Batch 3 — Perapian Toolbar, Filter & Modal
- [dashboard_admin.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/dashboard_admin.php), [manage_guru_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/manage_guru_absensi.php), [settings_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/settings_absensi.php), [review_laporan.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/review_laporan.php), [laporan.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/laporan.php), [admin_nilai_perkelas.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_nilai_perkelas.php), [index.php (Journal)](file:///c:/xampp/htdocs/warukulon/Journal/index.php), [manage_books.php](file:///c:/xampp/htdocs/warukulon/linum/admin/manage_books.php), [view_summary.php](file:///c:/xampp/htdocs/warukulon/linum/admin/view_summary.php), [superadmin.css](file:///c:/xampp/htdocs/warukulon/superadmin/css/superadmin.css), [index.php](file:///c:/xampp/htdocs/warukulon/index.php).

## Verifikasi
- `php -l` pada seluruh 26 berkas PHP yang diubah: **0 syntax errors**.
- Test suite regresi dijalankan setelah perbaikan (lihat rincian output pada respons akhir).

### Tambahan — Penyelesaian Item Minor Tersisa
- [admin_analisis_akademik.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_analisis_akademik.php): Memperbesar font label KPI mobile dari `0.5rem–0.55rem` menjadi `0.65rem–0.7rem`.
- [admin_administrasi_managedata.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_administrasi_managedata.php): Merapikan border grid KPI 2 kolom (`<= 1024px`) dan `flex-wrap` tombol toolbar kanan.
- [admin_settings.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_settings.php): Kolaps form absensi menjadi 1 kolom di HP dan `flex-wrap` pada baris link Google Maps + tombol `Simpan Pengaturan`.
- [tab1_rencana_hari_ini.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/forms/tab1_rencana_hari_ini.php): Menghapus class `btn-text` pada tombol submit agar teks tetap tampil di HP konsisten dengan Tab 2–4.
- [edit_book.php](file:///c:/xampp/htdocs/warukulon/linum/admin/edit_book.php) & [manage_db.php](file:///c:/xampp/htdocs/warukulon/linum/admin/manage_db.php): Menambahkan `d-flex flex-wrap gap-2` pada tombol aksi, form modal footer, dan PDF modal footer.
- [literasi_numerasi.php](file:///c:/xampp/htdocs/warukulon/linum/siswa/literasi_numerasi.php): Pencarian buku/tabel & tombol `Tambah Literasi` responsif `flex-wrap` di HP.
- [reports.php](file:///c:/xampp/htdocs/warukulon/superadmin/reports.php): Input tanggal filter menggunakan `flex: 1 1 130px; min-width: 0;`.
- [login.php](file:///c:/xampp/htdocs/warukulon/login.php): `.login-actions` ditambah `flex-wrap: wrap` agar aman di layar `<= 360px`.
