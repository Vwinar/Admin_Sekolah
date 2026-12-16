<?php
/**
 * API Endpoint: Lookup branding sekolah (logo & nama sekolah) berdasarkan username
 * Khusus untuk halaman login agar logo sekolah otomatis menyesuaikan username.
 *
 * Pengamanan:
 * - Rate limiting per sesi (maks. 25 request / 60 detik)
 * - Akun superadmin disembunyikan (diperlakukan seperti tidak ditemukan)
 * - Hanya mengembalikan data non-sensitif (school_name & logo_url), tanpa PII
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/../config/tenant.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Rate limiting ringan per sesi: maks 25 lookup dalam jendela 60 detik
$now = time();
$window = $_SESSION['lookup_rate_window'] ?? [];
$window = array_values(array_filter($window, static fn($ts) => ($now - (int)$ts) < 60));
if (count($window) >= 25) {
    http_response_code(429);
    echo json_encode(['found' => false, 'rate_limited' => true]);
    exit;
}
$window[] = $now;
$_SESSION['lookup_rate_window'] = $window;

$username = trim(strtolower((string)($_GET['username'] ?? '')));
if ($username === '' || strlen($username) < 2 || strlen($username) > 60) {
    echo json_encode(['found' => false]);
    exit;
}

$sdb = ensure_global_usernames_registry();
if ($sdb === null) {
    echo json_encode(['found' => false]);
    exit;
}

try {
    $stmt = $sdb->prepare("SELECT school_code FROM global_usernames WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        echo json_encode(['found' => false]);
        exit;
    }

    $schoolCode = (string)$row['school_code'];

    // Sembunyikan akun superadmin agar tidak bisa di-enumerate
    if ($schoolCode === 'superadmin') {
        echo json_encode(['found' => false]);
        exit;
    }

    $schoolName = '';
    $logoUrl = '';

    if ($schoolCode !== 'default') {
        $stSchool = $sdb->prepare("SELECT school_name, status FROM schools WHERE school_code = ? LIMIT 1");
        $stSchool->execute([$schoolCode]);
        $sInfo = $stSchool->fetch(PDO::FETCH_ASSOC);
        if (!$sInfo) {
            echo json_encode(['found' => false]);
            exit;
        }
        $schoolName = (string)$sInfo['school_name'];
    }

    // Ambil logo & fallback nama sekolah dari settings tenant
    $dbPath = get_school_db_path($schoolCode, 'laporan');
    if (file_exists($dbPath)) {
        try {
            $tdb = new PDO('sqlite:' . $dbPath);
            $tdb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $tdb->exec('PRAGMA busy_timeout = 2000');
            $sett = $tdb->query("SELECT school_name, school_logo FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
            if ($sett) {
                if ($schoolName === '' && !empty($sett['school_name'])) {
                    $schoolName = (string)$sett['school_name'];
                }
                if (!empty($sett['school_logo'])) {
                    $raw = trim((string)$sett['school_logo']);
                    if (str_starts_with($raw, '../')) {
                        $raw = substr($raw, 3);
                    }
                    $rootDir = realpath(__DIR__ . '/..');
                    if ($rootDir && file_exists($rootDir . '/laporan_harian/' . $raw)) {
                        $logoUrl = 'laporan_harian/' . $raw;
                    } elseif ($rootDir && file_exists($rootDir . '/' . $raw)) {
                        $logoUrl = $raw;
                    }
                }
            }
        } catch (Exception $e) {}
    }

    // Fallback logo Tut Wuri Handayani jika sekolah belum mengunggah logo
    if ($logoUrl === '') {
        $rootDir = realpath(__DIR__ . '/..');
        $candidates = [
            'assets/images/tutwuri_handayani.png',
            'assets/img/tutwuri_handayani.png',
            'assets/tutwuri_handayani.png',
            'laporan_harian/uploads/6a2522c03eee1_Logo-Tut-Wuri-Handayani-PNG-Warna.png',
            'laporan_harian/uploads/6a2522b8dac23_Logo-Tut-Wuri-Handayani-PNG-Warna.png',
        ];
        foreach ($candidates as $c) {
            if ($rootDir && file_exists($rootDir . '/' . $c)) {
                $logoUrl = $c;
                break;
            }
        }
    }

    echo json_encode([
        'found'       => true,
        'school_name' => $schoolName ?: 'Sekolah Terdaftar',
        'logo_url'    => $logoUrl,
    ]);
} catch (Exception $e) {
    echo json_encode(['found' => false]);
}
