<?php
/**
 * Test Suite: Orphan Report Pending Review Bug Reproduction & Fix Verification
 */

chdir(__DIR__ . '/../laporan_harian/admin');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$_SESSION['user_id'] = 1;
$_SESSION['role'] = 'admin';
$_SESSION['school_id'] = 'school_003'; // Sonoadi

// 1. Dashboard Test
ob_start();
require 'dashboard_admin.php';
$html = ob_get_clean();

$kpi_has_1_pending = strpos($html, '<div class="stat-value" style="color: var(--warning);">1</div>') !== false;
$table_has_no_reports_message = strpos($html, 'Semua laporan pembelajaran telah selesai direview') !== false;
$table_has_pending_row = strpos($html, 'review_laporan.php?id=2') !== false;

echo "=== ORPHAN REPORT BUG REPRODUCTION TEST (school_003) ===" . PHP_EOL;
echo "KPI Shows 1 Pending Report: " . ($kpi_has_1_pending ? "[YES]" : "[NO]") . PHP_EOL;
echo "Table Shows 'Semua Selesai': " . ($table_has_no_reports_message ? "[YES - INCONSISTENT]" : "[NO]") . PHP_EOL;
echo "Table Renders Report ID 2:  " . ($table_has_pending_row ? "[YES - CONSISTENT]" : "[NO - MISSING]") . PHP_EOL;

if (!$table_has_pending_row || $table_has_no_reports_message) {
    echo "DASHBOARD TEST: FAILED" . PHP_EOL;
    exit(1);
}

// 2. Review Page Test
$_GET['id'] = 2;
ob_start();
include 'review_laporan.php';
$review_html = ob_get_clean();

$review_loaded = strpos($review_html, 'Review Laporan') !== false;
$review_shows_teacher = strpos($review_html, 'Guru Terhapus') !== false;

echo "Review Page Loaded:         " . ($review_loaded ? "[PASS]" : "[FAIL]") . PHP_EOL;
echo "Review Shows Teacher Label: " . ($review_shows_teacher ? "[PASS]" : "[FAIL]") . PHP_EOL;

if (!$review_loaded || !$review_shows_teacher) {
    echo "REVIEW PAGE TEST: FAILED" . PHP_EOL;
    exit(1);
}

echo "STATUS: 100% GREEN (All orphan report tests passed seamlessly)" . PHP_EOL;
exit(0);
