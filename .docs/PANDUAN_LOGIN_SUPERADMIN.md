# Panduan Login & Akses Superadmin — Eduvay SaaS

Dokumentasi resmi cara mengakses, login, mengelola keamanan akun, dan pemecahan masalah (troubleshooting) untuk **Superadmin** pada aplikasi Eduvay SaaS (`warukulon`).

---

## 1. Kredensial Default Superadmin

Akun superadmin disimpan di database SQLite pusat `saas_data/superadmin.db` (tabel `superadmins`) dan otomatis dibuat (*auto-seed*) oleh [`superadmin/config/superadmin_db.php`](file:///c:/xampp/htdocs/warukulon/superadmin/config/superadmin_db.php#L63-L69) jika database belum ada atau tabel masih kosong.

| Parameter | Nilai Default |
|---|---|
| **Username** | `superadmin` |
| **Password** | `superadmin123` |
| **Nama Tampilan** | `Super Administrator` |
| **Database Pusat** | `saas_data/superadmin.db` |

> **Penting (Keamanan):** Segera ubah password default `superadmin123` setelah login pertama kali melalui menu **Akun & Keamanan → Reset Password** (`superadmin/reset_password.php`), panel **Ubah Password Superadmin** (minimal 8 karakter).

---

## 2. Cara Login Superadmin

Tersedia **3 cara** untuk masuk ke Dashboard Superadmin. Semua jalur terhubung ke halaman login terpadu [`login.php`](file:///c:/xampp/htdocs/warukulon/login.php).

### Cara 1 — Langsung via URL Portal Superadmin (Disarankan)
1. Buka alamat berikut di browser:
   - **Lokal (XAMPP):** `http://localhost/warukulon/superadmin/`
   - **Hosting / Domain:** `https://domain-anda.com/superadmin/`
2. File [`superadmin/index.php`](file:///c:/xampp/htdocs/warukulon/superadmin/index.php) akan:
   - Otomatis masuk ke `superadmin/dashboard.php` jika sesi atau cookie **Remember Me** masih aktif.
   - Jika belum login, otomatis mengarahkan ke `login.php?school=superadmin`.
3. Masukkan **Username** (`superadmin`) dan **Password** (`superadmin123`).
4. Centang **Ingat Saya di Perangkat Ini** jika ingin tetap login hingga 30 hari (opsional).
5. Klik tombol **Masuk**. Anda akan langsung diarahkan ke `superadmin/dashboard.php`.

### Cara 2 — Menggunakan Parameter URL Langsung
Buka langsung halaman login dalam mode Superadmin:
- **Lokal:** `http://localhost/warukulon/login.php?school=superadmin`
- **Hosting:** `https://domain-anda.com/login.php?school=superadmin`

Cara ini berguna terutama apabila hanya ada **1 sekolah aktif** di sistem, sehingga login tidak terkunci ke database tenant sekolah tersebut.

### Cara 3 — Melalui Halaman Login Terpadu (`login.php`)
1. Buka `http://localhost/warukulon/login.php` (atau klik tautan tersembunyi di bagian paling bawah footer `index.php`).
2. Pada pemilih sekolah (**Deteksi Sekolah**):
   - Anda dapat membiarkannya dalam mode **Otomatis mendeteksi sekolah...** — sistem otomatis memindai tabel `superadmins` dan semua tenant.
   - Atau klik dropdown sekolah lalu pilih opsi **Superadmin (Akun platform keseluruhan)**.
3. Masukkan username & password, lalu klik **Masuk**.

---

## 3. Daftar Menu & Fitur Panel Superadmin

Setelah berhasil login, Superadmin memiliki akses penuh ke modul berikut di folder `superadmin/`:

| Menu | File | Fungsi |
|---|---|---|
| **Dashboard** | `superadmin/dashboard.php` | Ringkasan statistik sekolah (total, aktif, nonaktif, ditangguhkan), sekolah terbaru, dan log aktivitas. |
| **Kelola Sekolah** | `superadmin/schools.php` | Cari/filter sekolah, akses portal login sekolah, edit profil sekolah, aktifkan/nonaktifkan status, dan hapus sekolah permanen. |
| **Tambah Sekolah** | `superadmin/add_school.php` | Mendaftarkan tenant sekolah baru & otomatis membuat 3 database SQLite (`laporan.db`, `journal.db`, `linum.sqlite`) beserta akun admin sekolah. |
| **Edit Sekolah** | `superadmin/edit_school.php` | Mengubah identitas, NPSN, jenjang, kontak, status (`active`/`inactive`/`suspended`), dan catatan sekolah. |
| **Backup Data** | `superadmin/backup.php` | Mengunduh file backup database SQLite (`.db`) per modul untuk setiap sekolah. |
| **Laporan Sistem** | `superadmin/reports.php` | Statistik agregat seluruh sekolah (jumlah user, laporan, absensi) serta filter log aktivitas berdasarkan tanggal, sekolah, dan jenis aksi. |
| **Reset Password** | `superadmin/reset_password.php` | Mereset password akun pengguna sekolah (Admin/Guru/Siswa) serta mengubah password akun Superadmin sendiri. |
| **Migrasi Data Lama** | `superadmin/migrate.php` | Memigrasikan database single-tenant lama (dari server lokal atau unggah file `.db`/`.sqlite`) menjadi tenant SaaS baru. |
| **Keluar (Logout)** | `superadmin/logout.php` | Menghapus sesi PHP dan mencabut cookie **Remember Me** (`eduvay_remember`). |

---

## 4. Cara Mengubah Password Superadmin

1. Setelah login, buka menu **Reset Password** di sidebar kiri (`superadmin/reset_password.php`).
2. Gulir ke panel kanan bagian bawah: **Ubah Password Superadmin**.
3. Masukkan **Password Baru** (minimal **8 karakter**) dan **Konfirmasi Password**.
4. Klik **Ubah Password Superadmin**.
5. Sistem otomatis menyimpan hash password baru (`password_hash`) dan mencabut seluruh token **Remember Me** lama di perangkat lain.

---

## 5. Pemecahan Masalah (Troubleshooting)

### A. Muncul pesan "Username atau password salah"
- Pastikan mengakses lewat `login.php?school=superadmin` (atau `/superadmin/`) agar tidak terfilter oleh `school_id` sekolah tertentu.
- Pastikan tidak ada spasi ekstra pada username atau password.
- Pastikan password default belum diubah sebelumnya.

### B. Muncul error "Token keamanan (CSRF) tidak valid"
- Muat ulang (*refresh*) halaman login atau formulir, lalu kirim ulang.
- Pastikan browser tidak memblokir cookie sesi PHP (`PHPSESSID`).

### C. Gagal menulis / membuat `saas_data/superadmin.db` (Database Error)
- Pastikan folder `saas_data/` dapat ditulis oleh web server:
  - **cPanel / Linux:** izin folder `0755` atau `0775`, file `.db` izin `0664` atau `0666`.
  - **Windows / XAMPP:** pastikan file tidak sedang terkunci (*read-only*) oleh aplikasi lain.

### D. Lupa Password Superadmin (Pemulihan Darurat via CLI/Terminal)
Jika lupa password Superadmin dan memiliki akses ke server/terminal (XAMPP/SSH), jalankan perintah berikut dari folder root aplikasi (`warukulon/`) untuk mereset password akun `superadmin`:

```bash
php -r '$db = new PDO("sqlite:saas_data/superadmin.db"); $hash = password_hash("PasswordBaru123!", PASSWORD_DEFAULT); $db->prepare("UPDATE superadmins SET password = ? WHERE username = ?")->execute([$hash, "superadmin"]); $db->exec("DELETE FROM remember_tokens WHERE user_type = \"superadmin\""); echo "Password superadmin berhasil direset.\n";'
```

*(Ganti `PasswordBaru123!` dengan password kuat pilihan Anda.)*
