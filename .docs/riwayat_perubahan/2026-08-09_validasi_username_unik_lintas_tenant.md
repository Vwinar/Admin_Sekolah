# Riwayat Perubahan: Validasi Username Unik Lintas Tenant (Cross-Tenant Global Username Check)

**Tanggal:** 2026-08-09  
**Judul:** Validasi Username Unik di Seluruh Database Tenant & Superadmin  

---

## 📌 Latar Belakang
Pada sistem Eduvay Multi-Tenant SaaS, pengguna dapat login secara terpadu melalui [login.php](file:///c:/xampp/htdocs/warukulon/login.php) dengan cukup memasukkan **Username** dan **Password**. Jika terdapat **username kembar** (duplicate username) antar-sekolah/tenant berbeda, proses login terpadu dapat menyebabkan ketidakpastian (ambiguitas) tenant sekolah mana yang dimasuki.

Oleh karena itu, diperlukan mekanisme validasi global yang memastikan setiap username baru atau perubahan username bersifat **unik di seluruh database tenant dan superadmin**.

---

## 📂 Berkas yang Diubah

1. **[config/tenant.php](file:///c:/xampp/htdocs/warukulon/config/tenant.php)**
   - Menambahkan fungsi helper terpusat `is_username_exists_globally(string $username, ?string $exclude_school = null, ?int $exclude_user_id = null): bool` yang memeriksa ketersediaan username di `superadmin.db`, seluruh tenant DB (`saas_data/school_*/laporan.db`), dan fallback single-tenant DB.

2. **[api/check_username.php](file:///c:/xampp/htdocs/warukulon/api/check_username.php)** *(File Baru)*
   - Menyediakan endpoint API JSON untuk verifikasi ketersediaan username secara asynchronous/realtime.

3. **[laporan_harian/config/db_connect.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/config/db_connect.php)**
   - Meng-include `config/tenant.php` agar fungsi `is_username_exists_globally()` otomatis tersedia di seluruh modul Laporan Harian.

4. **[laporan_harian/admin/users.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/users.php)**
   - Memperbarui proses tambah dan edit user agar memvalidasi keunikan username secara global.

5. **[laporan_harian/admin/manage_guru_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/manage_guru_absensi.php)**
   - Memperbarui validasi tambah dan edit guru/staf agar menggunakan pengecekan username global.

6. **[linum/config.php](file:///c:/xampp/htdocs/warukulon/linum/config.php)**
   - Meng-include `config/tenant.php` untuk mendukung fungsi validasi global di modul Linum.

7. **[linum/admin/manage_users.php](file:///c:/xampp/htdocs/warukulon/linum/admin/manage_users.php)**
   - Memperbarui proses pendaftaran siswa baru agar menggunakan pengecekan username global.

8. **[linum/admin/edit_user.php](file:///c:/xampp/htdocs/warukulon/linum/admin/edit_user.php)**
   - Memperbarui proses edit siswa agar menggunakan pengecekan username global.

9. **[superadmin/add_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/add_school.php)**
   - Memperbarui registrasi sekolah baru oleh Superadmin agar memvalidasi username admin sekolah yang hendak dibuat.

---

## 🧪 Hasil & Verifikasi

1. **Uji Penambahan User Baru:** Pengecekan username unik berhasil memblokir pendaftaran jika username sudah digunakan di tenant lain maupun `superadmin.db`.
2. **Uji Edit User (Pengecualian ID Sendiri):** User dapat memperbarui profil/data tanpa terblokir oleh username miliknya sendiri.
3. **Uji CLI Automation:** Seluruh skenario pengujian unit (termasuk kasus edge-case dan eksklusi) lulus 100% tanpa kendala.
