<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_page = basename($_SERVER['PHP_SELF']);
$user_role    = $_SESSION['role'] ?? 'admin';
$user_name    = $_SESSION['full_name'] ?? 'Admin';
$user_initial = strtoupper(substr($user_name, 0, 2));

$photoPath = !empty($_SESSION['photo']) ? '../../laporan_harian/uploads/profile/' . $_SESSION['photo'] : '';
$checkPath = !empty($_SESSION['photo']) ? __DIR__ . '/../../laporan_harian/uploads/profile/' . $_SESSION['photo'] : '';
$hasPhoto  = !empty($photoPath) && file_exists($checkPath);

// Arahkan tautan "Kembali ke Laporan" sesuai peran (admin vs guru)
$backToLaporanUrl = ($user_role === 'admin')
    ? '../../laporan_harian/admin/dashboard_admin.php'
    : '../../laporan_harian/guru/dashboard_guru.php';
?>
<aside class="sidebar" id="sidebar" aria-label="Navigasi Literasi & Numerasi">
    <a href="dashboard.php" class="sidebar-brand">
        <span class="sidebar-brand-mark" aria-hidden="true"><i class="fas fa-book-open"></i></span>
        <span>Eduvay Linum</span>
    </a>

    <div class="sidebar-profile">
        <?php if ($hasPhoto): ?>
            <img src="<?= htmlspecialchars($photoPath) ?>" class="profile-photo" alt="Profil">
        <?php else: ?>
            <div class="profile-avatar-initial"><?= htmlspecialchars($user_initial) ?></div>
        <?php endif; ?>
        <div class="profile-meta">
            <div class="profile-name"><?= htmlspecialchars($user_name) ?></div>
            <div class="profile-role">
                <?= htmlspecialchars(ucfirst($user_role)) ?>
                <?php if (!empty($_SESSION['assigned_class'])): ?>
                    · <?= htmlspecialchars($_SESSION['assigned_class']) ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <nav>
        <div class="sidebar-group-label">Utama</div>
        <a href="dashboard.php" class="nav-link <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
            <i class="fas fa-table-columns"></i><span>Dashboard</span>
        </a>
        <a href="literasi_numerasi.php" class="nav-link <?= ($current_page === 'literasi_numerasi.php' || $current_page === 'view_literasi_numerasi.php') ? 'active' : '' ?>">
            <i class="fas fa-book-open"></i><span>Literasi &amp; Numerasi</span>
        </a>
        <a href="manage_users.php" class="nav-link <?= ($current_page === 'manage_users.php' || $current_page === 'edit_user.php') ? 'active' : '' ?>">
            <i class="fas fa-users"></i><span>Manajemen User</span>
        </a>
        <a href="manage_books.php" class="nav-link <?= ($current_page === 'manage_books.php' || $current_page === 'edit_book.php') ? 'active' : '' ?>">
            <i class="fas fa-book"></i><span>Manajemen Buku</span>
        </a>

        <div class="sidebar-group-label">Sistem &amp; Akun</div>
        <?php if ($user_role === 'admin'): ?>
        <a href="manage_db.php" class="nav-link <?= $current_page === 'manage_db.php' ? 'active' : '' ?>">
            <i class="fas fa-database"></i><span>Database</span>
        </a>
        <?php endif; ?>
        <a href="profile.php" class="nav-link <?= $current_page === 'profile.php' ? 'active' : '' ?>">
            <i class="fas fa-user"></i><span>Profil Saya</span>
        </a>
        <a href="<?= htmlspecialchars($backToLaporanUrl) ?>" class="nav-link">
            <i class="fas fa-arrow-left"></i><span>Kembali ke Laporan</span>
        </a>
        <a href="../logout.php" class="nav-link nav-link-danger">
            <i class="fas fa-right-from-bracket"></i><span>Keluar</span>
        </a>
    </nav>
</aside>
