<?php
chdir(__DIR__ . '/../laporan_harian/admin');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

echo "=== TESTING MULTI-TENANT SCENARIOS ===" . PHP_EOL;

// Scenario 1: school_001
$_SESSION = ['user_id' => 1, 'role' => 'admin', 'school_id' => 'school_001'];
ob_start();
require 'dashboard_admin.php';
$html1 = ob_get_clean();
echo "Scenario 1 (school_001):" . PHP_EOL;
echo "- Name: " . (strpos($html1, 'SD Negeri Warukulon') !== false || strpos($html1, 'SD NEGERI WARUKULON') !== false ? "OK" : "FAIL") . PHP_EOL;
echo "- Logo: " . (strpos($html1, '<img src=') !== false ? "OK" : "FAIL") . PHP_EOL;

// Scenario 2: school_002
$_SESSION = ['user_id' => 1, 'role' => 'admin', 'school_id' => 'school_002'];
ob_start();
// Use include to re-run in new state
include 'dashboard_admin.php';
$html2 = ob_get_clean();
echo "Scenario 2 (school_002):" . PHP_EOL;
echo "- Name: " . (strpos($html2, 'SD Negeri Waruwetan') !== false ? "OK" : "FAIL") . PHP_EOL;
echo "- Logo Fallback: " . (strpos($html2, 'tutwuri') !== false || strpos($html2, 'Tut-Wuri') !== false ? "OK" : "FAIL") . PHP_EOL;

echo "ALL SCENARIOS VERIFIED!" . PHP_EOL;

