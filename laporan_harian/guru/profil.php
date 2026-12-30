<?php
session_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . login_url());
    exit;
}

$success = '';
$error = '';

$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name']);
    $password = $_POST['password'];
    $uploadDir = __DIR__ . '/../uploads/profile/';

    // Create directory if not exists
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    try {
        $photoUpdate = "";
        $params = [$full_name];

        // Handle profile photo upload (Base64 preferred, fallback to normal file upload)
        if (isset($_POST['profile_photo_base64']) && $_POST['profile_photo_base64'] !== '') {
            $base64_data = $_POST['profile_photo_base64'];
            if (preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,/i', $base64_data, $type)) {
                $base64_data = substr($base64_data, strpos($base64_data, ',') + 1);
                $ext = strtolower($type[1]) === 'jpeg' ? 'jpg' : strtolower($type[1]);
                $decoded_data = base64_decode($base64_data, true);
                
                if ($decoded_data !== false && @getimagesizefromstring($decoded_data) !== false) {
                    // Delete old photo if exists
                    if (!empty($user['profile_photo']) && file_exists($uploadDir . $user['profile_photo'])) {
                        @unlink($uploadDir . $user['profile_photo']);
                    }
                    
                    $filename = 'profile_' . $_SESSION['user_id'] . '_' . time() . '.' . $ext;
                    if (file_put_contents($uploadDir . $filename, $decoded_data) !== false) {
                        $photoUpdate = ", profile_photo = ?";
                        $params[] = $filename;
                    } else {
                        throw new Exception("Gagal menyimpan file foto profil.");
                    }
                } else {
                    throw new Exception("Format foto profil tidak valid.");
                }
            } else {
                throw new Exception("Format foto profil tidak diizinkan (hanya JPG, PNG, WEBP).");
            }
        } elseif (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
            $check = validate_uploaded_image($_FILES['profile_photo'], 2 * 1024 * 1024);
            if (!$check['ok']) {
                throw new Exception($check['error']);
            }
            $ext = $check['ext'];

            // Delete old photo if exists
            if (!empty($user['profile_photo']) && file_exists($uploadDir . $user['profile_photo'])) {
                @unlink($uploadDir . $user['profile_photo']);
            }

            $filename = 'profile_' . $_SESSION['user_id'] . '_' . time() . '.' . $ext;
            move_uploaded_file($_FILES['profile_photo']['tmp_name'], $uploadDir . $filename);

            $photoUpdate = ", profile_photo = ?";
            $params[] = $filename;
        }

        // Handle pending face descriptor and photo update
        $pendingFaceUpdate = "";
        if (isset($_POST['face_descriptor']) && $_POST['face_descriptor'] !== '') {
            $decodedDesc = json_decode($_POST['face_descriptor'], true);
            if (!is_array($decodedDesc)) {
                throw new Exception("Format face descriptor tidak valid.");
            }
            $pending_face_descriptor = json_encode($decodedDesc);
            $pending_photo_filename = null;
            
            if (isset($_POST['pending_face_photo']) && $_POST['pending_face_photo'] !== '') {
                $base64_data = $_POST['pending_face_photo'];
                if (preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,/i', $base64_data, $type)) {
                    $base64_data = substr($base64_data, strpos($base64_data, ',') + 1);
                    $image_type = strtolower($type[1]) === 'jpeg' ? 'jpg' : strtolower($type[1]);
                    $decoded_data = base64_decode($base64_data, true);
                    
                    if ($decoded_data !== false && @getimagesizefromstring($decoded_data) !== false) {
                        $faceUploadDir = __DIR__ . '/../uploads/face_references/';
                        if (!is_dir($faceUploadDir)) {
                            mkdir($faceUploadDir, 0777, true);
                        }

                        // Hapus pending_face_photo lama agar tidak menumpuk sebagai file orphan
                        if (!empty($user['pending_face_photo'])
                            && $user['pending_face_photo'] !== ($user['face_photo'] ?? '')
                            && file_exists($faceUploadDir . $user['pending_face_photo'])) {
                            @unlink($faceUploadDir . $user['pending_face_photo']);
                        }
                        
                        $pending_photo_filename = 'pending_face_' . $_SESSION['user_id'] . '_' . time() . '.' . $image_type;
                        file_put_contents($faceUploadDir . $pending_photo_filename, $decoded_data);
                    }
                }
            }
            
            $pendingFaceUpdate = ", pending_face_descriptor = ?, pending_face_photo = ?";
            $params[] = $pending_face_descriptor;
            $params[] = $pending_photo_filename;
        }

        // Handle password update
        if ($password) {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $params[] = $hashed;
            $passwordUpdate = ", password = ?";
        } else {
            $passwordUpdate = "";
        }

        $params[] = $_SESSION['user_id'];

        $sql = "UPDATE users SET full_name = ? $photoUpdate $pendingFaceUpdate $passwordUpdate WHERE id = ?";
        $update = $db->prepare($sql);
        $res = $update->execute($params);

        if ($res) {
            $success = "Profil berhasil diperbarui.";
            if (isset($_POST['face_descriptor']) && $_POST['face_descriptor'] !== '') {
                $success .= " Registrasi wajah baru Anda sedang menunggu persetujuan admin.";
            }
            $_SESSION['full_name'] = $full_name;
            // Refresh data
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch();
        } else {
            $error = "Gagal memperbarui profil.";
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <title>Profil Saya</title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.12/dist/face-api.js"></script>
</head>

<body>
    <div class="dashboard-layout">
        <?php if ($_SESSION['role'] === 'guru'): ?>
            <?php include '../layout/user_sidebar.php'; ?>
        <?php else: ?>
            <aside class="sidebar" id="sidebar">
                <a href="#" class="sidebar-brand">LaporanApp</a>
                <div class="sidebar-profile">
                    <?php if (!empty($user['profile_photo']) && file_exists(__DIR__ . '/../uploads/profile/' . $user['profile_photo'])): ?>
                        <img src="../uploads/profile/<?= htmlspecialchars($user['profile_photo']) ?>" alt="Profile"
                            class="profile-photo">
                    <?php else: ?>
                        <div class="profile-photo-placeholder">
                            <?= strtoupper(substr($_SESSION['full_name'], 0, 1)) ?>
                        </div>
                    <?php endif; ?>
                    <div class="profile-name"><?= htmlspecialchars($_SESSION['full_name']) ?></div>
                    <div
                        style="margin-top: 0.5rem; display: inline-flex; align-items: center; justify-content: center; background: #e0f2fe; color: #0369a1; padding: 0.25rem 0.75rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600; border: 1px solid #bae6fd;">
                        <?= ucfirst($user['role']) ?>
                    </div>
                </div>

                <nav>
                    <a href="dashboard_admin.php" class="nav-link">Dashboard</a>
                    <a href="monitoring.php" class="nav-link">Monitoring Laporan</a>
                    <a href="users.php" class="nav-link">Manajemen User</a>
                    <a href="profil.php" class="nav-link active">Profil Saya</a>
                    <a href="../logout.php" class="nav-link" style="color: var(--danger);">Keluar</a>
                </nav>
            </aside>
        <?php endif; ?>
        <main class="main-content">
            <header class="header">
                <div style="display: flex; align-items: center; gap: 1rem;">
                    <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle Sidebar">
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>
                    <h1>Profil Saya</h1>
                </div>
            </header>

            <?php if ($success): ?>
                <div
                    style="background: #d1fae5; color: #065f46; padding: 1rem; border-radius: 0.5rem; margin-bottom: 1rem;">
                    <?= $success ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div
                    style="background: #fee2e2; color: #b91c1c; padding: 1rem; border-radius: 0.5rem; margin-bottom: 1rem;">
                    <?= $error ?>
                </div>
            <?php endif; ?>

            <div class="card" style="max-width: 600px;">
                <h3 class="mb-2">Foto Profil</h3>
                <form method="POST" enctype="multipart/form-data" id="profileForm" onsubmit="return handleProfileSubmit()">
                    <input type="hidden" name="profile_photo_base64" id="profilePhotoBase64Input">
                    <div class="form-group" style="text-align: center;">
                        <div class="profile-photo-preview">
                            <?php if (!empty($user['profile_photo']) && file_exists(__DIR__ . '/../uploads/profile/' . $user['profile_photo'])): ?>
                                <img src="../uploads/profile/<?= htmlspecialchars($user['profile_photo']) ?>" alt="Profile"
                                    id="photoPreview" class="preview-image">
                            <?php else: ?>
                                <div class="preview-placeholder" id="photoPreview">
                                    <?= strtoupper(substr($_SESSION['full_name'], 0, 2)) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <label class="form-label" style="margin-top: 1rem;">Upload Foto Profil</label>
                        <input type="file" name="profile_photo" class="form-control" accept="image/*"
                            onchange="previewPhoto(this)">
                        <small style="color: var(--text-muted); display: block; margin-top: 0.5rem;">Format: JPG, PNG,
                            WEBP (Max 2MB)</small>
                    </div>

                    <h3 class="mb-2 mt-2">Informasi Akun</h3>
                    <div class="form-group">
                        <label class="form-label">Username</label>
                        <input type="text" value="<?= htmlspecialchars($user['username']) ?>" class="form-control"
                            disabled style="background: #f1f5f9;">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nama Lengkap</label>
                        <input type="text" name="full_name" value="<?= htmlspecialchars($user['full_name']) ?>"
                            class="form-control" required>
                    </div>
                    <?php if ($_SESSION['role'] === 'guru'): ?>
                        <div class="form-group">
                            <label class="form-label">Mata Pelajaran</label>
                            <input type="text" value="<?= htmlspecialchars($user['subject'] ?? '-') ?>" class="form-control"
                                disabled style="background: #f1f5f9;">
                        </div>
                    <?php endif; ?>
                    <div class="form-group">
                        <label class="form-label">Password Baru (Biarkan kosong jika tidak ingin mengubah)</label>
                        <input type="password" name="password" class="form-control" autocomplete="new-password">
                    </div>

                    <h3 class="mb-2 mt-4" style="margin-top: 1.5rem; margin-bottom: 0.5rem;">Registrasi Wajah (Face Reference)</h3>
                    <div class="form-group" style="background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 0.5rem; padding: 1.5rem; text-align: center; position: relative; margin-bottom: 1.5rem;">
                        <input type="hidden" name="face_descriptor" id="faceDescriptorInput">
                        <input type="hidden" name="pending_face_photo" id="pendingFacePhotoInput">
                        <div id="faceStatusBadge" style="margin-bottom: 1rem; display: inline-flex; align-items: center; justify-content: center;">
                            <?php if (!empty($user['pending_face_descriptor'])): ?>
                                <span style="color: #d97706; background: #fef3c7; border: 1px solid #fde68a; display: inline-flex; align-items: center; justify-content: center; padding: 0.25rem 0.75rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600;">⌛ Pendaftaran Wajah Menunggu Persetujuan</span>
                            <?php elseif (!empty($user['face_descriptor'])): ?>
                                <span style="color: #15803d; background: #dcfce7; border: 1px solid #bbf7d0; display: inline-flex; align-items: center; justify-content: center; padding: 0.25rem 0.75rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600;">Wajah Referensi Terdaftar</span>
                            <?php else: ?>
                                <span style="color: #b91c1c; background: #fee2e2; border: 1px solid #fecaca; display: inline-flex; align-items: center; justify-content: center; padding: 0.25rem 0.75rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600;">Wajah Referensi Belum Terdaftar</span>
                            <?php endif; ?>
                        </div>
                        
                        <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.75rem;">
                            <div id="facePreviewContainer" style="width: 140px; height: 140px; border-radius: 50%; overflow: hidden; border: 3px solid #e2e8f0; background: #e2e8f0; display: flex; align-items: center; justify-content: center; position: relative;">
                                <?php 
                                $show_face_photo = '';
                                if (!empty($user['pending_face_photo']) && file_exists(__DIR__ . '/../uploads/face_references/' . $user['pending_face_photo'])) {
                                    $show_face_photo = '../uploads/face_references/' . $user['pending_face_photo'];
                                } elseif (!empty($user['face_photo']) && file_exists(__DIR__ . '/../uploads/face_references/' . $user['face_photo'])) {
                                    $show_face_photo = '../uploads/face_references/' . $user['face_photo'];
                                }
                                ?>
                                <?php if ($show_face_photo): ?>
                                    <img id="facePreviewImg" src="<?= htmlspecialchars($show_face_photo) ?>" alt="Preview" style="width: 100%; height: 100%; object-fit: cover; display: block;">
                                    <div id="facePlaceholder" style="color: #94a3b8; display: none; flex-direction: column; align-items: center; gap: 0.25rem;">
                                <?php else: ?>
                                    <img id="facePreviewImg" src="#" alt="Preview" style="width: 100%; height: 100%; object-fit: cover; display: none;">
                                    <div id="facePlaceholder" style="color: #94a3b8; display: flex; flex-direction: column; align-items: center; gap: 0.25rem;">
                                <?php endif; ?>
                                    <svg style="width: 48px; height: 48px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.182 15.182a4.5 4.5 0 0 1-6.364 0M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM9.75 9.75c0 .414-.168.75-.375.75S9 10.164 9 9.75 9.168 9 9.375 9s.375.336.375.75Zm-.375 0h.008v.015h-.008V9.75Zm5.625 0c0 .414-.168.75-.375.75s-.375-.336-.375-.75.168-.75.375-.75.375.336.375.75Zm-.375 0h.008v.015h-.008V9.75Z" />
                                    </svg>
                                    <span style="font-size: 0.75rem; font-weight: 500;">Foto Wajah</span>
                                </div>
                            </div>
                            
                            <div id="faceLoadingSpinner" style="display: none; align-items: center; gap: 0.5rem; font-size: 0.75rem; color: #1b6c80; font-weight: 600;">
                                <div style="width: 1rem; height: 1rem; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: spin 0.75s linear infinite;"></div>
                                <span>Memproses Wajah...</span>
                            </div>
                            
                            <button type="button" id="takeFacePhotoBtn" class="chip-btn chip-btn-blue" style="background: #1b6c80; border-color: #1b6c80; color: #ffffff;" onclick="triggerFaceInput()">
                                Ambil Foto Wajah
                            </button>
                            <input type="file" id="faceInput" accept="image/*" capture="user" style="display: none;" onchange="processFaceReference(event)">
                            <small style="color: var(--text-muted); font-size: 0.7rem; max-width: 320px; display: block; line-height: 1.3;">
                                Pastikan wajah terlihat jelas, menghadap ke kamera, dan berada di area dengan pencahayaan yang cukup.
                            </small>
                        </div>
                    </div>

                    <button type="submit" class="chip-btn chip-btn-blue" style="width: auto;">Simpan Perubahan</button>
                </form>
            </div>
        </main>
    </div>

    <style>
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        /* Toast slide in/out */
        .toast-container {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 100000;
            display: flex;
            flex-direction: column;
            gap: 10px;
            width: calc(100% - 32px);
            max-width: 400px;
        }
        .custom-toast {
            background: white;
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 13px;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideDownFade 0.4s cubic-bezier(0.16, 1, 0.3, 1) forwards, slideUpFade 0.4s cubic-bezier(0.16, 1, 0.3, 1) 3.5s forwards;
            font-weight: 600;
            border: 1px solid #e4e7e9;
        }
        .custom-toast.toast-success {
            background: #ecfdf5;
            color: #065f46;
            border-left-color: #10b981;
        }
        .custom-toast.toast-error {
            background: #fef2f2;
            color: #991b1b;
            border-left-color: #ef4444;
        }
        @keyframes slideDownFade {
            from { transform: translate(0, -30px); opacity: 0; }
            to { transform: translate(0, 0); opacity: 1; }
        }
        @keyframes slideUpFade {
            from { transform: translate(0, 0); opacity: 1; }
            to { transform: translate(0, -30px); opacity: 0; }
        }
    </style>
    <script>
        // Custom Toast Helper
        function showToast(message, type = 'success') {
            let container = document.querySelector('.toast-container');
            if (!container) {
                container = document.createElement('div');
                container.className = 'toast-container';
                document.body.appendChild(container);
            }
            const toast = document.createElement('div');
            toast.className = `custom-toast toast-${type}`;
            
            const icon = type === 'success' ? 'OK' : '!';
            toast.innerHTML = `<span style="font-size: 16px; margin-right: 4px;">${icon}</span> <span>${message}</span>`;
            container.appendChild(toast);
            setTimeout(() => {
                toast.remove();
            }, 4000);
        }

        // Custom Modal Helpers
        function showCustomAlert(title, message, type = 'info') {
            const modal = document.getElementById('customAlertModal');
            const titleEl = document.getElementById('modalTitle');
            const msgEl = document.getElementById('modalMessage');
            const iconContainer = document.getElementById('modalIconContainer');
            
            titleEl.textContent = title;
            msgEl.textContent = message;
            
            if (type === 'error') {
                iconContainer.style.background = '#fef2f2';
                iconContainer.style.color = '#ef4444';
                iconContainer.innerHTML = '!';
            } else if (type === 'success') {
                iconContainer.style.background = '#ecfdf5';
                iconContainer.style.color = '#10b981';
                iconContainer.innerHTML = 'OK';
            } else {
                iconContainer.style.background = '#eff6ff';
                iconContainer.style.color = '#3b82f6';
                iconContainer.innerHTML = 'ℹ';
            }
            
            modal.style.display = 'flex';
        }

        function closeCustomModal() {
            document.getElementById('customAlertModal').style.display = 'none';
        }

        function handleProfileSubmit() {
            const form = document.getElementById('profileForm');
            if (form) {
                const btn = form.querySelector('button[type="submit"]');
                if (btn) {
                    setTimeout(() => {
                        btn.disabled = true;
                        btn.innerHTML = 'Memproses...';
                    }, 50);
                }
            }
            return true;
        }

        // Photo Preview Function (with automatic client-side compression)
        function previewPhoto(input) {
            const preview = document.getElementById('photoPreview');
            if (input.files && input.files[0]) {
                const file = input.files[0];
                const reader = new FileReader();
                reader.onload = function (e) {
                    const imgElement = new Image();
                    imgElement.src = e.target.result;
                    imgElement.onload = function() {
                        const canvas = document.createElement('canvas');
                        const MAX_WIDTH = 800;
                        const MAX_HEIGHT = 800;
                        let width = imgElement.width;
                        let height = imgElement.height;

                        if (width > height) {
                            if (width > MAX_WIDTH) { height *= MAX_WIDTH / width; width = MAX_WIDTH; }
                        } else {
                            if (height > MAX_HEIGHT) { width *= MAX_HEIGHT / height; height = MAX_HEIGHT; }
                        }

                        canvas.width = width;
                        canvas.height = height;
                        const ctx = canvas.getContext('2d', { willReadFrequently: true });
                        ctx.drawImage(imgElement, 0, 0, width, height);

                        const compressedBase64 = canvas.toDataURL('image/jpeg', 0.75);
                        preview.innerHTML = '<img src="' + compressedBase64 + '" alt="Preview" class="preview-image">';
                        document.getElementById('profilePhotoBase64Input').value = compressedBase64;
                    };
                };
                reader.readAsDataURL(file);
            }
        }

        // Face Recognition Reference processing
        let modelsLoaded = false;

        function updateFaceButtonStatus() {
            const btn = document.getElementById('takeFacePhotoBtn');
            if (btn) {
                if (modelsLoaded) {
                    btn.textContent = "Ambil Foto Wajah (Ready)";
                    btn.style.opacity = '1';
                    btn.style.cursor = 'pointer';
                } else {
                    btn.textContent = "Menyiapkan Kamera Wajah...";
                    btn.style.opacity = '0.7';
                    btn.style.cursor = 'not-allowed';
                }
            }
        }

        function triggerFaceInput() {
            if (typeof faceapi === 'undefined' || !modelsLoaded) {
                showToast("Mohon tunggu sebentar, model verifikasi wajah sedang disiapkan di latar belakang...", "error");
                return;
            }
            document.getElementById('faceInput').click();
        }

        async function loadFaceModels() {
            if (!modelsLoaded) {
                if (typeof faceapi === 'undefined') return;
                const modelUrl = 'https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.12/model';
                await faceapi.nets.ssdMobilenetv1.loadFromUri(modelUrl);
                await faceapi.nets.faceLandmark68Net.loadFromUri(modelUrl);
                await faceapi.nets.faceRecognitionNet.loadFromUri(modelUrl);
                modelsLoaded = true;
                updateFaceButtonStatus();
            }
        }

        async function processFaceReference(event) {
            const input = event.target;
            if (!input.files || !input.files[0]) return;

            const file = input.files[0];
            const facePreviewContainer = document.getElementById('facePreviewContainer');
            const facePlaceholder = document.getElementById('facePlaceholder');
            const facePreviewImg = document.getElementById('facePreviewImg');
            const faceLoadingSpinner = document.getElementById('faceLoadingSpinner');
            const faceStatusBadge = document.getElementById('faceStatusBadge');
            const faceDescriptorInput = document.getElementById('faceDescriptorInput');

            // Show spinner and hide others
            faceLoadingSpinner.style.display = 'inline-flex';
            facePlaceholder.style.display = 'none';
            facePreviewImg.style.display = 'none';

            // Disable submit button during processing
            const submitBtn = document.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;

            // Remove any existing canvas overlays
            const existingCanvas = facePreviewContainer.querySelector('canvas');
            if (existingCanvas) existingCanvas.remove();

            try {
                // Read file as base64
                const reader = new FileReader();
                reader.onload = async function(e) {
                    const imgElement = new Image();
                    imgElement.src = e.target.result;
                    imgElement.onload = async function() {
                        try {
                            // Check if faceapi is loaded
                            if (typeof faceapi === 'undefined') {
                                showCustomAlert('Error', 'Library Face Detection gagal dimuat. Silakan periksa koneksi internet Anda.', 'error');
                                resetFaceInput();
                                return;
                            }

                            // Load models if not loaded
                            await loadFaceModels();

                            // Process the image: resize using a canvas if it's too large
                            const canvas = document.createElement('canvas');
                            const MAX_WIDTH = 600;
                            const MAX_HEIGHT = 600;
                            let width = imgElement.width;
                            let height = imgElement.height;

                            if (width > height) {
                                if (width > MAX_WIDTH) { height *= MAX_WIDTH / width; width = MAX_WIDTH; }
                            } else {
                                if (height > MAX_HEIGHT) { width *= MAX_HEIGHT / height; height = MAX_HEIGHT; }
                            }
                            canvas.width = width;
                            canvas.height = height;
                            const ctx = canvas.getContext('2d', { willReadFrequently: true });
                            ctx.drawImage(imgElement, 0, 0, width, height);

                            // Detect face and extract descriptor
                            const detection = await faceapi.detectSingleFace(canvas)
                                .withFaceLandmarks()
                                .withFaceDescriptor();

                            faceLoadingSpinner.style.display = 'none';

                            if (!detection) {
                                showCustomAlert('Wajah Tidak Terdeteksi', 'Wajah tidak terdeteksi! Silakan ambil foto selfie ulang dengan pencahayaan yang cukup.', 'error');
                                resetFaceInput();
                                return;
                            }

                            // Success! Store descriptor
                            const descriptorArray = Array.from(detection.descriptor);
                            faceDescriptorInput.value = JSON.stringify(descriptorArray);

                            // Set preview image source to the compressed canvas image
                            const compressedDataUrl = canvas.toDataURL('image/jpeg', 0.85);
                            document.getElementById('pendingFacePhotoInput').value = compressedDataUrl;
                            facePreviewImg.onload = function() {
                                // Clear onload handler
                                facePreviewImg.onload = null;

                                // Remove any existing canvas overlays
                                const existingCanvas = facePreviewContainer.querySelector('canvas');
                                if (existingCanvas) existingCanvas.remove();

                                // Create canvas overlay to show bounding box on face
                                const displaySize = { width: 140, height: 140 };
                                const overlayCanvas = faceapi.createCanvasFromMedia(facePreviewImg);
                                overlayCanvas.style.position = 'absolute';
                                overlayCanvas.style.top = '0';
                                overlayCanvas.style.left = '0';
                                overlayCanvas.style.width = '100%';
                                overlayCanvas.style.height = '100%';
                                overlayCanvas.style.pointerEvents = 'none';
                                facePreviewContainer.appendChild(overlayCanvas);

                                // Match dimensions and draw
                                const resizedDetections = faceapi.resizeResults(detection, displaySize);
                                const box = resizedDetections.detection.box;
                                const drawCtx = overlayCanvas.getContext('2d', { willReadFrequently: true });
                                drawCtx.strokeStyle = '#10b981';
                                drawCtx.lineWidth = 3;
                                drawCtx.strokeRect(box.x, box.y, box.width, box.height);

                                // Update status badge
                                faceStatusBadge.innerHTML = '<span style="color: #15803d; background: #dcfce7; border: 1px solid #bbf7d0; display: inline-flex; align-items: center; justify-content: center; padding: 0.25rem 0.75rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600;">✓ Wajah Siap Disimpan</span>';
                                
                                // Re-enable submit button
                                const submitBtn = document.querySelector('button[type="submit"]');
                                if (submitBtn) submitBtn.disabled = false;
                            };
                            facePreviewImg.src = compressedDataUrl;
                            facePreviewImg.style.display = 'block';
                        } catch (err) {
                            console.error(err);
                            showCustomAlert('Error', 'Gagal memproses gambar: ' + err.message, 'error');
                            resetFaceInput();
                        }
                    };
                };
                reader.readAsDataURL(file);
            } catch (err) {
                console.error(err);
                showCustomAlert('Error', 'Gagal memproses file.', 'error');
                resetFaceInput();
            }
        }

        function resetFaceInput() {
            document.getElementById('faceInput').value = '';
            document.getElementById('faceDescriptorInput').value = '';
            document.getElementById('pendingFacePhotoInput').value = '';
            document.getElementById('faceLoadingSpinner').style.display = 'none';
            document.getElementById('facePlaceholder').style.display = 'flex';
            document.getElementById('facePreviewImg').style.display = 'none';
            document.getElementById('facePreviewImg').src = '#';
            
            // Re-enable submit button
            const submitBtn = document.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = false;

            const canvas = document.getElementById('facePreviewContainer').querySelector('canvas');
            if (canvas) canvas.remove();

            const hasPending = <?= !empty($user['pending_face_descriptor']) ? 'true' : 'false' ?>;
            const hasDescriptor = <?= !empty($user['face_descriptor']) ? 'true' : 'false' ?>;
            const faceStatusBadge = document.getElementById('faceStatusBadge');
            if (hasPending) {
                faceStatusBadge.innerHTML = '<span style="color: #d97706; background: #fef3c7; border: 1px solid #fde68a; display: inline-flex; align-items: center; justify-content: center; padding: 0.25rem 0.75rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600;">⌛ Pendaftaran Wajah Menunggu Persetujuan</span>';
            } else if (hasDescriptor) {
                faceStatusBadge.innerHTML = '<span style="color: #15803d; background: #dcfce7; border: 1px solid #bbf7d0; display: inline-flex; align-items: center; justify-content: center; padding: 0.25rem 0.75rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600;">Wajah Referensi Terdaftar</span>';
            } else {
                faceStatusBadge.innerHTML = '<span style="color: #b91c1c; background: #fee2e2; border: 1px solid #fecaca; display: inline-flex; align-items: center; justify-content: center; padding: 0.25rem 0.75rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600;">Wajah Referensi Belum Terdaftar</span>';
            }
        }

        // Sidebar Toggle Functionality
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        const dashboardLayout = document.querySelector('.dashboard-layout');

        // Check localStorage for sidebar state
        const sidebarState = localStorage.getItem('sidebarCollapsed');
        if (sidebarState === 'true') {
            dashboardLayout.classList.add('sidebar-collapsed');
            sidebarToggle.classList.add('active');
        }

        // Toggle sidebar on button click
        sidebarToggle.addEventListener('click', function () {
            dashboardLayout.classList.toggle('sidebar-collapsed');
            sidebarToggle.classList.toggle('active');

            // Save state to localStorage
            const isCollapsed = dashboardLayout.classList.contains('sidebar-collapsed');
            localStorage.setItem('sidebarCollapsed', isCollapsed);
        });

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function (event) {
            if (window.innerWidth <= 768) {
                if (!sidebar.contains(event.target) && !sidebarToggle.contains(event.target)) {
                    if (!dashboardLayout.classList.contains('sidebar-collapsed')) {
                        dashboardLayout.classList.add('sidebar-collapsed');
                        sidebarToggle.classList.add('active');
                        localStorage.setItem('sidebarCollapsed', 'true');
                    }
                }
            }
        });

        window.addEventListener('load', function () {
            updateFaceButtonStatus();
            // Preload faceapi models eagerly in background
            if (typeof faceapi !== 'undefined') {
                loadFaceModels().catch(err => {
                    console.error("Eager face models loading failed:", err);
                    showCustomAlert('Error', 'Gagal memuat model wajah: ' + err.message, 'error');
                });
            }

            // Sesi Keep-Alive Heartbeat (setiap 5 menit)
            setInterval(() => {
                fetch('../utils/keep_alive.php')
                    .then(response => response.json())
                    .then(data => {
                        console.log("Session Keep-Alive status:", data.status);
                    })
                    .catch(err => {
                        console.warn("Session Keep-Alive failed:", err);
                    });
            }, 300000);
        });
    </script>

    <!-- Custom Confirmation / Alert Modal -->
    <div id="customAlertModal" style="display: none; position: fixed; inset: 0; background: rgba(15,23,42,0.6);  z-index: 110000; align-items: center; justify-content: center; padding: 1rem;">
        <div style="background: white; border-radius: 12px; padding: 24px; max-width: 360px; width: 100%; text-align: center; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1), 0 10px 10px -5px rgba(0,0,0,0.04); font-family: 'Plus Jakarta Sans', sans-serif;">
            <div id="modalIconContainer" style="width: 56px; height: 56px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px; font-size: 24px;"></div>
            <h3 id="modalTitle" style="margin-bottom: 8px; font-size: 16px; font-weight: 700; color: #1e293b;">Pemberitahuan</h3>
            <p id="modalMessage" style="font-size: 13px; color: #64748b; margin-bottom: 20px; line-height: 1.5;"></p>
            <button onclick="closeCustomModal()" style="width: 100%; background: #1b6c80; color: white; border: none; padding: 10px 16px; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: 13px; transition: background 0.2s;">Tutup</button>
        </div>
    </div>
</body>

</html>



