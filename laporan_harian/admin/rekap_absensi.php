<?php
require_once '../config/db_connect.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Prevent caching
header("Cache-Control: no-cache, no-store, must-revalidate"); // HTTP 1.1.
header("Pragma: no-cache"); // HTTP 1.0.
header("Expires: 0"); // Proxies.

// Ensure tanggal_cetak table and optional Korwil columns exist safely (idempotent)
function ensureTanggalCetakColumns(PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS tanggal_cetak (id INTEGER PRIMARY KEY CHECK (id = 1), tanggal TEXT)");
    $db->exec("INSERT OR IGNORE INTO tanggal_cetak (id, tanggal) VALUES (1, '')");
    $cols = [];
    foreach ($db->query("PRAGMA table_info(tanggal_cetak)")->fetchAll(PDO::FETCH_ASSOC) as $col) {
        $cols[$col['name']] = true;
    }
    foreach (['korwil_jabatan', 'korwil_nama', 'korwil_pangkat', 'korwil_nip'] as $colName) {
        if (!isset($cols[$colName])) {
            $db->exec("ALTER TABLE tanggal_cetak ADD COLUMN $colName TEXT DEFAULT ''");
        }
    }
}

// Handle POST for Indonesia Holiday Sync & Custom Holiday CRUD (must be before redirect)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['sync_indonesia_holidays', 'add_holiday', 'delete_holiday'], true)) {
    header('Content-Type: application/json');
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit();
    }
    require_once __DIR__ . '/../utils/auto_absen_helper.php';
    $action = $_POST['action'];

    if ($action === 'sync_indonesia_holidays') {
        $syncYear = intval($_POST['year'] ?? date('Y'));
        $includeCuti = !empty($_POST['include_cuti']);
        $res = syncIndonesiaHolidays($db, $syncYear, $includeCuti);
        echo json_encode(['success' => true, 'result' => $res]);
        exit();
    }

    if ($action === 'add_holiday') {
        $hDate = trim($_POST['date'] ?? '');
        $hDesc = trim($_POST['description'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hDate) || $hDesc === '') {
            echo json_encode(['success' => false, 'error' => 'Tanggal dan keterangan wajib diisi.']);
            exit();
        }
        $ok = addCustomHoliday($db, $hDate, $hDesc);
        echo json_encode(['success' => (bool)$ok]);
        exit();
    }

    if ($action === 'delete_holiday') {
        $hDate = trim($_POST['date'] ?? '');
        $ok = deleteHoliday($db, $hDate);
        echo json_encode(['success' => (bool)$ok]);
        exit();
    }
}

// Handle POST to save tanggal_cetak & optional Korwil signature (must be before redirect)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_tanggal_cetak') {
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit();
    }

    ensureTanggalCetakColumns($db);

    $tanggal = trim($_POST['tanggal'] ?? '');
    $korwil_jabatan = trim($_POST['korwil_jabatan'] ?? '');
    $korwil_nama = trim($_POST['korwil_nama'] ?? '');
    $korwil_pangkat = trim($_POST['korwil_pangkat'] ?? '');
    $korwil_nip = trim($_POST['korwil_nip'] ?? '');

    $stmt = $db->prepare("
        UPDATE tanggal_cetak
        SET tanggal = :tanggal,
            korwil_jabatan = :korwil_jabatan,
            korwil_nama = :korwil_nama,
            korwil_pangkat = :korwil_pangkat,
            korwil_nip = :korwil_nip
        WHERE id = 1
    ");
    $stmt->bindValue(':tanggal', $tanggal, PDO::PARAM_STR);
    $stmt->bindValue(':korwil_jabatan', $korwil_jabatan, PDO::PARAM_STR);
    $stmt->bindValue(':korwil_nama', $korwil_nama, PDO::PARAM_STR);
    $stmt->bindValue(':korwil_pangkat', $korwil_pangkat, PDO::PARAM_STR);
    $stmt->bindValue(':korwil_nip', $korwil_nip, PDO::PARAM_STR);
    if ($stmt->execute()) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Failed to update tanggal_cetak']);
    }
    exit();
}

// Handle Delete Request (must be before redirect)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_record') {
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit();
    }

    $date = $_POST['date'] ?? '';
    $username = $_POST['username'] ?? '';
    $type = $_POST['type'] ?? '';

    if ($date && $username && $type) {
        // Get user id
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            $user_db_id = $user['id'];

            // First, get the photo filenames to delete them from uploads folder
            if ($type === 'absen') {
                $fetch_stmt = $db->prepare("SELECT foto_masuk, foto_pulang FROM attendance WHERE user_id = ? AND date = ?");
                $fetch_stmt->execute([$user_db_id, $date]);
                $photo_data = $fetch_stmt->fetch(PDO::FETCH_ASSOC);

                // Delete photo files if they exist
                if ($photo_data) {
                    if (!empty($photo_data['foto_masuk'])) {
                        $path = $photo_data['foto_masuk'];
                        // Try standard path
                        $target = (strpos($path, '../') === 0) ? $path : '../' . $path;
                        if (file_exists($target)) {
                            unlink($target);
                        } else {
                            // Try legacy path (utils/uploads) if standard fails
                            $legacy = '../utils/' . $path;
                            if (file_exists($legacy)) {
                                unlink($legacy);
                            }
                        }
                    }
                    if (!empty($photo_data['foto_pulang'])) {
                        $path = $photo_data['foto_pulang'];
                        // Try standard path
                        $target = (strpos($path, '../') === 0) ? $path : '../' . $path;
                        if (file_exists($target)) {
                            unlink($target);
                        } else {
                            // Try legacy path (utils/uploads) if standard fails
                            $legacy = '../utils/' . $path;
                            if (file_exists($legacy)) {
                                unlink($legacy);
                            }
                        }
                    }
                }

                // Delete database record
                $del = $db->prepare("DELETE FROM attendance WHERE user_id = ? AND date = ?");
                $del->execute([$user_db_id, $date]);

            } elseif ($type === 'izin') {
                $fetch_stmt = $db->prepare("SELECT foto FROM izin WHERE user_id = ? AND date = ?");
                $fetch_stmt->execute([$user_db_id, $date]);
                $photo_data = $fetch_stmt->fetch(PDO::FETCH_ASSOC);

                // Delete photo file if it exists
                if ($photo_data && !empty($photo_data['foto'])) {
                    $path = $photo_data['foto'];
                    // Try standard path
                    $target = (strpos($path, '../') === 0) ? $path : '../' . $path;
                    if (file_exists($target)) {
                        unlink($target);
                    } else {
                        // Try legacy path (utils/uploads) if standard fails
                        $legacy = '../utils/' . $path;
                        if (file_exists($legacy)) {
                            unlink($legacy);
                        }
                    }
                }

                // Delete database record
                $del = $db->prepare("DELETE FROM izin WHERE user_id = ? AND date = ?");
                $del->execute([$user_db_id, $date]);
            }

            // Return success JSON
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
            exit();
        }
    }
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid data']);
    exit();
}

// Check admin role for page access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . login_url());
    exit();
}

$user_id = $_SESSION['user_id'];
$fullname = $_SESSION['full_name'] ?? $_SESSION['username'];

// Fetch admin NIP from database
$admin_nip = '';
$stmt_nip = $db->prepare('SELECT nip FROM users WHERE id = :user_id');
$stmt_nip->bindValue(':user_id', $user_id, PDO::PARAM_INT);
$stmt_nip->execute();
$result_nip = $stmt_nip->fetch(PDO::FETCH_ASSOC);
if ($result_nip) {
    $admin_nip = $result_nip['nip'] ?? '';
}

// Fetch settings for school name
$settings_stmt = $db->query("SELECT * FROM settings LIMIT 1");
$settings = $settings_stmt->fetch(PDO::FETCH_ASSOC) ?: [];
$school_name = resolve_tenant_school_name($db, $settings, 'Nama Sekolah Tidak Ditemukan');
$school_city = trim((string)($settings['school_city'] ?? ''));

$indonesian_months = [
    '01' => 'Januari',
    '02' => 'Februari',
    '03' => 'Maret',
    '04' => 'April',
    '05' => 'Mei',
    '06' => 'Juni',
    '07' => 'Juli',
    '08' => 'Agustus',
    '09' => 'September',
    '10' => 'Oktober',
    '11' => 'November',
    '12' => 'Desember',
];

// Ensure tables exist
try {
    $db->query("SELECT 1 FROM holidays LIMIT 1");
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'no such table') !== false) {
        $db->exec("CREATE TABLE holidays (id INTEGER PRIMARY KEY AUTOINCREMENT, date TEXT NOT NULL UNIQUE, description TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
    }
}
ensureTanggalCetakColumns($db);

// Get current print date & optional Korwil signature
$stmt = $db->query("SELECT tanggal, korwil_jabatan, korwil_nama, korwil_pangkat, korwil_nip FROM tanggal_cetak WHERE id = 1");
$row = $stmt->fetch(PDO::FETCH_ASSOC);
$current_tanggal_cetak = $row['tanggal'] ?? '';
$korwil_jabatan = trim($row['korwil_jabatan'] ?? '');
$korwil_nama    = trim($row['korwil_nama'] ?? '');
$korwil_pangkat = trim($row['korwil_pangkat'] ?? '');
$korwil_nip     = trim($row['korwil_nip'] ?? '');
$has_korwil     = ($korwil_jabatan !== '' || $korwil_nama !== '' || $korwil_pangkat !== '' || $korwil_nip !== '');

$korwil_signature_html = '';
if ($has_korwil) {
    $korwil_signature_html .= '<div class="ml-8 text-left text-[11px]">';
    $korwil_signature_html .= '<p class="mb-1">Mengetahui,</p>';
    $korwil_signature_html .= '<p class="mb-12">' . ($korwil_jabatan !== '' ? htmlspecialchars($korwil_jabatan) : '&nbsp;') . '</p>';
    if ($korwil_nama !== '') {
        $korwil_signature_html .= '<p class="font-bold underline">' . htmlspecialchars($korwil_nama) . '</p>';
    } else {
        $korwil_signature_html .= '<p class="mb-0">&nbsp;</p>';
    }
    if ($korwil_pangkat !== '') {
        $korwil_signature_html .= '<p class="mt-0">' . htmlspecialchars($korwil_pangkat) . '</p>';
    }
    if ($korwil_nip !== '') {
        $korwil_signature_html .= '<p class="mt-0">NIP. ' . htmlspecialchars($korwil_nip) . '</p>';
    }
    $korwil_signature_html .= '</div>';
}

$formatted_tanggal_cetak = '';
if (!empty($current_tanggal_cetak)) {
    $ts = strtotime($current_tanggal_cetak);
    $day = date('j', $ts);
    $month_num = date('m', $ts);
    $year = date('Y', $ts);
    $month_name = $indonesian_months[$month_num] ?? $month_num;
    $formatted_tanggal_cetak = $day . ' ' . $month_name . ' ' . $year;
} else {
    $ts = time();
    $day = date('j', $ts);
    $month_num = date('m', $ts);
    $year = date('Y', $ts);
    $month_name = $indonesian_months[$month_num] ?? $month_num;
    $formatted_tanggal_cetak = $day . ' ' . $month_name . ' ' . $year;
}

// Filters
$month_filter = $_GET['month'] ?? date('Y-m');
$prev_month = $_GET['prev_month'] ?? $month_filter;
$days_in_month = (int) date('t', strtotime($month_filter . '-01'));
if ($prev_month !== $month_filter) {
    $jumlah_hari = $days_in_month;
} else {
    $jumlah_hari = min($days_in_month, max(1, intval($_GET['jumlah_hari'] ?? $days_in_month)));
}

$year = date('Y', strtotime($month_filter));
$month_num_filter = date('m', strtotime($month_filter));
$month_name = $indonesian_months[$month_num_filter] ?? $month_num_filter;
$formatted_month_year = $month_name . ' ' . $year;

// Lazy auto-fill untuk akun guru dengan privilege auto_absen = 1
require_once __DIR__ . '/../utils/auto_absen_helper.php';
syncAutoAbsenForMonth($db, $month_filter, $jumlah_hari);

// Fetch Holidays (Bulan & Tahun)
$holidays = [];
$stmt = $db->prepare("SELECT date, description FROM holidays WHERE strftime('%Y-%m', date) = ?");
$stmt->execute([$month_filter]);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $holidays[$row['date']] = $row['description'];
}

$year_holidays = [];
$stmtYearH = $db->prepare("SELECT date, description FROM holidays WHERE strftime('%Y', date) = ? ORDER BY date ASC");
$stmtYearH->execute([(string)$year]);
$year_holidays = $stmtYearH->fetchAll(PDO::FETCH_ASSOC);

// Fetch Gurus ordered identically to manage_guru_absensi.php (DUK sort_order ASC, unset last by id ASC)
$guru_users = [];
$stmt = $db->query("SELECT id, username, full_name, nip, COALESCE(sort_order, 0) AS sort_order FROM users WHERE role = 'guru' ORDER BY CASE WHEN COALESCE(sort_order, 0) > 0 THEN 0 ELSE 1 END ASC, COALESCE(sort_order, 0) ASC, id ASC");
$guru_rank = [];
$rank_idx = 0;
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $guru_users[$row['username']] = $row;
    $guru_rank[$row['username']] = $rank_idx++;
}
$sortByDuk = function ($a, $b) use ($guru_rank) {
    $ra = $guru_rank[$a] ?? PHP_INT_MAX;
    $rb = $guru_rank[$b] ?? PHP_INT_MAX;
    return $ra <=> $rb;
};

// Fetch Attendance
$records = [];
// Absen records
$stmt = $db->prepare("
    SELECT u.username, u.full_name, u.nip, a.date, a.jam_masuk, a.jam_pulang, a.status, a.durasi, 
           a.lokasi_lat, a.lokasi_lng, a.jarak, a.keterangan, a.foto_masuk, a.foto_pulang, 'absen' AS type
    FROM users u
    JOIN attendance a ON u.id = a.user_id 
    WHERE u.role = 'guru' AND strftime('%Y-%m', a.date) = ?
");
$stmt->execute([$month_filter]);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $row['full_name'] = !empty($row['full_name']) ? $row['full_name'] : $row['username'];
    $row['nip'] = $row['nip'] ?? '-';
    $records[] = $row;
}
// Izin & Dinas Luar records
$stmt = $db->prepare("
    SELECT u.username, u.full_name, u.nip, i.date, NULL AS jam_masuk, NULL AS jam_pulang,
           CASE WHEN i.jenis_izin = 'dinas_luar' THEN 'DL' ELSE 'Izin' END AS status,
           i.jenis_izin AS jenis_izin,
           NULL AS durasi, i.lokasi_lat, i.lokasi_lng, i.jarak,
           i.keterangan, i.foto AS foto_masuk, 'izin' AS type
    FROM users u
    JOIN izin i ON u.id = i.user_id 
    WHERE u.role = 'guru' AND strftime('%Y-%m', i.date) = ? AND i.status = 'approved'
");
$stmt->execute([$month_filter]);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $row['full_name'] = !empty($row['full_name']) ? $row['full_name'] : $row['username'];
    $row['nip'] = $row['nip'] ?? '-';
    $records[] = $row;
}

// Sort records: Date ASC, then Username ASC
usort($records, function ($a, $b) {
    if ($a['date'] === $b['date']) {
        return strnatcasecmp($a['username'], $b['username']);
    }
    return strtotime($a['date']) - strtotime($b['date']);
});

// Flatten for Daily Summary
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
            $status_up = strtoupper($r['status'] ?? '');
            if (empty($r['jam_masuk']) && in_array($status_up, ['DL', 'DINAS LUAR', 'DINAS_LUAR'], true)) {
                $daily_summary[$u]['days'][$d] = ['jam_masuk' => 'dl', 'jam_pulang' => 'dl'];
            } elseif (empty($r['jam_masuk']) && $status_up === 'IZIN') {
                $daily_summary[$u]['days'][$d] = ['jam_masuk' => 'izin', 'jam_pulang' => 'izin'];
            } else {
                $daily_summary[$u]['days'][$d] = ['jam_masuk' => $r['jam_masuk'], 'jam_pulang' => $r['jam_pulang']];
            }
        } else {
            $code = (($r['jenis_izin'] ?? '') === 'dinas_luar' || strtoupper($r['status'] ?? '') === 'DL') ? 'dl' : 'izin';
            $daily_summary[$u]['days'][$d] = ['jam_masuk' => $code, 'jam_pulang' => $code];
        }
    }
}

// Track explicit records per user per date to avoid double-counting holidays/Sundays
$user_recorded_dates = [];
foreach ($records as $r) {
    $user_recorded_dates[$r['username']][$r['date']] = true;
}

// Apply Automatic Sundays & Holidays
$jumlah_hari_int = min($days_in_month, max(1, intval($jumlah_hari)));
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
uksort($daily_summary, $sortByDuk);

// Stats
$summary = [];
$waktuMasukSetting = $db->query("SELECT waktu_masuk FROM settings WHERE id = 1")->fetchColumn() ?: '07:00:00';
if (strlen($waktuMasukSetting) === 5) {
    $waktuMasukSetting .= ':00';
}
$on_time_threshold = strtotime($waktuMasukSetting);
foreach ($guru_users as $user) {
    $summary[$user['username']] = [
        'name' => $user['full_name'] ?? $user['username'],
        'nip' => $user['nip'] ?? '-',
        'tepat_waktu' => 0,
        'terlambat' => 0,
        'izin' => 0,
        'dl' => 0,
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

            // Check for Izin / DL inside attendance table
            $status_upper_chk = strtoupper($rec['status'] ?? '');
            if ($status_upper_chk === 'IZIN') {
                $summary[$u]['izin']++;
                continue;
            }
            if (in_array($status_upper_chk, ['DL', 'DINAS LUAR', 'DINAS_LUAR'], true)) {
                $summary[$u]['dl']++;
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
            if (($rec['jenis_izin'] ?? '') === 'dinas_luar' || strtoupper($rec['status'] ?? '') === 'DL') {
                $summary[$u]['dl']++;
            } else {
                $summary[$u]['izin']++;
            }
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
uksort($summary, $sortByDuk);

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <title>Rekap Absensi - <?= htmlspecialchars($school_name) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: {
                            50: '#e6f1f4',
                            100: '#cce3e9',
                            200: '#99c7d3',
                            300: '#66abbd',
                            400: '#3d8ea3',
                            500: '#1b6c80',
                            600: '#1b6c80',
                            700: '#145363',
                            800: '#131416',
                            900: '#131416',
                            950: '#0a0b0c',
                        },
                        slate: {
                            50: '#f5f7f6',
                            100: '#eff1f2',
                            200: '#e4e7e9',
                            300: '#cdced1',
                            400: '#676b6e',
                            500: '#595d60',
                            600: '#45494c',
                            700: '#2d3033',
                            800: '#131416',
                            900: '#131416',
                        }
                    },
                    boxShadow: {
                        'premium': 'none',
                        'premium-hover': 'none',
                        'glass': 'none',
                    }
                }
            }
        }
    </script>
    <style>
        :root {
            --font-sans: 'IBM Plex Sans', system-ui, -apple-system, sans-serif;
            --font-display: 'IBM Plex Sans', system-ui, -apple-system, sans-serif;
        }

        body {
            font-family: var(--font-sans);
            background-color: #f5f7f6;
            color: #131416;
        }

        .font-display {
            font-family: var(--font-display);
        }

        /* Flat surface card */
        .glass-card {
            background: #ffffff;
            border: 1px solid #e4e7e9;
        }

        /* Custom Scrollbar for horizontal scrolling matrix table */
        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }
        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        .custom-scrollbar::-webkit-scrollbar {
            height: 8px;
            width: 8px;
        }
        .custom-scrollbar::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 9999px;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 9999px;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        /* Tab Transition */
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
            animation: tabFadeIn 0.35s cubic-bezier(0.4, 0, 0.2, 1);
        }

        @keyframes tabFadeIn {
            from {
                opacity: 0;
                transform: translateY(8px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Screen Sticky Columns configuration for desktop view */
        @media (min-width: 768px) {
            .sticky-c1 {
                position: sticky;
                left: 0;
                z-index: 10;
                background-color: #ffffff !important;
                width: 40px !important;
                min-width: 40px !important;
                max-width: 40px !important;
            }
            .sticky-c2 {
                position: sticky;
                left: 40px;
                z-index: 10;
                background-color: #ffffff !important;
                width: 140px !important;
                min-width: 140px !important;
                max-width: 140px !important;
                box-shadow: 4px 0 6px -4px rgba(0, 0, 0, 0.08);
            }
            .sticky-c3 {
                position: sticky;
                left: 180px;
                z-index: 10;
                background-color: #ffffff !important;
                width: 50px !important;
                min-width: 50px !important;
                max-width: 50px !important;
                box-shadow: 4px 0 6px -4px rgba(0, 0, 0, 0.12);
            }

            /* Hover background compatibility */
            tr:hover .sticky-c1,
            tr:hover .sticky-c2,
            tr:hover .sticky-c3 {
                background-color: #f1f5f9 !important;
            }

            th.sticky-c1,
            th.sticky-c2,
            th.sticky-c3 {
                z-index: 20;
                background-color: #f8fafc !important;
            }
        }

        /* Print Override */
        @media print {
            @page {
                size: A4 landscape;
                margin: 5mm;
            }

            .no-print {
                display: none !important;
            }

            body {
                background: white !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color: black !important;
                padding: 0 !important;
                margin: 0 !important;
            }

            /* Make sure only the active tab prints */
            .tab-content {
                display: none !important;
            }
            .tab-content.active {
                display: block !important;
            }

            body, #app-layout, main, .print-container, .overflow-x-auto, .matrix-container {
                overflow: visible !important;
                height: auto !important;
                min-height: 0 !important;
                max-height: none !important;
            }

            #app-layout {
                display: block !important;
            }

            .print-container {
                width: 100% !important;
                max-width: 100% !important;
                border: none !important;
                box-shadow: none !important;
                background: white !important;
                padding: 0 !important;
                margin: 0 !important;
            }

            table {
                width: 100% !important;
                border-collapse: collapse !important;
                font-family: Arial, sans-serif !important;
                font-size: 9px !important;
                color: black !important;
            }

            th,
            td {
                border: 1px solid black !important;
                padding: 1px 2px !important;
                background-color: transparent !important;
                background: transparent !important;
                color: black !important;
            }

            th {
                font-weight: bold !important;
                text-align: center !important;
            }

            /* Clear generic utility backgrounds, then apply clean semantic print tints below */
            .bg-slate-50, .bg-blue-50, .bg-teal-50, .bg-emerald-50, .bg-amber-50, .bg-[#e6f1f4], .bg-rose-50,
            .text-slate-400, .text-blue-600, .text-teal-700, .text-emerald-600, .text-amber-600, .text-[#1b6c80], .text-rose-600, .text-rose-500 {
                background-color: transparent !important;
                background: transparent !important;
                color: black !important;
            }

            /* Distinguish Sundays, Holidays, Izin, DL, ABS, and Late cleanly on printed A4 */
            table th {
                background-color: #f4f6f8 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            table th.th-minggu,
            table td.status-minggu {
                background-color: #fde8e8 !important;
                color: #831c1e !important;
                font-weight: 700 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            table th.th-libur,
            table td.status-libur {
                background-color: #e6f1f4 !important;
                color: #134e5c !important;
                font-weight: 700 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            table td.status-izin {
                background-color: #e0f2fe !important;
                color: #075985 !important;
                font-weight: 600 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            table td.status-dl {
                background-color: #d1fae5 !important;
                color: #065f46 !important;
                font-weight: 600 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            table td.status-abs {
                color: #7c8083 !important;
            }

            table td.status-lambat {
                color: #92400e !important;
                font-weight: 700 !important;
            }

            table td.status-tepat {
                color: #04250e !important;
                font-weight: 600 !important;
            }

            .print-header {
                display: block !important;
                text-align: center;
                margin-top: 10px;
                margin-bottom: 15px;
                border-bottom: 2px solid black;
                padding-bottom: 5px;
            }

            .print-header h1 {
                font-size: 12pt;
                font-weight: bold;
                margin: 0;
                line-height: 1.2;
                text-transform: uppercase;
            }

            .print-header h2 {
                font-size: 11pt;
                font-weight: bold;
                margin: 0;
                line-height: 1.2;
            }

            .page-break {
                page-break-before: always;
                display: block;
                height: 0;
                overflow: hidden;
            }

            .sticky-c1,
            .sticky-c2,
            .sticky-c3 {
                position: static !important;
                box-shadow: none !important;
                background-color: transparent !important;
            }

            .sticky-c1 {
                width: 30px !important;
                min-width: 30px !important;
                max-width: 30px !important;
            }

            .sticky-c2 {
                width: 160px !important;
                min-width: 160px !important;
                max-width: 160px !important;
                white-space: normal !important;
            }

            .sticky-c3 {
                width: 35px !important;
                min-width: 35px !important;
                max-width: 35px !important;
            }

            /* Balanced uniform column widths for printed Ringkasan Absensi (#summaryTable) */
            #summaryTable {
                table-layout: fixed !important;
                width: 100% !important;
            }

            #summaryTable th,
            #summaryTable td {
                vertical-align: middle !important;
                padding: 4px 3px !important;
                white-space: normal !important;
                word-wrap: break-word !important;
                line-height: 1.25 !important;
            }

            #summaryTable th {
                font-size: 9px !important;
                letter-spacing: normal !important;
            }

            #summaryTable th:nth-child(1),
            #summaryTable td:nth-child(1) { width: 4% !important; }

            #summaryTable th:nth-child(2),
            #summaryTable td:nth-child(2) {
                width: 24% !important;
                padding-left: 6px !important;
                padding-right: 6px !important;
            }

            #summaryTable th:nth-child(3),
            #summaryTable td:nth-child(3),
            #summaryTable th:nth-child(4),
            #summaryTable td:nth-child(4),
            #summaryTable th:nth-child(5),
            #summaryTable td:nth-child(5),
            #summaryTable th:nth-child(6),
            #summaryTable td:nth-child(6),
            #summaryTable th:nth-child(7),
            #summaryTable td:nth-child(7),
            #summaryTable th:nth-child(8),
            #summaryTable td:nth-child(8),
            #summaryTable th:nth-child(9),
            #summaryTable td:nth-child(9) {
                width: 8% !important;
                text-align: center !important;
            }

            #summaryTable th:nth-child(10),
            #summaryTable td:nth-child(10) { width: 16% !important; }
        }

        /* Status Colors Helper (Screen Only) */
        .status-abs {
            background-color: #f1f5f9;
            color: #94a3b8;
            font-weight: 400;
        }
        .status-izin {
            background-color: #eff6ff;
            color: #2563eb;
            font-weight: 600;
        }
        .status-dl {
            background-color: #f0fdfa;
            color: #0f766e;
            font-weight: 600;
        }
        .status-tepat {
            background-color: #ecfdf5;
            color: #059669;
            font-weight: 600;
        }
        .status-lambat {
            background-color: #fffbeb;
            color: #d97706;
            font-weight: 600;
        }
        .status-libur {
            background-color: #e6f1f4;
            color: #1b6c80;
            font-weight: 500;
        }

        /* Desktop Sidebar Collapse Transitions */
        @media (min-width: 768px) {
            #sidebar-container {
                transition: width 0.3s ease, padding 0.3s ease, opacity 0.3s ease;
            }
            .sidebar-hidden #sidebar-container {
                width: 0 !important;
                padding: 0 !important;
                opacity: 0 !important;
                overflow: hidden !important;
            }
        }
    </style>
</head>

<body class="min-h-screen font-sans text-slate-800 antialiased selection:bg-brand-500 selection:text-white">
    <script>
        // Pre-checking collapse state to avoid layout flashing
        if (localStorage.getItem('sidebar-collapsed') === 'true') {
            document.write('<style>@media (min-width: 768px) { #sidebar-container { width: 0 !important; padding: 0 !important; opacity: 0 !important; overflow: hidden !important; } }</style>');
        }
    </script>
    <div class="min-h-screen flex flex-col md:flex-row" id="app-layout">
        <!-- Sidebar Navigation (no-print) -->
        <div id="sidebar-container" class="no-print bg-[#f5f7f6] text-[#131416] w-full md:w-[232px] p-4 md:min-h-screen z-20 flex flex-col justify-between flex-shrink-0 transition-colors duration-200">
            <div>
                <!-- Brand Title -->
                <div class="flex items-center justify-between md:justify-start md:space-x-2.5 mb-4 pb-3.5 border-b border-[#e4e7e9]">
                    <div class="flex items-center space-x-2.5 min-w-0">
                        <div class="w-7 h-7 rounded-md border border-[#1b6c80] flex items-center justify-center flex-shrink-0 text-[#1b6c80]">
                            <i class="fas fa-calendar-check text-xs"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-[#131416] truncate"><?= htmlspecialchars($school_name) ?></div>
                            <div class="text-xs text-[#595d60]">Presensi Admin</div>
                        </div>
                    </div>
                    <button class="md:hidden text-[#131416] focus:outline-none hover:bg-[#e8eceb] p-1.5 rounded-md border border-[#cdced1]" id="menu-toggle" aria-label="Buka menu">
                        <i class="fas fa-bars"></i>
                    </button>
                </div>

                <!-- Navigation List -->
                <nav class="space-y-0.5 hidden md:block" id="sidebar-menu">
                    <!-- User Profile Row -->
                    <div class="flex items-center gap-2.5 px-2 py-2.5 mb-3 border-b border-[#e4e7e9]">
                        <div class="w-8 h-8 rounded-full bg-[#e6f1f4] text-[#1b6c80] flex items-center justify-center text-xs font-semibold flex-shrink-0">
                            <?= htmlspecialchars(strtoupper(substr($fullname, 0, 2))) ?>
                        </div>
                        <div class="min-w-0">
                            <p class="font-semibold text-[13px] text-[#131416] truncate"><?= htmlspecialchars($fullname) ?></p>
                            <p class="text-xs text-[#595d60]">Administrator</p>
                        </div>
                    </div>

                    <div class="text-xs font-medium text-[#595d60] px-2.5 pt-1 pb-1.5">Absensi</div>

                    <!-- Links -->
                    <a href="admin_absensi.php" class="flex items-center space-x-2.5 px-2.5 py-2 hover:bg-[#e8eceb] rounded-md text-[#595d60] hover:text-[#131416] text-[13.5px] font-normal transition-colors">
                        <i class="fas fa-table-columns text-xs w-4 text-center"></i>
                        <span>Dashboard Absensi</span>
                    </a>
                    <a href="rekap_absensi.php"
                        class="flex items-center space-x-2.5 px-2.5 py-2 bg-[#e8eceb] rounded-md text-[#131416] text-[13.5px] font-medium">
                        <i class="fas fa-clipboard-list text-xs w-4 text-center text-[#1b6c80]"></i>
                        <span>Rekap Absensi</span>
                    </a>
                    <a href="manage_guru_absensi.php"
                        class="flex items-center space-x-2.5 px-2.5 py-2 hover:bg-[#e8eceb] rounded-md text-[#595d60] hover:text-[#131416] text-[13.5px] font-normal transition-colors">
                        <i class="fas fa-users text-xs w-4 text-center"></i>
                        <span>Kelola Guru</span>
                    </a>
                    <a href="settings_absensi.php"
                        class="flex items-center space-x-2.5 px-2.5 py-2 hover:bg-[#e8eceb] rounded-md text-[#595d60] hover:text-[#131416] text-[13.5px] font-normal transition-colors">
                        <i class="fas fa-sliders text-xs w-4 text-center"></i>
                        <span>Pengaturan Presensi</span>
                    </a>
                </nav>
            </div>

            <!-- Sidebar Bottom Action -->
            <div class="hidden md:block space-y-0.5 pt-4 border-t border-[#e4e7e9]" id="sidebar-bottom">
                <a href="dashboard_admin.php"
                    class="flex items-center space-x-2.5 px-2.5 py-2 hover:bg-[#e8eceb] rounded-md text-[#595d60] hover:text-[#131416] text-[13.5px] font-normal transition-colors">
                    <i class="fas fa-arrow-left text-xs w-4 text-center"></i>
                    <span>Kembali ke Admin</span>
                </a>
                <a href="../logout.php"
                    class="flex items-center space-x-2.5 px-2.5 py-2 hover:bg-[#ffedea] rounded-md text-[#595d60] hover:text-[#831c1e] text-[13.5px] font-normal transition-colors">
                    <i class="fas fa-right-from-bracket text-xs w-4 text-center"></i>
                    <span>Keluar</span>
                </a>
            </div>
        </div>

        <!-- Main Content Area (White Framed Sheet) -->
        <main class="flex-1 min-w-0 bg-white md:border md:border-[#e4e7e9] md:rounded-2xl md:my-2 md:mr-2 p-4 sm:p-6 lg:p-7 overflow-y-auto md:max-h-[calc(100vh-16px)] print-container">
            <!-- Header Title Row (Screen Only) -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6 no-print">
                <div class="flex items-start gap-3">
                    <button id="desktop-sidebar-toggle" class="hidden md:flex items-center justify-center w-8 h-8 bg-white rounded-md border border-[#cdced1] hover:bg-[#f4f6f8] text-[#131416] transition-colors text-xs flex-shrink-0 mt-0.5" title="Toggle Sidebar" aria-label="Toggle Sidebar">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div>
                        <h1 class="text-[22px] font-semibold text-[#131416] leading-snug tracking-tight">Rekap Absensi Guru</h1>
                        <p class="text-[#595d60] text-[13.5px] mt-0.5">Periode <?= htmlspecialchars($formatted_month_year) ?> · Unduh laporan cetak bulanan dan telusuri tabulasi kehadiran.</p>
                    </div>
                </div>
                <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2 w-full sm:w-auto">
                    <a href="../utils/daily_recap.php"
                        class="inline-flex items-center justify-center gap-1.5 w-full sm:w-auto bg-white hover:bg-[#f4f6f8] text-[#131416] border border-[#cdced1] px-3 py-2 sm:py-1.5 rounded-md text-[13px] font-medium whitespace-nowrap transition-colors">
                        <i class="fas fa-file-invoice text-xs text-[#595d60]"></i> Daily Recap
                    </a>
                    <button type="button" id="manageHolidaysBtn"
                        class="inline-flex items-center justify-center gap-1.5 w-full sm:w-auto bg-white hover:bg-[#f4f6f8] text-[#131416] border border-[#cdced1] px-3 py-2 sm:py-1.5 rounded-md text-[13px] font-medium whitespace-nowrap transition-colors">
                        <i class="fas fa-calendar-check text-xs text-[#1b6c80]"></i> Libur Nasional
                    </button>
                    <button type="button" id="selectPrintDateBtn"
                        class="inline-flex items-center justify-center gap-1.5 w-full sm:w-auto bg-white hover:bg-[#f4f6f8] text-[#131416] border border-[#cdced1] px-3 py-2 sm:py-1.5 rounded-md text-[13px] font-medium whitespace-nowrap transition-colors">
                        <i class="fas fa-calendar-day text-xs text-[#595d60]"></i> Tanggal Cetak
                    </button>
                    <button type="button" onclick="window.print()"
                        class="inline-flex items-center justify-center gap-1.5 w-full sm:w-auto bg-[#131416] hover:bg-[#292c30] text-white px-3.5 py-2 sm:py-1.5 rounded-md text-[13px] font-medium whitespace-nowrap transition-colors">
                        <i class="fas fa-print text-xs"></i> Cetak Laporan
                    </button>
                </div>
            </div>
        <div class="space-y-6">
            <!-- Divided KPI Strip (Screen Only — No colored icon boxes, tabular figures) -->
            <?php
            $tot_h = array_sum(array_column($summary, 'tepat_waktu'));
            $tot_t = array_sum(array_column($summary, 'terlambat'));
            $tot_i = array_sum(array_column($summary, 'izin'));
            $tot_dl = array_sum(array_column($summary, 'dl'));
            $tot_l = array_sum(array_column($summary, 'libur'));
            $waktu_masuk_label = substr($waktuMasukSetting, 0, 5);
            ?>
            <div class="grid grid-cols-2 lg:grid-cols-5 border border-[#e4e7e9] rounded-lg bg-white overflow-hidden no-print">
                <div class="p-4 sm:p-5 border-b lg:border-b-0 border-r border-[#e4e7e9]">
                    <p class="text-[13px] font-medium text-[#595d60]">Tepat waktu</p>
                    <p class="text-[28px] font-normal text-[#131416] leading-tight mt-1.5" style="font-variant-numeric:tabular-nums;"><?= $tot_h ?></p>
                    <p class="text-xs text-[#1e7b4f] mt-1">Datang &le; <?= htmlspecialchars($waktu_masuk_label) ?></p>
                </div>
                <div class="p-4 sm:p-5 border-b lg:border-b-0 lg:border-r border-[#e4e7e9]">
                    <p class="text-[13px] font-medium text-[#595d60]">Terlambat</p>
                    <p class="text-[28px] font-normal text-[#131416] leading-tight mt-1.5" style="font-variant-numeric:tabular-nums;"><?= $tot_t ?></p>
                    <p class="text-xs text-[#92400e] mt-1">Datang &gt; <?= htmlspecialchars($waktu_masuk_label) ?></p>
                </div>
                <div class="p-4 sm:p-5 border-b lg:border-b-0 border-r border-[#e4e7e9]">
                    <p class="text-[13px] font-medium text-[#595d60]">Izin disetujui</p>
                    <p class="text-[28px] font-normal text-[#131416] leading-tight mt-1.5" style="font-variant-numeric:tabular-nums;"><?= $tot_i ?></p>
                    <p class="text-xs text-[#595d60] mt-1">Pengajuan izin aktif</p>
                </div>
                <div class="p-4 sm:p-5 border-b lg:border-b-0 lg:border-r border-[#e4e7e9]">
                    <p class="text-[13px] font-medium text-[#595d60]">Dinas luar (DL)</p>
                    <p class="text-[28px] font-normal text-[#131416] leading-tight mt-1.5" style="font-variant-numeric:tabular-nums;"><?= $tot_dl ?></p>
                    <p class="text-xs text-[#0f766e] mt-1">Penugasan luar sekolah</p>
                </div>
                <div class="p-4 sm:p-5 col-span-2 lg:col-span-1">
                    <p class="text-[13px] font-medium text-[#595d60]">Hari libur</p>
                    <p class="text-[28px] font-normal text-[#131416] leading-tight mt-1.5" style="font-variant-numeric:tabular-nums;"><?= $tot_l ?></p>
                    <p class="text-xs text-[#595d60] mt-1">Minggu &amp; libur nasional</p>
                </div>
            </div>

            <!-- Filter Bar (Screen Only) -->
            <form method="GET" class="pb-1 no-print">
                <input type="hidden" name="prev_month" value="<?= htmlspecialchars($month_filter) ?>">
                <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-end gap-2.5 sm:gap-3 w-full">
                    <div class="min-w-0">
                        <label class="block text-xs font-medium text-[#595d60] mb-1">Bulan</label>
                        <input type="month" name="month" value="<?= htmlspecialchars($month_filter) ?>"
                            class="h-[36px] sm:h-[34px] w-full sm:w-auto px-3 bg-white border border-[#cdced1] rounded-md focus:outline-none focus:border-[#1b6c80] text-[13.5px] text-[#131416]">
                    </div>
                    <div class="min-w-0">
                        <label class="block text-xs font-medium text-[#595d60] mb-1">Jumlah hari</label>
                        <input type="number" name="jumlah_hari" min="1" max="<?= $days_in_month ?>" value="<?= htmlspecialchars($jumlah_hari) ?>"
                            class="h-[36px] sm:h-[34px] w-full sm:w-24 px-3 bg-white border border-[#cdced1] rounded-md focus:outline-none focus:border-[#1b6c80] text-[13.5px] text-[#131416]" style="font-variant-numeric:tabular-nums;">
                    </div>
                    <button type="submit"
                        class="inline-flex items-center justify-center gap-1.5 h-[36px] sm:h-[34px] w-full sm:w-auto bg-[#131416] hover:bg-[#292c30] text-white px-3.5 rounded-md text-[13px] font-medium transition-colors">
                        Terapkan
                    </button>
                    <button type="button" onclick="window.location.reload()"
                        class="inline-flex items-center justify-center gap-1.5 h-[36px] sm:h-[34px] w-full sm:w-auto bg-white hover:bg-[#f4f6f8] text-[#131416] border border-[#cdced1] px-3 rounded-md text-[13px] font-medium transition-colors">
                        Muat ulang
                    </button>
                </div>
            </form>

            <!-- Underline Tab Navigation (Screen Only) -->
            <div class="flex items-center gap-5 sm:gap-6 border-b border-[#e4e7e9] overflow-x-auto overflow-y-hidden no-scrollbar no-print">
                <button onclick="switchTab('matrix')" id="tab-btn-matrix"
                    class="inline-flex items-center gap-2 py-2.5 text-sm font-semibold text-[#131416] border-b-2 border-[#1b6c80] -mb-px whitespace-nowrap transition-colors">
                    Matrix Kalender
                </button>
                <button onclick="switchTab('ringkasan')" id="tab-btn-ringkasan"
                    class="inline-flex items-center gap-2 py-2.5 text-sm font-normal text-[#595d60] hover:text-[#131416] border-b-2 border-transparent -mb-px whitespace-nowrap transition-colors">
                    Ringkasan Statistik
                </button>
                <button onclick="switchTab('log')" id="tab-btn-log"
                    class="inline-flex items-center gap-2 py-2.5 text-sm font-normal text-[#595d60] hover:text-[#131416] border-b-2 border-transparent -mb-px whitespace-nowrap transition-colors">
                    Log Detail Absensi
                </button>
            </div>

            <!-- Print Header (Hidden on Screen) -->
            <div class="print-header hidden">
                <?php if ($school_city !== ''): ?>
                <h1>PEMERINTAH <?= htmlspecialchars(strtoupper($school_city)) ?></h1>
                <?php endif; ?>
                <h1>DINAS PENDIDIKAN</h1>
                <h2><?= htmlspecialchars(strtoupper($school_name)) ?></h2>
                <p style="font-size: 9pt; font-weight: bold; margin: 3px 0 0 0;">REKAPITULASI ABSENSI GURU &mdash; BULAN: <?= htmlspecialchars(strtoupper($formatted_month_year)) ?></p>
            </div>

            <!-- TAB 1: Matrix Calendar Table -->
            <div id="tab-content-matrix" class="tab-content active print-container">
                <div class="glass-card rounded-2xl overflow-hidden border border-slate-200 print-container">
                    <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between no-print">
                        <div>
                            <h2 class="text-lg font-bold font-display text-slate-800">Matrix Kehadiran Bulanan</h2>
                            <p class="text-xs text-slate-500 mt-0.5">Daftar kehadiran harian guru bulan <?= htmlspecialchars($formatted_month_year) ?></p>
                        </div>
                        <span class="px-3 py-1 bg-brand-50 text-brand-700 text-xs font-semibold rounded-lg border border-brand-200/50">Landscape Layout</span>
                    </div>
                    <div class="overflow-x-auto custom-scrollbar matrix-container">
                        <table class="w-full border-collapse border border-slate-200 print-container" style="font-size: 11px;">
                            <thead>
                                <tr class="bg-slate-50">
                                    <th rowspan="3" class="border border-slate-200 p-2 text-center text-slate-700 font-bold sticky-c1">No</th>
                                    <th rowspan="3" class="border border-slate-200 p-2 text-left text-slate-700 font-bold sticky-c2">Nama Guru</th>
                                    <th rowspan="3" class="border border-slate-200 p-2 text-center text-slate-700 font-bold sticky-c3">Ket</th>
                                    <th colspan="<?= intval($jumlah_hari) ?>" class="border border-slate-200 p-2 text-center text-slate-700 font-bold tracking-wider uppercase">Tanggal</th>
                                </tr>
                                <tr class="bg-slate-50/50">
                                    <?php for ($d = 1; $d <= intval($jumlah_hari); $d++): 
                                        $d_str = sprintf('%04d-%02d-%02d', $year, $month_num_filter, $d);
                                        $is_sun = (date('N', strtotime($d_str)) == 7);
                                        $is_hol = isset($holidays[$d_str]);
                                        $th_title = $is_hol ? $holidays[$d_str] : ($is_sun ? 'Hari Minggu' : 'Tanggal ' . $d);
                                        $th_class = $is_sun
                                            ? 'th-minggu border border-slate-200 p-1 text-center font-bold text-rose-600 bg-rose-50/60 w-8 min-w-[32px]'
                                            : ($is_hol
                                                ? 'th-libur border border-slate-200 p-1 text-center font-bold text-[#134e5c] bg-[#e6f1f4] w-8 min-w-[32px]'
                                                : 'border border-slate-200 p-1 text-center font-semibold text-slate-600 w-8 min-w-[32px]');
                                    ?>
                                        <th class="<?= $th_class ?>" title="<?= htmlspecialchars($th_title) ?>">
                                            <?= $d ?>
                                            <?php if ($is_sun): ?>
                                                <div class="text-[8px] font-normal leading-none text-rose-500 mt-0.5 no-print">Min</div>
                                            <?php endif; ?>
                                        </th>
                                    <?php endfor; ?>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php 
                                $no = 1;
                                if (!function_exists('getCellColorStyle')) {
                                    function getCellColorStyle($val, $thresholdTs = null) {
                                        if ($val === 'ABSEN' || $val === 'ABS') {
                                            return 'status-abs text-slate-400 bg-slate-50/40 font-normal';
                                        }
                                        if ($val === 'izin' || $val === 'IZIN') {
                                            return 'status-izin text-blue-600 bg-blue-50/50 font-semibold';
                                        }
                                        if ($val === 'dl' || $val === 'DL') {
                                            return 'status-dl text-teal-700 bg-teal-50/50 font-semibold';
                                        }
                                        if (preg_match('/^\d{2}:\d{2}/', $val)) {
                                            $time = strtotime($val);
                                            $threshold = $thresholdTs !== null ? $thresholdTs : strtotime('07:00:00');
                                            if ($time <= $threshold) {
                                                return 'status-tepat text-emerald-600 bg-emerald-50/50 font-semibold';
                                            } else {
                                                return 'status-lambat text-amber-600 bg-amber-50/50 font-semibold';
                                            }
                                        }
                                        // Sunday vs National Holiday / Cuti Bersama
                                        $vUp = strtoupper(trim((string) $val));
                                        if ($vUp === 'MING' || strpos($vUp, 'MINGGU') !== false) {
                                            return 'status-minggu text-rose-700 bg-rose-50 font-semibold';
                                        }
                                        return 'status-libur text-[#134e5c] bg-[#e6f1f4] font-semibold';
                                    }
                                }
                                
                                foreach ($daily_summary as $k => $u): ?>
                                    <tr class="hover:bg-slate-50 transition-colors group">
                                        <!-- Row 1: Datang -->
                                        <td rowspan="3" class="border border-slate-200 text-center text-slate-600 font-medium sticky-c1 group-hover:bg-slate-50"><?= $no++ ?></td>
                                        <td class="border border-slate-200 text-left p-2 font-bold text-slate-800 truncate sticky-c2 group-hover:bg-slate-50" title="<?= htmlspecialchars($u['name']) ?>">
                                            <?= htmlspecialchars($u['name']) ?>
                                        </td>
                                        <td class="border border-slate-200 text-center p-1 text-[10px] font-bold text-slate-500 bg-slate-50/30 sticky-c3 group-hover:bg-slate-50">DTG</td>
                                        <?php for ($d = 1; $d <= intval($jumlah_hari); $d++):
                                            $val = $u['days'][$d]['jam_masuk'] ?? 'ABSEN';
                                            if ($val === 'ABSEN') {
                                                $disp = 'ABS';
                                            } elseif ($val === 'izin') {
                                                $disp = 'IZIN';
                                            } elseif ($val === 'dl') {
                                                $disp = 'DL';
                                            } else {
                                                $disp = substr($val, 0, 5);
                                            }
                                            if (strlen($disp) > 5) $disp = substr($disp, 0, 4);
                                            $styleClass = getCellColorStyle($val, $on_time_threshold);
                                            ?>
                                            <td class="border border-slate-200 text-center p-0.5 text-[9px] <?= $styleClass ?>">
                                                <?= htmlspecialchars($disp) ?>
                                            </td>
                                        <?php endfor; ?>
                                    </tr>
                                    <tr class="hover:bg-slate-50 transition-colors group">
                                        <!-- Row 2: Pulang -->
                                        <td class="border border-slate-200 text-left p-2 text-[10px] text-slate-500 font-medium sticky-c2 group-hover:bg-slate-50">
                                            NIP. <?= htmlspecialchars($u['nip']) ?>
                                        </td>
                                        <td class="border border-slate-200 text-center p-1 text-[10px] font-bold text-slate-500 bg-slate-50/30 sticky-c3 group-hover:bg-slate-50">PLG</td>
                                        <?php for ($d = 1; $d <= intval($jumlah_hari); $d++):
                                            $val = $u['days'][$d]['jam_pulang'] ?? 'ABSEN';
                                            if ($val === 'ABSEN') {
                                                $disp = 'ABS';
                                            } elseif ($val === 'izin') {
                                                $disp = 'IZIN';
                                            } elseif ($val === 'dl') {
                                                $disp = 'DL';
                                            } else {
                                                $disp = substr($val, 0, 5);
                                            }
                                            if (strlen($disp) > 5) $disp = substr($disp, 0, 4);
                                            $styleClass = getCellColorStyle($val, $on_time_threshold);
                                            ?>
                                            <td class="border border-slate-200 text-center p-0.5 text-[9px] <?= $styleClass ?>">
                                                <?= htmlspecialchars($disp) ?>
                                            </td>
                                        <?php endfor; ?>
                                    </tr>
                                    <tr class="hover:bg-slate-50 transition-colors group">
                                        <!-- Row 3: Tanda Tangan -->
                                        <td class="border border-slate-200 p-0 sticky-c2 group-hover:bg-slate-50">&nbsp;</td>
                                        <td class="border border-slate-200 text-center p-1 text-[10px] font-bold text-slate-400 bg-slate-50/30 sticky-c3 group-hover:bg-slate-50">TTD</td>
                                        <?php for ($d = 1; $d <= intval($jumlah_hari); $d++):
                                            $d_str_ttd = sprintf('%04d-%02d-%02d', $year, $month_num_filter, $d);
                                            $is_sun_ttd = (date('N', strtotime($d_str_ttd)) == 7);
                                            $is_hol_ttd = isset($holidays[$d_str_ttd]);
                                            $ttd_cls = $is_sun_ttd ? 'status-minggu bg-rose-50/40' : ($is_hol_ttd ? 'status-libur bg-[#e6f1f4]/40' : 'bg-slate-50/10');
                                        ?>
                                            <td class="border border-slate-200 <?= $ttd_cls ?>">&nbsp;</td>
                                        <?php endfor; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Legend (Print Only) -->
                <div class="hidden print:block mt-2 text-[9px]">
                    <strong>Keterangan:</strong>
                    DTG = Datang &middot; PLG = Pulang &middot; TTD = Tanda Tangan &middot;
                    IZIN = Izin &middot; DL = Dinas Luar &middot; ABS = Tidak Absen &middot;
                    <span style="color:#831c1e;"><strong>Ming</strong> = Minggu (merah muda)</span> &middot;
                    <span style="color:#134e5c;"><strong>CB</strong> = Cuti Bersama, <strong>PHBN</strong> = Libur Nasional (biru-teal muda)</span>
                </div>

                <!-- Signature Page 1 (Print Only) -->
                <div class="hidden print:block mt-8">
                    <div class="flex <?= $has_korwil ? 'justify-between items-start' : 'justify-end' ?> w-full">
                        <?= $korwil_signature_html ?>
                        <div class="mr-16 text-left text-[11px]">
                            <p class="mb-1"><?= $school_city !== '' ? htmlspecialchars($school_city) . ', ' : '' ?><?= $formatted_tanggal_cetak ?></p>
                            <p class="mb-12">Kepala Sekolah</p>
                            <p class="font-bold underline"><?= htmlspecialchars($fullname) ?></p>
                            <p class="mt-0">NIP. <?= htmlspecialchars($admin_nip ?: '...........................') ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: Summary Table -->
            <div id="tab-content-ringkasan" class="tab-content print-container">
                <!-- Page Break For Print Output -->
                <div class="page-break hidden print:block"></div>
                <div class="print-header hidden">
                    <?php if ($school_city !== ''): ?>
                    <h1>PEMERINTAH <?= htmlspecialchars(strtoupper($school_city)) ?></h1>
                    <?php endif; ?>
                    <h1>DINAS PENDIDIKAN</h1>
                    <h2><?= htmlspecialchars(strtoupper($school_name)) ?></h2>
                    <p style="font-size: 9pt; font-weight: bold; margin: 3px 0 0 0;">RINGKASAN ABSENSI GURU &mdash; BULAN: <?= htmlspecialchars(strtoupper($formatted_month_year)) ?></p>
                </div>

                <div class="glass-card rounded-2xl overflow-hidden border border-slate-200 print-container">
                    <div class="px-6 py-4 border-b border-slate-100 no-print">
                        <h2 class="text-lg font-bold font-display text-slate-800">Ringkasan Absensi Bulanan</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Total rekapitulasi kehadiran berdasarkan kategori bulan ini</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table id="summaryTable" class="min-w-full divide-y divide-slate-200 border-collapse border border-slate-200 print-container">
                            <thead>
                                <tr class="bg-slate-50 text-slate-700">
                                    <th scope="col" class="border border-slate-200 px-4 py-3.5 text-center text-xs font-bold  w-12">No</th>
                                    <th scope="col" class="border border-slate-200 px-6 py-3.5 text-left text-xs font-bold ">Nama Guru</th>
                                    <th scope="col" class="border border-slate-200 px-3 py-3.5 text-center text-xs font-bold  text-emerald-600 bg-emerald-50/20">Tepat Waktu</th>
                                    <th scope="col" class="border border-slate-200 px-3 py-3.5 text-center text-xs font-bold  text-amber-600 bg-amber-50/20">Terlambat</th>
                                    <th scope="col" class="border border-slate-200 px-3 py-3.5 text-center text-xs font-bold  text-blue-600 bg-blue-50/20">Izin</th>
                                    <th scope="col" class="border border-slate-200 px-3 py-3.5 text-center text-xs font-bold  text-teal-700 bg-teal-50/20">DL</th>
                                    <th scope="col" class="border border-slate-200 px-3 py-3.5 text-center text-xs font-bold  text-[#1b6c80] bg-[#e6f1f4]/20">Libur</th>
                                    <th scope="col" class="border border-slate-200 px-3 py-3.5 text-center text-xs font-bold  text-rose-500 bg-rose-50/15">Tidak Absen</th>
                                    <th scope="col" class="border border-slate-200 px-3 py-3.5 text-center text-xs font-bold  font-display">Total</th>
                                    <th scope="col" class="border border-slate-200 px-6 py-3.5 text-center text-xs font-bold  w-40">TTD</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-slate-100">
                                <?php $no = 1; ?>
                                <?php if (count($summary) === 0): ?>
                                    <tr>
                                        <td colspan="10" class="px-6 py-8 text-center text-slate-400 italic">
                                            <div class="flex flex-col items-center justify-center py-6 gap-2">
                                                <i class="fas fa-folder-open text-2xl text-slate-300"></i>
                                                <p>Tidak ada data rekap untuk bulan ini.</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($summary as $user_key => $data): ?>
                                        <?php
                                        $jumlah_hari_int = intval($jumlah_hari);
                                        $tidak_absen = $jumlah_hari_int - $data['tepat_waktu'] - $data['terlambat'] - $data['izin'] - $data['dl'] - $data['libur'];
                                        if ($tidak_absen < 0) {
                                            $tidak_absen = 0;
                                        }
                                        $total = $jumlah_hari_int;
                                        $nip = $data['nip'] ?? '-';
                                        $name = $data['name'] ?? '-';
                                        ?>
                                        <tr class="hover:bg-slate-50/80 transition-colors">
                                            <td class="border border-slate-200 px-4 py-3 whitespace-nowrap text-sm text-center text-slate-500 font-medium"><?= $no++ ?></td>
                                            <td class="border border-slate-200 px-6 py-3 whitespace-nowrap text-sm font-semibold text-slate-800 text-left">
                                                <div class="font-medium text-slate-900"><?= htmlspecialchars($name) ?></div>
                                                <div class="text-xs text-slate-400 mt-0.5">NIP: <?= htmlspecialchars($nip) ?></div>
                                            </td>
                                            <td class="border border-slate-200 px-3 py-3 whitespace-nowrap text-sm font-bold text-emerald-600 text-center bg-emerald-50/10">
                                                <?= $data['tepat_waktu'] ?>
                                            </td>
                                            <td class="border border-slate-200 px-3 py-3 whitespace-nowrap text-sm font-bold text-amber-600 text-center bg-amber-50/10">
                                                <?= $data['terlambat'] ?>
                                            </td>
                                            <td class="border border-slate-200 px-3 py-3 whitespace-nowrap text-sm font-bold text-blue-600 text-center bg-blue-50/10">
                                                <?= $data['izin'] ?>
                                            </td>
                                            <td class="border border-slate-200 px-3 py-3 whitespace-nowrap text-sm font-bold text-teal-700 text-center bg-teal-50/10">
                                                <?= $data['dl'] ?>
                                            </td>
                                            <td class="border border-slate-200 px-3 py-3 whitespace-nowrap text-sm font-bold text-[#1b6c80] text-center bg-[#e6f1f4]/10">
                                                <?= $data['libur'] ?>
                                            </td>
                                            <td class="border border-slate-200 px-3 py-3 whitespace-nowrap text-sm font-bold text-rose-500 text-center bg-rose-50/5">
                                                <?= $tidak_absen ?>
                                            </td>
                                            <td class="border border-slate-200 px-3 py-3 whitespace-nowrap text-sm font-bold text-slate-900 text-center">
                                                <?= $total ?>
                                            </td>
                                            <td class="border border-slate-200 px-6 py-3 whitespace-nowrap text-center">
                                                <div class="border-b border-slate-300 w-16 mx-auto h-7 no-print"></div>
                                                <div class="hidden print:block">&nbsp;</div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Signature Page 2 (Print Only) -->
                <div class="hidden print:block mt-8">
                    <div class="flex <?= $has_korwil ? 'justify-between items-start' : 'justify-end' ?> w-full">
                        <?= $korwil_signature_html ?>
                        <div class="mr-16 text-left text-[11px]">
                            <p class="mb-1"><?= $school_city !== '' ? htmlspecialchars($school_city) . ', ' : '' ?><?= $formatted_tanggal_cetak ?></p>
                            <p class="mb-12">Kepala Sekolah</p>
                            <p class="font-bold underline"><?= htmlspecialchars($fullname) ?></p>
                            <p class="mt-0">NIP. <?= htmlspecialchars($admin_nip ?: '...........................') ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 3: Log Detail Table (Screen Only) -->
            <div id="tab-content-log" class="tab-content no-print">
                <div class="glass-card rounded-2xl overflow-hidden border border-slate-200">
                    <div class="p-6 border-b border-slate-100">
                        <h2 class="text-lg font-bold font-display text-slate-800 mb-4">Log Riwayat Absensi Guru</h2>
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 flex-1">
                                <div class="relative max-w-md w-full">
                                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-slate-400">
                                        <i class="fas fa-search text-sm"></i>
                                    </span>
                                    <input type="text" id="logSearchInput" placeholder="Cari nama guru atau NIP..." 
                                        class="w-full pl-9 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500 text-sm transition-colors font-medium">
                                </div>
                                <select id="logStatusFilter"
                                    class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500 text-sm font-medium text-slate-700">
                                    <option value="all">Semua Status</option>
                                    <option value="tepat_waktu">Tepat Waktu / Hadir</option>
                                    <option value="Terlambat">Terlambat</option>
                                    <option value="Izin">Izin</option>
                                    <option value="DL">DL (Dinas Luar)</option>
                                    <option value="Libur">Libur</option>
                                </select>
                            </div>
                            <div class="text-xs text-slate-500 font-semibold bg-slate-100 py-1.5 px-3 rounded-lg border border-slate-200/50 whitespace-nowrap">
                                Total Log: <span id="logCountText" class="font-bold text-slate-700"><?= count($records) ?></span> data
                            </div>
                        </div>
                    </div>
                    <div class="overflow-x-auto max-h-[500px] custom-scrollbar">
                        <table class="min-w-full divide-y divide-slate-200">
                            <thead class="bg-slate-50 sticky top-0 z-10">
                                <tr>
                                    <th scope="col" class="px-6 py-3.5 text-left text-xs font-bold text-slate-500  w-16">No</th>
                                    <th scope="col" class="px-6 py-3.5 text-left text-xs font-bold text-slate-500 ">Nama Guru</th>
                                    <th scope="col" class="px-6 py-3.5 text-left text-xs font-bold text-slate-500 ">Tanggal</th>
                                    <th scope="col" class="px-6 py-3.5 text-left text-xs font-bold text-slate-500 ">Jam Masuk / Pulang</th>
                                    <th scope="col" class="px-6 py-3.5 text-left text-xs font-bold text-slate-500 ">Durasi Kerja</th>
                                    <th scope="col" class="px-6 py-3.5 class text-left text-xs font-bold text-slate-500 ">Status</th>
                                    <th scope="col" class="px-6 py-3.5 text-center text-xs font-bold text-slate-500  w-40">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="logTableBody" class="bg-white divide-y divide-slate-100">
                                <?php if (count($records) === 0): ?>
                                    <tr>
                                        <td colspan="7" class="px-6 py-12 text-center text-slate-400 italic">
                                            <div class="flex flex-col items-center justify-center gap-2">
                                                <i class="fas fa-folder-open text-2xl text-slate-300"></i>
                                                <p>Tidak ada log absensi detil untuk bulan ini.</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($records as $idx => $r): ?>
                                        <tr class="hover:bg-slate-50/50 transition-colors" data-status="<?= htmlspecialchars($r['status'] ?? '') ?>">
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-400 font-medium"><?= $idx + 1 ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-slate-800">
                                                <div class="font-semibold text-slate-800 teacher-name"><?= htmlspecialchars($r['full_name']) ?></div>
                                                <div class="text-xs text-slate-400 font-medium teacher-nip">NIP: <?= htmlspecialchars($r['nip']) ?></div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-600 font-medium">
                                                <i class="far fa-calendar mr-1.5 text-slate-400"></i><?= htmlspecialchars($r['date']) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-700 font-medium">
                                                <div class="flex items-center gap-2">
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold border border-emerald-100">IN</span>
                                                    <span><?= substr($r['jam_masuk'] ?? '', 0, 5) ?: '-' ?></span>
                                                </div>
                                                <div class="flex items-center gap-2 mt-1">
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 text-[10px] font-bold border border-rose-100">OUT</span>
                                                    <span><?= substr($r['jam_pulang'] ?? '', 0, 5) ?: '-' ?></span>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-600 font-medium">
                                                <i class="far fa-clock mr-1.5 text-slate-400"></i><?= htmlspecialchars($r['durasi'] ?? '-') ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                                <?php
                                                $s = $r['status'] ?? '-';
                                                $cls = 'bg-slate-50 text-slate-600 border border-slate-200/50';
                                                if ($s == 'Hadir') {
                                                    $cls = 'bg-emerald-50 text-emerald-700 border border-emerald-100';
                                                } elseif ($s == 'Terlambat') {
                                                    $cls = 'bg-amber-50 text-amber-700 border border-amber-100';
                                                } elseif ($s == 'Izin' || $s == 'Sakit') {
                                                    $cls = 'bg-blue-50 text-blue-700 border border-blue-100';
                                                } elseif ($s == 'DL' || $s == 'Dinas Luar') {
                                                    $cls = 'bg-teal-50 text-teal-700 border border-teal-100';
                                                } elseif ($s == 'Libur') {
                                                    $cls = 'bg-[#e6f1f4] text-[#134e5c] border border-[#b8d8e0]';
                                                }
                                                ?>
                                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold <?= $cls ?>">
                                                    <span class="w-1.5 h-1.5 rounded-full mr-1.5 bg-current opacity-75"></span>
                                                    <?= $s ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-center">
                                                <div class="inline-flex gap-2">
                                                    <button onclick='showDetailModal(<?= json_encode($r) ?>)'
                                                        class="inline-flex items-center gap-1.5 bg-brand-50 hover:bg-brand-100 text-brand-700 border border-brand-200/50 px-3 py-1.5 rounded-lg text-xs font-bold transition-colors ">
                                                        <i class="fas fa-info-circle"></i> Detail
                                                    </button>
                                                    <button onclick='confirmDelete(<?= json_encode($r) ?>)'
                                                        class="inline-flex items-center gap-1.5 bg-rose-50 hover:bg-rose-100 text-rose-600 border border-rose-200/50 px-3 py-1.5 rounded-lg text-xs font-bold transition-colors ">
                                                        <i class="fas fa-trash-alt"></i> Hapus
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </main>
</div>

    <!-- Modal Detail (Screen Only) -->
    <div id="detailModal" class="fixed inset-0 bg-slate-900/60 hidden z-50 flex items-center justify-center p-4 no-print">
        <div class="bg-white rounded-2xl max-w-3xl w-full p-6 space-y-4 relative max-h-[90vh] overflow-y-auto border border-slate-200 transform transition-colors duration-300 scale-95 opacity-0" id="detailModalContainer">
            <button onclick="hideModal('detailModal')"
                class="absolute top-4 right-4 p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors duration-200">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
            <div class="flex items-center gap-2 border-b border-slate-100 pb-3">
                <div class="p-2 bg-brand-50 rounded-lg text-brand-600">
                    <i class="fas fa-id-card text-sm"></i>
                </div>
                <h3 class="text-lg font-bold font-display text-slate-800">Detail Absensi Guru</h3>
            </div>
            
            <div id="modalContent" class="space-y-4">
                <!-- Content injected via Javascript -->
            </div>
        </div>
    </div>

    <!-- Modal Delete Confirmation (Screen Only) -->
    <div id="deleteModal" class="fixed inset-0 bg-slate-900/60 hidden z-50 flex items-center justify-center p-4 no-print">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 relative border border-slate-200 transform transition-colors duration-300 scale-95 opacity-0" id="deleteModalContainer">
            <div class="flex flex-col items-center text-center p-2">
                <div class="w-12 h-12 rounded-full bg-rose-50 text-rose-600 flex items-center justify-center text-xl mb-3 border border-rose-100">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <h3 class="text-lg font-bold font-display text-slate-800 border-none pb-0">Konfirmasi Hapus</h3>
                <p class="text-sm text-slate-500 mt-2">Apakah Anda yakin ingin menghapus data absensi ini secara permanen? Data yang telah dihapus tidak dapat dipulihkan.</p>
            </div>
            
            <div id="deleteInfo" class="text-xs text-slate-600 bg-slate-50 border border-slate-150 p-3.5 rounded-xl font-medium space-y-1"></div>
            
            <div class="flex justify-end gap-2.5 mt-4 pt-2">
                <button onclick="hideModal('deleteModal')"
                    class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl hover:bg-slate-50 text-sm font-semibold transition-colors">Batal</button>
                <button id="confirmDeleteBtn"
                    class="px-5 py-2 bg-rose-600 text-white rounded-xl hover:bg-rose-700 text-sm font-semibold transition-colors ">Ya, Hapus</button>
            </div>
        </div>
    </div>

    <!-- Modal for selecting print date & optional Korwil signature (Screen Only) -->
    <div id="printDateModal" class="fixed inset-0 bg-slate-900/60 hidden flex items-center justify-center z-50 p-4 no-print">
        <div class="bg-white p-6 rounded-2xl max-w-lg w-full border border-slate-200 max-h-[90vh] overflow-y-auto transform transition-colors duration-300 scale-95 opacity-0" id="printDateModalContainer">
            <div class="flex items-center gap-2 border-b border-slate-100 pb-3 mb-4">
                <div class="p-2 bg-amber-50 rounded-lg text-amber-600">
                    <i class="fas fa-calendar-day text-sm"></i>
                </div>
                <h3 class="text-base font-bold font-display text-slate-800">Atur Tanggal Cetak &amp; Mengetahui</h3>
            </div>
            <label class="block text-xs font-semibold text-slate-500  mb-1.5 pl-1">Pilih Tanggal Cetak</label>
            <input type="date" id="printDateInput" class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500 font-medium mb-5">

            <div class="border-t border-slate-100 pt-4 mb-5 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <p class="text-xs font-bold text-slate-700 ">Tanda Tangan Mengetahui (Opsional)</p>
                        <p class="text-[11px] text-slate-400">Muncul di kiri bawah saat cetak. Kosongkan semua agar bersih.</p>
                    </div>
                    <button type="button" id="clearKorwilBtn"
                        class="text-[11px] font-semibold text-rose-600 hover:text-rose-700 hover:underline whitespace-nowrap">
                        Kosongkan Korwil
                    </button>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1 pl-1">Jabatan / Wilayah (Bebas Edit)</label>
                    <input type="text" id="korwilJabatanInput" placeholder="Contoh: Koordinator Wilayah Kecamatan ..."
                        class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500 font-medium">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1 pl-1">Nama Pejabat</label>
                    <input type="text" id="korwilNamaInput" placeholder="Contoh: Drs. Nama Lengkap, M.Pd."
                        class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500 font-medium">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 mb-1 pl-1">Pangkat / Golongan</label>
                        <input type="text" id="korwilPangkatInput" placeholder="Contoh: Pembina / IV.a"
                            class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500 font-medium">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 mb-1 pl-1">NIP</label>
                        <input type="text" id="korwilNipInput" placeholder="Contoh: 19700101 199501 1 001"
                            class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500 font-medium">
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <button id="cancelPrintDateBtn"
                    class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl hover:bg-slate-50 text-sm font-semibold transition-colors">Batal</button>
                <button id="confirmPrintDateBtn"
                    class="px-5 py-2 bg-brand-900 text-white rounded-xl hover:bg-brand-950 text-sm font-semibold transition-colors">Simpan</button>
            </div>
        </div>
    </div>

    <!-- Modal Kelola & Sinkron Libur Nasional (Screen Only) -->
    <div id="holidayModal" class="fixed inset-0 bg-slate-900/60 hidden z-50 flex items-center justify-center p-4 no-print">
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl transform transition-colors max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                <div>
                    <h3 class="text-lg font-bold font-display text-slate-800">Kalender Libur Nasional &amp; Cuti Bersama</h3>
                    <p class="text-xs text-slate-500">Tanggal libur otomatis ditandai di rekap &amp; dilewati oleh auto-absen.</p>
                </div>
                <button type="button" id="closeHolidayModalBtn" class="text-slate-400 hover:text-slate-600 text-xl leading-none">&times;</button>
            </div>

            <!-- Sinkronisasi Kalender Indonesia -->
            <div class="bg-[#f4f6f8] border border-[#e4e7e9] rounded-xl p-4 mb-4">
                <p class="text-xs font-bold text-[#131416]  mb-2">Sinkron Kalender Indonesia (SKB 3 Menteri)</p>
                <div class="flex flex-wrap items-center gap-2 mb-2.5">
                    <select id="syncHolidayYear" class="px-3 py-2 bg-white border border-[#b8d8e0] rounded-lg text-sm font-semibold text-slate-700">
                        <option value="2025" <?= ((int)$year === 2025) ? 'selected' : '' ?>>Tahun 2025</option>
                        <option value="2026" <?= ((int)$year === 2026) ? 'selected' : '' ?>>Tahun 2026</option>
                        <option value="2027" <?= ((int)$year === 2027) ? 'selected' : '' ?>>Tahun 2027</option>
                    </select>
                    <label class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-700 cursor-pointer">
                        <input type="checkbox" id="syncIncludeCuti" checked class="rounded border-slate-300 text-[#1b6c80]">
                        <span>Sertakan Cuti Bersama</span>
                    </label>
                </div>
                <button type="button" id="runSyncHolidaysBtn"
                    class="w-full py-2 px-4 bg-[#131416] hover:bg-[#292c30] text-white rounded-lg text-xs font-bold transition-colors flex items-center justify-center gap-2">
                    <i class="fas fa-rotate"></i> Sinkronkan Tanggal Merah &amp; Cuti Bersama
                </button>
            </div>

            <!-- Tambah Libur Manual -->
            <div class="border border-slate-200 rounded-xl p-4 mb-4">
                <p class="text-xs font-bold text-slate-700  mb-2">Tambah Tanggal Libur Manual</p>
                <div class="grid grid-cols-1 sm:grid-cols-5 gap-2">
                    <input type="date" id="customHolidayDate" value="<?= htmlspecialchars($month_filter . '-01') ?>"
                        class="sm:col-span-2 p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-medium">
                    <input type="text" id="customHolidayDesc" placeholder="Label singkat (mis: Natal / Cuti)"
                        class="sm:col-span-2 p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-medium">
                    <button type="button" id="addCustomHolidayBtn"
                        class="py-2 px-3 bg-slate-900 hover:bg-slate-800 text-white rounded-lg text-xs font-bold">
                        Tambah
                    </button>
                </div>
            </div>

            <!-- Daftar Libur Tahun Aktif -->
            <div>
                <p class="text-xs font-bold text-slate-700  mb-2">
                    Daftar Libur Tahun <?= htmlspecialchars((string)$year) ?> (<?= count($year_holidays) ?> hari)
                </p>
                <div class="max-h-52 overflow-y-auto border border-slate-200 rounded-xl divide-y divide-slate-100">
                    <?php if (empty($year_holidays)): ?>
                        <p class="text-xs text-slate-400 italic text-center py-4">Belum ada tanggal libur tercatat untuk tahun <?= htmlspecialchars((string)$year) ?>.</p>
                    <?php else: ?>
                        <?php foreach ($year_holidays as $yh): ?>
                            <div class="flex items-center justify-between px-3 py-2 text-xs hover:bg-slate-50">
                                <div>
                                    <span class="font-mono font-semibold text-slate-700"><?= htmlspecialchars($yh['date']) ?></span>
                                    <span class="mx-1.5 text-slate-300">·</span>
                                    <span class="text-[#134e5c] font-semibold"><?= htmlspecialchars($yh['description']) ?></span>
                                </div>
                                <button type="button" onclick="deleteHolidayDate('<?= htmlspecialchars($yh['date']) ?>')"
                                    class="text-rose-500 hover:text-rose-700 px-2 py-0.5 rounded hover:bg-rose-50" title="Hapus">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Image Preview (Popup Foto Full Screen) -->
    <div id="imagePreviewModal" class="fixed inset-0 bg-slate-950/80 hidden z-[100] flex items-center justify-center p-4 no-print" onclick="hideModal('imagePreviewModal')">
        <div class="relative max-w-3xl w-full flex flex-col items-center justify-center transform transition-colors duration-300 scale-95 opacity-0" id="imagePreviewModalContainer" onclick="event.stopPropagation()">
            <button onclick="hideModal('imagePreviewModal')" class="absolute -top-12 right-0 md:-right-4 text-white hover:text-slate-300 transition-colors p-2 text-2xl" title="Tutup">
                <i class="fas fa-times"></i>
            </button>
            <img id="previewFullImage" src="" class="max-w-full max-h-[75vh] rounded-2xl object-contain shadow-2xl border border-white/10" alt="Preview Foto Full">
            <p id="previewFullCaption" class="text-white text-xs font-semibold mt-4 tracking-wider text-center bg-slate-900/60 px-4 py-2 rounded-full border border-white/5 uppercase"></p>
        </div>
    </div>

    <!-- Javascript Handlers -->
    <script>
        window.tanggalCetak = <?= json_encode($current_tanggal_cetak) ?>;
        window.printSettings = <?= json_encode([
            'tanggal' => $current_tanggal_cetak,
            'korwil_jabatan' => $korwil_jabatan,
            'korwil_nama' => $korwil_nama,
            'korwil_pangkat' => $korwil_pangkat,
            'korwil_nip' => $korwil_nip,
        ]) ?>;
    </script>
    <script src="js/admin_absensi.js"></script>
    <script src="js/admin_rekap_absensi.js?v=<?= filemtime(__DIR__ . '/js/admin_rekap_absensi.js') ?>"></script>
    <script>
        (function () {
            const holidayModal = document.getElementById('holidayModal');
            const openBtn = document.getElementById('manageHolidaysBtn');
            const closeBtn = document.getElementById('closeHolidayModalBtn');
            const syncBtn = document.getElementById('runSyncHolidaysBtn');
            const addBtn = document.getElementById('addCustomHolidayBtn');

            if (openBtn && holidayModal) {
                openBtn.addEventListener('click', () => holidayModal.classList.remove('hidden'));
            }
            if (closeBtn && holidayModal) {
                closeBtn.addEventListener('click', () => holidayModal.classList.add('hidden'));
            }
            if (holidayModal) {
                holidayModal.addEventListener('click', (e) => {
                    if (e.target === holidayModal) holidayModal.classList.add('hidden');
                });
            }

            async function postHolidayAction(params) {
                const body = new URLSearchParams(params);
                const resp = await fetch('rekap_absensi.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString()
                });
                return resp.json();
            }

            if (syncBtn) {
                syncBtn.addEventListener('click', async () => {
                    syncBtn.disabled = true;
                    syncBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyinkronkan...';
                    try {
                        const year = document.getElementById('syncHolidayYear').value;
                        const includeCuti = document.getElementById('syncIncludeCuti').checked ? '1' : '0';
                        const data = await postHolidayAction({
                            action: 'sync_indonesia_holidays',
                            year: year,
                            include_cuti: includeCuti
                        });
                        if (data.success) {
                            window.location.reload();
                        } else {
                            alert(data.error || 'Gagal menyinkronkan libur.');
                        }
                    } catch (err) {
                        alert('Terjadi kesalahan jaringan.');
                    } finally {
                        syncBtn.disabled = false;
                    }
                });
            }

            if (addBtn) {
                addBtn.addEventListener('click', async () => {
                    const dateVal = document.getElementById('customHolidayDate').value;
                    const descVal = document.getElementById('customHolidayDesc').value.trim();
                    if (!dateVal || !descVal) {
                        alert('Tanggal dan keterangan libur wajib diisi.');
                        return;
                    }
                    const data = await postHolidayAction({
                        action: 'add_holiday',
                        date: dateVal,
                        description: descVal
                    });
                    if (data.success) {
                        window.location.reload();
                    } else {
                        alert(data.error || 'Gagal menambah tanggal libur.');
                    }
                });
            }

            window.deleteHolidayDate = async function (dateStr) {
                if (!confirm('Hapus tanggal libur ' + dateStr + '?')) return;
                const data = await postHolidayAction({ action: 'delete_holiday', date: dateStr });
                if (data.success) {
                    window.location.reload();
                } else {
                    alert(data.error || 'Gagal menghapus tanggal libur.');
                }
            };
        })();
    </script>
</body>

</html>


