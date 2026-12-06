---
name: cbt-resilience
description: >-
  Architecture, fault-tolerance, state recovery, and exam integrity guidelines for CBT
  (Computer-Based Test) and online quiz engines in LMS. Use when designing, reviewing,
  or implementing exam timers, offline-first answer caching, connection drop recovery,
  auto-save heartbeats, anti-cheat tolerances, and zero-data-loss submission pipelines.
---

# CBT Resilience & Exam Integrity Skill

Ujian daring (*Computer-Based Test*) adalah fitur dengan taruhan tertinggi (*highest stakes*) dalam LMS. Kegagalan sistem saat ujian (seperti jawaban hilang karena koneksi putus atau tombol submit double-clicked) merusak kredibilitas sekolah dan menimbulkan trauma akademis bagi siswa.

Skill ini mengatur arsitektur ketahanan, sinkronisasi state lokal, pencegahan kehilangan data, dan integritas ujian tanpa merugikan siswa (*hostile UX*).

---

## 1. Prinsip Utama: Zero-Data-Loss (Nol Kehilangan Data)

Setiap interaksi pemilihan jawaban siswa **wajib** berhasil disimpan di setidaknya satu lapisan penyimpanan dalam waktu kurang dari 50ms, bahkan jika koneksi internet terputus total.

### Lapisan Penyimpanan Bertingkat (Three-Tier Persistence)

```
[ Siswa Memilih Jawaban ]
          │
          ▼
1. Memory / Component State (< 5ms)
          │
          ▼
2. Local Storage / IndexedDB (< 20ms) ──► Jawaban Dijamin Aman di Perangkat
          │
          ▼ (Background Debounce: 800ms - 1500ms)
3. Server REST API / WebSocket ─────────► Sinkronisasi ke Database Utama
```

* Jika langkah 3 gagal karena jaringan putus, jawaban **tidak boleh hilang**. Sistem masuk ke antrean *offline sync* dan otomatis mengirim ulang ketika koneksi pulih (*retry with exponential backoff*).
* Berikan indikator visual halus di sudut atas layar:
  * 🟢 **Tersimpan di Server** (Semua jawaban sinkron)
  * 🟡 **Menyimpan ke Server...** (Sedang mengirim paket jawaban)
  * 🔴 **Tersimpan di Perangkat (Offline)** (Koneksi terputus, data tetap aman di browser)

---

## 2. Sinkronisasi Waktu Ujian (Server-Authoritative Timer)

**PANTANGAN**: Jangan pernah mengandalkan jam sistem perangkat pengguna (`new Date()`) atau sekadar `setInterval(..., 1000)` lokal. Jam komputer siswa bisa dimanipulasi mundur atau mengalami *clock drift* saat tab di-minimize.

### Algoritma Timer yang Tangguh:
1. Saat halaman ujian pertama kali dimuat, server mengirimkan:
   * `server_now`: Timestamp server saat ini (misal dalam milidetik).
   * `exam_end_time`: Timestamp batas akhir ujian di server.
2. Hitung selisih waktu (*clock drift offset*):
   $$\text{offset} = \text{server\_now} - \text{client\_now}$$
3. Pada setiap detik tampilan timer:
   $$\text{effective\_now} = \text{Date.now}() + \text{offset}$$
   $$\text{remaining\_seconds} = \max\left(0, \frac{\text{exam\_end\_time} - \text{effective\_now}}{1000}\right)$$
4. **Heartbeat Sinkronisasi**: Setiap 60 detik atau setiap perpindahan soal, lakukan sinkronisasi sisa waktu dengan server sekaligus mengecek status sesi aktif.
5. **Server Grace Period**: Server harus memberikan toleransi keterlambatan (*grace period*) minimal 30–60 detik setelah waktu habis untuk menampung paket kiriman jawaban terakhir dari koneksi yang lambat.

---

## 3. Pemulihan Sesi Bencana (Crash & Reload Recovery)

Jika laptop siswa mati, browser ditutup, atau halaman di-refresh:
1. **Identifikasi State**: Simpan kunci identitas di LocalStorage:
   `cbt_session_{exam_id}_{student_id}`
2. **Data yang Wajib Dipulihkan**:
   * ID Soal aktif saat ini.
   * Riwayat seluruh opsi yang dipilih.
   * Daftar soal yang ditandai ragu-ragu (*flagged questions*).
   * Token sesi ujian.
3. Saat siswa membuka kembali halaman ujian, halaman langsung me-restore seluruh state dari LocalStorage tanpa memaksa siswa mulai dari soal nomor 1 lagi.

---

## 4. Pipeline Pengumpulan Aman (Safe Submission Pipeline)

1. **Idempotency Key (Kunci Unik Pengumpulan)**:
   * Buat UUID unik untuk setiap percobaan pengumpulan (`attempt_token`).
   * Jika siswa menekan tombol "Kumpulkan" berkali-kali karena koneksi lambat, server mengenali UUID yang sama dan tidak menduplikasi data atau menimbulkan error integrity constraint.
2. **Lockout UI Seketika**:
   * Segera nonaktifkan tombol kumpulkan (`disabled = true`) dan tampilkan loader animasi begitu tombol ditekan.
3. **Double Verification Sebelum Force Close**:
   * Sebelum menutup ujian, server memverifikasi apakah ada jawaban di perangkat siswa yang belum sempat tersinkronisasi. Kirim seluruh payload *offline cache* bersamaan dengan request finalisasi ujian.

---

## 5. Proctoring & Deteksi Kecurangan yang Adil (Fair Integrity)

Banyak sistem CBT memperlakukan siswa seperti kriminal hanya karena notifikasi Windows atau touchpad tergeser. Terapkan prinsip integritas yang adil:

* **Toleransi Tab Switch / Window Blur**:
  * Berikan ambang batas peringatan (*warning count*), misal: maksimal 3 kali sebelum ujian otomatis terkunci.
  * Catat setiap peristiwa perpindahan tab dengan timestamp server yang jelas:
    `[2026-10-23 21:15:02] Siswa berpindah jendela (Durasi: 4 detik)`.
* **Disable Shortcut Berbahaya**:
  * Cegah shortcut print screen (`Ctrl+P`, `PrtScn`), view source (`Ctrl+U`), dan context menu (klik kanan) pada elemen soal.
* **Toleransi Masuk Akal**:
  * Jangan langsung mengeluarkan siswa saat terjadi gangguan sistem. Guru/Pengawas harus memiliki tombol darurat di dashboard pengawas: *"Reset Login Siswa"* atau *"Tambah Waktu Siswa (+10 Menit)"* jika terjadi kendala teknis perangkat di kelas.

---

## 6. CBT Resilience Checklist

Sebelum merilis modul ujian daring:
- [ ] Apakah jika kabel LAN dicabut di tengah pengerjaan soal, jawaban masih tersimpan di LocalStorage?
- [ ] Apakah timer tetap akurat jika jam laptop siswa dimajukan atau dimundurkan 2 jam?
- [ ] Apakah ada tombol darurat bagi pengawas untuk membuka kembali ujian siswa yang terkunci?
- [ ] Apakah request submit bersifat idempoten (bebas duplikasi data)?
- [ ] Apakah sistem otomatis mengumpulkan jawaban saat timer server habis tanpa menghilangkan jawaban yang sedang diketik?
