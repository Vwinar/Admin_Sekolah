<?php
/**
 * cleanup_photos.php
 * 
 * Script utilitas untuk membersihkan foto absensi yang sudah lebih dari 60 hari.
 * Script ini dipanggil secara "lazy" dari attendance_logic.php setiap kali
 * halaman absensi dibuka, namun hanya menjalankan pembersihan maksimal 1x per hari
 * untuk efisiensi.
 *
 * Cara kerja:
 * 1. Cek apakah cleanup sudah pernah dijalankan hari ini (via tabel app_metadata).
 * 2. Jika belum, cari semua foto di tabel attendance & izin yang berumur > 60 hari.
 * 3. Hapus file fisik dari server.
 * 4. Set kolom foto_masuk / foto_pulang / foto di database menjadi NULL.
 * 5. Catat timestamp cleanup terakhir di tabel app_metadata.
 */

/**
 * Fungsi utama pembersihan foto lama.
 * 
 * @param PDO    $db         Koneksi database SQLite
 * @param string $baseDir    Path direktori root laporan_harian (dirname(__DIR__) dari utils/)
 * @param int    $days       Jumlah hari retensi foto (default: 60)
 * @return array Hasil laporan: ['deleted_files' => int, 'errors' => array]
 */
function cleanupOldAttendancePhotos(PDO $db, string $baseDir, int $days = 60): array
{
    $result = [
        'deleted_files' => 0,
        'nulled_records' => 0,
        'errors' => [],
    ];

    // Hitung tanggal batas: foto yang diambil sebelum tanggal ini akan dihapus
    $cutoffDate = date('Y-m-d', strtotime("-{$days} days"));

    // ===================================================================
    // BAGIAN 1: Bersihkan foto dari tabel `attendance`
    // ===================================================================
    try {
        $stmt = $db->prepare("
            SELECT id, date, foto_masuk, foto_pulang
            FROM attendance
            WHERE date < :cutoff
              AND (foto_masuk IS NOT NULL OR foto_pulang IS NOT NULL)
        ");
        $stmt->execute([':cutoff' => $cutoffDate]);
        $attendanceRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($attendanceRows as $row) {
            $needsUpdate = false;
            $updateFields = [];

            // Hapus foto_masuk
            if (!empty($row['foto_masuk'])) {
                $deleted = _deletePhotoFile($row['foto_masuk'], $baseDir, $result['errors']);
                if ($deleted === true) {
                    $result['deleted_files']++;
                }
                // Set NULL di DB terlepas apakah file berhasil dihapus atau tidak ada
                $updateFields[] = "foto_masuk = NULL";
                $needsUpdate = true;
            }

            // Hapus foto_pulang
            if (!empty($row['foto_pulang'])) {
                $deleted = _deletePhotoFile($row['foto_pulang'], $baseDir, $result['errors']);
                if ($deleted === true) {
                    $result['deleted_files']++;
                }
                $updateFields[] = "foto_pulang = NULL";
                $needsUpdate = true;
            }

            // Update database jika ada field yang perlu di-NULL-kan
            if ($needsUpdate) {
                $sql = "UPDATE attendance SET " . implode(', ', $updateFields) . " WHERE id = :id";
                $upd = $db->prepare($sql);
                if ($upd->execute([':id' => $row['id']])) {
                    $result['nulled_records']++;
                }
            }
        }
    } catch (PDOException $e) {
        $result['errors'][] = "Error membaca tabel attendance: " . $e->getMessage();
    }

    // ===================================================================
    // BAGIAN 2: Bersihkan foto dari tabel `izin`
    // ===================================================================
    try {
        $stmtIzin = $db->prepare("
            SELECT id, date, foto
            FROM izin
            WHERE date < :cutoff
              AND foto IS NOT NULL
        ");
        $stmtIzin->execute([':cutoff' => $cutoffDate]);
        $izinRows = $stmtIzin->fetchAll(PDO::FETCH_ASSOC);

        foreach ($izinRows as $row) {
            if (!empty($row['foto'])) {
                $deleted = _deletePhotoFile($row['foto'], $baseDir, $result['errors']);
                if ($deleted === true) {
                    $result['deleted_files']++;
                }

                // Set NULL di DB
                $upd = $db->prepare("UPDATE izin SET foto = NULL WHERE id = :id");
                if ($upd->execute([':id' => $row['id']])) {
                    $result['nulled_records']++;
                }
            }
        }
    } catch (PDOException $e) {
        $result['errors'][] = "Error membaca tabel izin: " . $e->getMessage();
    }

    return $result;
}

/**
 * Fungsi internal: hapus file fisik foto dari disk.
 * Mendukung path relatif yang disimpan di database (misal: uploads/absensi/xxx.jpg)
 * maupun path dengan prefix '../'.
 *
 * @param string $photoPath   Path foto yang tersimpan di database
 * @param string $baseDir     Path direktori root (dirname(__DIR__) dari utils/)
 * @param array  &$errors     Array referensi untuk mencatat error
 * @return bool|null  true jika dihapus, null jika file tidak ditemukan, false jika gagal
 */
function _deletePhotoFile(string $photoPath, string $baseDir, array &$errors): ?bool
{
    if (empty($photoPath)) {
        return null;
    }

    // Coba berbagai kemungkinan path
    $pathsToTry = [
        // Path relatif dari root laporan_harian: uploads/absensi/xxx.jpg
        $baseDir . DIRECTORY_SEPARATOR . $photoPath,
        // Path dengan prefix ../
        $baseDir . DIRECTORY_SEPARATOR . ltrim(str_replace('../', '', $photoPath), '/'),
        // Legacy path: utils/uploads/xxx.jpg
        $baseDir . DIRECTORY_SEPARATOR . 'utils' . DIRECTORY_SEPARATOR . $photoPath,
    ];

    foreach ($pathsToTry as $fullPath) {
        $realPath = realpath($fullPath);
        if ($realPath && is_file($realPath)) {
            if (@unlink($realPath)) {
                return true;
            } else {
                $errors[] = "Gagal menghapus file: $realPath";
                return false;
            }
        }
    }

    // File sudah tidak ada (mungkin sudah terhapus sebelumnya) — tidak masalah
    return null;
}

/**
 * Jalankan cleanup hanya jika belum dijalankan hari ini.
 * Menggunakan tabel `app_metadata` sebagai penyimpan timestamp.
 *
 * @param PDO $db      Koneksi database
 * @param string $baseDir  Direktori root laporan_harian
 * @param int $days    Jumlah hari retensi (default 60)
 */
function maybeRunDailyPhotoCleanup(PDO $db, string $baseDir, int $days = 60): void
{
    // Pastikan tabel app_metadata ada
    $db->exec("CREATE TABLE IF NOT EXISTS app_metadata (
        key TEXT PRIMARY KEY,
        value TEXT
    )");

    $today = date('Y-m-d');

    // Cek kapan terakhir cleanup dijalankan
    $stmt = $db->prepare("SELECT value FROM app_metadata WHERE key = 'last_photo_cleanup'");
    $stmt->execute();
    $lastCleanup = $stmt->fetchColumn();

    // Hanya jalankan cleanup jika belum dilakukan hari ini
    if ($lastCleanup === $today) {
        return; // Sudah bersih hari ini, lewati
    }

    // Jalankan pembersihan foto
    $cleanupResult = cleanupOldAttendancePhotos($db, $baseDir, $days);

    // Simpan timestamp cleanup terakhir
    $upsert = $db->prepare("
        INSERT INTO app_metadata (key, value)
        VALUES ('last_photo_cleanup', :today)
        ON CONFLICT(key) DO UPDATE SET value = excluded.value
    ");
    $upsert->execute([':today' => $today]);

    // Opsional: Simpan log ringkasan cleanup terakhir
    if ($cleanupResult['deleted_files'] > 0 || !empty($cleanupResult['errors'])) {
        $logValue = json_encode([
            'date'            => $today,
            'deleted_files'   => $cleanupResult['deleted_files'],
            'nulled_records'  => $cleanupResult['nulled_records'],
            'errors'          => $cleanupResult['errors'],
        ]);
        $logUpsert = $db->prepare("
            INSERT INTO app_metadata (key, value)
            VALUES ('last_photo_cleanup_log', :log)
            ON CONFLICT(key) DO UPDATE SET value = excluded.value
        ");
        $logUpsert->execute([':log' => $logValue]);
    }
}
