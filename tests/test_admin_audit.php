<?php
/**
 * tests/test_admin_audit.php
 * Verifikasi perbaikan keamanan, navigasi, dan desain anti-AI-slop pada modul Admin
 * (laporan_harian/admin/ dan linum/admin/).
 */

$root = realpath(__DIR__ . '/..');
$failures = [];
$passed = 0;

function check(string $name, bool $condition, string $detail = ''): void
{
    global $failures, $passed;
    if ($condition) {
        $passed++;
        echo "[PASS] $name\n";
    } else {
        $failures[] = "$name" . ($detail ? " — $detail" : '');
        echo "[FAIL] $name" . ($detail ? " — $detail" : '') . "\n";
    }
}

// 1. laporan_harian/layout/admin_sidebar.php anti-slop checks
$lhSidebar = file_get_contents($root . '/laporan_harian/layout/admin_sidebar.php');
check('admin_sidebar.php removes dark green gradient sidebar',
    !str_contains($lhSidebar, 'linear-gradient(180deg, #0d4514'),
    'Dark green gradient sidebar still present'
);
check('admin_sidebar.php removes backdrop-filter glass',
    !str_contains($lhSidebar, 'backdrop-filter'),
    'backdrop-filter still present'
);
check('admin_sidebar.php removes amber gradient avatar',
    !str_contains($lhSidebar, 'linear-gradient(135deg, #f59e0b'),
    'Amber gradient avatar still present'
);
check('admin_sidebar.php loads admin_antislop.css',
    str_contains($lhSidebar, 'admin_antislop.css'),
    'Missing shared admin_antislop.css link'
);
check('admin_sidebar.php includes link to Linum admin module',
    str_contains($lhSidebar, '../../linum/admin/dashboard.php'),
    'Missing link to Linum module in admin sidebar'
);

// 2. laporan_harian/assets/admin_antislop.css exists & uses institutional teal (no indigo/violet)
$antislopCssPath = $root . '/laporan_harian/assets/admin_antislop.css';
check('laporan_harian/assets/admin_antislop.css exists', file_exists($antislopCssPath));
if (file_exists($antislopCssPath)) {
    $css = file_get_contents($antislopCssPath);
    check('admin_antislop.css uses institutional teal #1b6c80 (no #4f46e5)',
        str_contains($css, '#1b6c80') && !str_contains($css, '#4f46e5') && !str_contains($css, '#7c3aed'),
        'Found indigo/violet or missing #1b6c80'
    );
}

// 3. laporan_harian/assets/style.css replaces indigo #4f46e5 primary
$lhStyle = file_get_contents($root . '/laporan_harian/assets/style.css');
check('laporan_harian/assets/style.css replaces --primary: #4f46e5',
    !str_contains($lhStyle, '--primary: #4f46e5'),
    'Old indigo --primary: #4f46e5 still in style.css'
);

// 4. laporan_harian/admin/dashboard_admin.php removes purple buttons & fixes session order
$dashAdmin = file_get_contents($root . '/laporan_harian/admin/dashboard_admin.php');
check('dashboard_admin.php removes chip-btn-purple',
    !str_contains($dashAdmin, 'chip-btn-purple'),
    'chip-btn-purple still used in dashboard_admin.php'
);
$first300Dash = substr($dashAdmin, 0, 300);
$posSessDash = strpos($first300Dash, 'session_start()');
$posReqDash  = strpos($first300Dash, 'require_once');
check('dashboard_admin.php loads db_connect.php before session_start()',
    $posSessDash === false || ($posReqDash !== false && $posReqDash < $posSessDash),
    'session_start() called before db_connect.php cookie hardening'
);

// 5. Standalone absensi admin pages remove backdrop-filter glass & fix session_start() order
$absensiPages = [
    'laporan_harian/admin/admin_absensi.php',
    'laporan_harian/admin/manage_guru_absensi.php',
    'laporan_harian/admin/rekap_absensi.php',
    'laporan_harian/admin/settings_absensi.php',
];
foreach ($absensiPages as $rel) {
    $src = file_get_contents($root . '/' . $rel);
    check("$rel removes backdrop-filter glass", !str_contains($src, 'backdrop-filter'), 'backdrop-filter still present');
    $first300 = substr($src, 0, 300);
    $ps = strpos($first300, 'session_start()');
    $pr = strpos($first300, 'require_once');
    check("$rel loads config before session_start()",
        $ps === false || ($pr !== false && $pr < $ps),
        'session_start() called before config/db_connect'
    );
}
$rekapSrc = file_get_contents($root . '/laporan_harian/admin/rekap_absensi.php');
check('rekap_absensi.php removes violet #7c3aed', !str_contains($rekapSrc, '#7c3aed'), 'Found #7c3aed');

// 6. linum/admin/sidebar.php bug fixes & anti-slop
$linumSidebar = file_get_contents($root . '/linum/admin/sidebar.php');
check('linum/admin/sidebar.php routes admin back to dashboard_admin.php',
    str_contains($linumSidebar, 'dashboard_admin.php'),
    'Admin back link still hardcoded to guru/dashboard_guru.php'
);
check('linum/admin/sidebar.php restricts manage_db.php nav link to admin role',
    (bool)preg_match('/role.*?===.*?[\'"]admin[\'"].*?manage_db\.php/s', $linumSidebar),
    'manage_db.php link shown to non-admin guru users'
);
check('linum/admin/sidebar.php removes indigo ui-avatars.com external dependency',
    !str_contains($linumSidebar, 'background=4f46e5'),
    'Still uses ui-avatars.com with indigo #4f46e5'
);

// 7. linum/admin/layout.css & header.php anti-slop
$linumCss = file_get_contents($root . '/linum/admin/layout.css');
check('linum/admin/layout.css replaces indigo #4f46e5 with institutional teal',
    !str_contains($linumCss, '#4f46e5') && str_contains($linumCss, '#1b6c80'),
    'Old indigo #4f46e5 still in linum/admin/layout.css'
);
check('linum/admin/layout.css removes backdrop-filter',
    !str_contains($linumCss, 'backdrop-filter'),
    'backdrop-filter still in linum/admin/layout.css'
);
$linumHeader = file_get_contents($root . '/linum/admin/header.php');
check('linum/admin/header.php updates theme-color from indigo #4f46e5',
    !str_contains($linumHeader, '#4f46e5'),
    'Old indigo theme-color still in linum/admin/header.php'
);

echo "\nSummary: $passed passed, " . count($failures) . " failed.\n";
exit(count($failures) > 0 ? 1 : 0);
