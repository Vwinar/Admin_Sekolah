## Tanggal
2026-08-09

## Judul
Perbaikan Tombol Beralih Mode Lightmode ke Darkmode pada Superadmin

## Latar Belakang
Pengguna melaporkan bahwa pada halaman Superadmin ("upperadmin"), tombol beralih tema (*light mode* ke *dark mode*) tidak berfungsi dengan baik. Hasil penelusuran menunjukkan bahwa file `theme.js` dimuat dua kali pada beberapa halaman (`dashboard.php`, `add_school.php`, `edit_school.php`, `backup.php`, dan `reports.php`), yaitu di bagian `<head>` dan di bagian akhir `<body>`. Hal ini menyebabkan event listener `click` pada tombol `#themeToggleBtn` terdaftar dua kali, sehingga setiap kali tombol diklik, tema berganti dari terang ke gelap dan seketika langsung kembali ke mode semula dalam milidetik yang sama.

## Berkas yang Diubah
- [theme.js](file:///c:/xampp/htdocs/warukulon/superadmin/js/theme.js)
  - Penambahan *guard window flag* (`window.__superadminThemeInitialized`) untuk mencegah pemanggilan ganda/duplikasi listener.
  - Penanganan status kesiapan dokumen (`document.readyState`) agar eksekusi konsisten baik saat DOM masih loading maupun sudah siap.
  - Pembersihan/pencegahan penambahan event listener ganda pada tombol `#themeToggleBtn`.
- [dashboard.php](file:///c:/xampp/htdocs/warukulon/superadmin/dashboard.php)
  - Menghapus tag `<script src="js/theme.js"></script>` duplikat sebelum tag penutup `</body>`.
- [add_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/add_school.php)
  - Menghapus tag `<script src="js/theme.js"></script>` duplikat.
- [edit_school.php](file:///c:/xampp/htdocs/warukulon/superadmin/edit_school.php)
  - Menghapus tag `<script src="js/theme.js"></script>` duplikat.
- [backup.php](file:///c:/xampp/htdocs/warukulon/superadmin/backup.php)
  - Menghapus tag `<script src="js/theme.js"></script>` duplikat.
- [reports.php](file:///c:/xampp/htdocs/warukulon/superadmin/reports.php)
  - Menghapus tag `<script src="js/theme.js"></script>` duplikat.

## Hasil & Verifikasi
- Pengujian sintaks PHP dilakukan pada seluruh file yang terpengaruh dan semuanya mengembalikan `No syntax errors detected`.
- Tombol `#themeToggleBtn` kini terdaftar tepat satu kali secara idempotens.
- Pengoperasian beralih tema antara Light Mode (`terang`) dan Dark Mode (`gelap`) pada seluruh 8 halaman Superadmin berjalan lancar dan tersimpan konsisten di `localStorage`.
