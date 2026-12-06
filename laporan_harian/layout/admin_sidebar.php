<?php
// Admin Sidebar Component
// Include this file in all admin pages to ensure uniform sidebar & anti-slop theme

// Ambil nama sekolah dari superadmin.db berdasarkan school_id di session
$sidebar_school_name  = 'Sekolah';
$sidebar_school_level = '';
$sidebar_school_code  = $_SESSION['school_id'] ?? '';
$sidebar_school_logo  = '';

if ($sidebar_school_code && $sidebar_school_code !== 'default') {
    try {
        $saas_db_path = __DIR__ . '/../../saas_data/superadmin.db';
        if (file_exists($saas_db_path)) {
            $saas_pdo = new PDO('sqlite:' . $saas_db_path);
            $saas_pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $school_row = $saas_pdo->prepare("SELECT school_name, school_level FROM schools WHERE school_code = ?");
            $school_row->execute([$sidebar_school_code]);
            $school_row = $school_row->fetch(PDO::FETCH_ASSOC);
            if ($school_row) {
                $sidebar_school_name  = $school_row['school_name'];
                $sidebar_school_level = $school_row['school_level'] ?? '';
            }
        }
    } catch (Exception $e) {}
} elseif (!$sidebar_school_code || $sidebar_school_code === 'default') {
    try {
        $check_db = isset($db) ? $db : (isset($pdo) ? $pdo : null);
        if ($check_db) {
            $stmt = $check_db->query("SELECT school_name FROM settings LIMIT 1");
            $row  = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
            if ($row && !empty($row['school_name'])) {
                $sidebar_school_name = $row['school_name'];
            }
        }
    } catch (Exception $e) {}
}

// Resolusi logo sekolah dari database tenant aktif
try {
    $tenant_db = '';
    if ($sidebar_school_code && $sidebar_school_code !== 'default' && preg_match('/^school_\d{3,6}$/', $sidebar_school_code)) {
        $tenant_db = __DIR__ . '/../../saas_data/' . $sidebar_school_code . '/laporan.db';
    } else {
        $tenant_db = __DIR__ . '/../database/laporan.db';
    }

    if (file_exists($tenant_db)) {
        $tdb = new PDO('sqlite:' . $tenant_db);
        $s_row = $tdb->query("SELECT school_logo, school_name FROM settings LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($s_row) {
            if (empty($sidebar_school_name) || $sidebar_school_name === 'Sekolah') {
                $sidebar_school_name = $s_row['school_name'] ?? $sidebar_school_name;
            }
            if (!empty($s_row['school_logo'])) {
                $raw_logo = trim($s_row['school_logo']);
                $clean_logo = str_starts_with($raw_logo, '../') ? substr($raw_logo, 3) : $raw_logo;
                if (file_exists(__DIR__ . '/../' . $clean_logo)) {
                    $sidebar_school_logo = '../' . $clean_logo;
                } elseif (file_exists(__DIR__ . '/../../' . $clean_logo)) {
                    $sidebar_school_logo = '../../' . $clean_logo;
                } elseif (file_exists(__DIR__ . '/../uploads/' . basename($clean_logo))) {
                    $sidebar_school_logo = '../uploads/' . basename($clean_logo);
                }
            }
        }
    }
} catch (Exception $e) {}

// Fallback ke Tut Wuri Handayani di folder assets jika sekolah tidak memiliki logo
if (empty($sidebar_school_logo)) {
    $tutwuri_candidates = [
        '../../assets/images/tutwuri_handayani.png' => __DIR__ . '/../../assets/images/tutwuri_handayani.png',
        '../uploads/6a2522c03eee1_Logo-Tut-Wuri-Handayani-PNG-Warna.png' => __DIR__ . '/../uploads/6a2522c03eee1_Logo-Tut-Wuri-Handayani-PNG-Warna.png',
        '../uploads/6a2522b8dac23_Logo-Tut-Wuri-Handayani-PNG-Warna.png' => __DIR__ . '/../uploads/6a2522b8dac23_Logo-Tut-Wuri-Handayani-PNG-Warna.png'
    ];
    foreach ($tutwuri_candidates as $url => $path) {
        if (file_exists($path)) {
            $sidebar_school_logo = $url;
            break;
        }
    }
}

$current_page = basename($_SERVER['PHP_SELF']);
$user_photo   = $_SESSION['profile_photo'] ?? ($_SESSION['photo'] ?? '');
$user_name    = $_SESSION['full_name'] ?? 'Admin';

$profile_img_path = '';
if (!empty($user_photo) && file_exists(__DIR__ . '/../uploads/profile/' . $user_photo)) {
    $profile_img_path = '../uploads/profile/' . $user_photo;
}
?>
<link rel="stylesheet" href="../assets/admin_antislop.css">
<aside class="sidebar" id="sidebar" aria-label="Navigasi Admin Sekolah">
    <!-- School Identity -->
    <a href="dashboard_admin.php" class="sidebar-school-badge" style="text-decoration:none;">
        <div class="school-badge-icon">
            <?php if ($sidebar_school_logo): ?>
                <img src="<?= htmlspecialchars($sidebar_school_logo) ?>" alt="Logo <?= htmlspecialchars($sidebar_school_name) ?>" class="school-badge-img">
            <?php else: ?>
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="#1b6c80" viewBox="0 0 16 16">
                    <path d="M8.277.084a.5.5 0 0 0-.554 0l-7.5 5A.5.5 0 0 0 .5 6H2v.5a.5.5 0 0 0 .5.5H3v5h-.5a.5.5 0 0 0 0 1h10a.5.5 0 0 0 0-1H12V7h.5a.5.5 0 0 0 .5-.5V6h1.5a.5.5 0 0 0 .277-.916zM12 7v5H9V7zM8 7v5H5V7zM4 7v5H3V7zm5-1H7V5h2zm1 0V5.5a.5.5 0 0 0-.5-.5h-3a.5.5 0 0 0-.5.5V6H3.376l4.624-3.082L12.624 6z"/>
                </svg>
            <?php endif; ?>
        </div>
        <div class="school-badge-info">
            <div class="school-badge-name" title="<?= htmlspecialchars($sidebar_school_name) ?>"><?= htmlspecialchars($sidebar_school_name) ?></div>
            <div class="school-badge-level"><?= $sidebar_school_level ? htmlspecialchars(strtoupper($sidebar_school_level)) . ' · ' : '' ?>Panel Admin</div>
        </div>
    </a>

    <!-- Profile Section -->
    <div class="sidebar-profile">
        <?php if ($profile_img_path): ?>
            <img src="<?= htmlspecialchars($profile_img_path) ?>" alt="Profil" class="sidebar-profile-img">
        <?php else: ?>
            <div class="sidebar-profile-avatar">
                <?= htmlspecialchars(strtoupper(substr($user_name, 0, 2))) ?>
            </div>
        <?php endif; ?>
        <div class="sidebar-profile-info">
            <div class="sidebar-profile-name"><?= htmlspecialchars($user_name) ?></div>
            <div class="sidebar-profile-role">Kepala Sekolah</div>
        </div>
    </div>

    <nav>
        <div class="sidebar-group-label">Utama</div>
        <a href="dashboard_admin.php" class="nav-link <?= $current_page === 'dashboard_admin.php' ? 'active' : '' ?>">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M8 4a.5.5 0 0 1 .5.5V6a.5.5 0 0 1-1 0V4.5A.5.5 0 0 1 8 4zM3.732 5.732a.5.5 0 0 1 .707 0l.915.914a.5.5 0 1 1-.708.708l-.914-.915a.5.5 0 0 1 0-.707zM2 10a.5.5 0 0 1 .5-.5h1.586a.5.5 0 0 1 0 1H2.5A.5.5 0 0 1 2 10zm9.5 0a.5.5 0 0 1 .5-.5h1.5a.5.5 0 0 1 0 1H12a.5.5 0 0 1-.5-.5zm.754-4.246a.389.389 0 0 0-.527-.02L7.547 9.31a.91.91 0 1 0 1.302 1.258l3.434-4.297a.389.389 0 0 0-.029-.518z" />
                <path fill-rule="evenodd" d="M0 10a8 8 0 1 1 15.547 2.661c-.442 1.253-1.845 1.602-2.932 1.25C11.309 13.488 9.475 13 8 13c-1.474 0-3.31.488-4.615.911-1.087.352-2.49.003-2.932-1.25A7.988 7.988 0 0 1 0 10zm8-7a7 7 0 0 0-6.603 9.329c.203.575.923.876 1.68.63C4.397 12.533 6.358 12 8 12s3.604.532 4.923.96c.757.245 1.477-.056 1.68-.631A7 7 0 0 0 8 3z" />
            </svg>
            <span>Dashboard</span>
        </a>

        <a href="monitoring.php" class="nav-link <?= $current_page === 'monitoring.php' || $current_page === 'review_laporan.php' ? 'active' : '' ?>">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M1 2.5A1.5 1.5 0 0 1 2.5 1h3A1.5 1.5 0 0 1 7 2.5v3A1.5 1.5 0 0 1 5.5 7h-3A1.5 1.5 0 0 1 1 5.5v-3zM2.5 2a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3zm6.5.5A1.5 1.5 0 0 1 10.5 1h3A1.5 1.5 0 0 1 15 2.5v3A1.5 1.5 0 0 1 13.5 7h-3A1.5 1.5 0 0 1 9 5.5v-3zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3zM1 10.5A1.5 1.5 0 0 1 2.5 9h3A1.5 1.5 0 0 1 7 10.5v3A1.5 1.5 0 0 1 5.5 15h-3A1.5 1.5 0 0 1 1 13.5v-3zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3zm6.5.5A1.5 1.5 0 0 1 10.5 9h3a1.5 1.5 0 0 1 1.5 1.5v3a1.5 1.5 0 0 1-1.5 1.5h-3A1.5 1.5 0 0 1 9 13.5v-3zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3z" />
            </svg>
            <span>Monitoring Laporan</span>
        </a>

        <a href="rekap_absensi.php" class="nav-link <?= $current_page === 'rekap_absensi.php' ? 'active' : '' ?>">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M4 2.5a.5.5 0 0 1 .5-.5h7a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-.5.5h-7a.5.5 0 0 1-.5-.5v-2zm0 4a.5.5 0 0 1 .5-.5h7a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-.5.5h-7a.5.5 0 0 1-.5-.5v-2zm0 4a.5.5 0 0 1 .5-.5h7a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-.5.5h-7a.5.5 0 0 1-.5-.5v-2z" />
            </svg>
            <span>Rekap Absensi</span>
        </a>

        <a href="users.php" class="nav-link <?= $current_page === 'users.php' ? 'active' : '' ?>">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M15 14s1 0 1-1-1-4-5-4-5 3-5 4 1 1 1 1h8Zm-7.978-1A.261.261 0 0 1 7 12.996c.001-.264.167-1.03.76-1.72C8.312 10.629 9.282 10 11 10c1.717 0 2.687.63 3.24 1.276.593.69.758 1.457.76 1.72l-.008.002a.274.274 0 0 1-.014.002H7.022ZM11 7a2 2 0 1 0 0-4 2 2 0 0 0 0 4Zm3-2a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM6.936 9.28a5.88 5.88 0 0 0-1.23-.247A7.35 7.35 0 0 0 5 9c-4 0-5 3-5 4 0 .667.333 1 1 1h4.216A2.238 2.238 0 0 1 5 13c0-1.01.377-2.042 1.09-2.904.243-.294.526-.569.846-.816ZM4.92 10A5.493 5.493 0 0 0 4 13H1c0-.26.164-1.03.76-1.724.545-.636 1.492-1.256 3.16-1.275ZM1.5 5.5a3 3 0 1 1 6 0 3 3 0 0 1-6 0Zm3-2a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z" />
            </svg>
            <span>Manajemen User</span>
        </a>

        <div class="sidebar-group-label">Administrasi &amp; Data</div>

        <a href="admin_administrasi_managedata.php" class="nav-link <?= $current_page === 'admin_administrasi_managedata.php' ? 'active' : '' ?>">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M8 4.754a3.246 3.246 0 1 0 0 6.492 3.246 3.246 0 0 0 0-6.492zM5.754 8a2.246 2.246 0 1 1 4.492 0 2.246 2.246 0 0 1-4.492 0z"/>
                <path d="M9.796 1.343c-.527-1.79-3.065-1.79-3.592 0l-.094.319a.873.873 0 0 1-1.255.52l-.292-.16c-1.64-.892-3.433.902-2.54 2.541l.159.292a.873.873 0 0 1-.52 1.255l-.319.094c-1.79.527-1.79 3.065 0 3.592l.319.094a.873.873 0 0 1 .52 1.255l-.16.292c-.892 1.64.901 3.434 2.541 2.54l.292-.159a.873.873 0 0 1 1.255.52l.094.319c.527 1.79 3.065 1.79 3.592 0l.094-.319a.873.873 0 0 1 1.255-.52l.292.16c1.64.893 3.434-.902 2.54-2.541l-.159-.292a.873.873 0 0 1 .52-1.255l.319-.094c1.79-.527 1.79-3.065 0-3.592l-.319-.094a.873.873 0 0 1-.52-1.255l.16-.292c.893-1.64-.902-3.433-2.541-2.54l-.292.159a.873.873 0 0 1-1.255-.52l-.094-.319z"/>
            </svg>
            <span>Data Master</span>
        </a>

        <a href="admin_administrasi.php" class="nav-link <?= $current_page === 'admin_administrasi.php' ? 'active' : '' ?>">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M1 2.5A1.5 1.5 0 0 1 2.5 1h3A1.5 1.5 0 0 1 7 2.5v3A1.5 1.5 0 0 1 5.5 7h-3A1.5 1.5 0 0 1 1 5.5v-3zM2.5 2a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3zm6.5.5A1.5 1.5 0 0 1 10.5 1h3A1.5 1.5 0 0 1 15 2.5v3A1.5 1.5 0 0 1 13.5 7h-3A1.5 1.5 0 0 1 9 5.5v-3zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3zM1 10.5A1.5 1.5 0 0 1 2.5 9h3A1.5 1.5 0 0 1 7 10.5v3A1.5 1.5 0 0 1 5.5 15h-3A1.5 1.5 0 0 1 1 13.5v-3zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3zm6.5.5A1.5 1.5 0 0 1 10.5 9h3a1.5 1.5 0 0 1 1.5 1.5v3a1.5 1.5 0 0 1-1.5 1.5h-3A1.5 1.5 0 0 1 9 13.5v-3zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3z"/>
            </svg>
            <span>Administrasi Sekolah</span>
        </a>

        <a href="admin_statistik.php" class="nav-link <?= $current_page === 'admin_statistik.php' ? 'active' : '' ?>">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M10 12.5a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v2a.5.5 0 0 0 1 0v-2A1.5 1.5 0 0 0 9.5 2h-8A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-2a.5.5 0 0 0-1 0v2z"/>
                <path d="M14.5 1a.5.5 0 0 0-.5.5v12a.5.5 0 0 0 1 0v-12a.5.5 0 0 0-.5-.5zm-4 4a.5.5 0 0 0-.5.5v8a.5.5 0 0 0 1 0v-8a.5.5 0 0 0-.5-.5zm-4 4a.5.5 0 0 0-.5.5v4a.5.5 0 0 0 1 0v-4a.5.5 0 0 0-.5-.5z"/>
            </svg>
            <span>Rekap &amp; Analitik</span>
        </a>

        <div class="sidebar-group-label">Modul &amp; Pengaturan</div>

        <a href="../../linum/admin/dashboard.php" class="nav-link">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M1 2.828c.885-.37 2.154-.769 3.388-.893 1.33-.134 2.458.063 3.112.752v9.746c-.935-.53-2.12-.603-3.213-.493-1.18.12-2.37.461-3.287.811V2.828zm7.5-.141c.654-.689 1.782-.886 3.112-.752 1.234.124 2.503.523 3.388.893v9.923c-.918-.35-2.107-.692-3.287-.81-1.094-.111-2.278-.039-3.213.492V2.687zM8 1.783C7.015.936 5.587.81 4.287.94c-1.514.153-3.042.672-3.994 1.105A.5.5 0 0 0 0 2.5v11a.5.5 0 0 0 .707.455c.882-.4 2.303-.881 3.68-1.02 1.409-.142 2.59.087 3.223.877a.5.5 0 0 0 .78 0c.633-.79 1.814-1.019 3.222-.877 1.378.139 2.8.62 3.681 1.02A.5.5 0 0 0 16 13.5v-11a.5.5 0 0 0-.293-.455c-.952-.433-2.48-.952-3.994-1.105C10.413.809 8.985.936 8 1.783z"/>
            </svg>
            <span>Literasi &amp; Numerasi</span>
        </a>

        <a href="settings_absensi.php" class="nav-link <?= $current_page === 'settings_absensi.php' || $current_page === 'admin_settings.php' ? 'active' : '' ?>">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M9.405 1.05c-.413-1.4-2.397-1.4-2.81 0l-.1.34a1.464 1.464 0 0 1-2.105.872l-.31-.17c-1.283-.698-2.686.705-1.987 1.987l.169.311c.446.82.023 1.841-.872 2.105l-.34.1c-1.4.413-1.4 2.397 0 2.81l.34.1a1.464 1.464 0 0 1 .872 2.105l-.17.31c-.698 1.283.705 2.686 1.987 1.987l.311-.169a1.464 1.464 0 0 1 2.105.872l.1.34c.413 1.4 2.397 1.4 2.81 0l.1-.34a1.464 1.464 0 0 1 2.105-.872l.31.17c1.283.698 2.686-.705 1.987-1.987l-.169-.311a1.464 1.464 0 0 1 .872-2.105l.34-.1c1.4-.413 1.4-2.397 0-2.81l-.34-.1a1.464 1.464 0 0 1-.872-2.105l.17-.31c.698-1.283-.705-2.686-1.987-1.987l-.311.169a1.464 1.464 0 0 1-2.105-.872l-.1-.34zM8 10.93a2.929 2.929 0 1 1 0-5.86 2.929 2.929 0 0 1 0 5.858z"/>
            </svg>
            <span>Pengaturan Sekolah</span>
        </a>

        <div class="nav-divider"></div>

        <a href="../logout.php" class="nav-link nav-link-danger">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path fill-rule="evenodd" d="M10 12.5a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v2a.5.5 0 0 0 1 0v-2A1.5 1.5 0 0 0 9.5 2h-8A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-2a.5.5 0 0 0-1 0v2z" />
                <path fill-rule="evenodd" d="M15.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 0 0-.708.708L14.293 7.5H5.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708l3-3z" />
            </svg>
            <span>Keluar</span>
        </a>
    </nav>
</aside>
