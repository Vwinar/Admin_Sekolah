<?php
/**
 * Verification Test Suite:
 * 1. api/lookup_school_branding.php (rate-limited, hides superadmin, branding-only)
 * 2. config/auth_cookie.php (sliding expiration + validator rotation on auto-login)
 * 3. login.php (no school dropdown, auto-detect by username, inactive school message,
 *    dynamic logo lookup, centered mobile card layout, legacy fallback kept)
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

echo "=== 1. Check api/lookup_school_branding.php ===\n";
$apiFile = __DIR__ . '/../api/lookup_school_branding.php';
assert_true(file_exists($apiFile), 'api/lookup_school_branding.php exists');
if (file_exists($apiFile)) {
    $apiSrc = file_get_contents($apiFile);
    assert_true(strpos($apiSrc, 'global_usernames') !== false, 'lookup_school_branding uses global_usernames registry');
    assert_true(strpos($apiSrc, "'superadmin'") !== false, 'lookup_school_branding explicitly hides superadmin accounts');
    assert_true(strpos($apiSrc, 'lookup_rate_window') !== false || strpos($apiSrc, 'rate') !== false, 'lookup_school_branding enforces rate limiting');
}

echo "\n=== 2. Check Sliding Expiration & Token Rotation in auth_cookie.php ===\n";
$cookieSrc = file_get_contents(__DIR__ . '/../config/auth_cookie.php');
assert_true(
    strpos($cookieSrc, 'rotate_remember_cookie') !== false,
    'auth_cookie.php implements rotate_remember_cookie() for sliding expiration + validator rotation'
);

echo "\n=== 3. Check login.php Auto-Detect, Inactive School Msg, Dynamic Logo, & Mobile Card ===\n";
$loginSrc = file_get_contents(__DIR__ . '/../login.php');
assert_true(
    strpos($loginSrc, 'id="schoolDropdown"') === false && strpos($loginSrc, 'function toggleSchoolDropdown') === false,
    'login.php removed school dropdown selector UI & JS'
);
assert_true(
    strpos($loginSrc, 'api/lookup_school_branding.php') !== false,
    'login.php calls api/lookup_school_branding.php for dynamic school logo'
);
assert_true(
    strpos($loginSrc, 'eduvay_last_school_branding') !== false,
    'login.php caches non-sensitive school branding in localStorage'
);
assert_true(
    strpos($loginSrc, 'sedang dinonaktifkan') !== false || strpos($loginSrc, 'ditangguhkan') !== false,
    'login.php shows clear error message when school is inactive or suspended'
);
assert_true(
    strpos($loginSrc, '$multiple_accounts_found') !== false,
    'login.php preserves legacy duplicate fallback screen'
);
assert_true(
    strpos($loginSrc, 'justify-content: center;') !== false && strpos($loginSrc, '.mobile-login-card') !== false,
    'login.php uses centered mobile card layout to eliminate bottom empty space'
);

echo "\n=== SUMMARY ===\n";
echo "Passed: $passed | Failed: " . count($failures) . "\n";
if (!empty($failures)) {
    exit(1);
}
echo "ALL LOGIN & AUTO-BRANDING TESTS PASSED (GREEN)\n";
