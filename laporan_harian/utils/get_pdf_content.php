<?php
session_start();

// Auth check
if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$file = $_GET['file'] ?? '';

if (empty($file)) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'No file specified']);
    exit;
}

// Normalize path separators
$file = str_replace('\\', '/', $file);

// Security: Prevent directory traversal but allow pointing to uploads from root
// We expect the file to be within the uploads directory
// Current file structure: root/utils/get_pdf_content.php
// Uploads structure: root/uploads/

// Remove any leading "../" or "./" components to sanitize the filename part essentially
// But wait, if the input is "../uploads/file.pdf", we want "uploads/file.pdf"
$filename = basename($file);
// We generally assume the structure: uploads/subdir/filename or ../uploads/subdir/filename
// Let's strip any ".." components to be safe and reconstruct.

// Remove any leading "../" or "./" components
$cleanRelativePath = preg_replace('/^(\.\.\/|\.\/)+/', '', $file);

// If the path does not start with "uploads/", prepend it to enforce serving from the uploads directory
if (strpos($cleanRelativePath, 'uploads/') !== 0) {
    $cleanRelativePath = 'uploads/' . $cleanRelativePath;
}

// Define the absolute path to the web root (parent of utils)
$rootPath = realpath(__DIR__ . '/../');
$fullPath = $rootPath . '/' . $cleanRelativePath;

// Validate that the resolved path is indeed within the uploads directory
$realUploadsPath = realpath($rootPath . '/uploads');
$realFullPath = realpath($fullPath);

if (
    $realFullPath === false ||
    $realUploadsPath === false ||
    !str_starts_with($realFullPath, $realUploadsPath . DIRECTORY_SEPARATOR) ||
    !is_file($realFullPath) ||
    strtolower(pathinfo($realFullPath, PATHINFO_EXTENSION)) !== 'pdf'
) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'File not found or access denied']);
    exit;
}

// Read file content
$content = file_get_contents($fullPath);

if ($content === false) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Failed to read file']);
    exit;
}

// If download parameter is set, serve file directly
if (isset($_GET['download']) && $_GET['download'] == '1') {
    header('Content-Type: application/pdf');
    header('Content-Length: ' . filesize($fullPath));
    header('Content-Disposition: attachment; filename="' . basename($fullPath) . '"');
    echo $content;
    exit;
}

// Return as base64 encoded JSON
header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'content' => base64_encode($content),
    'filename' => basename($fullPath),
    'size' => filesize($fullPath)
]);
exit;
?>