---
name: data-grid-craft
description: >-
  High-density data grid, gradebook, attendance sheet, and bulk management UX patterns
  for education and LMS dashboards. Use when designing, building, or refining complex
  tabular interfaces, student gradebooks, report card matrices, bulk scoring, sticky
  headers/freeze columns, responsive horizontal scrolling, and keyboard-driven data entry.
---

# Data Grid Craft for Education & LMS (Gradebooks & Attendance)

Dalam operasional sekolah harian, guru dan staf admin menghabiskan sebagian besar waktunya di depan **tabel data** (*Gradebooks, Ledger Nilai, Presensi Kehadiran, Leger Rapor*). Jika seorang guru mengajar 5 kelas dengan 35 siswa per kelas dan memasukkan 8 nilai tugas per semester, terdapat **1.400 sel nilai** yang harus diinput.

Setiap keterlambatan input 1 detik atau keharusan klik mouse bolak-balik menyita waktu guru. Skill ini mengatur standar perancangan tabel data berkepadatan tinggi (*high-density data grids*) dengan performa cepat, interaksi ala spreadsheet (Excel), dan kenyamanan visual.

---

## 1. Anatomi Grid & Pembekuan Kolom (*Sticky & Freeze Columns*)

Pada layar ledger nilai yang memiliki banyak kolom pertemuan/tugas:

```
┌─────────────────┬──────────────────┬──────────┬──────────┬──────────┬──────────┐
│ No │ Nama Siswa │ NISN             │ Tugas 1  │ Tugas 2  │ UTS      │ UAS      │
├────┼────────────┼──────────────────┼──────────┼──────────┼──────────┼──────────┤
│ 1  │ Ahmad Fauzi│ 0081234567       │    85    │    90    │    88    │   ...    │
│ 2  │ Bella S.   │ 0081234568       │    78    │    82    │    75    │   ...    │
└────┴────────────┴──────────────────┴──────────┴──────────┴──────────┴──────────┘
▲                   ▲                 ▲                                    ▲
└─ KOLOM BEKU (STICKY LEFT) ─────────┴─ KOLOM SCROLL HORIZONTAL (DYNAMIC) ─┘
```

### Aturan Wajib:
1. **Sticky Header (Baris Atas Beku)**: Judul kolom, bobot nilai, dan KKM tetap menempel di atas saat tabel di-scroll ke bawah.
2. **Sticky Column (Kolom Kiri Beku)**: Nomor urut dan Nama Siswa wajib tetap terlihat di sisi kiri saat guru men-scroll horizontal ke kolom nilai paling kanan.
3. **Shadow / Border Indicator**: Berikan bayangan halus (*subtle elevation shadow*) pada batas pemisah kolom beku agar pengguna tahu ada konten yang sedang meluncur di bawahnya.
4. **Header Informasi Lengkap**: Baris header tidak hanya mencantumkan nama tugas, tetapi juga:
   * Batas Nilai Maksimal (misal: `/100`).
   * Nilai KKM / Kelulusan (misal: `KKM: 75`).
   * Rata-rata kelas otomatis di baris terbawah.

---

## 2. Navigasi Berbasis Papan Ketik (*Keyboard-First Navigation*)

Guru tidak boleh dipaksa menggunakan mouse untuk berpindah dari satu sel nilai ke sel nilai berikutnya. Terapkan interaksi keyboard setara spreadsheet:

* **Tombol Enter**: Simpan nilai sel saat ini dan pindah ke siswa berikutnya di bawahnya (baris $N+1$).
* **Tombol Panah (Up / Down / Left / Right)**: Berpindah antar sel nilai yang bersebelahan.
* **Tombol Tab / Shift + Tab**: Berpindah ke kolom tugas berikutnya di sebelah kanan/kiri pada siswa yang sama.
* **Auto-Select on Focus**: Saat sel nilai mendapatkan fokus, teks angka di dalamnya otomatis terseleksi (*highlighted*), sehingga guru bisa langsung mengetik nilai baru tanpa perlu menekan tombol `Backspace` terlebih dahulu.

---

## 3. Status Sel & Umpan Balik Visual (*Cell State Feedback*)

Input nilai harus memberikan konfirmasi visual instan tanpa reload halaman:

| Status Sel | Indikator Visual | Arti bagi Pengguna |
| :--- | :--- | :--- |
| **Pristine (Normal)** | Latar transparan/netral | Nilai sudah tersimpan di database |
| **Editing (Sedang Diketik)** | Border biru/aksen dengan bayangan fokus | Guru sedang mengubah angka |
| **Dirty / Saving** | Indikator titik kuning/oranye di pojok sel | Nilai sedang dikirim ke server via background AJAX |
| **Saved (Berhasil)** | Efek kilau hijau lembut sesaat (*subtle green flash 500ms*) | Nilai berhasil diamankan ke server |
| **Invalid (Error)** | Border merah dengan tooltip | Angka melebihi batas (misal: `105 > 100`) |

---

## 4. Tipografi Angka & Penataan Nilai (*Tabular Figures*)

* **Font Monospace / Tabular Nums**: Gunakan properti CSS `font-variant-numeric: tabular-nums` agar semua digit angka (0-9) memiliki lebar yang sama persis. Hal ini membuat angka puluhan dan ratusan sejajar vertikal lurus sempurna.
* **Rata Kanan untuk Angka**: Seluruh nilai angka wajib **rata kanan (*text-align: right*)**, sedangkan nama dan teks keterangan rata kiri.
* **Pembedaan Status Kosong vs Nilai Nol**:
  * `0`: Siswa mengumpulkan tetapi mendapat nilai nol (tampilkan angka `0`).
  * `-` atau `Kosong`: Siswa belum mengumpulkan tugas (jangan tampilkan `0` karena merusak kalkulasi rata-rata).
  * `I / S`: Siswa berhalangan dengan izin/sakit yang sah (badge abu-abu lembut).

---

## 5. Mode Kepadatan Tampilan (*Density Toggle*)

Sediakan tombol pengubah kepadatan baris sesuai kebutuhan perangkat guru:
* **Compact Mode (32px)**: Menampilkan lebih dari 25 siswa dalam satu layar tanpa scroll berlebihan (cocok untuk monitor desktop/laptop saat input massal).
* **Comfortable Mode (48px)**: Memberikan ruang sentuh (*touch target*) yang ramah untuk penggunaan di tablet atau layar sentuh.

---

## 6. Aksi Massal (*Bulk Batch Operations*)

Tabel nilai dan presensi yang baik selalu menyertakan jalan pintas untuk kasus umum:
1. **"Isi Semua yang Kosong dengan 0"**: Sangat berguna setelah batas pengumpulan tugas berakhir.
2. **"Tandai Semua Siswa Hadir"**: Mempercepat absensi harian, sehingga guru hanya perlu mengubah siswa yang absen/sakit.
3. **Ekspor & Impor Excel/CSV 2 Arah**: Memungkinkan guru bekerja offline di spreadsheet dan mengimpor kembali hasilnya tanpa merusak ID relasi siswa.

---

## 7. Data Grid Audit Checklist

Sebelum merilis fitur tabel nilai/presensi:
- [ ] Apakah nama siswa tetap terlihat saat men-scroll kolom hingga tugas terakhir di kanan?
- [ ] Apakah guru bisa menginput 30 nilai berturut-turut hanya dengan mengetik angka lalu menekan tombol `Enter`?
- [ ] Apakah nilai di bawah KKM memiliki indikator visual yang membedakannya dengan nilai tuntas?
- [ ] Apakah font angka menggunakan `tabular-nums` agar koma dan digit sejajar rapi?
- [ ] Apakah input nilai tervalidasi secara *realtime* (mencegah nilai negatif atau di atas batas maksimal)?
