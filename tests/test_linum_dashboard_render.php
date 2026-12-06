<?php
/**
 * Test Suite: Linum Admin Dashboard Render & Baseline Bug Reproduction
 */

$linum_admin_dir = realpath(__DIR__ . '/../linum/admin');

function test_run_linum_dashboard($school_id = 'school_001', $role = 'admin') {
    global $linum_admin_dir;
    $dir_escaped = var_export($linum_admin_dir, true);
    $school_escaped = var_export($school_id, true);
    $role_escaped = var_export($role, true);

    $script = "<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
\$_SESSION['user_id'] = 1;
\$_SESSION['role'] = {$role_escaped};
\$_SESSION['username'] = 'admin';
\$_SESSION['full_name'] = 'Admin Test';
\$_SESSION['school_id'] = {$school_escaped};

\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['REQUEST_URI'] = '/warukulon/linum/admin/dashboard.php';
\$_SERVER['PHP_SELF'] = '/warukulon/linum/admin/dashboard.php';

ob_start();
chdir({$dir_escaped});
require {$dir_escaped} . '/dashboard.php';
echo ob_get_clean();
";

    $tmp = sys_get_temp_dir() . '/test_linum_dash_' . uniqid() . '.php';
    file_put_contents($tmp, $script);
    $out = shell_exec('php ' . escapeshellarg($tmp) . ' 2>&1');
    @unlink($tmp);
    return $out;
}

$errors = [];

echo "=== TEST 1: Rendering linum/admin/dashboard.php for school_001 ===\n";
$out_001 = test_run_linum_dashboard('school_001', 'admin');

if (strpos($out_001, 'Database Connection Failed') !== false || strpos($out_001, 'no such table: users') !== false) {
    $errors[] = "school_001: Fatal database connection error (no such table: users)! Output: " . trim($out_001);
}
if (strpos($out_001, 'no such table: summaries') !== false) {
    $errors[] = "school_001: SQL error querying summaries table!";
}
if (strpos($out_001, 'Dashboard - Sistem Laporan Resume') === false && strpos($out_001, 'Sistem Literasi') === false) {
    $errors[] = "school_001: Dashboard header title missing or incomplete render!";
}

echo "=== TEST 2: Rendering for school_002 ===\n";
$out_002 = test_run_linum_dashboard('school_002', 'admin');
if (strpos($out_002, 'Database Connection Failed') !== false || strpos($out_002, 'no such table: users') !== false) {
    $errors[] = "school_002: Fatal database connection error (no such table: users)!";
}

echo "=== TEST 3: Rendering for school_003 ===\n";
$out_003 = test_run_linum_dashboard('school_003', 'admin');
if (strpos($out_003, 'Database Connection Failed') !== false || strpos($out_003, 'no such table: users') !== false) {
    $errors[] = "school_003: Fatal database connection error (no such table: users)!";
}

echo "\n=== TEST RUN RESULT ===\n";
if (!empty($errors)) {
    echo "STATUS: RED (FAIL)\nFound " . count($errors) . " issue(s):\n";
    foreach ($errors as $i => $err) {
        echo " [" . ($i + 1) . "] " . $err . "\n";
    }
    exit(1);
} else {
    echo "STATUS: GREEN (PASS) - Linum Admin Dashboard renders successfully across all tenants!\n";
    exit(0);
}

