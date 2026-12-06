<?php
// Comprehensive Verification Test for linum/siswa/literasi_numerasi.php and full CRUD
$testErrors = [];

// 1. Check for broken git diff '+' characters in literasi_numerasi.php
$content = file_get_contents('linum/siswa/literasi_numerasi.php');
if (preg_match('/^\s*\+[a-zA-Z\.\#]/m', $content)) {
    $testErrors[] = "Broken git diff '+' markers found in linum/siswa/literasi_numerasi.php CSS block!";
}

// 2. Check for modern hero banner & design token
if (!str_contains($content, 'Pojok Literasi') && !str_contains($content, 'Literasi & Numerasi Siswa')) {
    $testErrors[] = "Hero banner with friendly student header is missing!";
}
if (!str_contains($content, '--radius-lg')) {
    $testErrors[] = "Standard design token --radius-lg is missing!";
}

// 3. Check for Quick Action to record literasi directly from book card
if (!str_contains($content, 'quick-add-literasi') || !str_contains($content, 'data-book-title')) {
    $testErrors[] = "Quick '+ Catat Literasi' button on book cards is missing!";
}

// 4. Check for live word counter in modal
if (!str_contains($content, 'addWordCount') || !str_contains($content, 'updateWordCount')) {
    $testErrors[] = "Live word & character counter for textarea is missing!";
}

// 5. Check if literasi table is ensured in config.php
$configContent = file_get_contents('linum/config.php');
if (!str_contains($configContent, 'CREATE TABLE IF NOT EXISTS literasi')) {
    $testErrors[] = "linum/config.php does not ensure CREATE TABLE IF NOT EXISTS literasi!";
}

// 6. Test rendering execution across tenants
$oldCwd = getcwd();
chdir(__DIR__ . '/../linum/siswa');

foreach (['school_001', 'school_002', 'school_003'] as $tenant) {
    $_SESSION = [
        'school_id' => $tenant,
        'user_id' => 47,
        'role' => 'siswa',
        'full_name' => 'Dirga Siswa',
        'photo' => ''
    ];
    $_SERVER['REQUEST_METHOD'] = 'GET';

    ob_start();
    try {
        include 'literasi_numerasi.php';
        $output = ob_get_clean();
        if (str_contains($output, 'Fatal error') || str_contains($output, 'Uncaught PDOException')) {
            $testErrors[] = "Rendering tenant {$tenant} caused Fatal error or Uncaught PDOException!";
        }
        if (!str_contains($output, 'Pojok Literasi & Numerasi Siswa')) {
            $testErrors[] = "Rendered output for {$tenant} missing Pojok Literasi banner!";
        }
    } catch (Throwable $e) {
        ob_end_clean();
        $testErrors[] = "Exception during render for {$tenant}: " . $e->getMessage();
    }
}

// 7. Test CRUD flow on school_001
$_SESSION['school_id'] = 'school_001';
require_once '../config.php';

// Insert test record
$testTitle = "Buku Laskar Pelangi Test " . rand(100, 999);
$testAuthor = "Andrea Hirata";
$testPublisher = "Bentang Pustaka";
$testContent = "Ini adalah ringkasan literasi uji coba untuk memverifikasi sistem database.";

$stmt = $pdo->prepare("INSERT INTO literasi (user_id, title, author, publisher, content, created_at) VALUES (?, ?, ?, ?, ?, datetime('now'))");
$stmt->execute([47, $testTitle, $testAuthor, $testPublisher, $testContent]);
$insertedId = $pdo->lastInsertId();

if (!$insertedId) {
    $testErrors[] = "Failed to insert test literasi record into database!";
} else {
    // Verify Read
    $stmtCheck = $pdo->prepare("SELECT * FROM literasi WHERE id = ?");
    $stmtCheck->execute([$insertedId]);
    $row = $stmtCheck->fetch(PDO::FETCH_ASSOC);
    if (!$row || $row['title'] !== $testTitle) {
        $testErrors[] = "Failed to read inserted literasi record!";
    }

    // Verify Update
    $stmtUpdate = $pdo->prepare("UPDATE literasi SET title = ? WHERE id = ?");
    $stmtUpdate->execute([$testTitle . " Updated", $insertedId]);
    $stmtCheck->execute([$insertedId]);
    $updatedRow = $stmtCheck->fetch(PDO::FETCH_ASSOC);
    if (!$updatedRow || !str_contains($updatedRow['title'], 'Updated')) {
        $testErrors[] = "Failed to update literasi record!";
    }

    // Clean up test record
    $pdo->prepare("DELETE FROM literasi WHERE id = ?")->execute([$insertedId]);
}

chdir($oldCwd);

echo "=== TEST RESULT ===\n";
if (!empty($testErrors)) {
    echo "STATUS: RED (FAIL) - Found " . count($testErrors) . " issues:\n";
    foreach ($testErrors as $idx => $err) {
        echo " [" . ($idx + 1) . "] " . $err . "\n";
    }
    exit(1);
} else {
    echo "STATUS: GREEN (PASS) - All checks passed successfully across all tenants with full CRUD integrity verified!\n";
    exit(0);
}
