<?php
/**
 * Test Suite: Monitoring Admin Render & Verification
 */

$admin_dir = realpath(__DIR__ . '/../laporan_harian/admin');

function run_test_tenant($admin_dir, $school_id, $full_name) {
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
\$_SERVER['REQUEST_URI'] = '/warukulon/laporan_harian/admin/monitoring.php';
\$_SERVER['PHP_SELF'] = '/warukulon/laporan_harian/admin/monitoring.php';

chdir({$admin_dir_escaped});
require {$admin_dir_escaped} . '/monitoring.php';
echo ob_get_clean();
";
    
    $tmp_file = sys_get_temp_dir() . '/test_mon_' . $school_id . '.php';
    file_put_contents($tmp_file, $script);
    $output = shell_exec('php ' . escapeshellarg($tmp_file));
    @unlink($tmp_file);
    return $output;
}

$errors = [];

echo "=== RUNNING TEST SCENARIO A: school_001 (With Normal Reports) ===\n";
$html1 = run_test_tenant($admin_dir, 'school_001', 'Fariha Luthfi D');

if (preg_match('/<style>[^<]*<\/script>/is', $html1)) {
    $errors[] = "Scenario A: <style> tag is improperly closed by </script> tag!";
}

$clean1 = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $html1);
$clean1 = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $clean1);
$clean1 = strip_tags($clean1);
if (strpos($clean1, '{; }') !== false || strpos($clean1, '{: }') !== false || strpos($clean1, "');") !== false || strpos($clean1, "document.write") !== false) {
    $errors[] = "Scenario A: JavaScript code leaked into visible rendered DOM!";
}

if (preg_match('/<script>\s*<!-- Sidebar/is', $html1)) {
    $errors[] = "Scenario A: Dangling unclosed <script> tag before sidebar comments!";
}

if (strpos($html1, 'ITA PURWATI') === false) {
    $errors[] = "Scenario A: Teacher ITA PURWATI not found in report table!";
}

if (strpos($html1, 'YONO HARTO') === false) {
    $errors[] = "Scenario A: Teacher YONO HARTO not found in report table!";
}

if (strpos($html1, 'kpi-summary-grid') === false) {
    $errors[] = "Scenario A: KPI summary cards missing!";
}

if (strpos($html1, 'var(--radius-lg)') === false && strpos($html1, '0.75rem') === false) {
    $errors[] = "Scenario A: radius: lg (0.75rem) standard missing!";
}

echo "=== RUNNING TEST SCENARIO B: school_003 (Empty Reports - Sonoadi) ===\n";
$html2 = run_test_tenant($admin_dir, 'school_003', 'Lia Nurhanifah');

if (preg_match('/<style>[^<]*<\/script>/is', $html2)) {
    $errors[] = "Scenario B: <style> tag is improperly closed by </script> tag!";
}

$clean2 = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $html2);
$clean2 = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $clean2);
$clean2 = strip_tags($clean2);
if (strpos($clean2, '{; }') !== false || strpos($clean2, '{: }') !== false || strpos($clean2, "');") !== false || strpos($clean2, "document.write") !== false) {
    $errors[] = "Scenario B: JavaScript code leaked into visible rendered DOM!";
}

if (strpos($html2, 'empty-state-box') === false) {
    $errors[] = "Scenario B: Empty state container missing when tenant has 0 reports!";
}

echo "=== RUNNING TEST SCENARIO C: Orphan Report Defense Check ===\n";
// Temporarily insert an orphan report into school_003 to verify it renders without being hidden
$db3 = new PDO('sqlite:' . realpath(__DIR__ . '/../saas_data/school_003/laporan.db'));
$db3->exec("INSERT INTO reports (user_id, report_date, status, material_taught) VALUES (999, '2026-11-02', 'pending', 'Materi Uji')");
$orphan_id = $db3->lastInsertId();

$html3 = run_test_tenant($admin_dir, 'school_003', 'Lia Nurhanifah');

// Clean up temporary test report immediately
$db3->exec("DELETE FROM reports WHERE id = " . (int)$orphan_id);

if (strpos($html3, 'Guru Terhapus (ID #999)') === false) {
    $errors[] = "Scenario C: Orphan report from non-existent user 999 was hidden or not handled gracefully!";
}

echo "\n=== TEST SUITE SUMMARY ===\n";
if (!empty($errors)) {
    echo "STATUS: RED (FAIL)\nFound " . count($errors) . " issue(s):\n";
    foreach ($errors as $i => $err) {
        echo " [" . ($i + 1) . "] " . $err . "\n";
    }
    exit(1);
} else {
    echo "STATUS: GREEN (PASS) - All checks passed successfully across all tenant scenarios!\n";
    exit(0);
}
