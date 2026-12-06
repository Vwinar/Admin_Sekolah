<?php
require_once '../config.php';
require_once '../functions.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'guru')) {
    header("Location: ../login.php");
    exit();
}

// Set page title
$pageTitle = "Dashboard - Sistem Laporan Resume";

// Fetch all students and their summaries
// Fetch all students and their summaries
// Connection to Laporan DB is $laporanPdo. Connection to Linum DB is $pdo.

// 1. Fetch Students from Laporan Harian DB
$sqlUsers = "SELECT id, full_name, profile_photo as photo, assigned_class as class FROM users WHERE role = 'siswa'";
$paramsUsers = [];

$guruClass = ($_SESSION['role'] === 'guru') ? getGuruClass($_SESSION['user_id']) : null;
if ($_SESSION['role'] === 'guru' && !empty($guruClass)) {
    $sqlUsers .= " AND assigned_class = ?";
    $paramsUsers[] = $guruClass;
}
$sqlUsers .= " ORDER BY full_name";

$stmtUsers = $laporanPdo->prepare($sqlUsers);
$stmtUsers->execute($paramsUsers);
$studentsRaw = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);

// 2. Fetch Summary Counts from Linum DB
$summaryCounts = [];
try {
    $sqlSummaries = "SELECT user_id, COUNT(*) as count FROM summaries GROUP BY user_id";
    $stmtSummaries = $pdo->query($sqlSummaries);
    $summaryCounts = $stmtSummaries->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (Exception $e) {
    try {
        $sqlRecords = "SELECT user_id, COUNT(*) as count FROM reading_records GROUP BY user_id";
        $stmtRecords = $pdo->query($sqlRecords);
        $summaryCounts = $stmtRecords->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (Exception $e2) {
        $summaryCounts = [];
    }
}

// 3. Merge Data
$students = [];
foreach ($studentsRaw as $s) {
    $s['summary_count'] = isset($summaryCounts[$s['id']]) ? (int)$summaryCounts[$s['id']] : 0;
    $students[] = $s;
}

// 4. Fetch Recent Summaries Feed
$recentSummaries = [];
try {
    $stmtRecent = $pdo->query("
        SELECT s.*, sub.name as subject_name, u.full_name as student_name, u.assigned_class as class
        FROM summaries s
        LEFT JOIN subjects sub ON s.subject_id = sub.id
        LEFT JOIN users u ON s.user_id = u.id
        ORDER BY s.created_at DESC
        LIMIT 10
    ");
    $recentSummaries = $stmtRecent->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {
    try {
        $stmtRecent = $pdo->query("
            SELECT s.*, sub.name as subject_name
            FROM summaries s
            LEFT JOIN subjects sub ON s.subject_id = sub.id
            ORDER BY s.created_at DESC
            LIMIT 10
        ");
        $rawSums = $stmtRecent->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $userMap = [];
        foreach ($studentsRaw as $st) {
            $userMap[$st['id']] = $st;
        }
        foreach ($rawSums as $r) {
            $uInfo = $userMap[$r['user_id']] ?? null;
            $r['student_name'] = $uInfo ? $uInfo['full_name'] : 'Siswa #' . $r['user_id'];
            $r['class'] = $uInfo ? $uInfo['class'] : '-';
            $recentSummaries[] = $r;
        }
    } catch (Exception $e2) {
        $recentSummaries = [];
    }
}

// Filter recent summaries for specific guru class if applicable
if (!empty($guruClass) && !empty($recentSummaries)) {
    $recentSummaries = array_values(array_filter($recentSummaries, function($item) use ($guruClass) {
        return ($item['class'] ?? '') === $guruClass;
    }));
}


// Include common header
require_once 'include_header.php';
?>

<style>
    :root {
        --radius-lg: 0.75rem;
    }

    .card {
        border: none;
        border-radius: var(--radius-lg, 0.75rem);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        transition: all 0.3s ease;
        overflow: hidden;
    }

    .card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
    }

    .student-card {
        cursor: pointer;
        border-left: 4px solid var(--primary-color);
    }

    .student-image {
        width: 100px;
        height: 100px;
        object-fit: cover;
        border-radius: 50%;
        border: 4px solid white;
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        margin-bottom: 1.5rem;
    }

    .welcome-card {
        background: #f4f6f8;
        color: #131416;
        border: 1px solid #e4e7e9;
        border-radius: 8px;
    }

    .welcome-card .card-title {
        font-weight: 600;
    }


    .summary-count {
        font-size: 1.1rem;
        font-weight: 600;
        color: var(--primary-color);
    }

    .student-name {
        font-weight: 600;
        margin-bottom: 0.5rem;
    }

    @media (max-width: 768px) {
        .student-image {
            width: 80px;
            height: 80px;
        }
    }
</style>

<div class="container py-4">
    <!-- Welcome Card -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="welcome-card p-4">
                <div
                    class="d-flex flex-column flex-md-row justify-content-between align-items-center text-center text-md-start">
                    <div class="mb-3 mb-md-0">
                        <h2 class="card-title mb-2 display-6 fw-bold" style="font-size: clamp(1.5rem, 4vw, 2rem);">
                            <i class="fas fa-hand-wave me-2"></i>Selamat Datang,
                            <?php echo htmlspecialchars($_SESSION['full_name']); ?>
                        </h2>
                        <p class="mb-0 opacity-75 fs-6">Anda login sebagai Administrator</p>
                    </div>
                    <div class="text-center text-md-end">
                        <h4 class="mb-0 fw-bold" style="font-size: clamp(1.2rem, 3vw, 1.5rem);">
                            <i class="fas fa-users me-2"></i><?php echo count($students); ?> Siswa
                        </h4>
                        <small class="opacity-75">Total siswa terdaftar</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Summaries Activity Feed -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow-sm" style="border-radius: var(--radius-lg, 0.75rem);">
                <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h5 class="fw-bold mb-0 text-dark d-flex align-items-center">
                        <i class="fas fa-clock-rotate-left text-primary me-2"></i>Aktivitas Rangkuman Terbaru
                    </h5>
                    <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill px-3 py-1 fw-semibold">
                        <?php echo count($recentSummaries); ?> Rangkuman Terkini
                    </span>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($recentSummaries)): ?>
                        <div class="text-center py-4 px-3">
                            <i class="fas fa-clipboard-list fa-2x text-muted opacity-50 mb-2"></i>
                            <p class="text-muted small mb-0">Belum ada rangkuman pembelajaran yang dikirim oleh siswa.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 50px;" class="text-center">No</th>
                                        <th>Siswa & Kelas</th>
                                        <th>Mata Pelajaran</th>
                                        <th>Topik Materi</th>
                                        <th>Isi Rangkuman</th>
                                        <th>Tanggal Dibuat</th>
                                        <th class="text-center" style="width: 110px;">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentSummaries as $idx => $rsum): ?>
                                        <tr>
                                            <td class="text-center text-muted fw-semibold small"><?php echo $idx + 1; ?></td>
                                            <td>
                                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($rsum['student_name'] ?? 'Siswa'); ?></div>
                                                <small class="badge bg-secondary bg-opacity-10 text-secondary">
                                                    Kelas <?php echo htmlspecialchars($rsum['class'] ?? '-'); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <span class="badge bg-info bg-opacity-10 text-info fw-semibold">
                                                    <?php echo htmlspecialchars($rsum['subject_name'] ?? '-'); ?>
                                                </span>
                                            </td>
                                            <td class="fw-medium text-dark">
                                                <?php echo htmlspecialchars($rsum['materi'] ?? '-'); ?>
                                            </td>
                                            <td class="text-muted small" style="max-width: 250px;">
                                                <?php 
                                                $plainContent = strip_tags($rsum['content'] ?? '');
                                                echo htmlspecialchars(mb_substr($plainContent, 0, 75)) . (mb_strlen($plainContent) > 75 ? '...' : ''); 
                                                ?>
                                            </td>
                                            <td class="text-muted small text-nowrap">
                                                <i class="fas fa-calendar-alt me-1"></i><?php echo date('d M Y H:i', strtotime($rsum['created_at'])); ?>
                                            </td>
                                            <td class="text-center">
                                                <a href="view_student.php?id=<?php echo $rsum['user_id']; ?>" class="btn btn-sm btn-outline-primary" style="border-radius: var(--radius-lg, 0.75rem);" title="Lihat Catatan Siswa">
                                                    <i class="fas fa-eye me-1"></i>Detail
                                                </a>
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
    </div>

    <!-- Section Title: Daftar Siswa -->
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h5 class="fw-bold mb-0 text-dark">
            <i class="fas fa-users-viewfinder text-primary me-2"></i>Daftar Siswa & Progres Rangkuman
        </h5>
        <span class="text-muted small">Total: <?php echo count($students); ?> Siswa</span>
    </div>

    <!-- Students Grid -->
    <div class="row g-3 g-md-4">
        <?php if (empty($students)): ?>
            <div class="col-12">
                <div class="card text-center p-5">
                    <i class="fas fa-user-graduate text-muted mb-3" style="font-size: 3rem;"></i>
                    <h4 class="text-muted">Belum ada siswa terdaftar</h4>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($students as $student): ?>
                <div class="col-6 col-md-6 col-lg-4 col-xl-3">
                    <div class="card student-card h-100 position-relative">
                        <div class="card-body text-center p-3 p-md-4">
                            <?php
                            // Photo is from Laporan Harian uploads
                            $photoPath = isset($student['photo']) && $student['photo'] ? '../../laporan_harian/uploads/profile/' . $student['photo'] : '';
                            if ($photoPath && file_exists(__DIR__ . '/' . $photoPath)) {
                                $imgSrc = $photoPath;
                            } else {
                                $imgSrc = 'https://ui-avatars.com/api/?name=' . urlencode($student['full_name']) . '&background=' . substr(md5($student['id']), 0, 6);
                            }
                            ?>
                            <img src="<?php echo $imgSrc; ?>" class="student-image mb-3"
                                alt="<?php echo htmlspecialchars($student['full_name']); ?>">
                            <h5 class="student-name text-truncate w-100 mb-1" style="font-size: clamp(1rem, 2.5vw, 1.25rem);">
                                <?php echo htmlspecialchars($student['full_name']); ?>
                            </h5>
                            <div class="mb-2">
                                <span class="badge bg-light text-secondary border small">
                                    Kelas <?php echo htmlspecialchars($student['class'] ?? '-'); ?>
                                </span>
                            </div>
                            <div class="summary-count mb-3 fs-6">
                                <i class="fas fa-book me-2"></i><?php echo $student['summary_count']; ?> <span
                                    class="d-none d-sm-inline">Rangkuman</span>
                            </div>
                            <a href="view_student.php?id=<?php echo $student['id']; ?>"
                                class="chip-btn chip-btn-outline-blue chip-btn-sm w-100 stretched-link">
                                <i class="fas fa-eye me-1"></i> Detail
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>


<script>
    // Add animation to cards when they come into view
    document.addEventListener('DOMContentLoaded', function () {
        const cards = document.querySelectorAll('.student-card');

        cards.forEach(card => {
            card.style.opacity = '0';
            card.style.transform = 'translateY(20px)';
            card.style.transition = 'all 0.5s ease';
        });

        setTimeout(() => {
            cards.forEach((card, index) => {
                setTimeout(() => {
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });
        }, 300);
    });
</script>
<?php require_once 'footer.php'; ?>