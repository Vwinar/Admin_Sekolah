<?php
ob_start();
session_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'guru') {
    header('Location: ' . login_url());
    exit;
}

$success = '';
$error = '';
$activeTab = $_GET['tab'] ?? 'tab1';
if (!in_array($activeTab, ['tab1', 'tab2', 'tab3', 'tab4'], true)) {
    $activeTab = 'tab1';
}
$report_id = isset($_GET['id']) ? (int) $_GET['id'] : null;

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Helper: safely remove uploaded file inside uploads dir
function deleteUploadedFileSafe(string $uploadDir, ?string $filename): void {
    if (empty($filename)) return;
    $realDir = realpath($uploadDir);
    $realFile = realpath($uploadDir . basename($filename));
    if ($realDir && $realFile && str_starts_with($realFile, $realDir . DIRECTORY_SEPARATOR) && is_file($realFile)) {
        @unlink($realFile);
    }
}

// Fetch Master Data
$subjects = $db->query("SELECT * FROM subjects ORDER BY name")->fetchAll();
$classes = $db->query("SELECT * FROM classes ORDER BY name")->fetchAll();

// Helper: check completion stages for a report row
function getReportStages(array $row): array {
    $hasTab1 = !empty($row['plan_topic']) || !empty($row['plan_learning_objective']) || !empty($row['plan_method_type']) || !empty($row['module_file']);
    $hasTab2 = !empty($row['material_taught']) || !empty($row['attendance']) || !empty($row['achievement']);
    $hasTab3 = !empty($row['reflection']) || !empty($row['improvement_notes']) || !empty($row['evaluation_file']);
    $hasTab4 = !empty($row['plan_material']) || !empty($row['plan_media']) || !empty($row['plan_goal']);
    $nextTab = !$hasTab1 ? 'tab1' : (!$hasTab2 ? 'tab2' : (!$hasTab3 ? 'tab3' : (!$hasTab4 ? 'tab4' : '')));
    return [
        'tab1' => $hasTab1,
        'tab2' => $hasTab2,
        'tab3' => $hasTab3,
        'tab4' => $hasTab4,
        'done' => (int) $hasTab1 + (int) $hasTab2 + (int) $hasTab3 + (int) $hasTab4,
        'next' => $nextTab,
    ];
}

// Pre-fill data logic
$reportData = [];
if ($report_id) {
    $stmt = $db->prepare("SELECT * FROM reports WHERE id = ? AND user_id = ?");
    $stmt->execute([$report_id, $_SESSION['user_id']]);
    $reportData = $stmt->fetch();
    if (!$reportData) {
        header('Location: laporan_baru.php');
        exit;
    }
} else {
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $userProfile = $stmt->fetch();
    $reportData['report_date'] = date('Y-m-d');
    $reportData['subject'] = $userProfile['subject'] ?? '';
    $reportData['class_name'] = $userProfile['assigned_class'] ?? '';
    $reportData['plan_date'] = date('Y-m-d');
    $reportData['plan_subject'] = $userProfile['subject'] ?? '';
    $reportData['plan_class'] = $userProfile['assigned_class'] ?? '';
}

// Session context date (today for new report, or report's own date when resuming an older report)
$sessionContextDate = ($report_id && !empty($reportData['report_date'])) ? $reportData['report_date'] : date('Y-m-d');
$stmtSessions = $db->prepare("SELECT * FROM reports WHERE user_id = ? AND COALESCE(NULLIF(plan_date, ''), report_date) = ? ORDER BY CAST(REPLACE(COALESCE(NULLIF(plan_time, ''), 'Jam ke-99'), 'Jam ke-', '') AS INTEGER) ASC, id ASC");
$stmtSessions->execute([$_SESSION['user_id'], $sessionContextDate]);
$todaySessions = $stmtSessions->fetchAll();

// Current report stage status
$currentStages = $report_id ? getReportStages($reportData) : ['tab1' => false, 'tab2' => false, 'tab3' => false, 'tab4' => false, 'done' => 0, 'next' => 'tab1'];

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted_csrf = $_POST['csrf_token'] ?? '';
    if (!hash_equals($csrf_token, (string) $posted_csrf)) {
        $error = "Sesi formulir tidak valid atau kedaluwarsa. Muat ulang halaman lalu coba kembali.";
    } else {
    $section = $_POST['save_section'] ?? 'tab1';
    $uploadDir = __DIR__ . '/../uploads/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    try {
        if (!$report_id) {
            // Respect plan_date when creating from Tab 1; keep Tab 4 standalone without falsifying today's subject
            if ($section === 'tab1') {
                $initialDate = $_POST['plan_date'] ?? date('Y-m-d');
                $initialSubject = $_POST['plan_subject'] ?? null;
                $initialClass = $_POST['plan_class'] ?? null;
            } elseif ($section === 'tab4') {
                $initialDate = date('Y-m-d');
                $initialSubject = null;
                $initialClass = null;
            } else {
                $initialDate = $_POST['report_date'] ?? date('Y-m-d');
                $initialSubject = $_POST['subject'] ?? null;
                $initialClass = $_POST['class_name'] ?? null;
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $initialDate)) {
                $initialDate = date('Y-m-d');
            }

            $sql = "INSERT INTO reports (user_id, report_date, subject, class_name, created_at) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)";
            $stmt = $db->prepare($sql);
            $stmt->execute([$_SESSION['user_id'], $initialDate, $initialSubject ?: null, $initialClass ?: null]);
            $report_id = (int) $db->lastInsertId();
            $reportData['report_date'] = $initialDate;
            $reportData['subject'] = $initialSubject;
            $reportData['class_name'] = $initialClass;
        }

        if ($section === 'tab1') {
            // TAB 1: RENCANA HARI INI
            $plan_media = isset($_POST['plan_media']) ? implode(',', $_POST['plan_media']) : '';
            $plan_assessment = isset($_POST['plan_assessment']) ? implode(',', $_POST['plan_assessment']) : '';

            // Logic Upload & Delete Modul Ajar (with orphan cleanup)
            $moduleUpdate = "";
            $uploadParams = [];
            $oldModuleFile = $reportData['module_file'] ?? null;

            // Priority: New Upload > Delete > Keep Existing
            if (isset($_FILES['module_file']) && $_FILES['module_file']['error'] === UPLOAD_ERR_OK) {
                if ($_FILES['module_file']['size'] > 1.5 * 1024 * 1024) {
                    throw new Exception("Ukuran file PDF modul ajar maksimal adalah 1.5 MB.");
                }
                $ext = strtolower(pathinfo($_FILES['module_file']['name'], PATHINFO_EXTENSION));
                if ($ext !== 'pdf') {
                    throw new Exception("Modul ajar harus berformat PDF.");
                }

                $stmtU = $db->prepare("SELECT username FROM users WHERE id = ?");
                $stmtU->execute([$_SESSION['user_id']]);
                $uName = $stmtU->fetchColumn() ?: 'guru';

                $sUser = preg_replace('/[^a-zA-Z0-9]/', '', $uName);
                $sSubject = preg_replace('/[^a-zA-Z0-9]/', '', $_POST['plan_subject'] ?? 'Subject');
                $sDate = str_replace('-', '', $_POST['plan_date'] ?? date('Ymd'));

                $filename = "{$sUser}_{$sSubject}_{$sDate}_" . date('His') . ".{$ext}";
                if (!move_uploaded_file($_FILES['module_file']['tmp_name'], $uploadDir . $filename)) {
                    throw new Exception("Gagal mengunggah file PDF modul ajar. Silakan coba lagi.");
                }
                deleteUploadedFileSafe($uploadDir, $oldModuleFile);
                $moduleUpdate = ", module_file = ?";
                $uploadParams = [$filename];
            } elseif (isset($_POST['delete_module_file']) && $_POST['delete_module_file'] == '1') {
                deleteUploadedFileSafe($uploadDir, $oldModuleFile);
                $moduleUpdate = ", module_file = ?";
                $uploadParams = [null];
            }

            $syncHeader = empty($reportData['material_taught'])
                ? ", report_date = ?, subject = ?, class_name = ?"
                : "";
            $sql = "UPDATE reports SET 
                    plan_date=?, plan_subject=?, plan_class=?, plan_time=?, 
                    plan_topic=?, plan_learning_objective=?, plan_method_type=?, 
                    plan_media_used=?, plan_assessment_used=?, plan_notes=?
                    $syncHeader
                    $moduleUpdate
                    WHERE id=? AND user_id=?";

            $execParams = [
                $_POST['plan_date'],
                $_POST['plan_subject'],
                $_POST['plan_class'],
                $_POST['plan_time'],
                $_POST['plan_topic'],
                $_POST['plan_learning_objective'],
                $_POST['plan_method'],
                $plan_media,
                $plan_assessment,
                $_POST['plan_notes'] ?? ''
            ];
            if ($syncHeader !== '') {
                $execParams[] = $_POST['plan_date'];
                $execParams[] = $_POST['plan_subject'];
                $execParams[] = $_POST['plan_class'];
            }

            $finalParams = array_merge($execParams, $uploadParams, [$report_id, $_SESSION['user_id']]);
            $db->prepare($sql)->execute($finalParams);

            $success = "Rencana & modul berhasil disimpan.";
            $stay = $_POST['stay_on_tab'] ?? '1';
            $activeTab = ($stay === '1') ? 'tab1' : 'tab2';

        } elseif ($section === 'tab2') {
            // TAB 2: HARI INI (Laporan Harian)
            $params = [
                $_POST['report_date'],
                $_POST['subject'],
                $_POST['class_name'],
                $_POST['material_taught'],
                $_POST['attendance'],
                $_POST['achievement'],
                $_POST['obstacles'],
                $_POST['solution'],
                $report_id,
                $_SESSION['user_id']
            ];

            $sql = "UPDATE reports SET 
                    report_date = ?, subject = ?, class_name = ?, 
                    material_taught = ?, attendance = ?, achievement = ?, obstacles = ?, solution = ?
                    WHERE id = ? AND user_id = ?";
            $db->prepare($sql)->execute($params);
            $success = "Laporan KBM hari ini berhasil disimpan.";
            $stay = $_POST['stay_on_tab'] ?? '1';
            $activeTab = ($stay === '1') ? 'tab2' : 'tab3';

        } elseif ($section === 'tab3') {
            // TAB 3: EVALUASI
            $evalUpdate = "";
            $oldEvalFile = $reportData['evaluation_file'] ?? null;
            $params = [
                $_POST['report_date'],
                $_POST['subject'],
                $_POST['class_name'],
                $_POST['reflection'],
                $_POST['improvement_notes']
            ];

            $evaluation_base64 = $_POST['evaluation_base64'] ?? null;
            if (!empty($evaluation_base64) && preg_match('/^data:image\/(\w+);base64,/', $evaluation_base64, $type)) {
                $data = substr($evaluation_base64, strpos($evaluation_base64, ',') + 1);
                $data = base64_decode($data);
                if ($data !== false) {
                    $filename = 'eval_' . time() . '_' . uniqid() . '.jpg';
                    if (file_put_contents($uploadDir . $filename, $data)) {
                        deleteUploadedFileSafe($uploadDir, $oldEvalFile);
                        $evalUpdate = ", evaluation_file = ?";
                        $params[] = $filename;
                    }
                }
            } elseif (isset($_FILES['evaluation_file']) && $_FILES['evaluation_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['evaluation_file']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp'];
                if (!in_array($ext, $allowed, true)) {
                    throw new Exception("Bukti evaluasi harus berformat JPG, PNG, atau WEBP.");
                }
                $filename = 'eval_' . time() . '_' . uniqid() . '.' . $ext;
                if (move_uploaded_file($_FILES['evaluation_file']['tmp_name'], $uploadDir . $filename)) {
                    deleteUploadedFileSafe($uploadDir, $oldEvalFile);
                    $evalUpdate = ", evaluation_file = ?";
                    $params[] = $filename;
                } else {
                    throw new Exception("Gagal mengunggah foto evaluasi. Silakan coba lagi.");
                }
            }

            $params[] = $report_id;
            $params[] = $_SESSION['user_id'];

            $sql = "UPDATE reports SET report_date=?, subject=?, class_name=?, reflection=?, improvement_notes=? $evalUpdate WHERE id=? AND user_id=?";
            $db->prepare($sql)->execute($params);
            $success = "Evaluasi pembelajaran berhasil disimpan.";
            $stay = $_POST['stay_on_tab'] ?? '1';
            $activeTab = ($stay === '1') ? 'tab3' : 'tab4';

        } elseif ($section === 'tab4') {
            // TAB 4: RENCANA BESOK (independent next_plan_* columns so today's report_date/subject/class are NEVER overwritten)
            $nextDate = trim((string) ($_POST['next_plan_date'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextDate)) {
                $nextDate = date('Y-m-d', strtotime('+1 day'));
            }
            $nextSubject = trim((string) ($_POST['next_plan_subject'] ?? ''));
            $nextClass = trim((string) ($_POST['next_plan_class'] ?? ''));

            $sql = "UPDATE reports SET next_plan_date=?, next_plan_subject=?, next_plan_class=?, plan_material=?, plan_media=?, plan_method=?, plan_goal=? WHERE id=? AND user_id=?";
            $db->prepare($sql)->execute([
                $nextDate,
                $nextSubject !== '' ? $nextSubject : null,
                $nextClass !== '' ? $nextClass : null,
                $_POST['plan_material'] ?? '',
                $_POST['plan_media'] ?? '',
                $_POST['plan_method'] ?? '',
                $_POST['plan_goal'] ?? '',
                $report_id,
                $_SESSION['user_id']
            ]);
            $success = "Rencana pembelajaran besok berhasil disimpan.";
            $activeTab = 'tab4';
        }

        header("Location: laporan_baru.php?id=$report_id&tab=$activeTab&msg=" . urlencode($success));
        exit;

    } catch (Exception $e) {
        $error = $e->getMessage();
    }
    }
}
$msg = $_GET['msg'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <title>Buat Laporan</title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="../assets/admin_antislop.css">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <script>
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    </script>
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
                        }
                    }
                }
            }
        }
    </script>
    <style>
        :root {
            --primary: #1b6c80;
            --primary-hover: #145363;
        }

        body {
            font-family: 'IBM Plex Sans', system-ui, -apple-system, sans-serif;
            background-color: #f5f7f6;
            color: #131416;
        }

        .modal {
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

        .modal-content {
            background-color: #131416;
            margin: 2% auto;
            padding: 0;
            width: 90%;
            max-width: 900px;
            height: 85vh;
            border-radius: 10px;
            display: flex;
            flex-direction: column;
            border: 1px solid #2b2d30;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.35);
            overflow: hidden;
        }

        .modal-header {
            padding: 1rem 1.25rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #131416;
            color: white;
            border-bottom: 1px solid #2b2d30;
        }

        .close-btn {
            color: #b4b4b4;
            font-size: 26px;
            cursor: pointer;
            line-height: 1;
            transition: color 0.15s ease;
        }

        .close-btn:hover {
            color: #fff;
        }

        .modal-body {
            flex: 1;
            overflow-y: auto;
            padding: 20px;
            display: flex;
            flex-direction: column;
            align-items: center;
            background: #1a1c1f;
        }

        canvas.pdf-canvas {
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.5);
            max-width: 100%;
            border-radius: 0.5rem;
        }

        #loading {
            color: white;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .session-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            flex-wrap: wrap;
            padding: 0 0 0.875rem;
            margin-bottom: 1rem;
            border-bottom: 1px solid #eff1f2;
        }

        .session-bar-left {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-wrap: wrap;
            min-width: 0;
        }

        .session-bar-label {
            font-size: 0.8125rem;
            font-weight: 500;
            color: #595d60;
            white-space: nowrap;
            margin-right: 0.15rem;
        }

        .session-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            height: 32px;
            padding: 0 0.7rem;
            border: 1px solid #e4e7e9;
            border-radius: 6px;
            background: #ffffff;
            color: #131416;
            font-size: 0.8125rem;
            font-weight: 500;
            text-decoration: none;
            white-space: nowrap;
            transition: border-color 0.15s ease, background-color 0.15s ease, color 0.15s ease;
        }

        .session-chip:hover {
            border-color: #9dcad6;
            background: #f4f6f8;
        }

        .session-chip.is-active {
            border-color: #9dcad6;
            background: #e6f1f4;
            color: #134e5c;
        }

        .session-chip-step {
            font-size: 0.75rem;
            font-weight: 500;
            color: #595d60;
            font-variant-numeric: tabular-nums;
        }

        .session-chip.is-active .session-chip-step {
            color: #1b6c80;
        }

        .btn-add-session {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            height: 32px;
            padding: 0 0.75rem;
            border: 1px solid #cdced1;
            border-radius: 6px;
            background: #ffffff;
            color: #1b6c80;
            font-size: 0.8125rem;
            font-weight: 500;
            text-decoration: none;
            white-space: nowrap;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .btn-add-session:hover {
            background: #e6f1f4;
            border-color: #9dcad6;
            color: #134e5c;
        }

        .form-control {
            border-radius: 6px !important;
            border-color: #d6d9dc !important;
            font-size: 0.875rem !important;
        }

        .form-control:focus {
            border-color: #1b6c80 !important;
            box-shadow: 0 0 0 2px rgba(27, 108, 128, 0.12) !important;
            outline: none !important;
        }

        .meta-row-flat {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            padding-bottom: 1.25rem;
            margin-bottom: 1.25rem;
            border-bottom: 1px solid #eff1f2;
        }

        @media (max-width: 768px) {
            .meta-row-flat {
                grid-template-columns: 1fr;
            }
        }

        .tab-btn .tab-check {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 15px;
            height: 15px;
            border-radius: 999px;
            font-size: 0.625rem;
            margin-left: 0.35rem;
            background: #dcfae5;
            color: #04250e;
        }

        .tab-btn .tab-empty {
            display: inline-block;
            width: 6px;
            height: 6px;
            border-radius: 999px;
            margin-left: 0.4rem;
            background: #cdced1;
            vertical-align: middle;
        }
    </style>
</head>

<body>
    <div class="dashboard-layout">
        <?php include '../layout/user_sidebar.php'; ?>
        <main class="main-content">
            <!-- Page Header -->
            <header class="header no-print" style="margin-bottom: 1.5rem;">
                <div class="header-left" style="display: flex; align-items: center; gap: 0.75rem;">
                    <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle Sidebar">
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>
                    <div>
                        <h1 style="font-size: 1.375rem; font-weight: 600; color: #131416; letter-spacing: -0.02em; margin: 0;">Laporan Mengajar Guru</h1>
                        <p class="text-xs text-[#595d60] mt-0.5">
                            <?php if ($report_id):
                                $ctxTime = ($reportData['plan_time'] ?? '') ?: 'Sesi';
                                $ctxSubj = ($reportData['plan_subject'] ?? '') ?: (($reportData['subject'] ?? '') ?: 'Rencana Bebas');
                                $ctxClass = ($reportData['plan_class'] ?? '') ?: ($reportData['class_name'] ?? '');
                            ?>
                                Mengedit: <?= htmlspecialchars($ctxTime) ?> · <?= htmlspecialchars($ctxSubj) ?><?= $ctxClass !== '' ? ' · Kelas ' . htmlspecialchars($ctxClass) : '' ?> (<?= $currentStages['done'] ?>/4 tahap)
                            <?php else: ?>
                                Buat laporan sesi mengajar baru (bisa lebih dari 1 mapel per hari)
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                <div class="header-right">
                    <a href="dashboard_guru.php" class="chip-btn chip-btn-neutral back-btn flex items-center gap-1.5">
                        <i class="fas fa-arrow-left text-xs" aria-hidden="true"></i> <span class="btn-text">Dashboard Guru</span>
                    </a>
                </div>
            </header>

            <!-- Success Alert Banner -->
            <?php if ($msg): ?>
                <div class="mb-5 p-3.5 bg-[#dcfae5] border border-[#a7f3d0] text-[#04250e] rounded-lg text-xs font-medium flex items-center gap-2" role="status">
                    <i class="fas fa-check-circle text-sm" aria-hidden="true"></i>
                    <span><?= htmlspecialchars($msg) ?></span>
                </div>
            <?php endif; ?>

            <!-- Error Alert Banner -->
            <?php if ($error): ?>
                <div class="mb-5 p-3.5 bg-[#ffedea] border border-[#fecaca] text-[#831c1e] rounded-lg text-xs font-medium flex items-center gap-2" role="alert">
                    <i class="fas fa-exclamation-circle text-sm" aria-hidden="true"></i>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>

            <!-- Compact Single-Row Session Switcher (no heavy nested boxes) -->
            <div class="session-bar" aria-label="Daftar laporan pada tanggal ini">
                <div class="session-bar-left">
                    <span class="session-bar-label">Sesi <?= date('d M Y', strtotime($sessionContextDate)) ?>:</span>
                    <?php if (empty($todaySessions)): ?>
                        <span style="font-size: 0.8125rem; color: #7c8083;">Belum ada sesi</span>
                    <?php else: ?>
                        <?php foreach ($todaySessions as $sess):
                            $st = getReportStages($sess);
                            $isCurrent = ($report_id && (int) $sess['id'] === (int) $report_id);
                            $sessSubj = ($sess['plan_subject'] ?? '') ?: (($sess['subject'] ?? '') ?: (($sess['next_plan_subject'] ?? '') ? 'Besok: ' . $sess['next_plan_subject'] : 'Tanpa Mapel'));
                            $sessTime = str_replace('Jam ke-', 'J', (string) (($sess['plan_time'] ?? '') ?: ''));
                            $resumeTab = $isCurrent ? $activeTab : ($st['next'] !== '' ? $st['next'] : 'tab1');
                        ?>
                            <a href="laporan_baru.php?id=<?= (int) $sess['id'] ?>&tab=<?= urlencode($resumeTab) ?>" class="session-chip <?= $isCurrent ? 'is-active' : '' ?>" title="<?= htmlspecialchars(($sess['plan_time'] ?? 'Sesi') . ' · ' . $sessSubj . (!empty($sess['plan_class']) ? ' · Kelas ' . $sess['plan_class'] : '')) ?>">
                                <span><?= $sessTime !== '' ? htmlspecialchars($sessTime) . ' · ' : '' ?><?= htmlspecialchars($sessSubj) ?></span>
                                <span class="session-chip-step"><?= $st['done'] ?>/4</span>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <a href="laporan_baru.php?tab=tab1" class="btn-add-session">
                    <i class="fas fa-plus text-[11px]" aria-hidden="true"></i>
                    <span>Mapel Baru</span>
                </a>
            </div>

            <!-- Main Interactive Card -->
            <div class="card">
                <!-- Always show all 4 tabs so teacher can resume and navigate the complete flow -->
                <div class="tabs" role="tablist">
                    <button type="button" class="tab-btn <?= $activeTab == 'tab1' ? 'active' : '' ?>" data-tab="tab1"
                        onclick="switchTab('tab1')">Rencana Hari Ini<?= $currentStages['tab1'] ? '<span class="tab-check" title="Sudah diisi"><i class="fas fa-check" aria-hidden="true"></i></span>' : ($report_id ? '<span class="tab-empty" title="Belum diisi"></span>' : '') ?></button>
                    <button type="button" class="tab-btn <?= $activeTab == 'tab2' ? 'active' : '' ?>" data-tab="tab2"
                        onclick="switchTab('tab2')">KBM Hari Ini<?= $currentStages['tab2'] ? '<span class="tab-check" title="Sudah diisi"><i class="fas fa-check" aria-hidden="true"></i></span>' : ($report_id ? '<span class="tab-empty" title="Belum diisi"></span>' : '') ?></button>
                    <button type="button" class="tab-btn <?= $activeTab == 'tab3' ? 'active' : '' ?>" data-tab="tab3"
                        onclick="switchTab('tab3')">Evaluasi Diri<?= $currentStages['tab3'] ? '<span class="tab-check" title="Sudah diisi"><i class="fas fa-check" aria-hidden="true"></i></span>' : ($report_id ? '<span class="tab-empty" title="Belum diisi"></span>' : '') ?></button>
                    <button type="button" class="tab-btn <?= $activeTab == 'tab4' ? 'active' : '' ?>" data-tab="tab4"
                        onclick="switchTab('tab4')">Rencana Besok<?= $currentStages['tab4'] ? '<span class="tab-check" title="Sudah diisi"><i class="fas fa-check" aria-hidden="true"></i></span>' : ($report_id ? '<span class="tab-empty" title="Belum diisi"></span>' : '') ?></button>
                </div>

                <?php include '../guru/forms/tab1_rencana_hari_ini.php'; ?>

                    <!-- FORM TAB 2: HARI INI (LAPORAN HARIAN) -->
                    <form method="POST" enctype="multipart/form-data" id="tab2"
                        class="tab-content <?= $activeTab == 'tab2' ? 'active' : '' ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="save_section" value="tab2">

                        <div class="meta-row-flat">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Tanggal Pelaksanaan</label>
                                <input type="date" name="report_date" class="form-control"
                                    value="<?= htmlspecialchars(($reportData['report_date'] ?? '') ?: (($reportData['plan_date'] ?? '') ?: date('Y-m-d'))) ?>"
                                    required>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Mata Pelajaran</label>
                                <?php $tab2Subj = ($reportData['subject'] ?? '') ?: ($reportData['plan_subject'] ?? ''); ?>
                                <select name="subject" class="form-control cursor-pointer" required>
                                    <option value="">- Pilih Mapel -</option>
                                    <?php foreach ($subjects as $s): ?>
                                        <option value="<?= htmlspecialchars($s['name']) ?>" <?= $tab2Subj === $s['name'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($s['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Kelas KBM</label>
                                <?php $tab2Class = ($reportData['class_name'] ?? '') ?: ($reportData['plan_class'] ?? ''); ?>
                                <select name="class_name" class="form-control cursor-pointer" required>
                                    <option value="">- Pilih Kelas -</option>
                                    <?php foreach ($classes as $c): ?>
                                        <option value="<?= htmlspecialchars($c['name']) ?>" <?= $tab2Class === $c['name'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($c['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <h3>Kegiatan Belajar Mengajar (KBM)</h3>
                        <div class="form-group">
                            <label class="form-label">Materi yang diajarkan</label>
                            <textarea name="material_taught" class="form-control"
                                rows="3" placeholder="Tuliskan detail materi pokok pembelajaran yang diajarkan hari ini..."><?= htmlspecialchars($reportData['material_taught'] ?? '') ?></textarea>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Kehadiran Siswa</label>
                            <input type="text" name="attendance" class="form-control" placeholder="Contoh: 28/30 Hadir, 2 Sakit"
                                value="<?= htmlspecialchars($reportData['attendance'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Pencapaian Target / Kurikulum</label>
                            <textarea name="achievement" class="form-control" rows="2" placeholder="Contoh: 90% materi tersampaikan dengan baik..."><?= htmlspecialchars($reportData['achievement'] ?? '') ?></textarea>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Kendala Selama KBM</label>
                            <textarea name="obstacles" class="form-control" rows="2" placeholder="Tulis hambatan atau kendala siswa/sarana jika ada..."><?= htmlspecialchars($reportData['obstacles'] ?? '') ?></textarea>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Solusi yang Diterapkan</label>
                            <textarea name="solution" class="form-control" rows="2" placeholder="Tindakan alternatif untuk mengatasi kendala belajar..."><?= htmlspecialchars($reportData['solution'] ?? '') ?></textarea>
                        </div>

                        <div class="flex justify-end gap-3 flex-wrap mt-6 pt-4 border-t border-slate-100">
                            <button type="submit" name="stay_on_tab" value="1" class="btn chip-btn chip-btn-blue" style="width: auto;">
                                <i class="fas fa-save" aria-hidden="true"></i> <span>Simpan Hari Ini</span>
                            </button>
                            <button type="submit" name="stay_on_tab" value="0" class="btn chip-btn chip-btn-neutral" style="width: auto;">
                                <span>Simpan &amp; Lanjut Evaluasi</span> <i class="fas fa-arrow-right" aria-hidden="true"></i>
                            </button>
                        </div>
                    </form>

                    <!-- FORM TAB 3: EVALUASI -->
                    <form method="POST" enctype="multipart/form-data" id="tab3"
                        class="tab-content <?= $activeTab == 'tab3' ? 'active' : '' ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="save_section" value="tab3">

                        <h3>Evaluasi &amp; Bukti Pembelajaran</h3>

                        <!-- Flat 3-column metadata row for Tab 3 -->
                        <div class="meta-row-flat">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Tanggal Pelaksanaan</label>
                                <input type="date" name="report_date" class="form-control"
                                    value="<?= htmlspecialchars(($reportData['report_date'] ?? '') ?: (($reportData['plan_date'] ?? '') ?: date('Y-m-d'))) ?>"
                                    required>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Mata Pelajaran</label>
                                <?php $tab3Subj = ($reportData['subject'] ?? '') ?: ($reportData['plan_subject'] ?? ''); ?>
                                <select name="subject" class="form-control cursor-pointer" required>
                                    <option value="">- Pilih Mapel -</option>
                                    <?php foreach ($subjects as $s): ?>
                                        <option value="<?= htmlspecialchars($s['name']) ?>" <?= $tab3Subj === $s['name'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($s['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Kelas KBM</label>
                                <?php $tab3Class = ($reportData['class_name'] ?? '') ?: ($reportData['plan_class'] ?? ''); ?>
                                <select name="class_name" class="form-control cursor-pointer" required>
                                    <option value="">- Pilih Kelas -</option>
                                    <?php foreach ($classes as $c): ?>
                                        <option value="<?= htmlspecialchars($c['name']) ?>" <?= $tab3Class === $c['name'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($c['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- Upload Zone -->
                        <div class="form-group bg-[#f4f6f8] border border-dashed border-[#cdced1] rounded-lg p-4 mb-5">
                            <label class="form-label text-[#131416] font-medium flex items-center gap-1.5 mb-3">
                                <i class="fas fa-camera text-sm text-[#595d60]" aria-hidden="true"></i> Dokumentasi KBM / Bukti Pembelajaran
                            </label>
                            
                            <?php if (!empty($reportData['evaluation_file'])): ?>
                                <div class="mb-4 p-2 bg-white rounded-lg border border-[#e4e7e9] max-w-xs">
                                    <span class="block text-xs text-[#595d60] font-medium mb-1.5">Foto saat ini:</span>
                                    <img src="../uploads/<?= htmlspecialchars(basename($reportData['evaluation_file'])) ?>" alt="Foto bukti pembelajaran" class="w-full h-auto rounded object-cover" style="max-height: 140px;">
                                </div>
                            <?php endif; ?>
                            
                            <div id="evaluation_preview_container" class="mb-4 p-2 bg-white rounded-lg border border-[#a7f3d0] max-w-xs" style="display: none;">
                                <span class="block text-xs text-[#1e7b4f] font-medium mb-1.5">Preview kompresi:</span>
                                <img id="evaluation_preview" alt="Preview foto kompresi" class="w-full h-auto rounded object-cover" style="max-height: 140px;">
                            </div>

                            <input type="file" id="evaluation_file_input" class="form-control cursor-pointer" accept="image/*" onchange="compressEvaluationPhoto(event)">
                            <input type="hidden" name="evaluation_base64" id="evaluation_base64" />
                            <p class="text-xs text-[#595d60] mt-2">Format JPG/PNG/WEBP. Foto dikompresi otomatis di browser sebelum dikirim.</p>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Refleksi KBM</label>
                            <textarea name="reflection" class="form-control"
                                rows="3" placeholder="Tuliskan catatan refleksi pribadi Anda mengenai jalannya kegiatan KBM hari ini..."><?= htmlspecialchars($reportData['reflection'] ?? '') ?></textarea>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Catatan Perbaikan Selanjutnya</label>
                            <textarea name="improvement_notes" class="form-control"
                                rows="2" placeholder="Hal-hal yang perlu disempurnakan atau diubah untuk KBM berikutnya..."><?= htmlspecialchars($reportData['improvement_notes'] ?? '') ?></textarea>
                        </div>

                        <div class="flex justify-end gap-3 flex-wrap mt-6 pt-4 border-t border-slate-100">
                            <button type="submit" name="stay_on_tab" value="1" class="btn chip-btn chip-btn-blue" style="width: auto;">
                                <i class="fas fa-save" aria-hidden="true"></i> <span>Simpan Evaluasi</span>
                            </button>
                            <button type="submit" name="stay_on_tab" value="0" class="btn chip-btn chip-btn-neutral" style="width: auto;">
                                <span>Simpan &amp; Lanjut Rencana Besok</span> <i class="fas fa-arrow-right" aria-hidden="true"></i>
                            </button>
                        </div>
                    </form>

                    <!-- FORM TAB 4: RENCANA BESOK -->
                    <form method="POST" id="tab4" class="tab-content <?= $activeTab == 'tab4' ? 'active' : '' ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="save_section" value="tab4">
                        
                        <div style="margin-bottom: 1.25rem;">
                            <h3 style="margin: 0 0 0.25rem; font-size: 1rem; font-weight: 600; color: #131416;">Perencanaan Pembelajaran Esok Hari</h3>
                            <p style="margin: 0; font-size: 0.8125rem; color: #595d60;">Bebas memilih tanggal, mapel, dan kelas besok — tidak mengubah laporan hari ini.</p>
                        </div>

                        <!-- Flat 3-column metadata row for Tab 4 -->
                        <div class="meta-row-flat">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Target Tanggal Besok</label>
                                <input type="date" name="next_plan_date" class="form-control"
                                    value="<?= htmlspecialchars(($reportData['next_plan_date'] ?? '') ?: date('Y-m-d', strtotime('+1 day'))) ?>"
                                    required>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Mata Pelajaran Besok</label>
                                <select name="next_plan_subject" class="form-control cursor-pointer" required>
                                    <option value="">- Pilih Mapel Besok -</option>
                                    <?php foreach ($subjects as $s): ?>
                                        <option value="<?= htmlspecialchars($s['name']) ?>" <?= ($reportData['next_plan_subject'] ?? '') === $s['name'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($s['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Kelas Besok</label>
                                <select name="next_plan_class" class="form-control cursor-pointer" required>
                                    <option value="">- Pilih Kelas Besok -</option>
                                    <?php foreach ($classes as $c): ?>
                                        <option value="<?= htmlspecialchars($c['name']) ?>" <?= ($reportData['next_plan_class'] ?? '') === $c['name'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($c['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Materi Selanjutnya (Esok Hari)</label>
                            <textarea name="plan_material" class="form-control"
                                rows="2" placeholder="Materi yang akan dipelajari esok hari..."><?= htmlspecialchars($reportData['plan_material'] ?? '') ?></textarea>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Media & Alat Pembelajaran</label>
                            <input type="text" name="plan_media" class="form-control" placeholder="Contoh: PPT Interaktif, LKPD, Quizizz"
                                value="<?= htmlspecialchars($reportData['plan_media'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Metode Pembelajaran</label>
                            <input type="text" name="plan_method" class="form-control" placeholder="Contoh: Diskusi Kelompok, PBL"
                                value="<?= htmlspecialchars($reportData['plan_method'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Target & Tujuan Capaian Esok</label>
                            <textarea name="plan_goal" class="form-control"
                                rows="2" placeholder="Tujuan yang diharapkan dapat dicapai oleh siswa pada pembelajaran esok..."><?= htmlspecialchars($reportData['plan_goal'] ?? '') ?></textarea>
                        </div>

                        <div class="flex justify-end gap-3 flex-wrap mt-6 pt-4 border-t border-slate-100">
                            <button type="submit" name="stay_on_tab" value="1" class="btn chip-btn chip-btn-blue">
                                <i class="fas fa-save"></i> <span>Simpan &amp; Selesai</span>
                            </button>
                        </div>
                    </form>
            </div>
        </main>
    </div>

    <script>
        function switchTab(tabName) {
            const contents = document.querySelectorAll('.tab-content');
            contents.forEach(el => { el.style.display = 'none'; el.classList.remove('active'); });
            const btns = document.querySelectorAll('.tab-btn');
            btns.forEach(b => b.classList.remove('active'));
            const target = document.getElementById(tabName);
            if (target) { target.style.display = 'block'; target.classList.add('active'); }

            const activeBtn = document.querySelector(`.tab-btn[data-tab="${tabName}"]`);
            if (activeBtn) activeBtn.classList.add('active');
        }

        document.addEventListener("DOMContentLoaded", () => {
            const activeForm = document.querySelector('form.tab-content.active');
            if (activeForm) activeForm.style.display = 'block';
        });

        // PDF PREVIEW LOGIC USING PDF.JS (Client Side)
        async function previewPdfUpload(input) {
            const container = document.getElementById('pdf_preview_container');
            const loading = document.getElementById('pdf_loading_text');
            const canvas = document.getElementById('pdf_preview_canvas');
            const context = canvas.getContext('2d');

            if (input.files && input.files[0]) {
                const file = input.files[0];

                // Limit size to 1.5 MB
                const maxSizeBytes = 1.5 * 1024 * 1024;
                if (file.size > maxSizeBytes) {
                    alert('Ukuran file PDF terlalu besar! Maksimal ukuran file adalah 1.5 MB. Silakan kompres terlebih dahulu.');
                    input.value = '';
                    container.style.display = 'none';
                    return;
                }

                if (file.type === 'application/pdf') {
                    // Show container, hide canvas first
                    container.style.display = 'block';
                    loading.style.display = 'block';
                    canvas.style.display = 'none';

                    try {
                        const fileURL = URL.createObjectURL(file);
                        const loadingTask = pdfjsLib.getDocument(fileURL);
                        const pdf = await loadingTask.promise;

                        // Render first page only
                        const page = await pdf.getPage(1);
                        const scale = 1.0;
                        const viewport = page.getViewport({ scale: scale });

                        canvas.height = viewport.height;
                        canvas.width = viewport.width;

                        await page.render({
                            canvasContext: context,
                            viewport: viewport
                        }).promise;

                        // Show canvas
                        loading.style.display = 'none';
                        canvas.style.display = 'block';

                        // Clean up blob URL to free memory
                        // URL.revokeObjectURL(fileURL); // Optional: keep it if needed
                    } catch (err) {
                        console.error(err);
                        loading.innerText = 'Gagal merender preview: ' + err.message;
                    }
                } else {
                    alert('Mohon upload file PDF.');
                    input.value = '';
                    container.style.display = 'none';
                }
            } else {
                container.style.display = 'none';
            }
        }

        function compressEvaluationPhoto(event) {
            const input = event.target;
            if (input.files && input.files[0]) {
                const file = input.files[0];
                const originalSizeKB = Math.round(file.size / 1024);
                
                // Show toast compression start
                const toast = document.getElementById('compressToast');
                if (toast) {
                    toast.style.display = 'flex';
                    setTimeout(() => {
                        toast.style.opacity = '1';
                        toast.style.transform = 'translateY(0)';
                    }, 50);
                    toast.innerHTML = `<i class="fas fa-spinner animate-spin text-emerald-400"></i> <span>Mengompresi gambar bukti...</span>`;
                }

                const reader = new FileReader();
                reader.onload = function (e) {
                    const imgElement = new Image();
                    imgElement.src = e.target.result;
                    imgElement.onload = function () {
                        const MAX_WIDTH = 1200;
                        const MAX_HEIGHT = 1200;
                        let width = imgElement.width;
                        let height = imgElement.height;

                        if (width > height) {
                            if (width > MAX_WIDTH) {
                                height *= MAX_WIDTH / width;
                                width = MAX_WIDTH;
                            }
                        } else {
                            if (height > MAX_HEIGHT) {
                                width *= MAX_HEIGHT / height;
                                height = MAX_HEIGHT;
                            }
                        }

                        const canvas = document.createElement('canvas');
                        canvas.width = width;
                        canvas.height = height;

                        const ctx = canvas.getContext('2d');
                        ctx.drawImage(imgElement, 0, 0, width, height);

                        const compressedBase64 = canvas.toDataURL('image/jpeg', 0.75);
                        
                        // Calculate compressed size in KB
                        const head = 'data:image/jpeg;base64,';
                        const compressedSizeKB = Math.round((compressedBase64.length - head.length) * 3 / 4 / 1024);

                        const previewImg = document.getElementById('evaluation_preview');
                        const previewContainer = document.getElementById('evaluation_preview_container');
                        if (previewImg && previewContainer) {
                            previewImg.src = compressedBase64;
                            previewContainer.style.display = 'block';
                        }

                        const hiddenInput = document.getElementById('evaluation_base64');
                        if (hiddenInput) {
                            hiddenInput.value = compressedBase64;
                        }

                        // Update toast on success
                        if (toast) {
                            toast.innerHTML = `<i class="fas fa-check-circle text-emerald-400"></i> <span>Gambar berhasil dikompresi (${originalSizeKB} KB &rarr; ${compressedSizeKB} KB)</span>`;
                            setTimeout(() => {
                                toast.style.opacity = '0';
                                toast.style.transform = 'translateY(10px)';
                                setTimeout(() => { toast.style.display = 'none'; }, 200);
                            }, 3500);
                        }

                        input.value = '';
                    }
                }
                reader.readAsDataURL(file);
            }
        }
    </script>

    <script>
        // Sidebar Toggle Functionality
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        const dashboardLayout = document.querySelector('.dashboard-layout');

        // Check localStorage for sidebar state
        const sidebarState = localStorage.getItem('sidebarCollapsed');
        if (sidebarState === 'true') {
            dashboardLayout.classList.add('sidebar-collapsed');
            sidebarToggle.classList.add('active');
        }

        // Toggle sidebar on button click
        sidebarToggle.addEventListener('click', function () {
            dashboardLayout.classList.toggle('sidebar-collapsed');
            sidebarToggle.classList.toggle('active');

            // Save state to localStorage
            const isCollapsed = dashboardLayout.classList.contains('sidebar-collapsed');
            localStorage.setItem('sidebarCollapsed', isCollapsed);
        });

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function (event) {
            if (window.innerWidth <= 768) {
                if (!sidebar.contains(event.target) && !sidebarToggle.contains(event.target)) {
                    if (!dashboardLayout.classList.contains('sidebar-collapsed')) {
                        dashboardLayout.classList.add('sidebar-collapsed');
                        sidebarToggle.classList.add('active');
                        localStorage.setItem('sidebarCollapsed', 'true');
                    }
                }
            }
        });
    </script>
    <!-- PDF MODAL -->
    <div id="pdfModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <span>Preview PDF</span>
                    <span id="page_info" style="font-size: 0.8rem; margin-left: 1rem; color: #ccc;"></span>
                </div>
                <span class="close-btn" onclick="closePdfModal()">&times;</span>
            </div>
            <div class="modal-body">
                <div id="loading">Memuat Dokumen...</div>
                <div id="pdf-container"></div>
            </div>
        </div>
    </div>

    <script>
        let pdfDoc = null;
        let pageNum = 1;
        let pageRendering = false;
        let pageNumPending = null;
        const scale = 1.5;
        // Check if canvas exists, else create it
        let canvas = document.createElement('canvas');
        let ctx = canvas.getContext('2d');
        // Add class for styling
        canvas.classList.add('pdf-canvas');

        function renderPage(num) {
            pageRendering = true;
            pdfDoc.getPage(num).then(function (page) {
                const viewport = page.getViewport({ scale: scale });
                canvas.height = viewport.height;
                canvas.width = viewport.width;

                const renderTask = page.render({
                    canvasContext: ctx,
                    viewport: viewport
                });

                renderTask.promise.then(function () {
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
            if (pageRendering) {
                pageNumPending = num;
            } else {
                renderPage(num);
            }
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

        async function previewExistingPdf(filename) {
            const modal = document.getElementById('pdfModal');
            const container = document.getElementById('pdf-container');
            const loading = document.getElementById('loading');

            modal.style.display = "block";
            loading.style.display = 'block';
            loading.innerText = 'Memuat Dokumen...';
            // Reset container
            container.innerHTML = '';
            container.appendChild(canvas);

            // Controls
            const controls = document.createElement('div');
            controls.id = 'pdf-controls';
            controls.style.marginTop = '15px';
            controls.style.textAlign = 'center';
            controls.style.display = 'none';
            controls.innerHTML = `
                <button id="prevBtn" type="button" style="margin-right: 15px; padding: 6px 15px; background: #4b5563; color: white; border: none; border-radius: 4px; cursor: pointer;">← Sebelumnya</button>
                <span>Halaman <span id="page_num_display">1</span> / <span id="page_count">--</span></span>
                <button id="nextBtn" type="button" style="margin-left: 15px; padding: 6px 15px; background: #4b5563; color: white; border: none; border-radius: 4px; cursor: pointer;">Selanjutnya →</button>
            `;
            container.appendChild(controls);

            try {
                loading.innerText = 'Mengunduh data...';
                const response = await fetch('../utils/get_pdf_content.php?file=' + encodeURIComponent(filename));
                const responseText = await response.text();
                let json;

                try {
                    json = JSON.parse(responseText);
                } catch (e) {
                    console.error("Server Response Preview:", responseText);
                    throw new Error("Gagal memproses respon server. Cek console untuk detail.");
                }

                if (!response.ok) throw new Error(json.error || 'Gagal menghubungi server');
                if (json.error) throw new Error(json.error);

                loading.innerText = 'Memproses data...';
                const binaryString = atob(json.content);
                const len = binaryString.length;
                const bytes = new Uint8Array(len);
                for (let i = 0; i < len; i++) {
                    bytes[i] = binaryString.charCodeAt(i);
                }

                const loadingTask = pdfjsLib.getDocument({ data: bytes });
                pdfDoc = await loadingTask.promise;

                document.getElementById('page_count').textContent = pdfDoc.numPages;
                document.getElementById('pdf-controls').style.display = 'block';
                loading.style.display = 'none';

                document.getElementById('prevBtn').onclick = onPrevPage;
                document.getElementById('nextBtn').onclick = onNextPage;

                pageNum = 1;
                renderPage(pageNum);

            } catch (err) {
                console.error("PDF Load Error:", err);
                loading.style.display = 'block';
                loading.style.color = '#ff6b6b';
                loading.innerText = 'Gagal memuat PDF: ' + err.message;
            }
        }

        function closePdfModal() {
            document.getElementById('pdfModal').style.display = "none";
            if (ctx) ctx.clearRect(0, 0, canvas.width, canvas.height);
            pdfDoc = null;
            pageNum = 1;
        }

        window.onclick = function (event) {
            if (event.target == document.getElementById('pdfModal')) closePdfModal();
        }
    </script>
    <!-- Toast Notification for Image Compression -->
    <div id="compressToast" class="no-print" style="position: fixed; bottom: 2rem; right: 2rem; background: #0f172a; color: white; padding: 0.875rem 1.25rem; border-radius: 0.75rem; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.3); display: none; align-items: center; gap: 0.75rem; font-size: 0.813rem; z-index: 99999; border: 1px solid rgba(255,255,255,0.1); opacity: 0; transition: opacity 0.2s ease, transform 0.2s ease; transform: translateY(10px);">
        <!-- Filled dynamically by JavaScript -->
    </div>
</body>

</html>
<?php ob_end_flush(); ?>



