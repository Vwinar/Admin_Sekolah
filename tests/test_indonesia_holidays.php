<?php
/**
 * Regression test: Sinkronisasi Kalender Libur Nasional Indonesia & Cuti Bersama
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

$tmpDb = sys_get_temp_dir() . '/test_holidays_' . uniqid() . '.db';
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
$db->exec("CREATE TABLE settings (id INTEGER PRIMARY KEY, waktu_masuk TEXT, waktu_pulang TEXT)");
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

// Simulasi: sebelum libur disinkron, auto_absen sempat mengisi 2025-12-25 dan 2025-12-26
$db->exec("INSERT INTO attendance (user_id, date, jam_masuk, jam_pulang, status, durasi, keterangan) VALUES (1, '2025-12-25', '06:55:00', '13:05:00', 'Hadir', '06:10', 'Hadir Otomatis (Privilege)')");
$db->exec("INSERT INTO attendance (user_id, date, jam_masuk, jam_pulang, status, durasi, keterangan) VALUES (1, '2025-12-26', '06:58:00', '13:02:00', 'Hadir', '06:04', 'Hadir Otomatis (Privilege)')");

// 1. Sinkronkan hanya Tanggal Merah Nasional 2025 (tanpa cuti bersama)
$resNoCuti = syncIndonesiaHolidays($db, 2025, false);
$h25 = $db->query("SELECT description FROM holidays WHERE date = '2025-12-25'")->fetchColumn();
$h26 = $db->query("SELECT description FROM holidays WHERE date = '2025-12-26'")->fetchColumn();
assert_true(!empty($h25), "2025-12-25 (Natal) masuk saat sinkron tanpa cuti bersama");
assert_true($h26 === false, "2025-12-26 (Cuti Bersama Natal) tidak masuk jika includeCutiBersama=false");

// Record auto_absen pada 2025-12-25 harus otomatis dibersihkan
$att25 = $db->query("SELECT COUNT(*) FROM attendance WHERE user_id = 1 AND date = '2025-12-25'")->fetchColumn();
$att26 = $db->query("SELECT COUNT(*) FROM attendance WHERE user_id = 1 AND date = '2025-12-26'")->fetchColumn();
assert_true((int)$att25 === 0, "Record auto_absen pada 2025-12-25 dibersihkan otomatis");
assert_true((int)$att26 === 1, "Record 2025-12-26 tetap ada sebelum cuti bersama disinkron");

// 2. Sinkronkan 2025 DENGAN cuti bersama
$resWithCuti = syncIndonesiaHolidays($db, 2025, true);
$h26After = $db->query("SELECT description FROM holidays WHERE date = '2025-12-26'")->fetchColumn();
$att26After = $db->query("SELECT COUNT(*) FROM attendance WHERE user_id = 1 AND date = '2025-12-26'")->fetchColumn();
assert_true(!empty($h26After), "2025-12-26 masuk saat includeCutiBersama=true");
assert_true((int)$att26After === 0, "Record auto_absen pada 2025-12-26 dibersihkan setelah cuti bersama disinkron");

// 3. Sinkronkan 2026 & cek 2026-12-25 serta 2026-12-24 (Cuti Bersama Natal 2026)
syncIndonesiaHolidays($db, 2026, true);
$h2026Natal = $db->query("SELECT description FROM holidays WHERE date = '2026-12-25'")->fetchColumn();
$h2026Cuti = $db->query("SELECT description FROM holidays WHERE date = '2026-12-24'")->fetchColumn();
assert_true(!empty($h2026Natal) && !empty($h2026Cuti), "Natal 2026-12-25 & Cuti Bersama 2026-12-24 tersinkron");

// 4. Tambah & hapus libur kustom
$added = addCustomHoliday($db, '2026-07-15', 'Libur Sekolah');
$chkCustom = $db->query("SELECT description FROM holidays WHERE date = '2026-07-15'")->fetchColumn();
assert_true($added && $chkCustom === 'Libur Sekolah', "Tambah libur kustom berhasil");

$deleted = deleteHoliday($db, '2026-07-15');
$chkDel = $db->query("SELECT description FROM holidays WHERE date = '2026-07-15'")->fetchColumn();
assert_true($deleted && $chkDel === false, "Hapus libur berhasil");

$db = null;
@unlink($tmpDb);

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
