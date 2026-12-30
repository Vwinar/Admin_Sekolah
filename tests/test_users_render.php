<?php
/**
 * Test Suite: Users Admin Render & Functional Verification
 */

$admin_dir = realpath(__DIR__ . '/../laporan_harian/admin');

function run_test_users($admin_dir, $school_id, $full_name) {
    $admin_dir_escaped = var_export($admin_dir, true);
    $school_id_escaped = var_export($school_id, true);
    $full_name_escaped = var_export($full_name, true);

    $script = "<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
\$_SESSION['user_id'] = 1;
\$_SESSION['role'] = 'admin';
\$_SESSION['full_name'] = {$full_name_escaped};
\$_SESSION['school_id'] = {$school_id_escaped};
\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['REQUEST_URI'] = '/warukulon/laporan_harian/admin/users.php';
\$_SERVER['PHP_SELF'] = '/warukulon/laporan_harian/admin/users.php';

chdir({$admin_dir_escaped});
require {$admin_dir_escaped} . '/users.php';
echo ob_get_clean();
";
    
    $tmp_file = sys_get_temp_dir() . '/test_usr_' . $school_id . '.php';
    file_put_contents($tmp_file, $script);
    $output = shell_exec('php ' . escapeshellarg($tmp_file));
    @unlink($tmp_file);
    return $output;
}

$errors = [];

echo "=== RUNNING TEST SCENARIO A: school_001 (Waruwetan) ===\n";
$html1 = run_test_users($admin_dir, 'school_001', 'Fariha Luthfi D');

if (strpos($html1, 'check_students_sync.php') !== false) {
    $errors[] = "DEAD LINK: 'check_students_sync.php' is linked in header, but the file was deleted from repository!";
}

if (strpos($html1, 'var(--radius-md)') === false && strpos($html1, '0.375rem') === false) {
    $errors[] = "DESIGN REQUIREMENT: radius: md (0.375rem) standard missing in users.php!";
}

if (strpos($html1, 'kpi-summary-grid') === false) {
    $errors[] = "FEATURE REQUIREMENT: User KPI summary cards (Total, Guru, Siswa, Admin) missing!";
}

$required_ids = [
    'deleteModal',
    'deleteUserId',
    'deleteUserName',
    'editModal',
    'editUserId',
    'editUsername',
    'editFullName',
    'editRole',
    'editSubject',
    'editAssignedClass',
    'editNip',
    'editPassword',
    'addRoleSelect',
    'addSiswaFields',
    'editSiswaFields',
    'editGenderL',
    'editGenderP'
];

foreach ($required_ids as $req_id) {
    if (strpos($html1, 'id="' . $req_id . '"') === false && strpos($html1, 'id=\'' . $req_id . '\'') === false) {
        $errors[] = "JS COMPATIBILITY BREAK: Required element id '{$req_id}' for admin_users.js not found in HTML!";
    }
}

if (strpos($html1, 'js/admin_sidebar.js') === false) {
    $errors[] = "MISSING SCRIPT: admin_sidebar.js not found!";
}
if (strpos($html1, 'js/admin_users.js') === false) {
    $errors[] = "MISSING SCRIPT: admin_users.js not found!";
}

echo "=== RUNNING TEST SCENARIO B: school_003 (Sonoadi) ===\n";
$html2 = run_test_users($admin_dir, 'school_003', 'Lia Nurhanifah');

if (strpos($html2, 'kpi-summary-grid') === false) {
    $errors[] = "Scenario B: KPI summary cards missing in Sonoadi!";
}

echo "=== TEST RUN RESULT ===\n";
if (!empty($errors)) {
    echo "STATUS: RED (FAIL)\nFound " . count($errors) . " issue(s):\n";
    foreach ($errors as $i => $err) {
        echo " [" . ($i + 1) . "] " . $err . "\n";
    }
    exit(1);
} else {
    echo "STATUS: GREEN (PASS) - All checks passed successfully across multiple tenants!\n";
    exit(0);
}
