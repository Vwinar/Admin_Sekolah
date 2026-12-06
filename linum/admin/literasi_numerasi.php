<?php
require_once '../config.php';
require_once '../functions.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'guru')) {
    header("Location: ../login.php");
    exit();
}

// Fetch all students
$sql = "SELECT id, full_name, profile_photo as photo, assigned_class as class FROM users WHERE role = 'siswa'";
$params = [];

$guruClass = ($_SESSION['role'] === 'guru') ? getGuruClass($_SESSION['user_id']) : null;
if ($_SESSION['role'] === 'guru' && !empty($guruClass)) {
    $sql .= " AND assigned_class = ?";
    $params[] = $guruClass;
}

$sql .= " ORDER BY full_name";
$stmt = $laporanPdo->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch summary counts & reading counts from $pdo
$summaryCounts = [];
$readingCounts = [];
try {
    $summaryCounts = $pdo->query("SELECT user_id, COUNT(*) FROM summaries GROUP BY user_id")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (Exception $e) {}

try {
    $readingCounts = $pdo->query("SELECT user_id, COUNT(*) FROM literasi GROUP BY user_id")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (Exception $e) {}

foreach ($students as &$st) {
    $st['summary_count'] = isset($summaryCounts[$st['id']]) ? (int)$summaryCounts[$st['id']] : 0;
    $st['reading_count'] = isset($readingCounts[$st['id']]) ? (int)$readingCounts[$st['id']] : 0;
}
unset($st);

// Set page title
$pageTitle = "Literasi dan Numerasi - Admin Dashboard";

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
        margin-bottom: 1.5rem;
        background-color: white;
        transition: transform 0.3s ease, box-shadow 0.3s ease;
    }

    .card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
    }

    .profile-image {
        width: 90px;
        height: 90px;
        object-fit: cover;
        border-radius: 50%;
        margin-bottom: 0.75rem;
        border: 3px solid #f8f9fa;
        box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
    }
</style>

<div class="container py-4">
    <!-- Header Title -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
        <div>
            <h4 class="fw-bold mb-1 d-flex align-items-center">
                <i class="fas fa-book-reader text-primary me-2"></i>Catatan Literasi & Numerasi Siswa
            </h4>
            <p class="text-muted small mb-0">Pantau progres rangkuman pembelajaran dan rekapitulasi buku bacaan per siswa.</p>
        </div>
        <div>
            <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill fw-semibold">
                <i class="fas fa-users me-1"></i><?php echo count($students); ?> Siswa Terdaftar
            </span>
        </div>
    </div>

    <div class="row g-4">
        <?php if (empty($students)): ?>
            <div class="col-12">
                <div class="card text-center p-5 shadow-sm">
                    <i class="fas fa-user-graduate text-muted mb-3" style="font-size: 3rem;"></i>
                    <h4 class="text-muted">Belum ada siswa terdaftar</h4>
                    <p class="text-muted small mb-0">Data siswa akan otomatis tampil sesuai kelas binaan Anda.</p>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($students as $student): ?>
                <div class="col-xl-3 col-lg-4 col-md-6">
                    <div class="card text-center p-3 p-md-4 shadow-sm h-100">
                        <?php
                        $photoFilename = isset($student['photo']) ? trim($student['photo']) : '';
                        $photoPath = $photoFilename ? '../../laporan_harian/uploads/profile/' . $photoFilename : '';
                        $absolutePath = $photoFilename ? __DIR__ . '/../../laporan_harian/uploads/profile/' . $photoFilename : '';

                        if ($photoFilename && file_exists($absolutePath)) {
                            $imgSrc = $photoPath;
                        } else {
                            $imgSrc = 'https://ui-avatars.com/api/?name=' . urlencode($student['full_name']) . '&background=' . substr(md5($student['id']), 0, 6);
                        }
                        ?>
                        <div class="d-flex justify-content-center">
                            <img src="<?php echo $imgSrc; ?>" class="profile-image"
                                alt="<?php echo htmlspecialchars($student['full_name']); ?>">
                        </div>
                        <h6 class="fw-bold text-dark text-truncate mb-1" title="<?php echo htmlspecialchars($student['full_name']); ?>">
                            <?php echo htmlspecialchars($student['full_name']); ?>
                        </h6>
                        <div class="mb-3">
                            <span class="badge bg-light text-secondary border small">
                                Kelas <?php echo htmlspecialchars($student['class'] ?? '-'); ?>
                            </span>
                        </div>
                        <div class="d-flex justify-content-center flex-wrap gap-2 mb-3">
                            <span class="badge bg-primary bg-opacity-10 text-primary py-2 px-2 small rounded-pill fw-semibold" title="Total Rangkuman">
                                <i class="fas fa-book-open me-1"></i><?php echo $student['summary_count']; ?> Rangkuman
                            </span>
                            <span class="badge bg-success bg-opacity-10 text-success py-2 px-2 small rounded-pill fw-semibold" title="Total Buku Dibaca">
                                <i class="fas fa-bookmark me-1"></i><?php echo $student['reading_count']; ?> Buku
                            </span>
                        </div>
                        <div class="mt-auto">
                            <a href="view_literasi_numerasi.php?id=<?php echo $student['id']; ?>" class="btn btn-outline-primary btn-sm w-100 fw-medium" style="border-radius: var(--radius-lg, 0.75rem);">
                                <i class="fas fa-eye me-1"></i>Buka Catatan Siswa
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
<?php require_once 'footer.php'; ?>