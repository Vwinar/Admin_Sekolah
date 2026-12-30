<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . login_url());
    exit;
}

$id = $_GET['id'] ?? 0;
$stmt = $db->prepare("SELECT r.*, COALESCE(u.full_name, 'Guru Terhapus (ID #' || r.user_id || ')') as teacher_name FROM reports r LEFT JOIN users u ON r.user_id = u.id WHERE r.id = ?");
$stmt->execute([$id]);
$primary_report = $stmt->fetch();

if (!$primary_report) {
    die("Laporan tidak ditemukan.");
}

// Keep report strictly scoped to the selected session ID so multiple subjects on the same day never merge/overwrite each other
$report = $primary_report;
$tab_rows = [
    'view1' => (!empty($report['plan_topic']) || !empty($report['plan_learning_objective']) || !empty($report['plan_method_type']) || !empty($report['module_file'])) ? $report : null,
    'view2' => (!empty($report['material_taught']) || !empty($report['attendance']) || !empty($report['achievement'])) ? $report : null,
    'view3' => (!empty($report['reflection']) || !empty($report['improvement_notes']) || !empty($report['evaluation_file'])) ? $report : null,
    'view4' => (!empty($report['plan_material']) || !empty($report['plan_media']) || !empty($report['plan_goal'])) ? $report : null,
];

// Fetch sibling sessions by the same teacher on the same date strictly for navigation switcher
$stmt_all = $db->prepare("SELECT id, report_date, plan_date, plan_time, plan_subject, subject, plan_class, class_name, next_plan_subject, status FROM reports WHERE user_id = ? AND COALESCE(NULLIF(plan_date, ''), report_date) = ? ORDER BY CAST(REPLACE(COALESCE(NULLIF(plan_time, ''), 'Jam ke-99'), 'Jam ke-', '') AS INTEGER) ASC, id ASC");
$stmt_all->execute([$primary_report['user_id'], ($primary_report['plan_date'] ?? '') ?: $primary_report['report_date']]);
$sibling_reports = $stmt_all->fetchAll();

// Handle decision form submissions per tab
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $target_report_id = $_POST['target_report_id'] ?? 0;
    $status = $_POST['status'];
    $comment = $_POST['admin_comment'];
    $active_tab_view = $_POST['active_tab_view'] ?? 'view1';

    $update = $db->prepare("UPDATE reports SET status = ?, admin_comment = ? WHERE id = ?");
    $update->execute([$status, $comment, $target_report_id]);

    $status_label = ($status === 'approved') ? 'Disetujui' : (($status === 'revision') ? 'Perlu Revisi' : 'Ditolak');
    $_SESSION['toast'] = [
        'type' => ($status === 'approved') ? 'success' : (($status === 'revision') ? 'warning' : 'danger'),
        'message' => 'Keputusan review berhasil disimpan (' . $status_label . ').'
    ];

    header('Location: review_laporan.php?id=' . $id . '&tab=' . $active_tab_view);
    exit;
}

$toast = $_SESSION['toast'] ?? null;
unset($_SESSION['toast']);

// Set active tab selection
$active_tab = $_GET['tab'] ?? '';
if (empty($active_tab)) {
    if ($tab_rows['view2']) {
        $active_tab = 'view2';
    } elseif ($tab_rows['view1']) {
        $active_tab = 'view1';
    } elseif ($tab_rows['view3']) {
        $active_tab = 'view3';
    } elseif ($tab_rows['view4']) {
        $active_tab = 'view4';
    } else {
        $active_tab = 'view2';
    }
}

$fullname = $_SESSION['full_name'] ?? $_SESSION['username'];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <title>Review Laporan - Absen App</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="../assets/style.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: {
                            50: '#f0faf3',
                            100: '#ddf5e3',
                            200: '#beeccb',
                            300: '#90dca8',
                            400: '#5cc47f',
                            500: '#3ba77d',
                            600: '#2b845f',
                            700: '#23694e',
                            800: '#1e5440',
                            900: '#114e17',
                            950: '#07240c',
                        },
                        slate: {
                            50: '#f8fafc',
                            100: '#f1f5f9',
                            200: '#e2e8f0',
                            300: '#cbd5e1',
                            400: '#94a3b8',
                            500: '#64748b',
                            600: '#475569',
                            700: '#334155',
                            800: '#1e293b',
                            900: '#0f172a',
                        }
                    },
                    boxShadow: {
                        'premium': '0 4px 20px -2px rgba(17, 78, 23, 0.08), 0 2px 8px -1px rgba(17, 78, 23, 0.04)',
                        'premium-hover': '0 20px 25px -5px rgba(17, 78, 23, 0.12), 0 10px 10px -5px rgba(17, 78, 23, 0.06)',
                        'glass': '0 8px 32px 0 rgba(31, 38, 135, 0.04)',
                    }
                }
            }
        }
    </script>
    <style>
        :root {
            --font-sans: 'Plus Jakarta Sans', sans-serif;
            --font-display: 'Outfit', sans-serif;
        }

        body {
            font-family: var(--font-sans);
            background-color: #f8fafc;
        }

        .font-display {
            font-family: var(--font-display);
        }

        .glass-card {
            background: #ffffff;
            border: 1px solid #e4e7e9;
        }

        .pdf-modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(19, 20, 22, 0.55);
        }

        .pdf-modal-content {
            background-color: #1e293b;
            margin: 2% auto;
            width: 90%;
            max-width: 950px;
            height: 85vh;
            border-radius: 1.25rem;
            display: flex;
            flex-direction: column;
            border: 1px solid rgba(255, 255, 255, 0.1);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            overflow: hidden;
        }

        .pdf-canvas-container {
            flex: 1;
            overflow: auto;
            padding: 1.5rem;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            background-color: #0f172a;
        }

        canvas {
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.4);
            max-width: 100%;
        }

        /* Adjustments for matching layout class in style.css */
        .dashboard-layout {
            display: flex;
            min-height: 100vh;
        }
        
        .main-content {
            flex: 1;
            padding: 2rem;
            background-color: #f8fafc;
            overflow-y: auto;
        }
    </style>
</head>

<body class="min-h-screen text-slate-800 antialiased selection:bg-brand-500 selection:text-white">
    <!-- Anti-flicker style injection -->
    <script>
        if (localStorage.getItem('sidebarCollapsed') === 'true') {
            document.write('<style>.dashboard-layout { --sidebar-width: 70px; } .sidebar-collapsed .sidebar-profile-info, .sidebar-collapsed .nav-link span { display: none !important; }</style>');
        }
    </script>
    <div class="dashboard-layout">
        <!-- Render Shared Admin Sidebar -->
        <?php include '../layout/admin_sidebar.php'; ?>

        <!-- Main Content Area -->
        <main class="main-content relative">
            <?php if (!empty($toast)): 
                $isSuccess = ($toast['type'] === 'success');
                $isWarning = ($toast['type'] === 'warning');
                $toastBg = $isSuccess ? 'bg-emerald-600' : ($isWarning ? 'bg-amber-600' : 'bg-rose-600');
                $toastIcon = $isSuccess ? 'fa-circle-check' : ($isWarning ? 'fa-triangle-exclamation' : 'fa-circle-xmark');
            ?>
                <!-- Toast Notification Banner -->
                <div id="toastReview" class="toast-notification fixed top-4 left-4 right-4 sm:top-6 sm:left-auto sm:right-6 z-50 flex items-center gap-3 px-4 py-3 text-white shadow-xl shadow-slate-900/15 transition-colors duration-300 transform translate-y-0 opacity-100 <?= $toastBg ?>" style="border-radius: var(--radius-lg, 0.75rem); max-width: 440px;">
                    <i class="fas <?= $toastIcon ?> text-lg"></i>
                    <div class="text-xs font-semibold leading-relaxed flex-1">
                        <?= htmlspecialchars($toast['message']) ?>
                    </div>
                    <button type="button" onclick="dismissToast()" class="text-white/80 hover:text-white text-base leading-none ml-2 focus:outline-none" aria-label="Close">&times;</button>
                </div>
                <script>
                    function dismissToast() {
                        const el = document.getElementById('toastReview');
                        if (el) {
                            el.style.opacity = '0';
                            el.style.transform = 'translateY(-10px)';
                            setTimeout(() => { if (el && el.parentNode) el.parentNode.removeChild(el); }, 300);
                        }
                    }
                    setTimeout(dismissToast, 4000);
                </script>
            <?php endif; ?>
            <!-- Header Title Area -->
            <header class="header no-print" style="margin-bottom: 1.5rem;">
                <div class="header-left" style="display: flex; align-items: center; gap: 0.75rem;">
                    <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle Sidebar">
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>
                    <div class="header-title">
                        <div class="flex items-center gap-3.5">
                            <a href="monitoring.php" class="text-xs text-brand-600 hover:text-brand-700 font-bold flex items-center gap-1.5" style="font-size: 0.813rem; color: #3ba77d;">
                                <i class="fas fa-arrow-left text-[10px]"></i> Kembali ke Monitoring
                            </a>
                        </div>
                        <h1 style="font-size: 1.5rem; font-weight: 700; margin-top: 0.25rem;">Review Laporan Mengajar</h1>
                    </div>
                </div>
            </header>

            <!-- Dashboard Data Grid layout -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mt-4">
                <!-- Left Details Form -->
                <div class="lg:col-span-2 space-y-6">
                    <!-- Teacher profile summary header -->
                    <div class="rounded-lg bg-[#f4f6f8] text-[#131416] p-5 border border-[#e4e7e9]">
                        <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4">
                            <div>
                                <div class="text-xs font-medium text-[#595d60]">Profil guru pelapor</div>
                                <h2 class="text-xl font-semibold text-[#131416] mt-1"><?= htmlspecialchars($report['teacher_name']) ?></h2>
                                <p class="text-xs text-[#595d60] mt-1">
                                    <i class="far fa-calendar-alt mr-1"></i> <?= date('d M Y', strtotime(($report['plan_date'] ?? '') ?: $report['report_date'])) ?>
                                    · <?= htmlspecialchars(($report['plan_subject'] ?? '') ?: (($report['subject'] ?? '') ?: '-')) ?>
                                    <?php $hdrCls = ($report['plan_class'] ?? '') ?: ($report['class_name'] ?? ''); ?>
                                    <?= $hdrCls !== '' ? ' · Kelas ' . htmlspecialchars($hdrCls) : '' ?>
                                    <?= !empty($report['plan_time']) ? ' · ' . htmlspecialchars($report['plan_time']) : '' ?>
                                </p>
                            </div>
                            
                            <!-- Badges of approval status -->
                            <div class="self-start sm:self-auto flex flex-col items-start sm:items-end gap-1.5">
                                <span class="text-xs font-medium text-[#595d60]">Status tiap bagian</span>
                                <div class="flex flex-wrap gap-1.5 mt-1">
                                    <?php foreach (['view1' => 'Rencana', 'view2' => 'KBM', 'view3' => 'Evaluasi', 'view4' => 'Besok'] as $tab_id => $short_name): 
                                        $tab_row = $tab_rows[$tab_id];
                                        if ($tab_row) {
                                            $s = $tab_row['status'];
                                            $badge_class = 'bg-[#ebedee] text-[#353736] border-[#e4e7e9]';
                                            if ($s === 'approved') $badge_class = 'bg-[#dcfae5] text-[#04250e] border-[#bbf7d0]';
                                            if ($s === 'revision') $badge_class = 'bg-[#fffbeb] text-[#92400e] border-[#fde68a]';
                                            if ($s === 'rejected') $badge_class = 'bg-[#ffedea] text-[#831c1e] border-[#fecaca]';
                                            
                                            echo '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium border ' . $badge_class . '">' . $short_name . ': ' . ucfirst($s) . '</span>';
                                        } else {
                                            echo '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium border bg-white text-[#595d60] border-[#e4e7e9]">' . $short_name . ': Kosong</span>';
                                        }
                                    endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <?php if (count($sibling_reports) > 1): ?>
                            <div class="mt-4 pt-3.5 border-t border-[#e4e7e9]">
                                <div class="text-xs font-medium text-[#595d60] mb-2">Sesi lain guru ini pada tanggal yang sama (<?= count($sibling_reports) ?> laporan):</div>
                                <div class="flex flex-wrap gap-1.5">
                                    <?php foreach ($sibling_reports as $sib):
                                        $sibActive = ((int) $sib['id'] === (int) $report['id']);
                                        $sibSubj = ($sib['plan_subject'] ?? '') ?: (($sib['subject'] ?? '') ?: (($sib['next_plan_subject'] ?? '') ? 'Besok: ' . $sib['next_plan_subject'] : 'Tanpa Mapel'));
                                        $sibTime = ($sib['plan_time'] ?? '') ?: 'Sesi';
                                        $sibCls = ($sib['plan_class'] ?? '') ?: ($sib['class_name'] ?? '');
                                    ?>
                                        <a href="review_laporan.php?id=<?= (int) $sib['id'] ?>"
                                           class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-medium border <?= $sibActive ? 'bg-[#e6f1f4] text-[#134e5c] border-[#9dcad6]' : 'bg-white text-[#595d60] border-[#e4e7e9] hover:border-[#1b6c80]' ?>">
                                            <span><?= htmlspecialchars($sibTime) ?> · <?= htmlspecialchars($sibSubj) ?><?= $sibCls !== '' ? ' (' . htmlspecialchars($sibCls) . ')' : '' ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Tabs switcher container -->
                    <div class="glass-card rounded-lg p-5">
                        <!-- Navigation tab buttons -->
                        <div class="flex flex-wrap gap-2 mb-6 border-b border-slate-100 pb-3.5">
                            <?php foreach (['view1', 'view2', 'view3', 'view4'] as $tab_id): 
                                $tab_row = $tab_rows[$tab_id];
                                $tab_icon = '';
                                if ($tab_id === 'view1') $tab_icon = 'fa-scroll';
                                if ($tab_id === 'view2') $tab_icon = 'fa-chalkboard-teacher';
                                if ($tab_id === 'view3') $tab_icon = 'fa-clipboard-check';
                                if ($tab_id === 'view4') $tab_icon = 'fa-forward';
                                
                                $tab_names = [
                                    'view1' => 'Rencana Hari Ini',
                                    'view2' => 'KBM Hari Ini',
                                    'view3' => 'Evaluasi Diri',
                                    'view4' => 'Rencana Besok',
                                ];
                                
                                $status_badge = '';
                                if ($tab_row) {
                                    $s = $tab_row['status'];
                                    if ($s === 'approved') $status_badge = '<span class="ml-2 w-2.5 h-2.5 rounded-full bg-emerald-400" title="Disetujui"></span>';
                                    if ($s === 'revision') $status_badge = '<span class="ml-2 w-2.5 h-2.5 rounded-full bg-amber-400" title="Revisi"></span>';
                                    if ($s === 'rejected') $status_badge = '<span class="ml-2 w-2.5 h-2.5 rounded-full bg-rose-400" title="Ditolak"></span>';
                                    if ($s === 'pending') $status_badge = '<span class="ml-2 w-2.5 h-2.5 rounded-full bg-slate-400 animate-none" title="Pending"></span>';
                                } else {
                                    $status_badge = '<span class="ml-2 w-2.5 h-2.5 rounded-full bg-slate-200" title="Kosong"></span>';
                                }
                                ?>
                                <button type="button" class="tab-btn px-4 py-2.5 text-xs font-bold rounded-xl transition-colors duration-200 flex items-center <?= $active_tab == $tab_id ? 'bg-brand-600 text-white ' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-700' ?>" onclick="openTab(event, '<?= $tab_id ?>')">
                                    <i class="fas <?= $tab_icon ?> mr-1.5"></i> <span><?= $tab_names[$tab_id] ?></span> <?= $status_badge ?>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <!-- Tab contents views -->
                        <!-- View 1: Rencana Hari Ini -->
                        <div id="view1" class="tab-content space-y-4 <?= $active_tab == 'view1' ? 'block' : 'hidden' ?>">
                            <?php if ($tab_rows['view1']): ?>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Mata Pelajaran & Kelas</span>
                                        <p class="font-bold text-slate-700 mt-1"><?= htmlspecialchars($report['plan_subject'] ?? $report['subject']) ?> (<?= htmlspecialchars($report['class_name']) ?>)</p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Jam KBM</span>
                                        <p class="font-bold text-slate-700 mt-1"><?= htmlspecialchars($report['plan_time'] ?: '-') ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100 sm:col-span-2">
                                        <span class="block text-xs text-slate-500 font-medium ">Topik Bahasan KBM</span>
                                        <p class="font-bold text-slate-700 mt-1"><?= htmlspecialchars($report['plan_topic'] ?: '-') ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100 sm:col-span-2">
                                        <span class="block text-xs text-slate-500 font-medium ">Tujuan Pembelajaran</span>
                                        <p class="text-xs text-slate-600 leading-relaxed mt-1.5"><?= nl2br(htmlspecialchars($report['plan_learning_objective'] ?: '-')) ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Metode Pembelajaran</span>
                                        <p class="font-semibold text-slate-700 mt-1"><?= htmlspecialchars($report['plan_method_type'] ?: '-') ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Media Belajar</span>
                                        <p class="font-semibold text-slate-700 mt-1"><?= htmlspecialchars($report['plan_media_used'] ?: '-') ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100 sm:col-span-2">
                                        <span class="block text-xs text-slate-500 font-medium ">Asesmen KBM</span>
                                        <p class="font-semibold text-slate-700 mt-1"><?= htmlspecialchars($report['plan_assessment_used'] ?: '-') ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100 sm:col-span-2">
                                        <span class="block text-xs text-slate-500 font-medium ">Catatan Tambahan Rencana</span>
                                        <p class="text-xs text-slate-600 leading-relaxed mt-1.5"><?= nl2br(htmlspecialchars($report['plan_notes'] ?: '-')) ?></p>
                                    </div>
                                </div>

                                <!-- PDF File attachments preview widget -->
                                <div class="mt-6 pt-4 border-t border-slate-100">
                                    <h4 class="text-xs font-bold text-slate-800  mb-2.5">Berkas Modul Ajar (RPP)</h4>
                                    <?php if ($report['module_file']): 
                                        $curFile = __DIR__ . '/../uploads/' . $report['module_file'];
                                        if (file_exists($curFile)): ?>
                                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 bg-slate-50/70 border border-slate-200/60 rounded-2xl">
                                                <div class="flex items-center gap-3 min-w-0">
                                                    <div class="p-3 bg-red-100 text-red-600 rounded-xl flex items-center justify-center flex-shrink-0">
                                                        <i class="far fa-file-pdf text-xl"></i>
                                                    </div>
                                                    <div class="min-w-0">
                                                        <p class="text-xs font-bold text-slate-700 truncate"><?= htmlspecialchars($report['module_file']) ?></p>
                                                        <span class="text-[10px] text-slate-400 font-semibold ">PDF Document</span>
                                                    </div>
                                                </div>
                                                <div class="grid grid-cols-2 sm:flex items-center gap-2 w-full sm:w-auto flex-shrink-0">
                                                    <button type="button" onclick="previewPDF('<?= htmlspecialchars($report['module_file']) ?>')"
                                                        class="bg-brand-600 hover:bg-brand-700 text-white font-bold text-xs py-2 px-4 rounded-xl text-center transition-colors">
                                                        Pratinjau
                                                    </button>
                                                    <a href="../utils/get_pdf_content.php?file=<?= urlencode($report['module_file']) ?>&download=1"
                                                        class="border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 font-semibold text-xs py-2 px-4 rounded-xl text-center transition-colors">
                                                        Unduh
                                                    </a>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="p-3.5 bg-rose-50 text-rose-700 border border-dashed border-rose-200 rounded-xl text-xs font-semibold flex items-center gap-2">
                                                <i class="fas fa-exclamation-triangle"></i> File PDF tidak ditemukan di server.
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <div class="p-4 bg-slate-50/50 rounded-2xl border border-dashed border-slate-200 text-center text-xs text-slate-400 italic">
                                            Tidak ada berkas RPP yang diunggah.
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-10 bg-slate-50 rounded-2xl border border-dashed border-slate-200">
                                    <i class="fas fa-scroll text-slate-300 text-3xl mb-3"></i>
                                    <p class="text-sm text-slate-500 font-semibold">Belum ada data rencana mengajar hari ini.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- View 2: Laporan Harian (KBM) -->
                        <div id="view2" class="tab-content space-y-4 <?= $active_tab == 'view2' ? 'block' : 'hidden' ?>">
                            <?php if ($tab_rows['view2']): ?>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Mata Pelajaran & Kelas</span>
                                        <p class="font-bold text-slate-700 mt-1"><?= htmlspecialchars($report['subject']) ?> (<?= htmlspecialchars($report['class_name']) ?>)</p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Absensi Siswa (Keterangan Hadir)</span>
                                        <p class="font-semibold text-slate-700 mt-1"><?= htmlspecialchars($report['attendance']) ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100 sm:col-span-2">
                                        <span class="block text-xs text-slate-500 font-medium ">Materi yang Diajarkan</span>
                                        <p class="text-xs text-slate-600 leading-relaxed mt-1.5"><?= nl2br(htmlspecialchars($report['material_taught'])) ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100 sm:col-span-2">
                                        <span class="block text-xs text-slate-500 font-medium ">Target Pencapaian Kurikulum</span>
                                        <p class="text-xs text-slate-600 leading-relaxed mt-1.5"><?= nl2br(htmlspecialchars($report['achievement'] ?: '-')) ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Kendala KBM</span>
                                        <p class="text-xs text-slate-600 leading-relaxed mt-1.5"><?= nl2br(htmlspecialchars($report['obstacles'] ?: '-')) ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Solusi Kendala KBM</span>
                                        <p class="text-xs text-slate-600 leading-relaxed mt-1.5"><?= nl2br(htmlspecialchars($report['solution'] ?: '-')) ?></p>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-10 bg-slate-50 rounded-2xl border border-dashed border-slate-200">
                                    <i class="fas fa-chalkboard-teacher text-slate-300 text-3xl mb-3"></i>
                                    <p class="text-sm text-slate-500 font-semibold">Belum ada data laporan KBM hari ini.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- View 3: Evaluasi Diri -->
                        <div id="view3" class="tab-content space-y-4 <?= $active_tab == 'view3' ? 'block' : 'hidden' ?>">
                            <?php if ($tab_rows['view3']): ?>
                                <div class="grid grid-cols-1 gap-4">
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Refleksi Guru Terhadap KBM</span>
                                        <p class="text-xs text-slate-600 leading-relaxed mt-1.5"><?= nl2br(htmlspecialchars($report['reflection'] ?: '-')) ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Catatan Perbaikan Selanjutnya</span>
                                        <p class="text-xs text-slate-600 leading-relaxed mt-1.5"><?= nl2br(htmlspecialchars($report['improvement_notes'] ?: '-')) ?></p>
                                    </div>
                                </div>

                                <!-- Photo / image attachment widget -->
                                <div class="mt-6 pt-4 border-t border-slate-100">
                                    <h4 class="text-xs font-bold text-slate-800  mb-2.5">Foto Bukti Evaluasi Pembelajaran</h4>
                                    <?php if ($report['evaluation_file']): ?>
                                        <div class="max-w-md overflow-hidden rounded-2xl border border-slate-200/60 bg-slate-50 flex items-center justify-center p-1.5  group">
                                            <img src="../uploads/<?= htmlspecialchars($report['evaluation_file']) ?>" alt="Evaluasi"
                                                class="w-full h-auto object-cover rounded-xl hover:scale-[1.01] transition-transform duration-200" />
                                        </div>
                                    <?php else: ?>
                                        <div class="p-4 bg-slate-50/50 rounded-2xl border border-dashed border-slate-200 text-center text-xs text-slate-400 italic">
                                            Tidak ada berkas bukti evaluasi yang diunggah.
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-10 bg-slate-50 rounded-2xl border border-dashed border-slate-200">
                                    <i class="fas fa-clipboard-check text-slate-300 text-3xl mb-3"></i>
                                    <p class="text-sm text-slate-500 font-semibold">Belum ada data evaluasi diri / bukti pembelajaran.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- View 4: Rencana Besok -->
                        <div id="view4" class="tab-content space-y-4 <?= $active_tab == 'view4' ? 'block' : 'hidden' ?>">
                            <?php if ($tab_rows['view4']): ?>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Target Tanggal Besok</span>
                                        <p class="font-bold text-slate-700 mt-1"><?= date('d M Y', strtotime(($report['next_plan_date'] ?? '') ?: $report['report_date'])) ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Mata Pelajaran &amp; Kelas Besok</span>
                                        <p class="font-bold text-slate-700 mt-1"><?= htmlspecialchars(($report['next_plan_subject'] ?? '') ?: (($report['subject'] ?? '') ?: '-')) ?><?= (($report['next_plan_class'] ?? '') ?: ($report['class_name'] ?? '')) !== '' ? ' (' . htmlspecialchars(($report['next_plan_class'] ?? '') ?: ($report['class_name'] ?? '')) . ')' : '' ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100 sm:col-span-2">
                                        <span class="block text-xs text-slate-500 font-medium ">Materi Yang Akan Datang</span>
                                        <p class="text-xs text-slate-600 leading-relaxed mt-1.5"><?= nl2br(htmlspecialchars(($report['plan_material'] ?? '') ?: '-')) ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Media Pembelajaran Rencana</span>
                                        <p class="font-semibold text-slate-700 mt-1"><?= htmlspecialchars($report['plan_media'] ?: '-') ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="block text-xs text-slate-500 font-medium ">Metode Rencana KBM</span>
                                        <p class="font-semibold text-slate-700 mt-1"><?= htmlspecialchars($report['plan_method'] ?: '-') ?></p>
                                    </div>
                                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-100 sm:col-span-2">
                                        <span class="block text-xs text-slate-500 font-medium ">Target & Tujuan Capaian</span>
                                        <p class="text-xs text-slate-600 leading-relaxed mt-1.5"><?= nl2br(htmlspecialchars($report['plan_goal'] ?: '-')) ?></p>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-10 bg-slate-50 rounded-2xl border border-dashed border-slate-200">
                                    <i class="fas fa-forward text-slate-300 text-3xl mb-3"></i>
                                    <p class="text-sm text-slate-500 font-semibold">Belum ada data rencana pembelajaran besok.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Right Admin Form Action -->
                <div class="space-y-6">
                    <div class="glass-card rounded-lg p-5 space-y-4">
                        <h3 class="text-sm font-bold font-display text-slate-800 border-b border-slate-100 pb-2.5 flex items-center gap-2">
                            <i class="fas fa-stamp text-brand-600"></i> Penilaian & Review Laporan
                        </h3>
                        
                        <?php foreach (['view1', 'view2', 'view3', 'view4'] as $tab_id): 
                            $tab_row = $tab_rows[$tab_id];
                            $tab_names = [
                                'view1' => 'Rencana Hari Ini',
                                'view2' => 'KBM Hari Ini',
                                'view3' => 'Evaluasi Diri',
                                'view4' => 'Rencana Besok',
                            ];
                            ?>
                            <div id="approval-form-<?= $tab_id ?>" class="approval-form-container <?= $active_tab == $tab_id ? 'block' : 'hidden' ?>">
                                <?php if ($tab_row): ?>
                                    <form method="POST" class="space-y-4">
                                        <input type="hidden" name="target_report_id" value="<?= $tab_row['id'] ?>">
                                        <input type="hidden" name="active_tab_view" value="<?= $tab_id ?>">
                                        
                                        <div class="p-2.5 bg-slate-50 border border-slate-100 rounded-xl mb-3 text-[11px] text-slate-500 font-semibold flex items-center gap-1.5">
                                            <i class="fas fa-tag text-brand-600"></i> Menilai bagian: <strong class="text-slate-700"><?= $tab_names[$tab_id] ?></strong>
                                        </div>
                                        
                                        <!-- Select approval status -->
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-500 mb-1.5 ">Status Keputusan</label>
                                            <div class="relative">
                                                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                                                    <i class="fas fa-check-double text-xs"></i>
                                                </span>
                                                <select name="status" class="w-full pl-9 pr-3.5 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 bg-white font-semibold cursor-pointer" required>
                                                    <option value="approved" <?= $tab_row['status'] == 'approved' ? 'selected' : '' ?>>Setujui Laporan</option>
                                                    <option value="revision" <?= $tab_row['status'] == 'revision' ? 'selected' : '' ?>>Minta Revisi</option>
                                                    <option value="rejected" <?= $tab_row['status'] == 'rejected' ? 'selected' : '' ?>>Tolak Laporan</option>
                                                    <option value="pending" <?= $tab_row['status'] == 'pending' ? 'selected' : '' ?>>Tunda Review</option>
                                                </select>
                                            </div>
                                        </div>

                                        <!-- Comment textareas -->
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-500 mb-1.5 ">Komentar / Feedback</label>
                                            <textarea name="admin_comment" class="w-full p-3 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 bg-white font-semibold" rows="4" placeholder="Tulis masukan pembinaan bagi guru pelapor..."><?= htmlspecialchars($tab_row['admin_comment'] ?? '') ?></textarea>
                                        </div>

                                        <!-- Submit action buttons -->
                                        <button type="submit" class="w-full bg-brand-600 hover:bg-brand-700 text-white font-bold text-xs py-2.5 px-4 rounded-xl transition-colors  flex items-center justify-center gap-1.5">
                                            <i class="fas fa-save"></i> Simpan Bagian Ini
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <div class="text-center p-6 bg-slate-50 rounded-2xl border border-dashed border-slate-200">
                                        <i class="fas fa-info-circle text-slate-400 text-lg mb-2"></i>
                                        <p class="text-xs text-slate-500 font-semibold">Guru belum mengumpulkan bagian <?= $tab_names[$tab_id] ?>.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- PDF PREVIEW MODAL -->
    <div id="pdfModal" class="pdf-modal no-print">
        <div class="pdf-modal-content">
            <!-- Header of modal -->
            <div class="flex items-center justify-between p-4 bg-slate-900 border-b border-slate-800 text-white">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-bold "><i class="far fa-file-pdf mr-1 text-red-500"></i> Preview Modul Ajar</span>
                    <span id="page_info" class="text-xs text-slate-500 font-medium bg-slate-800 px-2 py-0.5 rounded-md"></span>
                </div>
                <button type="button" class="text-slate-400 hover:text-white transition text-lg font-bold" onclick="closePdfModal()">&times;</button>
            </div>
            
            <!-- Canvas container for rendering pdf -->
            <div class="pdf-canvas-container">
                <div id="loading" class="text-white text-xs font-bold flex items-center gap-2">
                    <i class="fas fa-spinner animate-spin"></i> Memuat berkas modul ajar...
                </div>
                <div id="pdf-container"></div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="js/admin_sidebar.js"></script>
    <script src="js/admin_review_laporan.js"></script>
</body>

</html>
