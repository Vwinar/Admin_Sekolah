<?php
session_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'guru') {
    header('Location: ' . login_url());
    exit;
}

$user_id = $_SESSION['user_id'];
$success_msg = '';
$error_msg = '';
$allowed_statuses = ['Hadir', 'Sakit', 'Izin', 'Alpha'];

// Get current teacher's details
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$teacher = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$assigned_class = trim((string) ($teacher['assigned_class'] ?? ''));
$is_class_locked = ($assigned_class !== '');

// Wali kelas (assigned_class terisi) hanya boleh mengakses kelasnya sendiri;
// guru mapel (assigned_class kosong) tetap dapat memilih semua kelas.
$selected_class = $is_class_locked ? $assigned_class : trim((string) ($_GET['class'] ?? ''));
$selected_date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selected_date)) {
    $selected_date = date('Y-m-d');
}
$selected_subject = $_GET['subject'] ?? ($teacher['subject'] ?? '');

// Selected month for monthly recap & printing (defaults to selected_date's month)
$selected_month = $_GET['month'] ?? substr($selected_date, 0, 7);
if (!preg_match('/^\d{4}-\d{2}$/', $selected_month)) {
    $selected_month = substr($selected_date, 0, 7);
}
[$recap_year, $recap_month] = array_map('intval', explode('-', $selected_month));
if ($recap_month < 1 || $recap_month > 12) {
    $recap_year = (int) date('Y');
    $recap_month = (int) date('m');
    $selected_month = sprintf('%04d-%02d', $recap_year, $recap_month);
}
$days_in_month = (int) date('t', mktime(0, 0, 0, $recap_month, 1, $recap_year));

// Default print date: end of selected month (or today if current month)
$default_print_date = ($selected_month === date('Y-m'))
    ? date('Y-m-d')
    : sprintf('%04d-%02d-%02d', $recap_year, $recap_month, $days_in_month);
$print_date = $_GET['print_date'] ?? $default_print_date;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $print_date)) {
    $print_date = $default_print_date;
}

// Indonesian date helpers
$bulan_indo = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];
$formatted_month_year = ($bulan_indo[$recap_month] ?? '') . ' ' . $recap_year;
$pd_parts = explode('-', $print_date);
$formatted_print_date = (int) $pd_parts[2] . ' ' . ($bulan_indo[(int) $pd_parts[1]] ?? '') . ' ' . $pd_parts[0];

// Handle Student Management (Add/Edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $redirect_qs = http_build_query([
        'class' => $selected_class,
        'date' => $selected_date,
        'subject' => $selected_subject,
        'month' => $selected_month,
        'print_date' => $print_date,
    ]);

    if ($action === 'add_student') {
        $name = trim($_POST['student_name'] ?? '');
        $class = trim($_POST['student_class'] ?? '');
        if (!empty($teacher['assigned_class'])) {
            $class = $teacher['assigned_class'];
        }

        if ($name !== '' && $class !== '') {
            try {
                $stmt = $db->prepare("INSERT INTO students (name, class_name) VALUES (?, ?)");
                $stmt->execute([$name, $class]);
                $redirect_qs = http_build_query([
                    'class' => $class,
                    'date' => $selected_date,
                    'subject' => $selected_subject,
                    'month' => $selected_month,
                    'print_date' => $print_date,
                    'msg' => 'added',
                ]);
                header("Location: absen_siswa.php?$redirect_qs");
                exit;
            } catch (PDOException $e) {
                $error_msg = "Gagal menambah siswa. Silakan periksa kembali data dan coba lagi.";
                error_log("add_student error: " . $e->getMessage());
            }
        } else {
            $error_msg = "Nama siswa dan kelas wajib diisi.";
        }
    } elseif ($action === 'edit_student') {
        $id = (int) ($_POST['student_id'] ?? 0);
        $name = trim($_POST['student_name'] ?? '');
        $class = trim($_POST['student_class'] ?? '');

        if ($id > 0 && $name !== '' && $class !== '') {
            if (!empty($teacher['assigned_class'])) {
                $class = $teacher['assigned_class'];
            }
            try {
                if (!empty($teacher['assigned_class'])) {
                    $stmt = $db->prepare("UPDATE students SET name = ?, class_name = ? WHERE id = ? AND class_name = ?");
                    $stmt->execute([$name, $class, $id, $teacher['assigned_class']]);
                } else {
                    $stmt = $db->prepare("UPDATE students SET name = ?, class_name = ? WHERE id = ?");
                    $stmt->execute([$name, $class, $id]);
                }
                $redirect_qs = http_build_query([
                    'class' => $class,
                    'date' => $selected_date,
                    'subject' => $selected_subject,
                    'month' => $selected_month,
                    'print_date' => $print_date,
                    'msg' => 'edited',
                ]);
                header("Location: absen_siswa.php?$redirect_qs");
                exit;
            } catch (PDOException $e) {
                $error_msg = "Gagal memperbarui data siswa. Silakan coba lagi.";
                error_log("edit_student error: " . $e->getMessage());
            }
        } else {
            $error_msg = "Nama siswa dan kelas wajib diisi.";
        }
    }
}

// Handle Attendance Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    $class_post = $is_class_locked ? $assigned_class : trim($_POST['class_name'] ?? '');
    $date_post = trim($_POST['date'] ?? '');
    $subject_post = trim($_POST['subject'] ?? '');
    $attendance_data = $_POST['attendance'] ?? [];

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_post)) {
        $error_msg = "Format tanggal tidak valid.";
    } elseif ($date_post > date('Y-m-d')) {
        $error_msg = "Absensi tidak dapat diisi untuk tanggal di masa depan.";
    } else {
        try {
            $db->beginTransaction();

            foreach ($attendance_data as $student_id => $status) {
                $student_id = (int) $student_id;
                if (!in_array($status, $allowed_statuses, true)) {
                    continue;
                }
                if (!empty($teacher['assigned_class'])) {
                    $stOwn = $db->prepare("SELECT id FROM students WHERE id = ? AND class_name = ?");
                    $stOwn->execute([$student_id, $teacher['assigned_class']]);
                    if (!$stOwn->fetchColumn()) {
                        continue;
                    }
                }
                $check = $db->prepare("SELECT id FROM student_attendance WHERE student_id = ? AND date = ?");
                $check->execute([$student_id, $date_post]);
                $existing = $check->fetch();

                if ($existing) {
                    $update = $db->prepare("UPDATE student_attendance SET status = ?, subject = ?, teacher_id = ? WHERE id = ?");
                    $update->execute([$status, $subject_post, $user_id, $existing['id']]);
                } else {
                    $insert = $db->prepare("INSERT INTO student_attendance (student_id, date, status, subject, teacher_id) VALUES (?, ?, ?, ?, ?)");
                    $insert->execute([$student_id, $date_post, $status, $subject_post, $user_id]);
                }
            }

            $db->commit();
            $redirect_qs = http_build_query([
                'class' => $class_post,
                'date' => $date_post,
                'subject' => $subject_post,
                'month' => substr($date_post, 0, 7),
                'msg' => 'saved',
            ]);
            header("Location: absen_siswa.php?$redirect_qs");
            exit;
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $error_msg = "Gagal menyimpan data absensi. Silakan coba lagi.";
            error_log("save student_attendance error: " . $e->getMessage());
        }
    }
}

// Redirect messages
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'added') $success_msg = "Siswa berhasil ditambahkan.";
    if ($_GET['msg'] === 'edited') $success_msg = "Data siswa berhasil diperbarui.";
    if ($_GET['msg'] === 'saved') $success_msg = "Data absensi berhasil disimpan.";
}

// Fetch School Settings & Principal (Kepala Sekolah) for official print header & signatures
$settings = [];
try {
    $s_stmt = $db->query("SELECT * FROM settings LIMIT 1");
    $settings = $s_stmt ? ($s_stmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Exception $e) {}

$school_name = function_exists('resolve_tenant_school_name')
    ? resolve_tenant_school_name($db, $settings, 'Sekolah')
    : ($settings['school_name'] ?? 'Sekolah');
$school_city = trim((string) ($settings['school_city'] ?? ''));

$principal_name = '...........................';
$principal_nip = '';
try {
    $p_stmt = $db->query("SELECT full_name, nip FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1");
    $p_row = $p_stmt ? $p_stmt->fetch(PDO::FETCH_ASSOC) : null;
    if ($p_row && !empty($p_row['full_name'])) {
        $principal_name = $p_row['full_name'];
        $principal_nip = trim((string) ($p_row['nip'] ?? ''));
    }
} catch (Exception $e) {}

$teacher_name = $teacher['full_name'] ?? ($_SESSION['full_name'] ?? 'Guru');
$teacher_nip = trim((string) ($teacher['nip'] ?? ''));

// Fetch Master Data
$classes_data = $db->query("SELECT * FROM classes ORDER BY name ASC")->fetchAll();
$subjects_data = $db->query("SELECT * FROM subjects ORDER BY name ASC")->fetchAll();

// Get Students in Selected Class
$students = [];
if ($selected_class) {
    $stmt_students = $db->prepare("SELECT * FROM students WHERE class_name = ? ORDER BY name ASC");
    $stmt_students->execute([$selected_class]);
    $students = $stmt_students->fetchAll();
}

// Get Existing Attendance for Selected Date
$existing_attendance = [];
if ($selected_class && !empty($students)) {
    $student_ids = array_column($students, 'id');
    $placeholders = implode(',', array_fill(0, count($student_ids), '?'));
    $stmt_att = $db->prepare("SELECT student_id, status FROM student_attendance WHERE student_id IN ($placeholders) AND date = ?");
    $stmt_att->execute(array_merge($student_ids, [$selected_date]));
    while ($row = $stmt_att->fetch()) {
        $existing_attendance[$row['student_id']] = $row['status'];
    }
}

// Fetch Holidays for selected month (if table exists)
$month_holidays = [];
try {
    $month_start = sprintf('%04d-%02d-01', $recap_year, $recap_month);
    $month_end = sprintf('%04d-%02d-%02d', $recap_year, $recap_month, $days_in_month);
    $h_stmt = $db->prepare("SELECT holiday_date, description FROM holidays WHERE holiday_date BETWEEN ? AND ?");
    $h_stmt->execute([$month_start, $month_end]);
    while ($hr = $h_stmt->fetch(PDO::FETCH_ASSOC)) {
        $month_holidays[$hr['holiday_date']] = $hr['description'] ?? 'Libur';
    }
} catch (Exception $e) {}

// --- MONTHLY RECAP DATA (Full Month 1..days_in_month) ---
$monthly_data = [];
$month_recorded_days = 0;
if ($selected_class && !empty($students)) {
    $student_ids = array_column($students, 'id');
    $placeholders = implode(',', array_fill(0, count($student_ids), '?'));
    $month_start = sprintf('%04d-%02d-01', $recap_year, $recap_month);
    $month_end = sprintf('%04d-%02d-%02d', $recap_year, $recap_month, $days_in_month);

    $stmt_month = $db->prepare("
        SELECT student_id, date, status
        FROM student_attendance
        WHERE student_id IN ($placeholders)
        AND date BETWEEN ? AND ?
    ");
    $stmt_month->execute(array_merge($student_ids, [$month_start, $month_end]));
    $recorded_dates_map = [];
    while ($row = $stmt_month->fetch()) {
        $monthly_data[$row['student_id']][$row['date']] = $row['status'];
        $recorded_dates_map[$row['date']] = true;
    }
    $month_recorded_days = count($recorded_dates_map);
}

// Column daily totals
$daily_totals = [];
for ($d = 1; $d <= $days_in_month; $d++) {
    $daily_totals[$d] = ['H' => 0, 'S' => 0, 'I' => 0, 'A' => 0];
}
$grand_totals = ['Hadir' => 0, 'Sakit' => 0, 'Izin' => 0, 'Alpha' => 0];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <title>Absensi Siswa — <?= htmlspecialchars($school_name) ?></title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'IBM Plex Sans', system-ui, -apple-system, sans-serif;
            background: #f5f7f6;
            color: #131416;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.25rem;
            flex-wrap: wrap;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .header-title h1 {
            font-size: 1.375rem;
            font-weight: 600;
            color: #131416;
            margin: 0;
            letter-spacing: -0.02em;
        }

        .header-title p {
            font-size: 0.8125rem;
            color: #595d60;
            margin: 0.15rem 0 0 0;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .btn-flat {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            height: 36px;
            padding: 0 0.9rem;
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
        }

        .btn-flat-primary {
            background: #1b6c80;
            border-color: #1b6c80;
            color: #ffffff;
        }

        .btn-flat-primary:hover {
            background: #145363;
            border-color: #145363;
            color: #ffffff;
        }

        .btn-flat-accent {
            background: #e6f1f4;
            border-color: #b8d8e0;
            color: #134e5c;
        }

        .btn-flat-accent:hover {
            background: #d4e8ee;
            border-color: #9dcad6;
            color: #0e3a45;
        }

        .panel-card {
            background: #ffffff;
            border: 1px solid #e4e7e9;
            border-radius: 10px;
            padding: 1.15rem 1.25rem;
            margin-bottom: 1.25rem;
        }

        .panel-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.75rem;
            flex-wrap: wrap;
            padding-bottom: 0.875rem;
            margin-bottom: 1rem;
            border-bottom: 1px solid #eff1f2;
        }

        .panel-head h2 {
            font-size: 0.9375rem;
            font-weight: 600;
            color: #131416;
            margin: 0;
        }

        .panel-meta {
            font-size: 0.8125rem;
            color: #595d60;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 0.875rem;
            align-items: end;
        }

        .filter-grid .form-group {
            margin-bottom: 0;
        }

        .form-label {
            display: block;
            font-size: 0.8125rem;
            font-weight: 500;
            color: #595d60;
            margin-bottom: 0.35rem;
        }

        .form-control {
            width: 100%;
            height: 36px;
            padding: 0 0.7rem;
            border: 1px solid #cdced1;
            border-radius: 6px;
            font-size: 0.8125rem;
            color: #131416;
            background: #ffffff;
        }

        .form-control:focus {
            outline: none;
            border-color: #1b6c80;
        }

        .alert-flat {
            padding: 0.75rem 1rem;
            border-radius: 8px;
            font-size: 0.8125rem;
            font-weight: 500;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .alert-flat-success {
            background: #dcfae5;
            border: 1px solid #a7f3d0;
            color: #04250e;
        }

        .alert-flat-danger {
            background: #ffedea;
            border: 1px solid #fecaca;
            color: #831c1e;
        }

        /* Table styling (data-grid-craft) */
        .table-wrap {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .attendance-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.8125rem;
        }

        .attendance-table th,
        .attendance-table td {
            padding: 0.65rem 0.75rem;
            border-bottom: 1px solid #eff1f2;
            vertical-align: middle;
        }

        .attendance-table thead th {
            font-size: 0.75rem;
            font-weight: 500;
            color: #595d60;
            background: #ffffff;
            border-bottom: 1px solid #e4e7e9;
            white-space: nowrap;
            position: sticky;
            top: 0;
            z-index: 2;
        }

        .attendance-table tbody tr:hover td {
            background: #f4f6f8;
        }

        .num {
            font-variant-numeric: tabular-nums;
            text-align: center;
        }

        .status-radio-group {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .status-label {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            cursor: pointer;
            font-size: 0.8125rem;
            font-weight: 500;
            color: #131416;
        }

        .status-label input {
            accent-color: #1b6c80;
            cursor: pointer;
        }

        .status-hadir { color: #1e7b4f; }
        .status-sakit { color: #92400e; }
        .status-izin  { color: #134e5c; }
        .status-alpha { color: #c4242a; }

        /* Monthly Matrix Table */
        .matrix-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.75rem;
            min-width: 980px;
        }

        .matrix-table th,
        .matrix-table td {
            border: 1px solid #e4e7e9;
            padding: 0.35rem 0.25rem;
            text-align: center;
            vertical-align: middle;
        }

        .matrix-table thead th {
            background: #f4f6f8;
            color: #131416;
            font-weight: 600;
            font-size: 0.72rem;
            white-space: nowrap;
        }

        .matrix-table .col-no {
            width: 34px;
            min-width: 34px;
            position: sticky;
            left: 0;
            z-index: 3;
            background: #ffffff;
        }

        .matrix-table thead .col-no {
            background: #f4f6f8;
            z-index: 4;
        }

        .matrix-table .col-name {
            text-align: left;
            padding-left: 0.6rem;
            padding-right: 0.6rem;
            min-width: 175px;
            max-width: 240px;
            position: sticky;
            left: 34px;
            z-index: 3;
            background: #ffffff;
            border-right: 1px solid #cdced1;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .matrix-table thead .col-name {
            background: #f4f6f8;
            z-index: 4;
        }

        .matrix-table .col-day {
            width: 24px;
            min-width: 24px;
            font-variant-numeric: tabular-nums;
        }

        .matrix-table .col-sum {
            width: 30px;
            min-width: 30px;
            font-variant-numeric: tabular-nums;
            font-weight: 600;
        }

        .matrix-table .col-pct {
            width: 44px;
            min-width: 44px;
            font-variant-numeric: tabular-nums;
            font-weight: 600;
        }

        .matrix-table .is-sun {
            background: #ffedea !important;
            color: #831c1e !important;
        }

        .matrix-table .is-holiday {
            background: #e6f1f4 !important;
            color: #134e5c !important;
        }

        .cell-H { color: #1e7b4f; font-weight: 600; }
        .cell-S { color: #92400e; font-weight: 700; background: #fffbeb; }
        .cell-I { color: #134e5c; font-weight: 700; background: #e6f1f4; }
        .cell-A { color: #831c1e; font-weight: 700; background: #ffedea; }
        .cell-empty { color: #9aa0a6; }

        .matrix-table tfoot td {
            background: #f4f6f8;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            color: #131416;
        }

        .print-toolbar {
            display: flex;
            align-items: flex-end;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        .legend-row {
            display: flex;
            flex-wrap: wrap;
            gap: 0.875rem;
            font-size: 0.75rem;
            color: #595d60;
            margin-top: 0.75rem;
        }

        /* Print-only elements hidden on screen */
        .print-only {
            display: none;
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            inset: 0;
            background-color: rgba(19, 20, 22, 0.45);
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        .modal.show {
            display: flex;
        }

        .modal-content {
            background: #ffffff;
            padding: 1.5rem;
            border-radius: 10px;
            width: 100%;
            max-width: 460px;
            border: 1px solid #e4e7e9;
            box-shadow: 0 16px 40px rgba(0, 0, 0, 0.16);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.15rem;
        }

        .modal-title {
            font-size: 1.0625rem;
            font-weight: 600;
            color: #131416;
            margin: 0;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.4rem;
            line-height: 1;
            cursor: pointer;
            color: #595d60;
        }

        .empty-state {
            text-align: center;
            padding: 2.5rem 1.5rem;
            border: 1px dashed #cdced1;
            border-radius: 8px;
        }

        .empty-state h3 {
            font-size: 0.9375rem;
            font-weight: 600;
            color: #131416;
            margin: 0 0 0.35rem 0;
        }

        .empty-state p {
            font-size: 0.8125rem;
            color: #595d60;
            margin: 0;
        }

        .status-label .status-short {
            display: none;
        }

        @media (max-width: 768px) {
            .page-header {
                flex-wrap: nowrap;
                align-items: center;
                gap: 0.5rem;
                margin-bottom: 1rem;
            }

            .header-left {
                flex: 1;
                min-width: 0;
                gap: 0.6rem;
            }

            .header-title {
                min-width: 0;
            }

            .header-title h1 {
                font-size: 1.125rem;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .header-title p {
                display: none;
            }

            .header-actions {
                flex-wrap: nowrap;
                flex-shrink: 0;
                gap: 0.4rem;
            }

            /* Icon-only buttons on mobile */
            .btn-icon-mobile {
                width: 38px !important;
                min-width: 38px !important;
                height: 38px !important;
                padding: 0 !important;
                justify-content: center !important;
            }

            .btn-icon-mobile .btn-label {
                display: none !important;
            }

            .btn-icon-mobile i {
                margin: 0 !important;
                font-size: 0.9rem;
            }

            .panel-card {
                padding: 0.875rem;
                margin-bottom: 0.875rem;
                border-radius: 8px;
            }

            .panel-head {
                flex-wrap: nowrap;
                align-items: center;
                gap: 0.5rem;
                padding-bottom: 0.65rem;
                margin-bottom: 0.75rem;
            }

            .panel-head h2 {
                font-size: 0.875rem;
            }

            .panel-meta {
                font-size: 0.75rem;
            }

            /* Compact 2-column filter grid on mobile */
            .filter-grid {
                grid-template-columns: 1fr 1fr;
                gap: 0.6rem;
            }

            .filter-grid .form-group.filter-submit-group {
                grid-column: 1 / -1;
            }

            .form-label {
                font-size: 0.75rem;
                margin-bottom: 0.25rem;
            }

            .form-control {
                height: 38px;
                font-size: 0.8125rem;
            }

            /* Mobile stacked attendance cards with 1-thumb H / S / I / A tap buttons */
            .attendance-wrap {
                overflow-x: visible;
            }

            .attendance-table,
            .attendance-table tbody,
            .attendance-table tr,
            .attendance-table td {
                display: block;
                width: 100%;
            }

            .attendance-table thead {
                display: none;
            }

            .attendance-table tbody tr {
                display: grid;
                grid-template-columns: auto 1fr auto;
                grid-template-areas:
                    "no name edit"
                    "status status status";
                align-items: center;
                gap: 0.55rem 0.4rem;
                padding: 0.75rem 0;
                border-bottom: 1px solid #eff1f2;
            }

            .attendance-table tbody tr:last-child {
                border-bottom: none;
                padding-bottom: 0.25rem;
            }

            .attendance-table tbody tr:hover td {
                background: transparent;
            }

            .attendance-table td {
                padding: 0;
                border: none;
            }

            .attendance-table td.att-col-no {
                grid-area: no;
                font-size: 0.8125rem;
                font-weight: 600;
                color: #595d60;
                text-align: left;
                width: auto;
            }

            .attendance-table td.att-col-no::after {
                content: '.';
            }

            .attendance-table td.att-col-name {
                grid-area: name;
                font-size: 0.9rem;
                font-weight: 600;
                color: #131416;
                min-width: 0;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .attendance-table td.att-col-edit {
                grid-area: edit;
                text-align: right;
            }

            .attendance-table td.att-col-edit .btn-flat {
                width: 32px;
                height: 32px !important;
                padding: 0 !important;
                justify-content: center;
            }

            .attendance-table td.att-col-status {
                grid-area: status;
            }

            .status-radio-group {
                display: grid;
                grid-template-columns: repeat(4, 1fr);
                gap: 0.45rem;
            }

            .status-label {
                position: relative;
                justify-content: center;
                height: 42px;
                border-radius: 6px;
                border: 1px solid #d6d9dc;
                background: #ffffff;
                color: #595d60;
                font-size: 0.875rem;
                font-weight: 600;
                user-select: none;
                -webkit-tap-highlight-color: transparent;
                transition: background-color 0.12s ease, border-color 0.12s ease, color 0.12s ease;
            }

            .status-label .status-full {
                display: none;
            }

            .status-label .status-short {
                display: inline;
            }

            .status-label input.att-radio {
                position: absolute;
                opacity: 0;
                pointer-events: none;
            }

            .status-label.status-hadir:has(input:checked) {
                background: #dcfae5;
                border-color: #1e7b4f;
                color: #04250e;
            }

            .status-label.status-sakit:has(input:checked) {
                background: #fffbeb;
                border-color: #b45309;
                color: #92400e;
            }

            .status-label.status-izin:has(input:checked) {
                background: #e6f1f4;
                border-color: #1b6c80;
                color: #134e5c;
            }

            .status-label.status-alpha:has(input:checked) {
                background: #ffedea;
                border-color: #c4242a;
                color: #831c1e;
            }

            .save-att-bar {
                margin-top: 0.875rem !important;
            }

            .save-att-bar .btn-flat {
                width: 100%;
                height: 44px;
                justify-content: center;
                font-size: 0.875rem;
            }
        }

        /* =========================================================
           PRINT LAYOUT — LANDSCAPE A4 WITH KOP SURAT & 2 SIGNATURES
           ========================================================= */
        @page {
            size: A4 landscape;
            margin: 10mm 12mm;
        }

        @media print {
            body, html {
                background: #ffffff !important;
                color: #000000 !important;
                margin: 0 !important;
                padding: 0 !important;
                font-family: Arial, Helvetica, sans-serif !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .sidebar,
            .no-print,
            .modal {
                display: none !important;
            }

            .dashboard-layout {
                display: block !important;
                background: #ffffff !important;
                grid-template-columns: 1fr !important;
            }

            /* Hide mobile sidebar backdrop overlay that darkened the entire printed PDF */
            .dashboard-layout::before,
            .dashboard-layout::after {
                display: none !important;
                content: none !important;
                opacity: 0 !important;
                background: transparent !important;
            }

            .main-content {
                margin: 0 !important;
                padding: 0 !important;
                border: none !important;
                border-radius: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                min-height: 0 !important;
                background: #ffffff !important;
                box-shadow: none !important;
            }

            .print-only {
                display: block !important;
            }

            .print-header {
                text-align: center;
                border-bottom: 2px solid #000000;
                padding-bottom: 6px;
                margin-bottom: 10px;
            }

            .print-header h1 {
                font-size: 11pt;
                font-weight: 700;
                margin: 0;
                line-height: 1.25;
                color: #000000;
            }

            .print-header h2 {
                font-size: 13pt;
                font-weight: 700;
                margin: 2px 0;
                line-height: 1.2;
                color: #000000;
            }

            .print-header p {
                font-size: 9pt;
                font-weight: 600;
                margin: 4px 0 0 0;
                color: #000000;
            }

            .print-meta-bar {
                display: flex !important;
                justify-content: space-between;
                font-size: 9pt;
                margin-bottom: 6px;
                color: #000000;
            }

            .panel-card.print-container {
                border: none !important;
                padding: 0 !important;
                margin: 0 !important;
                border-radius: 0 !important;
                background: #ffffff !important;
            }

            .table-wrap {
                overflow: visible !important;
            }

            .matrix-table {
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100% !important;
                font-size: 6.75pt !important;
                border-collapse: collapse !important;
                table-layout: fixed !important;
                background: #ffffff !important;
            }

            .matrix-table th,
            .matrix-table td {
                border: 0.75pt solid #000000 !important;
                padding: 2.5px 0 !important;
                color: #000000 !important;
                position: static !important;
                background: #ffffff !important;
                text-align: center !important;
                line-height: 1.2 !important;
                overflow: hidden !important;
            }

            .matrix-table thead th {
                background: #f2f2f2 !important;
                font-size: 6.5pt !important;
                font-weight: 700 !important;
                white-space: nowrap !important;
            }

            .matrix-table .col-no {
                width: 2.6% !important;
                min-width: 0 !important;
                padding: 2px 0 !important;
                text-align: center !important;
            }

            .matrix-table .col-name {
                width: 17.4% !important;
                min-width: 0 !important;
                max-width: none !important;
                padding: 2px 4px !important;
                text-align: left !important;
                white-space: normal !important;
                word-break: break-word !important;
                border-right: 0.75pt solid #000000 !important;
            }

            .matrix-table .col-day {
                width: <?= number_format(64 / max(1, $days_in_month), 3, '.', '') ?>% !important;
                min-width: 0 !important;
                padding: 2px 0 !important;
            }

            .matrix-table .col-sum {
                width: 2.8% !important;
                min-width: 0 !important;
                padding: 2px 0 !important;
            }

            .matrix-table .col-pct {
                width: 4.8% !important;
                min-width: 0 !important;
                padding: 2px 1px !important;
                font-size: 6.25pt !important;
            }

            .matrix-table .is-sun {
                background: #fde8e8 !important;
            }

            .matrix-table .is-holiday {
                background: #e5eff2 !important;
            }

            .matrix-table .cell-S { background: #fef3c7 !important; }
            .matrix-table .cell-I { background: #e5eff2 !important; }
            .matrix-table .cell-A { background: #fde8e8 !important; }
            .matrix-table tfoot td { background: #f0f0f0 !important; }

            .legend-row {
                font-size: 7.5pt !important;
                color: #000000 !important;
                margin-top: 6px !important;
            }

            .print-signatures {
                display: flex !important;
                justify-content: space-between !important;
                align-items: flex-start !important;
                margin-top: 22px !important;
                padding: 0 28px !important;
                page-break-inside: avoid !important;
                font-size: 9pt !important;
                color: #000000 !important;
            }

            .sig-box {
                width: 240px;
                text-align: left;
                line-height: 1.4;
            }

            .sig-space {
                height: 54px;
            }

            .sig-name {
                font-weight: 700;
                text-decoration: underline;
            }
        }
    </style>
</head>

<body class="dashboard-page">
    <div class="dashboard-layout">
        <?php include '../layout/user_sidebar.php'; ?>

        <main class="main-content">
            <!-- Screen Header -->
            <header class="page-header no-print">
                <div class="header-left">
                    <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle Sidebar">
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>
                    <div class="header-title">
                        <h1>Absensi Siswa</h1>
                        <p>Input presensi harian dan cetak rekapitulasi kehadiran bulanan.</p>
                    </div>
                </div>
                <div class="header-actions">
                    <?php if ($selected_class && !empty($students)): ?>
                        <button type="button" class="btn-flat btn-flat-accent btn-icon-mobile" onclick="openPrintModal()" title="Cetak Rekap Bulanan" aria-label="Cetak Rekap Bulanan">
                            <i class="fas fa-print" aria-hidden="true"></i>
                            <span class="btn-label">Cetak Rekap Bulanan</span>
                        </button>
                    <?php endif; ?>
                    <button type="button" class="btn-flat btn-flat-primary btn-icon-mobile" onclick="openAddModal()" title="Tambah Siswa" aria-label="Tambah Siswa">
                        <i class="fas fa-plus" aria-hidden="true"></i>
                        <span class="btn-label">Tambah Siswa</span>
                    </button>
                </div>
            </header>

            <?php if ($success_msg): ?>
                <div class="alert-flat alert-flat-success no-print" role="status">
                    <i class="fas fa-check-circle" aria-hidden="true"></i>
                    <span><?= htmlspecialchars($success_msg) ?></span>
                </div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="alert-flat alert-flat-danger no-print" role="alert">
                    <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
                    <span><?= htmlspecialchars($error_msg) ?></span>
                </div>
            <?php endif; ?>

            <!-- Filter Bar -->
            <form method="GET" action="" class="panel-card no-print">
                <div class="filter-grid">
                    <div class="form-group">
                        <label class="form-label" for="filter_date">Tanggal input harian</label>
                        <input type="date" id="filter_date" name="date" class="form-control"
                            value="<?= htmlspecialchars($selected_date) ?>" max="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="filter_class">Kelas</label>
                        <?php if ($is_class_locked): ?>
                            <input type="hidden" name="class" value="<?= htmlspecialchars($assigned_class) ?>">
                            <input type="text" id="filter_class" class="form-control"
                                value="<?= htmlspecialchars($assigned_class) ?>" readonly
                                style="background: #f4f6f8; color: #595d60; cursor: not-allowed;"
                                title="Terkunci sesuai kelas binaan Anda">
                        <?php else: ?>
                            <select id="filter_class" name="class" class="form-control" onchange="this.form.submit()">
                                <option value="">-- Pilih Kelas --</option>
                                <?php foreach ($classes_data as $cls): ?>
                                    <option value="<?= htmlspecialchars($cls['name']) ?>" <?= $selected_class == $cls['name'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cls['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="filter_subject">Mata pelajaran</label>
                        <select id="filter_subject" name="subject" class="form-control">
                            <option value="">-- Semua / Opsional --</option>
                            <?php foreach ($subjects_data as $sub): ?>
                                <option value="<?= htmlspecialchars($sub['name']) ?>" <?= $selected_subject == $sub['name'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($sub['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="filter_month">Bulan rekap &amp; cetak</label>
                        <input type="month" id="filter_month" name="month" class="form-control"
                            value="<?= htmlspecialchars($selected_month) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="filter_print_date">Tanggal tanda tangan</label>
                        <input type="date" id="filter_print_date" name="print_date" class="form-control"
                            value="<?= htmlspecialchars($print_date) ?>">
                    </div>
                    <div class="form-group filter-submit-group">
                        <button type="submit" class="btn-flat btn-flat-primary" style="width: 100%; justify-content: center;">
                            Tampilkan
                        </button>
                    </div>
                </div>
            </form>

            <?php if ($selected_class && !empty($students)): ?>
                <!-- Daily Attendance Form (Hidden on Print) -->
                <form method="POST" action="" id="dailyAttendanceForm" class="no-print">
                    <div class="panel-card">
                        <div class="panel-head">
                            <div>
                                <h2>Input Absensi Harian — <?= htmlspecialchars($selected_class) ?></h2>
                                <span class="panel-meta">Tanggal: <?= htmlspecialchars($selected_date) ?><?= $selected_subject ? ' · ' . htmlspecialchars($selected_subject) : '' ?> · <?= count($students) ?> siswa</span>
                            </div>
                            <button type="button" class="btn-flat btn-icon-mobile" onclick="markAllPresent()" title="Tandai Semua Hadir" aria-label="Tandai Semua Hadir">
                                <i class="fas fa-check-double" aria-hidden="true"></i>
                                <span class="btn-label">Tandai Semua Hadir</span>
                            </button>
                        </div>

                        <input type="hidden" name="class_name" value="<?= htmlspecialchars($selected_class) ?>">
                        <input type="hidden" name="date" value="<?= htmlspecialchars($selected_date) ?>">
                        <input type="hidden" name="subject" value="<?= htmlspecialchars($selected_subject) ?>">

                        <div class="table-wrap attendance-wrap">
                            <table class="attendance-table">
                                <thead>
                                    <tr>
                                        <th style="width: 48px;" class="num">No</th>
                                        <th>Nama siswa</th>
                                        <th>Status kehadiran</th>
                                        <th style="width: 80px;" class="num">Ubah</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students as $index => $student): ?>
                                        <?php $status = $existing_attendance[$student['id']] ?? 'Hadir'; ?>
                                        <tr>
                                            <td class="num att-col-no" style="color: #595d60;"><?= $index + 1 ?></td>
                                            <td class="att-col-name" style="font-weight: 500; color: #131416;"><?= htmlspecialchars($student['name']) ?></td>
                                            <td class="att-col-status">
                                                <div class="status-radio-group">
                                                    <label class="status-label status-hadir">
                                                        <input type="radio" class="att-radio" data-status="Hadir" name="attendance[<?= $student['id'] ?>]" value="Hadir" <?= $status === 'Hadir' ? 'checked' : '' ?>>
                                                        <span class="status-full">Hadir</span><span class="status-short">H</span>
                                                    </label>
                                                    <label class="status-label status-sakit">
                                                        <input type="radio" class="att-radio" data-status="Sakit" name="attendance[<?= $student['id'] ?>]" value="Sakit" <?= $status === 'Sakit' ? 'checked' : '' ?>>
                                                        <span class="status-full">Sakit</span><span class="status-short">S</span>
                                                    </label>
                                                    <label class="status-label status-izin">
                                                        <input type="radio" class="att-radio" data-status="Izin" name="attendance[<?= $student['id'] ?>]" value="Izin" <?= $status === 'Izin' ? 'checked' : '' ?>>
                                                        <span class="status-full">Izin</span><span class="status-short">I</span>
                                                    </label>
                                                    <label class="status-label status-alpha">
                                                        <input type="radio" class="att-radio" data-status="Alpha" name="attendance[<?= $student['id'] ?>]" value="Alpha" <?= $status === 'Alpha' ? 'checked' : '' ?>>
                                                        <span class="status-full">Alpha</span><span class="status-short">A</span>
                                                    </label>
                                                </div>
                                            </td>
                                            <td class="num att-col-edit">
                                                <button type="button" class="btn-flat" style="height: 30px; padding: 0 0.55rem;"
                                                    title="Edit nama siswa" aria-label="Edit nama siswa"
                                                    onclick="openEditModal(<?= (int) $student['id'] ?>, <?= htmlspecialchars(json_encode($student['name']), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($student['class_name']), ENT_QUOTES) ?>)">
                                                    <i class="fas fa-pen" aria-hidden="true"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="save-att-bar" style="margin-top: 1rem; display: flex; justify-content: flex-end;">
                            <button type="submit" class="btn-flat btn-flat-primary">
                                <i class="fas fa-floppy-disk" aria-hidden="true"></i>
                                <span>Simpan Absensi</span>
                            </button>
                        </div>
                    </div>
                </form>

                <!-- MONTHLY RECAP & OFFICIAL PRINT SECTION -->
                <div class="panel-card print-container">
                    <!-- Print Header / Kop Surat (Print Only) -->
                    <div class="print-only print-header">
                        <?php if ($school_city !== ''): ?>
                            <h1>PEMERINTAH <?= htmlspecialchars(strtoupper($school_city)) ?></h1>
                        <?php endif; ?>
                        <h1>DINAS PENDIDIKAN</h1>
                        <h2><?= htmlspecialchars(strtoupper($school_name)) ?></h2>
                        <p>REKAPITULASI ABSENSI SISWA &mdash; BULAN <?= htmlspecialchars(strtoupper($formatted_month_year)) ?></p>
                    </div>

                    <div class="print-only print-meta-bar">
                        <span><strong>Kelas:</strong> <?= htmlspecialchars($selected_class) ?><?= $selected_subject ? ' &middot; <strong>Mapel:</strong> ' . htmlspecialchars($selected_subject) : '' ?></span>
                        <span><strong>Jumlah Siswa:</strong> <?= count($students) ?> &middot; <strong>Hari Terisi:</strong> <?= $month_recorded_days ?> hari</span>
                    </div>

                    <!-- Screen Header for Recap -->
                    <div class="panel-head no-print">
                        <div>
                            <h2>Rekapitulasi Bulanan — <?= htmlspecialchars($formatted_month_year) ?></h2>
                            <span class="panel-meta">Kelas <?= htmlspecialchars($selected_class) ?> · <?= count($students) ?> siswa · <?= $month_recorded_days ?> hari tercatat bulan ini</span>
                        </div>
                        <button type="button" class="btn-flat btn-flat-accent btn-icon-mobile" onclick="openPrintModal()" title="Cetak (A4 Landscape)" aria-label="Cetak (A4 Landscape)">
                            <i class="fas fa-print" aria-hidden="true"></i>
                            <span class="btn-label">Cetak (A4 Landscape)</span>
                        </button>
                    </div>

                    <div class="table-wrap">
                        <table class="matrix-table">
                            <thead>
                                <tr>
                                    <th rowspan="2" class="col-no">No</th>
                                    <th rowspan="2" class="col-name">Nama Siswa</th>
                                    <th colspan="<?= $days_in_month ?>">Tanggal (<?= htmlspecialchars($formatted_month_year) ?>)</th>
                                    <th colspan="4">Jumlah</th>
                                    <th rowspan="2" class="col-pct">%</th>
                                </tr>
                                <tr>
                                    <?php for ($d = 1; $d <= $days_in_month; $d++):
                                        $d_str = sprintf('%04d-%02d-%02d', $recap_year, $recap_month, $d);
                                        $is_sun = (date('N', strtotime($d_str)) == 7);
                                        $is_hol = isset($month_holidays[$d_str]);
                                        $cls_th = 'col-day' . ($is_sun ? ' is-sun' : ($is_hol ? ' is-holiday' : ''));
                                        $tip = $is_sun ? 'Hari Minggu' : ($is_hol ? $month_holidays[$d_str] : $d_str);
                                    ?>
                                        <th class="<?= $cls_th ?>" title="<?= htmlspecialchars($tip) ?>"><?= $d ?></th>
                                    <?php endfor; ?>
                                    <th class="col-sum" title="Hadir">H</th>
                                    <th class="col-sum" title="Sakit">S</th>
                                    <th class="col-sum" title="Izin">I</th>
                                    <th class="col-sum" title="Alpha">A</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $index => $student):
                                    $sid = $student['id'];
                                    $stats = ['Hadir' => 0, 'Sakit' => 0, 'Izin' => 0, 'Alpha' => 0];
                                ?>
                                    <tr>
                                        <td class="col-no num"><?= $index + 1 ?></td>
                                        <td class="col-name" title="<?= htmlspecialchars($student['name']) ?>">
                                            <?= htmlspecialchars($student['name']) ?>
                                        </td>
                                        <?php for ($d = 1; $d <= $days_in_month; $d++):
                                            $d_str = sprintf('%04d-%02d-%02d', $recap_year, $recap_month, $d);
                                            $is_sun = (date('N', strtotime($d_str)) == 7);
                                            $is_hol = isset($month_holidays[$d_str]);
                                            $st = $monthly_data[$sid][$d_str] ?? '';

                                            $symbol = '';
                                            $cell_cls = 'col-day';
                                            if ($st === 'Hadir') {
                                                $symbol = 'H';
                                                $cell_cls .= ' cell-H';
                                                $stats['Hadir']++;
                                                $daily_totals[$d]['H']++;
                                                $grand_totals['Hadir']++;
                                            } elseif ($st === 'Sakit') {
                                                $symbol = 'S';
                                                $cell_cls .= ' cell-S';
                                                $stats['Sakit']++;
                                                $daily_totals[$d]['S']++;
                                                $grand_totals['Sakit']++;
                                            } elseif ($st === 'Izin') {
                                                $symbol = 'I';
                                                $cell_cls .= ' cell-I';
                                                $stats['Izin']++;
                                                $daily_totals[$d]['I']++;
                                                $grand_totals['Izin']++;
                                            } elseif ($st === 'Alpha') {
                                                $symbol = 'A';
                                                $cell_cls .= ' cell-A';
                                                $stats['Alpha']++;
                                                $daily_totals[$d]['A']++;
                                                $grand_totals['Alpha']++;
                                            } elseif ($is_sun) {
                                                $symbol = '';
                                                $cell_cls .= ' is-sun';
                                            } elseif ($is_hol) {
                                                $symbol = 'L';
                                                $cell_cls .= ' is-holiday';
                                            } else {
                                                $symbol = '-';
                                                $cell_cls .= ' cell-empty';
                                            }
                                        ?>
                                            <td class="<?= $cell_cls ?>"><?= $symbol ?></td>
                                        <?php endfor;
                                            $total_entries = $stats['Hadir'] + $stats['Sakit'] + $stats['Izin'] + $stats['Alpha'];
                                            $pct = $total_entries > 0 ? number_format(($stats['Hadir'] / $total_entries) * 100, 0) . '%' : '-';
                                        ?>
                                        <td class="col-sum status-hadir"><?= $stats['Hadir'] ?></td>
                                        <td class="col-sum status-sakit"><?= $stats['Sakit'] ?></td>
                                        <td class="col-sum status-izin"><?= $stats['Izin'] ?></td>
                                        <td class="col-sum status-alpha"><?= $stats['Alpha'] ?></td>
                                        <td class="col-pct"><?= $pct ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="2" style="text-align: left; padding-left: 0.6rem;">Total hadir per hari</td>
                                    <?php for ($d = 1; $d <= $days_in_month; $d++):
                                        $d_str = sprintf('%04d-%02d-%02d', $recap_year, $recap_month, $d);
                                        $is_sun = (date('N', strtotime($d_str)) == 7);
                                        $is_hol = isset($month_holidays[$d_str]);
                                        $ft_cls = 'col-day' . ($is_sun ? ' is-sun' : ($is_hol ? ' is-holiday' : ''));
                                        $cnt_h = $daily_totals[$d]['H'];
                                    ?>
                                        <td class="<?= $ft_cls ?>"><?= $cnt_h > 0 ? $cnt_h : '-' ?></td>
                                    <?php endfor;
                                        $g_total = $grand_totals['Hadir'] + $grand_totals['Sakit'] + $grand_totals['Izin'] + $grand_totals['Alpha'];
                                        $g_pct = $g_total > 0 ? number_format(($grand_totals['Hadir'] / $g_total) * 100, 0) . '%' : '-';
                                    ?>
                                    <td class="col-sum"><?= $grand_totals['Hadir'] ?></td>
                                    <td class="col-sum"><?= $grand_totals['Sakit'] ?></td>
                                    <td class="col-sum"><?= $grand_totals['Izin'] ?></td>
                                    <td class="col-sum"><?= $grand_totals['Alpha'] ?></td>
                                    <td class="col-pct"><?= $g_pct ?></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <div class="legend-row">
                        <span><strong>Keterangan:</strong></span>
                        <span><strong>H</strong> = Hadir</span>
                        <span><strong>S</strong> = Sakit</span>
                        <span><strong>I</strong> = Izin</span>
                        <span><strong>A</strong> = Alpha</span>
                        <span><strong>L</strong> = Libur Nasional</span>
                        <span>Kolom merah = Hari Minggu</span>
                    </div>

                    <!-- Signatures: Kepala Sekolah (Left) & Guru / Wali Kelas (Right) -->
                    <div class="print-only print-signatures">
                        <div class="sig-box">
                            <p style="margin: 0;">Mengetahui,</p>
                            <p style="margin: 0;">Kepala Sekolah</p>
                            <div class="sig-space"></div>
                            <p class="sig-name" style="margin: 0;"><?= htmlspecialchars($principal_name) ?></p>
                            <p style="margin: 2px 0 0 0;">NIP. <?= htmlspecialchars($principal_nip !== '' ? $principal_nip : '...........................') ?></p>
                        </div>
                        <div class="sig-box">
                            <p id="printSignatureDateLine" style="margin: 0;"><?= $school_city !== '' ? htmlspecialchars($school_city) . ', ' : '' ?><?= htmlspecialchars($formatted_print_date) ?></p>
                            <p style="margin: 0;">Guru / Wali Kelas <?= htmlspecialchars($selected_class) ?></p>
                            <div class="sig-space"></div>
                            <p class="sig-name" style="margin: 0;"><?= htmlspecialchars($teacher_name) ?></p>
                            <p style="margin: 2px 0 0 0;">NIP. <?= htmlspecialchars($teacher_nip !== '' ? $teacher_nip : '...........................') ?></p>
                        </div>
                    </div>
                </div>

            <?php elseif ($selected_class): ?>
                <div class="panel-card empty-state">
                    <h3>Belum ada data siswa di kelas <?= htmlspecialchars($selected_class) ?></h3>
                    <p style="margin-bottom: 1rem;">Tambahkan siswa terlebih dahulu untuk mulai mengisi absensi dan mencetak rekap bulanan.</p>
                    <button type="button" class="btn-flat btn-flat-primary" onclick="openAddModal()">
                        <i class="fas fa-plus" aria-hidden="true"></i>
                        <span>Tambah Siswa</span>
                    </button>
                </div>
            <?php else: ?>
                <div class="panel-card empty-state">
                    <h3>Pilih kelas terlebih dahulu</h3>
                    <p>Pilih kelas pada filter di atas untuk menampilkan daftar siswa dan rekapitulasi bulanan.</p>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <!-- ADD / EDIT STUDENT MODAL -->
    <div id="studentModal" class="modal no-print" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle">Tambah Siswa</h3>
                <button type="button" class="modal-close" onclick="closeModal()" aria-label="Tutup">&times;</button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" id="formAction" value="add_student">
                <input type="hidden" name="student_id" id="studentId" value="">

                <div class="form-group" style="margin-bottom: 1rem;">
                    <label class="form-label" for="studentName">Nama lengkap siswa</label>
                    <input type="text" name="student_name" id="studentName" class="form-control" required
                        placeholder="Masukkan nama lengkap siswa">
                </div>

                <div class="form-group" style="margin-bottom: 1.25rem;">
                    <label class="form-label" for="studentClass">Kelas</label>
                    <select name="student_class" id="studentClass" class="form-control" required>
                        <option value="">-- Pilih Kelas --</option>
                        <?php foreach ($classes_data as $cls): ?>
                            <option value="<?= htmlspecialchars($cls['name']) ?>">
                                <?= htmlspecialchars($cls['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 0.5rem;">
                    <button type="button" class="btn-flat" onclick="closeModal()">Batal</button>
                    <button type="submit" class="btn-flat btn-flat-primary" id="modalSubmitBtn">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- PRINT SETTINGS MODAL (Manual Lokasi & Tanggal Tanda Tangan) -->
    <div id="printModal" class="modal no-print" role="dialog" aria-modal="true" aria-labelledby="printModalTitle">
        <div class="modal-content" style="max-width: 420px;">
            <div class="modal-header">
                <h3 class="modal-title" id="printModalTitle">Lokasi &amp; Tanggal Cetak</h3>
                <button type="button" class="modal-close" onclick="closePrintModal()" aria-label="Tutup">&times;</button>
            </div>
            <div class="form-group" style="margin-bottom: 0.875rem;">
                <label class="form-label" for="manualPrintCity">Lokasi / Tempat (opsional)</label>
                <input type="text" id="manualPrintCity" class="form-control"
                    value="<?= htmlspecialchars($school_city) ?>"
                    placeholder="Contoh: Warukulon">
            </div>
            <div class="form-group" style="margin-bottom: 0.875rem;">
                <label class="form-label" for="manualPrintDate">Tanggal tanda tangan</label>
                <input type="text" id="manualPrintDate" class="form-control"
                    value="<?= htmlspecialchars($formatted_print_date) ?>"
                    placeholder="Contoh: 28 Desember 2026">
            </div>
            <div style="background: #f4f6f8; border: 1px solid #e4e7e9; border-radius: 6px; padding: 0.6rem 0.75rem; font-size: 0.8125rem; color: #595d60; margin-bottom: 1.15rem;">
                Pratinjau baris tanda tangan:
                <div id="manualPrintPreview" style="color: #131416; font-weight: 600; margin-top: 0.2rem;"></div>
            </div>
            <div style="display: flex; justify-content: flex-end; gap: 0.5rem;">
                <button type="button" class="btn-flat" onclick="closePrintModal()">Batal</button>
                <button type="button" class="btn-flat btn-flat-primary" onclick="confirmAndPrint()">
                    <i class="fas fa-print" aria-hidden="true"></i>
                    <span>Cetak Sekarang</span>
                </button>
            </div>
        </div>
    </div>

    <script>
        const printModal = document.getElementById('printModal');
        const manualPrintCity = document.getElementById('manualPrintCity');
        const manualPrintDate = document.getElementById('manualPrintDate');
        const manualPrintPreview = document.getElementById('manualPrintPreview');
        const printSignatureDateLine = document.getElementById('printSignatureDateLine');
        const DEFAULT_PRINT_CITY = <?= json_encode($school_city) ?>;

        function formatPrintLine(city, dateText) {
            const c = (city || '').trim();
            const d = (dateText || '').trim();
            if (c && d) return `${c}, ${d}`;
            return c || d || '....................';
        }

        function updatePrintPreview() {
            if (!manualPrintPreview) return;
            manualPrintPreview.textContent = formatPrintLine(manualPrintCity.value, manualPrintDate.value);
        }

        function openPrintModal() {
            if (!printModal) {
                window.print();
                return;
            }
            if (!manualPrintCity.value.trim()) {
                const savedCity = localStorage.getItem('eduvay_print_city') || DEFAULT_PRINT_CITY || '';
                manualPrintCity.value = savedCity;
            }
            updatePrintPreview();
            printModal.classList.add('show');
            setTimeout(() => manualPrintCity.focus(), 50);
        }

        function closePrintModal() {
            if (printModal) printModal.classList.remove('show');
        }

        function confirmAndPrint() {
            const cityVal = (manualPrintCity.value || '').trim();
            const dateVal = (manualPrintDate.value || '').trim();
            if (cityVal) {
                localStorage.setItem('eduvay_print_city', cityVal);
            } else {
                localStorage.removeItem('eduvay_print_city');
            }
            if (printSignatureDateLine) {
                printSignatureDateLine.textContent = formatPrintLine(cityVal, dateVal);
            }
            closePrintModal();
            setTimeout(() => window.print(), 80);
        }

        if (manualPrintCity) manualPrintCity.addEventListener('input', updatePrintPreview);
        if (manualPrintDate) manualPrintDate.addEventListener('input', updatePrintPreview);
        if (printModal) {
            printModal.addEventListener('click', function (event) {
                if (event.target === printModal) closePrintModal();
            });
        }

        const modal = document.getElementById('studentModal');
        const modalTitle = document.getElementById('modalTitle');
        const formAction = document.getElementById('formAction');
        const studentId = document.getElementById('studentId');
        const studentName = document.getElementById('studentName');
        const studentClass = document.getElementById('studentClass');
        const modalSubmitBtn = document.getElementById('modalSubmitBtn');

        function openAddModal() {
            modalTitle.textContent = "Tambah Siswa";
            formAction.value = "add_student";
            studentId.value = "";
            studentName.value = "";
            studentClass.value = <?= json_encode($selected_class) ?> || "";
            modalSubmitBtn.textContent = "Tambah Siswa";
            modal.classList.add('show');
            setTimeout(() => studentName.focus(), 50);
        }

        function openEditModal(id, name, className) {
            modalTitle.textContent = "Edit Data Siswa";
            formAction.value = "edit_student";
            studentId.value = id;
            studentName.value = name;
            studentClass.value = className;
            modalSubmitBtn.textContent = "Simpan Perubahan";
            modal.classList.add('show');
            setTimeout(() => studentName.focus(), 50);
        }

        function closeModal() {
            modal.classList.remove('show');
        }

        function markAllPresent() {
            document.querySelectorAll('.att-radio[data-status="Hadir"]').forEach(r => {
                r.checked = true;
            });
        }

        modal.addEventListener('click', function (event) {
            if (event.target === modal) closeModal();
        });

        // Sidebar toggle (mobile defaults closed with ☰ icon, X only when open)
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        const dashboardLayout = document.querySelector('.dashboard-layout');

        function syncToggleIcon() {
            if (!sidebarToggle || !dashboardLayout) return;
            const isMobile = window.innerWidth <= 768;
            const isCollapsed = dashboardLayout.classList.contains('sidebar-collapsed');
            sidebarToggle.classList.toggle('active', isMobile ? !isCollapsed : false);
        }

        if (window.innerWidth <= 768) {
            dashboardLayout.classList.add('sidebar-collapsed');
        } else if (localStorage.getItem('sidebarCollapsed') === 'true') {
            dashboardLayout.classList.add('sidebar-collapsed');
        }
        syncToggleIcon();

        sidebarToggle.addEventListener('click', function () {
            dashboardLayout.classList.toggle('sidebar-collapsed');
            if (window.innerWidth > 768) {
                localStorage.setItem('sidebarCollapsed', dashboardLayout.classList.contains('sidebar-collapsed'));
            }
            syncToggleIcon();
        });

        document.addEventListener('click', function (event) {
            if (window.innerWidth <= 768 && sidebar && sidebarToggle) {
                if (!sidebar.contains(event.target) && !sidebarToggle.contains(event.target)) {
                    if (!dashboardLayout.classList.contains('sidebar-collapsed')) {
                        dashboardLayout.classList.add('sidebar-collapsed');
                        syncToggleIcon();
                    }
                }
            }
        });

        window.addEventListener('resize', syncToggleIcon);
    </script>
</body>

</html>
