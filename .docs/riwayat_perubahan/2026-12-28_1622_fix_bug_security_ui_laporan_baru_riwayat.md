# Perbaikan Bug, Keamanan & Anti-Slop `laporan_baru.php`, `tab1_rencana_hari_ini.php`, dan `riwayat.php`

- **Tanggal:** 2026-12-28 16:22 WIB
- **Berkas yang Diubah:**
  - [laporan_baru.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/laporan_baru.php)
  - [tab1_rencana_hari_ini.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/forms/tab1_rencana_hari_ini.php)
  - [riwayat.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/riwayat.php)

## Ringkasan Perbaikan
### `laporan_baru.php` & `tab1_rencana_hari_ini.php`
- Memperbaiki `switchTab()` agar menangani `tab4` (`data-tab` selector, tidak lagi bergantung pada indeks array tombol).
- Memperbaiki pembuatan laporan baru dari Tab 1 agar menyimpan `plan_date`, `plan_subject`, dan `plan_class` ke `report_date`, `subject`, dan `class_name`.
- Memperbaiki tombol *Simpan & Lanjut* pada Tab 1–3 menjadi `<button type="submit" name="stay_on_tab" value="0">` (menghapus `onclick="this.form.stay_on_tab.value='0'"` yang bermasalah).
- Menambahkan token CSRF pada seluruh form POST, `AND user_id = ?` pada seluruh query `UPDATE reports`, validasi `move_uploaded_file()`, pembersihan aman file lama (`basename()` + `realpath()`), serta `htmlspecialchars()` pada output error dan path gambar/PDF.
- Menyelaraskan tampilan ke Eduvay Framed-Sheet (`IBM Plex Sans`, `#1b6c80`/`#131416`, menghapus `Outfit`, `#3ba77d`, kotak pink/amber, modal slate gelap, `uppercase tracking-wider`, dan `text-[10px]`).

### `riwayat.php`
- Menambahkan stylesheet FontAwesome 6.4.0 di `<head>` agar seluruh ikon tampil.
- Memperbaiki seluruh `colspan` *empty state* (`Tab 1: 8`, `Tab 2: 10`, `Tab 3: 6`, `Tab 4: 6`).
- Menghapus duplikasi atribut `style="..."` pada badge Tab 1 dan memindahkan `display: flex` kolom Aksi ke `<div class="action-cell">` di dalam `<td>`.
- Menambahkan token CSRF, `AND user_id = ?` pada query `DELETE`, dan penghapusan file aman dengan `basename()` + `realpath()`.
- Menghapus emoji `⭐`, menghapus penomoran tab `"1. / 2. / 3. / 4."`, memperbaiki null-safety Tab 3 (`subject`/`reflection`), mengganti `window.onclick` dengan `addEventListener`, dan menyelaraskan `switchTab()` ke `data-tab`.

## Verifikasi
- `php -l` untuk ketiga berkas lulus tanpa syntax error.
