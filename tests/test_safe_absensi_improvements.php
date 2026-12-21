<?php
/**
 * Test Suite: Verifikasi perbaikan aman (non-breaking) sistem absensi
 * 1. PRAGMA busy_timeout = 5000 pada db_connect.php
 * 2. Ambang jam masuk dinamis (tanpa hardcode 07:00) pada rekap_absensi.php (KPI & getCellColorStyle)
 * 3. Judul periode bulan & legenda singkatan pada mode cetak rekap_absensi.php
 * 4. Filter status pada tab Log Detail (rekap_absensi.php + admin_rekap_absensi.js)
 * 5. Input foto Izin/DL tidak memaksa kamera (tanpa capture="environment") agar bisa pilih galeri
 */

$passed = 0;
$failed = 0;

function assertSafe(bool $cond, string $label): void {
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
$dbCode      = file_get_contents($root . '/laporan_harian/config/db_connect.php');
$rekapCode   = file_get_contents($root . '/laporan_harian/admin/rekap_absensi.php');
$rekapJsCode = file_get_contents($root . '/laporan_harian/admin/js/admin_rekap_absensi.js');
$guruAbsCode = file_get_contents($root . '/laporan_harian/guru/absensi.php');

// 1. busy_timeout
assertSafe(
    strpos($dbCode, 'PRAGMA busy_timeout = 5000') !== false,
    'db_connect.php menyetel PRAGMA busy_timeout = 5000'
);

// 2. Dynamic threshold instead of hardcoded 07:00
assertSafe(
    strpos($rekapCode, "Datang sebelum 07:00") === false && strpos($rekapCode, "Datang setelah 07:00") === false,
    'rekap_absensi.php KPI tidak lagi meng-hardcode teks 07:00'
);
assertSafe(
    strpos($rekapCode, 'function getCellColorStyle($val, $thresholdTs') !== false,
    'getCellColorStyle() menerima parameter ambang jam masuk dinamis'
);

// 3. Print header month period & legend
assertSafe(
    strpos($rekapCode, 'BULAN: <?= htmlspecialchars(strtoupper($formatted_month_year)) ?>') !== false,
    'rekap_absensi.php menampilkan baris periode bulan di header cetak'
);
assertSafe(
    strpos($rekapCode, 'Keterangan:') !== false && strpos($rekapCode, 'DL = Dinas Luar') !== false,
    'rekap_absensi.php menampilkan legenda singkatan (termasuk DL) pada cetak Matrix'
);

// 4. Log detail status filter
assertSafe(
    strpos($rekapCode, 'id="logStatusFilter"') !== false && strpos($rekapCode, 'data-status=') !== false,
    'rekap_absensi.php memiliki dropdown filter status dan atribut data-status di Log Detail'
);
assertSafe(
    strpos($rekapJsCode, 'logStatusFilter') !== false && strpos($rekapJsCode, 'filterLogTable') !== false,
    'admin_rekap_absensi.js menggabungkan pencarian teks dan filter status log'
);

// 5. Gallery photo upload allowed for Izin/DL
assertSafe(
    preg_match('/<input[^>]*id="fotoIzin"[^>]*capture=/', $guruAbsCode) === 0,
    'guru/absensi.php menghapus capture pada #fotoIzin agar bisa pilih foto dari galeri'
);

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
