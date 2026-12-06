<?php
/**
 * Tenant Helper — config/tenant.php
 * Fungsi-fungsi resolusi multi-tenant untuk aplikasi Eduvay SaaS
 */

// Load konfigurasi pusat (BASE_URL, helper functions)
require_once __DIR__ . '/app.php';

define('SAAS_DATA_DIR', __DIR__ . '/../saas_data/');
define('SUPERADMIN_DB_PATH', SAAS_DATA_DIR . 'superadmin.db');
define('SCHOOL_ID_PATTERN', '/^school_\d{3,6}$/');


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
            case 'laporan':  return __DIR__ . '/../laporan_harian/database/laporan.db';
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
    string $admin_fullname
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
    if (!init_laporan_db($school_dir . 'laporan.db', $admin_username, $admin_password, $admin_fullname)) {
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
function init_laporan_db(string $path, string $admin_user, string $admin_pass, string $admin_name): bool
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
            pending_face_photo TEXT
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
        $db->exec("INSERT OR IGNORE INTO settings (id, latitude, longitude, radius, waktu_masuk, waktu_pulang, school_name)
                   VALUES (1, -6.200000, 106.816666, 100, '07:00:00', '14:00:00', 'Sekolah Baru')");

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
 * Cek apakah username sudah digunakan di database mana pun (superadmin & seluruh tenant DB)
 * 
 * @param string $username          Username yang akan dicek
 * @param string|null $exclude_school School code yang dikecualikan (misal saat edit user di sekolah sendiri)
 * @param int|null $exclude_user_id ID user yang dikecualikan (misal saat edit user sendiri)
 * @return bool True jika username sudah terpakai, False jika belum
 */
function is_username_exists_globally(string $username, ?string $exclude_school = null, ?int $exclude_user_id = null): bool
{
    $username = trim(strtolower($username));
    if ($username === '') return false;

    // 1. Cek di tabel superadmins (superadmin.db)
    if (defined('SUPERADMIN_DB_PATH') && file_exists(SUPERADMIN_DB_PATH)) {
        try {
            $sdb = new PDO('sqlite:' . SUPERADMIN_DB_PATH);
            $stmt = $sdb->prepare("SELECT COUNT(*) FROM superadmins WHERE LOWER(username) = ?");
            $stmt->execute([$username]);
            if ((int)$stmt->fetchColumn() > 0) {
                return true;
            }
        } catch (Exception $e) {
            error_log("[Tenant] Error checking superadmin username: " . $e->getMessage());
        }
    }

    // 2. Loop & Cek di seluruh database tenant di folder saas_data/
    if (defined('SAAS_DATA_DIR') && is_dir(SAAS_DATA_DIR)) {
        $dirs = glob(SAAS_DATA_DIR . 'school_*', GLOB_ONLYDIR);
        if (!empty($dirs)) {
            foreach ($dirs as $dir) {
                $school_code = basename($dir);
                $db_path = $dir . '/laporan.db';
                if (!file_exists($db_path)) continue;

                try {
                    $udb = new PDO('sqlite:' . $db_path);
                    $udb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

                    if ($exclude_school === $school_code && $exclude_user_id !== null) {
                        $stmt = $udb->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = ? AND id != ?");
                        $stmt->execute([$username, $exclude_user_id]);
                    } else {
                        $stmt = $udb->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = ?");
                        $stmt->execute([$username]);
                    }

                    if ((int)$stmt->fetchColumn() > 0) {
                        return true;
                    }
                } catch (Exception $e) {
                    error_log("[Tenant] Error checking username in $school_code: " . $e->getMessage());
                }
            }
        }
    }

    // 3. Cek juga database single-tenant fallback (default) jika ada
    if (function_exists('get_school_db_path')) {
        $default_laporan = get_school_db_path('default', 'laporan');
        if (file_exists($default_laporan)) {
            try {
                $udb = new PDO('sqlite:' . $default_laporan);
                if ($exclude_school === 'default' && $exclude_user_id !== null) {
                    $stmt = $udb->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = ? AND id != ?");
                    $stmt->execute([$username, $exclude_user_id]);
                } else {
                    $stmt = $udb->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = ?");
                    $stmt->execute([$username]);
                }
                if ((int)$stmt->fetchColumn() > 0) {
                    return true;
                }
            } catch (Exception $e) {}
        }
    }

    return false;
}

