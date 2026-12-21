<?php
/**
 * Test Suite: Blok Tanda Tangan Opsional Mengetahui / Koordinator Wilayah pada Cetak Rekap
 */

$passed = 0;
$failed = 0;

function assertKorwil(bool $cond, string $label): void {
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
$rekapCode = file_get_contents($root . '/laporan_harian/admin/rekap_absensi.php');
$rekapJs   = file_get_contents($root . '/laporan_harian/admin/js/admin_rekap_absensi.js');

// 1. Helper migrasi kolom opsional di tanggal_cetak
assertKorwil(
    strpos($rekapCode, 'function ensureTanggalCetakColumns') !== false,
    'rekap_absensi.php memiliki helper ensureTanggalCetakColumns() untuk migrasi aman tanggal_cetak'
);
assertKorwil(
    strpos($rekapCode, 'korwil_jabatan') !== false
    && strpos($rekapCode, 'korwil_nama') !== false
    && strpos($rekapCode, 'korwil_pangkat') !== false
    && strpos($rekapCode, 'korwil_nip') !== false,
    'rekap_absensi.php mengelola 4 kolom opsional: korwil_jabatan, korwil_nama, korwil_pangkat, korwil_nip'
);

// 2. Input modal Tanggal Cetak & tombol Kosongkan Korwil
assertKorwil(
    strpos($rekapCode, 'id="korwilJabatanInput"') !== false
    && strpos($rekapCode, 'id="korwilNamaInput"') !== false
    && strpos($rekapCode, 'id="korwilPangkatInput"') !== false
    && strpos($rekapCode, 'id="korwilNipInput"') !== false,
    'Modal Tanggal Cetak menyediakan 4 input teks bebas untuk Korwil'
);
assertKorwil(
    strpos($rekapCode, 'id="clearKorwilBtn"') !== false,
    'Modal Tanggal Cetak menyediakan tombol Kosongkan Korwil'
);

// 3. Blok cetak muncul di KEDUA halaman (Matrix & Ringkasan) dan bersih saat kosong
$sigBlockCount = substr_count($rekapCode, '$korwil_signature_html');
assertKorwil(
    $sigBlockCount >= 3,
    "Blok tanda tangan Korwil dirender di kedua halaman cetak Matrix & Ringkasan (count=$sigBlockCount)"
);
assertKorwil(
    strpos($rekapCode, '$has_korwil') !== false && strpos($rekapCode, 'Mengetahui,') !== false,
    'Blok Mengetahui / Korwil hanya tampil ketika data terisi ($has_korwil)'
);

// 4. JS modal mengirim & memuat ulang field Korwil
assertKorwil(
    strpos($rekapJs, 'korwil_jabatan') !== false
    && strpos($rekapJs, 'korwil_nama') !== false
    && strpos($rekapJs, 'korwil_pangkat') !== false
    && strpos($rekapJs, 'korwil_nip') !== false
    && strpos($rekapJs, 'clearKorwilBtn') !== false,
    'admin_rekap_absensi.js memuat, mengosongkan, dan menyimpan 4 field Korwil'
);

// 5. Runtime migration test on legacy tanggal_cetak table (only id, tanggal)
if (preg_match('/function ensureTanggalCetakColumns\s*\([^)]*\)\s*:\s*void\s*\{.*?\n\}/s', $rekapCode, $m)) {
    eval($m[0]);
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE tanggal_cetak (id INTEGER PRIMARY KEY CHECK (id = 1), tanggal TEXT)");
    $pdo->exec("INSERT INTO tanggal_cetak (id, tanggal) VALUES (1, '2026-07-31')");

    ensureTanggalCetakColumns($pdo);
    ensureTanggalCetakColumns($pdo); // idempotent second call

    $row = $pdo->query("SELECT * FROM tanggal_cetak WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    assertKorwil(
        $row && $row['tanggal'] === '2026-07-31' && array_key_exists('korwil_jabatan', $row) && array_key_exists('korwil_nip', $row),
        'Migrasi ensureTanggalCetakColumns() idempoten dan menjaga nilai tanggal lama'
    );
}

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
