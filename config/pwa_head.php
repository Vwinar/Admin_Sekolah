<?php
/**
 * config/pwa_head.php — Shared PWA & iOS Standalone Home Screen Meta Tags
 *
 * Aman di-include di dalam <head> pada halaman mana pun (dengan atau tanpa config/app.php).
 * Menjaga path manifest.json & ikon tetap valid baik di root domain (VPS) maupun subfolder (XAMPP).
 */
$__pwa_base_url = '';
if (defined('BASE_URL')) {
    $__pwa_base_url = rtrim((string) BASE_URL, '/');
} else {
    $__pwa_doc_root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $__pwa_app_root = realpath(__DIR__ . '/..');
    if ($__pwa_doc_root && $__pwa_app_root && str_starts_with($__pwa_app_root, $__pwa_doc_root)) {
        $__pwa_rel = substr($__pwa_app_root, strlen($__pwa_doc_root));
        $__pwa_base_url = rtrim(str_replace('\\', '/', $__pwa_rel), '/');
    } else {
        $__pwa_script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        if (preg_match('#^(.*?)/(?:laporan_harian|linum|superadmin|Journal|config)#i', $__pwa_script, $__pwa_m)) {
            $__pwa_base_url = rtrim($__pwa_m[1], '/');
        }
    }
}
$__pwa_manifest_url = htmlspecialchars($__pwa_base_url . '/manifest.json', ENT_QUOTES, 'UTF-8');
$__pwa_touch_icon   = htmlspecialchars($__pwa_base_url . '/assets/images/apple-touch-icon.png', ENT_QUOTES, 'UTF-8');
?>
    <meta name="theme-color" content="#1b6c80" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-status-bar-style" content="default" />
    <meta name="apple-mobile-web-app-title" content="Eduvay" />
    <link rel="manifest" href="<?= $__pwa_manifest_url ?>" />
    <link rel="apple-touch-icon" sizes="180x180" href="<?= $__pwa_touch_icon ?>" />
