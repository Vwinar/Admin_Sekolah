<?php
/**
 * Test Suite: Review Laporan Toast & Guru Detail Admin Feedback Card
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION['user_id'] = 1;
$_SESSION['role'] = 'admin';
$_SESSION['school_id'] = 'school_001';

$admin_dir = realpath(__DIR__ . '/../laporan_harian/admin');
$guru_dir = realpath(__DIR__ . '/../laporan_harian/guru');

function run_review_laporan_sim($admin_dir, $query_str = '', $post = []) {
    $admin_dir_escaped = var_export($admin_dir, true);
    $query_str_escaped = var_export($query_str, true);
    $post_escaped = var_export($post, true);

    $script = "<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
\$_SESSION['user_id'] = 1;
\$_SESSION['role'] = 'admin';
\$_SESSION['full_name'] = 'Admin Test';
\$_SESSION['school_id'] = 'school_001';

parse_str({$query_str_escaped}, \$_GET);
\$_POST = {$post_escaped};
\$_SERVER['REQUEST_METHOD'] = empty(\$_POST) ? 'GET' : 'POST';
\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['REQUEST_URI'] = '/warukulon/laporan_harian/admin/review_laporan.php' . ({$query_str_escaped} ? '?' . {$query_str_escaped} : '');
\$_SERVER['PHP_SELF'] = '/warukulon/laporan_harian/admin/review_laporan.php';

ob_start();
chdir({$admin_dir_escaped});
require {$admin_dir_escaped} . '/review_laporan.php';
echo ob_get_clean();
";

    $tmp = sys_get_temp_dir() . '/test_rev_' . uniqid() . '.php';
    file_put_contents($tmp, $script);
    $out = shell_exec('php ' . escapeshellarg($tmp));
    @unlink($tmp);
    return $out;
}

function run_guru_detail_sim($guru_dir, $query_str = '') {
    $guru_dir_escaped = var_export($guru_dir, true);
    $query_str_escaped = var_export($query_str, true);

    $script = "<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
\$_SESSION['user_id'] = 33;
\$_SESSION['role'] = 'guru';
\$_SESSION['full_name'] = 'Guru Test';
\$_SESSION['school_id'] = 'school_001';

parse_str({$query_str_escaped}, \$_GET);
\$_SERVER['REQUEST_METHOD'] = 'GET';
\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['REQUEST_URI'] = '/warukulon/laporan_harian/guru/laporan_detail.php' . ({$query_str_escaped} ? '?' . {$query_str_escaped} : '');
\$_SERVER['PHP_SELF'] = '/warukulon/laporan_harian/guru/laporan_detail.php';

ob_start();
chdir({$guru_dir_escaped});
require {$guru_dir_escaped} . '/laporan_detail.php';
echo ob_get_clean();
";

    $tmp = sys_get_temp_dir() . '/test_guru_' . uniqid() . '.php';
    file_put_contents($tmp, $script);
    $out = shell_exec('php ' . escapeshellarg($tmp));
    @unlink($tmp);
    return $out;
}

$errors = [];

echo "=== TEST 1: Toast Notification on review_laporan.php ===\n";
// Simulate POST submission
$post_review = [
    'target_report_id' => 2,
    'status' => 'revision',
    'admin_comment' => 'Mohon sesuaikan materi dan asesmen',
    'active_tab_view' => 'view2'
];
$review_post_html = run_review_laporan_sim($admin_dir, 'id=2&tab=view2', $post_review);

// Now simulate GET page load with toast in session or query param
$script_check_toast = "<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
\$_SESSION['user_id'] = 1;
\$_SESSION['role'] = 'admin';
\$_SESSION['full_name'] = 'Admin Test';
\$_SESSION['school_id'] = 'school_001';
\$_SESSION['toast'] = ['type' => 'success', 'message' => 'Keputusan review berhasil disimpan (Revision).'];

parse_str('id=2&tab=view2', \$_GET);
\$_SERVER['REQUEST_METHOD'] = 'GET';
\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['REQUEST_URI'] = '/warukulon/laporan_harian/admin/review_laporan.php?id=2&tab=view2';
\$_SERVER['PHP_SELF'] = '/warukulon/laporan_harian/admin/review_laporan.php';

ob_start();
chdir(" . var_export($admin_dir, true) . ");
require " . var_export($admin_dir, true) . " . '/review_laporan.php';
echo ob_get_clean();
";

$tmp = sys_get_temp_dir() . '/test_rev_toast_' . uniqid() . '.php';
file_put_contents($tmp, $script_check_toast);
$review_toast_html = shell_exec('php ' . escapeshellarg($tmp));
@unlink($tmp);

if (strpos($review_toast_html, 'Keputusan review berhasil disimpan') === false && strpos($review_toast_html, 'toast-notification') === false && strpos($review_toast_html, 'toastReview') === false) {
    $errors[] = "review_laporan.php: Toast notification banner not found when toast message is present in session!";
}

echo "=== TEST 2: Admin Feedback Card on laporan_detail.php?id=4&tab=tab1 ===\n";
$guru_detail_html = run_guru_detail_sim($guru_dir, 'id=4&tab=tab1');

// Get the actual comment from database
require_once __DIR__ . '/../laporan_harian/config/db_connect.php';
$stmt_r4 = $db->query("SELECT admin_comment, status FROM reports WHERE id = 4");
$r4 = $stmt_r4->fetch();

if (!$r4) {
    $errors[] = "Report ID 4 not found in database!";
} else {
    $comment = $r4['admin_comment'];
    if (empty($comment)) {
        $errors[] = "Report ID 4 does not have an admin_comment!";
    } else {
        if (strpos($guru_detail_html, $comment) === false) {
            $errors[] = "laporan_detail.php: Admin comment '{$comment}' is NOT displayed on the page!";
        }
        if (strpos($guru_detail_html, 'Catatan') === false && strpos($guru_detail_html, 'Catatan Review') === false) {
            $errors[] = "laporan_detail.php: Admin feedback card header missing!";
        }
    }
}

echo "\n=== TEST RUN RESULT ===\n";
if (!empty($errors)) {
    echo "STATUS: RED (FAIL)\nFound " . count($errors) . " issue(s):\n";
    foreach ($errors as $i => $err) {
        echo " [" . ($i + 1) . "] " . $err . "\n";
    }
    exit(1);
} else {
    echo "STATUS: GREEN (PASS) - Toast notification and Admin Feedback Card verified successfully!\n";
    exit(0);
}
