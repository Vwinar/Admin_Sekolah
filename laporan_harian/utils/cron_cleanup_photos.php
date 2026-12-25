<?php
/**
 * cron_cleanup_photos.php
 *
 * Script CLI lintas-tenant untuk membersihkan foto absensi & izin yang lebih lama
 * dari 60 hari (default) pada seluruh database tenant di saas_data/school_* dan
 * database fallback default (jika ada).
 *
 * Penggunaan (CLI / Cron VPS):
 *   php laporan_harian/utils/cron_cleanup_photos.php
 *   php laporan_harian/utils/cron_cleanup_photos.php --days=60 --clean-orphans
 *   php laporan_harian/utils/cron_cleanup_photos.php --dry-run --clean-orphans
 *
 * Contoh jadwal cron harian di VPS (pukul 02:30):
 *   30 2 * * * /usr/bin/php /opt/warukulon/laporan_harian/utils/cron_cleanup_photos.php --clean-orphans >> /var/log/warukulon_cleanup.log 2>&1
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/cleanup_photos.php';

$rootDir = dirname(__DIR__, 2);
$baseDir = dirname(__DIR__); // laporan_harian/
$saasDir = $rootDir . DIRECTORY_SEPARATOR . 'saas_data';

$days = 60;
$cleanOrphans = false;
$dryRun = false;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--clean-orphans') {
        $cleanOrphans = true;
    } elseif ($arg === '--dry-run') {
        $dryRun = true;
    } elseif (str_starts_with($arg, '--days=')) {
        $val = (int)substr($arg, 7);
        if ($val > 0) {
            $days = $val;
        }
    }
}

$dbPaths = [];
if (is_dir($saasDir)) {
    foreach (glob($saasDir . DIRECTORY_SEPARATOR . 'school_*', GLOB_ONLYDIR) ?: [] as $dir) {
        $dbPath = $dir . DIRECTORY_SEPARATOR . 'laporan.db';
        if (is_file($dbPath)) {
            $dbPaths[basename($dir)] = $dbPath;
        }
    }
}

$defaultDb = $baseDir . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'laporan.db';
if (is_file($defaultDb)) {
    $dbPaths['default'] = $defaultDb;
}

$today = date('Y-m-d');
$cutoffDate = date('Y-m-d', strtotime("-{$days} days"));
echo "[" . date('Y-m-d H:i:s') . "] Photo cleanup start (days={$days}, cutoff={$cutoffDate}, clean_orphans=" . ($cleanOrphans ? 'yes' : 'no') . ", dry_run=" . ($dryRun ? 'yes' : 'no') . ")\n";

$totalDeletedFiles = 0;
$totalNulledRecords = 0;
$allAbsensiRefs = [];
$allFaceRefs = [];
$hadDbError = false;

foreach ($dbPaths as $tenant => $dbPath) {
    try {
        $db = new PDO('sqlite:' . $dbPath);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('PRAGMA busy_timeout = 5000');

        if (!$dryRun) {
            $res = cleanupOldAttendancePhotos($db, $baseDir, $days);
            $totalDeletedFiles += $res['deleted_files'];
            $totalNulledRecords += $res['nulled_records'];

            $db->exec("CREATE TABLE IF NOT EXISTS app_metadata (key TEXT PRIMARY KEY, value TEXT)");
            $upsert = $db->prepare("
                INSERT INTO app_metadata (key, value)
                VALUES ('last_photo_cleanup', :today)
                ON CONFLICT(key) DO UPDATE SET value = excluded.value
            ");
            $upsert->execute([':today' => $today]);

            if ($res['deleted_files'] > 0 || $res['nulled_records'] > 0 || !empty($res['errors'])) {
                $logValue = json_encode([
                    'date'           => $today,
                    'deleted_files'  => $res['deleted_files'],
                    'nulled_records' => $res['nulled_records'],
                    'errors'         => $res['errors'],
                    'source'         => 'cron',
                ]);
                $logUpsert = $db->prepare("
                    INSERT INTO app_metadata (key, value)
                    VALUES ('last_photo_cleanup_log', :log)
                    ON CONFLICT(key) DO UPDATE SET value = excluded.value
                ");
                $logUpsert->execute([':log' => $logValue]);
            }

            echo "  - {$tenant}: deleted_files={$res['deleted_files']}, nulled_records={$res['nulled_records']}, errors=" . count($res['errors']) . "\n";
            foreach ($res['errors'] as $err) {
                echo "    [ERR] {$err}\n";
            }
        } else {
            $cAtt = 0;
            $cIzin = 0;
            try {
                $s = $db->prepare("SELECT COUNT(*) FROM attendance WHERE date < :c AND (foto_masuk IS NOT NULL OR foto_pulang IS NOT NULL)");
                $s->execute([':c' => $cutoffDate]);
                $cAtt = (int)$s->fetchColumn();
            } catch (PDOException $e) {}
            try {
                $s = $db->prepare("SELECT COUNT(*) FROM izin WHERE date < :c AND foto IS NOT NULL");
                $s->execute([':c' => $cutoffDate]);
                $cIzin = (int)$s->fetchColumn();
            } catch (PDOException $e) {}
            echo "  - {$tenant} (dry-run): attendance_rows={$cAtt}, izin_rows={$cIzin}\n";
        }

        // Kumpulkan seluruh referensi aktif lintas tenant jika --clean-orphans aktif
        if ($cleanOrphans) {
            try {
                $rows = $db->query("SELECT foto_masuk, foto_pulang FROM attendance WHERE foto_masuk IS NOT NULL OR foto_pulang IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    if (!empty($r['foto_masuk'])) $allAbsensiRefs[basename($r['foto_masuk'])] = true;
                    if (!empty($r['foto_pulang'])) $allAbsensiRefs[basename($r['foto_pulang'])] = true;
                }
            } catch (PDOException $e) {}

            try {
                $rows = $db->query("SELECT foto FROM izin WHERE foto IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    if (!empty($r['foto'])) $allAbsensiRefs[basename($r['foto'])] = true;
                }
            } catch (PDOException $e) {}

            try {
                $rows = $db->query("SELECT face_photo, pending_face_photo FROM users WHERE face_photo IS NOT NULL OR pending_face_photo IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    if (!empty($r['face_photo'])) $allFaceRefs[basename($r['face_photo'])] = true;
                    if (!empty($r['pending_face_photo'])) $allFaceRefs[basename($r['pending_face_photo'])] = true;
                }
            } catch (PDOException $e) {}
        }
    } catch (Throwable $e) {
        $hadDbError = true;
        echo "  - {$tenant}: [FATAL] " . $e->getMessage() . "\n";
    }
}

// Fail-closed: jangan hapus file orphan jika ada satu pun DB tenant gagal dibaca
$orphansDeleted = 0;
if ($cleanOrphans && !$hadDbError) {
    $absensiDir = $baseDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'absensi';
    if (is_dir($absensiDir)) {
        foreach (glob($absensiDir . DIRECTORY_SEPARATOR . '*.*') ?: [] as $filePath) {
            $name = basename($filePath);
            if (!isset($allAbsensiRefs[$name])) {
                if ($dryRun) {
                    echo "  [DRY-ORPHAN] absensi/{$name}\n";
                } elseif (@unlink($filePath)) {
                    $orphansDeleted++;
                    echo "  [ORPHAN-DEL] absensi/{$name}\n";
                }
            }
        }
    }

    $faceDir = $baseDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'face_references';
    if (is_dir($faceDir)) {
        foreach (glob($faceDir . DIRECTORY_SEPARATOR . '*.*') ?: [] as $filePath) {
            $name = basename($filePath);
            if (!isset($allFaceRefs[$name])) {
                if ($dryRun) {
                    echo "  [DRY-ORPHAN] face_references/{$name}\n";
                } elseif (@unlink($filePath)) {
                    $orphansDeleted++;
                    echo "  [ORPHAN-DEL] face_references/{$name}\n";
                }
            }
        }
    }
} elseif ($cleanOrphans && $hadDbError) {
    echo "  [SKIP] Pembersihan orphan dibatalkan karena ada database tenant yang gagal dibaca.\n";
}

echo "[" . date('Y-m-d H:i:s') . "] Done. deleted_files={$totalDeletedFiles}, nulled_records={$totalNulledRecords}, orphans_deleted={$orphansDeleted}\n";
exit($hadDbError ? 1 : 0);
