<?php
/**
 * Test Suite: Dashboard Admin Left Panel & Anti-Slop Radius-LG Compliance
 */

// Step 1: Check baseline file existence
$target_file = __DIR__ . '/../laporan_harian/admin/dashboard_admin.php';
if (!file_exists($target_file)) {
    echo "[FAIL] File dashboard_admin.php not found!" . PHP_EOL;
    exit(1);
}

$content = file_get_contents($target_file);

// Check 1: Has left panel with school logo
$has_left_panel = (strpos($content, 'dashboard-aside') !== false || strpos($content, 'school-info-panel') !== false || strpos($content, 'dashboard-left-panel') !== false);
$has_school_logo = (strpos($content, 'school-logo') !== false || strpos($content, 'school_logo_url') !== false);

// Check 2: Radius-LG consistency (0.75rem / 12px)
$has_old_radius = (strpos($content, 'border-radius: 0.375rem') !== false || strpos($content, 'border-radius: 0.5rem') !== false);

// Check 3: Anti-slop layout grid
$has_overview_grid = (strpos($content, 'dashboard-grid') !== false || strpos($content, 'dashboard-main-grid') !== false);

echo "=== PRE-FLIGHT BASELINE CHECK ===" . PHP_EOL;
echo "Left Panel Container: " . ($has_left_panel ? "[OK]" : "[RED - NOT FOUND]") . PHP_EOL;
echo "School Logo Element:  " . ($has_school_logo ? "[OK]" : "[RED - NOT FOUND]") . PHP_EOL;
echo "Overview Grid:        " . ($has_overview_grid ? "[OK]" : "[RED - NOT FOUND]") . PHP_EOL;
echo "Old Radius (0.375rem): " . ($has_old_radius ? "[RED - STILL PRESENT]" : "[CLEAN]") . PHP_EOL;

if (!$has_left_panel || !$has_school_logo || $has_old_radius || !$has_overview_grid) {
    echo "BASELINE STATUS: RED (Need implementation)" . PHP_EOL;
    exit(2);
}

echo "BASELINE STATUS: GREEN" . PHP_EOL;
exit(0);

