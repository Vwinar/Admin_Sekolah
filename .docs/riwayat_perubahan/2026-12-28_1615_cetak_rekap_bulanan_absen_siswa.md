# Perbaikan Absensi Siswa Bulanan & Cetak Tanda Tangan + Audit Laporan Guru

- **Tanggal:** 2026-12-28 16:15 WIB
- **Berkas yang Diubah:**
  - [absen_siswa.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/absen_siswa.php)
- **Berkas yang Diaudit (belum diubah, menunggu persetujuan):**
  - [laporan_baru.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/laporan_baru.php)
  - [riwayat.php](file:///c:/xampp/htdocs/warukulon/laporan_harian/guru/riwayat.php)

## Ringkasan Perbaikan `absen_siswa.php`
1. Menambahkan filter **Bulan rekap & cetak** (`month`, format `YYYY-MM`) dan **Tanggal tanda tangan** (`print_date`) sehingga rekap tampil penuh 1 bulan (`1..28/29/30/31`), bukan lagi `LIMIT 7`.
2. Menambahkan layout cetak resmi **`@page { size: A4 landscape; margin: 10mm 12mm; }`** lengkap dengan:
   - Kop surat dinamis dari `settings` + `resolve_tenant_school_name()` (tanpa hardcode nama sekolah).
   - Penandaan otomatis Hari Minggu dan hari libur nasional (`holidays` bila tabel tersedia).
   - Ringkasan `H`, `S`, `I`, `A`, `%` per siswa dan baris total hadir per hari.
   - Legenda kode dan blok tanda tangan 2 kolom: **Kepala Sekolah** (`users WHERE role = 'admin'`) di kiri dan **Guru / Wali Kelas** di kanan lengkap dengan NIP (atau garis titik-titik bila kosong).
3. Memperbaiki bug eksisting: typo header `"Hadi"` → `"Hadir"`, duplikasi `</form></form>`, variabel CSS undefined (`--border-color`, `--primary-color`, `--info`, `--text-dark`), validasi whitelist status absensi, batas `assigned_class` saat `add_student`, dan menambah tombol cepat **Tandai Semua Hadir**.

## Verifikasi
- `php -l laporan_harian/guru/absen_siswa.php`: `No syntax errors detected in laporan_harian/guru/absen_siswa.php`
