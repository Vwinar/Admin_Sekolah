# Riwayat Perubahan: Perbaikan dan Implementasi Sistem Persetujuan Registrasi Wajah (Face API)

## Tanggal
19 Juni 2026

## Judul
Perbaikan Bug Deteksi Wajah & Implementasi Alur Persetujuan (Approval) Registrasi Wajah oleh Admin

## Latar Belakang
Pengguna melaporkan bug pada proses registrasi wajah di halaman profil (`createCanvasFromMedia - media has not finished loading yet`) serta beberapa warning performa Canvas2D dan autocomplete.
Selain itu, diidentifikasi celah keamanan di mana pengguna/guru dapat mengganti-ganti wajah referensi secara bebas kapan saja, yang memungkinkan penitipan absensi (diabsenkan orang lain). 
Untuk mengatasi hal ini, diimplementasikan opsi sistem persetujuan admin (Opsi 3): guru mendaftarkan wajah di profil secara pending, lalu admin memverifikasi wajah (dengan melihat foto pendaftaran) dan menyetujuinya di dashboard admin.

## Berkas yang Diubah
- [db_connect.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/config/db_connect.php)
- [profil.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/profil.php)
- [manage_guru_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/manage_guru_absensi.php)

## Hasil & Verifikasi

### 1. Migrasi Database (`db_connect.php`)
- Menambahkan kolom `face_photo` (untuk menyimpan file foto referensi wajah yang disetujui).
- Menambahkan kolom `pending_face_descriptor` dan `pending_face_photo` (untuk menampung data pengajuan pendaftaran wajah sebelum disetujui admin).
- Kolom ini ditambahkan secara otomatis pada saat inisialisasi koneksi database.

### 2. Sisi Guru / Profil (`profil.php`)
- **Fix Bug Asinkronus:** Memindahkan pembuatan canvas overlay Face API ke dalam callback `facePreviewImg.onload` agar gambar dipastikan termuat sebelum dibaca.
- **Fix Initialization Order:** Memperbaiki urutan inisialisasi variabel `compressedDataUrl` agar tidak terjadi error `Cannot access 'compressedDataUrl' before initialization` saat memproses pendaftaran wajah berulang.
- **Fix Warning Canvas2D:** Menambahkan opsi `{ willReadFrequently: true }` pada context 2D canvas untuk optimasi pembacaan piksel (`getImageData`).
- **Fix Warning Autocomplete:** Menambahkan atribut `autocomplete="new-password"` pada input password.
- **Alur Persetujuan:** Saat guru melakukan registrasi wajah, sistem tidak lagi mengupdate kolom `face_descriptor` secara langsung. Sebagai gantinya:
  1. Base64 gambar wajah didekode dan disimpan sebagai file di `../uploads/face_references/pending_face_[user_id]_[time].jpg`.
  2. Data descriptor disimpan di `pending_face_descriptor` dan nama file gambar disimpan di `pending_face_photo`.
  3. Badge status di halaman profil guru menampilkan status `⌛ Pendaftaran Wajah Menunggu Persetujuan`.

### 3. Sisi Admin / Dashboard (`manage_guru_absensi.php`)
- Menambahkan backend handler untuk menyetujui (`approve_face`) dan menolak (`reject_face`) pendaftaran wajah.
  * **Setuju:** Memindahkan isi `pending_face_descriptor` ke `face_descriptor` dan `pending_face_photo` ke `face_photo`, lalu mengosongkan kolom pending. Foto referensi lama (jika ada) akan dihapus secara otomatis.
  * **Tolak:** Menghapus file gambar pending di server dan mengosongkan kolom pending.
- Menambahkan visual card di bagian atas dashboard bertajuk **"Persetujuan Registrasi Wajah Baru"** yang menampilkan list guru yang memiliki pendaftaran pending lengkap dengan foto preview wajah yang diajukan, tombol setujui, dan tombol tolak.
- Menambahkan kolom **"Referensi Wajah"** di tabel daftar user untuk memonitor status wajah guru (Aktif dengan thumbnail, Pending, atau Belum Terdaftar).
- **Custom Confirmation Modal (No Native Alerts):** Mengganti semua dialog konfirmasi bawaan peramban (`confirm()`) pada aksi persetujuan wajah, penolakan wajah, dan penghapusan pengguna dengan komponen modal konfirmasi kustom Tailwind CSS yang responsif dan interaktif.
