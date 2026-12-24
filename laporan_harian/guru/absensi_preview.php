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

// Include Attendance Core Logic (handles DB interactions, auto-pulang, etc.)
// This file sets variables like $date, $time, $late, $success, $error, $disable_absen_masuk, etc.
require_once '../utils/attendance_logic.php';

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

// Fetch Izin
$stmtIzin = $db->prepare("SELECT * FROM izin WHERE user_id = ? AND strftime('%Y-%m', date) = ? ORDER BY date DESC");
$stmtIzin->execute([$user_id, $month_filter]);
while ($row = $stmtIzin->fetch(PDO::FETCH_ASSOC)) {
    $rekap_records[] = [
        'date' => $row['date'],
        'jam_masuk' => null,
        'jam_pulang' => null,
        'durasi' => '-',
        'status' => $row['status'],
        'keterangan' => $row['keterangan'],
        'type' => 'izin'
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
if ($izin_exists)
    $toast_message = 'Anda sudah melakukan izin hari ini.';

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="mobile-web-app-capable" content="yes" />
    <title>Absen App Preview - Guru</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/leaflet@1.9.3/dist/leaflet.js"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.3/dist/leaflet.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <script>
        function loadTfjsLibrariesFromCdn() {
            if (document.getElementById('tfjs-cdn-script')) return;
            console.warn("Local scripts failed. Loading version-locked tfjs and blazeface from jsDelivr CDN...");

            const tfScript = document.createElement('script');
            tfScript.id = 'tfjs-cdn-script';
            tfScript.src = "https://cdn.jsdelivr.net/npm/@tensorflow/tfjs@3.11.0/dist/tf.min.js";

            tfScript.onload = () => {
                console.log("tfjs @3.11.0 loaded successfully from CDN. Loading blazeface...");
                const bfScript = document.createElement('script');
                bfScript.id = 'blazeface-cdn-script';
                bfScript.src = "https://cdn.jsdelivr.net/npm/@tensorflow-models/blazeface@0.0.7/dist/blazeface.min.js";
                bfScript.onload = () => {
                    console.log("blazeface @0.0.7 loaded successfully from CDN.");
                    if (typeof updateFaceDetectionStatus === 'function') updateFaceDetectionStatus();
                };
                document.head.appendChild(bfScript);
            };
            document.head.appendChild(tfScript);
        }
    </script>
    <!-- Load TensorFlow.js and BlazeFace (Local first, fallback to CDN if failed) -->
    <script src="../assets/blazeface/tf.min.js" onerror="loadTfjsLibrariesFromCdn()"></script>
    <script src="../assets/blazeface/blazeface.min.js" onerror="loadTfjsLibrariesFromCdn()"></script>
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

        /* Simulator Container for desktop view */
        @media (min-width: 640px) {
            .mobile-frame {
                max-width: 480px;
                margin: 2rem auto;
                border-radius: 2.5rem;
                box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.15), 0 0 0 12px #0f172a;
                overflow: hidden;
                background-color: #f8fafc;
                position: relative;
                border: 4px solid #1e293b;
            }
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
            height: 220px;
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

<body class="bg-slate-900 min-h-screen sm:py-6 flex flex-col justify-center">

    <div class="mobile-frame w-full bg-slate-50 min-h-screen sm:min-h-[850px] flex flex-col">
        <!-- Toast Notification Area -->
        <?php if ($error): ?>
            <div class="toast">
                <div class="bg-rose-50 border border-rose-200 rounded-lg shadow-xl p-4 flex items-center gap-3">
                    <div
                        class="w-10 h-10 bg-rose-100 rounded-xl flex items-center justify-center text-rose-500 flex-shrink-0">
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
                        class="w-10 h-10 bg-emerald-100 rounded-xl flex items-center justify-center text-emerald-500 flex-shrink-0">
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
                class="bg-white rounded-3xl p-8 max-w-sm w-full mx-4 text-center shadow-2xl border border-slate-100 transform scale-100 transition-all duration-300">
                <div class="mb-6 flex justify-center">
                    <div class="w-20 h-20 bg-rose-50 rounded-full flex items-center justify-center border border-rose-100 shadow-inner">
                        <i class="fas fa-map-location-dot text-3xl text-rose-500"></i>
                    </div>
                </div>
                <h3 class="text-xl font-bold text-slate-800 mb-2">Di Luar Jangkauan</h3>
                <p class="text-sm text-slate-500 leading-relaxed mb-6">
                    Anda berada di luar radius absensi.<br>
                    Jarak Anda: <span id="warningDistance" class="font-extrabold text-rose-600 text-base">0</span> meter dari batas sekolah.
                </p>
                <div class="space-y-3">
                    <button onclick="switchToIzinFromRadius()"
                        class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-4 rounded-xl transition duration-200 shadow-lg shadow-indigo-600/10 flex items-center justify-center gap-2">
                        <i class="fas fa-envelope text-sm"></i> Ajukan Izin
                    </button>
                    <button
                        onclick="document.getElementById('radiusWarningModal').classList.add('hidden'); setLocation('Masuk');"
                        class="w-full bg-amber-500 hover:bg-amber-600 text-white font-bold py-3 px-4 rounded-xl transition duration-200 shadow-lg shadow-amber-500/10 flex items-center justify-center gap-2">
                        <i class="fas fa-redo-alt text-sm"></i> Cari Ulang Lokasi
                    </button>
                    <a href="dashboard_guru.php"
                        class="w-full bg-slate-800 hover:bg-slate-900 text-white font-semibold py-3 px-4 rounded-xl transition duration-200 flex items-center justify-center gap-2">
                        <i class="fas fa-arrow-left text-sm"></i> Kembali ke Dashboard
                    </a>
                </div>
            </div>
        </div>

        <!-- Geolocation Loading Modal -->
        <div id="loadingLocationModal"
            class="fixed inset-0 z-[100000] bg-slate-900/60 backdrop-blur-md flex items-center justify-center hidden">
            <div class="bg-white rounded-3xl p-8 max-w-sm w-full mx-4 text-center shadow-2xl border border-slate-100 transform scale-100 transition-all duration-300">
                <div class="mb-6 relative flex justify-center items-center h-20">
                    <div class="absolute w-20 h-20 bg-indigo-500/10 rounded-full animate-ping"></div>
                    <div class="absolute w-14 h-14 bg-indigo-500/20 rounded-full animate-pulse"></div>
                    <div class="w-16 h-16 bg-indigo-50 rounded-full flex items-center justify-center border border-indigo-100 relative shadow-inner">
                        <i class="fas fa-location-dot text-2xl text-indigo-600 animate-bounce"></i>
                    </div>
                </div>
                <h3 class="text-xl font-bold text-slate-800 mb-2">Mencari Lokasi...</h3>
                <p class="text-sm text-slate-500 leading-relaxed mb-6">Mohon tunggu sebentar, sistem sedang mendeteksi koordinat GPS Anda.</p>
                <button onclick="window.location.reload()"
                    class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold py-3 rounded-xl transition duration-200 flex items-center justify-center gap-2">
                    <i class="fas fa-sync-alt text-xs"></i> Refresh / Cari Lagi
                </button>
            </div>
        </div>

        <!-- Face Processing Spinner -->
        <div id="loadingSpinner"
            class="fixed inset-0 z-[105000] bg-slate-900/60 backdrop-blur-sm flex flex-col items-center justify-center hidden">
            <div class="bg-white rounded-2xl p-6 text-center shadow-2xl border border-slate-100 max-w-xs w-full mx-4">
                <div
                    class="w-12 h-12 border-4 border-indigo-600 border-t-transparent rounded-full animate-spin mx-auto mb-4">
                </div>
                <p class="text-slate-700 font-bold text-sm">Mendeteksi Wajah...</p>
                <p class="text-slate-400 text-xs mt-1">Harap tidak menutup halaman ini</p>
            </div>
        </div>

        <!-- Custom Notification Modal -->
        <div id="notificationModal"
            class="fixed inset-0 z-[110000] bg-slate-900/60 backdrop-blur-sm flex items-center justify-center hidden">
            <div class="bg-white rounded-2xl p-6 max-w-sm w-full mx-4 text-center shadow-2xl border border-slate-100 transform scale-95 transition-all duration-300"
                id="notificationContent">
                <div class="mb-4 flex justify-center">
                    <div id="notificationIconContainer" class="w-16 h-16 rounded-full flex items-center justify-center">
                        <i id="notificationIcon" class="text-3xl"></i>
                    </div>
                </div>
                <h3 id="notificationTitle" class="text-lg font-bold text-slate-800 mb-2">Pemberitahuan</h3>
                <p id="notificationMessage" class="text-sm text-slate-500 leading-relaxed mb-6"></p>
                <button onclick="closeNotificationModal()"
                    class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm py-3 rounded-xl transition duration-200 shadow-lg shadow-indigo-600/10">
                    Selesai
                </button>
            </div>
        </div>

        <!-- App Header (Glassmorphic design) -->
        <header class="glass-header sticky top-0 z-[999] px-4 py-3 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div
                    class="w-10 h-10 bg-indigo-100 text-indigo-600 rounded-xl flex items-center justify-center font-bold text-sm shadow-inner">
                    <?= strtoupper(substr($fullname, 0, 2)) ?>
                </div>
                <div>
                    <h2 class="font-bold text-slate-800 text-sm leading-tight leading-none">
                        <?= htmlspecialchars($fullname) ?>
                    </h2>
                    <span class="text-[10px] bg-indigo-50 text-indigo-700 px-2 py-0.5 rounded-full font-semibold">Guru ·
                        <?= htmlspecialchars($school_name) ?></span>
                </div>
            </div>

            <div class="flex items-center gap-1.5">
                <button onclick="location.reload()"
                    class="w-8 h-8 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-lg  flex items-center justify-center transition-colors">
                    <i class="fas fa-sync-alt text-xs"></i>
                </button>
                <a href="dashboard_guru.php"
                    class="w-8 h-8 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-lg  flex items-center justify-center transition-colors">
                    <i class="fas fa-arrow-left text-xs"></i>
                </a>
                <a href="../logout.php"
                    class="w-8 h-8 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-lg  flex items-center justify-center transition-colors">
                    <i class="fas fa-sign-out-alt text-xs"></i>
                </a>
            </div>
        </header>

        <!-- Main Body (Scrollable area) -->
        <main class="flex-1 overflow-y-auto px-4 py-4 space-y-4">

            <!-- Date & Digital Live Clock Section -->
            <div
                class="bg-gradient-to-br from-indigo-950 via-indigo-900 to-slate-900 text-white rounded-2xl p-6 pl-8 shadow-xl flex items-center justify-between relative overflow-hidden border border-indigo-950/30">
                <div class="relative z-10">
                    <span class="text-indigo-200 text-[10px] font-bold uppercase tracking-widest flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 bg-emerald-400 rounded-full animate-pulse"></span>
                        Jam Real-time
                    </span>
                    <h1 class="text-3xl font-extrabold tracking-tight font-mono text-white mt-1.5" id="liveClock">00:00:00</h1>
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
                <div class="absolute -right-10 -bottom-10 w-32 h-32 bg-indigo-500/20 rounded-full blur-2xl"></div>
            </div>

            <!-- iOS style Segmented Control Tab Switcher -->
            <div class="tab-segmented-container grid grid-cols-4 shadow-sm border border-slate-100">
                <button onclick="showTab('absen_masuk')" id="tab_absen_masuk"
                    class="tab-btn tab-segment py-2.5 px-1 rounded-full text-center transition-all <?= !$disable_absen_masuk_tab ? 'active bg-white text-indigo-600 shadow-sm' : 'text-slate-400 opacity-50 cursor-not-allowed' ?>"
                    <?= $disable_absen_masuk_tab ? 'disabled' : '' ?>>
                    Masuk
                </button>
                <button onclick="showTab('absen_pulang')" id="tab_absen_pulang"
                    class="tab-btn tab-segment py-2.5 px-1 rounded-full text-center transition-all <?= !$disable_absen_pulang_tab ? 'active bg-white text-indigo-600 shadow-sm' : 'text-slate-400 opacity-50 cursor-not-allowed' ?>"
                    <?= $disable_absen_pulang_tab ? 'disabled' : '' ?>>
                    Pulang
                </button>
                <button onclick="showTab('izin')" id="tab_izin"
                    class="tab-btn tab-segment py-2.5 px-1 rounded-full text-center transition-all <?= !$disable_izin_tab ? 'active bg-white text-indigo-600 shadow-sm' : 'text-slate-400 opacity-50 cursor-not-allowed' ?>"
                    <?= $disable_izin_tab ? 'disabled' : '' ?>>
                    Izin
                </button>
                <button onclick="showTab('rekap')" id="tab_rekap"
                    class="tab-btn tab-segment py-2.5 px-1 rounded-full text-center transition-all <?= !$disable_rekap_tab ? 'active bg-white text-indigo-600 shadow-sm' : 'text-slate-400' ?>">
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
                                class="text-xs px-2.5 py-0.5 rounded-full font-semibold <?= $late ? 'bg-rose-50 text-rose-600 border border-rose-100' : 'bg-emerald-50 text-emerald-600 border border-emerald-100' ?>">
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
                                        class="bg-slate-50 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 border border-slate-100 flex items-center gap-2">
                                        <i class="far fa-calendar text-slate-400"></i> <?= $date ?>
                                    </div>
                                </div>
                                <div>
                                    <label class="text-[10px] font-bold text-slate-400 block mb-1">JAM MASUK
                                        SYSTEM</label>
                                    <div
                                        class="bg-slate-50 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 border border-slate-100 flex items-center gap-2">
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
                                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-100 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none" />
                            </div>

                            <!-- Photo Camera Section -->
                            <div class="space-y-2">
                                <div class="flex justify-between items-center">
                                    <label class="text-[10px] font-bold text-slate-400 block">FOTO SELFIE ABSEN</label>
                                    <span id="faceStatusMasuk"
                                        class="text-[9px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-500">
                                        Face Detector: Belum Siap
                                    </span>
                                </div>
                                <div class="grid grid-cols-2 gap-3 items-center">
                                    <div class="camera-trigger rounded-lg p-4 text-center cursor-pointer flex flex-col items-center justify-center h-32"
                                        onclick="document.getElementById('fotoMasuk').click()">
                                        <input type="file" id="fotoMasuk" accept="image/*" capture="user" name="foto"
                                            class="hidden"
                                            onchange="previewFoto(event, 'fotoPreviewMasuk', 'fotoBase64Masuk')" />
                                        <div
                                            class="w-10 h-10 bg-indigo-50 text-indigo-500 rounded-full flex items-center justify-center mb-1">
                                            <i class="fas fa-camera text-base"></i>
                                        </div>
                                        <span class="text-[10px] font-bold text-slate-600 block">Ambil Selfie</span>
                                        <span
                                            class="text-[8px] text-slate-400 mt-0.5"><?= ($settings['wajib_foto'] ?? 0) == 1 ? 'Wajib Dilampirkan' : 'Opsional' ?></span>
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

                            <button type="submit"
                                class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-3.5 rounded-xl transition duration-200 shadow-lg shadow-indigo-600/10 flex items-center justify-center gap-1.5 <?= $disable_absen_masuk ? 'opacity-50 cursor-not-allowed' : '' ?>"
                                <?= $disable_absen_masuk ? 'disabled' : '' ?>>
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
                                class="text-xs px-2.5 py-0.5 rounded-full font-semibold <?= $absen_pulang_status === 'Pulang Cepat' ? 'bg-rose-50 text-rose-600 border border-rose-100' : 'bg-emerald-50 text-emerald-600 border border-emerald-100' ?>">
                                <?= htmlspecialchars($absen_pulang_status) ?>
                            </span>
                        </div>

                        <form method="POST" enctype="multipart/form-data" id="absenPulangForm" class="space-y-4">
                            <input type="hidden" name="action" value="absen_pulang">
                            <input type="hidden" name="lokasi_lat" id="lokasiLatPulang" />
                            <input type="hidden" name="lokasi_lng" id="lokasiLngPulang" />
                            <input type="hidden" name="foto_base64" id="fotoBase64Pulang" />

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="text-[10px] font-bold text-slate-400 block mb-1">TANGGAL HARI
                                        INI</label>
                                    <div
                                        class="bg-slate-50 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 border border-slate-100 flex items-center gap-2">
                                        <i class="far fa-calendar text-slate-400"></i> <?= $date ?>
                                    </div>
                                </div>
                                <div>
                                    <label class="text-[10px] font-bold text-slate-400 block mb-1">JAM PULANG
                                        SYSTEM</label>
                                    <div
                                        class="bg-slate-50 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 border border-slate-100 flex items-center gap-2">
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
                                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-100 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none" />
                            </div>

                            <!-- Photo Camera Section -->
                            <div class="space-y-2">
                                <div class="flex justify-between items-center">
                                    <label class="text-[10px] font-bold text-slate-400 block">FOTO SELFIE PULANG</label>
                                    <span id="faceStatusPulang"
                                        class="text-[9px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-500">
                                        Face Detector: Belum Siap
                                    </span>
                                </div>
                                <div class="grid grid-cols-2 gap-3 items-center">
                                    <div class="camera-trigger rounded-lg p-4 text-center cursor-pointer flex flex-col items-center justify-center h-32"
                                        onclick="document.getElementById('fotoPulang').click()">
                                        <input type="file" id="fotoPulang" accept="image/*" capture="user" name="foto"
                                            class="hidden"
                                            onchange="previewFoto(event, 'fotoPreviewPulang', 'fotoBase64Pulang')" />
                                        <div
                                            class="w-10 h-10 bg-indigo-50 text-indigo-500 rounded-full flex items-center justify-center mb-1">
                                            <i class="fas fa-camera text-base"></i>
                                        </div>
                                        <span class="text-[10px] font-bold text-slate-600 block">Ambil Selfie</span>
                                        <span class="text-[8px] text-slate-400 mt-0.5">Opsional</span>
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

                            <button type="submit"
                                class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-3.5 rounded-xl transition duration-200 shadow-lg shadow-indigo-600/10 flex items-center justify-center gap-1.5 <?= $disable_absen_pulang ? 'opacity-50 cursor-not-allowed' : '' ?>"
                                <?= $disable_absen_pulang ? 'disabled' : '' ?>>
                                <i class="fas fa-fingerprint"></i> Kirim Absen Pulang
                            </button>
                        </form>
                    </div>
                </div>

                <!-- 3. Pengajuan Izin -->
                <div id="izin_content" class="tab-content hidden">
                    <div class="bg-white rounded-lg p-5 shadow-sm border border-slate-100 space-y-4">
                        <div class="flex justify-between items-center pb-2 border-b border-slate-50">
                            <h3 class="font-bold text-slate-800 text-sm flex items-center gap-1.5">
                                <i class="fas fa-envelope text-indigo-500"></i> Pengajuan Izin
                            </h3>
                        </div>

                        <?php if ($toast_message): ?>
                            <div
                                class="bg-indigo-50 text-indigo-700 rounded-xl p-3 border border-indigo-100 text-xs font-semibold flex items-center gap-2">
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
                                <label class="text-[10px] font-bold text-slate-400 block mb-1">TANGGAL IZIN</label>
                                <div class="relative">
                                    <input type="date" name="tanggal_izin" required
                                        class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-indigo-500 transition-colors"
                                        value="<?= date('Y-m-d') ?>" />
                                </div>
                            </div>

                            <div>
                                <label class="text-[10px] font-bold text-slate-400 block mb-1">ALASAN / KETERANGAN
                                    IZIN</label>
                                <textarea name="alasan_izin" required
                                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-700 focus:outline-none focus:border-indigo-500 transition-colors"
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
                                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-100 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none" />
                            </div>

                            <!-- Photo Camera Section -->
                            <div class="space-y-2">
                                <label class="text-[10px] font-bold text-slate-400 block">UPLOAD BUKTI FOTO
                                    DOKUMEN</label>
                                <div class="grid grid-cols-2 gap-3 items-center">
                                    <div class="camera-trigger rounded-lg p-4 text-center cursor-pointer flex flex-col items-center justify-center h-32"
                                        onclick="document.getElementById('fotoIzin').click()">
                                        <input type="file" id="fotoIzin" accept="image/*" capture="environment"
                                            name="foto" class="hidden"
                                            onchange="previewFoto(event, 'fotoPreviewIzin', 'fotoBase64Izin')" />
                                        <div
                                            class="w-10 h-10 bg-indigo-50 text-indigo-500 rounded-full flex items-center justify-center mb-1">
                                            <i class="fas fa-camera text-base"></i>
                                        </div>
                                        <span class="text-[10px] font-bold text-slate-600 block">Ambil Foto</span>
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

                            <button type="submit"
                                class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-3.5 rounded-xl transition duration-200 shadow-lg shadow-indigo-600/10 flex items-center justify-center gap-1.5 <?= $toast_message ? 'opacity-50 cursor-not-allowed' : '' ?>"
                                <?= $toast_message ? 'disabled' : '' ?>>
                                <i class="fas fa-paper-plane text-xs"></i> Ajukan Izin Sekarang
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
                            <span class="text-[10px] text-indigo-600 font-bold bg-indigo-50 px-2 py-0.5 rounded-full">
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
                                                    class="ml-2 px-2 py-0.5 text-[8px] font-bold rounded-full uppercase <?= ($record['type'] === 'absen') ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700' ?>">
                                                    <?= htmlspecialchars($record['type'] ?? '-') ?>
                                                </span>
                                            </div>

                                            <!-- Status badges styling -->
                                            <span
                                                class="px-2.5 py-0.5 rounded-full text-[9px] font-extrabold shadow-sm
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
                                                class="grid grid-cols-3 gap-2 bg-white rounded-xl p-2.5 border border-slate-100 text-center">
                                                <div>
                                                    <span
                                                        class="text-[9px] text-slate-400 block font-semibold uppercase">MASUK</span>
                                                    <span
                                                        class="text-xs font-bold text-slate-700"><?= htmlspecialchars($record['jam_masuk'] ?? '-') ?></span>
                                                </div>
                                                <div>
                                                    <span
                                                        class="text-[9px] text-slate-400 block font-semibold uppercase">PULANG</span>
                                                    <span
                                                        class="text-xs font-bold text-slate-700"><?= htmlspecialchars($record['jam_pulang'] ?? '-') ?></span>
                                                </div>
                                                <div>
                                                    <span
                                                        class="text-[9px] text-slate-400 block font-semibold uppercase">DURASI</span>
                                                    <span
                                                        class="text-xs font-bold text-slate-700"><?= htmlspecialchars($record['durasi'] ?? '-') ?></span>
                                                </div>
                                            </div>
                                        <?php endif; ?>

                                        <!-- Notes/Keterangan -->
                                        <?php if (!empty($record['keterangan'])): ?>
                                            <div
                                                class="text-[10px] text-slate-500 bg-white rounded-xl p-2.5 border border-slate-100 flex items-start gap-1.5">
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

        <!-- App Simulator Footer (Helpful for design context) -->
        <footer
            class="text-center py-4 bg-slate-900 border-t border-slate-800 text-[10px] text-slate-500 rounded-b-3xl hidden sm:block">
            <p class="font-semibold"><i class="fas fa-mobile-alt mr-1"></i> SIMULATOR LAYAR HP (PREVIEW)</p>
            <p class="mt-0.5 text-slate-600">Tekan F12 / Mobile View untuk menguji responsivitas penuh</p>
        </footer>
    </div>

    <!-- Scripts Area -->
    <script>
        // Custom Notification Modal Logic
        function showNotification(message, type = 'info', title = 'Pemberitahuan') {
            const modal = document.getElementById('notificationModal');
            const iconContainer = document.getElementById('notificationIconContainer');
            const icon = document.getElementById('notificationIcon');
            const titleEl = document.getElementById('notificationTitle');
            const msgEl = document.getElementById('notificationMessage');

            if (!modal || !iconContainer || !icon || !titleEl || !msgEl) return;

            titleEl.textContent = title;
            msgEl.textContent = message;

            iconContainer.className = "w-16 h-16 rounded-full flex items-center justify-center ";
            icon.className = "";

            if (type === 'success') {
                iconContainer.classList.add('bg-emerald-50', 'text-emerald-500');
                icon.className = 'fas fa-check-circle text-3xl';
                if (title === 'Pemberitahuan') titleEl.textContent = 'Berhasil';
            } else if (type === 'error') {
                iconContainer.classList.add('bg-rose-50', 'text-rose-500');
                icon.className = 'fas fa-exclamation-circle text-3xl';
                if (title === 'Pemberitahuan') titleEl.textContent = 'Terjadi Kesalahan';
            } else if (type === 'warning') {
                iconContainer.classList.add('bg-amber-50', 'text-amber-500');
                icon.className = 'fas fa-exclamation-triangle text-3xl';
                if (title === 'Pemberitahuan') titleEl.textContent = 'Peringatan';
            } else {
                iconContainer.classList.add('bg-blue-50', 'text-blue-500');
                icon.className = 'fas fa-info-circle text-3xl';
            }

            modal.classList.remove('hidden');
            setTimeout(() => {
                const content = document.getElementById('notificationContent');
                if (content) {
                    content.classList.remove('scale-95');
                    content.classList.add('scale-100');
                }
            }, 10);
        }

        function closeNotificationModal() {
            const modal = document.getElementById('notificationModal');
            const content = document.getElementById('notificationContent');
            if (content) {
                content.classList.remove('scale-100');
                content.classList.add('scale-95');
            }
            setTimeout(() => {
                if (modal) modal.classList.add('hidden');
            }, 150);
        }

        // Dynamic Toast Notification Logic
        function showToast(message, type = 'error') {
            // Remove existing dynamic toasts if any
            const existingToasts = document.querySelectorAll('.dynamic-toast');
            existingToasts.forEach(toast => toast.remove());

            const toastContainer = document.createElement('div');
            toastContainer.className = 'toast dynamic-toast';

            const isSuccess = type === 'success';
            const bgClass = isSuccess ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200';
            const textHeaderClass = isSuccess ? 'text-emerald-800' : 'text-rose-800';
            const textDescClass = isSuccess ? 'text-emerald-600' : 'text-rose-600';
            const iconBgClass = isSuccess ? 'bg-emerald-100 text-emerald-500' : 'bg-rose-100 text-rose-500';
            const iconClass = isSuccess ? 'fas fa-check-circle' : 'fas fa-exclamation-circle';
            const headerText = isSuccess ? 'Berhasil' : 'Gagal';

            toastContainer.innerHTML = `
                <div class="border rounded-xl shadow-xl p-4 flex items-center gap-3 ${bgClass}">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0 ${iconBgClass}">
                        <i class="${iconClass} text-lg"></i>
                    </div>
                    <div class="flex-1">
                        <p class="text-sm font-semibold ${textHeaderClass}">${headerText}</p>
                        <p class="text-xs ${textDescClass}">${message}</p>
                    </div>
                </div>
            `;

            document.body.appendChild(toastContainer);

            // Automatically remove the toast after 4 seconds (matching CSS animation slideUpFade)
            setTimeout(() => {
                toastContainer.remove();
            }, 4000);
        }

        // Digital clock logic
        function updateClock() {
            const now = new Date();
            const hours = now.getHours().toString().padStart(2, '0');
            const minutes = now.getMinutes().toString().padStart(2, '0');
            const seconds = now.getSeconds().toString().padStart(2, '0');
            const clockEl = document.getElementById('liveClock');
            if (clockEl) clockEl.textContent = `${hours}:${minutes}:${seconds}`;
        }
        setInterval(updateClock, 1000);
        updateClock();

        // Config variables from PHP
        const SCHOOL_LAT = <?= $settings['latitude'] ?? -6.2 ?>;
        const SCHOOL_LNG = <?= $settings['longitude'] ?? 106.8 ?>;
        const RADIUS_METERS = <?= $radiusSetting ?? 100 ?>;

        const SCHOOL_MARKER_ICON = L.icon({
            iconUrl: 'https://cdn0.iconfinder.com/data/icons/small-n-flat/24/678111-map-marker-512.png',
            iconSize: [32, 32],
            iconAnchor: [16, 32],
            popupAnchor: [0, -32]
        });

        function getDistanceFromLatLonInM(lat1, lon1, lat2, lon2) {
            const R = 6371000;
            const dLat = (lat2 - lat1) * Math.PI / 180;
            const dLon = (lon2 - lon1) * Math.PI / 180;
            const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                Math.sin(dLon / 2) * Math.sin(dLon / 2);
            const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
            return R * c;
        }

        let gpsRetryCount = {};

        function setLocation(section, retryAttempt = 0) {
            const statusEl = document.getElementById(`gpsStatus${section}`);
            const infoEl = document.getElementById(`gpsInfo${section}`);
            const maxRetries = 2;

            if (!gpsRetryCount[section]) gpsRetryCount[section] = 0;

            if (statusEl) statusEl.textContent = retryAttempt > 0 ? "Mencari lagi..." : "Mencari...";
            if (infoEl) infoEl.textContent = "Mendeteksi posisi Anda saat ini...";

            document.getElementById('loadingLocationModal').classList.remove('hidden');

            if (!navigator.geolocation) {
                document.getElementById('loadingLocationModal').classList.add('hidden');
                showNotification('Browser Anda tidak mendukung fitur GPS.', 'error', 'GPS Tidak Didukung');
                return;
            }

            navigator.geolocation.getCurrentPosition(
                function (position) {
                    document.getElementById('loadingLocationModal').classList.add('hidden');

                    const lat = position.coords.latitude;
                    const lng = position.coords.longitude;
                    const acc = position.coords.accuracy;
                    const distance = getDistanceFromLatLonInM(lat, lng, SCHOOL_LAT, SCHOOL_LNG);

                    gpsRetryCount[section] = 0;

                    const retryBtn = document.getElementById(`retryGps${section}`);
                    if (retryBtn) retryBtn.classList.add('hidden');

                    if (statusEl) statusEl.textContent = "✓ Aktif";
                    if (statusEl) {
                        statusEl.className = "text-[10px] font-bold text-emerald-500 bg-emerald-50 px-2 py-0.5 rounded-full";
                    }
                    if (infoEl) {
                        infoEl.textContent = `Akurasi GPS: ${Math.round(acc)}m (Jarak: ${Math.round(distance)}m)`;
                    }

                    const latInput = document.getElementById(`lokasiLat${section}`);
                    const lngInput = document.getElementById(`lokasiLng${section}`);
                    const jarakInput = document.getElementById(`jarak${section}`);

                    if (latInput) latInput.value = lat;
                    if (lngInput) lngInput.value = lng;
                    if (jarakInput) jarakInput.value = distance.toFixed(2);

                    // Set up Leaflet map
                    const mapId = `map${section}`;
                    const mapElement = document.getElementById(mapId);

                    if (mapElement) {
                        setTimeout(() => {
                            if (!mapElement._map) {
                                try {
                                    const map = L.map(mapElement, {
                                        center: [lat, lng],
                                        zoom: 16,
                                        zoomControl: false,
                                        attributionControl: false
                                    });
                                    mapElement._map = map;

                                    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                        maxZoom: 19
                                    }).addTo(map);
                                } catch (e) {
                                    console.error('Map init error:', e);
                                    return;
                                }
                            }

                            const map = mapElement._map;
                            map.setView([lat, lng], 16);

                            // Clear old markers
                            map.eachLayer(layer => {
                                if (layer instanceof L.Marker || layer instanceof L.Polyline || layer instanceof L.Circle) {
                                    map.removeLayer(layer);
                                }
                            });

                            // Add markers
                            L.marker([lat, lng]).addTo(map).bindPopup('Lokasi Anda');
                            L.marker([SCHOOL_LAT, SCHOOL_LNG], { icon: SCHOOL_MARKER_ICON }).addTo(map).bindPopup('Sekolah');

                            // Draw path and radius circle
                            L.polyline([[lat, lng], [SCHOOL_LAT, SCHOOL_LNG]], { color: '#6366f1', weight: 2, dashArray: '4,4' }).addTo(map);
                            L.circle([SCHOOL_LAT, SCHOOL_LNG], { color: '#10b981', fillColor: '#10b981', fillOpacity: 0.08, radius: RADIUS_METERS, weight: 1.5 }).addTo(map);

                            // Auto adjust viewport
                            const bounds = L.latLngBounds([[lat, lng], [SCHOOL_LAT, SCHOOL_LNG]]);
                            map.fitBounds(bounds, { padding: [30, 30], maxZoom: 16 });

                            setTimeout(() => { map.invalidateSize(); }, 300);
                        }, 100);
                    }

                    // Handle Form Submission buttons based on radius
                    let formId;
                    if (section === 'Masuk') formId = 'absenMasukForm';
                    else if (section === 'Pulang') formId = 'absenPulangForm';
                    else if (section === 'Izin') formId = 'izinForm';

                    const form = document.getElementById(formId);
                    if (form) {
                        const submitBtn = form.querySelector('button[type="submit"]');
                        if (submitBtn && section !== 'Izin') {
                            if (distance > RADIUS_METERS) {
                                submitBtn.disabled = true;
                                submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
                                submitBtn.classList.remove('bg-indigo-600', 'hover:bg-indigo-700');
                                submitBtn.classList.add('bg-slate-400');
                                showRadiusWarning(distance);
                            } else {
                                submitBtn.disabled = false;
                                submitBtn.classList.remove('opacity-50', 'cursor-not-allowed', 'bg-slate-400');
                                submitBtn.classList.add('bg-indigo-600');
                            }
                        }
                    }
                },
                function (error) {
                    document.getElementById('loadingLocationModal').classList.add('hidden');
                    console.error('GPS error:', error);

                    if (statusEl) {
                        statusEl.textContent = "⚠ Error GPS";
                        statusEl.className = "text-[10px] font-bold text-rose-500 bg-rose-50 px-2 py-0.5 rounded-full";
                    }

                    if (retryAttempt < maxRetries) {
                        setTimeout(() => { setLocation(section, retryAttempt + 1); }, 2000);
                    } else {
                        if (infoEl) infoEl.textContent = "Gagal memuat GPS. Pastikan lokasi HP Anda aktif.";
                        const retryBtn = document.getElementById(`retryGps${section}`);
                        if (retryBtn) retryBtn.classList.remove('hidden');
                    }
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
            );
        }

        // Face detection model setup
        let blazefaceModel = null;
        async function getBlazeFaceModel() {
            if (!blazefaceModel) {
                try {
                    blazefaceModel = await blazeface.load({ modelUrl: '../assets/blazeface/model.json' });
                } catch (e) {
                    blazefaceModel = await blazeface.load();
                }
            }
            return blazefaceModel;
        }

        function resetFotoInput(input, imgId, hiddenInputId) {
            input.value = '';
            const img = document.getElementById(imgId);
            if (img) {
                img.src = '#';
                img.classList.add('hidden');
                const placeholder = img.nextElementSibling || document.getElementById('noFoto' + imgId.replace('fotoPreview', ''));
                if (placeholder) placeholder.classList.remove('hidden');
            }
            const hidden = document.getElementById(hiddenInputId);
            if (hidden) hidden.value = '';
        }

        async function previewFoto(event, imgId, hiddenInputId) {
            const input = event.target;
            if (input.files && input.files[0]) {
                const isAttendance = (imgId === 'fotoPreviewMasuk' || imgId === 'fotoPreviewPulang');
                const file = input.files[0];
                const reader = new FileReader();
                reader.onload = function (e) {
                    const imgElement = new Image();
                    imgElement.src = e.target.result;
                    imgElement.onload = async function () {
                        if (isAttendance && (typeof tf === 'undefined' || typeof blazeface === 'undefined')) {
                            showToast("Library Face Detection gagal dimuat. Silakan periksa koneksi internet Anda.", "error");
                            resetFotoInput(input, imgId, hiddenInputId);
                            return;
                        }

                        const spinner = document.getElementById('loadingSpinner');
                        if (isAttendance && spinner) spinner.classList.remove('hidden');

                        try {
                            const MAX_WIDTH = 600;
                            const MAX_HEIGHT = 600;
                            let width = imgElement.width;
                            let height = imgElement.height;

                            if (width > height) {
                                if (width > MAX_WIDTH) { height *= MAX_WIDTH / width; width = MAX_WIDTH; }
                            } else {
                                if (height > MAX_HEIGHT) { width *= MAX_HEIGHT / height; height = MAX_HEIGHT; }
                            }

                            const canvas = document.createElement('canvas');
                            canvas.width = width;
                            canvas.height = height;
                            const ctx = canvas.getContext('2d');
                            ctx.drawImage(imgElement, 0, 0, width, height);

                            if (isAttendance) {
                                try { await tf.setBackend('cpu'); } catch (err) { }
                                const model = await getBlazeFaceModel();
                                const predictions = await model.estimateFaces(canvas, false);

                                if (spinner) spinner.classList.add('hidden');

                                if (predictions.length === 0) {
                                    showToast("Wajah tidak terdeteksi! Ambil foto selfie ulang.", "error");
                                    resetFotoInput(input, imgId, hiddenInputId);
                                    return;
                                } else if (predictions.length > 1) {
                                    showToast("Terdeteksi lebih dari satu wajah! Pastikan hanya wajah Anda sendiri yang berada dalam frame kamera.", "error");
                                    resetFotoInput(input, imgId, hiddenInputId);
                                    return;
                                }

                                predictions.forEach(prediction => {
                                    const start = prediction.topLeft;
                                    const end = prediction.bottomRight;
                                    const size = [end[0] - start[0], end[1] - start[1]];
                                    ctx.strokeStyle = '#10b981';
                                    ctx.lineWidth = 4;
                                    ctx.strokeRect(start[0], start[1], size[0], size[1]);
                                });
                            }

                            const compressed = canvas.toDataURL('image/jpeg', 0.7);
                            const img = document.getElementById(imgId);
                            img.src = compressed;
                            img.classList.remove('hidden');

                            const placeholder = document.getElementById('noFoto' + imgId.replace('fotoPreview', ''));
                            if (placeholder) placeholder.classList.add('hidden');

                            const hidden = document.getElementById(hiddenInputId);
                            if (hidden) hidden.value = compressed;

                            input.value = '';
                        } catch (err) {
                            showToast("Gagal memproses gambar: " + err.message, "error");
                            if (spinner) spinner.classList.add('hidden');
                            resetFotoInput(input, imgId, hiddenInputId);
                        }
                    }
                }
                reader.readAsDataURL(file);
            }
        }

        function validateForm(section) {
            const wajibFoto = <?= ($settings['wajib_foto'] ?? 0) == 1 ? 'true' : 'false' ?>;
            if (wajibFoto) {
                const hiddenInput = document.getElementById(`fotoBase64${section}`);
                if (!hiddenInput || !hiddenInput.value) {
                    showToast(`Anda harus mengambil foto selfie terlebih dahulu sebelum mengirim ${section === 'Masuk' ? 'Absen Masuk' : 'Pengajuan Izin'}.`, "error");
                    return false;
                }
            }
            return true;
        }

        function showRadiusWarning(distance) {
            const modal = document.getElementById('radiusWarningModal');
            const distSpan = document.getElementById('warningDistance');
            if (modal && distSpan) {
                distSpan.textContent = Math.round(distance);
                modal.classList.remove('hidden');
            }
        }

        function showTab(tabName) {
            document.querySelectorAll('.tab-content').forEach(tab => tab.classList.add('hidden'));
            const content = document.getElementById(`${tabName}_content`);
            if (content) content.classList.remove('hidden');

            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active', 'bg-white', 'text-indigo-600', 'shadow-sm');
                btn.classList.add('text-slate-400');
            });
            const activeBtn = document.getElementById(`tab_${tabName}`);
            if (activeBtn) {
                activeBtn.classList.add('active', 'bg-white', 'text-indigo-600', 'shadow-sm');
                activeBtn.classList.remove('text-slate-400');
            }

            let section;
            if (tabName === 'absen_masuk') section = 'Masuk';
            else if (tabName === 'absen_pulang') section = 'Pulang';
            else if (tabName === 'izin') section = 'Izin';

            if (section) {
                const mapId = `map${section}`;
                const mapElement = document.getElementById(mapId);
                if (mapElement && mapElement._map) {
                    setTimeout(() => { mapElement._map.invalidateSize(); }, 200);
                }
                setLocation(section);
            }
        }

        function switchToIzinFromRadius() {
            document.getElementById('radiusWarningModal').classList.add('hidden');
            showTab('izin');
            const btnMasuk = document.getElementById('tab_absen_masuk');
            if (btnMasuk) {
                btnMasuk.disabled = true;
                btnMasuk.classList.add('opacity-50', 'cursor-not-allowed');
            }
        }

        function updateFaceDetectionStatus() {
            const isLoaded = (typeof tf !== 'undefined' && typeof blazeface !== 'undefined');
            const badges = [
                document.getElementById('faceStatusMasuk'),
                document.getElementById('faceStatusPulang')
            ];

            badges.forEach(badge => {
                if (badge) {
                    if (isLoaded) {
                        badge.className = "text-[9px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-600 border border-emerald-100";
                        badge.innerHTML = '<i class="fas fa-check-circle"></i> Face Detector: Ready';
                    } else {
                        badge.className = "text-[9px] font-bold px-2 py-0.5 rounded-full bg-rose-50 text-rose-600 border border-rose-100 animate-pulse";
                        badge.innerHTML = '<i class="fas fa-lock"></i> Face Detector: Belum Siap';
                    }
                }
            });
        }

        updateFaceDetectionStatus();

        window.onload = function () {
            // Mencegah resubmit form saat reload
            if (window.history.replaceState) {
                window.history.replaceState(null, null, window.location.href);
            }

            let activeTab = 'rekap';
            if (document.getElementById('tab_absen_masuk') && document.getElementById('tab_absen_masuk').classList.contains('active')) activeTab = 'absen_masuk';
            else if (document.getElementById('tab_absen_pulang') && document.getElementById('tab_absen_pulang').classList.contains('active')) activeTab = 'absen_pulang';
            else if (document.getElementById('tab_izin') && document.getElementById('tab_izin').classList.contains('active')) activeTab = 'izin';

            showTab(activeTab);
            updateFaceDetectionStatus();
        };
    </script>
</body>

</html>


