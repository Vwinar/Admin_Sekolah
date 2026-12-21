# Penambahan Opsi Dinas Luar (DL) pada Sistem Absensi Guru

- **Tanggal**: 2026-12-21
- **Judul**: Penambahan Opsi Dinas Luar (`DL`) Bebas Radius Sekolah pada Absensi & Rekap

## Latar Belakang
Pengguna meminta penambahan opsi **Dinas Luar (`DL`)** selain `Izin` pada absensi guru dengan perilaku serupa izin (dapat diakses di luar radius sekolah), namun di dalam rekap ditampilkan sebagai `DL`, digabung dalam tab `Izin` menggunakan dropdown, dipisahkan kolom/KPI-nya dari `Izin` pada ringkasan admin, serta ditambahkan ke dropdown bulk edit `Daily Recap`.

## Berkas yang Diubah
- [`laporan_harian/config/db_connect.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/config/db_connect.php): Memperluas `CHECK` constraint kolom `jenis_izin` pada tabel `izin` menjadi `('izin', 'sakit', 'dinas_luar')` dan menambahkan helper migrasi idempoten `migrateIzinTableForDinasLuar()` tanpa menghilangkan data atau indeks unik `idx_izin_user_date`. Migrasi telah dijalankan pada database utama dan `saas_data/school_001..003/laporan.db`.
- [`laporan_harian/utils/attendance_logic.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/attendance_logic.php): Menerima input `jenis_izin` (allowlist `'izin'` / `'dinas_luar'`), menghitung ulang jarak server-side via `haversine_meters()` tanpa memblokir jarak di luar radius, memberi prefix berkas `dl_` untuk foto bukti dinas luar, dan menyesuaikan pesan toast/sukses.
- [`laporan_harian/guru/absensi.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php): Menambahkan dropdown `JENIS PENGAJUAN` (`Izin` / `Dinas Luar (DL)`) di dalam tab `Izin / DL`, memperbarui label tombol modal radius, menambahkan badge `DL` di rekap tab guru, serta menambahkan cache-busting `?v=` pada `guru_absensi.js`.
- [`laporan_harian/guru/js/guru_absensi.js`](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/js/guru_absensi.js): Menambahkan `getSelectedIzinMeta()` dan `updateIzinFormLabels()` untuk menyesuaikan label form, tombol submit, validasi foto, dan modal konfirmasi saat mode `Dinas Luar (DL)` dipilih.
- [`laporan_harian/admin/rekap_absensi.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php): Mengambil kolom `i.jenis_izin`, memetakan `dinas_luar` ke status `DL` di Matrix Kalender/Log Detail/Modal Detail, memisahkan KPI & kolom `DL` dari `Izin` di Ringkasan Statistik, memperbarui rumus `tidak_absen`, serta menangani status `DL` dari tabel `attendance` (hasil bulk edit `Daily Recap`).
- [`laporan_harian/admin/js/admin_rekap_absensi.js`](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/js/admin_rekap_absensi.js): Menambahkan styling badge `DL` / `Dinas Luar` pada modal detail absensi.
- [`laporan_harian/utils/daily_recap.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/daily_recap.php): Menambahkan opsi `DL (Dinas Luar)` pada dropdown status bulk edit.
- [`laporan_harian/admin/admin_absensi.php`](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/admin_absensi.php): Memisahkan hitungan `izin_today` dan `dl_today` pada ringkasan harian dan KPI Strip dashboard presensi admin.
- [`tests/test_dinas_luar.php`](file:///c:/xampp/htdocs/warukulon/tests/test_dinas_luar.php): Menambahkan pengujian reproduksi dan verifikasi menyeluruh untuk skema SQLite, logic backend, UI guru, rekap admin, dan `daily_recap.php`.

## Hasil & Verifikasi
- Validasi sintaks PHP (`php -l`) seluruh berkas: **0 error**.
- Validasi sintaks JS (`node --check`): **OK**.
- Migrasi 4 database SQLite (`laporan_harian/database/laporan.db`, `saas_data/school_001..003/laporan.db`): semua `hasDL=yes`, `hasIdx=yes`, jumlah baris `izin` terjaga utuh (`0->0`, `8->8`, `0->0`, `0->0`).
- `tests/test_dinas_luar.php`: **23 passed, 0 failed** (sebelum perbaikan: 5 passed, 18 failed).
- `tests/test_daily_recap_upsert.php`: **15 passed, 0 failed**.
- `tests/test_rekap_sunday_logic.php`: **ALL ASSERTIONS PASSED**.
- `tests/test_rekap_auto_days.php`: **10 passed, 0 failed**.
- Runtime test `attendance_logic.php` di SQLite in-memory untuk `jenis_izin=dinas_luar` di luar radius: **PASSED** (`jarak` terhitung di server, tersimpan sebagai `dinas_luar`, status `approved`).
