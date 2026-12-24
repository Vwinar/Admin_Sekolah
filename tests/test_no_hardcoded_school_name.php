<?php
/**
 * Test: No Hardcoded School Name (SaaS Multi-Tenant Isolation)
 * Memastikan tidak ada hardcode nama sekolah/kota ("Warukulon", "Lamongan", "Jawa Timur")
 * pada halaman absensi guru, rekap absensi, maupun beranda, serta memastikan
 * resolve_tenant_school_name() dan provision_school_database() mengikuti nama sekolah tenant.
 */

$passed = 0;
$failed = 0;

function assert_true($cond, $label) {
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

// 1. Static source checks: no hardcoded Warukulon / Lamongan / Jawa Timur in target files
$targets = [
    'laporan_harian/guru/absensi.php',
    'laporan_harian/guru/absensi_preview.php',
    'laporan_harian/admin/rekap_absensi.php',
    'index.php',
];

foreach ($targets as $rel) {
    $content = file_get_contents($root . '/' . $rel);
    assert_true(stripos($content, 'Warukulon') === false, "$rel tidak mengandung hardcode 'Warukulon'");
    assert_true(stripos($content, 'Lamongan') === false, "$rel tidak mengandung hardcode 'Lamongan'");
    assert_true(stripos($content, 'Jawa Timur') === false, "$rel tidak mengandung hardcode 'Jawa Timur'");
}

// 2. Unit test resolve_tenant_school_name() & provision_school_database() with isolated temp dir
$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'eduvay_tenant_name_test_' . uniqid();
mkdir($tmpDir, 0777, true);
define('SAAS_DATA_DIR', $tmpDir . DIRECTORY_SEPARATOR);
define('SUPERADMIN_DB_PATH', $tmpDir . DIRECTORY_SEPARATOR . 'superadmin.db');

require_once $root . '/config/tenant.php';

// Setup mock superadmin.db
$sadb = new PDO('sqlite:' . SUPERADMIN_DB_PATH);
$sadb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$sadb->exec("CREATE TABLE schools (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    school_code TEXT UNIQUE NOT NULL,
    school_name TEXT NOT NULL,
    status TEXT DEFAULT 'active'
)");
$sadb->prepare("INSERT INTO schools (school_code, school_name, status) VALUES (?, ?, 'active')")
    ->execute(['school_991', 'SD Negeri Merdeka 01']);
$sadb->prepare("INSERT INTO schools (school_code, school_name, status) VALUES (?, ?, 'active')")
    ->execute(['school_992', 'SMP Harapan Bangsa']);

// Test provision_school_database passes school_name to settings
$okProv = provision_school_database('school_991', 'admin991', 'pass123', 'Admin 991', 'SD Negeri Merdeka 01');
assert_true($okProv === true, "provision_school_database() berhasil dengan parameter school_name");

$tdb1 = new PDO('sqlite:' . SAAS_DATA_DIR . 'school_991/laporan.db');
$savedName = $tdb1->query("SELECT school_name FROM settings WHERE id = 1")->fetchColumn();
assert_true($savedName === 'SD Negeri Merdeka 01', "settings.school_name di laporan.db terisi 'SD Negeri Merdeka 01'");

// Test resolve_tenant_school_name() with customized settings
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$_SESSION['school_id'] = 'school_991';
assert_true(
    resolve_tenant_school_name($tdb1) === 'SD Negeri Merdeka 01',
    "resolve_tenant_school_name() mengembalikan nama sekolah dari settings"
);

// Test resolve_tenant_school_name() fallback when settings.school_name is still 'Sekolah Baru'
provision_school_database('school_992', 'admin992', 'pass123', 'Admin 992'); // default 'Sekolah Baru'
$tdb2 = new PDO('sqlite:' . SAAS_DATA_DIR . 'school_992/laporan.db');
$_SESSION['school_id'] = 'school_992';
assert_true(
    resolve_tenant_school_name($tdb2) === 'SMP Harapan Bangsa',
    "resolve_tenant_school_name() fallback ke superadmin.db jika settings.school_name masih 'Sekolah Baru'"
);

// Test custom override in settings takes precedence over superadmin.db
$tdb2->exec("UPDATE settings SET school_name = 'SMP Harapan Bangsa Updated' WHERE id = 1");
assert_true(
    resolve_tenant_school_name($tdb2) === 'SMP Harapan Bangsa Updated',
    "resolve_tenant_school_name() memprioritaskan settings.school_name jika sudah dikustomisasi"
);

// Cleanup temp directory
$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($tmpDir, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);
foreach ($it as $file) {
    $file->isDir() ? @rmdir($file->getRealPath()) : @unlink($file->getRealPath());
}
@rmdir($tmpDir);

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
