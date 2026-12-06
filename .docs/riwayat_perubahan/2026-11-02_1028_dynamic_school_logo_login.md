# Riwayat Perubahan: Logo Sekolah Dinamis & Fallback Tut Wuri Handayani pada Halaman Login

**Tanggal:** 2026-11-02  
**Judul:** Pergantian Logo Dinamis Saat Sekolah Dipilih dan Fallback Logo Tut Wuri Handayani di Login Terpadu  
**Dilakukan oleh:** AI Assistant / Antigravity

---

## 📌 Latar Belakang
Pada halaman login terpadu Eduvay SaaS ([login.php](file:///c:/xampp/htdocs/warukulon/login.php)), ikon utama pada panel kiri (*Hero Logo*) sebelumnya bersifat statis dengan emotikon topi wisuda (`🎓`). Pengguna menginginkan agar logo pada panel kiri dapat berganti secara otomatis dan dinamis menyesuaikan sekolah yang dipilih melalui dropdown selector maupun parameter URL (`?school=`).

Selain itu, apabila sekolah yang dipilih belum mengunggah logo instansi atau berkas logo tidak ditemukan di penyimpanan server, sistem harus menyediakan fallback yang elegan berupa logo resmi **Tut Wuri Handayani**, atau kembali ke logo default (`🎓`) jika memilih Superadmin / mendeteksi otomatis.

---

## 📂 Berkas yang Dibuat & Diubah

1. **[assets/images/tutwuri_handayani.png](file:///c:/xampp/htdocs/warukulon/assets/images/tutwuri_handayani.png)** *(Berkas Baru)*
   - Menyediakan aset permanen logo resmi Tut Wuri Handayani (PNG transparan berkualitas tinggi) di dalam folder `assets/images/` agar terisolasi dari potensi pembersihan berkas unggahan (*uploads cleanup*).

2. **[login.php](file:///c:/xampp/htdocs/warukulon/login.php)** *(Diubah)*
   - **Resolusi Logo Backend:** Memeriksa keberadaan file logo masing-masing sekolah dari tabel `settings` database tenant (`saas_data/{school_code}/laporan.db`).
   - **Fallback Cascading:** Menentukan `logo_url` sekolah secara cerdas:
     - Prioritas 1: Logo kustom sekolah jika berkas fisiknya ada di server.
     - Prioritas 2: Logo Tut Wuri Handayani jika logo kustom tidak ada atau tidak valid.
     - Prioritas 3: Logo default 🎓 jika akun yang dipilih adalah Superadmin atau deteksi otomatis belum memilih sekolah.
   - **Styling CSS Modern:** Menambahkan style `.hero-logo.has-image` dengan efek *glassmorphism* (`rgba(255,255,255,0.08)`, border semi-transparan, `backdrop-filter: blur(12px)`), padding proporsional, serta transisi hover yang halus.
   - **Interaktivitas JavaScript:** Memperbarui fungsi `selectSchool(code, name, logoUrl, evt)` agar memperbarui DOM `#heroLogo` (panel kiri) dan `#selectorAvatar` (panel kanan) secara instan tanpa perlu reload halaman.

---

## 🧪 Hasil & Verifikasi

1. **Fast Syntax Sanity Check:**
   - Perintah: `php -l login.php`
   - Hasil: `No syntax errors detected in login.php`.
2. **Pre-flight Baseline Check (RED):**
   - Terbukti sebelum implementasi bahwa elemen `#heroLogo`, logika pergantian logo JS, dan fallback Tut Wuri Handayani berstatus RED (belum ada).
3. **Uji Integrasi Rendering & Interaktivitas (GREEN):**
   - Skenario default (tanpa parameter sekolah): Merender emotikon default 🎓.
   - Skenario sekolah dipilih (`?school=school_001`): Merender kontainer glassmorphism dengan logo fallback Tut Wuri Handayani.
   - Skenario sekolah dengan logo kustom: Memprioritaskan logo kustom sekolah di atas logo Tut Wuri Handayani.
   - Skenario interaksi dropdown: Mengirim parameter `logo_url` ke fungsi `selectSchool` dan mereset logo saat memilih Superadmin.
   - Status Uji: **100% Lulus (ALL 4 TESTS PASSED)**.

