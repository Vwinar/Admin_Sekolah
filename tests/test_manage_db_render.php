<?php
/**
 * Test Suite: Linum Admin Manage DB Render & Verification
 */

$linum_admin_dir = realpath(__DIR__ . '/../linum/admin');

function test_run_manage_db($school_id = 'school_001', $role = 'admin') {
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

\$_SERVER['REQUEST_METHOD'] = 'GET';
\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['REQUEST_URI'] = '/warukulon/linum/admin/manage_db.php';
\$_SERVER['PHP_SELF'] = '/warukulon/linum/admin/manage_db.php';

ob_start();
chdir({$dir_escaped});
require {$dir_escaped} . '/manage_db.php';
echo ob_get_clean();
";

    $tmp = sys_get_temp_dir() . '/test_mng_db_' . uniqid() . '.php';
    file_put_contents($tmp, $script);
    $out = shell_exec('php ' . escapeshellarg($tmp) . ' 2>&1');
    @unlink($tmp);
    return $out;
}

$errors = [];

echo "=== TEST 1: Rendering linum/admin/manage_db.php for school_001 ===\n";
$out_001 = test_run_manage_db('school_001', 'admin');

if (strpos($out_001, 'Error fetching statistics') !== false || strpos($out_001, 'no such table: users') !== false) {
    $errors[] = "school_001: Error fetching statistics (no such table: users)!";
}
if (strpos($out_001, 'Undefined variable $total_students') !== false) {
    $errors[] = "school_001: Warning undefined variable \$total_students!";
}
if (strpos($out_001, 'Undefined variable $total_admins') !== false) {
    $errors[] = "school_001: Warning undefined variable \$total_admins!";
}
if (strpos($out_001, 'Manajemen Database') === false) {
    $errors[] = "school_001: Page title or header missing!";
}

echo "=== TEST 2: Rendering for school_002 ===\n";
$out_002 = test_run_manage_db('school_002', 'admin');
if (strpos($out_002, 'no such table: users') !== false || strpos($out_002, 'Undefined variable') !== false) {
    $errors[] = "school_002: Error fetching statistics or undefined variable!";
}

echo "=== TEST 3: Rendering for school_003 ===\n";
$out_003 = test_run_manage_db('school_003', 'admin');
if (strpos($out_003, 'no such table: users') !== false || strpos($out_003, 'Undefined variable') !== false) {
    $errors[] = "school_003: Error fetching statistics or undefined variable!";
}

echo "\n=== TEST RUN RESULT ===\n";
if (!empty($errors)) {
    echo "STATUS: RED (FAIL)\nFound " . count($errors) . " issue(s):\n";
    foreach ($errors as $i => $err) {
        echo " [" . ($i + 1) . "] " . $err . "\n";
    }
    exit(1);
} else {
    echo "STATUS: GREEN (PASS) - manage_db.php renders cleanly with 0 errors across all tenants!\n";
    exit(0);
}

