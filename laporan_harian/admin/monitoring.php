<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . login_url());
    exit;
}

$message = '';
$error = '';

// Handle Group Deletion (all report entries for the same teacher and date) — POST + CSRF only
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_group') {
    require_csrf_token();
    $ids_str = $_POST['ids'] ?? '';
    if (!empty($ids_str)) {
        $ids = explode(',', $ids_str);
        
        $db->beginTransaction();
        try {
            foreach ($ids as $id) {
                $id = (int)$id;
                // Fetch report details to find files
                $stmt = $db->prepare("SELECT module_file, evaluation_file FROM reports WHERE id = ?");
                $stmt->execute([$id]);
                $files = $stmt->fetch();
                
                if ($files) {
                    $uploadDir = __DIR__ . '/../uploads/';
                    if (!empty($files['module_file']) && file_exists($uploadDir . $files['module_file'])) {
                        @unlink($uploadDir . $files['module_file']);
                    }
                    if (!empty($files['evaluation_file']) && file_exists($uploadDir . $files['evaluation_file'])) {
                        @unlink($uploadDir . $files['evaluation_file']);
                    }
                }
                
                // Delete row
                $stmt_delete = $db->prepare("DELETE FROM reports WHERE id = ?");
                $stmt_delete->execute([$id]);
            }
            $db->commit();
            header("Location: monitoring.php?status=success&msg=" . urlencode("Laporan pembelajaran berhasil dihapus beserta berkas fisiknya."));
            exit;
        } catch (Exception $e) {
            $db->rollBack();
            header("Location: monitoring.php?status=error&msg=" . urlencode("Gagal menghapus laporan: " . $e->getMessage()));
            exit;
        }
    }
}

// Check alert status from URL redirects
$alert_status = $_GET['status'] ?? '';
$alert_msg = $_GET['msg'] ?? '';
if ($alert_status === 'success') {
    $message = $alert_msg;
} elseif ($alert_status === 'error') {
    $error = $alert_msg;
}

// Defensive Query: LEFT JOIN users to prevent orphan reports from disappearing
$sql = "SELECT r.*, COALESCE(u.full_name, 'Guru Terhapus (ID #' || r.user_id || ')') as teacher_name 
        FROM reports r 
        LEFT JOIN users u ON r.user_id = u.id 
        ORDER BY r.report_date DESC, r.id DESC";
$list = $db->query($sql)->fetchAll();

// Group reports by teacher (user_id) and date (report_date)
$grouped_reports = [];
$has_label = function($items, $label) {
    foreach ($items as $item) {
        if ($item['label'] === $label) return true;
    }
    return false;
};

foreach ($list as $row) {
    $key = $row['user_id'] . '_' . $row['report_date'];
    if (!isset($grouped_reports[$key])) {
        $grouped_reports[$key] = [
            'teacher_name' => $row['teacher_name'],
            'user_id' => $row['user_id'],
            'report_date' => $row['report_date'],
            'items' => [],
            'primary_id' => $row['id']
        ];
    }
    
    // Add sub-report items with duplicate prevention
    if (!empty($row['plan_topic']) || !empty($row['plan_subject']) || !empty($row['module_file'])) {
        if (!$has_label($grouped_reports[$key]['items'], 'Rencana Hari Ini')) {
            $grouped_reports[$key]['items'][] = [
                'id' => $row['id'],
                'label' => 'Rencana Hari Ini',
                'badge_class' => 'chip-rencana-hari-ini',
                'status' => $row['status']
            ];
        }
    }
    if (!empty($row['material_taught']) || !empty($row['attendance'])) {
        if (!$has_label($grouped_reports[$key]['items'], 'KBM Hari Ini')) {
            $grouped_reports[$key]['items'][] = [
                'id' => $row['id'],
                'label' => 'KBM Hari Ini',
                'badge_class' => 'chip-hari-ini',
                'status' => $row['status']
            ];
        }
    }
    if (!empty($row['reflection']) || !empty($row['evaluation_file'])) {
        if (!$has_label($grouped_reports[$key]['items'], 'Evaluasi')) {
            $grouped_reports[$key]['items'][] = [
                'id' => $row['id'],
                'label' => 'Evaluasi',
                'badge_class' => 'chip-evaluasi',
                'status' => $row['status']
            ];
        }
    }
    if (!empty($row['plan_material'])) {
        if (!$has_label($grouped_reports[$key]['items'], 'Rencana Besok')) {
            $grouped_reports[$key]['items'][] = [
                'id' => $row['id'],
                'label' => 'Rencana Besok',
                'badge_class' => 'chip-rencana-besok',
                'status' => $row['status']
            ];
        }
    }
}

// Defensive fallback: If none of the 4 columns were set, still show report entry
foreach ($grouped_reports as $key => &$group) {
    if (empty($group['items'])) {
        $group['items'][] = [
            'id' => $group['primary_id'],
            'label' => 'Laporan KBM',
            'badge_class' => 'chip-hari-ini',
            'status' => 'pending'
        ];
    }
    
    // Determine overall status for row classification & filtering
    $has_pending = false;
    $has_revision = false;
    $has_rejected = false;
    $all_approved = true;
    foreach ($group['items'] as $item) {
        $st = strtolower($item['status'] ?? 'pending');
        if ($st === 'pending') $has_pending = true;
        if ($st === 'revision') $has_revision = true;
        if ($st === 'rejected') $has_rejected = true;
        if ($st !== 'approved') $all_approved = false;
    }
    if ($has_pending) {
        $group['overall_status'] = 'pending';
    } elseif ($has_revision) {
        $group['overall_status'] = 'revision';
    } elseif ($has_rejected) {
        $group['overall_status'] = 'rejected';
    } elseif ($all_approved && !empty($group['items'])) {
        $group['overall_status'] = 'approved';
    } else {
        $group['overall_status'] = 'pending';
    }
}
unset($group);

// Calculate KPI summary stats
$kpi_total = count($grouped_reports);
$kpi_pending = 0;
$kpi_approved = 0;
$kpi_other = 0;

foreach ($grouped_reports as $grp) {
    if ($grp['overall_status'] === 'pending') {
        $kpi_pending++;
    } elseif ($grp['overall_status'] === 'approved') {
        $kpi_approved++;
    } else {
        $kpi_other++;
    }
}

// Helper: Indonesian Date
if (!function_exists('tgl_indo')) {
    function tgl_indo($tanggal) {
        if (!$tanggal || $tanggal === '0000-00-00') return '-';
        $bulan = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
        ];
        $pecahkan = explode('-', date('Y-m-d', strtotime($tanggal)));
        return (int)$pecahkan[2] . ' ' . $bulan[(int)$pecahkan[1]] . ' ' . $pecahkan[0];
    }
}

// Helper: Initials Avatar
if (!function_exists('get_initials')) {
    function get_initials($name) {
        $clean = preg_replace('/[^a-zA-Z0-9\s]/', '', $name);
        $words = preg_split('/\s+/', trim($clean));
        $initials = '';
        foreach ($words as $w) {
            if (!empty($w)) {
                $initials .= mb_substr($w, 0, 1);
            }
            if (strlen($initials) >= 2) break;
        }
        return strtoupper($initials ?: 'GR');
    }
}

$fullname = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Kepala Sekolah';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring Semua Laporan</title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --radius-lg: 0.75rem;
            --brand-green-deep: #131416;
            --brand-green-medium: #1b6c80;
            --brand-green-soft: #e6f1f4;
            --brand-green-border: #b8d8e0;
            --border-color: #e4e7e9;
            --surface-color: #ffffff;
            --bg-muted: #f5f7f6;
            --text-heading: #131416;
            --text-body: #131416;
            --text-muted: #595d60;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #f8fafc;
            color: var(--text-body);
        }

        /* Enforce Radius LG everywhere */
        .card,
        .btn,
        .badge,
        .chip-item,
        .chip-status,
        .btn-action,
        .kpi-card,
        .filter-tab,
        .search-input,
        .modal-box,
        .alert {
            border-radius: var(--radius-lg) !important;
        }

        /* ── Header Styling ── */
        .monitoring-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .monitoring-header-left {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .header-title-box h1 {
            font-size: 1.375rem;
            font-weight: 800;
            color: var(--text-heading);
            margin: 0;
            letter-spacing: -0.02em;
        }

        .header-title-box p {
            font-size: 0.813rem;
            color: var(--text-muted);
            margin: 0.2rem 0 0 0;
        }

        .date-pill-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: #ffffff;
            border: 1px solid var(--border-color);
            color: var(--text-body);
            font-size: 0.813rem;
            font-weight: 600;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
        }

        /* ── KPI Summary Cards ── */
        .kpi-summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .kpi-card {
            background: #ffffff;
            border: 1px solid var(--border-color);
            padding: 1rem 1.15rem;
            display: flex;
            align-items: center;
            gap: 0.875rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }

        .kpi-card:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.06);
        }

        .kpi-icon-wrapper {
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            border-radius: var(--radius-lg);
            flex-shrink: 0;
        }

        .icon-total { background: #f1f5f9; color: #475569; }
        .icon-pending { background: #fffbeb; color: #d97706; }
        .icon-approved { background: #ecfdf5; color: #059669; }
        .icon-other { background: #fef2f2; color: #dc2626; }

        .kpi-content {
            display: flex;
            flex-direction: column;
        }

        .kpi-label {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--text-muted);
            line-height: 1.2;
        }

        .kpi-number {
            font-size: 1.4rem;
            font-weight: 800;
            color: var(--text-heading);
            line-height: 1.2;
            margin-top: 0.2rem;
        }

        /* ── Filter & Search Toolbar ── */
        .monitoring-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        .filter-tabs-group {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .filter-tab {
            background: #ffffff;
            border: 1px solid var(--border-color);
            color: var(--text-muted);
            font-size: 0.813rem;
            font-weight: 600;
            padding: 0.45rem 0.85rem;
            cursor: pointer;
            transition: all 0.15s ease;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.02);
        }

        .filter-tab:hover {
            border-color: #cbd5e1;
            color: var(--text-body);
        }

        .filter-tab.active {
            background: var(--brand-green-deep);
            border-color: var(--brand-green-deep);
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(13, 69, 20, 0.25);
        }

        .search-box-wrapper {
            position: relative;
            min-width: 250px;
        }

        .search-box-wrapper i {
            position: absolute;
            left: 0.85rem;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.85rem;
        }

        .search-input {
            width: 100%;
            padding: 0.5rem 0.85rem 0.5rem 2.25rem;
            border: 1px solid var(--border-color);
            background: #ffffff;
            font-size: 0.813rem;
            color: var(--text-heading);
            outline: none;
            transition: border-color 0.15s, box-shadow 0.15s;
        }

        .search-input:focus {
            border-color: var(--brand-green-medium);
            box-shadow: 0 0 0 3px rgba(21, 128, 61, 0.12);
        }

        /* ── Data Grid Craft Table Card ── */
        .monitoring-table-card {
            background: #ffffff;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: 0 2px 8px -2px rgba(15, 23, 42, 0.05);
            margin-bottom: 2rem;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        table.monitoring-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            text-align: left;
        }

        table.monitoring-table thead th {
            background: #f8fafc;
            color: #475569;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            padding: 0.875rem 1rem;
            border-bottom: 1px solid var(--border-color);
            white-space: nowrap;
        }

        table.monitoring-table tbody tr {
            border-bottom: 1px solid #f1f5f9;
            transition: background-color 0.15s ease;
        }

        table.monitoring-table tbody tr:hover {
            background-color: #f8fafc;
        }

        table.monitoring-table tbody td {
            padding: 0.875rem 1rem;
            vertical-align: middle;
            font-size: 0.813rem;
            color: var(--text-body);
            border-bottom: 1px solid #f1f5f9;
        }

        table.monitoring-table tbody tr:last-child td {
            border-bottom: none;
        }

        /* ── Table Cell Components ── */
        .teacher-cell {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .teacher-avatar {
            width: 36px;
            height: 36px;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #047857;
            font-weight: 800;
            font-size: 0.813rem;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: var(--radius-lg);
            flex-shrink: 0;
        }

        .teacher-name-box {
            display: flex;
            flex-direction: column;
        }

        .teacher-name {
            font-weight: 700;
            color: var(--text-heading);
            line-height: 1.3;
        }

        .teacher-role-tag {
            font-size: 0.7rem;
            color: var(--text-muted);
            font-weight: 500;
        }

        .date-cell {
            display: flex;
            align-items: center;
            gap: 0.45rem;
            font-weight: 600;
            color: #334155;
            white-space: nowrap;
        }

        .date-cell i {
            color: #94a3b8;
            font-size: 0.813rem;
        }

        /* ── Chips & Badges ── */
        .chip-container {
            display: flex;
            flex-direction: column;
            gap: 0.35rem;
            align-items: flex-start;
        }

        .chip-item {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.65rem;
            font-size: 0.72rem;
            font-weight: 600;
            line-height: 1.2;
            white-space: nowrap;
            border: 1px solid transparent;
        }

        .chip-rencana-hari-ini { background-color: #eff6ff; border-color: #bfdbfe; color: #1d4ed8; }
        .chip-hari-ini { background-color: #f0fdf4; border-color: #bbf7d0; color: #15803d; }
        .chip-evaluasi { background-color: #fffbeb; border-color: #fde68a; color: #b45309; }
        .chip-rencana-besok { background-color: #faf5ff; border-color: #e9d5ff; color: #7e22ce; }

        .chip-status {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.25rem 0.7rem;
            font-size: 0.72rem;
            font-weight: 700;
            line-height: 1.2;
            white-space: nowrap;
        }

        .chip-status-approved { background-color: #ecfdf5; border: 1px solid #a7f3d0; color: #059669; }
        .chip-status-pending { background-color: #fffbeb; border: 1px solid #fde68a; color: #b45309; }
        .chip-status-revision { background-color: #eff6ff; border: 1px solid #bfdbfe; color: #1d4ed8; }
        .chip-status-rejected { background-color: #fef2f2; border: 1px solid #fecaca; color: #dc2626; }

        /* ── Action Buttons ── */
        .action-cell {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.4rem 0.75rem;
            font-size: 0.75rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.15s ease;
            outline: none;
            border: 1px solid transparent;
        }

        .btn-action-detail {
            background-color: var(--brand-green-deep);
            color: #ffffff !important;
            border-color: var(--brand-green-deep);
        }

        .btn-action-detail:hover {
            background-color: var(--brand-green-medium);
            border-color: var(--brand-green-medium);
            box-shadow: 0 2px 6px rgba(21, 128, 61, 0.25);
            transform: translateY(-1px);
        }

        .btn-action-delete {
            background-color: #fef2f2;
            color: #dc2626;
            border-color: #fecaca;
        }

        .btn-action-delete:hover {
            background-color: #fee2e2;
            border-color: #fca5a5;
            color: #991b1b;
        }

        /* ── Empty State ── */
        .empty-state-box {
            text-align: center;
            padding: 3rem 1.5rem;
        }

        .empty-state-icon {
            width: 56px;
            height: 56px;
            margin: 0 auto 1rem auto;
            background: #f1f5f9;
            color: #94a3b8;
            border-radius: var(--radius-lg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .empty-state-title {
            font-size: 1rem;
            font-weight: 700;
            color: var(--text-heading);
            margin: 0 0 0.35rem 0;
        }

        .empty-state-desc {
            font-size: 0.813rem;
            color: var(--text-muted);
            margin: 0;
        }

        /* ── Responsive ── */
        @media (max-width: 1024px) {
            .kpi-summary-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .monitoring-header {
                flex-direction: column;
                align-items: flex-start;
            }
            .date-pill-badge {
                width: 100%;
                justify-content: center;
            }
            .monitoring-toolbar {
                flex-direction: column;
                align-items: stretch;
            }
            .search-box-wrapper {
                width: 100%;
            }
            .kpi-summary-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 0.75rem;
            }
        }
    </style>
</head>

<body>
    <div class="dashboard-layout">
        <!-- Render Shared Admin Sidebar with Dynamic Logo -->
        <?php include '../layout/admin_sidebar.php'; ?>

        <main class="main-content">
            <!-- Header Title -->
            <header class="monitoring-header no-print">
                <div class="monitoring-header-left">
                    <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle Sidebar">
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>
                    <div class="header-title-box">
                        <h1>Monitoring Semua Laporan</h1>
                        <p>Pantau pengisian, berkas perangkat, dan progres verifikasi KBM seluruh guru</p>
                    </div>
                </div>
                <div class="header-actions">
                    <div class="date-pill-badge">
                        <i class="far fa-calendar-alt text-muted"></i>
                        <span><?= tgl_indo(date('Y-m-d')) ?></span>
                    </div>
                </div>
            </header>

            <!-- Alert Notification Toast Banner -->
            <?php if (!empty($message)): ?>
                <div class="alert alert-success no-print" style="margin-bottom: 1.5rem; padding: 0.875rem 1.15rem; background-color: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; font-size: 0.813rem; display: flex; align-items: center; gap: 0.6rem;">
                    <i class="fas fa-check-circle" style="font-size: 1rem;"></i> <span><?= htmlspecialchars($message) ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger no-print" style="margin-bottom: 1.5rem; padding: 0.875rem 1.15rem; background-color: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; font-size: 0.813rem; display: flex; align-items: center; gap: 0.6rem;">
                    <i class="fas fa-exclamation-circle" style="font-size: 1rem;"></i> <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>

            <!-- KPI Summary Cards -->
            <div class="kpi-summary-grid no-print">
                <div class="kpi-card">
                    <div class="kpi-icon-wrapper icon-total">
                        <i class="fas fa-folder-open"></i>
                    </div>
                    <div class="kpi-content">
                        <span class="kpi-label">Total Laporan</span>
                        <span class="kpi-number"><?= $kpi_total ?></span>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon-wrapper icon-pending">
                        <i class="fas fa-hourglass-half"></i>
                    </div>
                    <div class="kpi-content">
                        <span class="kpi-label">Perlu Review</span>
                        <span class="kpi-number" style="color: #d97706;"><?= $kpi_pending ?></span>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon-wrapper icon-approved">
                        <i class="fas fa-circle-check"></i>
                    </div>
                    <div class="kpi-content">
                        <span class="kpi-label">Sudah Disetujui</span>
                        <span class="kpi-number" style="color: #059669;"><?= $kpi_approved ?></span>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon-wrapper icon-other">
                        <i class="fas fa-rotate-left"></i>
                    </div>
                    <div class="kpi-content">
                        <span class="kpi-label">Revisi / Tindakan</span>
                        <span class="kpi-number" style="color: #dc2626;"><?= $kpi_other ?></span>
                    </div>
                </div>
            </div>

            <!-- Toolbar: Filter Tabs & Realtime Search -->
            <div class="monitoring-toolbar no-print">
                <div class="filter-tabs-group">
                    <button type="button" class="filter-tab active" data-filter="all">Semua (<?= $kpi_total ?>)</button>
                    <button type="button" class="filter-tab" data-filter="pending">Menunggu (<?= $kpi_pending ?>)</button>
                    <button type="button" class="filter-tab" data-filter="approved">Disetujui (<?= $kpi_approved ?>)</button>
                    <?php if ($kpi_other > 0): ?>
                        <button type="button" class="filter-tab" data-filter="other">Revisi / Ditolak (<?= $kpi_other ?>)</button>
                    <?php endif; ?>
                </div>
                <div class="search-box-wrapper">
                    <i class="fas fa-search"></i>
                    <input type="text" id="monitoringSearch" placeholder="Cari nama guru atau tanggal..." class="search-input" />
                </div>
            </div>

            <!-- Table Data List Card -->
            <div class="monitoring-table-card">
                <div class="table-responsive">
                    <table class="monitoring-table" id="monitoringTable">
                        <thead>
                            <tr>
                                <th style="width: 50px; text-align: center;">No</th>
                                <th>Nama Guru</th>
                                <th>Tanggal KBM</th>
                                <th>Keterangan Bagian</th>
                                <th>Status Bagian</th>
                                <th style="width: 160px; text-align: center;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($grouped_reports)): ?>
                                <tr id="initialEmptyRow">
                                    <td colspan="6">
                                        <div class="empty-state-box">
                                            <div class="empty-state-icon">
                                                <i class="fas fa-folder-open"></i>
                                            </div>
                                            <h3 class="empty-state-title">Tidak Ada Laporan Pembelajaran</h3>
                                            <p class="empty-state-desc">Belum ada laporan KBM guru yang terdata di sistem sekolah.</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: 
                                $no = 1;
                                foreach ($grouped_reports as $group): 
                                    $data_status = $group['overall_status'];
                                    $all_ids = implode(',', array_column($group['items'], 'id'));
                                ?>
                                    <tr class="report-row" 
                                        data-status="<?= $data_status ?>" 
                                        data-teacher="<?= htmlspecialchars(strtolower($group['teacher_name'])) ?>"
                                        data-date="<?= htmlspecialchars(strtolower(tgl_indo($group['report_date']) . ' ' . $group['report_date'])) ?>">
                                        <td style="text-align: center; color: #94a3b8; font-weight: 600;"><?= $no++ ?></td>
                                        <td>
                                            <div class="teacher-cell">
                                                <div class="teacher-avatar">
                                                    <?= get_initials($group['teacher_name']) ?>
                                                </div>
                                                <div class="teacher-name-box">
                                                    <span class="teacher-name"><?= htmlspecialchars($group['teacher_name']) ?></span>
                                                    <span class="teacher-role-tag">Guru Pengajar</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="date-cell">
                                                <i class="far fa-calendar-alt"></i>
                                                <span><?= tgl_indo($group['report_date']) ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="chip-container">
                                                <?php foreach ($group['items'] as $item): ?>
                                                    <span class="chip-item <?= $item['badge_class'] ?>"><?= htmlspecialchars($item['label']) ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="chip-container">
                                                <?php foreach ($group['items'] as $item): 
                                                    $st = strtolower($item['status'] ?? 'pending');
                                                    $st_icon = match($st) {
                                                        'approved' => 'fa-check',
                                                        'pending' => 'fa-hourglass-half',
                                                        'revision' => 'fa-rotate-left',
                                                        'rejected' => 'fa-xmark',
                                                        default => 'fa-circle-info'
                                                    };
                                                    $st_label = match($st) {
                                                        'approved' => 'Disetujui',
                                                        'pending' => 'Menunggu',
                                                        'revision' => 'Revisi',
                                                        'rejected' => 'Ditolak',
                                                        default => ucfirst($st)
                                                    };
                                                ?>
                                                    <span class="chip-status chip-status-<?= $st ?>">
                                                        <i class="fas <?= $st_icon ?>"></i> <?= $st_label ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="action-cell">
                                                <a href="review_laporan.php?id=<?= $group['primary_id'] ?>" 
                                                   class="btn-action btn-action-detail" 
                                                   title="Review Laporan Lengkap">
                                                    <i class="fas fa-eye"></i> Detail
                                                </a>
                                                <a href="javascript:void(0)" 
                                                   onclick="confirmDeleteGroup('<?= $all_ids ?>', '<?= htmlspecialchars(addslashes($group['teacher_name'])) ?>', '<?= tgl_indo($group['report_date']) ?>')" 
                                                   class="btn-action btn-action-delete"
                                                   title="Hapus Laporan Pembelajaran">
                                                   <i class="fas fa-trash-can"></i> Hapus
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="noResultsRow" style="display: none;">
                                    <td colspan="6">
                                        <div class="empty-state-box">
                                            <div class="empty-state-icon">
                                                <i class="fas fa-search"></i>
                                            </div>
                                            <h3 class="empty-state-title">Laporan Tidak Ditemukan</h3>
                                            <p class="empty-state-desc">Tidak ada laporan yang sesuai dengan kata kunci pencarian atau filter yang dipilih.</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Modal Delete Confirmation (Screen Only) -->
    <div id="deleteModal" class="no-print" style="position: fixed; inset: 0; background: rgba(19, 20, 22, 0.45); display: none; align-items: center; justify-content: center; padding: 1rem; z-index: 9999;">
        <div id="deleteModalContainer" class="modal-box" style="background: white; border-radius: var(--radius-lg); box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1); width: 100%; max-width: 420px; padding: 1.75rem; border: 1px solid var(--border-color); transform: scale(0.95); opacity: 0; transition: all 0.2s ease;">
            <div style="display: flex; flex-direction: column; align-items: center; text-align: center;">
                <div style="width: 3.5rem; height: 3.5rem; border-radius: var(--radius-lg); background-color: #fef2f2; color: #ef4444; border: 1px solid #fecaca; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; margin-bottom: 1rem;">
                    <i class="fas fa-triangle-exclamation"></i>
                </div>
                <h3 style="font-size: 1.125rem; font-weight: 700; color: #0f172a; margin-bottom: 0.5rem; border: none; padding: 0;">Konfirmasi Hapus</h3>
                <p style="font-size: 0.813rem; color: #64748b; line-height: 1.5; margin: 0;">Apakah Anda yakin ingin menghapus seluruh laporan pembelajaran guru ini pada tanggal tersebut beserta berkas-berkas terkait secara permanen?</p>
                
                <!-- Detail info container -->
                <div id="deleteModalDetails" style="text-align: left; background-color: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 0.75rem 1rem; margin-top: 1rem; width: 100%; box-sizing: border-box;"></div>
            </div>
            
            <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1.5rem; width: 100%;">
                <button type="button" onclick="hideDeleteModal()"
                    class="btn-action"
                    style="background: #ffffff; border: 1px solid var(--border-color); color: #475569; font-weight: 600; font-size: 0.813rem; cursor: pointer; padding: 0.5rem 1.25rem;">Batal</button>
                <button type="button" id="confirmDeleteBtn"
                    class="btn-action"
                    style="background-color: #dc2626; border: 1px solid #dc2626; color: white; font-weight: 600; font-size: 0.813rem; cursor: pointer; padding: 0.5rem 1.25rem; box-shadow: 0 4px 6px -1px rgba(220, 38, 38, 0.2);">Ya, Hapus</button>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script>window.CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;</script>
    <script src="js/admin_sidebar.js"></script>
    <script src="js/admin_monitoring.js"></script>
    <script>
        // Interactive Client-Side Filter & Search for Data-Grid Craft
        document.addEventListener('DOMContentLoaded', function () {
            const tabs = document.querySelectorAll('.filter-tab');
            const searchInput = document.getElementById('monitoringSearch');
            const rows = document.querySelectorAll('.report-row');
            const noResultsRow = document.getElementById('noResultsRow');

            let currentFilter = 'all';

            function filterRows() {
                const query = (searchInput ? searchInput.value : '').toLowerCase().trim();
                let visibleCount = 0;

                rows.forEach(row => {
                    const rowStatus = row.getAttribute('data-status');
                    const teacher = row.getAttribute('data-teacher') || '';
                    const date = row.getAttribute('data-date') || '';

                    // Check status tab match
                    let statusMatch = false;
                    if (currentFilter === 'all') {
                        statusMatch = true;
                    } else if (currentFilter === 'pending') {
                        statusMatch = (rowStatus === 'pending');
                    } else if (currentFilter === 'approved') {
                        statusMatch = (rowStatus === 'approved');
                    } else if (currentFilter === 'other') {
                        statusMatch = (rowStatus === 'revision' || rowStatus === 'rejected');
                    }

                    // Check search query match
                    let searchMatch = true;
                    if (query.length > 0) {
                        searchMatch = teacher.includes(query) || date.includes(query);
                    }

                    if (statusMatch && searchMatch) {
                        row.style.display = '';
                        visibleCount++;
                    } else {
                        row.style.display = 'none';
                    }
                });

                if (noResultsRow) {
                    if (visibleCount === 0 && rows.length > 0) {
                        noResultsRow.style.display = '';
                    } else {
                        noResultsRow.style.display = 'none';
                    }
                }
            }

            tabs.forEach(tab => {
                tab.addEventListener('click', function () {
                    tabs.forEach(t => t.classList.remove('active'));
                    this.classList.add('active');
                    currentFilter = this.getAttribute('data-filter');
                    filterRows();
                });
            });

            if (searchInput) {
                searchInput.addEventListener('input', filterRows);
            }
        });
    </script>
</body>

</html>
