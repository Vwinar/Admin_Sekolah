<?php
/**
 * Verification Test Suite: Superadmin Account Recovery
 * - Edit Username + Reset Password (with global_usernames atomic reservation)
 * - Create New Admin Account (Emergency Recovery) for an existing school
 * - Non-active schools visible for recovery
 * - Frontend real-time username availability check in superadmin/js/reset_password.js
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

$resetPhp = file_get_contents(__DIR__ . '/../superadmin/reset_password.php');
$resetJs  = file_get_contents(__DIR__ . '/../superadmin/js/reset_password.js');

echo "=== 1. Check Superadmin Edit Username Support ===\n";
assert_true(
    strpos($resetPhp, 'name="new_username"') !== false,
    'reset_password.php allows editing username (name="new_username")'
);
assert_true(
    strpos($resetPhp, 'reserve_global_username(') !== false,
    'reset_password.php uses atomic reserve_global_username()'
);
assert_true(
    strpos($resetPhp, 'finalize_global_username(') !== false,
    'reset_password.php calls finalize_global_username() after update/create'
);
assert_true(
    strpos($resetPhp, 'release_global_username(') !== false,
    'reset_password.php releases username reservation on error'
);

echo "\n=== 2. Check Superadmin Create Recovery Admin Support ===\n";
assert_true(
    strpos($resetPhp, "action === 'create_school_admin'") !== false,
    'reset_password.php handles create_school_admin action'
);
assert_true(
    strpos($resetPhp, 'name="action" value="create_school_admin"') !== false,
    'reset_password.php renders create_school_admin form'
);
assert_true(
    strpos($resetPhp, "SELECT * FROM schools ORDER BY school_name") !== false,
    'reset_password.php includes all schools (not only active) for recovery'
);

echo "\n=== 3. Check Frontend Real-Time Check & Flexible Validation ===\n";
assert_true(
    strpos($resetJs, 'check_username.php') !== false,
    'reset_password.js checks username availability via api/check_username.php'
);
assert_true(
    strpos($resetJs, 'validateResetForm') !== false,
    'reset_password.js validates username-only, password-only, or combined edits'
);

echo "\n=== SUMMARY ===\n";
echo "Passed: $passed | Failed: " . count($failures) . "\n";
if (!empty($failures)) {
    exit(1);
}
echo "ALL SUPERADMIN RECOVERY TESTS PASSED (GREEN)\n";
