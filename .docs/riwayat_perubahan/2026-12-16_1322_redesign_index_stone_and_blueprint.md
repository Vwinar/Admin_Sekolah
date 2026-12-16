# Redesign Halaman Awal (index.php) — Anti-Slop Stone & Blueprint Split Stage

- **Tanggal**: 2026-12-16 13:22 WIB
- **Latar Belakang**:
  Halaman awal `index.php` sebelumnya menggunakan estetika generik ungu/indigo gradient, floating blurred orbs, glassmorphism, eyebrow badge dengan emoji, tombol CTA ganda yang bertumpuk, serta angka statistik fiktif. Redesign dilakukan menggunakan skill `design-taste-frontend` (tasteskill v2) dengan arah desain **The split stage** (`seed 1374689465`) dan palet **Stone and blueprint**.

## Berkas yang Diubah
- [index.php](file:///c:/xampp/htdocs/warukulon/index.php) —
  - Mengganti total palet ungu/gradient menjadi **Stone & Blueprint** (`--bg: #dfdedb`, `--surface: #d3d2ce`, `--surface-soft: #eae9e6`, `--ink: #26251e`, `--muted: #5f5d55`, `--accent: #2456d6`) dengan radius `md` (`6px`) yang konsisten.
  - Menghapus semua elemen AI-slop: floating orbs, mouse glow, glassmorphism, emoji, eyebrow pill, tombol CTA duplikat, dan vanity counter fiktif.
  - Menerapkan komposisi **Split Stage**: Hero 50/50 dengan pratinjau operasional nyata (`data-ui`), bagian **Modul** interaktif (*Fixed output, live controls*), bagian **Alur Kerja** dengan slider interaktif 4 tahap (*Drag through the stages*), bagian **Peran** 3 kolom kontras, CTA ringkas, dan footer arsitektural berwarna ink gelap.
  - Mempertahankan seluruh logika PHP pemuatan `$registered_schools`, `$school_name`, `$school_logo_path`, serta seluruh rute tautan (`login.php`, `laporan_harian/`, `laporan_harian/guru/absensi.php`, `Journal/`, `linum/`, `superadmin/`).

## Hasil & Verifikasi
- `php -l index.php`: `No syntax errors detected in index.php`.
- `node .agents/skills/design-taste-frontend/scripts/lint.mjs` (pada hasil render HTML `index.php`): **0 FAIL, 0 WARN**.
