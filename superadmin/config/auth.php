<?php
/**
 * superadmin/config/auth.php
 * Guard middleware: pastikan user adalah superadmin yang terautentikasi.
 */
require_once __DIR__ . '/../../config/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['superadmin_id']) || empty($_SESSION['superadmin_username'])) {
    header('Location: ' . login_url(['school' => 'superadmin', 'error' => 'superadmin']));
    exit;
}
