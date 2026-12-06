<?php
/**
 * Test Suite: Linum Dashboard and Literasi-Numerasi Data Display Verification
 */

$linum_admin_dir = realpath(__DIR__ . '/../linum/admin');

function test_render_page($page, $role = 'admin', $user_id = 1, $school_id = 'school_001') {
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
\$_SESSION['user_id'] = {$user_id};
\$_SESSION['role'] = {$role_escaped};
\$_SESSION['username'] = 'test_user';
\$_SESSION['full_name'] = 'Test User';
\$_SESSION['school_id'] = {$school_escaped};

\$_SERVER['REQUEST_METHOD'] = 'GET';
\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['REQUEST_URI'] = '/warukulon/linum/admin/{$page}';
\$_SERVER['PHP_SELF'] = '/warukulon/linum/admin/{$page}';

ob_start();
chdir({$dir_escaped});
require {$dir_escaped} . '/{$page}';
echo ob_get_clean();
";

    $tmp = sys_get_temp_dir() . '/test_feed_' . uniqid() . '.php';
    file_put_contents($tmp, $script);
    $out = shell_exec('php ' . escapeshellarg($tmp) . ' 2>&1');
    @unlink($tmp);
    return $out;
}

$errors = [];

echo "=== TEST 1: Admin viewing dashboard.php (Must show Dirga's summary and table feed) ===\n";
$out_dash_admin = test_render_page('dashboard.php', 'admin', 1, 'school_001');

if (strpos($out_dash_admin, 'Dirga') === false) {
    $errors[] = "dashboard.php: Student 'Dirga' not found in admin view!";
}
if (strpos($out_dash_admin, 'Aktivitas Rangkuman') === false && strpos($out_dash_admin, 'Rangkuman Terbaru') === false) {
    $errors[] = "dashboard.php: Recent summaries activity feed table is missing!";
}
if (strpos($out_dash_admin, '1132') === false) {
    $errors[] = "dashboard.php: Summary topic '1132' created by student not displayed!";
}

echo "=== TEST 2: Guru Mata Pelajaran viewing dashboard.php (Should not be blocked by 1=0) ===\n";
$out_dash_guru = test_render_page('dashboard.php', 'guru', 36, 'school_001'); // SITI AZIMA (Guru PAI)
if (strpos($out_dash_guru, 'Belum ada siswa terdaftar') !== false) {
    $errors[] = "dashboard.php: Guru PAI blocked with 'Belum ada siswa terdaftar' (1=0 bug)!";
}

echo "=== TEST 3: Admin viewing literasi_numerasi.php (Should show student summary indicators) ===\n";
$out_lit_admin = test_render_page('literasi_numerasi.php', 'admin', 1, 'school_001');
if (strpos($out_lit_admin, 'Dirga') === false) {
    $errors[] = "literasi_numerasi.php: Student 'Dirga' not found!";
}
if (strpos($out_lit_admin, 'Rangkuman') === false) {
    $errors[] = "literasi_numerasi.php: Summary count badge missing!";
}

echo "\n=== TEST RUN RESULT ===\n";
if (!empty($errors)) {
    echo "STATUS: RED (FAIL)\nFound " . count($errors) . " issue(s):\n";
    foreach ($errors as $i => $err) {
        echo " [" . ($i + 1) . "] " . $err . "\n";
    }
    exit(1);
} else {
    echo "STATUS: GREEN (PASS) - dashboard.php and literasi_numerasi.php display data accurately!\n";
    exit(0);
}

