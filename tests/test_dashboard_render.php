<?php
/**
 * Test Suite: Dashboard Admin Render & Functional Verification
 */

// Setup mock session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION['user_id'] = 1;
$_SESSION['role'] = 'admin';
$_SESSION['full_name'] = 'Kepala Sekolah SD';
$_SESSION['school_id'] = 'school_001';

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/warukulon/laporan_harian/admin/dashboard_admin.php';
$_SERVER['PHP_SELF'] = '/warukulon/laporan_harian/admin/dashboard_admin.php';

// Change working directory to admin folder like Apache / web server does
chdir(__DIR__ . '/../laporan_harian/admin');

// Capture output
ob_start();
require 'dashboard_admin.php';
$html = ob_get_clean();

$errors = [];

// 1. Verify Left Panel
if (strpos($html, 'class="dashboard-aside"') === false) {
    $errors[] = "Left panel <aside class='dashboard-aside'> not rendered!";
}

// 2. Verify School Logo Frame
if (strpos($html, 'class="school-logo-frame"') === false) {
    $errors[] = "School logo frame <div class='school-logo-frame'> not rendered!";
}

// 3. Verify Logo Image
if (strpos($html, '<img src=') === false) {
    $errors[] = "Logo image not rendered!";
}

// 4. Verify School Info
if (strpos($html, 'SD NEGERI WARUKULON') === false && strpos($html, 'SD Negeri Warukulon') === false) {
    $errors[] = "School name not found in output!";
}

// 5. Verify Operational Section
if (strpos($html, 'Operasional Sekolah') === false) {
    $errors[] = "Operasional Sekolah section not found!";
}

// 6. Verify Ecosystem Section
if (strpos($html, 'Ekosistem Belajar') === false) {
    $errors[] = "Ekosistem Belajar section not found!";
}

// 7. Verify Radius MD
if (strpos($html, '--radius-md: 0.375rem;') === false) {
    $errors[] = "Radius-MD variable not defined!";
}

// 7b. Verify Mobile KPI 2-column override against style.css body .stats-grid
if (strpos($html, 'body .dashboard-content-area .stats-grid') === false || strpos($html, 'repeat(2, minmax(0, 1fr)) !important') === false) {
    $errors[] = "Mobile KPI 2-column grid override missing!";
}

// 8. Verify No AI Slop
if (strpos($html, 'waving-hand') !== false || strpos($html, '✨') !== false) {
    $errors[] = "AI Slop emoji/ornaments detected!";
}

echo "=== DASHBOARD ADMIN RENDER TEST ===" . PHP_EOL;
if (empty($errors)) {
    echo "STATUS: 100% PASS (All assertions succeeded)" . PHP_EOL;
    echo "- Left panel with school logo: OK" . PHP_EOL;
    echo "- School profile & operational info: OK" . PHP_EOL;
    echo "- Clean anti-slop typography & layout: OK" . PHP_EOL;
    echo "- Strict radius-md compliance: OK" . PHP_EOL;
    echo "- Mobile KPI 2-column grid override: OK" . PHP_EOL;
    exit(0);
} else {
    echo "STATUS: FAILED" . PHP_EOL;
    foreach ($errors as $err) {
        echo "- " . $err . PHP_EOL;
    }
    exit(1);
}
