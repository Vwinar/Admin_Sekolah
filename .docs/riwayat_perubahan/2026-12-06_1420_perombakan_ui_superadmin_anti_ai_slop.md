# Perombakan Total UI Superadmin (Anti-AI-Slop — Framed Sheet)

**Tanggal:** 2026-12-06  
**Latar Belakang:** Seluruh 8 halaman panel Superadmin sebelumnya menggunakan pola tampilan generik (*AI slop*): tema gelap navy/slate dengan gradien ungu-violet, *glowing box-shadow*, *backdrop-blur glass*, emoji pada label/navigasi, kartu KPI berikon dalam kotak berwarna, header tabel huruf kapital *tracked*, duplikasi 200+ baris CSS dan sidebar di setiap file, serta tidak memiliki navigasi responsif untuk perangkat seluler.

## Arah Desain (`design-taste-frontend` — `framed-sheet`, seed `1301728464`)
- **Shell:** L-frame berwarna kalem (`#f5f7f6`) tanpa garis pemisah antara sidebar dan topbar, membingkai lembar kerja putih (`#ffffff`) dengan inset `8px`, radius `16px`, border hairline `1px` (`#e4e7e9`), dan **0 shadow** pada elemen diam.
- **Tipografi:** `IBM Plex Sans` (400, 500, 600) untuk antarmuka + `IBM Plex Mono` khusus kode tenant (`school_XXX`), NPSN, path file, dan alamat IP; angka menggunakan `tabular-nums` rata kanan; semua header tabel & navigasi menggunakan *sentence case*.
- **Warna & Anggaran Aksen:** Anggaran warna <= 3% dengan satu aksen institusional teal (`#1b6c80`) pada elemen data & indikator aktif; tombol utama *near-black* (`#131416`), mode gelap opsional menggunakan warna gelap netral sejati (`#000000` / `#111111`), bukan navy/slate.
- **Responsif:** Sidebar otomatis melipat menjadi *slide-over drawer* dengan tombol menu di topbar pada layar tablet & ponsel (<= 1024px).

## Berkas yang Ditambahkan & Diubah

- **`superadmin/css/` & `superadmin/includes/` & `superadmin/js/`**
  - [superadmin/css/superadmin.css](file:///c:/xampp/htdocs/warukulon/superadmin/css/superadmin.css) `[BARU]` — Stylesheet terpusat sistem desain `framed-sheet` (light default + true-neutral dark mode + responsive drawer).
  - [superadmin/includes/layout_shell.php](file:///c:/xampp/htdocs/warukulon/superadmin/includes/layout_shell.php) `[BARU]` — Komponen shell bersama (`sa_render_head`, `sa_render_shell_start`, `sa_render_shell_end`) dengan logo monogram SVG kustom dan navigasi lengkap.
  - [superadmin/js/theme.js](file:///c:/xampp/htdocs/warukulon/superadmin/js/theme.js) `[DIUBAH]` — Pengontrol tema default `light` + toggle dark mode dan kontrol buka/tutup drawer seluler.
  - [superadmin/js/reset_password.js](file:///c:/xampp/htdocs/warukulon/superadmin/js/reset_password.js) `[DIUBAH]` — Menyelaraskan kelas `.avatar-circle`, menghapus glif emoji `✓`/`✗`, dan mengganti warna hardcoded Tailwind ke CSS tokens.

- **Halaman `superadmin/`**
  - [superadmin/dashboard.php](file:///c:/xampp/htdocs/warukulon/superadmin/dashboard.php) `[DIUBAH]` — KPI strip terbagi hairline 4 kolom (tanpa ikon kotak berwarna), grid `1fr 360px` (tabel sekolah terbaru + rail aktivitas).
  - [superadmin/schools.php](file:///c:/xampp/htdocs/warukulon/superadmin/schools.php) `[DIUBAH]` — Tab status bergaris bawah (`Semua`, `Aktif`, `Nonaktif`, `Ditangguhkan`), toolbar pencarian, tabel beraturan tanpa zebra, modal hapus datar dengan `csrf_field()`.
  - [superadmin/add_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/add_school.php) `[DIUBAH]` — Tata letak formulir dua kolom *settings-row* dan kartu ringkasan kredensial datar bebas emoji.
  - [superadmin/edit_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/edit_school.php) `[DIUBAH]` — Tata letak formulir dua kolom *settings-row* dengan metadata kode tenant & opsi status bebas emoji.
  - [superadmin/backup.php](file:///c:/xampp/htdocs/warukulon/superadmin/backup.php) `[DIUBAH]` — KPI penyimpanan 3 kolom dan tabel unduh database SQLite per sekolah.
  - [superadmin/reports.php](file:///c:/xampp/htdocs/warukulon/superadmin/reports.php) `[DIUBAH]` — KPI 4 kolom, statistik per sekolah rata kanan, daftar batang distribusi aktivitas satu warna (`#1b6c80`), dan tabel audit log terfilter.
  - [superadmin/reset_password.php](file:///c:/xampp/htdocs/warukulon/superadmin/reset_password.php) `[DIUBAH]` — Daftar pengguna dengan tab peran bergaris bawah + panel reset user & ubah password superadmin.
  - [superadmin/migrate.php](file:///c:/xampp/htdocs/warukulon/superadmin/migrate.php) `[DIUBAH]` — Pemilih 2 mode datar, tabel deteksi database lokal, dan ringkasan hasil migrasi bebas emoji.

- **Pengujian**
  - [tests/test_superadmin_audit.php](file:///c:/xampp/htdocs/warukulon/tests/test_superadmin_audit.php) `[DIUBAH]` — Menyesuaikan verifikasi tautan sidebar pada `superadmin/includes/layout_shell.php`.

## Hasil & Verifikasi
- `php -l` pada seluruh 9 berkas PHP Superadmin: **0 syntax errors**.
- `node .agents/skills/design-taste-frontend/scripts/lint.mjs --app superadmin/`: **0 FAIL** (4 WARN yang sah untuk `IBM Plex Mono` pada ID/kode dan shadow pada dialog modal).
- `php tests/test_superadmin_audit.php`: **35 passed, 0 failed**.
- `inspect.mjs --app` pada `dashboard.html` dan `reports.html` (1440px, 768px, 390px): **0 FAIL**, telah ditinjau visual langsung pada tangkapan layar desktop, tablet, dan ponsel.
