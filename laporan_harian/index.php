<?php
/**
 * laporan_harian/index.php — DEPRECATED
 * Halaman login laporan_harian lama, digantikan oleh login.php terpadu di root.
 */
require_once __DIR__ . '/../config/app.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Jika sudah login sebagai user sekolah, arahkan ke dashboard
if (!empty($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? '';
    if ($role === 'admin') {
        header('Location: admin/dashboard_admin.php');
    } else {
        header('Location: guru/dashboard_guru.php');
    }
    exit;
}

// Ambil school param jika ada (untuk backward compat dengan link lama)
$school = trim($_GET['school'] ?? '');
$redirect = login_url();
if ($school) {
    $redirect .= '?school=' . urlencode($school);
}

header('Location: ' . $redirect);
exit;

