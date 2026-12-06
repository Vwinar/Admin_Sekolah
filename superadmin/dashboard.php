<?php
define('SUPERADMIN_ROOT', './');
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/superadmin_db.php';
require_once __DIR__ . '/../config/tenant.php';
require_once __DIR__ . '/includes/layout_shell.php';

// Stats
$total_schools    = (int)$sadb->query("SELECT COUNT(*) FROM schools")->fetchColumn();
$active_schools   = (int)$sadb->query("SELECT COUNT(*) FROM schools WHERE status='active'")->fetchColumn();
$inactive_schools = (int)$sadb->query("SELECT COUNT(*) FROM schools WHERE status='inactive'")->fetchColumn();
$suspended        = (int)$sadb->query("SELECT COUNT(*) FROM schools WHERE status='suspended'")->fetchColumn();

// Sekolah terbaru
$recent_schools = $sadb->query(
    "SELECT * FROM schools ORDER BY created_at DESC LIMIT 6"
)->fetchAll();

// Log aktivitas terbaru
$recent_logs = $sadb->query(
    "SELECT l.*, s.school_name FROM school_activity_log l
     LEFT JOIN schools s ON l.school_id = s.id
     ORDER BY l.timestamp DESC LIMIT 6"
)->fetchAll();

function dash_action_label(string $action): string {
    return match($action) {
        'superadmin_login'           => 'Login superadmin',
        'school_created'             => 'Sekolah didaftarkan',
        'school_updated'             => 'Data sekolah diperbarui',
        'status_changed'             => 'Status sekolah berubah',
        'backup_download'            => 'Backup diunduh',
        'password_reset'             => 'Reset password pengguna',
        'superadmin_password_change' => 'Password superadmin diubah',
        'migration'                  => 'Migrasi data lama',
        default                      => ucwords(str_replace('_', ' ', $action)),
    };
}

$summary_line = $total_schools > 0
    ? "$active_schools dari $total_schools sekolah berstatus aktif di platform."
    : "Belum ada sekolah terdaftar. Daftarkan sekolah pertama untuk memulai.";

sa_render_head('Ringkasan Platform');
sa_render_shell_start('dashboard', 'Ringkasan');
?>

<div class="page-header">
    <div class="page-header-text">
        <h1>Ringkasan Platform</h1>
        <p><?= htmlspecialchars($summary_line) ?></p>
    </div>
    <div class="page-header-actions">
        <a href="schools.php" class="btn btn-secondary">Kelola Sekolah</a>
        <a href="add_school.php" class="btn btn-primary"><i class="fas fa-plus"></i> Tambah Sekolah</a>
    </div>
</div>

<!-- Divided KPI Strip -->
<section class="kpi-strip" aria-label="Ringkasan status sekolah">
    <div class="kpi-cell">
        <span class="kpi-label">Total sekolah</span>
        <span class="kpi-value num"><?= $total_schools ?></span>
        <span class="kpi-sub">Tenant terdaftar</span>
    </div>
    <div class="kpi-cell">
        <span class="kpi-label">Sekolah aktif</span>
        <span class="kpi-value num"><?= $active_schools ?></span>
        <span class="kpi-sub <?= $active_schools > 0 ? 'positive' : '' ?>">Dapat diakses</span>
    </div>
    <div class="kpi-cell">
        <span class="kpi-label">Nonaktif</span>
        <span class="kpi-value num"><?= $inactive_schools ?></span>
        <span class="kpi-sub">Akses ditutup sementara</span>
    </div>
    <div class="kpi-cell">
        <span class="kpi-label">Ditangguhkan</span>
        <span class="kpi-value num"><?= $suspended ?></span>
        <span class="kpi-sub <?= $suspended > 0 ? 'negative' : '' ?>">Memerlukan tinjauan</span>
    </div>
</section>

<!-- Main Overview Grid: Schools Table + Activity Rail -->
<div class="grid-overview">
    <section class="panel">
        <div class="panel-header">
            <div>
                <h2 class="panel-title">Sekolah terbaru</h2>
                <p class="panel-subtitle">Menampilkan hingga 6 tenant terakhir yang terdaftar</p>
            </div>
            <a href="schools.php" class="panel-link">Lihat semua</a>
        </div>
        <div class="panel-body-flush">
            <?php if (empty($recent_schools)): ?>
                <div class="empty-state">
                    Belum ada sekolah terdaftar. <a href="add_school.php" class="panel-link">Tambah sekolah sekarang</a>.
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Sekolah</th>
                                <th>Kode tenant</th>
                                <th>Status</th>
                                <th class="num">Terdaftar</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_schools as $s): ?>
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
                                    <div class="cell-secondary"><?= htmlspecialchars($s['school_level'] ?: 'SD') ?> · Admin: <?= htmlspecialchars($s['admin_username'] ?: '—') ?></div>
                                </td>
                                <td><span class="mono"><?= htmlspecialchars($s['school_code']) ?></span></td>
                                <td><span class="pill <?= $pillClass ?>"><?= htmlspecialchars($statusLabel) ?></span></td>
                                <td class="num" style="color:var(--muted);"><?= date('Y-m-d', strtotime($s['created_at'])) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <aside>
        <div class="section-heading">
            <h2>Aktivitas terbaru</h2>
            <a href="reports.php" class="panel-link">Laporan lengkap</a>
        </div>
        <div class="panel">
            <?php if (empty($recent_logs)): ?>
                <div class="empty-state">Belum ada aktivitas sistem tercatat.</div>
            <?php else: ?>
                <div class="feed-list">
                    <?php foreach ($recent_logs as $log): ?>
                    <div class="feed-item">
                        <div style="min-width:0;">
                            <div class="feed-title">
                                <?= htmlspecialchars(dash_action_label($log['action'] ?? '')) ?>
                                <?php if (!empty($log['school_name'])): ?>
                                    <span style="color:var(--muted);font-weight:400;">— <?= htmlspecialchars($log['school_name']) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="feed-detail"><?= htmlspecialchars($log['details'] ?? '—') ?></div>
                        </div>
                        <span class="feed-time"><?= date('d M, H:i', strtotime($log['timestamp'])) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </aside>
</div>

<?php sa_render_shell_end(); ?>
