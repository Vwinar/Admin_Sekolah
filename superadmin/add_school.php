<?php
define('SUPERADMIN_ROOT', './');
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/superadmin_db.php';
require_once __DIR__ . '/../config/tenant.php';
require_once __DIR__ . '/includes/layout_shell.php';

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    $school_name     = trim($_POST['school_name'] ?? '');
    $school_npsn     = trim($_POST['school_npsn'] ?? '');
    $school_level    = trim($_POST['school_level'] ?? 'SD');
    $school_address  = trim($_POST['school_address'] ?? '');
    $school_phone    = trim($_POST['school_phone'] ?? '');
    $school_email    = trim($_POST['school_email'] ?? '');
    $contact_person  = trim($_POST['contact_person'] ?? '');
    $admin_username  = trim($_POST['admin_username'] ?? '');
    $admin_password  = $_POST['admin_password'] ?? '';
    $admin_fullname  = trim($_POST['admin_fullname'] ?? '');
    $notes           = trim($_POST['notes'] ?? '');

    if (!$school_name || !$admin_username || !$admin_password) {
        $error = 'Nama sekolah, username admin, dan password admin wajib diisi.';
    } elseif (strlen($admin_password) < 6) {
        $error = 'Password admin minimal 6 karakter.';
    } else {
        $last = $sadb->query("SELECT MAX(id) FROM schools")->fetchColumn();
        $next_id = ($last ?? 0) + 1;
        $school_code = 'school_' . str_pad($next_id, 3, '0', STR_PAD_LEFT);

        $checkCodeStmt = $sadb->prepare("SELECT COUNT(*) FROM schools WHERE school_code = ?");
        while (true) {
            $checkCodeStmt->execute([$school_code]);
            $codeCount = (int)$checkCodeStmt->fetchColumn();
            $checkCodeStmt->closeCursor();
            if ($codeCount === 0) {
                break;
            }
            $next_id++;
            $school_code = 'school_' . str_pad($next_id, 3, '0', STR_PAD_LEFT);
        }
        $checkCodeStmt = null;

        $reservation = reserve_global_username($admin_username, $school_code);
        if (!$reservation['ok']) {
            $error = $reservation['message'];
        } else {
            $provisioned = provision_school_database($school_code, $admin_username, $admin_password, $admin_fullname ?: $admin_username, $school_name);

            if ($provisioned) {
                finalize_global_username($admin_username, $school_code, 1);
                $stmt = $sadb->prepare("INSERT INTO schools
                    (school_code, school_name, school_npsn, school_level, school_address, school_phone, school_email, contact_person, admin_username, status, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)");
                $stmt->execute([$school_code, $school_name, $school_npsn, $school_level, $school_address, $school_phone, $school_email, $contact_person, $admin_username, $notes]);
                $new_school_id = $sadb->lastInsertId();

                $sadb->prepare("INSERT INTO school_activity_log (school_id, action, details, ip_address) VALUES (?, 'school_created', ?, ?)")
                    ->execute([$new_school_id, "Sekolah '$school_name' ($school_code) didaftarkan.", $_SERVER['REMOTE_ADDR'] ?? '']);

                $success = "Sekolah <strong>" . htmlspecialchars($school_name) . "</strong> berhasil didaftarkan dengan kode <span class=\"mono\">" . htmlspecialchars($school_code) . "</span>.";
            } else {
                if (!empty($reservation['reserved_new'])) {
                    release_global_username($admin_username, $school_code, 0);
                }
                $error = "Gagal membuat database untuk sekolah. Periksa izin folder saas_data/.";
            }
        }
    }
}

sa_render_head('Tambah Sekolah');
sa_render_shell_start('add_school', 'Tambah Sekolah');
?>

<div class="page-header">
    <div class="page-header-text">
        <h1>Tambah Sekolah Baru</h1>
        <p>Daftarkan tenant sekolah baru — 3 database SQLite (laporan, jurnal, linum) akan dibuat otomatis.</p>
    </div>
    <div class="page-header-actions">
        <a href="schools.php" class="btn btn-secondary">Kembali ke daftar</a>
    </div>
</div>

<?php if ($error): ?>
<div class="notice notice-danger">
    <i class="fas fa-circle-exclamation"></i>
    <span><?= htmlspecialchars($error) ?></span>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="panel" style="max-width:640px;">
    <div class="panel-header">
        <div>
            <h2 class="panel-title">Sekolah berhasil didaftarkan</h2>
            <p class="panel-subtitle"><?= $success ?></p>
        </div>
        <span class="pill pill-positive">Aktif</span>
    </div>
    <div class="panel-body">
        <div class="kv-list" style="margin-top:0;">
            <div class="kv-row">
                <span class="kv-key">Direktori database</span>
                <span class="kv-val mono">saas_data/<?= htmlspecialchars($school_code ?? '') ?>/</span>
            </div>
            <div class="kv-row">
                <span class="kv-key">Username admin</span>
                <span class="kv-val mono"><?= htmlspecialchars($admin_username ?? '') ?></span>
            </div>
            <div class="kv-row">
                <span class="kv-key">Password awal</span>
                <span class="kv-val mono"><?= htmlspecialchars($admin_password ?? '') ?></span>
            </div>
            <div class="kv-row">
                <span class="kv-key">URL login tenant</span>
                <span class="kv-val mono">login.php?school=<?= htmlspecialchars($school_code ?? '') ?></span>
            </div>
        </div>
        <div class="notice notice-warning" style="margin-bottom:16px;">
            <i class="fas fa-triangle-exclamation"></i>
            <span>Simpan kredensial di atas dan berikan kepada admin sekolah. Password dapat diubah setelah login.</span>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="add_school.php" class="btn btn-primary">Tambah Sekolah Lain</a>
            <a href="schools.php" class="btn btn-secondary">Lihat Semua Sekolah</a>
        </div>
    </div>
</div>
<?php else: ?>
<form method="POST" id="addSchoolForm">
    <?= csrf_field() ?>

    <section class="form-section">
        <div class="form-section-meta">
            <h2>Identitas sekolah</h2>
            <p>Informasi profil lembaga pendidikan yang akan ditampilkan pada portal login dan laporan.</p>
        </div>
        <div class="form-panel">
            <div class="form-grid">
                <div class="field full">
                    <label class="field-label required" for="school_name">Nama sekolah</label>
                    <input type="text" id="school_name" name="school_name" class="input" placeholder="Contoh: SD Negeri Warukulon 01" value="<?= htmlspecialchars($_POST['school_name'] ?? '') ?>" required>
                </div>
                <div class="field">
                    <label class="field-label" for="school_npsn">NPSN</label>
                    <input type="text" id="school_npsn" name="school_npsn" class="input mono" placeholder="Contoh: 20234567" value="<?= htmlspecialchars($_POST['school_npsn'] ?? '') ?>">
                    <span class="field-hint">Nomor Pokok Sekolah Nasional</span>
                </div>
                <div class="field">
                    <label class="field-label" for="school_level">Jenjang sekolah</label>
                    <select id="school_level" name="school_level" class="select" style="width:100%;">
                        <?php foreach (['SD','SMP','SMA','SMK','MI','MTs','MA','TK','PAUD','Lainnya'] as $lvl): ?>
                        <option value="<?= $lvl ?>" <?= ($_POST['school_level'] ?? 'SD') === $lvl ? 'selected' : '' ?>><?= $lvl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field full">
                    <label class="field-label" for="school_address">Alamat sekolah</label>
                    <textarea id="school_address" name="school_address" class="textarea" rows="2" placeholder="Jl. Contoh No. 1, Desa, Kecamatan, Kabupaten"><?= htmlspecialchars($_POST['school_address'] ?? '') ?></textarea>
                </div>
                <div class="field">
                    <label class="field-label" for="school_phone">Nomor telepon</label>
                    <input type="text" id="school_phone" name="school_phone" class="input" placeholder="021-1234567" value="<?= htmlspecialchars($_POST['school_phone'] ?? '') ?>">
                </div>
                <div class="field">
                    <label class="field-label" for="school_email">Email sekolah</label>
                    <input type="email" id="school_email" name="school_email" class="input" placeholder="sekolah@example.com" value="<?= htmlspecialchars($_POST['school_email'] ?? '') ?>">
                </div>
                <div class="field full">
                    <label class="field-label" for="contact_person">Kontak person (Kepala Sekolah)</label>
                    <input type="text" id="contact_person" name="contact_person" class="input" placeholder="Nama lengkap Kepala Sekolah" value="<?= htmlspecialchars($_POST['contact_person'] ?? '') ?>">
                </div>
            </div>
        </div>
    </section>

    <section class="form-section">
        <div class="form-section-meta">
            <h2>Akun admin sekolah</h2>
            <p>Kredensial login pertama untuk operator atau kepala sekolah. Username harus unik lintas seluruh tenant.</p>
        </div>
        <div class="form-panel">
            <div class="form-grid">
                <div class="field">
                    <label class="field-label required" for="admin_username">Username admin</label>
                    <input type="text" id="admin_username" name="admin_username" class="input mono" placeholder="admin_sdw" value="<?= htmlspecialchars($_POST['admin_username'] ?? '') ?>" required pattern="[a-zA-Z0-9_]{3,30}" title="3-30 karakter, hanya huruf, angka, dan underscore">
                    <span class="field-hint">3–30 karakter: huruf, angka, underscore</span>
                </div>
                <div class="field">
                    <label class="field-label required" for="admin_password">Password admin</label>
                    <input type="text" id="admin_password" name="admin_password" class="input mono" placeholder="Min. 6 karakter" value="<?= htmlspecialchars($_POST['admin_password'] ?? 'admin123') ?>" required minlength="6">
                    <span class="field-hint">Dapat diubah setelah login</span>
                </div>
                <div class="field full">
                    <label class="field-label" for="admin_fullname">Nama lengkap admin</label>
                    <input type="text" id="admin_fullname" name="admin_fullname" class="input" placeholder="Kepala Sekolah / Operator" value="<?= htmlspecialchars($_POST['admin_fullname'] ?? '') ?>">
                </div>
                <div class="field full">
                    <label class="field-label" for="notes">Catatan (opsional)</label>
                    <textarea id="notes" name="notes" class="textarea" rows="2" placeholder="Catatan internal tentang sekolah ini..."><?= htmlspecialchars($_POST['notes'] ?? '') ?></textarea>
                </div>
            </div>
        </div>
    </section>

    <div class="form-footer">
        <button type="submit" class="btn btn-primary" id="submitBtn">Daftarkan Sekolah &amp; Buat Database</button>
        <a href="schools.php" class="btn btn-secondary">Batal</a>
    </div>
</form>

<script>
document.getElementById('addSchoolForm')?.addEventListener('submit', function () {
    const btn = document.getElementById('submitBtn');
    if (btn) {
        btn.innerHTML = '<span class="spinner"></span> Membuat database...';
        btn.disabled = true;
    }
});
</script>
<?php endif; ?>

<?php sa_render_shell_end(); ?>
