<?php
ob_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . login_url());
    exit;
}

// 1. Data Statistik Laporan & Guru
$total_reports = $db->query("SELECT COUNT(*) FROM reports")->fetchColumn() ?: 0;
$pending_reports = $db->query("SELECT COUNT(*) FROM reports WHERE status = 'pending'")->fetchColumn() ?: 0;
$active_teachers = $db->query("SELECT COUNT(*) FROM users WHERE role = 'guru'")->fetchColumn() ?: 0;

// Presensi Guru Hari Ini
$today_date = date('Y-m-d');
$today_attendance = 0;
try {
    $today_attendance = $db->query("SELECT COUNT(DISTINCT user_id) FROM attendance WHERE date = '$today_date'")->fetchColumn() ?: 0;
} catch (Exception $e) {}

// Statistik Siswa & Kelas
$total_students = 0;
$total_classes = 0;
try {
    $total_students = $db->query("SELECT COUNT(*) FROM students")->fetchColumn() ?: 0;
} catch (Exception $e) {}
try {
    $total_classes = $db->query("SELECT COUNT(*) FROM classes")->fetchColumn() ?: 0;
} catch (Exception $e) {}

// 2. Data Pengaturan & Sekolah (Tenant Settings)
$settings = [];
try {
    $s_stmt = $db->query("SELECT * FROM settings LIMIT 1");
    $settings = $s_stmt ? $s_stmt->fetch(PDO::FETCH_ASSOC) : [];
} catch (Exception $e) {}

// Ambil Profil Sekolah dari SaaS Master (superadmin.db)
$school_code = $_SESSION['school_id'] ?? '';
$school_info = [
    'name' => $settings['school_name'] ?? 'Sekolah',
    'level' => 'SD',
    'npsn' => '-',
    'address' => '-',
    'phone' => '-',
    'email' => '-'
];

if ($school_code && $school_code !== 'default') {
    try {
        $saas_db_path = __DIR__ . '/../../saas_data/superadmin.db';
        if (file_exists($saas_db_path)) {
            $saas_pdo = new PDO('sqlite:' . $saas_db_path);
            $saas_pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $s_query = $saas_pdo->prepare("SELECT * FROM schools WHERE school_code = ?");
            $s_query->execute([$school_code]);
            $s_res = $s_query->fetch(PDO::FETCH_ASSOC);
            if ($s_res) {
                $school_info['name'] = $s_res['school_name'] ?: $school_info['name'];
                $school_info['level'] = $s_res['school_level'] ?: $school_info['level'];
                $school_info['npsn'] = $s_res['school_npsn'] ?: $school_info['npsn'];
                $school_info['address'] = $s_res['school_address'] ?: $school_info['address'];
                $school_info['phone'] = $s_res['school_phone'] ?: $school_info['phone'];
                $school_info['email'] = $s_res['school_email'] ?: $school_info['email'];
            }
        }
    } catch (Exception $e) {}
}

// 3. Resolusi Logo Sekolah (Kustom Tenant -> Fallback Tut Wuri Handayani)
$school_logo_url = '';
$custom_logo = trim($settings['school_logo'] ?? '');
if (!empty($custom_logo)) {
    $clean_logo = str_starts_with($custom_logo, '../') ? substr($custom_logo, 3) : $custom_logo;
    if (file_exists(__DIR__ . '/../' . $clean_logo)) {
        $school_logo_url = '../' . $clean_logo;
    } elseif (file_exists(__DIR__ . '/../../' . $clean_logo)) {
        $school_logo_url = '../../' . $clean_logo;
    } elseif (file_exists(__DIR__ . '/../uploads/' . basename($clean_logo))) {
        $school_logo_url = '../uploads/' . basename($clean_logo);
    }
}

// Fallback jika logo kustom kosong / file fisik belum ada di disk
if (empty($school_logo_url)) {
    $tutwuri_candidates = [
        '../../assets/images/tutwuri_handayani.png' => __DIR__ . '/../../assets/images/tutwuri_handayani.png',
        '../uploads/6a2522c03eee1_Logo-Tut-Wuri-Handayani-PNG-Warna.png' => __DIR__ . '/../uploads/6a2522c03eee1_Logo-Tut-Wuri-Handayani-PNG-Warna.png',
        '../uploads/6a2522b8dac23_Logo-Tut-Wuri-Handayani-PNG-Warna.png' => __DIR__ . '/../uploads/6a2522b8dac23_Logo-Tut-Wuri-Handayani-PNG-Warna.png'
    ];
    foreach ($tutwuri_candidates as $url => $path) {
        if (file_exists($path)) {
            $school_logo_url = $url;
            break;
        }
    }
}

// Parameter Operasional Presensi
$waktu_masuk = $settings['waktu_masuk'] ?? '07:00:00';
$waktu_pulang = $settings['waktu_pulang'] ?? '14:00:00';
$radius_presensi = $settings['radius'] ?? 100;
$wajib_foto_mode = !empty($settings['wajib_foto']) ? 'Wajib Foto' : 'Foto Opsional';

// Format Hari & Tanggal Bahasa Indonesia
$hari_map = [
    'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
    'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'
];
$bulan_map = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
    7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];
$hari_ini_teks = ($hari_map[date('l')] ?? date('l')) . ', ' . date('d') . ' ' . ($bulan_map[(int)date('m')] ?? date('F')) . ' ' . date('Y');

// 4. Laporan Menunggu Persetujuan (Pending Reports)
$sql = "SELECT r.*, COALESCE(u.full_name, 'Guru Terhapus (ID #' || r.user_id || ')') as teacher_name 
        FROM reports r 
        LEFT JOIN users u ON r.user_id = u.id 
        WHERE r.status = 'pending' 
        ORDER BY r.report_date ASC";
$pending_list = $db->query($sql)->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <title>Dashboard Admin - <?= htmlspecialchars($school_info['name']) ?></title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --radius-md: 0.375rem; /* 6px Tailwind md */
        }

        /* ── Unified Radius-MD Everywhere ── */
        .card,
        .stat-card,
        .dashboard-aside,
        .chip-btn,
        .badge,
        .btn-review,
        .school-logo-frame,
        .ecosystem-box,
        .date-pill,
        .btn-aside,
        .op-item {
            border-radius: var(--radius-md) !important;
        }

        /* ── Header Styling (Anti-Slop) ── */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            width: 100%;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-width: 0;
        }

        .header-title h1 {
            font-size: 1.35rem;
            font-weight: 700;
            color: var(--text-main);
            margin: 0;
            line-height: 1.25;
            letter-spacing: -0.01em;
        }

        .header-title p {
            font-size: 0.8125rem;
            color: var(--text-muted);
            margin: 0.2rem 0 0 0;
        }

        .date-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 0.875rem;
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--text-muted);
            font-size: 0.8125rem;
            font-weight: 600;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
            white-space: nowrap;
        }

        /* ── Main Grid Layout (Left Panel + Main Area) ── */
        .dashboard-main-grid {
            display: grid;
            grid-template-columns: 320px minmax(0, 1fr);
            gap: 1.5rem;
            align-items: start;
        }

        /* ── Left Panel (School Profile & Operational Aside) ── */
        .dashboard-aside {
            background: var(--surface);
            border: 1px solid var(--border);
            padding: 1.5rem;
            box-shadow: var(--shadow-sm);
            display: flex;
            flex-direction: column;
            gap: 1.25rem;
        }

        .school-profile-header {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .school-logo-frame {
            width: 92px;
            height: 92px;
            background: #ffffff;
            border: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 8px;
            margin-bottom: 1rem;
            box-shadow: 0 4px 12px -2px rgba(15, 23, 42, 0.06);
        }

        .school-logo-frame img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }

        .school-title {
            font-size: 1.125rem;
            font-weight: 700;
            color: var(--text-main);
            margin: 0 0 0.4rem 0;
            line-height: 1.3;
        }

        .school-tags {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            flex-wrap: wrap;
            margin-bottom: 0.5rem;
        }

        .tag-pill {
            display: inline-flex;
            align-items: center;
            padding: 0.2rem 0.6rem;
            font-size: 0.7rem;
            font-weight: 700;
            border-radius: var(--radius-md);
            text-transform: uppercase;
            letter-spacing: 0.025em;
        }

        .tag-blue {
            background: #eff5ff;
            border: 1px solid #b8d4ff;
            color: #2e5192;
        }

        .tag-green {
            background: #e6f7f0;
            border: 1px solid #a7e0ce;
            color: #0d8b68;
        }

        .school-address {
            font-size: 0.775rem;
            color: var(--text-muted);
            line-height: 1.45;
            margin: 0;
        }

        .aside-divider {
            height: 1px;
            background: var(--border);
            width: 100%;
            margin: 0;
        }

        .aside-section-title {
            font-size: 0.7rem;
            font-weight: 700;
            color: var(--text-muted);
            letter-spacing: 0.05em;
            text-transform: uppercase;
            margin: 0 0 0.6rem 0;
        }

        .op-list {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .op-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.6rem 0.75rem;
            background: #f8fafc;
            border: 1px solid var(--border);
            font-size: 0.78rem;
        }

        .op-label {
            color: var(--text-muted);
            font-weight: 500;
        }

        .op-value {
            color: var(--text-main);
            font-weight: 600;
            text-align: right;
        }

        /* Ecosystem Box */
        .ecosystem-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 0.5rem;
            text-align: center;
        }

        .ecosystem-box {
            padding: 0.75rem 0.4rem;
            background: #f8fafc;
            border: 1px solid var(--border);
        }

        .eco-num {
            font-size: 1.25rem;
            font-weight: 800;
            color: var(--text-main);
            line-height: 1.2;
        }

        .eco-name {
            font-size: 0.6875rem;
            color: var(--text-muted);
            font-weight: 600;
            margin-top: 0.15rem;
        }

        .btn-aside {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            width: 100%;
            padding: 0.65rem 1rem;
            background: #ffffff;
            border: 1px solid var(--border);
            color: var(--text-main);
            font-size: 0.8125rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s ease;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
        }

        .btn-aside:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: var(--primary);
        }

        /* ── Right Content Area ── */
        .dashboard-content-area {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
            min-width: 0;
        }

        /* ── KPI Stat Cards ── */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1rem;
            margin: 0;
        }

        .stat-card {
            background: var(--surface);
            padding: 1.25rem 1.1rem;
            border: 1px solid var(--border);
            box-shadow: var(--shadow-sm);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 104px;
        }

        .stat-label {
            font-size: 0.78rem;
            font-weight: 600;
            color: var(--text-muted);
            margin-bottom: 0.35rem;
        }

        .stat-value {
            font-size: 1.875rem;
            font-weight: 800;
            color: var(--text-main);
            line-height: 1.1;
            letter-spacing: -0.02em;
        }

        .stat-diff {
            font-size: 0.7rem;
            font-weight: 600;
            color: var(--text-muted);
            margin-top: 0.4rem;
        }

        /* ── Quick Actions ── */
        .quick-actions {
            display: flex;
            gap: 0.625rem;
            flex-wrap: wrap;
            margin: 0;
        }

        .chip-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.55rem 1rem;
            font-size: 0.8125rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .chip-btn:hover {
            transform: translateY(-1px);
            filter: brightness(0.97);
        }

        .chip-btn-primary {
            background-color: #131416;
            border: 1px solid #131416;
            color: #ffffff;
        }

        .chip-btn-neutral {
            background-color: #ffffff;
            border: 1px solid #cdced1;
            color: #131416;
        }

        .chip-btn-blue {
            background-color: #131416;
            border: 1px solid #131416;
            color: #ffffff;
        }

        .chip-btn svg {
            width: 1rem;
            height: 1rem;
        }

        /* ── Table Card & Data Grid Craft ── */
        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            box-shadow: var(--shadow-sm);
            padding: 1.25rem 1.5rem;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .section-header h3 {
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--text-main);
            margin: 0;
        }

        .table-container {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.8125rem;
        }

        table th {
            background: #f8fafc;
            color: var(--text-muted);
            font-weight: 700;
            font-size: 0.75rem;
            letter-spacing: 0.025em;
            text-transform: uppercase;
            padding: 0.75rem 0.85rem;
            border-bottom: 1px solid var(--border);
            text-align: left;
        }

        table td {
            padding: 0.85rem;
            border-bottom: 1px solid var(--border);
            color: var(--text-main);
            vertical-align: middle;
        }

        table tbody tr:last-child td {
            border-bottom: none;
        }

        .badge-container {
            display: flex;
            flex-wrap: wrap;
            gap: 0.35rem;
        }

        .badge {
            display: inline-block;
            padding: 0.25rem 0.6rem;
            font-size: 0.7rem;
            font-weight: 600;
            white-space: nowrap;
            line-height: 1.2;
        }

        .badge-rencana-hari-ini { background-color: #eff5ff; border: 1px solid #b8d4ff; color: #2e5192; }
        .badge-hari-ini { background-color: #e6f7f0; border: 1px solid #a7e0ce; color: #0d8b68; }
        .badge-evaluasi { background-color: #fff2ea; border: 1px solid #ffceb3; color: #d6551b; }
        .badge-rencana-besok { background-color: #f6f0ff; border: 1px solid #dfc6ff; color: #7339d1; }
        .badge-empty { background-color: #f3f4f6; border: 1px solid #e5e7eb; color: #6b7280; }

        .btn-review {
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            padding: 0.35rem 0.85rem !important;
            font-weight: 600 !important;
            font-size: 0.75rem !important;
            line-height: 1.2;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .btn-review:hover {
            transform: translateY(-1px);
            filter: brightness(0.97);
        }

        /* ── Responsive Adaptations ── */
        @media (max-width: 1100px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 1024px) {
            .dashboard-main-grid {
                grid-template-columns: minmax(0, 1fr);
            }
            .dashboard-aside {
                order: 1;
            }
            .dashboard-content-area {
                order: 2;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 1rem !important;
            }

            .quick-actions {
                display: grid !important;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 0.5rem;
            }

            .quick-actions .chip-btn {
                width: 100%;
                justify-content: center;
                text-align: center;
            }

            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.75rem;
                margin-bottom: 1rem;
            }

            .header-left {
                width: 100%;
                justify-content: flex-start;
            }

            .header-title h1 {
                font-size: 1.1rem;
            }

            .date-pill {
                width: 100%;
                justify-content: center;
            }

            body .dashboard-content-area .stats-grid {
                display: grid !important;
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                gap: 0.625rem !important;
                margin-bottom: 0 !important;
            }

            body .dashboard-content-area .stat-card {
                padding: 0.75rem !important;
                min-height: 92px;
                text-align: left !important;
            }

            body .dashboard-content-area .stat-label {
                font-size: 0.75rem !important;
                margin-bottom: 0.25rem;
                line-height: 1.25;
            }

            body .dashboard-content-area .stat-value {
                font-size: 1.5rem !important;
                line-height: 1.15;
                margin: 0.15rem 0;
            }

            body .dashboard-content-area .stat-diff {
                font-size: 0.6875rem !important;
                line-height: 1.25;
                margin-top: 0.2rem;
            }

            .dashboard-aside,
            .dashboard-content-area {
                gap: 1rem;
            }

            table {
                min-width: 580px;
            }
        }
    </style>
</head>

<body>
    <div class="dashboard-layout">
        <?php include '../layout/admin_sidebar.php'; ?>
        <main class="main-content">
            <!-- Top Header -->
            <header class="header">
                <div class="header-left">
                    <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle Sidebar">
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>
                    <div class="header-title">
                        <h1>Dashboard Kepala Sekolah</h1>
                        <p>Ringkasan aktivitas dan administrasi harian sekolah</p>
                    </div>
                </div>
                <div class="date-pill">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5zM1 4v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4H1z" />
                    </svg>
                    <span><?= htmlspecialchars($hari_ini_teks) ?></span>
                </div>
            </header>

            <!-- Main Split Grid: Left Panel + Content Area -->
            <div class="dashboard-main-grid">
                <!-- PANEL KIRI: Identitas & Operasional Sekolah -->
                <aside class="dashboard-aside">
                    <div class="school-profile-header">
                        <div class="school-logo-frame">
                            <?php if ($school_logo_url): ?>
                                <img src="<?= htmlspecialchars($school_logo_url) ?>" alt="Logo <?= htmlspecialchars($school_info['name']) ?>">
                            <?php else: ?>
                                <svg xmlns="http://www.w3.org/2000/svg" width="42" height="42" fill="#cbd5e1" viewBox="0 0 16 16">
                                    <path d="M8.277.084a.5.5 0 0 0-.554 0l-7.5 5A.5.5 0 0 0 .5 6H2v.5a.5.5 0 0 0 .5.5H3v5h-.5a.5.5 0 0 0 0 1h10a.5.5 0 0 0 0-1H12V7h.5a.5.5 0 0 0 .5-.5V6h1.5a.5.5 0 0 0 .277-.916zM12 7v5H9V7zM8 7v5H5V7zM4 7v5H3V7zm5-1H7V5h2zm1 0V5.5a.5.5 0 0 0-.5-.5h-3a.5.5 0 0 0-.5.5V6H3.376l4.624-3.082L12.624 6z"/>
                                </svg>
                            <?php endif; ?>
                        </div>
                        <h2 class="school-title"><?= htmlspecialchars($school_info['name']) ?></h2>
                        <div class="school-tags">
                            <span class="tag-pill tag-blue"><?= htmlspecialchars(strtoupper($school_info['level'])) ?></span>
                            <span class="tag-pill tag-green">NPSN: <?= htmlspecialchars($school_info['npsn']) ?></span>
                        </div>
                        <p class="school-address"><?= htmlspecialchars($school_info['address']) ?></p>
                    </div>

                    <div class="aside-divider"></div>

                    <!-- Informasi Operasional Presensi -->
                    <div>
                        <div class="aside-section-title">Operasional Sekolah</div>
                        <div class="op-list">
                            <div class="op-item">
                                <span class="op-label">Jam Presensi</span>
                                <span class="op-value"><?= substr($waktu_masuk, 0, 5) ?> - <?= substr($waktu_pulang, 0, 5) ?></span>
                            </div>
                            <div class="op-item">
                                <span class="op-label">Radius Lokasi</span>
                                <span class="op-value"><?= htmlspecialchars($radius_presensi) ?> Meter</span>
                            </div>
                            <div class="op-item">
                                <span class="op-label">Verifikasi Foto</span>
                                <span class="op-value"><?= htmlspecialchars($wajib_foto_mode) ?></span>
                            </div>
                            <div class="op-item">
                                <span class="op-label">Kode Tenant</span>
                                <span class="op-value"><?= htmlspecialchars($school_code ?: 'Default') ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="aside-divider"></div>

                    <!-- Statistik Ekosistem Sekolah -->
                    <div>
                        <div class="aside-section-title">Ekosistem Belajar</div>
                        <div class="ecosystem-grid">
                            <div class="ecosystem-box">
                                <div class="eco-num"><?= $active_teachers ?></div>
                                <div class="eco-name">Guru</div>
                            </div>
                            <div class="ecosystem-box">
                                <div class="eco-num"><?= $total_students ?></div>
                                <div class="eco-name">Siswa</div>
                            </div>
                            <div class="ecosystem-box">
                                <div class="eco-num"><?= $total_classes ?></div>
                                <div class="eco-name">Rombel</div>
                            </div>
                        </div>
                    </div>

                    <!-- Tautan Cepat Pengaturan -->
                    <a href="settings_absensi.php" class="btn-aside">
                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M8 4.754a3.246 3.246 0 1 0 0 6.492 3.246 3.246 0 0 0 0-6.492zM5.754 8a2.246 2.246 0 1 1 4.492 0 2.246 2.246 0 0 1-4.492 0z"/>
                            <path d="M9.796 1.343c-.527-1.79-3.065-1.79-3.592 0l-.094.319a.873.873 0 0 1-1.255.52l-.292-.16c-1.64-.892-3.433.902-2.54 2.541l.159.292a.873.873 0 0 1-.52 1.255l-.319.094c-1.79.527-1.79 3.065 0 3.592l.319.094a.873.873 0 0 1 .52 1.255l-.16.292c-.892 1.64.901 3.434 2.541 2.54l.292-.159a.873.873 0 0 1 1.255.52l.094.319c.527 1.79 3.065 1.79 3.592 0l.094-.319a.873.873 0 0 1 1.255-.52l.292.16c1.64.893 3.434-.902 2.54-2.541l-.159-.292a.873.873 0 0 1 .52-1.255l.319-.094c1.79-.527 1.79-3.065 0-3.592l-.319-.094a.873.873 0 0 1-.52-1.255l.16-.292c.893-1.64-.902-3.433-2.541-2.54l-.292.159a.873.873 0 0 1-1.255-.52l-.094-.319z"/>
                        </svg>
                        Pengaturan Sekolah & Presensi
                    </a>
                </aside>

                <!-- PANEL KANAN: Statistik, Aksi Cepat & Laporan -->
                <div class="dashboard-content-area">
                    <!-- KPI Stat Cards -->
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-label">Total Laporan Masuk</div>
                            <div class="stat-value"><?= $total_reports ?></div>
                            <div class="stat-diff">Seluruh aktivitas pembelajaran</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-label">Perlu Review</div>
                            <div class="stat-value" style="color: var(--warning);"><?= $pending_reports ?></div>
                            <div class="stat-diff">Menunggu persetujuan KS</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-label">Presensi Guru Hari Ini</div>
                            <div class="stat-value" style="color: var(--success);"><?= $today_attendance ?></div>
                            <div class="stat-diff">Guru tercatat hadir hari ini</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-label">Guru Aktif</div>
                            <div class="stat-value"><?= $active_teachers ?></div>
                            <div class="stat-diff">Akun pengajar terdaftar</div>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="quick-actions">
                        <a href="admin_absensi.php" class="chip-btn chip-btn-primary">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 16 16">
                                <path d="M10.854 7.146a.5.5 0 0 1 0 .708l-3 3a.5.5 0 0 1-.708 0l-1.5-1.5a.5.5 0 1 1 .708-.708L7.5 9.793l2.646-2.647a.5.5 0 0 1 .708 0z" />
                                <path d="M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5zM1 4v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4H1z" />
                            </svg>
                            Manajemen Absensi
                        </a>
                        <a href="users.php" class="chip-btn chip-btn-neutral">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 16 16">
                                <path d="M7 14s-1 0-1-1 1-4 5-4 5 3 5 4-1 1-1 1H7Zm4-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm-5.784 6A2.238 2.238 0 0 1 5 13c0-1.355.68-2.75 1.936-3.72A6.325 6.325 0 0 0 5 9c-4 0-5 3-5 4s1 1 1 1h4.216ZM4.5 8a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z"/>
                            </svg>
                            Data Guru
                        </a>
                        <a href="laporan.php" class="chip-btn chip-btn-neutral">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 16 16">
                                <path d="M14.5 3a.5.5 0 0 1 .5.5v9a.5.5 0 0 1-.5.5h-13a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h13zm-13-1A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h13a1.5 1.5 0 0 0 1.5-1.5v-9A1.5 1.5 0 0 0 14.5 2h-13z"/>
                                <path d="M3 5.5a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5zM3 8.5a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5zM3 11.5a.5.5 0 0 1 .5-.5h6a.5.5 0 0 1 0 1h-6a.5.5 0 0 1-.5-.5z"/>
                            </svg>
                            Laporan Lengkap
                        </a>
                        <a href="rekap_absensi.php" class="chip-btn chip-btn-neutral">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 16 16">
                                <path d="M4 11a1 1 0 1 1 2 0v1a1 1 0 1 1-2 0v-1zm6-4a1 1 0 1 1 2 0v5a1 1 0 1 1-2 0V7zM7 9a1 1 0 0 1 2 0v3a1 1 0 1 1-2 0V9z"/>
                                <path d="M4 1.5H3a2 2 0 0 0-2 2V14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3.5a2 2 0 0 0-2-2h-1v1h1a1 1 0 0 1 1 1V14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1h1v-1z"/>
                                <path d="M9.5 1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1-.5-.5v-1a.5.5 0 0 1 .5-.5h3zm-3-1A1.5 1.5 0 0 0 5 1.5v1A1.5 1.5 0 0 0 6.5 4h3A1.5 1.5 0 0 0 11 2.5v-1A1.5 1.5 0 0 0 9.5 0h-3z"/>
                            </svg>
                            Rekap Absensi
                        </a>
                    </div>

                    <!-- Pending Reports Table -->
                    <div class="card">
                        <div class="section-header">
                            <h3>Laporan Menunggu Persetujuan</h3>
                            <span class="badge badge-evaluasi" style="font-size: 0.8rem; padding: 0.35rem 0.75rem;"><?= $pending_reports ?> Laporan Pending</span>
                        </div>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Guru</th>
                                        <th>Mata Pelajaran</th>
                                        <th>Ringkasan Materi</th>
                                        <th>Keterangan</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($pending_list) === 0): ?>
                                        <tr>
                                            <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 2rem 1rem;">
                                                Semua laporan pembelajaran telah selesai direview. Kerja bagus!
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($pending_list as $row): ?>
                                            <?php
                                            $keterangan_html = '';
                                            if (!empty($row['plan_learning_objective']) || !empty($row['plan_method_type']) || !empty($row['module_file'])) {
                                                $keterangan_html .= '<span class="badge badge-rencana-hari-ini">Rencana Hari Ini</span>';
                                            }
                                            if (!empty($row['attendance']) || !empty($row['achievement']) || !empty($row['obstacles'])) {
                                                $keterangan_html .= '<span class="badge badge-hari-ini">Hari Ini</span>';
                                            }
                                            if (!empty($row['reflection']) || !empty($row['improvement_notes']) || !empty($row['evaluation_file'])) {
                                                $keterangan_html .= '<span class="badge badge-evaluasi">Evaluasi</span>';
                                            }
                                            if (!empty($row['plan_material']) || !empty($row['plan_goal'])) {
                                                $keterangan_html .= '<span class="badge badge-rencana-besok">Rencana Besok</span>';
                                            }
                                            if (empty($keterangan_html)) {
                                                $keterangan_html = '<span class="badge badge-empty">Kosong</span>';
                                            }
                                            $material = $row['material_taught'] ?? '';
                                            ?>
                                            <tr>
                                                <td><?= date('d M Y', strtotime($row['report_date'])) ?></td>
                                                <td><strong><?= htmlspecialchars($row['teacher_name']) ?></strong></td>
                                                <td><?= htmlspecialchars(($row['subject'] ?? '') ?: ($row['plan_subject'] ?? '-')) ?></td>
                                                <td><?= htmlspecialchars(mb_substr($material ?? '', 0, 40)) ?><?= mb_strlen($material ?? '') > 40 ? '...' : '' ?></td>
                                                <td>
                                                    <div class="badge-container">
                                                        <?= $keterangan_html ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <a href="review_laporan.php?id=<?= $row['id'] ?>" class="chip-btn chip-btn-blue btn-review">Review</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="js/admin_sidebar.js"></script>
</body>

</html>
<?php ob_end_flush(); ?>
