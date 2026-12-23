<?php
/**
 * config/auth_cookie.php — Helper Persistent Login (Remember Me) Cookie
 * 
 * Mengelola pembuatan, validasi, dan pembersihan cookie login jangka panjang (30 hari)
 * secara aman dengan enkripsi hashing SHA-256 dan token selector-validator.
 */

require_once __DIR__ . '/tenant.php';

const REMEMBER_COOKIE_NAME = 'eduvay_remember';
const REMEMBER_COOKIE_DAYS = 30;

/**
 * Mendapatkan koneksi PDO ke superadmin.db dan memastikan tabel remember_tokens tersedia.
 */
function get_auth_pdo(): ?PDO
{
    static $sadb = null;
    if ($sadb !== null) {
        return $sadb;
    }

    $db_path = defined('SUPERADMIN_DB_PATH') ? SUPERADMIN_DB_PATH : __DIR__ . '/../saas_data/superadmin.db';
    
    // Pastikan direktori saas_data ada
    $dir = dirname($db_path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    try {
        $sadb = new PDO('sqlite:' . $db_path);
        $sadb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $sadb->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $sadb->exec('PRAGMA busy_timeout = 5000');
        try {
            $sadb->exec('PRAGMA journal_mode = WAL');
        } catch (Exception $e) {}

        // Buat tabel remember_tokens jika belum ada
        $sadb->exec("CREATE TABLE IF NOT EXISTS remember_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            selector TEXT UNIQUE NOT NULL,
            token_hash TEXT NOT NULL,
            user_type TEXT NOT NULL,
            school_code TEXT,
            user_id INTEGER NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        // Index untuk performa query cepat
        $sadb->exec("CREATE INDEX IF NOT EXISTS idx_remember_selector ON remember_tokens(selector)");
        $sadb->exec("CREATE INDEX IF NOT EXISTS idx_remember_expires ON remember_tokens(expires_at)");

        return $sadb;
    } catch (Exception $e) {
        error_log("[AuthCookie] Failed to connect DB: " . $e->getMessage());
        return null;
    }
}

/**
 * Buat persistent cookie 'Remember Me' untuk user.
 *
 * @param int|string $userId
 * @param string $userType   'superadmin' | 'tenant'
 * @param string|null $schoolCode
 * @param int $days
 * @return bool
 */
function create_remember_cookie($userId, string $userType = 'tenant', ?string $schoolCode = null, int $days = REMEMBER_COOKIE_DAYS): bool
{
    $db = get_auth_pdo();
    if (!$db) return false;

    try {
        // Hapus token expired lama untuk efisiensi
        $db->exec("DELETE FROM remember_tokens WHERE expires_at < datetime('now')");

        // Generate kriptografis random token
        $selector  = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $validator);

        $expiresTimestamp = time() + ($days * 86400);
        $expiresAtStr     = gmdate('Y-m-d H:i:s', $expiresTimestamp);

        $stmt = $db->prepare("INSERT INTO remember_tokens (selector, token_hash, user_type, school_code, user_id, expires_at) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $selector,
            $tokenHash,
            $userType,
            $schoolCode ?: null,
            (int)$userId,
            $expiresAtStr
        ]);

        // Simpan cookie di browser jika headers belum terkirim
        $cookieValue = $selector . ':' . $validator;
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)
            || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        if (!headers_sent()) {
            setcookie(REMEMBER_COOKIE_NAME, $cookieValue, [
                'expires'  => $expiresTimestamp,
                'path'     => '/',
                'domain'   => '',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        }
        $_COOKIE[REMEMBER_COOKIE_NAME] = $cookieValue;
        return true;

    } catch (Exception $e) {
        error_log("[AuthCookie] Create token error: " . $e->getMessage());
        return false;
    }
}

/**
 * Putar validator token & perpanjang masa aktif cookie (sliding expiration 30 hari)
 * setiap kali sesi dipulihkan dari Remember Me agar pengguna aktif harian tetap login dengan aman.
 */
function rotate_remember_cookie(PDO $db, int $tokenId, string $selector, int $days = REMEMBER_COOKIE_DAYS): void
{
    try {
        $newValidator   = bin2hex(random_bytes(32));
        $newTokenHash   = hash('sha256', $newValidator);
        $newExpiresTs   = time() + ($days * 86400);
        $newExpiresStr  = gmdate('Y-m-d H:i:s', $newExpiresTs);

        $stmt = $db->prepare("UPDATE remember_tokens SET token_hash = ?, expires_at = ? WHERE id = ?");
        $stmt->execute([$newTokenHash, $newExpiresStr, $tokenId]);

        $cookieValue = $selector . ':' . $newValidator;
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)
            || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        if (!headers_sent()) {
            setcookie(REMEMBER_COOKIE_NAME, $cookieValue, [
                'expires'  => $newExpiresTs,
                'path'     => '/',
                'domain'   => '',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        }
        $_COOKIE[REMEMBER_COOKIE_NAME] = $cookieValue;
    } catch (Exception $e) {
        error_log("[AuthCookie] Rotate token error: " . $e->getMessage());
    }
}

/**
 * Periksa dan pulihkan sesi pengguna dari cookie jika sesi PHP belum ada.
 *
 * @return bool True jika sesi berhasil diverifikasi/dipulihkan, False jika tidak.
 */
function check_remember_login(): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // Jika sudah ada sesi aktif (user_id atau superadmin_id), tidak perlu cek cookie
    if (!empty($_SESSION['user_id']) || !empty($_SESSION['superadmin_id'])) {
        return true;
    }

    // Cek keberadaan cookie
    if (empty($_COOKIE[REMEMBER_COOKIE_NAME])) {
        return false;
    }

    $rawCookie = $_COOKIE[REMEMBER_COOKIE_NAME];
    $parts = explode(':', $rawCookie, 2);
    if (count($parts) !== 2) {
        clear_remember_cookie();
        return false;
    }

    list($selector, $validator) = $parts;
    if (!$selector || !$validator) {
        clear_remember_cookie();
        return false;
    }

    $db = get_auth_pdo();
    if (!$db) return false;

    try {
        $stmt = $db->prepare("SELECT * FROM remember_tokens WHERE selector = ? AND expires_at > datetime('now') LIMIT 1");
        $stmt->execute([$selector]);
        $tokenRecord = $stmt->fetch();

        if (!$tokenRecord) {
            clear_remember_cookie();
            return false;
        }

        // Verifikasi validator hash (timing attack safe)
        $expectedHash = hash('sha256', $validator);
        if (!hash_equals($tokenRecord['token_hash'], $expectedHash)) {
            clear_remember_cookie();
            return false;
        }

        // Token valid! Pulihkan sesi sesuai user_type
        if ($tokenRecord['user_type'] === 'superadmin') {
            $saStmt = $db->prepare("SELECT * FROM superadmins WHERE id = ? LIMIT 1");
            $saStmt->execute([$tokenRecord['user_id']]);
            $sa = $saStmt->fetch();

            if ($sa) {
                session_regenerate_id(true);
                $_SESSION['superadmin_id']       = $sa['id'];
                $_SESSION['superadmin_username']  = $sa['username'];
                $_SESSION['superadmin_name']      = $sa['full_name'] ?? $sa['username'];
                rotate_remember_cookie($db, (int)$tokenRecord['id'], $selector);
                return true;
            }
        } elseif ($tokenRecord['user_type'] === 'tenant') {
            $schoolCode = $tokenRecord['school_code'] ?: 'default';
            if ($schoolCode !== 'default' && function_exists('validate_school_access') && !validate_school_access($schoolCode)) {
                clear_remember_cookie();
                return false;
            }
            $db_path = get_school_db_path($schoolCode, 'laporan');

            if (file_exists($db_path)) {
                $udb = new PDO('sqlite:' . $db_path);
                $udb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $udb->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

                $uStmt = $udb->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
                $uStmt->execute([$tokenRecord['user_id']]);
                $user = $uStmt->fetch();

                if ($user) {
                    session_regenerate_id(true);
                    $_SESSION['user_id']        = $user['id'];
                    $_SESSION['role']           = $user['role'];
                    $_SESSION['full_name']      = $user['full_name'];
                    $_SESSION['photo']          = $user['profile_photo'] ?? '';
                    $_SESSION['assigned_class'] = $user['assigned_class'] ?? '';
                    $_SESSION['school_id']      = $schoolCode;
                    rotate_remember_cookie($db, (int)$tokenRecord['id'], $selector);
                    return true;
                }
            }
        }

        // Jika user tidak ditemukan lagi di DB, bersihkan token & cookie
        clear_remember_cookie();
        return false;
    } catch (Exception $e) {
        error_log("[AuthCookie] Verification error: " . $e->getMessage());
        return false;
    }
}

/**
 * Hapus cookie remember me dari browser dan hapus token dari database.
 */
function clear_remember_cookie(): void
{
    if (!empty($_COOKIE[REMEMBER_COOKIE_NAME])) {
        $rawCookie = $_COOKIE[REMEMBER_COOKIE_NAME];
        $parts = explode(':', $rawCookie, 2);
        $selector = $parts[0] ?? '';

        if ($selector) {
            $db = get_auth_pdo();
            if ($db) {
                try {
                    $stmt = $db->prepare("DELETE FROM remember_tokens WHERE selector = ?");
                    $stmt->execute([$selector]);
                } catch (Exception $e) {}
            }
        }
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
    if (!headers_sent()) {
        setcookie(REMEMBER_COOKIE_NAME, '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    }

    unset($_COOKIE[REMEMBER_COOKIE_NAME]);
}

