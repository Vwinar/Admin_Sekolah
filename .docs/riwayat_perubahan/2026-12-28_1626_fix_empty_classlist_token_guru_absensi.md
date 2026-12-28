# Fix Empty `DOMTokenList` Token pada `guru_absensi.js`

- **Tanggal:** 2026-12-28 16:26 WIB
- **Berkas yang Diubah:**
  - [guru_absensi.js](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/js/guru_absensi.js)
- **Akar Penyebab:** Saat pembersihan massal kelas Tailwind `shadow-sm` dan `shadow-indigo-600/10` sebelumnya, tiga argumen string pada `classList.add(...)` dan `classList.remove(...)` berubah menjadi string kosong `''` (baris 86, 807, 812), sehingga browser melempar `Uncaught SyntaxError: Failed to execute 'remove' on 'DOMTokenList': The token provided must not be empty.` saat `showTab()` dijalankan.
- **Perbaikan:** Menghapus argumen string kosong pada baris 86, 807, dan 812, serta memulihkan `shadow-lg` hanya pada elemen toast melayang (baris 213).
- **Verifikasi:** Scan seluruh `.js`/`.php` bersih dari token `classList` kosong, dan `node --check` lulus pada seluruh 6 berkas JS yang dimodifikasi.
