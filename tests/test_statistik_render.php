<?php
/**
 * Test Suite: Admin Statistik Render & Baseline Bug Reproduction
 */

$admin_dir = realpath(__DIR__ . '/../laporan_harian/admin');

function run_test_statistik($admin_dir) {
    $admin_dir_escaped = var_export($admin_dir, true);

    $script = "<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
\$_SESSION['user_id'] = 1;
\$_SESSION['role'] = 'admin';
\$_SESSION['full_name'] = 'Admin Test';
\$_SESSION['school_id'] = 'school_001';

\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['REQUEST_URI'] = '/warukulon/laporan_harian/admin/admin_statistik.php';
\$_SERVER['PHP_SELF'] = '/warukulon/laporan_harian/admin/admin_statistik.php';

chdir({$admin_dir_escaped});
require {$admin_dir_escaped} . '/admin_statistik.php';
echo ob_get_clean();
";

    $tmp_file = sys_get_temp_dir() . '/test_stat_' . uniqid() . '.php';
    file_put_contents($tmp_file, $script);
    $output = shell_exec('php ' . escapeshellarg($tmp_file));
    @unlink($tmp_file);
    return $output;
}

$errors = [];

echo "=== TEST: Rendering admin_statistik.php and validating JavaScript blocks ===\n";
$html = run_test_statistik($admin_dir);

if (empty($html)) {
    $errors[] = "Critical: HTML output is completely empty!";
}

// 1. Check if switchTab function is defined and closed properly
if (strpos($html, 'function switchTab(tabName)') === false) {
    $errors[] = "CRITICAL: switchTab(tabName) function is missing!";
} else {
    // Extract inline script containing switchTab
    if (preg_match('/<script>([\s\S]*?switchTab[\s\S]*?)<\/script>/i', $html, $matches)) {
        $scriptContent = $matches[1];
        
        // Count open vs close braces in this script block
        $openBraces = substr_count($scriptContent, '{');
        $closeBraces = substr_count($scriptContent, '}');
        
        if ($openBraces !== $closeBraces) {
            $errors[] = "JS SYNTAX ERROR: Unbalanced braces in script block containing switchTab! Open: {$openBraces}, Close: {$closeBraces} (Causes 'Uncaught SyntaxError: Unexpected end of input')";
        }
        
        // Check if switchTab body closes properly before window.adminStatistikData
        $funcPos = strpos($scriptContent, 'function switchTab');
        $dataPos = strpos($scriptContent, 'window.adminStatistikData');
        
        if ($funcPos !== false && $dataPos !== false) {
            $between = substr($scriptContent, $funcPos, $dataPos - $funcPos);
            $openInFunc = substr_count($between, '{');
            $closeInFunc = substr_count($between, '}');
            if ($openInFunc !== $closeInFunc || $openInFunc === 0) {
                $errors[] = "JS LOGIC ERROR: window.adminStatistikData is trapped inside unclosed switchTab function definition! Open: {$openInFunc}, Close: {$closeInFunc}";
            }
        }
        
        // 1.c Execute node --check on the rendered script to verify V8 engine parsing
        $jsTmp = sys_get_temp_dir() . '/test_eval_' . uniqid() . '.js';
        file_put_contents($jsTmp, "window = {}; document = { querySelectorAll: () => [], getElementById: () => null };\n" . $scriptContent);
        $nodeCheck = shell_exec('node --check ' . escapeshellarg($jsTmp) . ' 2>&1');
        @unlink($jsTmp);
        if (!empty($nodeCheck) && strpos($nodeCheck, 'SyntaxError') !== false) {
            $errors[] = "NODE V8 SYNTAX ERROR: " . trim($nodeCheck);
        }
    } else {
        $errors[] = "Could not find script block containing switchTab!";
    }
}

// 2. Check tab buttons and tab contents
$requiredTabs = ['demografi', 'akademik', 'nonakademik', 'bimbingan', 'alumni'];
foreach ($requiredTabs as $tab) {
    if (strpos($html, "switchTab('{$tab}')") === false) {
        $errors[] = "Missing tab button for '{$tab}' with switchTab onclick handler!";
    }
    if (strpos($html, "id=\"tab-{$tab}\"") === false) {
        $errors[] = "Missing tab content container for 'tab-{$tab}'!";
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
    echo "STATUS: GREEN (PASS) - All checks passed successfully!\n";
    exit(0);
}
