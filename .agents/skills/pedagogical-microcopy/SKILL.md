---
name: pedagogical-microcopy
description: >-
  Educational UX copywriting, empathetic messaging, microcopy, and cognitive load reduction for LMS
  (Learning Management Systems). Use when writing or refining instructions for quizzes, exams, assignments,
  status badges, empty states, error notices, teacher feedback templates, grade releases, and countdown timer warnings.
  Reduces anxiety, eliminates ambiguity, and maintains academic trust.
---

# Pedagogical Microcopy & Cognitive Load Skill

Dalam aplikasi LMS (*Learning Management System*), pengguna berada dalam kondisi beban kognitif tinggi (*high cognitive load*) dan kecemasan akademis (*academic anxiety*). Satu kata yang ambigu dalam tombol atau instruksi kuis dapat memicu kepanikan siswa atau kesalahan fatal input nilai oleh guru.

Skill ini mengatur prinsip, diksi, dan audit teks antarmuka (*microcopy*) agar ramah, presisi, menenangkan, dan memandu tindakan secara jelas.

---

## 1. Prinsip Utama (Core Principles)

### 1.1 Kejelasan Mengalahkan Kepintaran (*Clarity over Cleverness*)
* Jangan gunakan jargon sistemik jika istilah akademis yang akrab sudah ada.
  * ❌ *Trigger Evaluasi Akhir*
  * ✅ *Mulai Ujian Semester*
* Tombol aksi harus menyatakan **hasil nyata** dari tindakan, bukan kata kerja umum.
  * ❌ *Submit* atau *Kirim* (pada akhir kuis)
  * ✅ *Kumpulkan Semua Jawaban* (memberikan rasa kepastian)

### 1.2 Pesan Kesalahan yang Empatis & Menenangkan (*Anxiety-Reducing Errors*)
Ketika koneksi gagal atau sistem bermasalah saat ujian, siswa berpikir nilai mereka hangus. Pesan error **wajib** mencakup:
1. **Apa yang sebenarnya terjadi** (dalam bahasa manusia, bukan kode HTTP).
2. **Status keamanan data** (yakinkan bahwa jawaban tidak hilang).
3. **Langkah konkret berikutnya** yang harus diambil.

* ❌ *"Error 500: Failed to persist quiz responses. Hubungi administrator."*
* ✅ *"Koneksi internet terputus, namun jawaban Anda aman tersimpan di perangkat ini. Sistem sedang mencoba menghubungkan ulang secara otomatis... Jangan tutup halaman ini."*

### 1.3 Kejelasan Status Akademis (*Unambiguous Statuses*)
Hindari ambiguitas antara belum dikerjakan, sedang dikerjakan, dan belum dinilai.

| Status Sistem | Diksi yang Tepat (Siswa) | Diksi yang Tepat (Guru) | Catatan UX |
| :--- | :--- | :--- | :--- |
| `pending_submission` | **Belum Dikerjakan** | **Belum Mengumpulkan** | Indikator netral |
| `draft` / `in_progress` | **Sedang Dikerjakan** | **Sedang Berlangsung** | Tampilkan progres (misal: 14/20 soal) |
| `submitted_ungraded` | **Menunggu Penilaian** | **Perlu Dinilai** | Beri penekanan urgensi untuk guru |
| `graded_passed` | **Tuntas / Memenuhi KKM** | **Tuntas (>= KKM)** | Gunakan warna hijau seimbang |
| `graded_remedial` | **Perlu Remedial** | **Di Bawah KKM** | Hindari kata "Gagal" yang mematahkan semangat |
| `late_submission` | **Terkumpul (Terlambat)** | **Terlambat Dikumpulkan** | Catat selisih waktu keterlambatan |

---

## 2. Kamus Diksi Standar LMS (Indonesian & English)

### 2.1 Dialog & Modal Konfirmasi Berisiko Tinggi
Sebelum tindakan destruktif atau final terjadi, berikan konfirmasi eksplisit dengan data kontekstual:

#### Saat Siswa Mengumpulkan Ujian:
* **Jika semua soal sudah dijawab:**
  * **Judul**: Kumpulkan Ujian Sekarang?
  * **Deskripsi**: Anda telah menjawab seluruh **{total} soal**. Setelah dikumpulkan, jawaban tidak dapat diubah kembali.
  * **Aksi Batal**: Periksa Kembali Jawaban
  * **Aksi Utama**: Ya, Kumpulkan Ujian

* **Jika masih ada soal yang belum dijawab (Crucial!):**
  * **Judul**: Masih Ada {unanswered} Soal yang Belum Dijawab!
  * **Deskripsi**: Anda baru menjawab **{answered} dari {total} soal**. Apakah Anda yakin ingin menyelesaikan ujian sekarang?
  * **Aksi Batal**: Kembali Kerjakan Soal *(fokuskan tombol ini sebagai default)*
  * **Aksi Sekunder**: Tetap Kumpulkan

#### Saat Guru Menyimpan Nilai Massal:
* **Judul**: Publikasikan Nilai ke Siswa?
* **Deskripsi**: Nilai untuk **{count} siswa** di kelas **{class_name}** akan langsung terlihat di akun masing-masing siswa dan wali murid.
* **Aksi Utama**: Publikasikan Sekarang
* **Aksi Batal**: Simpan Sebagai Draf

---

### 2.2 Microcopy Indikator Waktu (Timer & Countdown)
* **Waktu Normal**: `Sisa Waktu: 45 Menit 12 Detik` (Warna netral/monokrom).
* **Menjelang Habis (<= 5 Menit)**: `Sisa Waktu: 04:59 — Segera selesaikan jawaban Anda` (Transisi ke aksen kuning/oranye hangat, hindari merah sirine yang membuat panik mendadak).
* **Waktu Habis**: `Waktu Ujian Telah Selesai. Sistem sedang mengumpulkan seluruh jawaban Anda secara otomatis...`

---

### 2.3 Empty States yang Mendidik (*Actionable Empty States*)
Jangan biarkan layar kosong hanya bertuliskan *"Tidak ada data"*. Jelaskan konteks dan tombol tindakan:

* **Halaman Tugas Siswa (Kosong)**:
  * **Icon**: Ilustrasi buku tertutup / checklist santai.
  * **Judul**: Belum Ada Tugas Aktif
  * **Deskripsi**: Guru belum memberikan tugas baru untuk minggu ini. Anda dapat mempelajari modul materi yang tersedia.
  * **Aksi**: Buka Materi Pelajaran

* **Halaman Bank Soal Guru (Kosong)**:
  * **Judul**: Bank Soal Masih Kosong
  * **Deskripsi**: Buat soal pertama Anda atau impor soal dari berkas Excel/Word untuk mulai menyusun kuis.
  * **Aksi Utama**: Buat Soal Baru
  * **Aksi Sekunder**: Unggah Template Excel

---

## 3. Checklist Audit Microcopy LMS

Sebelum merilis antarmuka atau komponen baru di LMS:
- [ ] Apakah setiap tombol aksi berisiko tinggi memiliki verifikasi bertingkat?
- [ ] Apakah ada pesan error teknis mentah (seperti *SQLSTATE*, *500 Internal Error*, *Undefined index*) yang bocor ke layar pengguna?
- [ ] Apakah perbedaan antara nilai `0` dan `Belum Mengerjakan` terlihat jelas di mata guru dan siswa?
- [ ] Apakah teks feedback dan status memotivasi dan tidak menghakimi siswa?
- [ ] Apakah label formulir mencantumkan format yang diminta (misal: *"Maksimal ukuran file: 10MB. Format: PDF atau DOCX"* tepat di bawah tombol upload)?
