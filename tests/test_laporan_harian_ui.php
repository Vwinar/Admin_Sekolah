<?php
/**
 * tests/test_laporan_harian_ui.php
 * Verifikasi menyeluruh tampilan anti-AI-slop pada modul laporan_harian (admin & guru).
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

// 1. Admin analytics pages: no rainbow gradients (#667eea, #764ba2, #f093fb, #4facfe)
$analyticsPages = [
    'laporan_harian/admin/admin_analisis_akademik.php',
    'laporan_harian/admin/admin_nilai_perkelas.php',
    'laporan_harian/admin/admin_statistik.php',
];
foreach ($analyticsPages as $rel) {
    $src = file_get_contents($root . '/' . $rel);
    $hasRainbow = str_contains($src, '#667eea') || str_contains($src, '#764ba2') || str_contains($src, '#f093fb') || str_contains($src, '#4facfe');
    check("$rel removes rainbow gradient cards", !$hasRainbow, 'Found rainbow gradient hex (#667eea/#764ba2/#f093fb/#4facfe)');
}
$nilaiSrc = file_get_contents($root . '/laporan_harian/admin/admin_nilai_perkelas.php');
check('admin_nilai_perkelas.php removes violet #7c3aed', !str_contains($nilaiSrc, '#7c3aed'), 'Found #7c3aed');

// 2. Admin core pages: no backdrop-filter, no #0d4514 dark green override, no #7c3aed violet
$adminCore = [
    'laporan_harian/admin/monitoring.php',
    'laporan_harian/admin/users.php',
    'laporan_harian/admin/admin_administrasi_managedata.php',
    'laporan_harian/admin/review_laporan.php',
];
foreach ($adminCore as $rel) {
    $src = file_get_contents($root . '/' . $rel);
    check("$rel removes backdrop-filter", !str_contains($src, 'backdrop-filter'), 'backdrop-filter still present');
    check("$rel removes #0d4514 and #7c3aed", !str_contains($src, '#0d4514') && !str_contains($src, '#7c3aed'), 'Found #0d4514 or #7c3aed');
}

// 3. Guru sidebar (user_sidebar.php): loads admin_antislop.css, clean Eduvay branding (no hardcoded LaporanApp)
$guruSidebar = file_get_contents($root . '/laporan_harian/layout/user_sidebar.php');
check('user_sidebar.php loads admin_antislop.css', str_contains($guruSidebar, 'admin_antislop.css'), 'Missing admin_antislop.css');
check('user_sidebar.php replaces hardcoded LaporanApp brand', !str_contains($guruSidebar, '>LaporanApp<'), 'Hardcoded LaporanApp still present');
check('user_sidebar.php removes inline sky-blue pill badge', !str_contains($guruSidebar, 'background: #e0f2fe'), 'Inline sky-blue pill still present');

// 4. Guru pages: remove indigo #4f46e5 and backdrop-filter
$guruPages = [
    'laporan_harian/guru/absensi.php',
    'laporan_harian/guru/absensi_preview.php',
    'laporan_harian/guru/laporan_baru.php',
    'laporan_harian/guru/administrasi.php',
    'laporan_harian/guru/riwayat.php',
];
foreach ($guruPages as $rel) {
    $src = file_get_contents($root . '/' . $rel);
    check("$rel removes backdrop-filter", !str_contains($src, 'backdrop-filter'), 'backdrop-filter still present');
    check("$rel removes indigo #4f46e5", !str_contains($src, '#4f46e5'), 'Indigo #4f46e5 still present');
}

echo "\nSummary: $passed passed, " . count($failures) . " failed.\n";
exit(count($failures) > 0 ? 1 : 0);
