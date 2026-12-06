<?php
/**
 * Comprehensive Test Suite: Admin Administrasi Manage Data Render & Verification
 */

$admin_dir = realpath(__DIR__ . '/../laporan_harian/admin');

function run_test_managedata($admin_dir, $query_str = '') {
    $admin_dir_escaped = var_export($admin_dir, true);
    $query_str_escaped = var_export($query_str, true);

    $script = "<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
\$_SESSION['user_id'] = 1;
\$_SESSION['role'] = 'admin';
\$_SESSION['full_name'] = 'Admin Test';
\$_SESSION['school_id'] = 'school_001';

parse_str({$query_str_escaped}, \$_GET);
\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['REQUEST_URI'] = '/warukulon/laporan_harian/admin/admin_administrasi_managedata.php' . ({$query_str_escaped} ? '?' . {$query_str_escaped} : '');
\$_SERVER['PHP_SELF'] = '/warukulon/laporan_harian/admin/admin_administrasi_managedata.php';

chdir({$admin_dir_escaped});
require {$admin_dir_escaped} . '/admin_administrasi_managedata.php';
echo ob_get_clean();
";

    $tmp_file = sys_get_temp_dir() . '/test_mng_' . md5($query_str) . '.php';
    file_put_contents($tmp_file, $script);
    $output = shell_exec('php ' . escapeshellarg($tmp_file));
    @unlink($tmp_file);
    return $output;
}

$errors = [];

echo "=== TEST SCENARIO 1: Accessing without ?type= (Hub Directory View) ===\n";
$html_empty = run_test_managedata($admin_dir, '');

if (strpos($html_empty, 'Tipe data tidak valid') !== false) {
    $errors[] = "Scenario 1: Blank page with 'Tipe data tidak valid' rendered!";
}
if (strpos($html_empty, 'Pusat Data Master & Administrasi') === false) {
    $errors[] = "Scenario 1: Page title 'Pusat Data Master & Administrasi' not found!";
}
if (strpos($html_empty, 'Data Pokok Sekolah') === false) {
    $errors[] = "Scenario 1: KPI card 'Data Pokok Sekolah' missing!";
}
if (strpos($html_empty, 'data-cat="pokok"') === false) {
    $errors[] = "Scenario 1: Category filter tab 'pokok' missing!";
}
if (strpos($html_empty, 'admin_administrasi_managedata.php?type=mapel') === false) {
    $errors[] = "Scenario 1: Link to 'mapel' card missing!";
}
if (strpos($html_empty, 'admin_administrasi_managedata.php?type=ruang') === false) {
    $errors[] = "Scenario 1: Link to 'ruang' card missing!";
}
if (strpos($html_empty, 'admin_administrasi_managedata.php?type=kelas') === false) {
    $errors[] = "Scenario 1: Link to 'kelas' card missing!";
}
if (strpos($html_empty, 'admin_administrasi_managedata.php?type=kalender') === false) {
    $errors[] = "Scenario 1: Link to 'kalender' card missing!";
}
if (strpos($html_empty, 'Notice:') !== false || strpos($html_empty, 'Fatal error:') !== false) {
    $errors[] = "Scenario 1: PHP Notice or Fatal Error encountered!";
}

echo "=== TEST SCENARIO 2: Accessing with ?type=mapel (Specific Table View) ===\n";
$html_mapel = run_test_managedata($admin_dir, 'type=mapel');

if (strpos($html_mapel, 'Kembali ke Pusat Data Master') === false) {
    $errors[] = "Scenario 2: Back button 'Kembali ke Pusat Data Master' missing!";
}
if (strpos($html_mapel, 'data-table') === false) {
    $errors[] = "Scenario 2: Table 'data-table' missing!";
}
if (strpos($html_mapel, 'Nama Mata Pelajaran') === false) {
    $errors[] = "Scenario 2: Column header 'Nama Mata Pelajaran' missing!";
}
if (strpos($html_mapel, 'dataModal') === false) {
    $errors[] = "Scenario 2: Modal 'dataModal' missing!";
}

echo "=== TEST SCENARIO 3: Accessing with ?type=ruang (School Rooms) ===\n";
$html_ruang = run_test_managedata($admin_dir, 'type=ruang');

if (strpos($html_ruang, 'Ruang &amp; Fasilitas Sekolah') === false && strpos($html_ruang, 'Ruang & Fasilitas Sekolah') === false) {
    $errors[] = "Scenario 3: Header for 'Ruang & Fasilitas Sekolah' missing!";
}
if (strpos($html_ruang, 'data-table') === false) {
    $errors[] = "Scenario 3: Table 'data-table' missing for ruang!";
}

echo "=== TEST SCENARIO 4: Accessing with unknown ?type=xyz (Graceful Fallback to Hub) ===\n";
$html_invalid = run_test_managedata($admin_dir, 'type=xyz_nonexistent');

if (strpos($html_invalid, 'Tipe data tidak valid') !== false) {
    $errors[] = "Scenario 4: Showed ugly error text instead of graceful hub directory!";
}
if (strpos($html_invalid, 'Pusat Data Master & Administrasi') === false) {
    $errors[] = "Scenario 4: Graceful fallback to Hub failed!";
}

echo "\n=== TEST RUN RESULT ===\n";
if (!empty($errors)) {
    echo "STATUS: RED (FAIL)\nFound " . count($errors) . " issue(s):\n";
    foreach ($errors as $i => $err) {
        echo " [" . ($i + 1) . "] " . $err . "\n";
    }
    exit(1);
} else {
    echo "STATUS: GREEN (PASS) - All 4 scenarios passed with 0 errors!\n";
    exit(0);
}
