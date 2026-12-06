<?php
/**
 * Test: Sidebar School Logo Resolution & Fallback Logic
 */

$test_schools = ['school_001', 'school_002', 'school_003'];

echo "=== TESTING SIDEBAR LOGO RESOLUTION ===" . PHP_EOL;

foreach ($test_schools as $school_code) {
    $_SESSION['school_id'] = $school_code;
    $sidebar_school_name = 'Sekolah';
    $sidebar_school_level = '';
    $sidebar_school_logo = '';

    // Ambil info dari superadmin.db
    $saas_db_path = __DIR__ . '/../saas_data/superadmin.db';
    if (file_exists($saas_db_path)) {
        $saas_pdo = new PDO('sqlite:' . $saas_db_path);
        $stmt = $saas_pdo->prepare("SELECT school_name, school_level FROM schools WHERE school_code = ?");
        $stmt->execute([$school_code]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($res) {
            $sidebar_school_name = $res['school_name'];
            $sidebar_school_level = $res['school_level'] ?? '';
        }
    }

    // Resolusi logo dari tenant DB
    $tenant_db_file = __DIR__ . '/../saas_data/' . $school_code . '/laporan.db';
    if (file_exists($tenant_db_file)) {
        $tdb = new PDO('sqlite:' . $tenant_db_file);
        $st = $tdb->query("SELECT school_logo, school_name FROM settings LIMIT 1");
        $st_row = $st ? $st->fetch(PDO::FETCH_ASSOC) : null;
        if ($st_row && !empty($st_row['school_logo'])) {
            $raw = trim($st_row['school_logo']);
            $clean = str_starts_with($raw, '../') ? substr($raw, 3) : $raw;
            if (file_exists(__DIR__ . '/../laporan_harian/' . $clean)) {
                $sidebar_school_logo = '../' . $clean;
            } elseif (file_exists(__DIR__ . '/../' . $clean)) {
                $sidebar_school_logo = '../../' . $clean;
            } elseif (file_exists(__DIR__ . '/../laporan_harian/uploads/' . basename($clean))) {
                $sidebar_school_logo = '../uploads/' . basename($clean);
            }
        }
    }

    // Fallback Tut Wuri Handayani
    $is_fallback = false;
    if (empty($sidebar_school_logo)) {
        $tut_paths = [
            '../../assets/images/tutwuri_handayani.png' => __DIR__ . '/../assets/images/tutwuri_handayani.png',
            '../uploads/6a2522c03eee1_Logo-Tut-Wuri-Handayani-PNG-Warna.png' => __DIR__ . '/../laporan_harian/uploads/6a2522c03eee1_Logo-Tut-Wuri-Handayani-PNG-Warna.png'
        ];
        foreach ($tut_paths as $u => $p) {
            if (file_exists($p)) {
                $sidebar_school_logo = $u;
                $is_fallback = true;
                break;
            }
        }
    }

    echo "School: $school_code ($sidebar_school_name)" . PHP_EOL;
    echo "  Logo URL: $sidebar_school_logo " . ($is_fallback ? "[FALLBACK TUTWURI]" : "[CUSTOM LOGO]") . PHP_EOL;
}

echo "SIDEBAR LOGO TEST COMPLETED!" . PHP_EOL;

