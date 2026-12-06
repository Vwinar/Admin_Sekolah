# Riwayat Perubahan: Perbaikan Responsivitas Halaman Utama Portal Sekolah (Eduvay) Pada Perangkat Seluler

## Tanggal
2026-07-15

## Judul
Peningkatan Responsivitas Layout index.php Pada Perangkat Mobile (HP)

## Latar Belakang
1. **Mockup Dashboard Terpotong pada Layar HP:** Pada layar berukuran seluler (HP), elemen visual dashboard mockup di bagian hero section terpotong di sisi kanan dan ter-squished. Hal ini disebabkan karena layout kolom grid pada mockup serta posisi widget melayang didesain kaku untuk resolusi desktop.
2. **Konten Bento Grid Terpotong (Clipped):** Kartu Bento Grid memiliki batasan tinggi baris statis (`grid-auto-rows: 200px;`). Untuk kartu dengan konten deskripsi yang panjang, teks deskripsi atau tombol tautan di bawahnya terpotong dan tidak dapat dibaca di layar HP.
3. **Tombol Hero Meluap (Overflow):** Kontainer tombol utama di bagian hero belum memiliki properti wrapping yang fleksibel, sehingga dapat menyebabkan tombol meluap pada layar perangkat yang sangat sempit.
4. **Tautan Absen yang Rusak (Broken Link):** Setelah pembersihan folder `absen` fisik kemarin (di mana fiturnya dipindahkan ke ekosistem `laporan_harian`), tautan `absen/` di halaman utama belum diperbarui sehingga mengarah ke halaman 404 (Not Found).

## Berkas yang Diubah
* [index.php](file:///c:/xampp/htdocs/warukulon/index.php)
  * Menyesuaikan lebar kotak pencarian `.mock-search` menjadi responsif (`width: 100%; max-width: 200px;`) agar dapat menyusut dinamis di layar mockup sempit.
  * Menambahkan properti `flex-wrap: wrap` pada `.hero-btns` untuk penyesuaian susunan tombol hero.
  * Memperbarui `@media (max-width: 768px)` untuk:
    * Mengubah `.dashboard-mockup` menjadi layout bertumpuk (`display: flex; flex-direction: column; height: auto;`).
    * Menyusun ulang `.mock-sidebar` menjadi menu bar horizontal di bagian bawah mockup.
    * Menumpuk dua panel `.mock-content` menjadi satu kolom (`grid-template-columns: 1fr`) agar informasi statistik dan aktivitas mengajar mendapatkan ruang lebar penuh yang proporsional.
    * Mengubah posisi floating widget `.widget-float-1` agar relatif di dalam mockup dan menyembunyikan `.widget-float-2` pada layar kecil guna menjaga kerapian.
    * Memodifikasi `.bento-grid` dengan `grid-auto-rows: auto` serta `.bento-card` dengan `height: auto; min-height: 220px;` sehingga tinggi kartu menyesuaikan panjang tulisan.
  * Menambahkan query baru `@media (max-width: 480px)` untuk:
    * Mengecilkan ukuran teks judul hero (`.hero-title` ke `2.2rem`) dan deskripsi (`.hero-desc` ke `1rem`).
    * Mengubah alur tombol hero (`.hero-btns`) menjadi vertikal bertumpuk penuh (`width: 100%`) agar lebih nyaman diklik oleh ibu jari pengguna HP.
  * Memperbaiki tautan modul/tombol absensi dari `absen/` agar mengarah ke file aktif di `laporan_harian/guru/absensi.php` (pada layout multi-peran dan modul bento absensi geotagging).

## Hasil & Verifikasi
* Verifikasi sintaks PHP `index.php` berhasil lolos tanpa error (`No syntax errors detected`).
* Kartu mockup dasbor bertransformasi menjadi versi aplikasi mobile yang ramah layar sentuh, meniadakan scroll horizontal pada bodi halaman.
* Seluruh deskripsi modul pada Bento Grid terbentang penuh secara otomatis tanpa memicu clipping teks atau tumpang tindih.
* Klik pada tombol "Absen Geotagging" di portal multi-peran dan modul bento sekarang mengarah dengan benar ke halaman absensi aktif di `laporan_harian/guru/absensi.php`.
