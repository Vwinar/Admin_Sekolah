<?php
session_start();
require_once '../config/db_connect.php';
require_once '../utils/cleanup_photos.php';

// Validasi Admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . login_url());
    exit();
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}
require_csrf_token();

$baseDir = dirname(__DIR__);
$deletedCount = 0;
$errors = [];

try {
    // Hapus hanya file foto yang tercatat pada database tenant aktif (aman lintas tenant)
    $stmtAtt = $db->query("SELECT foto_masuk, foto_pulang FROM attendance WHERE foto_masuk IS NOT NULL OR foto_pulang IS NOT NULL");
    foreach ($stmtAtt ? $stmtAtt->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
        if (!empty($row['foto_masuk']) && _deletePhotoFile($row['foto_masuk'], $baseDir, $errors) === true) {
            $deletedCount++;
        }
        if (!empty($row['foto_pulang']) && _deletePhotoFile($row['foto_pulang'], $baseDir, $errors) === true) {
            $deletedCount++;
        }
    }

    $stmtIzin = $db->query("SELECT foto FROM izin WHERE foto IS NOT NULL");
    foreach ($stmtIzin ? $stmtIzin->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
        if (!empty($row['foto']) && _deletePhotoFile($row['foto'], $baseDir, $errors) === true) {
            $deletedCount++;
        }
    }

    // Kosongkan referensi foto pada database tenant agar tidak menjadi referensi basi
    $db->exec("UPDATE attendance SET foto_masuk = NULL, foto_pulang = NULL WHERE foto_masuk IS NOT NULL OR foto_pulang IS NOT NULL");
    $db->exec("UPDATE izin SET foto = NULL WHERE foto IS NOT NULL");

    $_SESSION['flash_message'] = "Berhasil menghapus {$deletedCount} berkas foto absensi milik sekolah ini.";
} catch (PDOException $e) {
    $_SESSION['flash_error'] = "Gagal mengosongkan foto absensi: " . $e->getMessage();
}

header('Location: admin_absensi.php');
exit();
?>
