<?php
ini_set('display_errors', 0);
require_once '../config.php';
require_once '../functions.php';

// Ensure user is logged in as admin or guru
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'guru')) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

header('Content-Type: application/json');

$file = trim($_GET['file'] ?? '');
if ($file === '') {
    http_response_code(400);
    echo json_encode(['error' => 'File not specified']);
    exit;
}

$realBase = realpath(__DIR__ . '/../uploads/books');
$filename = basename($file);
$candidate = ($realBase !== false) ? realpath($realBase . DIRECTORY_SEPARATOR . $filename) : false;

if (!$candidate && $realBase !== false) {
    $candidate = realpath(__DIR__ . '/../' . ltrim($file, '/\\'));
}

if (
    !$realBase ||
    !$candidate ||
    !str_starts_with($candidate, $realBase . DIRECTORY_SEPARATOR) ||
    !is_file($candidate) ||
    strtolower(pathinfo($candidate, PATHINFO_EXTENSION)) !== 'pdf'
) {
    http_response_code(404);
    echo json_encode(['error' => 'File not found']);
    exit;
}

$data = file_get_contents($candidate);
if ($data === false) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to read file']);
    exit;
}

echo json_encode(['content' => base64_encode($data)]);
?>