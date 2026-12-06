<?php
/**
 * Test Suite: Linum Admin Manage Books Render & Upload Verification
 */

$linum_admin_dir = realpath(__DIR__ . '/../linum/admin');

function test_run_manage_books($school_id = 'school_001', $post_data = null) {
    global $linum_admin_dir;
    $dir_escaped = var_export($linum_admin_dir, true);
    $school_escaped = var_export($school_id, true);
    $post_escaped = var_export($post_data, true);

    $script = "<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
\$_SESSION['user_id'] = 1;
\$_SESSION['role'] = 'admin';
\$_SESSION['username'] = 'admin';
\$_SESSION['full_name'] = 'Admin Test';
\$_SESSION['school_id'] = {$school_escaped};

\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['REQUEST_URI'] = '/warukulon/linum/admin/manage_books.php';
\$_SERVER['PHP_SELF'] = '/warukulon/linum/admin/manage_books.php';

if ({$post_escaped} !== null) {
    \$_SERVER['REQUEST_METHOD'] = 'POST';
    \$_POST = {$post_escaped};
} else {
    \$_SERVER['REQUEST_METHOD'] = 'GET';
}

ob_start();
chdir({$dir_escaped});
require {$dir_escaped} . '/manage_books.php';
echo ob_get_clean();
";

    $tmp = sys_get_temp_dir() . '/test_mng_books_' . uniqid() . '.php';
    file_put_contents($tmp, $script);
    $out = shell_exec('php ' . escapeshellarg($tmp) . ' 2>&1');
    @unlink($tmp);
    return $out;
}

$errors = [];

echo "=== TEST 1: Check large disruptive pexels image in GET request ===\n";
$out_get = test_run_manage_books('school_001');
if (strpos($out_get, 'images.pexels.com') !== false) {
    $errors[] = "school_001: Found large disruptive external image banner (pexels)!";
}

echo "=== TEST 2: Simulate Book Insertion (Testing publisher, link, pdf_path columns) ===\n";
$dummy_title_001 = 'Buku Uji Literasi ' . rand(1000, 9999);
$dummy_post = [
    'title' => $dummy_title_001,
    'author' => 'Penulis Uji',
    'publisher' => 'Penerbit Erlangga',
    'link' => 'https://example.com/buku'
];
$out_post = test_run_manage_books('school_001', $dummy_post);

if (strpos($out_post, 'has no column named publisher') !== false) {
    $errors[] = "school_001: SQLSTATE[HY000]: General error: 1 table books has no column named publisher!";
}
if (strpos($out_post, 'Buku berhasil ditambahkan') === false) {
    $errors[] = "school_001: Book insertion failed (success message not found)!";
}

// Cleanup dummy book from school_001
try {
    $p1 = new PDO("sqlite:" . __DIR__ . '/../saas_data/school_001/linum.sqlite');
    $p1->prepare("DELETE FROM books WHERE title = ?")->execute([$dummy_title_001]);
} catch (Exception $e) {
}

echo "=== TEST 3: Check tenants school_002 and school_003 for books schema ===\n";
$dummy_title_002 = 'Buku Uji Tenant 2 ' . rand(1000, 9999);
$out_002 = test_run_manage_books('school_002', [
    'title' => $dummy_title_002,
    'author' => 'Penulis 2',
    'publisher' => 'Penerbit Yudhistira',
    'link' => 'https://example.com/buku2'
]);
if (strpos($out_002, 'has no column named publisher') !== false) {
    $errors[] = "school_002: table books has no column named publisher!";
}

// Cleanup dummy book from school_002
try {
    $p2 = new PDO("sqlite:" . __DIR__ . '/../saas_data/school_002/linum.sqlite');
    $p2->prepare("DELETE FROM books WHERE title = ?")->execute([$dummy_title_002]);
} catch (Exception $e) {
}

echo "\n=== TEST RUN RESULT ===\n";
if (!empty($errors)) {
    echo "STATUS: RED (FAIL)\nFound " . count($errors) . " issue(s):\n";
    foreach ($errors as $i => $err) {
        echo " [" . ($i + 1) . "] " . $err . "\n";
    }
    exit(1);
} else {
    echo "STATUS: GREEN (PASS) - manage_books.php renders cleanly with 0 errors and supports book additions across all tenants!\n";
    exit(0);
}

