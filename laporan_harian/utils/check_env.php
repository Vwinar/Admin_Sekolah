<?php
/**
 * Diagnostic Utility: Server Environment & System Health Check
 * Safe diagnostics for checking PHP version, SQLite permissions, Session, and Directories.
 */
require_once __DIR__ . '/../config/db_connect.php';

if (empty($_SESSION['superadmin_id']) && (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin')) {
    http_response_code(403);
    exit('Akses ditolak.');
}

$php_version = PHP_VERSION;
$pdo_sqlite_installed = extension_loaded('pdo_sqlite');
$sqlite3_installed = extension_loaded('sqlite3');

// Directories to check for write permissions
$dirs_to_check = [
    'Database Dir' => __DIR__ . '/../database',
    'Uploads Dir'  => __DIR__ . '/../uploads',
    'Absensi Uploads Dir' => __DIR__ . '/../uploads/absensi',
    'Profile Uploads Dir' => __DIR__ . '/../uploads/profile',
    'SaaS Data Dir' => __DIR__ . '/../../saas_data'
];

$dir_status = [];
foreach ($dirs_to_check as $label => $path) {
    $exists = file_exists($path);
    $writable = $exists && is_writable($path);
    $dir_status[$label] = [
        'path' => realpath($path) ?: $path,
        'exists' => $exists,
        'writable' => $writable
    ];
}

// Database file check
$db_file = __DIR__ . '/../database/laporan.db';
$db_exists = file_exists($db_file);
$db_writable = $db_exists && is_writable($db_file);

$db_query_ok = false;
$db_error = '';
if (isset($db)) {
    try {
        $count = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $db_query_ok = true;
    } catch (Exception $e) {
        $db_error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Server Environment Diagnostic — Eduvay</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; background: #f8fafc; color: #1e293b; margin: 0; padding: 2rem; }
        .card { background: white; max-width: 800px; margin: 0 auto 1.5rem; border-radius: 12px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); padding: 1.5rem; border: 1px solid #e2e8f0; }
        h1 { font-size: 1.5rem; margin-top: 0; color: #0f172a; }
        h2 { font-size: 1.1rem; color: #334155; border-bottom: 2px solid #f1f5f9; padding-bottom: 0.5rem; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 99px; font-size: 0.8rem; font-weight: 600; }
        .badge-success { background: #dcfce7; color: #166534; }
        .badge-danger { background: #fee2e2; color: #991b1b; }
        .badge-warning { background: #fef3c7; color: #92400e; }
        table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        th, td { padding: 8px 12px; text-align: left; border-bottom: 1px solid #e2e8f0; font-size: 0.9rem; }
        th { background: #f8fafc; color: #475569; }
        code { background: #f1f5f9; padding: 2px 6px; border-radius: 4px; font-family: monospace; font-size: 0.85rem; }
    </style>
</head>
<body>
    <div class="card">
        <h1>🔍 Diagnostik Lingkungan Server (Eduvay)</h1>
        <p style="color: #64748b; font-size: 0.9rem;">Halaman ini menampilkan status konfigurasi server PHP, izin akses database SQLite, dan sesi untuk keperluan troubleshooting.</p>
        
        <h2>1. Informasi Server PHP</h2>
        <table>
            <tr>
                <th>Item</th>
                <th>Status / Nilai</th>
            </tr>
            <tr>
                <td>Versi PHP</td>
                <td><code><?= htmlspecialchars($php_version) ?></code></td>
            </tr>
            <tr>
                <td>Ekstensi PDO SQLite</td>
                <td>
                    <?php if ($pdo_sqlite_installed): ?>
                        <span class="badge badge-success">Aktif</span>
                    <?php else: ?>
                        <span class="badge badge-danger">Tidak Aktif (Wajib untuk SQLite)</span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td>Ekstensi SQLite3</td>
                <td>
                    <?php if ($sqlite3_installed): ?>
                        <span class="badge badge-success">Aktif</span>
                    <?php else: ?>
                        <span class="badge badge-warning">Tidak Aktif</span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td>Base URL Detected</td>
                <td><code><?= htmlspecialchars(defined('BASE_URL') ? BASE_URL : 'Not Defined') ?></code></td>
            </tr>
            <tr>
                <td>Login URL Generated</td>
                <td><code><?= htmlspecialchars(function_exists('login_url') ? login_url() : '-') ?></code></td>
            </tr>
        </table>

        <h2>2. Status Koneksi Database SQLite</h2>
        <table>
            <tr>
                <th>Pemeriksaan</th>
                <th>Status</th>
            </tr>
            <tr>
                <td>File Database (<code>laporan.db</code>)</td>
                <td>
                    <?php if ($db_exists): ?>
                        <span class="badge badge-success">Ada</span> (<?= number_format(filesize($db_file) / 1024, 1) ?> KB)
                    <?php else: ?>
                        <span class="badge badge-danger">File Belum Dibuat</span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td>Izin Tulis File Database</td>
                <td>
                    <?php if ($db_writable): ?>
                        <span class="badge badge-success">Dapat Ditulis (Writable)</span>
                    <?php else: ?>
                        <span class="badge badge-danger">Tidak Dapat Ditulis (Read-Only)</span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td>Query Uji Ketersediaan Data</td>
                <td>
                    <?php if ($db_query_ok): ?>
                        <span class="badge badge-success">Berhasil (Koneksi OK)</span>
                    <?php else: ?>
                        <span class="badge badge-danger">Gagal: <?= htmlspecialchars($db_error) ?></span>
                    <?php endif; ?>
                </td>
            </tr>
        </table>

        <h2>3. Status Izin Direktori (Permissions)</h2>
        <table>
            <thead>
                <tr>
                    <th>Direktori</th>
                    <th>Path</th>
                    <th>Status Ada</th>
                    <th>Status Writable</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($dir_status as $label => $info): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($label) ?></strong></td>
                        <td><code><?= htmlspecialchars($info['path']) ?></code></td>
                        <td>
                            <?php if ($info['exists']): ?>
                                <span class="badge badge-success">Ada</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Missing</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($info['writable']): ?>
                                <span class="badge badge-success">Writable</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Read-Only / Not Writable</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <h2>4. Status Sesi Aktif</h2>
        <table>
            <tr>
                <th>Parameter Sesi</th>
                <th>Nilai</th>
            </tr>
            <tr>
                <td>Session ID</td>
                <td><code><?= session_id() ?: 'Tidak ada' ?></code></td>
            </tr>
            <tr>
                <td>User ID</td>
                <td><code><?= htmlspecialchars($_SESSION['user_id'] ?? 'Belum Login') ?></code></td>
            </tr>
            <tr>
                <td>Role</td>
                <td><code><?= htmlspecialchars($_SESSION['role'] ?? 'Guest') ?></code></td>
            </tr>
            <tr>
                <td>Nama Lengkap</td>
                <td><code><?= htmlspecialchars($_SESSION['full_name'] ?? '-') ?></code></td>
            </tr>
        </table>
    </div>
</body>
</html>
