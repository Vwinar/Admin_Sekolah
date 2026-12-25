<?php
require_once '../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . login_url());
    exit();
}

$message = '';

// Ensure school_logo column exists
try {
    $db->query("SELECT school_logo FROM settings LIMIT 1");
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'no such column') !== false) {
        $db->exec("ALTER TABLE settings ADD COLUMN school_logo TEXT");
    }
}

// Ensure wajib_foto column exists
try {
    $db->query("SELECT wajib_foto FROM settings LIMIT 1");
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'no such column') !== false) {
        $db->exec("ALTER TABLE settings ADD COLUMN wajib_foto INTEGER DEFAULT 0");
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $latitude = $_POST['latitude'] ?? '';
    $longitude = $_POST['longitude'] ?? '';
    $radius = $_POST['radius'] ?? '';
    $waktu_masuk = $_POST['waktu_masuk'] ?? '';
    $waktu_pulang = $_POST['waktu_pulang'] ?? '';
    $waktu_pulang_otomatis = $_POST['waktu_pulang_otomatis'] ?? '';
    $school_name = $_POST['school_name'] ?? '';
    $wajib_foto = isset($_POST['wajib_foto']) ? 1 : 0;

    // Handle logo upload
    $logo_path = '';
    $existing_logo_path = '';

    // Check existing
    $stmt = $db->query('SELECT school_logo FROM settings WHERE id = 1');
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existing) {
        $existing_logo_path = $existing['school_logo'] ?? '';
    }

    $delete_logo = isset($_POST['delete_logo']) ? (int)$_POST['delete_logo'] : 0;
    if (isset($_FILES['school_logo']) && $_FILES['school_logo']['error'] === UPLOAD_ERR_OK) {
        $check = validate_uploaded_image($_FILES['school_logo'], 2 * 1024 * 1024);
        if ($check['ok']) {
            $upload_dir = '../uploads/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            $out_ext = in_array($check['ext'], ['png', 'webp'], true) ? $check['ext'] : 'jpg';
            $target_file = $upload_dir . uniqid() . '_logo.' . $out_ext;
            $saved = function_exists('compress_and_save_image')
                ? compress_and_save_image($_FILES['school_logo']['tmp_name'], $target_file, 512, 512, 82, true)
                : false;
            if (!$saved) {
                $target_file = $upload_dir . uniqid() . '_logo.' . $check['ext'];
                $saved = move_uploaded_file($_FILES['school_logo']['tmp_name'], $target_file);
            }
            if ($saved) {
                // Hapus logo lama agar tidak menjadi file orphan
                if ($existing_logo_path && $existing_logo_path !== $target_file && file_exists($existing_logo_path)) {
                    @unlink($existing_logo_path);
                }
                $logo_path = $target_file;
            } else {
                $logo_path = $existing_logo_path;
            }
        } else {
            $error = $check['error'];
            $logo_path = $existing_logo_path;
        }
    } else {
        if ($delete_logo === 1) {
            $logo_path = '';
            if ($existing_logo_path && file_exists($existing_logo_path)) {
                @unlink($existing_logo_path);
            }
        } else {
            $logo_path = $existing_logo_path;
        }
    }

    // Check if settings row exists
    $stmt = $db->query("SELECT COUNT(*) FROM settings WHERE id = 1");
    $exists = $stmt->fetchColumn();

    if ($exists) {
        // Update
        $sql = "UPDATE settings SET latitude = ?, longitude = ?, radius = ?, waktu_masuk = ?, waktu_pulang = ?, waktu_pulang_otomatis = ?, school_name = ?, school_logo = ?, wajib_foto = ? WHERE id = 1";
        $stmt = $db->prepare($sql);
        $stmt->execute([$latitude, $longitude, $radius, $waktu_masuk, $waktu_pulang, $waktu_pulang_otomatis, $school_name, $logo_path, $wajib_foto]);
    } else {
        // Insert
        $sql = "INSERT INTO settings (id, latitude, longitude, radius, waktu_masuk, waktu_pulang, waktu_pulang_otomatis, school_name, school_logo, wajib_foto) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $db->prepare($sql);
        $stmt->execute([$latitude, $longitude, $radius, $waktu_masuk, $waktu_pulang, $waktu_pulang_otomatis, $school_name, $logo_path, $wajib_foto]);
    }

    $message = 'Pengaturan berhasil disimpan.';
}

// Load current settings
$stmt = $db->query('SELECT * FROM settings WHERE id = 1');
$settings = $stmt->fetch(PDO::FETCH_ASSOC);

$latitude = $settings['latitude'] ?? '';
$longitude = $settings['longitude'] ?? '';
$radius = $settings['radius'] ?? '';
$waktu_masuk = $settings['waktu_masuk'] ?? '';
$waktu_pulang = $settings['waktu_pulang'] ?? '';
$waktu_pulang_otomatis = $settings['waktu_pulang_otomatis'] ?? '';
$school_name = $settings['school_name'] ?? '';
$school_logo = $settings['school_logo'] ?? '';
$wajib_foto = $settings['wajib_foto'] ?? 0;

$fullname = $_SESSION['full_name'] ?? $_SESSION['username'];
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Pengaturan Presensi — Eduvay Presensi</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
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

        #map {
            height: 380px;
            width: 100%;
            border-radius: 0.75rem;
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

<body class="min-h-screen text-slate-800 antialiased selection:bg-brand-500 selection:text-white">
    <script>
        // Pre-checking collapse state to avoid layout flashing
        if (localStorage.getItem('sidebar-collapsed') === 'true') {
            document.write('<style>@media (min-width: 768px) { #sidebar-container { width: 0 !important; padding: 0 !important; opacity: 0 !important; overflow: hidden !important; } }</style>');
        }
    </script>
    <div class="min-h-screen flex flex-col md:flex-row" id="app-layout">
        <!-- Sidebar Navigation (Framed Sheet) -->
        <div id="sidebar-container" class="bg-[#f5f7f6] text-[#131416] w-full md:w-[232px] p-4 md:min-h-screen z-20 flex flex-col justify-between flex-shrink-0 transition-all duration-200">
            <div>
                <!-- Brand Title -->
                <div class="flex items-center justify-between md:justify-start md:space-x-2.5 mb-4 pb-3.5 border-b border-[#e4e7e9]">
                    <div class="flex items-center space-x-2.5 min-w-0">
                        <div class="w-7 h-7 rounded-md border border-[#1b6c80] flex items-center justify-center flex-shrink-0 text-[#1b6c80]">
                            <i class="fas fa-calendar-check text-xs"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-[#131416] truncate">Eduvay Presensi</div>
                            <div class="text-xs text-[#595d60]">Panel Admin</div>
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

                    <a href="admin_absensi.php" class="flex items-center space-x-2.5 px-2.5 py-2 hover:bg-[#e8eceb] rounded-md text-[#595d60] hover:text-[#131416] text-[13.5px] font-normal transition-colors">
                        <i class="fas fa-table-columns text-xs w-4 text-center"></i>
                        <span>Dashboard Absensi</span>
                    </a>
                    <a href="rekap_absensi.php"
                        class="flex items-center space-x-2.5 px-2.5 py-2 hover:bg-[#e8eceb] rounded-md text-[#595d60] hover:text-[#131416] text-[13.5px] font-normal transition-colors">
                        <i class="fas fa-clipboard-list text-xs w-4 text-center"></i>
                        <span>Rekap Absensi</span>
                    </a>
                    <a href="manage_guru_absensi.php"
                        class="flex items-center space-x-2.5 px-2.5 py-2 hover:bg-[#e8eceb] rounded-md text-[#595d60] hover:text-[#131416] text-[13.5px] font-normal transition-colors">
                        <i class="fas fa-users text-xs w-4 text-center"></i>
                        <span>Kelola Guru</span>
                    </a>
                    <a href="settings_absensi.php"
                        class="flex items-center space-x-2.5 px-2.5 py-2 bg-[#e8eceb] rounded-md text-[#131416] text-[13.5px] font-medium">
                        <i class="fas fa-sliders text-xs w-4 text-center text-[#1b6c80]"></i>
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

        <!-- Main Content Panel (White Framed Sheet) -->
        <div class="flex-1 bg-white md:border md:border-[#e4e7e9] md:rounded-2xl md:my-2 md:mr-2 p-4 sm:p-6 lg:p-7 overflow-y-auto md:max-h-[calc(100vh-16px)]">
            <!-- Header Title Row -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
                <div class="flex items-start gap-3">
                    <button id="desktop-sidebar-toggle" class="hidden md:flex items-center justify-center w-8 h-8 bg-white rounded-md border border-[#cdced1] hover:bg-[#f4f6f8] text-[#131416] transition-colors text-xs flex-shrink-0 mt-0.5" title="Toggle Sidebar" aria-label="Toggle Sidebar">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div>
                        <h1 class="text-[22px] font-semibold text-[#131416] leading-snug tracking-tight">Pengaturan Aturan Presensi</h1>
                        <p class="text-[#595d60] text-[13.5px] mt-0.5">Konfigurasi geofencing lokasi sekolah, radius toleransi GPS, jam presensi, dan identitas sekolah.</p>
                    </div>
                </div>
                <a href="admin_absensi.php"
                    class="inline-flex items-center gap-1.5 bg-white hover:bg-[#f4f6f8] text-[#131416] border border-[#cdced1] py-1.5 px-3 rounded-md text-[13px] font-medium transition-colors self-start md:self-auto">
                    <i class="fas fa-arrow-left text-xs text-[#595d60]"></i> Dashboard Absensi
                </a>
            </div>

            <!-- Success Notification Badges -->
            <?php if ($message): ?>
                <div id="toast"
                    class="fixed top-4 right-4 bg-emerald-500 text-white px-4 py-2.5 rounded-xl opacity-0 transition-opacity duration-300 z-50 text-xs font-semibold flex items-center gap-2">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <!-- Form configuration container -->
            <form method="POST" enctype="multipart/form-data" class="space-y-6" id="settings-form">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Left: Leaflet Map Container -->
                    <div class="glass-card rounded-2xl p-5 flex flex-col h-full">
                        <h2 class="text-sm font-bold font-display text-slate-800 mb-1 flex items-center gap-2">
                            <i class="fas fa-map-marked-alt text-brand-600"></i> Peta Lokasi Sekolah
                        </h2>
                        <p class="text-[10px] text-slate-400 mb-3">Tarik pin marker atau klik pada peta untuk menentukan titik koordinat utama GPS sekolah.</p>
                        <div id="map" class="border border-slate-200/60 shadow-sm z-10"></div>
                    </div>

                    <!-- Right: Setting Form Fields -->
                    <div class="space-y-6">
                        <!-- Card 1: Geofencing & Location -->
                        <div class="glass-card rounded-2xl p-5 space-y-4">
                            <h3 class="text-sm font-bold font-display text-slate-800 border-b border-slate-100 pb-2 flex items-center gap-2">
                                <i class="fas fa-location-crosshairs text-brand-600"></i> Koordinat & Geofencing
                            </h3>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <!-- Latitude -->
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-500 mb-1.5 uppercase tracking-wide" for="latitude">Latitude</label>
                                    <div class="flex gap-2">
                                        <div class="relative flex-1">
                                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                                <i class="fas fa-map-pin text-xs"></i>
                                            </span>
                                            <input type="text" id="latitude" name="latitude" value="<?= htmlspecialchars($latitude) ?>"
                                                class="w-full pl-9 pr-3 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 bg-white/70 font-semibold" required />
                                        </div>
                                        <button type="button" id="btn-get-location"
                                            class="bg-emerald-600 hover:bg-emerald-700 text-white px-3.5 py-2 rounded-xl text-xs font-semibold shadow-sm transition-all flex items-center gap-1.5 whitespace-nowrap">
                                            <i class="fas fa-gps-location"></i> Tangkap GPS
                                        </button>
                                    </div>
                                    <p id="location-status" class="text-[9px] text-brand-600 font-bold mt-1.5"></p>
                                </div>

                                <!-- Longitude -->
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-500 mb-1.5 uppercase tracking-wide" for="longitude">Longitude</label>
                                    <div class="relative">
                                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                            <i class="fas fa-map-pin text-xs"></i>
                                        </span>
                                        <input type="text" id="longitude" name="longitude" value="<?= htmlspecialchars($longitude) ?>"
                                            class="w-full pl-9 pr-3 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 bg-white/70 font-semibold" required />
                                    </div>
                                </div>

                                <!-- Radius -->
                                <div class="sm:col-span-2">
                                    <label class="block text-[10px] font-bold text-slate-500 mb-1.5 uppercase tracking-wide" for="radius">Radius Toleransi Kehadiran (meter)</label>
                                    <div class="relative">
                                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                            <i class="fas fa-circle-dot text-xs"></i>
                                        </span>
                                        <input type="number" id="radius" name="radius" value="<?= htmlspecialchars($radius) ?>"
                                            class="w-full pl-9 pr-3 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 bg-white/70 font-semibold" required min="0" />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Card 2: Jam Kerja -->
                        <div class="glass-card rounded-2xl p-5 space-y-4">
                            <h3 class="text-sm font-bold font-display text-slate-800 border-b border-slate-100 pb-2 flex items-center gap-2">
                                <i class="fas fa-business-time text-brand-600"></i> Waktu Jam Operasional
                            </h3>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <!-- Jam Masuk -->
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-500 mb-1.5 uppercase tracking-wide" for="waktu_masuk">Batas Masuk (Time In)</label>
                                    <div class="relative">
                                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                            <i class="far fa-clock text-xs"></i>
                                        </span>
                                        <input type="time" id="waktu_masuk" name="waktu_masuk" value="<?= htmlspecialchars($waktu_masuk) ?>"
                                            class="w-full pl-9 pr-3 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 bg-white/70 font-semibold" required step="1" />
                                    </div>
                                </div>

                                <!-- Jam Pulang -->
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-500 mb-1.5 uppercase tracking-wide" for="waktu_pulang">Batas Pulang (Time Out)</label>
                                    <div class="relative">
                                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                            <i class="far fa-clock text-xs"></i>
                                        </span>
                                        <input type="time" id="waktu_pulang" name="waktu_pulang" value="<?= htmlspecialchars($waktu_pulang) ?>"
                                            class="w-full pl-9 pr-3 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 bg-white/70 font-semibold" required step="1" />
                                    </div>
                                </div>

                                <!-- Jam Pulang Otomatis -->
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-500 mb-1.5 uppercase tracking-wide" for="waktu_pulang_otomatis">Batas Pulang Auto</label>
                                    <div class="relative">
                                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                            <i class="far fa-clock text-xs"></i>
                                        </span>
                                        <input type="time" id="waktu_pulang_otomatis" name="waktu_pulang_otomatis"
                                            value="<?= htmlspecialchars($waktu_pulang_otomatis) ?>"
                                            class="w-full pl-9 pr-3 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 bg-white/70 font-semibold" step="1" />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Card 3: Profil Sekolah & Logo -->
                        <div class="glass-card rounded-2xl p-5 space-y-4">
                            <h3 class="text-sm font-bold font-display text-slate-800 border-b border-slate-100 pb-2 flex items-center gap-2">
                                <i class="fas fa-school text-brand-600"></i> Identitas & Atribut
                            </h3>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 mb-1.5 uppercase tracking-wide" for="school_name">Nama Sekolah / Instansi</label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                        <i class="fas fa-university text-xs"></i>
                                    </span>
                                    <input type="text" id="school_name" name="school_name" value="<?= htmlspecialchars($school_name) ?>"
                                        class="w-full pl-9 pr-3.5 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-brand-500 focus:ring-1 focus:ring-brand-500 bg-white/70 font-semibold" required />
                                </div>
                            </div>

                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 mb-1.5 uppercase tracking-wide">Logo Instansi</label>
                                <div class="flex items-center gap-4">
                                    <div class="relative w-20 h-20 rounded-2xl border border-slate-200 bg-slate-50 flex items-center justify-center overflow-hidden flex-shrink-0 group shadow-sm">
                                        <?php if ($school_logo): ?>
                                            <img src="<?= htmlspecialchars($school_logo) ?>" alt="School Logo" class="w-full h-full object-contain" id="logo-preview" />
                                            <div class="absolute inset-0 bg-slate-900/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center gap-1.5">
                                                <button type="button" id="btn-remove-logo"
                                                    class="bg-rose-500 text-white rounded-lg p-1.5 hover:bg-rose-600 transition text-[9px] shadow-sm"
                                                    title="Hapus Logo"><i class="fas fa-trash-alt"></i></button>
                                                <label for="school_logo"
                                                    class="bg-blue-500 text-white rounded-lg p-1.5 hover:bg-blue-600 transition text-[9px] cursor-pointer shadow-sm"
                                                    title="Ganti Logo">
                                                    <i class="fas fa-pen"></i>
                                                </label>
                                            </div>
                                        <?php else: ?>
                                            <img src="" alt="Logo Preview" class="w-full h-full object-contain hidden" id="logo-preview" />
                                            <label for="school_logo" id="logo-placeholder" class="text-slate-300 hover:text-slate-400 text-center cursor-pointer flex flex-col items-center justify-center p-2 w-full h-full">
                                                <i class="fas fa-cloud-upload-alt text-lg mb-1"></i>
                                                <span class="text-[8px] font-semibold leading-tight">Pilih Gambar</span>
                                            </label>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-left">
                                        <p class="text-[10px] text-slate-500 leading-relaxed">Pilih berkas logo sekolah dengan resolusi proporsional. Direkomendasikan berkas berformat PNG transparan.</p>
                                        <input type="file" id="school_logo" name="school_logo" accept="image/*" class="hidden" />
                                        <input type="hidden" name="delete_logo" id="delete-logo-input" value="0" />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Card 4: Fitur Keamanan -->
                        <div class="flex items-center space-x-3 bg-brand-50/50 p-4 rounded-2xl border border-brand-100">
                            <div class="p-2 bg-brand-100/50 rounded-xl text-brand-600">
                                <i class="fas fa-camera text-sm"></i>
                            </div>
                            <div class="flex-1">
                                <div class="flex items-center space-x-2.5">
                                    <input type="checkbox" id="wajib_foto" name="wajib_foto" value="1" <?= ($wajib_foto == 1) ? 'checked' : '' ?>
                                        class="h-4.5 w-4.5 text-brand-600 focus:ring-brand-500 border-slate-300 rounded-lg cursor-pointer" />
                                    <label for="wajib_foto" class="font-bold text-xs text-slate-700 select-none cursor-pointer">Wajibkan Foto Kamera</label>
                                </div>
                                <p class="text-[10px] text-slate-400 mt-1 leading-normal">Guru wajib menyertakan foto wajah bukti *face recognition* saat melakukan presensi masuk & pengajuan izin.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Submit actions row -->
                <div class="flex items-center gap-3 pt-3 border-t border-slate-200/50">
                    <button type="submit"
                        class="bg-brand-600 hover:bg-brand-700 text-white py-2.5 px-6 rounded-xl font-bold text-xs shadow-sm transition-all flex items-center gap-1.5">
                        <i class="fas fa-check"></i> Simpan Pengaturan
                    </button>
                    <button type="button" id="btn-batal"
                        class="border border-slate-200 hover:bg-slate-50 text-slate-500 py-2.5 px-6 rounded-xl text-xs font-semibold transition-all">
                        Reset Formulir
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Map Scripting logic -->
    <script>
        window.defaultLat = <?= $latitude && is_numeric($latitude) ? htmlspecialchars($latitude) : '-6.2088' ?>;
        window.defaultLng = <?= $longitude && is_numeric($longitude) ? htmlspecialchars($longitude) : '106.8456' ?>;
        window.initialSchoolLogo = "<?= htmlspecialchars($school_logo) ?>";
    </script>
    <script src="js/admin_absensi.js"></script>
    <script src="js/admin_settings_absensi.js"></script>
</body>

</html>



