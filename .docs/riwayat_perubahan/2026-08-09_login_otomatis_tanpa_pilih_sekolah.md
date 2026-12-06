# Riwayat Perubahan: Otomatisasi Login Tanpa Pilih Sekolah (Auto-Tenant & Role Detection)

**Tanggal:** 2026-08-09  
**Judul:** Deteksi Otomatis Akun & Sekolah pada Halaman Login  

---

## 📌 Latar Belakang
Sebelumnya pengguna (Superadmin, Kepala Sekolah, Guru, Siswa) harus memilih sekolah secara manual melalui dropdown di halaman login `login.php`. Hal ini dirasa membingungkan dan merepotkan bagi pengguna.

Dengan adanya fitur keunikan username lintas tenant (yang telah diterapkan sebelumnya), sistem kini dapat secara otomatis menemukan database sekolah pengguna dan mengarahkan mereka langsung ke dashboard masing-masing **tanpa perlu memilih koneksi sekolah secara manual**.

---

## 📂 Berkas yang Diubah

1. **[login.php](file:///c:/xampp/htdocs/warukulon/login.php)**
   - Memperbarui mekanisme autentikasi backend dengan pencocokan case-insensitive (`LOWER(username) = LOWER(?)`).
   - Apabila username dan password yang diinput hanya cocok dengan **1 akun sekolah**, sistem langsung mengarahkan pengguna secara instan ke dashboard sekolah tersebut (login 1-klik).
   - Apabila username dan password yang diinput cocok dengan **lebih dari 1 akun sekolah** (akun kembar dengan password identik), sistem menampilkan modal pilihan sekolah modern bertajuk *"Ditemukan Akun di Beberapa Sekolah"* agar pengguna dapat memilih lokasi sekolah yang hendak dimasuki.
   - Apabila username atau password tidak cocok (salah password), sistem menampilkan pesan peringatan error: *"Username atau password salah."*.
   - Mengubah antarmuka UI selector sekolah menjadi *Opsional / Otomatis*, sehingga pengguna cukup memasukkan **Username** dan **Password** langsung.
   - Pengguna otomatis diarahkan ke dashboard sesuai role masing-masing:
     - **Superadmin** → `superadmin/dashboard.php`
     - **Admin Sekolah** → `laporan_harian/admin/dashboard_admin.php`
     - **Guru** → `laporan_harian/guru/dashboard_guru.php`
     - **Siswa** → `linum/siswa/dashboard.php`

---

## 🧪 Hasil & Verifikasi

1. **Tunggal Match (Unik):** Menginput credential unik langsung membawa user masuk ke dashboard tanpa klik ekstra.
2. **Multi-Match (Koleksi Akun Kembar):** Menginput credential yang cocok di lebih dari satu sekolah berhasil menampilkan kartu pilihan sekolah dengan nama sekolah, nama user, role, dan tombol masuk.
3. **Password Salah:** Saat menginput password yang salah, sistem memblokir login dan menampilkan error *"Username atau password salah."*.
