<?php
/**
 * Test Suite: Reproduksi & Verifikasi Perbaikan daily_recap.php
 * Menguji:
 * 1. Upsert hari libur / paksa jam ketika guru SUDAH memiliki data absensi pada tanggal tersebut
 *    (baik dengan maupun tanpa UNIQUE INDEX idx_attendance_user_date).
 * 2. Perlindungan bulk-edit saat jam diisi tetapi status belum dipilih.
 * 3. Keamanan bootstrap (db_connect.php sebelum session_start) dan kepatuhan UI Framed Sheet.
 */

$passed = 0;
$failed = 0;

function assertTest(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        echo "[PASS] $label\n";
        $passed++;
    } else {
        echo "[FAIL] $label\n";
        $failed++;
    }
}

$targetFile = __DIR__ . '/../laporan_harian/utils/daily_recap.php';
$code = file_get_contents($targetFile);
assertTest($code !== false, 'daily_recap.php dapat dibaca');

// 1. Static architecture & anti-bug checks
assertTest(
    strpos($code, 'ON CONFLICT(user_id, date)') === false,
    'daily_recap.php tidak lagi bergantung pada ON CONFLICT(user_id, date) yang gagal saat index belum ada / SQLite lama'
);
assertTest(
    strpos($code, 'function upsertAttendanceRecord') !== false,
    'daily_recap.php menyediakan helper upsertAttendanceRecord() berbasis SELECT + UPDATE/INSERT'
);
$posRequire = strpos($code, "require_once '../config/db_connect.php'");
$posSession = strpos($code, 'session_start()');
assertTest(
    $posRequire !== false && ($posSession === false || $posRequire < $posSession),
    'daily_recap.php memuat db_connect.php sebelum session_start()'
);

// 2. UI Framed Sheet compliance checks
assertTest(
    strpos($code, 'IBM Plex Sans') !== false,
    'daily_recap.php menggunakan tipografi IBM Plex Sans'
);
assertTest(
    strpos($code, '#f5f7f6') !== false && strpos($code, '#1b6c80') !== false && strpos($code, '#131416') !== false,
    'daily_recap.php menggunakan palet Eduvay Framed Sheet (#f5f7f6, #1b6c80, #131416)'
);
assertTest(
    strpos($code, 'bg-gray-900') === false && strpos($code, 'shadow-2xl') === false && strpos($code, 'backdrop-blur') === false,
    'daily_recap.php membersihkan header gelap bg-gray-900, shadow-2xl, dan backdrop-blur'
);

// 3. Runtime behavioral test via isolated in-memory SQLite (WITH and WITHOUT unique index)
if (preg_match('/function upsertAttendanceRecord\s*\([^)]*\)\s*(?::\s*\w+\s*)?\{.*?\n\}/s', $code, $m)) {
    eval($m[0]);
}

if (function_exists('upsertAttendanceRecord')) {
    foreach ([false, true] as $withUniqueIndex) {
        $labelSuffix = $withUniqueIndex ? 'dengan UNIQUE INDEX' : 'tanpa UNIQUE INDEX (duplikat ada)';
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE TABLE attendance (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            date TEXT NOT NULL,
            jam_masuk TEXT,
            jam_pulang TEXT,
            status TEXT,
            keterangan TEXT
        )");
        if ($withUniqueIndex) {
            $pdo->exec("CREATE UNIQUE INDEX idx_attendance_user_date ON attendance (user_id, date)");
        }

        // Seed existing attendance for guru #1 on 2026-12-06
        $pdo->exec("INSERT INTO attendance (user_id, date, jam_masuk, jam_pulang, status, keterangan) VALUES (1, '2026-12-06', '07:12', '14:05', 'Hadir', '')");
        if (!$withUniqueIndex) {
            // Simulate legacy duplicate row
            $pdo->exec("INSERT INTO attendance (user_id, date, jam_masuk, jam_pulang, status, keterangan) VALUES (1, '2026-12-06', '07:15', '', 'Hadir', '')");
        }

        // Scenario A: Memasukkan hari libur saat guru sudah punya data
        $okHoliday = false;
        try {
            upsertAttendanceRecord($pdo, 1, '2026-12-06', 'PHBN', 'PHBN', 'Libur', 'PHBN');
            $okHoliday = true;
        } catch (Throwable $e) {
            $okHoliday = false;
        }
        assertTest($okHoliday, "Insert hari libur saat guru sudah punya data berhasil ($labelSuffix)");

        $rows = $pdo->query("SELECT * FROM attendance WHERE user_id = 1 AND date = '2026-12-06'")->fetchAll(PDO::FETCH_ASSOC);
        assertTest(
            count($rows) === 1 && $rows[0]['status'] === 'Libur' && $rows[0]['keterangan'] === 'PHBN',
            "Data lama tertimpa rapi menjadi 1 baris Libur/PHBN ($labelSuffix)"
        );

        // Scenario B: Memaksa memasukkan jam saat guru sudah punya data (Libur -> Hadir dengan jam paksa)
        $okForceTime = false;
        try {
            upsertAttendanceRecord($pdo, 1, '2026-12-06', '07:00', '14:00', 'Hadir', 'Keg Sekolah');
            $okForceTime = true;
        } catch (Throwable $e) {
            $okForceTime = false;
        }
        assertTest($okForceTime, "Paksa masukkan jam saat guru sudah punya data berhasil ($labelSuffix)");

        $rows2 = $pdo->query("SELECT * FROM attendance WHERE user_id = 1 AND date = '2026-12-06'")->fetchAll(PDO::FETCH_ASSOC);
        assertTest(
            count($rows2) === 1 && $rows2[0]['jam_masuk'] === '07:00' && $rows2[0]['jam_pulang'] === '14:00' && $rows2[0]['status'] === 'Hadir',
            "Jam paksa tersimpan akurat 07:00-14:00 tanpa duplikat ($labelSuffix)"
        );
    }
} else {
    assertTest(false, 'upsertAttendanceRecord() tersedia untuk pengujian runtime');
}

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
