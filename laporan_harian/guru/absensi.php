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

// Fetch Face Descriptor
$stmtUser = $db->prepare("SELECT face_descriptor, pending_face_descriptor FROM users WHERE id = ?");
$stmtUser->execute([$user_id]);
$userData = $stmtUser->fetch();
$registered_face_descriptor = $userData['face_descriptor'] ?? '';
$pending_face_descriptor = $userData['pending_face_descriptor'] ?? '';

// Include Attendance Core Logic (handles DB interactions, auto-pulang, etc.)
// This file sets variables like $date, $time, $late, $success, $error, $disable_absen_masuk, etc.
require_once '../utils/attendance_logic.php';

// Status wajib foto kamera dari pengaturan sekolah
$is_wajib_foto = ($settings['wajib_foto'] ?? 0) == 1;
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
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="mobile-web-app-capable" content="yes" />
    <title>Absen App - Guru</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/leaflet@1.9.3/dist/leaflet.js"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.3/dist/leaflet.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <!-- Load face-api.js from CDN -->
    <script src="https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.12/dist/face-api.js"></script>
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
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #f8fafc;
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

        /* iOS style Segmented Control */
        .tab-segmented-container {
            background-color: #f1f5f9;
            padding: 4px;
            border-radius: 9999px;
            position: relative;
        }

        .tab-segment {
            position: relative;
            z-index: 10;
            font-weight: 600;
            font-size: 0.825rem;
            transition: color 0.3s ease;
        }

        .tab-segment.active {
            color: #1b6c80;
        }

        .glow-success {
            border-color: #1e7b4f;
        }

        .glow-danger {
            box-shadow: 0 0 15px rgba(239, 68, 68, 0.2);
        }

        /* Map styling */
        .map-container {
            height: 280px;
            border-radius: 1rem;
            overflow: hidden;
            box-shadow: inset 0 2px 4px 0 rgba(0, 0, 0, 0.05);
            border: 1px solid #e2e8f0;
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
            border-color: #6366f1;
            background-color: #eef2ff;
        }
    </style>
</head>

<body class="bg-slate-50 min-h-screen flex flex-col">

    <!-- Toast Notification Area -->
    <?php if ($error): ?>
        <div class="toast">
            <div class="bg-rose-50 border border-rose-200 rounded-lg shadow-xl p-4 flex items-center gap-3">
                <div class="w-10 h-10 bg-rose-100 rounded-lg flex items-center justify-center text-rose-500 flex-shrink-0">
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
            <div class="bg-emerald-50 border border-emerald-200 rounded-lg shadow-xl p-4 flex items-center gap-3">
                <div
                    class="w-10 h-10 bg-emerald-100 rounded-lg flex items-center justify-center text-emerald-500 flex-shrink-0">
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
        class="fixed inset-0 z-[100000] bg-slate-900/60 backdrop-blur-md flex items-center justify-center hidden">
        <div
            class="bg-white rounded-lg p-8 max-w-sm w-full mx-4 text-center shadow-2xl border border-slate-100 transform scale-100 transition-all duration-300">
            <div class="mb-6 flex justify-center">
                <div
                    class="w-20 h-20 bg-rose-50 rounded-full flex items-center justify-center border border-rose-100 shadow-inner">
                    <i class="fas fa-map-location-dot text-3xl text-rose-500"></i>
                </div>
            </div>
            <h3 class="text-xl font-bold text-slate-800 mb-2">Di Luar Jangkauan</h3>
            <p class="text-sm text-slate-500 leading-relaxed mb-6">
                Anda berada di luar radius absensi.<br>
                Jarak Anda: <span id="warningDistance" class="font-extrabold text-rose-600 text-base">0</span> meter
                dari batas sekolah.
            </p>
            <div class="space-y-3">
                <button onclick="switchToIzinFromRadius()"
                    class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-4 rounded-lg transition duration-200 shadow-lg shadow-indigo-600/10 flex items-center justify-center gap-2">
                    <i class="fas fa-envelope text-sm"></i> Ajukan Izin / Dinas Luar
                </button>
                <button
                    onclick="document.getElementById('radiusWarningModal').classList.add('hidden'); setLocation('Masuk');"
                    class="w-full bg-amber-500 hover:bg-amber-600 text-white font-bold py-3 px-4 rounded-lg transition duration-200 shadow-lg shadow-amber-500/10 flex items-center justify-center gap-2">
                    <i class="fas fa-redo-alt text-sm"></i> Cari Ulang Lokasi
                </button>
                <a href="dashboard_guru.php"
                    class="w-full bg-slate-800 hover:bg-slate-900 text-white font-semibold py-3 px-4 rounded-lg transition duration-200 flex items-center justify-center gap-2">
                    <i class="fas fa-arrow-left text-sm"></i> Kembali ke Dashboard
                </a>
            </div>
        </div>
    </div>

    <!-- Geolocation Loading Modal -->
    <div id="loadingLocationModal"
        class="fixed inset-0 z-[100000] bg-slate-900/60 backdrop-blur-md flex items-center justify-center hidden">
        <div
            class="bg-white rounded-lg p-8 max-w-sm w-full mx-4 text-center shadow-2xl border border-slate-100 transform scale-100 transition-all duration-300">
            <div class="mb-6 relative flex justify-center items-center h-20">
                <div class="absolute w-20 h-20 bg-indigo-500/10 rounded-full animate-ping"></div>
                <div class="absolute w-14 h-14 bg-indigo-500/20 rounded-full animate-pulse"></div>
                <div
                    class="w-16 h-16 bg-indigo-50 rounded-full flex items-center justify-center border border-indigo-100 relative shadow-inner">
                    <i class="fas fa-location-dot text-2xl text-indigo-600 animate-bounce"></i>
                </div>
            </div>
            <h3 class="text-xl font-bold text-slate-800 mb-2">Mencari Lokasi...</h3>
            <p class="text-sm text-slate-500 leading-relaxed mb-6">Mohon tunggu sebentar, sistem sedang mendeteksi
                koordinat GPS Anda.</p>
            <button onclick="window.location.reload()"
                class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold py-3 rounded-lg transition duration-200 flex items-center justify-center gap-2">
                <i class="fas fa-sync-alt text-xs"></i> Refresh / Cari Lagi
            </button>
        </div>
    </div>

    <!-- Face Processing Spinner -->
    <div id="loadingSpinner"
        class="fixed inset-0 z-[105000] bg-slate-900/60 backdrop-blur-sm flex flex-col items-center justify-center hidden">
        <div class="bg-white rounded-2xl p-6 text-center shadow-2xl border border-slate-100 max-w-xs w-full mx-4 transform transition-all duration-300">
            <div class="relative w-14 h-14 mx-auto mb-4 flex items-center justify-center">
                <div class="absolute inset-0 rounded-full border-4 border-indigo-100"></div>
                <div class="absolute inset-0 rounded-full border-4 border-indigo-600 border-t-transparent animate-spin"></div>
                <i class="fas fa-user-check text-indigo-600 text-lg"></i>
            </div>
            <p class="text-slate-800 font-bold text-sm">Mendeteksi Wajah...</p>
            <p class="text-slate-400 text-xs mt-1">Harap tidak menutup halaman ini</p>
        </div>
    </div>

    <!-- Custom Notification Modal -->
    <div id="notificationModal"
        class="fixed inset-0 z-[110000] bg-slate-900/60 backdrop-blur-sm flex items-center justify-center hidden">
        <div class="bg-white rounded-lg p-6 max-w-sm w-full mx-4 text-center shadow-2xl border border-slate-100 transform scale-95 transition-all duration-300"
            id="notificationContent">
            <div class="mb-4 flex justify-center">
                <div id="notificationIconContainer" class="w-16 h-16 rounded-lg flex items-center justify-center">
                    <i id="notificationIcon" class="text-3xl"></i>
                </div>
            </div>
            <h3 id="notificationTitle" class="text-lg font-bold text-slate-800 mb-2">Pemberitahuan</h3>
            <p id="notificationMessage" class="text-sm text-slate-500 leading-relaxed mb-6"></p>
            <button onclick="closeNotificationModal()"
                class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm py-3 rounded-lg transition duration-200 shadow-lg shadow-indigo-600/10">
                Selesai
            </button>
        </div>
    </div>

    <!-- Confirmation Modal -->
    <div id="confirmModal"
        class="fixed inset-0 z-[100500] bg-slate-900/60 backdrop-blur-md flex items-center justify-center hidden">
        <div class="bg-white rounded-lg p-6 max-w-sm w-full mx-4 text-center shadow-2xl border border-slate-100 transform scale-95 transition-all duration-300"
            id="confirmContent">
            <div class="mb-4 flex justify-center">
                <div id="confirmIconContainer" class="w-16 h-16 rounded-full flex items-center justify-center shadow-inner">
                    <i id="confirmIcon" class="text-2xl"></i>
                </div>
            </div>
            <h3 id="confirmTitle" class="text-lg font-bold text-slate-800 mb-2">Konfirmasi</h3>
            <p id="confirmMessage" class="text-sm text-slate-500 leading-relaxed mb-6"></p>
            <div class="flex gap-3">
                <button onclick="closeConfirmModal()"
                    class="flex-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs py-3 rounded-lg transition duration-200">
                    Batal
                </button>
                <button id="confirmSubmitBtn" onclick="submitConfirmedForm()"
                    class="flex-1 text-white font-bold text-xs py-3 rounded-lg transition duration-200 shadow-lg">
                    Ya, Kirim
                </button>
            </div>
        </div>
    </div>

    <!-- App Header (Glassmorphic design) -->
    <header class="glass-header sticky top-0 z-[999] px-4 py-3">
        <div class="max-w-6xl mx-auto flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div
                    class="w-10 h-10 bg-indigo-100 text-indigo-600 rounded-lg flex items-center justify-center font-bold text-sm shadow-inner">
                    <?= strtoupper(substr($fullname, 0, 2)) ?>
                </div>
                <div>
                    <h2 class="font-bold text-slate-800 text-sm leading-tight">
                        <?= htmlspecialchars($fullname) ?>
                    </h2>
                    <span class="text-[10px] bg-indigo-50 text-indigo-700 px-2 py-0.5 rounded-lg font-semibold">Guru ·
                        <?= htmlspecialchars($school_name) ?></span>
                </div>
            </div>

            <div class="flex items-center gap-1.5">
                <button onclick="location.reload()"
                    class="w-8 h-8 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-lg flex items-center justify-center transition-colors">
                    <i class="fas fa-sync-alt text-xs"></i>
                </button>
                <a href="dashboard_guru.php"
                    class="w-8 h-8 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-lg flex items-center justify-center transition-colors">
                    <i class="fas fa-arrow-left text-xs"></i>
                </a>
                <a href="../logout.php"
                    class="w-8 h-8 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-lg flex items-center justify-center transition-colors">
                    <i class="fas fa-sign-out-alt text-xs"></i>
                </a>
            </div>
        </div>
    </header>

    <!-- Main Body (Scrollable area) -->
    <main class="flex-1 overflow-y-auto px-4 py-4 space-y-4 max-w-6xl mx-auto w-full">

        <!-- Date & Digital Live Clock Section -->
        <div
            class="bg-gradient-to-br from-indigo-950 via-indigo-900 to-slate-900 text-white rounded-lg p-6 pl-8 shadow-xl flex items-center justify-between relative overflow-hidden border border-indigo-950/30">
            <div class="relative z-10">
                <span class="text-indigo-200 text-[10px] font-bold uppercase tracking-widest flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 bg-emerald-400 rounded-lg animate-pulse"></span>
                    Jam Real-time
                </span>
                <h1 class="text-3xl font-extrabold tracking-tight font-mono text-white mt-1.5" id="liveClock">00:00:00
                </h1>
                <p class="text-xs text-indigo-100 mt-1.5 font-medium flex items-center gap-1.5">
                    <i class="far fa-calendar-alt text-indigo-300"></i>
                    <span><?= date('d M Y') ?></span>
                </p>
            </div>
            <div
                class="w-16 h-16 bg-indigo-500/10 rounded-full flex items-center justify-center border border-indigo-500/20 backdrop-blur-md relative z-10 mr-2 shadow-inner">
                <i class="fas fa-fingerprint text-2xl text-indigo-300 animate-pulse"></i>
            </div>
            <!-- Background decorative light element -->
            <div class="absolute -right-10 -bottom-10 w-32 h-32 bg-indigo-500/20 rounded-lg blur-2xl"></div>
        </div>

        <!-- iOS style Segmented Control Tab Switcher -->
        <div class="tab-segmented-container grid grid-cols-4 shadow-sm border border-slate-100">
            <button onclick="showTab('absen_masuk')" id="tab_absen_masuk"
                class="tab-btn tab-segment py-2.5 px-1 rounded-lg text-center transition-all <?= !$disable_absen_masuk_tab ? 'active bg-white text-indigo-600 shadow-sm' : 'text-slate-400 opacity-50 cursor-not-allowed' ?>"
                <?= $disable_absen_masuk_tab ? 'disabled' : '' ?>>
                Masuk
            </button>
            <button onclick="showTab('absen_pulang')" id="tab_absen_pulang"
                class="tab-btn tab-segment py-2.5 px-1 rounded-lg text-center transition-all <?= !$disable_absen_pulang_tab ? 'active bg-white text-indigo-600 shadow-sm' : 'text-slate-400 opacity-50 cursor-not-allowed' ?>"
                <?= $disable_absen_pulang_tab ? 'disabled' : '' ?>>
                Pulang
            </button>
            <button onclick="showTab('izin')" id="tab_izin"
                class="tab-btn tab-segment py-2.5 px-1 rounded-lg text-center transition-all <?= !$disable_izin_tab ? 'active bg-white text-indigo-600 shadow-sm' : 'text-slate-400 opacity-50 cursor-not-allowed' ?>"
                <?= $disable_izin_tab ? 'disabled' : '' ?>>
                Izin / DL
            </button>
            <button onclick="showTab('rekap')" id="tab_rekap"
                class="tab-btn tab-segment py-2.5 px-1 rounded-lg text-center transition-all <?= !$disable_rekap_tab ? 'active bg-white text-indigo-600 shadow-sm' : 'text-slate-400' ?>">
                Rekap
            </button>
        </div>

        <!-- Content Boxes -->
        <div class="space-y-4">

            <!-- 1. Absen Masuk -->
            <div id="absen_masuk_content" class="tab-content hidden">
                <div class="bg-white rounded-lg p-5 shadow-sm border border-slate-100 space-y-4">
                    <div class="flex justify-between items-center pb-2 border-b border-slate-50">
                        <h3 class="font-bold text-slate-800 text-sm flex items-center gap-1.5">
                            <i class="fas fa-sign-in-alt text-indigo-500"></i> Absen Masuk
                        </h3>
                        <span
                            class="text-xs px-2.5 py-0.5 rounded-lg font-semibold <?= $late ? 'bg-rose-50 text-rose-600 border border-rose-100' : 'bg-emerald-50 text-emerald-600 border border-emerald-100' ?>">
                            <?= $late ? 'Terlambat' : 'Tepat Waktu' ?>
                        </span>
                    </div>

                    <form method="POST" enctype="multipart/form-data" id="absenMasukForm" class="space-y-4"
                        onsubmit="return validateForm('Masuk')">
                        <input type="hidden" name="action" value="absen_masuk">
                        <input type="hidden" name="lokasi_lat" id="lokasiLatMasuk" />
                        <input type="hidden" name="lokasi_lng" id="lokasiLngMasuk" />
                        <input type="hidden" name="foto_base64" id="fotoBase64Masuk" />

                        <!-- Info Grid -->
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="text-[10px] font-bold text-slate-400 block mb-1">TANGGAL HARI
                                    INI</label>
                                <div
                                    class="bg-slate-50 rounded-lg px-3 py-2 text-xs font-semibold text-slate-700 border border-slate-100 flex items-center gap-2">
                                    <i class="far fa-calendar text-slate-400"></i> <?= $date ?>
                                </div>
                            </div>
                            <div>
                                <label class="text-[10px] font-bold text-slate-400 block mb-1">JAM MASUK
                                    SYSTEM</label>
                                <div
                                    class="bg-slate-50 rounded-lg px-3 py-2 text-xs font-semibold text-slate-700 border border-slate-100 flex items-center gap-2">
                                    <i class="far fa-clock text-slate-400"></i> <?= $waktuMasukSetting ?>
                                </div>
                            </div>
                        </div>

                        <!-- Map Section -->
                        <div class="space-y-1.5">
                            <div class="flex justify-between items-center">
                                <label class="text-[10px] font-bold text-slate-400 block">LOKASI GPS SEKOLAH</label>
                                <span id="gpsStatusMasuk"
                                    class="text-[10px] font-semibold text-amber-500">Mencari...</span>
                            </div>
                            <div id="mapMasuk" class="map-container"></div>
                            <div class="flex justify-between items-center text-[10px] text-slate-500 px-1">
                                <span id="gpsInfoMasuk">Mendeteksi koordinat...</span>
                                <button type="button" id="retryGpsMasuk" onclick="setLocation('Masuk', 0)"
                                    class="text-indigo-600 font-bold hover:underline hidden">
                                    <i class="fas fa-redo mr-0.5"></i>Ulangi GPS
                                </button>
                            </div>
                        </div>

                        <!-- Jarak input -->
                        <div>
                            <label class="text-[10px] font-bold text-slate-400 block mb-1">JARAK DARI SEKOLAH
                                (METER)</label>
                            <input type="text" id="jarakMasuk" name="jarak" readonly
                                class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-100 rounded-lg text-xs font-semibold text-slate-700 focus:outline-none" />
                        </div>

                        <!-- Photo Camera Section -->
                        <?php if (!empty($registered_face_descriptor) || !$is_wajib_foto): ?>
                            <div class="space-y-2">
                                <div class="flex justify-between items-center">
                                    <label class="text-[10px] font-bold text-slate-400 block">FOTO SELFIE ABSEN</label>
                                    <span id="faceStatusMasuk"
                                        class="text-[9px] font-bold px-2 py-0.5 rounded-lg bg-slate-100 text-slate-500">
                                        Face Detector: <?= !empty($registered_face_descriptor) ? 'Belum Siap' : 'Opsional' ?>
                                    </span>
                                </div>
                                <div class="grid grid-cols-2 gap-3 items-center">
                                    <div class="camera-trigger rounded-lg p-4 text-center cursor-pointer flex flex-col items-center justify-center h-32"
                                        onclick="triggerCamera('fotoMasuk')">
                                        <input type="file" id="fotoMasuk" accept="image/*" capture="user" name="foto"
                                            class="hidden"
                                            onchange="previewFoto(event, 'fotoPreviewMasuk', 'fotoBase64Masuk')" />
                                        <div
                                            class="w-10 h-10 bg-indigo-50 text-indigo-500 rounded-lg flex items-center justify-center mb-1">
                                            <i class="fas fa-camera text-base"></i>
                                        </div>
                                        <span id="cameraTriggerTextMasuk" class="text-[10px] font-bold text-slate-600 block">Ambil Selfie</span>
                                        <span
                                            class="text-[8px] text-slate-400 mt-0.5"><?= $is_wajib_foto ? 'Wajib Dilampirkan' : 'Opsional' ?></span>
                                    </div>

                                    <div
                                        class="border border-slate-100 bg-slate-50 rounded-lg overflow-hidden h-32 flex items-center justify-center relative">
                                        <img id="fotoPreviewMasuk" src="#" alt="Preview"
                                            class="w-full h-full object-cover hidden" />
                                        <div id="noFotoMasuk"
                                            class="text-slate-300 flex flex-col items-center justify-center">
                                            <i class="far fa-image text-2xl mb-1"></i>
                                            <span class="text-[9px] font-medium text-slate-400">Belum ada foto</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <?php if (!empty($pending_face_descriptor)): ?>
                                <!-- Pending Approval Alert Box -->
                                <div class="bg-amber-50 border border-amber-200 rounded-lg p-5 space-y-4 shadow-sm">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 bg-amber-100 rounded-full flex items-center justify-center text-amber-600 flex-shrink-0 animate-pulse">
                                            <i class="fas fa-clock text-lg"></i>
                                        </div>
                                        <div>
                                            <h4 class="text-sm font-bold text-amber-800">Menunggu Persetujuan Admin</h4>
                                            <p class="text-[11px] text-amber-600 leading-normal">Data wajah Anda telah terekam, namun belum disetujui oleh admin.</p>
                                        </div>
                                    </div>
                                    <div class="bg-white/60 border border-amber-100 rounded-lg p-3.5 space-y-2">
                                        <span class="text-[10px] font-bold text-amber-700 block uppercase tracking-wider">Langkah Selanjutnya:</span>
                                        <ul class="text-xs text-amber-800 space-y-2 list-none pl-0">
                                            <li class="flex items-start gap-2">
                                                <span class="w-5 h-5 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">1</span>
                                                <span class="leading-normal">Silakan hubungi <strong>Admin Sekolah</strong> untuk menyetujui pendaftaran wajah Anda.</span>
                                            </li>
                                            <li class="flex items-start gap-2">
                                                <span class="w-5 h-5 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">2</span>
                                                <span class="leading-normal">Setelah disetujui oleh admin, segarkan halaman absensi ini.</span>
                                            </li>
                                        </ul>
                                    </div>
                                    <button type="button" onclick="window.location.reload()" 
                                        class="w-full bg-amber-500 hover:bg-amber-600 text-white font-bold text-xs py-3 rounded-lg transition duration-200 shadow-md shadow-amber-500/10 flex items-center justify-center gap-1.5">
                                        <i class="fas fa-sync-alt"></i> Segarkan Halaman
                                    </button>
                                </div>
                            <?php else: ?>
                                <!-- Not Registered Alert Box -->
                                <div class="bg-rose-50 border border-rose-200 rounded-lg p-5 space-y-4 shadow-sm">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 bg-rose-100 rounded-full flex items-center justify-center text-rose-600 flex-shrink-0">
                                            <i class="fas fa-exclamation-triangle text-lg"></i>
                                        </div>
                                        <div>
                                            <h4 class="text-sm font-bold text-rose-800">Wajah Belum Terdaftar</h4>
                                            <p class="text-[11px] text-rose-600 leading-normal">Anda wajib mendaftarkan wajah terlebih dahulu sebelum dapat melakukan absensi.</p>
                                        </div>
                                    </div>
                                    <div class="bg-white/60 border border-rose-100 rounded-lg p-3.5 space-y-2">
                                        <span class="text-[10px] font-bold text-rose-700 block uppercase tracking-wider">Langkah Pendaftaran Wajah:</span>
                                        <ul class="text-xs text-rose-800 space-y-2 list-none pl-0">
                                            <li class="flex items-start gap-2">
                                                <span class="w-5 h-5 rounded-full bg-rose-100 text-rose-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">1</span>
                                                <span class="leading-normal">Pergi ke menu <a href="profil.php" class="text-indigo-600 font-bold underline hover:text-indigo-800">Profil Guru</a>.</span>
                                            </li>
                                            <li class="flex items-start gap-2">
                                                <span class="w-5 h-5 rounded-full bg-rose-100 text-rose-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">2</span>
                                                <span class="leading-normal">Klik tombol <strong>Ambil Foto Wajah</strong> lalu izinkan kamera memindai wajah Anda.</span>
                                            </li>
                                            <li class="flex items-start gap-2">
                                                <span class="w-5 h-5 rounded-full bg-rose-100 text-rose-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">3</span>
                                                <span class="leading-normal">Klik tombol <strong>Simpan Perubahan</strong> di bagian bawah halaman profil.</span>
                                            </li>
                                            <li class="flex items-start gap-2">
                                                <span class="w-5 h-5 rounded-full bg-rose-100 text-rose-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">4</span>
                                                <span class="leading-normal">Hubungi <strong>Admin Sekolah</strong> untuk memberikan persetujuan (approval) verifikasi wajah Anda.</span>
                                            </li>
                                        </ul>
                                    </div>
                                    <a href="profil.php" 
                                        class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-3 rounded-lg transition duration-200 shadow-lg shadow-indigo-600/10 flex items-center justify-center gap-1.5">
                                        <i class="fas fa-user-cog"></i> Daftarkan Wajah Sekarang
                                    </a>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <button type="submit"
                            class="w-full text-white font-bold text-xs py-3.5 rounded-lg transition duration-200 shadow-lg flex items-center justify-center gap-1.5 <?= ($disable_absen_masuk || ($is_wajib_foto && empty($registered_face_descriptor))) ? 'opacity-50 cursor-not-allowed bg-slate-400 shadow-none' : 'bg-indigo-600 hover:bg-indigo-700 shadow-indigo-600/10' ?>"
                            <?= ($disable_absen_masuk || ($is_wajib_foto && empty($registered_face_descriptor))) ? 'disabled' : '' ?>>
                            <i class="fas fa-fingerprint"></i> Kirim Absen Masuk
                        </button>
                    </form>
                </div>
            </div>

            <!-- 2. Absen Pulang -->
            <div id="absen_pulang_content" class="tab-content hidden">
                <div class="bg-white rounded-lg p-5 shadow-sm border border-slate-100 space-y-4">
                    <div class="flex justify-between items-center pb-2 border-b border-slate-50">
                        <h3 class="font-bold text-slate-800 text-sm flex items-center gap-1.5">
                            <i class="fas fa-sign-out-alt text-indigo-500"></i> Absen Pulang
                        </h3>
                        <span
                            class="text-xs px-2.5 py-0.5 rounded-lg font-semibold <?= $absen_pulang_status === 'Pulang Cepat' ? 'bg-rose-50 text-rose-600 border border-rose-100' : 'bg-emerald-50 text-emerald-600 border border-emerald-100' ?>">
                            <?= htmlspecialchars($absen_pulang_status) ?>
                        </span>
                    </div>

                    <form method="POST" enctype="multipart/form-data" id="absenPulangForm" class="space-y-4"
                        onsubmit="return validateForm('Pulang')">
                        <input type="hidden" name="action" value="absen_pulang">
                        <input type="hidden" name="lokasi_lat" id="lokasiLatPulang" />
                        <input type="hidden" name="lokasi_lng" id="lokasiLngPulang" />
                        <input type="hidden" name="foto_base64" id="fotoBase64Pulang" />

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="text-[10px] font-bold text-slate-400 block mb-1">TANGGAL HARI
                                    INI</label>
                                <div
                                    class="bg-slate-50 rounded-lg px-3 py-2 text-xs font-semibold text-slate-700 border border-slate-100 flex items-center gap-2">
                                    <i class="far fa-calendar text-slate-400"></i> <?= $date ?>
                                </div>
                            </div>
                            <div>
                                <label class="text-[10px] font-bold text-slate-400 block mb-1">JAM PULANG
                                    SYSTEM</label>
                                <div
                                    class="bg-slate-50 rounded-lg px-3 py-2 text-xs font-semibold text-slate-700 border border-slate-100 flex items-center gap-2">
                                    <i class="far fa-clock text-slate-400"></i> <?= $waktuPulangSetting ?>
                                </div>
                            </div>
                        </div>

                        <!-- Map Section -->
                        <div class="space-y-1.5">
                            <div class="flex justify-between items-center">
                                <label class="text-[10px] font-bold text-slate-400 block">LOKASI GPS SEKOLAH</label>
                                <span id="gpsStatusPulang"
                                    class="text-[10px] font-semibold text-amber-500">Mencari...</span>
                            </div>
                            <div id="mapPulang" class="map-container"></div>
                            <div class="flex justify-between items-center text-[10px] text-slate-500 px-1">
                                <span id="gpsInfoPulang">Mendeteksi koordinat...</span>
                                <button type="button" id="retryGpsPulang" onclick="setLocation('Pulang', 0)"
                                    class="text-indigo-600 font-bold hover:underline hidden">
                                    <i class="fas fa-redo mr-0.5"></i>Ulangi GPS
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="text-[10px] font-bold text-slate-400 block mb-1">JARAK DARI SEKOLAH
                                (METER)</label>
                            <input type="text" id="jarakPulang" name="jarak" readonly
                                class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-100 rounded-lg text-xs font-semibold text-slate-700 focus:outline-none" />
                        </div>

                        <!-- Photo Camera Section -->
                        <?php if (!empty($registered_face_descriptor) || !$is_wajib_foto): ?>
                            <div class="space-y-2">
                                <div class="flex justify-between items-center">
                                    <label class="text-[10px] font-bold text-slate-400 block">FOTO SELFIE PULANG</label>
                                    <span id="faceStatusPulang"
                                        class="text-[9px] font-bold px-2 py-0.5 rounded-lg bg-slate-100 text-slate-500">
                                        Face Detector: <?= !empty($registered_face_descriptor) ? 'Belum Siap' : 'Opsional' ?>
                                    </span>
                                </div>
                                <div class="grid grid-cols-2 gap-3 items-center">
                                    <div class="camera-trigger rounded-lg p-4 text-center cursor-pointer flex flex-col items-center justify-center h-32"
                                        onclick="triggerCamera('fotoPulang')">
                                        <input type="file" id="fotoPulang" accept="image/*" capture="user" name="foto"
                                            class="hidden"
                                            onchange="previewFoto(event, 'fotoPreviewPulang', 'fotoBase64Pulang')" />
                                        <div
                                            class="w-10 h-10 bg-indigo-50 text-indigo-500 rounded-lg flex items-center justify-center mb-1">
                                            <i class="fas fa-camera text-base"></i>
                                        </div>
                                        <span id="cameraTriggerTextPulang" class="text-[10px] font-bold text-slate-600 block">Ambil Selfie</span>
                                        <span class="text-[8px] text-slate-400 mt-0.5"><?= $is_wajib_foto ? 'Wajib Dilampirkan' : 'Opsional' ?></span>
                                    </div>

                                    <div
                                        class="border border-slate-100 bg-slate-50 rounded-lg overflow-hidden h-32 flex items-center justify-center relative">
                                        <img id="fotoPreviewPulang" src="#" alt="Preview"
                                            class="w-full h-full object-cover hidden" />
                                        <div id="noFotoPulang"
                                            class="text-slate-300 flex flex-col items-center justify-center">
                                            <i class="far fa-image text-2xl mb-1"></i>
                                            <span class="text-[9px] font-medium text-slate-400">Belum ada foto</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <?php if (!empty($pending_face_descriptor)): ?>
                                <!-- Pending Approval Alert Box -->
                                <div class="bg-amber-50 border border-amber-200 rounded-lg p-5 space-y-4 shadow-sm">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 bg-amber-100 rounded-full flex items-center justify-center text-amber-600 flex-shrink-0 animate-pulse">
                                            <i class="fas fa-clock text-lg"></i>
                                        </div>
                                        <div>
                                            <h4 class="text-sm font-bold text-amber-800">Menunggu Persetujuan Admin</h4>
                                            <p class="text-[11px] text-amber-600 leading-normal">Data wajah Anda telah terekam, namun belum disetujui oleh admin.</p>
                                        </div>
                                    </div>
                                    <div class="bg-white/60 border border-amber-100 rounded-lg p-3.5 space-y-2">
                                        <span class="text-[10px] font-bold text-amber-700 block uppercase tracking-wider">Langkah Selanjutnya:</span>
                                        <ul class="text-xs text-amber-800 space-y-2 list-none pl-0">
                                            <li class="flex items-start gap-2">
                                                <span class="w-5 h-5 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">1</span>
                                                <span class="leading-normal">Silakan hubungi <strong>Admin Sekolah</strong> untuk menyetujui pendaftaran wajah Anda.</span>
                                            </li>
                                            <li class="flex items-start gap-2">
                                                <span class="w-5 h-5 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">2</span>
                                                <span class="leading-normal">Setelah disetujui oleh admin, segarkan halaman absensi ini.</span>
                                            </li>
                                        </ul>
                                    </div>
                                    <button type="button" onclick="window.location.reload()" 
                                        class="w-full bg-amber-500 hover:bg-amber-600 text-white font-bold text-xs py-3 rounded-lg transition duration-200 shadow-md shadow-amber-500/10 flex items-center justify-center gap-1.5">
                                        <i class="fas fa-sync-alt"></i> Segarkan Halaman
                                    </button>
                                </div>
                            <?php else: ?>
                                <!-- Not Registered Alert Box -->
                                <div class="bg-rose-50 border border-rose-200 rounded-lg p-5 space-y-4 shadow-sm">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 bg-rose-100 rounded-full flex items-center justify-center text-rose-600 flex-shrink-0">
                                            <i class="fas fa-exclamation-triangle text-lg"></i>
                                        </div>
                                        <div>
                                            <h4 class="text-sm font-bold text-rose-800">Wajah Belum Terdaftar</h4>
                                            <p class="text-[11px] text-rose-600 leading-normal">Anda wajib mendaftarkan wajah terlebih dahulu sebelum dapat melakukan absensi.</p>
                                        </div>
                                    </div>
                                    <div class="bg-white/60 border border-rose-100 rounded-lg p-3.5 space-y-2">
                                        <span class="text-[10px] font-bold text-rose-700 block uppercase tracking-wider">Langkah Pendaftaran Wajah:</span>
                                        <ul class="text-xs text-rose-800 space-y-2 list-none pl-0">
                                            <li class="flex items-start gap-2">
                                                <span class="w-5 h-5 rounded-full bg-rose-100 text-rose-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">1</span>
                                                <span class="leading-normal">Pergi ke menu <a href="profil.php" class="text-indigo-600 font-bold underline hover:text-indigo-800">Profil Guru</a>.</span>
                                            </li>
                                            <li class="flex items-start gap-2">
                                                <span class="w-5 h-5 rounded-full bg-rose-100 text-rose-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">2</span>
                                                <span class="leading-normal">Klik tombol <strong>Ambil Foto Wajah</strong> lalu izinkan kamera memindai wajah Anda.</span>
                                            </li>
                                            <li class="flex items-start gap-2">
                                                <span class="w-5 h-5 rounded-full bg-rose-100 text-rose-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">3</span>
                                                <span class="leading-normal">Klik tombol <strong>Simpan Perubahan</strong> di bagian bawah halaman profil.</span>
                                            </li>
                                            <li class="flex items-start gap-2">
                                                <span class="w-5 h-5 rounded-full bg-rose-100 text-rose-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">4</span>
                                                <span class="leading-normal">Hubungi <strong>Admin Sekolah</strong> untuk memberikan persetujuan (approval) verifikasi wajah Anda.</span>
                                            </li>
                                        </ul>
                                    </div>
                                    <a href="profil.php" 
                                        class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-3 rounded-lg transition duration-200 shadow-lg shadow-indigo-600/10 flex items-center justify-center gap-1.5">
                                        <i class="fas fa-user-cog"></i> Daftarkan Wajah Sekarang
                                    </a>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <button type="submit"
                            class="w-full text-white font-bold text-xs py-3.5 rounded-lg transition duration-200 shadow-lg flex items-center justify-center gap-1.5 <?= ($disable_absen_pulang || ($is_wajib_foto && empty($registered_face_descriptor))) ? 'opacity-50 cursor-not-allowed bg-slate-400 shadow-none' : 'bg-indigo-600 hover:bg-indigo-700 shadow-indigo-600/10' ?>"
                            <?= ($disable_absen_pulang || ($is_wajib_foto && empty($registered_face_descriptor))) ? 'disabled' : '' ?>>
                            <i class="fas fa-fingerprint"></i> Kirim Absen Pulang
                        </button>
                    </form>
                </div>
            </div>

            <!-- 3. Pengajuan Izin / Dinas Luar -->
            <div id="izin_content" class="tab-content hidden">
                <div class="bg-white rounded-lg p-5 shadow-sm border border-slate-100 space-y-4">
                    <div class="flex justify-between items-center pb-2 border-b border-slate-50">
                        <h3 class="font-bold text-slate-800 text-sm flex items-center gap-1.5">
                            <i class="fas fa-envelope text-indigo-500"></i> Pengajuan Izin / Dinas Luar
                        </h3>
                        <span class="text-[9px] font-bold px-2 py-0.5 rounded-lg bg-teal-50 text-teal-700 border border-teal-100">
                            Bebas Radius
                        </span>
                    </div>

                    <?php if ($toast_message): ?>
                        <div
                            class="bg-indigo-50 text-indigo-700 rounded-lg p-3 border border-indigo-100 text-xs font-semibold flex items-center gap-2">
                            <i class="fas fa-info-circle text-sm flex-shrink-0"></i>
                            <?= htmlspecialchars($toast_message) ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data" id="izinForm" class="space-y-4"
                        onsubmit="return validateForm('Izin')">
                        <input type="hidden" name="action" value="izin">
                        <input type="hidden" name="lokasi_lat" id="lokasiLatIzin" />
                        <input type="hidden" name="lokasi_lng" id="lokasiLngIzin" />
                        <input type="hidden" name="foto_base64" id="fotoBase64Izin" />

                        <div>
                            <label class="text-[10px] font-bold text-slate-400 block mb-1">JENIS PENGAJUAN</label>
                            <select name="jenis_izin" id="jenisIzinSelect"
                                class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-indigo-500 transition-colors">
                                <option value="izin">Izin</option>
                                <option value="dinas_luar">Dinas Luar (DL)</option>
                            </select>
                            <p class="text-[10px] text-slate-400 mt-1">Izin maupun Dinas Luar dapat diajukan dari luar radius sekolah.</p>
                        </div>

                        <div>
                            <label id="labelTanggalIzin" class="text-[10px] font-bold text-slate-400 block mb-1">TANGGAL IZIN</label>
                            <div class="relative">
                                <input type="date" name="tanggal_izin" required
                                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-indigo-500 transition-colors"
                                    value="<?= date('Y-m-d') ?>" />
                            </div>
                        </div>

                        <div>
                            <label id="labelAlasanIzin" class="text-[10px] font-bold text-slate-400 block mb-1">ALASAN / KETERANGAN
                                IZIN</label>
                            <textarea name="alasan_izin" id="alasanIzinInput" required
                                class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-lg text-xs font-medium text-slate-700 focus:outline-none focus:border-indigo-500 transition-colors"
                                rows="3" placeholder="Tuliskan detail alasan izin Anda..."></textarea>
                        </div>

                        <!-- Map Section -->
                        <div class="space-y-1.5">
                            <div class="flex justify-between items-center">
                                <label class="text-[10px] font-bold text-slate-400 block">LOKASI GPS
                                    SEKARANG</label>
                                <span id="gpsStatusIzin"
                                    class="text-[10px] font-semibold text-amber-500">Mencari...</span>
                            </div>
                            <div id="mapIzin" class="map-container"></div>
                            <div class="flex justify-between items-center text-[10px] text-slate-500 px-1">
                                <span id="gpsInfoIzin">Mendeteksi koordinat...</span>
                                <button type="button" id="retryGpsIzin" onclick="setLocation('Izin', 0)"
                                    class="text-indigo-600 font-bold hover:underline hidden">
                                    <i class="fas fa-redo mr-0.5"></i>Ulangi GPS
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="text-[10px] font-bold text-slate-400 block mb-1">JARAK DARI SEKOLAH
                                (METER)</label>
                            <input type="text" id="jarakIzin" name="jarak" readonly
                                class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-100 rounded-lg text-xs font-semibold text-slate-700 focus:outline-none" />
                        </div>

                        <!-- Photo Camera Section -->
                        <div class="space-y-2">
                            <label class="text-[10px] font-bold text-slate-400 block">UPLOAD BUKTI FOTO
                                DOKUMEN</label>
                            <div class="grid grid-cols-2 gap-3 items-center">
                                <div class="camera-trigger rounded-lg p-4 text-center cursor-pointer flex flex-col items-center justify-center h-32"
                                    onclick="document.getElementById('fotoIzin').click()">
                                    <input type="file" id="fotoIzin" accept="image/*" name="foto"
                                        class="hidden"
                                        onchange="previewFoto(event, 'fotoPreviewIzin', 'fotoBase64Izin')" />
                                    <div
                                        class="w-10 h-10 bg-indigo-50 text-indigo-500 rounded-lg flex items-center justify-center mb-1">
                                        <i class="fas fa-camera text-base"></i>
                                    </div>
                                    <span class="text-[10px] font-bold text-slate-600 block">Pilih / Ambil Foto</span>
                                    <span
                                        class="text-[8px] text-slate-400 mt-0.5"><?= ($settings['wajib_foto'] ?? 0) == 1 ? 'Wajib Dilampirkan' : 'Opsional' ?></span>
                                </div>

                                <div
                                    class="border border-slate-100 bg-slate-50 rounded-lg overflow-hidden h-32 flex items-center justify-center relative">
                                    <img id="fotoPreviewIzin" src="#" alt="Preview"
                                        class="w-full h-full object-cover hidden" />
                                    <div id="noFotoIzin"
                                        class="text-slate-300 flex flex-col items-center justify-center">
                                        <i class="far fa-image text-2xl mb-1"></i>
                                        <span class="text-[9px] font-medium text-slate-400">Belum ada foto</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <button type="submit" id="izinSubmitBtn"
                            class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-3.5 rounded-lg transition duration-200 shadow-lg shadow-indigo-600/10 flex items-center justify-center gap-1.5 <?= $toast_message ? 'opacity-50 cursor-not-allowed' : '' ?>"
                            <?= $toast_message ? 'disabled' : '' ?>>
                            <i class="fas fa-paper-plane text-xs"></i> <span id="izinSubmitLabel">Ajukan Izin Sekarang</span>
                        </button>
                    </form>
                </div>
            </div>

            <!-- 4. Rekap Absensi (Card based, specifically optimized for mobile) -->
            <div id="rekap_content" class="tab-content">
                <div class="bg-white rounded-lg p-5 shadow-sm border border-slate-100 space-y-4">
                    <div class="flex justify-between items-center pb-2 border-b border-slate-50">
                        <h3 class="font-bold text-slate-800 text-sm flex items-center gap-1.5">
                            <i class="fas fa-history text-indigo-500"></i> Rekap Bulan Ini
                        </h3>
                        <span class="text-[10px] text-indigo-600 font-bold bg-indigo-50 px-2 py-0.5 rounded-lg">
                            <?= date('F Y') ?>
                        </span>
                    </div>

                    <!-- Card-based list for perfect display on phone screens -->
                    <div class="space-y-3">
                        <?php if (count($rekap_records) === 0): ?>
                            <div class="text-center py-8 text-slate-400 text-xs font-semibold">
                                <i class="far fa-folder-open text-3xl text-slate-300 mb-2 block"></i>
                                Tidak ada data absensi atau izin.
                            </div>
                        <?php else: ?>
                            <?php foreach ($rekap_records as $record): ?>
                                <div
                                    class="bg-slate-50 rounded-lg p-4 border border-slate-100 flex flex-col gap-3 transition hover:shadow-md">
                                    <div class="flex justify-between items-start">
                                        <div>
                                            <span class="text-slate-800 text-xs font-bold font-mono">
                                                <?= date('d M Y', strtotime($record['date'] ?? '-')) ?>
                                            </span>
                                            <span
                                                class="ml-2 px-2 py-0.5 text-[8px] font-bold rounded-lg uppercase <?= ($record['type'] === 'absen') ? 'bg-purple-100 text-purple-700' : (($record['type'] === 'dl') ? 'bg-teal-100 text-teal-700' : 'bg-blue-100 text-blue-700') ?>">
                                                <?= ($record['type'] === 'dl') ? 'DL' : htmlspecialchars($record['type'] ?? '-') ?>
                                            </span>
                                        </div>

                                        <!-- Status badges styling -->
                                        <span
                                            class="px-2.5 py-0.5 rounded-lg text-[9px] font-extrabold shadow-sm
                                            <?= ($record['status'] === 'Tepat Waktu') ? 'bg-emerald-50 text-emerald-600 border border-emerald-200' : '' ?>
                                            <?= ($record['status'] === 'Terlambat') ? 'bg-rose-50 text-rose-600 border border-rose-200' : '' ?>
                                            <?= ($record['status'] === 'pending') ? 'bg-amber-50 text-amber-600 border border-amber-200' : '' ?>
                                            <?= ($record['status'] === 'approved') ? 'bg-indigo-50 text-indigo-600 border border-indigo-200' : '' ?>
                                            <?= ($record['status'] === 'rejected') ? 'bg-slate-100 text-slate-500' : '' ?>">
                                            <?= htmlspecialchars($record['status'] ?? '-') ?>
                                        </span>
                                    </div>

                                    <!-- Attendance Details -->
                                    <?php if ($record['type'] === 'absen'): ?>
                                        <div
                                            class="grid grid-cols-3 gap-2 bg-white rounded-lg p-2.5 border border-slate-100 text-center">
                                            <div>
                                                <span class="text-[9px] text-slate-400 block font-semibold uppercase">MASUK</span>
                                                <span
                                                    class="text-xs font-bold text-slate-700"><?= htmlspecialchars($record['jam_masuk'] ?? '-') ?></span>
                                            </div>
                                            <div>
                                                <span class="text-[9px] text-slate-400 block font-semibold uppercase">PULANG</span>
                                                <span
                                                    class="text-xs font-bold text-slate-700"><?= htmlspecialchars($record['jam_pulang'] ?? '-') ?></span>
                                            </div>
                                            <div>
                                                <span class="text-[9px] text-slate-400 block font-semibold uppercase">DURASI</span>
                                                <span
                                                    class="text-xs font-bold text-slate-700"><?= htmlspecialchars($record['durasi'] ?? '-') ?></span>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Notes/Keterangan -->
                                    <?php if (!empty($record['keterangan'])): ?>
                                        <div
                                            class="text-[10px] text-slate-500 bg-white rounded-lg p-2.5 border border-slate-100 flex items-start gap-1.5">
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
            wajibFoto: <?= ($settings['wajib_foto'] ?? 0) == 1 ? 'true' : 'false' ?>
        };
    </script>
    <script src="js/guru_absensi.js?v=<?= filemtime(__DIR__ . '/js/guru_absensi.js') ?>"></script>
</body>

</html>
