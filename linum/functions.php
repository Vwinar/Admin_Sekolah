<?php
// functions.php
require_once 'config.php';

function isLoggedIn()
{
    return isset($_SESSION['user_id']);
}

function checkLogin()
{
    if (!isLoggedIn()) {
        if (function_exists('redirect_login')) {
            redirect_login('session');
        }
        header("Location: ../login.php");
        exit();
    }
}

function sanitizeInput($data)
{
    return htmlspecialchars(trim($data));
}

function checkRole($required_role)
{
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        if (function_exists('redirect_login')) {
            redirect_login('session');
        }
        header("Location: ../login.php");
        exit();
    }
    if ($_SESSION['role'] !== $required_role) {
        // Allow guru to access admin pages
        if ($required_role === 'admin' && $_SESSION['role'] === 'guru') {
            return;
        }
        if (function_exists('redirect_login')) {
            redirect_login('denied');
        }
        header("Location: ../login.php");
        exit();
    }
}

// Enforce authenticated session for linum/siswa endpoints
function ensureSession(bool $json = false)
{
    if (!isset($_SESSION['user_id'])) {
        $isAjax = $json
            || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
        if ($isAjax) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Sesi telah berakhir. Silakan login kembali.']);
            exit();
        }
        if (function_exists('redirect_login')) {
            redirect_login('session');
        }
        header("Location: ../login.php");
        exit();
    }
}

function countWords($text)
{
    return str_word_count(strip_tags($text));
}

function uploadImage($file)
{
    $target_dir = "uploads/";
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }

    $imageFileType = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
    $target_file = $target_dir . uniqid() . "." . $imageFileType;

    // Check if image file is actual image
    $check = getimagesize($file["tmp_name"]);
    if ($check === false) {
        return ["success" => false, "message" => "File is not an image."];
    }

    // Check file size (max 5MB)
    if ($file["size"] > 5000000) {
        return ["success" => false, "message" => "File is too large."];
    }

    // Allow certain file formats
    if ($imageFileType != "jpg" && $imageFileType != "png" && $imageFileType != "jpeg") {
        return ["success" => false, "message" => "Only JPG, JPEG & PNG files are allowed."];
    }

    if (move_uploaded_file($file["tmp_name"], $target_file)) {
        return ["success" => true, "filename" => basename($target_file)];
    } else {
        return ["success" => false, "message" => "Error uploading file."];
    }
}

function getGuruClass($userId)
{
    // Only applies if role is 'guru'
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'guru')
        return null;

    if (!empty($_SESSION['assigned_class'])) {
        return $_SESSION['assigned_class'];
    }

    global $laporanPdo;
    if (isset($laporanPdo) && $laporanPdo instanceof PDO) {
        try {
            $stmt = $laporanPdo->prepare("SELECT assigned_class FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $res = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($res && !empty($res['assigned_class'])) {
                $_SESSION['assigned_class'] = $res['assigned_class'];
                return $res['assigned_class'];
            }
        } catch (Exception $e) {
        }
    }

    try {
        $school_id = $_SESSION['school_id'] ?? null;
        if ($school_id && preg_match('/^school_\d{3,6}$/', $school_id)) {
            $dbPath = __DIR__ . '/../saas_data/' . $school_id . '/laporan.db';
        } else {
            $dbPath = __DIR__ . '/../laporan_harian/database/laporan.db';
        }

        if (!file_exists($dbPath))
            return null;

        $laporanDb = new PDO('sqlite:' . $dbPath);
        $laporanDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $stmt = $laporanDb->prepare("SELECT assigned_class FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result ? $result['assigned_class'] : null;
    } catch (Exception $e) {
        return null;
    }
}
?>