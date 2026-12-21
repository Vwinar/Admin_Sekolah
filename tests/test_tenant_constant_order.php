<?php
/**
 * Regression Test: Urutan definisi konstanta pada config/tenant.php
 * Mencegah Fatal Error: Undefined constant "SUPERADMIN_DB_PATH" saat login.php
 * dibuka dengan cookie remember-me aktif (circular require_once tenant.php -> app.php -> auth_cookie.php).
 */

$passed = 0;
$failed = 0;

function assertTenant(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        echo "[PASS] $label\n";
        $passed++;
    } else {
        echo "[FAIL] $label\n";
        $failed++;
    }
}

$root = dirname(__DIR__);
$tenantFile = $root . '/config/tenant.php';
$code = file_get_contents($tenantFile);

$posReqApp = strpos($code, "require_once __DIR__ . '/app.php'");
$posData   = strpos($code, "define('SAAS_DATA_DIR'");
$posSuper  = strpos($code, "define('SUPERADMIN_DB_PATH'");
$posPat    = strpos($code, "define('SCHOOL_ID_PATTERN'");

assertTenant($posData !== false && $posReqApp !== false && $posData < $posReqApp, 'SAAS_DATA_DIR didefinisikan sebelum require_once app.php');
assertTenant($posSuper !== false && $posReqApp !== false && $posSuper < $posReqApp, 'SUPERADMIN_DB_PATH didefinisikan sebelum require_once app.php');
assertTenant($posPat !== false && $posReqApp !== false && $posPat < $posReqApp, 'SCHOOL_ID_PATTERN didefinisikan sebelum require_once app.php');

// Isolated runtime reproduction with valid remember-me cookie
$tmpDir = sys_get_temp_dir() . '/eduvay_tenant_repro_' . getmypid();
@mkdir($tmpDir . '/config', 0777, true);
@mkdir($tmpDir . '/saas_data/school_001', 0777, true);
copy($root . '/config/app.php', $tmpDir . '/config/app.php');
copy($root . '/config/tenant.php', $tmpDir . '/config/tenant.php');
copy($root . '/config/auth_cookie.php', $tmpDir . '/config/auth_cookie.php');

$sdb = new PDO('sqlite:' . $tmpDir . '/saas_data/superadmin.db');
$sdb->exec("CREATE TABLE schools (id INTEGER PRIMARY KEY, school_code TEXT, status TEXT)");
$sdb->exec("INSERT INTO schools (school_code, status) VALUES ('school_001', 'active')");
$sdb->exec("CREATE TABLE remember_tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    selector TEXT UNIQUE NOT NULL,
    token_hash TEXT NOT NULL,
    user_type TEXT NOT NULL,
    school_code TEXT,
    user_id INTEGER NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");
$selector = 'testsel_' . getmypid();
$validator = 'testval_secret_123456';
$stmt = $sdb->prepare("INSERT INTO remember_tokens (selector, token_hash, user_type, school_code, user_id, expires_at) VALUES (?, ?, 'tenant', 'school_001', 1, ?)");
$stmt->execute([$selector, hash('sha256', $validator), date('Y-m-d H:i:s', time() + 86400)]);

$udb = new PDO('sqlite:' . $tmpDir . '/saas_data/school_001/laporan.db');
$udb->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT, full_name TEXT, profile_photo TEXT, assigned_class TEXT)");
$udb->exec("INSERT INTO users (id, role, full_name, profile_photo, assigned_class) VALUES (1, 'guru', 'Guru Test', '', '')");

$script = $tmpDir . '/run.php';
file_put_contents($script, "<?php\n\$_COOKIE['eduvay_remember'] = '$selector:$validator';\nrequire_once __DIR__ . '/config/tenant.php';\necho 'AUTO_LOGIN_OK:' . (\$_SESSION['school_id'] ?? 'NONE') . ':' . (\$_SESSION['role'] ?? 'NONE');\n");
$out = trim((string)shell_exec('php ' . escapeshellarg($script) . ' 2>&1'));
assertTenant($out === 'AUTO_LOGIN_OK:school_001:guru', "Auto-login dengan remember-me cookie berhasil tanpa Fatal Error ($out)");

// Cleanup temp directory
@unlink($script);
@unlink($tmpDir . '/config/app.php');
@unlink($tmpDir . '/config/tenant.php');
@unlink($tmpDir . '/config/auth_cookie.php');
@unlink($tmpDir . '/saas_data/school_001/laporan.db');
@unlink($tmpDir . '/saas_data/superadmin.db');
@rmdir($tmpDir . '/config');
@rmdir($tmpDir . '/saas_data/school_001');
@rmdir($tmpDir . '/saas_data');
@rmdir($tmpDir);

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
