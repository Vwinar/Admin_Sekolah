<?php
/**
 * Verification Test Suite: Global Username Uniqueness, Race Condition Prevention,
 * Fail-Closed Tenant Scan, Auto-Seed Guard, and Real-Time UI Check.
 */

$failures = [];
$passed = 0;

function assert_true($cond, string $label): void {
    global $failures, $passed;
    if ($cond) {
        $passed++;
        echo "[PASS] $label\n";
    } else {
        $failures[] = $label;
        echo "[FAIL] $label\n";
    }
}

// Create isolated temporary SaaS directory for safe testing (no production DB touched)
$tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'warukulon_username_test_' . uniqid();
mkdir($tmpRoot, 0777, true);
define('SAAS_DATA_DIR', $tmpRoot . DIRECTORY_SEPARATOR);
define('SUPERADMIN_DB_PATH', SAAS_DATA_DIR . 'superadmin.db');
define('DEFAULT_LAPORAN_DB_PATH', $tmpRoot . DIRECTORY_SEPARATOR . 'default_laporan.db');

require_once __DIR__ . '/../config/tenant.php';

// Cleanup helper
register_shutdown_function(function () use ($tmpRoot) {
    if (!is_dir($tmpRoot)) return;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmpRoot, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        if ($file->isDir()) {
            @rmdir($file->getRealPath());
        } else {
            @unlink($file->getRealPath());
        }
    }
    @rmdir($tmpRoot);
});

echo "=== 1. Check Required Registry Functions Exist ===\n";
assert_true(function_exists('reserve_global_username'), 'reserve_global_username() exists');
assert_true(function_exists('finalize_global_username'), 'finalize_global_username() exists');
assert_true(function_exists('release_global_username'), 'release_global_username() exists');
assert_true(function_exists('release_school_global_usernames'), 'release_school_global_usernames() exists');
assert_true(function_exists('check_username_availability_globally'), 'check_username_availability_globally() exists');

echo "\n=== 2. Check Edit in Default/Fallback Mode (exclude_school = null) ===\n";
$defaultDb = get_school_db_path('default', 'laporan');
if (file_exists($defaultDb)) {
    $pdoDef = new PDO('sqlite:' . $defaultDb);
    $rowDef = $pdoDef->query("SELECT id, username FROM users LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($rowDef) {
        // Pick a username that only exists in default DB if possible, or create isolated test below
        $onlyInDefault = true;
        foreach (glob(SAAS_DATA_DIR . 'school_*', GLOB_ONLYDIR) ?: [] as $d) {
            if (file_exists($d . '/laporan.db')) {
                $p = new PDO('sqlite:' . $d . '/laporan.db');
                $st = $p->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = LOWER(?)");
                $st->execute([$rowDef['username']]);
                if ((int)$st->fetchColumn() > 0) $onlyInDefault = false;
            }
        }
        if ($onlyInDefault) {
            $res = is_username_exists_globally($rowDef['username'], null, (int)$rowDef['id']);
            assert_true($res === false, 'Edit own user in default DB with exclude_school=null returns false');
        }
    }
}

// Create isolated default DB + superadmin DB + 2 tenant DBs when guarded constants are respected
if (SAAS_DATA_DIR === $tmpRoot . DIRECTORY_SEPARATOR) {
    // Init superadmin.db
    $sdb = new PDO('sqlite:' . SUPERADMIN_DB_PATH);
    $sdb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $sdb->exec("CREATE TABLE IF NOT EXISTS superadmins (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, password TEXT NOT NULL, full_name TEXT)");
    $sdb->prepare("INSERT INTO superadmins (username, password, full_name) VALUES (?, ?, ?)")
        ->execute(['root_sa', password_hash('secret123', PASSWORD_DEFAULT), 'Super Admin']);

    // Init default laporan.db
    init_laporan_db(DEFAULT_LAPORAN_DB_PATH, 'def_admin', 'pass123', 'Default Admin');

    // Provision 2 tenants
    provision_school_database('school_901', 'admin_a', 'pass123', 'Admin A');
    provision_school_database('school_902', 'admin_b', 'pass123', 'Admin B');

    $pdoDefIso = new PDO('sqlite:' . DEFAULT_LAPORAN_DB_PATH);
    $defId = (int)$pdoDefIso->query("SELECT id FROM users WHERE username = 'def_admin'")->fetchColumn();
    assert_true(
        is_username_exists_globally('def_admin', null, $defId) === false,
        'Isolated default DB: editing own user with exclude_school=null returns false'
    );

    if (function_exists('reserve_global_username')) {
        echo "\n=== 3. Atomic Reservation & Race Condition Protection ===\n";
        // School A reserves '123'
        $r1 = reserve_global_username('123', 'school_901');
        assert_true(($r1['ok'] ?? false) === true, 'School A reserves username "123" successfully');

        // School B tries to reserve '123' simultaneously (before School A even inserts into laporan.db!)
        $r2 = reserve_global_username('123', 'school_902');
        assert_true(($r2['ok'] ?? true) === false, 'School B blocked from reserving "123" (race condition prevented)');
        assert_true(($r2['reason'] ?? '') === 'exists_other_school', 'Rejection reason identifies other school');

        // Case-insensitive collision
        $r3 = reserve_global_username('  Admin_A ', 'school_902');
        assert_true(($r3['ok'] ?? true) === false, 'Case-insensitive collision with existing admin_a blocked');

        // Superadmin collision
        $r4 = reserve_global_username('ROOT_SA', 'school_902');
        assert_true(($r4['ok'] ?? true) === false && ($r4['reason'] ?? '') === 'exists_superadmin', 'Superadmin username collision blocked with superadmin reason');

        // Finalize School A user id = 55
        finalize_global_username('123', 'school_901', 55);

        // Editing own user (id 55 in school_901) with same username succeeds
        $r5 = reserve_global_username('123', 'school_901', 55);
        assert_true(($r5['ok'] ?? false) === true, 'Editing own user keeping same username succeeds');

        // Another user in same school (id 56) trying to take '123' fails with exists_same_school
        $r6 = reserve_global_username('123', 'school_901', 56);
        assert_true(($r6['ok'] ?? true) === false && ($r6['reason'] ?? '') === 'exists_same_school', 'Same-school collision identifies same_school');

        // Rename user 55 from '123' to '123_new'
        $r7 = reserve_global_username('123_new', 'school_901', 55);
        assert_true(($r7['ok'] ?? false) === true, 'Reserving new username during edit succeeds');
        finalize_global_username('123_new', 'school_901', 55, '123');

        // Old username '123' should now be free for School B
        $r8 = reserve_global_username('123', 'school_902');
        assert_true(($r8['ok'] ?? false) === true, 'Old username "123" released after rename and claimable by School B');

        // Release on delete school
        release_school_global_usernames('school_902');
        $r9 = reserve_global_username('123', 'school_901');
        assert_true(($r9['ok'] ?? false) === true, 'School deletion releases its reserved usernames');
        release_global_username('123', 'school_901');
    }

    echo "\n=== 4. Fail-Closed When a Tenant DB is Corrupt/Unreadable ===\n";
    mkdir(SAAS_DATA_DIR . 'school_903', 0777, true);
    file_put_contents(SAAS_DATA_DIR . 'school_903/laporan.db', 'NOT_A_VALID_SQLITE_FILE');
    $checkCorrupt = function_exists('check_username_availability_globally')
        ? check_username_availability_globally('fresh_unique_user', 'school_901')
        : ['exists' => is_username_exists_globally('fresh_unique_user', 'school_901'), 'scope' => 'unknown'];
    assert_true(($checkCorrupt['exists'] ?? false) === true, 'Fail-closed: unreadable/corrupt tenant DB blocks username creation');
} else {
    $failures[] = 'SAAS_DATA_DIR constant is not overridable for isolated testing';
    echo "[FAIL] SAAS_DATA_DIR constant is not overridable for isolated testing\n";
}

echo "\n=== 5. Check Auto-Seed Guard in db_connect.php ===\n";
$dbConnectSrc = file_get_contents(__DIR__ . '/../laporan_harian/config/db_connect.php');
assert_true(
    strpos($dbConnectSrc, '!$is_saas_tenant') !== false,
    'db_connect.php guards vaywinar auto-seed so SaaS tenants are not auto-seeded'
);

echo "\n=== 6. Check Real-Time Username Validation Wiring in users.php & admin_users.js ===\n";
$usersPhpSrc = file_get_contents(__DIR__ . '/../laporan_harian/admin/users.php');
$adminUsersJsSrc = file_get_contents(__DIR__ . '/../laporan_harian/admin/js/admin_users.js');
assert_true(
    strpos($usersPhpSrc, 'reserve_global_username') !== false,
    'users.php uses atomic reserve_global_username()'
);
assert_true(
    strpos($usersPhpSrc, 'release_global_username') !== false,
    'users.php releases username on delete/rollback'
);
assert_true(
    strpos($adminUsersJsSrc, 'check_username.php') !== false,
    'admin_users.js calls api/check_username.php for real-time validation'
);

echo "\n=== SUMMARY ===\n";
echo "Passed: $passed | Failed: " . count($failures) . "\n";
if (!empty($failures)) {
    exit(1);
}
echo "ALL TESTS PASSED (GREEN)\n";
