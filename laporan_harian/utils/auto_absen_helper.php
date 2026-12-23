<?php
/**
 * Helper Auto Absen (Privilege Akun Tanpa Perangkat)
 * Mengisi otomatis kehadiran (jam datang & jam pulang acak wajar) pada hari efektif
 * untuk akun guru dengan privilege auto_absen = 1.
 */

if (!function_exists('normalize_time_hms')) {
    function normalize_time_hms(string $timeStr, string $fallback = '07:00:00'): string
    {
        $t = trim($timeStr);
        if ($t === '') {
            return $fallback;
        }
        if (preg_match('/^\d{2}:\d{2}$/', $t)) {
            return $t . ':00';
        }
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $t)) {
            return $t;
        }
        return $fallback;
    }
}

if (!function_exists('syncAutoAbsenForMonth')) {
    /**
     * Lazy auto-fill absensi untuk akun guru ber-privilege auto_absen = 1
     * pada bulan tertentu ($month_filter format 'YYYY-MM').
     */
    function syncAutoAbsenForMonth(PDO $db, string $month_filter, int $max_day_in_month = 31): int
    {
        if (!preg_match('/^\d{4}-\d{2}$/', $month_filter)) {
            return 0;
        }

        date_default_timezone_set('Asia/Jakarta');

        // Pastikan kolom auto_absen tersedia pada tabel users
        $userCols = $db->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('auto_absen', $userCols, true)) {
            $db->exec("ALTER TABLE users ADD COLUMN auto_absen INTEGER DEFAULT 0");
        }

        $autoUsers = $db->query("SELECT id FROM users WHERE role = 'guru' AND COALESCE(auto_absen, 0) = 1")->fetchAll(PDO::FETCH_COLUMN);
        if (empty($autoUsers)) {
            return 0;
        }

        // Ambil jam masuk & pulang sekolah
        $settings = $db->query("SELECT waktu_masuk, waktu_pulang FROM settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!$settings) {
            $settings = $db->query("SELECT waktu_masuk, waktu_pulang FROM settings LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        }
        $waktuMasuk = normalize_time_hms((string)($settings['waktu_masuk'] ?? '07:00:00'), '07:00:00');
        $waktuPulang = normalize_time_hms((string)($settings['waktu_pulang'] ?? '12:00:00'), '12:00:00');

        $masukBaseTs = strtotime('1970-01-01 ' . $waktuMasuk);
        $pulangBaseTs = strtotime('1970-01-01 ' . $waktuPulang);
        if ($pulangBaseTs <= $masukBaseTs) {
            $pulangBaseTs = $masukBaseTs + 3600;
        }

        // Ambil daftar hari libur di bulan terkait
        $holidays = [];
        try {
            $stmtH = $db->prepare("SELECT date FROM holidays WHERE strftime('%Y-%m', date) = ?");
            $stmtH->execute([$month_filter]);
            foreach ($stmtH->fetchAll(PDO::FETCH_COLUMN) as $hd) {
                $holidays[$hd] = true;
            }
        } catch (Exception $e) {
            // Abaikan jika tabel holidays belum ada
        }

        $daysInMonth = (int)date('t', strtotime($month_filter . '-01'));
        $limitDay = min($daysInMonth, max(1, $max_day_in_month));
        $today = date('Y-m-d');
        $nowTime = date('H:i:s');

        $stmtCheckAtt = $db->prepare("SELECT id, jam_masuk, jam_pulang, keterangan FROM attendance WHERE user_id = ? AND date = ? LIMIT 1");
        $stmtCheckIzin = $db->prepare("SELECT 1 FROM izin WHERE user_id = ? AND date = ? AND status = 'approved' LIMIT 1");
        $stmtInsert = $db->prepare("
            INSERT INTO attendance (user_id, date, jam_masuk, jam_pulang, status, durasi, keterangan)
            VALUES (?, ?, ?, ?, 'Hadir', ?, 'Hadir Otomatis (Privilege)')
        ");
        $stmtUpdatePulang = $db->prepare("
            UPDATE attendance
            SET jam_pulang = ?, durasi = ?
            WHERE id = ? AND jam_pulang IS NULL
        ");

        $affected = 0;

        foreach ($autoUsers as $uid) {
            $uid = (int)$uid;
            for ($d = 1; $d <= $limitDay; $d++) {
                $dateStr = sprintf('%s-%02d', $month_filter, $d);

                // Jangan isi tanggal masa depan
                if ($dateStr > $today) {
                    break;
                }

                // Lewati hari Minggu dan hari libur
                if ((int)date('N', strtotime($dateStr)) === 7 || isset($holidays[$dateStr])) {
                    continue;
                }

                // Jangan menimpa izin / DL yang sudah disetujui
                $stmtCheckIzin->execute([$uid, $dateStr]);
                if ($stmtCheckIzin->fetchColumn()) {
                    continue;
                }

                $isToday = ($dateStr === $today);
                if ($isToday && $nowTime < $waktuMasuk) {
                    continue;
                }
                $shouldFillPulang = (!$isToday || $nowTime >= $waktuPulang);

                $stmtCheckAtt->execute([$uid, $dateStr]);
                $existing = $stmtCheckAtt->fetch(PDO::FETCH_ASSOC);

                if ($existing) {
                    // Lengkapi jam_pulang hari ini jika sebelumnya baru terisi jam_masuk oleh sistem
                    if (
                        $shouldFillPulang
                        && !empty($existing['jam_masuk'])
                        && empty($existing['jam_pulang'])
                        && ($existing['keterangan'] ?? '') === 'Hadir Otomatis (Privilege)'
                    ) {
                        $randOutOffset = random_int(0, 15 * 60);
                        $jamPulang = date('H:i:s', $pulangBaseTs + $randOutOffset);
                        $startDt = new DateTime($existing['jam_masuk']);
                        $endDt = new DateTime($jamPulang);
                        $durasi = ($endDt >= $startDt) ? $startDt->diff($endDt)->format('%H:%I') : '00:00';
                        $stmtUpdatePulang->execute([$jamPulang, $durasi, $existing['id']]);
                        $affected += $stmtUpdatePulang->rowCount();
                    }
                    continue;
                }

                // Acak wajar: masuk 0..15 menit sebelum/tepat waktu_masuk, pulang 0..15 menit setelah/tepat waktu_pulang
                $randInOffset = random_int(0, 15 * 60);
                $jamMasuk = date('H:i:s', $masukBaseTs - $randInOffset);

                $jamPulang = null;
                $durasi = null;
                if ($shouldFillPulang) {
                    $randOutOffset = random_int(0, 15 * 60);
                    $jamPulang = date('H:i:s', $pulangBaseTs + $randOutOffset);
                    $startDt = new DateTime($jamMasuk);
                    $endDt = new DateTime($jamPulang);
                    $durasi = ($endDt >= $startDt) ? $startDt->diff($endDt)->format('%H:%I') : '00:00';
                }

                $stmtInsert->execute([$uid, $dateStr, $jamMasuk, $jamPulang, $durasi]);
                $affected++;
            }
        }

        return $affected;
    }
}

if (!function_exists('ensureHolidaysTable')) {
    function ensureHolidaysTable(PDO $db): void
    {
        $db->exec("CREATE TABLE IF NOT EXISTS holidays (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            date TEXT NOT NULL UNIQUE,
            description TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");
    }
}

if (!function_exists('syncIndonesiaHolidays')) {
    /**
     * Sinkronkan kalender libur nasional Indonesia (& opsional cuti bersama) ke tabel holidays.
     * Membersihkan record attendance otomatis ('Hadir Otomatis (Privilege)') pada tanggal libur terkait.
     */
    function syncIndonesiaHolidays(PDO $db, int $year, bool $includeCutiBersama = true): array
    {
        require_once __DIR__ . '/../config/indonesia_holidays.php';
        ensureHolidaysTable($db);

        $entries = get_indonesia_holidays_by_year($year);
        if (empty($entries)) {
            return ['inserted' => 0, 'cleaned_auto' => 0, 'total_catalog' => 0];
        }

        $stmtInsert = $db->prepare("INSERT OR IGNORE INTO holidays (date, description) VALUES (?, ?)");
        $stmtCleanAuto = $db->prepare("DELETE FROM attendance WHERE date = ? AND keterangan = 'Hadir Otomatis (Privilege)'");

        $inserted = 0;
        $cleanedAuto = 0;

        foreach ($entries as $item) {
            if (!empty($item['cuti']) && !$includeCutiBersama) {
                continue;
            }
            $label = trim((string)($item['label'] ?? $item['description'] ?? 'Libur'));
            $stmtInsert->execute([$item['date'], $label]);
            $inserted += $stmtInsert->rowCount();

            $stmtCleanAuto->execute([$item['date']]);
            $cleanedAuto += $stmtCleanAuto->rowCount();
        }

        return [
            'inserted' => $inserted,
            'cleaned_auto' => $cleanedAuto,
            'total_catalog' => count($entries),
        ];
    }
}

if (!function_exists('addCustomHoliday')) {
    function addCustomHoliday(PDO $db, string $date, string $description): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || trim($description) === '') {
            return false;
        }
        ensureHolidaysTable($db);
        $stmt = $db->prepare("INSERT OR REPLACE INTO holidays (date, description) VALUES (?, ?)");
        $ok = $stmt->execute([$date, trim($description)]);
        if ($ok) {
            $stmtClean = $db->prepare("DELETE FROM attendance WHERE date = ? AND keterangan = 'Hadir Otomatis (Privilege)'");
            $stmtClean->execute([$date]);
        }
        return $ok;
    }
}

if (!function_exists('deleteHoliday')) {
    function deleteHoliday(PDO $db, string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        ensureHolidaysTable($db);
        $stmt = $db->prepare("DELETE FROM holidays WHERE date = ?");
        return $stmt->execute([$date]);
    }
}
