<?php
/**
 * Unified Sidebar for Guru Role — Eduvay Framed-Sheet Design System
 * Include this file in all guru pages for consistent navigation & anti-slop theme.
 */

if (!isset($db) && isset($laporanPdo)) {
    $db = $laporanPdo;
}

if (!isset($current_user) && isset($db) && !empty($_SESSION['user_id'])) {
    $stmt_user = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt_user->execute([$_SESSION['user_id']]);
    $current_user = $stmt_user->fetch(PDO::FETCH_ASSOC);
}

$current_page = basename($_SERVER['PHP_SELF']);
$current_dir  = basename(dirname($_SERVER['PHP_SELF']));

if (!function_exists('isActive')) {
    function isActive($page, $dir = null)
    {
        global $current_page, $current_dir;
        if ($dir && $current_dir === $dir) {
            return true;
        }
        if (is_array($page)) {
            return in_array($current_page, $page, true);
        }
        return $current_page === $page;
    }
}

$path_parts     = explode('/', trim(str_replace('\\', '/', dirname($_SERVER['PHP_SELF'])), '/'));
$in_linum_admin = in_array('linum', $path_parts, true) && in_array('admin', $path_parts, true);
$in_journal     = in_array('Journal', $path_parts, true);
$in_guru_folder = in_array('guru', $path_parts, true);

if ($in_linum_admin) {
    $base_path        = '../../laporan_harian/guru/';
    $uploads_base_url = '../../laporan_harian/uploads/';
    $assets_base_url  = '../../laporan_harian/assets/';
    $journal_path     = '../../Journal/';
    $linum_path       = '';
    $logout_path      = '../logout.php';
} elseif ($in_journal) {
    $base_path        = '../laporan_harian/guru/';
    $uploads_base_url = '../laporan_harian/uploads/';
    $assets_base_url  = '../laporan_harian/assets/';
    $journal_path     = '';
    $linum_path       = '../linum/admin/';
    $logout_path      = '../laporan_harian/logout.php';
} elseif ($in_guru_folder) {
    $base_path        = '';
    $uploads_base_url = '../uploads/';
    $assets_base_url  = '../assets/';
    $journal_path     = '../../Journal/';
    $linum_path       = '../../linum/admin/';
    $logout_path      = '../logout.php';
} else {
    $base_path        = 'guru/';
    $uploads_base_url = 'uploads/';
    $assets_base_url  = 'assets/';
    $journal_path     = '../Journal/';
    $linum_path       = '../linum/admin/';
    $logout_path      = 'logout.php';
}

$guru_name  = $_SESSION['full_name'] ?? 'Guru';
$guru_role  = ucfirst($_SESSION['role'] ?? 'guru');
$guru_class = $current_user['assigned_class'] ?? ($_SESSION['assigned_class'] ?? '');
$guru_init  = strtoupper(substr($guru_name, 0, 2));
$has_photo  = !empty($current_user['profile_photo']) && file_exists(__DIR__ . '/../uploads/profile/' . $current_user['profile_photo']);
?>
<link rel="stylesheet" href="<?= htmlspecialchars($assets_base_url) ?>admin_antislop.css">
<aside class="sidebar" id="sidebar" aria-label="Navigasi Guru">
    <a href="<?= htmlspecialchars($base_path) ?>dashboard_guru.php" class="sidebar-school-badge" style="text-decoration:none;">
        <div class="school-badge-icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 26 26" fill="none" xmlns="http://www.w3.org/2000/svg">
                <rect x="1.5" y="1.5" width="23" height="23" rx="6" stroke="#1b6c80" stroke-width="2"/>
                <path d="M8 9.5H18M8 13H15M8 16.5H18" stroke="#1b6c80" stroke-width="2" stroke-linecap="round"/>
            </svg>
        </div>
        <div class="school-badge-info">
            <div class="school-badge-name">Eduvay Guru</div>
            <div class="school-badge-level">Laporan &amp; Presensi</div>
        </div>
    </a>

    <div class="sidebar-profile">
        <?php if ($has_photo): ?>
            <img src="<?= htmlspecialchars($uploads_base_url) ?>profile/<?= htmlspecialchars($current_user['profile_photo']) ?>" alt="Profil" class="sidebar-profile-img">
        <?php else: ?>
            <div class="sidebar-profile-avatar"><?= htmlspecialchars($guru_init) ?></div>
        <?php endif; ?>
        <div class="sidebar-profile-info">
            <div class="sidebar-profile-name"><?= htmlspecialchars($guru_name) ?></div>
            <div class="sidebar-profile-role">
                <?= htmlspecialchars($guru_role) ?><?= $guru_class ? ' · ' . htmlspecialchars($guru_class) : '' ?>
            </div>
        </div>
    </div>

    <nav>
        <div class="sidebar-group-label">Utama</div>
        <a href="<?= htmlspecialchars($base_path) ?>dashboard_guru.php" class="nav-link <?= isActive('dashboard_guru.php') ? 'active' : '' ?>">
            <span>Dashboard</span>
        </a>
        <a href="<?= htmlspecialchars($base_path) ?>absensi.php" class="nav-link <?= isActive('absensi.php') ? 'active' : '' ?>">
            <span>Absensi Saya</span>
        </a>
        <a href="<?= htmlspecialchars($base_path) ?>laporan_baru.php" class="nav-link <?= isActive(['laporan_baru.php', 'laporan_detail.php']) ? 'active' : '' ?>">
            <span>Buat Laporan</span>
        </a>
        <a href="<?= htmlspecialchars($base_path) ?>riwayat.php" class="nav-link <?= isActive('riwayat.php') ? 'active' : '' ?>">
            <span>Riwayat Laporan</span>
        </a>

        <div class="sidebar-group-label">Kelas &amp; Modul</div>
        <a href="<?= htmlspecialchars($base_path) ?>absen_siswa.php" class="nav-link <?= isActive('absen_siswa.php') ? 'active' : '' ?>">
            <span>Absen Siswa</span>
        </a>
        <a href="<?= htmlspecialchars($base_path) ?>administrasi.php" class="nav-link <?= isActive('administrasi.php') ? 'active' : '' ?>">
            <span>Administrasi Kelas</span>
        </a>
        <a href="<?= htmlspecialchars($journal_path) ?>index.php" class="nav-link <?= isActive('index.php', 'Journal') || isActive('templates.php', 'Journal') || isActive('print.php', 'Journal') ? 'active' : '' ?>">
            <span>Jurnal Pembelajaran</span>
        </a>
        <a href="<?= htmlspecialchars($linum_path) ?>dashboard.php" class="nav-link <?= $in_linum_admin ? 'active' : '' ?>">
            <span>Literasi &amp; Numerasi</span>
        </a>

        <div class="sidebar-group-label">Akun</div>
        <a href="<?= htmlspecialchars($base_path) ?>profil.php" class="nav-link <?= isActive('profil.php') ? 'active' : '' ?>">
            <span>Profil Saya</span>
        </a>
        <div class="nav-divider"></div>
        <a href="<?= htmlspecialchars($logout_path) ?>" class="nav-link nav-link-danger">
            <span>Keluar</span>
        </a>
    </nav>
</aside>
<script>
(function () {
    // Always keep mobile drawer closed on initial load (prevents overlay popping open right after login)
    if (window.innerWidth <= 768) {
        var layout = document.querySelector('.dashboard-layout');
        if (layout) layout.classList.add('sidebar-collapsed');
        var toggle = document.getElementById('sidebarToggle');
        if (toggle) toggle.classList.remove('active');
    }
})();
</script>
