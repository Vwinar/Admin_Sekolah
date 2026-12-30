<?php
require_once '../config.php';
require_once '../functions.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'guru')) {
    header("Location: ../login.php");
    exit();
}

$errors = [];
$successMsg = '';
$previewLinksHtml = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle delete request
    if (isset($_POST['delete_id'])) {
        $deleteId = intval($_POST['delete_id']);
        try {
            // Get pdf_path or pdf_file to delete file
            $stmt = $pdo->prepare("SELECT * FROM books WHERE id = :id");
            $stmt->execute([':id' => $deleteId]);
            $book = $stmt->fetch();

            if ($book) {
                $fileRel = !empty($book['pdf_path']) ? $book['pdf_path'] : (!empty($book['pdf_file']) ? $book['pdf_file'] : null);
                if (!empty($fileRel)) {
                    $pdfFile = __DIR__ . '/../' . $fileRel;
                    if (file_exists($pdfFile)) {
                        @unlink($pdfFile);
                    }
                }
                // Delete book record
                $stmt = $pdo->prepare("DELETE FROM books WHERE id = :id");
                $stmt->execute([':id' => $deleteId]);
                $successMsg = "Buku berhasil dihapus.";
            } else {
                $errors[] = "Buku tidak ditemukan.";
            }
        } catch (PDOException $e) {
            $errors[] = "Database error saat menghapus: " . $e->getMessage();
        }
    } else {
        $title = trim($_POST['title']);
        $author = trim($_POST['author']);
        $publisher = trim($_POST['publisher']);
        $link = !empty($_POST['link']) ? trim($_POST['link']) : null;
        $pdfPath = null;

        // Validate required fields
        if (empty($title))
            $errors[] = "Judul buku wajib diisi.";
        if (empty($author))
            $errors[] = "Penulis wajib diisi.";
        if (empty($publisher))
            $errors[] = "Penerbit wajib diisi.";

        // Ensure at least one of 'link' or 'PDF file' is provided
        if (empty($link) && empty($_FILES['pdf']['name'])) {
            $errors[] = "Harap berikan link atau unggah file PDF.";
        }

        // Handling file upload if provided
        if (!empty($_FILES['pdf']['name'])) {
            $check = validate_uploaded_document($_FILES['pdf'], 20 * 1024 * 1024, ['pdf']);
            if (!$check['ok']) {
                $errors[] = $check['error'];
            }
            if (empty($errors)) {
                $fileTmpPath = $_FILES['pdf']['tmp_name'];
                $newFileName = uniqid('book_', true) . '.pdf';
                $uploadDir = __DIR__ . '/../uploads/books/';
                if (!is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0777, true);
                }
                $destination = $uploadDir . $newFileName;

                if (!move_uploaded_file($fileTmpPath, $destination)) {
                    $errors[] = "Gagal mengunggah file PDF.";
                } else {
                    $pdfPath = 'uploads/books/' . $newFileName; // store relative path
                }
            }
        }

        // If no errors, insert the record
        if (empty($errors)) {
            try {
                $bookCols = $pdo->query("PRAGMA table_info(books)")->fetchAll(PDO::FETCH_COLUMN, 1);
                $hasPdfFile = in_array('pdf_file', $bookCols);

                if ($hasPdfFile) {
                    $stmt = $pdo->prepare("INSERT INTO books (title, author, publisher, link, pdf_path, pdf_file) 
                                   VALUES (:title, :author, :publisher, :link, :pdf_path, :pdf_file)");
                    $stmt->execute([
                        ':title' => $title,
                        ':author' => $author,
                        ':publisher' => $publisher,
                        ':link' => $link,
                        ':pdf_path' => $pdfPath,
                        ':pdf_file' => $pdfPath
                    ]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO books (title, author, publisher, link, pdf_path) 
                                   VALUES (:title, :author, :publisher, :link, :pdf_path)");
                    $stmt->execute([
                        ':title' => $title,
                        ':author' => $author,
                        ':publisher' => $publisher,
                        ':link' => $link,
                        ':pdf_path' => $pdfPath
                    ]);
                }
                $successMsg = "Buku berhasil ditambahkan.";

                // Prepare preview links for display after adding book
                $previewLinks = [];
                if (!empty($link)) {
                    $previewLinks[] = '<a href="' . htmlspecialchars($link) . '" target="_blank" class="btn btn-outline-primary me-2">Preview Link</a>';
                }
                if (!empty($pdfPath)) {
                    $previewLinks[] = '<a href="../' . htmlspecialchars($pdfPath) . '" target="_blank" class="btn btn-outline-danger">Preview PDF</a>';
                }
                $previewLinksHtml = implode('', $previewLinks);

            } catch (PDOException $e) {
                $errors[] = "Database error: " . $e->getMessage();
            }
        }
    }
}

// Fetch all books
try {
    $stmt = $pdo->query("SELECT * FROM books ORDER BY created_at DESC");
    $books = $stmt->fetchAll();
} catch (PDOException $e) {
    $errors[] = "Error fetching books: " . $e->getMessage();
    $books = [];
}

// Calculate statistics
$pdfCount = 0;
$linkCount = 0;
foreach ($books as $b) {
    if (!empty($b['pdf_path']) || !empty($b['pdf_file'])) $pdfCount++;
    if (!empty($b['link'])) $linkCount++;
}

// Set page title
$pageTitle = "Manajemen Buku - Admin";

// Include common header
require_once 'include_header.php';
?>
<!-- PDF.js Library -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>

<style>
    :root {
        --radius-lg: 0.75rem;
    }

    .books-shell {
        padding: 0.5rem 0 2rem 0;
    }

    .card {
        border: none;
        border-radius: var(--radius-lg, 0.75rem);
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
        background-color: #ffffff;
    }

    .kpi-card {
        border: 1px solid #e4e7e9;
        border-radius: var(--radius-lg, 0.75rem);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 14px rgba(0, 0, 0, 0.07);
    }
    .kpi-card.pdf {
        border-left-color: #ef4444;
    }
    .kpi-card.link {
        border-left-color: #0ea5e9;
    }

    .form-control, .form-select {
        border-radius: var(--radius-lg, 0.75rem);
        padding: 0.65rem 0.9rem;
        border: 1px solid #e2e8f0;
        font-size: 0.9rem;
    }
    .form-control:focus, .form-select:focus {
        border-color: #4361ee;
        box-shadow: 0 0 0 0.25rem rgba(67, 97, 238, 0.15);
    }

    .input-group-text {
        border-radius: var(--radius-lg, 0.75rem) 0 0 var(--radius-lg, 0.75rem);
        background-color: #f8fafc;
        border: 1px solid #e2e8f0;
        color: #64748b;
    }
    .input-group .form-control {
        border-radius: 0 var(--radius-lg, 0.75rem) var(--radius-lg, 0.75rem) 0;
    }

    .table th {
        font-weight: 600;
        font-size: 0.8rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: #64748b;
        background-color: #f8fafc;
        border-bottom: 2px solid #e2e8f0;
        padding: 0.85rem 1rem;
    }
    .table td {
        vertical-align: middle;
        border-color: #f1f5f9;
        font-size: 0.9rem;
        padding: 0.85rem 1rem;
    }

    .modal-content {
        border: none;
        border-radius: var(--radius-lg, 0.75rem);
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
        overflow: hidden;
    }

    #pdf-container {
        min-height: 400px;
        background-color: #525659;
    }

    #loading {
        display: none;
    }
</style>

<div class="container-fluid px-3 px-md-4 books-shell">
    <!-- Header Section -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1 d-flex align-items-center">
                <i class="fas fa-book-bookmark text-primary me-2"></i>Koleksi & Manajemen Buku
            </h4>
            <p class="text-muted small mb-0">Kelola buku bacaan dan dokumen e-book digital untuk program Literasi & Numerasi siswa.</p>
        </div>
        <div class="d-flex gap-2">
            <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill fw-semibold">
                <i class="fas fa-books me-1"></i> <?php echo count($books); ?> Total Koleksi
            </span>
        </div>
    </div>

    <!-- KPI Summary Row -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-4">
            <div class="card kpi-card h-100 p-3 shadow-sm">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small fw-medium">Total Buku</div>
                        <h3 class="fw-bold mb-0 text-dark"><?php echo count($books); ?></h3>
                    </div>
                    <div class="bg-primary bg-opacity-10 text-primary p-3 rounded-circle">
                        <i class="fas fa-book fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-4">
            <div class="card kpi-card pdf h-100 p-3 shadow-sm">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small fw-medium">Berkas PDF</div>
                        <h3 class="fw-bold mb-0 text-danger"><?php echo $pdfCount; ?></h3>
                    </div>
                    <div class="bg-danger bg-opacity-10 text-danger p-3 rounded-circle">
                        <i class="fas fa-file-pdf fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-4">
            <div class="card kpi-card link h-100 p-3 shadow-sm">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small fw-medium">Tautan Daring</div>
                        <h3 class="fw-bold mb-0 text-info"><?php echo $linkCount; ?></h3>
                    </div>
                    <div class="bg-info bg-opacity-10 text-info p-3 rounded-circle">
                        <i class="fas fa-link fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Alert Notices -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert" style="border-radius: var(--radius-lg, 0.75rem);">
            <div class="d-flex align-items-center">
                <i class="fas fa-exclamation-triangle me-2 fa-lg"></i>
                <div>
                    <strong>Peringatan!</strong>
                    <ul class="mb-0 mt-1 ps-3">
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($successMsg)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-radius: var(--radius-lg, 0.75rem);">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="d-flex align-items-center">
                    <i class="fas fa-check-circle me-2 fa-lg"></i>
                    <span><?php echo htmlspecialchars($successMsg); ?></span>
                </div>
                <?php if (!empty($previewLinksHtml)): ?>
                    <div><?php echo $previewLinksHtml; ?></div>
                <?php endif; ?>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Two-Column Architecture: Form Upload (Left) & Daftar Buku (Right) -->
    <div class="row g-4">
        <!-- Left: Upload Form Card -->
        <div class="col-12 col-lg-4">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between">
                    <h6 class="fw-bold mb-0 text-dark">
                        <i class="fas fa-cloud-arrow-up text-primary me-2"></i>Unggah Buku Baru
                    </h6>
                    <span class="badge bg-light text-muted small border">Formulir</span>
                </div>
                <div class="card-body p-3 p-md-4">
                    <form action="" method="POST" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label for="title" class="form-label small fw-semibold text-dark">Judul Buku <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-heading"></i></span>
                                <input type="text" name="title" id="title" class="form-control" placeholder="Contoh: Laskar Pelangi" required />
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="author" class="form-label small fw-semibold text-dark">Penulis / Pengarang <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-user-pen"></i></span>
                                <input type="text" name="author" id="author" class="form-control" placeholder="Contoh: Andrea Hirata" required />
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="publisher" class="form-label small fw-semibold text-dark">Penerbit <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-building"></i></span>
                                <input type="text" name="publisher" id="publisher" class="form-control" placeholder="Contoh: Bentang Pustaka" required />
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="link" class="form-label small fw-semibold text-dark">Tautan Buku Daring <small class="text-muted fw-normal">(Opsional)</small></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-link"></i></span>
                                <input type="url" name="link" id="link" class="form-control" placeholder="https://..." />
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="pdf" class="form-label small fw-semibold text-dark">Berkas PDF <small class="text-muted fw-normal">(Opsional)</small></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-file-pdf"></i></span>
                                <input type="file" name="pdf" id="pdf" class="form-control" accept="application/pdf" />
                            </div>
                            <div class="form-text small text-muted mt-1">
                                <i class="fas fa-circle-info me-1"></i>Sertakan minimal salah satu: Tautan daring atau Berkas PDF.
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold" style="border-radius: var(--radius-lg, 0.75rem);">
                            <i class="fas fa-upload me-2"></i>Simpan Buku
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Right: Books Table Card -->
        <div class="col-12 col-lg-8">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h6 class="fw-bold mb-0 text-dark">
                        <i class="fas fa-table-list text-primary me-2"></i>Daftar Koleksi Buku
                    </h6>
                    <span class="badge bg-primary bg-opacity-10 text-primary fw-semibold px-2 py-1 rounded-pill small">
                        <?php echo count($books); ?> Buku Tersedia
                    </span>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($books)): ?>
                        <div class="text-center py-5 px-3">
                            <div class="bg-light d-inline-flex p-3 rounded-circle text-muted mb-3">
                                <i class="fas fa-book-open fa-2x"></i>
                            </div>
                            <h6 class="fw-semibold text-dark">Belum Ada Buku yang Diunggah</h6>
                            <p class="text-muted small mb-0">Silakan gunakan formulir di sebelah kiri untuk menambahkan buku atau e-book baru.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th style="width: 50px;" class="text-center">No</th>
                                        <th>Informasi Buku</th>
                                        <th>Format & Akses</th>
                                        <th>Tanggal Unggah</th>
                                        <th class="text-center" style="width: 140px;">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($books as $index => $book): ?>
                                        <tr>
                                            <td class="text-center text-muted fw-semibold small"><?php echo $index + 1; ?></td>
                                            <td>
                                                <div class="d-flex align-items-start">
                                                    <div class="bg-primary bg-opacity-10 text-primary p-2 rounded me-3 mt-1 d-none d-sm-block">
                                                        <i class="fas fa-book"></i>
                                                    </div>
                                                    <div>
                                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($book['title']); ?></div>
                                                        <div class="small text-muted">
                                                            <i class="fas fa-user-pen me-1 small"></i><?php echo htmlspecialchars($book['author']); ?>
                                                            <?php if (!empty($book['publisher'])): ?>
                                                                <span class="mx-1">•</span>
                                                                <i class="fas fa-building me-1 small"></i><?php echo htmlspecialchars($book['publisher']); ?>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <?php 
                                                    $pdfRel = !empty($book['pdf_path']) ? $book['pdf_path'] : (!empty($book['pdf_file']) ? $book['pdf_file'] : null);
                                                    ?>
                                                    <?php if (!empty($pdfRel)): ?>
                                                        <a href="#" class="view-pdf badge bg-danger text-white text-decoration-none px-2 py-1"
                                                            data-pdf="../<?php echo htmlspecialchars($pdfRel); ?>"
                                                            data-bs-toggle="modal" data-bs-target="#pdfModal" title="Pratinjau PDF">
                                                            <i class="fas fa-file-pdf me-1"></i>PDF
                                                        </a>
                                                    <?php endif; ?>
                                                    <?php if (!empty($book['link'])): ?>
                                                        <a href="<?php echo htmlspecialchars($book['link']); ?>" target="_blank"
                                                            class="badge bg-info text-white text-decoration-none px-2 py-1" title="Buka Tautan Eksternal">
                                                            <i class="fas fa-external-link-alt me-1"></i>Link
                                                        </a>
                                                    <?php endif; ?>
                                                    <?php if (empty($pdfRel) && empty($book['link'])): ?>
                                                        <span class="text-muted small">-</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="text-muted small">
                                                <i class="fas fa-calendar-alt me-1"></i><?php echo date("d M Y", strtotime($book['created_at'])); ?>
                                            </td>
                                            <td class="text-center">
                                                <div class="d-inline-flex gap-1">
                                                    <a href="edit_book.php?id=<?php echo $book['id']; ?>" class="btn btn-sm btn-outline-warning" title="Edit Buku">
                                                        <i class="fas fa-pencil"></i>
                                                    </a>
                                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                                        data-bs-target="#deleteModal" data-book-id="<?php echo $book['id']; ?>" title="Hapus Buku">
                                                        <i class="fas fa-trash"></i>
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

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" id="deleteForm">
                <input type="hidden" name="delete_id" id="delete_id" />
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="deleteModalLabel">Konfirmasi Hapus</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        Apakah Anda yakin ingin menghapus buku ini?
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" style="border-radius: var(--radius-lg, 0.75rem);" data-bs-dismiss="modal">
                            <i class="fas fa-times me-1"></i>Batal
                        </button>
                        <button type="submit" class="btn btn-danger" style="border-radius: var(--radius-lg, 0.75rem);">
                            <i class="fas fa-trash me-1"></i>Hapus
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- PDF Viewer Modal -->
    <div class="modal fade" id="pdfModal" tabindex="-1" aria-labelledby="pdfModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="pdfModalLabel">
                        <i class="fas fa-file-pdf text-danger me-2"></i>Preview PDF
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0" style="height: 80vh; overflow-y: auto; background-color: #525659;">
                    <div id="loading" class="text-center text-white pt-5">
                        <div class="spinner-border" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2">Memuat Dokumen...</p>
                    </div>
                    <div id="pdf-container" class="d-flex flex-column align-items-center py-4"></div>
                </div>
                <div class="modal-footer justify-content-between flex-wrap gap-2 bg-light">
                    <div id="pdf-controls" style="display: none;" class="d-flex align-items-center gap-3">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="prevBtn" style="border-radius: var(--radius-lg, 0.75rem);">
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <span class="small fw-bold">Halaman <span id="page_num_display">1</span> / <span
                                id="page_count">--</span></span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="nextBtn" style="border-radius: var(--radius-lg, 0.75rem);">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                    <div>
                        <button type="button" class="btn btn-sm btn-secondary me-1" style="border-radius: var(--radius-lg, 0.75rem);" data-bs-dismiss="modal">Tutup</button>
                        <a id="downloadPdf" href="#" class="btn btn-sm btn-primary" style="border-radius: var(--radius-lg, 0.75rem);" download>
                            <i class="fas fa-download me-1"></i> Unduh PDF
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        var deleteModal = document.getElementById('deleteModal');
        deleteModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget;
            if (button.getAttribute('data-book-id')) { // Ensure it's the delete button
                var bookId = button.getAttribute('data-book-id');
                var deleteIdInput = document.getElementById('delete_id');
                deleteIdInput.value = bookId;
            }
        });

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

                // Make canvas responsive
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

            // Extract filename
            const filename = fileUrl.split('/').pop();

            loading.style.display = 'block';
            container.innerHTML = '';
            controls.style.display = 'none';

            if (downloadBtn) downloadBtn.href = fileUrl;

            container.appendChild(canvas);

            try {
                // Fetch from admin helper
                const response = await fetch('get_book_pdf.php?file=' + encodeURIComponent(filename));
                if (!response.ok) throw new Error('Gagal menghubungi server');

                const json = await response.json();
                if (json.error) throw new Error(json.error);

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
                loading.innerHTML = '<div class="text-danger p-3"><i class="fas fa-exclamation-triangle fa-2x mb-2"></i><br>Gagal memuat PDF:<br>' + err.message + '</div>';
            }
        }

        var pdfModal = document.getElementById('pdfModal');
        pdfModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget;
            // Only act if it's the view-pdf button
            if (button.classList.contains('view-pdf')) {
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
    </script>
</div>
<?php require_once 'footer.php'; ?>