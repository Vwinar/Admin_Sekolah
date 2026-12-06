<?php
/**
 * Test Suite: Linum Siswa Dashboard Render Verification
 */

$linum_siswa_dir = realpath(__DIR__ . '/../linum/siswa');

function test_run_siswa_dashboard($school_id = 'school_001') {
    global $linum_siswa_dir;
    $dir_escaped = var_export($linum_siswa_dir, true);
    $school_escaped = var_export($school_id, true);

    $script = "<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
\$_SESSION['user_id'] = 1;
\$_SESSION['role'] = 'siswa';
\$_SESSION['username'] = 'siswa_test';
\$_SESSION['full_name'] = 'Siswa Test';
\$_SESSION['school_id'] = {$school_escaped};

\$_SERVER['REQUEST_METHOD'] = 'GET';
\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['REQUEST_URI'] = '/warukulon/linum/siswa/dashboard.php';
\$_SERVER['PHP_SELF'] = '/warukulon/linum/siswa/dashboard.php';

ob_start();
chdir({$dir_escaped});
require {$dir_escaped} . '/dashboard.php';
echo ob_get_clean();
";

    $tmp = sys_get_temp_dir() . '/test_siswa_dash_' . uniqid() . '.php';
    file_put_contents($tmp, $script);
    $out = shell_exec('php ' . escapeshellarg($tmp) . ' 2>&1');
    @unlink($tmp);
    return $out;
}

$errors = [];

echo "=== TEST 1: Rendering linum/siswa/dashboard.php for school_001 ===\n";
$out_001 = test_run_siswa_dashboard('school_001');

if (strpos($out_001, 'no such table: subjects') !== false) {
    $errors[] = "school_001: Fatal error: no such table: subjects!";
}
if (strpos($out_001, 'Fatal error') !== false) {
    $errors[] = "school_001: General Fatal error detected!";
}
if (strpos($out_001, 'Buat Rangkuman Baru') === false) {
    $errors[] = "school_001: Page content (Buat Rangkuman Baru) missing!";
}

echo "=== TEST 2: Rendering for school_002 ===\n";
$out_002 = test_run_siswa_dashboard('school_002');
if (strpos($out_002, 'no such table: subjects') !== false || strpos($out_002, 'Fatal error') !== false) {
    $errors[] = "school_002: Fatal error or no such table: subjects!";
}

echo "=== TEST 3: Rendering for school_003 ===\n";
$out_003 = test_run_siswa_dashboard('school_003');
if (strpos($out_003, 'no such table: subjects') !== false || strpos($out_003, 'Fatal error') !== false) {
    $errors[] = "school_003: Fatal error or no such table: subjects!";
}

echo "\n=== TEST RUN RESULT ===\n";
if (!empty($errors)) {
    echo "STATUS: RED (FAIL)\nFound " . count($errors) . " issue(s):\n";
    foreach ($errors as $i => $err) {
        echo " [" . ($i + 1) . "] " . $err . "\n";
    }
    exit(1);
} else {
    echo "STATUS: GREEN (PASS) - linum/siswa/dashboard.php renders cleanly with 0 errors across all tenants!\n";
    exit(0);
}

