<?php
/**
 * Test case for verifying Sunday auto-fill and holiday counting in Rekap Absensi
 */

require_once __DIR__ . '/../laporan_harian/config/db_connect.php';

// Simulate month: 2026-11 (November 2026, 30 days)
// Sundays in Nov 2026: 1, 8, 15, 22, 29 (5 Sundays)
$month_filter = '2026-11';
$jumlah_hari = 30;
$year = '2026';
$month_num_filter = '11';

// Mock 2 teachers:
// Teacher 1: completely empty attendance (should have 5 Sundays auto-filled, 5 libur, 25 tidak_absen)
// Teacher 2: has 1 manual holiday on 2026-11-01 (Sunday) with status 'Libur' + 1 working day on 2026-11-02
$guru_users = [
    'guru_kosong' => [
        'username' => 'guru_kosong',
        'full_name' => 'Guru Kosong',
        'nip' => '11111'
    ],
    'guru_aktif' => [
        'username' => 'guru_aktif',
        'full_name' => 'Guru Aktif',
        'nip' => '22222'
    ]
];

$records = [
    // Guru Aktif manually had 2026-11-01 entered as 'Libur'
    [
        'username' => 'guru_aktif',
        'full_name' => 'Guru Aktif',
        'nip' => '22222',
        'date' => '2026-11-01',
        'jam_masuk' => 'Ming',
        'jam_pulang' => 'Ming',
        'status' => 'Libur',
        'durasi' => null,
        'lokasi_lat' => null,
        'lokasi_lng' => null,
        'jarak' => null,
        'keterangan' => 'Ming',
        'foto_masuk' => null,
        'foto_pulang' => null,
        'type' => 'absen'
    ],
    // Guru Aktif worked on Monday 2026-11-02 on time
    [
        'username' => 'guru_aktif',
        'full_name' => 'Guru Aktif',
        'nip' => '22222',
        'date' => '2026-11-02',
        'jam_masuk' => '06:55:00',
        'jam_pulang' => '14:00:00',
        'status' => 'Hadir',
        'durasi' => '07:05:00',
        'lokasi_lat' => null,
        'lokasi_lng' => null,
        'jarak' => null,
        'keterangan' => '',
        'foto_masuk' => null,
        'foto_pulang' => null,
        'type' => 'absen'
    ]
];

$holidays = [
    '2026-11-10' => 'Hari Pahlawan' // Tuesday 10 Nov 2026 is a holiday
];

// --- LOGIC UNDER TEST (Identical to updated rekap_absensi.php) ---
$daily_summary = [];
foreach ($guru_users as $user) {
    $daily_summary[$user['username']] = [
        'name' => $user['full_name'] ?? $user['username'],
        'nip' => $user['nip'] ?? '-',
        'days' => array_fill(1, 31, ['jam_masuk' => 'ABSEN', 'jam_pulang' => 'ABSEN'])
    ];
}

foreach ($records as $r) {
    $u = $r['username'];
    $d = (int) date('d', strtotime($r['date']));
    if (isset($daily_summary[$u])) {
        if ($r['type'] === 'absen') {
            $daily_summary[$u]['days'][$d] = ['jam_masuk' => $r['jam_masuk'], 'jam_pulang' => $r['jam_pulang']];
        } else {
            $daily_summary[$u]['days'][$d] = ['jam_masuk' => 'izin', 'jam_pulang' => 'izin'];
        }
    }
}

// Track explicit records per user per date to avoid double-counting holidays/Sundays
$user_recorded_dates = [];
foreach ($records as $r) {
    $user_recorded_dates[$r['username']][$r['date']] = true;
}

// Apply Automatic Sundays & Holidays
$jumlah_hari_int = intval($jumlah_hari);
for ($i = 1; $i <= $jumlah_hari_int; $i++) {
    $d_str = sprintf('%04d-%02d-%02d', $year, $month_num_filter, $i);
    $is_sunday = (date('N', strtotime($d_str)) == 7);
    $holiday_label = $holidays[$d_str] ?? ($is_sunday ? 'Ming' : null);

    if ($holiday_label !== null) {
        foreach ($daily_summary as &$u) {
            if ($u['days'][$i]['jam_masuk'] === 'ABSEN') {
                $u['days'][$i] = ['jam_masuk' => $holiday_label, 'jam_pulang' => $holiday_label];
            }
        }
        unset($u);
    }
}

$summary = [];
$on_time_threshold = strtotime('07:00:00');
foreach ($guru_users as $user) {
    $summary[$user['username']] = [
        'name' => $user['full_name'] ?? $user['username'],
        'nip' => $user['nip'] ?? '-',
        'tepat_waktu' => 0,
        'terlambat' => 0,
        'izin' => 0,
        'libur' => 0
    ];
}

foreach ($records as $rec) {
    $u = $rec['username'];
    if (isset($summary[$u])) {
        if ($rec['type'] === 'absen') {
            $is_libur = false;
            if (isset($rec['status'])) {
                $status_upper = strtoupper($rec['status']);
                if (in_array($status_upper, ['LIBUR', 'PHBN', 'PHBS', 'PHPN', 'PHPS', 'MING']) || strpos($status_upper, 'LIBUR') !== false) {
                    $is_libur = true;
                }
            }
            if (isset($rec['keterangan'])) {
                $ket_upper = strtoupper($rec['keterangan']);
                if (in_array($ket_upper, ['LIBUR', 'PHBN', 'PHBS', 'PHPN', 'PHPS', 'MING']) 
                    || strpos($ket_upper, 'PHBN') !== false 
                    || strpos($ket_upper, 'PHBS') !== false 
                    || strpos($ket_upper, 'PHPN') !== false 
                    || strpos($ket_upper, 'PHPS') !== false 
                    || strpos($ket_upper, 'MING') !== false 
                    || strpos($ket_upper, 'LIBUR') !== false) {
                    $is_libur = true;
                }
            }

            if ($is_libur) {
                $summary[$u]['libur']++;
                continue;
            }

            $is_izin = false;
            if (isset($rec['status']) && strtoupper($rec['status']) === 'IZIN') {
                $is_izin = true;
            }
            if ($is_izin) {
                $summary[$u]['izin']++;
                continue;
            }

            if (!empty($rec['jam_masuk'])) {
                if (strtotime($rec['jam_masuk']) <= $on_time_threshold)
                    $summary[$u]['tepat_waktu']++;
                else
                    $summary[$u]['terlambat']++;
            } else {
                $summary[$u]['terlambat']++;
            }
        } elseif ($rec['type'] === 'izin') {
            $summary[$u]['izin']++;
        }
    }
}

// Add automatic Sundays & virtual holidays to stats for any user having no explicit attendance record on those dates
for ($i = 1; $i <= $jumlah_hari_int; $i++) {
    $d_str = sprintf('%04d-%02d-%02d', $year, $month_num_filter, $i);
    $is_sunday = (date('N', strtotime($d_str)) == 7);
    $is_holiday_or_sunday = $is_sunday || isset($holidays[$d_str]);

    if ($is_holiday_or_sunday) {
        foreach ($guru_users as $username => $user) {
            if (!isset($user_recorded_dates[$username][$d_str])) {
                $summary[$username]['libur']++;
            }
        }
    }
}

echo "=== POST-FIX VERIFICATION TEST ===\n";

// Test 1: Guru Kosong (No records)
// Total 5 Sundays + 1 Hari Pahlawan = 6 holidays
$kosong_libur = $summary['guru_kosong']['libur'];
$kosong_tidak_absen = $jumlah_hari_int - $summary['guru_kosong']['tepat_waktu'] - $summary['guru_kosong']['terlambat'] - $summary['guru_kosong']['izin'] - $summary['guru_kosong']['libur'];
$kosong_day_1 = $daily_summary['guru_kosong']['days'][1]['jam_masuk'];
$kosong_day_10 = $daily_summary['guru_kosong']['days'][10]['jam_masuk'];

echo "Guru Kosong:\n";
echo "  Day 1 (Sunday): $kosong_day_1\n";
echo "  Day 10 (Hari Pahlawan): $kosong_day_10\n";
echo "  Libur count: $kosong_libur (expected 6)\n";
echo "  Tidak Absen count: $kosong_tidak_absen (expected 24)\n";

if ($kosong_day_1 !== 'Ming' || $kosong_day_10 !== 'Hari Pahlawan' || $kosong_libur !== 6 || $kosong_tidak_absen !== 24) {
    echo "FAILED: Test 1 Guru Kosong did not match!\n";
    exit(1);
}

// Test 2: Guru Aktif
// Has 1 manual record on 1 Nov (Sunday), 1 on-time on 2 Nov, 4 auto-Sundays, 1 Hari Pahlawan = Total Libur: 1 manual + 4 auto + 1 Pahlawan = 6 libur.
// Tepat waktu: 1.
// Tidak Absen: 30 - 1 - 0 - 0 - 6 = 23.
$aktif_libur = $summary['guru_aktif']['libur'];
$aktif_tepat = $summary['guru_aktif']['tepat_waktu'];
$aktif_tidak_absen = $jumlah_hari_int - $aktif_tepat - $summary['guru_aktif']['terlambat'] - $summary['guru_aktif']['izin'] - $aktif_libur;
$aktif_day_1 = $daily_summary['guru_aktif']['days'][1]['jam_masuk'];
$aktif_day_2 = $daily_summary['guru_aktif']['days'][2]['jam_masuk'];

echo "\nGuru Aktif:\n";
echo "  Day 1 (Manual Libur): $aktif_day_1\n";
echo "  Day 2 (Hadir on time): $aktif_day_2\n";
echo "  Tepat Waktu count: $aktif_tepat (expected 1)\n";
echo "  Libur count: $aktif_libur (expected 6, no double counting)\n";
echo "  Tidak Absen count: $aktif_tidak_absen (expected 23)\n";

if ($aktif_day_1 !== 'Ming' || $aktif_day_2 !== '06:55:00' || $aktif_tepat !== 1 || $aktif_libur !== 6 || $aktif_tidak_absen !== 23) {
    echo "FAILED: Test 2 Guru Aktif did not match!\n";
    exit(1);
}

echo "\n>>> ALL ASSERTIONS PASSED! STATUS: GREEN (100% PASS)\n";
exit(0);
