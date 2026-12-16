<?php
define('SUPERADMIN_ROOT', './');
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/superadmin_db.php';
require_once __DIR__ . '/../config/tenant.php';
require_once __DIR__ . '/includes/layout_shell.php';

// Handle status toggle & delete via POST
$flash_success = '';
$flash_error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    $action    = $_POST['action'] ?? '';
    $school_id = (int)($_POST['school_id'] ?? 0);

    if ($action === 'toggle_status' && $school_id) {
        $stmtRow = $sadb->prepare("SELECT status, school_name FROM schools WHERE id = ?");
        $stmtRow->execute([$school_id]);
        $row = $stmtRow->fetch();
        if ($row) {
            $newStatus = ($row['status'] === 'active') ? 'inactive' : 'active';
            $sadb->prepare("UPDATE schools SET status = ? WHERE id = ?")->execute([$newStatus, $school_id]);
            $sadb->prepare("INSERT INTO school_activity_log (school_id, action, details, ip_address) VALUES (?, ?, ?, ?)")
                ->execute([$school_id, 'status_changed', "Status diubah ke: $newStatus", $_SERVER['REMOTE_ADDR'] ?? '']);
            $flash_success = "Status sekolah '" . htmlspecialchars($row['school_name']) . "' berhasil diubah ke <strong>" . htmlspecialchars($newStatus) . "</strong>.";
        }
    }

    if ($action === 'delete' && $school_id) {
        $stmtDel = $sadb->prepare("SELECT * FROM schools WHERE id = ?");
        $stmtDel->execute([$school_id]);
        $row = $stmtDel->fetch();
        if ($row) {
            // Hapus folder database sekolah (termasuk dotfiles seperti .htaccess)
            $school_dir = __DIR__ . '/../saas_data/' . $row['school_code'] . '/';
            if (is_dir($school_dir)) {
                $files = array_merge(glob($school_dir . '*') ?: [], glob($school_dir . '.*') ?: []);
                foreach ($files as $f) {
                    if (is_file($f)) { @unlink($f); }
                }
                @rmdir($school_dir);
            }
            $sadb->prepare("DELETE FROM school_activity_log WHERE school_id = ?")->execute([$school_id]);
            $sadb->prepare("DELETE FROM schools WHERE id = ?")->execute([$school_id]);
            release_school_global_usernames($row['school_code']);
            $flash_success = "Sekolah '" . htmlspecialchars($row['school_name']) . "' dan semua datanya berhasil dihapus.";
        }
    }
}

// Hitung jumlah per status untuk tab
$count_all       = (int)$sadb->query("SELECT COUNT(*) FROM schools")->fetchColumn();
$count_active    = (int)$sadb->query("SELECT COUNT(*) FROM schools WHERE status='active'")->fetchColumn();
$count_inactive  = (int)$sadb->query("SELECT COUNT(*) FROM schools WHERE status='inactive'")->fetchColumn();
$count_suspended = (int)$sadb->query("SELECT COUNT(*) FROM schools WHERE status='suspended'")->fetchColumn();

// Ambil data sekolah dengan filter/search
$search        = trim($_GET['q'] ?? '');
$filter_status = $_GET['status'] ?? '';

$where = '1=1';
$params = [];
if ($search) {
    $where .= " AND (school_name LIKE ? OR school_code LIKE ? OR school_npsn LIKE ?)";
    $params = ["%$search%", "%$search%", "%$search%"];
}
if ($filter_status) {
    $where .= " AND status = ?";
    $params[] = $filter_status;
}

$stmt = $sadb->prepare("SELECT * FROM schools WHERE $where ORDER BY created_at DESC");
$stmt->execute($params);
$schools = $stmt->fetchAll();

sa_render_head('Kelola Sekolah');
sa_render_shell_start('schools', 'Kelola Sekolah');
?>

<div class="page-header">
    <div class="page-header-text">
        <h1>Kelola Sekolah</h1>
        <p><?= count($schools) ?> sekolah ditampilkan dari total <?= $count_all ?> tenant terdaftar.</p>
    </div>
    <div class="page-header-actions">
        <a href="add_school.php" class="btn btn-primary"><i class="fas fa-plus"></i> Tambah Sekolah</a>
    </div>
</div>

<?php if ($flash_success): ?>
<div class="notice notice-success">
    <i class="fas fa-circle-check"></i>
    <span><?= $flash_success ?></span>
</div>
<?php endif; ?>

<?php if ($flash_error): ?>
<div class="notice notice-danger">
    <i class="fas fa-circle-exclamation"></i>
    <span><?= htmlspecialchars($flash_error) ?></span>
</div>
<?php endif; ?>

<!-- Status Underline Tabs -->
<?php
$tabQuery = $search ? '&q=' . urlencode($search) : '';
?>
<div class="tabs-bar" role="tablist" aria-label="Filter status sekolah">
    <a href="schools.php<?= $search ? '?q=' . urlencode($search) : '' ?>" class="tab-item <?= $filter_status === '' ? 'active' : '' ?>">
        Semua <span class="tab-count"><?= $count_all ?></span>
    </a>
    <a href="schools.php?status=active<?= $tabQuery ?>" class="tab-item <?= $filter_status === 'active' ? 'active' : '' ?>">
        Aktif <span class="tab-count"><?= $count_active ?></span>
    </a>
    <a href="schools.php?status=inactive<?= $tabQuery ?>" class="tab-item <?= $filter_status === 'inactive' ? 'active' : '' ?>">
        Nonaktif <span class="tab-count"><?= $count_inactive ?></span>
    </a>
    <a href="schools.php?status=suspended<?= $tabQuery ?>" class="tab-item <?= $filter_status === 'suspended' ? 'active' : '' ?>">
        Ditangguhkan <span class="tab-count"><?= $count_suspended ?></span>
    </a>
</div>

<!-- Search Toolbar -->
<form method="GET" class="toolbar">
    <?php if ($filter_status): ?>
        <input type="hidden" name="status" value="<?= htmlspecialchars($filter_status) ?>">
    <?php endif; ?>
    <div class="toolbar-group">
        <div class="search-box">
            <i class="fas fa-search"></i>
            <input type="text" name="q" class="input has-icon" placeholder="Cari nama sekolah, kode, atau NPSN..." value="<?= htmlspecialchars($search) ?>">
        </div>
        <button type="submit" class="btn btn-secondary">Cari</button>
        <?php if ($search || $filter_status): ?>
            <a href="schools.php" class="btn btn-ghost">Reset</a>
        <?php endif; ?>
    </div>
    <span class="freshness"><?= count($schools) ?> hasil</span>
</form>

<!-- Schools Table -->
<div class="panel">
    <?php if (empty($schools)): ?>
        <div class="empty-state">
            <?= $search ? 'Tidak ada sekolah yang cocok dengan pencarian "' . htmlspecialchars($search) . '".' : 'Belum ada sekolah pada status ini.' ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Sekolah</th>
                        <th>Kode tenant</th>
                        <th>NPSN</th>
                        <th>Admin</th>
                        <th>Status</th>
                        <th class="num">Terdaftar</th>
                        <th class="num">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($schools as $s): ?>
                    <?php
                        $pillClass = match($s['status']) {
                            'active'    => 'pill-positive',
                            'suspended' => 'pill-negative',
                            default     => 'pill-neutral',
                        };
                        $statusLabel = match($s['status']) {
                            'active'    => 'Aktif',
                            'inactive'  => 'Nonaktif',
                            'suspended' => 'Ditangguhkan',
                            default     => $s['status'],
                        };
                    ?>
                    <tr>
                        <td>
                            <a href="edit_school.php?id=<?= (int)$s['id'] ?>" class="cell-primary"><?= htmlspecialchars($s['school_name']) ?></a>
                            <div class="cell-secondary"><?= htmlspecialchars($s['school_address'] ?: '—') ?></div>
                        </td>
                        <td><span class="mono"><?= htmlspecialchars($s['school_code']) ?></span></td>
                        <td class="mono" style="color:var(--muted);"><?= htmlspecialchars($s['school_npsn'] ?: '—') ?></td>
                        <td style="color:var(--muted);"><?= htmlspecialchars($s['admin_username'] ?: '—') ?></td>
                        <td><span class="pill <?= $pillClass ?>"><?= htmlspecialchars($statusLabel) ?></span></td>
                        <td class="num" style="color:var(--muted);"><?= date('Y-m-d', strtotime($s['created_at'])) ?></td>
                        <td class="num">
                            <div class="row-actions">
                                <a href="../login.php?school=<?= urlencode($s['school_code']) ?>" target="_blank" class="btn btn-secondary btn-sm" title="Buka portal login sekolah">
                                    Portal
                                </a>
                                <a href="edit_school.php?id=<?= (int)$s['id'] ?>" class="btn btn-secondary btn-sm" title="Edit sekolah">
                                    Edit
                                </a>
                                <form method="POST" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="school_id" value="<?= (int)$s['id'] ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm" title="<?= $s['status'] === 'active' ? 'Nonaktifkan sekolah' : 'Aktifkan sekolah' ?>">
                                        <?= $s['status'] === 'active' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </button>
                                </form>
                                <button type="button" class="btn btn-danger btn-sm" onclick="confirmDelete(<?= (int)$s['id'] ?>, '<?= htmlspecialchars(addslashes($s['school_code']), ENT_QUOTES) ?>', '<?= htmlspecialchars(addslashes($s['school_name']), ENT_QUOTES) ?>')" title="Hapus sekolah">
                                    Hapus
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Delete Confirm Modal -->
<div class="modal-overlay" id="deleteModal" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle">
    <div class="modal">
        <h3 id="deleteModalTitle">Hapus sekolah permanen</h3>
        <p>Anda akan menghapus <strong id="deleteSchoolName"></strong>. Seluruh file database SQLite (laporan, jurnal, dan literasi) milik sekolah ini akan dihapus permanen dan tidak dapat dipulihkan.</p>
        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" onclick="closeModal()">Batal</button>
            <form method="POST" id="deleteForm" style="display:inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="school_id" id="deleteSchoolId">
                <button type="submit" class="btn btn-danger-solid">Ya, Hapus Permanen</button>
            </form>
        </div>
    </div>
</div>

<?php sa_render_shell_end(['js/schools.js']); ?>
