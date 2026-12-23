<?php
/**
 * Regression test: Auto Absen Privilege (Penjaga / Akun Tanpa Perangkat)
 */

require_once __DIR__ . '/../laporan_harian/utils/auto_absen_helper.php';

$passed = 0;
$failed = 0;

function assert_true($cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] $msg\n";
    } else {
        $failed++;
        echo "[FAIL] $msg\n";
    }
}

$tmpDb = sys_get_temp_dir() . '/test_auto_absen_' . uniqid() . '.db';
$db = new PDO('sqlite:' . $tmpDb);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$db->exec("CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT UNIQUE NOT NULL,
    password TEXT NOT NULL,
    role TEXT NOT NULL,
    full_name TEXT NOT NULL,
    auto_absen INTEGER DEFAULT 0
)");
$db->exec("CREATE TABLE settings (
    id INTEGER PRIMARY KEY,
    waktu_masuk TEXT,
    waktu_pulang TEXT
)");
$db->exec("CREATE TABLE holidays (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    date TEXT NOT NULL,
    description TEXT
)");
$db->exec("CREATE TABLE attendance (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    date TEXT NOT NULL,
    jam_masuk TEXT,
    jam_pulang TEXT,
    status TEXT,
    durasi TEXT,
    keterangan TEXT
)");
$db->exec("CREATE TABLE izin (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    date TEXT NOT NULL,
    jenis_izin TEXT NOT NULL,
    status TEXT DEFAULT 'pending'
)");

$db->exec("INSERT INTO settings (id, waktu_masuk, waktu_pulang) VALUES (1, '07:00:00', '13:00:00')");
$db->exec("INSERT INTO users (username, password, role, full_name, auto_absen) VALUES ('penjaga1', 'x', 'guru', 'Pak Penjaga', 1)");
$db->exec("INSERT INTO users (username, password, role, full_name, auto_absen) VALUES ('guru1', 'x', 'guru', 'Bu Guru', 0)");

// Bulan uji: bulan lampau yang pasti seluruh harinya sudah lewat (2026-01: 1-31 Jan 2026)
// Jan 2026: tgl 1 Kamis, tgl 4 Minggu, tgl 11 Minggu, tgl 18 Minggu, tgl 25 Minggu (4 hari Minggu)
// Tambah 1 hari libur nasional: 2026-01-01
$db->exec("INSERT INTO holidays (date, description) VALUES ('2026-01-01', 'Tahun Baru')");
// Tambah 1 izin approved untuk penjaga1 pada 2026-01-02 (tidak boleh ditimpa!)
$db->exec("INSERT INTO izin (user_id, date, jenis_izin, status) VALUES (1, '2026-01-02', 'izin', 'approved')");

$inserted = syncAutoAbsenForMonth($db, '2026-01', 31);

// 31 hari - 4 Minggu - 1 holiday (1 Jan) - 1 izin approved (2 Jan) = 25 hari efektif
$rowsPenjaga = $db->query("SELECT * FROM attendance WHERE user_id = 1 ORDER BY date ASC")->fetchAll();
$rowsGuru = $db->query("SELECT * FROM attendance WHERE user_id = 2")->fetchAll();

assert_true(count($rowsPenjaga) === 25, "Penjaga auto_absen=1 terisi tepat 25 hari efektif (aktual: " . count($rowsPenjaga) . ")");
assert_true(count($rowsGuru) === 0, "Guru biasa auto_absen=0 tidak ikut terisi otomatis");

// Pastikan tanggal libur & Minggu & izin tidak terisi
$dates = array_column($rowsPenjaga, 'date');
assert_true(!in_array('2026-01-01', $dates, true), "Hari libur 2026-01-01 dilewati");
assert_true(!in_array('2026-01-02', $dates, true), "Tanggal izin approved 2026-01-02 tidak ditimpa");
assert_true(!in_array('2026-01-04', $dates, true), "Hari Minggu 2026-01-04 dilewati");

// Pastikan jam_masuk dan jam_pulang ada, teracak wajar di sekitar 07:00 dan 13:00
$allTimesValid = true;
foreach ($rowsPenjaga as $r) {
    if (empty($r['jam_masuk']) || empty($r['jam_pulang']) || empty($r['durasi'])) {
        $allTimesValid = false;
        break;
    }
    if (strtotime($r['jam_masuk']) > strtotime('07:00:00') || strtotime($r['jam_masuk']) < strtotime('06:45:00')) {
        $allTimesValid = false;
        break;
    }
    if (strtotime($r['jam_pulang']) < strtotime('13:00:00') || strtotime($r['jam_pulang']) > strtotime('13:15:00')) {
        $allTimesValid = false;
        break;
    }
}
assert_true($allTimesValid, "Semua jam_masuk (06:45-07:00), jam_pulang (13:00-13:15), dan durasi terisi valid");

// Idempotensi: jalankan ulang tidak boleh menggandakan baris
$inserted2 = syncAutoAbsenForMonth($db, '2026-01', 31);
$rowsAfter = $db->query("SELECT COUNT(*) FROM attendance WHERE user_id = 1")->fetchColumn();
assert_true($inserted2 === 0 && (int)$rowsAfter === 25, "Pemanggilan ulang idempotent (tidak duplikat)");

$db = null;
@unlink($tmpDb);

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
