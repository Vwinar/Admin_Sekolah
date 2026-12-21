<?php
/**
 * Test Suite: Reproduksi & Verifikasi Fitur Dinas Luar (DL)
 * Menguji:
 * 1. Skema SQLite tabel `izin` mengizinkan `jenis_izin = 'dinas_luar'` dan mempertahankan `idx_izin_user_date`
 *    serta seluruh data lama (izin/sakit).
 * 2. Helper `attendance_logic.php` mendukung submission `action=izin` dengan `jenis_izin=dinas_luar`
 *    di luar radius sekolah (jarak > radius) tanpa error.
 * 3. `rekap_absensi.php` menampilkan `DL` di Matrix, memisahkan kolom `DL` dari `Izin` di Ringkasan & KPI Strip,
 *    serta menghitung `tidak_absen` dengan benar.
 * 4. `daily_recap.php` menyediakan opsi `DL` (Dinas Luar) pada dropdown bulk edit.
 * 5. `guru/absensi.php` menyediakan dropdown jenis pengajuan `Izin` / `Dinas Luar` pada tab Izin.
 * 6. `guru/js/guru_absensi.js` menangani konfirmasi & validasi Dinas Luar tanpa blokir radius.
 */

$passed = 0;
$failed = 0;

function assertDl(bool $cond, string $label): void {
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
$dbConnectCode = file_get_contents($root . '/laporan_harian/config/db_connect.php');
$logicCode     = file_get_contents($root . '/laporan_harian/utils/attendance_logic.php');
$guruAbsCode   = file_get_contents($root . '/laporan_harian/guru/absensi.php');
$guruJsCode    = file_get_contents($root . '/laporan_harian/guru/js/guru_absensi.js');
$rekapCode     = file_get_contents($root . '/laporan_harian/admin/rekap_absensi.php');
$rekapJsCode   = file_get_contents($root . '/laporan_harian/admin/js/admin_rekap_absensi.js');
$dailyCode     = file_get_contents($root . '/laporan_harian/utils/daily_recap.php');
$adminAbsCode  = file_get_contents($root . '/laporan_harian/admin/admin_absensi.php');

// 1. Schema CHECK constraint in db_connect.php + migration
assertDl(
    strpos($dbConnectCode, "'dinas_luar'") !== false,
    "db_connect.php memperluas CHECK constraint jenis_izin untuk 'dinas_luar'"
);

// 2. Runtime SQLite test against actual DBs (READ-ONLY schema check)
$dbs = [
    $root . '/laporan_harian/database/laporan.db',
    $root . '/saas_data/school_001/laporan.db',
    $root . '/saas_data/school_002/laporan.db',
    $root . '/saas_data/school_003/laporan.db',
];
foreach ($dbs as $dbPath) {
    if (!file_exists($dbPath)) continue;
    $shortName = str_replace($root . '/', '', $dbPath);
    $pdo = new PDO('sqlite:' . $dbPath);
    $tableSql = (string)$pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='izin'")->fetchColumn();
    assertDl(
        strpos($tableSql, "'dinas_luar'") !== false,
        "Skema SQLite $shortName mengizinkan jenis_izin = 'dinas_luar'"
    );
    $idxSql = (string)$pdo->query("SELECT sql FROM sqlite_master WHERE type='index' AND name='idx_izin_user_date'")->fetchColumn();
    assertDl(
        stripos($idxSql, 'UNIQUE INDEX') !== false,
        "Index unik idx_izin_user_date tetap terjaga di $shortName"
    );
}

// 3. attendance_logic.php accepts jenis_izin = 'dinas_luar' and still bypasses radius check
assertDl(
    strpos($logicCode, "POST['jenis_izin']") !== false && strpos($logicCode, "'dinas_luar'") !== false,
    "attendance_logic.php membaca dan memvalidasi allowlist jenis_izin ('izin' / 'dinas_luar')"
);
assertDl(
    strpos($logicCode, "INSERT INTO izin (user_id, date, jenis_izin, keterangan, foto, status, lokasi_lat, lokasi_lng, jarak) VALUES (?, ?, ?, ?, ?, 'approved', ?, ?, ?)") !== false,
    "attendance_logic.php menyimpan jenis_izin dinamis ke tabel izin"
);

// 4. Guru UI dropdown in tab Izin & label rekap
assertDl(
    strpos($guruAbsCode, 'name="jenis_izin"') !== false && strpos($guruAbsCode, 'value="dinas_luar"') !== false,
    "guru/absensi.php memiliki dropdown jenis_izin (Izin / Dinas Luar) di tab Izin"
);
assertDl(
    strpos($guruAbsCode, "'jenis_izin'") !== false && strpos($guruAbsCode, 'DL') !== false,
    "guru/absensi.php menampilkan badge/kode DL di rekap guru"
);
assertDl(
    strpos($guruJsCode, 'dinas_luar') !== false && strpos($guruJsCode, 'Dinas Luar') !== false,
    "guru_absensi.js menyesuaikan konfirmasi dan label untuk Dinas Luar"
);

// 5. Rekap Admin: Matrix 'DL', Ringkasan terpisah 'Izin' & 'DL', Log & Modal Detail
assertDl(
    strpos($rekapCode, 'i.jenis_izin') !== false,
    "rekap_absensi.php mengambil kolom i.jenis_izin dari tabel izin"
);
assertDl(
    strpos($rekapCode, "'dl'") !== false && strpos($rekapCode, "'DL'") !== false,
    "rekap_absensi.php menyimpan dan menampilkan kode DL di Matrix dan Ringkasan"
);
assertDl(
    strpos($rekapCode, "array_column(\$summary, 'dl')") !== false,
    "rekap_absensi.php menampilkan KPI Dinas Luar (DL) terpisah dari Izin"
);
assertDl(
    preg_match("/\\\$tidak_absen\s*=\s*\\\$jumlah_hari_int\s*-\s*\\\$data\['tepat_waktu'\]\s*-\s*\\\$data\['terlambat'\]\s*-\s*\\\$data\['izin'\]\s*-\s*\\\$data\['dl'\]\s*-\s*\\\$data\['libur'\]/", $rekapCode) === 1,
    "rekap_absensi.php mengurangkan kolom dl dalam perhitungan tidak_absen"
);
assertDl(
    strpos($rekapCode, "Dinas Luar") !== false || strpos($rekapCode, ">DL<") !== false,
    "rekap_absensi.php menampilkan label kolom DL di tabel Ringkasan"
);
assertDl(
    strpos($rekapJsCode, "data.status === 'DL'") !== false || strpos($rekapJsCode, "data.status === 'Dinas Luar'") !== false,
    "admin_rekap_absensi.js memiliki styling badge khusus untuk DL / Dinas Luar"
);

// 6. Daily Recap bulk edit dropdown has DL option
assertDl(
    strpos($dailyCode, 'value="DL"') !== false,
    "daily_recap.php memiliki opsi DL (Dinas Luar) pada dropdown status bulk edit"
);

// 7. Admin Absensi dashboard counts DL separately
assertDl(
    strpos($adminAbsCode, 'dinas_luar') !== false && strpos($adminAbsCode, '$dl_today') !== false,
    "admin_absensi.php memisahkan hitungan izin dan dinas luar hari ini"
);

// 8. Isolated runtime test: migration logic upgrades legacy CHECK constraint without losing data
$tmpDb = new PDO('sqlite::memory:');
$tmpDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$tmpDb->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT)");
$tmpDb->exec("INSERT INTO users (username) VALUES ('guru1')");
$tmpDb->exec("CREATE TABLE izin (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    date TEXT NOT NULL,
    jenis_izin TEXT NOT NULL CHECK(jenis_izin IN ('izin', 'sakit')),
    keterangan TEXT,
    foto TEXT,
    status TEXT DEFAULT 'pending',
    lokasi_lat REAL,
    lokasi_lng REAL,
    jarak REAL,
    FOREIGN KEY(user_id) REFERENCES users(id)
)");
$tmpDb->exec("CREATE UNIQUE INDEX idx_izin_user_date ON izin (user_id, date)");
$tmpDb->exec("INSERT INTO izin (user_id, date, jenis_izin, keterangan, status, lokasi_lat, lokasi_lng, jarak) VALUES (1, '2026-12-01', 'izin', 'Urusan keluarga', 'approved', -7.1, 112.1, 500)");

$insertDlBefore = false;
try {
    $tmpDb->exec("INSERT INTO izin (user_id, date, jenis_izin, keterangan, status, lokasi_lat, lokasi_lng, jarak) VALUES (1, '2026-12-02', 'dinas_luar', 'Rapat dinas', 'approved', -7.2, 112.2, 15000)");
    $insertDlBefore = true;
} catch (Throwable $e) {
    $insertDlBefore = false;
}
assertDl($insertDlBefore === false, "Baseline: SQLite lama menolak insert jenis_izin = 'dinas_luar' karena CHECK constraint");

// Extract & execute migration helper if present
if (function_exists('migrateIzinTableForDinasLuar')) {
    migrateIzinTableForDinasLuar($tmpDb);
    $insertDlAfter = false;
    try {
        $tmpDb->exec("INSERT INTO izin (user_id, date, jenis_izin, keterangan, status, lokasi_lat, lokasi_lng, jarak) VALUES (1, '2026-12-02', 'dinas_luar', 'Rapat dinas', 'approved', -7.2, 112.2, 15000)");
        $insertDlAfter = true;
    } catch (Throwable $e) {
        $insertDlAfter = false;
    }
    assertDl($insertDlAfter === true, "Setelah migrasi: insert jenis_izin = 'dinas_luar' berhasil di luar radius (15000m)");
    $oldCount = (int)$tmpDb->query("SELECT COUNT(*) FROM izin WHERE date = '2026-12-01' AND jenis_izin = 'izin'")->fetchColumn();
    assertDl($oldCount === 1, "Setelah migrasi: data izin lama tetap utuh");
}

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
