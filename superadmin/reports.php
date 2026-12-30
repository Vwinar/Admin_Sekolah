<?php
define('SUPERADMIN_ROOT', './');
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/superadmin_db.php';
require_once __DIR__ . '/../config/tenant.php';
require_once __DIR__ . '/includes/layout_shell.php';

// Filter (validasi format tanggal YYYY-MM-DD)
$filter_school = trim($_GET['school'] ?? '');
$filter_action = trim($_GET['action_type'] ?? '');
$date_from_raw = trim($_GET['date_from'] ?? date('Y-m-01'));
$date_to_raw   = trim($_GET['date_to']   ?? date('Y-m-d'));
$date_from     = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from_raw) ? $date_from_raw : date('Y-m-01');
$date_to       = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to_raw)   ? $date_to_raw   : date('Y-m-d');

// Statistik global
$total_schools  = (int)$sadb->query("SELECT COUNT(*) FROM schools")->fetchColumn();
$active_schools = (int)$sadb->query("SELECT COUNT(*) FROM schools WHERE status='active'")->fetchColumn();
$total_logs     = (int)$sadb->query("SELECT COUNT(*) FROM school_activity_log")->fetchColumn();

// Ringkasan per sekolah
$school_summaries = $sadb->query("
    SELECT s.school_code, s.school_name, s.status, s.created_at,
           COUNT(l.id) as log_count,
           MAX(l.timestamp) as last_activity
    FROM schools s
    LEFT JOIN school_activity_log l ON l.school_id = s.id
    GROUP BY s.id
    ORDER BY last_activity DESC
")->fetchAll();

// Log aktivitas dengan filter (prepared statement)
$where = ["l.timestamp >= ?", "l.timestamp <= ?"];
$params = ["$date_from 00:00:00", "$date_to 23:59:59"];
if ($filter_school) {
    $where[] = "s.school_code = ?";
    $params[] = $filter_school;
}
if ($filter_action) {
    $where[] = "l.action = ?";
    $params[] = $filter_action;
}
$whereSQL = implode(' AND ', $where);

$stmt = $sadb->prepare("
    SELECT l.*, s.school_name, s.school_code
    FROM school_activity_log l
    LEFT JOIN schools s ON l.school_id = s.id
    WHERE $whereSQL
    ORDER BY l.timestamp DESC
    LIMIT 200
");
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Statistik log per action type
$action_stats = $sadb->query("
    SELECT action, COUNT(*) as cnt
    FROM school_activity_log
    GROUP BY action
    ORDER BY cnt DESC
")->fetchAll();

// Data per-sekolah dari SQLite masing-masing
$school_details = [];
$total_users = 0;
foreach ($school_summaries as $s) {
    $details = ['users' => 0, 'reports' => 0, 'attendance' => 0];
    $laporan_path = get_school_db_path($s['school_code'], 'laporan');
    if (file_exists($laporan_path)) {
        try {
            $sdb = new PDO('sqlite:' . $laporan_path);
            $details['users']      = (int)$sdb->query("SELECT COUNT(*) FROM users")->fetchColumn();
            $details['reports']    = (int)$sdb->query("SELECT COUNT(*) FROM reports")->fetchColumn();
            $details['attendance'] = (int)$sdb->query("SELECT COUNT(*) FROM attendance")->fetchColumn();
        } catch (Exception $e) {}
    }
    $total_users += $details['users'];
    $school_details[$s['school_code']] = $details;
}

$action_types     = $sadb->query("SELECT DISTINCT action FROM school_activity_log ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);
$all_schools_list = $sadb->query("SELECT school_code, school_name FROM schools ORDER BY school_name")->fetchAll();

function action_label(string $action): array {
    return match($action) {
        'superadmin_login'           => ['Login Superadmin', 'accent'],
        'school_created'             => ['Sekolah Didaftarkan', 'positive'],
        'school_updated'             => ['Data Sekolah Diperbarui', 'warning'],
        'status_changed'             => ['Status Berubah', 'warning'],
        'backup_download'            => ['Backup Diunduh', 'neutral'],
        'password_reset'             => ['Reset Password User', 'negative'],
        'superadmin_password_change' => ['Ubah Password Superadmin', 'warning'],
        'migration'                  => ['Migrasi Data', 'accent'],
        default                      => [ucwords(str_replace('_', ' ', $action)), 'neutral'],
    };
}

sa_render_head('Laporan Sistem');
sa_render_shell_start('reports', 'Laporan Sistem');
?>

<div class="page-header">
    <div class="page-header-text">
        <h1>Laporan Sistem</h1>
        <p>Agregasi penggunaan seluruh tenant sekolah dan audit log aktivitas periode <?= htmlspecialchars($date_from) ?> s/d <?= htmlspecialchars($date_to) ?>.</p>
    </div>
</div>

<!-- Divided KPI Strip -->
<section class="kpi-strip" aria-label="Ringkasan statistik platform">
    <div class="kpi-cell">
        <span class="kpi-label">Total sekolah</span>
        <span class="kpi-value num"><?= $total_schools ?></span>
        <span class="kpi-sub">Semua tenant terdaftar</span>
    </div>
    <div class="kpi-cell">
        <span class="kpi-label">Sekolah aktif</span>
        <span class="kpi-value num"><?= $active_schools ?></span>
        <span class="kpi-sub">Dapat diakses saat ini</span>
    </div>
    <div class="kpi-cell">
        <span class="kpi-label">Total pengguna</span>
        <span class="kpi-value num"><?= number_format($total_users) ?></span>
        <span class="kpi-sub">Akumulasi semua sekolah</span>
    </div>
    <div class="kpi-cell">
        <span class="kpi-label">Total log aktivitas</span>
        <span class="kpi-value num"><?= number_format($total_logs) ?></span>
        <span class="kpi-sub">Seluruh catatan audit</span>
    </div>
</section>

<!-- Two-column Analytics: Per-School Table + Sorted Bar List -->
<div class="grid-two">
    <section class="panel">
        <div class="panel-header">
            <div>
                <h2 class="panel-title">Statistik per sekolah</h2>
                <p class="panel-subtitle">Jumlah akun pengguna, laporan, dan log aktivitas</p>
            </div>
        </div>
        <div class="panel-body-flush">
            <?php if (empty($school_summaries)): ?>
                <div class="empty-state">Belum ada data sekolah.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Sekolah</th>
                                <th class="num">Pengguna</th>
                                <th class="num">Laporan</th>
                                <th class="num">Log</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($school_summaries as $s):
                                $d = $school_details[$s['school_code']] ?? [];
                                $pillClass = match($s['status']) {
                                    'active'    => 'pill-positive',
                                    'suspended' => 'pill-negative',
                                    default     => 'pill-neutral',
                                };
                                $statusLabel = match($s['status']) {
                                    'active'    => 'Aktif',
                                    'inactive'  => 'Nonaktif',
                                    'suspended' => 'Ditangguhkan',
                                    default     => ucfirst($s['status']),
                                };
                            ?>
                            <tr>
                                <td>
                                    <div class="cell-primary"><?= htmlspecialchars($s['school_name']) ?></div>
                                    <div class="cell-secondary mono"><?= htmlspecialchars($s['school_code']) ?></div>
                                </td>
                                <td class="num"><?= number_format($d['users'] ?? 0) ?></td>
                                <td class="num" style="color:var(--muted);"><?= number_format($d['reports'] ?? 0) ?></td>
                                <td class="num" style="color:var(--muted);"><?= number_format((int)$s['log_count']) ?></td>
                                <td><span class="pill <?= $pillClass ?>"><?= htmlspecialchars($statusLabel) ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel">
        <div class="panel-header">
            <div>
                <h2 class="panel-title">Distribusi jenis aktivitas</h2>
                <p class="panel-subtitle">Peringkat aksi sistem berdasarkan frekuensi</p>
            </div>
        </div>
        <?php if (empty($action_stats)): ?>
            <div class="empty-state">Belum ada log aktivitas tercatat.</div>
        <?php else:
            $max_cnt = max(array_column($action_stats, 'cnt'));
        ?>
            <div class="bar-list">
                <?php foreach ($action_stats as $as):
                    [$label] = action_label($as['action']);
                    $pct = $max_cnt > 0 ? round(($as['cnt'] / $max_cnt) * 88) : 0;
                ?>
                <div class="bar-row">
                    <div class="bar-row-head">
                        <span class="bar-row-label"><?= htmlspecialchars($label) ?></span>
                        <span class="bar-row-val"><?= number_format((int)$as['cnt']) ?></span>
                    </div>
                    <div class="bar-fill" style="width:<?= max($pct, 2) ?>%;"></div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<!-- Detailed Activity Log -->
<section class="panel">
    <div class="panel-header">
        <div>
            <h2 class="panel-title">Log aktivitas detail</h2>
            <p class="panel-subtitle"><?= count($logs) ?> entri ditemukan (maksimal 200 terakhir)</p>
        </div>
    </div>
    <div class="panel-body" style="padding-bottom:0;">
        <form method="GET" class="toolbar">
            <div class="toolbar-group">
                <input type="date" name="date_from" class="input" style="flex: 1 1 130px; min-width: 0;" value="<?= htmlspecialchars($date_from) ?>" aria-label="Tanggal mulai">
                <span style="color:var(--muted);font-size:13px;">s/d</span>
                <input type="date" name="date_to" class="input" style="flex: 1 1 130px; min-width: 0;" value="<?= htmlspecialchars($date_to) ?>" aria-label="Tanggal akhir">
                <select name="school" class="select" aria-label="Filter sekolah">
                    <option value="">Semua sekolah</option>
                    <?php foreach ($all_schools_list as $sl): ?>
                    <option value="<?= htmlspecialchars($sl['school_code']) ?>" <?= $filter_school === $sl['school_code'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($sl['school_name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <select name="action_type" class="select" aria-label="Filter jenis aktivitas">
                    <option value="">Semua jenis</option>
                    <?php foreach ($action_types as $at): ?>
                    <option value="<?= htmlspecialchars($at) ?>" <?= $filter_action === $at ? 'selected' : '' ?>>
                        <?= htmlspecialchars(action_label($at)[0]) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="reports.php" class="btn btn-ghost">Reset</a>
            </div>
        </form>
    </div>

    <?php if (empty($logs)): ?>
        <div class="empty-state">Tidak ada log aktivitas sesuai filter yang dipilih.</div>
    <?php else: ?>
        <div class="table-wrap" style="max-height:480px;overflow-y:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Sekolah</th>
                        <th>Aktivitas</th>
                        <th>Detail</th>
                        <th class="num">Alamat IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log):
                        [$label, $tone] = action_label($log['action'] ?? '');
                    ?>
                    <tr>
                        <td class="mono" style="white-space:nowrap;color:var(--muted);">
                            <?= date('Y-m-d H:i', strtotime($log['timestamp'])) ?>
                        </td>
                        <td>
                            <?php if (!empty($log['school_name'])): ?>
                                <div class="cell-primary"><?= htmlspecialchars($log['school_name']) ?></div>
                                <div class="cell-secondary mono"><?= htmlspecialchars($log['school_code'] ?? '') ?></div>
                            <?php else: ?>
                                <span style="color:var(--muted);">Sistem pusat</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="pill pill-<?= $tone ?>"><?= htmlspecialchars($label) ?></span></td>
                        <td style="color:var(--muted);max-width:340px;"><?= htmlspecialchars($log['details'] ?? '—') ?></td>
                        <td class="num mono" style="color:var(--muted);"><?= htmlspecialchars($log['ip_address'] ?: '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php sa_render_shell_end(); ?>
