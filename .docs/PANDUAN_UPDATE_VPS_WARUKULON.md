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

### Alternatif: `git pull` Langsung di SSH VPS (Direkomendasikan: `--ff-only`)

Jika `/opt/warukulon` sudah memiliki `.git`, **backup `saas_data/` terlebih dahulu** dan gunakan `--ff-only` (hindari `--rebase --autostash` sebagai default karena mudah memicu konflik *autostash* akibat perbedaan CRLF/LF dan file `.db` yang ter-track di Git):

```bash
sudo cp -a /opt/warukulon/saas_data /tmp/saas_data_bak_$(date +%Y%m%d_%H%M)
cd /opt/warukulon
sudo git pull --ff-only origin main
sudo chown -R www-data:www-data /opt/warukulon
sudo systemctl restart warukulon-frankenphp
sudo git log -1 --oneline
```

> **Troubleshooting jika `git pull` gagal di VPS (JANGAN jalankan `git reset --hard` agar `saas_data/` aman):**
>
> 1. **Jika ada error `untracked working tree files would be overwritten by merge`:**
>    Pindahkan hanya file *untracked* yang bentrok ke backup di `/tmp` lalu `git pull --ff-only`:
>    ```bash
>    cd /opt/warukulon
>    BAK="/tmp/warukulon_untracked_bak_$(date +%Y%m%d_%H%M)"
>    sudo mkdir -p "$BAK"
>    sudo git fetch origin main
>    sudo bash -c '
>      BAK="'"$BAK"'"
>      comm -12 <(git ls-files --others --exclude-standard | sort) <(git ls-tree -r --name-only origin/main | sort) | while IFS= read -r f; do
>        mkdir -p "$BAK/$(dirname "$f")"
>        mv "$f" "$BAK/$f"
>        echo "Dipindah ke backup: $f"
>      done
>    '
>    sudo git pull --ff-only origin main
>    ```
>
> 2. **Jika ada error `you have unmerged files` (sisa konflik *autostash*):**
>    Cek file konflik tanpa *pager* dan tanpa peringatan CRLF terlebih dahulu:
>    ```bash
>    cd /opt/warukulon
>    sudo git --no-pager -c core.safecrlf=false diff --name-only --diff-filter=U
>    sudo git --no-pager stash list
>    ```
>    Jika file yang konflik **bukan database** (hanya file kode PHP/CSS/JS), pulihkan file tersebut dari `HEAD` lalu jalankan `git pull --ff-only origin main`:
>    ```bash
>    sudo git checkout HEAD -- <daftar_file_kode_konflik>
>    sudo git --no-pager -c core.safecrlf=false diff --name-only --diff-filter=U
>    sudo git pull --ff-only origin main
>    sudo chown -R www-data:www-data /opt/warukulon
>    sudo systemctl restart warukulon-frankenphp
>    sudo git log -1 --oneline
>    ```
>    *(Jika file yang konflik adalah `.db`/`.sqlite`, **jangan** ditimpa dari Git — periksa dan pertahankan file live dari `/opt/warukulon/saas_data/` atau backup di `/tmp/saas_data_bak_*`.)*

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
