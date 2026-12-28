<?php
require_once '../config.php';
require_once '../functions.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

if ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'guru') {
    header("Location: ../unauthorized.php");
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get student ID from URL
$student_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$student_id) {
    header("Location: dashboard.php");
    exit();
}

// Fetch student details
$stmt = $laporanPdo->prepare("SELECT id, full_name, username, profile_photo as photo, assigned_class as class FROM users WHERE id = ? AND role = 'siswa'");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header("Location: dashboard.php");
    exit();
}

// Access restrict: If guru, student must be in same class
if ($_SESSION['role'] === 'guru') {
    $guruClass = getGuruClass($_SESSION['user_id']);
    // If student has no class or different class, deny access
    $studentClass = isset($student['class']) ? $student['class'] : null;

    if (!$guruClass || $studentClass !== $guruClass) {
        // Redirect to dashboard with error? or just dashboard.
        header("Location: dashboard.php");
        exit();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_summary' && isset($_POST['summary_id'])) {
    if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'guru')) {
        header("Location: ../login.php");
        exit();
    }
    // CSRF token validation
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error_message = "Token CSRF tidak valid.";
    } else {
        $delete_summary_id = filter_var($_POST['summary_id'], FILTER_VALIDATE_INT);
        if ($delete_summary_id) {
            try {
                $stmt = $pdo->prepare("DELETE FROM summaries WHERE id = ? AND user_id = ?");
                $stmt->execute([$delete_summary_id, $student_id]);
                header("Location: view_student.php?id=" . $student_id . "&message=" . urlencode("Rangkuman berhasil dihapus."));
                exit();
            } catch (Exception $e) {
                $error_message = "Gagal menghapus rangkuman.";
            }
        } else {
            $error_message = "ID rangkuman tidak valid.";
        }
    }
}

// Fetch student's summaries
$stmt = $pdo->prepare("
    SELECT s.*, sub.name as subject_name 
    FROM summaries s 
    JOIN subjects sub ON s.subject_id = sub.id 
    WHERE s.user_id = ? 
    ORDER BY s.created_at DESC
");
$stmt->execute([$student_id]);
$summaries = $stmt->fetchAll();

// Get summary statistics
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_summaries,
        COUNT(DISTINCT subject_id) as unique_subjects,
        MAX(created_at) as last_submission
    FROM summaries 
    WHERE user_id = ?
");
$stmt->execute([$student_id]);
$stats = $stmt->fetch();

// Set page title
$pageTitle = "Detail Siswa - " . htmlspecialchars($student['full_name']);

// Set header action button
$headerAction = '
    <a href="dashboard.php" class="btn btn-outline-primary btn-sm">
        <i class="fas fa-arrow-left me-md-1"></i> <span class="d-none d-md-inline">Kembali</span>
    </a>
';

// Include common header
require_once 'include_header.php';
?>

<style>
    .card {
        border: 1px solid #e4e7e9;
        border-radius: 10px;
        box-shadow: none;
        transition: none;
        margin-bottom: 1.25rem;
        background-color: #ffffff;
    }

    .card:hover {
        transform: none;
        box-shadow: none;
    }

    .card-header {
        background-color: #ffffff;
        border-bottom: 1px solid #eff1f2;
        font-weight: 600;
        padding: 0.9rem 1.25rem;
        border-radius: 10px 10px 0 0 !important;
    }

    .stats-strip {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        background: #ffffff;
        border: 1px solid #e4e7e9;
        border-radius: 10px;
        margin-bottom: 1.25rem;
        overflow: hidden;
    }

    .stats-strip-cell {
        padding: 1rem 1.25rem;
        border-right: 1px solid #e4e7e9;
        text-align: left;
    }

    .stats-strip-cell:last-child {
        border-right: none;
    }

    .stats-strip-label {
        font-size: 0.8125rem;
        color: #595d60;
        font-weight: 500;
        margin-bottom: 0.25rem;
    }

    .stats-strip-value {
        font-size: 1.75rem;
        font-weight: 500;
        color: #131416;
        line-height: 1.15;
        letter-spacing: -0.02em;
        font-variant-numeric: tabular-nums;
    }

    .profile-row {
        display: flex;
        align-items: center;
        gap: 1rem;
        padding: 1.15rem 1.25rem;
    }

    .profile-image {
        width: 56px;
        height: 56px;
        object-fit: cover;
        border-radius: 50%;
        border: 1px solid #e4e7e9;
        flex-shrink: 0;
    }

    .profile-monogram {
        width: 56px;
        height: 56px;
        border-radius: 50%;
        background: #e6f1f4;
        color: #134e5c;
        border: 1px solid #b8d8e0;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        font-size: 1.125rem;
        flex-shrink: 0;
    }

    .profile-info h3 {
        font-size: 1.125rem;
        font-weight: 600;
        color: #131416;
        margin: 0 0 0.2rem 0;
    }

    .profile-meta {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.8125rem;
        color: #595d60;
        flex-wrap: wrap;
    }

    .role-chip {
        display: inline-flex;
        align-items: center;
        padding: 0.15rem 0.55rem;
        border-radius: 999px;
        background: #e6f1f4;
        color: #134e5c;
        border: 1px solid #b8d8e0;
        font-size: 0.75rem;
        font-weight: 500;
    }

    .summary-preview {
        cursor: pointer;
        color: #131416;
        font-size: 0.8125rem;
    }

    .summary-preview:hover {
        color: #1b6c80;
        text-decoration: underline;
    }

    .btn-delete-row {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border-radius: 6px;
        border: 1px solid #fecaca;
        background: #ffedea;
        color: #831c1e;
        cursor: pointer;
    }

    .btn-delete-row:hover {
        background: #fdd8d2;
    }

    @media (max-width: 576px) {
        .stats-strip {
            grid-template-columns: 1fr;
        }
        .stats-strip-cell {
            border-right: none;
            border-bottom: 1px solid #e4e7e9;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.75rem 1rem;
        }
        .stats-strip-cell:last-child {
            border-bottom: none;
        }
        .stats-strip-label {
            margin-bottom: 0;
        }
        .stats-strip-value {
            font-size: 1.25rem;
        }
    }
</style>

<!-- Back Button Removed (Moved to Header) -->

<div class="container py-2">
    <!-- Error Message -->
    <?php if (isset($error_message)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo htmlspecialchars($error_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Success Message -->
    <?php if (isset($_GET['message'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo htmlspecialchars($_GET['message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Student Profile -->
    <div class="card">
        <div class="profile-row">
            <?php
            $photoFilename = isset($student['photo']) ? trim($student['photo']) : '';
            $photoPath = $photoFilename ? '../../laporan_harian/uploads/profile/' . basename($photoFilename) : '';
            $absolutePath = $photoFilename ? __DIR__ . '/../../laporan_harian/uploads/profile/' . basename($photoFilename) : '';
            $hasLocalPhoto = ($photoFilename && is_file($absolutePath));
            $initials = strtoupper(substr(trim($student['full_name']), 0, 2));
            ?>
            <?php if ($hasLocalPhoto): ?>
                <img src="<?php echo htmlspecialchars($photoPath); ?>" class="profile-image"
                    alt="<?php echo htmlspecialchars($student['full_name']); ?>">
            <?php else: ?>
                <div class="profile-monogram" aria-hidden="true"><?php echo htmlspecialchars($initials); ?></div>
            <?php endif; ?>

            <div class="profile-info">
                <h3><?php echo htmlspecialchars($student['full_name']); ?></h3>
                <div class="profile-meta">
                    <span class="role-chip">Siswa</span>
                    <?php if (!empty($student['class'])): ?>
                        <span>· Kelas <?php echo htmlspecialchars($student['class']); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($student['username'])): ?>
                        <span>· @<?php echo htmlspecialchars($student['username']); ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistics Strip (Flat divided container, zero icon boxes & uppercase micro-labels) -->
    <div class="stats-strip" role="region" aria-label="Statistik rangkuman siswa">
        <div class="stats-strip-cell">
            <div class="stats-strip-label">Total rangkuman</div>
            <div class="stats-strip-value"><?php echo (int) $stats['total_summaries']; ?></div>
        </div>
        <div class="stats-strip-cell">
            <div class="stats-strip-label">Mata pelajaran</div>
            <div class="stats-strip-value"><?php echo (int) $stats['unique_subjects']; ?></div>
        </div>
        <div class="stats-strip-cell">
            <div class="stats-strip-label">Terakhir mengirim</div>
            <div class="stats-strip-value">
                <?php echo $stats['last_submission'] ? date('d/m/Y', strtotime($stats['last_submission'])) : '-'; ?>
            </div>
        </div>
    </div>

    <!-- Summaries List -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0" style="font-size: 0.9375rem; font-weight: 600; color: #131416;">
                Daftar rangkuman
            </h5>
            <span style="font-size: 0.8125rem; color: #595d60; font-variant-numeric: tabular-nums;">
                <?php echo count($summaries); ?> entri
            </span>
        </div>
        <div class="card-body p-0">
            <?php if (empty($summaries)): ?>
                <div class="text-center py-5">
                    <h6 style="color: #131416; font-weight: 600;">Belum ada rangkuman</h6>
                    <p style="color: #595d60; font-size: 0.8125rem; margin-bottom: 0;">Siswa ini belum membuat rangkuman literasi atau numerasi.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0" style="font-size: 0.8125rem;">
                        <thead>
                            <tr>
                                <th width="50">No</th>
                                <th>Mata pelajaran</th>
                                <th>Materi</th>
                                <th>Isi rangkuman</th>
                                <th>Tanggal dibuat</th>
                                <th width="72" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($summaries as $index => $summary): ?>
                                <tr>
                                    <td style="font-variant-numeric: tabular-nums; color: #595d60;"><?php echo $index + 1; ?></td>
                                    <td style="font-weight: 500; color: #131416; white-space: nowrap;">
                                        <?php echo htmlspecialchars($summary['subject_name']); ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($summary['materi'] ?? '-'); ?></td>
                                    <td>
                                        <div class="summary-preview" role="button" tabindex="0"
                                            data-subject-name="<?php echo htmlspecialchars($summary['subject_name']); ?>"
                                            data-materi="<?php echo htmlspecialchars($summary['materi'] ?? ''); ?>"
                                            data-created-at="<?php echo date('d/m/Y H:i', strtotime($summary['created_at'])); ?>"
                                            data-updated-at="<?php echo date('d/m/Y H:i', strtotime($summary['updated_at'])); ?>"
                                            data-content="<?php echo htmlspecialchars($summary['content']); ?>">
                                            <?php echo htmlspecialchars(mb_strimwidth(strip_tags($summary['content']), 0, 100, '…', 'UTF-8')); ?>
                                        </div>
                                    </td>
                                    <td style="font-variant-numeric: tabular-nums; color: #595d60; white-space: nowrap;">
                                        <?php echo date('d/m/Y', strtotime($summary['created_at'])); ?>
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn-delete-row js-delete-summary"
                                            title="Hapus rangkuman"
                                            aria-label="Hapus rangkuman"
                                            data-summary-id="<?php echo (int) $summary['id']; ?>"
                                            data-summary-label="<?php echo htmlspecialchars($summary['subject_name'] . ' — ' . ($summary['materi'] ?? '-')); ?>">
                                            <i class="fas fa-trash-alt" aria-hidden="true"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Single reusable modal for delete confirmation (outside .card so no stacking-context flicker) -->
<div class="modal fade" id="deleteSummaryModal" tabindex="-1" aria-labelledby="deleteSummaryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border: 1px solid #e4e7e9; border-radius: 10px; box-shadow: 0 16px 40px rgba(0,0,0,0.16);">
            <div class="modal-header" style="border-bottom: 1px solid #eff1f2; padding: 1rem 1.25rem;">
                <h5 class="modal-title" id="deleteSummaryModalLabel" style="font-size: 1rem; font-weight: 600; color: #131416;">
                    Hapus rangkuman?
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" style="padding: 1.15rem 1.25rem;">
                <p style="font-size: 0.875rem; color: #595d60; margin-bottom: 0.5rem;">
                    Rangkuman berikut akan dihapus permanen dan tidak dapat dikembalikan:
                </p>
                <p id="deleteSummaryLabel" style="font-size: 0.875rem; font-weight: 600; color: #131416; margin-bottom: 0;"></p>
            </div>
            <div class="modal-footer" style="border-top: 1px solid #eff1f2; padding: 0.75rem 1.25rem;">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <form method="POST" class="d-inline">
                    <input type="hidden" name="action" value="delete_summary">
                    <input type="hidden" name="summary_id" id="deleteSummaryId" value="">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <button type="submit" class="btn btn-sm" style="background: #c4242a; color: #ffffff; border: 1px solid #c4242a;">
                        Ya, Hapus
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Single reusable modal for viewing summary details -->
<div class="modal fade" id="summaryModal" tabindex="-1" aria-labelledby="summaryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border: 1px solid #e4e7e9; border-radius: 10px; box-shadow: 0 16px 40px rgba(0,0,0,0.16);">
            <div class="modal-header" style="border-bottom: 1px solid #eff1f2; padding: 1rem 1.25rem;">
                <h5 class="modal-title" id="summaryModalLabel" style="font-size: 1rem; font-weight: 600; color: #131416;">
                    <span id="modalSubjectName"></span> — <span id="modalMateri"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" style="padding: 1.15rem 1.25rem;">
                <div class="d-flex justify-content-between mb-3" style="font-size: 0.75rem; color: #595d60; font-variant-numeric: tabular-nums;">
                    <span>Dibuat: <strong id="modalCreatedAt" style="color: #131416;"></strong></span>
                    <span>Diubah: <strong id="modalUpdatedAt" style="color: #131416;"></strong></span>
                </div>
                <div class="p-3 rounded" id="modalContent" style="background: #f4f6f8; border: 1px solid #e4e7e9; font-size: 0.875rem; color: #131416;">
                </div>
            </div>
            <div class="modal-footer" style="border-top: 1px solid #eff1f2; padding: 0.75rem 1.25rem;">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var summaryModalEl = document.getElementById('summaryModal');
        var deleteModalEl = document.getElementById('deleteSummaryModal');
        var summaryModal = new bootstrap.Modal(summaryModalEl);
        var deleteModal = new bootstrap.Modal(deleteModalEl);

        document.querySelectorAll('.js-delete-summary').forEach(function (btn) {
            btn.addEventListener('click', function () {
                document.getElementById('deleteSummaryId').value = this.getAttribute('data-summary-id');
                document.getElementById('deleteSummaryLabel').textContent = this.getAttribute('data-summary-label');
                deleteModal.show();
            });
        });

        document.querySelectorAll('.summary-preview').forEach(function (preview) {
            preview.addEventListener('click', function () {
                document.getElementById('modalSubjectName').textContent = this.getAttribute('data-subject-name');
                document.getElementById('modalMateri').textContent = this.getAttribute('data-materi');
                document.getElementById('modalCreatedAt').textContent = this.getAttribute('data-created-at');
                document.getElementById('modalUpdatedAt').textContent = this.getAttribute('data-updated-at');
                var rawHtml = this.getAttribute('data-content') || '';
                var tmpDiv = document.createElement('div');
                tmpDiv.innerHTML = rawHtml;
                tmpDiv.querySelectorAll('script, iframe, object, embed').forEach(function (el) { el.remove(); });
                tmpDiv.querySelectorAll('*').forEach(function (el) {
                    Array.from(el.attributes).forEach(function (attr) {
                        if (attr.name.toLowerCase().startsWith('on')) {
                            el.removeAttribute(attr.name);
                        }
                    });
                });
                document.getElementById('modalContent').innerHTML = tmpDiv.innerHTML;
                summaryModal.show();
            });
            preview.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    this.click();
                }
            });
        });
    });
</script>

<?php
require_once 'footer.php';
?>