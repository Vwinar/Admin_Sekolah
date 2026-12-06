<?php
/**
 * Test Suite: Verifikasi sinkronisasi otomatis jumlah_hari dengan bulan terpilih
 * pada rekap_absensi.php dan daily_recap.php (Opsi 1: auto-sync + manual override + clamp).
 */

$passed = 0;
$failed = 0;

function assertCheck(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        echo "[PASS] $label\n";
        $passed++;
    } else {
        echo "[FAIL] $label\n";
        $failed++;
    }
}

$rekapCode = file_get_contents(__DIR__ . '/../laporan_harian/admin/rekap_absensi.php');
$rekapJs   = file_get_contents(__DIR__ . '/../laporan_harian/admin/js/admin_rekap_absensi.js');
$dailyCode = file_get_contents(__DIR__ . '/../laporan_harian/utils/daily_recap.php');

// 1. Backend clamp ke $days_in_month (bukan hardcoded 31)
assertCheck(
    strpos($rekapCode, '$days_in_month') !== false && strpos($rekapCode, 'min($days_in_month') !== false,
    'rekap_absensi.php melakukan clamp $jumlah_hari_int ke $days_in_month (bukan hardcoded 31)'
);
assertCheck(
    strpos($rekapCode, 'min(31,') === false,
    'rekap_absensi.php tidak lagi memakai hardcoded min(31, ...)'
);
assertCheck(
    strpos($rekapCode, 'max="<?= $days_in_month ?>"') !== false,
    'rekap_absensi.php menetapkan atribut max dinamis sesuai $days_in_month pada input jumlah_hari'
);
assertCheck(
    strpos($rekapJs, 'new Date(y, m, 0).getDate()') !== false,
    'admin_rekap_absensi.js otomatis menyinkronkan jumlah_hari & max saat input bulan diubah'
);

// 2. Konsistensi pada daily_recap.php
assertCheck(
    strpos($dailyCode, '$days_in_month') !== false && strpos($dailyCode, 'max="<?= $days_in_month ?>"') !== false,
    'daily_recap.php menyinkronkan $days_in_month dan atribut max pada input jumlah_hari'
);
assertCheck(
    strpos($dailyCode, 'new Date(y, m, 0).getDate()') !== false,
    'daily_recap.php otomatis menyinkronkan jumlah_hari saat input bulan diubah di UI'
);

// 3. Bug fix: ganti bulan dari Feb (28) ke Jan (31) HARUS reset ke 31 meski JS ter-cache
assertCheck(
    strpos($rekapCode, 'name="prev_month"') !== false && strpos($rekapCode, '$prev_month !== $month_filter') !== false,
    'rekap_absensi.php mendeteksi pergantian bulan via prev_month di backend (Feb 28 -> Jan 31)'
);
assertCheck(
    strpos($rekapCode, 'admin_rekap_absensi.js?v=') !== false,
    'rekap_absensi.php menambahkan cache-busting ?v= pada admin_rekap_absensi.js'
);
assertCheck(
    strpos($rekapJs, "'input'") !== false && strpos($rekapJs, "'change'") !== false,
    'admin_rekap_absensi.js mendengar event input dan change pada filter bulan'
);
assertCheck(
    strpos($dailyCode, 'name="prev_month"') !== false && strpos($dailyCode, '$prev_month !== $month_filter') !== false,
    'daily_recap.php mendeteksi pergantian bulan via prev_month di backend'
);

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
