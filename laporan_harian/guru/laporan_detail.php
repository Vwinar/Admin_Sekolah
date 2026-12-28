<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../config/db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . login_url());
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$is_admin = (($_SESSION['role'] ?? '') === 'admin');
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$stmt = $db->prepare("SELECT r.*, u.full_name as teacher_name FROM reports r JOIN users u ON r.user_id = u.id WHERE r.id = ?");
$stmt->execute([$id]);
$report = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$report) {
    http_response_code(404);
    die("Laporan tidak ditemukan.");
}

if (!$is_admin && (int) $report['user_id'] !== (int) $_SESSION['user_id']) {
    http_response_code(403);
    die("Akses ditolak.");
}

// Keep status and admin comment strictly scoped to this report row (multiple subjects per day may have distinct reviews)
$display_admin_comment = $report['admin_comment'] ?? '';
$display_status = strtolower($report['status'] ?? 'pending');

$status_labels = [
    'approved' => 'Disetujui',
    'pending'  => 'Menunggu Review',
    'revision' => 'Perlu Revisi',
    'rejected' => 'Ditolak',
];
$status_text = $status_labels[$display_status] ?? ucfirst($display_status);

function deleteUploadSafeDetail(string $uploadDir, ?string $filename): void {
    if (empty($filename)) return;
    $realDir = realpath($uploadDir);
    $realFile = realpath($uploadDir . basename($filename));
    if ($realDir && $realFile && str_starts_with($realFile, $realDir . DIRECTORY_SEPARATOR) && is_file($realFile)) {
        @unlink($realFile);
    }
}

$delete_error = '';
// DELETE LOGIC
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_report'])) {
    $posted_csrf = $_POST['csrf_token'] ?? '';
    if (!hash_equals($csrf_token, (string) $posted_csrf)) {
        $delete_error = 'Sesi formulir tidak valid atau kedaluwarsa. Muat ulang halaman lalu coba kembali.';
    } else {
        $uploadDir = __DIR__ . '/../uploads/';
        deleteUploadSafeDetail($uploadDir, $report['module_file'] ?? null);
        deleteUploadSafeDetail($uploadDir, $report['evaluation_file'] ?? null);

        if ($is_admin) {
            $del = $db->prepare("DELETE FROM reports WHERE id = ?");
            $del->execute([$id]);
            header("Location: ../admin/dashboard_admin.php?msg=deleted");
        } else {
            $del = $db->prepare("DELETE FROM reports WHERE id = ? AND user_id = ?");
            $del->execute([$id, $_SESSION['user_id']]);
            header("Location: riwayat.php?deleted=1");
        }
        exit;
    }
}

// Helper for comma-separated chips
function renderCsvChips(?string $csv): string {
    $raw = trim((string) $csv);
    if ($raw === '') return '<span class="muted-dash">-</span>';
    $items = array_filter(array_map('trim', explode(',', $raw)), fn($v) => $v !== '');
    if (empty($items)) return '<span class="muted-dash">-</span>';
    $out = '<div class="chip-list">';
    foreach ($items as $item) {
        $out .= '<span class="meta-chip">' . htmlspecialchars($item) . '</span>';
    }
    $out .= '</div>';
    return $out;
}

// Available tabs
$hasTab1 = !empty($report['plan_topic']) || !empty($report['plan_learning_objective']) || !empty($report['module_file']) || !empty($report['plan_method_type']);
$hasTab2 = !empty($report['material_taught']) || !empty($report['attendance']) || !empty($report['achievement']);
$hasTab3 = !empty($report['reflection']) || !empty($report['evaluation_file']) || !empty($report['improvement_notes']);
$hasTab4 = !empty($report['plan_goal']) || !empty($report['plan_material']) || !empty($report['plan_method']);
$nextIncompleteTab = !$hasTab1 ? 'tab1' : (!$hasTab2 ? 'tab2' : (!$hasTab3 ? 'tab3' : (!$hasTab4 ? 'tab4' : '')));

$allowed_tabs = ['tab1', 'tab2', 'tab3', 'tab4'];
$req_tab = $_GET['tab'] ?? '';
$showOnlyOne = ($req_tab !== '' && in_array($req_tab, $allowed_tabs, true));

if ($showOnlyOne) {
    $activeTab = $req_tab;
} elseif ($hasTab1) {
    $activeTab = 'tab1';
} elseif ($hasTab2) {
    $activeTab = 'tab2';
} elseif ($hasTab3) {
    $activeTab = 'tab3';
} elseif ($hasTab4) {
    $activeTab = 'tab4';
} else {
    $activeTab = 'tab1';
}

$tab_titles = [
    'tab1' => 'Rencana Hari Ini',
    'tab2' => 'Laporan Harian',
    'tab3' => 'Evaluasi',
    'tab4' => 'Rencana Besok',
];

$back_url = $is_admin ? '../admin/dashboard_admin.php' : ('riwayat.php' . ($showOnlyOne ? '?tab=' . urlencode($activeTab) : ''));
$back_label = $is_admin ? 'Kembali ke Dashboard' : 'Kembali ke Riwayat';

// Indonesian date format
$bulan_indo = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];
function formatTglIndoDetail(?string $dateStr, array $bulan): string {
    if (empty($dateStr)) return '-';
    $ts = strtotime($dateStr);
    if (!$ts) return htmlspecialchars($dateStr);
    return (int) date('j', $ts) . ' ' . ($bulan[(int) date('n', $ts)] ?? '') . ' ' . date('Y', $ts);
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Laporan — <?= htmlspecialchars($report['teacher_name']) ?></title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="../assets/admin_antislop.css">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <style>
        body {
            font-family: 'IBM Plex Sans', system-ui, -apple-system, sans-serif;
            background: #f5f7f6;
            color: #131416;
        }

        .detail-shell {
            max-width: 960px;
            margin: 0 auto;
        }

        .admin-standalone-wrap {
            max-width: 960px;
            margin: 24px auto;
            padding: 24px 28px 32px;
            background: #ffffff;
            border: 1px solid #e4e7e9;
            border-radius: 12px;
        }

        .detail-top-link {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            font-size: 0.8125rem;
            font-weight: 500;
            color: #595d60;
            text-decoration: none;
            margin-bottom: 0.875rem;
        }

        .detail-top-link:hover {
            color: #1b6c80;
        }

        .detail-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 1rem;
            flex-wrap: wrap;
            padding-bottom: 1.15rem;
            margin-bottom: 1.25rem;
            border-bottom: 1px solid #e4e7e9;
        }

        .detail-header-left {
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            min-width: 0;
            flex: 1;
        }

        .detail-title-row {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            flex-wrap: wrap;
        }

        .detail-title-row h1 {
            font-size: 1.375rem;
            font-weight: 600;
            color: #131416;
            margin: 0;
            letter-spacing: -0.02em;
            line-height: 1.25;
        }

        .detail-subtitle {
            font-size: 0.8125rem;
            color: #595d60;
            margin: 0.25rem 0 0 0;
            font-variant-numeric: tabular-nums;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            padding: 0.2rem 0.65rem;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 500;
            border: 1px solid transparent;
            white-space: nowrap;
        }

        .status-approved { background: #dcfae5; color: #04250e; border-color: #a7f3d0; }
        .status-pending  { background: #fffbeb; color: #92400e; border-color: #fde68a; }
        .status-revision { background: #e6f1f4; color: #134e5c; border-color: #b8d8e0; }
        .status-rejected { background: #ffedea; color: #831c1e; border-color: #fecaca; }

        .detail-actions {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .btn-flat {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            height: 34px;
            padding: 0 0.85rem;
            font-size: 0.8125rem;
            font-weight: 500;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            border: 1px solid #cdced1;
            background: #ffffff;
            color: #131416;
            white-space: nowrap;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .btn-flat:hover {
            background: #f4f6f8;
            border-color: #b4b7bc;
            color: #131416;
        }

        .btn-flat-accent {
            background: #1b6c80;
            border-color: #1b6c80;
            color: #ffffff;
        }

        .btn-flat-accent:hover {
            background: #145363;
            border-color: #145363;
            color: #ffffff;
        }

        .btn-flat-danger {
            background: #ffedea;
            border-color: #fecaca;
            color: #831c1e;
        }

        .btn-flat-danger:hover {
            background: #fdd8d2;
            border-color: #f8b4b4;
            color: #831c1e;
        }

        /* Feedback banner — flat, zero nested boxes */
        .feedback-note {
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            padding: 0.9rem 1.1rem;
            border-radius: 8px;
            border: 1px solid #e4e7e9;
            background: #f4f6f8;
            margin-bottom: 1.25rem;
        }

        .feedback-note.is-approved { background: #f2fbf5; border-color: #bbf7d0; }
        .feedback-note.is-revision { background: #f3f9fa; border-color: #b8d8e0; }
        .feedback-note.is-rejected { background: #fff5f4; border-color: #fecaca; }

        .feedback-note i {
            margin-top: 2px;
            font-size: 0.95rem;
            flex-shrink: 0;
        }

        .feedback-note.is-approved i { color: #1e7b4f; }
        .feedback-note.is-revision i { color: #1b6c80; }
        .feedback-note.is-rejected i { color: #c4242a; }

        .feedback-title {
            font-size: 0.8125rem;
            font-weight: 600;
            color: #131416;
            margin: 0 0 0.2rem 0;
        }

        .feedback-body {
            font-size: 0.875rem;
            color: #131416;
            line-height: 1.55;
            margin: 0;
        }

        /* Flat Main Detail Card — rules & alignment, no box-in-box */
        .detail-panel {
            background: #ffffff;
            border: 1px solid #e4e7e9;
            border-radius: 10px;
            overflow: hidden;
        }

        .detail-tabs {
            display: flex;
            gap: 0.25rem;
            padding: 0 1.25rem;
            border-bottom: 1px solid #e4e7e9;
            overflow-x: auto;
        }

        .detail-tabs .tab-btn {
            padding: 0.75rem 0.9rem;
            font-size: 0.875rem;
            font-weight: 500;
            color: #595d60;
            background: none;
            border: none;
            border-bottom: 2px solid transparent;
            margin-bottom: -1px;
            cursor: pointer;
            white-space: nowrap;
            transition: color 0.15s ease, border-color 0.15s ease;
        }

        .detail-tabs .tab-btn:hover {
            color: #131416;
        }

        .detail-tabs .tab-btn.active {
            color: #131416;
            font-weight: 600;
            border-bottom-color: #1b6c80;
        }

        .detail-panel-body {
            padding: 1.25rem 1.5rem 1.5rem;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        /* Metadata hairline grid */
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1rem;
            padding-bottom: 1.15rem;
            margin-bottom: 1.25rem;
            border-bottom: 1px solid #eff1f2;
        }

        .meta-item dt {
            font-size: 0.75rem;
            font-weight: 500;
            color: #595d60;
            margin-bottom: 0.25rem;
        }

        .meta-item dd {
            font-size: 0.875rem;
            font-weight: 500;
            color: #131416;
            margin: 0;
            font-variant-numeric: tabular-nums;
        }

        /* Clean hairline definition rows */
        .field-list {
            display: flex;
            flex-direction: column;
        }

        .field-row {
            display: grid;
            grid-template-columns: 200px 1fr;
            gap: 1rem;
            padding: 0.875rem 0;
            border-bottom: 1px solid #eff1f2;
            align-items: start;
        }

        .field-row:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .field-label {
            font-size: 0.8125rem;
            font-weight: 500;
            color: #595d60;
            line-height: 1.5;
        }

        .field-value {
            font-size: 0.875rem;
            color: #131416;
            line-height: 1.6;
            white-space: pre-line;
            word-break: break-word;
        }

        .chip-list {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
        }

        .meta-chip {
            display: inline-flex;
            align-items: center;
            padding: 0.2rem 0.6rem;
            font-size: 0.75rem;
            font-weight: 500;
            color: #134e5c;
            background: #e6f1f4;
            border: 1px solid #b8d8e0;
            border-radius: 6px;
        }

        .muted-dash {
            color: #595d60;
        }

        .attachment-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
            padding: 0.75rem 1rem;
            border: 1px solid #e4e7e9;
            border-radius: 8px;
            background: #f9fbfb;
        }

        .attachment-info {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-width: 0;
        }

        .attachment-name {
            font-size: 0.8125rem;
            font-weight: 500;
            color: #131416;
            word-break: break-all;
        }

        .attachment-meta {
            font-size: 0.75rem;
            color: #595d60;
        }

        .eval-image {
            max-width: 100%;
            max-height: 360px;
            border-radius: 8px;
            border: 1px solid #e4e7e9;
            object-fit: contain;
            background: #f4f6f8;
        }

        /* PDF Modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 10000;
            inset: 0;
            background-color: rgba(19, 20, 22, 0.6);
            padding: 1rem;
        }

        .modal-content {
            background-color: #131416;
            margin: 1% auto;
            width: 92%;
            max-width: 940px;
            height: 92vh;
            border-radius: 10px;
            border: 1px solid #2b2d30;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .modal-header {
            padding: 0.875rem 1.25rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #131416;
            color: #ffffff;
            border-bottom: 1px solid #2b2d30;
        }

        .close-btn {
            color: #b4b4b4;
            font-size: 24px;
            cursor: pointer;
            line-height: 1;
            background: none;
            border: none;
        }

        .close-btn:hover {
            color: #ffffff;
        }

        .modal-body {
            flex: 1;
            overflow-y: auto;
            padding: 1.25rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            background: #1a1c1f;
        }

        canvas.pdf-canvas {
            max-width: 100%;
            border-radius: 4px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35);
        }

        @media (max-width: 768px) {
            .admin-standalone-wrap {
                margin: 0;
                border-radius: 0;
                border-left: none;
                border-right: none;
                padding: 16px;
            }
            .meta-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 0.75rem;
            }
            .field-row {
                grid-template-columns: 1fr;
                gap: 0.25rem;
            }
            .detail-panel-body {
                padding: 1rem;
            }
            .detail-tabs {
                padding: 0 1rem;
            }
            .detail-actions {
                width: 100%;
            }
            .detail-actions .btn-flat,
            .detail-actions form {
                flex: 1;
            }
            .detail-actions form button {
                width: 100%;
                justify-content: center;
            }
            .detail-actions a.btn-flat {
                justify-content: center;
            }
        }
    </style>
</head>

<body>
<?php if (!$is_admin): ?>
    <div class="dashboard-layout">
        <?php include '../layout/user_sidebar.php'; ?>
        <main class="main-content">
<?php else: ?>
    <div class="admin-standalone-wrap">
<?php endif; ?>

        <div class="detail-shell">
            <a href="<?= htmlspecialchars($back_url) ?>" class="detail-top-link">
                <i class="fas fa-arrow-left" aria-hidden="true"></i>
                <span><?= htmlspecialchars($back_label) ?></span>
            </a>

            <header class="detail-header">
                <div class="detail-header-left">
                    <?php if (!$is_admin): ?>
                        <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle Sidebar" style="flex-shrink: 0; margin-top: 2px;">
                            <span></span>
                            <span></span>
                            <span></span>
                        </button>
                    <?php endif; ?>
                    <div style="min-width: 0;">
                        <div class="detail-title-row">
                            <h1>Detail Laporan</h1>
                            <span class="status-pill status-<?= htmlspecialchars($display_status) ?>">
                                <?= htmlspecialchars($status_text) ?>
                            </span>
                        </div>
                        <p class="detail-subtitle">
                            <?= htmlspecialchars($report['teacher_name']) ?> · <?= formatTglIndoDetail($report['report_date'] ?? '', $bulan_indo) ?><?= !empty($report['plan_time']) ? ' · ' . htmlspecialchars($report['plan_time']) : '' ?>
                        </p>
                    </div>
                </div>

                <div class="detail-actions">
                    <?php if (!$is_admin): ?>
                        <?php if ($nextIncompleteTab !== ''): ?>
                            <a href="laporan_baru.php?id=<?= (int) $report['id'] ?>&tab=<?= urlencode($nextIncompleteTab) ?>" class="btn-flat btn-flat-accent">
                                <i class="fas fa-arrow-right" aria-hidden="true"></i>
                                <span>Lanjutkan</span>
                            </a>
                        <?php endif; ?>
                        <a href="laporan_baru.php?id=<?= (int) $report['id'] ?>&tab=<?= urlencode($activeTab) ?>" class="btn-flat<?= $nextIncompleteTab === '' ? ' btn-flat-accent' : '' ?>">
                            <i class="fas fa-pen" aria-hidden="true"></i>
                            <span>Edit</span>
                        </a>
                    <?php endif; ?>
                    <form method="POST" onsubmit="return confirm('Yakin ingin menghapus laporan ini? Tindakan ini tidak dapat dibatalkan.');" style="margin: 0;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="delete_report" value="1">
                        <button type="submit" class="btn-flat btn-flat-danger">
                            <i class="fas fa-trash" aria-hidden="true"></i>
                            <span>Hapus</span>
                        </button>
                    </form>
                </div>
            </header>

            <?php if ($delete_error !== ''): ?>
                <div class="feedback-note is-rejected" role="alert">
                    <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
                    <p class="feedback-body"><?= htmlspecialchars($delete_error) ?></p>
                </div>
            <?php endif; ?>

            <?php if ($display_admin_comment !== ''):
                $fb_class = $display_status === 'approved' ? 'is-approved' : ($display_status === 'revision' ? 'is-revision' : 'is-rejected');
                $fb_icon = $display_status === 'approved' ? 'fa-circle-check' : ($display_status === 'revision' ? 'fa-circle-info' : 'fa-circle-xmark');
                $fb_title = $display_status === 'approved'
                    ? 'Catatan Kepala Sekolah / Admin'
                    : ($display_status === 'revision' ? 'Catatan Revisi dari Kepala Sekolah / Admin' : 'Catatan Penolakan dari Kepala Sekolah / Admin');
            ?>
                <div class="feedback-note <?= $fb_class ?>">
                    <i class="fas <?= $fb_icon ?>" aria-hidden="true"></i>
                    <div>
                        <p class="feedback-title"><?= $fb_title ?></p>
                        <p class="feedback-body"><?= htmlspecialchars($display_admin_comment) ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <section class="detail-panel">
                <div class="detail-tabs" role="tablist">
                    <?php if (!$showOnlyOne): ?>
                        <?php if ($hasTab1): ?>
                            <button type="button" class="tab-btn <?= $activeTab === 'tab1' ? 'active' : '' ?>" data-tab="tab1" onclick="openTab('tab1', this)">Rencana Hari Ini</button>
                        <?php endif; ?>
                        <?php if ($hasTab2): ?>
                            <button type="button" class="tab-btn <?= $activeTab === 'tab2' ? 'active' : '' ?>" data-tab="tab2" onclick="openTab('tab2', this)">Laporan Harian</button>
                        <?php endif; ?>
                        <?php if ($hasTab3): ?>
                            <button type="button" class="tab-btn <?= $activeTab === 'tab3' ? 'active' : '' ?>" data-tab="tab3" onclick="openTab('tab3', this)">Evaluasi</button>
                        <?php endif; ?>
                        <?php if ($hasTab4): ?>
                            <button type="button" class="tab-btn <?= $activeTab === 'tab4' ? 'active' : '' ?>" data-tab="tab4" onclick="openTab('tab4', this)">Rencana Besok</button>
                        <?php endif; ?>
                    <?php else: ?>
                        <button type="button" class="tab-btn active" style="cursor: default;">
                            <?= htmlspecialchars($tab_titles[$activeTab] ?? 'Detail Laporan') ?>
                        </button>
                    <?php endif; ?>
                </div>

                <div class="detail-panel-body">
                    <?php if ((!$showOnlyOne && $hasTab1) || $activeTab === 'tab1'): ?>
                        <div id="tab1" class="tab-content <?= $activeTab === 'tab1' ? 'active' : '' ?>">
                            <dl class="meta-grid">
                                <div class="meta-item">
                                    <dt>Tanggal rencana</dt>
                                    <dd><?= formatTglIndoDetail($report['plan_date'] ?? '', $bulan_indo) ?></dd>
                                </div>
                                <div class="meta-item">
                                    <dt>Waktu</dt>
                                    <dd><?= htmlspecialchars(($report['plan_time'] ?? '') ?: '-') ?></dd>
                                </div>
                                <div class="meta-item">
                                    <dt>Kelas</dt>
                                    <dd><?= htmlspecialchars(($report['plan_class'] ?? '') ?: ($report['class_name'] ?? '-')) ?></dd>
                                </div>
                                <div class="meta-item">
                                    <dt>Mata pelajaran</dt>
                                    <dd><?= htmlspecialchars(($report['plan_subject'] ?? '') ?: ($report['subject'] ?? '-')) ?></dd>
                                </div>
                            </dl>

                            <div class="field-list">
                                <div class="field-row">
                                    <div class="field-label">Topik</div>
                                    <div class="field-value"><?= htmlspecialchars(($report['plan_topic'] ?? '') ?: '-') ?></div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Tujuan pembelajaran</div>
                                    <div class="field-value"><?= htmlspecialchars(($report['plan_learning_objective'] ?? '') ?: '-') ?></div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Metode</div>
                                    <div class="field-value">
                                        <?= !empty($report['plan_method_type']) ? '<span class="meta-chip">' . htmlspecialchars($report['plan_method_type']) . '</span>' : '<span class="muted-dash">-</span>' ?>
                                    </div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Media yang digunakan</div>
                                    <div class="field-value"><?= renderCsvChips($report['plan_media_used'] ?? '') ?></div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Asesmen</div>
                                    <div class="field-value"><?= renderCsvChips($report['plan_assessment_used'] ?? '') ?></div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Catatan tambahan</div>
                                    <div class="field-value"><?= htmlspecialchars(($report['plan_notes'] ?? '') ?: '-') ?></div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Modul ajar (PDF)</div>
                                    <div class="field-value">
                                        <?php if (!empty($report['module_file'])):
                                            $safeMod = basename($report['module_file']);
                                            $curFile = __DIR__ . '/../uploads/' . $safeMod;
                                            if (is_file($curFile)): ?>
                                                <div class="attachment-row">
                                                    <div class="attachment-info">
                                                        <i class="fas fa-file-pdf" style="font-size: 1.25rem; color: #c4242a;" aria-hidden="true"></i>
                                                        <div>
                                                            <div class="attachment-name"><?= htmlspecialchars($safeMod) ?></div>
                                                            <div class="attachment-meta">Dokumen PDF · <?= number_format(filesize($curFile) / 1024, 0, ',', '.') ?> KB</div>
                                                        </div>
                                                    </div>
                                                    <div style="display: flex; gap: 0.4rem;">
                                                        <button type="button" onclick="previewPDF(<?= htmlspecialchars(json_encode($safeMod), ENT_QUOTES) ?>)" class="btn-flat">
                                                            Lihat PDF
                                                        </button>
                                                        <a href="../utils/get_pdf_content.php?file=<?= urlencode($safeMod) ?>&download=1" class="btn-flat">
                                                            Unduh
                                                        </a>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <span style="color: #831c1e;">File PDF tidak ditemukan di server.</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="muted-dash">Tidak ada modul yang diunggah.</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ((!$showOnlyOne && $hasTab2) || $activeTab === 'tab2'): ?>
                        <div id="tab2" class="tab-content <?= $activeTab === 'tab2' ? 'active' : '' ?>">
                            <dl class="meta-grid" style="grid-template-columns: repeat(3, 1fr);">
                                <div class="meta-item">
                                    <dt>Tanggal</dt>
                                    <dd><?= formatTglIndoDetail($report['report_date'] ?? '', $bulan_indo) ?></dd>
                                </div>
                                <div class="meta-item">
                                    <dt>Kelas</dt>
                                    <dd><?= htmlspecialchars(($report['class_name'] ?? '') ?: '-') ?></dd>
                                </div>
                                <div class="meta-item">
                                    <dt>Mata pelajaran</dt>
                                    <dd><?= htmlspecialchars(($report['subject'] ?? '') ?: '-') ?></dd>
                                </div>
                            </dl>

                            <div class="field-list">
                                <div class="field-row">
                                    <div class="field-label">Materi diajarkan</div>
                                    <div class="field-value"><?= htmlspecialchars(($report['material_taught'] ?? '') ?: '-') ?></div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Kehadiran siswa</div>
                                    <div class="field-value"><?= htmlspecialchars(($report['attendance'] ?? '') ?: '-') ?></div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Pencapaian target</div>
                                    <div class="field-value"><?= htmlspecialchars(($report['achievement'] ?? '') ?: '-') ?></div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Kendala</div>
                                    <div class="field-value"><?= htmlspecialchars(($report['obstacles'] ?? '') ?: '-') ?></div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Solusi</div>
                                    <div class="field-value"><?= htmlspecialchars(($report['solution'] ?? '') ?: '-') ?></div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ((!$showOnlyOne && $hasTab3) || $activeTab === 'tab3'): ?>
                        <div id="tab3" class="tab-content <?= $activeTab === 'tab3' ? 'active' : '' ?>">
                            <div class="field-list">
                                <div class="field-row">
                                    <div class="field-label">Bukti evaluasi / foto</div>
                                    <div class="field-value">
                                        <?php if (!empty($report['evaluation_file'])):
                                            $safeEval = basename($report['evaluation_file']);
                                        ?>
                                            <img src="../uploads/<?= htmlspecialchars($safeEval) ?>" alt="Bukti evaluasi pembelajaran" class="eval-image">
                                        <?php else: ?>
                                            <span class="muted-dash">Tidak ada foto bukti yang diunggah.</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Refleksi</div>
                                    <div class="field-value"><?= htmlspecialchars(($report['reflection'] ?? '') ?: '-') ?></div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Catatan perbaikan</div>
                                    <div class="field-value"><?= htmlspecialchars(($report['improvement_notes'] ?? '') ?: '-') ?></div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ((!$showOnlyOne && $hasTab4) || $activeTab === 'tab4'): ?>
                        <div id="tab4" class="tab-content <?= $activeTab === 'tab4' ? 'active' : '' ?>">
                            <dl class="meta-grid" style="grid-template-columns: repeat(3, 1fr);">
                                <div class="meta-item">
                                    <dt>Target tanggal besok</dt>
                                    <dd><?= formatTglIndoDetail(($report['next_plan_date'] ?? '') ?: ($report['report_date'] ?? ''), $bulan_indo) ?></dd>
                                </div>
                                <div class="meta-item">
                                    <dt>Mata pelajaran besok</dt>
                                    <dd><?= htmlspecialchars(($report['next_plan_subject'] ?? '') ?: (($report['subject'] ?? '') ?: '-')) ?></dd>
                                </div>
                                <div class="meta-item">
                                    <dt>Kelas besok</dt>
                                    <dd><?= htmlspecialchars(($report['next_plan_class'] ?? '') ?: (($report['class_name'] ?? '') ?: '-')) ?></dd>
                                </div>
                            </dl>
                            <div class="field-list">
                                <div class="field-row">
                                    <div class="field-label">Target besok</div>
                                    <div class="field-value"><?= htmlspecialchars(($report['plan_goal'] ?? '') ?: '-') ?></div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Materi selanjutnya</div>
                                    <div class="field-value"><?= htmlspecialchars(($report['plan_material'] ?? '') ?: '-') ?></div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Media</div>
                                    <div class="field-value"><?= renderCsvChips($report['plan_media'] ?? '') ?></div>
                                </div>
                                <div class="field-row">
                                    <div class="field-label">Metode</div>
                                    <div class="field-value"><?= htmlspecialchars(($report['plan_method'] ?? '') ?: '-') ?></div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>

<?php if (!$is_admin): ?>
        </main>
    </div>
<?php else: ?>
    </div>
<?php endif; ?>

    <!-- PDF MODAL -->
    <div id="pdfModal" class="modal" role="dialog" aria-modal="true" aria-label="Preview PDF">
        <div class="modal-content">
            <div class="modal-header">
                <div style="font-size: 0.875rem; font-weight: 500;">
                    Preview PDF
                    <span id="page_info" style="font-size: 0.8rem; margin-left: 0.75rem; color: #b4b4b4;"></span>
                </div>
                <button type="button" class="close-btn" onclick="closePdfModal()" aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body">
                <div id="loading" style="color: #e4e7e9; font-size: 0.875rem;">Memuat dokumen...</div>
                <div id="pdf-container"></div>
            </div>
        </div>
    </div>

    <script>
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

        let pdfDoc = null;
        let pageNum = 1;
        let pageRendering = false;
        let pageNumPending = null;
        const scale = 1.5;
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');
        canvas.classList.add('pdf-canvas');

        function openTab(tabName, clickedBtn) {
            document.querySelectorAll('.tab-content').forEach(el => {
                el.classList.remove('active');
            });
            document.querySelectorAll('.detail-tabs .tab-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            const selectedTab = document.getElementById(tabName);
            if (selectedTab) selectedTab.classList.add('active');
            if (clickedBtn) clickedBtn.classList.add('active');
        }

        function renderPage(num) {
            pageRendering = true;
            pdfDoc.getPage(num).then(function (page) {
                const viewport = page.getViewport({ scale: scale });
                canvas.height = viewport.height;
                canvas.width = viewport.width;

                page.render({ canvasContext: ctx, viewport: viewport }).promise.then(function () {
                    pageRendering = false;
                    const numDisplay = document.getElementById('page_num_display');
                    if (numDisplay) numDisplay.textContent = num;
                    const infoDisplay = document.getElementById('page_info');
                    if (infoDisplay) infoDisplay.textContent = `Halaman ${num} dari ${pdfDoc.numPages}`;

                    if (pageNumPending !== null) {
                        renderPage(pageNumPending);
                        pageNumPending = null;
                    }
                });
            });
        }

        function queueRenderPage(num) {
            if (pageRendering) pageNumPending = num;
            else renderPage(num);
        }

        function onPrevPage() {
            if (pageNum <= 1) return;
            pageNum--;
            queueRenderPage(pageNum);
        }

        function onNextPage() {
            if (pageNum >= pdfDoc.numPages) return;
            pageNum++;
            queueRenderPage(pageNum);
        }

        async function previewPDF(filename) {
            const modal = document.getElementById('pdfModal');
            const container = document.getElementById('pdf-container');
            const loading = document.getElementById('loading');

            modal.style.display = 'block';
            loading.style.display = 'block';
            loading.style.color = '#e4e7e9';
            loading.textContent = 'Memuat dokumen...';
            container.innerHTML = '';
            container.appendChild(canvas);

            const controls = document.createElement('div');
            controls.id = 'pdf-controls';
            controls.style.marginTop = '14px';
            controls.style.textAlign = 'center';
            controls.style.display = 'none';
            controls.style.color = '#e4e7e9';
            controls.style.fontSize = '0.8125rem';
            controls.innerHTML = `
                <button id="prevBtn" type="button" style="margin-right: 12px; padding: 6px 14px; background: #2b2d30; color: white; border: 1px solid #444; border-radius: 6px; cursor: pointer;">Sebelumnya</button>
                <span>Halaman <span id="page_num_display">1</span> / <span id="page_count">--</span></span>
                <button id="nextBtn" type="button" style="margin-left: 12px; padding: 6px 14px; background: #2b2d30; color: white; border: 1px solid #444; border-radius: 6px; cursor: pointer;">Selanjutnya</button>
            `;
            container.appendChild(controls);

            try {
                const response = await fetch('../utils/get_pdf_content.php?file=' + encodeURIComponent(filename));
                if (!response.ok) throw new Error('Gagal menghubungi server');

                const json = await response.json();
                if (json.error) throw new Error(json.error);

                const binaryString = atob(json.content);
                const bytes = new Uint8Array(binaryString.length);
                for (let i = 0; i < binaryString.length; i++) {
                    bytes[i] = binaryString.charCodeAt(i);
                }

                pdfDoc = await pdfjsLib.getDocument({ data: bytes }).promise;
                document.getElementById('page_count').textContent = pdfDoc.numPages;
                controls.style.display = 'block';
                loading.style.display = 'none';

                document.getElementById('prevBtn').onclick = onPrevPage;
                document.getElementById('nextBtn').onclick = onNextPage;
                pageNum = 1;
                renderPage(pageNum);
            } catch (err) {
                loading.style.color = '#fca5a5';
                loading.textContent = 'Gagal memuat PDF: ' + err.message;
            }
        }

        function closePdfModal() {
            document.getElementById('pdfModal').style.display = 'none';
            if (ctx) ctx.clearRect(0, 0, canvas.width, canvas.height);
            pdfDoc = null;
            pageNum = 1;
        }

        window.addEventListener('click', function (event) {
            if (event.target === document.getElementById('pdfModal')) closePdfModal();
        });

        // Sidebar toggle for guru view
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        const dashboardLayout = document.querySelector('.dashboard-layout');
        if (sidebar && sidebarToggle && dashboardLayout) {
            if (localStorage.getItem('sidebarCollapsed') === 'true') {
                dashboardLayout.classList.add('sidebar-collapsed');
                sidebarToggle.classList.add('active');
            }
            sidebarToggle.addEventListener('click', function () {
                dashboardLayout.classList.toggle('sidebar-collapsed');
                sidebarToggle.classList.toggle('active');
                localStorage.setItem('sidebarCollapsed', dashboardLayout.classList.contains('sidebar-collapsed'));
            });
            document.addEventListener('click', function (event) {
                if (window.innerWidth <= 768 && !sidebar.contains(event.target) && !sidebarToggle.contains(event.target)) {
                    if (!dashboardLayout.classList.contains('sidebar-collapsed')) {
                        dashboardLayout.classList.add('sidebar-collapsed');
                        sidebarToggle.classList.add('active');
                        localStorage.setItem('sidebarCollapsed', 'true');
                    }
                }
            });
        }
    </script>
</body>

</html>
