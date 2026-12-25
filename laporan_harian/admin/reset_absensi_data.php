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
$errors = [];

try {
    // 1. Kumpulkan & hapus hanya file foto yang tercatat di database tenant aktif (aman lintas tenant)
    $stmtAtt = $db->query("SELECT foto_masuk, foto_pulang FROM attendance WHERE foto_masuk IS NOT NULL OR foto_pulang IS NOT NULL");
    foreach ($stmtAtt ? $stmtAtt->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
        if (!empty($row['foto_masuk'])) {
            _deletePhotoFile($row['foto_masuk'], $baseDir, $errors);
        }
        if (!empty($row['foto_pulang'])) {
            _deletePhotoFile($row['foto_pulang'], $baseDir, $errors);
        }
    }

    $stmtIzin = $db->query("SELECT foto FROM izin WHERE foto IS NOT NULL");
    foreach ($stmtIzin ? $stmtIzin->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
        if (!empty($row['foto'])) {
            _deletePhotoFile($row['foto'], $baseDir, $errors);
        }
    }

    // 2. Hapus data tabel Attendance & Izin tenant aktif
    $db->exec("DELETE FROM attendance");
    $db->exec("DELETE FROM izin");

    $_SESSION['flash_message'] = "All attendance data and photos have been reset.";

} catch (PDOException $e) {
    $_SESSION['flash_error'] = "Failed to reset data: " . $e->getMessage();
}

header('Location: admin_absensi.php');
exit();
?>
