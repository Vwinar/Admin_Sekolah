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

// Fetch Teachers for Dropdowns
$teachers = [];
$class_teacher_map = [];
if (isset($_SESSION['user_id'])) {
    try {
        $stmt_teachers = $db->query("SELECT id, full_name, nip, assigned_class FROM users WHERE role IN ('admin', 'guru') ORDER BY full_name ASC");
        while ($row_t = $stmt_teachers->fetch()) {
            $teachers[$row_t['id']] = $row_t['full_name'];
            if (!empty($row_t['assigned_class'])) {
                $class_teacher_map[$row_t['assigned_class']] = $row_t['id'];
            }
        }
    } catch (Exception $e) {}
}

// Fetch School Rooms (for Pemeliharaan / Sarpras)
$school_rooms = [];
if (isset($_SESSION['user_id'])) {
    try {
        $stmt_rooms = $db->query("SELECT id, name FROM school_rooms ORDER BY name ASC");
        while ($row_r = $stmt_rooms->fetch()) {
            $school_rooms[$row_r['id']] = $row_r['name'];
        }
    } catch (Exception $e) {}
}

// Fetch Classes
$school_classes = [];
if (isset($_SESSION['user_id'])) {
    try {
        $stmt_c = $db->query("SELECT id, name FROM classes ORDER BY name ASC");
        while ($row_c = $stmt_c->fetch()) {
            $school_classes[] = $row_c['name'];
        }
    } catch (Exception $e) {}
}

$type = $_GET['type'] ?? '';

// Fetch Students for Mutasi Dropdown if needed
$students_list = [];
if ($type === 'mutasi' && isset($_SESSION['user_id'])) {
    try {
        $stmt_s = $db->query("SELECT id, name, class_name FROM students ORDER BY class_name ASC, name ASC");
        while ($row_s = $stmt_s->fetch()) {
            $students_list[$row_s['id']] = $row_s['name'] . ' (' . $row_s['class_name'] . ')';
        }
    } catch (Exception $e) {}
}

// --- CUSTOM REDIRECTS FOR COMPLEX FORMS ---
if ($type === 'supervisi_admin') {
    header('Location: admin_supervisi_admin.php');
    exit;
}
if ($type === 'pembinaan_guru') {
    header('Location: admin_pembinaan_guru.php');
    exit;
}
if ($type === 'catatan_khusus') {
    header('Location: admin_catatan_khusus.php');
    exit;
}
if ($type === 'statistik') {
    header('Location: admin_statistik.php');
    exit;
}
if ($type === 'notulen') {
    header('Location: admin_administrasi_notulen.php');
    exit;
}
if ($type === 'diary_ks') {
    header('Location: admin_diary_ks.php');
    exit;
}
if ($type === 'master_plan') {
    header('Location: admin_master_plan.php');
    exit;
}

// --- MASTER DATA & ADMINISTRASI CONFIGURATION MAPPING ---
$config = [
    // 1. DATA POKOK PENDIDIKAN
    'mapel' => [
        'category' => 'pokok',
        'table' => 'subjects',
        'title' => 'Mata Pelajaran',
        'desc' => 'Master data mata pelajaran resmi sekolah untuk guru dan siswa.',
        'icon' => 'fa-book-bookmark',
        'badge_color' => '#15803d',
        'fields' => ['name']
    ],
    'kelas' => [
        'category' => 'pokok',
        'table' => 'classes',
        'title' => 'Kelas & Rombongan Belajar',
        'desc' => 'Master data kelas dan rombongan belajar peserta didik.',
        'icon' => 'fa-chalkboard',
        'badge_color' => '#0284c7',
        'fields' => ['name']
    ],
    'ruang' => [
        'category' => 'pokok',
        'table' => 'school_rooms',
        'title' => 'Ruang & Fasilitas Sekolah',
        'desc' => 'Master ruang kelas, laboratorium, perpustakaan, dan kantor.',
        'icon' => 'fa-door-open',
        'badge_color' => '#1b6c80',
        'fields' => ['name', 'category', 'area', 'condition', 'pic', 'notes']
    ],

    // 2. KURIKULUM & PEMBELAJARAN
    'kalender' => [
        'category' => 'kurikulum',
        'table' => 'school_documents',
        'title' => 'Kalender Pendidikan',
        'desc' => 'Jadwal dan alokasi waktu kegiatan akademik tahunan sekolah.',
        'icon' => 'fa-calendar-days',
        'badge_color' => '#0891b2',
        'fields' => ['title', 'file_path', 'description']
    ],
    'jadwal_pelajaran' => [
        'category' => 'kurikulum',
        'table' => 'school_documents',
        'title' => 'Jadwal Pelajaran & Piket',
        'desc' => 'Alokasi waktu tatap muka mapel dan pembagian jadwal piket guru.',
        'icon' => 'fa-clock',
        'badge_color' => '#0891b2',
        'fields' => ['title', 'file_path', 'description']
    ],
    'ktsp' => [
        'category' => 'kurikulum',
        'table' => 'school_documents',
        'title' => 'Dokumen Kurikulum (KOSP/KTSP)',
        'desc' => 'KTSP, KOSP, Muatan Lokal, dan landasan kurikulum sekolah.',
        'icon' => 'fa-file-lines',
        'badge_color' => '#0891b2',
        'fields' => ['title', 'file_path', 'description']
    ],
    'admin_guru' => [
        'category' => 'kurikulum',
        'table' => 'school_documents',
        'title' => 'Administrasi Guru (Silabus / RPP / Modul)',
        'desc' => 'Perangkat ajar guru, modul pembelajaran, dan RPP/silabus per kelas.',
        'icon' => 'fa-folder-open',
        'badge_color' => '#0891b2',
        'fields' => ['title', 'class_name', 'related_user_id', 'file_path', 'description']
    ],
    'pemetaan_sk_kd' => [
        'category' => 'kurikulum',
        'table' => 'school_documents',
        'title' => 'Analisis & Pemetaan (CP, TP, ATP, KKTP)',
        'desc' => 'Analisis Capaian Pembelajaran, Alur Tujuan, dan Kriteria Kelulusan.',
        'icon' => 'fa-diagram-project',
        'badge_color' => '#0891b2',
        'fields' => ['title', 'class_name', 'related_user_id', 'file_path', 'description']
    ],
    'legger' => [
        'category' => 'kurikulum',
        'table' => 'school_documents',
        'title' => 'Legger Nilai Siswa',
        'desc' => 'Rekapitulasi nilai rapor dan prestasi belajar per semester.',
        'icon' => 'fa-table-list',
        'badge_color' => '#0891b2',
        'fields' => ['title', 'category', 'semester', 'class_name', 'related_user_id', 'file_path', 'description']
    ],
    'ijazah' => [
        'category' => 'kurikulum',
        'table' => 'school_documents',
        'title' => 'Arsip Ijazah & SKHUN',
        'desc' => 'Penyimpanan berkas dan nomor seri ijazah kelulusan siswa.',
        'icon' => 'fa-certificate',
        'badge_color' => '#0891b2',
        'fields' => ['title', 'file_path', 'description']
    ],
    'kkm' => [
        'category' => 'kurikulum',
        'table' => 'school_documents',
        'title' => 'Dokumen Penetapan KKM / KKTP',
        'desc' => 'Kriteria Ketuntasan Minimal dan penetapan nilai acuan.',
        'icon' => 'fa-sliders',
        'badge_color' => '#0891b2',
        'fields' => ['title', 'file_path', 'description']
    ],

    // 3. KESISWAAN
    'mutasi' => [
        'category' => 'kesiswaan',
        'table' => 'student_mutation',
        'title' => 'Buku Mutasi Siswa',
        'desc' => 'Catatan berkas perpindahan siswa masuk dan siswa keluar.',
        'icon' => 'fa-arrow-right-arrow-left',
        'badge_color' => '#2563eb',
        'fields' => ['date', 'student_id', 'student_name', 'type', 'from_school', 'to_school', 'reason']
    ],
    'kelulusan' => [
        'category' => 'kesiswaan',
        'table' => 'school_documents',
        'title' => 'Buku Kenaikan & Kelulusan',
        'desc' => 'Daftar rekapitulasi kelulusan akhir dan kenaikan kelas siswa.',
        'icon' => 'fa-user-graduate',
        'badge_color' => '#2563eb',
        'fields' => ['title', 'file_path', 'description']
    ],
    'prestasi_siswa' => [
        'category' => 'kesiswaan',
        'table' => 'school_documents',
        'title' => 'Dokumen Prestasi Siswa',
        'desc' => 'Arsip piagam dan medali perlombaan akademik/non-akademik siswa.',
        'icon' => 'fa-trophy',
        'badge_color' => '#2563eb',
        'fields' => ['title', 'file_path', 'description']
    ],
    'karya_siswa' => [
        'category' => 'kesiswaan',
        'table' => 'school_documents',
        'title' => 'Karya & Kreativitas Siswa',
        'desc' => 'Portofolio karya sastra, seni, dan karya ilmiah siswa.',
        'icon' => 'fa-palette',
        'badge_color' => '#2563eb',
        'fields' => ['title', 'file_path', 'description']
    ],
    'tata_tertib' => [
        'category' => 'kesiswaan',
        'table' => 'school_documents',
        'title' => 'Tata Tertib & Program 7K',
        'desc' => 'Peraturan tata tertib siswa dan program kebersihan/keindahan 7K.',
        'icon' => 'fa-clipboard-list',
        'badge_color' => '#2563eb',
        'fields' => ['title', 'file_path', 'description']
    ],

    // 4. PENDIDIK & TENAGA KEPENDIDIKAN (PTK)
    'file_ptk' => [
        'category' => 'ptk',
        'table' => 'school_documents',
        'title' => 'File / Berkas Portofolio PTK',
        'desc' => 'Arsip ijazah, sertifikat pendidik, dan SK pengangkatan guru/staf.',
        'icon' => 'fa-id-card',
        'badge_color' => '#059669',
        'fields' => ['title', 'file_path', 'description']
    ],
    'sk' => [
        'category' => 'ptk',
        'table' => 'school_documents',
        'title' => 'SK Pembagian Tugas Guru',
        'desc' => 'Surat Keputusan pembagian jam mengajar dan tugas tambahan PTK.',
        'icon' => 'fa-file-signature',
        'badge_color' => '#059669',
        'fields' => ['title', 'related_user_id', 'category', 'file_path']
    ],
    'buku_induk_ptk' => [
        'category' => 'ptk',
        'table' => 'school_documents',
        'title' => 'Buku Induk Pegawai',
        'desc' => 'Data riwayat kepangkatan, masa kerja, dan arsip data PTK.',
        'icon' => 'fa-address-book',
        'badge_color' => '#059669',
        'fields' => ['title', 'file_path', 'description']
    ],
    'pkb' => [
        'category' => 'ptk',
        'table' => 'school_documents',
        'title' => 'Laporan PKB & Sertifikat Seminar',
        'desc' => 'Pengembangan Keprofesian Berkelanjutan dan diklat pelatihan guru.',
        'icon' => 'fa-graduation-cap',
        'badge_color' => '#059669',
        'fields' => ['title', 'file_path', 'description']
    ],
    'pkg' => [
        'category' => 'ptk',
        'table' => 'school_documents',
        'title' => 'Laporan PKG / SKP / Kinerja',
        'desc' => 'Penilaian Kinerja Guru dan Sasaran Kinerja Pegawai.',
        'icon' => 'fa-chart-line',
        'badge_color' => '#059669',
        'fields' => ['title', 'file_path', 'description']
    ],

    // 5. SARANA PRASARANA & KEUANGAN
    'rkas' => [
        'category' => 'sarpras',
        'table' => 'school_documents',
        'title' => 'RKAS / RKT / RAPBS',
        'desc' => 'Rencana Kegiatan dan Anggaran Sekolah serta rencana kerja tahunan.',
        'icon' => 'fa-file-invoice-dollar',
        'badge_color' => '#d97706',
        'fields' => ['title', 'file_path', 'description']
    ],
    'bku' => [
        'category' => 'sarpras',
        'table' => 'school_finance',
        'title' => 'Buku Kas Umum (BKU)',
        'desc' => 'Pencatatan arus kas masuk, pengeluaran, dan bukti transaksi keuangan.',
        'icon' => 'fa-wallet',
        'badge_color' => '#d97706',
        'fields' => ['date', 'type', 'amount', 'category', 'description', 'proof_file']
    ],
    'lpj' => [
        'category' => 'sarpras',
        'table' => 'school_documents',
        'title' => 'LPJ Keuangan & SPJ',
        'desc' => 'Laporan Pertanggungjawaban dana BOS dan bantuan operasional.',
        'icon' => 'fa-receipt',
        'badge_color' => '#d97706',
        'fields' => ['title', 'category', 'related_user_id', 'file_path', 'description']
    ],
    'inventaris' => [
        'category' => 'sarpras',
        'table' => 'school_inventory',
        'title' => 'Buku Inventaris Barang',
        'desc' => 'Pencatatan sarana prasarana, kondisi barang, dan lokasi penempatan.',
        'icon' => 'fa-boxes-stacked',
        'badge_color' => '#d97706',
        'fields' => ['item_name', 'quantity', 'condition', 'location', 'acquisition_date', 'price', 'notes']
    ],
    'pemeliharaan' => [
        'category' => 'sarpras',
        'table' => 'school_logs',
        'title' => 'Pemeliharaan Sarpras',
        'desc' => 'Jadwal perbaikan berkala, renovasi ruang, dan pemeliharaan alat.',
        'icon' => 'fa-wrench',
        'badge_color' => '#d97706',
        'fields' => ['date', 'subject', 'details', 'notes']
    ],

    // 6. MANAJEMEN, PERSURATAN & HUMAS
    'program_ks' => [
        'category' => 'manajemen',
        'table' => 'school_documents',
        'title' => 'Program Kerja KS',
        'desc' => 'Program kerja manajerial, supervisi, dan kewirausahaan Kepala Sekolah.',
        'icon' => 'fa-briefcase',
        'badge_color' => '#7e22ce',
        'fields' => ['title', 'file_path', 'description']
    ],
    'surat_masuk' => [
        'category' => 'manajemen',
        'table' => 'school_correspondence',
        'title' => 'Surat Masuk',
        'desc' => 'Arsip surat dinas masuk beserta lembar disposisi Kepala Sekolah.',
        'icon' => 'fa-envelope-open-text',
        'badge_color' => '#7e22ce',
        'fields' => ['reference_number', 'date', 'sender', 'subject', 'file_path', 'disposition']
    ],
    'surat_keluar' => [
        'category' => 'manajemen',
        'table' => 'school_correspondence',
        'title' => 'Surat Keluar',
        'desc' => 'Arsip surat dinas keluar, nomor agenda, dan berkas pengiriman.',
        'icon' => 'fa-paper-plane',
        'badge_color' => '#7e22ce',
        'fields' => ['reference_number', 'date', 'sender', 'subject', 'file_path']
    ],
    'buku_tamu' => [
        'category' => 'manajemen',
        'table' => 'school_guest_book',
        'title' => 'Buku Tamu Dinas & Umum',
        'desc' => 'Pencatatan kunjungan tamu dinas, orang tua, dan instansi mitra.',
        'icon' => 'fa-book',
        'badge_color' => '#7e22ce',
        'fields' => ['date', 'time_in', 'time_out', 'name', 'organization', 'position', 'phone', 'purpose', 'pic_school', 'result']
    ],
    'komite' => [
        'category' => 'manajemen',
        'table' => 'school_documents',
        'title' => 'Dokumen Komite Sekolah',
        'desc' => 'Struktur kepengurusan komite, berita acara rapat, dan AD/ART.',
        'icon' => 'fa-handshake',
        'badge_color' => '#7e22ce',
        'fields' => ['title', 'file_path', 'description']
    ],
    'mou' => [
        'category' => 'manajemen',
        'table' => 'school_documents',
        'title' => 'Dokumen MoU Kemitraan',
        'desc' => 'Nota kesepahaman kerja sama dengan puskesmas, kepolisian, dan mitra.',
        'icon' => 'fa-file-contract',
        'badge_color' => '#7e22ce',
        'fields' => ['title', 'file_path', 'description']
    ],
    'sop' => [
        'category' => 'manajemen',
        'table' => 'school_documents',
        'title' => 'Standar Operasional Prosedur (SOP)',
        'desc' => 'Pedoman baku pelaksanaan pelayanan dan operasional satuan pendidikan.',
        'icon' => 'fa-shield-halved',
        'badge_color' => '#7e22ce',
        'fields' => ['title', 'file_path', 'description']
    ],
    'akreditasi' => [
        'category' => 'manajemen',
        'table' => 'school_documents',
        'title' => 'Dokumen Akreditasi & IASP',
        'desc' => 'Arsip instrumen akreditasi, portofolio bukti fisik, dan sertifikat.',
        'icon' => 'fa-award',
        'badge_color' => '#7e22ce',
        'fields' => ['title', 'file_path', 'description']
    ]
];

// Helper: Indonesian Date
if (!function_exists('tgl_indo')) {
    function tgl_indo($tanggal) {
        if (!$tanggal || $tanggal === '0000-00-00') return '-';
        $bulan = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
        ];
        $pecahkan = explode('-', date('Y-m-d', strtotime($tanggal)));
        return (int)$pecahkan[2] . ' ' . $bulan[(int)$pecahkan[1]] . ' ' . $pecahkan[0];
    }
}

// Check whether to show the Master Data Hub or a specific Data Management Table
$is_hub_view = empty($type) || !array_key_exists($type, $config);

// If HUB VIEW, pre-calculate live record counts for each master item
$item_counts = [];
$cat_kpi = ['pokok' => 0, 'kurikulum' => 0, 'kesiswaan' => 0, 'sarpras' => 0, 'ptk' => 0, 'manajemen' => 0];

if ($is_hub_view) {
    try {
        $res_doc = $db->query("SELECT type, COUNT(*) as cnt FROM school_documents GROUP BY type")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        $res_log = $db->query("SELECT type, COUNT(*) as cnt FROM school_logs GROUP BY type")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        $res_cor = $db->query("SELECT type, COUNT(*) as cnt FROM school_correspondence GROUP BY type")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        $cnt_subjects = (int)($db->query("SELECT COUNT(*) FROM subjects")->fetchColumn() ?: 0);
        $cnt_classes  = (int)($db->query("SELECT COUNT(*) FROM classes")->fetchColumn() ?: 0);
        $cnt_rooms    = 0;
        try { $cnt_rooms = (int)($db->query("SELECT COUNT(*) FROM school_rooms")->fetchColumn() ?: 0); } catch (Exception $e) {}
        $cnt_mutasi   = 0;
        try { $cnt_mutasi = (int)($db->query("SELECT COUNT(*) FROM student_mutation")->fetchColumn() ?: 0); } catch (Exception $e) {}
        $cnt_inv      = 0;
        try { $cnt_inv = (int)($db->query("SELECT COUNT(*) FROM school_inventory")->fetchColumn() ?: 0); } catch (Exception $e) {}
        $cnt_fin      = 0;
        try { $cnt_fin = (int)($db->query("SELECT COUNT(*) FROM school_finance")->fetchColumn() ?: 0); } catch (Exception $e) {}
        $cnt_guest    = 0;
        try { $cnt_guest = (int)($db->query("SELECT COUNT(*) FROM school_guest_book")->fetchColumn() ?: 0); } catch (Exception $e) {}

        foreach ($config as $k => $item) {
            $c = 0;
            if ($k === 'mapel') $c = $cnt_subjects;
            elseif ($k === 'kelas') $c = $cnt_classes;
            elseif ($k === 'ruang') $c = $cnt_rooms;
            elseif ($k === 'mutasi') $c = $cnt_mutasi;
            elseif ($k === 'inventaris') $c = $cnt_inv;
            elseif ($k === 'bku') $c = $cnt_fin;
            elseif ($k === 'buku_tamu') $c = $cnt_guest;
            elseif ($k === 'surat_masuk') $c = (int)($res_cor['masuk'] ?? 0);
            elseif ($k === 'surat_keluar') $c = (int)($res_cor['keluar'] ?? 0);
            elseif ($k === 'pemetaan_sk_kd') $c = (int)($res_doc['admin_guru'] ?? 0);
            else {
                $c = (int)($res_doc[$k] ?? $res_log[$k] ?? 0);
            }
            $item_counts[$k] = $c;
            $cat_kpi[$item['category']] = ($cat_kpi[$item['category']] ?? 0) + $c;
        }
    } catch (Exception $e) {}
}

// IF SPECIFIC TYPE VIEW: Setup Table, Fields, and Handle POST Actions
$current_config = !$is_hub_view ? $config[$type] : null;
$table_name = $current_config['table'] ?? '';
$page_title = $current_config['title'] ?? 'Pusat Data Master';
$fields = $current_config['fields'] ?? [];
$msg = '';
$action = $_POST['action'] ?? '';

if (!$is_hub_view && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if ($action === 'add' || $action === 'edit') {
        $data = [];
        $file_uploaded = null;
        $file_error = false;
        
        if (isset($_FILES['file_upload']) && $_FILES['file_upload']['error'] === UPLOAD_ERR_OK) {
            $check = validate_uploaded_document($_FILES['file_upload'], 2 * 1024 * 1024);
            if (!$check['ok']) {
                $msg = "Gagal: " . $check['error'];
                $file_error = true;
            } else {
                $uploadDir = '../uploads/administrasi/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $fileName = time() . '_' . uniqid() . '.' . $check['ext'];
                if (move_uploaded_file($_FILES['file_upload']['tmp_name'], $uploadDir . $fileName)) {
                    $file_uploaded = $uploadDir . $fileName;
                } else {
                    $msg = "Gagal: Gagal mengunggah berkas fisik.";
                    $file_error = true;
                }
            }
        }

        if (!$file_error) {
            foreach ($fields as $field) {
                if (isset($_POST[$field])) {
                    $data[$field] = $_POST[$field];
                }
                if (strpos($field, 'file') !== false || $field === 'proof_file') {
                    if ($file_uploaded) {
                        $data[$field] = $file_uploaded;
                    } elseif ($action === 'edit' && isset($_POST['existing_' . $field])) {
                        $data[$field] = $_POST['existing_' . $field];
                    }
                }
            }

            // Add 'type' column for shared multi-type tables
            if ($table_name === 'school_documents' || $table_name === 'school_logs' || $table_name === 'school_correspondence') {
                $data['type'] = ($table_name === 'school_correspondence' && $type === 'surat_masuk') ? 'masuk' :
                    (($table_name === 'school_correspondence' && $type === 'surat_keluar') ? 'keluar' :
                        (($type === 'pemetaan_sk_kd') ? 'admin_guru' : $type));
            }

            try {
                if ($action === 'add') {
                    $cols_str = implode(", ", array_keys($data));
                    $vals_str = implode(", ", array_fill(0, count($data), "?"));
                    $stmt = $db->prepare("INSERT INTO $table_name ($cols_str) VALUES ($vals_str)");
                    $stmt->execute(array_values($data));
                    $msg = "Data berhasil ditambahkan.";
                } elseif ($action === 'edit') {
                    $id = $_POST['id'] ?? 0;
                    $set_str = "";
                    foreach ($data as $key => $val) {
                        $set_str .= "$key = ?, ";
                    }
                    $set_str = rtrim($set_str, ", ");
                    $values = array_values($data);
                    $values[] = $id;

                    $stmt = $db->prepare("UPDATE $table_name SET $set_str WHERE id = ?");
                    $stmt->execute($values);
                    $msg = "Data berhasil diperbarui.";
                }
            } catch (Exception $e) {
                $msg = "Gagal menyimpan data: " . $e->getMessage();
            }
        }
    } elseif ($action === 'delete') {
        $id = $_POST['id'] ?? 0;
        try {
            // Delete file physically if exists
            $cols_to_fetch = [];
            if (in_array('file_path', $fields)) $cols_to_fetch[] = 'file_path';
            if (in_array('proof_file', $fields)) $cols_to_fetch[] = 'proof_file';

            if (!empty($cols_to_fetch)) {
                $cols_query = implode(", ", $cols_to_fetch);
                $stmt_file = $db->prepare("SELECT $cols_query FROM $table_name WHERE id = ?");
                $stmt_file->execute([$id]);
                $row_file = $stmt_file->fetch();

                if ($row_file) {
                    $files_to_delete = [];
                    if (!empty($row_file['file_path'])) $files_to_delete[] = $row_file['file_path'];
                    if (!empty($row_file['proof_file'])) $files_to_delete[] = $row_file['proof_file'];

                    foreach ($files_to_delete as $file_path) {
                        $absolute_path = __DIR__ . '/' . $file_path;
                        if (file_exists($absolute_path)) {
                            @unlink($absolute_path);
                        }
                    }
                }
            }

            $stmt = $db->prepare("DELETE FROM $table_name WHERE id = ?");
            $stmt->execute([$id]);
            $msg = "Data berhasil dihapus.";
        } catch (Exception $e) {
            $msg = "Gagal menghapus data: " . $e->getMessage();
        }
    }
}

// Fetch Records for Specific Type View
$rows = [];
if (!$is_hub_view) {
    try {
        $query = "SELECT * FROM $table_name";
        $params = [];

        if ($table_name === 'school_documents' || $table_name === 'school_logs') {
            $query .= " WHERE type = ?";
            $params[] = ($type === 'pemetaan_sk_kd') ? 'admin_guru' : $type;

            if ($type === 'pemetaan_sk_kd') {
                $query .= " AND title IN ('CP', 'TP', 'ATP', 'KKTP', 'Analisis CP', 'Perumusan TP', 'Penyusunan ATP', 'Pemetaan P5', 'Asesmen Diagnostik')";
            }
        } elseif ($table_name === 'school_correspondence') {
            $c_type = ($type === 'surat_masuk') ? 'masuk' : 'keluar';
            $query .= " WHERE type = ?";
            $params[] = $c_type;
        }

        $query .= " ORDER BY id DESC";
        $stmt = $db->prepare($query);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    } catch (Exception $e) {
        $rows = [];
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $is_hub_view ? 'Pusat Data Master & Administrasi' : 'Kelola ' . htmlspecialchars($page_title) ?></title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <style>
        :root {
            --radius-lg: 0.75rem;
            --brand-green-deep: #131416;
            --brand-green-medium: #1b6c80;
            --brand-green-soft: #e6f1f4;
            --brand-green-border: #b8d8e0;
            --border-color: #e4e7e9;
            --surface-color: #ffffff;
            --bg-muted: #f5f7f6;
            --text-heading: #131416;
            --text-body: #131416;
            --text-muted: #595d60;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #f8fafc;
            color: var(--text-body);
        }

        /* Enforce Radius LG everywhere */
        .card,
        .btn,
        .badge,
        .btn-action,
        .kpi-card,
        .filter-tab,
        .search-input,
        .form-control,
        .modal-box,
        .modal-content,
        .alert,
        .master-card {
            border-radius: var(--radius-lg) !important;
        }

        /* ── Header Styling ── */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .header-left-box {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .header-title-box h1 {
            font-size: 1.375rem;
            font-weight: 800;
            color: var(--text-heading);
            margin: 0;
            letter-spacing: -0.02em;
        }

        .header-title-box p {
            font-size: 0.813rem;
            color: var(--text-muted);
            margin: 0.2rem 0 0 0;
        }

        .date-pill-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: #ffffff;
            border: 1px solid var(--border-color);
            color: var(--text-body);
            font-size: 0.813rem;
            font-weight: 600;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
        }

        /* ── KPI Summary Cards ── */
        .kpi-summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .kpi-card {
            background: #ffffff;
            border: 1px solid var(--border-color);
            padding: 1rem 1.15rem;
            display: flex;
            align-items: center;
            gap: 0.875rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }

        .kpi-card:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.06);
        }

        .kpi-icon-wrapper {
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            border-radius: var(--radius-lg);
            flex-shrink: 0;
        }

        .icon-pokok { background: #ecfdf5; color: #059669; }
        .icon-kurikulum { background: #e0f2fe; color: #0284c7; }
        .icon-sarpras { background: #fef3c7; color: #d97706; }
        .icon-manajemen { background: #faf5ff; color: #7e22ce; }

        .kpi-content {
            display: flex;
            flex-direction: column;
        }

        .kpi-label {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--text-muted);
            line-height: 1.2;
        }

        .kpi-number {
            font-size: 1.4rem;
            font-weight: 800;
            color: var(--text-heading);
            line-height: 1.2;
            margin-top: 0.2rem;
        }

        /* ── Hub Directory Grid ── */
        .hub-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.75rem;
            margin-bottom: 1.25rem;
        }

        .filter-tabs-group {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            flex-wrap: wrap;
        }

        .filter-tab {
            background: #ffffff;
            border: 1px solid var(--border-color);
            color: var(--text-muted);
            font-size: 0.813rem;
            font-weight: 600;
            padding: 0.45rem 0.85rem;
            cursor: pointer;
            transition: all 0.15s ease;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.02);
        }

        .filter-tab:hover {
            border-color: #cbd5e1;
            color: var(--text-body);
        }

        .filter-tab.active {
            background: var(--brand-green-deep);
            border-color: var(--brand-green-deep);
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(13, 69, 20, 0.25);
        }

        .search-box-wrapper {
            position: relative;
            min-width: 260px;
        }

        .search-box-wrapper i {
            position: absolute;
            left: 0.85rem;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.85rem;
        }

        .search-input {
            width: 100%;
            padding: 0.5rem 0.85rem 0.5rem 2.25rem;
            border: 1px solid var(--border-color);
            background: #ffffff;
            font-size: 0.813rem;
            color: var(--text-heading);
            outline: none;
            transition: border-color 0.15s, box-shadow 0.15s;
        }

        .search-input:focus {
            border-color: var(--brand-green-medium);
            box-shadow: 0 0 0 3px rgba(21, 128, 61, 0.12);
        }

        .master-hub-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(310px, 1fr));
            gap: 1.25rem;
            margin-bottom: 2.5rem;
        }

        .master-card {
            background: #ffffff;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            padding: 1.35rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
            position: relative;
        }

        .master-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px -3px rgba(15, 23, 42, 0.08);
            border-color: #cbd5e1;
        }

        .card-top {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .card-icon {
            width: 48px;
            height: 48px;
            border-radius: var(--radius-lg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            flex-shrink: 0;
        }

        .card-info h3 {
            font-size: 0.95rem;
            font-weight: 800;
            color: var(--text-heading);
            margin: 0 0 0.25rem 0;
            line-height: 1.3;
        }

        .card-info p {
            font-size: 0.78rem;
            color: var(--text-muted);
            margin: 0;
            line-height: 1.45;
        }

        .card-bottom {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-top: 1px solid #f1f5f9;
            padding-top: 0.85rem;
            margin-top: 0.5rem;
        }

        .record-badge {
            font-size: 0.72rem;
            font-weight: 700;
            padding: 0.25rem 0.65rem;
            border-radius: var(--radius-lg);
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #e2e8f0;
        }

        .btn-card-link {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--brand-green-deep);
            text-decoration: none;
            padding: 0.35rem 0.75rem;
            border-radius: var(--radius-lg);
            background: var(--brand-green-soft);
            border: 1px solid var(--brand-green-border);
            transition: all 0.15s ease;
        }

        .btn-card-link:hover {
            background: var(--brand-green-deep);
            color: #ffffff;
            border-color: var(--brand-green-deep);
        }

        /* ── Specific Type Table Card ── */
        .table-card {
            background: #ffffff;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: 0 2px 8px -2px rgba(15, 23, 42, 0.05);
            margin-bottom: 2rem;
        }

        .table-toolbar-box {
            padding: 1.25rem 1.25rem 0.75rem 1.25rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.75rem;
            border-bottom: 1px solid var(--border-color);
        }

        .btn-action-primary {
            background: var(--brand-green-deep);
            color: #ffffff !important;
            border: 1px solid var(--brand-green-deep);
            padding: 0.5rem 1rem;
            font-size: 0.813rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            border-radius: var(--radius-lg);
            cursor: pointer;
            box-shadow: 0 2px 6px rgba(13, 69, 20, 0.25);
            transition: all 0.15s ease;
            text-decoration: none;
        }

        .btn-action-primary:hover {
            background: var(--brand-green-medium);
            border-color: var(--brand-green-medium);
            transform: translateY(-1px);
        }

        .btn-back {
            background: #ffffff;
            border: 1px solid var(--border-color);
            color: #475569;
            padding: 0.5rem 0.95rem;
            font-size: 0.813rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            border-radius: var(--radius-lg);
            text-decoration: none;
            transition: all 0.15s ease;
        }

        .btn-back:hover {
            background: #f1f5f9;
            color: #0f172a;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        table.data-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            text-align: left;
        }

        table.data-table thead th {
            background: #f8fafc;
            color: #475569;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            padding: 0.875rem 1rem;
            border-bottom: 1px solid var(--border-color);
            white-space: nowrap;
        }

        table.data-table tbody tr {
            border-bottom: 1px solid #f1f5f9;
            transition: background-color 0.15s ease;
        }

        table.data-table tbody tr:hover {
            background-color: #f8fafc;
        }

        table.data-table tbody td {
            padding: 0.875rem 1rem;
            vertical-align: middle;
            font-size: 0.813rem;
            color: var(--text-body);
            border-bottom: 1px solid #f1f5f9;
        }

        /* ── Modals ── */
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(19, 20, 22, 0.45);
            align-items: center;
            justify-content: center;
            padding: 1rem;
            z-index: 9999;
        }

        .modal-content {
            background: #ffffff;
            border-radius: var(--radius-lg);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 580px;
            padding: 1.75rem;
            border: 1px solid var(--border-color);
            position: relative;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-content-pdf {
            background: #1e293b;
            border-radius: var(--radius-lg);
            width: 90%;
            max-width: 960px;
            height: 90vh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .modal-header-pdf {
            padding: 1rem 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #0f172a;
            color: #ffffff;
            border-bottom: 1px solid #334155;
        }

        .modal-body-pdf {
            flex: 1;
            overflow-y: auto;
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            background: #1e293b;
        }

        #pdfModal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(19, 20, 22, 0.65);
            z-index: 10000;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        /* ── Responsive ── */
        @media (max-width: 1024px) {
            .kpi-summary-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }
            .date-pill-badge {
                width: 100%;
                justify-content: center;
            }
            .hub-toolbar {
                flex-direction: column;
                align-items: stretch;
            }
            .search-box-wrapper {
                width: 100%;
            }
            .master-hub-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <div class="dashboard-layout">
        <!-- Render Shared Admin Sidebar with Dynamic Logo -->
        <?php include '../layout/admin_sidebar.php'; ?>

        <main class="main-content">
            <!-- Top Header -->
            <header class="page-header no-print">
                <div class="header-left-box">
                    <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle Sidebar">
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>
                    <div class="header-title-box">
                        <h1><?= $is_hub_view ? 'Pusat Data Master & Administrasi' : htmlspecialchars($page_title) ?></h1>
                        <p><?= $is_hub_view ? 'Kelola data pokok sekolah, kurikulum, sarana prasarana, kesiswaan, dan dokumen 8 SNP' : 'Manajemen data dan berkas administrasi sekolah' ?></p>
                    </div>
                </div>
                <div class="header-actions">
                    <div class="date-pill-badge">
                        <i class="far fa-calendar-alt text-muted"></i>
                        <span><?= tgl_indo(date('Y-m-d')) ?></span>
                    </div>
                </div>
            </header>

            <!-- Alert Notification Toast Banner -->
            <?php if (!empty($msg)): 
                $isError = (strpos($msg, 'Gagal') !== false || strpos($msg, 'gagal') !== false || strpos($msg, 'error') !== false);
                $alertBg = $isError ? '#fef2f2' : '#ecfdf5';
                $alertBorder = $isError ? '#fca5a5' : '#a7f3d0';
                $alertColor = $isError ? '#991b1b' : '#065f46';
                $alertIcon = $isError ? 'fa-exclamation-circle' : 'fa-check-circle';
            ?>
                <div class="alert no-print" style="margin-bottom: 1.5rem; padding: 0.875rem 1.15rem; background-color: <?= $alertBg ?>; border: 1px solid <?= $alertBorder ?>; color: <?= $alertColor ?>; font-size: 0.813rem; display: flex; align-items: center; gap: 0.6rem;">
                    <i class="fas <?= $alertIcon ?>" style="font-size: 1rem;"></i> <span><?= htmlspecialchars($msg) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($is_hub_view): ?>
                <!-- ========================================== -->
                <!-- 1. MASTER DATA DIRECTORY HUB VIEW         -->
                <!-- ========================================== -->
                
                <!-- KPI Summary Cards -->
                <div class="kpi-summary-grid no-print">
                    <div class="kpi-card">
                        <div class="kpi-icon-wrapper icon-pokok">
                            <i class="fas fa-layer-group"></i>
                        </div>
                        <div class="kpi-content">
                            <span class="kpi-label">Data Pokok Sekolah</span>
                            <span class="kpi-number"><?= $cat_kpi['pokok'] ?? 0 ?></span>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon-wrapper icon-kurikulum">
                            <i class="fas fa-book-open"></i>
                        </div>
                        <div class="kpi-content">
                            <span class="kpi-label">Kurikulum & KBM</span>
                            <span class="kpi-number" style="color: #0284c7;"><?= $cat_kpi['kurikulum'] ?? 0 ?></span>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon-wrapper icon-sarpras">
                            <i class="fas fa-boxes-stacked"></i>
                        </div>
                        <div class="kpi-content">
                            <span class="kpi-label">Sarpras & Keuangan</span>
                            <span class="kpi-number" style="color: #d97706;"><?= $cat_kpi['sarpras'] ?? 0 ?></span>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon-wrapper icon-manajemen">
                            <i class="fas fa-users-gear"></i>
                        </div>
                        <div class="kpi-content">
                            <span class="kpi-label">Kesiswaan & Humas</span>
                            <span class="kpi-number" style="color: #7e22ce;"><?= ($cat_kpi['kesiswaan'] ?? 0) + ($cat_kpi['manajemen'] ?? 0) ?></span>
                        </div>
                    </div>
                </div>

                <!-- Hub Toolbar: Category Filter & Search -->
                <div class="hub-toolbar no-print">
                    <div class="filter-tabs-group">
                        <button type="button" class="filter-tab active" data-cat="all">Semua Data (<?= count($config) ?>)</button>
                        <button type="button" class="filter-tab" data-cat="pokok">Data Pokok</button>
                        <button type="button" class="filter-tab" data-cat="kurikulum">Kurikulum</button>
                        <button type="button" class="filter-tab" data-cat="kesiswaan">Kesiswaan</button>
                        <button type="button" class="filter-tab" data-cat="ptk">PTK</button>
                        <button type="button" class="filter-tab" data-cat="sarpras">Sarpras & Keuangan</button>
                        <button type="button" class="filter-tab" data-cat="manajemen">Manajemen & Humas</button>
                    </div>
                    <div class="search-box-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" id="hubSearchInput" placeholder="Cari jenis data master..." class="search-input" />
                    </div>
                </div>

                <!-- Master Hub Cards Grid -->
                <div class="master-hub-grid" id="masterHubGrid">
                    <?php foreach ($config as $cfg_key => $cfg): 
                        $cnt = $item_counts[$cfg_key] ?? 0;
                        $cat_name = match($cfg['category']) {
                            'pokok' => 'Data Pokok',
                            'kurikulum' => 'Kurikulum & KBM',
                            'kesiswaan' => 'Kesiswaan',
                            'ptk' => 'Pendidik & Tenaga',
                            'sarpras' => 'Sarpras & Keuangan',
                            'manajemen' => 'Manajemen & Humas',
                            default => 'Administrasi'
                        };
                    ?>
                        <div class="master-card" 
                             data-cat="<?= $cfg['category'] ?>" 
                             data-title="<?= htmlspecialchars(strtolower($cfg['title'])) ?>"
                             data-desc="<?= htmlspecialchars(strtolower($cfg['desc'])) ?>">
                            <div class="card-top">
                                <div class="card-icon" style="background: <?= $cfg['badge_color'] ?>18; color: <?= $cfg['badge_color'] ?>;">
                                    <i class="fas <?= $cfg['icon'] ?>"></i>
                                </div>
                                <div class="card-info">
                                    <span style="font-size: 0.6875rem; font-weight: 700; color: <?= $cfg['badge_color'] ?>; text-transform: uppercase; letter-spacing: 0.05em; display: block; margin-bottom: 0.2rem;">
                                        <?= $cat_name ?>
                                    </span>
                                    <h3><?= htmlspecialchars($cfg['title']) ?></h3>
                                    <p><?= htmlspecialchars($cfg['desc']) ?></p>
                                </div>
                            </div>
                            <div class="card-bottom">
                                <span class="record-badge">
                                    <i class="fas fa-database mr-1" style="font-size: 0.7rem;"></i> <?= $cnt ?> Data
                                </span>
                                <a href="admin_administrasi_managedata.php?type=<?= $cfg_key ?>" class="btn-card-link">
                                    Kelola Data <i class="fas fa-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

            <?php else: ?>
                <!-- ========================================== -->
                <!-- 2. SPECIFIC DATA MANAGER VIEW             -->
                <!-- ========================================== -->
                <div class="table-card">
                    <div class="table-toolbar-box">
                        <a href="admin_administrasi_managedata.php" class="btn-back">
                            <i class="fas fa-arrow-left"></i> Kembali ke Pusat Data Master
                        </a>
                        <div style="display: flex; gap: 0.5rem; align-items: center;">
                            <?php if ($type === 'buku_tamu'): ?>
                                <button type="button" class="btn-back" onclick="window.open('../print/get_buku_tamu_print.php', '_blank')">
                                    <i class="fas fa-print"></i> Cetak Buku
                                </button>
                            <?php elseif ($type === 'lpj'): ?>
                                <button type="button" class="btn-back" onclick="window.open('../print/get_lpj_print.php', '_blank')">
                                    <i class="fas fa-print"></i> Cetak Laporan
                                </button>
                            <?php elseif (in_array($type, ['ktsp', 'admin_guru', 'pemetaan_sk_kd'])): ?>
                                <button type="button" class="btn-back" onclick="window.open('../print/get_administrasi_print.php?type=<?= $type ?>', '_blank')">
                                    <i class="fas fa-print"></i> Cetak Dokumen
                                </button>
                            <?php endif; ?>
                            
                            <button type="button" class="btn-action-primary" onclick="openModal('add')">
                                <i class="fas fa-plus-circle"></i> Tambah Data
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th style="width: 48px; text-align: center;">No</th>
                                    <?php foreach ($fields as $f): 
                                        if ((strpos($f, 'file') !== false || $f === 'proof_file' || $f === 'details' || $f === 'notes') || ($f === 'description' && $type !== 'admin_guru' && $type !== 'pemetaan_sk_kd'))
                                            continue;
                                        $label = ucwords(str_replace('_', ' ', $f));
                                        if ($f === 'name' && $type === 'mapel') $label = 'Nama Mata Pelajaran';
                                        if ($f === 'name' && $type === 'kelas') $label = 'Nama Kelas / Rombel';
                                        if ($f === 'name' && $type === 'ruang') $label = 'Nama Ruangan';
                                        if ($f === 'title' && $type === 'sk') $label = 'Nomor SK';
                                        if ($f === 'title' && ($type === 'ktsp' || $type === 'legger')) $label = 'Komponen Dokumen';
                                    ?>
                                        <th><?= htmlspecialchars($label) ?></th>
                                    <?php endforeach; ?>
                                    
                                    <?php if (in_array('file_path', $fields) || in_array('proof_file', $fields)): ?>
                                        <th style="width: 100px; text-align: center;">Berkas</th>
                                    <?php endif; ?>
                                    
                                    <th style="width: 130px; text-align: center;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($rows)): ?>
                                    <tr>
                                        <td colspan="10" style="text-align: center; color: #64748b; padding: 3rem 1.5rem;">
                                            <i class="fas fa-folder-open" style="font-size: 2rem; color: #cbd5e1; margin-bottom: 0.5rem; display: block;"></i>
                                            Belum ada data untuk kategori ini. Klik <strong>Tambah Data</strong> untuk memulai.
                                        </td>
                                    </tr>
                                <?php else: 
                                    $no = 1;
                                    foreach ($rows as $r): 
                                ?>
                                    <tr>
                                        <td style="text-align: center; color: #94a3b8; font-weight: 600;"><?= $no++ ?></td>
                                        <?php foreach ($fields as $f): 
                                            if ((strpos($f, 'file') !== false || $f === 'proof_file' || $f === 'details' || $f === 'notes') || ($f === 'description' && $type !== 'admin_guru' && $type !== 'pemetaan_sk_kd'))
                                                continue;
                                            $val = $r[$f] ?? '-';
                                            if ($f === 'related_user_id') {
                                                $val = $teachers[$val] ?? '-';
                                            }
                                            if ($f === 'date' && !empty($val) && $val !== '-') {
                                                $val = tgl_indo($val);
                                            }
                                            if ($f === 'amount') {
                                                $val = 'Rp ' . number_format((float)$val, 0, ',', '.');
                                            }
                                        ?>
                                            <td style="font-weight: <?= $f === 'title' || $f === 'name' || $f === 'item_name' ? '700' : '500' ?>; color: #1e293b;">
                                                <?= htmlspecialchars((string)$val) ?>
                                            </td>
                                        <?php endforeach; ?>

                                        <?php if (in_array('file_path', $fields) || in_array('proof_file', $fields)): 
                                            $filePath = $r['file_path'] ?? ($r['proof_file'] ?? null);
                                        ?>
                                            <td style="text-align: center;">
                                                <?php if ($filePath): ?>
                                                    <button type="button" onclick="viewPdf('<?= htmlspecialchars($filePath) ?>')" class="btn-card-link" style="padding: 0.25rem 0.6rem; font-size: 0.72rem;">
                                                        <i class="fas fa-file-pdf"></i> Lihat
                                                    </button>
                                                <?php else: ?>
                                                    <span style="color: #cbd5e1;">-</span>
                                                <?php endif; ?>
                                            </td>
                                        <?php endif; ?>

                                        <td style="text-align: center;">
                                            <div style="display: flex; gap: 0.35rem; justify-content: center;">
                                                <button type="button" class="btn-back" style="padding: 0.3rem 0.6rem; font-size: 0.72rem;" onclick='openModal("edit", <?= json_encode($r) ?>)'>
                                                    <i class="fas fa-pen-to-square"></i>
                                                </button>
                                                <button type="button" class="btn-back" style="padding: 0.3rem 0.6rem; font-size: 0.72rem; color: #dc2626; border-color: #fecaca; background: #fef2f2;" onclick="openDeleteModal(<?= $r['id'] ?>)">
                                                    <i class="fas fa-trash-can"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- ADD / EDIT DATA MODAL -->
                <div id="dataModal" class="modal">
                    <div class="modal-content">
                        <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #f1f5f9; padding-bottom: 0.75rem; margin-bottom: 1.25rem;">
                            <h3 id="modalTitle" style="color: #0f172a; font-size: 1.125rem; font-weight: 800; margin: 0;">Tambah Data</h3>
                            <button type="button" onclick="closeModal()" style="background: none; border: none; font-size: 1.25rem; color: #94a3b8; cursor: pointer;">&times;</button>
                        </div>

                        <form method="POST" enctype="multipart/form-data" id="mainDataForm">
                            <input type="hidden" name="action" id="formAction" value="add">
                            <input type="hidden" name="id" id="dataId">

                            <div style="display: flex; flex-direction: column; gap: 0.85rem;">
                                <?php foreach ($fields as $f): 
                                    $label = ucwords(str_replace('_', ' ', $f));
                                    if ($f === 'name' && $type === 'mapel') $label = 'Nama Mata Pelajaran';
                                    if ($f === 'name' && $type === 'kelas') $label = 'Nama Kelas / Rombel';
                                    if ($f === 'name' && $type === 'ruang') $label = 'Nama Ruangan';
                                    if ($f === 'title' && $type === 'sk') $label = 'Nomor SK';
                                    if ($f === 'title' && ($type === 'ktsp' || $type === 'legger')) $label = 'Komponen Dokumen';
                                ?>
                                    <div>
                                        <label class="form-label"><?= htmlspecialchars($label) ?></label>
                                        
                                        <?php if (strpos($f, 'file') !== false || $f === 'proof_file'): ?>
                                            <input type="file" name="file_upload" id="field_<?= $f ?>" class="form-control" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                                            <input type="hidden" name="existing_<?= $f ?>" id="existing_<?= $f ?>">
                                            <p style="font-size: 0.7rem; color: #94a3b8; margin: 0.25rem 0 0 0;">Format: PDF/Doc/Gambar (Maks. 2 MB)</p>
                                        
                                        <?php elseif ($f === 'description' || $f === 'notes' || $f === 'details' || $f === 'reason' || $f === 'result'): ?>
                                            <textarea name="<?= $f ?>" id="field_<?= $f ?>" class="form-control" rows="3"></textarea>
                                        
                                        <?php elseif ($f === 'related_user_id'): ?>
                                            <select name="<?= $f ?>" id="field_<?= $f ?>" class="form-control">
                                                <option value="">-- Pilih Guru / Penanggung Jawab --</option>
                                                <?php foreach ($teachers as $t_id => $t_name): ?>
                                                    <option value="<?= $t_id ?>"><?= htmlspecialchars($t_name) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        
                                        <?php elseif ($f === 'class_name'): ?>
                                            <select name="<?= $f ?>" id="field_<?= $f ?>" class="form-control">
                                                <option value="">-- Pilih Kelas --</option>
                                                <?php foreach ($school_classes as $sc): ?>
                                                    <option value="<?= htmlspecialchars($sc) ?>"><?= htmlspecialchars($sc) ?></option>
                                                <?php endforeach; ?>
                                            </select>

                                        <?php elseif ($f === 'date' || $f === 'acquisition_date'): ?>
                                            <input type="date" name="<?= $f ?>" id="field_<?= $f ?>" class="form-control" value="<?= date('Y-m-d') ?>">

                                        <?php elseif ($f === 'type' && $type === 'bku'): ?>
                                            <select name="<?= $f ?>" id="field_<?= $f ?>" class="form-control">
                                                <option value="in">Kas Masuk (Penerimaan)</option>
                                                <option value="out">Kas Keluar (Pengeluaran)</option>
                                            </select>

                                        <?php else: ?>
                                            <input type="text" name="<?= $f ?>" id="field_<?= $f ?>" class="form-control">
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1.5rem; border-top: 1px solid #f1f5f9; padding-top: 1rem;">
                                <button type="button" class="btn-back" onclick="closeModal()">Batal</button>
                                <button type="submit" class="btn-action-primary">Simpan Data</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- DELETE MODAL -->
                <div id="deleteModal" class="modal">
                    <div class="modal-content" style="max-width: 400px; text-align: center;">
                        <div style="width: 3.5rem; height: 3.5rem; border-radius: var(--radius-lg); background-color: #fef2f2; color: #ef4444; border: 1px solid #fecaca; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; margin: 0 auto 1rem auto;">
                            <i class="fas fa-trash-can"></i>
                        </div>
                        <h3 style="font-size: 1.125rem; font-weight: 800; color: #0f172a; margin-bottom: 0.35rem;">Hapus Data?</h3>
                        <p style="font-size: 0.813rem; color: #64748b; line-height: 1.5; margin: 0 0 1.25rem 0;">Data dan berkas fisik terkait akan dihapus secara permanen dari sistem.</p>
                        
                        <div style="display: flex; gap: 0.75rem; justify-content: center;">
                            <button type="button" class="btn-back" onclick="closeDeleteModal()">Batal</button>
                            <form method="POST" style="margin: 0;">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" id="delete_id">
                                <button type="submit" class="btn-action-primary" style="background: #dc2626; border-color: #dc2626; box-shadow: 0 2px 6px rgba(220, 38, 38, 0.25);">
                                    Ya, Hapus
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- PDF PREVIEW MODAL -->
                <div id="pdfModal">
                    <div class="modal-content-pdf">
                        <div class="modal-header-pdf">
                            <div>
                                <span style="font-weight: 700; font-size: 0.875rem;"><i class="fas fa-file-pdf mr-1.5 text-red-400"></i> Pratinjau Dokumen</span>
                                <span id="page_info" style="font-size: 0.75rem; margin-left: 0.75rem; color: #94a3b8;"></span>
                            </div>
                            <button type="button" onclick="closePdfModal()" style="background: none; border: none; color: #ffffff; font-size: 1.5rem; cursor: pointer;">&times;</button>
                        </div>
                        <div class="modal-body-pdf">
                            <div id="loading" style="color: #ffffff; font-size: 0.813rem; margin-bottom: 1rem;"><i class="fas fa-spinner animate-spin mr-1"></i> Memuat berkas...</div>
                            <div id="pdf-controls" style="display: none; margin-bottom: 1rem; text-align: center;">
                                <button id="prevBtn" type="button" class="btn-back" style="padding: 0.25rem 0.65rem; font-size: 0.75rem; background: #334155; color: #fff; border-color: #475569;">← Sebelumnya</button>
                                <span style="color: #cbd5e1; font-size: 0.8rem; margin: 0 0.75rem;">Halaman <span id="page_num">1</span> / <span id="page_count">--</span></span>
                                <button id="nextBtn" type="button" class="btn-back" style="padding: 0.25rem 0.65rem; font-size: 0.75rem; background: #334155; color: #fff; border-color: #475569;">Selanjutnya →</button>
                            </div>
                            <canvas id="pdf-canvas" style="max-width: 100%; border-radius: var(--radius-lg);"></canvas>
                        </div>
                    </div>
                </div>

            <?php endif; ?>
        </main>
    </div>

    <!-- Scripts -->
    <script>
        window.adminManageFields = <?= json_encode($fields ?? []) ?>;
        window.adminManageType = <?= json_encode($type ?? '') ?>;
        window.classTeacherMap = <?= json_encode($class_teacher_map ?? []) ?>;
    </script>
    <script src="js/admin_sidebar.js"></script>
    <script src="js/admin_administrasi_managedata.js"></script>

    <script>
        // Client-side realtime search & category tab filter for Master Data Hub
        document.addEventListener('DOMContentLoaded', function () {
            const tabs = document.querySelectorAll('.hub-toolbar .filter-tab');
            const searchInput = document.getElementById('hubSearchInput');
            const cards = document.querySelectorAll('.master-card');

            let currentCat = 'all';

            function filterCards() {
                const query = (searchInput ? searchInput.value : '').toLowerCase().trim();

                cards.forEach(card => {
                    const cardCat = card.getAttribute('data-cat');
                    const title = card.getAttribute('data-title') || '';
                    const desc = card.getAttribute('data-desc') || '';

                    let catMatch = (currentCat === 'all' || cardCat === currentCat);
                    let searchMatch = (query.length === 0 || title.includes(query) || desc.includes(query));

                    if (catMatch && searchMatch) {
                        card.style.display = 'flex';
                    } else {
                        card.style.display = 'none';
                    }
                });
            }

            tabs.forEach(tab => {
                tab.addEventListener('click', function () {
                    tabs.forEach(t => t.classList.remove('active'));
                    this.classList.add('active');
                    currentCat = this.getAttribute('data-cat');
                    filterCards();
                });
            });

            if (searchInput) {
                searchInput.addEventListener('input', filterCards);
            }
        });
    </script>
</body>

</html>
