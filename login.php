<?php
/**
 * login.php — Halaman Login Terpadu Eduvay SaaS
 * Menangani semua role: superadmin, admin sekolah, guru, siswa
 */
require_once __DIR__ . '/config/tenant.php';
if (!file_exists(SUPERADMIN_DB_PATH)) {
    require_once __DIR__ . '/superadmin/config/superadmin_db.php';
}

$error = '';

// Ambil daftar sekolah aktif untuk selector
$schools = [];
if (file_exists(SUPERADMIN_DB_PATH)) {
    try {
        $sdb   = new PDO('sqlite:' . SUPERADMIN_DB_PATH);
        $stmt  = $sdb->query("SELECT school_code, school_name, school_level FROM schools WHERE status='active' ORDER BY school_name");
        $schools = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
}

// Cari path logo Tut Wuri Handayani sebagai fallback institusi
$tutwuri_candidates = [
    'assets/images/tutwuri_handayani.png',
    'assets/img/tutwuri_handayani.png',
    'assets/tutwuri_handayani.png',
    'laporan_harian/uploads/6a2522c03eee1_Logo-Tut-Wuri-Handayani-PNG-Warna.png',
    'laporan_harian/uploads/6a2522b8dac23_Logo-Tut-Wuri-Handayani-PNG-Warna.png',
];
$tutwuri_logo_path = '';
foreach ($tutwuri_candidates as $tc) {
    if (file_exists(__DIR__ . '/' . $tc)) {
        $tutwuri_logo_path = $tc;
        break;
    }
}

// Periksa ketersediaan logo masing-masing sekolah
foreach ($schools as &$s) {
    $s_logo = '';
    $tenant_db = get_school_db_path($s['school_code'], 'laporan');
    if (file_exists($tenant_db)) {
        try {
            $tdb = new PDO('sqlite:' . $tenant_db);
            $tstmt = $tdb->query("SELECT school_logo FROM settings WHERE id = 1");
            $sett = $tstmt ? $tstmt->fetch(PDO::FETCH_ASSOC) : null;
            if ($sett && !empty($sett['school_logo'])) {
                $raw = trim($sett['school_logo']);
                if (str_starts_with($raw, '../')) {
                    $raw = substr($raw, 3);
                }
                if (file_exists(__DIR__ . '/laporan_harian/' . $raw)) {
                    $s_logo = 'laporan_harian/' . $raw;
                } elseif (file_exists(__DIR__ . '/' . $raw)) {
                    $s_logo = $raw;
                }
            }
        } catch (Exception $e) {}
    }
    // Jika sekolah memiliki logo valid di disk gunakan itu, jika tidak gunakan Tut Wuri Handayani
    $s['logo_url'] = $s_logo ?: $tutwuri_logo_path;
}
unset($s);

// Tentukan school_id aktif dari URL / session / satu-satunya sekolah
$school_id = trim($_GET['school'] ?? $_SESSION['school_id'] ?? '');
if ($school_id && $school_id !== 'superadmin' && !preg_match(SCHOOL_ID_PATTERN, $school_id)) {
    $school_id = '';
}
// Jika hanya ada 1 sekolah terdaftar, pilih otomatis (kecuali mode superadmin)
if (!$school_id && count($schools) === 1) {
    $school_id = $schools[0]['school_code'];
}

// Info sekolah yang sedang dipilih & logonya
$selected_school_name = $school_id === 'superadmin' ? 'Superadmin' : '';
$selected_school_logo = '';
foreach ($schools as $s) {
    if ($s['school_code'] === $school_id) {
        $selected_school_name = $s['school_name'];
        $selected_school_logo = $s['logo_url'];
        break;
    }
}

// === PROSES LOGIN ===
// Tangani pesan dari redirect (sesi habis, akses ditolak)
$info_msg = '';
if (isset($_GET['error'])) {
    $info_msg = match($_GET['error']) {
        'session'    => 'Sesi Anda telah berakhir. Silakan login kembali.',
        'superadmin' => 'Anda harus login sebagai superadmin untuk mengakses halaman tersebut.',
        'denied'     => 'Akses ditolak. Login terlebih dahulu.',
        default      => 'Silakan login untuk melanjutkan.',
    };
}
if (isset($_GET['msg']) && $_GET['msg'] === 'logout') {
    $info_msg = 'Anda telah berhasil keluar dari sistem.';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {

    if (!verify_csrf_token()) {
        $error = 'Sesi form tidak valid atau kedaluwarsa. Silakan coba login kembali.';
    } elseif (!empty($_POST['select_account_school']) && !empty($_SESSION['pending_login'])) {
        $pending = $_SESSION['pending_login'];
        $selectedCode = trim($_POST['select_account_school']);
        if (($pending['expires'] ?? 0) < time()) {
            unset($_SESSION['pending_login']);
            $error = 'Sesi pemilihan sekolah telah berakhir. Silakan login kembali.';
        } else {
            $chosen = null;
            foreach ($pending['accounts'] ?? [] as $acc) {
                if (($acc['school_code'] ?? '') === $selectedCode) {
                    $chosen = $acc;
                    break;
                }
            }
            unset($_SESSION['pending_login']);
            if (!$chosen) {
                $error = 'Pilihan sekolah tidak valid.';
            } else {
                $remember_me = !empty($pending['remember']);
                session_regenerate_id(true);
                if ($chosen['type'] === 'superadmin') {
                    $_SESSION['superadmin_id']       = $chosen['user']['id'];
                    $_SESSION['superadmin_username'] = $chosen['user']['username'];
                    $_SESSION['superadmin_name']     = $chosen['user']['full_name'] ?? $chosen['user']['username'];
                    if ($remember_me) {
                        create_remember_cookie($chosen['user']['id'], 'superadmin');
                    }
                    try {
                        $sdbLog = new PDO('sqlite:' . SUPERADMIN_DB_PATH);
                        $sdbLog->prepare("INSERT INTO school_activity_log (school_id, action, details, ip_address) VALUES (NULL, 'superadmin_login', ?, ?)")
                            ->execute(["Login superadmin: " . $chosen['user']['username'], $_SERVER['REMOTE_ADDR'] ?? '']);
                    } catch (Exception $e) {}
                    redirect(app_url('superadmin/dashboard.php'));
                } else {
                    $_SESSION['user_id']        = $chosen['user']['id'];
                    $_SESSION['role']           = $chosen['user']['role'];
                    $_SESSION['full_name']      = $chosen['user']['full_name'];
                    $_SESSION['photo']          = $chosen['user']['profile_photo'] ?? '';
                    $_SESSION['assigned_class'] = $chosen['user']['assigned_class'] ?? '';
                    $_SESSION['school_id']      = $chosen['school_code'];
                    if ($remember_me) {
                        create_remember_cookie($chosen['user']['id'], 'tenant', $chosen['school_code']);
                    }
                    switch ($chosen['user']['role']) {
                        case 'admin': redirect(app_url('laporan_harian/admin/dashboard_admin.php'));
                        case 'guru':  redirect(app_url('laporan_harian/guru/dashboard_guru.php'));
                        case 'siswa': redirect(app_url('linum/siswa/dashboard.php'));
                        default:      redirect(app_url('laporan_harian/guru/dashboard_guru.php'));
                    }
                }
            }
        }
    } else {
    $username    = trim($_POST['username'] ?? '');
    $password    = $_POST['password'] ?? '';
    $post_school = trim($_POST['school_id'] ?? $school_id);
    $remember_me = !empty($_POST['remember_me']);

    if (!$username || !$password) {
        $error = 'Username dan password wajib diisi.';
    } else {

        $matching_accounts = [];

        // 1. Jika sekolah spesifik atau superadmin dipilih secara langsung via post_school
        if ($post_school === 'superadmin') {
            if (file_exists(SUPERADMIN_DB_PATH)) {
                try {
                    $sdb  = new PDO('sqlite:' . SUPERADMIN_DB_PATH);
                    $stmt = $sdb->prepare("SELECT * FROM superadmins WHERE LOWER(username) = LOWER(?)");
                    $stmt->execute([$username]);
                    $sa_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($sa_list as $sa) {
                        if ($sa && password_verify($password, $sa['password'])) {
                            session_regenerate_id(true);
                            $_SESSION['superadmin_id']       = $sa['id'];
                            $_SESSION['superadmin_username']  = $sa['username'];
                            $_SESSION['superadmin_name']      = $sa['full_name'] ?? $sa['username'];

                            if ($remember_me) {
                                create_remember_cookie($sa['id'], 'superadmin');
                            }

                            $sdb->prepare("INSERT INTO school_activity_log (school_id, action, details, ip_address) VALUES (NULL, 'superadmin_login', ?, ?)")
                                ->execute(["Login superadmin: $username", $_SERVER['REMOTE_ADDR'] ?? '']);

                            header('Location: ' . app_url('superadmin/dashboard.php'));
                            exit;
                        }
                    }
                } catch (Exception $e) {}
            }
        } elseif ($post_school && preg_match(SCHOOL_ID_PATTERN, $post_school)) {
            // Sekolah spesifik dipilih — pastikan sekolah aktif
            if (validate_school_access($post_school)) {
                $db_path = get_school_db_path($post_school, 'laporan');
                if (file_exists($db_path)) {
                    try {
                        $udb  = new PDO('sqlite:' . $db_path);
                        $udb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                        $stmt = $udb->prepare("SELECT * FROM users WHERE LOWER(username) = LOWER(?)");
                        $stmt->execute([$username]);
                        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

                        foreach ($users as $user) {
                            if ($user && password_verify($password, $user['password'])) {
                                session_regenerate_id(true);
                                $_SESSION['user_id']        = $user['id'];
                                $_SESSION['role']           = $user['role'];
                                $_SESSION['full_name']      = $user['full_name'];
                                $_SESSION['photo']          = $user['profile_photo'] ?? '';
                                $_SESSION['assigned_class'] = $user['assigned_class'] ?? '';
                                $_SESSION['school_id']      = $post_school;

                                if ($remember_me) {
                                    create_remember_cookie($user['id'], 'tenant', $post_school);
                                }

                                switch ($user['role']) {
                                    case 'admin': redirect(app_url('laporan_harian/admin/dashboard_admin.php'));
                                    case 'guru':  redirect(app_url('laporan_harian/guru/dashboard_guru.php'));
                                    case 'siswa': redirect(app_url('linum/siswa/dashboard.php'));
                                    default:      redirect(app_url('laporan_harian/guru/dashboard_guru.php'));
                                }
                            }
                        }
                    } catch (Exception $e) {}
                }
            }
        } else {
            // Pemindaian otomatis seluruh DB (Superadmin + Semua Tenant)
            if (file_exists(SUPERADMIN_DB_PATH)) {
                try {
                    $sdb  = new PDO('sqlite:' . SUPERADMIN_DB_PATH);
                    $stmt = $sdb->prepare("SELECT * FROM superadmins WHERE LOWER(username) = LOWER(?)");
                    $stmt->execute([$username]);
                    $sa_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($sa_list as $sa) {
                        if ($sa && password_verify($password, $sa['password'])) {
                            $matching_accounts[] = [
                                'type'        => 'superadmin',
                                'school_code' => 'superadmin',
                                'school_name' => 'Platform Superadmin',
                                'role'        => 'superadmin',
                                'full_name'   => $sa['full_name'] ?? $sa['username'],
                                'user'        => $sa
                            ];
                        }
                    }
                } catch (Exception $e) {}
            }

            $schools_map = [];
            foreach ($schools as $s) {
                $schools_map[$s['school_code']] = $s['school_name'];
            }
            $schools_to_check = array_keys($schools_map);
            if (!in_array('default', $schools_to_check)) {
                $schools_to_check[] = 'default';
            }

            foreach ($schools_to_check as $sc) {
                $db_path = get_school_db_path($sc, 'laporan');
                if (!file_exists($db_path)) continue;

                try {
                    $udb  = new PDO('sqlite:' . $db_path);
                    $udb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                    $stmt = $udb->prepare("SELECT * FROM users WHERE LOWER(username) = LOWER(?)");
                    $stmt->execute([$username]);
                    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    foreach ($users as $user) {
                        if ($user && password_verify($password, $user['password'])) {
                            $matching_accounts[] = [
                                'type'        => 'tenant',
                                'school_code' => $sc,
                                'school_name' => $schools_map[$sc] ?? ($sc === 'default' ? 'Sekolah Utama' : $sc),
                                'role'        => $user['role'],
                                'full_name'   => $user['full_name'],
                                'user'        => $user
                            ];
                        }
                    }
                } catch (Exception $e) {}
            }
        }

        if (count($matching_accounts) === 1) {
            $acc = $matching_accounts[0];
            session_regenerate_id(true);
            if ($acc['type'] === 'superadmin') {
                $_SESSION['superadmin_id']       = $acc['user']['id'];
                $_SESSION['superadmin_username']  = $acc['user']['username'];
                $_SESSION['superadmin_name']      = $acc['user']['full_name'] ?? $acc['user']['username'];

                if ($remember_me) {
                    create_remember_cookie($acc['user']['id'], 'superadmin');
                }

                try {
                    $sdbLog = new PDO('sqlite:' . SUPERADMIN_DB_PATH);
                    $sdbLog->prepare("INSERT INTO school_activity_log (school_id, action, details, ip_address) VALUES (NULL, 'superadmin_login', ?, ?)")
                        ->execute(["Login superadmin: " . $acc['user']['username'], $_SERVER['REMOTE_ADDR'] ?? '']);
                } catch (Exception $e) {}

                redirect(app_url('superadmin/dashboard.php'));
            } else {
                $_SESSION['user_id']        = $acc['user']['id'];
                $_SESSION['role']           = $acc['user']['role'];
                $_SESSION['full_name']      = $acc['user']['full_name'];
                $_SESSION['photo']          = $acc['user']['profile_photo'] ?? '';
                $_SESSION['assigned_class'] = $acc['user']['assigned_class'] ?? '';
                $_SESSION['school_id']      = $acc['school_code'];

                if ($remember_me) {
                    create_remember_cookie($acc['user']['id'], 'tenant', $acc['school_code']);
                }

                switch ($acc['user']['role']) {
                    case 'admin': redirect(app_url('laporan_harian/admin/dashboard_admin.php'));
                    case 'guru':  redirect(app_url('laporan_harian/guru/dashboard_guru.php'));
                    case 'siswa': redirect(app_url('linum/siswa/dashboard.php'));
                    default:      redirect(app_url('laporan_harian/guru/dashboard_guru.php'));
                }
            }
        } elseif (count($matching_accounts) > 1) {
            $multiple_accounts_found = $matching_accounts;
            $_SESSION['pending_login'] = [
                'username' => $username,
                'accounts' => $matching_accounts,
                'remember' => $remember_me,
                'expires'  => time() + 300,
            ];
        } else {
            $error = 'Username atau password salah.';
        }
    }
    }
}

// Jika sudah login, redirect sesuai role (hanya jika tidak sedang memilih akun)
if (empty($multiple_accounts_found)) {
    if (!empty($_SESSION['superadmin_id'])) {
        redirect(app_url('superadmin/dashboard.php'));
    }
    if (!empty($_SESSION['user_id'])) {
        $role = $_SESSION['role'] ?? '';
        if ($role === 'admin') { header('Location: laporan_harian/admin/dashboard_admin.php'); exit; }
        if ($role === 'guru')  { header('Location: laporan_harian/guru/dashboard_guru.php');   exit; }
        if ($role === 'siswa') { header('Location: linum/siswa/dashboard.php');                 exit; }
        header('Location: laporan_harian/guru/dashboard_guru.php'); exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — Eduvay Platform Sekolah</title>
    <meta name="description" content="Portal login terpadu platform manajemen sekolah Eduvay untuk administrator, guru, dan siswa.">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        // Set tema secara instan sebelum render untuk mencegah FOUC (Default: Light Mode)
        (function() {
            const savedTheme = localStorage.getItem('eduvay_theme') || 'light';
            document.documentElement.setAttribute('data-theme', savedTheme);
        })();
    </script>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        /* === TEMA LIGHT (DEFAULT) === */
        :root, html[data-theme="light"] {
            --bg: #f8fafc;
            --surface: #ffffff;
            --surface-subtle: #f1f5f9;
            --surface-hover: #e2e8f0;
            --left-bg: #f1f5f9;
            --left-border: #e2e8f0;
            --primary: #4338ca;
            --primary-hover: #3730a3;
            --primary-subtle: #eef2ff;
            --primary-border: #c7d2fe;
            --text: #0f172a;
            --text-secondary: #334155;
            --text-muted: #64748b;
            --border: #e2e8f0;
            --border-hover: #cbd5e1;
            --card-shadow: 0 4px 20px -2px rgba(15, 23, 42, 0.05), 0 2px 6px -1px rgba(15, 23, 42, 0.03);
            --logo-bg: #ffffff;
            --logo-border: #e2e8f0;
            --logo-shadow: 0 8px 24px -4px rgba(15, 23, 42, 0.08);
            --input-bg: #ffffff;
            --input-border: #cbd5e1;
            --input-focus-bg: #ffffff;
            --input-focus-border: #4338ca;
            --dropdown-bg: #ffffff;
            --dropdown-hover: #f1f5f9;
            --toggle-btn-bg: #ffffff;
            --toggle-btn-border: #e2e8f0;
            --toggle-btn-color: #475569;
            --hero-title-color: #0f172a;
            --hero-desc-color: #475569;
            --role-card-bg: #ffffff;
            --role-card-border: #e2e8f0;
            --role-card-hover-border: #c7d2fe;
            --role-card-text: #1e293b;
            --info-strip-bg: #f8fafc;
            --info-strip-border: #e2e8f0;
            --info-strip-text: #475569;
        }

        /* === TEMA DARK (OPSIONAL) === */
        html[data-theme="dark"] {
            --bg: #090d16;
            --surface: #0f172a;
            --surface-subtle: #1e293b;
            --surface-hover: #293548;
            --left-bg: #0b1120;
            --left-border: rgba(255, 255, 255, 0.06);
            --primary: #4f46e5;
            --primary-hover: #4338ca;
            --primary-subtle: rgba(79, 70, 229, 0.12);
            --primary-border: rgba(99, 102, 241, 0.25);
            --text: #f8fafc;
            --text-secondary: #cbd5e1;
            --text-muted: #94a3b8;
            --border: rgba(255, 255, 255, 0.08);
            --border-hover: rgba(255, 255, 255, 0.16);
            --card-shadow: 0 20px 40px rgba(0, 0, 0, 0.4);
            --logo-bg: #131b2e;
            --logo-border: rgba(255, 255, 255, 0.1);
            --logo-shadow: 0 12px 30px rgba(0, 0, 0, 0.5);
            --input-bg: rgba(255, 255, 255, 0.04);
            --input-border: rgba(255, 255, 255, 0.1);
            --input-focus-bg: rgba(79, 70, 229, 0.06);
            --input-focus-border: #6366f1;
            --dropdown-bg: #0f172a;
            --dropdown-hover: #1e293b;
            --toggle-btn-bg: #1e293b;
            --toggle-btn-border: rgba(255, 255, 255, 0.1);
            --toggle-btn-color: #cbd5e1;
            --hero-title-color: #f8fafc;
            --hero-desc-color: #94a3b8;
            --role-card-bg: rgba(255, 255, 255, 0.03);
            --role-card-border: rgba(255, 255, 255, 0.06);
            --role-card-hover-border: rgba(99, 102, 241, 0.3);
            --role-card-text: #cbd5e1;
            --info-strip-bg: rgba(255, 255, 255, 0.03);
            --info-strip-border: rgba(255, 255, 255, 0.06);
            --info-strip-text: #94a3b8;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #f0f7ff;
            background-image: 
                radial-gradient(ellipse 90% 60% at 50% -10%, #dbeafe 0%, rgba(219, 234, 254, 0.45) 50%, transparent 80%),
                radial-gradient(circle 380px at -8% 85%, #dbeafe 0%, rgba(224, 242, 254, 0.55) 45%, transparent 75%),
                radial-gradient(circle 340px at 108% 90%, #dbeafe 0%, rgba(219, 234, 254, 0.45) 40%, transparent 75%),
                radial-gradient(circle 280px at 110% 20%, #e0f2fe 0%, transparent 60%);
            background-attachment: fixed;
            color: var(--text);
            min-height: 100vh;
            display: flex;
            align-items: stretch;
            overflow-x: hidden;
            transition: background 0.25s ease, color 0.25s ease;
        }

        html[data-theme="dark"] body {
            background-color: #090d16;
            background-image: 
                radial-gradient(ellipse 90% 60% at 50% -10%, rgba(30, 41, 59, 0.8) 0%, transparent 80%),
                radial-gradient(circle 380px at -8% 85%, rgba(30, 41, 59, 0.6) 0%, transparent 75%),
                radial-gradient(circle 340px at 108% 90%, rgba(30, 41, 59, 0.6) 0%, transparent 75%);
        }

        /* === THEME TOGGLE BUTTON === */
        .theme-toggle-btn {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 999;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            padding: 0;
            background: #ffffff;
            border: 1px solid var(--border);
            color: var(--text-secondary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
            transition: all 0.2s ease;
        }
        .theme-toggle-btn:hover {
            border-color: var(--primary);
            color: var(--primary);
            transform: translateY(-1px);
        }
        .theme-toggle-label {
            display: none;
        }

        /* === LEFT PANEL (Branding) === */
        .left-panel {
            width: 50%;
            background: var(--left-bg);
            border-right: 1px solid var(--left-border);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 60px;
            position: relative;
            transition: background 0.25s ease, border-color 0.25s ease;
        }

        .left-content {
            position: relative;
            z-index: 2;
            text-align: center;
            max-width: 440px;
        }

        .brand-pill {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 5px 13px;
            border-radius: 20px;
            background: var(--surface);
            border: 1px solid var(--border);
            font-size: 11.5px;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 24px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.03);
            letter-spacing: 0.2px;
        }
        .brand-pill-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #10b981;
            box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.2);
        }

        .hero-logo {
            width: 76px;
            height: 76px;
            background: var(--logo-bg);
            border: 1px solid var(--logo-border);
            border-radius: 22px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 24px;
            box-shadow: var(--logo-shadow);
            transition: all 0.3s ease;
            overflow: hidden;
            position: relative;
            padding: 12px;
        }
        .hero-logo.has-image {
            background: var(--logo-bg);
            border: 1px solid var(--logo-border);
            padding: 10px;
        }
        .hero-logo-img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            filter: drop-shadow(0 2px 6px rgba(0,0,0,0.15));
            transition: transform 0.3s ease;
        }
        .hero-logo:hover .hero-logo-img {
            transform: scale(1.06);
        }

        .hero-title {
            font-size: 38px;
            font-weight: 800;
            line-height: 1.15;
            margin-bottom: 14px;
            color: var(--hero-title-color);
            letter-spacing: -0.8px;
        }
        .hero-title .brand-accent {
            color: var(--primary);
        }
        .hero-desc {
            font-size: 15px;
            color: var(--hero-desc-color);
            line-height: 1.6;
            margin-bottom: 38px;
        }

        /* Role cards desktop */
        .role-cards {
            display: flex;
            gap: 12px;
            justify-content: center;
        }
        .role-card {
            background: var(--role-card-bg);
            border: 1px solid var(--role-card-border);
            border-radius: 14px;
            padding: 14px 12px;
            text-align: center;
            width: 96px;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .role-card:hover {
            border-color: var(--role-card-hover-border);
            background: var(--surface);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px -4px rgba(15, 23, 42, 0.06);
        }
        .role-card-icon {
            font-size: 20px;
            margin-bottom: 8px;
            color: var(--primary);
        }
        .role-card-label {
            font-size: 11.5px;
            font-weight: 700;
            color: var(--role-card-text);
            letter-spacing: -0.2px;
        }

        /* Info strip desktop */
        .info-strip {
            margin-top: 36px;
            padding: 14px 20px;
            background: var(--surface);
            border: 1px solid var(--info-strip-border);
            border-radius: 14px;
            text-align: left;
            display: flex;
            align-items: center;
            gap: 14px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.02);
        }
        .info-strip-icon {
            font-size: 20px;
            color: var(--primary);
            flex-shrink: 0;
        }
        .info-strip-text {
            font-size: 12.5px;
            color: var(--info-strip-text);
            line-height: 1.55;
        }
        .info-strip-text strong {
            color: var(--text);
        }

        /* === RIGHT PANEL (Form) === */
        .right-panel {
            width: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--surface);
            padding: 60px 48px;
            transition: background 0.25s ease;
        }

        .login-box {
            width: 100%;
            max-width: 400px;
        }

        .login-header {
            margin-bottom: 30px;
        }
        .login-header h2 {
            font-size: 26px;
            font-weight: 800;
            color: var(--text);
            letter-spacing: -0.5px;
        }
        .login-header p {
            font-size: 14px;
            color: var(--text-muted);
            margin-top: 6px;
        }

        /* School Selector */
        .school-selector-wrap {
            margin-bottom: 20px;
        }
        .school-selector-label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: var(--text-muted);
            letter-spacing: 0.5px;
            text-transform: uppercase;
            margin-bottom: 8px;
        }

        .school-selector-box {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 14px;
            background: var(--surface-subtle);
            border: 1px solid var(--border);
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.2s ease;
            position: relative;
        }
        .school-selector-box:hover {
            border-color: var(--border-hover);
        }
        .school-selector-box.open {
            border-color: var(--primary);
        }

        .school-avatar-sm {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 700;
            color: white;
            flex-shrink: 0;
            background: var(--primary);
        }
        .school-selector-name {
            font-size: 13px;
            font-weight: 600;
            color: var(--text);
            flex: 1;
        }
        .school-selector-sub {
            font-size: 11px;
            color: var(--text-muted);
        }
        .school-selector-chevron {
            color: var(--text-muted);
            font-size: 12px;
            transition: transform 0.2s ease;
        }
        .school-selector-box.open .school-selector-chevron {
            transform: rotate(180deg);
        }

        .school-dropdown {
            display: none;
            position: absolute;
            top: calc(100% + 6px);
            left: 0;
            right: 0;
            background: var(--dropdown-bg);
            border: 1px solid var(--border);
            border-radius: 12px;
            overflow: hidden;
            z-index: 100;
            box-shadow: 0 16px 36px rgba(0,0,0,0.12);
            max-height: 250px;
            overflow-y: auto;
        }
        .school-dropdown.open {
            display: block;
        }
        .school-option {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 14px;
            cursor: pointer;
            transition: background 0.15s ease;
            border-bottom: 1px solid var(--border);
            font-size: 13px;
            color: var(--text);
        }
        .school-option:last-child {
            border-bottom: none;
        }
        .school-option:hover {
            background: var(--dropdown-hover);
        }
        .school-option.selected {
            background: var(--primary-subtle);
        }
        .school-option-name {
            font-weight: 600;
        }
        .school-option-code {
            font-size: 11px;
            color: var(--text-muted);
        }
        .school-option-check {
            margin-left: auto;
            color: var(--primary);
            font-size: 12px;
            display: none;
        }
        .school-option.selected .school-option-check {
            display: block;
        }

        /* Form elements */
        .form-group {
            margin-bottom: 18px;
            position: relative;
        }
        .form-label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: var(--text-muted);
            letter-spacing: 0.5px;
            text-transform: uppercase;
            margin-bottom: 8px;
        }

        .input-wrap {
            position: relative;
        }
        .input-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            font-size: 14px;
            pointer-events: none;
        }
        .form-input {
            width: 100%;
            height: 48px;
            padding: 12px 14px 12px 42px;
            background: var(--input-bg);
            border: 1.5px solid var(--input-border);
            border-radius: 11px;
            color: var(--text);
            font-family: inherit;
            font-size: 14px;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            outline: none;
        }
        .form-input:focus {
            border-color: var(--input-focus-border);
            background: var(--input-focus-bg);
            box-shadow: 0 0 0 3.5px var(--primary-subtle);
        }
        .form-input::placeholder {
            color: var(--text-muted);
            opacity: 0.8;
        }

        .toggle-pass {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: var(--text-muted);
            font-size: 14px;
            background: none;
            border: none;
            padding: 0;
            transition: color 0.2s ease;
        }
        .toggle-pass:hover {
            color: var(--text);
        }

        /* Remember me */
        .remember-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 22px;
            margin-top: -4px;
        }
        .remember-label {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            font-size: 13px;
            color: var(--text-secondary);
            cursor: pointer;
            user-select: none;
        }
        .remember-checkbox {
            appearance: none;
            -webkit-appearance: none;
            width: 17px;
            height: 17px;
            border: 1.5px solid var(--input-border);
            border-radius: 5px;
            background: var(--input-bg);
            cursor: pointer;
            position: relative;
            outline: none;
            transition: all 0.15s ease;
            display: grid;
            place-content: center;
        }
        .remember-checkbox:checked {
            background: var(--primary);
            border-color: var(--primary);
        }
        .remember-checkbox:checked::after {
            content: '';
            width: 4px;
            height: 8px;
            border: solid white;
            border-width: 0 2px 2px 0;
            transform: rotate(45deg) translate(-1px, -1px);
        }
        .remember-badge {
            font-size: 11px;
            color: var(--primary);
            background: var(--primary-subtle);
            border: 1px solid var(--primary-border);
            padding: 2px 8px;
            border-radius: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        /* Submit button */
        .btn-login {
            width: 100%;
            height: 48px;
            padding: 0 20px;
            border: none;
            border-radius: 11px;
            background: linear-gradient(180deg, #4f46e5 0%, #4338ca 100%);
            color: #ffffff;
            font-family: inherit;
            font-size: 15px;
            font-weight: 700;
            letter-spacing: -0.2px;
            cursor: pointer;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05), 0 4px 14px rgba(67, 56, 202, 0.25);
        }
        .btn-login:hover {
            background: linear-gradient(180deg, #4338ca 0%, #3730a3 100%);
            transform: translateY(-1px);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05), 0 6px 20px rgba(67, 56, 202, 0.35);
        }
        .btn-login:active {
            transform: translateY(0);
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
        }
        .btn-login:disabled {
            opacity: 0.65;
            transform: none;
            cursor: not-allowed;
            box-shadow: none;
        }

        html[data-theme="dark"] .btn-login {
            background: linear-gradient(180deg, #6366f1 0%, #4f46e5 100%);
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.2), 0 4px 14px rgba(99, 102, 241, 0.3);
        }
        html[data-theme="dark"] .btn-login:hover {
            background: linear-gradient(180deg, #4f46e5 0%, #4338ca 100%);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2), 0 6px 20px rgba(99, 102, 241, 0.4);
        }

        /* Alert error */
        .alert-error {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 14px;
            margin-bottom: 20px;
            background: #fef2f2;
            border: 1px solid #fecaca;
            border-radius: 10px;
            font-size: 13px;
            color: #b91c1c;
        }
        html[data-theme="dark"] .alert-error {
            background: rgba(239, 68, 68, 0.12);
            border-color: rgba(239, 68, 68, 0.3);
            color: #fca5a5;
        }

        /* Role hint desktop */
        .role-hint {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            margin-top: 22px;
        }
        .role-hint-label {
            font-size: 11px;
            color: var(--text-muted);
            margin-right: 4px;
            font-weight: 500;
        }
        .role-chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 16px;
            font-size: 11px;
            font-weight: 600;
            background: var(--surface-subtle);
            color: var(--text-secondary);
            border: 1px solid var(--border);
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            color: var(--text-muted);
            text-decoration: none;
            margin-top: 18px;
            transition: color 0.2s ease;
        }
        .back-link:hover {
            color: var(--text);
        }

        .spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255,255,255,0.3);
            border-top-color: white;
            border-radius: 50%;
            animation: spin 0.6s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* Hidden input */
        /* Hidden input */
        #schoolIdInput { display: none; }
        .mobile-logo-wrap { display: none; }
        .mobile-trust-badge { display: none; }

        .brand-overline {
            font-size: 11.5px;
            font-weight: 700;
            color: #64748b;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            margin-bottom: 5px;
            text-align: center;
        }

        /* =========================================
           RESPONSIVE MOBILE (Matching Mockup Image)
           ========================================= */
        @media (max-width: 900px) {
            body {
                flex-direction: column;
                overflow-x: hidden;
                overflow-y: auto;
                min-height: 100vh;
                min-height: 100dvh;
                background-color: #f0f7ff;
                background-attachment: scroll;
                display: flex;
                align-items: stretch;
                justify-content: flex-start;
                padding: 0;
                margin: 0;
            }

            .theme-toggle-btn {
                display: none !important;
            }
            .theme-toggle-label {
                display: none;
            }

            /* Sembunyikan Panel Kiri & seluruh elemen branding samping di HP */
            .left-panel,
            .role-cards,
            .hero-desc,
            .info-strip {
                display: none !important;
            }

            /* Panel Kanan Layar Penuh dengan background transparan agar gelombang pastel terlihat */
            .right-panel {
                width: 100%;
                min-height: 100vh;
                min-height: 100dvh;
                padding: 40px 24px 36px;
                background: transparent;
                display: flex;
                flex-direction: column;
                justify-content: flex-start;
                align-items: center;
                box-sizing: border-box;
            }

            .login-box {
                width: 100%;
                max-width: 390px;
                background: transparent;
                border: none;
                border-radius: 0;
                box-shadow: none;
                padding: 0;
            }

            .mobile-logo-wrap {
                display: flex;
                justify-content: center;
                margin-top: 6px;
                margin-bottom: 14px;
            }

            .mobile-logo {
                width: 68px;
                height: 68px;
                background: #ffffff;
                border: 1px solid rgba(226, 232, 240, 0.8);
                border-radius: 20px;
                display: flex;
                align-items: center;
                justify-content: center;
                box-shadow: 0 8px 24px -4px rgba(15, 23, 42, 0.08);
                padding: 10px;
                overflow: hidden;
            }
            .mobile-logo.has-image {
                padding: 8px;
            }
            .mobile-logo .hero-logo-img {
                width: 100%;
                height: 100%;
                object-fit: contain;
            }

            .login-header {
                margin-bottom: 22px;
                text-align: center;
            }
            .login-header h2 {
                font-size: 26px;
                font-weight: 800;
                color: var(--text);
                letter-spacing: -0.5px;
                margin-bottom: 5px;
            }
            .login-header p {
                font-size: 13.5px;
                color: var(--text-muted);
                margin-top: 0;
                line-height: 1.45;
            }

            .school-selector-wrap {
                margin-bottom: 18px;
            }
            .school-selector-label {
                font-size: 11px;
                font-weight: 700;
                color: #64748b;
                margin-bottom: 7px;
                letter-spacing: 0.5px;
            }
            .school-selector-box {
                background: #ffffff;
                border: 1.5px solid var(--border);
                padding: 12px 14px;
                border-radius: 14px;
                min-height: 52px;
                box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
            }
            .school-avatar-sm {
                width: 34px;
                height: 34px;
                font-size: 13px;
                border-radius: 10px;
                background: var(--primary);
            }
            .school-selector-name {
                font-size: 13.5px;
                font-weight: 700;
            }
            .school-selector-sub {
                font-size: 11px;
                color: #64748b;
            }

            .form-group {
                margin-bottom: 18px;
            }
            .form-label {
                font-size: 11px;
                font-weight: 700;
                color: #64748b;
                margin-bottom: 7px;
                letter-spacing: 0.5px;
            }
            .form-input {
                background: #ffffff;
                border: 1.5px solid var(--border);
                height: 50px;
                padding: 12px 14px 12px 42px;
                font-size: 14.5px;
                border-radius: 14px;
                box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
            }
            .input-icon {
                font-size: 14px;
                left: 14px;
                color: #64748b;
            }
            .toggle-pass {
                right: 14px;
                font-size: 14px;
                color: #64748b;
                width: 34px;
                height: 34px;
                display: flex;
                align-items: center;
                justify-content: center;
            }

            .remember-row {
                margin-bottom: 22px;
                margin-top: 2px;
            }
            .remember-label {
                font-size: 13px;
                font-weight: 600;
                color: var(--text-secondary);
                gap: 8px;
            }
            .remember-checkbox {
                width: 18px;
                height: 18px;
                border-radius: 6px;
            }
            .remember-badge {
                font-size: 11px;
                padding: 3px 9px;
                border-radius: 12px;
            }

            .btn-login {
                height: 50px;
                padding: 12px;
                font-size: 15px;
                font-weight: 700;
                border-radius: 14px;
                margin-bottom: 12px;
                background: var(--primary);
                box-shadow: 0 4px 14px rgba(67, 56, 202, 0.28);
            }

            /* HILANGKAN ELEMEN CHIP ROLE DI HP SESUAI INSTRUKSI KOTAK MERAH */
            .role-hint {
                display: none !important;
            }

            .back-link {
                margin-top: 14px;
                justify-content: center;
                display: flex;
                font-size: 13px;
                font-weight: 600;
                color: var(--text-secondary);
            }

            .mobile-trust-badge {
                display: none !important;
            }
        }
    </style>
</head>
<body>

<!-- Theme Switcher Button -->
<button type="button" id="themeToggleBtn" class="theme-toggle-btn" aria-label="Ganti Tema" title="Ganti Mode Terang / Gelap">
    <i class="fas fa-moon" id="themeToggleIcon"></i>
    <span class="theme-toggle-label" id="themeToggleText">Mode Gelap</span>
</button>

<!-- === LEFT PANEL === -->
<div class="left-panel">
    <div class="left-content">
        <div class="brand-pill">
            <span class="brand-pill-dot"></span> Eduvay Cloud SaaS
        </div>
        <div class="hero-logo <?= $selected_school_logo ? 'has-image' : '' ?>" id="heroLogo">
            <?php if ($selected_school_logo): ?>
                <img id="heroLogoImg" src="<?= htmlspecialchars($selected_school_logo) ?>" alt="Logo Sekolah" class="hero-logo-img">
            <?php else: ?>
                <i class="fas fa-graduation-cap" style="font-size:26px;color:var(--primary);"></i>
            <?php endif; ?>
        </div>

        <h1 class="hero-title">
            Satu Login<br>
            <span class="brand-accent">Semua Akses</span>
        </h1>
        <p class="hero-desc">
            Portal terpadu manajemen sekolah Eduvay untuk superadmin, kepala sekolah, guru, dan siswa.
        </p>

        <div class="role-cards">
            <div class="role-card">
                <div class="role-card-icon"><i class="fas fa-crown"></i></div>
                <div class="role-card-label">Superadmin</div>
            </div>
            <div class="role-card">
                <div class="role-card-icon"><i class="fas fa-user-tie"></i></div>
                <div class="role-card-label">Kepala Sekolah</div>
            </div>
            <div class="role-card">
                <div class="role-card-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                <div class="role-card-label">Guru</div>
            </div>
            <div class="role-card">
                <div class="role-card-icon"><i class="fas fa-graduation-cap"></i></div>
                <div class="role-card-label">Siswa</div>
            </div>
        </div>

        <div class="info-strip">
            <div class="info-strip-icon"><i class="fas fa-shield-halved"></i></div>
            <div class="info-strip-text">
                Autentikasi terpusat. Sistem otomatis <strong>mengenali akun Anda</strong> dan mengarahkan ke dashboard yang sesuai.
            </div>
        </div>
    </div>
</div>

<!-- === RIGHT PANEL === -->
<div class="right-panel">
    <div class="login-box">

        <div class="login-header">
            <div class="mobile-logo-wrap" id="mobileLogoWrap">
                <div class="mobile-logo <?= $selected_school_logo ? 'has-image' : '' ?>" id="mobileHeroLogo">
                    <?php if ($selected_school_logo): ?>
                        <img id="mobileHeroLogoImg" src="<?= htmlspecialchars($selected_school_logo) ?>" alt="Logo Sekolah" class="hero-logo-img">
                    <?php else: ?>
                        <i class="fas fa-graduation-cap" style="font-size:26px;color:var(--primary);"></i>
                    <?php endif; ?>
                </div>
            </div>
            <div class="brand-overline">SISTEM ABSENSI</div>
            <h2>Selamat Datang</h2>
            <p>Silakan login untuk melakukan absensi harian</p>
        </div>

        <?php if ($error): ?>
        <div class="alert-error">
            <i class="fas fa-circle-exclamation"></i>
            <?= htmlspecialchars($error) ?>
        </div>
        <?php elseif (!empty($info_msg)): ?>
        <div class="alert-error" style="background:var(--primary-subtle);border-color:var(--primary);color:var(--primary);">
            <i class="fas fa-circle-info"></i>
            <?= htmlspecialchars($info_msg) ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($multiple_accounts_found)): ?>
        <!-- === MODAL PILIHAN SEKOLAH JIKA TERDAPAT BEBERAPA AKUN COCOK === -->
        <div style="background:var(--surface-subtle);border:1px solid var(--border);border-radius:14px;padding:20px;margin-bottom:24px;box-shadow:var(--card-shadow);">
            <div style="text-align:center;margin-bottom:16px;">
                <div style="width:44px;height:44px;background:var(--primary-subtle);color:var(--primary);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:20px;margin:0 auto 10px;">
                    <i class="fas fa-building-columns"></i>
                </div>
                <h3 style="font-size:15px;font-weight:700;color:var(--text);">Ditemukan Akun di Beberapa Sekolah</h3>
                <p style="font-size:12px;color:var(--text-muted);margin-top:4px;line-height:1.4;">
                    Username <code style="color:var(--primary);background:var(--surface);border:1px solid var(--border);padding:2px 6px;border-radius:4px;"><?= htmlspecialchars($username) ?></code> terdaftar di beberapa sekolah. Silakan pilih lokasi sekolah yang ingin Anda buka:
                </p>
            </div>

            <div style="display:flex;flex-direction:column;gap:8px;">
                <?php foreach ($multiple_accounts_found as $acc): ?>
                <form method="POST" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="select_account_school" value="<?= htmlspecialchars($acc['school_code']) ?>">
                    <button type="submit" style="width:100%;display:flex;align-items:center;gap:12px;padding:11px 14px;background:var(--surface);border:1px solid var(--border);border-radius:10px;color:var(--text);cursor:pointer;text-align:left;transition:all 0.15s ease;" onmouseover="this.style.borderColor='var(--primary)';" onmouseout="this.style.borderColor='var(--border)';">
                        <div class="school-avatar-sm" style="flex-shrink:0;">
                            <?= strtoupper(substr($acc['school_name'], 0, 1)) ?>
                        </div>
                        <div style="flex:1;min-width:0;">
                            <div style="font-weight:700;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($acc['school_name']) ?></div>
                            <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($acc['full_name']) ?></div>
                        </div>
                        <span class="role-chip" style="font-size:10px;padding:2px 8px;"><?= ucfirst($acc['role']) ?></span>
                        <i class="fas fa-arrow-right" style="font-size:12px;color:var(--primary);"></i>
                    </button>
                </form>
                <?php endforeach; ?>
            </div>

            <a href="login.php" style="display:block;text-align:center;margin-top:14px;font-size:12px;color:var(--text-muted);text-decoration:none;">
                <i class="fas fa-rotate-left"></i> Gunakan Akun Lain
            </a>
        </div>
        <?php endif; ?>

        <form method="POST" id="loginForm" autocomplete="on" style="<?= !empty($multiple_accounts_found) ? 'display:none;' : '' ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="school_id" id="schoolIdInput" value="<?= htmlspecialchars($school_id) ?>">

            <!-- School Selector (tampil jika lebih dari 1 sekolah) -->
            <?php if (count($schools) > 1): ?>
            <div class="school-selector-wrap">
                <span class="school-selector-label"><i class="fas fa-building-columns"></i> &nbsp;Deteksi Sekolah (Otomatis)</span>
                <div class="school-selector-box" id="schoolSelectorBox" onclick="toggleSchoolDropdown()">
                    <div class="school-avatar-sm" id="selectorAvatar" style="<?= $selected_school_logo ? 'padding:2px;' : '' ?>">
                        <?php if ($selected_school_logo): ?>
                            <img src="<?= htmlspecialchars($selected_school_logo) ?>" alt="Logo" style="width:100%;height:100%;object-fit:contain;border-radius:8px;">
                        <?php else: ?>
                            <?= $school_id ? strtoupper(substr($selected_school_name ?: '?', 0, 1)) : '<i class="fas fa-building-columns" style="font-size:13px;"></i>' ?>
                        <?php endif; ?>
                    </div>
                    <div>
                        <div class="school-selector-name" id="selectorName">
                            <?= $school_id ? htmlspecialchars($selected_school_name) : 'Otomatis mendeteksi sekolah...' ?>
                        </div>
                        <div class="school-selector-sub" id="selectorCode">
                            <?= $school_id ? htmlspecialchars($school_id) : 'Cukup isi Username & Password di bawah' ?>
                        </div>
                    </div>
                    <i class="fas fa-chevron-down school-selector-chevron" id="selectorChevron"></i>

                    <div class="school-dropdown" id="schoolDropdown">
                        <?php foreach ($schools as $s): ?>
                        <div class="school-option <?= $s['school_code'] === $school_id ? 'selected' : '' ?>"
                             onclick="selectSchool('<?= htmlspecialchars($s['school_code']) ?>','<?= htmlspecialchars(addslashes($s['school_name'])) ?>','<?= htmlspecialchars(addslashes($s['logo_url'])) ?>', event)">
                            <div class="school-avatar-sm" style="width:30px;height:30px;font-size:12px;overflow:hidden;padding:2px;">
                                <?php if (!empty($s['logo_url'])): ?>
                                    <img src="<?= htmlspecialchars($s['logo_url']) ?>" alt="Logo" style="width:100%;height:100%;object-fit:contain;border-radius:6px;">
                                <?php else: ?>
                                    <?= strtoupper(substr($s['school_name'], 0, 1)) ?>
                                <?php endif; ?>
                            </div>
                            <div>
                                <div class="school-option-name"><?= htmlspecialchars($s['school_name']) ?></div>
                                <div class="school-option-code"><?= htmlspecialchars($s['school_level'] ?? '') ?> · <?= htmlspecialchars($s['school_code']) ?></div>
                            </div>
                            <i class="fas fa-check school-option-check"></i>
                        </div>
                        <?php endforeach; ?>
                        <div class="school-option <?= $school_id === 'superadmin' ? 'selected' : '' ?>" onclick="selectSchool('superadmin','Superadmin','', event)">
                            <div style="width:30px;height:30px;background:var(--surface-subtle);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:12px;flex-shrink:0;color:var(--text-muted);">
                                <i class="fas fa-user-shield"></i>
                            </div>
                            <div>
                                <div class="school-option-name">Superadmin</div>
                                <div class="school-option-code">Akun platform keseluruhan</div>
                            </div>
                            <i class="fas fa-check school-option-check"></i>
                        </div>
                    </div>
                </div>
            </div>
            <?php elseif ($school_id): ?>
            <!-- Satu sekolah — info banner -->
            <div style="display:flex;align-items:center;gap:12px;padding:11px 14px;background:var(--surface-subtle);border:1px solid var(--border);border-radius:10px;margin-bottom:18px;">
                <div class="school-avatar-sm" style="<?= $selected_school_logo ? 'padding:2px;' : '' ?>">
                    <?php if ($selected_school_logo): ?>
                        <img src="<?= htmlspecialchars($selected_school_logo) ?>" alt="Logo" style="width:100%;height:100%;object-fit:contain;border-radius:8px;">
                    <?php else: ?>
                        <?= strtoupper(substr($selected_school_name ?: '?', 0, 1)) ?>
                    <?php endif; ?>
                </div>
                <div>
                    <div style="font-size:13px;font-weight:700;color:var(--text);"><?= htmlspecialchars($selected_school_name) ?></div>
                    <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($school_id) ?></div>
                </div>
                <a href="login.php" style="margin-left:auto;font-size:12px;color:var(--text-muted);text-decoration:none;"><i class="fas fa-xmark"></i></a>
            </div>
            <?php endif; ?>

            <!-- Username -->
            <div class="form-group">
                <label class="form-label" for="username"><i class="fas fa-user"></i> &nbsp;Username</label>
                <div class="input-wrap">
                    <i class="fas fa-user input-icon"></i>
                    <input type="text" name="username" id="username" class="form-input"
                           placeholder="Masukkan username Anda"
                           value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                           autocomplete="username" required autofocus>
                </div>
            </div>

            <!-- Password -->
            <div class="form-group">
                <label class="form-label" for="password"><i class="fas fa-lock"></i> &nbsp;Password</label>
                <div class="input-wrap">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" name="password" id="password" class="form-input"
                           placeholder="••••••••••••"
                           autocomplete="current-password" required>
                    <button type="button" class="toggle-pass" onclick="togglePassword()" id="toggleBtn" aria-label="Lihat password">
                        <i class="fas fa-eye-slash" id="eyeIcon"></i>
                    </button>
                </div>
            </div>

            <!-- Remember Me -->
            <div class="remember-row">
                <label class="remember-label" for="rememberMe">
                    <input type="checkbox" name="remember_me" id="rememberMe" class="remember-checkbox" value="1" checked>
                    <span>Ingat Saya di Perangkat Ini</span>
                </label>
                <span class="remember-badge"><i class="fas fa-shield-halved"></i> 30 Hari</span>
            </div>

            <!-- Submit -->
            <button type="submit" class="btn-login" id="loginBtn">
                <i class="fas fa-arrow-right"></i> Masuk untuk Absen
            </button>
        </form>

        <!-- Role hint (Desktop Only) -->
        <div class="role-hint">
            <span class="role-hint-label">Akun:</span>
            <span class="role-chip"><i class="fas fa-crown"></i> Superadmin</span>
            <span class="role-chip"><i class="fas fa-user-tie"></i> Kepala Sekolah</span>
            <span class="role-chip"><i class="fas fa-chalkboard-teacher"></i> Guru</span>
            <span class="role-chip"><i class="fas fa-graduation-cap"></i> Siswa</span>
        </div>

        <a href="index.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Kembali ke Beranda
        </a>
    </div>
</div>

<script>
// Theme Switcher Controller (Default: Light Mode)
function initTheme() {
    const toggleBtn = document.getElementById('themeToggleBtn');
    const toggleIcon = document.getElementById('themeToggleIcon');
    const toggleText = document.getElementById('themeToggleText');
    const html = document.documentElement;

    function applyThemeUI(theme) {
        if (theme === 'dark') {
            if (toggleIcon) toggleIcon.className = 'fas fa-sun';
            if (toggleText) toggleText.textContent = 'Mode Terang';
        } else {
            if (toggleIcon) toggleIcon.className = 'fas fa-moon';
            if (toggleText) toggleText.textContent = 'Mode Gelap';
        }
    }

    const currentTheme = html.getAttribute('data-theme') || 'light';
    applyThemeUI(currentTheme);

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function() {
            const activeTheme = html.getAttribute('data-theme') || 'light';
            const nextTheme = activeTheme === 'light' ? 'dark' : 'light';
            html.setAttribute('data-theme', nextTheme);
            localStorage.setItem('eduvay_theme', nextTheme);
            applyThemeUI(nextTheme);
        });
    }
}
initTheme();

// Toggle password visibility
function togglePassword() {
    const pwd = document.getElementById('password');
    const eye = document.getElementById('eyeIcon');
    if (pwd.type === 'password') {
        pwd.type = 'text';
        eye.className = 'fas fa-eye';
    } else {
        pwd.type = 'password';
        eye.className = 'fas fa-eye-slash';
    }
}

// School dropdown
function toggleSchoolDropdown() {
    const box = document.getElementById('schoolSelectorBox');
    const dd  = document.getElementById('schoolDropdown');
    const isOpen = dd.classList.contains('open');
    dd.classList.toggle('open', !isOpen);
    box.classList.toggle('open', !isOpen);
}

function selectSchool(code, name, logoUrl, evt) {
    document.getElementById('schoolIdInput').value = code;
    document.getElementById('selectorName').textContent = name || 'Superadmin';
    document.getElementById('selectorCode').textContent = code || 'Akun platform keseluruhan';

    // Update avatar di selector box
    const avatarEl = document.getElementById('selectorAvatar');
    if (avatarEl) {
        avatarEl.textContent = '';
        if (logoUrl) {
            const img = document.createElement('img');
            img.src = logoUrl;
            img.alt = 'Logo';
            img.style.cssText = 'width:100%;height:100%;object-fit:contain;border-radius:8px;';
            avatarEl.appendChild(img);
            avatarEl.style.padding = '2px';
        } else if (name) {
            avatarEl.textContent = name.charAt(0).toUpperCase();
            avatarEl.style.padding = '';
        } else {
            avatarEl.innerHTML = '<i class="fas fa-building-columns" style="font-size:13px;"></i>';
            avatarEl.style.padding = '';
        }
    }

    // Update Hero Logo di panel kiri (desktop)
    const heroLogo = document.getElementById('heroLogo');
    if (heroLogo) {
        heroLogo.textContent = '';
        if (logoUrl) {
            const img = document.createElement('img');
            img.id = 'heroLogoImg';
            img.src = logoUrl;
            img.alt = 'Logo Sekolah';
            img.className = 'hero-logo-img';
            heroLogo.appendChild(img);
            heroLogo.classList.add('has-image');
        } else {
            heroLogo.innerHTML = '<i class="fas fa-graduation-cap" style="font-size:26px;color:var(--primary);"></i>';
            heroLogo.classList.remove('has-image');
        }
    }

    // Update Hero Logo di card mobile
    const mobileHeroLogo = document.getElementById('mobileHeroLogo');
    if (mobileHeroLogo) {
        mobileHeroLogo.textContent = '';
        if (logoUrl) {
            const img = document.createElement('img');
            img.id = 'mobileHeroLogoImg';
            img.src = logoUrl;
            img.alt = 'Logo Sekolah';
            img.className = 'hero-logo-img';
            mobileHeroLogo.appendChild(img);
            mobileHeroLogo.classList.add('has-image');
        } else {
            mobileHeroLogo.innerHTML = '<i class="fas fa-graduation-cap" style="font-size:24px;color:var(--primary);"></i>';
            mobileHeroLogo.classList.remove('has-image');
        }
    }

    // Update status selected pada daftar dropdown
    document.querySelectorAll('.school-option').forEach(el => el.classList.remove('selected'));
    const targetEl = evt ? evt.currentTarget : (window.event ? window.event.currentTarget : null);
    if (targetEl) {
        targetEl.classList.add('selected');
    }

    // Tutup dropdown
    document.getElementById('schoolDropdown')?.classList.remove('open');
    document.getElementById('schoolSelectorBox')?.classList.remove('open');
}

// Close dropdown on outside click
document.addEventListener('click', function(e) {
    const box = document.getElementById('schoolSelectorBox');
    if (box && !box.contains(e.target)) {
        document.getElementById('schoolDropdown')?.classList.remove('open');
        box.classList.remove('open');
    }
});

// Loading state on submit
document.getElementById('loginForm').addEventListener('submit', function() {
    const btn = document.getElementById('loginBtn');
    btn.innerHTML = '<span class="spinner"></span> Memeriksa akun...';
    btn.disabled = true;
});
</script>
</body>
</html>
