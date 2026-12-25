<?php
/**
 * config/app.php — Konfigurasi Aplikasi Pusat
 * 
 * File ini mendeteksi BASE_URL secara otomatis tanpa hardcode nama folder.
 * Sehingga aplikasi bisa dipindah ke folder apa pun tanpa perubahan kode.
 * 
 * Cara pakai di file PHP manapun:
 *   require_once __DIR__ . '/app.php';          // jika di root/config/
 *   require_once __DIR__ . '/../config/app.php'; // jika 1 level dalam
 *   require_once __DIR__ . '/../../config/app.php'; // jika 2 level dalam
 * 
 * Lalu gunakan:
 *   BASE_URL   → URL absolut tanpa trailing slash, misal: /warukulon
 *   BASE_PATH  → Path filesystem ke root app, tanpa trailing slash
 *   login_url()       → URL ke halaman login terpadu
 *   app_url($path)    → URL ke file di dalam app
 */

if (!defined('BASE_PATH')) {
    date_default_timezone_set('Asia/Jakarta');
    // ── Filesystem path ──────────────────────────────────────────────────────
    // __DIR__ di sini = warukulon/config/
    // Naik 1 level = warukulon/
    define('BASE_PATH', realpath(__DIR__ . '/..'));

    // ── Web URL base ─────────────────────────────────────────────────────────
    // Deteksi otomatis: ambil path relatif folder app terhadap DOCUMENT_ROOT
    // Contoh:
    //   DOCUMENT_ROOT = C:/xampp/htdocs
    //   BASE_PATH     = C:/xampp/htdocs/warukulon
    //   → BASE_URL    = /warukulon
    //
    // Jika dipindah ke C:/xampp/htdocs/edu → BASE_URL = /edu  (otomatis!)
    // Jika langsung di htdocs root         → BASE_URL = ''    (otomatis!)
    $docRoot  = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $appPath  = BASE_PATH;
    $relative = '';

    if ($docRoot && str_starts_with($appPath, $docRoot)) {
        $relative = substr($appPath, strlen($docRoot));
        $relative = str_replace('\\', '/', $relative);   // Windows path fix
        $relative = rtrim($relative, '/');
    } else {
        // Fallback: Deteksi otomatis dari SCRIPT_NAME jika DOCUMENT_ROOT menggunakan symlink/alias
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        if (preg_match('#^(.*?)/(?:laporan_harian|linum|superadmin|config)#i', $scriptName, $matches)) {
            $relative = rtrim($matches[1], '/');
        }
    }

    define('BASE_URL', $relative);

    // ── Helper functions ──────────────────────────────────────────────────────

    /**
     * Kembalikan URL absolut ke halaman login terpadu.
     * @param array $params Query string tambahan, e.g. ['school'=>'school_001']
     */
    function login_url(array $params = []): string
    {
        $baseUrl = defined('BASE_URL') ? BASE_URL : '';
        $url = ($baseUrl !== '' ? $baseUrl : '') . '/login.php';
        if ($params) {
            $url .= '?' . http_build_query($params);
        }
        return $url;
    }

    /**
     * Kembalikan URL absolut ke file di dalam aplikasi.
     * @param string $path Path relatif dari root app, e.g. 'laporan_harian/logout.php'
     */
    function app_url(string $path = ''): string
    {
        return BASE_URL . '/' . ltrim($path, '/');
    }

    /**
     * Redirect ke URL dan stop eksekusi.
     */
    function redirect(string $url): void
    {
        header('Location: ' . $url);
        exit;
    }

    /**
     * Redirect ke login dengan optional pesan dan stop eksekusi.
     */
    function redirect_login(string $msg = '', array $extra = []): void
    {
        $params = $extra;
        if ($msg) $params['error'] = $msg;
        redirect(login_url($params));
    }

    /**
     * Ambil atau buat CSRF token untuk session saat ini.
     */
    function csrf_token(): string
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Render hidden input field CSRF untuk form HTML.
     */
    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
    }

    /**
     * Verifikasi CSRF token dari POST atau header X-CSRF-Token.
     */
    function verify_csrf_token(?string $token = null): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        if ($sessionToken === '') {
            return false;
        }
        $submitted = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        return is_string($submitted) && $submitted !== '' && hash_equals($sessionToken, $submitted);
    }

    /**
     * Hentikan eksekusi dengan HTTP 403 jika CSRF token tidak valid.
     */
    function require_csrf_token(bool $json = false): void
    {
        if (!verify_csrf_token()) {
            http_response_code(403);
            if ($json) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'status' => 'error', 'message' => 'Token keamanan (CSRF) tidak valid. Silakan muat ulang halaman.']);
            } else {
                echo 'Token keamanan (CSRF) tidak valid. Silakan muat ulang halaman.';
            }
            exit;
        }
    }

    /**
     * Validasi file gambar yang diunggah (ekstensi, ukuran, MIME, dan getimagesize).
     */
    function validate_uploaded_image(array $file, int $maxBytes = 2097152, array $allowedExts = ['jpg', 'jpeg', 'png', 'webp']): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'ext' => '', 'error' => 'Upload file gagal.'];
        }
        if (($file['size'] ?? 0) > $maxBytes) {
            return ['ok' => false, 'ext' => '', 'error' => 'Ukuran gambar melebihi batas maksimal.'];
        }
        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            return ['ok' => false, 'ext' => '', 'error' => 'Format gambar tidak diizinkan (hanya JPG, PNG, WEBP).'];
        }
        $tmp = $file['tmp_name'] ?? '';
        if (!$tmp || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'ext' => '', 'error' => 'File upload tidak valid.'];
        }
        $imgInfo = @getimagesize($tmp);
        if ($imgInfo === false) {
            return ['ok' => false, 'ext' => '', 'error' => 'File bukan gambar yang valid.'];
        }
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? finfo_file($finfo, $tmp) : '';
            if ($finfo) finfo_close($finfo);
            $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
            if ($mime && !in_array($mime, $allowedMimes, true)) {
                return ['ok' => false, 'ext' => '', 'error' => 'Tipe MIME gambar tidak valid.'];
            }
        }
        return ['ok' => true, 'ext' => $ext, 'error' => ''];
    }

    /**
     * Kompres dan ubah ukuran gambar di sisi server menggunakan PHP GD.
     * - Jika $preserveTransparency = true dan format PNG/WEBP, transparansi & format asli dipertahankan.
     * - Selain itu, disimpan sebagai JPEG dengan kualitas $jpegQuality (default 70).
     */
    function compress_and_save_image(
        string $sourcePath,
        string $destPath,
        int $maxWidth = 600,
        int $maxHeight = 600,
        int $jpegQuality = 70,
        bool $preserveTransparency = false
    ): bool {
        if (!is_file($sourcePath) || !extension_loaded('gd')) {
            return false;
        }

        $info = @getimagesize($sourcePath);
        if ($info === false) {
            return false;
        }

        [$origW, $origH, $type] = $info;
        if ($origW <= 0 || $origH <= 0) {
            return false;
        }

        $src = null;
        switch ($type) {
            case IMAGETYPE_JPEG:
                $src = function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($sourcePath) : null;
                break;
            case IMAGETYPE_PNG:
                $src = function_exists('imagecreatefrompng') ? @imagecreatefrompng($sourcePath) : null;
                break;
            case IMAGETYPE_WEBP:
                $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : null;
                break;
            case IMAGETYPE_GIF:
                $src = function_exists('imagecreatefromgif') ? @imagecreatefromgif($sourcePath) : null;
                break;
            default:
                return false;
        }

        if (!$src) {
            return false;
        }

        // Koreksi orientasi EXIF untuk foto kamera JPEG
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data') && function_exists('imagerotate')) {
            $exif = @exif_read_data($sourcePath);
            if (!empty($exif['Orientation'])) {
                $rotated = null;
                switch ((int)$exif['Orientation']) {
                    case 3:
                        $rotated = @imagerotate($src, 180, 0);
                        break;
                    case 6:
                        $rotated = @imagerotate($src, -90, 0);
                        break;
                    case 8:
                        $rotated = @imagerotate($src, 90, 0);
                        break;
                }
                if ($rotated) {
                    imagedestroy($src);
                    $src = $rotated;
                    $origW = imagesx($src);
                    $origH = imagesy($src);
                }
            }
        }

        // Hitung ukuran proporsional (hanya memperkecil, tidak memperbesar)
        $scale = min(1.0, $maxWidth / $origW, $maxHeight / $origH);
        $newW = max(1, (int)round($origW * $scale));
        $newH = max(1, (int)round($origH * $scale));

        $dst = imagecreatetruecolor($newW, $newH);
        if (!$dst) {
            imagedestroy($src);
            return false;
        }

        $keepAlpha = $preserveTransparency && in_array($type, [IMAGETYPE_PNG, IMAGETYPE_WEBP], true);
        if ($keepAlpha) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
        } else {
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefilledrectangle($dst, 0, 0, $newW, $newH, $white);
        }

        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

        $saved = false;
        if ($keepAlpha && $type === IMAGETYPE_PNG) {
            $saved = @imagepng($dst, $destPath, 6);
        } elseif ($keepAlpha && $type === IMAGETYPE_WEBP && function_exists('imagewebp')) {
            $saved = @imagewebp($dst, $destPath, max(0, min(100, $jpegQuality)));
        } else {
            $saved = @imagejpeg($dst, $destPath, max(10, min(95, $jpegQuality)));
        }

        imagedestroy($src);
        imagedestroy($dst);
        return $saved;
    }

    /**
     * Validasi dokumen yang diunggah (ekstensi whitelist & MIME check, blokir skrip berbahaya).
     */
    function validate_uploaded_document(array $file, int $maxBytes = 5242880, array $allowedExts = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'webp']): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'ext' => '', 'error' => 'Upload file gagal.'];
        }
        if (($file['size'] ?? 0) > $maxBytes) {
            return ['ok' => false, 'ext' => '', 'error' => 'Ukuran file melebihi batas maksimal.'];
        }
        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            return ['ok' => false, 'ext' => '', 'error' => 'Ekstensi file tidak diizinkan.'];
        }
        $tmp = $file['tmp_name'] ?? '';
        if (!$tmp || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'ext' => '', 'error' => 'File upload tidak valid.'];
        }
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? finfo_file($finfo, $tmp) : '';
            if ($finfo) finfo_close($finfo);
            $blockedMimes = ['text/x-php', 'application/x-httpd-php', 'application/x-php', 'text/html', 'application/javascript', 'image/svg+xml'];
            if ($mime && in_array($mime, $blockedMimes, true)) {
                return ['ok' => false, 'ext' => '', 'error' => 'Tipe file tidak diizinkan demi keamanan.'];
            }
            if ($ext === 'pdf' && $mime && $mime !== 'application/pdf') {
                return ['ok' => false, 'ext' => '', 'error' => 'File harus berupa PDF yang valid.'];
            }
        }
        return ['ok' => true, 'ext' => $ext, 'error' => ''];
    }

    /**
     * Hitung jarak Haversine dalam meter antara dua koordinat.
     */
    function haversine_meters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLng / 2) * sin($dLng / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c;
    }

    // ── Auto-login via Persistent Cookie (Remember Me) ───────────────────────
    require_once __DIR__ . '/auth_cookie.php';
    if (session_status() === PHP_SESSION_NONE) {
        if (!headers_sent()) {
            ini_set('session.use_strict_mode', '1');
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? 80) == 443)
                || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        session_start();
    }
    check_remember_login();
}

