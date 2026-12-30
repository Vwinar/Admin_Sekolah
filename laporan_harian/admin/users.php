<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . login_url());
    exit;
}

$success = '';
$error = '';

// Handle Delete User (with cascade delete)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $user_id_to_delete = $_POST['user_id'] ?? 0;
    if ($user_id_to_delete) {
        try {
            // Start transaction for cascade delete
            $db->beginTransaction();

            // Get user info before deletion
            $userInfo = $db->prepare("SELECT username, full_name, role, assigned_class FROM users WHERE id = ?");
            $userInfo->execute([$user_id_to_delete]);
            $user = $userInfo->fetch();

            $deletedInfo = [];

            // Delete related data in correct order
            // 1. Delete reports
            $stmt1 = $db->prepare("DELETE FROM reports WHERE user_id = ?");
            $stmt1->execute([$user_id_to_delete]);
            $deletedReports = $stmt1->rowCount();

            // 2. Delete attendance records
            $stmt2 = $db->prepare("DELETE FROM attendance WHERE user_id = ?");
            $stmt2->execute([$user_id_to_delete]);
            $deletedAttendance = $stmt2->rowCount();

            // 3. Delete izin/permission records
            $stmt3 = $db->prepare("DELETE FROM izin WHERE user_id = ?");
            $stmt3->execute([$user_id_to_delete]);
            $deletedIzin = $stmt3->rowCount();

            // 4. Delete student attendance recorded by this teacher
            $stmt4 = $db->prepare("DELETE FROM student_attendance WHERE teacher_id = ?");
            $stmt4->execute([$user_id_to_delete]);
            $deletedStudentAttendance = $stmt4->rowCount();
            if ($deletedStudentAttendance > 0)
                $deletedInfo[] = "$deletedStudentAttendance absensi siswa";

            // === DELETE FROM JOURNAL DATABASE ===
            try {
                $journalDbFile = __DIR__ . '/../Journal/journal.db';
                if (file_exists($journalDbFile)) {
                    $journalPdo = new PDO('sqlite:' . $journalDbFile);
                    $journalPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                    $journalPdo->beginTransaction();

                    // Delete journal entries
                    $stmtJ1 = $journalPdo->prepare("DELETE FROM journal_entries WHERE user_id = ?");
                    $stmtJ1->execute([$user_id_to_delete]);
                    $deletedJEntries = $stmtJ1->rowCount();
                    if ($deletedJEntries > 0)
                        $deletedInfo[] = "$deletedJEntries jurnal";

                    // Delete templates
                    $stmtJ2 = $journalPdo->prepare("DELETE FROM templates WHERE user_id = ?");
                    $stmtJ2->execute([$user_id_to_delete]);
                    $deletedTemplates = $stmtJ2->rowCount();
                    if ($deletedTemplates > 0)
                        $deletedInfo[] = "$deletedTemplates template";

                    // Delete schedules
                    $stmtJ3 = $journalPdo->prepare("DELETE FROM schedules WHERE user_id = ?");
                    $stmtJ3->execute([$user_id_to_delete]);
                    $deletedSchedules = $stmtJ3->rowCount();
                    if ($deletedSchedules > 0)
                        $deletedInfo[] = "$deletedSchedules jadwal";

                    $journalPdo->commit();
                }
            } catch (Exception $e) {
                if (isset($journalPdo) && $journalPdo->inTransaction()) {
                    $journalPdo->rollBack();
                }
            }

            // === DELETE FROM LINUM DATABASE ===
            try {
                $linumDbFile = __DIR__ . '/../linum/database.sqlite';
                if (file_exists($linumDbFile)) {
                    $linumPdo = new PDO('sqlite:' . $linumDbFile);
                    $linumPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                    $linumPdo->beginTransaction();

                    // Delete literasi entries
                    $stmtL1 = $linumPdo->prepare("DELETE FROM literasi WHERE user_id = ?");
                    $stmtL1->execute([$user_id_to_delete]);
                    $deletedLiterasi = $stmtL1->rowCount();
                    if ($deletedLiterasi > 0)
                        $deletedInfo[] = "$deletedLiterasi literasi";

                    // Delete summaries
                    $stmtL2 = $linumPdo->prepare("DELETE FROM summaries WHERE user_id = ?");
                    $stmtL2->execute([$user_id_to_delete]);
                    $deletedSummaries = $stmtL2->rowCount();
                    if ($deletedSummaries > 0)
                        $deletedInfo[] = "$deletedSummaries rangkuman";

                    $linumPdo->commit();
                }
            } catch (Exception $e) {
                if (isset($linumPdo) && $linumPdo->inTransaction()) {
                    $linumPdo->rollBack();
                }
            }

            // 5. Delete from students table and all related student data if applicable
            if ($user && $user['role'] == 'siswa') {
                $stmtGetStudent = $db->prepare("SELECT id FROM students WHERE name = ? AND class_name = ?");
                $stmtGetStudent->execute([$user['full_name'], $user['assigned_class'] ?? '']);
                $student = $stmtGetStudent->fetch();

                if ($student) {
                    $studentId = $student['id'];
                    $studentTables = [
                        'student_attendance' => 'absensi siswa',
                        'student_notes' => 'catatan siswa',
                        'student_health' => 'kesehatan siswa',
                        'consultations' => 'konsultasi',
                        'student_activities' => 'kegiatan ekstrakurikuler',
                        'student_details' => 'detail siswa',
                        'student_grades' => 'nilai siswa',
                        'student_mutation' => 'mutasi siswa'
                    ];

                    foreach ($studentTables as $table => $label) {
                        try {
                            $stmtDelRelated = $db->prepare("DELETE FROM {$table} WHERE student_id = ?");
                            $stmtDelRelated->execute([$studentId]);
                            $deletedCount = $stmtDelRelated->rowCount();
                            if ($deletedCount > 0) {
                                $deletedInfo[] = "$deletedCount data $label";
                            }
                        } catch (Exception $e) {}
                    }

                    $stmtDelStudent = $db->prepare("DELETE FROM students WHERE id = ?");
                    $stmtDelStudent->execute([$studentId]);
                    $deletedStudents = $stmtDelStudent->rowCount();
                    if ($deletedStudents > 0)
                        $deletedInfo[] = "$deletedStudents data siswa";
                }
            }

            // 6. Finally, delete the user
            $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$user_id_to_delete]);

            // Commit transaction
            $db->commit();

            if (!empty($user['username'])) {
                release_global_username((string)$user['username'], $_SESSION['school_id'] ?? null, (int)$user_id_to_delete);
            }

            if ($deletedReports > 0)
                $deletedInfo[] = "$deletedReports laporan";
            if ($deletedAttendance > 0)
                $deletedInfo[] = "$deletedAttendance absensi";
            if ($deletedIzin > 0)
                $deletedInfo[] = "$deletedIzin izin";

            $success = "User " . htmlspecialchars($user['full_name']) . " berhasil dihapus.";
            if (!empty($deletedInfo)) {
                $success .= " Terhapus juga: " . implode(", ", $deletedInfo) . ".";
            }

        } catch (Exception $e) {
            $db->rollBack();
            if (isset($journalPdo) && $journalPdo->inTransaction()) {
                $journalPdo->rollBack();
            }
            if (isset($linumPdo) && $linumPdo->inTransaction()) {
                $linumPdo->rollBack();
            }
            $error = "Gagal menghapus user: " . $e->getMessage();
        }
    }
}

// Handle Edit/Update User
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $user_id_to_edit = $_POST['user_id'] ?? 0;
    $username = trim($_POST['username'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $assigned_class = trim($_POST['assigned_class'] ?? '');
    $role = trim($_POST['role'] ?? '');
    $nip = trim($_POST['nip'] ?? '');
    $new_password = $_POST['password'] ?? '';
    $gender = $_POST['gender'] ?? '';
    $ekstrakurikuler = $_POST['ekstrakurikuler'] ?? [];
    $auto_absen = ($role === 'guru' && !empty($_POST['auto_absen'])) ? 1 : 0;
    $exempt_foto = ($role === 'guru' && !empty($_POST['exempt_foto'])) ? 1 : 0;
    $exempt_foto_until_raw = trim((string) ($_POST['exempt_foto_until'] ?? ''));
    $exempt_foto_until = ($exempt_foto && preg_match('/^\d{4}-\d{2}-\d{2}$/', $exempt_foto_until_raw)) ? $exempt_foto_until_raw : null;

    if ($user_id_to_edit) {
        $current_school = $_SESSION['school_id'] ?? null;
        $reservation = ['reserved_new' => false];
        try {
            $stmtOldUser = $db->prepare("SELECT username FROM users WHERE id = ?");
            $stmtOldUser->execute([$user_id_to_edit]);
            $oldUsername = $stmtOldUser->fetchColumn() ?: null;

            $reservation = reserve_global_username($username, $current_school, (int)$user_id_to_edit);
            if (!$reservation['ok']) {
                $error = $reservation['message'];
            } else {
                $db->beginTransaction();

                if ($new_password !== '') {
                    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $db->prepare("UPDATE users SET username = ?, password = ?, role = ?, full_name = ?, subject = ?, assigned_class = ?, nip = ?, auto_absen = ?, exempt_foto = ?, exempt_foto_until = ? WHERE id = ?");
                    $stmt->execute([$username, $hashed, $role, $full_name, $subject, $assigned_class, $nip, $auto_absen, $exempt_foto, $exempt_foto_until, $user_id_to_edit]);
                } else {
                    $stmt = $db->prepare("UPDATE users SET username = ?, role = ?, full_name = ?, subject = ?, assigned_class = ?, nip = ?, auto_absen = ?, exempt_foto = ?, exempt_foto_until = ? WHERE id = ?");
                    $stmt->execute([$username, $role, $full_name, $subject, $assigned_class, $nip, $auto_absen, $exempt_foto, $exempt_foto_until, $user_id_to_edit]);
                }

                // Jika role siswa, update student_details dan activities
                if ($role === 'siswa') {
                    $stmtGetStudent = $db->prepare("SELECT id FROM students WHERE name = ? AND class_name = ?");
                    $stmtGetStudent->execute([$full_name, $assigned_class]);
                    $student = $stmtGetStudent->fetch();

                    if ($student) {
                        $studentId = $student['id'];

                        if (!empty($gender)) {
                            $checkDetail = $db->prepare("SELECT COUNT(*) FROM student_details WHERE student_id = ?");
                            $checkDetail->execute([$studentId]);
                            if ($checkDetail->fetchColumn() > 0) {
                                $stmtUpdateDetail = $db->prepare("UPDATE student_details SET gender = ? WHERE student_id = ?");
                                $stmtUpdateDetail->execute([$gender, $studentId]);
                            } else {
                                $stmtInsertDetail = $db->prepare("INSERT INTO student_details (student_id, gender) VALUES (?, ?)");
                                $stmtInsertDetail->execute([$studentId, $gender]);
                            }
                        }

                        $stmtDelActivity = $db->prepare("DELETE FROM student_activities WHERE student_id = ?");
                        $stmtDelActivity->execute([$studentId]);

                        if (!empty($ekstrakurikuler)) {
                            $stmtActivity = $db->prepare("INSERT INTO student_activities (student_id, activity_name, role) VALUES (?, ?, ?)");
                            foreach ($ekstrakurikuler as $activity) {
                                $stmtActivity->execute([$studentId, $activity, 'Anggota']);
                            }
                        }
                    }
                }

                $db->commit();
                finalize_global_username($username, $current_school, (int)$user_id_to_edit, $oldUsername);
                $success = "User berhasil diperbarui.";
            }
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if (!empty($reservation['reserved_new'])) {
                release_global_username($username, $current_school, (int)$user_id_to_edit);
            }
            $error = "Gagal memperbarui user: " . $e->getMessage();
        }
    }
}

// Handle Add User
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $full_name = trim($_POST['full_name'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $assigned_class = trim($_POST['assigned_class'] ?? '');
    $role = trim($_POST['role'] ?? '');
    $nip = trim($_POST['nip'] ?? '');
    $gender = $_POST['gender'] ?? '';
    $ekstrakurikuler = $_POST['ekstrakurikuler'] ?? [];
    $auto_absen = ($role === 'guru' && !empty($_POST['auto_absen'])) ? 1 : 0;
    $exempt_foto = ($role === 'guru' && !empty($_POST['exempt_foto'])) ? 1 : 0;
    $exempt_foto_until_raw = trim((string) ($_POST['exempt_foto_until'] ?? ''));
    $exempt_foto_until = ($exempt_foto && preg_match('/^\d{4}-\d{2}-\d{2}$/', $exempt_foto_until_raw)) ? $exempt_foto_until_raw : null;

    $current_school = $_SESSION['school_id'] ?? null;
    $reservation = reserve_global_username($username, $current_school);
    if (!$reservation['ok']) {
        $error = $reservation['message'];
    } else {
        try {
            $db->beginTransaction();

            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("INSERT INTO users (username, password, role, full_name, subject, assigned_class, nip, auto_absen, exempt_foto, exempt_foto_until) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$username, $hashed, $role, $full_name, $subject, $assigned_class, $nip, $auto_absen, $exempt_foto, $exempt_foto_until]);
            $userId = (int)$db->lastInsertId();

            if ($role === 'siswa') {
                $stmtStudent = $db->prepare("INSERT INTO students (name, class_name) VALUES (?, ?)");
                $stmtStudent->execute([$full_name, $assigned_class]);
                $studentId = $db->lastInsertId();

                if (!empty($gender)) {
                    $stmtDetail = $db->prepare("INSERT INTO student_details (student_id, gender) VALUES (?, ?)");
                    $stmtDetail->execute([$studentId, $gender]);
                }

                if (!empty($ekstrakurikuler)) {
                    $stmtActivity = $db->prepare("INSERT INTO student_activities (student_id, activity_name, role) VALUES (?, ?, ?)");
                    foreach ($ekstrakurikuler as $activity) {
                        $stmtActivity->execute([$studentId, $activity, 'Anggota']);
                    }
                }
            }

            $db->commit();
            finalize_global_username($username, $current_school, $userId);
            $success = "User berhasil ditambahkan.";
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if (!empty($reservation['reserved_new'])) {
                release_global_username($username, $current_school, 0);
            }
            $error = "Gagal menambahkan user: " . $e->getMessage();
        }
    }
}

// Fetch Users with Student Data
$usersQuery = "
    SELECT 
        u.*,
        s.id as student_id,
        sd.gender,
        GROUP_CONCAT(DISTINCT sa.activity_name) as ekstrakurikuler
    FROM users u
    LEFT JOIN students s ON u.full_name = s.name AND u.assigned_class = s.class_name
    LEFT JOIN student_details sd ON s.id = sd.student_id
    LEFT JOIN student_activities sa ON s.id = sa.student_id
    WHERE u.role != 'superadmin'
    GROUP BY u.id
    ORDER BY u.role ASC, u.full_name ASC
";
$users = $db->query($usersQuery)->fetchAll();

// Fetch Master Data
$subjects = $db->query("SELECT * FROM subjects ORDER BY name")->fetchAll();
$classes = $db->query("SELECT * FROM classes ORDER BY name")->fetchAll();

// Calculate User KPI Summary
$kpi_total = count($users);
$kpi_guru = 0;
$kpi_siswa = 0;
$kpi_admin = 0;

foreach ($users as $u) {
    $r = strtolower($u['role'] ?? '');
    if ($r === 'guru') $kpi_guru++;
    elseif ($r === 'siswa') $kpi_siswa++;
    elseif ($r === 'admin') $kpi_admin++;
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
        return strtoupper($initials ?: 'US');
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
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <title>Manajemen Pengguna</title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --radius-md: 0.375rem;
            --brand-green-deep: #131416;
            --brand-green-medium: #1b6c80;
            --brand-green-soft: #e6f1f4;
            --brand-green-border: #b8d8e0;
            --border-color: #e4e7e9;
            --surface-color: #ffffff;
            --bg-muted: #f5f7f6;
            --text-heading: #131416;
            --text-body: #131416;
            --text-muted: #64748b;
        }

        body {
            font-family: 'IBM Plex Sans', sans-serif;
            background-color: #f8fafc;
            color: var(--text-body);
        }

        /* Enforce Radius MD everywhere */
        .card,
        .btn,
        .badge,
        .chip-btn,
        .btn-action,
        .kpi-card,
        .filter-tab,
        .search-input,
        .form-control,
        .modal-box,
        .modal-content,
        .alert,
        .tag-chip {
            border-radius: var(--radius-md) !important;
        }

        /* ── Header Styling ── */
        .users-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .users-header-left {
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
            border-radius: var(--radius-md);
            flex-shrink: 0;
        }

        .icon-total { background: #f1f5f9; color: #475569; }
        .icon-guru { background: #ecfdf5; color: #059669; }
        .icon-siswa { background: #eff6ff; color: #2563eb; }
        .icon-admin { background: #e6f1f4; color: #134e5c; }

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

        /* ── Two Column Layout (Table & Add Form) ── */
        .users-main-layout {
            display: grid;
            grid-template-columns: minmax(0, 2.3fr) minmax(320px, 1fr);
            gap: 1.5rem;
            align-items: start;
            margin-bottom: 2rem;
        }

        .users-main-layout > * {
            min-width: 0;
        }

        /* ── Toolbar: Filter & Search ── */
        .users-toolbar {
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
            gap: 0.4rem;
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
            min-width: 240px;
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

        /* ── Users Data Table Card ── */
        .table-card {
            background: #ffffff;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            overflow: hidden;
            box-shadow: 0 2px 8px -2px rgba(15, 23, 42, 0.05);
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        table.users-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            text-align: left;
        }

        table.users-table thead th {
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

        table.users-table tbody tr {
            border-bottom: 1px solid #f1f5f9;
            transition: background-color 0.15s ease;
        }

        table.users-table tbody tr:hover {
            background-color: #f8fafc;
        }

        table.users-table tbody td {
            padding: 0.875rem 1rem;
            vertical-align: middle;
            font-size: 0.813rem;
            color: var(--text-body);
            border-bottom: 1px solid #f1f5f9;
        }

        table.users-table tbody tr:last-child td {
            border-bottom: none;
        }

        /* ── Table Cells Components ── */
        .user-cell {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .user-avatar {
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: var(--radius-md);
            font-weight: 800;
            font-size: 0.813rem;
            flex-shrink: 0;
        }

        .avatar-guru { background: #ecfdf5; border: 1px solid #a7f3d0; color: #047857; }
        .avatar-siswa { background: #eff6ff; border: 1px solid #bfdbfe; color: #1d4ed8; }
        .avatar-admin { background: #e6f1f4; border: 1px solid #b8d8e0; color: #134e5c; }

        .user-name-box {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 700;
            color: var(--text-heading);
            line-height: 1.3;
        }

        .user-username {
            font-size: 0.72rem;
            color: var(--text-muted);
            font-family: monospace;
        }

        /* ── Role & Gender Badges ── */
        .role-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.25rem 0.65rem;
            font-size: 0.72rem;
            font-weight: 700;
            line-height: 1.2;
            white-space: nowrap;
        }

        .role-badge-guru { background-color: #ecfdf5; border: 1px solid #a7f3d0; color: #059669; }
        .role-badge-siswa { background-color: #eff6ff; border: 1px solid #bfdbfe; color: #1d4ed8; }
        .role-badge-admin { background-color: #e6f1f4; border: 1px solid #b8d8e0; color: #134e5c; }

        .gender-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.2rem 0.55rem;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .gender-l { background-color: #eff6ff; border: 1px solid #bfdbfe; color: #2563eb; }
        .gender-p { background-color: #fff1f2; border: 1px solid #fecdd3; color: #be123c; }

        .ekstra-chip {
            display: inline-block;
            background: #f1f5f9;
            color: #334155;
            border: 1px solid #e2e8f0;
            font-size: 0.6875rem;
            font-weight: 600;
            padding: 0.15rem 0.45rem;
            border-radius: var(--radius-md);
            margin: 0.1rem;
        }

        /* ── Action Buttons ── */
        .action-cell {
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.35rem 0.7rem;
            font-size: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s ease;
            outline: none;
            border: 1px solid transparent;
        }

        .btn-edit-action {
            background-color: #f1f5f9;
            color: #334155;
            border-color: #cbd5e1;
        }

        .btn-edit-action:hover {
            background-color: #e2e8f0;
            color: #0f172a;
            transform: translateY(-1px);
        }

        .btn-delete-action {
            background-color: #fef2f2;
            color: #dc2626;
            border-color: #fecaca;
        }

        .btn-delete-action:hover {
            background-color: #fee2e2;
            border-color: #fca5a5;
            color: #991b1b;
            transform: translateY(-1px);
        }

        /* ── Add User Card ── */
        .add-user-card {
            background: #ffffff;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            padding: 1.5rem;
            box-shadow: 0 2px 8px -2px rgba(15, 23, 42, 0.05);
            position: sticky;
            top: 1.5rem;
        }

        .add-user-header {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            padding-bottom: 1rem;
            margin-bottom: 1.25rem;
            border-bottom: 1px solid #f1f5f9;
        }

        .add-user-header i {
            color: var(--brand-green-medium);
            font-size: 1.15rem;
        }

        .add-user-header h3 {
            font-size: 1rem;
            font-weight: 800;
            color: var(--text-heading);
            margin: 0;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-label {
            display: block;
            font-size: 0.78rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 0.35rem;
        }

        .form-control {
            width: 100%;
            padding: 0.55rem 0.85rem;
            border: 1px solid var(--border-color);
            background: #ffffff;
            font-size: 0.813rem;
            color: var(--text-heading);
            outline: none;
            transition: border-color 0.15s, box-shadow 0.15s;
        }

        .form-control:focus {
            border-color: var(--brand-green-medium);
            box-shadow: 0 0 0 3px rgba(21, 128, 61, 0.12);
        }

        .btn-submit-brand {
            width: 100%;
            background-color: var(--brand-green-deep);
            color: #ffffff;
            border: 1px solid var(--brand-green-deep);
            font-weight: 700;
            font-size: 0.875rem;
            padding: 0.65rem 1rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            cursor: pointer;
            transition: all 0.15s ease;
            box-shadow: 0 2px 6px rgba(13, 69, 20, 0.25);
            margin-top: 0.5rem;
        }

        .btn-submit-brand:hover {
            background-color: var(--brand-green-medium);
            border-color: var(--brand-green-medium);
            transform: translateY(-1px);
        }

        /* ── Modal Dialogs ── */
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(19, 20, 22, 0.45);
            align-items: center;
            justify-content: center;
            padding: 1rem;
            z-index: 9999;
        }

        .modal-content {
            background: #ffffff;
            border-radius: var(--radius-md);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 480px;
            padding: 1.75rem;
            border: 1px solid var(--border-color);
            position: relative;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-buttons {
            display: flex;
            justify-content: flex-end;
            gap: 0.75rem;
            margin-top: 1.5rem;
        }

        .btn-cancel {
            background: #ffffff;
            border: 1px solid var(--border-color);
            color: #475569;
            font-weight: 600;
            font-size: 0.813rem;
            cursor: pointer;
            padding: 0.5rem 1.25rem;
            border-radius: var(--radius-md);
            transition: all 0.15s ease;
        }

        .btn-cancel:hover {
            background: #f1f5f9;
        }

        .btn-confirm {
            background-color: #dc2626;
            border: 1px solid #dc2626;
            color: white;
            font-weight: 600;
            font-size: 0.813rem;
            cursor: pointer;
            padding: 0.5rem 1.25rem;
            border-radius: var(--radius-md);
            box-shadow: 0 4px 6px -1px rgba(220, 38, 38, 0.2);
            transition: all 0.15s ease;
        }

        .btn-confirm:hover {
            background-color: #b91c1c;
        }

        /* ── Responsive Adaptations ── */
        @media (max-width: 1100px) {
            .users-main-layout {
                grid-template-columns: minmax(0, 1fr);
            }
            .add-user-card {
                position: static;
            }
            .kpi-summary-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .users-header {
                flex-direction: column;
                align-items: flex-start;
            }
            .date-pill-badge {
                width: 100%;
                justify-content: center;
            }
            .users-toolbar {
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
            <header class="users-header no-print">
                <div class="users-header-left">
                    <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle Sidebar">
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>
                    <div class="header-title-box">
                        <h1>Manajemen Pengguna</h1>
                        <p>Kelola data akun akses guru, siswa, dan staf administrasi sekolah</p>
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
            <?php if (!empty($success)): ?>
                <div class="alert alert-success no-print" style="margin-bottom: 1.5rem; padding: 0.875rem 1.15rem; background-color: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; font-size: 0.813rem; display: flex; align-items: center; gap: 0.6rem;">
                    <i class="fas fa-check-circle" style="font-size: 1rem;"></i> <span><?= $success ?></span>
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
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="kpi-content">
                        <span class="kpi-label">Total Pengguna</span>
                        <span class="kpi-number"><?= $kpi_total ?></span>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon-wrapper icon-guru">
                        <i class="fas fa-chalkboard-user"></i>
                    </div>
                    <div class="kpi-content">
                        <span class="kpi-label">Guru Pengajar</span>
                        <span class="kpi-number" style="color: #131416;"><?= $kpi_guru ?></span>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon-wrapper icon-siswa">
                        <i class="fas fa-graduation-cap"></i>
                    </div>
                    <div class="kpi-content">
                        <span class="kpi-label">Siswa Terdaftar</span>
                        <span class="kpi-number" style="color: #131416;"><?= $kpi_siswa ?></span>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon-wrapper icon-admin">
                        <i class="fas fa-user-shield"></i>
                    </div>
                    <div class="kpi-content">
                        <span class="kpi-label">Administrator</span>
                        <span class="kpi-number" style="color: #131416;"><?= $kpi_admin ?></span>
                    </div>
                </div>
            </div>

            <!-- Two Column Main Area: Data Table & Add User Form -->
            <div class="users-main-layout">
                <!-- Column 1: Users Table Area -->
                <div>
                    <!-- Toolbar: Filter Tabs & Realtime Search -->
                    <div class="users-toolbar no-print">
                        <div class="filter-tabs-group">
                            <button type="button" class="filter-tab active" data-filter="all">Semua (<?= $kpi_total ?>)</button>
                            <button type="button" class="filter-tab" data-filter="guru">Guru (<?= $kpi_guru ?>)</button>
                            <button type="button" class="filter-tab" data-filter="siswa">Siswa (<?= $kpi_siswa ?>)</button>
                            <button type="button" class="filter-tab" data-filter="admin">Admin (<?= $kpi_admin ?>)</button>
                        </div>
                        <div class="search-box-wrapper">
                            <i class="fas fa-search"></i>
                            <input type="text" id="usersSearch" placeholder="Cari nama, username, NIP..." class="search-input" />
                        </div>
                    </div>

                    <!-- Table Container Card -->
                    <div class="table-card">
                        <div class="table-responsive">
                            <table class="users-table" id="usersTable">
                                <thead>
                                    <tr>
                                        <th style="width: 48px; text-align: center;">No</th>
                                        <th>Pengguna</th>
                                        <th>NIP</th>
                                        <th>Role</th>
                                        <th>Mapel</th>
                                        <th>Kelas</th>
                                        <th>Gender</th>
                                        <th>Ekstrakurikuler</th>
                                        <th style="width: 140px; text-align: center;">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($users)): ?>
                                        <tr id="initialEmptyRow">
                                            <td colspan="9" style="text-align: center; color: #64748b; padding: 2.5rem;">
                                                Belum ada pengguna terdaftar.
                                            </td>
                                        </tr>
                                    <?php else: 
                                        $no = 1;
                                        foreach ($users as $u): 
                                            $role_clean = strtolower($u['role'] ?? 'guru');
                                            $avatar_class = match($role_clean) {
                                                'guru' => 'avatar-guru',
                                                'siswa' => 'avatar-siswa',
                                                'admin' => 'avatar-admin',
                                                default => 'avatar-guru'
                                            };
                                            $role_icon = match($role_clean) {
                                                'guru' => 'fa-chalkboard-user',
                                                'siswa' => 'fa-graduation-cap',
                                                'admin' => 'fa-user-shield',
                                                default => 'fa-user'
                                            };
                                        ?>
                                            <tr class="user-row" 
                                                data-role="<?= $role_clean ?>" 
                                                data-name="<?= htmlspecialchars(strtolower($u['full_name'])) ?>"
                                                data-username="<?= htmlspecialchars(strtolower($u['username'])) ?>"
                                                data-nip="<?= htmlspecialchars(strtolower($u['nip'] ?? '')) ?>"
                                                data-class="<?= htmlspecialchars(strtolower($u['assigned_class'] ?? '')) ?>">
                                                <td style="text-align: center; color: #94a3b8; font-weight: 600;"><?= $no++ ?></td>
                                                <td>
                                                    <div class="user-cell">
                                                        <div class="user-avatar <?= $avatar_class ?>">
                                                            <?= get_initials($u['full_name']) ?>
                                                        </div>
                                                        <div class="user-name-box">
                                                            <span class="user-name"><?= htmlspecialchars($u['full_name']) ?></span>
                                                            <span class="user-username">@<?= htmlspecialchars($u['username']) ?></span>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td style="font-weight: 600; color: #475569; font-size: 0.78rem;">
                                                    <?= htmlspecialchars($u['nip'] ?: '-') ?>
                                                </td>
                                                <td>
                                                    <span class="role-badge role-badge-<?= $role_clean ?>">
                                                        <i class="fas <?= $role_icon ?>"></i> <?= ucfirst($u['role']) ?>
                                                    </span>
                                                    <?php if ($role_clean === 'guru' && !empty($u['auto_absen'])): ?>
                                                        <span style="display:inline-flex;align-items:center;gap:3px;margin-left:4px;padding:2px 6px;border-radius:var(--radius-md);font-size:0.65rem;font-weight:700;background:#fffbeb;color:#b45309;border:1px solid #fde68a;" title="Absen Otomatis di Hari Efektif">
                                                            <i class="fas fa-clock"></i> Auto
                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if ($role_clean === 'guru' && function_exists('is_user_exempt_foto') && is_user_exempt_foto($u)):
                                                        $untilTxt = !empty($u['exempt_foto_until']) ? 's/d ' . date('d/m/Y', strtotime($u['exempt_foto_until'])) : 'tanpa batas';
                                                    ?>
                                                        <span style="display:inline-flex;align-items:center;gap:3px;margin-left:4px;padding:2px 6px;border-radius:var(--radius-md);font-size:0.65rem;font-weight:700;background:#e6f1f4;color:#134e5c;border:1px solid #b8d8e0;" title="Bebas wajib wajah (<?= htmlspecialchars($untilTxt) ?>)">
                                                            <i class="fas fa-camera-slash"></i> Bebas Wajah
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="font-size: 0.78rem;"><?= htmlspecialchars($u['subject'] ?: '-') ?></td>
                                                <td style="font-weight: 600; font-size: 0.78rem;"><?= htmlspecialchars($u['assigned_class'] ?: '-') ?></td>
                                                <td>
                                                    <?php if ($u['role'] === 'siswa' && !empty($u['gender'])): ?>
                                                        <?php if ($u['gender'] === 'Laki-laki'): ?>
                                                            <span class="gender-badge gender-l"><i class="fas fa-mars"></i> L</span>
                                                        <?php else: ?>
                                                            <span class="gender-badge gender-p"><i class="fas fa-venus"></i> P</span>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span style="color: #cbd5e1;">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="max-width: 180px;">
                                                    <?php if ($u['role'] === 'siswa' && !empty($u['ekstrakurikuler'])): ?>
                                                        <?php 
                                                            $ekstra_list = explode(',', $u['ekstrakurikuler']);
                                                            foreach ($ekstra_list as $ek): 
                                                        ?>
                                                            <span class="ekstra-chip"><?= htmlspecialchars(trim($ek)) ?></span>
                                                        <?php endforeach; ?>
                                                    <?php else: ?>
                                                        <span style="color: #cbd5e1;">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="action-cell">
                                                        <button type="button" class="btn-action btn-edit-action"
                                                            onclick="openEditModal(<?= $u['id'] ?>, '<?= addslashes($u['username']) ?>', '<?= addslashes($u['full_name']) ?>', '<?= addslashes($u['role']) ?>', '<?= addslashes($u['subject'] ?? '') ?>', '<?= addslashes($u['assigned_class'] ?? '') ?>', '<?= addslashes($u['nip'] ?? '') ?>', <?= !empty($u['auto_absen']) ? 1 : 0 ?>, <?= !empty($u['exempt_foto']) ? 1 : 0 ?>, '<?= addslashes($u['exempt_foto_until'] ?? '') ?>')">
                                                            <i class="fas fa-pen-to-square"></i> Edit
                                                        </button>
                                                        <button type="button" class="btn-action btn-delete-action"
                                                            onclick="confirmDelete(<?= $u['id'] ?>, '<?= addslashes($u['full_name']) ?>')">
                                                            <i class="fas fa-trash-can"></i> Hapus
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <tr id="noResultsRow" style="display: none;">
                                            <td colspan="9" style="text-align: center; color: #64748b; padding: 2.5rem;">
                                                <i class="fas fa-search" style="font-size: 1.5rem; color: #cbd5e1; margin-bottom: 0.5rem; display: block;"></i>
                                                Pengguna tidak ditemukan sesuai kriteria filter atau pencarian.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Column 2: Add User Card -->
                <div class="add-user-card no-print">
                    <div class="add-user-header">
                        <i class="fas fa-user-plus"></i>
                        <h3>Tambah User Baru</h3>
                    </div>
                    <form method="POST" id="addUserForm">
                        <input type="hidden" name="action" value="add">
                        
                        <div class="form-group">
                            <label class="form-label">Nama Lengkap</label>
                            <input type="text" name="full_name" class="form-control" placeholder="Nama lengkap pengguna" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">NIP (Khusus Guru/Admin)</label>
                            <input type="text" name="nip" class="form-control" placeholder="Nomor Induk Pegawai">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Username</label>
                            <input type="text" name="username" id="addUsername" class="form-control" placeholder="Username untuk login" required autocomplete="off" data-lpignore="true" data-1p-ignore="true">
                            <small id="addUsernameFeedback" style="display: none; font-size: 0.72rem; margin-top: 0.3rem; font-weight: 600;"></small>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" id="addPassword" class="form-control" placeholder="Kata sandi akun" required autocomplete="new-password" data-lpignore="true" data-1p-ignore="true">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Peran (Role)</label>
                            <select name="role" id="addRoleSelect" class="form-control" required onchange="toggleSiswaFields('add')">
                                <option value="guru">Guru</option>
                                <option value="siswa">Siswa</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>

                        <!-- Siswa specific fields -->
                        <div id="addSiswaFields" style="display: none; background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 0.85rem; margin-bottom: 1rem;">
                            <div class="form-group">
                                <label class="form-label">Jenis Kelamin</label>
                                <div style="display: flex; gap: 1rem; margin-top: 0.35rem;">
                                    <label style="display: flex; align-items: center; gap: 0.4rem; cursor: pointer; font-size: 0.813rem;">
                                        <input type="radio" name="gender" value="Laki-laki">
                                        <span>Laki-laki</span>
                                    </label>
                                    <label style="display: flex; align-items: center; gap: 0.4rem; cursor: pointer; font-size: 0.813rem;">
                                        <input type="radio" name="gender" value="Perempuan">
                                        <span>Perempuan</span>
                                    </label>
                                </div>
                            </div>

                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Ekstrakurikuler</label>
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.4rem; margin-top: 0.35rem;">
                                    <?php 
                                    $ekstra_options = ['Pramuka', 'Paskibra', 'PMR', 'Basket', 'Futsal', 'Tari', 'Musik', 'Robotik', 'Bahasa Inggris', 'Seni Lukis'];
                                    foreach ($ekstra_options as $ek_opt): ?>
                                        <label style="display: flex; align-items: center; gap: 0.35rem; cursor: pointer; font-size: 0.75rem;">
                                            <input type="checkbox" name="ekstrakurikuler[]" value="<?= $ek_opt ?>">
                                            <span><?= $ek_opt ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Mata Pelajaran (Khusus Guru)</label>
                            <select name="subject" class="form-control">
                                <option value="">- Pilih Mapel -</option>
                                <?php foreach ($subjects as $s): ?>
                                    <option value="<?= htmlspecialchars($s['name']) ?>"><?= htmlspecialchars($s['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Kelas (Wali/Siswa)</label>
                            <select name="assigned_class" class="form-control">
                                <option value="">- Pilih Kelas -</option>
                                <?php foreach ($classes as $c): ?>
                                    <option value="<?= htmlspecialchars($c['name']) ?>"><?= htmlspecialchars($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div id="addAutoAbsenGroup" class="form-group" style="background: #fffbeb; border: 1px solid #fde68a; border-radius: var(--radius-md); padding: 0.75rem;">
                            <label style="display: flex; align-items: flex-start; gap: 0.5rem; cursor: pointer; font-size: 0.8rem; color: #92400e; font-weight: 600; margin: 0;">
                                <input type="checkbox" name="auto_absen" id="addAutoAbsen" value="1" style="margin-top: 2px;">
                                <span>
                                    Privilege Absen Otomatis (Penjaga / Tanpa Perangkat)
                                    <small style="display: block; font-weight: 400; color: #b45309; margin-top: 2px;">Jam datang &amp; pulang diisi otomatis setiap hari efektif sesuai jadwal sekolah.</small>
                                </span>
                            </label>
                        </div>

                        <div id="addExemptFotoGroup" class="form-group" style="background: #e6f1f4; border: 1px solid #b8d8e0; border-radius: var(--radius-md); padding: 0.75rem;">
                            <label style="display: flex; align-items: flex-start; gap: 0.5rem; cursor: pointer; font-size: 0.8rem; color: #134e5c; font-weight: 600; margin: 0;">
                                <input type="checkbox" name="exempt_foto" id="addExemptFoto" value="1" style="margin-top: 2px;" onchange="toggleExemptFotoDate('add')">
                                <span>
                                    Privilege Bebas Wajib Wajah / Foto (HP Rusak / Error)
                                    <small style="display: block; font-weight: 400; color: #1b6c80; margin-top: 2px;">Guru tetap wajib berada di dalam radius GPS sekolah, tetapi boleh absen tanpa foto wajah.</small>
                                </span>
                            </label>
                            <div id="addExemptFotoDateWrap" style="display: none; margin-top: 0.6rem; padding-top: 0.6rem; border-top: 1px solid #b8d8e0;">
                                <label class="form-label" for="addExemptFotoUntil" style="font-size: 0.75rem; color: #134e5c; margin-bottom: 0.25rem;">Berlaku sampai tanggal (kosongkan = tanpa batas waktu)</label>
                                <input type="date" name="exempt_foto_until" id="addExemptFotoUntil" class="form-control" style="height: 34px; font-size: 0.8rem; background: #ffffff;">
                            </div>
                        </div>

                        <button type="submit" id="addSubmitBtn" class="btn-submit-brand">
                            <i class="fas fa-plus-circle"></i> Tambah Pengguna
                        </button>
                    </form>
                </div>
            </div>
        </main>
    </div>

    <!-- Confirm Delete Modal (Cascade) -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <div style="display: flex; flex-direction: column; align-items: center; text-align: center;">
                <div style="width: 3.5rem; height: 3.5rem; border-radius: var(--radius-md); background-color: #fef2f2; color: #ef4444; border: 1px solid #fecaca; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; margin-bottom: 1rem;">
                    <i class="fas fa-triangle-exclamation"></i>
                </div>
                <h3 style="font-size: 1.125rem; font-weight: 800; color: #0f172a; margin-bottom: 0.35rem;">Konfirmasi Hapus Pengguna</h3>
                <p style="font-size: 0.813rem; color: #64748b; line-height: 1.5; margin: 0;">Apakah Anda yakin ingin menghapus akun:</p>
                <p id="deleteUserName" style="font-weight: 700; color: #0f172a; font-size: 0.95rem; margin: 0.25rem 0 0.75rem 0;"></p>

                <div style="background: #fffbeb; border: 1px solid #fde68a; padding: 0.85rem; border-radius: var(--radius-md); text-align: left; width: 100%; box-sizing: border-box;">
                    <p style="color: #b45309; font-size: 0.78rem; margin: 0 0 0.35rem 0; font-weight: 700;">
                        <i class="fas fa-circle-exclamation mr-1"></i> Perhatian: Cascade Delete Aktif!
                    </p>
                    <p style="color: #92400e; font-size: 0.72rem; margin: 0; line-height: 1.45;">
                        Menghapus pengguna ini akan menghapus seluruh rekaman data terkait secara otomatis: laporan harian, riwayat presensi, izin, jurnal pembelajaran, dan seluruh detail portofolio siswa yang bersangkutan.
                    </p>
                </div>
            </div>

            <div class="modal-buttons">
                <button type="button" class="btn-cancel" onclick="closeModal()">Batal</button>
                <form method="POST" style="margin: 0;">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="user_id" id="deleteUserId">
                    <button type="submit" class="btn-confirm">Ya, Hapus Pengguna</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content" style="max-width: 520px;">
            <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #f1f5f9; padding-bottom: 0.75rem; margin-bottom: 1.25rem;">
                <h3 style="color: #0f172a; font-size: 1.125rem; font-weight: 800; margin: 0;">Edit Data Pengguna</h3>
                <button type="button" onclick="closeEditModal()" style="background: none; border: none; font-size: 1.25rem; color: #94a3b8; cursor: pointer;">&times;</button>
            </div>

            <form method="POST" id="editForm">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="user_id" id="editUserId">

                <div class="form-group">
                    <label class="form-label">Nama Lengkap</label>
                    <input type="text" name="full_name" id="editFullName" class="form-control" required>
                </div>

                <div class="form-group">
                    <label class="form-label">NIP (Khusus Guru/Admin)</label>
                    <input type="text" name="nip" id="editNip" class="form-control">
                </div>

                <div class="form-group">
                    <label class="form-label">Username</label>
                    <input type="text" name="username" id="editUsername" class="form-control" required autocomplete="off" data-lpignore="true" data-1p-ignore="true">
                    <small id="editUsernameFeedback" style="display: none; font-size: 0.72rem; margin-top: 0.3rem; font-weight: 600;"></small>
                </div>

                <div class="form-group">
                    <label class="form-label">Password Baru (Opsional)</label>
                    <input type="password" name="password" id="editPassword" class="form-control" placeholder="Biarkan kosong jika tidak ingin mengubah" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true">
                </div>

                <div class="form-group">
                    <label class="form-label">Peran (Role)</label>
                    <select name="role" id="editRole" class="form-control" required onchange="toggleSiswaFields('edit')">
                        <option value="guru">Guru</option>
                        <option value="siswa">Siswa</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>

                <!-- Siswa specific fields for Edit -->
                <div id="editSiswaFields" style="display: none; background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 0.85rem; margin-bottom: 1rem;">
                    <div class="form-group">
                        <label class="form-label">Jenis Kelamin</label>
                        <div style="display: flex; gap: 1rem; margin-top: 0.35rem;">
                            <label style="display: flex; align-items: center; gap: 0.4rem; cursor: pointer; font-size: 0.813rem;">
                                <input type="radio" name="gender" id="editGenderL" value="Laki-laki">
                                <span>Laki-laki</span>
                            </label>
                            <label style="display: flex; align-items: center; gap: 0.4rem; cursor: pointer; font-size: 0.813rem;">
                                <input type="radio" name="gender" id="editGenderP" value="Perempuan">
                                <span>Perempuan</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Ekstrakurikuler</label>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.4rem; margin-top: 0.35rem;">
                            <?php foreach ($ekstra_options as $ek_opt): ?>
                                <label style="display: flex; align-items: center; gap: 0.35rem; cursor: pointer; font-size: 0.75rem;">
                                    <input type="checkbox" name="ekstrakurikuler[]" class="edit-ekstra" value="<?= $ek_opt ?>">
                                    <span><?= $ek_opt ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Mata Pelajaran (Khusus Guru)</label>
                    <select name="subject" id="editSubject" class="form-control">
                        <option value="">- Pilih Mapel -</option>
                        <?php foreach ($subjects as $s): ?>
                            <option value="<?= htmlspecialchars($s['name']) ?>"><?= htmlspecialchars($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Kelas (Wali/Siswa)</label>
                    <select name="assigned_class" id="editAssignedClass" class="form-control">
                        <option value="">- Pilih Kelas -</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= htmlspecialchars($c['name']) ?>"><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="editAutoAbsenGroup" class="form-group" style="background: #fffbeb; border: 1px solid #fde68a; border-radius: var(--radius-md); padding: 0.75rem;">
                    <label style="display: flex; align-items: flex-start; gap: 0.5rem; cursor: pointer; font-size: 0.8rem; color: #92400e; font-weight: 600; margin: 0;">
                        <input type="checkbox" name="auto_absen" id="editAutoAbsen" value="1" style="margin-top: 2px;">
                        <span>
                            Privilege Absen Otomatis (Penjaga / Tanpa Perangkat)
                            <small style="display: block; font-weight: 400; color: #b45309; margin-top: 2px;">Jam datang &amp; pulang diisi otomatis setiap hari efektif sesuai jadwal sekolah.</small>
                        </span>
                    </label>
                </div>

                <div id="editExemptFotoGroup" class="form-group" style="background: #e6f1f4; border: 1px solid #b8d8e0; border-radius: var(--radius-md); padding: 0.75rem;">
                    <label style="display: flex; align-items: flex-start; gap: 0.5rem; cursor: pointer; font-size: 0.8rem; color: #134e5c; font-weight: 600; margin: 0;">
                        <input type="checkbox" name="exempt_foto" id="editExemptFoto" value="1" style="margin-top: 2px;" onchange="toggleExemptFotoDate('edit')">
                        <span>
                            Privilege Bebas Wajib Wajah / Foto (HP Rusak / Error)
                            <small style="display: block; font-weight: 400; color: #1b6c80; margin-top: 2px;">Guru tetap wajib berada di dalam radius GPS sekolah, tetapi boleh absen tanpa foto wajah.</small>
                        </span>
                    </label>
                    <div id="editExemptFotoDateWrap" style="display: none; margin-top: 0.6rem; padding-top: 0.6rem; border-top: 1px solid #b8d8e0;">
                        <label class="form-label" for="editExemptFotoUntil" style="font-size: 0.75rem; color: #134e5c; margin-bottom: 0.25rem;">Berlaku sampai tanggal (kosongkan = tanpa batas waktu)</label>
                        <input type="date" name="exempt_foto_until" id="editExemptFotoUntil" class="form-control" style="height: 34px; font-size: 0.8rem; background: #ffffff;">
                    </div>
                </div>

                <div class="modal-buttons">
                    <button type="button" class="btn-cancel" onclick="closeEditModal()">Batal</button>
                    <button type="submit" id="editSubmitBtn" class="btn-submit-brand" style="width: auto; padding: 0.5rem 1.25rem; margin-top: 0;">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Scripts -->
    <script>
        window.CURRENT_SCHOOL_ID = <?= json_encode($_SESSION['school_id'] ?? 'default') ?>;
    </script>
    <script src="js/admin_sidebar.js"></script>
    <script src="js/admin_users.js?v=<?= @filemtime(__DIR__ . '/js/admin_users.js') ?: '2' ?>"></script>
    <script>
        // Interactive Client-Side Filter & Search for Data-Grid Craft
        document.addEventListener('DOMContentLoaded', function () {
            const tabs = document.querySelectorAll('.filter-tab');
            const searchInput = document.getElementById('usersSearch');
            const rows = document.querySelectorAll('.user-row');
            const noResultsRow = document.getElementById('noResultsRow');

            let currentFilter = 'all';

            function filterRows() {
                const query = (searchInput ? searchInput.value : '').toLowerCase().trim();
                let visibleCount = 0;

                rows.forEach(row => {
                    const rowRole = row.getAttribute('data-role');
                    const name = row.getAttribute('data-name') || '';
                    const username = row.getAttribute('data-username') || '';
                    const nip = row.getAttribute('data-nip') || '';
                    const className = row.getAttribute('data-class') || '';

                    // Check role tab match
                    let roleMatch = false;
                    if (currentFilter === 'all') {
                        roleMatch = true;
                    } else if (currentFilter === rowRole) {
                        roleMatch = true;
                    }

                    // Check search query match
                    let searchMatch = true;
                    if (query.length > 0) {
                        searchMatch = name.includes(query) || username.includes(query) || nip.includes(query) || className.includes(query);
                    }

                    if (roleMatch && searchMatch) {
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
