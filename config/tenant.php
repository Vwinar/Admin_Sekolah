<?php
/**
 * Tenant Helper — config/tenant.php
 * Fungsi-fungsi resolusi multi-tenant untuk aplikasi Eduvay SaaS
 */

// Definisikan konstanta tenant SEBELUM memuat app.php karena app.php memanggil
// check_remember_login() -> validate_school_access() yang membaca konstanta ini.
if (!defined('SAAS_DATA_DIR')) {
    define('SAAS_DATA_DIR', __DIR__ . '/../saas_data/');
}
if (!defined('SUPERADMIN_DB_PATH')) {
    define('SUPERADMIN_DB_PATH', SAAS_DATA_DIR . 'superadmin.db');
}
if (!defined('SCHOOL_ID_PATTERN')) {
    define('SCHOOL_ID_PATTERN', '/^school_\d{3,6}$/');
}

// Load konfigurasi pusat (BASE_URL, helper functions)
require_once __DIR__ . '/app.php';


/**
 * Ambil school_id dari session yang sedang aktif.
 */
function get_current_school_id(): ?string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    return $_SESSION['school_id'] ?? null;
}

/**
 * Kembalikan path absolut file database untuk sekolah tertentu.
 * @param string $school_id  e.g. 'school_001' atau 'default'
 * @param string $db_type    'laporan' | 'journal' | 'linum'
 */
function get_school_db_path(string $school_id, string $db_type): string
{
    // Fallback ke path lama (instalasi single-tenant)
    if (!$school_id || $school_id === 'default') {
        switch ($db_type) {
            case 'laporan':  return defined('DEFAULT_LAPORAN_DB_PATH') ? DEFAULT_LAPORAN_DB_PATH : (__DIR__ . '/../laporan_harian/database/laporan.db');
            case 'journal':  return __DIR__ . '/../Journal/journal.db';
            case 'linum':    return __DIR__ . '/../linum/database.sqlite';
            default:         throw new InvalidArgumentException("Invalid db_type: $db_type");
        }
    }

    // Validasi format school_id (anti path traversal)
    if (!preg_match(SCHOOL_ID_PATTERN, $school_id)) {
        error_log("[Tenant] Invalid school_id: $school_id");
        throw new InvalidArgumentException("Invalid school_id format.");
    }

    $base = SAAS_DATA_DIR . $school_id . '/';
    switch ($db_type) {
        case 'laporan':  return $base . 'laporan.db';
        case 'journal':  return $base . 'journal.db';
        case 'linum':    return $base . 'linum.sqlite';
        default:         throw new InvalidArgumentException("Invalid db_type: $db_type");
    }
}

/**
 * Validasi apakah school_id terdaftar dan aktif di superadmin.db
 */
function validate_school_access(string $school_id): bool
{
    if (!file_exists(SUPERADMIN_DB_PATH)) return false;
    try {
        $sdb = new PDO('sqlite:' . SUPERADMIN_DB_PATH);
        $stmt = $sdb->prepare("SELECT status FROM schools WHERE school_code = ?");
        $stmt->execute([$school_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row && $row['status'] === 'active';
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Ambil informasi sekolah dari superadmin.db
 */
function get_school_info(string $school_id): array
{
    if (!file_exists(SUPERADMIN_DB_PATH)) return [];
    try {
        $sdb = new PDO('sqlite:' . SUPERADMIN_DB_PATH);
        $stmt = $sdb->prepare("SELECT * FROM schools WHERE school_code = ?");
        $stmt->execute([$school_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Selesaikan nama sekolah aktif untuk tenant saat ini.
 * Memprioritaskan settings.school_name jika sudah dikustomisasi (bukan placeholder default),
 * lalu fallback ke schools.school_name di superadmin.db.
 */
function resolve_tenant_school_name(?PDO $db = null, ?array $settings = null, string $fallback = 'Sekolah'): string
{
    if ($settings === null && $db !== null) {
        try {
            $stmt = $db->query("SELECT school_name FROM settings LIMIT 1");
            $settings = $stmt ? ($stmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];
        } catch (Exception $e) {
            $settings = [];
        }
    }

    $candidate = trim((string)($settings['school_name'] ?? ''));
    $placeholders = ['', 'Sekolah Baru', 'SD NEGERI CONTOH', 'SEKOLAH CONTOH', 'Nama Sekolah Tidak Ditemukan'];

    if ($candidate !== '' && !in_array($candidate, $placeholders, true)) {
        return $candidate;
    }

    $schoolId = get_current_school_id();
    if ($schoolId && $schoolId !== 'default') {
        $info = get_school_info($schoolId);
        $registeredName = trim((string)($info['school_name'] ?? ''));
        if ($registeredName !== '') {
            return $registeredName;
        }
    }

    return $candidate !== '' ? $candidate : $fallback;
}

/**
 * Provision database baru untuk sekolah yang baru didaftarkan.
 * Menyalin schema dari template dan menginisialisasi user admin pertama.
 *
 * @param string $school_code   e.g. 'school_001'
 * @param string $admin_username
 * @param string $admin_password (plain text, akan di-hash)
 * @param string $admin_fullname
 * @return bool
 */
function provision_school_database(
    string $school_code,
    string $admin_username,
    string $admin_password,
    string $admin_fullname,
    string $school_name = 'Sekolah Baru'
): bool {
    if (!preg_match(SCHOOL_ID_PATTERN, $school_code)) {
        error_log("[Tenant] Invalid school_code for provisioning: $school_code");
        return false;
    }

    $school_dir = SAAS_DATA_DIR . $school_code . '/';

    // Buat folder sekolah
    if (!is_dir($school_dir)) {
        if (!mkdir($school_dir, 0755, true)) {
            error_log("[Tenant] Gagal membuat folder: $school_dir");
            return false;
        }
    }

    // Tambahkan .htaccess proteksi di folder sekolah (Apache 2.4 + 2.2 fallback)
    file_put_contents($school_dir . '.htaccess',
        "<FilesMatch \"\\.(sqlite|db|sqlite3)$\">\n    <IfModule mod_authz_core.c>\n        Require all denied\n    </IfModule>\n    <IfModule !mod_authz_core.c>\n        Order Allow,Deny\n        Deny from all\n    </IfModule>\n</FilesMatch>\n"
    );

    // Inisialisasi laporan.db
    if (!init_laporan_db($school_dir . 'laporan.db', $admin_username, $admin_password, $admin_fullname, $school_name)) {
        return false;
    }

    // Inisialisasi journal.db
    if (!init_journal_db($school_dir . 'journal.db')) {
        return false;
    }

    // Inisialisasi linum.sqlite
    if (!init_linum_db($school_dir . 'linum.sqlite')) {
        return false;
    }

    return true;
}

/**
 * Inisialisasi database laporan.db untuk tenant baru
 */
function init_laporan_db(string $path, string $admin_user, string $admin_pass, string $admin_name, string $school_name = 'Sekolah Baru'): bool
{
    try {
        $db = new PDO('sqlite:' . $path);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Buat tabel utama
        $db->exec("CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password TEXT NOT NULL,
            role TEXT NOT NULL,
            full_name TEXT NOT NULL,
            subject TEXT,
            assigned_class TEXT,
            profile_photo TEXT,
            face_descriptor TEXT,
            face_photo TEXT,
            pending_face_descriptor TEXT,
            pending_face_photo TEXT,
            auto_absen INTEGER DEFAULT 0,
            auto_jam_masuk TEXT DEFAULT NULL,
            auto_jam_pulang TEXT DEFAULT NULL
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS subjects (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT UNIQUE NOT NULL
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS classes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT UNIQUE NOT NULL
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS reports (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            report_date DATE NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            subject TEXT, class_name TEXT,
            material_taught TEXT, attendance TEXT,
            achievement TEXT, obstacles TEXT, solution TEXT,
            plan_material TEXT, plan_media TEXT, plan_method TEXT, plan_goal TEXT,
            reflection TEXT, improvement_notes TEXT, school_suggestions TEXT,
            module_file TEXT, evaluation_file TEXT,
            status TEXT DEFAULT 'pending', admin_comment TEXT,
            FOREIGN KEY(user_id) REFERENCES users(id)
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS students (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL, class_name TEXT NOT NULL
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS attendance (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL, date TEXT NOT NULL,
            jam_masuk TEXT, jam_pulang TEXT, status TEXT,
            durasi TEXT, lokasi_lat REAL, lokasi_lng REAL,
            jarak REAL, keterangan TEXT, foto_masuk TEXT, foto_pulang TEXT,
            FOREIGN KEY(user_id) REFERENCES users(id)
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS izin (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL, date TEXT NOT NULL,
            jenis_izin TEXT NOT NULL, keterangan TEXT, foto TEXT,
            status TEXT DEFAULT 'pending',
            lokasi_lat REAL, lokasi_lng REAL, jarak REAL,
            FOREIGN KEY(user_id) REFERENCES users(id)
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS settings (
            id INTEGER PRIMARY KEY,
            latitude REAL, longitude REAL, radius REAL,
            waktu_masuk TEXT, waktu_pulang TEXT,
            waktu_pulang_otomatis TEXT,
            school_logo TEXT, school_name TEXT
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS school_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            type TEXT NOT NULL, date DATE NOT NULL,
            subject TEXT, details TEXT, notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS school_documents (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            type TEXT NOT NULL, title TEXT NOT NULL,
            file_path TEXT, description TEXT,
            uploaded_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        // Insert default settings
        $stmtSettings = $db->prepare("INSERT OR IGNORE INTO settings (id, latitude, longitude, radius, waktu_masuk, waktu_pulang, school_name)
                   VALUES (1, -6.200000, 106.816666, 100, '07:00:00', '14:00:00', ?)");
        $stmtSettings->execute([trim($school_name) !== '' ? trim($school_name) : 'Sekolah Baru']);

        // Insert admin user
        $hashed = password_hash($admin_pass, PASSWORD_DEFAULT);
        $stmt = $db->prepare("INSERT OR IGNORE INTO users (username, password, role, full_name) VALUES (?, ?, 'admin', ?)");
        $stmt->execute([$admin_user, $hashed, $admin_name]);

        return true;
    } catch (Exception $e) {
        error_log("[Tenant] init_laporan_db error: " . $e->getMessage());
        return false;
    }
}

/**
 * Inisialisasi database journal.db untuk tenant baru
 */
function init_journal_db(string $path): bool
{
    try {
        $db = new PDO('sqlite:' . $path);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $db->exec("CREATE TABLE IF NOT EXISTS journal_entries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            entry_date DATE NOT NULL,
            hour INTEGER NOT NULL CHECK(hour >= 1 AND hour <= 7),
            subject TEXT NOT NULL,
            capaian_pembelajaran TEXT, pokok_materi TEXT,
            pencapaian TEXT, permasalahan TEXT, solusi TEXT,
            catatan_pembelajaran TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            jumlah_jp INTEGER DEFAULT 0
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS templates (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER, subject TEXT NOT NULL,
            type TEXT NOT NULL, content TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS subjects (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            color_class TEXT DEFAULT 'bg-gray-100 text-gray-800',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS schedules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            day INTEGER NOT NULL CHECK(day >= 1 AND day <= 6),
            hour INTEGER NOT NULL CHECK(hour >= 1 AND hour <= 7),
            jumlah_jp INTEGER NOT NULL CHECK(jumlah_jp >= 1 AND jumlah_jp <= 4),
            subject TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        return true;
    } catch (Exception $e) {
        error_log("[Tenant] init_journal_db error: " . $e->getMessage());
        return false;
    }
}

/**
 * Inisialisasi database linum.sqlite untuk tenant baru
 */
function init_linum_db(string $path): bool
{
    try {
        $db = new PDO('sqlite:' . $path);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $db->exec("CREATE TABLE IF NOT EXISTS books (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL, author TEXT,
            category TEXT, description TEXT,
            cover_image TEXT, pdf_file TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS reading_records (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER, book_id INTEGER,
            summary TEXT, pages_read INTEGER DEFAULT 0,
            rating INTEGER DEFAULT 0,
            read_date DATE, created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS numerasi_records (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER, title TEXT NOT NULL,
            category TEXT, score INTEGER DEFAULT 0,
            details TEXT, record_date DATE,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        return true;
    } catch (Exception $e) {
        error_log("[Tenant] init_linum_db error: " . $e->getMessage());
        return false;
    }
}

/**
 * Normalisasi school_code: null atau string kosong dipetakan ke 'default'.
 */
function normalize_tenant_school_code(?string $school_code): string
{
    $sc = trim((string)$school_code);
    return $sc === '' ? 'default' : $sc;
}

/**
 * Pastikan tabel global_usernames tersedia di superadmin.db dan ter-sinkronisasi
 * dengan seluruh akun eksisting saat pertama kali digunakan.
 */
function ensure_global_usernames_registry(?PDO $sdb = null): ?PDO
{
    if (!defined('SUPERADMIN_DB_PATH')) {
        return null;
    }

    try {
        if ($sdb === null) {
            $dir = dirname(SUPERADMIN_DB_PATH);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $sdb = new PDO('sqlite:' . SUPERADMIN_DB_PATH);
            $sdb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $sdb->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        }

        $sdb->exec('PRAGMA busy_timeout = 5000');
        try {
            $sdb->exec('PRAGMA journal_mode = WAL');
        } catch (Exception $e) {}
        $sdb->exec("CREATE TABLE IF NOT EXISTS global_usernames (
            username TEXT PRIMARY KEY NOT NULL,
            school_code TEXT NOT NULL,
            user_id INTEGER NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        // Backfill otomatis jika registry masih kosong
        $count = (int)$sdb->query("SELECT COUNT(*) FROM global_usernames")->fetchColumn();
        if ($count === 0) {
            $sdb->exec('BEGIN IMMEDIATE');
            try {
                $countAgain = (int)$sdb->query("SELECT COUNT(*) FROM global_usernames")->fetchColumn();
                if ($countAgain === 0) {
                    $ins = $sdb->prepare("INSERT OR IGNORE INTO global_usernames (username, school_code, user_id) VALUES (?, ?, ?)");

                    // 1. Superadmins
                    try {
                        $saRows = $sdb->query("SELECT id, username FROM superadmins")->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($saRows as $r) {
                            $u = trim(strtolower((string)$r['username']));
                            if ($u !== '') {
                                $ins->execute([$u, 'superadmin', (int)$r['id']]);
                            }
                        }
                    } catch (Exception $e) {}

                    // 2. Semua tenant school_*
                    if (defined('SAAS_DATA_DIR') && is_dir(SAAS_DATA_DIR)) {
                        $dirs = glob(SAAS_DATA_DIR . 'school_*', GLOB_ONLYDIR) ?: [];
                        foreach ($dirs as $d) {
                            $sc = basename($d);
                            $dbp = $d . '/laporan.db';
                            if (!file_exists($dbp)) continue;
                            try {
                                $udb = new PDO('sqlite:' . $dbp);
                                $udb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                                $udb->exec('PRAGMA busy_timeout = 3000');
                                $rows = $udb->query("SELECT id, username FROM users")->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($rows as $r) {
                                    $u = trim(strtolower((string)$r['username']));
                                    if ($u !== '') {
                                        $ins->execute([$u, $sc, (int)$r['id']]);
                                    }
                                }
                            } catch (Exception $e) {
                                error_log("[Tenant] Backfill skip $sc: " . $e->getMessage());
                            }
                        }
                    }

                    // 3. Default / fallback DB
                    if (function_exists('get_school_db_path')) {
                        $defPath = get_school_db_path('default', 'laporan');
                        if (file_exists($defPath)) {
                            try {
                                $udb = new PDO('sqlite:' . $defPath);
                                $udb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                                $udb->exec('PRAGMA busy_timeout = 3000');
                                $rows = $udb->query("SELECT id, username FROM users")->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($rows as $r) {
                                    $u = trim(strtolower((string)$r['username']));
                                    if ($u !== '') {
                                        $ins->execute([$u, 'default', (int)$r['id']]);
                                    }
                                }
                            } catch (Exception $e) {
                                error_log("[Tenant] Backfill skip default: " . $e->getMessage());
                            }
                        }
                    }
                }
                $sdb->exec('COMMIT');
            } catch (Exception $e) {
                if ($sdb->inTransaction()) {
                    $sdb->exec('ROLLBACK');
                }
                throw $e;
            }
        }

        return $sdb;
    } catch (Exception $e) {
        error_log("[Tenant] ensure_global_usernames_registry error: " . $e->getMessage());
        return null;
    }
}

/**
 * Cek ketersediaan username secara global dengan detail sumber konflik & sifat fail-closed.
 *
 * @return array{exists: bool, scope: string, owner_school: ?string, message: string}
 */
function check_username_availability_globally(string $username, ?string $exclude_school = null, ?int $exclude_user_id = null): array
{
    $normUsername = trim(strtolower($username));
    if ($normUsername === '') {
        return ['exists' => false, 'scope' => 'none', 'owner_school' => null, 'message' => 'Username kosong.'];
    }

    $normExcludeSchool = normalize_tenant_school_code($exclude_school);

    // 0. Cek di registry terpusat global_usernames terlebih dahulu (O(1))
    $sdb = ensure_global_usernames_registry();
    if ($sdb !== null) {
        try {
            $stmtReg = $sdb->prepare("SELECT school_code, user_id FROM global_usernames WHERE username = ?");
            $stmtReg->execute([$normUsername]);
            $regRow = $stmtReg->fetch(PDO::FETCH_ASSOC);
            $stmtReg->closeCursor();
            $stmtReg = null;
            if ($regRow) {
                $isOwnUser = (
                    $exclude_user_id !== null &&
                    $regRow['school_code'] === $normExcludeSchool &&
                    (int)$regRow['user_id'] === $exclude_user_id
                );
                if (!$isOwnUser) {
                    $owner = $regRow['school_code'];
                    if ($owner === 'superadmin') {
                        return [
                            'exists' => true,
                            'scope' => 'superadmin',
                            'owner_school' => 'superadmin',
                            'message' => "Username '$username' sudah digunakan oleh superadmin!"
                        ];
                    }
                    if ($owner === $normExcludeSchool) {
                        return [
                            'exists' => true,
                            'scope' => 'same_school',
                            'owner_school' => $owner,
                            'message' => "Username '$username' sudah digunakan oleh pengguna lain di sekolah ini!"
                        ];
                    }
                    return [
                        'exists' => true,
                        'scope' => 'other_school',
                        'owner_school' => $owner,
                        'message' => "Username '$username' sudah digunakan oleh sekolah lain di sistem!"
                    ];
                }
            }
        } catch (Exception $e) {
            error_log("[Tenant] Error checking global_usernames registry: " . $e->getMessage());
            return [
                'exists' => true,
                'scope' => 'error',
                'owner_school' => null,
                'message' => 'Sistem sedang memverifikasi database pusat. Silakan coba lagi.'
            ];
        }
    }

    // 1. Cek di tabel superadmins (superadmin.db) — fail-closed
    if (defined('SUPERADMIN_DB_PATH') && file_exists(SUPERADMIN_DB_PATH)) {
        try {
            $saPdo = $sdb ?: new PDO('sqlite:' . SUPERADMIN_DB_PATH);
            $saPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $saPdo->exec('PRAGMA busy_timeout = 3000');
            $stmt = $saPdo->prepare("SELECT COUNT(*) FROM superadmins WHERE LOWER(username) = ?");
            $stmt->execute([$normUsername]);
            $saCount = (int)$stmt->fetchColumn();
            $stmt->closeCursor();
            $stmt = null;
            if ($saCount > 0) {
                return [
                    'exists' => true,
                    'scope' => 'superadmin',
                    'owner_school' => 'superadmin',
                    'message' => "Username '$username' sudah digunakan oleh superadmin!"
                ];
            }
        } catch (Exception $e) {
            error_log("[Tenant] Error checking superadmin username: " . $e->getMessage());
            return [
                'exists' => true,
                'scope' => 'error',
                'owner_school' => null,
                'message' => 'Gagal memverifikasi database superadmin. Silakan coba lagi.'
            ];
        }
    }

    // 2. Loop & Cek di seluruh database tenant di folder saas_data/ — fail-closed
    if (defined('SAAS_DATA_DIR') && is_dir(SAAS_DATA_DIR)) {
        $dirs = glob(SAAS_DATA_DIR . 'school_*', GLOB_ONLYDIR) ?: [];
        foreach ($dirs as $dir) {
            $school_code = basename($dir);
            $db_path = $dir . '/laporan.db';
            if (!file_exists($db_path)) continue;

            try {
                $udb = new PDO('sqlite:' . $db_path);
                $udb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $udb->exec('PRAGMA busy_timeout = 3000');

                if ($normExcludeSchool === $school_code && $exclude_user_id !== null) {
                    $stmt = $udb->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = ? AND id != ?");
                    $stmt->execute([$normUsername, $exclude_user_id]);
                } else {
                    $stmt = $udb->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = ?");
                    $stmt->execute([$normUsername]);
                }

                if ((int)$stmt->fetchColumn() > 0) {
                    $isSame = ($school_code === $normExcludeSchool);
                    return [
                        'exists' => true,
                        'scope' => $isSame ? 'same_school' : 'other_school',
                        'owner_school' => $school_code,
                        'message' => $isSame
                            ? "Username '$username' sudah digunakan oleh pengguna lain di sekolah ini!"
                            : "Username '$username' sudah digunakan oleh sekolah lain di sistem!"
                    ];
                }
            } catch (Exception $e) {
                error_log("[Tenant] Error checking username in $school_code: " . $e->getMessage());
                return [
                    'exists' => true,
                    'scope' => 'error',
                    'owner_school' => null,
                    'message' => 'Gagal memverifikasi salah satu database sekolah karena sedang sibuk/tidak dapat diakses. Silakan coba lagi.'
                ];
            }
        }
    }

    // 3. Cek juga database single-tenant fallback (default) jika ada — fail-closed
    if (function_exists('get_school_db_path')) {
        $default_laporan = get_school_db_path('default', 'laporan');
        if (file_exists($default_laporan)) {
            try {
                $udb = new PDO('sqlite:' . $default_laporan);
                $udb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $udb->exec('PRAGMA busy_timeout = 3000');
                if ($normExcludeSchool === 'default' && $exclude_user_id !== null) {
                    $stmt = $udb->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = ? AND id != ?");
                    $stmt->execute([$normUsername, $exclude_user_id]);
                } else {
                    $stmt = $udb->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = ?");
                    $stmt->execute([$normUsername]);
                }
                if ((int)$stmt->fetchColumn() > 0) {
                    $isSame = ($normExcludeSchool === 'default');
                    return [
                        'exists' => true,
                        'scope' => $isSame ? 'same_school' : 'other_school',
                        'owner_school' => 'default',
                        'message' => $isSame
                            ? "Username '$username' sudah digunakan oleh pengguna lain di sekolah ini!"
                            : "Username '$username' sudah digunakan oleh sekolah lain di sistem!"
                    ];
                }
            } catch (Exception $e) {
                error_log("[Tenant] Error checking username in default DB: " . $e->getMessage());
                return [
                    'exists' => true,
                    'scope' => 'error',
                    'owner_school' => null,
                    'message' => 'Gagal memverifikasi database default. Silakan coba lagi.'
                ];
            }
        }
    }

    return ['exists' => false, 'scope' => 'none', 'owner_school' => null, 'message' => 'Username tersedia.'];
}

/**
 * Cek apakah username sudah digunakan di database mana pun (superadmin & seluruh tenant DB)
 * 
 * @param string $username          Username yang akan dicek
 * @param string|null $exclude_school School code yang dikecualikan (misal saat edit user di sekolah sendiri)
 * @param int|null $exclude_user_id ID user yang dikecualikan (misal saat edit user sendiri)
 * @return bool True jika username sudah terpakai (atau gagal verifikasi / fail-closed), False jika tersedia
 */
function is_username_exists_globally(string $username, ?string $exclude_school = null, ?int $exclude_user_id = null): bool
{
    $result = check_username_availability_globally($username, $exclude_school, $exclude_user_id);
    return (bool)$result['exists'];
}

/**
 * Reservasi username secara atomik di tabel pusat global_usernames (anti race-condition lintas-tenant).
 * Menggunakan transaksi BEGIN IMMEDIATE pada superadmin.db.
 *
 * @return array{ok: bool, reason: string, owner_school: ?string, message: string, reserved_new: bool}
 */
function reserve_global_username(string $username, ?string $school_code, ?int $exclude_user_id = null): array
{
    $normUsername = trim(strtolower($username));
    if ($normUsername === '') {
        return ['ok' => false, 'reason' => 'empty', 'owner_school' => null, 'message' => 'Username tidak boleh kosong.', 'reserved_new' => false];
    }

    $normSchool = normalize_tenant_school_code($school_code);
    $sdb = ensure_global_usernames_registry();
    if ($sdb === null) {
        return [
            'ok' => false,
            'reason' => 'locked',
            'owner_school' => null,
            'message' => 'Database pusat tidak dapat diakses untuk verifikasi username. Silakan coba lagi.',
            'reserved_new' => false
        ];
    }

    // Lakukan pengecekan fail-closed terhadap seluruh DB terlebih dahulu
    $avail = check_username_availability_globally($username, $normSchool, $exclude_user_id);
    if ($avail['exists']) {
        $reasonMap = [
            'same_school'  => 'exists_same_school',
            'other_school' => 'exists_other_school',
            'superadmin'   => 'exists_superadmin',
            'error'        => 'locked',
        ];
        return [
            'ok' => false,
            'reason' => $reasonMap[$avail['scope']] ?? 'exists_other_school',
            'owner_school' => $avail['owner_school'],
            'message' => $avail['message'],
            'reserved_new' => false
        ];
    }

    try {
        $sdb->exec('BEGIN IMMEDIATE');
        $stmt = $sdb->prepare("SELECT school_code, user_id FROM global_usernames WHERE username = ?");
        $stmt->execute([$normUsername]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $isOwnUser = (
                $exclude_user_id !== null &&
                $existing['school_code'] === $normSchool &&
                (int)$existing['user_id'] === $exclude_user_id
            );
            if ($isOwnUser) {
                $sdb->exec('COMMIT');
                return ['ok' => true, 'reason' => 'ok', 'owner_school' => $normSchool, 'message' => 'OK', 'reserved_new' => false];
            }

            $sdb->exec('ROLLBACK');
            $owner = $existing['school_code'];
            if ($owner === 'superadmin') {
                $reason = 'exists_superadmin';
                $msg = "Username '$username' sudah digunakan oleh superadmin!";
            } elseif ($owner === $normSchool) {
                $reason = 'exists_same_school';
                $msg = "Username '$username' sudah digunakan oleh pengguna lain di sekolah ini!";
            } else {
                $reason = 'exists_other_school';
                $msg = "Username '$username' sudah digunakan oleh sekolah lain di sistem!";
            }
            return ['ok' => false, 'reason' => $reason, 'owner_school' => $owner, 'message' => $msg, 'reserved_new' => false];
        }

        $ins = $sdb->prepare("INSERT INTO global_usernames (username, school_code, user_id) VALUES (?, ?, ?)");
        $ins->execute([$normUsername, $normSchool, $exclude_user_id ?? 0]);
        $sdb->exec('COMMIT');

        return ['ok' => true, 'reason' => 'ok', 'owner_school' => $normSchool, 'message' => 'OK', 'reserved_new' => true];
    } catch (Exception $e) {
        if ($sdb->inTransaction()) {
            $sdb->exec('ROLLBACK');
        }
        error_log("[Tenant] reserve_global_username failed: " . $e->getMessage());
        $isConstraint = str_contains($e->getMessage(), 'UNIQUE') || str_contains($e->getMessage(), 'PRIMARY KEY') || str_contains($e->getMessage(), '23000');
        return [
            'ok' => false,
            'reason' => $isConstraint ? 'exists_other_school' : 'locked',
            'owner_school' => null,
            'message' => $isConstraint
                ? "Username '$username' baru saja digunakan oleh pengguna lain di sistem!"
                : 'Database pusat sedang sibuk. Silakan coba lagi.',
            'reserved_new' => false
        ];
    }
}

/**
 * Finalisasi user_id di global_usernames setelah INSERT/UPDATE tenant berhasil,
 * serta hapus username lama jika terjadi perubahan username.
 */
function finalize_global_username(string $username, ?string $school_code, int $user_id, ?string $old_username = null): void
{
    $normUsername = trim(strtolower($username));
    if ($normUsername === '') return;

    $normSchool = normalize_tenant_school_code($school_code);
    $sdb = ensure_global_usernames_registry();
    if ($sdb === null) return;

    try {
        $sdb->exec('BEGIN IMMEDIATE');
        $upd = $sdb->prepare("UPDATE global_usernames SET user_id = ? WHERE username = ? AND school_code = ?");
        $upd->execute([$user_id, $normUsername, $normSchool]);
        if ($upd->rowCount() === 0) {
            $ins = $sdb->prepare("INSERT OR IGNORE INTO global_usernames (username, school_code, user_id) VALUES (?, ?, ?)");
            $ins->execute([$normUsername, $normSchool, $user_id]);
        }

        if ($old_username !== null) {
            $normOld = trim(strtolower($old_username));
            if ($normOld !== '' && $normOld !== $normUsername) {
                $del = $sdb->prepare("DELETE FROM global_usernames WHERE username = ? AND school_code = ? AND (user_id = ? OR user_id = 0)");
                $del->execute([$normOld, $normSchool, $user_id]);
            }
        }
        $sdb->exec('COMMIT');
    } catch (Exception $e) {
        if ($sdb->inTransaction()) {
            $sdb->exec('ROLLBACK');
        }
        error_log("[Tenant] finalize_global_username error: " . $e->getMessage());
    }
}

/**
 * Lepaskan reservasi/kepemilikan username dari global_usernames (saat rollback gagal simpan atau hapus user).
 */
function release_global_username(string $username, ?string $school_code, ?int $user_id = null): void
{
    $normUsername = trim(strtolower($username));
    if ($normUsername === '') return;

    $normSchool = normalize_tenant_school_code($school_code);
    $sdb = ensure_global_usernames_registry();
    if ($sdb === null) return;

    try {
        if ($user_id !== null) {
            $stmt = $sdb->prepare("DELETE FROM global_usernames WHERE username = ? AND school_code = ? AND (user_id = ? OR user_id = 0)");
            $stmt->execute([$normUsername, $normSchool, $user_id]);
        } else {
            $stmt = $sdb->prepare("DELETE FROM global_usernames WHERE username = ? AND school_code = ?");
            $stmt->execute([$normUsername, $normSchool]);
        }
    } catch (Exception $e) {
        error_log("[Tenant] release_global_username error: " . $e->getMessage());
    }
}

/**
 * Hapus seluruh username milik suatu sekolah dari global_usernames saat sekolah dihapus.
 */
function release_school_global_usernames(string $school_code): void
{
    $normSchool = normalize_tenant_school_code($school_code);
    $sdb = ensure_global_usernames_registry();
    if ($sdb === null) return;

    try {
        $stmt = $sdb->prepare("DELETE FROM global_usernames WHERE school_code = ?");
        $stmt->execute([$normSchool]);
    } catch (Exception $e) {
        error_log("[Tenant] release_school_global_usernames error: " . $e->getMessage());
    }
}

