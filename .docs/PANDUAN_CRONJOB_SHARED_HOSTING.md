# Panduan Pemasangan Cron Job Cleanup Foto Absensi (Shared Hosting & VPS)

Panduan ini menjelaskan cara memasang jadwal otomatis (**cron job**) untuk script pembersihan foto absensi lintas tenant [cron_cleanup_photos.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/cron_cleanup_photos.php).

> **Catatan Penting:** Script ini bersifat **CLI-only** (`PHP_SAPI !== 'cli'` akan ditolak dengan HTTP `403 CLI only.`). Oleh karena itu, cron job **wajib dijalankan menggunakan perintah PHP CLI**, bukan `curl` atau `wget` ke URL website.

---

## 1. Apa yang Dilakukan Script Ini?

File: `laporan_harian/utils/cron_cleanup_photos.php`

- Me-loop seluruh database tenant di `saas_data/school_*/laporan.db` serta database fallback `laporan_harian/database/laporan.db` (jika ada).
- Menghapus file foto absensi/izin yang lebih lama dari **60 hari** (default) dan meng-`NULL`-kan kolom `attendance.foto_masuk`, `attendance.foto_pulang`, dan `izin.foto` di database.
- Dengan flag `--clean-orphans`, ikut menghapus file *orphan* (tidak tercatat di database mana pun) pada folder:
  - `laporan_harian/uploads/absensi/`
  - `laporan_harian/uploads/face_references/`
- **Fail-closed:** bila ada satu saja database tenant gagal dibuka/dibaca, penghapusan file *orphan* otomatis dibatalkan agar tidak salah hapus.

### Daftar Flag / Argumen

| Flag | Default | Fungsi |
| --- | --- | --- |
| `--days=N` | `60` | Batas umur foto (hari) yang akan dibersihkan. Contoh: `--days=60`. |
| `--clean-orphans` | mati | Ikut menghapus file *orphan* di `uploads/absensi/` & `uploads/face_references/`. |
| `--dry-run` | mati | Mode simulasi (hanya menampilkan laporan tanpa menghapus file/data apa pun). |

---

## 2. Cek Path PHP & Lokasi Folder Aplikasi Terlebih Dahulu

Di shared hosting, path bisa berbeda-beda. Cek dua hal berikut (via menu **Terminal** di cPanel atau SSH):

1. **Path PHP CLI** (pilih PHP 8.1+ yang memiliki ekstensi `pdo_sqlite` dan `gd`):
   ```bash
   which php
   php -v
   php -m | grep -iE "pdo_sqlite|sqlite3|gd"
   ```
   Contoh path umum di shared hosting:
   - cPanel standar: `/usr/local/bin/php` atau `/usr/bin/php`
   - cPanel MultiPHP: `/opt/cpanel/ea-php82/root/usr/bin/php` (sesuaikan versi `82`/`83`/`84`)
   - Hostinger: `/usr/bin/php`
   - VPS Ubuntu: `/usr/bin/php8.5`

2. **Path folder aplikasi** (ganti `username` dengan username hosting Anda):
   - Jika di root domain: `/home/username/public_html`
   - Jika di subfolder: `/home/username/public_html/warukulon`
   - Jika di addon domain: `/home/username/namadomain.com`

---

## 3. Uji Coba Aman (`--dry-run`) Sebelum Memasang Cron

Jalankan perintah simulasi dulu di **Terminal** hosting / SSH untuk memastikan tidak ada error dan melihat file mana saja yang akan dibersihkan:

```bash
/usr/local/bin/php /home/username/public_html/laporan_harian/utils/cron_cleanup_photos.php --days=60 --clean-orphans --dry-run
```

> Pastikan baris akhir menampilkan `Done.` tanpa `[FATAL]` atau `[SKIP]`. Karena ada `--dry-run`, **tidak ada file atau data DB yang dihapus**.

---

## 4. Cara Memasang Cron Job per Panel Hosting

Jadwal yang direkomendasikan: **1× sehari pada dini hari (pukul 02:30)**.

### A. cPanel (Paling Umum di Shared Hosting)

1. Login ke **cPanel**.
2. Buka menu **Advanced** → **Cron Jobs**.
3. Pada bagian **Cron Email** (opsional), isi email jika ingin menerima notifikasi saat error — atau arahkan output ke file log agar kotak masuk tidak penuh.
4. Pada **Add New Cron Job**:
   - **Common Settings**: pilih **Once Per Day (0 0 * * *)**, atau atur manual ke **02:30**:
     - Minute: `30`
     - Hour: `2`
     - Day: `*`
     - Month: `*`
     - Weekday: `*`
   - **Command** (simpan log **di luar `public_html/`** agar tidak bisa dibuka publik):
     ```bash
     /usr/local/bin/php /home/username/public_html/laporan_harian/utils/cron_cleanup_photos.php --days=60 --clean-orphans >> /home/username/warukulon_cleanup.log 2>&1
     ```
     *(Jika ingin tanpa file log, ganti bagian akhir menjadi `> /dev/null 2>&1`.)*
5. Klik **Add New Cron Job**.

### B. Hostinger (hPanel)

1. Login ke **hPanel** → pilih domain → **Advanced** → **Cron Jobs**.
2. Pilih tipe **Custom** (PHP).
3. Isi perintah (sesuaikan username & path domain):
   ```bash
   /usr/bin/php /home/u123456789/domains/namadomain.com/public_html/laporan_harian/utils/cron_cleanup_photos.php --days=60 --clean-orphans >> /home/u123456789/warukulon_cleanup.log 2>&1
   ```
4. Atur jadwal: Minute `30`, Hour `2`, Day `*`, Month `*`, Weekday `*`.
5. Klik **Save**.

### C. DirectAdmin

1. Login ke **DirectAdmin** → **Advanced Features** → **Cron Jobs**.
2. Klik **Create Cron Job**.
3. Isi jadwal `30` `2` `*` `*` `*`.
4. Isi **Command**:
   ```bash
   /usr/local/bin/php /home/username/domains/namadomain.com/public_html/laporan_harian/utils/cron_cleanup_photos.php --days=60 --clean-orphans >> /home/username/warukulon_cleanup.log 2>&1
   ```
5. Klik **Create**.

### D. Plesk

1. Login ke **Plesk** → **Websites & Domains** → **Scheduled Tasks** → **Add Task**.
2. Pilih **Task type**: **Run a PHP script**.
3. **Script path**: `httpdocs/laporan_harian/utils/cron_cleanup_photos.php`
4. **with arguments**: `--days=60 --clean-orphans`
5. **Run**: **Daily** pada pukul `02:30`.
6. Pilih versi PHP yang sama dengan website (misal `8.2` / `8.3` / `8.4`), lalu klik **OK**.

### E. Referensi VPS (Sudah Terpasang di VPS Warukulon)

Di VPS, jalankan cron sebagai user web server (`www-data`) agar file WAL/SHM SQLite tidak dimiliki oleh `root`:

```bash
sudo crontab -u www-data -e
```

Tambahkan baris berikut (jangan menghapus baris cron aplikasi lain):

```cron
30 2 * * * /usr/bin/php8.5 /opt/warukulon/laporan_harian/utils/cron_cleanup_photos.php --days=60 --clean-orphans >> /var/log/warukulon_cleanup.log 2>&1
```

---

## 5. Alternatif Jika Shared Hosting Tidak Menyediakan Cron Jobs

Tidak masalah — aplikasi tetap memiliki mekanisme **auto-cleanup *lazy* bawaan** di [attendance_logic.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/attendance_logic.php) (`maybeRunDailyPhotoCleanup($db, dirname(__DIR__), 60)`).

- Setiap kali ada guru membuka `dashboard_guru.php` atau `absensi.php`, pembersihan 60 hari dijalankan **maksimal 1× per hari per tenant**.
- Kekurangannya dibanding cron: tenant yang sedang tidak diakses guru tidak otomatis dibersihkan, dan file *orphan* tidak ikut disapu.

---

## 6. Cara Memeriksa Log & Troubleshooting

### Cek Log Harian
```bash
tail -n 50 /home/username/warukulon_cleanup.log
```
Output normal:
```text
[2026-12-26 02:30:01] Photo cleanup start (days=60, cutoff=2026-10-27, clean_orphans=yes, dry_run=no)
  - school_001: deleted_files=0, nulled_records=0, errors=0
  - school_002: deleted_files=0, nulled_records=0, errors=0
  ...
[2026-12-26 02:30:01] Done. deleted_files=0, nulled_records=0, orphans_deleted=0
```

### Masalah Umum & Solusinya

| Gejala | Penyebab | Solusi |
| --- | --- | --- |
| Output `CLI only.` atau HTTP `403` | Cron memanggil URL lewat `curl`/`wget`. | Ganti command menjadi pemanggilan PHP CLI (`/usr/local/bin/php /path/.../cron_cleanup_photos.php`). |
| `could not find driver` / `Class "PDO" not found` | Versi PHP CLI default berbeda dengan PHP web dan belum punya `pdo_sqlite`. | Gunakan binary PHP yang sesuai, misalnya `/opt/cpanel/ea-php82/root/usr/bin/php`. |
| `unable to open database file` / `readonly database` | User cron tidak punya izin tulis ke folder `saas_data/`. | Pastikan cron dijalankan oleh user pemilik folder hosting (di VPS gunakan `www-data`, bukan `root`). |
| `[SKIP] Pembersihan orphan dibatalkan...` | Ada salah satu DB tenant gagal dibaca saat `--clean-orphans` aktif. | Ini mekanisme pengaman (*fail-closed*). Cek pesan `[FATAL]` di atasnya dan perbaiki izin/file DB tenant tersebut. |
| Log bisa dibuka orang lewat browser | File log disimpan di dalam `public_html/`. | Pindahkan path log ke luar `public_html/`, misalnya `/home/username/warukulon_cleanup.log`. |

---

## 7. Checklist Singkat Keamanan

- [ ] Simpan file log di luar `public_html/`.
- [ ] Selalu uji dengan `--dry-run` setelah pindah hosting / ubah path.
- [ ] Jangan pernah mengubah retensi di bawah 30 hari tanpa backup jika masih butuh audit foto bulan berjalan.
- [ ] Di VPS, jangan menjalankan cron sebagai `root` pada database SQLite mode WAL — selalu gunakan user web server (`www-data`).
- [ ] Jika ingin menonaktifkan hapus *orphan* otomatis (hanya hapus foto >60 hari yang tercatat di DB), cukup hapus flag `--clean-orphans` dari baris cron.
