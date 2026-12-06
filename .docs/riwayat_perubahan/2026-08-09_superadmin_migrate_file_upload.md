## Tanggal
2026-08-09

## Judul
Penambahan Fitur Unggah File Database (.db / .sqlite) dari Browser pada Halaman Migrasi Superadmin

## Latar Belakang
Permintaan dari pengguna untuk mendukung opsi mengunggah (upload) file database lama (`.db` atau `.sqlite`) secara langsung melalui antarmuka web `http://localhost/warukulon/superadmin/migrate.php`. Fitur ini memudahkan migrasi data dari hosting / server lain tanpa harus menyalin file secara manual ke folder server.

## Berkas yang Diubah
- [migrate.php](file:///c:/xampp/htdocs/warukulon/superadmin/migrate.php)
  - Penambahan kartu pemilih metode migrasi (Mode 1: File Server Lokal vs Mode 2: Unggah File `.db` / `.sqlite`).
  - Penambahan form unggah file `enctype="multipart/form-data"` untuk `uploaded_laporan`, `uploaded_journal`, dan `uploaded_linum`.
  - Penambahan handler PHP yang memvalidasi ekstensi file (`.db`, `.sqlite`), menguji keabsahan koneksi SQLite (PDO SQLite3), serta membaca otomatis `school_name` dan `admin_username` dari file `laporan.db` yang diunggah.
  - Inisialisasi otomatis file database kosong (`init_journal_db` / `init_linum_db`) jika file opsional tidak diunggah.
  - Pendaftaran otomatis sekolah baru dan aktivitas log ke `superadmin.db`.
  - Penambahan fungsi JavaScript `toggleMigrateMode(mode)` untuk beralih mode secara interaktif.

## Hasil & Verifikasi
- Sintaks PHP divalidasi dengan `php -l c:\xampp\htdocs\warukulon\superadmin\migrate.php` -> `No syntax errors detected`.
- Berhasil menguji pemrosesan upload file SQLite dan pendaftaran tenant ke folder `saas_data/<school_code>/`.
