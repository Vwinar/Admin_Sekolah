<?php
/**
 * tests/test_storage_and_absensi_optimization.php
 * Memverifikasi optimasi beban absensi, kompresi gambar GD, isolasi cleanup lintas-tenant,
 * script cron CLI 60 hari, index SQLite & WAL, serta pembersihan file legacy.
 */

$root = realpath(__DIR__ . '/..');
require_once $root . '/config/app.php';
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

// 1. On-demand face-api.js loading
$absensiPhp = file_get_contents($root . '/laporan_harian/guru/absensi.php');
$guruJs = file_get_contents($root . '/laporan_harian/guru/js/guru_absensi.js');

check(
    'absensi.php removes static <script src="...face-api.js"> from head',
    !preg_match('#<script[^>]+face-api\.js[^>]*></script>#i', $absensiPhp),
    'Static face-api.js script tag still present in absensi.php'
);
check(
    'guru_absensi.js dynamically loads face-api.js script only when needed',
    str_contains($guruJs, 'face-api.js') && str_contains($guruJs, "createElement('script')") && str_contains($guruJs, 'ensureFaceApiLibrary'),
    'Missing dynamic face-api.js loader in guru_absensi.js'
);
check(
    'guru_absensi.js loads models inside showTab for attendance tabs only when registeredDescriptorStr exists',
    preg_match('/if\s*\(\s*\(section\s*===\s*[\'"]Masuk[\'"]\s*\|\|\s*section\s*===\s*[\'"]Pulang[\'"]\)\s*&&\s*registeredDescriptorStr\s*\)/', $guruJs) === 1,
    'Missing conditional on-demand model loader in showTab()'
);

// 2. acceptPhotoDirectly clears file input + server-side GD compression helper
$acceptBody = '';
if (preg_match('/function\s+acceptPhotoDirectly\s*\(([^)]*)\)\s*\{([\s\S]*?)\n\}/', $guruJs, $mAccept)) {
    $acceptBody = $mAccept[2];
}
check(
    'acceptPhotoDirectly() clears input.value to prevent uploading raw camera file',
    $acceptBody !== '' && str_contains($acceptBody, "input.value = ''"),
    'acceptPhotoDirectly() does not clear input.value'
);

check(
    'config/app.php defines compress_and_save_image() helper',
    function_exists('compress_and_save_image'),
    'compress_and_save_image() not found'
);

if (function_exists('compress_and_save_image') && extension_loaded('gd')) {
    $tmpDir = sys_get_temp_dir() . '/warukulon_gd_test_' . uniqid();
    mkdir($tmpDir, 0777, true);

    // Create 1200x900 synthetic JPEG
    $srcJpg = $tmpDir . '/src.jpg';
    $im = imagecreatetruecolor(1200, 900);
    $bg = imagecolorallocate($im, 40, 110, 160);
    imagefilledrectangle($im, 0, 0, 1200, 900, $bg);
    imagejpeg($im, $srcJpg, 95);
    imagedestroy($im);

    $destJpg = $tmpDir . '/out.jpg';
    $okJpg = compress_and_save_image($srcJpg, $destJpg, 600, 600, 70, false);
    $infoJpg = $okJpg && file_exists($destJpg) ? @getimagesize($destJpg) : false;
    check(
        'compress_and_save_image() resizes 1200x900 JPEG to <= 600x600 JPEG',
        $okJpg && $infoJpg !== false && $infoJpg[0] <= 600 && $infoJpg[1] <= 600 && $infoJpg[2] === IMAGETYPE_JPEG,
        $infoJpg ? "got {$infoJpg[0]}x{$infoJpg[1]} type={$infoJpg[2]}" : 'compression failed'
    );

    // Create 800x600 PNG with alpha transparency
    $srcPng = $tmpDir . '/src.png';
    $imP = imagecreatetruecolor(800, 600);
    imagealphablending($imP, false);
    imagesavealpha($imP, true);
    $trans = imagecolorallocatealpha($imP, 0, 0, 0, 127);
    imagefilledrectangle($imP, 0, 0, 800, 600, $trans);
    $solid = imagecolorallocatealpha($imP, 200, 40, 40, 0);
    imagefilledellipse($imP, 400, 300, 300, 300, $solid);
    imagepng($imP, $srcPng);
    imagedestroy($imP);

    $destPng = $tmpDir . '/out.png';
    $okPng = compress_and_save_image($srcPng, $destPng, 512, 512, 80, true);
    $infoPng = $okPng && file_exists($destPng) ? @getimagesize($destPng) : false;
    check(
        'compress_and_save_image() resizes PNG to <= 512x512 keeping PNG format',
        $okPng && $infoPng !== false && $infoPng[0] <= 512 && $infoPng[1] <= 512 && $infoPng[2] === IMAGETYPE_PNG,
        $infoPng ? "got {$infoPng[0]}x{$infoPng[1]} type={$infoPng[2]}" : 'png compression failed'
    );

    array_map('unlink', glob($tmpDir . '/*'));
    @rmdir($tmpDir);
}

$attLogic = file_get_contents($root . '/laporan_harian/utils/attendance_logic.php');
check(
    'attendance_logic.php uses compress_and_save_image() for fallback $_FILES uploads (>=3 actions)',
    substr_count($attLogic, 'compress_and_save_image(') >= 3,
    'Expected at least 3 calls (absen_masuk, absen_pulang, izin)'
);
check(
    'attendance_logic.php keeps 60-day photo cleanup retention',
    str_contains($attLogic, 'maybeRunDailyPhotoCleanup($db, dirname(__DIR__), 60)'),
    'Retention must remain 60 days'
);

// 3. School logo compression & old logo unlink
$settingsAbsensi = file_get_contents($root . '/laporan_harian/admin/settings_absensi.php');
check(
    'settings_absensi.php compresses school_logo to max 512x512 preserving transparency',
    str_contains($settingsAbsensi, 'compress_and_save_image(') && str_contains($settingsAbsensi, '512'),
    'Missing compress_and_save_image(..., 512, ...) in settings_absensi.php'
);
$uploadBlock = '';
if (preg_match('/if\s*\(isset\(\$_FILES\[\'school_logo\'\][\s\S]*?\}\s*else\s*\{/', $settingsAbsensi, $mLogo)) {
    $uploadBlock = $mLogo[0];
}
check(
    'settings_absensi.php unlinks old school_logo when replaced by new upload',
    $uploadBlock !== '' && str_contains($uploadBlock, '$existing_logo_path') && str_contains($uploadBlock, '@unlink('),
    'Old school_logo not unlinked on replacement'
);

// 4. profil.php unlinks old pending_face_photo on re-upload
$profilPhp = file_get_contents($root . '/laporan_harian/guru/profil.php');
check(
    'profil.php unlinks old pending_face_photo when replaced',
    str_contains($profilPhp, "user['pending_face_photo']") && str_contains($profilPhp, "@unlink(\$faceUploadDir . \$user['pending_face_photo'])"),
    'Old pending_face_photo is not unlinked on re-upload'
);

// 5. CLI cron cleanup & tenant-safe manual clear/reset
$cronFile = $root . '/laporan_harian/utils/cron_cleanup_photos.php';
check('cron_cleanup_photos.php exists', file_exists($cronFile), 'Missing cron_cleanup_photos.php');
if (file_exists($cronFile)) {
    $cronSrc = file_get_contents($cronFile);
    check(
        'cron_cleanup_photos.php enforces CLI-only execution and supports --clean-orphans with 60-day retention',
        str_contains($cronSrc, "PHP_SAPI !== 'cli'") && str_contains($cronSrc, 'clean-orphans') && str_contains($cronSrc, '60'),
        'Missing CLI guard, --clean-orphans, or 60-day default'
    );
}

$clearPhp = file_get_contents($root . '/laporan_harian/admin/clear_uploads_absensi.php');
$resetPhp = file_get_contents($root . '/laporan_harian/admin/reset_absensi_data.php');
check(
    'clear_uploads_absensi.php does not glob-delete shared folder across tenants',
    !str_contains($clearPhp, 'glob("$absensiDir/*.*")') && str_contains($clearPhp, 'foto_masuk = NULL'),
    'clear_uploads_absensi.php still globs shared folder or omits DB NULL update'
);
check(
    'reset_absensi_data.php does not glob-delete shared folder across tenants',
    !str_contains($resetPhp, 'glob("$absensiDir/*.*")') && str_contains($resetPhp, 'DELETE FROM attendance'),
    'reset_absensi_data.php still globs shared folder'
);

// 6. SQLite WAL + date indexes
$dbConnect = file_get_contents($root . '/laporan_harian/config/db_connect.php');
check(
    'db_connect.php enables PRAGMA journal_mode = WAL',
    stripos($dbConnect, 'journal_mode = WAL') !== false,
    'WAL mode not configured in db_connect.php'
);
check(
    'db_connect.php creates idx_attendance_date and idx_izin_date',
    str_contains($dbConnect, 'idx_attendance_date') && str_contains($dbConnect, 'idx_izin_date'),
    'Missing date indexes in db_connect.php'
);

// 7. Legacy preview removed
check(
    'absensi_preview.php is removed',
    !file_exists($root . '/laporan_harian/guru/absensi_preview.php'),
    'absensi_preview.php still exists'
);
check(
    'laporan_harian/assets/blazeface is removed',
    !is_dir($root . '/laporan_harian/assets/blazeface'),
    'blazeface directory still exists'
);

// 8. VPS guide excludes uploads & other DBs
$vpsGuide = file_get_contents($root . '/.docs/PANDUAN_UPDATE_VPS_WARUKULON.md');
check(
    'PANDUAN_UPDATE_VPS_WARUKULON.md excludes uploads, Journal/journal.db, and linum/database.sqlite',
    str_contains($vpsGuide, '--exclude="laporan_harian/uploads"')
    && str_contains($vpsGuide, '--exclude="linum/uploads"')
    && str_contains($vpsGuide, '--exclude="Journal/journal.db"')
    && str_contains($vpsGuide, '--exclude="linum/database.sqlite"'),
    'Missing required --exclude flags in tar command'
);

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
