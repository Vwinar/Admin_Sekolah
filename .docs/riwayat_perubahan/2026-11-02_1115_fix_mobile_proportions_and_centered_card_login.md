# Riwayat Perubahan: Perbaikan Proporsi Mobile Layout, Eliminasi Duplikasi Judul, dan Penataan Kartu di Tengah Layar (Optical Centering)

**Tanggal**: 2026-11-02 11:15  
**Berkas Terkait**:
- [`login.php`](file:///c:/xampp/htdocs/warukulon/login.php)

---

## 1. Latar Belakang & Akar Masalah
Setelah perubahan awal responsif, tampilan di layar ponsel masih memiliki kelemahan visual dan ergonomis (*tidak proporsional dan terlalu ke atas*):
1. **Layout Menempel di Atas (*Top Clinging*)**: Pada viewport ponsel (tinggi 750px–932px), elemen login menumpuk di 35% atas layar dengan `align-items: flex-start`, menyisakan kekosongan putih masif (~65%) di bagian bawah.
2. **Duplikasi Judul (*Awkward Stacking*)**: Pada mode desktop, `.left-panel` memuat judul besar *"Satu Login Semua Akses"*, sementara `.right-panel` memuat judul *"Selamat Datang"*. Saat di ponsel ditumpuk secara vertikal, kedua judul tersebut bertubrukan tepat di atas formulir login, membuat tampilan berantakan dan redundan.
3. **Ketiadaan Pembungkus Kartu (*Lack of Elevation Container*)**: Bidang input tampak melayang di atas kanvas putih datar tanpa bingkai elevasi kartu yang terpusat.
4. **Tombol Tema Terisolasi**: Tombol tema di ponsel berada di pojok atas tanpa proporsi lingkaran yang pas.

---

## 2. Solusi Perbaikan Antarmuka (Taste & Craftsmanship)

### A. Eliminasi Duplikasi Panel Kiri di Ponsel
- Mengatur `.left-panel` beserta seluruh elemen sampingnya (`.role-cards`, `.hero-desc`, `.info-strip`) menjadi `display: none !important;` pada media query mobile (`@media (max-width: 900px)`).
- Menghilangkan judul ganda *"Satu Login Semua Akses"* di ponsel sehingga formulir memiliki satu hierarki judul yang terarah (*"Selamat Datang — Masukkan username dan password Anda untuk melanjutkan"*).

### B. Logo Mobile Terintegrasi & Sinkronisasi Dinamis
- Menambahkan kontainer logo khusus mobile (`.mobile-logo-wrap` dan `#mobileHeroLogo`) di atas judul formulir login.
- Menyinkronkan JavaScript `selectSchool(...)` agar saat sekolah dipilih dari dropdown, logo di card mobile ikut berganti secara *real-time* bersamaan dengan logo desktop dan avatar selector.

### C. Penataan Posisi Sentral yang Proporsional (*Optical Centering*)
- Memperbarui gaya mobile `body`:
  ```css
  body {
      min-height: 100vh;
      min-height: 100dvh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 32px 18px;
  }
  ```
- Menata `.login-box` di mobile menjadi kartu elevasi terpusat yang estetik (*contained elevated card*):
  ```css
  .login-box {
      width: 100%;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 20px;
      padding: 32px 24px 28px;
      box-shadow: 0 10px 30px -4px rgba(15, 23, 42, 0.06), 0 4px 12px -2px rgba(15, 23, 42, 0.03);
  }
  ```
- Tombol switch tema di mobile disesuaikan menjadi tombol lingkaran presisi `38px × 38px` dengan border radius 50% di pojok kanan atas.

---

## 3. Hasil & Bukti Pengujian

1. **Fast Syntax Sanity Check**:
   ```
   php -l login.php
   -> No syntax errors detected in login.php
   ```

2. **Verifikasi Proporsi Mobile & Penataan Kartu Sentral**:
   ```
   php scratch/test_mobile_proportions_baseline.php
   === MOBILE PROPORTIONALITY VERIFICATION TEST ===
   [PASS] Left panel hidden on mobile
   [PASS] Mobile logo container present
   [PASS] Centered layout in body on mobile
   [PASS] Contained card styling on mobile
   [PASS] Theme toggle adapted for mobile
   [PASS] Role hint hidden on mobile

   STATUS: GREEN (All mobile proportionality requirements verified)
   ```

3. **Verifikasi Konsistensi Desain Bebas AI-Slop**:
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

4. **Verifikasi Integrasi Logo Dinamis (Zero Regression)**:
   ```
   php scratch/test_login_logo_integration.php
   Test 1 (Default render shows fa-graduation-cap icon): PASS
   Test 2 (School selected renders Tut Wuri Handayani): PASS
   Test 3 (Dropdown passes logo_url): PASS
   Test 4 (Superadmin option resets logo): PASS

   ALL 4 INTEGRATION TESTS PASSED (100% GREEN)!
   ```

