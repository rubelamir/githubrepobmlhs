<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$page = (string) file_get_contents($root . '/dist/pages/attendance.php');

$checks = [
    [str_contains($page, 'UPDATE student_attendance SET remarks = NULL')
        && str_contains($page, 'attendance_remarks_cleared_v1'), 'existing attendance remarks are cleared once'],
    [!str_contains($page, 'name="remarks[') && !str_contains($page, '<th>Remarks'), 'remarks fields are removed from the attendance page'],
    [str_contains($page, "'remarks' => null") || str_contains($page, '"remarks" => null'), 'new attendance records save no remarks'],
    [str_contains($page, 'studentPhotoUrl'), 'student photos are displayed on attendance rows'],
    [str_contains($page, 'attendance-mobile-list') && str_contains($page, '@media screen and (max-width:767.98px)'), 'attendance uses a dedicated mobile card layout'],
    [str_contains($page, '.attendance-card-name strong { color:#1f2937 !important;')
        && str_contains($page, '.attendance-card-name .text-secondary { color:#58656f !important;'), 'student names have explicit readable contrast on white cards'],
    [str_contains($page, 'attendance-roll-badge') && str_contains($page, '<span class="attendance-roll-badge"><?= h(bnDigits((string) $student[\'cls_roll\'])) ?></span>'), 'mobile roll numbers appear in circular badges without a roll label'],
    [str_contains($page, 'attendance-save-bar') && str_contains($page, 'হাজিরা সংরক্ষণ করুন'), 'attendance has a prominent mobile save action'],
    [str_contains($page, 'data-attendance-search') && str_contains($page, 'attendance-card, .attendance-desktop-table'), 'name and roll search filters desktop rows and mobile cards'],
    [str_contains($page, 'সবাই উপস্থিত') && str_contains($page, 'সবাই অনুপস্থিত'), 'bulk attendance actions use Bengali labels'],
];

$failed = 0;
foreach ($checks as [$ok, $message]) {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
}

if ($failed > 0) {
    fwrite(STDERR, $failed . " check(s) failed\n");
    exit(1);
}

echo "PASS\n";
