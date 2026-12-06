# 2026-07-14 Fix Print Layout Rekap Absensi

**Tanggal:** 2026-07-14

**Judul:** Perbaikan Tampilan Cetak (Print Layout), Klasifikasi Hari Libur, dan Fitur Bulk Edit Absensi Harian

**Latar Belakang:**
- Pada saat mencetak laporan rekap absensi (terutama di tab Matrix Kalender), browser ikut mencetak tab-tab lain (halaman berikutnya ikut tercetak) karena seluruh `.tab-content` diatur menggunakan `display: block !important` pada `@media print`.
- Terdapat scrollbar vertikal yang ikut tercetak di hasil cetakan karena adanya properti `max-h-screen` dan `overflow-y-auto` pada container layout utama (`main`).
- Ketika skala cetak (*print scale*) dikecilkan di pengaturan browser, kolom "Nama Guru" menjadi sangat lebar. Hal ini terjadi karena kolom tersebut sebelumnya disetel menggunakan `width: auto` pada mode cetak, sehingga browser meregangkannya untuk mengisi sisa ruang dari tabel yang berukuran `width: 100%`.
- Pada tab "Ringkasan Statistik", data absensi hari libur (seperti PHBN, PHBS, PHPN, PHPS, Minggu/Ming, atau Libur) yang memiliki jam masuk (misalnya `00:00`) salah diklasifikasikan ke dalam kolom "Tepat Waktu". Seharusnya, semua hari libur diklasifikasikan ke dalam kolom "Libur" tanpa melihat jam masuknya.
- Pada halaman `/laporan_harian/utils/daily_recap.php`, belum terdapat pilihan keterangan "Libur", "PHBN", dan "PHBS" pada dropdown. Selain itu, input "Jam Masuk" dan "Jam Pulang" dikunci menjadi *read-only* jika memilih hari libur/peringatan hari besar, padahal pengguna membutuhkan fleksibilitas untuk mengubah keterangan jam datang dan jam pulang secara manual.
- Admin memerlukan kemampuan untuk menyaring data berdasarkan tanggal spesifik dan mengisi absensi seluruh guru sekaligus (*bulk edit*) untuk tanggal tersebut demi efisiensi operasional.

**Berkas yang Diubah:**
- [rekap_absensi.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php)
- [daily_recap.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/utils/daily_recap.php)

**Hasil & Verifikasi:**
- Mengubah aturan `@media print` agar hanya tab yang aktif (`.tab-content.active`) saja yang dicetak dengan aturan `display: block !important`, sedangkan tab yang tidak aktif disembunyikan menggunakan `display: none !important`.
- Menghilangkan scrollbar pada hasil cetakan dengan menambahkan aturan reset overflow (`overflow: visible !important`) serta tinggi container (`height: auto !important`, `min-height: 0 !important`, `max-height: none !important`) untuk elemen `body`, `#app-layout`, `main`, `.print-container`, `.overflow-x-auto`, dan `.matrix-container` saat media cetak aktif.
- Menyetel `#app-layout` ke `display: block !important` saat mencetak agar tidak terpengaruh oleh tata letak flexbox di layar.
- Mengatasi masalah kolom "Nama Guru" yang terlalu lebar dengan menetapkan lebar kolom yang tetap (*fixed width*) pada print style untuk kelas `.sticky-c1` (No: 30px), `.sticky-c2` (Nama Guru: 160px), dan `.sticky-c3` (Ket: 35px), serta menambahkan aturan `white-space: normal !important` agar teks nama guru dapat melipat (*wrap*) jika melebihi lebar kolom.
- Memperbaiki logika penghitungan statistik pada tab "Ringkasan Statistik" agar memeriksa apakah kolom `status` atau `keterangan` pada catatan absensi mengandung kata kunci hari libur (`'LIBUR'`, `'PHBN'`, `'PHBS'`, `'PHPN'`, `'PHPS'`, `'MING'`). Jika ya, catatan absensi tersebut dikategorikan sebagai "Libur" dan proses langsung dilanjutkan (`continue`) tanpa mengevaluasi jam masuk (sehingga tidak masuk ke kolom "Tepat Waktu" atau "Terlambat").
- Menambahkan pemeriksaan status `Izin` pada data tabel `attendance` di statistik `rekap_absensi.php` agar dapat terhitung dengan benar pada kolom "Izin" ringkasan statistik.
- Menambahkan pilihan `'Libur'`, `'PHBN'`, dan `'PHBS'` pada dropdown Keterangan di modal "Tambah Hari Libur Attendance" di `daily_recap.php`.
- Menyesuaikan kode JavaScript (`handleKeteranganChange`) agar tidak menyetel input "Jam Masuk" dan "Jam Pulang" ke *read-only* saat memilih opsi hari libur (`Ming`, `PHPN`, `PHPS`, `PHBN`, `PHBS`, `Libur`), serta menghapus kelas `bg-gray-100` agar kolom input tersebut dapat diedit secara manual oleh admin.
- Menyelaraskan logika penyimpanan PHP (`in_array($ket, ...)`) untuk aksi tambah dan perbarui data absensi di `daily_recap.php` agar mengenali semua jenis kategori libur baru ini dan menyimpannya ke database dengan status `'Libur'`.
- Menambahkan input tanggal filter (`date`) pada Filter Bar `daily_recap.php`.
- Mengimplementasikan antarmuka *Bulk Attendance Editor* yang muncul ketika admin memfilter tanggal tertentu. Antarmuka ini memuat seluruh data guru beserta status absensi, jam masuk, jam pulang, dan keterangan mereka yang sudah tersimpan pada tanggal tersebut.
- Menyediakan tombol "Simpan Absensi Keseluruhan" yang memproses penyimpanan secara massal (bulk insert/update) serta melakukan penghapusan record jika guru disetel dengan status "Alpa" (Tidak Absen).
