# Riwayat Perubahan: Redesain Taste & Craftsmanship, Default Light Mode, Dark Mode Toggle, dan Sembunyikan Role Hint di Mobile

**Tanggal**: 2026-11-02 11:05  
**Berkas Terkait**:
- [`login.php`](file:///c:/xampp/htdocs/warukulon/login.php)

---

## 1. Latar Belakang & Masalah
Pengguna meminta perbaikan visual dan pengalaman antarmuka pada halaman login Eduvay SaaS (`login.php`):
1. **Penyembunyian Elemen Tertentu di Mobile**: Bagian chip akun/role di bawah formulir login (`.role-hint`: *"Akun Anda: Superadmin, Kepala Sekolah, Guru, Siswa"*) yang ditandai kotak merah oleh pengguna di layar ponsel agar dihilangkan/tidak ditampilkan sehingga formulir lebih ringkas dan langsung fokus pada input.
2. **Tema Default Light Mode & Pilihan Dark Mode**: Halaman login harus berorientasi terang (*clean light mode*) secara default dengan kontras institusi yang elegan dan berwibawa, serta menyediakan tombol pengalih ke *dark mode* yang tersimpan persistensi di `localStorage` (`eduvay_theme`).
3. **Pembersihan Ciri Khas "AI Slop"**: Menghapus nuansa visual AI slop klise (seperti gradien neon ungu-pink mencolok di atas latar pure black, emoji tangan melambai `👋`, ikon tongkat sihir `fa-magic` / sparkles `✨`), menggantinya dengan pendekatan *taste* dan *craftsmanship* berstandar tinggi (tipografi Plus Jakarta Sans terstruktur, warna deep indigo `#4338ca`, permukaan off-white slate `#f8fafc` & `#ffffff`, ikon institusional resmi).

---

## 2. Perubahan Teknis yang Dilakukan

### A. Design Token System & Anti-FOUC (Light & Dark Mode)
- Menetapkan `html[data-theme="light"]` sebagai root default dengan token warna berkelas:
  - Surface: `#ffffff`, Background: `#f8fafc`, Primary: `#4338ca` (Deep Indigo).
  - Teks: Slate `#0f172a` (Headings) dan Slate `#334155` / `#64748b` (Body & Muted).
- Menambahkan tema `html[data-theme="dark"]` dengan warna obsidian slate halus (`#090d16` & `#0f172a`), menghindari kontras ekstrem atau neon purple jenuh.
- Menambahkan script anti-FOUC inline pada `<head>`:
  ```js
  (function() {
      const savedTheme = localStorage.getItem('eduvay_theme') || 'light';
      document.documentElement.setAttribute('data-theme', savedTheme);
  })();
  ```
- Menambahkan tombol pengalih tema `#themeToggleBtn` di pojok kanan atas dengan ikon bulan/matahari dan label dinamis (*Mode Gelap* / *Mode Terang*).

### B. Eliminasi Simbol & Gradien AI Slop
- Menghapus emoji tangan `👋` dari judul `"Selamat Datang"`.
- Mengganti ikon generic `fa-magic` pada selector deteksi sekolah dengan `fa-building-columns`.
- Mengganti avatar sparkles `✨` dengan ikon institusi pendidikan yang presisi.
- Mengganti emoji topi toga `🎓` pada default logo menjadi `<i class="fas fa-graduation-cap"></i>` dengan styling CSS terintegrasi.
- Menghilangkan gradien neon agresif (`#7928ca`, `#ff0080`), beralih ke micro-interaction border dan shadow halus bertingkat.

### C. Penyesuaian Mobile (Surgical Responsive Adjustment)
- Menyembunyikan chip role yang berada dalam kotak merah di ponsel:
  ```css
  @media (max-width: 900px) {
      .role-hint {
          display: none !important;
      }
      .role-cards, .info-strip, .hero-desc {
          display: none;
      }
  }
  ```
- Memadatkan ukuran branding header di mobile (56px) sehingga seluruh input login (*username*, *password*, *remember me*, dan *tombol masuk*) tampil *above the fold* tanpa perlu scrolling berlebih.

---

## 3. Hasil & Verifikasi

1. **Fast Syntax Sanity Check**:
   ```
   php -l login.php
   -> No syntax errors detected in login.php
   ```
2. **Verifikasi Pola AI Slop & Elemen Desain**:
   ```
   php scratch/verify_login_taste_and_mobile.php
   === AI SLOP PATTERN CHECK ===
   CLEAN: No tacky AI slop symbols/gradients/icons found.

   === THEME & RESPONSIVE CHECK ===
   [PASS] Default light theme in html
   [PASS] Anti-FOUC script present
   [PASS] Theme toggle button
   [PASS] Role hint hidden on mobile
   [PASS] Role cards hidden on mobile
   [PASS] Hero desc hidden on mobile
   [PASS] Info strip hidden on mobile
   [PASS] No syntax errors

   ALL CHECKS PASSED (GREEN)!
   ```
3. **Verifikasi Integrasi Logo Dinamis (Zero Regression)**:
   ```
   php scratch/test_login_logo_integration.php
   Test 1 (Default render shows fa-graduation-cap icon): PASS
   Test 2 (School selected renders Tut Wuri Handayani): PASS
   Test 3 (Dropdown passes logo_url): PASS
   Test 4 (Superadmin option resets logo): PASS

   ALL 4 INTEGRATION TESTS PASSED (100% GREEN)!
   ```

