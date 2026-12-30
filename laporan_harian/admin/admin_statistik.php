<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../config/db_connect.php';

// Auth Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . login_url());
    exit;
}

// Ambil data demografi siswa dari tabel users (role = 'siswa')
$demoQuery = "SELECT 
    assigned_class as class_name,
    COUNT(*) as jumlah_siswa
FROM users 
WHERE role = 'siswa' AND assigned_class IS NOT NULL AND assigned_class != ''
GROUP BY assigned_class 
ORDER BY assigned_class";
$demoStmt = $db->query($demoQuery);
$dataPerKelas = $demoStmt->fetchAll();

// Total siswa dari tabel users
$totalSiswa = $db->query("SELECT COUNT(*) FROM users WHERE role = 'siswa'")->fetchColumn();

// Data detail siswa (gender, agama, dll)
// Get gender distribution from student_details joined with students and users
$dataGender = ['Laki-laki' => 0, 'Perempuan' => 0];

// Query gender dari student_details yang di-link dengan students dan users
$genderQuery = "SELECT 
    sd.gender, 
    COUNT(*) as count 
FROM student_details sd
INNER JOIN students s ON sd.student_id = s.id
INNER JOIN users u ON u.full_name = s.name AND u.assigned_class = s.class_name
WHERE u.role = 'siswa' AND sd.gender IS NOT NULL AND sd.gender != ''
GROUP BY sd.gender";

try {
    $genderStmt = $db->query($genderQuery);
    $genderResults = $genderStmt->fetchAll();

    if (!empty($genderResults)) {
        foreach ($genderResults as $row) {
            $dataGender[$row['gender']] = $row['count'];
        }
    }
} catch (PDOException $e) {
    // If query fails, keep default values
}

// Query untuk data per kelas berdasarkan gender (untuk stacked bar chart)
$dataPerKelasGender = [];
$genderPerKelasQuery = "SELECT 
    u.assigned_class as class_name,
    sd.gender,
    COUNT(*) as count
FROM users u
INNER JOIN students s ON u.full_name = s.name AND u.assigned_class = s.class_name
INNER JOIN student_details sd ON s.id = sd.student_id
WHERE u.role = 'siswa' AND u.assigned_class IS NOT NULL AND u.assigned_class != ''
    AND sd.gender IS NOT NULL AND sd.gender != ''
GROUP BY u.assigned_class, sd.gender
ORDER BY u.assigned_class, sd.gender";

try {
    $genderPerKelasStmt = $db->query($genderPerKelasQuery);
    $genderPerKelasResults = $genderPerKelasStmt->fetchAll();

    // Organize data untuk chart
    foreach ($genderPerKelasResults as $row) {
        $className = $row['class_name'];
        $gender = $row['gender'];

        if (!isset($dataPerKelasGender[$className])) {
            $dataPerKelasGender[$className] = ['Laki-laki' => 0, 'Perempuan' => 0];
        }
        $dataPerKelasGender[$className][$gender] = $row['count'];
    }
} catch (PDOException $e) {
    // If query fails, keep default values
}

// Persiapkan data per kelas untuk stacked bar chart
$classTotalsMap = [];
foreach ($dataPerKelas as $row) {
    $classTotalsMap[$row['class_name']] = (int)$row['jumlah_siswa'];
}
$classLabels = !empty($dataPerKelas) ? array_column($dataPerKelas, 'class_name') : array_keys($dataPerKelasGender);
$perKelasTotals = [];
$lakiLakiData = [];
$perempuanData = [];
foreach ($classLabels as $className) {
    $l = (int)($dataPerKelasGender[$className]['Laki-laki'] ?? 0);
    $p = (int)($dataPerKelasGender[$className]['Perempuan'] ?? 0);
    $lakiLakiData[] = $l;
    $perempuanData[] = $p;
    $perKelasTotals[] = $classTotalsMap[$className] ?? ($l + $p);
}

// Data akademik
$nilaiRataQuery = "SELECT 
    subject,
    AVG(nilai) as rata_rata
FROM student_grades
GROUP BY subject
ORDER BY subject";

try {
    $nilaiRataStmt = $db->query($nilaiRataQuery);
    $dataNilaiRata = $nilaiRataStmt->fetchAll();
} catch (PDOException $e) {
    $dataNilaiRata = [];
}

// Data kehadiran
$kehadiranQuery = "SELECT 
    status,
    COUNT(*) as jumlah
FROM student_attendance
GROUP BY status";

try {
    $kehadiranStmt = $db->query($kehadiranQuery);
    $dataKehadiran = $kehadiranStmt->fetchAll();
} catch (PDOException $e) {
    $dataKehadiran = [
        ['status' => 'Hadir', 'jumlah' => 0],
        ['status' => 'Sakit', 'jumlah' => 0],
        ['status' => 'Izin', 'jumlah' => 0],
        ['status' => 'Alpa', 'jumlah' => 0]
    ];
}

// Data ekstrakurikuler
$ekstraQuery = "SELECT 
    activity_name,
    COUNT(*) as jumlah_peserta
FROM student_activities
GROUP BY activity_name
ORDER BY jumlah_peserta DESC
LIMIT 10";

try {
    $ekstraStmt = $db->query($ekstraQuery);
    $dataEkstra = $ekstraStmt->fetchAll();
} catch (PDOException $e) {
    $dataEkstra = [];
}

// Data prestasi
// Data prestasi
$prestasiQuery = "SELECT 
    category,
    COUNT(*) as jumlah
FROM student_notes
WHERE LOWER(type) = 'prestasi'
GROUP BY category";

try {
    $prestasiStmt = $db->query($prestasiQuery);
    $dataPrestasi = $prestasiStmt->fetchAll();
} catch (PDOException $e) {
    $dataPrestasi = [];
}

// Data pelanggaran
$pelanggaranQuery = "SELECT 
    category,
    COUNT(*) as jumlah
FROM student_notes
WHERE LOWER(type) = 'pelanggaran'
GROUP BY category";

try {
    $pelanggaranStmt = $db->query($pelanggaranQuery);
    $dataPelanggaran = $pelanggaranStmt->fetchAll();
} catch (PDOException $e) {
    $dataPelanggaran = [];
}

// Data Alumni/Mutasi
$mutasiQuery = "SELECT 
    type,
    COUNT(*) as jumlah
FROM student_mutation
GROUP BY type";

try {
    $mutasiStmt = $db->query($mutasiQuery);
    $dataMutasi = $mutasiStmt->fetchAll();
} catch (PDOException $e) {
    $dataMutasi = [];
}

// Data Bimbingan Konseling (Jenis Masalah)
$bkTypeQuery = "SELECT 
    type,
    COUNT(*) as jumlah
FROM consultations
GROUP BY type";

try {
    $bkTypeStmt = $db->query($bkTypeQuery);
    $dataBkType = $bkTypeStmt->fetchAll();
} catch (PDOException $e) {
    $dataBkType = [];
}

// Data Bimbingan Konseling (Tren Bulanan)
$bkTrendQuery = "SELECT 
    strftime('%Y-%m', date) as bulan,
    COUNT(*) as jumlah
FROM consultations
GROUP BY bulan
ORDER BY bulan ASC
LIMIT 12";

try {
    $bkTrendStmt = $db->query($bkTrendQuery);
    $dataBkTrend = $bkTrendStmt->fetchAll();
} catch (PDOException $e) {
    $dataBkTrend = [];
}

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <title>Rekap &amp; Analitik Siswa — Eduvay</title>
    <link rel="stylesheet" href="../assets/style.css">
    <link rel="stylesheet" href="../assets/admin_antislop.css">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        .dashboard-layout {
            overflow-x: hidden;
            max-width: 100vw;
        }

        .main-content {
            flex: 1 1 0%;
            min-width: 0 !important;
            max-width: 100% !important;
            overflow-x: hidden !important;
            box-sizing: border-box !important;
        }

        .stats-strip {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            background: #ffffff;
            border: 1px solid #e4e7e9;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            overflow: hidden;
            max-width: 100%;
        }

        .stats-strip-cell {
            padding: 1rem 1.25rem;
            border-right: 1px solid #e4e7e9;
            min-width: 0;
        }

        .stats-strip-cell:last-child {
            border-right: none;
        }

        .stats-strip-label {
            font-size: 0.8125rem;
            font-weight: 500;
            color: #595d60;
            margin-bottom: 0.35rem;
        }

        .stats-strip-value {
            font-size: 1.75rem;
            font-weight: 500;
            color: #131416;
            line-height: 1.15;
            letter-spacing: -0.02em;
            font-variant-numeric: tabular-nums;
        }

        .stats-strip-sub {
            font-size: 0.75rem;
            color: #595d60;
            margin-top: 0.25rem;
        }

        .chart-section {
            background: #ffffff;
            padding: 1.25rem 1.5rem 1.5rem;
            border: 1px solid #e4e7e9;
            border-radius: 10px;
            margin-bottom: 1.25rem;
            min-width: 0;
            max-width: 100%;
            overflow: hidden;
            box-sizing: border-box;
        }

        .chart-section-head {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 1rem;
            padding-bottom: 0.875rem;
            margin-bottom: 1rem;
            border-bottom: 1px solid #eff1f2;
            flex-wrap: wrap;
        }

        .chart-section h2 {
            font-size: 1rem;
            font-weight: 600;
            margin: 0;
            color: #131416;
        }

        .chart-section-meta {
            font-size: 0.75rem;
            color: #595d60;
        }

        .chart-subhead {
            font-size: 0.8125rem;
            font-weight: 500;
            color: #595d60;
            margin: 0 0 0.75rem 0;
        }

        .chart-container {
            position: relative;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            height: 290px;
            overflow: hidden;
        }

        .chart-container canvas {
            max-width: 100% !important;
        }

        .chart-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1.5rem;
            min-width: 0;
        }

        .chart-grid > div {
            min-width: 0;
        }

        .tab-content {
            display: none;
            min-width: 0;
            max-width: 100%;
        }

        .tab-content.active {
            display: block;
        }

        @media (max-width: 1024px) {
            .chart-grid {
                grid-template-columns: minmax(0, 1fr);
            }
        }

        .tabs {
            display: flex;
            gap: 0.25rem;
            margin-bottom: 1.25rem;
            border-bottom: 1px solid #e4e7e9;
            flex-wrap: wrap;
        }

        .tab {
            padding: 0.625rem 0.95rem;
            background: transparent;
            border: none;
            color: #595d60;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            border-bottom: 2px solid transparent;
            margin-bottom: -1px;
            transition: color 0.15s ease, border-color 0.15s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
        }

        .tab.active {
            color: #131416;
            font-weight: 600;
            border-bottom-color: #1b6c80;
        }

        .tab:hover {
            color: #131416;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .empty-state-box {
            border: 1px dashed #cdced1;
            border-radius: 8px;
            padding: 1.5rem;
            text-align: left;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .empty-state-box h4 {
            color: #131416;
            font-size: 0.875rem;
            font-weight: 600;
            margin: 0 0 0.25rem 0;
        }

        .empty-state-box p {
            color: #595d60;
            font-size: 0.8125rem;
            margin: 0;
        }

        .stats-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1.25rem;
            font-size: 0.8125rem;
        }

        .stats-table th,
        .stats-table td {
            padding: 0.6rem 0.75rem;
            border-bottom: 1px solid #eff1f2;
            text-align: left;
        }

        .stats-table th.num,
        .stats-table td.num {
            text-align: right;
            font-variant-numeric: tabular-nums;
        }

        .stats-table tbody tr:last-child td {
            border-bottom: none;
        }

        /* Desktop: Proper button sizing */
        @media (min-width: 769px) {
            .header {
                display: flex !important;
                justify-content: space-between !important;
                align-items: center !important;
                flex-direction: row !important;
            }

            .header>div {
                display: flex !important;
                flex-direction: row !important;
                align-items: center !important;
                gap: 0.5rem !important;
            }

            .btn {
                padding: 0.5rem 1rem !important;
                font-size: 0.9375rem !important;
                min-width: auto !important;
                max-width: none !important;
                width: auto !important;
            }

            .btn i {
                font-size: 1rem !important;
                margin-right: 0.25rem !important;
            }

            .btn span {
                display: inline !important;
            }
        }

        /* Mobile Responsive Styles */
        @media (max-width: 768px) {

            /* Main content */
            .main-content {
                padding: 1rem !important;
            }

            /* Overall text smaller on mobile */
            body {
                font-size: 0.8rem !important;
            }

            /* Strict Horizontal Header for Mobile */
            .header {
                display: flex !important;
                flex-direction: row !important;
                justify-content: space-between !important;
                align-items: center !important;
                gap: 0.5rem !important;
                margin-bottom: 1rem !important;
                width: 100% !important;
                padding: 0 !important;
                height: 4rem !important;
                visibility: visible !important;
                opacity: 1 !important;
                background: transparent !important;
            }

            .header-left {
                display: flex !important;
                flex-direction: row !important;
                align-items: center !important;
                gap: 0.6rem !important;
                flex: 1 !important;
                min-width: 0 !important;
                visibility: visible !important;
            }

            .header-title {
                display: flex !important;
                flex-direction: column !important;
                min-width: 0 !important;
                justify-content: center !important;
            }

            .header h1 {
                font-size: 1rem !important;
                font-weight: 700 !important;
                margin: 0 !important;
                line-height: 1.2 !important;
                white-space: nowrap !important;
                overflow: hidden !important;
                text-overflow: ellipsis !important;
                color: var(--text-main) !important;
            }

            .header p {
                font-size: 0.7rem !important;
                margin: 0 !important;
                line-height: 1.2 !important;
                white-space: nowrap !important;
                overflow: hidden !important;
                text-overflow: ellipsis !important;
                color: var(--text-muted) !important;
            }

            .header-actions {
                display: flex !important;
                flex-direction: row !important;
                gap: 0.4rem !important;
                flex-shrink: 0 !important;
                align-items: center !important;
                margin-left: auto !important;
            }

            /* Sidebar toggle adjustments */
            .sidebar-toggle {
                width: 2rem !important;
                height: 2rem !important;
                padding: 0.4rem !important;
                flex-shrink: 0 !important;
                display: flex !important;
                flex-direction: column !important;
                justify-content: space-around !important;
                margin: 0 !important;
            }

            .sidebar-toggle span {
                height: 2px !important;
            }

            .stats-table {
                display: block;
                width: 100%;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
            /* Button responsiveness (header actions only, keep text buttons intact) */
            .header-actions .btn {
                padding: 0.4rem !important;
                height: 2.25rem !important;
                width: 2.25rem !important;
                min-width: 2.25rem !important;
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                border-radius: 0.5rem !important;
            }

            .header-actions .btn i {
                margin: 0 !important;
                font-size: 1rem !important;
            }

            .header-actions .btn span {
                display: none !important;
            }

            /* Force 2 Columns for Statistics Strip on Mobile */
            .stats-strip {
                grid-template-columns: repeat(2, 1fr);
            }

            .stats-strip-cell {
                border-bottom: 1px solid #e4e7e9;
            }

            .stats-strip-cell:nth-child(2n) {
                border-right: none;
            }

            .stats-strip-cell:nth-last-child(-n+2) {
                border-bottom: none;
            }

            .stats-strip-value {
                font-size: 1.5rem;
            }

            /* Chart adjustments */
            .chart-container {
                height: 240px !important;
            }

            .chart-section {
                padding: 1rem !important;
            }

            .chart-grid {
                grid-template-columns: 1fr !important;
            }

            .tabs {
                gap: 0.25rem !important;
                overflow-x: auto;
                flex-wrap: nowrap;
            }

            .tab {
                padding: 0.5rem 0.75rem !important;
                font-size: 0.8125rem !important;
                white-space: nowrap;
            }
        }
    </style>
</head>

<body>
    <div class="dashboard-layout">
        <?php include '../layout/admin_sidebar.php'; ?>

        <main class="main-content">
            <header class="header">
                <div class="header-left">
                    <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle Sidebar">
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>
                    <div class="header-title">
                        <h1 style="font-size: 1.375rem; font-weight: 600; letter-spacing: -0.02em;">Rekap &amp; Analitik Siswa</h1>
                        <p style="font-size: 0.8125rem; color: #595d60;">Demografi, capaian akademik, kehadiran, bimbingan, dan mutasi siswa.</p>
                    </div>
                </div>
                <div class="header-actions">
                    <a href="admin_administrasi.php" class="btn btn-secondary" title="Kembali">
                        <i class="bi bi-arrow-left"></i> <span>Kembali</span>
                    </a>
                </div>
            </header>

            <!-- Summary Strip (Single divided container, zero icon boxes) -->
            <div class="stats-strip" role="region" aria-label="Ringkasan data siswa">
                <div class="stats-strip-cell">
                    <div class="stats-strip-label">Total siswa aktif</div>
                    <div class="stats-strip-value"><?= number_format((int)$totalSiswa, 0, ',', '.') ?></div>
                    <div class="stats-strip-sub">Akun siswa terdaftar</div>
                </div>
                <div class="stats-strip-cell">
                    <div class="stats-strip-label">Rombongan belajar</div>
                    <div class="stats-strip-value"><?= number_format(count($dataPerKelas), 0, ',', '.') ?></div>
                    <div class="stats-strip-sub">Kelas dengan siswa</div>
                </div>
                <div class="stats-strip-cell">
                    <div class="stats-strip-label">Total prestasi</div>
                    <div class="stats-strip-value"><?= number_format((int)array_sum(array_column($dataPrestasi, 'jumlah')), 0, ',', '.') ?></div>
                    <div class="stats-strip-sub">Catatan prestasi</div>
                </div>
                <div class="stats-strip-cell">
                    <div class="stats-strip-label">Ekstrakurikuler</div>
                    <div class="stats-strip-value"><?= number_format(count($dataEkstra), 0, ',', '.') ?></div>
                    <div class="stats-strip-sub">Program aktif</div>
                </div>
            </div>

            <!-- Tabs -->
            <div class="tabs" role="tablist">
                <button type="button" class="tab active" role="tab" onclick="switchTab('demografi', this)">Demografi</button>
                <button type="button" class="tab" role="tab" onclick="switchTab('akademik', this)">Akademik</button>
                <button type="button" class="tab" role="tab" onclick="switchTab('nonakademik', this)">Non-Akademik</button>
                <button type="button" class="tab" role="tab" onclick="switchTab('bimbingan', this)">Bimbingan</button>
                <button type="button" class="tab" role="tab" onclick="switchTab('alumni', this)">Mutasi &amp; Alumni</button>
            </div>

            <!-- Tab Content: Demografi -->
            <div id="tab-demografi" class="tab-content active">
                <div class="chart-section">
                    <div class="chart-section-head">
                        <h2>Demografi siswa</h2>
                        <span class="chart-section-meta"><?= count($classLabels) ?> kelas · <?= number_format((int)$totalSiswa, 0, ',', '.') ?> siswa</span>
                    </div>
                    <?php if (count($classLabels) > 0): ?>
                        <div class="chart-grid">
                            <div>
                                <h3 class="chart-subhead">Jumlah siswa per kelas</h3>
                                <div class="chart-container">
                                    <canvas id="chartPerKelas"></canvas>
                                </div>
                            </div>
                            <div>
                                <h3 class="chart-subhead">Distribusi jenis kelamin</h3>
                                <?php if (array_sum($dataGender) > 0): ?>
                                    <div class="chart-container">
                                        <canvas id="chartGender"></canvas>
                                    </div>
                                <?php else: ?>
                                    <div class="empty-state-box">
                                        <div>
                                            <h4>Data jenis kelamin belum lengkap</h4>
                                            <p>Lengkapi profil jenis kelamin siswa agar distribusi tampil akurat.</p>
                                        </div>
                                        <a href="users.php" class="btn btn-secondary btn-sm">Kelola Siswa</a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <table class="stats-table">
                            <thead>
                                <tr>
                                    <th>Kelas</th>
                                    <th class="num">Laki-laki</th>
                                    <th class="num">Perempuan</th>
                                    <th class="num">Total siswa</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($classLabels as $idx => $clsName): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($clsName) ?></td>
                                        <td class="num"><?= $lakiLakiData[$idx] > 0 || $perempuanData[$idx] > 0 ? $lakiLakiData[$idx] : '-' ?></td>
                                        <td class="num"><?= $lakiLakiData[$idx] > 0 || $perempuanData[$idx] > 0 ? $perempuanData[$idx] : '-' ?></td>
                                        <td class="num" style="font-weight: 600; color: #131416;"><?= $perKelasTotals[$idx] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="empty-state-box">
                            <div>
                                <h4>Belum ada data rombongan belajar</h4>
                                <p>Tambahkan kelas dan akun siswa untuk melihat grafik demografi sekolah.</p>
                            </div>
                            <a href="users.php" class="btn btn-primary btn-sm">Tambah Siswa</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tab Content: Akademik -->
            <div id="tab-akademik" class="tab-content">
                <div class="chart-section">
                    <div class="chart-section-head">
                        <h2>Rata-rata nilai per mata pelajaran</h2>
                        <span class="chart-section-meta">Skala 0–100</span>
                    </div>
                    <?php if (count($dataNilaiRata) > 0): ?>
                        <div class="chart-container">
                            <canvas id="chartNilaiRata"></canvas>
                        </div>
                        <table class="stats-table">
                            <thead>
                                <tr>
                                    <th>Mata pelajaran</th>
                                    <th class="num">Rata-rata nilai</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dataNilaiRata as $nr): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($nr['subject']) ?></td>
                                        <td class="num" style="font-weight: 500;"><?= number_format((float)$nr['rata_rata'], 1, ',', '.') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="empty-state-box">
                            <div>
                                <h4>Data nilai akademik belum tersedia</h4>
                                <p>Input nilai siswa per kelas terlebih dahulu untuk menampilkan rata-rata mapel.</p>
                            </div>
                            <a href="admin_nilai_perkelas.php" class="btn btn-secondary btn-sm">Buka Nilai Per Kelas</a>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="chart-section">
                    <div class="chart-section-head">
                        <h2>Prestasi siswa</h2>
                        <span class="chart-section-meta"><?= (int)array_sum(array_column($dataPrestasi, 'jumlah')) ?> catatan</span>
                    </div>
                    <?php if (count($dataPrestasi) > 0): ?>
                        <div class="chart-container">
                            <canvas id="chartPrestasi"></canvas>
                        </div>
                    <?php else: ?>
                        <div class="empty-state-box">
                            <div>
                                <h4>Belum ada catatan prestasi</h4>
                                <p>Data prestasi akademik maupun non-akademik akan tampil setelah diinput.</p>
                            </div>
                            <a href="admin_administrasi_managedata.php?type=prestasi_siswa" class="btn btn-secondary btn-sm">Kelola Prestasi</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tab Content: Non-Akademik -->
            <div id="tab-nonakademik" class="tab-content">
                <div class="chart-section">
                    <div class="chart-section-head">
                        <h2>Rekap kehadiran siswa</h2>
                        <?php $totalKehadiran = (int)array_sum(array_column($dataKehadiran, 'jumlah')); ?>
                        <span class="chart-section-meta"><?= number_format($totalKehadiran, 0, ',', '.') ?> entri presensi</span>
                    </div>
                    <?php if ($totalKehadiran > 0): ?>
                        <div class="chart-container">
                            <canvas id="chartKehadiran"></canvas>
                        </div>
                        <table class="stats-table">
                            <thead>
                                <tr>
                                    <th>Status</th>
                                    <th class="num">Jumlah</th>
                                    <th class="num">Persentase</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dataKehadiran as $kh): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($kh['status']) ?></td>
                                        <td class="num"><?= number_format((int)$kh['jumlah'], 0, ',', '.') ?></td>
                                        <td class="num"><?= $totalKehadiran > 0 ? number_format(((int)$kh['jumlah'] / $totalKehadiran) * 100, 1, ',', '.') . '%' : '-' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="empty-state-box">
                            <div>
                                <h4>Belum ada data kehadiran siswa</h4>
                                <p>Presensi yang diisi wali kelas akan dirangkum otomatis di sini.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="chart-section">
                    <div class="chart-section-head">
                        <h2>Ekstrakurikuler</h2>
                        <span class="chart-section-meta"><?= count($dataEkstra) ?> program</span>
                    </div>
                    <?php if (count($dataEkstra) > 0): ?>
                        <div class="chart-container">
                            <canvas id="chartEkstra"></canvas>
                        </div>
                    <?php else: ?>
                        <div class="empty-state-box">
                            <div>
                                <h4>Data ekstrakurikuler belum tersedia</h4>
                                <p>Catat keikutsertaan ekstrakurikuler siswa melalui menu Administrasi Kelas.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="chart-section">
                    <div class="chart-section-head">
                        <h2>Pelanggaran siswa</h2>
                        <span class="chart-section-meta"><?= (int)array_sum(array_column($dataPelanggaran, 'jumlah')) ?> catatan</span>
                    </div>
                    <?php if (count($dataPelanggaran) > 0): ?>
                        <div class="chart-container">
                            <canvas id="chartPelanggaran"></canvas>
                        </div>
                    <?php else: ?>
                        <div class="empty-state-box">
                            <div>
                                <h4>Belum ada catatan pelanggaran</h4>
                                <p>Catatan kedisiplinan siswa akan ditampilkan berdasarkan kategori di sini.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tab Content: Bimbingan -->
            <div id="tab-bimbingan" class="tab-content">
                <div class="chart-section">
                    <div class="chart-section-head">
                        <h2>Perkembangan &amp; bimbingan konseling</h2>
                    </div>

                    <?php if (count($dataBkType) > 0 || count($dataBkTrend) > 0): ?>
                        <div class="chart-grid">
                            <div>
                                <h3 class="chart-subhead">Jenis masalah konsultasi</h3>
                                <div class="chart-container">
                                    <canvas id="chartBkType"></canvas>
                                </div>
                            </div>
                            <div>
                                <h3 class="chart-subhead">Tren konsultasi bulanan</h3>
                                <div class="chart-container">
                                    <canvas id="chartBkTrend"></canvas>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="empty-state-box">
                            <div>
                                <h4>Data bimbingan konseling belum tersedia</h4>
                                <p>Input catatan konseling siswa melalui menu Administrasi Kelas.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tab Content: Alumni -->
            <div id="tab-alumni" class="tab-content">
                <div class="chart-section">
                    <div class="chart-section-head">
                        <h2>Mutasi &amp; kelulusan siswa</h2>
                        <span class="chart-section-meta"><?= (int)array_sum(array_column($dataMutasi, 'jumlah')) ?> catatan</span>
                    </div>
                    <?php if (count($dataMutasi) > 0): ?>
                        <div class="chart-container">
                            <canvas id="chartMutasi"></canvas>
                        </div>
                    <?php else: ?>
                        <div class="empty-state-box">
                            <div>
                                <h4>Data mutasi dan kelulusan belum tersedia</h4>
                                <p>Tambahkan catatan perpindahan masuk/keluar melalui Buku Mutasi Siswa.</p>
                            </div>
                            <a href="admin_administrasi_managedata.php?type=mutasi" class="btn btn-secondary btn-sm">Buka Buku Mutasi</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </main>
    </div>

    <script>
        function switchTab(tabName, clickedBtn) {
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.remove('active');
            });
            document.querySelectorAll('.tab').forEach(tab => {
                tab.classList.remove('active');
                tab.setAttribute('aria-selected', 'false');
            });
            const targetContent = document.getElementById('tab-' + tabName);
            if (targetContent) {
                targetContent.classList.add('active');
            }
            if (clickedBtn) {
                clickedBtn.classList.add('active');
                clickedBtn.setAttribute('aria-selected', 'true');
            } else {
                document.querySelectorAll('.tab').forEach(tab => {
                    const onclickAttr = tab.getAttribute('onclick') || '';
                    if (onclickAttr.includes("'" + tabName + "'")) {
                        tab.classList.add('active');
                        tab.setAttribute('aria-selected', 'true');
                    }
                });
            }
            // Render or resize Chart.js instances inside the now-visible tab
            if (typeof window.renderAdminStatistikTab === 'function') {
                requestAnimationFrame(() => window.renderAdminStatistikTab(tabName));
            }
        }
        window.adminStatistikData = {
            perKelasLabels: <?= json_encode($classLabels) ?>,
            perKelasTotals: <?= json_encode($perKelasTotals) ?>,
            lakiLakiData: <?= json_encode($lakiLakiData) ?>,
            perempuanData: <?= json_encode($perempuanData) ?>,
            genderLabels: <?= json_encode(array_keys($dataGender)) ?>,
            genderValues: <?= json_encode(array_values($dataGender)) ?>,
            nilaiRataSubjects: <?= json_encode(array_column($dataNilaiRata, 'subject')) ?>,
            nilaiRataValues: <?= json_encode(array_column($dataNilaiRata, 'rata_rata')) ?>,
            kehadiranLabels: <?= json_encode(array_column($dataKehadiran, 'status')) ?>,
            kehadiranValues: <?= json_encode(array_column($dataKehadiran, 'jumlah')) ?>,
            ekstraLabels: <?= json_encode(array_column($dataEkstra, 'activity_name')) ?>,
            ekstraValues: <?= json_encode(array_column($dataEkstra, 'jumlah_peserta')) ?>,
            prestasiLabels: <?= json_encode(array_column($dataPrestasi, 'category')) ?>,
            prestasiValues: <?= json_encode(array_column($dataPrestasi, 'jumlah')) ?>,
            pelanggaranLabels: <?= json_encode(array_column($dataPelanggaran, 'category')) ?>,
            pelanggaranValues: <?= json_encode(array_column($dataPelanggaran, 'jumlah')) ?>,
            bkTypeLabels: <?= json_encode(array_column($dataBkType, 'type')) ?>,
            bkTypeValues: <?= json_encode(array_column($dataBkType, 'jumlah')) ?>,
            bkTrendLabels: <?= json_encode(array_column($dataBkTrend, 'bulan')) ?>,
            bkTrendValues: <?= json_encode(array_column($dataBkTrend, 'jumlah')) ?>,
            mutasiLabels: <?= json_encode(array_column($dataMutasi, 'type')) ?>,
            mutasiValues: <?= json_encode(array_column($dataMutasi, 'jumlah')) ?>
        };
    </script>
    <script src="js/admin_sidebar.js"></script>
    <script src="js/admin_statistik.js?v=<?= @filemtime(__DIR__ . '/js/admin_statistik.js') ?: '2' ?>"></script>
</body>

</html>
