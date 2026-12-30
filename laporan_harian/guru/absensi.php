<?php
// Include auth and DB logic from laporan_harian ecosystem
require_once '../config/db_connect.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'guru') {
    header('Location: ' . login_url());
    exit;
}

// Variables required by the template (mapped from laporan_harian context)
$user_id = $_SESSION['user_id'];
$fullname = $_SESSION['full_name'];
$role = $_SESSION['role'];

// Fetch Face Descriptor & exempt_foto privilege
$stmtUser = $db->prepare("SELECT face_descriptor, pending_face_descriptor, exempt_foto, exempt_foto_until FROM users WHERE id = ?");
$stmtUser->execute([$user_id]);
$userData = $stmtUser->fetch(PDO::FETCH_ASSOC) ?: [];
$registered_face_descriptor = $userData['face_descriptor'] ?? '';
$pending_face_descriptor = $userData['pending_face_descriptor'] ?? '';

// Include Attendance Core Logic (handles DB interactions, auto-pulang, etc.)
// This file sets variables like $date, $time, $late, $success, $error, $disable_absen_masuk, etc.
require_once '../utils/attendance_logic.php';

// Status wajib foto kamera dari pengaturan sekolah (dengan pengecualian privilege per guru)
$is_exempt_foto = function_exists('is_user_exempt_foto') ? is_user_exempt_foto($userData, $date) : false;
$is_wajib_foto = (($settings['wajib_foto'] ?? 0) == 1) && !$is_exempt_foto;
$school_name = resolve_tenant_school_name($db, $settings ?? null, 'Sekolah');

// ADAPTER: Ensure variables match what user_home.php HTML expects
$month_filter = date('Y-m');
$rekap_records = [];

// Fetch Attendance
$stmt = $db->prepare("SELECT * FROM attendance WHERE user_id = ? AND strftime('%Y-%m', date) = ? ORDER BY date DESC");
$stmt->execute([$user_id, $month_filter]);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $rekap_records[] = [
        'date' => $row['date'],
        'jam_masuk' => $row['jam_masuk'],
        'jam_pulang' => $row['jam_pulang'],
        'durasi' => $row['durasi'] ?? '-',
        'status' => $row['status'],
        'keterangan' => $row['keterangan'],
        'type' => 'absen'
    ];
}

// Fetch Izin & Dinas Luar
$stmtIzin = $db->prepare("SELECT * FROM izin WHERE user_id = ? AND strftime('%Y-%m', date) = ? ORDER BY date DESC");
$stmtIzin->execute([$user_id, $month_filter]);
while ($row = $stmtIzin->fetch(PDO::FETCH_ASSOC)) {
    $jenis = $row['jenis_izin'] ?? 'izin';
    $rekap_records[] = [
        'date' => $row['date'],
        'jam_masuk' => null,
        'jam_pulang' => null,
        'durasi' => '-',
        'status' => $row['status'],
        'keterangan' => $row['keterangan'],
        'jenis_izin' => $jenis,
        'type' => ($jenis === 'dinas_luar') ? 'dl' : 'izin'
    ];
}

// Sort combined records
usort($rekap_records, function ($a, $b) {
    return strtotime($b['date']) - strtotime($a['date']);
});


// Logic for Tab States
$action_type = $_SESSION['action_type'] ?? '';
$disable_absen_masuk_tab = false;
$disable_absen_pulang_tab = true;
$disable_izin_tab = false;
$disable_rekap_tab = false; // Always allow Rekap
$izin_success = false;
$izin_submitted = ($izin_exists ?? false);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'izin' && $success) {
    $izin_success = true;
}

if ($action_type === 'izin') {
    $disable_absen_masuk_tab = true;
}

if ($izin_exists) {
    $disable_absen_masuk_tab = true;
    $disable_absen_pulang_tab = true;
    $disable_izin_tab = true;
    $disable_rekap_tab = false;
} elseif ($izin_success) {
    $disable_absen_masuk_tab = true;
    $disable_absen_pulang_tab = true;
    $disable_izin_tab = true;
    $disable_rekap_tab = false;
} elseif (!$disable_absen_masuk && !$disable_absen_pulang && !$izin_submitted) {
    $disable_absen_pulang_tab = true;
    $disable_rekap_tab = false;
} elseif ($disable_absen_masuk && !$disable_absen_pulang && !$izin_submitted) {
    $disable_absen_masuk_tab = true;
    $disable_izin_tab = true;
    $disable_rekap_tab = false;
    $disable_absen_pulang_tab = false;
} elseif ($disable_absen_pulang || $izin_submitted) {
    $disable_absen_pulang_tab = true;
    $disable_absen_masuk_tab = true;
    $disable_izin_tab = true;
    $disable_rekap_tab = false;
}

$toast_message = '';
if ($izin_exists) {
    $toast_message = (($izin_today_jenis ?? '') === 'dinas_luar')
        ? 'Anda sudah mengajukan Dinas Luar (DL) hari ini.'
        : 'Anda sudah melakukan izin hari ini.';
}

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no" />
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <title>Absen App - Guru</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/leaflet@1.9.3/dist/leaflet.js"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.3/dist/leaflet.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <!-- face-api.js dimuat on-demand oleh guru_absensi.js saat tab absen dibuka & wajah terdaftar -->
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#1b6c80',
                        secondary: '#145363',
                        dark: '#131416',
                        cardBackground: '#ffffff',
                        success: '#1e7b4f',
                        danger: '#c4242a',
                        warning: '#92400e',
                        info: '#1b6c80',
                    },
                    borderRadius: {
                        'xl': '1rem',
                        '2xl': '1.5rem',
                        '3xl': '2rem',
                    }
                }
            }
        }
    </script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap');

        body {
            font-family: 'IBM Plex Sans', system-ui, -apple-system, sans-serif;
            background-color: #f5f7f6;
            color: #131416;
            -webkit-tap-highlight-color: transparent;
        }

        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }

        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }

        /* Flat Header */
        .glass-header {
            background: #ffffff;
            border-bottom: 1px solid #e4e7e9;
        }

        /* Mobile-first Segmented Control */
        .tab-segmented-container {
            background-color: #e8eceb;
            padding: 3px;
            border-radius: 6px;
            position: relative;
        }

        .tab-segment {
            position: relative;
            z-index: 10;
            font-weight: 500;
            font-size: 0.8125rem;
            min-height: 40px;
            border-radius: 6px;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .tab-segment.active {
            color: #131416;
            font-weight: 600;
        }

        .glow-success {
            border-color: #1e7b4f;
        }

        .glow-danger {
            border-color: #c4242a;
        }

        /* Map styling — compact mobile height */
        .map-container {
            height: 185px;
            border-radius: 6px;
            overflow: hidden;
            border: 1px solid #e4e7e9;
        }

        @media (min-width: 640px) {
            .map-container {
                height: 230px;
            }
        }

        /* Primary soft-teal CTA with crisp border (calm, high contrast > 7:1) */
        .btn-absen-primary {
            background-color: #e6f1f4;
            border: 1.5px solid #1b6c80;
            color: #134e5c;
            font-weight: 600;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .btn-absen-primary:hover:not(:disabled) {
            background-color: #d7eaef;
            border-color: #145363;
        }

        .btn-absen-primary:disabled {
            background-color: #f4f6f8;
            border: 1.5px solid #d6d9dc;
            color: #8a8f93;
            cursor: not-allowed;
        }

        .camera-trigger {
            border: 1px dashed #cdced1;
            background: #f9fbfb;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .camera-trigger:hover {
            background: #f0f5f6;
            border-color: #1b6c80;
        }

        /* Toast slide in/out */
        .toast {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 100000;
            width: calc(100% - 32px);
            max-width: 400px;
            animation: slideDownFade 0.4s cubic-bezier(0.16, 1, 0.3, 1) forwards, slideUpFade 0.4s cubic-bezier(0.16, 1, 0.3, 1) 3.5s forwards;
            pointer-events: none;
        }

        .toast > div {
            pointer-events: auto;
        }

        @keyframes slideDownFade {
            from {
                transform: translate(-50%, -30px);
                opacity: 0;
            }

            to {
                transform: translate(-50%, 0);
                opacity: 1;
            }
        }

        @keyframes slideUpFade {
            from {
                transform: translate(-50%, 0);
                opacity: 1;
            }

            to {
                transform: translate(-50%, -30px);
                opacity: 0;
            }
        }

        /* Circular Photo Input */
        .camera-trigger {
            border: 2px dashed #cbd5e1;
            transition: all 0.2s ease;
        }

        .camera-trigger:hover {
            border-color: #1b6c80;
            background-color: #eef2ff;
        }
    </style>
</head>

<body class="bg-slate-50 min-h-screen flex flex-col">

    <!-- Toast Notification Area -->
    <?php if ($error): ?>
        <div class="toast">
            <div class="bg-rose-50 border border-rose-200 rounded-md  p-4 flex items-center gap-3">
                <div class="w-10 h-10 bg-rose-100 rounded-md flex items-center justify-center text-rose-500 flex-shrink-0">
                    <i class="fas fa-exclamation-circle text-lg"></i>
                </div>
                <div class="flex-1">
                    <p class="text-sm font-semibold text-rose-800">Gagal</p>
                    <p class="text-xs text-rose-600"><?= htmlspecialchars($error) ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="toast">
            <div class="bg-emerald-50 border border-emerald-200 rounded-md  p-4 flex items-center gap-3">
                <div
                    class="w-10 h-10 bg-emerald-100 rounded-md flex items-center justify-center text-emerald-500 flex-shrink-0">
                    <i class="fas fa-check-circle text-lg"></i>
                </div>
                <div class="flex-1">
                    <p class="text-sm font-semibold text-emerald-800">Berhasil</p>
                    <p class="text-xs text-emerald-600"><?= htmlspecialchars($success) ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Modals (Radius warning, Loading geolocation, photo required) -->
    <!-- Radius Warning Modal -->
    <div id="radiusWarningModal"
        class="fixed inset-0 z-[100000] bg-slate-900/60  flex items-center justify-center hidden">
        <div
            class="bg-white rounded-md p-8 max-w-sm w-full mx-4 text-center shadow-2xl border border-slate-100 transform scale-100 transition-colors duration-300">
            <div class="mb-6 flex justify-center">
                <div
                    class="w-20 h-20 bg-rose-50 rounded-full flex items-center justify-center border border-rose-100 ">
                    <i class="fas fa-map-location-dot text-3xl text-rose-500"></i>
                </div>
            </div>
            <h3 class="text-xl font-bold text-slate-800 mb-2">Di Luar Jangkauan</h3>
            <p class="text-sm text-slate-500 leading-relaxed mb-6">
                Anda berada di luar radius absensi.<br>
                Jarak Anda: <span id="warningDistance" class="font-extrabold text-rose-600 text-base">0</span> meter
                dari batas sekolah.
                <span id="radiusActionHint" class="block mt-3 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-md p-2.5 hidden"></span>
            </p>
            <div class="space-y-3">
                <button type="button" id="radiusIzinBtn" onclick="switchToIzinFromRadius()"
                    class="w-full bg-[#1b6c80] hover:bg-[#145363] text-white font-bold py-3 px-4 rounded-md transition duration-200 flex items-center justify-center gap-2">
                    <i class="fas fa-envelope text-sm"></i> Ajukan Izin / Dinas Luar
                </button>
                <button type="button"
                    onclick="retryLocationFromRadius()"
                    class="w-full bg-amber-500 hover:bg-amber-600 text-white font-bold py-3 px-4 rounded-md transition duration-200 shadow-amber-500/10 flex items-center justify-center gap-2">
                    <i class="fas fa-redo-alt text-sm"></i> Cari Ulang Lokasi
                </button>
                <a href="dashboard_guru.php"
                    class="w-full bg-slate-800 hover:bg-slate-900 text-white font-semibold py-3 px-4 rounded-md transition duration-200 flex items-center justify-center gap-2">
                    <i class="fas fa-arrow-left text-sm"></i> Kembali ke Dashboard
                </a>
            </div>
        </div>
    </div>

    <!-- Geolocation Loading Modal -->
    <div id="loadingLocationModal"
        class="fixed inset-0 z-[100000] bg-slate-900/60  flex items-center justify-center hidden">
        <div
            class="bg-white rounded-md p-8 max-w-sm w-full mx-4 text-center shadow-2xl border border-slate-100 transform scale-100 transition-colors duration-300">
            <div class="mb-6 relative flex justify-center items-center h-20">
                <div class="absolute w-20 h-20 bg-[#1b6c80]/10 rounded-full "></div>
                <div class="absolute w-14 h-14 bg-[#1b6c80]/20 rounded-full "></div>
                <div
                    class="w-16 h-16 bg-[#e6f1f4] rounded-full flex items-center justify-center border border-[#b8d8e0] relative ">
                    <i class="fas fa-location-dot text-2xl text-[#1b6c80] "></i>
                </div>
            </div>
            <h3 class="text-xl font-bold text-slate-800 mb-2">Mencari Lokasi...</h3>
            <p class="text-sm text-slate-500 leading-relaxed mb-6">Mohon tunggu sebentar, sistem sedang mendeteksi
                koordinat GPS Anda.</p>
            <button onclick="window.location.reload()"
                class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold py-3 rounded-md transition duration-200 flex items-center justify-center gap-2">
                <i class="fas fa-sync-alt text-xs"></i> Refresh / Cari Lagi
            </button>
        </div>
    </div>

    <!-- Face Processing Spinner -->
    <div id="loadingSpinner"
        class="fixed inset-0 z-[105000] bg-slate-900/60  flex flex-col items-center justify-center hidden">
        <div class="bg-white rounded-md p-6 text-center shadow-2xl border border-slate-100 max-w-xs w-full mx-4 transform transition-colors duration-300">
            <div class="relative w-14 h-14 mx-auto mb-4 flex items-center justify-center">
                <div class="absolute inset-0 rounded-full border-4 border-[#b8d8e0]"></div>
                <div class="absolute inset-0 rounded-full border-4 border-[#1b6c80] border-t-transparent animate-spin"></div>
                <i class="fas fa-user-check text-[#1b6c80] text-lg"></i>
            </div>
            <p class="text-slate-800 font-bold text-sm">Mendeteksi Wajah...</p>
            <p class="text-slate-400 text-xs mt-1">Harap tidak menutup halaman ini</p>
        </div>
    </div>

    <!-- Custom Notification Modal -->
    <div id="notificationModal"
        class="fixed inset-0 z-[110000] bg-slate-900/60  flex items-center justify-center hidden">
        <div class="bg-white rounded-md p-6 max-w-sm w-full mx-4 text-center shadow-2xl border border-slate-100 transform scale-95 transition-colors duration-300"
            id="notificationContent">
            <div class="mb-4 flex justify-center">
                <div id="notificationIconContainer" class="w-16 h-16 rounded-md flex items-center justify-center">
                    <i id="notificationIcon" class="text-3xl"></i>
                </div>
            </div>
            <h3 id="notificationTitle" class="text-lg font-bold text-slate-800 mb-2">Pemberitahuan</h3>
            <p id="notificationMessage" class="text-sm text-slate-500 leading-relaxed mb-6"></p>
            <button onclick="closeNotificationModal()"
                class="w-full bg-[#1b6c80] hover:bg-[#145363] text-white font-bold text-sm py-3 rounded-md transition duration-200  ">
                Selesai
            </button>
        </div>
    </div>

    <!-- Confirmation Modal -->
    <div id="confirmModal"
        class="fixed inset-0 z-[100500] bg-slate-900/60  flex items-center justify-center hidden">
        <div class="bg-white rounded-md p-6 max-w-sm w-full mx-4 text-center shadow-2xl border border-slate-100 transform scale-95 transition-colors duration-300"
            id="confirmContent">
            <div class="mb-4 flex justify-center">
                <div id="confirmIconContainer" class="w-16 h-16 rounded-full flex items-center justify-center ">
                    <i id="confirmIcon" class="text-2xl"></i>
                </div>
            </div>
            <h3 id="confirmTitle" class="text-lg font-bold text-slate-800 mb-2">Konfirmasi</h3>
            <p id="confirmMessage" class="text-sm text-slate-500 leading-relaxed mb-6"></p>
            <div class="flex gap-3">
                <button onclick="closeConfirmModal()"
                    class="flex-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs py-3 rounded-md transition duration-200">
                    Batal
                </button>
                <button id="confirmSubmitBtn" onclick="submitConfirmedForm()"
                    class="flex-1 text-white font-bold text-xs py-3 rounded-md transition duration-200 ">
                    Ya, Kirim
                </button>
            </div>
        </div>
    </div>

    <!-- Mobile-First App Header -->
    <header class="glass-header sticky top-0 z-[999] px-3.5 py-2.5">
        <div class="max-w-lg mx-auto flex items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0 flex-1">
                <div
                    class="w-9 h-9 bg-[#e6f1f4] text-[#134e5c] border border-[#b8d8e0] rounded-full flex items-center justify-center font-semibold text-xs flex-shrink-0">
                    <?= strtoupper(substr($fullname, 0, 2)) ?>
                </div>
                <div class="min-w-0">
                    <h2 class="font-semibold text-[#131416] text-[13.5px] leading-tight truncate">
                        <?= htmlspecialchars($fullname) ?>
                    </h2>
                    <p class="text-[11.5px] text-[#595d60] truncate mt-0.5">Guru · <?= htmlspecialchars($school_name) ?></p>
                </div>
            </div>

            <div class="flex items-center gap-1 flex-shrink-0">
                <button type="button" onclick="location.reload()" aria-label="Segarkan halaman" title="Segarkan"
                    class="w-9 h-9 bg-transparent hover:bg-[#f4f6f8] text-[#595d60] hover:text-[#131416] rounded-md flex items-center justify-center transition-colors">
                    <i class="fas fa-sync-alt text-xs" aria-hidden="true"></i>
                </button>
                <a href="dashboard_guru.php" aria-label="Kembali ke dashboard" title="Dashboard"
                    class="w-9 h-9 bg-transparent hover:bg-[#f4f6f8] text-[#595d60] hover:text-[#131416] rounded-md flex items-center justify-center transition-colors">
                    <i class="fas fa-arrow-left text-xs" aria-hidden="true"></i>
                </a>
                <a href="../logout.php" aria-label="Keluar" title="Keluar"
                    class="w-9 h-9 bg-transparent hover:bg-[#ffedea] text-[#595d60] hover:text-[#831c1e] rounded-md flex items-center justify-center transition-colors">
                    <i class="fas fa-sign-out-alt text-xs" aria-hidden="true"></i>
                </a>
            </div>
        </div>
    </header>

    <!-- Main Body (Mobile-first single column) -->
    <main class="flex-1 overflow-y-auto px-3.5 py-3.5 space-y-3 max-w-lg mx-auto w-full pb-8">

        <!-- Compact Light Live Clock & Schedule Strip -->
        <section class="bg-white border border-[#e4e7e9] rounded-md px-4 py-3 flex items-center justify-between gap-3" aria-label="Waktu saat ini">
            <div>
                <h1 class="text-[26px] font-semibold tracking-tight text-[#131416] leading-none tabular-nums" id="liveClock">00:00:00</h1>
                <p class="text-[12px] text-[#595d60] mt-1.5 tabular-nums">
                    <?= date('d M Y') ?> · Masuk <?= htmlspecialchars(substr($waktuMasukSetting, 0, 5)) ?> · Pulang <?= htmlspecialchars(substr($waktuPulangSetting, 0, 5)) ?>
                </p>
            </div>
            <span class="text-[11.5px] px-2.5 py-1 rounded-full font-medium whitespace-nowrap flex-shrink-0 <?= $late ? 'bg-[#ffedea] text-[#831c1e] border border-[#fecaca]' : 'bg-[#dcfae5] text-[#04250e] border border-[#a7f3d0]' ?>">
                <?= $late ? 'Terlambat' : 'Tepat waktu' ?>
            </span>
        </section>

        <!-- Segmented Control Tab Switcher -->
        <nav class="tab-segmented-container grid grid-cols-4 gap-0.5" aria-label="Menu presensi">
            <button type="button" onclick="showTab('absen_masuk')" id="tab_absen_masuk"
                class="tab-btn tab-segment py-2 px-1 text-center <?= !$disable_absen_masuk_tab ? 'active bg-white text-[#131416]' : 'text-[#595d60] opacity-50 cursor-not-allowed' ?>"
                <?= $disable_absen_masuk_tab ? 'disabled' : '' ?>>
                Masuk
            </button>
            <button type="button" onclick="showTab('absen_pulang')" id="tab_absen_pulang"
                class="tab-btn tab-segment py-2 px-1 text-center <?= !$disable_absen_pulang_tab ? 'active bg-white text-[#131416]' : 'text-[#595d60] opacity-50 cursor-not-allowed' ?>"
                <?= $disable_absen_pulang_tab ? 'disabled' : '' ?>>
                Pulang
            </button>
            <button type="button" onclick="showTab('izin')" id="tab_izin"
                class="tab-btn tab-segment py-2 px-1 text-center <?= !$disable_izin_tab ? 'active bg-white text-[#131416]' : 'text-[#595d60] opacity-50 cursor-not-allowed' ?>"
                <?= $disable_izin_tab ? 'disabled' : '' ?>>
                Izin / DL
            </button>
            <button type="button" onclick="showTab('rekap')" id="tab_rekap"
                class="tab-btn tab-segment py-2 px-1 text-center <?= !$disable_rekap_tab ? 'active bg-white text-[#131416]' : 'text-[#595d60]' ?>">
                Rekap
            </button>
        </nav>

        <!-- Content Boxes -->
        <div class="space-y-3">

            <!-- 1. Absen Masuk -->
            <div id="absen_masuk_content" class="tab-content hidden">
                <div class="bg-white rounded-md p-3.5 border border-[#e4e7e9] space-y-3">
                    <div class="flex justify-between items-center pb-2 border-b border-[#eff1f2]">
                        <h3 class="font-semibold text-[#131416] text-sm">Absen Masuk</h3>
                        <span id="gpsStatusMasuk"
                            class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#fffbeb] text-[#92400e] border border-[#fde68a]">Mencari GPS...</span>
                    </div>

                    <form method="POST" enctype="multipart/form-data" id="absenMasukForm" class="space-y-3"
                        onsubmit="return validateForm('Masuk')">
                        <input type="hidden" name="action" value="absen_masuk">
                        <input type="hidden" name="lokasi_lat" id="lokasiLatMasuk" />
                        <input type="hidden" name="lokasi_lng" id="lokasiLngMasuk" />
                        <input type="hidden" name="foto_base64" id="fotoBase64Masuk" />

                        <!-- Map + Single Consolidated Distance Row -->
                        <div class="space-y-2">
                            <div id="mapMasuk" class="map-container"></div>
                            <div class="flex items-center justify-between bg-[#f4f6f8] border border-[#e4e7e9] rounded-md px-3 py-2 gap-2">
                                <div class="min-w-0">
                                    <label for="jarakMasuk" class="text-[12px] font-medium text-[#131416] block leading-tight">Jarak dari sekolah</label>
                                    <div class="flex items-center gap-2 text-[11px] text-[#595d60] mt-0.5">
                                        <span id="gpsInfoMasuk" class="truncate tabular-nums">Mendeteksi koordinat...</span>
                                        <button type="button" id="retryGpsMasuk" onclick="setLocation('Masuk', 0)"
                                            class="text-[#1b6c80] font-medium hover:underline hidden whitespace-nowrap flex-shrink-0">
                                            <i class="fas fa-redo mr-0.5 text-[10px]" aria-hidden="true"></i>Ulangi
                                        </button>
                                    </div>
                                </div>
                                <div class="flex items-center gap-0.5 flex-shrink-0">
                                    <input type="text" id="jarakMasuk" name="jarak" readonly
                                        class="w-[70px] text-right bg-transparent text-[13px] font-semibold text-[#131416] tabular-nums focus:outline-none" value="-" />
                                    <span class="text-[12px] text-[#595d60]">m</span>
                                </div>
                            </div>
                        </div>

                        <!-- Photo Camera Section -->
                        <?php if (!empty($registered_face_descriptor) || !$is_wajib_foto): ?>
                            <div class="space-y-1.5">
                                <div class="flex justify-between items-center gap-2">
                                    <label class="text-[12px] font-medium text-[#595d60]">Foto selfie</label>
                                    <span id="faceStatusMasuk"
                                        class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#f4f6f8] text-[#595d60] border border-[#e4e7e9]">
                                        <?= !empty($registered_face_descriptor) ? 'Wajah siap' : 'Opsional' ?>
                                    </span>
                                </div>
                                <div class="grid grid-cols-2 gap-2.5 items-stretch">
                                    <div class="camera-trigger rounded-md p-2.5 text-center cursor-pointer flex flex-col items-center justify-center min-h-[96px]"
                                        onclick="triggerCamera('fotoMasuk')">
                                        <input type="file" id="fotoMasuk" accept="image/*" capture="user" name="foto"
                                            class="hidden"
                                            onchange="previewFoto(event, 'fotoPreviewMasuk', 'fotoBase64Masuk')" />
                                        <div
                                            class="w-8 h-8 bg-[#f4f6f8] text-[#595d60] rounded-full flex items-center justify-center mb-1 border border-[#e4e7e9]">
                                            <i class="fas fa-camera text-xs" aria-hidden="true"></i>
                                        </div>
                                        <span id="cameraTriggerTextMasuk" class="text-[12px] font-medium text-[#131416] block">Ambil selfie</span>
                                        <span
                                            class="text-[11px] text-[#595d60] mt-0.5"><?= $is_wajib_foto ? 'Wajib' : 'Opsional' ?></span>
                                    </div>

                                    <div
                                        class="border border-[#e4e7e9] bg-[#f4f6f8] rounded-md overflow-hidden min-h-[96px] flex items-center justify-center relative">
                                        <img id="fotoPreviewMasuk" src="#" alt="Preview"
                                            class="w-full h-full object-cover hidden" />
                                        <div id="noFotoMasuk"
                                            class="text-[#595d60] flex flex-col items-center justify-center px-2 text-center">
                                            <i class="far fa-image text-base mb-1 opacity-60" aria-hidden="true"></i>
                                            <span class="text-[11px]">Belum ada foto</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <?php if (!empty($pending_face_descriptor)): ?>
                                <!-- Pending Approval Alert Box -->
                                <div class="bg-[#fffbeb] border border-[#fde68a] rounded-md p-3.5 space-y-2.5">
                                    <div>
                                        <h4 class="text-sm font-semibold text-[#92400e]">Menunggu persetujuan admin</h4>
                                        <p class="text-[12px] text-[#92400e] mt-0.5">Data wajah Anda sudah terekam. Hubungi admin sekolah untuk menyetujui, lalu segarkan halaman ini.</p>
                                    </div>
                                    <button type="button" onclick="window.location.reload()" 
                                        class="btn-absen-primary w-full text-[13px] min-h-[42px] rounded-md flex items-center justify-center gap-1.5">
                                        <i class="fas fa-sync-alt text-xs" aria-hidden="true"></i> Segarkan halaman
                                    </button>
                                </div>
                            <?php else: ?>
                                <!-- Not Registered Alert Box -->
                                <div class="bg-[#ffedea] border border-[#fecaca] rounded-md p-3.5 space-y-2.5">
                                    <div>
                                        <h4 class="text-sm font-semibold text-[#831c1e]">Wajah belum terdaftar</h4>
                                        <p class="text-[12px] text-[#831c1e] mt-0.5">Daftarkan wajah referensi terlebih dahulu melalui menu <a href="profil.php" class="underline font-semibold">Profil Guru</a>, simpan perubahan, lalu minta persetujuan admin.</p>
                                    </div>
                                    <a href="profil.php" 
                                        class="btn-absen-primary w-full text-[13px] min-h-[42px] rounded-md flex items-center justify-center gap-1.5">
                                        <i class="fas fa-user-cog text-xs" aria-hidden="true"></i> Daftarkan wajah
                                    </a>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <button type="submit"
                            class="btn-absen-primary w-full text-[14px] min-h-[46px] rounded-md flex items-center justify-center gap-2"
                            <?= ($disable_absen_masuk || ($is_wajib_foto && empty($registered_face_descriptor))) ? 'disabled' : '' ?>>
                            <i class="fas fa-fingerprint" aria-hidden="true"></i> Kirim Absen Masuk
                        </button>
                    </form>
                </div>
            </div>

            <!-- 2. Absen Pulang -->
            <div id="absen_pulang_content" class="tab-content hidden">
                <div class="bg-white rounded-md p-3.5 border border-[#e4e7e9] space-y-3">
                    <div class="flex justify-between items-center pb-2 border-b border-[#eff1f2]">
                        <h3 class="font-semibold text-[#131416] text-sm">Absen Pulang</h3>
                        <span
                            class="text-[11px] px-2 py-0.5 rounded-full font-medium <?= $absen_pulang_status === 'Pulang Cepat' ? 'bg-[#ffedea] text-[#831c1e] border border-[#fecaca]' : 'bg-[#dcfae5] text-[#04250e] border border-[#a7f3d0]' ?>">
                            <?= htmlspecialchars($absen_pulang_status) ?>
                        </span>
                    </div>

                    <form method="POST" enctype="multipart/form-data" id="absenPulangForm" class="space-y-3"
                        onsubmit="return validateForm('Pulang')">
                        <input type="hidden" name="action" value="absen_pulang">
                        <input type="hidden" name="lokasi_lat" id="lokasiLatPulang" />
                        <input type="hidden" name="lokasi_lng" id="lokasiLngPulang" />
                        <input type="hidden" name="foto_base64" id="fotoBase64Pulang" />

                        <div class="flex items-center justify-between text-[12px] text-[#595d60]">
                            <span>Jadwal pulang: <strong class="text-[#131416] tabular-nums"><?= htmlspecialchars(substr($waktuPulangSetting, 0, 5)) ?></strong></span>
                            <span id="gpsStatusPulang"
                                class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#fffbeb] text-[#92400e] border border-[#fde68a]">Mencari GPS...</span>
                        </div>

                        <!-- Map + Single Consolidated Distance Row -->
                        <div class="space-y-2">
                            <div id="mapPulang" class="map-container"></div>
                            <div class="flex items-center justify-between bg-[#f4f6f8] border border-[#e4e7e9] rounded-md px-3 py-2 gap-2">
                                <div class="min-w-0">
                                    <label for="jarakPulang" class="text-[12px] font-medium text-[#131416] block leading-tight">Jarak dari sekolah</label>
                                    <div class="flex items-center gap-2 text-[11px] text-[#595d60] mt-0.5">
                                        <span id="gpsInfoPulang" class="truncate tabular-nums">Mendeteksi koordinat...</span>
                                        <button type="button" id="retryGpsPulang" onclick="setLocation('Pulang', 0)"
                                            class="text-[#1b6c80] font-medium hover:underline hidden whitespace-nowrap flex-shrink-0">
                                            <i class="fas fa-redo mr-0.5 text-[10px]" aria-hidden="true"></i>Ulangi
                                        </button>
                                    </div>
                                </div>
                                <div class="flex items-center gap-0.5 flex-shrink-0">
                                    <input type="text" id="jarakPulang" name="jarak" readonly
                                        class="w-[70px] text-right bg-transparent text-[13px] font-semibold text-[#131416] tabular-nums focus:outline-none" value="-" />
                                    <span class="text-[12px] text-[#595d60]">m</span>
                                </div>
                            </div>
                        </div>

                        <!-- Photo Camera Section -->
                        <?php if (!empty($registered_face_descriptor) || !$is_wajib_foto): ?>
                            <div class="space-y-1.5">
                                <div class="flex justify-between items-center gap-2">
                                    <label class="text-[12px] font-medium text-[#595d60]">Foto selfie pulang</label>
                                    <span id="faceStatusPulang"
                                        class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#f4f6f8] text-[#595d60] border border-[#e4e7e9]">
                                        <?= !empty($registered_face_descriptor) ? 'Wajah siap' : 'Opsional' ?>
                                    </span>
                                </div>
                                <div class="grid grid-cols-2 gap-2.5 items-stretch">
                                    <div class="camera-trigger rounded-md p-2.5 text-center cursor-pointer flex flex-col items-center justify-center min-h-[96px]"
                                        onclick="triggerCamera('fotoPulang')">
                                        <input type="file" id="fotoPulang" accept="image/*" capture="user" name="foto"
                                            class="hidden"
                                            onchange="previewFoto(event, 'fotoPreviewPulang', 'fotoBase64Pulang')" />
                                        <div
                                            class="w-8 h-8 bg-[#f4f6f8] text-[#595d60] rounded-full flex items-center justify-center mb-1 border border-[#e4e7e9]">
                                            <i class="fas fa-camera text-xs" aria-hidden="true"></i>
                                        </div>
                                        <span id="cameraTriggerTextPulang" class="text-[12px] font-medium text-[#131416] block">Ambil selfie</span>
                                        <span class="text-[11px] text-[#595d60] mt-0.5"><?= $is_wajib_foto ? 'Wajib' : 'Opsional' ?></span>
                                    </div>

                                    <div
                                        class="border border-[#e4e7e9] bg-[#f4f6f8] rounded-md overflow-hidden min-h-[96px] flex items-center justify-center relative">
                                        <img id="fotoPreviewPulang" src="#" alt="Preview"
                                            class="w-full h-full object-cover hidden" />
                                        <div id="noFotoPulang"
                                            class="text-[#595d60] flex flex-col items-center justify-center px-2 text-center">
                                            <i class="far fa-image text-base mb-1 opacity-60" aria-hidden="true"></i>
                                            <span class="text-[11px]">Belum ada foto</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <?php if (!empty($pending_face_descriptor)): ?>
                                <div class="bg-[#fffbeb] border border-[#fde68a] rounded-md p-3.5 space-y-2.5">
                                    <div>
                                        <h4 class="text-sm font-semibold text-[#92400e]">Menunggu persetujuan admin</h4>
                                        <p class="text-[12px] text-[#92400e] mt-0.5">Data wajah Anda sudah terekam. Hubungi admin sekolah untuk menyetujui, lalu segarkan halaman ini.</p>
                                    </div>
                                    <button type="button" onclick="window.location.reload()" 
                                        class="btn-absen-primary w-full text-[13px] min-h-[42px] rounded-md flex items-center justify-center gap-1.5">
                                        <i class="fas fa-sync-alt text-xs" aria-hidden="true"></i> Segarkan halaman
                                    </button>
                                </div>
                            <?php else: ?>
                                <div class="bg-[#ffedea] border border-[#fecaca] rounded-md p-3.5 space-y-2.5">
                                    <div>
                                        <h4 class="text-sm font-semibold text-[#831c1e]">Wajah belum terdaftar</h4>
                                        <p class="text-[12px] text-[#831c1e] mt-0.5">Daftarkan wajah referensi terlebih dahulu melalui menu <a href="profil.php" class="underline font-semibold">Profil Guru</a>, simpan perubahan, lalu minta persetujuan admin.</p>
                                    </div>
                                    <a href="profil.php" 
                                        class="btn-absen-primary w-full text-[13px] min-h-[42px] rounded-md flex items-center justify-center gap-1.5">
                                        <i class="fas fa-user-cog text-xs" aria-hidden="true"></i> Daftarkan wajah
                                    </a>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <button type="submit"
                            class="btn-absen-primary w-full text-[14px] min-h-[46px] rounded-md flex items-center justify-center gap-2"
                            <?= ($disable_absen_pulang || ($is_wajib_foto && empty($registered_face_descriptor))) ? 'disabled' : '' ?>>
                            <i class="fas fa-fingerprint" aria-hidden="true"></i> Kirim Absen Pulang
                        </button>
                    </form>
                </div>
            </div>

            <!-- 3. Pengajuan Izin / Dinas Luar -->
            <div id="izin_content" class="tab-content hidden">
                <div class="bg-white rounded-md p-4 border border-[#e4e7e9] space-y-3.5">
                    <div class="flex justify-between items-center pb-2.5 border-b border-[#eff1f2]">
                        <h3 class="font-semibold text-[#131416] text-sm">Pengajuan Izin / DL</h3>
                        <span class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#e6f1f4] text-[#134e5c] border border-[#b8d8e0]">
                            Bebas radius
                        </span>
                    </div>

                    <?php if ($toast_message): ?>
                        <div
                            class="bg-[#e6f1f4] text-[#134e5c] rounded-md p-3 border border-[#b8d8e0] text-[12px] font-medium flex items-center gap-2">
                            <i class="fas fa-info-circle text-sm flex-shrink-0" aria-hidden="true"></i>
                            <?= htmlspecialchars($toast_message) ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data" id="izinForm" class="space-y-3.5"
                        onsubmit="return validateForm('Izin')">
                        <input type="hidden" name="action" value="izin">
                        <input type="hidden" name="lokasi_lat" id="lokasiLatIzin" />
                        <input type="hidden" name="lokasi_lng" id="lokasiLngIzin" />
                        <input type="hidden" name="foto_base64" id="fotoBase64Izin" />

                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label for="jenisIzinSelect" class="text-[12px] font-medium text-[#595d60] block mb-1">Jenis pengajuan</label>
                                <select name="jenis_izin" id="jenisIzinSelect"
                                    class="w-full px-3 h-10 bg-white border border-[#cdced1] rounded-md text-[13px] text-[#131416] focus:outline-none focus:border-[#1b6c80]">
                                    <option value="izin">Izin</option>
                                    <option value="dinas_luar">Dinas Luar (DL)</option>
                                </select>
                            </div>
                            <div>
                                <label id="labelTanggalIzin" class="text-[12px] font-medium text-[#595d60] block mb-1">Tanggal</label>
                                <input type="date" name="tanggal_izin" required
                                    class="w-full px-3 h-10 bg-white border border-[#cdced1] rounded-md text-[13px] text-[#131416] tabular-nums focus:outline-none focus:border-[#1b6c80]"
                                    value="<?= date('Y-m-d') ?>" />
                            </div>
                        </div>

                        <div>
                            <label id="labelAlasanIzin" class="text-[12px] font-medium text-[#595d60] block mb-1">Alasan / keterangan</label>
                            <textarea name="alasan_izin" id="alasanIzinInput" required
                                class="w-full px-3 py-2 bg-white border border-[#cdced1] rounded-md text-[13px] text-[#131416] focus:outline-none focus:border-[#1b6c80]"
                                rows="2" placeholder="Tuliskan detail alasan izin atau dinas luar..."></textarea>
                        </div>

                        <!-- Map + Single Consolidated Distance Row -->
                        <div class="space-y-2">
                            <div class="flex justify-between items-center">
                                <label class="text-[12px] font-medium text-[#595d60]">Lokasi sekarang</label>
                                <span id="gpsStatusIzin"
                                    class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-[#fffbeb] text-[#92400e] border border-[#fde68a]">Mencari GPS...</span>
                            </div>
                            <div id="mapIzin" class="map-container"></div>
                            <div class="flex items-center justify-between bg-[#f4f6f8] border border-[#e4e7e9] rounded-md px-3 py-2 gap-2">
                                <div class="min-w-0">
                                    <label for="jarakIzin" class="text-[12px] font-medium text-[#131416] block leading-tight">Jarak dari sekolah</label>
                                    <div class="flex items-center gap-2 text-[11px] text-[#595d60] mt-0.5">
                                        <span id="gpsInfoIzin" class="truncate tabular-nums">Mendeteksi koordinat...</span>
                                        <button type="button" id="retryGpsIzin" onclick="setLocation('Izin', 0)"
                                            class="text-[#1b6c80] font-medium hover:underline hidden whitespace-nowrap">
                                            <i class="fas fa-redo mr-0.5 text-[10px]" aria-hidden="true"></i>Ulangi
                                        </button>
                                    </div>
                                </div>
                                <div class="flex items-center gap-0.5 flex-shrink-0">
                                    <input type="text" id="jarakIzin" name="jarak" readonly
                                        class="w-[70px] text-right bg-transparent text-[13px] font-semibold text-[#131416] tabular-nums focus:outline-none" value="-" />
                                    <span class="text-[12px] text-[#595d60]">m</span>
                                </div>
                            </div>
                        </div>

                        <!-- Photo Camera Section -->
                        <div class="space-y-1.5">
                            <label class="text-[12px] font-medium text-[#595d60] block">Bukti foto dokumen</label>
                            <div class="grid grid-cols-2 gap-2.5 items-stretch">
                                <div class="camera-trigger rounded-md p-3 text-center cursor-pointer flex flex-col items-center justify-center min-h-[112px]"
                                    onclick="document.getElementById('fotoIzin').click()">
                                    <input type="file" id="fotoIzin" accept="image/*" name="foto"
                                        class="hidden"
                                        onchange="previewFoto(event, 'fotoPreviewIzin', 'fotoBase64Izin')" />
                                    <div
                                        class="w-9 h-9 bg-[#e6f1f4] text-[#1b6c80] rounded-full flex items-center justify-center mb-1.5">
                                        <i class="fas fa-camera text-sm" aria-hidden="true"></i>
                                    </div>
                                    <span class="text-[12px] font-medium text-[#131416] block">Pilih / ambil foto</span>
                                    <span
                                        class="text-[11px] text-[#595d60] mt-0.5"><?= ($settings['wajib_foto'] ?? 0) == 1 ? 'Wajib' : 'Opsional' ?></span>
                                </div>

                                <div
                                    class="border border-[#e4e7e9] bg-[#f4f6f8] rounded-md overflow-hidden min-h-[112px] flex items-center justify-center relative">
                                    <img id="fotoPreviewIzin" src="#" alt="Preview"
                                        class="w-full h-full object-cover hidden" />
                                    <div id="noFotoIzin"
                                        class="text-[#595d60] flex flex-col items-center justify-center px-2 text-center">
                                        <i class="far fa-image text-lg mb-1 opacity-60" aria-hidden="true"></i>
                                        <span class="text-[11px]">Belum ada foto</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <button type="submit" id="izinSubmitBtn"
                            class="btn-absen-primary w-full text-[14px] min-h-[46px] rounded-md flex items-center justify-center gap-2"
                            <?= $toast_message ? 'disabled' : '' ?>>
                            <i class="fas fa-paper-plane text-xs" aria-hidden="true"></i> <span id="izinSubmitLabel">Ajukan Izin Sekarang</span>
                        </button>
                    </form>
                </div>
            </div>

            <!-- 4. Rekap Absensi (Mobile card list) -->
            <div id="rekap_content" class="tab-content">
                <div class="bg-white rounded-md p-4 border border-[#e4e7e9] space-y-3">
                    <div class="flex justify-between items-center pb-2.5 border-b border-[#eff1f2]">
                        <h3 class="font-semibold text-[#131416] text-sm">Rekap bulan ini</h3>
                        <span class="text-[11.5px] text-[#595d60] font-medium tabular-nums">
                            <?= date('F Y') ?>
                        </span>
                    </div>

                    <div class="space-y-2.5">
                        <?php if (count($rekap_records) === 0): ?>
                            <div class="text-center py-8 text-[#595d60] text-[12px] border border-dashed border-[#cdced1] rounded-md">
                                Belum ada catatan absensi atau izin bulan ini.
                            </div>
                        <?php else: ?>
                            <?php foreach ($rekap_records as $record): ?>
                                <div class="bg-[#f9fbfb] rounded-md p-3 border border-[#e4e7e9] flex flex-col gap-2.5">
                                    <div class="flex justify-between items-center gap-2">
                                        <div class="flex items-center gap-2">
                                            <span class="text-[#131416] text-[12.5px] font-semibold tabular-nums">
                                                <?= date('d M Y', strtotime($record['date'] ?? '-')) ?>
                                            </span>
                                            <span class="px-2 py-0.5 text-[11px] font-medium rounded-full bg-[#e6f1f4] text-[#134e5c]">
                                                <?= ($record['type'] === 'dl') ? 'DL' : ucfirst(htmlspecialchars($record['type'] ?? '-')) ?>
                                            </span>
                                        </div>

                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-medium
                                            <?= ($record['status'] === 'Tepat Waktu') ? 'bg-[#dcfae5] text-[#04250e]' : '' ?>
                                            <?= ($record['status'] === 'Terlambat') ? 'bg-[#ffedea] text-[#831c1e]' : '' ?>
                                            <?= ($record['status'] === 'pending') ? 'bg-[#fffbeb] text-[#92400e]' : '' ?>
                                            <?= ($record['status'] === 'approved') ? 'bg-[#e6f1f4] text-[#134e5c]' : '' ?>
                                            <?= ($record['status'] === 'rejected') ? 'bg-[#f4f6f8] text-[#595d60]' : '' ?>">
                                            <?= htmlspecialchars($record['status'] ?? '-') ?>
                                        </span>
                                    </div>

                                    <?php if ($record['type'] === 'absen'): ?>
                                        <div class="grid grid-cols-3 gap-2 bg-white rounded-md p-2 border border-[#e4e7e9] text-center tabular-nums">
                                            <div>
                                                <span class="text-[11px] text-[#595d60] block">Masuk</span>
                                                <span class="text-[12.5px] font-semibold text-[#131416]"><?= htmlspecialchars($record['jam_masuk'] ?? '-') ?></span>
                                            </div>
                                            <div>
                                                <span class="text-[11px] text-[#595d60] block">Pulang</span>
                                                <span class="text-[12.5px] font-semibold text-[#131416]"><?= htmlspecialchars($record['jam_pulang'] ?? '-') ?></span>
                                            </div>
                                            <div>
                                                <span class="text-[11px] text-[#595d60] block">Durasi</span>
                                                <span class="text-[12.5px] font-semibold text-[#131416]"><?= htmlspecialchars($record['durasi'] ?? '-') ?></span>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Notes/Keterangan -->
                                    <?php if (!empty($record['keterangan'])): ?>
                                        <div
                                            class="text-[10px] text-slate-500 bg-white rounded-md p-2.5 border border-slate-100 flex items-start gap-1.5">
                                            <i class="far fa-comment-dots text-slate-400 text-xs mt-0.5"></i>
                                            <span class="font-medium"><?= htmlspecialchars($record['keterangan']) ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <!-- Config & External Scripts Area -->
    <script>
        window.ABSENSI_CONFIG = {
            registeredDescriptorStr: <?= json_encode($registered_face_descriptor ?? '') ?>,
            schoolLat: <?= $settings['latitude'] ?? -6.2 ?>,
            schoolLng: <?= $settings['longitude'] ?? 106.8 ?>,
            radiusMeters: <?= $radiusSetting ?? 100 ?>,
            wajibFoto: <?= $is_wajib_foto ? 'true' : 'false' ?>
        };
    </script>
    <script src="js/guru_absensi.js?v=<?= filemtime(__DIR__ . '/js/guru_absensi.js') ?>"></script>
</body>

</html>
