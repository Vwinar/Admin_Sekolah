<?php
/**
 * tests/test_absensi_session_notice.php
 * Reproduksi & verifikasi fix:
 * Notice: session_start(): Ignoring session_start() because a session is already active
 * pada laporan_harian/guru/absensi.php dan absensi_preview.php saat display_errors=1 & E_ALL.
 */

$root = realpath(__DIR__ . '/..');
$phpBin = PHP_BINARY;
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

$targets = [
    'laporan_harian/guru/absensi.php',
    'laporan_harian/guru/absensi_preview.php',
];

foreach ($targets as $rel) {
    $abs = $root . '/' . $rel;
    $src = file_get_contents($abs);

    // 1. Cek static: tidak ada pemanggilan session_start() mentah tanpa guard session_status()
    $hasRawSessionStart = (bool)preg_match('/^\s*session_start\s*\(\s*\)\s*;/m', $src);
    $hasGuardedSessionStart = str_contains($src, 'session_status() === PHP_SESSION_NONE');
    check(
        "$rel guards session_start() with session_status()",
        !$hasRawSessionStart || $hasGuardedSessionStart,
        'Found unguarded session_start() after db_connect.php'
    );

    // 2. Cek runtime: jalankan file dengan display_errors=1 dan error_reporting=E_ALL
    $dir = dirname($abs);
    $file = basename($abs);
    $cmd = sprintf(
        'cd /d %s && %s -d display_errors=1 -d error_reporting=32767 %s 2>&1',
        escapeshellarg($dir),
        escapeshellarg($phpBin),
        escapeshellarg($file)
    );
    $output = shell_exec($cmd) ?? '';
    $hasNotice = stripos($output, 'Ignoring session_start()') !== false;
    check(
        "$rel produces no duplicate session_start() Notice at runtime",
        !$hasNotice,
        'Runtime output contained: ' . trim(preg_replace('/\s+/', ' ', substr($output, 0, 260)))
    );
}

echo "\nSummary: $passed passed, " . count($failures) . " failed.\n";
if ($failures) {
    exit(1);
}
exit(0);
