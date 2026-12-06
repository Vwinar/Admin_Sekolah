<?php
/**
 * Test Suite: Review Laporan Render & Syntax Verification
 */

$admin_dir = realpath(__DIR__ . '/../laporan_harian/admin');
$school_id = 'school_001';
$report_id = 1;

$admin_dir_escaped = var_export($admin_dir, true);
$school_id_escaped = var_export($school_id, true);

$script = "<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
\$_SESSION['user_id'] = 1;
\$_SESSION['role'] = 'admin';
\$_SESSION['full_name'] = 'Admin Test';
\$_SESSION['school_id'] = {$school_id_escaped};
\$_GET['id'] = 1;
\$_GET['tab'] = 'view2';

\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['REQUEST_URI'] = '/warukulon/laporan_harian/admin/review_laporan.php?id=1&tab=view2';
\$_SERVER['PHP_SELF'] = '/warukulon/laporan_harian/admin/review_laporan.php';

chdir({$admin_dir_escaped});
require {$admin_dir_escaped} . '/review_laporan.php';
echo ob_get_clean();
";

$tmp_file = sys_get_temp_dir() . '/test_review_lap.php';
file_put_contents($tmp_file, $script);
$html = shell_exec('php ' . escapeshellarg($tmp_file));
@unlink($tmp_file);

$errors = [];

// 1. Check for unclosed <script> before <script src="js/admin_sidebar.js">
if (preg_match('/<script>\s*\/\/ Sidebar Toggle Functionality.*?<script src="js\/admin_sidebar\.js">/is', $html)) {
    $errors[] = "SYNTAX ERROR: Unclosed inline <script> tag precedes <script src='js/admin_sidebar.js'> (Causes 'Unexpected token <')!";
}

// 2. Check for unexpected token '<' inside script blocks
// Extract all inline script blocks
preg_match_all('/<script\b(?![^>]*\bsrc=)[^>]*>(.*?)<\/script>/is', $html, $matches);
foreach ($matches[1] as $idx => $inline_script) {
    if (strpos($inline_script, '<script') !== false) {
        $errors[] = "SYNTAX ERROR: Nested or unclosed <script tag inside inline script block #{$idx}!";
    }
}

// 3. Verify clean inclusion of external scripts
if (strpos($html, '<script src="js/admin_sidebar.js"></script>') === false) {
    $errors[] = "MISSING SCRIPT: admin_sidebar.js not found!";
}
if (strpos($html, '<script src="js/admin_review_laporan.js"></script>') === false) {
    $errors[] = "MISSING SCRIPT: admin_review_laporan.js not found!";
}

echo "=== REVIEW LAPORAN RENDER TEST RESULT ===\n";
if (!empty($errors)) {
    echo "STATUS: RED (FAIL)\nFound " . count($errors) . " issue(s):\n";
    foreach ($errors as $i => $err) {
        echo " [" . ($i + 1) . "] " . $err . "\n";
    }
    exit(1);
} else {
    echo "STATUS: GREEN (PASS) - All checks passed successfully!\n";
    exit(0);
}

