# Panduan Update Aman Aplikasi Warukulon (Eduvay SaaS) ke VPSIndonesia

> **Aturan Penting:** Data sekolah tenant (database SQLite `superadmin.db`, `school_001/`, `school_002/`, dst.) serta file upload runtime berada di folder `saas_data/`, `laporan_harian/database/`, `laporan_harian/uploads/`, `linum/uploads/`, `Journal/journal.db`, dan `linum/database.sqlite`. **Jangan pernah menimpa folder/file tersebut** saat update kode ke VPS (misalnya jangan menggunakan `git archive` tanpa `--exclude`, karena file `.db` ikut ter-track di Git).

---

## 1. Alur Push dari Lokal ke GitHub

Pastikan **hanya file kode** yang di-commit dan di-push (jangan sertakan perubahan file `.db` lokal):

```powershell
cd C:\xampp\htdocs\warukulon
git status --short
git add <daftar_file_kode_yang_diubah>
git commit -m "fix/feat: deskripsi perubahan"
git push origin main
```

---

## 2. Alur Update Aman ke VPSIndonesia (`/opt/warukulon`)

### Cara Utama (Dari PowerShell Windows Lokal — Tanpa Token GitHub & Aman `saas_data/`)

Jalankan perintah berikut di **PowerShell Windows lokal**:

```powershell
tar --exclude=".git" --exclude="saas_data" --exclude="laporan_harian/database" --exclude="laporan_harian/uploads" --exclude="linum/uploads" --exclude="Journal/journal.db" --exclude="linum/database.sqlite" -czf "$env:TEMP\warukulon_upd.tar.gz" -C "C:\xampp\htdocs\warukulon" . ; scp -P 20193 "$env:TEMP\warukulon_upd.tar.gz" deploy@38.101.58.133:/tmp/warukulon_upd.tar.gz ; Remove-Item "$env:TEMP\warukulon_upd.tar.gz" -Force ; ssh -p 20193 deploy@38.101.58.133 "sudo tar -xzf /tmp/warukulon_upd.tar.gz -C /opt/warukulon && rm -f /tmp/warukulon_upd.tar.gz && sudo chown -R www-data:www-data /opt/warukulon && sudo systemctl restart warukulon-frankenphp"
```

### Alternatif: `git pull` Langsung di SSH VPS

Jika `/opt/warukulon` sudah memiliki `.git`, **backup `saas_data/` terlebih dahulu** sebelum `git pull` (karena beberapa `.db` masih ter-track di Git):

```bash
sudo cp -a /opt/warukulon/saas_data /tmp/saas_data_bak_$(date +%Y%m%d_%H%M)
cd /opt/warukulon
sudo git pull --rebase --autostash origin main
sudo chown -R www-data:www-data /opt/warukulon
sudo systemctl restart warukulon-frankenphp
```

---

## 3. Verifikasi Setelah Update

Cek status service dan uji halaman di VPS:

```bash
sudo systemctl status warukulon-frankenphp --no-pager
```

---

## 4. Pemulihan Darurat Jika `superadmin.db` Tertimpa

Jika daftar sekolah di `superadmin.db` hilang/tertimpa versi lama sementara folder `school_00X/` masih ada di `/opt/warukulon/saas_data/`:

1. Cek folder tenant yang ada:
   ```bash
   ls -la /opt/warukulon/saas_data/
   ```
2. Daftarkan ulang tenant (ganti `school_004` sesuai kode folder yang ada):
   ```bash
   sudo php -r '
   $code = "school_004";
   $sadb = new PDO("sqlite:/opt/warukulon/saas_data/superadmin.db");
   $sadb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
   $tdb = new PDO("sqlite:/opt/warukulon/saas_data/$code/laporan.db");
   $name = $tdb->query("SELECT school_name FROM settings WHERE id=1")->fetchColumn() ?: "Sekolah $code";
   $admin = $tdb->query("SELECT id, username FROM users WHERE role=\"admin\" ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
   $sadb->prepare("INSERT OR IGNORE INTO schools (school_code, school_name, school_level, admin_username, status) VALUES (?, ?, \"SD\", ?, \"active\")")
        ->execute([$code, $name, $admin["username"] ?? "admin"]);
   $users = $tdb->query("SELECT id, username FROM users")->fetchAll(PDO::FETCH_ASSOC);
   $ins = $sadb->prepare("INSERT OR IGNORE INTO global_usernames (username, school_code, user_id) VALUES (?, ?, ?)");
   foreach ($users as $u) { $ins->execute([strtolower($u["username"]), $code, $u["id"]]); }
   echo "Pulih: $code -> $name (" . count($users) . " user)\n";
   ' && sudo chown -R www-data:www-data /opt/warukulon/saas_data
   ```
