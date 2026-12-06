<?php
/**
 * superadmin/index.php
 * Entry point portal superadmin — otomatis memeriksa sesi / cookie Remember Me,
 * lalu mengarahkan ke dashboard atau halaman login terpadu mode superadmin.
 */
require_once __DIR__ . '/../config/app.php';

// Jika sudah login sebagai superadmin, langsung ke dashboard
if (!empty($_SESSION['superadmin_id']) && !empty($_SESSION['superadmin_username'])) {
    redirect('dashboard.php');
}

// Arahkan ke halaman login terpadu dalam mode superadmin
redirect(login_url(['school' => 'superadmin']));
