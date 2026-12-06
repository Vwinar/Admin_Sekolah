<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

ensureSession();

$role = $_SESSION['role'] ?? 'siswa';
if ($role === 'admin' || $role === 'guru') {
    header("Location: admin/dashboard.php");
} else {
    header("Location: siswa/dashboard.php");
}
exit;
