<?php
session_start();
require_once '../config/db_connect.php';

// Ensure user is logged in as admin/kepala sekolah
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . login_url());
    exit;
}

// Data Structure for Administration Menus
$admin_menu = [
    // --- 1. KURIKULUM & PEMBELAJARAN ---
    'kurikulum' => [
        'title' => 'Kurikulum & pembelajaran',
        'icon' => 'journal-bookmark',
        'items' => [
            ['name' => 'Kalender Pendidikan', 'desc' => 'Jadwal kegiatan akademik tahunan.', 'link' => 'admin_administrasi_managedata.php?type=kalender'],
            ['name' => 'Jadwal Pelajaran & Piket', 'desc' => 'Alokasi waktu mapel dan piket guru.', 'link' => 'admin_administrasi_managedata.php?type=jadwal_pelajaran'],
            ['name' => 'Dokumen Kurikulum (KTSP)', 'desc' => 'KTSP, kurikulum, dan muatan lokal.', 'link' => 'admin_administrasi_managedata.php?type=ktsp'],
            ['name' => 'Administrasi Guru', 'desc' => 'Silabus, RPP, dan bahan ajar.', 'link' => 'admin_administrasi_managedata.php?type=admin_guru'],
            ['name' => 'Analisis & Pemetaan', 'desc' => 'SK-KD, KKM, Prota, dan Promes.', 'link' => 'admin_administrasi_managedata.php?type=pemetaan_sk_kd'],
            ['name' => 'Analisis Akademik Guru', 'desc' => 'Rekap analisis UTS/UAS seluruh kelas.', 'link' => 'admin_analisis_akademik.php'],
            ['name' => 'Supervisi Akademik', 'desc' => 'Jadwal, instrumen, dan laporan supervisi kelas.', 'link' => 'admin_supervisi_akademik.php'],
            ['name' => 'Asesmen & Penilaian', 'desc' => 'Legger, analisis hasil, dan remedial.', 'link' => 'admin_administrasi_managedata.php?type=legger'],
            ['name' => 'Laporan Hasil Belajar', 'desc' => 'Arsip rapor, SKHUN, dan ijazah.', 'link' => 'admin_administrasi_managedata.php?type=ijazah']
        ]
    ],

    // --- 2. KESISWAAN ---
    'kesiswaan' => [
        'title' => 'Kesiswaan',
        'icon' => 'mortarboard',
        'items' => [
            ['name' => 'Buku Induk & Klapper', 'desc' => 'Basis data lengkap siswa.', 'link' => 'users.php'],
            ['name' => 'Data Nilai Per Kelas', 'desc' => 'Rekap nilai siswa per kelas.', 'link' => 'admin_nilai_perkelas.php'],
            ['name' => 'Mutasi Siswa', 'desc' => 'Catatan siswa masuk dan keluar.', 'link' => 'admin_administrasi_managedata.php?type=mutasi'],
            ['name' => 'Kenaikan & Kelulusan', 'desc' => 'Daftar kelulusan dan kenaikan kelas.', 'link' => 'admin_administrasi_managedata.php?type=kelulusan'],
            ['name' => 'Prestasi & Karya', 'desc' => 'Arsip prestasi dan karya siswa.', 'link' => 'admin_administrasi_managedata.php?type=prestasi_siswa'],
            ['name' => 'Statistik Siswa', 'desc' => 'Grafik dan rekapitulasi jumlah siswa.', 'link' => 'admin_administrasi_managedata.php?type=statistik'],
            ['name' => 'Tata Tertib & Program 7K', 'desc' => 'Aturan dan program lingkungan sekolah.', 'link' => 'admin_administrasi_managedata.php?type=tata_tertib']
        ]
    ],

    // --- 3. PENDIDIK & TENAGA KEPENDIDIKAN ---
    'ptk' => [
        'title' => 'Pendidik & tenaga kependidikan',
        'icon' => 'people',
        'items' => [
            ['name' => 'Data & File PTK', 'desc' => 'Buku induk dan arsip file guru/staf.', 'link' => 'admin_administrasi_managedata.php?type=file_ptk'],
            ['name' => 'SK Pembagian Tugas', 'desc' => 'SK mengajar dan tugas tambahan.', 'link' => 'admin_administrasi_managedata.php?type=sk'],
            ['name' => 'Presensi PTK', 'desc' => 'Rekap kehadiran guru dan staf.', 'link' => 'admin_absensi.php'],
            ['name' => 'Pembinaan & PKG', 'desc' => 'Pembinaan profesi, PKG, PKB, dan SKP.', 'link' => 'admin_pembinaan_guru.php'],
            ['name' => 'Supervisi Administrasi', 'desc' => 'Pemeriksaan kelengkapan administrasi guru.', 'link' => 'admin_supervisi_admin.php']
        ]
    ],

    // --- 4. KEUANGAN & SARANA PRASARANA ---
    'keuangan_sarpras' => [
        'title' => 'Keuangan & sarana prasarana',
        'icon' => 'building',
        'items' => [
            ['name' => 'Manajemen Keuangan', 'desc' => 'RKAS, BKU, kas pembantu, dan pajak.', 'link' => 'admin_administrasi_managedata.php?type=bku'],
            ['name' => 'Laporan & Realisasi', 'desc' => 'LPJ dan realisasi anggaran.', 'link' => 'admin_administrasi_managedata.php?type=lpj'],
            ['name' => 'Inventaris & Aset', 'desc' => 'Buku inventaris, aset, dan log barang.', 'link' => 'admin_administrasi_managedata.php?type=inventaris'],
            ['name' => 'Pemeliharaan', 'desc' => 'Program dan jadwal perbaikan.', 'link' => 'admin_administrasi_managedata.php?type=pemeliharaan'],
            ['name' => 'Denah & Master Plan', 'desc' => 'Peta sekolah dan dokumen kepemilikan.', 'link' => 'admin_administrasi_managedata.php?type=master_plan']
        ]
    ],

    // --- 5. MANAJEMEN & HUMAS ---
    'manajemen' => [
        'title' => 'Manajemen & humas',
        'icon' => 'briefcase',
        'items' => [
            ['name' => 'Visi, Misi & Program KS', 'desc' => 'Arah kebijakan dan program kerja.', 'link' => 'admin_administrasi_managedata.php?type=program_ks'],
            ['name' => 'Buku Harian KS', 'desc' => 'Catatan harian aktivitas Kepala Sekolah.', 'link' => 'admin_diary_ks.php'],
            ['name' => 'Catatan Khusus', 'desc' => 'Catatan anekdotal siswa dan guru.', 'link' => 'admin_catatan_khusus.php'],
            ['name' => 'Persuratan', 'desc' => 'Surat masuk dan surat keluar.', 'link' => 'admin_administrasi_managedata.php?type=surat_masuk'],
            ['name' => 'Notulen Rapat', 'desc' => 'Catatan hasil rapat dinas/sekolah.', 'link' => 'admin_administrasi_notulen.php'],
            ['name' => 'Buku Tamu', 'desc' => 'Pencatatan tamu sekolah.', 'link' => 'admin_administrasi_managedata.php?type=buku_tamu'],
            ['name' => 'Hubungan Masyarakat', 'desc' => 'Komite sekolah dan MoU kemitraan.', 'link' => 'admin_administrasi_managedata.php?type=komite'],
            ['name' => 'Evaluasi & Akreditasi', 'desc' => 'EDS dan dokumen akreditasi.', 'link' => 'admin_administrasi_managedata.php?type=akreditasi']
        ]
    ]
];

$total_items = 0;
foreach ($admin_menu as $m) {
    $total_items += count($m['items']);
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <title>Administrasi Sekolah — Eduvay</title>
    <link rel="stylesheet" href="../assets/style.css">
    <link rel="stylesheet" href="../assets/admin_antislop.css">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        .adm-header {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1.25rem;
            flex-wrap: wrap;
        }

        .adm-header-left {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-width: 0;
        }

        .adm-header h1 {
            margin: 0;
            font-size: 1.375rem;
            font-weight: 600;
            color: #131416;
            letter-spacing: -0.02em;
        }

        .adm-header p {
            margin: 0.2rem 0 0;
            font-size: 0.8125rem;
            color: #595d60;
        }

        .adm-search-wrap {
            position: relative;
            width: 280px;
            max-width: 100%;
        }

        .adm-search-wrap i {
            position: absolute;
            left: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: #7c8083;
            font-size: 0.8125rem;
            pointer-events: none;
        }

        .adm-search-input {
            width: 100%;
            height: 36px;
            padding: 0 0.75rem 0 2.1rem;
            border: 1px solid #d6d9dc;
            border-radius: 6px;
            font-size: 0.8125rem;
            font-family: inherit;
            background: #ffffff;
            color: #131416;
            box-sizing: border-box;
        }

        .adm-search-input:focus {
            outline: none;
            border-color: #1b6c80;
            box-shadow: 0 0 0 2px rgba(27, 108, 128, 0.12);
        }

        .adm-jump-nav {
            display: flex;
            align-items: center;
            gap: 0.25rem;
            flex-wrap: wrap;
            border-bottom: 1px solid #e4e7e9;
            margin-bottom: 1.5rem;
            padding-bottom: 0;
        }

        .adm-jump-link {
            font-size: 0.8125rem;
            font-weight: 500;
            color: #595d60;
            text-decoration: none;
            padding: 0.55rem 0.75rem;
            border-bottom: 2px solid transparent;
            margin-bottom: -1px;
            white-space: nowrap;
            transition: color 0.15s ease, border-color 0.15s ease;
        }

        .adm-jump-link:hover {
            color: #131416;
            border-bottom-color: #1b6c80;
        }

        .adm-section {
            margin-bottom: 2rem;
            scroll-margin-top: 1rem;
        }

        .adm-section-head {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 0.75rem;
            padding-bottom: 0.45rem;
            border-bottom: 1px solid #eff1f2;
        }

        .adm-section-title {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin: 0;
            font-size: 0.9375rem;
            font-weight: 600;
            color: #131416;
        }

        .adm-section-title i {
            color: #1b6c80;
            font-size: 0.95rem;
        }

        .adm-section-count {
            font-size: 0.75rem;
            color: #595d60;
            font-variant-numeric: tabular-nums;
        }

        .adm-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.75rem;
        }

        .adm-item {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.95rem 1rem;
            background: #ffffff;
            border: 1px solid #e4e7e9;
            border-radius: 8px;
            text-decoration: none;
            color: inherit;
            min-width: 0;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }

        .adm-item:hover {
            border-color: #1b6c80;
            background: #f9fbfc;
        }

        .adm-item-body {
            min-width: 0;
        }

        .adm-item-title {
            font-size: 0.875rem;
            font-weight: 600;
            color: #131416;
            line-height: 1.3;
            margin: 0 0 0.2rem 0;
        }

        .adm-item-desc {
            font-size: 0.8125rem;
            color: #595d60;
            line-height: 1.4;
            margin: 0;
        }

        .adm-item-arrow {
            color: #9ca3af;
            font-size: 0.875rem;
            flex-shrink: 0;
            margin-top: 2px;
            transition: color 0.15s ease, transform 0.15s ease;
        }

        .adm-item:hover .adm-item-arrow {
            color: #1b6c80;
            transform: translateX(2px);
        }

        .adm-empty {
            display: none;
            padding: 2rem 1rem;
            text-align: center;
            color: #595d60;
            font-size: 0.875rem;
            border: 1px dashed #cdced1;
            border-radius: 8px;
        }

        @media (max-width: 1024px) {
            .adm-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 768px) {
            .adm-header {
                flex-direction: column;
                align-items: stretch;
                gap: 0.75rem;
            }

            .adm-search-wrap {
                width: 100%;
            }

            .adm-jump-nav {
                flex-wrap: nowrap;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }

            .adm-grid {
                grid-template-columns: 1fr;
                gap: 0.5rem;
            }

            .adm-item {
                padding: 0.85rem 0.95rem;
            }
        }
    </style>
</head>

<body>
    <div class="dashboard-layout">
        <?php include '../layout/admin_sidebar.php'; ?>

        <main class="main-content">
            <header class="adm-header">
                <div class="adm-header-left">
                    <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle Sidebar">
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>
                    <div>
                        <h1>Administrasi Sekolah</h1>
                        <p><?= $total_items ?> dokumen dan modul manajemen sekolah.</p>
                    </div>
                </div>
                <div class="adm-search-wrap">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" id="admSearch" class="adm-search-input" placeholder="Cari menu administrasi..." aria-label="Cari menu administrasi">
                </div>
            </header>

            <nav class="adm-jump-nav" aria-label="Kategori administrasi">
                <?php foreach ($admin_menu as $key => $menu): ?>
                    <a href="#<?= htmlspecialchars($key) ?>" class="adm-jump-link"><?= htmlspecialchars($menu['title']) ?></a>
                <?php endforeach; ?>
            </nav>

            <?php foreach ($admin_menu as $key => $menu): ?>
                <section class="adm-section" id="<?= htmlspecialchars($key) ?>">
                    <div class="adm-section-head">
                        <h2 class="adm-section-title">
                            <i class="bi bi-<?= htmlspecialchars($menu['icon']) ?>" aria-hidden="true"></i>
                            <span><?= htmlspecialchars($menu['title']) ?></span>
                        </h2>
                        <span class="adm-section-count"><?= count($menu['items']) ?> menu</span>
                    </div>

                    <div class="adm-grid">
                        <?php foreach ($menu['items'] as $item):
                            $href = $item['link'] !== '#' ? $item['link'] : '#';
                            $searchBlob = strtolower($item['name'] . ' ' . $item['desc'] . ' ' . $menu['title']);
                        ?>
                            <a href="<?= htmlspecialchars($href) ?>" class="adm-item" data-search="<?= htmlspecialchars($searchBlob) ?>">
                                <div class="adm-item-body">
                                    <h3 class="adm-item-title"><?= htmlspecialchars($item['name']) ?></h3>
                                    <p class="adm-item-desc"><?= htmlspecialchars($item['desc']) ?></p>
                                </div>
                                <i class="bi bi-chevron-right adm-item-arrow" aria-hidden="true"></i>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>

            <div id="admEmpty" class="adm-empty">
                Tidak ada menu administrasi yang cocok dengan kata kunci pencarian.
            </div>
        </main>
    </div>

    <script src="js/admin_sidebar.js"></script>
    <script>
        (function () {
            const input = document.getElementById('admSearch');
            const sections = document.querySelectorAll('.adm-section');
            const emptyState = document.getElementById('admEmpty');
            if (!input) return;

            input.addEventListener('input', function () {
                const q = this.value.toLowerCase().trim();
                let totalVisible = 0;

                sections.forEach(sec => {
                    const items = sec.querySelectorAll('.adm-item');
                    let secVisible = 0;
                    items.forEach(item => {
                        const hay = item.getAttribute('data-search') || '';
                        const match = q === '' || hay.includes(q);
                        item.style.display = match ? '' : 'none';
                        if (match) {
                            secVisible++;
                            totalVisible++;
                        }
                    });
                    sec.style.display = secVisible > 0 ? '' : 'none';
                });

                if (emptyState) {
                    emptyState.style.display = totalVisible === 0 ? 'block' : 'none';
                }
            });
        })();
    </script>
</body>

</html>
