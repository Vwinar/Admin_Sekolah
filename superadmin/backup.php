<?php
define('SUPERADMIN_ROOT', './');
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/superadmin_db.php';
require_once __DIR__ . '/../config/tenant.php';
require_once __DIR__ . '/includes/layout_shell.php';

// Handle download request
if (isset($_GET['action']) && $_GET['action'] === 'download') {
    $school_code = trim($_GET['school'] ?? '');
    $db_type     = trim($_GET['type'] ?? '');

    if (!preg_match('/^school_\d{3,6}$/', $school_code)) {
        die('Invalid school code.');
    }
    if (!in_array($db_type, ['laporan', 'journal', 'linum'], true)) {
        die('Invalid db type.');
    }

    $check = $sadb->prepare("SELECT id, school_name FROM schools WHERE school_code = ?");
    $check->execute([$school_code]);
    $school = $check->fetch();
    if (!$school) { die('School not found.'); }

    $db_path = get_school_db_path($school_code, $db_type);
    if (!file_exists($db_path)) { die('Database file not found.'); }

    $filename = $school_code . '_' . $db_type . '_backup_' . date('Ymd_His') . '.db';

    $sadb->prepare("INSERT INTO school_activity_log (school_id, action, details, ip_address) VALUES (?, 'backup_download', ?, ?)")
        ->execute([$school['id'], "Download backup $db_type.db", $_SERVER['REMOTE_ADDR'] ?? '']);

    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($db_path));
    header('Cache-Control: no-cache');
    readfile($db_path);
    exit;
}

$schools = $sadb->query("SELECT * FROM schools ORDER BY school_name")->fetchAll();

$total_size  = 0;
$files_ready = 0;
$school_data = [];
foreach ($schools as $s) {
    $info = [];
    foreach (['laporan', 'journal', 'linum'] as $type) {
        $path = get_school_db_path($s['school_code'], $type);
        $exists = file_exists($path);
        $size   = $exists ? filesize($path) : 0;
        if ($exists) { $files_ready++; }
        $total_size += $size;
        $info[$type] = ['exists' => $exists, 'size' => $size, 'path' => $path];
    }
    $school_data[$s['school_code']] = $info;
}

function fmt_size(int $bytes): string {
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024)    return number_format($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
}

sa_render_head('Backup Data');
sa_render_shell_start('backup', 'Backup Data');
?>

<div class="page-header">
    <div class="page-header-text">
        <h1>Backup Data</h1>
        <p>Unduh salinan file database SQLite per modul untuk arsip offline atau pemulihan.</p>
    </div>
</div>

<!-- Summary KPI Strip -->
<section class="kpi-strip cols-3" aria-label="Ringkasan penyimpanan database">
    <div class="kpi-cell">
        <span class="kpi-label">Total sekolah</span>
        <span class="kpi-value num"><?= count($schools) ?></span>
        <span class="kpi-sub">Tenant dalam daftar</span>
    </div>
    <div class="kpi-cell">
        <span class="kpi-label">File tersedia</span>
        <span class="kpi-value num"><?= $files_ready ?> <span style="font-size:14px;color:var(--muted);">/ <?= count($schools) * 3 ?></span></span>
        <span class="kpi-sub">Laporan, jurnal, linum</span>
    </div>
    <div class="kpi-cell">
        <span class="kpi-label">Total ukuran data</span>
        <span class="kpi-value num"><?= fmt_size($total_size) ?></span>
        <span class="kpi-sub">Akumulasi seluruh tenant</span>
    </div>
</section>

<?php if (empty($schools)): ?>
<div class="panel">
    <div class="empty-state">Belum ada sekolah terdaftar untuk dibackup.</div>
</div>
<?php else: ?>
<div style="display:flex;flex-direction:column;gap:20px;">
    <?php
    $db_configs = [
        'laporan' => ['label' => 'Laporan Harian', 'desc' => 'Pengguna, absensi, laporan guru'],
        'journal' => ['label' => 'Jurnal Mengajar', 'desc' => 'Entri jurnal, template, jadwal'],
        'linum'   => ['label' => 'Literasi & Numerasi', 'desc' => 'Katalog buku, rekap membaca'],
    ];
    foreach ($schools as $s):
        $info = $school_data[$s['school_code']];
        $school_total = array_sum(array_column($info, 'size'));
    ?>
    <section class="panel">
        <div class="panel-header">
            <div>
                <h2 class="panel-title"><?= htmlspecialchars($s['school_name']) ?></h2>
                <p class="panel-subtitle"><span class="mono"><?= htmlspecialchars($s['school_code']) ?></span></p>
            </div>
            <span class="mono" style="color:var(--muted);">Total <?= fmt_size($school_total) ?></span>
        </div>
        <div class="panel-body-flush">
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Modul database</th>
                            <th>Cakupan data</th>
                            <th>Status</th>
                            <th class="num">Ukuran</th>
                            <th class="num">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($db_configs as $type => $cfg):
                            $di = $info[$type];
                        ?>
                        <tr>
                            <td class="cell-primary"><?= htmlspecialchars($cfg['label']) ?></td>
                            <td style="color:var(--muted);"><?= htmlspecialchars($cfg['desc']) ?></td>
                            <td>
                                <?php if ($di['exists']): ?>
                                    <span class="pill pill-positive">Tersedia</span>
                                <?php else: ?>
                                    <span class="pill pill-negative">Tidak ditemukan</span>
                                <?php endif; ?>
                            </td>
                            <td class="num mono" style="color:var(--muted);"><?= $di['exists'] ? fmt_size($di['size']) : '—' ?></td>
                            <td class="num">
                                <?php if ($di['exists']): ?>
                                    <a href="backup.php?action=download&school=<?= urlencode($s['school_code']) ?>&type=<?= $type ?>"
                                       class="btn btn-secondary btn-sm"
                                       onclick="const el=this; const orig=el.innerHTML; el.innerHTML='Mengunduh...'; setTimeout(()=>{el.innerHTML=orig;}, 2500);">
                                        Unduh .db
                                    </a>
                                <?php else: ?>
                                    <button type="button" class="btn btn-secondary btn-sm" disabled>Tidak tersedia</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php sa_render_shell_end(); ?>
