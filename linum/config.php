<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/tenant.php';

// === MULTI-TENANT RESOLVER ===
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_tenant_school_id = $_SESSION['school_id'] ?? null;

if ($_tenant_school_id && $_tenant_school_id !== 'default' && preg_match('/^school_\d{3,6}$/', $_tenant_school_id)) {
    $linumDbFile   = __DIR__ . '/../saas_data/' . $_tenant_school_id . '/linum.sqlite';
    $laporanDbFile = __DIR__ . '/../saas_data/' . $_tenant_school_id . '/laporan.db';
} else {
    $linumDbFile   = __DIR__ . '/database.sqlite';             // fallback
    $laporanDbFile = __DIR__ . '/../laporan_harian/database/laporan.db'; // fallback
}
// === END TENANT RESOLVER ===

try {
    // Connection to Linum DB (for Literasi/Numerasi Data)
    $dbFile = $linumDbFile;
    $pdo = new PDO("sqlite:" . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA busy_timeout = 5000');

    // Connection to Laporan Harian DB (for Authentication/User Data)
    $laporanPdo = new PDO("sqlite:" . $laporanDbFile);
    $laporanPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $laporanPdo->exec('PRAGMA busy_timeout = 5000');

    // Attach central database (laporan.db) to $pdo for cross-database JOINs and shared master data
    if (file_exists($laporanDbFile)) {
        $cleanLaporanPath = str_replace('\\', '/', realpath($laporanDbFile) ?: $laporanDbFile);
        $pdo->exec("ATTACH DATABASE '{$cleanLaporanPath}' AS laporan");

        // Provide TEMP VIEWs so queries referencing subjects or users work seamlessly
        $hasLaporanSubjects = $laporanPdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='subjects'")->fetch();
        if ($hasLaporanSubjects) {
            $pdo->exec("CREATE TEMP VIEW IF NOT EXISTS subjects AS SELECT * FROM laporan.subjects");
        }

        $hasLaporanUsers = $laporanPdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")->fetch();
        if ($hasLaporanUsers) {
            $pdo->exec("CREATE TEMP VIEW IF NOT EXISTS users AS SELECT * FROM laporan.users");
        }
    }

    // Ensure summaries table exists in Linum DB
    $pdo->exec("CREATE TABLE IF NOT EXISTS summaries (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        subject_id INTEGER,
        content TEXT NOT NULL,
        materi TEXT,
        rating INTEGER DEFAULT 0,
        notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    // Ensure literasi table exists in Linum DB
    $pdo->exec("CREATE TABLE IF NOT EXISTS literasi (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        title TEXT NOT NULL,
        author TEXT NOT NULL,
        publisher TEXT NOT NULL,
        content TEXT NOT NULL,
        rating INTEGER DEFAULT 0,
        notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    // Safe migration: Ensure books table has all expected columns
    $hasBooks = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='books'")->fetch();
    if ($hasBooks) {
        $bookCols = $pdo->query("PRAGMA table_info(books)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('publisher', $bookCols)) {
            $pdo->exec("ALTER TABLE books ADD COLUMN publisher TEXT");
        }
        if (!in_array('link', $bookCols)) {
            $pdo->exec("ALTER TABLE books ADD COLUMN link TEXT");
        }
        if (!in_array('pdf_path', $bookCols)) {
            $pdo->exec("ALTER TABLE books ADD COLUMN pdf_path TEXT");
        }
        if (!in_array('updated_at', $bookCols)) {
            $pdo->exec("ALTER TABLE books ADD COLUMN updated_at DATETIME DEFAULT CURRENT_TIMESTAMP");
        }
        // If pdf_file exists but pdf_path is empty, sync from pdf_file
        if (in_array('pdf_file', $bookCols) && in_array('pdf_path', $bookCols)) {
            $pdo->exec("UPDATE books SET pdf_path = pdf_file WHERE (pdf_path IS NULL OR pdf_path = '') AND pdf_file IS NOT NULL");
        }
    }

    // Safe migration: Add class column to users only if local users table exists in pdo
    $hasLocalUsers = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")->fetch();
    if ($hasLocalUsers) {
        $cols = $pdo->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('class', $cols)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN class TEXT");
        }
    }
} catch (Exception $e) {
    die("Database Connection Failed: " . $e->getMessage());
}
