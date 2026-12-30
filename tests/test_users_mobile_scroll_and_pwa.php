<?php
/**
 * Regression Test: Mobile scroll di users.php & konfigurasi PWA standalone iOS
 */
$root = realpath(__DIR__ . '/..');
$errors = [];

function check_cond(bool $cond, string $msg, array &$errors): void {
    if (!$cond) {
        $errors[] = $msg;
        echo "[FAIL] $msg\n";
    } else {
        echo "[PASS] $msg\n";
    }
}

// 1. Cek users.php: mobile grid harus memakai minmax(0, 1fr) & grid item min-width: 0
$usersPhp = file_get_contents($root . '/laporan_harian/admin/users.php');
check_cond(
    (bool) preg_match('/@media\s*\(\s*max-width\s*:\s*1100px\s*\)\s*\{[^}]*\.users-main-layout\s*\{[^}]*grid-template-columns\s*:\s*minmax\(\s*0\s*,\s*1fr\s*\)/s', $usersPhp),
    'users.php @media (max-width: 1100px) .users-main-layout menggunakan minmax(0, 1fr)',
    $errors
);
check_cond(
    (bool) preg_match('/\.users-main-layout\s*>\s*\*\s*\{[^}]*min-width\s*:\s*0/s', $usersPhp),
    'users.php .users-main-layout > * memiliki min-width: 0',
    $errors
);

// 2. Cek manifest.json dan ikon PWA
$manifestPath = $root . '/manifest.json';
check_cond(file_exists($manifestPath), 'manifest.json tersedia di root aplikasi', $errors);
if (file_exists($manifestPath)) {
    $manifest = json_decode(file_get_contents($manifestPath), true);
    check_cond(is_array($manifest), 'manifest.json adalah JSON valid', $errors);
    check_cond(($manifest['display'] ?? '') === 'standalone', 'manifest.json display bernilai standalone', $errors);
    check_cond(!empty($manifest['start_url']), 'manifest.json memiliki start_url', $errors);
    check_cond(!empty($manifest['scope']), 'manifest.json memiliki scope', $errors);
    $icons = $manifest['icons'] ?? [];
    check_cond(count($icons) >= 2, 'manifest.json memiliki minimal 2 ikon (192x192 dan 512x512)', $errors);
    foreach ($icons as $ic) {
        $src = ltrim(str_replace('./', '', $ic['src'] ?? ''), '/');
        check_cond($src !== '' && file_exists($root . '/' . $src), "Ikon manifest '{$src}' benar-benar ada di disk", $errors);
    }
}
check_cond(file_exists($root . '/assets/images/apple-touch-icon.png'), 'assets/images/apple-touch-icon.png tersedia', $errors);

// 3. Cek config/pwa_head.php
$pwaHeadPath = $root . '/config/pwa_head.php';
check_cond(file_exists($pwaHeadPath), 'config/pwa_head.php tersedia', $errors);

// 4. Cek seluruh halaman utama memiliki include pwa_head.php
$pagesToCheck = [
    'index.php',
    'login.php',
    'laporan_harian/admin/users.php',
    'laporan_harian/admin/dashboard_admin.php',
    'laporan_harian/admin/monitoring.php',
    'laporan_harian/admin/rekap_absensi.php',
    'laporan_harian/guru/absensi.php',
    'laporan_harian/guru/dashboard_guru.php',
    'laporan_harian/guru/absen_siswa.php',
    'laporan_harian/guru/laporan_baru.php',
    'laporan_harian/guru/riwayat.php',
    'linum/admin/header.php',
    'superadmin/includes/layout_shell.php',
];
foreach ($pagesToCheck as $rel) {
    $content = file_get_contents($root . '/' . $rel);
    check_cond(
        str_contains($content, 'pwa_head.php'),
        "{$rel} memuat config/pwa_head.php",
        $errors
    );
}

echo "\nTotal failures: " . count($errors) . "\n";
exit(count($errors) > 0 ? 1 : 0);
