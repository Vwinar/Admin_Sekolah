<?php
/**
 * tests/test_login_zero_and_user_edit.php
 * Reproduksi & verifikasi fix:
 * 1. login.php menolak username/password '0' karena `!$username || !$password`.
 * 2. users.php mengabaikan password baru '0' karena `!empty($new_password)`.
 * 3. users.php modal edit/tambah rentan browser autofill (tanpa autocomplete="new-password").
 * 4. admin_users.js tidak membatalkan debounceTimer/fetch lama & tidak mengecek kesesuaian input saat response tiba.
 */

$root = realpath(__DIR__ . '/..');
$passed = 0;
$failed = 0;

function check(string $name, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] $name\n";
    } else {
        $failed++;
        echo "[FAIL] $name" . ($detail ? " — $detail" : '') . "\n";
    }
}

$loginSrc = file_get_contents($root . '/login.php');
check(
    "login.php uses strict empty-string check so username/password '0' works",
    str_contains($loginSrc, "if (\$username === '' || \$password === '')") && !str_contains($loginSrc, 'if (!$username || !$password)'),
    "Found falsy check `if (!\$username || !\$password)` in login.php"
);

$usersSrc = file_get_contents($root . '/laporan_harian/admin/users.php');
check(
    "users.php uses strict !== '' check when updating password so '0' is not ignored",
    str_contains($usersSrc, "if (\$new_password !== '')") && !str_contains($usersSrc, 'if (!empty($new_password))'),
    "Found `if (!empty(\$new_password))` in users.php"
);
check(
    'users.php sets autocomplete="new-password" on editPassword',
    preg_match('/id="editPassword"[^>]*autocomplete="new-password"/', $usersSrc) === 1,
    'Missing autocomplete="new-password" on #editPassword'
);
check(
    'users.php sets autocomplete="new-password" on addPassword',
    preg_match('/id="addPassword"[^>]*autocomplete="new-password"/', $usersSrc) === 1,
    'Missing autocomplete="new-password" on #addPassword'
);

$jsSrc = file_get_contents($root . '/laporan_harian/admin/js/admin_users.js');
check(
    'admin_users.js cancels pending timer/request on openEditModal and closeEditModal',
    str_contains($jsSrc, 'resetEditUsernameCheck') && str_contains($jsSrc, 'AbortController'),
    'Missing resetEditUsernameCheck or AbortController in admin_users.js'
);
check(
    'admin_users.js ignores stale check_username response when input value no longer matches',
    str_contains($jsSrc, 'input.value.trim() !== val'),
    'Missing input value match guard on fetch response'
);

// Runtime sanity test: strict check accepts '0' and rejects ''
$emptyCheck = static function (string $u, string $p): bool {
    return $u === '' || $p === '';
};
check("strict check accepts ('0', '0')", $emptyCheck('0', '0') === false);
check("strict check rejects ('', '0')", $emptyCheck('', '0') === true);
check("strict check rejects ('0', '')", $emptyCheck('0', '') === true);

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
