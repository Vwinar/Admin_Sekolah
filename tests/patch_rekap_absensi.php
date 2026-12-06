<?php
$filePath = 'c:/xampp/htdocs/warukulon/laporan_harian/admin/rekap_absensi.php';
$content = file_get_contents($filePath);

// Check if CRLF
$isCRLF = strpos($content, "\r\n") !== false;
$eol = $isCRLF ? "\r\n" : "\n";

// 1. Daily summary & Sunday automation
$target1 = '// Apply Automatic Sundays & Holidays' . $eol .
'for ($i = 1; $i <= 31; $i++) {' . $eol .
'    $d_str = sprintf(\'%04d-%02d-%02d\', $year, $month_num_filter, $i);' . $eol .
'    if (isset($holidays[$d_str])) {' . $eol .
'        foreach ($daily_summary as &$u) {' . $eol .
'            if ($u[\'days\'][$i][\'jam_masuk\'] === \'ABSEN\') {' . $eol .
'                $u[\'days\'][$i] = [\'jam_masuk\' => $holidays[$d_str], \'jam_pulang\' => $holidays[$d_str]];' . $eol .
'            }' . $eol .
'        }' . $eol .
'    }' . $eol .
'}' . $eol .
'ksort($daily_summary);';

$replace1 = '// Track explicit records per user per date to avoid double-counting holidays/Sundays' . $eol .
'$user_recorded_dates = [];' . $eol .
'foreach ($records as $r) {' . $eol .
'    $user_recorded_dates[$r[\'username\']][$r[\'date\']] = true;' . $eol .
'}' . $eol .
$eol .
'// Apply Automatic Sundays & Holidays' . $eol .
'$jumlah_hari_int = intval($jumlah_hari);' . $eol .
'for ($i = 1; $i <= $jumlah_hari_int; $i++) {' . $eol .
'    $d_str = sprintf(\'%04d-%02d-%02d\', $year, $month_num_filter, $i);' . $eol .
'    $is_sunday = (date(\'N\', strtotime($d_str)) == 7);' . $eol .
'    $holiday_label = $holidays[$d_str] ?? ($is_sunday ? \'Ming\' : null);' . $eol .
$eol .
'    if ($holiday_label !== null) {' . $eol .
'        foreach ($daily_summary as &$u) {' . $eol .
'            if ($u[\'days\'][$i][\'jam_masuk\'] === \'ABSEN\') {' . $eol .
'                $u[\'days\'][$i] = [\'jam_masuk\' => $holiday_label, \'jam_pulang\' => $holiday_label];' . $eol .
'            }' . $eol .
'        }' . $eol .
'        unset($u);' . $eol .
'    }' . $eol .
'}' . $eol .
'ksort($daily_summary);';

if (strpos($content, $target1) === false) {
    echo "ERROR: Target 1 not found!\n";
    exit(1);
}
$content = str_replace($target1, $replace1, $content);

// 2. Stats update for virtual holidays and Sundays
$target2 = '        } elseif ($rec[\'type\'] === \'izin\') {' . $eol .
'            $summary[$u][\'izin\']++;' . $eol .
'        }' . $eol .
'    }' . $eol .
'}';

$replace2 = '        } elseif ($rec[\'type\'] === \'izin\') {' . $eol .
'            $summary[$u][\'izin\']++;' . $eol .
'        }' . $eol .
'    }' . $eol .
'}' . $eol .
$eol .
'// Add automatic Sundays & virtual holidays to stats for any user having no explicit attendance record on those dates' . $eol .
'for ($i = 1; $i <= $jumlah_hari_int; $i++) {' . $eol .
'    $d_str = sprintf(\'%04d-%02d-%02d\', $year, $month_num_filter, $i);' . $eol .
'    $is_sunday = (date(\'N\', strtotime($d_str)) == 7);' . $eol .
'    $is_holiday_or_sunday = $is_sunday || isset($holidays[$d_str]);' . $eol .
$eol .
'    if ($is_holiday_or_sunday) {' . $eol .
'        foreach ($guru_users as $username => $user) {' . $eol .
'            if (!isset($user_recorded_dates[$username][$d_str])) {' . $eol .
'                $summary[$username][\'libur\']++;' . $eol .
'            }' . $eol .
'        }' . $eol .
'    }' . $eol .
'}';

if (strpos($content, $target2) === false) {
    echo "ERROR: Target 2 not found!\n";
    exit(1);
}
$content = str_replace($target2, $replace2, $content);

// 3. Print CSS
$target3 = '            /* Clear cell colors on print */' . $eol .
'            .bg-slate-50, .bg-blue-50, .bg-emerald-50, .bg-amber-50, .bg-purple-50,' . $eol .
'            .text-slate-400, .text-blue-600, .text-emerald-600, .text-amber-600, .text-purple-600 {';

$replace3 = '            /* Clear cell colors on print */' . $eol .
'            .bg-slate-50, .bg-blue-50, .bg-emerald-50, .bg-amber-50, .bg-purple-50, .bg-rose-50,' . $eol .
'            .text-slate-400, .text-blue-600, .text-emerald-600, .text-amber-600, .text-purple-600, .text-rose-600, .text-rose-500 {';

if (strpos($content, $target3) === false) {
    echo "ERROR: Target 3 not found!\n";
    exit(1);
}
$content = str_replace($target3, $replace3, $content);

// 4. Matrix Table Header
$target4 = '                                <tr class="bg-slate-50/50">' . $eol .
'                                    <?php for ($d = 1; $d <= intval($jumlah_hari); $d++): ?>' . $eol .
'                                        <th class="border border-slate-200 p-1 text-center font-semibold text-slate-600 w-8 min-w-[32px]"><?= $d ?></th>' . $eol .
'                                    <?php endfor; ?>' . $eol .
'                                </tr>';

$replace4 = '                                <tr class="bg-slate-50/50">' . $eol .
'                                    <?php for ($d = 1; $d <= intval($jumlah_hari); $d++): ' . $eol .
'                                        $d_str = sprintf(\'%04d-%02d-%02d\', $year, $month_num_filter, $d);' . $eol .
'                                        $is_sun = (date(\'N\', strtotime($d_str)) == 7);' . $eol .
'                                        $th_class = $is_sun ' . $eol .
'                                            ? \'border border-slate-200 p-1 text-center font-bold text-rose-600 bg-rose-50/60 w-8 min-w-[32px]\' ' . $eol .
'                                            : \'border border-slate-200 p-1 text-center font-semibold text-slate-600 w-8 min-w-[32px]\';' . $eol .
'                                    ?>' . $eol .
'                                        <th class="<?= $th_class ?>" title="<?= $is_sun ? \'Hari Minggu\' : \'Tanggal \' . $d ?>">' . $eol .
'                                            <?= $d ?>' . $eol .
'                                            <?php if ($is_sun): ?>' . $eol .
'                                                <div class="text-[8px] font-normal leading-none text-rose-500 mt-0.5 no-print">Min</div>' . $eol .
'                                            <?php endif; ?>' . $eol .
'                                        </th>' . $eol .
'                                    <?php endfor; ?>' . $eol .
'                                </tr>';

if (strpos($content, $target4) === false) {
    echo "ERROR: Target 4 not found!\n";
    exit(1);
}
$content = str_replace($target4, $replace4, $content);

file_put_contents($filePath, $content);
echo "SUCCESS: rekap_absensi.php successfully updated!\n";

