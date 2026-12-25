<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$page = (string) file_get_contents($root . '/dist/pages/marksheet.php');
$content = (string) file_get_contents($root . '/bmlhs/marksheet-content.php');
$auth = (string) file_get_contents($root . '/dist/includes/auth.php');
$sidebar = (string) file_get_contents($root . '/dist/includes/sidebar.php');
$dashboard = (string) file_get_contents($root . '/dist/includes/dashboard-cards.php');

$checks = [
    [str_contains($page, "requirePanelModule('marksheet')"), 'marksheet page enforces module access'],
    [str_contains($page, 'classTeacherScope($db, $teacher, $sessionYear)'), 'class teachers are limited to assigned classes and sections'],
    [str_contains($page, '$school = $settings;'), 'admin marksheets receive the school identity expected by the shared template'],
    [str_contains($page, 'data-student-filter'), 'marksheet form uses the shared student filter'],
    [str_contains($page, 'studentFilterSectionOptionsHtml') && str_contains($page, 'name="cls_roll"'), 'marksheet filters by section and roll'],
    [str_contains($page, 'classExamResultSummaries($db, $classId, $sectionId, $sessionYear, $examId)'), 'marksheets use the shared result calculation'],
    [str_contains($page, '$examPubliclyPublished') && str_contains($page, 'banglaQrPngDataUri($marksheetUrl, 6)'), 'published marksheets carry the public result verification QR'],
    [str_contains($page, 'marksheetSheetCss()'), 'PDF uses the shared marksheet layout'],
    [str_contains($page, '$mpdf->AddPage(\'P\')'), 'PDF places each student on a separate page'],
    [str_contains($page, '.school-marksheet:not(:last-of-type)'), 'browser print does not append a blank page after the final marksheet'],
    [str_contains($page, 'width: 194mm !important') && str_contains($page, 'table-layout: fixed'), 'Admin browser print restores A4 width and fixed table layout'],
    [str_contains($page, 'headTeacherSealFitScript()'), 'print layout adapts the head-teacher seal to the page'],
    [str_contains($content, 'headTeacherSignatureHtml(12, 0)') && str_contains($content, 'headTeacherSealHtml()'), 'marksheets include the configured head-teacher signature and seal'],
    [str_contains($auth, "'marksheet' => 'Mark Sheet'"), 'marksheet can be assigned as an admin module'],
    [str_contains($auth, "'marksheet', 'id-cards'"), 'assigned class teachers can access their own marksheets'],
    [str_contains($sidebar, 'pages/marksheet.php') && str_contains($dashboard, "'marksheet'"), 'marksheet is linked from panel navigation and dashboard'],
];

$failed = 0;
foreach ($checks as [$ok, $message]) {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
}

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
