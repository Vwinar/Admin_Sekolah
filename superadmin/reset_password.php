<?php
define('SUPERADMIN_ROOT', './');
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/superadmin_db.php';
require_once __DIR__ . '/../config/tenant.php';
require_once __DIR__ . '/includes/layout_shell.php';

$success    = '';
$error      = '';
$users_list = [];

// Ambil semua user dari semua sekolah aktif
$schools = $sadb->query("SELECT * FROM schools WHERE status='active' ORDER BY school_name")->fetchAll();

foreach ($schools as $s) {
    $db_path = get_school_db_path($s['school_code'], 'laporan');
    if (!file_exists($db_path)) continue;
    try {
        $udb   = new PDO('sqlite:' . $db_path);
        $udb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $users = $udb->query("SELECT id, username, full_name, role FROM users ORDER BY role, full_name")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($users as $u) {
            $users_list[] = array_merge($u, [
                'school_code' => $s['school_code'],
                'school_name' => $s['school_name'],
                'db_path'     => $db_path,
            ]);
        }
    } catch (Exception $e) {}
}

// Juga tampilkan user dari DB default (single-tenant lama) jika ada
$default_path = get_school_db_path('default', 'laporan');
if (file_exists($default_path)) {
    try {
        $udb   = new PDO('sqlite:' . $default_path);
        $users = $udb->query("SELECT id, username, full_name, role FROM users ORDER BY role, full_name")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($users as $u) {
            $users_list[] = array_merge($u, [
                'school_code' => 'default',
                'school_name' => 'Data Lama (Default)',
                'db_path'     => $default_path,
            ]);
        }
    } catch (Exception $e) {}
}

// === HANDLE RESET PASSWORD ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    $action = $_POST['action'] ?? '';

    if ($action === 'reset_password') {
        $school_code = trim($_POST['school_code'] ?? '');
        $user_id     = (int)($_POST['user_id'] ?? 0);
        $new_pass    = trim($_POST['new_password'] ?? '');
        $confirm     = trim($_POST['confirm_password'] ?? '');

        if (!$new_pass || strlen($new_pass) < 6) {
            $error = 'Password minimal 6 karakter.';
        } elseif ($new_pass !== $confirm) {
            $error = 'Konfirmasi password tidak cocok.';
        } else {
            if ($school_code !== 'default' && !preg_match(SCHOOL_ID_PATTERN, $school_code)) {
                $error = 'Kode sekolah tidak valid.';
            } else {
                $db_path = get_school_db_path($school_code, 'laporan');
                if (!file_exists($db_path)) {
                    $error = 'Database sekolah tidak ditemukan.';
                } else {
                    try {
                        $udb  = new PDO('sqlite:' . $db_path);
                        $udb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                        $stmt = $udb->prepare("SELECT username, full_name FROM users WHERE id = ?");
                        $stmt->execute([$user_id]);
                        $target = $stmt->fetch(PDO::FETCH_ASSOC);

                        if (!$target) {
                            $error = 'User tidak ditemukan.';
                        } else {
                            $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
                            $udb->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hashed, $user_id]);

                            // Cabut token Remember Me lama milik user tersebut
                            try {
                                $sadb->prepare("DELETE FROM remember_tokens WHERE user_type = 'tenant' AND school_code = ? AND user_id = ?")
                                    ->execute([$school_code === 'default' ? null : $school_code, $user_id]);
                            } catch (Exception $e) {}

                            $school_row = $sadb->prepare("SELECT id FROM schools WHERE school_code = ?");
                            $school_row->execute([$school_code]);
                            $school_row = $school_row->fetch();
                            $sadb->prepare("INSERT INTO school_activity_log (school_id, action, details, ip_address) VALUES (?, 'password_reset', ?, ?)")
                                ->execute([
                                    $school_row['id'] ?? null,
                                    "Reset password user '{$target['username']}' ({$target['full_name']})",
                                    $_SERVER['REMOTE_ADDR'] ?? ''
                                ]);

                            $success = "Password untuk <strong>" . htmlspecialchars($target['full_name']) . "</strong> (<span class=\"mono\">" . htmlspecialchars($target['username']) . "</span>) di <strong>" .
                                        htmlspecialchars($school_code === 'default' ? 'Data Lama' : $school_code) .
                                        "</strong> berhasil direset.";
                        }
                    } catch (Exception $e) {
                        $error = 'Gagal reset: ' . htmlspecialchars($e->getMessage());
                    }
                }
            }
        }
    }

    if ($action === 'reset_superadmin') {
        $new_pass = trim($_POST['sa_new_password'] ?? '');
        $confirm  = trim($_POST['sa_confirm_password'] ?? '');

        if (!$new_pass || strlen($new_pass) < 8) {
            $error = 'Password superadmin minimal 8 karakter.';
        } elseif ($new_pass !== $confirm) {
            $error = 'Konfirmasi password tidak cocok.';
        } else {
            $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
            $sadb->prepare("UPDATE superadmins SET password = ? WHERE id = ?")
                 ->execute([$hashed, $_SESSION['superadmin_id']]);

            try {
                $sadb->prepare("DELETE FROM remember_tokens WHERE user_type = 'superadmin' AND user_id = ?")
                     ->execute([(int)$_SESSION['superadmin_id']]);
            } catch (Exception $e) {}

            $sadb->prepare("INSERT INTO school_activity_log (school_id, action, details, ip_address) VALUES (NULL, 'superadmin_password_change', ?, ?)")
                 ->execute(['Superadmin mengubah password sendiri', $_SERVER['REMOTE_ADDR'] ?? '']);

            $success = 'Password superadmin berhasil diperbarui dan sesi Remember Me lama telah dicabut.';
        }
    }
}

function role_pill(string $role): string {
    return match($role) {
        'admin' => '<span class="pill pill-accent">Admin</span>',
        'guru'  => '<span class="pill pill-neutral">Guru</span>',
        'siswa' => '<span class="pill pill-positive">Siswa</span>',
        default => '<span class="pill pill-neutral">—</span>',
    };
}

sa_render_head('Reset Password');
sa_render_shell_start('reset_password', 'Reset Password');
?>

<div class="page-header">
    <div class="page-header-text">
        <h1>Reset Password</h1>
        <p><?= count($users_list) ?> pengguna terdaftar lintas sekolah aktif. Pilih akun di kiri untuk mereset password.</p>
    </div>
</div>

<?php if ($success): ?>
<div class="notice notice-success">
    <i class="fas fa-circle-check"></i>
    <span><?= $success ?></span>
</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="notice notice-danger">
    <i class="fas fa-circle-exclamation"></i>
    <span><?= htmlspecialchars($error) ?></span>
</div>
<?php endif; ?>

<div class="grid-overview" style="grid-template-columns:minmax(0,1fr) 380px;">
    <!-- Kiri: Daftar Pengguna -->
    <section class="panel">
        <div class="panel-header">
            <div>
                <h2 class="panel-title">Daftar pengguna sekolah</h2>
                <p class="panel-subtitle">Klik baris pengguna untuk membuka formulir reset</p>
            </div>
        </div>
        <div style="padding:0 16px;">
            <div class="tabs-bar" style="margin-bottom:12px;">
                <button type="button" class="tab-item chip active" onclick="filterRole('all', this)">Semua</button>
                <button type="button" class="tab-item chip" onclick="filterRole('admin', this)">Admin</button>
                <button type="button" class="tab-item chip" onclick="filterRole('guru', this)">Guru</button>
                <button type="button" class="tab-item chip" onclick="filterRole('siswa', this)">Siswa</button>
            </div>
            <div class="search-box" style="width:100%;margin-bottom:12px;">
                <i class="fas fa-search"></i>
                <input type="text" class="input has-icon search-input" placeholder="Cari nama lengkap atau username..." oninput="filterUsers(this.value)">
            </div>
        </div>

        <div class="user-scroll" id="userList">
            <?php foreach ($users_list as $u):
                $av_class = match($u['role']) { 'admin' => 'av-admin', 'guru' => 'av-guru', 'siswa' => 'av-siswa', default => 'av-guru' };
                $initial  = strtoupper(substr($u['full_name'] ?: $u['username'], 0, 1));
            ?>
            <div class="user-item"
                 data-role="<?= htmlspecialchars($u['role']) ?>"
                 data-name="<?= htmlspecialchars(strtolower($u['full_name'])) ?>"
                 data-username="<?= htmlspecialchars(strtolower($u['username'])) ?>"
                 onclick="selectUser(
                     '<?= addslashes(htmlspecialchars($u['full_name'])) ?>',
                     '<?= addslashes($u['username']) ?>',
                     '<?= addslashes($u['role']) ?>',
                     '<?= addslashes($u['school_name']) ?>',
                     '<?= addslashes($u['school_code']) ?>',
                     <?= (int)$u['id'] ?>
                 )">
                <div class="avatar-circle <?= $av_class ?>"><?= htmlspecialchars($initial) ?></div>
                <div style="min-width:0;flex:1;">
                    <div class="cell-primary" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($u['full_name']) ?></div>
                    <div class="cell-secondary">
                        <span class="mono"><?= htmlspecialchars($u['username']) ?></span> · <?= htmlspecialchars($u['school_name']) ?>
                    </div>
                </div>
                <?= role_pill($u['role']) ?>
            </div>
            <?php endforeach; ?>
            <?php if (empty($users_list)): ?>
                <div class="empty-state">Belum ada pengguna terdaftar pada sekolah aktif.</div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Kanan: Reset User + Ubah Password Superadmin -->
    <aside style="display:flex;flex-direction:column;gap:20px;">
        <section class="panel">
            <div class="panel-header">
                <div>
                    <h2 class="panel-title">Reset password pengguna</h2>
                    <p class="panel-subtitle">Sesi Remember Me lama akan dicabut otomatis</p>
                </div>
            </div>
            <div class="panel-body">
                <div class="selected-user-display" id="selectedUserDisplay">
                    <div class="avatar-circle av-admin" id="selectedAvatar">?</div>
                    <div style="min-width:0;">
                        <div class="cell-primary" id="selectedName">—</div>
                        <div class="cell-secondary" id="selectedMeta">Belum dipilih</div>
                    </div>
                </div>

                <div class="empty-box" id="placeholderMsg">
                    Pilih salah satu pengguna pada daftar di sebelah kiri untuk mereset password.
                </div>

                <form method="POST" id="resetForm" style="display:none;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="school_code" id="f_school_code">
                    <input type="hidden" name="user_id" id="f_user_id">

                    <div class="field" style="margin-bottom:14px;">
                        <label class="field-label" for="f_display_username">Username</label>
                        <input type="text" class="input mono" id="f_display_username" readonly style="background:var(--raised);color:var(--muted);">
                    </div>

                    <div class="field" style="margin-bottom:14px;">
                        <label class="field-label" for="newPassword">Password baru</label>
                        <div class="pw-wrap">
                            <input type="password" name="new_password" id="newPassword" class="input" placeholder="Minimal 6 karakter" oninput="checkStrength(this.value)">
                            <button type="button" class="pw-toggle" onclick="togglePw('newPassword', this)" aria-label="Tampilkan password">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div class="pw-strength"><div class="pw-strength-fill" id="strengthBar"></div></div>
                        <div class="pw-strength-text" id="strengthText"></div>
                    </div>

                    <div class="field" style="margin-bottom:16px;">
                        <label class="field-label" for="confirmPassword">Konfirmasi password baru</label>
                        <div class="pw-wrap">
                            <input type="password" name="confirm_password" id="confirmPassword" class="input" placeholder="Ulangi password baru" oninput="checkMatch()">
                            <button type="button" class="pw-toggle" onclick="togglePw('confirmPassword', this)" aria-label="Tampilkan konfirmasi password">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div id="matchMsg" class="field-hint"></div>
                    </div>

                    <button type="submit" class="btn btn-danger-solid" style="width:100%;" id="submitBtn" disabled>
                        Reset Password Pengguna
                    </button>
                </form>
            </div>
        </section>

        <section class="panel">
            <div class="panel-header">
                <div>
                    <h2 class="panel-title">Ubah password superadmin</h2>
                    <p class="panel-subtitle">Minimal 8 karakter untuk akun Anda saat ini</p>
                </div>
            </div>
            <div class="panel-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reset_superadmin">

                    <div class="field" style="margin-bottom:14px;">
                        <label class="field-label" for="saNewPw">Password baru</label>
                        <div class="pw-wrap">
                            <input type="password" name="sa_new_password" id="saNewPw" class="input" placeholder="Minimal 8 karakter" required minlength="8">
                            <button type="button" class="pw-toggle" onclick="togglePw('saNewPw', this)" aria-label="Tampilkan password">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="field" style="margin-bottom:16px;">
                        <label class="field-label" for="saConfirmPw">Konfirmasi password</label>
                        <div class="pw-wrap">
                            <input type="password" name="sa_confirm_password" id="saConfirmPw" class="input" placeholder="Ulangi password baru" required minlength="8">
                            <button type="button" class="pw-toggle" onclick="togglePw('saConfirmPw', this)" aria-label="Tampilkan konfirmasi">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary" style="width:100%;">
                        Simpan Password Superadmin
                    </button>
                </form>
            </div>
        </section>
    </aside>
</div>

<?php sa_render_shell_end(['js/reset_password.js']); ?>
