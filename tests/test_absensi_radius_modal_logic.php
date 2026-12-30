<?php
/**
 * Regression Test: Modal Di Luar Jangkauan (Masuk vs Pulang) pada guru/absensi.php
 */
$root = realpath(__DIR__ . '/..');
$php = file_get_contents($root . '/laporan_harian/guru/absensi.php');
$js  = file_get_contents($root . '/laporan_harian/guru/js/guru_absensi.js');

$errors = [];
function ok(bool $cond, string $msg, array &$errors): void {
    echo ($cond ? '[PASS] ' : '[FAIL] ') . $msg . "\n";
    if (!$cond) $errors[] = $msg;
}

ok(strpos($php, 'id="radiusIzinBtn"') !== false, 'absensi.php memiliki id="radiusIzinBtn" pada tombol Izin di modal radius', $errors);
ok(strpos($php, 'id="radiusActionHint"') !== false, 'absensi.php memiliki id="radiusActionHint" untuk pesan konteks Pulang', $errors);
ok(strpos($php, 'onclick="retryLocationFromRadius()"') !== false, 'absensi.php tombol Cari Ulang Lokasi menggunakan retryLocationFromRadius()', $errors);
ok(strpos($php, "setLocation('Masuk');") === false || strpos($php, "radiusWarningModal').classList.add('hidden'); setLocation('Masuk');") === false, 'absensi.php tidak lagi meng-hardcode setLocation(Masuk) pada modal radius', $errors);

ok(strpos($js, 'showRadiusWarning(distance, section)') !== false, 'guru_absensi.js meneruskan section ke showRadiusWarning()', $errors);
ok(strpos($js, 'function showRadiusWarning(distance, section') !== false, 'guru_absensi.js mendefinisikan showRadiusWarning(distance, section)', $errors);
ok(strpos($js, 'function retryLocationFromRadius()') !== false, 'guru_absensi.js mendefinisikan retryLocationFromRadius()', $errors);
ok(strpos($js, "lastRadiusSection === 'Pulang'") !== false, 'guru_absensi.js memblokir shortcut Izin saat konteks Pulang', $errors);
ok(strpos($js, 'btnIzin.disabled') !== false, 'guru_absensi.js memeriksa tab_izin.disabled sebelum membuka tab Izin', $errors);

echo "\nTotal failures: " . count($errors) . "\n";
exit(count($errors) > 0 ? 1 : 0);
