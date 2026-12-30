<?php
ob_start(); // Buffer output to prevent header errors

session_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'guru') {
    header('Location: ' . login_url());
    exit;
}

$user_id = $_SESSION['user_id'];
require_once '../utils/attendance_logic.php';

// Month selector for monthly attendance recap (default current month)
$selected_month = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $selected_month)) {
    $selected_month = date('Y-m');
}
$month_ts = strtotime($selected_month . '-01');
$prev_month = date('Y-m', strtotime('-1 month', $month_ts));
$next_month = date('Y-m', strtotime('+1 month', $month_ts));
$is_current_month = ($selected_month === date('Y-m'));

$bulan_indo = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];
$month_label = ($bulan_indo[(int) date('n', $month_ts)] ?? date('F', $month_ts)) . ' ' . date('Y', $month_ts);

// Fetch monthly attendance recap (deduplicated by date across attendance & izin)
$stmtAtt = $db->prepare("SELECT date, status FROM attendance WHERE user_id = ? AND strftime('%Y-%m', date) = ?");
$stmtAtt->execute([$user_id, $selected_month]);
$att_rows = $stmtAtt->fetchAll(PDO::FETCH_ASSOC);

$stmtIzin = $db->prepare("SELECT date, jenis_izin, status FROM izin WHERE user_id = ? AND strftime('%Y-%m', date) = ?");
$stmtIzin->execute([$user_id, $selected_month]);
$izin_rows = $stmtIzin->fetchAll(PDO::FETCH_ASSOC);

$hadir_dates = [];
$tepat_waktu_dates = [];
$terlambat_dates = [];
$izin_dates = [];
$dl_dates = [];
$libur_dates = [];

foreach ($izin_rows as $ir) {
    $st = strtolower((string) ($ir['status'] ?? 'approved'));
    if ($st === 'rejected') {
        continue;
    }
    $d = $ir['date'];
    if (($ir['jenis_izin'] ?? 'izin') === 'dinas_luar') {
        $dl_dates[$d] = true;
    } else {
        $izin_dates[$d] = true;
    }
}

foreach ($att_rows as $ar) {
    $d = $ar['date'];
    $st = trim((string) ($ar['status'] ?? ''));
    if ($st === 'Terlambat') {
        $hadir_dates[$d] = true;
        $terlambat_dates[$d] = true;
    } elseif ($st === 'Tepat Waktu' || $st === 'Hadir') {
        $hadir_dates[$d] = true;
        $tepat_waktu_dates[$d] = true;
    } elseif ($st === 'Izin') {
        if (!isset($dl_dates[$d])) {
            $izin_dates[$d] = true;
        }
    } elseif ($st === 'Libur') {
        $libur_dates[$d] = true;
    }
}

$rekap_hadir = count($hadir_dates);
$rekap_tepat_waktu = count($tepat_waktu_dates);
$rekap_terlambat = count($terlambat_dates);
$rekap_izin = count($izin_dates);
$rekap_dl = count($dl_dates);
$rekap_libur = count($libur_dates);

// Today's live attendance summary (from attendance_logic.php)
$today_badge_class = 'today-neutral';
$today_status_text = 'Belum absen hari ini';
if (!empty($izin_exists)) {
    $today_badge_class = 'today-info';
    $today_status_text = (($izin_today_jenis ?? '') === 'dinas_luar')
        ? 'Hari ini: Dinas Luar (DL)'
        : 'Hari ini: Izin';
} elseif (!empty($attendance_row['jam_masuk'])) {
    $masuk_str = substr((string) $attendance_row['jam_masuk'], 0, 5);
    $st_today = trim((string) ($attendance_row['status'] ?? ''));
    if (!empty($attendance_row['jam_pulang'])) {
        $pulang_str = substr((string) $attendance_row['jam_pulang'], 0, 5);
        $today_badge_class = ($st_today === 'Terlambat') ? 'today-warn' : 'today-ok';
        $today_status_text = "Hari ini: Masuk $masuk_str · Pulang $pulang_str";
    } else {
        $today_badge_class = ($st_today === 'Terlambat') ? 'today-warn' : 'today-ok';
        $today_status_text = "Hari ini: Masuk $masuk_str · Belum absen pulang";
    }
}

// Get report counts
$stmt = $db->prepare("SELECT COUNT(*) FROM reports WHERE user_id = ?");
$stmt->execute([$user_id]);
$total_reports = (int) $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM reports WHERE user_id = ? AND status = 'approved'");
$stmt->execute([$user_id]);
$approved_reports = (int) $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM reports WHERE user_id = ? AND status = 'pending'");
$stmt->execute([$user_id]);
$pending_reports = (int) $stmt->fetchColumn();

$stmt = $db->prepare("SELECT * FROM reports WHERE user_id = ? ORDER BY COALESCE(NULLIF(plan_date, ''), report_date) DESC, CAST(REPLACE(COALESCE(NULLIF(plan_time, ''), 'Jam ke-99'), 'Jam ke-', '') AS INTEGER) ASC, id DESC LIMIT 5");
$stmt->execute([$user_id]);
$recent_reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

$status_label_map = [
    'approved' => 'Disetujui',
    'pending'  => 'Menunggu',
    'revision' => 'Perlu Revisi',
    'rejected' => 'Ditolak',
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <title>Dashboard Guru</title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="../assets/admin_antislop.css">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .dash-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .dash-header-left {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-width: 0;
        }

        .dash-header-titles {
            min-width: 0;
        }

        .dash-header-titles h1 {
            margin: 0;
            font-size: 1.375rem;
            font-weight: 600;
            color: #131416;
            letter-spacing: -0.02em;
            line-height: 1.25;
        }

        .dash-header-titles p {
            margin: 0.2rem 0 0;
            font-size: 0.8125rem;
            color: #595d60;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .dash-header-actions {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-shrink: 0;
        }

        .dash-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            height: 36px;
            padding: 0 0.875rem;
            border-radius: 6px;
            font-size: 0.8125rem;
            font-weight: 500;
            text-decoration: none;
            white-space: nowrap;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .dash-btn-primary {
            background: #1b6c80;
            border: 1px solid #1b6c80;
            color: #ffffff;
        }

        .dash-btn-primary:hover {
            background: #145363;
            border-color: #145363;
        }

        .dash-btn-outline {
            background: #ffffff;
            border: 1px solid #cdced1;
            color: #131416;
        }

        .dash-btn-outline:hover {
            background: #f4f6f8;
            border-color: #b4b7bc;
        }

        /* Section wrapper */
        .dash-section {
            background: #ffffff;
            border: 1px solid #e4e7e9;
            border-radius: 10px;
            margin-bottom: 1.25rem;
            overflow: hidden;
        }

        .dash-section-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.875rem 1.25rem;
            border-bottom: 1px solid #eff1f2;
            flex-wrap: wrap;
        }

        .dash-section-title {
            font-size: 0.9375rem;
            font-weight: 600;
            color: #131416;
            margin: 0;
        }

        .dash-month-nav {
            display: flex;
            align-items: center;
            gap: 0.35rem;
        }

        .month-arrow {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border-radius: 6px;
            border: 1px solid #e4e7e9;
            background: #ffffff;
            color: #595d60;
            text-decoration: none;
            font-size: 0.75rem;
            transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
        }

        .month-arrow:hover {
            background: #f4f6f8;
            color: #131416;
            border-color: #cdced1;
        }

        .month-arrow.is-disabled {
            opacity: 0.35;
            pointer-events: none;
        }

        .month-label {
            font-size: 0.8125rem;
            font-weight: 500;
            color: #131416;
            min-width: 112px;
            text-align: center;
            font-variant-numeric: tabular-nums;
        }

        .head-link {
            font-size: 0.8125rem;
            font-weight: 500;
            color: #1b6c80;
            text-decoration: none;
            white-space: nowrap;
        }

        .head-link:hover {
            text-decoration: underline;
        }

        /* 4-column attendance recap strip */
        .rekap-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
        }

        .rekap-cell {
            padding: 1.05rem 1.25rem;
            border-right: 1px solid #eff1f2;
            min-width: 0;
        }

        .rekap-cell:last-child {
            border-right: none;
        }

        .stat-label {
            font-size: 0.8125rem;
            color: #595d60;
            margin-bottom: 0.3rem;
            font-weight: 500;
        }

        .stat-value {
            font-size: 1.625rem;
            font-weight: 600;
            color: #131416;
            line-height: 1.15;
            letter-spacing: -0.02em;
            font-variant-numeric: tabular-nums;
        }

        .stat-value.is-warn {
            color: #92400e;
        }

        .stat-unit {
            font-size: 0.8125rem;
            font-weight: 400;
            color: #595d60;
            margin-left: 0.25rem;
        }

        .stat-diff {
            font-size: 0.75rem;
            color: #595d60;
            margin-top: 0.25rem;
            font-variant-numeric: tabular-nums;
        }

        /* Today status bar inside attendance section */
        .today-strip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.7rem 1.25rem;
            border-top: 1px solid #eff1f2;
            background: #f9fafb;
            flex-wrap: wrap;
        }

        .today-status {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            font-size: 0.8125rem;
            font-weight: 500;
            color: #131416;
        }

        .today-dot {
            width: 8px;
            height: 8px;
            border-radius: 999px;
            flex-shrink: 0;
        }

        .today-ok .today-dot { background: #1e7b4f; }
        .today-warn .today-dot { background: #b45309; }
        .today-info .today-dot { background: #1b6c80; }
        .today-neutral .today-dot { background: #9ca3af; }

        .today-actions {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .libur-note {
            font-size: 0.75rem;
            color: #595d60;
        }

        /* 3-column report stats strip */
        .report-stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
        }

        .report-stat-cell {
            padding: 1.05rem 1.25rem;
            border-right: 1px solid #eff1f2;
            min-width: 0;
        }

        .report-stat-cell:last-child {
            border-right: none;
        }

        /* Table & actions */
        .btn-lihat-link {
            display: inline-flex;
            align-items: center;
            padding: 0.28rem 0.65rem;
            font-size: 0.8125rem;
            font-weight: 500;
            color: #1b6c80;
            background: transparent;
            border: 1px solid #cdced1;
            border-radius: 6px;
            text-decoration: none;
            white-space: nowrap;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }

        .btn-lihat-link:hover {
            background: #e6f1f4;
            border-color: #9dcad6;
            color: #134e5c;
        }

        .dash-table-wrap {
            padding: 0 1.25rem 0.5rem;
        }

        .row-actions-inline {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            justify-content: flex-end;
            white-space: nowrap;
        }

        .link-lanjut {
            font-size: 0.8125rem;
            font-weight: 600;
            color: #1b6c80;
            text-decoration: none;
        }

        .link-lanjut:hover {
            text-decoration: underline;
        }

        /* Mobile report cards (hidden on desktop) */
        .mobile-report-list {
            display: none;
        }

        .label-short {
            display: none;
        }

        /* Responsive breakpoints */
        @media (max-width: 768px) {
            .dash-header {
                flex-wrap: wrap;
                gap: 0.65rem;
                margin-bottom: 1rem;
            }

            .dash-header-left {
                flex: 1 1 auto;
            }

            .dash-header-titles h1 {
                font-size: 1.15rem;
            }

            .dash-header-titles p {
                white-space: normal;
                line-height: 1.3;
                font-size: 0.75rem;
            }

            .dash-header-actions {
                width: 100%;
            }

            .dash-header-actions .dash-btn {
                flex: 1;
                height: 38px;
            }

            .dash-section {
                margin-bottom: 0.875rem;
                border-radius: 8px;
            }

            .dash-section-head {
                padding: 0.65rem 0.875rem;
                gap: 0.5rem;
            }

            .dash-section-title {
                font-size: 0.875rem;
            }

            /* Keep attendance KPI strictly SINGLE ROW on mobile */
            .rekap-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }

            .rekap-cell {
                padding: 0.7rem 0.3rem;
                text-align: center;
                border-right: 1px solid #eff1f2;
                border-bottom: none;
            }

            .rekap-cell:last-child {
                border-right: none;
            }

            .rekap-cell .stat-label {
                font-size: 0.6875rem;
                margin-bottom: 0.2rem;
                white-space: nowrap;
            }

            .rekap-cell .stat-value {
                font-size: 1.25rem;
            }

            .rekap-cell .stat-unit,
            .rekap-cell .stat-diff {
                display: none;
            }

            .label-full {
                display: none;
            }

            .label-short {
                display: inline;
            }

            .today-strip {
                padding: 0.55rem 0.875rem;
                flex-direction: row;
                align-items: center;
                justify-content: space-between;
                gap: 0.5rem;
                flex-wrap: nowrap;
            }

            .today-status {
                font-size: 0.75rem;
                min-width: 0;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .today-actions .libur-note {
                display: none;
            }

            .today-actions .head-link {
                font-size: 0.75rem;
            }

            .report-stat-cell {
                padding: 0.65rem 0.45rem;
                text-align: center;
            }

            .report-stat-cell .stat-label {
                font-size: 0.6875rem;
                margin-bottom: 0.15rem;
            }

            .report-stat-cell .stat-value {
                font-size: 1.25rem;
            }

            .report-stat-cell .stat-diff {
                display: none;
            }

            .dash-table-wrap {
                padding: 0 0.875rem 0.25rem;
            }
        }

        @media (max-width: 640px) {
            .desktop-report-table {
                display: none;
            }

            .mobile-report-list {
                display: block;
            }

            .m-report-item {
                padding: 0.75rem 0.875rem;
                border-bottom: 1px solid #eff1f2;
            }

            .m-report-item:last-child {
                border-bottom: none;
            }

            .m-report-top {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 0.5rem;
                margin-bottom: 0.25rem;
            }

            .m-report-date {
                font-size: 0.75rem;
                color: #595d60;
                font-variant-numeric: tabular-nums;
            }

            .m-report-subject {
                font-size: 0.875rem;
                font-weight: 600;
                color: #131416;
                margin-bottom: 0.1rem;
            }

            .m-report-topic {
                font-size: 0.8rem;
                color: #595d60;
                margin-bottom: 0.5rem;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .m-report-bottom {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 0.5rem;
            }

            .m-report-stages {
                display: flex;
                gap: 0.25rem;
                flex-wrap: wrap;
            }

            .month-label {
                min-width: 86px;
                font-size: 0.75rem;
            }

            .month-arrow {
                width: 26px;
                height: 26px;
            }

            .rekap-head-controls {
                width: 100%;
                justify-content: space-between !important;
            }
        }
    </style>
</head>

<body class="dashboard-page">
    <div class="dashboard-layout">
        <?php include '../layout/user_sidebar.php'; ?>
        <main class="main-content">
            <header class="dash-header">
                <div class="dash-header-left">
                    <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle Sidebar">
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>
                    <div class="dash-header-titles">
                        <h1>Ringkasan Aktivitas</h1>
                        <p><?= htmlspecialchars($_SESSION['full_name']) ?></p>
                    </div>
                </div>
                <div class="dash-header-actions">
                    <a href="absensi.php" class="dash-btn dash-btn-outline">
                        <i class="fas fa-location-dot" aria-hidden="true"></i>
                        <span>Absen</span>
                    </a>
                    <a href="laporan_baru.php?tab=tab1" class="dash-btn dash-btn-primary">
                        <i class="fas fa-plus" aria-hidden="true"></i>
                        <span>Buat Laporan</span>
                    </a>
                </div>
            </header>

            <!-- Section 1: Rekap Absensi Bulanan Guru -->
            <section class="dash-section" aria-label="Rekap absensi bulanan">
                <div class="dash-section-head">
                    <h2 class="dash-section-title">Rekap absen bulanan</h2>
                    <div class="rekap-head-controls" style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: nowrap;">
                        <div class="dash-month-nav">
                            <a href="?bulan=<?= urlencode($prev_month) ?>" class="month-arrow" aria-label="Bulan sebelumnya">
                                <i class="fas fa-chevron-left" aria-hidden="true"></i>
                            </a>
                            <span class="month-label"><?= htmlspecialchars($month_label) ?></span>
                            <a href="?bulan=<?= urlencode($next_month) ?>" class="month-arrow<?= $is_current_month ? ' is-disabled' : '' ?>" aria-label="Bulan berikutnya">
                                <i class="fas fa-chevron-right" aria-hidden="true"></i>
                            </a>
                        </div>
                        <a href="absensi.php" class="head-link">Riwayat</a>
                    </div>
                </div>

                <div class="rekap-grid">
                    <div class="rekap-cell">
                        <div class="stat-label">Hadir</div>
                        <div class="stat-value"><?= $rekap_hadir ?><span class="stat-unit">hari</span></div>
                        <div class="stat-diff"><?= $rekap_tepat_waktu ?> tepat waktu</div>
                    </div>
                    <div class="rekap-cell">
                        <div class="stat-label"><span class="label-full">Terlambat</span><span class="label-short">Telat</span></div>
                        <div class="stat-value<?= $rekap_terlambat > 0 ? ' is-warn' : '' ?>"><?= $rekap_terlambat ?><span class="stat-unit">hari</span></div>
                        <div class="stat-diff"><?= $rekap_hadir > 0 ? round(($rekap_terlambat / $rekap_hadir) * 100) . '% dari hadir' : 'Belum ada data' ?></div>
                    </div>
                    <div class="rekap-cell">
                        <div class="stat-label">Izin</div>
                        <div class="stat-value"><?= $rekap_izin ?><span class="stat-unit">hari</span></div>
                        <div class="stat-diff">Pengajuan izin</div>
                    </div>
                    <div class="rekap-cell">
                        <div class="stat-label"><span class="label-full">Dinas luar</span><span class="label-short">DL</span></div>
                        <div class="stat-value"><?= $rekap_dl ?><span class="stat-unit">hari</span></div>
                        <div class="stat-diff">Tugas luar sekolah</div>
                    </div>
                </div>

                <div class="today-strip">
                    <div class="today-status <?= htmlspecialchars($today_badge_class) ?>">
                        <span class="today-dot" aria-hidden="true"></span>
                        <span><?= htmlspecialchars($today_status_text) ?></span>
                    </div>
                    <div class="today-actions">
                        <?php if ($rekap_libur > 0): ?>
                            <span class="libur-note"><?= $rekap_libur ?> hari libur</span>
                        <?php endif; ?>
                        <a href="absensi.php" class="head-link">Buka absensi <i class="fas fa-arrow-right" style="font-size: 0.7rem; margin-left: 2px;" aria-hidden="true"></i></a>
                    </div>
                </div>
            </section>

            <!-- Section 2: Ringkasan Laporan -->
            <section class="dash-section" aria-label="Ringkasan laporan mengajar">
                <div class="dash-section-head">
                    <h2 class="dash-section-title">Ringkasan laporan</h2>
                    <a href="riwayat.php" class="head-link">Lihat semua</a>
                </div>
                <div class="report-stats-grid">
                    <div class="report-stat-cell">
                        <div class="stat-label">Total</div>
                        <div class="stat-value"><?= number_format($total_reports, 0, ',', '.') ?></div>
                        <div class="stat-diff">Seluruh laporan terkirim</div>
                    </div>
                    <div class="report-stat-cell">
                        <div class="stat-label">Disetujui</div>
                        <div class="stat-value"><?= number_format($approved_reports, 0, ',', '.') ?></div>
                        <div class="stat-diff">
                            <?= $total_reports > 0 ? round(($approved_reports / $total_reports) * 100) . '% dari total' : 'Belum ada data' ?>
                        </div>
                    </div>
                    <div class="report-stat-cell">
                        <div class="stat-label">Menunggu</div>
                        <div class="stat-value"><?= number_format($pending_reports, 0, ',', '.') ?></div>
                        <div class="stat-diff">
                            <?= $total_reports > 0 ? round(($pending_reports / $total_reports) * 100) . '% dari total' : 'Belum ada data' ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Section 3: Laporan Terakhir (Table on desktop, clean stacked cards on phone) -->
            <section class="dash-section" aria-label="Laporan terakhir">
                <div class="dash-section-head">
                    <h2 class="dash-section-title">Laporan terakhir</h2>
                    <a href="riwayat.php" class="head-link">Lihat semua</a>
                </div>

                <?php if (count($recent_reports) === 0): ?>
                    <div style="text-align: center; color: #595d60; padding: 2rem 1rem;">
                        <div style="font-weight: 600; color: #131416; margin-bottom: 0.25rem;">Belum ada laporan</div>
                        <div style="font-size: 0.8125rem; margin-bottom: 0.875rem;">Mulai buat laporan harian pertama Anda.</div>
                        <a href="laporan_baru.php?tab=tab1" class="dash-btn dash-btn-primary">Buat Laporan</a>
                    </div>
                <?php else: ?>
                    <?php
                    $processed_reports = [];
                    foreach ($recent_reports as $rpt) {
                        $h1 = !empty($rpt['plan_topic']) || !empty($rpt['plan_learning_objective']) || !empty($rpt['plan_method_type']) || !empty($rpt['module_file']);
                        $h2 = !empty($rpt['material_taught']) || !empty($rpt['attendance']) || !empty($rpt['achievement']);
                        $h3 = !empty($rpt['reflection']) || !empty($rpt['improvement_notes']) || !empty($rpt['evaluation_file']);
                        $h4 = !empty($rpt['plan_material']) || !empty($rpt['plan_media']) || !empty($rpt['plan_goal']);
                        $stages = [];
                        if ($h1) $stages[] = ['label' => 'Rencana', 'class' => 'badge-revision'];
                        if ($h2) $stages[] = ['label' => 'KBM', 'class' => 'badge-approved'];
                        if ($h3) $stages[] = ['label' => 'Evaluasi', 'class' => 'badge-pending'];
                        if ($h4) $stages[] = ['label' => 'Besok', 'class' => 'badge-empty'];
                        $next_tab = !$h1 ? 'tab1' : (!$h2 ? 'tab2' : (!$h3 ? 'tab3' : (!$h4 ? 'tab4' : '')));
                        $raw_status = strtolower((string) ($rpt['status'] ?? 'pending'));
                        $materi_raw = trim(($rpt['material_taught'] ?? '') ?: ($rpt['plan_topic'] ?? ''));
                        $processed_reports[] = [
                            'id' => (int) $rpt['id'],
                            'date' => date('d M Y', strtotime(($rpt['plan_date'] ?? '') ?: $rpt['report_date'])),
                            'time' => (string) ($rpt['plan_time'] ?? ''),
                            'subject' => ($rpt['plan_subject'] ?? '') ?: (($rpt['subject'] ?? '') ?: '-'),
                            'materi' => $materi_raw !== '' ? mb_strimwidth($materi_raw, 0, 52, '…', 'UTF-8') : '-',
                            'stages' => $stages,
                            'next_tab' => $next_tab,
                            'raw_status' => $raw_status,
                            'status_text' => $status_label_map[$raw_status] ?? ucfirst($raw_status),
                        ];
                    }
                    ?>

                    <!-- Desktop Table -->
                    <div class="desktop-report-table dash-table-wrap">
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Mata pelajaran</th>
                                        <th>Materi</th>
                                        <th>Tahap</th>
                                        <th>Status</th>
                                        <th style="text-align: right;">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($processed_reports as $row): ?>
                                        <tr>
                                            <td style="font-variant-numeric: tabular-nums; white-space: nowrap;">
                                                <div><?= htmlspecialchars($row['date']) ?></div>
                                                <?php if ($row['time'] !== ''): ?>
                                                    <div style="font-size: 0.75rem; color: #595d60;"><?= htmlspecialchars($row['time']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars($row['subject']) ?></td>
                                            <td><?= htmlspecialchars($row['materi']) ?></td>
                                            <td>
                                                <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                                                    <?php foreach ($row['stages'] as $stage): ?>
                                                        <span class="badge <?= $stage['class'] ?>"><?= $stage['label'] ?></span>
                                                    <?php endforeach; ?>
                                                    <?php if (empty($row['stages'])): ?>
                                                        <span style="color: #595d60; font-size: 0.8rem;">-</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge badge-<?= htmlspecialchars($row['raw_status']) ?>">
                                                    <?= htmlspecialchars($row['status_text']) ?>
                                                </span>
                                            </td>
                                            <td style="text-align: right;">
                                                <div class="row-actions-inline">
                                                    <?php if ($row['next_tab'] !== ''): ?>
                                                        <a href="laporan_baru.php?id=<?= $row['id'] ?>&tab=<?= $row['next_tab'] ?>" class="link-lanjut">Lanjutkan</a>
                                                    <?php endif; ?>
                                                    <a href="laporan_detail.php?id=<?= $row['id'] ?>" class="btn-lihat-link">Lihat</a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Mobile Card List (zero horizontal overflow) -->
                    <div class="mobile-report-list">
                        <?php foreach ($processed_reports as $row): ?>
                            <div class="m-report-item">
                                <div class="m-report-top">
                                    <span class="m-report-date">
                                        <?= htmlspecialchars($row['date']) ?><?= $row['time'] !== '' ? ' · ' . htmlspecialchars($row['time']) : '' ?>
                                    </span>
                                    <span class="badge badge-<?= htmlspecialchars($row['raw_status']) ?>">
                                        <?= htmlspecialchars($row['status_text']) ?>
                                    </span>
                                </div>
                                <div class="m-report-subject"><?= htmlspecialchars($row['subject']) ?></div>
                                <div class="m-report-topic"><?= htmlspecialchars($row['materi']) ?></div>
                                <div class="m-report-bottom">
                                    <div class="m-report-stages">
                                        <?php foreach ($row['stages'] as $stage): ?>
                                            <span class="badge <?= $stage['class'] ?>"><?= $stage['label'] ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="row-actions-inline">
                                        <?php if ($row['next_tab'] !== ''): ?>
                                            <a href="laporan_baru.php?id=<?= $row['id'] ?>&tab=<?= $row['next_tab'] ?>" class="link-lanjut">Lanjutkan</a>
                                        <?php endif; ?>
                                        <a href="laporan_detail.php?id=<?= $row['id'] ?>" class="btn-lihat-link">Lihat</a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <script>
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        const dashboardLayout = document.querySelector('.dashboard-layout');

        function syncSidebarToggleIcon() {
            if (!sidebarToggle || !dashboardLayout) return;
            const isMobile = window.innerWidth <= 768;
            const isCollapsed = dashboardLayout.classList.contains('sidebar-collapsed');
            // Mobile: X only when drawer is OPEN; Desktop: keep hamburger clean
            sidebarToggle.classList.toggle('active', isMobile ? !isCollapsed : false);
        }

        if (window.innerWidth <= 768) {
            dashboardLayout.classList.add('sidebar-collapsed');
        } else if (localStorage.getItem('sidebarCollapsed') === 'true') {
            dashboardLayout.classList.add('sidebar-collapsed');
        }
        syncSidebarToggleIcon();

        sidebarToggle.addEventListener('click', function () {
            dashboardLayout.classList.toggle('sidebar-collapsed');
            if (window.innerWidth > 768) {
                localStorage.setItem('sidebarCollapsed', dashboardLayout.classList.contains('sidebar-collapsed'));
            }
            syncSidebarToggleIcon();
        });

        document.addEventListener('click', function (event) {
            if (window.innerWidth <= 768) {
                if (!sidebar.contains(event.target) && !sidebarToggle.contains(event.target)) {
                    if (!dashboardLayout.classList.contains('sidebar-collapsed')) {
                        dashboardLayout.classList.add('sidebar-collapsed');
                        syncSidebarToggleIcon();
                    }
                }
            }
        });

        window.addEventListener('resize', syncSidebarToggleIcon);

        setInterval(() => {
            const clockEl = document.getElementById('digital-clock');
            if (clockEl) clockEl.innerText = new Date().toLocaleTimeString('id-ID');
        }, 1000);
    </script>
</body>

</html>
<?php ob_end_flush(); ?>
