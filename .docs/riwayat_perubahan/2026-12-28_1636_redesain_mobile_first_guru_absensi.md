# Penyegaran Mobile-First `laporan_harian/guru/absensi.php`

- **Tanggal:** 2026-12-28 16:36 WIB
- **Berkas yang Diubah:**
  - [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php)
  - [guru_absensi.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/js/guru_absensi.js)

## Ringkasan Perubahan
1. **Header HP ringkas & lega:** Avatar monogram bulat `w-9 h-9`, nama guru `truncate`, subjudul polos `Guru · {sekolah}`, dan 3 tombol ikon 36px dengan `aria-label`.
2. **Strip jam live terang & tenang:** Mengganti blok hitam berat + ikon sidik jari dekoratif menjadi kartu putih `#ffffff` datar dengan jam `IBM Plex Sans tabular-nums` `26px`, baris jadwal ringkas (`tanggal · Masuk · Pulang`), dan pill status (`Terlambat` / `Tepat waktu`).
3. **Alur absensi lebih pendek di layar HP:** Menghapus kotak read-only besar (`TANGGAL HARI INI`, `JAM MASUK SYSTEM`, input `JARAK` besar), mengubah jarak menjadi 1 baris metrik ringkas sambil mempertahankan `<input id="jarak*" name="jarak" readonly>`, merampingkan peta mobile ke `210px` (`260px` pada layar `>= 640px`), merapikan kartu selfie `min-h-[112px]`, dan memperbesar tombol aksi utama menjadi `min-h-[48px]` agar nyaman dijangkau ibu jari.
4. **Segmented control & Rekap mobile:** `tab-segmented-container` `min-h-[40px]` rata dan datar; kartu rekap tanpa `font-mono` / `text-[8px]` / uppercase.
5. **Konsistensi JS:** Menyelaraskan kelas status GPS & badge wajah di `guru_absensi.js` ke `text-[11px]` dengan kontras WCAG AA (`#dcfae5`/`#04250e` dan `#ffedea`/`#831c1e`).
6. **Validasi:** Memperbaiki `<html lang="en">` → `<html lang="id">`; seluruh ID & `name` form tetap utuh.

## Verifikasi
- `php -l laporan_harian/guru/absensi.php`: lulus tanpa syntax error.
- `node --check laporan_harian/guru/js/guru_absensi.js`: lulus tanpa syntax error.
- 0 token `classList` kosong pada `guru_absensi.js`.
- 0 `text-[8px]`, `text-[9px]`, `font-mono`, `uppercase`, `purple`, `grad`, `glass`, `anim`, atau `emoji` di `absensi.php`.
