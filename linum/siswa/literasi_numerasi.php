<?php
require_once '../config.php';
require_once '../functions.php';

date_default_timezone_set('Asia/Jakarta');

// Linum no longer requires login - ensure session exists with default values
ensureSession();

$userId = $_SESSION['user_id'];

// Fetch all uploaded books
try {
    $stmt = $pdo->query("SELECT * FROM books ORDER BY created_at DESC");
    $books = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $books = [];
}

// Fetch literasi entries for the user
try {
    $stmt = $pdo->prepare("SELECT * FROM literasi WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->execute([$userId]);
    $literasiEntries = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $literasiEntries = [];
}

// Calculate statistics for literasi
$totalBooks = count($books);
$totalLiterasi = count($literasiEntries);
$averageWords = 0;
$reviewedCount = 0;
$totalRating = 0;

if ($totalLiterasi > 0) {
    $totalWords = 0;
    foreach ($literasiEntries as $entry) {
        $cleanContent = trim(strip_tags($entry['content']));
        $totalWords += str_word_count($cleanContent);
        if (!empty($entry['rating']) && (int)$entry['rating'] > 0) {
            $reviewedCount++;
            $totalRating += (int)$entry['rating'];
        }
    }
    $averageWords = round($totalWords / $totalLiterasi);
}

$avgRatingDisplay = $reviewedCount > 0 ? round($totalRating / $reviewedCount, 1) : '-';

$errors = [];
$successMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $author = trim($_POST['author'] ?? '');
    $publisher = trim($_POST['publisher'] ?? '');
    $content = trim($_POST['content'] ?? '');

    if (empty($title))
        $errors[] = "Judul buku wajib diisi.";
    if (empty($author))
        $errors[] = "Penulis wajib diisi.";
    if (empty($publisher))
        $errors[] = "Penerbit wajib diisi.";
    if (empty($content))
        $errors[] = "Isi catatan literasi wajib diisi.";

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO literasi (user_id, title, author, publisher, content, created_at) VALUES (?, ?, ?, ?, ?, datetime('now'))");
            $stmt->execute([$userId, $title, $author, $publisher, $content]);
            header("Location: literasi_numerasi.php?added=1");
            exit();
        } catch (PDOException $e) {
            $errors[] = "Database error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8" />
    <title>Pojok Literasi & Numerasi Siswa - Linum</title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <?php include __DIR__ . '/../../config/pwa_head.php'; ?>
    <!-- Bootstrap 5 & Font Awesome & Google Fonts -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <style>
        :root {
            --primary-color: #4361ee;
            --primary-hover: #3a56d4;
            --secondary-color: #f8f9fa;
            --text-color: #1e293b;
            --light-text: #64748b;
            --radius-lg: 0.75rem;
            --border-radius: 0.75rem;
            --box-shadow: 0 4px 14px rgba(0, 0, 0, 0.06);
            --transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }

        body {
            font-family: 'IBM Plex Sans', sans-serif;
            background-color: #f1f5f9;
            color: var(--text-color);
            line-height: 1.6;
        }

        .navbar {
            background-color: #ffffff;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.04);
            padding: 0.85rem 0;
        }

        .navbar-brand {
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.6rem;
            color: var(--primary-color) !important;
            letter-spacing: -0.2px;
        }

        .profile-image {
            width: 40px;
            height: 40px;
            object-fit: cover;
            border: 2px solid #e2e8f0;
            transition: var(--transition);
        }

        .profile-image:hover {
            transform: scale(1.08);
        }

        /* Card System */
        .card {
            border: none;
            border-radius: var(--radius-lg, 0.75rem);
            box-shadow: var(--box-shadow);
            margin-bottom: 1.5rem;
            background-color: #ffffff;
            transition: var(--transition);
            overflow: hidden;
        }

        .card:hover {
            box-shadow: 0 8px 24px rgba(67, 97, 238, 0.09);
        }

        .card-header {
            border-bottom: 1px solid #f1f5f9;
            padding: 1.1rem 1.4rem;
            background-color: #ffffff;
            font-weight: 600;
            color: #0f172a;
        }

        /* Hero Banner */
        .hero-banner {
            background: #131416;
            color: #ffffff;
            border-radius: var(--radius-lg, 0.75rem);
            padding: 2.2rem 2rem;
            margin-bottom: 1.75rem;
            box-shadow: 0 10px 25px rgba(67, 97, 238, 0.25);
            position: relative;
            overflow: hidden;
        }

        .hero-banner::after {
            content: "";
            position: absolute;
            top: -50px;
            right: -50px;
            width: 220px;
            height: 220px;
            background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, rgba(255,255,255,0) 70%);
            border-radius: 50%;
            pointer-events: none;
        }

        /* Stat Metric Cards */
        .stat-card-clean {
            border-radius: var(--radius-lg, 0.75rem);
            background: #ffffff;
            padding: 1.25rem 1.4rem;
            display: flex;
            align-items: center;
            gap: 1.1rem;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.03);
            height: 100%;
            transition: var(--transition);
        }

        .stat-card-clean:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.06);
        }

        .stat-icon-wrapper {
            width: 52px;
            height: 52px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            flex-shrink: 0;
        }

        /* Bookshelf Cards */
        .book-item-card {
            border: 1px solid #e2e8f0;
            border-radius: var(--radius-lg, 0.75rem);
            padding: 1rem 1.15rem;
            background: #ffffff;
            transition: var(--transition);
            margin-bottom: 0.85rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }

        .book-item-card:hover {
            border-color: #cbd5e1;
            background-color: #f8fafc;
            transform: translateX(3px);
        }

        .book-cover-placeholder {
            width: 48px;
            height: 56px;
            background: #e6f1f4;
            color: #4361ee;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            flex-shrink: 0;
            box-shadow: 0 2px 5px rgba(67, 97, 238, 0.15);
        }

        /* Form Controls */
        .form-control,
        .form-select {
            border-radius: 8px;
            padding: 0.7rem 1rem;
            border: 1px solid #cbd5e1;
            font-size: 0.95rem;
            transition: var(--transition);
        }

        .form-control:focus,
        .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(67, 97, 238, 0.18);
        }

        .btn-primary {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
            border-radius: 8px;
            font-weight: 500;
            padding: 0.65rem 1.4rem;
            transition: var(--transition);
        }

        .btn-primary:hover {
            background-color: var(--primary-hover);
            border-color: var(--primary-hover);
            box-shadow: 0 4px 12px rgba(67, 97, 238, 0.25);
            transform: translateY(-1px);
        }

        .table th {
            background-color: #f8fafc;
            font-weight: 600;
            font-size: 0.85rem;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #e2e8f0;
            padding: 0.9rem 1rem;
        }

        .table td {
            vertical-align: middle;
            padding: 0.95rem 1rem;
            border-bottom: 1px solid #f1f5f9;
        }

        .table-hover tbody tr:hover {
            background-color: #f8fafc;
        }

        .word-count-badge {
            font-size: 0.8rem;
            padding: 0.35rem 0.65rem;
            border-radius: 20px;
            background-color: #e2e8f0;
            color: #475569;
            font-weight: 500;
        }

        .modal-content {
            border: none;
            border-radius: var(--radius-lg, 0.75rem);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
            overflow: hidden;
        }

        .modal-header {
            padding: 1.15rem 1.5rem;
            border-bottom: 1px solid rgba(0, 0, 0, 0.06);
        }

        .modal-footer {
            padding: 1rem 1.5rem;
            border-top: 1px solid rgba(0, 0, 0, 0.06);
        }

        .book-scroll-box {
            max-height: 480px;
            overflow-y: auto;
            padding-right: 4px;
        }

        .book-scroll-box::-webkit-scrollbar {
            width: 6px;
        }

        .book-scroll-box::-webkit-scrollbar-thumb {
            background-color: #cbd5e1;
            border-radius: 4px;
        }

        /* Star Rating in list */
        .star-rating-display {
            color: #f59e0b;
            font-size: 0.85rem;
        }

        @media (max-width: 768px) {
            .hero-banner {
                padding: 1.5rem 1.25rem;
            }
            .book-item-card {
                flex-direction: column;
                align-items: flex-start;
            }
            .book-actions-group {
                width: 100%;
                display: flex;
                justify-content: flex-end;
                margin-top: 0.5rem;
            }
            body { font-size: 14px; }
            .container { padding-left: 12px; padding-right: 12px; }
            .card-body { padding: 12px; }
            .stat-card { padding: 12px !important; }
            table th, table td { padding: 8px 10px; font-size: 12.5px; }
            input, select, textarea { font-size: 16px; }
        }
    </style>
</head>

<body>
    <!-- Navbar Siswa -->
    <nav class="navbar navbar-expand-lg sticky-top">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-book-reader"></i>
                <span>Linum</span>
                <span class="text-muted fw-normal fs-6 ms-1 d-none d-sm-inline">| Siswa</span>
            </a>
            <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item">
                        <a class="nav-link text-secondary fw-medium" href="dashboard.php">
                            <i class="fas fa-pencil-alt me-1 text-primary"></i> Rangkuman Materi
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active fw-semibold text-primary" href="literasi_numerasi.php">
                            <i class="fas fa-book-open me-1"></i> Pojok Literasi & Numerasi
                        </a>
                    </li>
                </ul>
                <div class="d-flex align-items-center">
                    <div class="me-3">
                        <?php
                        $userPhoto = $_SESSION['photo'] ?? '';
                        $userName = $_SESSION['full_name'] ?? 'User';
                        $absPath = __DIR__ . '/../../laporan_harian/uploads/profile/' . $userPhoto;
                        $webPath = '../../laporan_harian/uploads/profile/' . $userPhoto;

                        if ($userPhoto && file_exists($absPath)) {
                            $imgSrc = $webPath;
                        } else {
                            $imgSrc = 'https://ui-avatars.com/api/?name=' . urlencode($userName) . '&background=4361ee&color=fff';
                        }
                        ?>
                        <img src="<?php echo $imgSrc; ?>" class="rounded-circle profile-image shadow-sm" alt="Foto Profil">
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-light dropdown-toggle d-flex align-items-center rounded-3 border-0 py-2 px-3 shadow-sm" type="button"
                            id="profileDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="fw-semibold text-dark me-1"><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Siswa'); ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0" aria-labelledby="profileDropdown">
                            <li>
                                <a class="dropdown-item py-2" href="edit_profile.php">
                                    <i class="fas fa-user-edit me-2 text-primary"></i>Edit Profil
                                </a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item py-2 text-danger" href="../logout.php">
                                    <i class="fas fa-sign-out-alt me-2"></i>Logout
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <div class="container py-4">
        <!-- Error Alerts -->
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-3 mb-4">
                <div class="d-flex align-items-start">
                    <i class="fas fa-exclamation-circle fa-lg me-3 mt-1 text-danger"></i>
                    <div>
                        <h6 class="fw-bold mb-1">Gagal Menyimpan Literasi</h6>
                        <ul class="mb-0 ps-3 small">
                            <?php foreach ($errors as $error): ?>
                                <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Success Alert -->
        <?php if (isset($_GET['added']) && $_GET['added'] == 1): ?>
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm rounded-3 mb-4">
                <div class="d-flex align-items-center">
                    <i class="fas fa-check-circle fa-lg me-3 text-success"></i>
                    <div>
                        <h6 class="fw-bold mb-0">Alhamdulillah! Catatan literasi berhasil disimpan ke portofoliomu.</h6>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Hero Banner: Literasi & Numerasi Siswa -->
        <div class="hero-banner">
            <div class="row align-items-center">
                <div class="col-lg-8 mb-3 mb-lg-0">
                    <span class="badge bg-white bg-opacity-25 text-white px-3 py-2 rounded-pill fw-semibold mb-2">
                        <i class="fas fa-book-open-reader me-1"></i> Pojok Literasi & Numerasi Siswa
                    </span>
                    <h3 class="fw-bold mb-2">Jelajahi Buku Digital & Kembangkan Literasimu</h3>
                    <p class="mb-0 opacity-90 text-white" style="font-size: 0.95rem; max-width: 650px;">
                        Pilih buku bacaan digital di bawah ini, baca dengan saksama, lalu tulis rangkuman intisari pemahamanmu untuk dinilai oleh Bapak/Ibu Guru.
                    </p>
                </div>
                <div class="col-lg-4 text-lg-end">
                    <button class="btn btn-light text-primary fw-bold px-4 py-2 shadow-sm rounded-3" data-bs-toggle="modal" data-bs-target="#addLiterasiModal">
                        <i class="fas fa-plus-circle me-1"></i> Tulis Catatan Literasi
                    </button>
                </div>
            </div>
        </div>

        <!-- 4 Metric Cards Row -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="stat-card-clean">
                    <div class="stat-icon-wrapper" style="background: #eef2ff; color: #4361ee;">
                        <i class="fas fa-book"></i>
                    </div>
                    <div>
                        <div class="fs-4 fw-bold text-dark"><?php echo $totalBooks; ?></div>
                        <div class="small text-muted fw-medium">Buku Tersedia</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card-clean">
                    <div class="stat-icon-wrapper" style="background: #ecfdf5; color: #059669;">
                        <i class="fas fa-file-signature"></i>
                    </div>
                    <div>
                        <div class="fs-4 fw-bold text-dark"><?php echo $totalLiterasi; ?></div>
                        <div class="small text-muted fw-medium">Catatan Saya</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card-clean">
                    <div class="stat-icon-wrapper" style="background: #fffbeb; color: #d97706;">
                        <i class="fas fa-font"></i>
                    </div>
                    <div>
                        <div class="fs-4 fw-bold text-dark"><?php echo $averageWords; ?></div>
                        <div class="small text-muted fw-medium">Rata-rata Kata</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card-clean">
                    <div class="stat-icon-wrapper" style="background: #e6f1f4; color: #1b6c80;">
                        <i class="fas fa-star"></i>
                    </div>
                    <div>
                        <div class="fs-4 fw-bold text-dark"><?php echo $reviewedCount; ?> <span class="fs-6 text-muted fw-normal">(rata-rata <?php echo $avgRatingDisplay; ?>/5)</span></div>
                        <div class="small text-muted fw-medium">Telah Dinilai Guru</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content Layout: Bookshelf & Recent Preview -->
        <div class="row">
            <!-- Bookshelf Section -->
            <div class="col-lg-7 mb-4">
                <div class="card h-100">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="d-flex align-items-center">
                            <i class="fas fa-book-bookmark text-primary me-2"></i>
                            <span class="fw-bold">Koleksi Buku Bacaan Digital</span>
                            <span class="badge bg-primary bg-opacity-10 text-primary ms-2 rounded-pill small"><?php echo count($books); ?> Buku</span>
                        </div>
                        <div class="w-100 w-sm-auto" style="max-width: 240px;">
                            <input type="text" id="bookSearchInput" class="form-control form-control-sm w-100" placeholder="Cari judul atau penulis..." style="border-radius: 20px;">
                        </div>
                    </div>
                    <div class="card-body p-3">
                        <?php if (empty($books)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-books fa-3x text-muted mb-3 opacity-50"></i>
                                <h6 class="text-muted fw-semibold">Belum Ada Buku Tersedia</h6>
                                <p class="text-muted small mb-0">Buku bacaan digital akan muncul setelah diunggah oleh Guru atau Admin.</p>
                            </div>
                        <?php else: ?>
                            <div class="book-scroll-box" id="booksListContainer">
                                <?php foreach ($books as $book): ?>
                                    <div class="book-item-card" data-title="<?php echo strtolower(htmlspecialchars($book['title'])); ?>" data-author="<?php echo strtolower(htmlspecialchars($book['author'])); ?>">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="book-cover-placeholder">
                                                <i class="fas <?php echo !empty($book['pdf_path']) ? 'fa-file-pdf' : 'fa-book-atlas'; ?>"></i>
                                            </div>
                                            <div>
                                                <h6 class="fw-bold mb-1 text-dark text-break" style="font-size: 0.95rem;"><?php echo htmlspecialchars($book['title']); ?></h6>
                                                <div class="d-flex flex-wrap gap-2 text-muted small">
                                                    <span><i class="fas fa-user-pen me-1 text-secondary"></i><?php echo htmlspecialchars($book['author'] ?: '-'); ?></span>
                                                    <span>•</span>
                                                    <span><i class="fas fa-building me-1 text-secondary"></i><?php echo htmlspecialchars($book['publisher'] ?: '-'); ?></span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="book-actions-group d-flex align-items-center gap-2 flex-shrink-0">
                                            <?php if (!empty($book['pdf_path'])): ?>
                                                <button type="button" class="btn btn-sm btn-outline-primary view-pdf py-1 px-2"
                                                    data-bs-toggle="modal" data-bs-target="#pdfModal"
                                                    data-pdf="../<?php echo htmlspecialchars($book['pdf_path']); ?>"
                                                    title="Baca PDF">
                                                    <i class="fas fa-file-pdf me-1"></i> Baca
                                                </button>
                                            <?php endif; ?>

                                            <?php if (!empty($book['link'])): ?>
                                                <a href="#" class="btn btn-sm btn-outline-info open-link py-1 px-2"
                                                    data-link="<?php echo htmlspecialchars($book['link']); ?>"
                                                    title="Buka Tautan Eksternal">
                                                    <i class="fas fa-external-link-alt me-1"></i> Link
                                                </a>
                                            <?php endif; ?>

                                            <button type="button" class="btn btn-sm btn-primary py-1 px-2 quick-add-literasi"
                                                data-book-title="<?php echo htmlspecialchars($book['title']); ?>"
                                                data-book-author="<?php echo htmlspecialchars($book['author']); ?>"
                                                data-book-publisher="<?php echo htmlspecialchars($book['publisher']); ?>"
                                                title="Buat Catatan Literasi dari Buku Ini">
                                                <i class="fas fa-pen-to-square me-1"></i> Catat
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Side Column: Literasi Terbaru & Inspirasi -->
            <div class="col-lg-5 mb-4">
                <div class="card h-100">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center">
                            <i class="fas fa-clock-rotate-left text-primary me-2"></i>
                            <span class="fw-bold">Catatan Terbaru Kamu</span>
                        </div>
                        <a href="#literasiTable" class="text-primary small text-decoration-none fw-medium">Lihat Semua</a>
                    </div>
                    <div class="card-body p-3">
                        <?php if (empty($literasiEntries)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-feather-pointed fa-3x text-muted mb-3 opacity-50"></i>
                                <h6 class="text-muted fw-semibold">Belum Menulis Catatan</h6>
                                <p class="text-muted small mb-3">Klik tombol "Catat" pada salah satu buku di samping untuk mulai menulis rangkuman literasi pertamamu.</p>
                                <button class="btn btn-sm btn-primary rounded-3" data-bs-toggle="modal" data-bs-target="#addLiterasiModal">
                                    <i class="fas fa-plus me-1"></i> Mulai Menulis
                                </button>
                            </div>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-3">
                                <?php foreach (array_slice($literasiEntries, 0, 3) as $entry): ?>
                                    <div class="p-3 rounded-3 bg-light border border-light-subtle">
                                        <div class="d-flex justify-content-between align-items-start mb-1">
                                            <h6 class="fw-bold text-dark mb-0 text-truncate" style="max-width: 240px;" title="<?php echo htmlspecialchars($entry['title']); ?>">
                                                <?php echo htmlspecialchars($entry['title']); ?>
                                            </h6>
                                            <span class="badge bg-white text-secondary border small">
                                                <?php echo date("d M Y", strtotime($entry['created_at'])); ?>
                                            </span>
                                        </div>
                                        <div class="text-muted small mb-2">
                                            <i class="fas fa-user-pen me-1"></i><?php echo htmlspecialchars($entry['author']); ?>
                                        </div>
                                        <p class="text-secondary small mb-2" style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.5;">
                                            <?php echo htmlspecialchars(strip_tags($entry['content'])); ?>
                                        </p>
                                        <div class="d-flex justify-content-between align-items-center pt-1 border-top border-light-subtle">
                                            <span class="small text-muted">
                                                <i class="fas fa-font me-1"></i><?php echo str_word_count(strip_tags($entry['content'])); ?> kata
                                            </span>
                                            <button type="button" class="btn btn-link btn-sm text-primary p-0 fw-semibold text-decoration-none view-btn"
                                                data-id="<?php echo $entry['id']; ?>" data-bs-toggle="modal" data-bs-target="#detailModal">
                                                Baca Lengkap <i class="fas fa-arrow-right ms-1"></i>
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Rekapitulasi Literasi Table Section -->
            <div class="col-12 mt-2 mb-4" id="literasiTable">
                <div class="card">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center">
                            <i class="fas fa-table-list text-primary me-2"></i>
                            <span class="fw-bold">Rekapitulasi Catatan Literasi</span>
                            <span class="badge bg-primary bg-opacity-10 text-primary ms-2 rounded-pill small"><?php echo count($literasiEntries); ?> Catatan</span>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2 w-100 w-md-auto" style="max-width: 100%;">
                            <input type="text" id="tableFilterInput" class="form-control form-control-sm flex-grow-1" placeholder="Cari di tabel..." style="min-width: 150px; max-width: 220px; border-radius: 20px;">
                            <button class="btn btn-sm btn-primary fw-medium rounded-3 text-nowrap" data-bs-toggle="modal" data-bs-target="#addLiterasiModal">
                                <i class="fas fa-plus me-1"></i> Tambah Literasi
                            </button>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($literasiEntries)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-feather-pointed fa-4x text-muted mb-3 opacity-40"></i>
                                <h5 class="text-muted fw-semibold">Belum Ada Riwayat Literasi</h5>
                                <p class="text-muted small mb-4">Kamu belum mengirim catatan literasi buku bacaan apapun.</p>
                                <button class="btn btn-primary rounded-3" data-bs-toggle="modal" data-bs-target="#addLiterasiModal">
                                    <i class="fas fa-plus-circle me-1"></i> Tulis Catatan Pertama
                                </button>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0" id="mainLiterasiTable" style="min-width: 760px;">
                                    <thead>
                                        <tr>
                                            <th style="width: 50px;" class="text-center">No</th>
                                            <th style="min-width: 200px;">Buku Bacaan</th>
                                            <th style="min-width: 280px;">Isi Catatan / Ringkasan</th>
                                            <th style="width: 140px;">Tanggal</th>
                                            <th style="width: 130px;">Feedback Guru</th>
                                            <th style="width: 120px;" class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($literasiEntries as $index => $entry): ?>
                                            <tr>
                                                <td class="text-center fw-bold text-muted"><?php echo $index + 1; ?></td>
                                                <td>
                                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($entry['title']); ?></div>
                                                    <div class="text-muted small">
                                                        <i class="fas fa-user-pen me-1"></i><?php echo htmlspecialchars($entry['author']); ?> 
                                                        • <i class="fas fa-building me-1"></i><?php echo htmlspecialchars($entry['publisher']); ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="text-secondary small mb-1" style="max-height: 48px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; line-height: 1.5;">
                                                        <?php echo htmlspecialchars(strip_tags($entry['content'])); ?>
                                                    </div>
                                                    <span class="word-count-badge">
                                                        <i class="fas fa-font me-1"></i><?php echo str_word_count(strip_tags($entry['content'])); ?> kata
                                                    </span>
                                                </td>
                                                <td class="small text-secondary">
                                                    <i class="far fa-calendar-alt me-1 text-muted"></i>
                                                    <?php echo date("d/m/Y", strtotime($entry['created_at'])); ?>
                                                    <div class="text-muted" style="font-size: 0.75rem;"><?php echo date("H:i", strtotime($entry['created_at'])); ?> WIB</div>
                                                </td>
                                                <td>
                                                    <?php if (!empty($entry['rating']) && (int)$entry['rating'] > 0): ?>
                                                        <div class="star-rating-display" title="<?php echo (int)$entry['rating']; ?> dari 5 bintang">
                                                            <?php for ($s = 1; $s <= 5; $s++): ?>
                                                                <i class="fas fa-star <?php echo $s <= (int)$entry['rating'] ? 'text-warning' : 'text-muted opacity-25'; ?>"></i>
                                                            <?php endfor; ?>
                                                        </div>
                                                        <?php if (!empty($entry['notes'])): ?>
                                                            <div class="text-success small fst-italic" style="font-size: 0.75rem;">
                                                                <i class="fas fa-comment-dots me-1"></i>Ada catatan
                                                            </div>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="badge bg-light text-secondary border small">Menunggu review</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center">
                                                    <div class="d-flex justify-content-center gap-1">
                                                        <button type="button" class="btn btn-sm btn-outline-primary view-btn"
                                                            data-id="<?php echo $entry['id']; ?>" data-bs-toggle="modal" data-bs-target="#detailModal"
                                                            title="Lihat Detail">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-outline-warning edit-btn text-dark"
                                                            data-id="<?php echo $entry['id']; ?>" data-bs-toggle="modal" data-bs-target="#editModal"
                                                            title="Edit Catatan">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-outline-danger delete-btn"
                                                            data-id="<?php echo $entry['id']; ?>" data-bs-toggle="modal" data-bs-target="#deleteModal"
                                                            title="Hapus Catatan">
                                                            <i class="fas fa-trash-alt"></i>
                                                        </button>
                                                    </div>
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
    </div>

    <!-- Add Literasi Modal -->
    <div class="modal fade" id="addLiterasiModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-plus-circle me-2"></i> Tambah Catatan Literasi Baru
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <form method="POST" action="" id="addLiterasiForm">
                        <div class="mb-3">
                            <label for="title" class="form-label fw-semibold">Judul Buku Bacaan <span class="text-danger">*</span></label>
                            <select class="form-select" id="title" name="title" required>
                                <option value="">-- Pilih Buku yang Dibaca --</option>
                                <?php foreach ($books as $book): ?>
                                    <option value="<?php echo htmlspecialchars($book['title']); ?>"
                                        data-author="<?php echo htmlspecialchars($book['author']); ?>"
                                        data-publisher="<?php echo htmlspecialchars($book['publisher']); ?>">
                                        <?php echo htmlspecialchars($book['title']); ?> (<?php echo htmlspecialchars($book['author']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text small">Pilih salah satu buku dari koleksi perpustakaan Linum.</div>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label for="author" class="form-label fw-semibold">Penulis Buku</label>
                                <input type="text" class="form-control bg-light" id="author" name="author" readonly required placeholder="Terisi otomatis" />
                            </div>
                            <div class="col-md-6">
                                <label for="publisher" class="form-label fw-semibold">Penerbit</label>
                                <input type="text" class="form-control bg-light" id="publisher" name="publisher" readonly required placeholder="Terisi otomatis" />
                            </div>
                        </div>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="content" class="form-label fw-semibold mb-0">Isi Catatan / Ringkasan Literasi <span class="text-danger">*</span></label>
                                <div class="word-count small text-muted">
                                    <span id="addWordCount" class="fw-bold text-primary">0</span> kata (<span id="addCharCount">0</span> karakter)
                                </div>
                            </div>
                            <textarea class="form-control" id="content" name="content" rows="7" required placeholder="Tuliskan intisari pemahamanmu, nilai-nilai penting yang didapat, atau alur cerita buku ini secara mendalam..."></textarea>
                        </div>
                        <div class="d-flex justify-content-end gap-2 pt-2">
                            <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary px-4 fw-medium">
                                <i class="fas fa-save me-1"></i> Simpan Catatan Literasi
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-edit me-2"></i> Edit Catatan Literasi
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <form id="editForm">
                        <input type="hidden" id="edit_id" name="id" />
                        <div class="mb-3">
                            <label for="edit_title" class="form-label fw-semibold">Judul Buku <span class="text-danger">*</span></label>
                            <select class="form-select" id="edit_title" name="title" required>
                                <option value="">-- Pilih Buku --</option>
                                <?php foreach ($books as $book): ?>
                                    <option value="<?php echo htmlspecialchars($book['title']); ?>"
                                        data-author="<?php echo htmlspecialchars($book['author']); ?>"
                                        data-publisher="<?php echo htmlspecialchars($book['publisher']); ?>">
                                        <?php echo htmlspecialchars($book['title']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label for="edit_author" class="form-label fw-semibold">Penulis</label>
                                <input type="text" class="form-control bg-light" id="edit_author" name="author" readonly required />
                            </div>
                            <div class="col-md-6">
                                <label for="edit_publisher" class="form-label fw-semibold">Penerbit</label>
                                <input type="text" class="form-control bg-light" id="edit_publisher" name="publisher" readonly required />
                            </div>
                        </div>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="edit_content" class="form-label fw-semibold mb-0">Isi Catatan Literasi <span class="text-danger">*</span></label>
                                <div class="word-count small text-muted">
                                    <span id="editWordCount" class="fw-bold text-primary">0</span> kata
                                </div>
                            </div>
                            <textarea class="form-control" id="edit_content" name="content" rows="7" required></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary px-4 fw-medium" id="saveEdit">
                        <i class="fas fa-save me-1"></i> Simpan Perubahan
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Detail Modal -->
    <div class="modal fade" id="detailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold" id="detailTitle">Detail Catatan Literasi</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3 mb-3 p-3 bg-light rounded-3">
                        <div class="col-md-6">
                            <p class="mb-1 text-muted small"><i class="fas fa-user-pen me-2 text-primary"></i> Penulis:</p>
                            <p class="fw-semibold text-dark mb-0" id="detailAuthor">-</p>
                        </div>
                        <div class="col-md-6">
                            <p class="mb-1 text-muted small"><i class="fas fa-building me-2 text-primary"></i> Penerbit:</p>
                            <p class="fw-semibold text-dark mb-0" id="detailPublisher">-</p>
                        </div>
                    </div>
                    <div class="mb-4">
                        <h6 class="fw-bold text-dark mb-2"><i class="fas fa-file-lines me-2 text-primary"></i>Isi Catatan / Resume:</h6>
                        <div id="detailContent" class="p-3 bg-white border rounded-3 text-secondary" style="white-space: pre-line; line-height: 1.7; min-height: 120px;"></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center text-muted small pt-2 border-top">
                        <div>
                            <i class="far fa-clock me-1"></i> Dibuat pada: <span id="detailDate">-</span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-exclamation-triangle me-2"></i> Konfirmasi Hapus Catatan
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4 text-center">
                    <i class="fas fa-trash-alt fa-3x text-danger opacity-75 mb-3"></i>
                    <p class="text-secondary mb-2">Apakah Anda yakin ingin menghapus catatan literasi untuk buku ini?</p>
                    <p class="fw-bold text-dark fs-6" id="deleteTitle"></p>
                    <div class="alert alert-light border small text-muted mb-0">
                        Catatan yang telah dihapus tidak dapat dipulihkan kembali.
                    </div>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-danger px-4" id="confirmDelete">
                        <i class="fas fa-trash-alt me-1"></i> Ya, Hapus Sekarang
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- PDF Modal -->
    <div class="modal fade" id="pdfModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><i class="fas fa-file-pdf me-2 text-danger"></i> Pembaca PDF Digital</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0" style="height: 75vh; overflow-y: auto; background-color: #334155;">
                    <div id="loading" class="text-center text-white pt-5">
                        <div class="spinner-border text-light" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2 small opacity-75">Memuat Dokumen PDF...</p>
                    </div>
                    <div id="pdf-container" class="d-flex flex-column align-items-center py-4"></div>
                </div>
                <div class="modal-footer justify-content-between bg-light">
                    <div id="pdf-controls" style="display: none;" class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="prevBtn" title="Halaman Sebelumnya">
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <span class="small fw-semibold px-2">Halaman <span id="page_num_display">1</span> / <span id="page_count">--</span></span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="nextBtn" title="Halaman Selanjutnya">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                        <a id="downloadPdf" href="#" class="btn btn-primary btn-sm" download>
                            <i class="fas fa-download me-1"></i> Unduh File PDF
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Link Modal -->
    <div class="modal fade" id="linkModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-external-link-alt me-2 text-primary"></i> Preview Tautan Buku</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0" style="height: 75vh;">
                    <iframe id="linkFrame" src="" style="width: 100%; height: 100%; border: none;"></iframe>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <a id="openInNewTab" href="#" target="_blank" class="btn btn-primary">
                        <i class="fas fa-external-link-alt me-1"></i> Buka di Tab Baru
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        // Book selection auto-populate author & publisher in Add modal
        document.getElementById('title').addEventListener('change', function () {
            var selectedOption = this.options[this.selectedIndex];
            var author = selectedOption.getAttribute('data-author') || '';
            var publisher = selectedOption.getAttribute('data-publisher') || '';
            document.getElementById('author').value = author;
            document.getElementById('publisher').value = publisher;
        });

        // Book selection in Edit modal
        document.getElementById('edit_title').addEventListener('change', function () {
            var selectedOption = this.options[this.selectedIndex];
            var author = selectedOption.getAttribute('data-author') || '';
            var publisher = selectedOption.getAttribute('data-publisher') || '';
            document.getElementById('edit_author').value = author;
            document.getElementById('edit_publisher').value = publisher;
        });

        // Word count updates
        function updateWordCount(textareaId, wordCountId, charCountId) {
            const textarea = document.getElementById(textareaId);
            if (!textarea) return;
            const text = textarea.value.trim();
            const words = text ? text.split(/\s+/).length : 0;
            const chars = textarea.value.length;
            
            const wordDisplay = document.getElementById(wordCountId);
            if (wordDisplay) wordDisplay.textContent = words;
            
            if (charCountId) {
                const charDisplay = document.getElementById(charCountId);
                if (charDisplay) charDisplay.textContent = chars;
            }
        }

        const contentInput = document.getElementById('content');
        if (contentInput) {
            contentInput.addEventListener('input', function() {
                updateWordCount('content', 'addWordCount', 'addCharCount');
            });
        }

        const editContentInput = document.getElementById('edit_content');
        if (editContentInput) {
            editContentInput.addEventListener('input', function() {
                updateWordCount('edit_content', 'editWordCount', null);
            });
        }

        // Quick '+ Catat Literasi' from Bookshelf card
        document.querySelectorAll('.quick-add-literasi').forEach(function(btn) {
            btn.addEventListener('click', function() {
                const bTitle = this.getAttribute('data-book-title') || '';
                const bAuthor = this.getAttribute('data-book-author') || '';
                const bPublisher = this.getAttribute('data-book-publisher') || '';

                const titleSelect = document.getElementById('title');
                if (titleSelect) {
                    titleSelect.value = bTitle;
                    // Trigger change to update author & publisher
                    titleSelect.dispatchEvent(new Event('change'));
                }
                document.getElementById('author').value = bAuthor;
                document.getElementById('publisher').value = bPublisher;

                const addModal = new bootstrap.Modal(document.getElementById('addLiterasiModal'));
                addModal.show();
            });
        });

        // Real-time Book Search Filter
        const bookSearchInput = document.getElementById('bookSearchInput');
        if (bookSearchInput) {
            bookSearchInput.addEventListener('input', function() {
                const term = this.value.toLowerCase().trim();
                const cards = document.querySelectorAll('.book-item-card');
                cards.forEach(function(card) {
                    const title = card.getAttribute('data-title') || '';
                    const author = card.getAttribute('data-author') || '';
                    if (title.includes(term) || author.includes(term)) {
                        card.style.display = 'flex';
                    } else {
                        card.style.display = 'none';
                    }
                });
            });
        }

        // Real-time Table Filter
        const tableFilterInput = document.getElementById('tableFilterInput');
        if (tableFilterInput) {
            tableFilterInput.addEventListener('input', function() {
                const term = this.value.toLowerCase().trim();
                const rows = document.querySelectorAll('#mainLiterasiTable tbody tr');
                rows.forEach(function(row) {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(term) ? '' : 'none';
                });
            });
        }

        // PDF.js Logic
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

        let pdfDoc = null;
        let pageNum = 1;
        let pageRendering = false;
        let pageNumPending = null;
        const scale = 1.5;
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');

        function renderPage(num) {
            pageRendering = true;
            pdfDoc.getPage(num).then(function (page) {
                const viewport = page.getViewport({ scale: scale });
                canvas.height = viewport.height;
                canvas.width = viewport.width;

                canvas.style.maxWidth = '100%';
                canvas.style.height = 'auto';

                const renderTask = page.render({
                    canvasContext: ctx,
                    viewport: viewport
                });

                renderTask.promise.then(function () {
                    pageRendering = false;
                    const numDisplay = document.getElementById('page_num_display');
                    if (numDisplay) numDisplay.textContent = num;
                    
                    if (pageNumPending !== null) {
                        renderPage(pageNumPending);
                        pageNumPending = null;
                    }
                });
            });
        }

        function queueRenderPage(num) {
            if (pageRendering) {
                pageNumPending = num;
            } else {
                renderPage(num);
            }
        }

        function onPrevPage() {
            if (pageNum <= 1) return;
            pageNum--;
            queueRenderPage(pageNum);
        }

        function onNextPage() {
            if (pageNum >= pdfDoc.numPages) return;
            pageNum++;
            queueRenderPage(pageNum);
        }

        async function previewPDF(fileUrl) {
            const container = document.getElementById('pdf-container');
            const loading = document.getElementById('loading');
            const controls = document.getElementById('pdf-controls');
            const downloadBtn = document.getElementById('downloadPdf');
            
            const filename = fileUrl.split('/').pop();

            loading.style.display = 'block';
            loading.innerHTML = '<div class="spinner-border text-light" role="status"><span class="visually-hidden">Loading...</span></div><p class="mt-2 small opacity-75">Memuat Dokumen...</p>';
            container.innerHTML = '';
            controls.style.display = 'none';
            
            if (downloadBtn) downloadBtn.href = fileUrl;

            container.appendChild(canvas);

            try {
                const response = await fetch('get_book_pdf.php?file=' + encodeURIComponent(filename));
                if (!response.ok) throw new Error('Gagal menghubungi server');

                const json = await response.json();
                if (json.error) throw new Error(json.error);

                loading.innerText = 'Memproses berkas...';
                const binaryString = atob(json.content);
                const len = binaryString.length;
                const bytes = new Uint8Array(len);
                for (let i = 0; i < len; i++) {
                    bytes[i] = binaryString.charCodeAt(i);
                }

                const loadingTask = pdfjsLib.getDocument({ data: bytes });
                pdfDoc = await loadingTask.promise;

                document.getElementById('page_count').textContent = pdfDoc.numPages;
                controls.style.display = 'flex';
                loading.style.display = 'none';

                document.getElementById('prevBtn').onclick = onPrevPage;
                document.getElementById('nextBtn').onclick = onNextPage;

                pageNum = 1;
                renderPage(pageNum);

            } catch (err) {
                console.error("PDF Load Error:", err);
                loading.style.color = '#fca5a5';
                loading.innerHTML = '<i class="fas fa-exclamation-triangle fa-2x mb-3"></i><br>Gagal memuat PDF:<br>' + err.message;
            }
        }

        var pdfModal = document.getElementById('pdfModal');
        if (pdfModal) {
            pdfModal.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (button) {
                    var pdfSrc = button.getAttribute('data-pdf');
                    previewPDF(pdfSrc);
                }
            });

            pdfModal.addEventListener('hidden.bs.modal', function () {
                if (ctx && canvas.width > 0) ctx.clearRect(0, 0, canvas.width, canvas.height);
                pdfDoc = null;
                pageNum = 1;
                document.getElementById('pdf-container').innerHTML = '';
            });
        }

        // View PDF click
        document.querySelectorAll('.view-pdf').forEach(function (element) {
            element.addEventListener('click', function (event) {
                event.preventDefault();
                var pdfSrc = this.getAttribute('data-pdf');
                var pdfModalEl = document.getElementById('pdfModal');
                var modal = bootstrap.Modal.getOrCreateInstance(pdfModalEl);
                previewPDF(pdfSrc);
                modal.show();
            });
        });

        // Open Link click
        document.querySelectorAll('.open-link').forEach(function (element) {
            element.addEventListener('click', function (event) {
                event.preventDefault();
                var link = this.getAttribute('data-link');
                if (link && /^https?:\/\//i.test(link.trim())) {
                    document.getElementById('linkFrame').src = link.trim();
                    document.getElementById('openInNewTab').href = link.trim();
                    var linkModal = new bootstrap.Modal(document.getElementById('linkModal'));
                    linkModal.show();
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'Tautan tidak valid.'
                    });
                }
            });
        });

        var linkModal = document.getElementById('linkModal');
        if (linkModal) {
            linkModal.addEventListener('hidden.bs.modal', function () {
                document.getElementById('linkFrame').src = '';
            });
        }

        // Edit button click
        document.querySelectorAll('.edit-btn').forEach(function (button) {
            button.addEventListener('click', function () {
                var id = this.getAttribute('data-id');
                fetch('get_literasi.php?id=' + id)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            var literasi = data.literasi;
                            document.getElementById('edit_id').value = literasi.id;
                            document.getElementById('edit_title').value = literasi.title;
                            document.getElementById('edit_author').value = literasi.author;
                            document.getElementById('edit_publisher').value = literasi.publisher;
                            document.getElementById('edit_content').value = literasi.content;
                            updateWordCount('edit_content', 'editWordCount', null);
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Gagal',
                                text: 'Gagal mengambil data catatan literasi.'
                            });
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Terjadi kesalahan saat memuat data.'
                        });
                    });
            });
        });

        // Save Edit
        document.getElementById('saveEdit').addEventListener('click', function () {
            var formData = new FormData(document.getElementById('editForm'));
            fetch('edit_literasi.php', {
                method: 'POST',
                body: formData
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil!',
                            text: 'Catatan literasi berhasil diperbarui.',
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => {
                            location.reload();
                        });
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Gagal',
                            text: data.message || 'Gagal menyimpan perubahan.'
                        });
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'Terjadi kesalahan sistem saat menyimpan data.'
                    });
                });
        });

        // Delete button click
        var deleteId = null;
        document.querySelectorAll('.delete-btn').forEach(function (button) {
            button.addEventListener('click', function () {
                deleteId = this.getAttribute('data-id');
                var title = this.closest('tr').querySelector('td:nth-child(2) .fw-bold').textContent;
                document.getElementById('deleteTitle').textContent = '"' + title + '"';
            });
        });

        document.getElementById('confirmDelete').addEventListener('click', function () {
            if (deleteId) {
                fetch('delete_literasi.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({ id: deleteId }).toString()
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Terhapus!',
                                text: 'Catatan literasi berhasil dihapus.',
                                timer: 1500,
                                showConfirmButton: false
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Gagal',
                                text: data.message || 'Gagal menghapus literasi.'
                            });
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Terjadi kesalahan saat menghapus data.'
                        });
                    });
            }
        });

        // View Detail button click
        document.querySelectorAll('.view-btn').forEach(function (button) {
            button.addEventListener('click', function () {
                var id = this.getAttribute('data-id');
                fetch('get_literasi.php?id=' + id)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            var literasi = data.literasi;
                            document.getElementById('detailTitle').textContent = literasi.title;
                            document.getElementById('detailAuthor').textContent = literasi.author || '-';
                            document.getElementById('detailPublisher').textContent = literasi.publisher || '-';
                            document.getElementById('detailContent').textContent = literasi.content;
                            document.getElementById('detailDate').textContent = new Date(literasi.created_at).toLocaleString('id-ID', {
                                timeZone: 'Asia/Jakarta',
                                day: 'numeric',
                                month: 'long',
                                year: 'numeric',
                                hour: '2-digit',
                                minute: '2-digit'
                            }) + ' WIB';
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Gagal',
                                text: 'Gagal mengambil detail literasi.'
                            });
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Terjadi kesalahan saat mengambil data.'
                        });
                    });
            });
        });

        // Auto focus textarea when Add modal opens
        var addLiterasiModal = document.getElementById('addLiterasiModal');
        if (addLiterasiModal) {
            addLiterasiModal.addEventListener('shown.bs.modal', function () {
                document.getElementById('content').focus();
            });
        }
    </script>
</body>

</html>
