<?php
// Disable error display to prevent breaking PDF output
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/app.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit('Unauthorized');
}

$file = $_GET['file'] ?? '';

if (empty($file)) {
    http_response_code(400);
    exit('No file specified');
}

// Security: restrict strictly to laporan_harian/uploads/ and .pdf extension
$baseDir = realpath(__DIR__ . '/../uploads');
if ($baseDir === false) {
    http_response_code(500);
    exit('Upload directory not found');
}

// Normalize relative path (strip leading ../ or uploads/ prefixes)
$cleanRel = ltrim(str_replace('\\', '/', $file), '/');
$cleanRel = preg_replace('#^(\.\./)+#', '', $cleanRel);
if (str_starts_with($cleanRel, 'uploads/')) {
    $cleanRel = substr($cleanRel, strlen('uploads/'));
}

$fullPath = realpath($baseDir . DIRECTORY_SEPARATOR . $cleanRel);

if (
    $fullPath === false ||
    !str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR) ||
    strtolower(pathinfo($fullPath, PATHINFO_EXTENSION)) !== 'pdf'
) {
    http_response_code(403);
    exit('Access denied');
}

// Check if it's readable
if (!is_file($fullPath) || !is_readable($fullPath)) {
    http_response_code(404);
    exit('File not found');
}

// Get file size
$fileSize = filesize($fullPath);

// Check if file is empty
if ($fileSize === 0) {
    http_response_code(500);
    exit('File is empty');
}

// Clear any output buffers
while (ob_get_level()) {
    ob_end_clean();
}

// Set headers
header('Content-Type: application/pdf');
header('Content-Length: ' . $fileSize);
header('Content-Disposition: inline; filename="' . basename($fullPath) . '"');
header('Accept-Ranges: bytes');
header('Cache-Control: no-cache, must-revalidate');

// Output file
$fp = fopen($fullPath, 'rb');
fpassthru($fp);
fclose($fp);
exit;
