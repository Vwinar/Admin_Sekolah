<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once '../config/db_connect.php';

// Validasi Role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . login_url());
    exit();
}

$error = '';
$success = '';

$user_id = $_SESSION['user_id'];
$fullname = $_SESSION['full_name'] ?? $_SESSION['username'];

// Handle Face Reference Approval/Rejection (POST + CSRF only)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['approve_face'])) {
    require_csrf_token();
    $target_id = intval($_POST['approve_face']);
    
    // Fetch the pending data
    $stmt_fetch = $db->prepare("SELECT pending_face_descriptor, pending_face_photo, face_photo FROM users WHERE id = ?");
    $stmt_fetch->execute([$target_id]);
    $pending_data = $stmt_fetch->fetch();
    
    if ($pending_data && !empty($pending_data['pending_face_descriptor'])) {
        $faceUploadDir = __DIR__ . '/../uploads/face_references/';
        if (!empty($pending_data['face_photo']) && $pending_data['face_photo'] !== $pending_data['pending_face_photo'] && file_exists($faceUploadDir . $pending_data['face_photo'])) {
            @unlink($faceUploadDir . $pending_data['face_photo']);
        }
        
        $stmt_approve = $db->prepare("UPDATE users SET face_descriptor = pending_face_descriptor, face_photo = pending_face_photo, pending_face_descriptor = NULL, pending_face_photo = NULL WHERE id = ?");
        if ($stmt_approve->execute([$target_id])) {
            $success = 'Pendaftaran wajah berhasil disetujui.';
        } else {
            $error = 'Gagal menyetujui pendaftaran wajah.';
        }
    } else {
        $error = 'Tidak ada pendaftaran wajah pending untuk guru ini.';
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['reject_face'])) {
    require_csrf_token();
    $target_id = intval($_POST['reject_face']);
    
    $stmt_fetch = $db->prepare("SELECT pending_face_photo FROM users WHERE id = ?");
    $stmt_fetch->execute([$target_id]);
    $pending_photo = $stmt_fetch->fetchColumn();
    
    if ($pending_photo) {
        $faceUploadDir = __DIR__ . '/../uploads/face_references/';
        if (file_exists($faceUploadDir . $pending_photo)) {
            @unlink($faceUploadDir . $pending_photo);
        }
    }
    
    $stmt_reject = $db->prepare("UPDATE users SET pending_face_descriptor = NULL, pending_face_photo = NULL WHERE id = ?");
    if ($stmt_reject->execute([$target_id])) {
        $success = 'Pendaftaran wajah ditolak dan dihapus.';
    } else {
        $error = 'Gagal menolak pendaftaran wajah.';
    }
}

// Handle Reset Face (Hapus Data & Foto Wajah Terdaftar)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['reset_face'])) {
    require_csrf_token();
    $target_id = intval($_POST['reset_face']);
    
    $stmt_fetch = $db->prepare("SELECT face_photo, pending_face_photo FROM users WHERE id = ?");
    $stmt_fetch->execute([$target_id]);
    $user_photos = $stmt_fetch->fetch();
    
    if ($user_photos) {
        $faceUploadDir = __DIR__ . '/../uploads/face_references/';
        if (!empty($user_photos['face_photo']) && file_exists($faceUploadDir . $user_photos['face_photo'])) {
            @unlink($faceUploadDir . $user_photos['face_photo']);
        }
        if (!empty($user_photos['pending_face_photo']) && file_exists($faceUploadDir . $user_photos['pending_face_photo'])) {
            @unlink($faceUploadDir . $user_photos['pending_face_photo']);
        }
    }
    
    $stmt_reset = $db->prepare("UPDATE users SET face_descriptor = NULL, face_photo = NULL, pending_face_descriptor = NULL, pending_face_photo = NULL WHERE id = ?");
    if ($stmt_reset->execute([$target_id])) {
        $success = 'Data dan foto referensi wajah guru berhasil di-reset.';
    } else {
        $error = 'Gagal me-reset data wajah guru.';
    }
}

// Handle Save DUK Sort Order (POST + CSRF only)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['save_sort_order'])) {
    require_csrf_token();
    $orders = $_POST['sort_order'] ?? [];
    if (is_array($orders) && !empty($orders)) {
        try {
            $db->beginTransaction();
            $stmtOrder = $db->prepare("UPDATE users SET sort_order = :ord WHERE id = :id AND role IN ('guru', 'admin')");
            foreach ($orders as $uid => $ord) {
                $uidInt = (int) $uid;
                $ordInt = max(0, (int) $ord);
                if ($uidInt > 0) {
                    $stmtOrder->bindValue(':ord', $ordInt, PDO::PARAM_INT);
                    $stmtOrder->bindValue(':id', $uidInt, PDO::PARAM_INT);
                    $stmtOrder->execute();
                }
            }
            $db->commit();
            $success = 'Urutan guru (DUK) berhasil disimpan dan otomatis berlaku di Rekap Absensi.';
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $error = 'Gagal menyimpan urutan guru: ' . $e->getMessage();
        }
    }
}

// Handle delete user
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['delete'])) {
    require_csrf_token();
    $delete_id = intval($_POST['delete']);
    if ($delete_id == $user_id) {
        $error = 'Anda tidak dapat menghapus akun Anda sendiri.';
    } else {
        $db->beginTransaction();
        try {
            $stmtOldDel = $db->prepare('SELECT username FROM users WHERE id = ?');
            $stmtOldDel->execute([$delete_id]);
            $deletedUsername = $stmtOldDel->fetchColumn();

            $db->prepare('DELETE FROM reports WHERE user_id = ?')->execute([$delete_id]);
            $db->prepare('DELETE FROM attendance WHERE user_id = ?')->execute([$delete_id]);
            $db->prepare('DELETE FROM izin WHERE user_id = ?')->execute([$delete_id]);
            $db->prepare('DELETE FROM student_attendance WHERE teacher_id = ?')->execute([$delete_id]);
            $stmt_delete = $db->prepare('DELETE FROM users WHERE id = :id');
            $stmt_delete->bindValue(':id', $delete_id, PDO::PARAM_INT);
            $stmt_delete->execute();
            $db->commit();
            if ($deletedUsername) {
                release_global_username((string)$deletedUsername, $_SESSION['school_id'] ?? null, (int)$delete_id);
            }
            $success = 'User dan data terkait berhasil dihapus.';
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            $error = 'Gagal menghapus user.';
        }
    }
}

// Handle add or edit user (exclude other POST actions on this page)
if (
    ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && !isset($_POST['save_sort_order'])
    && !isset($_POST['approve_face'])
    && !isset($_POST['reject_face'])
    && !isset($_POST['reset_face'])
    && !isset($_POST['delete'])
) {
    $id = $_POST['id'] ?? '';
    $full_name = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $nip = trim($_POST['nip'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'guru';

    if ($full_name === '' || $username === '' || $role === '' || ($id === '' && $password === '') || $nip === '') {
        $error = 'Harap isi semua kolom wajib.';
    } else {
        $current_school = $_SESSION['school_id'] ?? null;
        $exclude_user_id = ($id !== '') ? (int)$id : null;
        $old_username = null;
        if ($exclude_user_id !== null) {
            $stmtOldU = $db->prepare('SELECT username FROM users WHERE id = ?');
            $stmtOldU->execute([$exclude_user_id]);
            $old_username = $stmtOldU->fetchColumn() ?: null;
        }
        $reservation = reserve_global_username($username, $current_school, $exclude_user_id);
        if (!$reservation['ok']) {
            $error = $reservation['message'];
        } else {
            if ($id === '') {
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt_insert = $db->prepare('INSERT INTO users (full_name, username, nip, password, role) VALUES (:full_name, :username, :nip, :password_hash, :role)');
                $stmt_insert->bindValue(':full_name', $full_name, PDO::PARAM_STR);
                $stmt_insert->bindValue(':username', $username, PDO::PARAM_STR);
                $stmt_insert->bindValue(':nip', $nip, PDO::PARAM_STR);
                $stmt_insert->bindValue(':password_hash', $password_hash, PDO::PARAM_STR);
                $stmt_insert->bindValue(':role', $role, PDO::PARAM_STR);

                if ($stmt_insert->execute()) {
                    finalize_global_username($username, $current_school, (int)$db->lastInsertId());
                    $success = ucfirst($role) . ' berhasil ditambahkan.';
                } else {
                    if (!empty($reservation['reserved_new'])) {
                        release_global_username($username, $current_school, 0);
                    }
                    $error = 'Gagal menambahkan user.';
                }
            } else {
                if ($password !== '') {
                    $password_hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt_update = $db->prepare('UPDATE users SET full_name = :full_name, username = :username, nip = :nip, password = :password_hash, role = :role WHERE id = :id');
                    $stmt_update->bindValue(':password_hash', $password_hash, PDO::PARAM_STR);
                } else {
                    $stmt_update = $db->prepare('UPDATE users SET full_name = :full_name, username = :username, nip = :nip, role = :role WHERE id = :id');
                }
                $stmt_update->bindValue(':full_name', $full_name, PDO::PARAM_STR);
                $stmt_update->bindValue(':username', $username, PDO::PARAM_STR);
                $stmt_update->bindValue(':nip', $nip, PDO::PARAM_STR);
                $stmt_update->bindValue(':role', $role, PDO::PARAM_STR);
                $stmt_update->bindValue(':id', $id, PDO::PARAM_INT);

                if ($stmt_update->execute()) {
                    finalize_global_username($username, $current_school, (int)$id, $old_username);
                    $success = ucfirst($role) . ' berhasil diperbarui.';
                } else {
                    if (!empty($reservation['reserved_new'])) {
                        release_global_username($username, $current_school, (int)$id);
                    }
                    $error = 'Gagal memperbarui user.';
                }
            }
        }
    }
}

// Fetch users - EXCLUDE siswa role, ordered by DUK sort_order (0/unset appear last by id ASC)
$users = [];
$result = $db->query("SELECT id, full_name, username, nip, role, COALESCE(sort_order, 0) AS sort_order, face_descriptor, pending_face_descriptor, face_photo, pending_face_photo FROM users WHERE role IN ('guru', 'admin') ORDER BY CASE WHEN COALESCE(sort_order, 0) > 0 THEN 0 ELSE 1 END ASC, COALESCE(sort_order, 0) ASC, id ASC");
while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
    $users[] = $row;
}

// Fetch users with pending face registration
$pending_faces = [];
$pending_result = $db->query("SELECT id, full_name, username, nip, pending_face_photo FROM users WHERE (pending_face_descriptor IS NOT NULL AND pending_face_descriptor != '') OR (pending_face_photo IS NOT NULL AND pending_face_photo != '') ORDER BY id ASC");
while ($row = $pending_result->fetch(PDO::FETCH_ASSOC)) {
    $pending_faces[] = $row;
}

// If editing, fetch user data
$edit_user = null;
if (isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $stmt_edit = $db->prepare('SELECT id, full_name, username, nip, role FROM users WHERE id = :id');
    $stmt_edit->bindValue(':id', $edit_id, PDO::PARAM_INT);
    $stmt_edit->execute();
    $edit_user = $stmt_edit->fetch(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <title>Kelola Guru &amp; Staff — Eduvay Presensi</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: {
                            50: '#e6f1f4',
                            100: '#cce3e9',
                            200: '#99c7d3',
                            300: '#66abbd',
                            400: '#3d8ea3',
                            500: '#1b6c80',
                            600: '#1b6c80',
                            700: '#145363',
                            800: '#131416',
                            900: '#131416',
                            950: '#0a0b0c',
                        },
                        slate: {
                            50: '#f5f7f6',
                            100: '#eff1f2',
                            200: '#e4e7e9',
                            300: '#cdced1',
                            400: '#676b6e',
                            500: '#595d60',
                            600: '#45494c',
                            700: '#2d3033',
                            800: '#131416',
                            900: '#131416',
                        }
                    },
                    boxShadow: {
                        'premium': 'none',
                        'premium-hover': 'none',
                        'glass': 'none',
                    }
                }
            }
        }
    </script>
    <style>
        :root {
            --font-sans: 'IBM Plex Sans', system-ui, -apple-system, sans-serif;
            --font-display: 'IBM Plex Sans', system-ui, -apple-system, sans-serif;
        }

        body {
            font-family: var(--font-sans);
            background-color: #f5f7f6;
            color: #131416;
        }

        .font-display {
            font-family: var(--font-display);
        }

        /* Flat surface card */
        .glass-card {
            background: #ffffff;
            border: 1px solid #e4e7e9;
        }

        /* Desktop Sidebar Collapse Transitions */
        @media (min-width: 768px) {
            #sidebar-container {
                transition: width 0.3s ease, padding 0.3s ease, opacity 0.3s ease;
            }
            .sidebar-hidden #sidebar-container {
                width: 0 !important;
                padding: 0 !important;
                opacity: 0 !important;
                overflow: hidden !important;
            }
        }
    </style>
</head>

<body class="min-h-screen text-slate-800 antialiased selection:bg-brand-500 selection:text-white">
    <script>
        // Pre-checking collapse state to avoid layout flashing
        if (localStorage.getItem('sidebar-collapsed') === 'true') {
            document.write('<style>@media (min-width: 768px) { #sidebar-container { width: 0 !important; padding: 0 !important; opacity: 0 !important; overflow: hidden !important; } }</style>');
        }
    </script>
    <div class="min-h-screen flex flex-col md:flex-row" id="app-layout">
        <!-- Sidebar Navigation (Framed Sheet) -->
        <div id="sidebar-container" class="bg-[#f5f7f6] text-[#131416] w-full md:w-[232px] p-4 md:min-h-screen z-20 flex flex-col justify-between flex-shrink-0 transition-colors duration-200">
            <div>
                <!-- Brand Title -->
                <div class="flex items-center justify-between md:justify-start md:space-x-2.5 mb-4 pb-3.5 border-b border-[#e4e7e9]">
                    <div class="flex items-center space-x-2.5 min-w-0">
                        <div class="w-7 h-7 rounded-md border border-[#1b6c80] flex items-center justify-center flex-shrink-0 text-[#1b6c80]">
                            <i class="fas fa-calendar-check text-xs"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-[#131416] truncate">Eduvay Presensi</div>
                            <div class="text-xs text-[#595d60]">Panel Admin</div>
                        </div>
                    </div>
                    <button class="md:hidden text-[#131416] focus:outline-none hover:bg-[#e8eceb] p-1.5 rounded-md border border-[#cdced1]" id="menu-toggle" aria-label="Buka menu">
                        <i class="fas fa-bars"></i>
                    </button>
                </div>

                <!-- Navigation List -->
                <nav class="space-y-0.5 hidden md:block" id="sidebar-menu">
                    <!-- User Profile Row -->
                    <div class="flex items-center gap-2.5 px-2 py-2.5 mb-3 border-b border-[#e4e7e9]">
                        <div class="w-8 h-8 rounded-full bg-[#e6f1f4] text-[#1b6c80] flex items-center justify-center text-xs font-semibold flex-shrink-0">
                            <?= htmlspecialchars(strtoupper(substr($fullname, 0, 2))) ?>
                        </div>
                        <div class="min-w-0">
                            <p class="font-semibold text-[13px] text-[#131416] truncate"><?= htmlspecialchars($fullname) ?></p>
                            <p class="text-xs text-[#595d60]">Administrator</p>
                        </div>
                    </div>

                    <div class="text-xs font-medium text-[#595d60] px-2.5 pt-1 pb-1.5">Absensi</div>

                    <a href="admin_absensi.php" class="flex items-center space-x-2.5 px-2.5 py-2 hover:bg-[#e8eceb] rounded-md text-[#595d60] hover:text-[#131416] text-[13.5px] font-normal transition-colors">
                        <i class="fas fa-table-columns text-xs w-4 text-center"></i>
                        <span>Dashboard Absensi</span>
                    </a>
                    <a href="rekap_absensi.php"
                        class="flex items-center space-x-2.5 px-2.5 py-2 hover:bg-[#e8eceb] rounded-md text-[#595d60] hover:text-[#131416] text-[13.5px] font-normal transition-colors">
                        <i class="fas fa-clipboard-list text-xs w-4 text-center"></i>
                        <span>Rekap Absensi</span>
                    </a>
                    <a href="manage_guru_absensi.php"
                        class="flex items-center space-x-2.5 px-2.5 py-2 bg-[#e8eceb] rounded-md text-[#131416] text-[13.5px] font-medium">
                        <i class="fas fa-users text-xs w-4 text-center text-[#1b6c80]"></i>
                        <span>Kelola Guru</span>
                    </a>
                    <a href="settings_absensi.php"
                        class="flex items-center space-x-2.5 px-2.5 py-2 hover:bg-[#e8eceb] rounded-md text-[#595d60] hover:text-[#131416] text-[13.5px] font-normal transition-colors">
                        <i class="fas fa-sliders text-xs w-4 text-center"></i>
                        <span>Pengaturan Presensi</span>
                    </a>
                </nav>
            </div>

            <!-- Sidebar Bottom Action -->
            <div class="hidden md:block space-y-0.5 pt-4 border-t border-[#e4e7e9]" id="sidebar-bottom">
                <a href="dashboard_admin.php"
                    class="flex items-center space-x-2.5 px-2.5 py-2 hover:bg-[#e8eceb] rounded-md text-[#595d60] hover:text-[#131416] text-[13.5px] font-normal transition-colors">
                    <i class="fas fa-arrow-left text-xs w-4 text-center"></i>
                    <span>Kembali ke Admin</span>
                </a>
                <a href="../logout.php"
                    class="flex items-center space-x-2.5 px-2.5 py-2 hover:bg-[#ffedea] rounded-md text-[#595d60] hover:text-[#831c1e] text-[13.5px] font-normal transition-colors">
                    <i class="fas fa-right-from-bracket text-xs w-4 text-center"></i>
                    <span>Keluar</span>
                </a>
            </div>
        </div>

        <!-- Main Content Panel (White Framed Sheet) -->
        <div class="flex-1 bg-white md:border md:border-[#e4e7e9] md:rounded-2xl md:my-2 md:mr-2 p-4 sm:p-6 lg:p-7 overflow-y-auto md:max-h-[calc(100vh-16px)]">
            <!-- Header Title Row -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
                <div class="flex items-start gap-3">
                    <button id="desktop-sidebar-toggle" class="hidden md:flex items-center justify-center w-8 h-8 bg-white rounded-md border border-[#cdced1] hover:bg-[#f4f6f8] text-[#131416] transition-colors text-xs flex-shrink-0 mt-0.5" title="Toggle Sidebar" aria-label="Toggle Sidebar">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div>
                        <h1 class="text-[22px] font-semibold text-[#131416] leading-snug tracking-tight">Manajemen Guru &amp; Akun</h1>
                        <p class="text-[#595d60] text-[13.5px] mt-0.5">Daftarkan akun guru baru, perbarui profil/NIP, dan kelola verifikasi pengenalan wajah.</p>
                    </div>
                </div>
                <a href="admin_absensi.php"
                    class="inline-flex items-center gap-1.5 bg-white hover:bg-[#f4f6f8] text-[#131416] border border-[#cdced1] py-1.5 px-3 rounded-md text-[13px] font-medium transition-colors self-start md:self-auto">
                    <i class="fas fa-arrow-left text-xs text-[#595d60]"></i> Dashboard Absensi
                </a>
            </div>

            <!-- Notifications Toast -->
            <?php if ($error): ?>
                <div class="toast mb-6 p-3.5 bg-rose-50 border border-rose-200 text-rose-700 rounded-xl flex items-center gap-3 text-xs font-semibold  transition-opacity duration-300">
                    <i class="fas fa-exclamation-circle text-rose-500 text-sm"></i>
                    <p><?= htmlspecialchars($error) ?></p>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="toast mb-6 p-3.5 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl flex items-center gap-3 text-xs font-semibold  transition-opacity duration-300">
                    <i class="fas fa-check-circle text-emerald-500 text-sm"></i>
                    <p><?= htmlspecialchars($success) ?></p>
                </div>
            <?php endif; ?>

            <!-- Pending Registrations Panel -->
            <?php if (!empty($pending_faces)): ?>
                <div class="bg-amber-50/40 rounded-2xl p-5 mb-6 border border-amber-200/60">
                    <h2 class="text-sm font-bold text-amber-800 font-display flex items-center gap-2 mb-4">
                        <i class="fas fa-user-shield text-amber-600"></i> Persetujuan Registrasi Wajah Baru
                        <span class="bg-amber-100/80 text-amber-800 text-[10px] px-2 py-0.5 rounded-full font-bold">
                            <?= count($pending_faces) ?> Antrean
                        </span>
                    </h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        <?php foreach ($pending_faces as $pending): ?>
                            <div class="bg-white rounded-xl p-4 border border-slate-200/60 flex flex-col items-center justify-between gap-4 group">
                                <div class="flex items-center gap-3.5 w-full">
                                    <div class="w-14 h-14 rounded-full overflow-hidden bg-slate-100 border border-slate-200/50 flex-shrink-0 flex items-center justify-center relative ">
                                        <?php
                                        $pPhoto = $pending['pending_face_photo'] ?? '';
                                        $pExists = !empty($pPhoto) && file_exists(__DIR__ . '/../uploads/face_references/' . $pPhoto);
                                        if (!empty($pPhoto) && !$pExists) {
                                            $allRefFiles = glob(__DIR__ . '/../uploads/face_references/*');
                                            if ($allRefFiles) {
                                                $pLower = strtolower($pPhoto);
                                                foreach ($allRefFiles as $rf) {
                                                    if (strtolower(basename($rf)) === $pLower) {
                                                        $pPhoto = basename($rf);
                                                        $pExists = true;
                                                        break;
                                                    }
                                                }
                                            }
                                        }
                                        ?>
                                        <?php if ($pExists): ?>
                                            <img src="../uploads/face_references/<?= htmlspecialchars($pPhoto) ?>" alt="Pending Face" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                                        <?php else: ?>
                                            <div class="text-slate-400 flex flex-col items-center justify-center text-[9px]">
                                                <i class="fas fa-user text-base mb-0.5"></i>
                                                <span>No Image</span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="min-w-0">
                                        <h3 class="font-bold text-slate-800 text-xs truncate" title="<?= htmlspecialchars($pending['full_name']) ?>"><?= htmlspecialchars($pending['full_name']) ?></h3>
                                        <p class="text-[10px] text-slate-400 mt-0.5">Username: <span class="font-mono text-slate-600 font-semibold"><?= htmlspecialchars($pending['username']) ?></span></p>
                                        <p class="text-[10px] text-slate-400">NIP: <span class="font-semibold text-slate-600"><?= htmlspecialchars($pending['nip'] ?? '-') ?></span></p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 w-full pt-1.5 border-t border-slate-100">
                                    <button type="button" 
                                       class="flex-1 inline-flex items-center justify-center bg-emerald-600 hover:bg-emerald-700 text-white font-semibold py-1.5 px-3 rounded-lg  transition-colors text-[10px]"
                                       onclick="confirmApproveFace(<?= $pending['id'] ?>, '<?= htmlspecialchars(addslashes($pending['full_name'])) ?>')">
                                        <i class="fas fa-check mr-1.5"></i> Setujui
                                    </button>
                                    <button type="button" 
                                       class="flex-1 inline-flex items-center justify-center bg-rose-600 hover:bg-rose-700 text-white font-semibold py-1.5 px-3 rounded-lg  transition-colors text-[10px]"
                                       onclick="confirmRejectFace(<?= $pending['id'] ?>, '<?= htmlspecialchars(addslashes($pending['full_name'])) ?>')">
                                        <i class="fas fa-times mr-1.5"></i> Tolak
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Add/Edit Form -->
            <div class="glass-card rounded-2xl p-6 mb-6">
                <h2 class="text-base font-bold font-display text-slate-800 mb-4 flex items-center gap-2">
                    <i class="fas <?= $edit_user ? 'fa-user-edit text-brand-600' : 'fa-user-plus text-brand-600' ?>"></i>
                    <?= $edit_user ? 'Ubah Informasi Guru / Staf' : 'Daftarkan Guru / Staf Baru' ?>
                </h2>
                <form method="POST" class="space-y-4">
                    <input type="hidden" name="id" value="<?= $edit_user['id'] ?? '' ?>" />

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                        <!-- Full Name -->
                        <div>
                            <label class="block text-xs font-bold text-slate-500 mb-1.5 " for="full_name">Nama Lengkap</label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                    <i class="fas fa-user text-xs"></i>
                                </span>
                                <input type="text" id="full_name" name="full_name"
                                    value="<?= htmlspecialchars($edit_user['full_name'] ?? '') ?>" placeholder="Nama lengkap & gelar"
                                    class="w-full pl-9 pr-3.5 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 transition-colors bg-white/70" required />
                            </div>
                        </div>

                        <!-- Username -->
                        <div>
                            <label class="block text-xs font-bold text-slate-500 mb-1.5 " for="username">Username</label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                    <i class="fas fa-at text-xs"></i>
                                </span>
                                <input type="text" id="username" name="username"
                                    value="<?= htmlspecialchars($edit_user['username'] ?? '') ?>" placeholder="Username login"
                                    class="w-full pl-9 pr-3.5 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 transition-colors bg-white/70" required />
                            </div>
                        </div>

                        <!-- NIP -->
                        <div>
                            <label class="block text-xs font-bold text-slate-500 mb-1.5 " for="nip">NIP</label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                    <i class="fas fa-id-card text-xs"></i>
                                </span>
                                <input type="text" id="nip" name="nip"
                                    value="<?= htmlspecialchars($edit_user['nip'] ?? '') ?>" placeholder="Nomor Induk Pegawai"
                                    class="w-full pl-9 pr-3.5 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 transition-colors bg-white/70" required />
                            </div>
                        </div>

                        <!-- Role select -->
                        <div>
                            <label class="block text-xs font-bold text-slate-500 mb-1.5 " for="role">Hak Akses (Role)</label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                    <i class="fas fa-user-tag text-xs"></i>
                                </span>
                                <select id="role" name="role"
                                    class="w-full pl-9 pr-8 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 appearance-none bg-white/70"
                                    required>
                                    <option value="guru" <?= (isset($edit_user['role']) && $edit_user['role'] === 'guru') ? 'selected' : '' ?>>Guru</option>
                                    <option value="admin" <?= (isset($edit_user['role']) && $edit_user['role'] === 'admin') ? 'selected' : '' ?>>Admin</option>
                                </select>
                                <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center pointer-events-none text-slate-400">
                                    <i class="fas fa-chevron-down text-[10px]"></i>
                                </span>
                            </div>
                        </div>

                        <!-- Password -->
                        <div>
                            <label class="block text-xs font-bold text-slate-500 mb-1.5 " for="password">
                                Kata Sandi (Password)
                                <?php if ($edit_user): ?>
                                    <span class="text-slate-400 font-normal lowercase">(kosongkan jika tetap)</span>
                                <?php endif; ?>
                            </label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                    <i class="fas fa-lock text-xs"></i>
                                </span>
                                <input type="password" id="password" name="password" placeholder="Password akun"
                                    class="w-full pl-9 pr-3.5 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 transition-colors bg-white/70" <?= $edit_user ? '' : 'required' ?> />
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 pt-3 border-t border-slate-100/50 mt-4">
                        <button type="submit" class="bg-brand-600 hover:bg-brand-700 text-white py-2 px-5 rounded-xl font-semibold text-xs  transition-colors">
                            <i class="fas fa-save mr-1.5"></i> <?= $edit_user ? 'Simpan Perubahan' : 'Daftarkan User' ?>
                        </button>
                        <?php if ($edit_user): ?>
                            <a href="manage_guru_absensi.php" class="text-slate-400 hover:text-slate-600 text-xs font-semibold py-2">
                                <i class="fas fa-times mr-1"></i> Batal
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- User List Table Card -->
            <div class="glass-card rounded-2xl p-6">
                <form method="POST" id="dukOrderForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <input type="hidden" name="save_sort_order" value="1">
                <!-- Search & Header bar -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-4">
                    <div>
                        <h2 class="text-base font-bold font-display text-slate-800">Daftar Akun Guru & Staf</h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">Atur nomor urut DUK (↑/↓ atau ketik angka) lalu klik <strong>Simpan Urutan</strong> — otomatis disinkronkan ke Rekap Absensi.</p>
                    </div>
                    <div class="grid grid-cols-2 sm:flex items-center gap-2 sm:gap-2.5 sm:flex-wrap self-end sm:self-auto w-full sm:w-auto">
                        <div class="relative col-span-2 sm:flex-initial">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-search text-slate-400 text-[10px]"></i>
                            </span>
                            <input type="text" id="teacher-search" placeholder="Cari Nama atau NIP..."
                                class="w-full sm:w-52 pl-8 pr-3.5 py-1.5 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 bg-white/70">
                        </div>
                        <?php if (!empty($users)): ?>
                            <button type="submit" class="inline-flex items-center justify-center gap-1.5 w-full sm:w-auto bg-[#1b6c80] hover:bg-[#145363] text-white text-xs font-semibold py-2 sm:py-1.5 px-3.5 rounded-lg whitespace-nowrap transition-colors">
                                <i class="fas fa-save text-[11px]" aria-hidden="true"></i> Simpan Urutan
                            </button>
                        <?php endif; ?>
                        <div class="text-xs text-slate-500 font-medium text-center whitespace-nowrap bg-slate-100 py-2 sm:py-1.5 px-3 rounded-xl border border-slate-200/30">
                            Total: <span id="active-count" class="text-slate-700"><?= count($users) ?></span> / <?= count($users) ?> Guru
                        </div>
                    </div>
                </div>

                <?php if (!empty($users)): ?>
                    <div class="overflow-x-auto rounded-xl border border-slate-200/50">
                        <table class="w-full border-collapse text-left" id="teacher-table">
                            <thead>
                                <tr class="bg-slate-50 text-[10px] font-bold text-slate-400  border-b border-slate-200/60">
                                    <th class="p-3 text-center" style="width: 112px;">Urut DUK</th>
                                    <th class="p-3">Nama Lengkap</th>
                                    <th class="p-3">Username</th>
                                    <th class="p-3">NIP</th>
                                    <th class="p-3">Role</th>
                                    <th class="p-3">Referensi Wajah</th>
                                    <th class="p-3 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-xs" id="teacher-table-body">
                                <?php foreach ($users as $index => $user):
                                    $orderVal = ((int) ($user['sort_order'] ?? 0) > 0) ? (int) $user['sort_order'] : ($index + 1);
                                ?>
                                    <tr class="hover:bg-slate-50/50 transition-colors" data-user-id="<?= (int) $user['id'] ?>">
                                        <td class="p-2.5 text-center">
                                            <div class="inline-flex items-center gap-1">
                                                <input type="number" min="1" name="sort_order[<?= (int) $user['id'] ?>]" value="<?= $orderVal ?>"
                                                    class="sort-order-input w-12 h-7 text-center text-xs font-semibold text-slate-700 border border-slate-200 rounded-md tabular-nums bg-white focus:outline-none focus:border-[#1b6c80]"
                                                    aria-label="Nomor urut DUK <?= htmlspecialchars($user['full_name']) ?>">
                                                <div class="flex flex-col gap-0.5">
                                                    <button type="button" onclick="moveDukRow(this, -1)" title="Geser naik"
                                                        class="w-5 h-3.5 flex items-center justify-center rounded border border-slate-200 bg-white hover:bg-slate-100 text-slate-500 text-[9px] leading-none">
                                                        <i class="fas fa-chevron-up" aria-hidden="true"></i>
                                                    </button>
                                                    <button type="button" onclick="moveDukRow(this, 1)" title="Geser turun"
                                                        class="w-5 h-3.5 flex items-center justify-center rounded border border-slate-200 bg-white hover:bg-slate-100 text-slate-500 text-[9px] leading-none">
                                                        <i class="fas fa-chevron-down" aria-hidden="true"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="p-3 font-bold text-slate-800 search-name"><?= htmlspecialchars($user['full_name']) ?></td>
                                        <td class="p-3 text-slate-500 font-mono"><?= htmlspecialchars($user['username']) ?></td>
                                        <td class="p-3 text-slate-500 font-medium search-nip"><?= htmlspecialchars($user['nip'] ?? '-') ?></td>
                                        <td class="p-3">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[9px] font-bold <?= $user['role'] === 'admin' ? 'bg-[#e6f1f4] text-[#134e5c] border border-[#b8d8e0]' : 'bg-blue-50 text-blue-700 border border-blue-100' ?>">
                                                <?= htmlspecialchars(strtoupper($user['role'])) ?>
                                            </span>
                                        </td>
                                        <td class="p-3">
                                            <?php if ($user['role'] === 'admin'): ?>
                                                <span class="text-slate-300 text-[10px] font-medium">-</span>
                                            <?php else: ?>
                                                <div class="flex items-center gap-2">
                                                    <?php
                                                    $isRegistered = !empty($user['face_descriptor']) || !empty($user['face_photo']);
                                                    $isPending = !empty($user['pending_face_descriptor']) || !empty($user['pending_face_photo']);
                                                    $uPhoto = $user['face_photo'] ?? '';
                                                    $uPhotoExists = !empty($uPhoto) && file_exists(__DIR__ . '/../uploads/face_references/' . $uPhoto);
                                                    if (!empty($uPhoto) && !$uPhotoExists) {
                                                        $allRefFiles = glob(__DIR__ . '/../uploads/face_references/*');
                                                        if ($allRefFiles) {
                                                            $uLower = strtolower($uPhoto);
                                                            foreach ($allRefFiles as $rf) {
                                                                if (strtolower(basename($rf)) === $uLower) {
                                                                    $uPhoto = basename($rf);
                                                                    $uPhotoExists = true;
                                                                    break;
                                                                }
                                                            }
                                                        }
                                                    }
                                                    ?>
                                                    <?php if ($isRegistered): ?>
                                                        <?php if ($uPhotoExists): ?>
                                                            <div class="w-7 h-7 rounded-full overflow-hidden border border-emerald-300  flex-shrink-0">
                                                                <img src="../uploads/face_references/<?= htmlspecialchars($uPhoto) ?>" class="w-full h-full object-cover">
                                                            </div>
                                                        <?php else: ?>
                                                            <div class="w-7 h-7 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center font-bold text-[10px] flex-shrink-0 border border-emerald-200" title="Vektor Biometrik Terdaftar">
                                                                <i class="fas fa-user-check"></i>
                                                            </div>
                                                        <?php endif; ?>
                                                        <span class="text-[10px] text-emerald-600 font-bold"><i class="fas fa-check-circle"></i> Terdaftar</span>
                                                    <?php elseif ($isPending): ?>
                                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[9px] bg-amber-50 text-amber-700 font-bold border border-amber-100">
                                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>Pending
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[9px] bg-rose-50 text-rose-700 font-bold border border-rose-100">
                                                            <span class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>Belum Terdaftar
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="p-3 action-buttons text-center">
                                            <div class="inline-flex items-center gap-2">
                                                <a href="manage_guru_absensi.php?edit=<?= $user['id'] ?>"
                                                    class="inline-flex items-center text-blue-600 hover:text-blue-800 font-semibold transition-colors">
                                                    <i class="fas fa-edit mr-1"></i> Edit
                                                </a>
                                                <?php if (!empty($user['face_descriptor']) || !empty($user['pending_face_descriptor'])): ?>
                                                    <button type="button"
                                                        onclick="confirmResetFace(<?= $user['id'] ?>, '<?= htmlspecialchars(addslashes($user['full_name'])) ?>')"
                                                        class="inline-flex items-center bg-amber-50 hover:bg-amber-100 text-amber-700 py-1 px-2.5 rounded-lg border border-amber-200 text-[10px] font-semibold transition-colors ">
                                                        <i class="fas fa-undo mr-1"></i> Reset Wajah
                                                    </button>
                                                <?php endif; ?>
                                                <button type="button" class="inline-flex items-center bg-rose-50 hover:bg-rose-100 text-rose-600 py-1 px-2.5 rounded-lg border border-rose-100 text-[10px] font-semibold transition-colors "
                                                    onclick="showDeleteConfirmation(<?= $user['id'] ?>, '<?= htmlspecialchars(addslashes($user['full_name'])) ?>')">
                                                    <i class="fas fa-trash-alt mr-1"></i> Hapus
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-10">
                        <i class="fas fa-users-slash text-4xl text-slate-300 mb-3"></i>
                        <p class="text-slate-400 text-xs">Belum ada akun guru atau admin terdaftar.</p>
                    </div>
                <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <!-- Reusable Custom Confirmation Modal -->
    <div id="customConfirmModal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 hidden p-4">
        <div class="bg-white rounded-2xl p-6 max-w-sm w-full border border-slate-200 transform scale-95 transition-colors duration-200" id="confirmModalContent">
            <div class="mb-4 flex justify-center">
                <div id="confirmIconBg" class="w-12 h-12 rounded-full flex items-center justify-center bg-[#e6f1f4] text-[#1b6c80] border">
                    <i id="confirmIcon" class="fas fa-question-circle text-xl"></i>
                </div>
            </div>
            <h3 id="confirmTitle" class="text-lg font-bold font-display text-slate-800 text-center mb-1.5">Konfirmasi</h3>
            <p id="confirmMessage" class="text-xs text-slate-500 text-center leading-relaxed mb-6">Apakah Anda yakin ingin melakukan tindakan ini?</p>
            <div class="flex items-center gap-2.5">
                <button id="confirmCancelBtn" class="flex-1 border border-slate-200 hover:bg-slate-50 text-slate-600 font-semibold py-2 rounded-xl text-xs transition-colors">
                    Batal
                </button>
                <button id="confirmYesBtn" class="flex-1 text-white font-semibold py-2 rounded-xl text-xs transition-colors ">
                    Ya, Lanjutkan
                </button>
            </div>
        </div>
    </div>

    <!-- Scripting controls -->
    <!-- Scripting controls -->
    <script>
        window.CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;

        function renumberDukRows() {
            const rows = document.querySelectorAll('#teacher-table-body tr');
            rows.forEach((row, idx) => {
                const inp = row.querySelector('.sort-order-input');
                if (inp) inp.value = idx + 1;
            });
        }

        function moveDukRow(btn, dir) {
            const row = btn.closest('tr');
            const tbody = document.getElementById('teacher-table-body');
            if (!row || !tbody) return;
            if (dir < 0 && row.previousElementSibling) {
                tbody.insertBefore(row, row.previousElementSibling);
                renumberDukRows();
            } else if (dir > 0 && row.nextElementSibling) {
                tbody.insertBefore(row.nextElementSibling, row);
                renumberDukRows();
            }
        }
    </script>
    <script src="js/admin_absensi.js"></script>
    <script src="js/admin_manage_guru_absensi.js"></script>
</body>

</html>



