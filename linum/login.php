<?php
/**
 * linum/login.php — DEPRECATED
 * Digantikan oleh login.php terpadu di root.
 * File ini dipertahankan untuk backward compatibility.
 */
session_start();

// Jika sudah login, arahkan langsung ke dashboard
if (!empty($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? '';
    if ($role === 'admin') {
        header('Location: ../laporan_harian/admin/dashboard_admin.php');
    } elseif ($role === 'siswa') {
        header('Location: siswa/dashboard.php');
    } else {
        header('Location: ../laporan_harian/guru/dashboard_guru.php');
    }
    exit;
}

// Arahkan ke halaman login terpadu
header('Location: ../login.php');
exit;