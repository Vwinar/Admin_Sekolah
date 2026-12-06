# Riwayat Perubahan: Implementasi Persistent Cookie ("Remember Me")

**Tanggal:** 2026-08-29  
**Judul:** Fitur Cookie Login Persisten (Remember Me 30 Hari) Terpadu Multi-Tenant  

---

## 📌 Latar Belakang
Sebelumnya, sistem login pada platform Eduvay SaaS Warukulon hanya mengandalkan PHP Session bawaan (`PHPSESSID`) yang masa aktifnya berakhir ketika browser ditutup atau setelah masa timeout sesi PHP habis (kurang lebih 24 menit). Pengguna (Superadmin, Kepala Sekolah, Guru, dan Siswa) harus memasukkan ulang username dan password setiap kali membuka browser kembali.

Oleh karena itu, diimplementasikan mekanisme **Persistent Cookie ("Ingat Saya")** selama 30 hari yang aman (*cryptographically secure selector & SHA-256 hashed validator*), 100% backward-compatible, dan terintegrasi otomatis lintas database tenant.

---

## 📂 Berkas yang Dibuat & Diubah

1. **[config/auth_cookie.php](file:///c:/xampp/htdocs/warukulon/config/auth_cookie.php)** *(File Baru)*
   - Mengelola tabel `remember_tokens` pada `saas_data/superadmin.db`.
   - Fungsi `create_remember_cookie($userId, $userType, $schoolCode, $days)`: Membuat token kriptografi acak, menyimpan hash validator SHA-256 di DB, dan menyematkan cookie `eduvay_remember` dengan flag `HttpOnly`, `SameSite=Lax`, dan `Path=/`.
   - Fungsi `check_remember_login()`: Memvalidasi token cookie terhadap database SQLite dan memulihkan variabel `$_SESSION` secara otomatis.
   - Fungsi `clear_remember_cookie()`: Menghapus token dari database dan menghapus cookie dari browser saat logout.

2. **[config/app.php](file:///c:/xampp/htdocs/warukulon/config/app.php)**
   - Memuat `config/auth_cookie.php` dan menjalankan `check_remember_login()` saat inisialisasi aplikasi agar sesi langsung aktif ketika pengguna mengakses halaman dashboard/internal.

3. **[login.php](file:///c:/xampp/htdocs/warukulon/login.php)**
   - Menambahkan checkbox **"Ingat Saya di Perangkat Ini"** (lengkap dengan badge 30 Hari & styling CSS dark modern) pada form login.
   - Menyimpan token persistent cookie saat login berhasil (baik superadmin maupun user tenant).
   - Mempertahankan status `remember_me` jika ditemukan akun ganda (*multiple matching accounts*).

4. **[superadmin/logout.php](file:///c:/xampp/htdocs/warukulon/superadmin/logout.php)**
   - Memanggil `clear_remember_cookie()` saat superadmin logout.

5. **[laporan_harian/logout.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/logout.php)**
   - Memanggil `clear_remember_cookie()` saat admin sekolah / guru logout.

6. **[linum/logout.php](file:///c:/xampp/htdocs/warukulon/linum/logout.php)**
   - Memanggil `clear_remember_cookie()` saat siswa logout.

---

## 🧪 Hasil & Verifikasi

1. **Pembuatan Tabel SQLite:** Tabel `remember_tokens` terbuat otomatis di `saas_data/superadmin.db` dengan index selector & expiry.
2. **Uji Unit Token (Superadmin & Tenant):** Simulasi pembuatan token, pemulihan sesi, dan pembersihan token saat logout lulus 100% tanpa error.
3. **Uji Keamanan Token:** Token acak palsu / rusak (*tampered cookie*) ditolak secara aman dan cookie otomatis dibersihkan tanpa memicu error.
4. **Verifikasi UI Web:** Form [login.php](file:///c:/xampp/htdocs/warukulon/login.php) merender checkbox "Ingat Saya di Perangkat Ini" dengan interaksi dan tampilan yang rapi dan konsisten.
