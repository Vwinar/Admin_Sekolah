<?php
require_once '../config/db_connect.php';

// Validasi Admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . login_url());
    exit();
}

$user_id  = $_SESSION['user_id'];
$fullname = $_SESSION['full_name'] ?? ($_SESSION['username'] ?? 'Admin');

// Ambil nama sekolah aktif
$school_name = 'Sekolah';
try {
    $s_stmt = $db->query("SELECT school_name FROM settings LIMIT 1");
    $s_row  = $s_stmt ? $s_stmt->fetch(PDO::FETCH_ASSOC) : null;
    if ($s_row && !empty($s_row['school_name'])) {
        $school_name = $s_row['school_name'];
    }
} catch (Exception $e) {}

// Indonesian day and month names
$days = [
    'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
    'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'
];
$months = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
];

$formatted_today = ($days[date('l')] ?? date('l')) . ', ' . date('d') . ' ' . ($months[date('m')] ?? date('m')) . ' ' . date('Y');

// Database Real-Time Statistics
$today           = date('Y-m-d');
$total_guru      = 0;
$hadir_today     = 0;
$terlambat_today = 0;
$izin_today      = 0;
$dl_today        = 0;

try {
    $total_guru = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'guru'")->fetchColumn();

    $stmt_hadir = $db->prepare("SELECT COUNT(*) FROM attendance WHERE date = ? AND status = 'Hadir'");
    $stmt_hadir->execute([$today]);
    $hadir_today = (int)$stmt_hadir->fetchColumn();

    $stmt_terlambat = $db->prepare("SELECT COUNT(*) FROM attendance WHERE date = ? AND status = 'Terlambat'");
    $stmt_terlambat->execute([$today]);
    $terlambat_today = (int)$stmt_terlambat->fetchColumn();

    $stmt_izin = $db->prepare("SELECT COUNT(*) FROM izin WHERE date = ? AND status = 'approved' AND jenis_izin != 'dinas_luar'");
    $stmt_izin->execute([$today]);
    $izin_today = (int)$stmt_izin->fetchColumn();

    $stmt_dl = $db->prepare("SELECT COUNT(*) FROM izin WHERE date = ? AND status = 'approved' AND jenis_izin = 'dinas_luar'");
    $stmt_dl->execute([$today]);
    $dl_today = (int)$stmt_dl->fetchColumn();
} catch (Exception $e) {}

$belum_absen = max(0, $total_guru - ($hadir_today + $terlambat_today + $izin_today + $dl_today));
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <title>Dashboard Presensi — <?= htmlspecialchars($school_name) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: {
                            50: '#e6f1f4',
                            500: '#1b6c80',
                            600: '#1b6c80',
                            700: '#145363',
                            900: '#131416',
                        }
                    }
                }
            }
        }
    </script>
    <style>
        body {
            font-family: 'IBM Plex Sans', system-ui, -apple-system, sans-serif;
            background-color: #f5f7f6;
            color: #131416;
            -webkit-font-smoothing: antialiased;
        }

        .num {
            font-variant-numeric: tabular-nums;
        }

        /* Desktop Sidebar Collapse Transitions */
        @media (min-width: 768px) {
            #sidebar-container {
                transition: width 0.25s ease, padding 0.25s ease, opacity 0.25s ease;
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

<body class="min-h-screen antialiased">
    <script>
        if (localStorage.getItem('sidebar-collapsed') === 'true') {
            document.write('<style>@media (min-width: 768px) { #sidebar-container { width: 0 !important; padding: 0 !important; opacity: 0 !important; overflow: hidden !important; } }</style>');
        }
    </script>

    <div class="min-h-screen flex flex-col md:flex-row" id="app-layout">
        <!-- Sidebar Navigation (Framed Sheet) -->
        <aside id="sidebar-container" class="bg-[#f5f7f6] text-[#131416] w-full md:w-[232px] p-4 md:min-h-screen z-20 flex flex-col justify-between flex-shrink-0">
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

                    <a href="admin_absensi.php"
                        class="flex items-center space-x-2.5 px-2.5 py-2 bg-[#e8eceb] rounded-md text-[#131416] text-[13.5px] font-medium">
                        <i class="fas fa-table-columns text-xs w-4 text-center text-[#1b6c80]"></i>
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
        </aside>

        <!-- Main Content Sheet -->
        <main class="flex-1 bg-white md:border md:border-[#e4e7e9] md:rounded-2xl md:my-2 md:mr-2 p-4 sm:p-6 lg:p-7 overflow-y-auto md:max-h-[calc(100vh-16px)]">
            <!-- Page Title Row -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
                <div class="flex items-start gap-3">
                    <button id="desktop-sidebar-toggle" class="hidden md:flex items-center justify-center w-8 h-8 bg-white rounded-md border border-[#cdced1] hover:bg-[#f4f6f8] text-[#131416] transition-colors text-xs flex-shrink-0 mt-0.5" title="Toggle Sidebar" aria-label="Toggle Sidebar">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div>
                        <h1 class="text-[22px] font-semibold text-[#131416] leading-snug tracking-tight">Dashboard Presensi</h1>
                        <p class="text-[#595d60] text-[13.5px] mt-0.5"><?= htmlspecialchars($formatted_today) ?> · <?= $hadir_today + $terlambat_today ?> hadir, <?= $izin_today ?> izin, <?= $dl_today ?> DL, dan <?= $belum_absen ?> belum tercatat dari <?= $total_guru ?> guru.</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <a href="settings_absensi.php" class="inline-flex items-center gap-1.5 bg-white hover:bg-[#f4f6f8] text-[#131416] border border-[#cdced1] px-3 py-1.5 rounded-md text-[13px] font-medium transition-colors">
                        Pengaturan
                    </a>
                    <a href="rekap_absensi.php" class="inline-flex items-center gap-1.5 bg-[#131416] hover:bg-[#292c30] text-white px-3.5 py-1.5 rounded-md text-[13px] font-medium transition-colors">
                        Buka Rekap Absensi
                    </a>
                </div>
            </div>

            <!-- Divided 5-Column Hairline KPI Strip -->
            <section class="grid grid-cols-2 lg:grid-cols-5 border border-[#e4e7e9] rounded-lg bg-white overflow-hidden mb-6" aria-label="Ringkasan presensi hari ini">
                <div class="p-4 sm:p-5 border-b lg:border-b-0 border-r border-[#e4e7e9]">
                    <p class="text-[13px] font-medium text-[#595d60]">Guru terdaftar</p>
                    <p class="text-[28px] font-normal text-[#131416] leading-tight mt-1.5 num"><?= $total_guru ?></p>
                    <p class="text-xs text-[#676b6e] mt-1">Total akun pengajar</p>
                </div>
                <div class="p-4 sm:p-5 border-b lg:border-b-0 lg:border-r border-[#e4e7e9]">
                    <p class="text-[13px] font-medium text-[#595d60]">Hadir tepat waktu</p>
                    <p class="text-[28px] font-normal text-[#131416] leading-tight mt-1.5 num"><?= $hadir_today ?></p>
                    <p class="text-xs text-[#1e7b4f] mt-1">Tercatat hari ini</p>
                </div>
                <div class="p-4 sm:p-5 border-b lg:border-b-0 border-r border-[#e4e7e9]">
                    <p class="text-[13px] font-medium text-[#595d60]">Terlambat</p>
                    <p class="text-[28px] font-normal text-[#131416] leading-tight mt-1.5 num"><?= $terlambat_today ?></p>
                    <p class="text-xs <?= $terlambat_today > 0 ? 'text-[#92400e]' : 'text-[#676b6e]' ?> mt-1">Melewati batas masuk</p>
                </div>
                <div class="p-4 sm:p-5 border-b lg:border-b-0 lg:border-r border-[#e4e7e9]">
                    <p class="text-[13px] font-medium text-[#595d60]">Izin disetujui</p>
                    <p class="text-[28px] font-normal text-[#131416] leading-tight mt-1.5 num"><?= $izin_today ?></p>
                    <p class="text-xs text-[#676b6e] mt-1">Status approved hari ini</p>
                </div>
                <div class="p-4 sm:p-5 col-span-2 lg:col-span-1">
                    <p class="text-[13px] font-medium text-[#595d60]">Dinas luar (DL)</p>
                    <p class="text-[28px] font-normal text-[#131416] leading-tight mt-1.5 num"><?= $dl_today ?></p>
                    <p class="text-xs text-[#1b6c80] mt-1">Penugasan luar hari ini</p>
                </div>
            </section>

            <!-- Directory of Presensi Modules (Flat ruled panel, no tinted icon boxes) -->
            <section class="border border-[#e4e7e9] rounded-lg bg-white overflow-hidden mb-6">
                <div class="px-5 py-3.5 border-b border-[#e4e7e9]">
                    <h2 class="text-[15px] font-semibold text-[#131416]">Modul Manajemen Presensi</h2>
                    <p class="text-[13px] text-[#595d60] mt-0.5">Akses langsung ke rekap bulanan, pengelolaan wajah guru, dan pengaturan koordinat GPS.</p>
                </div>
                <div class="divide-y divide-[#eff1f2]">
                    <a href="rekap_absensi.php" class="flex items-center justify-between gap-4 px-5 py-4 hover:bg-[#f4f6f8] transition-colors">
                        <div class="min-w-0">
                            <div class="text-sm font-medium text-[#131416]">Rekap Absensi Bulanan</div>
                            <p class="text-[13px] text-[#595d60] mt-0.5">Lihat matriks kehadiran harian guru, ringkasan statistik bulanan, dan cetak laporan A4 landscape.</p>
                        </div>
                        <span class="text-[13px] font-medium text-[#1b6c80] whitespace-nowrap flex-shrink-0">Buka rekap &rarr;</span>
                    </a>
                    <a href="manage_guru_absensi.php" class="flex items-center justify-between gap-4 px-5 py-4 hover:bg-[#f4f6f8] transition-colors">
                        <div class="min-w-0">
                            <div class="text-sm font-medium text-[#131416]">Kelola Guru &amp; Verifikasi Wajah</div>
                            <p class="text-[13px] text-[#595d60] mt-0.5">Kelola akun guru, setujui atau tolak pendaftaran koordinat pengenalan wajah, dan reset wajah.</p>
                        </div>
                        <span class="text-[13px] font-medium text-[#1b6c80] whitespace-nowrap flex-shrink-0">Kelola guru &rarr;</span>
                    </a>
                    <a href="settings_absensi.php" class="flex items-center justify-between gap-4 px-5 py-4 hover:bg-[#f4f6f8] transition-colors">
                        <div class="min-w-0">
                            <div class="text-sm font-medium text-[#131416]">Pengaturan Jam &amp; Lokasi Presensi</div>
                            <p class="text-[13px] text-[#595d60] mt-0.5">Atur batas waktu masuk/pulang, titik koordinat sekolah, radius toleransi GPS, dan mode wajib foto.</p>
                        </div>
                        <span class="text-[13px] font-medium text-[#1b6c80] whitespace-nowrap flex-shrink-0">Pengaturan &rarr;</span>
                    </a>
                    <a href="dashboard_admin.php" class="flex items-center justify-between gap-4 px-5 py-4 hover:bg-[#f4f6f8] transition-colors">
                        <div class="min-w-0">
                            <div class="text-sm font-medium text-[#131416]">Kembali ke Dashboard Laporan Harian</div>
                            <p class="text-[13px] text-[#595d60] mt-0.5">Buka panel utama administrasi sekolah, monitoring laporan KBM, supervisi, dan nilai akademik.</p>
                        </div>
                        <span class="text-[13px] font-medium text-[#595d60] whitespace-nowrap flex-shrink-0">Dashboard utama &rarr;</span>
                    </a>
                </div>
            </section>

            <!-- Maintenance / Destructive Actions (Placed cleanly at bottom instead of floating FABs) -->
            <section class="border border-[#e4e7e9] rounded-lg bg-white overflow-hidden">
                <div class="px-5 py-3.5 border-b border-[#e4e7e9]">
                    <h2 class="text-[15px] font-semibold text-[#131416]">Pemeliharaan &amp; Reset Data</h2>
                    <p class="text-[13px] text-[#595d60] mt-0.5">Tindakan di bawah ini bersifat permanen dan tidak dapat dibatalkan.</p>
                </div>
                <div class="divide-y divide-[#eff1f2]">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-5 py-4">
                        <div>
                            <div class="text-sm font-medium text-[#131416]">Kosongkan berkas foto uploads</div>
                            <p class="text-[13px] text-[#595d60] mt-0.5">Menghapus berkas foto bukti presensi pada folder uploads untuk menghemat ruang penyimpanan.</p>
                        </div>
                        <button type="button" onclick="showUploadsConfirmDialog()"
                            class="inline-flex items-center justify-center px-3 py-1.5 rounded-md border border-[#cdced1] bg-white hover:bg-[#fffbeb] hover:border-[#fde68a] text-[#92400e] text-[13px] font-medium whitespace-nowrap flex-shrink-0 transition-colors">
                            Kosongkan Uploads
                        </button>
                    </div>
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-5 py-4">
                        <div>
                            <div class="text-sm font-medium text-[#131416]">Reset seluruh data absensi</div>
                            <p class="text-[13px] text-[#595d60] mt-0.5">Menghapus semua log kehadiran, data izin, dan foto bukti absen. Akun guru dan laporan harian tetap aman.</p>
                        </div>
                        <button type="button" onclick="showConfirmDialog()"
                            class="inline-flex items-center justify-center px-3 py-1.5 rounded-md border border-[#fecaca] bg-[#ffedea] hover:bg-[#c4242a] text-[#831c1e] hover:text-white text-[13px] font-medium whitespace-nowrap flex-shrink-0 transition-colors">
                            Reset Data Absensi
                        </button>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <!-- Reset Database Confirmation Modal Dialog -->
    <div id="confirmDialog"
        class="hidden fixed inset-0 bg-[#131416]/45 flex items-center justify-center p-4 z-50">
        <div class="bg-white p-6 rounded-lg shadow-lg max-w-md w-full border border-[#e4e7e9] transform transition-colors duration-200 scale-95 opacity-0" id="confirmDialogContainer">
            <h3 class="text-[17px] font-semibold text-[#131416] mb-2">Reset seluruh data absensi</h3>
            <p class="text-[#595d60] text-[13.5px] leading-relaxed mb-5">
                Tindakan ini akan menghapus <strong>semua</strong> catatan kehadiran, pengajuan izin, serta seluruh foto bukti absen guru. Akun guru dan laporan harian tidak akan dihapus. Tindakan ini tidak dapat dibatalkan.
            </p>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="hideConfirmDialog()"
                    class="px-3.5 py-1.5 border border-[#cdced1] text-[#131416] rounded-md hover:bg-[#f4f6f8] text-[13px] font-medium transition-colors">
                    Batal
                </button>
                <button type="button" onclick="proceedToReset()"
                    class="px-3.5 py-1.5 bg-[#c4242a] hover:opacity-90 text-white rounded-md text-[13px] font-medium transition-opacity">
                    Ya, Reset Data
                </button>
            </div>
        </div>
    </div>

    <!-- Clear Uploads Confirmation Modal Dialog -->
    <div id="uploadsConfirmDialog"
        class="hidden fixed inset-0 bg-[#131416]/45 flex items-center justify-center p-4 z-50">
        <div class="bg-white p-6 rounded-lg shadow-lg max-w-md w-full border border-[#e4e7e9] transform transition-colors duration-200 scale-95 opacity-0" id="uploadsConfirmDialogContainer">
            <h3 class="text-[17px] font-semibold text-[#131416] mb-2">Kosongkan berkas uploads</h3>
            <p class="text-[#595d60] text-[13.5px] leading-relaxed mb-5">
                Apakah Anda yakin ingin menghapus seluruh berkas foto bukti absensi dan lampiran di folder uploads? Tindakan ini bersifat permanen.
            </p>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="hideUploadsConfirmDialog()"
                    class="px-3.5 py-1.5 border border-[#cdced1] text-[#131416] rounded-md hover:bg-[#f4f6f8] text-[13px] font-medium transition-colors">
                    Batal
                </button>
                <button type="button" onclick="proceedToClearUploads()"
                    class="px-3.5 py-1.5 bg-[#131416] hover:bg-[#292c30] text-white rounded-md text-[13px] font-medium transition-colors">
                    Kosongkan
                </button>
            </div>
        </div>
    </div>

    <!-- Client-side Scripts -->
    <script>window.CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;</script>
    <script src="js/admin_absensi.js"></script>
</body>

</html>
