<?php
/**
 * Test Suite: Option A - Verification of Mapel & Kelas in Data Master
 */

$admin_dir = realpath(__DIR__ . '/../laporan_harian/admin');

function simulate_managedata_request($admin_dir, $query_params = [], $post_params = []) {
    $admin_dir_escaped = var_export($admin_dir, true);
    $get_escaped = var_export($query_params, true);
    $post_escaped = var_export($post_params, true);

    $script = "<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
\$_SESSION['user_id'] = 1;
\$_SESSION['role'] = 'admin';
\$_SESSION['full_name'] = 'Admin Test';
\$_SESSION['school_id'] = 'school_001';

\$_GET = {$get_escaped};
\$_POST = {$post_escaped};
\$_SERVER['REQUEST_METHOD'] = empty(\$_POST) ? 'GET' : 'POST';
\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['REQUEST_URI'] = '/warukulon/laporan_harian/admin/admin_administrasi_managedata.php';
\$_SERVER['PHP_SELF'] = '/warukulon/laporan_harian/admin/admin_administrasi_managedata.php';

ob_start();
chdir({$admin_dir_escaped});
require {$admin_dir_escaped} . '/admin_administrasi_managedata.php';
echo ob_get_clean();
";

    $tmp = sys_get_temp_dir() . '/test_opta_' . uniqid() . '.php';
    file_put_contents($tmp, $script);
    $out = shell_exec('php ' . escapeshellarg($tmp));
    @unlink($tmp);
    return $out;
}

$errors = [];

echo "=== 1. TEST HUB VIEW: Cards for Mapel & Kelas ===\n";
$hub_html = simulate_managedata_request($admin_dir, []);
if (strpos($hub_html, 'type=mapel') === false) {
    $errors[] = "Hub View: Link 'type=mapel' not found!";
}
if (strpos($hub_html, 'type=kelas') === false) {
    $errors[] = "Hub View: Link 'type=kelas' not found!";
}
if (strpos($hub_html, 'Mata Pelajaran') === false) {
    $errors[] = "Hub View: Title 'Mata Pelajaran' not found!";
}
if (strpos($hub_html, 'Kelas &amp; Rombongan Belajar') === false && strpos($hub_html, 'Kelas & Rombongan Belajar') === false) {
    $errors[] = "Hub View: Title 'Kelas & Rombongan Belajar' not found!";
}

echo "=== 2. TEST MAPEL: Add -> Read -> Edit -> Delete ===\n";
$unique_mapel = "Bahasa Daerah " . rand(1000, 9999);
$add_mapel_html = simulate_managedata_request($admin_dir, ['type' => 'mapel'], [
    'action' => 'add',
    'name' => $unique_mapel
]);

if (strpos($add_mapel_html, 'Data berhasil ditambahkan') === false || strpos($add_mapel_html, $unique_mapel) === false) {
    $errors[] = "Mapel: Add subject failed!";
} else {
    // Extract ID from edit modal button
    if (preg_match('/openModal\(\'edit\',\s*(\{.*?name.*?' . preg_quote($unique_mapel, '/') . '.*?\})\)/s', $add_mapel_html, $m)) {
        $data_json = json_decode(htmlspecialchars_decode($m[1], ENT_QUOTES), true);
        $sub_id = $data_json['id'] ?? null;
    } elseif (preg_match('/openDeleteModal\((\d+)\)/', $add_mapel_html, $m)) {
        $sub_id = $m[1];
    } else {
        $sub_id = null;
    }

    if (!$sub_id) {
        $errors[] = "Mapel: Could not parse added subject ID from HTML!";
    } else {
        echo "  [OK] Added subject: $unique_mapel (ID: $sub_id)\n";
        
        // Edit
        $updated_mapel = $unique_mapel . " Rev";
        $edit_mapel_html = simulate_managedata_request($admin_dir, ['type' => 'mapel'], [
            'action' => 'edit',
            'id' => $sub_id,
            'name' => $updated_mapel
        ]);
        if (strpos($edit_mapel_html, 'Data berhasil diperbarui') === false || strpos($edit_mapel_html, $updated_mapel) === false) {
            $errors[] = "Mapel: Update subject failed!";
        } else {
            echo "  [OK] Updated subject to: $updated_mapel\n";
        }

        // Delete
        $del_mapel_html = simulate_managedata_request($admin_dir, ['type' => 'mapel'], [
            'action' => 'delete',
            'id' => $sub_id
        ]);
        if (strpos($del_mapel_html, 'Data berhasil dihapus') === false || strpos($del_mapel_html, $updated_mapel) !== false) {
            $errors[] = "Mapel: Delete subject failed!";
        } else {
            echo "  [OK] Deleted subject successfully.\n";
        }
    }
}

echo "=== 3. TEST KELAS: Add -> Read -> Edit -> Delete ===\n";
$unique_kelas = "Kelas 7" . chr(rand(65, 90));
$add_kelas_html = simulate_managedata_request($admin_dir, ['type' => 'kelas'], [
    'action' => 'add',
    'name' => $unique_kelas
]);

if (strpos($add_kelas_html, 'Data berhasil ditambahkan') === false || strpos($add_kelas_html, $unique_kelas) === false) {
    $errors[] = "Kelas: Add class failed!";
} else {
    // Extract ID
    if (preg_match('/openModal\(\'edit\',\s*(\{.*?name.*?' . preg_quote($unique_kelas, '/') . '.*?\})\)/s', $add_kelas_html, $m)) {
        $data_json = json_decode(htmlspecialchars_decode($m[1], ENT_QUOTES), true);
        $cls_id = $data_json['id'] ?? null;
    } elseif (preg_match('/openDeleteModal\((\d+)\)/', $add_kelas_html, $m)) {
        $cls_id = $m[1];
    } else {
        $cls_id = null;
    }

    if (!$cls_id) {
        $errors[] = "Kelas: Could not parse added class ID from HTML!";
    } else {
        echo "  [OK] Added class: $unique_kelas (ID: $cls_id)\n";
        
        // Edit
        $updated_kelas = $unique_kelas . " Unggulan";
        $edit_kelas_html = simulate_managedata_request($admin_dir, ['type' => 'kelas'], [
            'action' => 'edit',
            'id' => $cls_id,
            'name' => $updated_kelas
        ]);
        if (strpos($edit_kelas_html, 'Data berhasil diperbarui') === false || strpos($edit_kelas_html, $updated_kelas) === false) {
            $errors[] = "Kelas: Update class failed!";
        } else {
            echo "  [OK] Updated class to: $updated_kelas\n";
        }

        // Delete
        $del_kelas_html = simulate_managedata_request($admin_dir, ['type' => 'kelas'], [
            'action' => 'delete',
            'id' => $cls_id
        ]);
        if (strpos($del_kelas_html, 'Data berhasil dihapus') === false || strpos($del_kelas_html, $updated_kelas) !== false) {
            $errors[] = "Kelas: Delete class failed!";
        } else {
            echo "  [OK] Deleted class successfully.\n";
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
    echo "STATUS: GREEN (PASS) - Full CRUD for Mapel and Kelas via Option A verified successfully!\n";
    exit(0);
}
