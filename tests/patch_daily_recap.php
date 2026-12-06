<?php
$filePath = 'c:/xampp/htdocs/warukulon/laporan_harian/utils/daily_recap.php';
$content = file_get_contents($filePath);

$isCRLF = strpos($content, "\r\n") !== false;
$eol = $isCRLF ? "\r\n" : "\n";

// 1. Heading badge in Holiday List
$target1 = '            <h3 class="text-lg font-bold mb-4">Daftar Hari Libur / Kegiatan Khusus (<?= $formatted_month_year ?>)</h3>';
$replace1 = '            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">' . $eol .
'                <h3 class="text-lg font-bold text-gray-800">Daftar Hari Libur / Kegiatan Khusus (<?= $formatted_month_year ?>)</h3>' . $eol .
'                <span class="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-700 bg-emerald-50 border border-emerald-200/60 px-3 py-1 rounded-full w-fit">' . $eol .
'                    <i class="fas fa-check-circle text-emerald-500"></i> Hari Minggu otomatis dihitung libur di Rekap Absensi' . $eol .
'                </span>' . $eol .
'            </div>';

if (strpos($content, $target1) === false) {
    echo "ERROR: Target 1 not found in daily_recap.php!\n";
    exit(1);
}
$content = str_replace($target1, $replace1, $content);

// 2. Modal header subtitle
$target2 = '            <div class="p-6 border-b flex justify-between items-center sticky top-0 bg-white z-10">' . $eol .
'                <h3 class="text-xl font-bold" id="modalTitle">Tambah Hari Libur Attendance</h3>' . $eol .
'                <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600"><i' . $eol .
'                        class="fas fa-times text-xl"></i></button>' . $eol .
'            </div>';

$replace2 = '            <div class="p-6 border-b flex justify-between items-center sticky top-0 bg-white z-10">' . $eol .
'                <div>' . $eol .
'                    <h3 class="text-xl font-bold" id="modalTitle">Tambah Hari Libur Attendance</h3>' . $eol .
'                    <p class="text-xs text-gray-500 mt-0.5">Khusus hari libur nasional / cuti bersama (hari Minggu otomatis dihitung di rekap absensi)</p>' . $eol .
'                </div>' . $eol .
'                <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600"><i' . $eol .
'                        class="fas fa-times text-xl"></i></button>' . $eol .
'            </div>';

if (strpos($content, $target2) === false) {
    echo "ERROR: Target 2 not found in daily_recap.php!\n";
    exit(1);
}
$content = str_replace($target2, $replace2, $content);

file_put_contents($filePath, $content);
echo "SUCCESS: daily_recap.php successfully updated!\n";

