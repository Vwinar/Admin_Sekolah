<?php
define('SUPERADMIN_ROOT', './');
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/superadmin_db.php';
require_once __DIR__ . '/includes/layout_shell.php';

$error   = '';
$success = '';

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: schools.php'); exit; }

$stmtSchool = $sadb->prepare("SELECT * FROM schools WHERE id = ?");
$stmtSchool->execute([$id]);
$school = $stmtSchool->fetch();
if (!$school) { header('Location: schools.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    $school_name    = trim($_POST['school_name'] ?? '');
    $school_npsn    = trim($_POST['school_npsn'] ?? '');
    $school_level   = trim($_POST['school_level'] ?? 'SD');
    $school_address = trim($_POST['school_address'] ?? '');
    $school_phone   = trim($_POST['school_phone'] ?? '');
    $school_email   = trim($_POST['school_email'] ?? '');
    $contact_person = trim($_POST['contact_person'] ?? '');
    $status         = trim($_POST['status'] ?? 'active');
    if (!in_array($status, ['active', 'inactive', 'suspended'], true)) {
        $status = 'active';
    }
    $notes = trim($_POST['notes'] ?? '');

    if (!$school_name) {
        $error = 'Nama sekolah wajib diisi.';
    } else {
        $sadb->prepare("UPDATE schools SET
            school_name = ?, school_npsn = ?, school_level = ?, school_address = ?,
            school_phone = ?, school_email = ?, contact_person = ?, status = ?, notes = ?
            WHERE id = ?")
            ->execute([$school_name, $school_npsn, $school_level, $school_address, $school_phone, $school_email, $contact_person, $status, $notes, $id]);

        $sadb->prepare("INSERT INTO school_activity_log (school_id, action, details, ip_address) VALUES (?, 'school_updated', ?, ?)")
            ->execute([$id, "Data sekolah '$school_name' diperbarui.", $_SERVER['REMOTE_ADDR'] ?? '']);

        $stmtSchool->execute([$id]);
        $school = $stmtSchool->fetch();
        $success = "Data sekolah berhasil diperbarui.";
    }
}

sa_render_head('Edit Sekolah');
sa_render_shell_start('schools', 'Edit Sekolah');
?>

<div class="page-header">
    <div class="page-header-text">
        <h1><?= htmlspecialchars($school['school_name']) ?></h1>
        <p>Kode tenant <span class="mono"><?= htmlspecialchars($school['school_code']) ?></span> · Direktori <span class="mono">saas_data/<?= htmlspecialchars($school['school_code']) ?>/</span></p>
    </div>
    <div class="page-header-actions">
        <a href="../login.php?school=<?= urlencode($school['school_code']) ?>" target="_blank" class="btn btn-secondary">Buka Portal</a>
        <a href="schools.php" class="btn btn-secondary">Kembali</a>
    </div>
</div>

<?php if ($error): ?>
<div class="notice notice-danger">
    <i class="fas fa-circle-exclamation"></i>
    <span><?= htmlspecialchars($error) ?></span>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="notice notice-success">
    <i class="fas fa-circle-check"></i>
    <span><?= htmlspecialchars($success) ?></span>
</div>
<?php endif; ?>

<form method="POST">
    <?= csrf_field() ?>

    <section class="form-section">
        <div class="form-section-meta">
            <h2>Informasi sekolah</h2>
            <p>Perbarui nama, NPSN, jenjang, alamat, serta kontak resmi sekolah.</p>
        </div>
        <div class="form-panel">
            <div class="form-grid">
                <div class="field full">
                    <label class="field-label required" for="school_name">Nama sekolah</label>
                    <input type="text" id="school_name" name="school_name" class="input" value="<?= htmlspecialchars($school['school_name']) ?>" required>
                </div>
                <div class="field">
                    <label class="field-label" for="school_npsn">NPSN</label>
                    <input type="text" id="school_npsn" name="school_npsn" class="input mono" value="<?= htmlspecialchars($school['school_npsn'] ?? '') ?>">
                </div>
                <div class="field">
                    <label class="field-label" for="school_level">Jenjang</label>
                    <select id="school_level" name="school_level" class="select" style="width:100%;">
                        <?php foreach (['SD','SMP','SMA','SMK','MI','MTs','MA','TK','PAUD','Lainnya'] as $lvl): ?>
                        <option value="<?= $lvl ?>" <?= ($school['school_level'] ?? 'SD') === $lvl ? 'selected' : '' ?>><?= $lvl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field full">
                    <label class="field-label" for="school_address">Alamat</label>
                    <textarea id="school_address" name="school_address" class="textarea" rows="2"><?= htmlspecialchars($school['school_address'] ?? '') ?></textarea>
                </div>
                <div class="field">
                    <label class="field-label" for="school_phone">Telepon</label>
                    <input type="text" id="school_phone" name="school_phone" class="input" value="<?= htmlspecialchars($school['school_phone'] ?? '') ?>">
                </div>
                <div class="field">
                    <label class="field-label" for="school_email">Email</label>
                    <input type="email" id="school_email" name="school_email" class="input" value="<?= htmlspecialchars($school['school_email'] ?? '') ?>">
                </div>
                <div class="field full">
                    <label class="field-label" for="contact_person">Kontak person</label>
                    <input type="text" id="contact_person" name="contact_person" class="input" value="<?= htmlspecialchars($school['contact_person'] ?? '') ?>">
                </div>
            </div>
        </div>
    </section>

    <section class="form-section">
        <div class="form-section-meta">
            <h2>Status &amp; catatan</h2>
            <p>Sekolah berstatus Nonaktif atau Ditangguhkan tidak dapat diakses pengguna saat login.</p>
        </div>
        <div class="form-panel">
            <div class="form-grid">
                <div class="field">
                    <label class="field-label" for="status">Status akses</label>
                    <select id="status" name="status" class="select" style="width:100%;">
                        <option value="active"    <?= $school['status'] === 'active'    ? 'selected' : '' ?>>Aktif</option>
                        <option value="inactive"  <?= $school['status'] === 'inactive'  ? 'selected' : '' ?>>Nonaktif</option>
                        <option value="suspended" <?= $school['status'] === 'suspended' ? 'selected' : '' ?>>Ditangguhkan</option>
                    </select>
                </div>
                <div class="field">
                    <label class="field-label">Admin terdaftar</label>
                    <input type="text" class="input mono" value="<?= htmlspecialchars($school['admin_username'] ?: '—') ?>" readonly style="background:var(--surface);color:var(--muted);">
                </div>
                <div class="field full">
                    <label class="field-label" for="notes">Catatan internal</label>
                    <textarea id="notes" name="notes" class="textarea" rows="2"><?= htmlspecialchars($school['notes'] ?? '') ?></textarea>
                </div>
            </div>
        </div>
    </section>

    <div class="form-footer">
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
        <a href="schools.php" class="btn btn-secondary">Batal</a>
    </div>
</form>

<?php sa_render_shell_end(); ?>
