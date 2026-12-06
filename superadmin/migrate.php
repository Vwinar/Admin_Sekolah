<?php
define('SUPERADMIN_ROOT', './');
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/superadmin_db.php';
require_once __DIR__ . '/../config/tenant.php';
require_once __DIR__ . '/includes/layout_shell.php';

$base = __DIR__ . '/..';

$old_dbs = [
    'laporan' => $base . '/laporan_harian/database/laporan.db',
    'journal' => $base . '/Journal/journal.db',
    'linum'   => $base . '/linum/database.sqlite',
];

$old_info = [];
foreach ($old_dbs as $type => $path) {
    $exists = file_exists($path);
    $size   = $exists ? filesize($path) : 0;
    $old_info[$type] = ['exists' => $exists, 'size' => $size, 'path' => $path];
}

// Baca data dari laporan.db lama
$old_school_name    = '—';
$old_admin_username = '—';
$old_user_count     = 0;
$old_report_count   = 0;
$old_student_count  = 0;

if ($old_info['laporan']['exists']) {
    try {
        $oldDb = new PDO('sqlite:' . $old_info['laporan']['path']);
        $oldDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $s = $oldDb->query("SELECT school_name FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
        if ($s) $old_school_name = $s['school_name'] ?: 'Sekolah Lama';

        $a = $oldDb->query("SELECT username FROM users WHERE role = 'admin' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($a) $old_admin_username = $a['username'];

        $old_user_count    = (int)$oldDb->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $old_report_count  = (int)$oldDb->query("SELECT COUNT(*) FROM reports")->fetchColumn();
        $old_student_count = (int)$oldDb->query("SELECT COUNT(*) FROM students")->fetchColumn();
    } catch (Exception $e) {}
}

// Rekomendasi kode tenant berikutnya
$lastId = (int)$sadb->query("SELECT COALESCE(MAX(id), 0) FROM schools")->fetchColumn();
$suggested_code = 'school_' . str_pad((string)($lastId + 1), 3, '0', STR_PAD_LEFT);

$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    $source_type = $_POST['source_type'] ?? 'local';
    $school_name = trim($_POST['school_name'] ?? '');
    $custom_code = trim($_POST['school_code'] ?? '');

    if (!$school_name && $source_type === 'local') {
        $school_name = $old_school_name !== '—' ? $old_school_name : 'Sekolah Default';
    }

    $school_code = '';
    if ($custom_code && preg_match('/^school_\d{3,6}$/', $custom_code)) {
        $school_code = $custom_code;
    } else {
        $error = "Kode tenant wajib berformat school_XXX (contoh: school_004).";
    }

    if (!$error) {
        $exists_check = $sadb->prepare("SELECT COUNT(*) FROM schools WHERE school_code = ?");
        $exists_check->execute([$school_code]);
        if ($exists_check->fetchColumn() > 0) {
            $error = "Kode sekolah '$school_code' sudah terdaftar. Gunakan kode lain.";
        } else {
            $dest_dir = SAAS_DATA_DIR . $school_code . '/';
            if (!is_dir($dest_dir) && !mkdir($dest_dir, 0755, true)) {
                $error = "Gagal membuat folder $dest_dir. Periksa permission.";
            } else {
                file_put_contents($dest_dir . '.htaccess',
                    "<FilesMatch \"\\.(sqlite|db|sqlite3)$\">\n    <IfModule mod_authz_core.c>\n        Require all denied\n    </IfModule>\n    <IfModule !mod_authz_core.c>\n        Order Allow,Deny\n        Deny from all\n    </IfModule>\n</FilesMatch>\n"
                );

                $copy_results   = [];
                $all_ok         = true;
                $detected_admin = $old_admin_username !== '—' ? $old_admin_username : 'admin';

                if ($source_type === 'upload') {
                    $upload_fields = [
                        'uploaded_laporan' => ['dst' => $dest_dir . 'laporan.db', 'name' => 'laporan.db'],
                        'uploaded_journal' => ['dst' => $dest_dir . 'journal.db', 'name' => 'journal.db'],
                        'uploaded_linum'   => ['dst' => $dest_dir . 'linum.sqlite', 'name' => 'linum.sqlite'],
                    ];
                    $files_uploaded_count = 0;

                    foreach ($upload_fields as $field => $cfg) {
                        $dst   = $cfg['dst'];
                        $fname = $cfg['name'];

                        if (isset($_FILES[$field]) && $_FILES[$field]['error'] === UPLOAD_ERR_OK && $_FILES[$field]['size'] > 0) {
                            $tmp       = $_FILES[$field]['tmp_name'];
                            $orig_name = strtolower($_FILES[$field]['name']);
                            $ext       = pathinfo($orig_name, PATHINFO_EXTENSION);

                            if (!in_array($ext, ['db', 'sqlite'], true)) {
                                $copy_results[] = ['file' => $fname, 'ok' => false, 'size' => 0, 'msg' => "Format file '$orig_name' harus .db atau .sqlite"];
                                $all_ok = false;
                                continue;
                            }

                            try {
                                $testDb = new PDO('sqlite:' . $tmp);
                                $testDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

                                if ($field === 'uploaded_laporan') {
                                    if (!$school_name) {
                                        try {
                                            $s = $testDb->query("SELECT school_name FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
                                            if ($s && !empty($s['school_name'])) $school_name = $s['school_name'];
                                        } catch (Exception $e) {}
                                    }
                                    try {
                                        $a = $testDb->query("SELECT username FROM users WHERE role = 'admin' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                                        if ($a && !empty($a['username'])) $detected_admin = $a['username'];
                                    } catch (Exception $e) {}
                                }
                                $testDb = null;
                            } catch (Exception $e) {
                                $testDb = null;
                                $copy_results[] = ['file' => $fname, 'ok' => false, 'size' => 0, 'msg' => "File '$orig_name' bukan database SQLite valid"];
                                $all_ok = false;
                                continue;
                            }

                            if (move_uploaded_file($tmp, $dst)) {
                                $copy_results[] = ['file' => $fname, 'ok' => true, 'size' => filesize($dst), 'msg' => 'Berhasil diunggah dan disimpan'];
                                $files_uploaded_count++;
                            } else {
                                $copy_results[] = ['file' => $fname, 'ok' => false, 'size' => 0, 'msg' => 'Gagal menyimpan file ke saas_data/'];
                                $all_ok = false;
                            }
                        } else {
                            if ($fname === 'journal.db') init_journal_db($dst);
                            if ($fname === 'linum.sqlite') init_linum_db($dst);
                            if ($fname === 'laporan.db') {
                                init_laporan_db($dst, 'admin', bin2hex(random_bytes(8)), 'Admin Sekolah');
                            }
                            $copy_results[] = ['file' => $fname, 'ok' => true, 'size' => file_exists($dst) ? filesize($dst) : 0, 'msg' => 'Tidak diunggah — dibuatkan database kosong'];
                        }
                    }

                    if ($files_uploaded_count === 0) {
                        $error  = 'Minimal unggah 1 file database (.db atau .sqlite) untuk mode unggah.';
                        $all_ok = false;
                    }
                } else {
                    $copy_map = [
                        $old_dbs['laporan'] => $dest_dir . 'laporan.db',
                        $old_dbs['journal'] => $dest_dir . 'journal.db',
                        $old_dbs['linum']   => $dest_dir . 'linum.sqlite',
                    ];

                    foreach ($copy_map as $src => $dst) {
                        $fname = basename($dst);
                        if (file_exists($src)) {
                            if (copy($src, $dst)) {
                                $copy_results[] = ['file' => $fname, 'ok' => true, 'size' => filesize($dst), 'msg' => 'Berhasil disalin'];
                            } else {
                                $copy_results[] = ['file' => $fname, 'ok' => false, 'size' => 0, 'msg' => 'Gagal menyalin (periksa permission)'];
                                $all_ok = false;
                            }
                        } else {
                            $copy_results[] = ['file' => $fname, 'ok' => true, 'size' => 0, 'msg' => 'File lama tidak ada — dibuat kosong'];
                            if (str_ends_with($dst, 'journal.db')) init_journal_db($dst);
                            if (str_ends_with($dst, 'linum.sqlite')) init_linum_db($dst);
                        }
                    }
                }

                if (!$error && ($all_ok || count(array_filter($copy_results, fn($r) => $r['ok'])) > 0)) {
                    if (!$school_name) $school_name = 'Sekolah Upload';

                    $sadb->prepare("INSERT INTO schools
                        (school_code, school_name, admin_username, status, notes)
                        VALUES (?, ?, ?, 'active', ?)")
                        ->execute([$school_code, $school_name, $detected_admin,
                            'Migrasi (' . ($source_type === 'upload' ? 'Upload File .db' : 'File Server Lokal') . ' ' . date('Y-m-d H:i') . ')']);
                    $new_id = $sadb->lastInsertId();

                    $sadb->prepare("INSERT INTO school_activity_log (school_id, action, details, ip_address) VALUES (?, 'migration', ?, ?)")
                        ->execute([$new_id, "Migrasi data '$school_name' ($source_type) ke kode $school_code", $_SERVER['REMOTE_ADDR'] ?? '']);

                    $success = [
                        'school_code'  => $school_code,
                        'school_name'  => $school_name,
                        'copy_results' => $copy_results,
                        'dest_dir'     => $dest_dir,
                        'login_url'    => "login.php?school=$school_code",
                    ];
                } else {
                    if (!$error) $error = 'Gagal memproses migrasi. Silakan periksa file yang diunggah.';
                    $cleanupFiles = array_merge(glob($dest_dir . '*') ?: [], glob($dest_dir . '.*') ?: []);
                    foreach ($cleanupFiles as $cf) {
                        if (is_file($cf)) { @unlink($cf); }
                    }
                    @rmdir($dest_dir);
                }
            }
        }
    }
}

function fmt_size_m(int $bytes): string {
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024)    return number_format($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
}

sa_render_head('Migrasi Data Lama');
sa_render_shell_start('migrate', 'Migrasi Data Lama');
?>

<div class="page-header">
    <div class="page-header-text">
        <h1>Migrasi Data Lama</h1>
        <p>Salin database single-tenant lama atau unggah file backup SQLite menjadi tenant sekolah baru tanpa menghapus data asli.</p>
    </div>
    <div class="page-header-actions">
        <a href="schools.php" class="btn btn-secondary">Daftar Sekolah</a>
    </div>
</div>

<?php if ($error): ?>
<div class="notice notice-danger">
    <i class="fas fa-circle-exclamation"></i>
    <span><?= htmlspecialchars($error) ?></span>
</div>
<?php endif; ?>

<?php if ($success): ?>
<section class="panel" style="max-width:680px;">
    <div class="panel-header">
        <div>
            <h2 class="panel-title">Migrasi selesai</h2>
            <p class="panel-subtitle"><?= htmlspecialchars($success['school_name']) ?> telah terdaftar sebagai tenant aktif.</p>
        </div>
        <span class="pill pill-positive">Berhasil</span>
    </div>
    <div class="panel-body">
        <div class="kv-list" style="margin-top:0;">
            <div class="kv-row">
                <span class="kv-key">Kode tenant</span>
                <span class="kv-val mono"><?= htmlspecialchars($success['school_code']) ?></span>
            </div>
            <div class="kv-row">
                <span class="kv-key">Direktori tujuan</span>
                <span class="kv-val mono"><?= htmlspecialchars(str_replace(__DIR__ . '/..', '', $success['dest_dir'])) ?></span>
            </div>
            <div class="kv-row">
                <span class="kv-key">URL login sekolah</span>
                <span class="kv-val mono"><?= htmlspecialchars($success['login_url']) ?></span>
            </div>
        </div>

        <div class="table-wrap" style="border:1px solid var(--border);border-radius:var(--radius-card);margin-bottom:16px;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>File</th>
                        <th>Status</th>
                        <th class="num">Ukuran</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($success['copy_results'] as $r): ?>
                    <tr>
                        <td class="mono"><?= htmlspecialchars($r['file']) ?></td>
                        <td>
                            <span class="pill <?= $r['ok'] ? 'pill-positive' : 'pill-negative' ?>"><?= htmlspecialchars($r['msg']) ?></span>
                        </td>
                        <td class="num mono" style="color:var(--muted);"><?= $r['size'] > 0 ? fmt_size_m((int)$r['size']) : '—' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="../<?= htmlspecialchars($success['login_url']) ?>" target="_blank" class="btn btn-primary">Buka Portal Sekolah</a>
            <a href="schools.php" class="btn btn-secondary">Lihat Daftar Sekolah</a>
        </div>
    </div>
</section>
<?php else: ?>
<form method="POST" id="migrateForm" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <!-- Pilihan Metode -->
    <div class="mode-grid">
        <label class="mode-card active" id="modeCardLocal">
            <input type="radio" name="source_type" value="local" checked onchange="toggleMigrateMode('local')">
            <div>
                <div class="mode-title">File server lokal</div>
                <div class="mode-desc">Salin database single-tenant yang sudah ada di folder proyek server ini.</div>
            </div>
        </label>
        <label class="mode-card" id="modeCardUpload">
            <input type="radio" name="source_type" value="upload" onchange="toggleMigrateMode('upload')">
            <div>
                <div class="mode-title">Unggah file (.db / .sqlite)</div>
                <div class="mode-desc">Impor file backup database langsung dari komputer Anda.</div>
            </div>
        </label>
    </div>

    <!-- Preview DB Lokal -->
    <div id="localPreviewSection" style="margin-bottom:24px;">
        <section class="panel" style="margin-bottom:16px;">
            <div class="panel-header">
                <div>
                    <h2 class="panel-title">Database lama terdeteksi di server</h2>
                    <p class="panel-subtitle">File asli tidak akan dihapus saat proses penyalinan</p>
                </div>
                <?php if ($old_school_name !== '—'): ?>
                    <span class="pill pill-neutral"><?= htmlspecialchars($old_school_name) ?> · <?= $old_user_count ?> user · <?= $old_report_count ?> laporan</span>
                <?php endif; ?>
            </div>
            <div class="panel-body-flush">
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Modul</th>
                                <th>Lokasi sumber</th>
                                <th>Status</th>
                                <th class="num">Ukuran</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $db_labels = [
                                'laporan' => ['Laporan Harian', 'laporan_harian/database/laporan.db'],
                                'journal' => ['Jurnal Mengajar', 'Journal/journal.db'],
                                'linum'   => ['Literasi & Numerasi', 'linum/database.sqlite'],
                            ];
                            foreach ($db_labels as $type => [$label, $rel_path]):
                                $di = $old_info[$type];
                            ?>
                            <tr>
                                <td class="cell-primary"><?= htmlspecialchars($label) ?></td>
                                <td class="mono" style="color:var(--muted);"><?= htmlspecialchars($rel_path) ?></td>
                                <td>
                                    <?php if ($di['exists']): ?>
                                        <span class="pill pill-positive">Ditemukan</span>
                                    <?php else: ?>
                                        <span class="pill pill-neutral">Tidak ada</span>
                                    <?php endif; ?>
                                </td>
                                <td class="num mono" style="color:var(--muted);"><?= $di['exists'] ? fmt_size_m($di['size']) : '—' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>

    <!-- Mode Upload -->
    <section id="uploadSection" class="form-section" style="display:none;">
        <div class="form-section-meta">
            <h2>Unggah file database</h2>
            <p>Unggah minimal satu file .db atau .sqlite. Modul yang tidak diunggah akan dibuatkan database kosong otomatis.</p>
        </div>
        <div class="form-panel">
            <div class="form-grid">
                <div class="field full">
                    <label class="field-label" for="uploaded_laporan">Laporan Harian (laporan.db)</label>
                    <input type="file" id="uploaded_laporan" name="uploaded_laporan" accept=".db,.sqlite" class="input" style="padding-top:5px;">
                    <span class="field-hint">Disarankan — memuat akun pengguna, data siswa, dan profil sekolah.</span>
                </div>
                <div class="field">
                    <label class="field-label" for="uploaded_journal">Jurnal Mengajar (journal.db)</label>
                    <input type="file" id="uploaded_journal" name="uploaded_journal" accept=".db,.sqlite" class="input" style="padding-top:5px;">
                    <span class="field-hint">Opsional</span>
                </div>
                <div class="field">
                    <label class="field-label" for="uploaded_linum">Literasi &amp; Numerasi (linum.sqlite)</label>
                    <input type="file" id="uploaded_linum" name="uploaded_linum" accept=".db,.sqlite" class="input" style="padding-top:5px;">
                    <span class="field-hint">Opsional</span>
                </div>
            </div>
        </div>
    </section>

    <!-- Target Tenant Config -->
    <section class="form-section">
        <div class="form-section-meta">
            <h2>Tujuan tenant SaaS</h2>
            <p>Tentukan nama sekolah dan kode tenant unik. Format kode wajib diawali school_ diikuti 3–6 digit angka.</p>
        </div>
        <div class="form-panel">
            <div class="form-grid">
                <div class="field">
                    <label class="field-label" for="schoolNameInput">Nama sekolah</label>
                    <input type="text" name="school_name" id="schoolNameInput" class="input"
                           value="<?= htmlspecialchars($old_school_name !== '—' ? $old_school_name : '') ?>"
                           placeholder="Contoh: SD Negeri Warukulon 01">
                    <span class="field-hint">Kosongkan pada mode unggah untuk membaca otomatis dari laporan.db.</span>
                </div>
                <div class="field">
                    <label class="field-label required" for="school_code">Kode tenant</label>
                    <input type="text" name="school_code" id="school_code" class="input mono"
                           value="<?= htmlspecialchars($suggested_code) ?>"
                           placeholder="school_004"
                           pattern="school_\d{3,6}"
                           title="Format: school_XXX (misal: school_004)" required>
                    <span class="field-hint">Digunakan pada URL login: <span class="mono">login.php?school=<?= htmlspecialchars($suggested_code) ?></span></span>
                </div>
            </div>
        </div>
    </section>

    <div class="form-footer">
        <button type="submit" class="btn btn-primary" id="submitBtn">Proses Migrasi Sekarang</button>
        <a href="dashboard.php" class="btn btn-secondary">Batal</a>
    </div>
</form>
<?php endif; ?>

<?php sa_render_shell_end(['js/migrate.js']); ?>
