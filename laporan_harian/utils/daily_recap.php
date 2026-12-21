<?php
require_once '../config/db_connect.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . login_url());
    exit();
}

$user_id = $_SESSION['user_id'];
$fullname = $_SESSION['full_name'] ?? $_SESSION['username'];
$school_name = '';

// Get School Name
try {
    $stmt = $db->query("SELECT school_name FROM settings LIMIT 1");
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $school_name = $row['school_name'];
    }
} catch (Exception $e) {
    // Ignore
}

/**
 * Upsert data absensi berdasarkan (user_id, date) secara aman di semua versi SQLite,
 * baik ketika UNIQUE INDEX idx_attendance_user_date tersedia maupun tidak,
 * serta otomatis menimpa data lama dan membersihkan baris duplikat jika ada.
 */
function upsertAttendanceRecord(PDO $db, int $userId, string $date, string $jamMasuk, string $jamPulang, string $status, string $keterangan): void {
    $check = $db->prepare("SELECT id FROM attendance WHERE user_id = ? AND date = ? ORDER BY id ASC");
    $check->execute([$userId, $date]);
    $rows = $check->fetchAll(PDO::FETCH_COLUMN);

    if (!empty($rows)) {
        $keepId = (int) $rows[0];
        if (count($rows) > 1) {
            $delDup = $db->prepare("DELETE FROM attendance WHERE user_id = ? AND date = ? AND id != ?");
            $delDup->execute([$userId, $date, $keepId]);
        }
        $upd = $db->prepare("UPDATE attendance SET jam_masuk = ?, jam_pulang = ?, status = ?, keterangan = ? WHERE id = ?");
        $upd->execute([$jamMasuk, $jamPulang, $status, $keterangan, $keepId]);
    } else {
        $ins = $db->prepare("INSERT INTO attendance (user_id, date, jam_masuk, jam_pulang, status, keterangan) VALUES (?, ?, ?, ?, ?, ?)");
        $ins->execute([$userId, $date, $jamMasuk, $jamPulang, $status, $keterangan]);
    }
}

$holiday_codes = ['Ming', 'PHPN', 'PHPS', 'PHBN', 'PHBS', 'Libur'];

$indonesian_months = [
    '01' => 'Januari',
    '02' => 'Februari',
    '03' => 'Maret',
    '04' => 'April',
    '05' => 'Mei',
    '06' => 'Juni',
    '07' => 'Juli',
    '08' => 'Agustus',
    '09' => 'September',
    '10' => 'Oktober',
    '11' => 'November',
    '12' => 'Desember',
];

$month_filter = $_GET['month'] ?? date('Y-m');
$prev_month = $_GET['prev_month'] ?? $month_filter;
$days_in_month = (int) date('t', strtotime($month_filter . '-01'));
if ($prev_month !== $month_filter) {
    $jumlah_hari = $days_in_month;
} else {
    $jumlah_hari = min($days_in_month, max(1, intval($_GET['jumlah_hari'] ?? $days_in_month)));
}
$date_filter = $_GET['date'] ?? '';

// Parse date
$year = date('Y', strtotime($month_filter));
$month_num = date('m', strtotime($month_filter));
$month_name = $indonesian_months[$month_num] ?? $month_num;
$formatted_month_year = $month_name . ' ' . $year;

// Handle Form Submissions (Add/Delete/Update Holiday Attendance & Bulk Edit)
$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Bulk Attendance Save
    if (isset($_POST['save_bulk_attendance'])) {
        $date = trim($_POST['attendance_date'] ?? '');
        $user_ids = $_POST['user_ids'] ?? [];
        $jam_masuks = $_POST['jam_masuk'] ?? [];
        $jam_pulangs = $_POST['jam_pulang'] ?? [];
        $statuses = $_POST['status'] ?? [];
        $keterangans = $_POST['keterangan'] ?? [];

        if (empty($date)) {
            $error_msg = "Tanggal absensi tidak valid.";
        } else {
            $db->beginTransaction();
            try {
                foreach ($user_ids as $uid) {
                    $uidInt = (int) $uid;
                    $in = trim($jam_masuks[$uid] ?? '');
                    $out = trim($jam_pulangs[$uid] ?? '');
                    $status = trim($statuses[$uid] ?? '');
                    $ket = trim($keterangans[$uid] ?? '');

                    if ($status === 'Alpa' || ($status === '' && $in === '' && $out === '' && $ket === '')) {
                        $del = $db->prepare("DELETE FROM attendance WHERE user_id = ? AND date = ?");
                        $del->execute([$uidInt, $date]);
                    } else {
                        if ($status === '') {
                            $status = (in_array($ket, $holiday_codes, true) || in_array($in, $holiday_codes, true)) ? 'Libur' : 'Hadir';
                        }
                        if ($status === 'Libur' && $out === '' && $in !== '') {
                            $out = $in;
                        }
                        upsertAttendanceRecord($db, $uidInt, $date, $in, $out, $status, $ket);
                    }
                }
                $db->commit();
                $success_msg = "Absensi keseluruhan tanggal " . date('d-m-Y', strtotime($date)) . " berhasil disimpan.";
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $error_msg = "Gagal menyimpan absensi: " . $e->getMessage();
            }
        }
    }

    // 1. ADD Holiday Attendance
    if (isset($_POST['add_holiday_attendance'])) {
        $date = trim($_POST['attendance_holiday_date'] ?? '');
        $in = trim($_POST['attendance_jam_masuk'] ?? '');
        $out = trim($_POST['attendance_jam_pulang'] ?? '');
        if ($out === '') {
            $out = $in;
        }
        $ket = trim($_POST['attendance_keterangan'] ?? '');
        $selected_gurus = $_POST['selected_gurus'] ?? [];

        if (empty($date)) {
            $error_msg = "Tanggal wajib diisi.";
        } elseif (empty($selected_gurus)) {
            $error_msg = "Tidak ada guru yang dipilih.";
        } else {
            $count = 0;
            $status = in_array($ket, $holiday_codes, true) ? 'Libur' : 'Hadir';

            $user_map = [];
            $u_stmt = $db->query("SELECT id, username FROM users WHERE role='guru'");
            while ($u = $u_stmt->fetch(PDO::FETCH_ASSOC)) {
                $user_map[$u['username']] = (int) $u['id'];
            }

            $db->beginTransaction();
            try {
                foreach ($selected_gurus as $uname) {
                    if (isset($user_map[$uname])) {
                        upsertAttendanceRecord($db, $user_map[$uname], $date, $in, $out, $status, $ket);
                        $count++;
                    }
                }
                $db->commit();
                if ($count > 0) {
                    $success_msg = "Data hari libur / kegiatan berhasil disimpan untuk $count guru.";
                } else {
                    $error_msg = "Tidak ada guru valid yang diproses.";
                }
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $error_msg = "Gagal menambahkan data: " . $e->getMessage();
            }
        }
    }
    // 2. DELETE Holiday Attendance
    elseif (isset($_POST['delete_holiday_attendance'])) {
        $date = $_POST['delete_holiday_attendance_date'] ?? '';
        $in = $_POST['delete_holiday_attendance_jam_masuk'] ?? '';
        $out = $_POST['delete_holiday_attendance_jam_pulang'] ?? '';
        $ket = $_POST['delete_holiday_attendance_keterangan'] ?? '';

        try {
            $stmt = $db->prepare("DELETE FROM attendance WHERE date = ? AND COALESCE(jam_masuk, '') = ? AND COALESCE(jam_pulang, '') = ? AND COALESCE(keterangan, '') = ?");
            if ($stmt->execute([$date, $in, $out, $ket])) {
                $success_msg = "Data hari libur / kegiatan berhasil dihapus.";
            } else {
                $error_msg = "Gagal menghapus data.";
            }
        } catch (Exception $e) {
            $error_msg = "Gagal menghapus data: " . $e->getMessage();
        }
    }
    // 3. UPDATE Holiday Attendance
    elseif (isset($_POST['update_holiday_attendance'])) {
        $orig_date = $_POST['original_date'] ?? '';
        $orig_in = $_POST['original_jam_masuk'] ?? '';
        $orig_out = $_POST['original_jam_pulang'] ?? '';
        $orig_ket = $_POST['original_keterangan'] ?? '';

        $new_date = trim($_POST['attendance_holiday_date'] ?? '');
        $new_in = trim($_POST['attendance_jam_masuk'] ?? '');
        $new_out = trim($_POST['attendance_jam_pulang'] ?? '');
        if ($new_out === '') {
            $new_out = $new_in;
        }
        $new_ket = trim($_POST['attendance_keterangan'] ?? '');
        $selected_gurus = $_POST['selected_gurus'] ?? [];

        if (empty($new_date)) {
            $error_msg = "Tanggal wajib diisi.";
        } elseif (empty($selected_gurus)) {
            $error_msg = "Tidak ada guru yang dipilih.";
        } else {
            $count = 0;
            $status = in_array($new_ket, $holiday_codes, true) ? 'Libur' : 'Hadir';

            $user_map = [];
            $u_stmt = $db->query("SELECT id, username FROM users WHERE role='guru'");
            while ($u = $u_stmt->fetch(PDO::FETCH_ASSOC)) {
                $user_map[$u['username']] = (int) $u['id'];
            }

            $db->beginTransaction();
            try {
                $del = $db->prepare("DELETE FROM attendance WHERE date = ? AND COALESCE(jam_masuk, '') = ? AND COALESCE(jam_pulang, '') = ? AND COALESCE(keterangan, '') = ?");
                $del->execute([$orig_date, $orig_in, $orig_out, $orig_ket]);

                foreach ($selected_gurus as $uname) {
                    if (isset($user_map[$uname])) {
                        upsertAttendanceRecord($db, $user_map[$uname], $new_date, $new_in, $new_out, $status, $new_ket);
                        $count++;
                    }
                }
                $db->commit();
                if ($count > 0) {
                    $success_msg = "Data hari libur / kegiatan berhasil diperbarui untuk $count guru.";
                } else {
                    $error_msg = "Gagal memperbarui data.";
                }
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $error_msg = "Gagal memperbarui data: " . $e->getMessage();
            }
        }
    }
}

// Redirect to self to clear POST if success/error present
if ($success_msg || $error_msg) {
    $q = http_build_query([
        'month' => $month_filter,
        'jumlah_hari' => $jumlah_hari,
        'date' => $date_filter,
        'success' => $success_msg,
        'error' => $error_msg
    ]);
    header("Location: daily_recap.php?$q");
    exit();
}

// Check GET success/error for Toast
$toast_success = $_GET['success'] ?? '';
$toast_error = $_GET['error'] ?? '';

// GET API for editing (Fetching gurus for a holiday)
if (isset($_GET['get_holiday_gurus'])) {
    $date = $_GET['date'] ?? '';
    $in = $_GET['jam_masuk'] ?? '';
    $out = $_GET['jam_pulang'] ?? '';
    $ket = $_GET['keterangan'] ?? '';

    $stmt = $db->prepare("
        SELECT u.username
        FROM users u
        JOIN attendance a ON u.id = a.user_id
        WHERE a.date = ?
          AND COALESCE(a.jam_masuk, '') = ?
          AND COALESCE(a.jam_pulang, '') = ?
          AND COALESCE(a.keterangan, '') = ?
    ");
    $stmt->execute([$date, $in, $out, $ket]);
    $gurus = $stmt->fetchAll(PDO::FETCH_COLUMN);

    header('Content-Type: application/json');
    echo json_encode(['gurus' => $gurus]);
    exit();
}

// Fetch all gurus
$guru_users = $db->query("SELECT * FROM users WHERE role='guru' ORDER BY full_name ASC, username ASC")->fetchAll(PDO::FETCH_ASSOC);

// Fetch holiday attendance list
$holiday_attendance_records = $db->prepare("
    SELECT date, COALESCE(jam_masuk, '') as jam_masuk, COALESCE(jam_pulang, '') as jam_pulang, keterangan, COUNT(*) as guru_count
    FROM attendance
    WHERE strftime('%Y-%m', date) = ? AND keterangan != '' AND keterangan IS NOT NULL
    GROUP BY date, COALESCE(jam_masuk, ''), COALESCE(jam_pulang, ''), keterangan
    ORDER BY date DESC
");
$holiday_attendance_records->execute([$month_filter]);
$holiday_list = $holiday_attendance_records->fetchAll(PDO::FETCH_ASSOC);

// Fetch existing attendance for the bulk editor if date filter is set
$existing_attendance = [];
if (!empty($date_filter)) {
    $stmt = $db->prepare("SELECT * FROM attendance WHERE date = ?");
    $stmt->execute([$date_filter]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $existing_attendance[$row['user_id']] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daily Recap - <?= htmlspecialchars($school_name ?: 'Eduvay') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"IBM Plex Sans"', 'system-ui', 'sans-serif'],
                        mono: ['"IBM Plex Mono"', 'monospace'],
                    },
                    colors: {
                        brand: {
                            50: '#eef6f8',
                            100: '#d7eaef',
                            600: '#1b6c80',
                            700: '#145565',
                        }
                    }
                }
            }
        }
    </script>
    <style>
        body {
            background-color: #f5f7f6;
            color: #131416;
            font-family: 'IBM Plex Sans', system-ui, -apple-system, sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        .animate-slide-in { animation: slideIn 0.25s ease-out forwards; }
        .slide-out { transform: translateX(120%); transition: transform 0.25s ease-in; }
        @keyframes slideIn {
            from { transform: translateX(120%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        .guru-checkbox {
            width: 1rem;
            height: 1rem;
            accent-color: #1b6c80;
        }
    </style>
</head>

<body class="bg-[#f5f7f6] min-h-screen text-[#131416] p-3 sm:p-5">

    <!-- Toast -->
    <div id="toast" class="fixed top-4 right-4 z-50 hidden transition-all duration-300">
        <div class="bg-[#131416] text-white px-5 py-3 rounded-lg border border-[#2a2e33] text-sm font-medium flex items-center gap-2">
            <span id="toast-message"></span>
        </div>
    </div>

    <!-- Eduvay Framed Sheet Container -->
    <div class="max-w-7xl mx-auto bg-white border border-[#e4e7e9] rounded-2xl overflow-hidden">

        <!-- Sheet Header -->
        <header class="px-6 py-4 bg-[#f4f6f8] border-b border-[#e4e7e9] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-lg bg-white border border-[#e4e7e9] text-[#1b6c80] flex items-center justify-center">
                    <i class="fas fa-calendar-alt text-sm"></i>
                </div>
                <div>
                    <h1 class="text-lg font-semibold text-[#131416] leading-tight">Daily Recap Absensi</h1>
                    <p class="text-xs text-[#595d60]"><?= htmlspecialchars($school_name ?: 'Admin Sekolah') ?> • Periode <?= htmlspecialchars($formatted_month_year) ?></p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <a href="../admin/rekap_absensi.php"
                    class="inline-flex items-center gap-1.5 bg-white hover:bg-[#e8eceb] text-[#131416] border border-[#cdced1] py-1.5 px-3 rounded-lg text-xs font-medium transition-colors">
                    <i class="fas fa-arrow-left text-[11px]"></i> Kembali ke Rekap
                </a>
                <a href="../logout.php"
                    class="inline-flex items-center gap-1.5 bg-white hover:bg-red-50 text-red-700 border border-[#e4e7e9] hover:border-red-200 py-1.5 px-3 rounded-lg text-xs font-medium transition-colors">
                    <i class="fas fa-sign-out-alt text-[11px]"></i> Keluar
                </a>
            </div>
        </header>

        <main class="p-6 space-y-6">

            <!-- Filter Bar -->
            <section class="bg-[#f4f6f8] p-5 rounded-xl border border-[#e4e7e9]">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-sm font-semibold text-[#131416] flex items-center gap-2">
                        <i class="fas fa-sliders-h text-[#1b6c80] text-xs"></i> Filter Periode &amp; Opsi Input
                    </h2>
                    <span class="text-xs text-[#595d60] hidden sm:inline">Hari Minggu otomatis dihitung libur pada Rekap Absensi</span>
                </div>
                <form method="GET" class="flex flex-wrap items-end gap-3">
                    <input type="hidden" name="prev_month" value="<?= htmlspecialchars($month_filter) ?>">
                    <div>
                        <label class="block text-xs font-medium text-[#595d60] mb-1">Pilih Bulan</label>
                        <input type="month" name="month" value="<?= htmlspecialchars($month_filter) ?>"
                            class="bg-white border border-[#cdced1] px-3 py-2 rounded-lg text-sm text-[#131416] focus:outline-none focus:border-[#1b6c80] tabular-nums">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-[#595d60] mb-1">Jumlah Hari</label>
                        <input type="number" name="jumlah_hari" min="1" max="<?= $days_in_month ?>" value="<?= htmlspecialchars($jumlah_hari) ?>"
                            class="bg-white border border-[#cdced1] px-3 py-2 rounded-lg text-sm text-[#131416] w-24 focus:outline-none focus:border-[#1b6c80] tabular-nums">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-[#595d60] mb-1">Pilih Tanggal (Bulk Edit / Paksa Jam)</label>
                        <input type="date" name="date" value="<?= htmlspecialchars($date_filter) ?>"
                            class="bg-white border border-[#cdced1] px-3 py-2 rounded-lg text-sm text-[#131416] focus:outline-none focus:border-[#1b6c80] tabular-nums">
                    </div>
                    <button type="submit"
                        class="bg-[#131416] hover:bg-[#2a2e33] text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors">
                        Terapkan Filter
                    </button>
                    <button type="button" id="toggleHolidayModal"
                        class="bg-white hover:bg-[#e8eceb] text-[#1b6c80] border border-[#1b6c80]/40 px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2">
                        <i class="fas fa-plus text-xs"></i> Kelola Hari Libur / Kegiatan
                    </button>
                </form>
            </section>

            <?php if (!empty($date_filter)): ?>
            <!-- Bulk Attendance Editor -->
            <section class="bg-white rounded-xl border border-[#e4e7e9] overflow-hidden">
                <div class="px-5 py-4 bg-[#f4f6f8] border-b border-[#e4e7e9] flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-semibold text-[#131416]">
                            Kelola Absensi Keseluruhan Guru — <?= date('d F Y', strtotime($date_filter)) ?>
                        </h3>
                        <p class="text-xs text-[#595d60] mt-0.5">Mengisi jam masuk/pulang akan menimpa data guru pada tanggal ini secara aman tanpa error duplikat.</p>
                    </div>
                    <span class="text-xs bg-white text-[#1b6c80] px-2.5 py-1 rounded-md font-medium border border-[#e4e7e9] w-fit">Mode Bulk Edit</span>
                </div>

                <form method="POST" action="">
                    <input type="hidden" name="attendance_date" value="<?= htmlspecialchars($date_filter) ?>">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-[#eff1f2] text-sm">
                            <thead>
                                <tr class="bg-[#f4f6f8] text-[#595d60] text-xs font-semibold border-b border-[#e4e7e9]">
                                    <th class="px-4 py-3 text-center w-12">No</th>
                                    <th class="px-5 py-3 text-left">Nama Guru / NIP</th>
                                    <th class="px-3 py-3 text-center w-36">Jam Masuk</th>
                                    <th class="px-3 py-3 text-center w-36">Jam Pulang</th>
                                    <th class="px-3 py-3 text-center w-44">Status</th>
                                    <th class="px-5 py-3 text-left">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-[#eff1f2]">
                                <?php
                                $no = 1;
                                foreach ($guru_users as $g):
                                    $uid = $g['id'];
                                    $exist = $existing_attendance[$uid] ?? null;
                                    $exist_in = $exist['jam_masuk'] ?? '';
                                    $exist_out = $exist['jam_pulang'] ?? '';
                                    $exist_status = $exist['status'] ?? '';
                                    $exist_ket = $exist['keterangan'] ?? '';
                                ?>
                                    <tr class="hover:bg-[#f5f7f6] transition-colors">
                                        <td class="px-4 py-2.5 text-center text-[#595d60] tabular-nums">
                                            <?= $no++ ?>
                                            <input type="hidden" name="user_ids[]" value="<?= $uid ?>">
                                        </td>
                                        <td class="px-5 py-2.5 text-left">
                                            <div class="font-medium text-[#131416]"><?= htmlspecialchars($g['full_name'] ?? $g['username']) ?></div>
                                            <div class="text-xs text-[#595d60] font-mono">NIP: <?= htmlspecialchars($g['nip'] ?? '-') ?></div>
                                        </td>
                                        <td class="px-3 py-2.5 text-center">
                                            <input type="text" name="jam_masuk[<?= $uid ?>]" value="<?= htmlspecialchars($exist_in) ?>" placeholder="07:00 / Libur"
                                                class="w-full bg-white border border-[#cdced1] rounded-lg px-2.5 py-1.5 text-sm text-center font-mono focus:outline-none focus:border-[#1b6c80]">
                                        </td>
                                        <td class="px-3 py-2.5 text-center">
                                            <input type="text" name="jam_pulang[<?= $uid ?>]" value="<?= htmlspecialchars($exist_out) ?>" placeholder="14:00"
                                                class="w-full bg-white border border-[#cdced1] rounded-lg px-2.5 py-1.5 text-sm text-center font-mono focus:outline-none focus:border-[#1b6c80]">
                                        </td>
                                        <td class="px-3 py-2.5 text-center">
                                            <select name="status[<?= $uid ?>]" class="w-full bg-white border border-[#cdced1] rounded-lg px-2.5 py-1.5 text-sm text-[#131416] focus:outline-none focus:border-[#1b6c80]">
                                                <option value="" <?= empty($exist_status) ? 'selected' : '' ?>>-- Pilih Status --</option>
                                                <option value="Hadir" <?= $exist_status === 'Hadir' ? 'selected' : '' ?>>Hadir</option>
                                                <option value="Terlambat" <?= $exist_status === 'Terlambat' ? 'selected' : '' ?>>Terlambat</option>
                                                <option value="Izin" <?= $exist_status === 'Izin' ? 'selected' : '' ?>>Izin</option>
                                                <option value="DL" <?= $exist_status === 'DL' ? 'selected' : '' ?>>DL (Dinas Luar)</option>
                                                <option value="Libur" <?= $exist_status === 'Libur' ? 'selected' : '' ?>>Libur</option>
                                                <option value="Alpa" <?= $exist_status === 'Alpa' ? 'selected' : '' ?>>Alpa (Hapus Data)</option>
                                            </select>
                                        </td>
                                        <td class="px-5 py-2.5">
                                            <input type="text" name="keterangan[<?= $uid ?>]" value="<?= htmlspecialchars($exist_ket) ?>" placeholder="Catatan / Keterangan"
                                                class="w-full bg-white border border-[#cdced1] rounded-lg px-2.5 py-1.5 text-sm focus:outline-none focus:border-[#1b6c80]">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="px-5 py-4 bg-[#f4f6f8] border-t border-[#e4e7e9] flex justify-end gap-2.5">
                        <a href="daily_recap.php?month=<?= htmlspecialchars($month_filter) ?>&jumlah_hari=<?= htmlspecialchars($jumlah_hari) ?>"
                            class="bg-white hover:bg-[#e8eceb] text-[#131416] border border-[#cdced1] px-4 py-2 rounded-lg text-sm font-medium transition-colors">Batal</a>
                        <button type="submit" name="save_bulk_attendance"
                            class="bg-[#131416] hover:bg-[#2a2e33] text-white px-5 py-2 rounded-lg text-sm font-medium transition-colors">Simpan Absensi Keseluruhan</button>
                    </div>
                </form>
            </section>
            <?php endif; ?>

            <!-- Holiday List -->
            <section class="bg-white rounded-xl border border-[#e4e7e9] overflow-hidden">
                <div class="px-5 py-4 bg-[#f4f6f8] border-b border-[#e4e7e9] flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-[#131416]">Daftar Hari Libur &amp; Kegiatan Khusus (<?= htmlspecialchars($formatted_month_year) ?>)</h3>
                    <span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#1b6c80] bg-white border border-[#e4e7e9] px-2.5 py-1 rounded-md w-fit">
                        <i class="fas fa-info-circle text-[11px]"></i> Hari Minggu otomatis dihitung libur di Rekap Absensi
                    </span>
                </div>

                <div class="p-5">
                    <?php if (empty($holiday_list)): ?>
                        <div class="text-center py-10 text-[#595d60] bg-[#f5f7f6] rounded-lg border border-dashed border-[#cdced1] text-sm">
                            <p>Belum ada data hari libur atau kegiatan khusus untuk periode ini.</p>
                        </div>
                    <?php else: ?>
                        <div class="divide-y divide-[#eff1f2] border border-[#e4e7e9] rounded-lg overflow-hidden">
                            <?php foreach ($holiday_list as $h):
                                $hDate = htmlspecialchars($h['date'] ?? '', ENT_QUOTES, 'UTF-8');
                                $hIn = htmlspecialchars($h['jam_masuk'] ?? '', ENT_QUOTES, 'UTF-8');
                                $hOut = htmlspecialchars($h['jam_pulang'] ?? '', ENT_QUOTES, 'UTF-8');
                                $hKet = htmlspecialchars($h['keterangan'] ?? '', ENT_QUOTES, 'UTF-8');
                            ?>
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 bg-white hover:bg-[#f5f7f6] transition-colors">
                                    <div class="flex items-start gap-3">
                                        <div class="w-9 h-9 rounded-lg bg-[#f4f6f8] border border-[#e4e7e9] text-[#1b6c80] flex items-center justify-center flex-shrink-0 mt-0.5">
                                            <i class="fas fa-calendar-check text-sm"></i>
                                        </div>
                                        <div>
                                            <p class="font-semibold text-sm text-[#131416]"><?= date('d F Y', strtotime($h['date'])) ?></p>
                                            <p class="text-xs text-[#595d60] mt-0.5">
                                                <span class="font-mono text-[#131416]"><?= $hIn ?> - <?= $hOut ?></span> •
                                                <span class="font-medium text-[#1b6c80]"><?= $hKet ?></span>
                                            </p>
                                            <p class="text-xs text-[#595d60] mt-1 tabular-nums"><?= (int) $h['guru_count'] ?> guru terlibat</p>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2 self-end sm:self-center">
                                        <button type="button"
                                            onclick="editHoliday('<?= $hDate ?>', '<?= $hIn ?>', '<?= $hOut ?>', '<?= $hKet ?>')"
                                            class="bg-white hover:bg-[#e8eceb] text-[#131416] border border-[#cdced1] px-3 py-1.5 rounded-lg text-xs font-medium transition-colors"
                                            title="Edit">
                                            <i class="fas fa-edit mr-1"></i> Edit
                                        </button>
                                        <button type="button"
                                            onclick="deleteHoliday('<?= $hDate ?>', '<?= $hIn ?>', '<?= $hOut ?>', '<?= $hKet ?>')"
                                            class="bg-white hover:bg-red-50 text-red-700 border border-[#e4e7e9] hover:border-red-200 px-3 py-1.5 rounded-lg text-xs font-medium transition-colors"
                                            title="Hapus">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </main>
    </div>

    <!-- Modal Form -->
    <div id="holidayModal" class="fixed inset-0 bg-black/40 z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl border border-[#e4e7e9] w-full max-w-2xl max-h-[90vh] overflow-y-auto">
            <div class="px-6 py-4 bg-[#f4f6f8] border-b border-[#e4e7e9] flex justify-between items-center sticky top-0 z-10">
                <div>
                    <h3 class="text-base font-semibold text-[#131416]" id="modalTitle">Tambah Hari Libur Attendance</h3>
                    <p class="text-xs text-[#595d60] mt-0.5">Jika guru sudah memiliki data pada tanggal dipilih, data lama akan otomatis diperbarui.</p>
                </div>
                <button type="button" onclick="closeModal()" class="text-[#595d60] hover:text-[#131416] p-1">
                    <i class="fas fa-times text-base"></i>
                </button>
            </div>

            <form method="POST" class="p-6 space-y-4" id="holidayForm">
                <!-- Hidden fields for update identification -->
                <input type="hidden" name="original_date" id="orig_date">
                <input type="hidden" name="original_jam_masuk" id="orig_in">
                <input type="hidden" name="original_jam_pulang" id="orig_out">
                <input type="hidden" name="original_keterangan" id="orig_ket">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-[#595d60] mb-1">Tanggal</label>
                        <input type="date" name="attendance_holiday_date" id="form_date" required
                            class="w-full bg-white border border-[#cdced1] px-3 py-2 rounded-lg text-sm focus:outline-none focus:border-[#1b6c80] tabular-nums">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-[#595d60] mb-1">Keterangan</label>
                        <select name="attendance_keterangan" id="form_ket" required
                            class="w-full bg-white border border-[#cdced1] px-3 py-2 rounded-lg text-sm focus:outline-none focus:border-[#1b6c80]"
                            onchange="handleKeteranganChange()">
                            <option value="">-- Pilih Keterangan --</option>
                            <option value="Ming">Ming</option>
                            <option value="PHPN">PHPN</option>
                            <option value="PHPS">PHPS</option>
                            <option value="PHBN">PHBN</option>
                            <option value="PHBS">PHBS</option>
                            <option value="Libur">Libur</option>
                            <option value="Keg Sekolah">Keg Sekolah</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-[#595d60] mb-1">Jam Masuk</label>
                        <input type="text" name="attendance_jam_masuk" id="form_in" required
                            class="w-full bg-white border border-[#cdced1] px-3 py-2 rounded-lg text-sm font-mono focus:outline-none focus:border-[#1b6c80]"
                            placeholder="07:00 atau LIBUR">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-[#595d60] mb-1">Jam Pulang</label>
                        <input type="text" name="attendance_jam_pulang" id="form_out"
                            class="w-full bg-white border border-[#cdced1] px-3 py-2 rounded-lg text-sm font-mono focus:outline-none focus:border-[#1b6c80]"
                            placeholder="14:00 atau LIBUR">
                    </div>
                </div>

                <div>
                    <div class="flex justify-between items-center mb-2">
                        <label class="block text-xs font-medium text-[#595d60]">Pilih Guru</label>
                        <label class="flex items-center gap-2 text-xs font-medium text-[#1b6c80] cursor-pointer">
                            <input type="checkbox" id="selectAll" class="guru-checkbox"> Pilih Semua
                        </label>
                    </div>
                    <div class="border border-[#e4e7e9] rounded-lg p-3 max-h-52 overflow-y-auto grid grid-cols-1 md:grid-cols-2 gap-1.5 bg-[#f5f7f6]">
                        <?php foreach ($guru_users as $g): ?>
                            <label class="flex items-center gap-2 cursor-pointer hover:bg-white p-1.5 rounded-md transition-colors">
                                <input type="checkbox" name="selected_gurus[]"
                                    value="<?= htmlspecialchars($g['username']) ?>" class="guru-checkbox">
                                <span class="text-sm text-[#131416]"><?= htmlspecialchars($g['full_name']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="pt-4 border-t border-[#e4e7e9] flex justify-end gap-2.5">
                    <button type="button" onclick="closeModal()"
                        class="bg-white hover:bg-[#e8eceb] text-[#131416] border border-[#cdced1] px-4 py-2 rounded-lg text-sm font-medium transition-colors">Batal</button>
                    <button type="submit" name="add_holiday_attendance" id="submitBtn"
                        class="bg-[#131416] hover:bg-[#2a2e33] text-white px-5 py-2 rounded-lg text-sm font-medium transition-colors">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Hidden Delete Form -->
    <form id="deleteForm" method="POST" class="hidden">
        <input type="hidden" name="delete_holiday_attendance" value="1">
        <input type="hidden" name="delete_holiday_attendance_date" id="del_date">
        <input type="hidden" name="delete_holiday_attendance_jam_masuk" id="del_in">
        <input type="hidden" name="delete_holiday_attendance_jam_pulang" id="del_out">
        <input type="hidden" name="delete_holiday_attendance_keterangan" id="del_ket">
    </form>

    <script>
        const modal = document.getElementById('holidayModal');
        const form = document.getElementById('holidayForm');
        const btn = document.getElementById('submitBtn');
        const title = document.getElementById('modalTitle');

        document.getElementById('toggleHolidayModal').onclick = () => {
            openModal();
        };

        function openModal(isEdit = false) {
            modal.classList.remove('hidden');
            if (!isEdit) {
                form.reset();
                document.getElementById('form_in').type = 'text';
                document.getElementById('form_out').type = 'text';
                title.textContent = 'Tambah Hari Libur / Kegiatan';
                btn.name = 'add_holiday_attendance';
                btn.textContent = 'Simpan';
                document.getElementById('selectAll').checked = false;
                document.querySelectorAll('.guru-checkbox[name="selected_gurus[]"]').forEach(cb => cb.checked = false);
            }
        }

        function closeModal() {
            modal.classList.add('hidden');
        }

        function handleKeteranganChange() {
            const ket = document.getElementById('form_ket').value;
            const inField = document.getElementById('form_in');
            const outField = document.getElementById('form_out');

            if (['Ming', 'PHPN', 'PHPS', 'PHBN', 'PHBS', 'Libur'].includes(ket)) {
                inField.type = 'text';
                outField.type = 'text';
                inField.value = ket;
                outField.value = ket;
                inField.readOnly = false;
                outField.readOnly = false;
            } else if (ket === 'Keg Sekolah') {
                inField.type = 'time';
                outField.type = 'time';
                inField.value = '';
                outField.value = '';
                inField.readOnly = false;
                outField.readOnly = false;
            } else {
                inField.type = 'text';
                outField.type = 'text';
                inField.readOnly = false;
                outField.readOnly = false;
            }
        }

        window.editHoliday = function (date, inTime, outTime, ket) {
            openModal(true);
            title.textContent = 'Edit Hari Libur / Kegiatan';
            btn.name = 'update_holiday_attendance';
            btn.textContent = 'Perbarui';

            document.getElementById('form_date').value = date;
            document.getElementById('form_ket').value = ket;
            document.getElementById('form_in').type = 'text';
            document.getElementById('form_out').type = 'text';
            document.getElementById('form_in').value = inTime;
            document.getElementById('form_out').value = outTime;

            document.getElementById('orig_date').value = date;
            document.getElementById('orig_in').value = inTime;
            document.getElementById('orig_out').value = outTime;
            document.getElementById('orig_ket').value = ket;

            const qs = new URLSearchParams({
                get_holiday_gurus: '1',
                date: date,
                jam_masuk: inTime,
                jam_pulang: outTime,
                keterangan: ket
            });

            fetch(`daily_recap.php?${qs.toString()}`)
                .then(res => res.json())
                .then(data => {
                    const gurus = Array.isArray(data.gurus) ? data.gurus : [];
                    document.querySelectorAll('.guru-checkbox[name="selected_gurus[]"]').forEach(cb => {
                        cb.checked = gurus.includes(cb.value);
                    });
                });
        };

        window.deleteHoliday = function (date, inTime, outTime, ket) {
            if (confirm('Yakin ingin menghapus data ini?')) {
                document.getElementById('del_date').value = date;
                document.getElementById('del_in').value = inTime;
                document.getElementById('del_out').value = outTime;
                document.getElementById('del_ket').value = ket;
                document.getElementById('deleteForm').submit();
            }
        };

        document.getElementById('selectAll').onchange = function () {
            document.querySelectorAll('.guru-checkbox[name="selected_gurus[]"]').forEach(cb => cb.checked = this.checked);
        };

        // Auto-sync jumlah_hari & max when month filter changes
        const monthInput = document.querySelector('input[name="month"]');
        const jumlahHariInput = document.querySelector('input[name="jumlah_hari"]');
        if (monthInput && jumlahHariInput) {
            const syncDaysToMonth = function () {
                const parts = (monthInput.value || '').split('-');
                if (parts.length === 2) {
                    const y = parseInt(parts[0], 10);
                    const m = parseInt(parts[1], 10);
                    if (!isNaN(y) && !isNaN(m) && m >= 1 && m <= 12) {
                        const days = new Date(y, m, 0).getDate();
                        jumlahHariInput.max = days;
                        jumlahHariInput.value = days;
                    }
                }
            };
            monthInput.addEventListener('change', syncDaysToMonth);
            monthInput.addEventListener('input', syncDaysToMonth);
        }

        const success = <?= json_encode($toast_success ?? '') ?>;
        const error = <?= json_encode($toast_error ?? '') ?>;

        if (success) showToast(success, 'bg-[#1b6c80]');
        if (error) showToast(error, 'bg-red-700');

        function showToast(msg, bgClass) {
            const t = document.getElementById('toast');
            t.className = `fixed top-4 right-4 z-50 flex items-center px-5 py-3 rounded-lg text-sm font-medium text-white ${bgClass} animate-slide-in`;
            document.getElementById('toast-message').textContent = msg;
            t.classList.remove('hidden');
            setTimeout(() => {
                t.classList.add('slide-out');
                setTimeout(() => t.classList.add('hidden'), 250);
            }, 3500);
        }
    </script>
</body>

</html>
