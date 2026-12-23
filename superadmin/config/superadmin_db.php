<?php
/**
 * superadmin/config/superadmin_db.php
 * Koneksi ke database pusat superadmin (saas_data/superadmin.db)
 * Auto-create schema dan akun superadmin default jika belum ada.
 */

$superadmin_db_file = __DIR__ . '/../../saas_data/superadmin.db';
if (!is_dir(dirname($superadmin_db_file))) {
    @mkdir(dirname($superadmin_db_file), 0755, true);
}

try {
    $sadb = new PDO('sqlite:' . $superadmin_db_file);
    $sadb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $sadb->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $sadb->exec('PRAGMA busy_timeout = 5000');
    try {
        $sadb->exec('PRAGMA journal_mode = WAL');
    } catch (Exception $e) {}

    // Tabel superadmins
    $sadb->exec("CREATE TABLE IF NOT EXISTS superadmins (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT UNIQUE NOT NULL,
        password TEXT NOT NULL,
        full_name TEXT DEFAULT 'Super Administrator',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    // Tabel sekolah terdaftar
    $sadb->exec("CREATE TABLE IF NOT EXISTS schools (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        school_code TEXT UNIQUE NOT NULL,
        school_name TEXT NOT NULL,
        school_npsn TEXT,
        school_level TEXT DEFAULT 'SD',
        school_address TEXT,
        school_phone TEXT,
        school_email TEXT,
        contact_person TEXT,
        status TEXT DEFAULT 'active',
        max_users INTEGER DEFAULT 50,
        admin_username TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        expires_at DATE,
        notes TEXT
    )");

    // Tabel log aktivitas
    $sadb->exec("CREATE TABLE IF NOT EXISTS school_activity_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        school_id INTEGER,
        action TEXT,
        details TEXT,
        ip_address TEXT,
        timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(school_id) REFERENCES schools(id)
    )");

    // Tabel registry username global (anti duplikat & anti race-condition lintas-tenant)
    $sadb->exec("CREATE TABLE IF NOT EXISTS global_usernames (
        username TEXT PRIMARY KEY NOT NULL,
        school_code TEXT NOT NULL,
        user_id INTEGER NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    // Tambahkan kolom jika belum ada (migration safety)
    $cols = $sadb->query("PRAGMA table_info(schools)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('school_level', $cols)) {
        $sadb->exec("ALTER TABLE schools ADD COLUMN school_level TEXT DEFAULT 'SD'");
    }
    if (!in_array('admin_username', $cols)) {
        $sadb->exec("ALTER TABLE schools ADD COLUMN admin_username TEXT");
    }

    // Auto-seed default superadmin jika belum ada
    $count = $sadb->query("SELECT COUNT(*) FROM superadmins")->fetchColumn();
    if ($count == 0) {
        $defaultPass = password_hash('superadmin123', PASSWORD_DEFAULT);
        $sadb->prepare("INSERT INTO superadmins (username, password, full_name) VALUES (?, ?, ?)")
            ->execute(['superadmin', $defaultPass, 'Super Administrator']);
    }

} catch (PDOException $e) {
    die("<div style='font-family:sans-serif;color:#c0392b;padding:20px;'>
         <h3>Database Error</h3><p>" . htmlspecialchars($e->getMessage()) . "</p></div>");
}
