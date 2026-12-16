<?php
/**
 * API Endpoint: Cek ketersediaan username di seluruh database tenant & superadmin
 * Response JSON: {"exists": bool, "available": bool, "message": string}
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/tenant.php';

if (empty($_SESSION['user_id']) && empty($_SESSION['superadmin_id'])) {
    http_response_code(401);
    echo json_encode(['exists' => false, 'available' => false, 'message' => 'Unauthorized']);
    exit;
}

$username       = trim($_GET['username'] ?? $_POST['username'] ?? '');
$exclude_school = trim($_GET['school_id'] ?? $_POST['school_id'] ?? '') ?: ($_SESSION['school_id'] ?? null);
$exclude_user_id = isset($_GET['user_id']) && $_GET['user_id'] !== '' ? (int)$_GET['user_id'] : (isset($_POST['user_id']) && $_POST['user_id'] !== '' ? (int)$_POST['user_id'] : null);

if ($username === '') {
    echo json_encode([
        'exists' => false,
        'available' => true,
        'scope' => 'none',
        'message' => 'Username kosong.'
    ]);
    exit;
}

$check = check_username_availability_globally($username, $exclude_school, $exclude_user_id);

echo json_encode([
    'exists' => $check['exists'],
    'available' => !$check['exists'],
    'scope' => $check['scope'],
    'message' => $check['message']
]);
