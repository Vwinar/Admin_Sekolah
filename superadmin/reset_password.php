<?php
define('SUPERADMIN_ROOT', './');
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/superadmin_db.php';
require_once __DIR__ . '/../config/tenant.php';
require_once __DIR__ . '/includes/layout_shell.php';

$success    = '';
$error      = '';
$users_list = [];

// Ambil semua sekolah terdaftar (termasuk nonaktif/suspended agar tetap dapat dipulihkan)
$schools = $sadb->query("SELECT * FROM schools ORDER BY school_name")->fetchAll();

// === HANDLE POST ACTIONS ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    $action = $_POST['action'] ?? '';

    if ($action === 'reset_password') {
        $school_code  = trim($_POST['school_code'] ?? '');
        $user_id      = (int)($_POST['user_id'] ?? 0);
        $new_username = trim($_POST['new_username'] ?? '');
        $new_pass     = trim($_POST['new_password'] ?? '');
        $confirm      = trim($_POST['confirm_password'] ?? '');

        if ($new_username === '' || strlen($new_username) < 3 || preg_match('/\s/', $new_username)) {
            $error = 'Username minimal 3 karakter dan tidak boleh mengandung spasi.';
        } elseif ($new_pass !== '' && strlen($new_pass) < 6) {
            $error = 'Password baru minimal 6 karakter.';
        } elseif ($new_pass !== '' && $new_pass !== $confirm) {
            $error = 'Konfirmasi password tidak cocok.';
        } elseif ($school_code !== 'default' && !preg_match(SCHOOL_ID_PATTERN, $school_code)) {
            $error = 'Kode sekolah tidak valid.';
        } else {
            $db_path = get_school_db_path($school_code, 'laporan');
            if (!file_exists($db_path)) {
                $error = 'Database sekolah tidak ditemukan.';
            } else {
                $reservation = ['reserved_new' => false];
                try {
                    $udb  = new PDO('sqlite:' . $db_path);
                    $udb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                    $stmt = $udb->prepare("SELECT username, full_name, role FROM users WHERE id = ?");
                    $stmt->execute([$user_id]);
                    $target = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$target) {
                        $error = 'User tidak ditemukan.';
                    } else {
                        $old_username     = (string)$target['username'];
                        $username_changed = ($new_username !== $old_username);
                        $password_changed = ($new_pass !== '');

                        if (!$username_changed && !$password_changed) {
                            $error = 'Tidak ada perubahan. Ubah username atau isi password baru.';
                        } else {
                            $proceed = true;
                            if ($username_changed) {
                                $reservation = reserve_global_username($new_username, $school_code, $user_id);
                                if (!$reservation['ok']) {
                                    $error = $reservation['message'];
                                    $proceed = false;
                                }
                            }

                            if ($proceed) {
                                $udb->beginTransaction();
                                if ($username_changed && $password_changed) {
                                    $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
                                    $udb->prepare("UPDATE users SET username = ?, password = ? WHERE id = ?")
                                        ->execute([$new_username, $hashed, $user_id]);
                                } elseif ($username_changed) {
                                    $udb->prepare("UPDATE users SET username = ? WHERE id = ?")
                                        ->execute([$new_username, $user_id]);
                                } else {
                                    $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
                                    $udb->prepare("UPDATE users SET password = ? WHERE id = ?")
                                        ->execute([$hashed, $user_id]);
                                }
                                $udb->commit();

                                if ($username_changed) {
                                    finalize_global_username($new_username, $school_code, $user_id, $old_username);
                                    // Sinkronkan admin_username di tabel schools jika yang diubah adalah admin tercatat
                                    if ($school_code !== 'default') {
                                        $sadb->prepare("UPDATE schools SET admin_username = ? WHERE school_code = ? AND LOWER(admin_username) = LOWER(?)")
                                            ->execute([$new_username, $school_code, $old_username]);
                                    }
                                }

                                // Cabut token Remember Me lama milik user tersebut
                                try {
                                    $sadb->prepare("DELETE FROM remember_tokens WHERE user_type = 'tenant' AND school_code = ? AND user_id = ?")
                                        ->execute([$school_code === 'default' ? null : $school_code, $user_id]);
                                } catch (Exception $e) {}

                                $school_row = $sadb->prepare("SELECT id FROM schools WHERE school_code = ?");
                                $school_row->execute([$school_code]);
                                $school_row = $school_row->fetch();

                                $changes = [];
                                if ($username_changed) $changes[] = "username '{$old_username}' → '{$new_username}'";
                                if ($password_changed) $changes[] = "reset password";
                                $changeDesc = implode(' & ', $changes);

                                $sadb->prepare("INSERT INTO school_activity_log (school_id, action, details, ip_address) VALUES (?, 'password_reset', ?, ?)")
                                    ->execute([
                                        $school_row['id'] ?? null,
                                        "Pemulihan akun {$target['full_name']}: {$changeDesc}",
                                        $_SERVER['REMOTE_ADDR'] ?? ''
                                    ]);

                                $success = "Akun <strong>" . htmlspecialchars($target['full_name']) . "</strong> (<span class=\"mono\">" . htmlspecialchars($new_username) . "</span>) di <strong>" .
                                            htmlspecialchars($school_code === 'default' ? 'Data Lama' : $school_code) .
                                            "</strong> berhasil diperbarui (" . htmlspecialchars($changeDesc) . ").";
                            }
                        }
                    }
                } catch (Exception $e) {
                    if (isset($udb) && $udb->inTransaction()) {
                        $udb->rollBack();
                    }
                    if (!empty($reservation['reserved_new'])) {
                        release_global_username($new_username, $school_code, $user_id);
                    }
                    $error = 'Gagal memperbarui akun: ' . htmlspecialchars($e->getMessage());
                }
            }
        }
    }

    if ($action === 'create_school_admin') {
        $school_code    = trim($_POST['school_code'] ?? '');
        $admin_fullname = trim($_POST['admin_fullname'] ?? '');
        $admin_username = trim($_POST['admin_username'] ?? '');
        $admin_pass     = trim($_POST['admin_password'] ?? '');
        $admin_confirm  = trim($_POST['admin_confirm_password'] ?? '');

        if (!$school_code || !preg_match(SCHOOL_ID_PATTERN, $school_code)) {
            $error = 'Pilih sekolah tujuan yang valid.';
        } elseif ($admin_fullname === '' || $admin_username === '' || $admin_pass === '') {
            $error = 'Nama lengkap, username, dan password admin wajib diisi.';
        } elseif (strlen($admin_username) < 3 || preg_match('/\s/', $admin_username)) {
            $error = 'Username admin minimal 3 karakter dan tidak boleh mengandung spasi.';
        } elseif (strlen($admin_pass) < 6) {
            $error = 'Password admin minimal 6 karakter.';
        } elseif ($admin_pass !== $admin_confirm) {
            $error = 'Konfirmasi password admin tidak cocok.';
        } else {
            $stmtSchoolCheck = $sadb->prepare("SELECT id, school_name, admin_username FROM schools WHERE school_code = ?");
            $stmtSchoolCheck->execute([$school_code]);
            $schoolTarget = $stmtSchoolCheck->fetch();
            $db_path = get_school_db_path($school_code, 'laporan');

            if (!$schoolTarget || !file_exists($db_path)) {
                $error = 'Sekolah atau database sekolah tidak ditemukan.';
            } else {
                $reservation = reserve_global_username($admin_username, $school_code);
                if (!$reservation['ok']) {
                    $error = $reservation['message'];
                } else {
                    try {
                        $udb = new PDO('sqlite:' . $db_path);
                        $udb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                        $udb->beginTransaction();

                        $hashed = password_hash($admin_pass, PASSWORD_DEFAULT);
                        $stmtIns = $udb->prepare("INSERT INTO users (username, password, role, full_name) VALUES (?, ?, 'admin', ?)");
                        $stmtIns->execute([$admin_username, $hashed, $admin_fullname]);
                        $newAdminId = (int)$udb->lastInsertId();

                        $udb->commit();
                        finalize_global_username($admin_username, $school_code, $newAdminId);

                        // Perbarui schools.admin_username jika sebelumnya kosong atau admin lama sudah tidak ada
                        $shouldUpdateSchoolAdmin = empty($schoolTarget['admin_username']);
                        if (!$shouldUpdateSchoolAdmin) {
                            $chkOld = $udb->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = LOWER(?) AND role = 'admin'");
                            $chkOld->execute([$schoolTarget['admin_username']]);
                            if ((int)$chkOld->fetchColumn() === 0) {
                                $shouldUpdateSchoolAdmin = true;
                            }
                        }
                        if ($shouldUpdateSchoolAdmin) {
                            $sadb->prepare("UPDATE schools SET admin_username = ? WHERE id = ?")
                                ->execute([$admin_username, $schoolTarget['id']]);
                        }

                        $sadb->prepare("INSERT INTO school_activity_log (school_id, action, details, ip_address) VALUES (?, 'admin_recovery_created', ?, ?)")
                            ->execute([
                                $schoolTarget['id'],
                                "Buat akun admin pemulihan '{$admin_username}' ({$admin_fullname})",
                                $_SERVER['REMOTE_ADDR'] ?? ''
                            ]);

                        $success = "Akun admin baru <strong>" . htmlspecialchars($admin_fullname) . "</strong> (<span class=\"mono\">" . htmlspecialchars($admin_username) . "</span>) berhasil dibuat untuk <strong>" . htmlspecialchars($schoolTarget['school_name']) . "</strong>.";
                    } catch (Exception $e) {
                        if (isset($udb) && $udb->inTransaction()) {
                            $udb->rollBack();
                        }
                        if (!empty($reservation['reserved_new'])) {
                            release_global_username($admin_username, $school_code, 0);
                        }
                        $error = 'Gagal membuat akun admin baru: ' . htmlspecialchars($e->getMessage());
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

// Ambil semua user dari seluruh sekolah terdaftar (setelah POST agar langsung up-to-date)
foreach ($schools as $s) {
    $db_path = get_school_db_path($s['school_code'], 'laporan');
    if (!file_exists($db_path)) continue;
    try {
        $udb   = new PDO('sqlite:' . $db_path);
        $udb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $users = $udb->query("SELECT id, username, full_name, role FROM users ORDER BY role, full_name")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($users as $u) {
            $users_list[] = array_merge($u, [
                'school_code'   => $s['school_code'],
                'school_name'   => $s['school_name'],
                'school_status' => $s['status'] ?? 'active',
                'db_path'       => $db_path,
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
                'school_code'   => 'default',
                'school_name'   => 'Data Lama (Default)',
                'school_status' => 'active',
                'db_path'       => $default_path,
            ]);
        }
    } catch (Exception $e) {}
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
        <h1>Pemulihan Akun &amp; Reset Password</h1>
        <p><?= count($users_list) ?> pengguna terdaftar lintas sekolah. Edit username, reset password, atau buat akun admin pemulihan untuk sekolah.</p>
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

<style>
.reset-layout-grid {
    grid-template-columns: minmax(0, 1fr) 380px;
}
@media (max-width: 1024px) {
    .reset-layout-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
<div class="grid-overview reset-layout-grid">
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
                <input type="text" class="input has-icon search-input" placeholder="Cari nama lengkap, username, atau sekolah..." oninput="filterUsers(this.value)">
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
                 data-school="<?= htmlspecialchars(strtolower($u['school_name'])) ?>"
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
                        <span class="mono"><?= htmlspecialchars($u['username']) ?></span> · <?= htmlspecialchars($u['school_name']) ?><?php if (($u['school_status'] ?? 'active') !== 'active'): ?> <span class="pill pill-neutral" style="font-size:10px;padding:1px 6px;"><?= htmlspecialchars($u['school_status']) ?></span><?php endif; ?>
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
                    <h2 class="panel-title">Edit username &amp; reset password</h2>
                    <p class="panel-subtitle">Ubah username, password, atau keduanya. Sesi lama dicabut otomatis.</p>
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
                    Pilih salah satu pengguna pada daftar di sebelah kiri untuk mengedit username atau mereset password.
                </div>

                <form method="POST" id="resetForm" style="display:none;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="school_code" id="f_school_code">
                    <input type="hidden" name="user_id" id="f_user_id">

                    <div class="field" style="margin-bottom:14px;">
                        <label class="field-label" for="f_display_username">Username</label>
                        <input type="text" name="new_username" class="input mono" id="f_display_username" required autocomplete="off" placeholder="Minimal 3 karakter, tanpa spasi">
                        <div id="editUsernameMsg" class="field-hint"></div>
                    </div>

                    <div class="field" style="margin-bottom:14px;">
                        <label class="field-label" for="newPassword">Password baru (opsional jika hanya ubah username)</label>
                        <div class="pw-wrap">
                            <input type="password" name="new_password" id="newPassword" class="input" placeholder="Kosongkan jika tidak ubah password" oninput="checkStrength(this.value)">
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
                        Simpan Perubahan Akun
                    </button>
                </form>
            </div>
        </section>

        <section class="panel">
            <div class="panel-header">
                <div>
                    <h2 class="panel-title">Buat akun admin baru (pemulihan)</h2>
                    <p class="panel-subtitle">Jika admin sekolah terhapus atau terkunci, buat akun admin baru untuk sekolah tujuan</p>
                </div>
            </div>
            <div class="panel-body">
                <form method="POST" id="createAdminForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_school_admin">

                    <div class="field" style="margin-bottom:12px;">
                        <label class="field-label" for="createAdminSchool">Pilih sekolah</label>
                        <select name="school_code" id="createAdminSchool" class="select" style="width:100%;" required>
                            <option value="">-- Pilih Sekolah --</option>
                            <?php foreach ($schools as $scItem): ?>
                            <option value="<?= htmlspecialchars($scItem['school_code']) ?>">
                                <?= htmlspecialchars($scItem['school_name']) ?> (<?= htmlspecialchars($scItem['school_code']) ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field" style="margin-bottom:12px;">
                        <label class="field-label" for="createAdminFullname">Nama lengkap admin</label>
                        <input type="text" name="admin_fullname" id="createAdminFullname" class="input" placeholder="Contoh: Operator Sekolah" required>
                    </div>

                    <div class="field" style="margin-bottom:12px;">
                        <label class="field-label" for="createAdminUsername">Username admin baru</label>
                        <input type="text" name="admin_username" id="createAdminUsername" class="input mono" placeholder="Unik lintas sekolah" required autocomplete="off">
                        <div id="createAdminUsernameMsg" class="field-hint"></div>
                    </div>

                    <div class="field" style="margin-bottom:12px;">
                        <label class="field-label" for="createAdminPw">Password admin</label>
                        <div class="pw-wrap">
                            <input type="password" name="admin_password" id="createAdminPw" class="input" placeholder="Minimal 6 karakter" required minlength="6">
                            <button type="button" class="pw-toggle" onclick="togglePw('createAdminPw', this)" aria-label="Tampilkan password">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="field" style="margin-bottom:16px;">
                        <label class="field-label" for="createAdminConfirmPw">Konfirmasi password</label>
                        <div class="pw-wrap">
                            <input type="password" name="admin_confirm_password" id="createAdminConfirmPw" class="input" placeholder="Ulangi password admin" required minlength="6">
                            <button type="button" class="pw-toggle" onclick="togglePw('createAdminConfirmPw', this)" aria-label="Tampilkan konfirmasi">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary" style="width:100%;" id="createAdminBtn">
                        Buat Akun Admin Sekolah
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
