<?php
/**
 * Test: Render verification for Sidebar Logo in admin pages
 */

chdir(__DIR__ . '/../laporan_harian/admin');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Test 1: school_002 (has custom logo)
$_SESSION['user_id'] = 1;
$_SESSION['role'] = 'admin';
$_SESSION['school_id'] = 'school_002';

ob_start();
require 'dashboard_admin.php';
$html = ob_get_clean();

$has_sidebar_badge_img = strpos($html, 'class="school-badge-img"') !== false;
$has_school_logo_in_sidebar = strpos($html, '6ae8038bc1e76_Gemini_Generated_Image') !== false;

echo "=== SIDEBAR RENDER TEST (school_002) ===" . PHP_EOL;
echo "Sidebar Logo Element Rendered: " . ($has_sidebar_badge_img ? "[PASS]" : "[FAIL]") . PHP_EOL;
echo "Custom Logo Detected in Sidebar: " . ($has_school_logo_in_sidebar ? "[PASS]" : "[FAIL]") . PHP_EOL;

if (!$has_sidebar_badge_img || !$has_school_logo_in_sidebar) {
    echo "STATUS: FAILED" . PHP_EOL;
    exit(1);
}

// Test 2: school_001 (fallback to Tut Wuri Handayani)
$_SESSION['school_id'] = 'school_001';
ob_start();
include 'dashboard_admin.php';
$html2 = ob_get_clean();

$has_tutwuri_in_sidebar = (strpos($html2, 'tutwuri_handayani.png') !== false || strpos($html2, 'Logo-Tut-Wuri-Handayani') !== false);
echo "=== SIDEBAR RENDER TEST (school_001 - Fallback) ===" . PHP_EOL;
echo "Fallback Tut Wuri Handayani in Sidebar: " . ($has_tutwuri_in_sidebar ? "[PASS]" : "[FAIL]") . PHP_EOL;

if (!$has_tutwuri_in_sidebar) {
    echo "STATUS: FAILED" . PHP_EOL;
    exit(1);
}

echo "SIDEBAR RENDER: 100% PASS" . PHP_EOL;
exit(0);

