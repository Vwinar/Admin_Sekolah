# 2026-06-19 Preloading Model Face API & Sesi Keep-Alive

**Tanggal:** 2026-06-19

**Judul:** Optimasi Pemuatan Model Face API (Preloading), Sesi Keep-Alive Heartbeat, Proteksi Tombol Kamera, dan Penghapusan Sistem Alert Native

**Latar Belakang:**
- Pengguna melaporkan bahwa proses absensi di halaman `absensi.php` terkadang lambat diproses dan terkadang keluar sendiri (logout otomatis) di tengah proses.
- Selain itu, diperlukan proteksi agar pengguna tidak dapat mengambil foto selfie sebelum model Face API selesai diunduh di latar belakang.
- Ditemukan juga jeda waktu kosong (lag visual) sesaat setelah foto diambil sebelum loading spinner muncul, karena pemuatan data file (FileReader) berjalan secara asinkron sebelum elemen visual dipicu.
- Diperlukan peningkatan pengalaman pengguna dengan menghilangkan semua dialog lansiran bawaan peramban (`alert()`) yang mengganggu pada halaman profil (`profil.php`), digantikan dengan sistem pemberitahuan modern kustom (Toast & Modal Konfirmasi).

**Berkas yang Diubah:**
- [keep_alive.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/keep_alive.php) (Berkas baru)
- [absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absensi.php)
- [profil.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/profil.php)

**Hasil & Verifikasi:**
- **Pemuatan Awal Wajah (Preloading):** Logika pemuatan model Face API dipindahkan agar dimuat secara asinkron di latar belakang saat halaman pertama kali terbuka (`window.onload`), sehingga verifikasi berjalan instan saat foto diambil.
- **Sesi Heartbeat Keep-Alive:** Menambahkan fungsi interval JavaScript untuk melakukan ping ringan setiap 5 menit ke `keep_alive.php` di latar belakang, menjaga sesi tetap aktif selama halaman absensi/profil tetap terbuka di browser.
- **Proteksi Tombol Kamera & Label Dinamis:**
  - Tombol kamera di halaman absensi dan tombol profil akan diblokir sebelum model selesai dimuat.
  - Teks tombol secara dinamis menampilkan status: `"Menyiapkan Face API..."` berubah menjadi `"Ambil Selfie (Aktif)"` / `"Ambil Foto Wajah (Ready)"` setelah unduhan selesai.
- **Penghapusan Jeda Loading (Instan):** Pemicu loading spinner di halaman absensi dipindahkan ke baris paling awal saat foto dipilih. Spinner langsung muncul dengan teks `"Membaca Foto..."`, lalu bertransisi ke `"Memverifikasi Wajah..."` saat proses deteksi Face API dimulai.
- **Sistem Toast & Modal Kustom:**
  - Menghapus semua fungsi `alert()` bawaan pada halaman profil (`profil.php`).
  - Menggantinya dengan komponen **Custom Toast** (untuk info melayang berdurasi singkat) dan **Custom Alert Modal** yang memiliki gaya visual bersih dan terintegrasi penuh ke dalam desain aplikasi.
- **Locking Submit Form:** Tombol simpan perubahan di halaman profil dinonaktifkan sementara wajah sedang diproses/dikalkulasi untuk mencegah pengiriman data setengah matang.
