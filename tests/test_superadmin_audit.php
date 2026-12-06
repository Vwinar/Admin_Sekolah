<?php
/**
 * tests/test_superadmin_audit.php
 * Verifikasi bug & perbaikan modul Superadmin dan alur login Superadmin.
 */

$root = realpath(__DIR__ . '/..');
$failures = [];
$passed = 0;

function check(string $name, bool $condition, string $detail = ''): void
{
    global $failures, $passed;
    if ($condition) {
        $passed++;
        echo "[PASS] $name\n";
    } else {
        $failures[] = "$name" . ($detail ? " — $detail" : '');
        echo "[FAIL] $name" . ($detail ? " — $detail" : '') . "\n";
    }
}

// 1. Cek superadmin/schools.php deleteForm punya csrf_field()
$schoolsSrc = file_get_contents($root . '/superadmin/schools.php');
$hasDeleteCsrf = (bool)preg_match('/<form[^>]*id="deleteForm"[^>]*>.*?csrf_field\(\).*?<\/form>/s', $schoolsSrc);
check('schools.php #deleteForm includes csrf_field()', $hasDeleteCsrf, 'Missing csrf_field() inside #deleteForm');

// 2. Cek semua halaman POST di superadmin/ memanggil require_csrf_token() dan csrf_field()
$postPages = [
    'superadmin/add_school.php',
    'superadmin/edit_school.php',
    'superadmin/reset_password.php',
    'superadmin/migrate.php',
];
foreach ($postPages as $rel) {
    $src = file_get_contents($root . '/' . $rel);
    check("$rel enforces require_csrf_token()", str_contains($src, 'require_csrf_token('), 'Missing require_csrf_token()');
    check("$rel renders csrf_field()", str_contains($src, 'csrf_field()'), 'Missing csrf_field()');
}

// 3. Cek reset_password.php punya csrf_field() di KEDUA form (resetForm dan reset_superadmin)
$rpSrc = file_get_contents($root . '/superadmin/reset_password.php');
check('reset_password.php has csrf_field() in both POST forms', substr_count($rpSrc, 'csrf_field()') >= 2, 'Expected >= 2 csrf_field() calls');

// 4. Cek shared layout shell & dashboard.php tidak memakai alert dummy dan punya semua link modul
$shellSrc = file_get_contents($root . '/superadmin/includes/layout_shell.php');
$dashSrc  = file_get_contents($root . '/superadmin/dashboard.php');
check('shared shell links to backup.php (no dummy alert)', str_contains($shellSrc, 'href="backup.php"') && !str_contains($dashSrc, 'Fitur backup segera hadir'), 'Still uses dummy alert for backup');
check('shared shell links to reports.php (no dummy alert)', str_contains($shellSrc, 'href="reports.php"') && !str_contains($dashSrc, 'Fitur laporan segera hadir'), 'Still uses dummy alert for reports');
check('shared shell links to reset_password.php', str_contains($shellSrc, 'href="reset_password.php"'), 'Missing reset_password.php link');
check('shared shell links to migrate.php', str_contains($shellSrc, 'href="migrate.php"'), 'Missing migrate.php link');

// 5. Cek edit_school.php menggunakan layout shell & prepared statement
$editSrc = file_get_contents($root . '/superadmin/edit_school.php');
check('edit_school.php uses shared layout shell',
    str_contains($editSrc, 'layout_shell.php') && str_contains($editSrc, 'sa_render_shell_start'),
    'edit_school.php does not use shared layout shell'
);
check('edit_school.php uses prepared statement for SELECT school',
    !preg_match('/\$sadb->query\("SELECT \* FROM schools WHERE id = \$id"\)/', $editSrc),
    'Direct SQL interpolation found in edit_school.php'
);

// 6. Cek add_school.php tidak interpolasi SQL & escape $school_name pada pesan sukses
$addSrc = file_get_contents($root . '/superadmin/add_school.php');
check('add_school.php does not interpolate $school_code into query()',
    !str_contains($addSrc, "WHERE school_code = '\$school_code'"),
    'Direct SQL interpolation found in add_school.php'
);
check('add_school.php escapes $school_name in $success message',
    !str_contains($addSrc, 'Sekolah <strong>$school_name</strong>'),
    'Unescaped $school_name in $success'
);

// 7. Cek backup.php tidak interpolasi $school_code ke query()
$backupSrc = file_get_contents($root . '/superadmin/backup.php');
check('backup.php does not interpolate $school_code into query()',
    !str_contains($backupSrc, "WHERE school_code = '\$school_code'"),
    'Direct SQL interpolation found in backup.php'
);

// 8. Cek session_start() tidak dipanggil sebelum config/auth.php atau config/tenant.php (agar cookie hardening aktif)
$sessionOrderFiles = [
    'login.php',
    'superadmin/dashboard.php',
    'superadmin/schools.php',
    'superadmin/add_school.php',
    'superadmin/edit_school.php',
    'superadmin/backup.php',
    'superadmin/reports.php',
    'superadmin/reset_password.php',
    'superadmin/migrate.php',
];
foreach ($sessionOrderFiles as $rel) {
    $src = file_get_contents($root . '/' . $rel);
    $first200 = substr($src, 0, 350);
    $posSession = strpos($first200, 'session_start()');
    $posRequire = strpos($first200, 'require_once');
    $ok = ($posSession === false) || ($posRequire !== false && $posRequire < $posSession);
    check("$rel loads config/auth before session_start()", $ok, 'session_start() called before config/app.php cookie hardening');
}

// 9. Cek login.php mendukung ?school=superadmin dan auto-bootstrap superadmin.db
$loginSrc = file_get_contents($root . '/login.php');
check('login.php preserves ?school=superadmin parameter',
    str_contains($loginSrc, "\$school_id !== 'superadmin'"),
    'login.php strips ?school=superadmin because of SCHOOL_ID_PATTERN check'
);
check('login.php bootstraps superadmin.db when missing',
    str_contains($loginSrc, 'superadmin_db.php'),
    'login.php does not ensure superadmin.db exists on fresh install'
);
check('login.php logs superadmin_login on auto-detect login path',
    substr_count($loginSrc, "'superadmin_login'") >= 2,
    'superadmin_login only logged on explicit post_school=superadmin path'
);

// 10. Cek superadmin/index.php memuat config/app.php (agar remember me & login_url dipakai)
$saIndexSrc = file_get_contents($root . '/superadmin/index.php');
check('superadmin/index.php loads config/app.php',
    str_contains($saIndexSrc, 'config/app.php'),
    'superadmin/index.php bypasses config/app.php and remember-me auto-login'
);

// 11. Cek superadmin/migrate.php cleanup menghapus dotfile (.htaccess)
$migSrc = file_get_contents($root . '/superadmin/migrate.php');
check('migrate.php failure cleanup removes dotfiles (.htaccess)',
    str_contains($migSrc, "glob(\$dest_dir . '.*')") || str_contains($migSrc, 'glob("$dest_dir.*")'),
    'Cleanup only unlinks glob("$dest_dir*"), leaving .htaccess behind'
);

// 12. Cek superadmin.db punya akun superadmin yang valid
$dbPath = $root . '/saas_data/superadmin.db';
check('saas_data/superadmin.db exists', file_exists($dbPath));
if (file_exists($dbPath)) {
    $sdb = new PDO('sqlite:' . $dbPath);
    $saCount = (int)$sdb->query("SELECT COUNT(*) FROM superadmins")->fetchColumn();
    check('superadmins table has at least 1 account', $saCount >= 1, "Found $saCount accounts");
}

echo "\nSummary: $passed passed, " . count($failures) . " failed.\n";
exit(count($failures) > 0 ? 1 : 0);
