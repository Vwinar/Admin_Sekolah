# Riwayat Perubahan: Perbaikan Tombol Header Terblokir oleh Toast

## Tanggal
19 Juni 2026

## Judul
Penyelesaian Bug Tombol Refresh, Back, dan Logout yang Kadang Tidak Berfungsi Setelah Absen Masuk

## Latar Belakang
Pengguna melaporkan bahwa setelah melakukan absensi masuk dan diarahkan kembali ke tab Rekap, tombol-tombol fungsional di bagian header (refresh, kembali ke dashboard, dan logout) terkadang tidak merespons terhadap klik/sentuhan.

Setelah dianalisis, penyebabnya adalah komponen **Toast PHP** (yang merendering notifikasi sukses absen di bagian atas layar) tetap menetap di dalam DOM browser setelah animasinya selesai dengan `opacity: 0`. Karena z-index toast sangat tinggi (`z-index: 100000`) dan area pembungkusnya membentang lebar di bagian atas, dia secara fisik memblokir pointer mouse/touch untuk berinteraksi dengan tombol header di bawahnya.

## Berkas yang Diubah
- [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php)

## Hasil & Verifikasi

### Perbaikan yang Dilakukan:
1. **Penyesuaian Event Pointer CSS**:
   - Menambahkan properti `pointer-events: none` pada elemen `.toast` agar klik/sentuhan menembus pembungkus toast transparan ke tombol di bawahnya.
   - Menambahkan `pointer-events: auto` pada elemen `.toast > div` (box konten di dalam toast) sehingga tombol atau interaksi di dalam isi notifikasi (jika ada) tetap berjalan normal saat aktif.
   
2. **Pembersihan DOM Otomatis**:
   - Menambahkan fungsi pembersih pada event `window.onload` untuk secara otomatis menghapus elemen `.toast` statis (hasil render PHP) dari DOM setelah waktu 4 detik (`4000ms`), selaras dengan akhir durasi animasi keluar toast.

Hasilnya, setelah notifikasi sukses absensi selesai memudar, elemen dibersihkan sepenuhnya dari layar, menjamin tombol header (refresh, kembali, logout) berfungsi kembali 100% tanpa adanya pemblokiran interaksi.
