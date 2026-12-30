<?php
/**
 * superadmin/includes/layout_shell.php
 * Shell bersama untuk seluruh halaman Superadmin (Framed Sheet).
 * Menghindari duplikasi sidebar & topbar di setiap file.
 */

function sa_render_head(string $title): void
{
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    ob_start();
    include __DIR__ . '/../../config/pwa_head.php';
    $pwaHead = ob_get_clean();
    echo <<<HTML
<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
{$pwaHead}
    <title>{$safeTitle} — Eduvay Superadmin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/superadmin.css">
    <script src="js/theme.js"></script>
</head>
<body>
<div class="nav-backdrop" id="navBackdrop"></div>
<div class="app-shell">
HTML;
}

function sa_render_shell_start(string $activeNav, string $breadcrumbLabel): void
{
    $saName    = $_SESSION['superadmin_name'] ?? 'Superadmin';
    $saInitial = strtoupper(substr($saName, 0, 1));
    $safeName  = htmlspecialchars($saName, ENT_QUOTES, 'UTF-8');
    $safeInit  = htmlspecialchars($saInitial, ENT_QUOTES, 'UTF-8');
    $safeCrumb = htmlspecialchars($breadcrumbLabel, ENT_QUOTES, 'UTF-8');
    $nowLabel  = date('d M Y, H:i') . ' WIB';

    $is = fn(string $key): string => $activeNav === $key ? ' active' : '';

    echo <<<HTML
<aside class="sidebar" aria-label="Navigasi Superadmin">
    <div class="sidebar-brand">
        <a href="dashboard.php" class="brand-link">
            <span class="brand-mark" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 26 26" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <rect x="1.5" y="1.5" width="23" height="23" rx="6" stroke="var(--accent)" stroke-width="2"/>
                    <path d="M8 9.5H18M8 13H15M8 16.5H18" stroke="var(--accent)" stroke-width="2" stroke-linecap="round"/>
                </svg>
            </span>
            <span class="brand-text">
                <span class="brand-name">Eduvay SaaS</span>
                <span class="brand-scope">Konsol Superadmin</span>
            </span>
        </a>
        <button type="button" class="mobile-close-btn" id="mobileCloseBtn" aria-label="Tutup menu">
            <i class="fas fa-xmark"></i>
        </button>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-group-label">Utama</div>
        <a href="dashboard.php" class="nav-link{$is('dashboard')}" id="nav-dashboard">
            <i class="fas fa-table-columns"></i><span>Ringkasan</span>
        </a>
        <a href="schools.php" class="nav-link{$is('schools')}" id="nav-schools">
            <i class="fas fa-school"></i><span>Kelola Sekolah</span>
        </a>
        <a href="add_school.php" class="nav-link{$is('add_school')}" id="nav-add">
            <i class="fas fa-plus"></i><span>Tambah Sekolah</span>
        </a>

        <div class="nav-group-label">Operasional</div>
        <a href="backup.php" class="nav-link{$is('backup')}" id="nav-backup">
            <i class="fas fa-database"></i><span>Backup Data</span>
        </a>
        <a href="reports.php" class="nav-link{$is('reports')}" id="nav-reports">
            <i class="fas fa-chart-simple"></i><span>Laporan Sistem</span>
        </a>

        <div class="nav-group-label">Keamanan &amp; Data</div>
        <a href="reset_password.php" class="nav-link{$is('reset_password')}" id="nav-reset">
            <i class="fas fa-key"></i><span>Reset Password</span>
        </a>
        <a href="migrate.php" class="nav-link{$is('migrate')}" id="nav-migrate">
            <i class="fas fa-arrows-rotate"></i><span>Migrasi Data Lama</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        <div class="user-row">
            <div class="user-avatar">{$safeInit}</div>
            <div class="user-meta">
                <div class="user-name">{$safeName}</div>
                <div class="user-role">Super Administrator</div>
            </div>
        </div>
        <a href="logout.php" class="btn-logout">
            <i class="fas fa-right-from-bracket"></i><span>Keluar</span>
        </a>
    </div>
</aside>

<div class="main-frame">
    <header class="topbar">
        <div class="topbar-left">
            <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Buka menu">
                <i class="fas fa-bars"></i>
            </button>
            <div class="breadcrumb">
                <span>Eduvay SaaS</span>
                <span class="breadcrumb-sep">/</span>
                <span class="breadcrumb-current">{$safeCrumb}</span>
            </div>
        </div>
        <div class="topbar-right">
            <span class="freshness">{$nowLabel}</span>
            <button type="button" class="theme-toggle-btn" id="themeToggleBtn" aria-label="Beralih tema">
                <i class="fas fa-moon" id="themeToggleIcon"></i>
                <span id="themeToggleText">Gelap</span>
            </button>
        </div>
    </header>

    <main class="sheet">
HTML;
}

function sa_render_shell_end(array $scripts = []): void
{
    echo "\n    </main>\n</div>\n</div>\n";
    foreach ($scripts as $src) {
        $safeSrc = htmlspecialchars($src, ENT_QUOTES, 'UTF-8');
        echo "<script src=\"{$safeSrc}\"></script>\n";
    }
    echo "</body>\n</html>\n";
}
