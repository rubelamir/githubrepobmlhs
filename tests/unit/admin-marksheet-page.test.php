<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$page = (string) file_get_contents($root . '/dist/pages/marksheet.php');
$content = (string) file_get_contents($root . '/bmlhs/marksheet-content.php');
$auth = (string) file_get_contents($root . '/dist/includes/auth.php');
$academicApi = (string) file_get_contents($root . '/dist/pages/academic-api.php');
$sidebar = (string) file_get_contents($root . '/dist/includes/sidebar.php');
$dashboard = (string) file_get_contents($root . '/dist/includes/dashboard-cards.php');
$qrSource = (string) file_get_contents($root . '/shared/mpdf-bangla.php');
$sheetCssSource = (string) file_get_contents($root . '/bmlhs/includes/marksheet-sheet-css.php');
$printStylesStart = strpos($page, '@media print {');
$printStyles = is_int($printStylesStart) ? substr($page, $printStylesStart) : '';

$checks = [
    [str_contains($page, "requirePanelModule('marksheet')"), 'marksheet page enforces module access'],
    [!str_contains($page, 'classTeacherScope($db, $teacher, $sessionYear)'), 'anyone with marksheet module access can select every class and section'],
    [str_contains($page, '$school = $settings;'), 'admin marksheets receive the school identity expected by the shared template'],
    [str_contains($page, 'data-student-filter'), 'marksheet form uses the shared student filter'],
    [str_contains($page, 'studentFilterSectionOptionsHtml') && str_contains($page, 'name="cls_roll"'), 'marksheet filters by section and roll'],
    [str_contains($page, 'data-sf-sections="for=marksheet"')
        && str_contains($academicApi, "\$for === 'marksheet' && canAccessModule('marksheet', \$teacher)")
        && str_contains($academicApi, 'schoolSections($db, $classId, $activeOnly)'), 'dynamic marksheet section lookup returns all class sections to users with marksheet access'],
    [str_contains($page, 'classExamResultSummaries($db, $classId, $sectionId, $sessionYear, $examId)'), 'marksheets use the shared result calculation'],
    [str_contains($page, 'sortResultSummariesByRoll($summaries)'), 'generated marksheets sort students by roll number'],
    [str_contains($page, 'banglaQrPngDataUri($marksheetUrl, 6)')
        && !str_contains($page, 'if ($examPubliclyPublished)'), 'marksheets generate the public result verification QR regardless of publication status'],
    [str_contains($qrSource, "if (!function_exists('imagecreatetruecolor'))") && str_contains($qrSource, 'data:image/svg+xml;base64,'), 'QR generation has an inline SVG fallback when GD is unavailable'],
    [str_contains($sheetCssSource, '.school-marksheet-table .subject-name { text-align: left !important;')
        && substr_count($content, 'class="subject-name"') === 2, 'PDF subject-name and header cells use an explicit left-alignment class'],
    [str_contains($page, 'marksheetSheetCss()'), 'PDF uses the shared marksheet layout'],
    [str_contains($page, '$mpdf->AddPage(\'P\')'), 'PDF places each student on a separate page'],
    [str_contains($page, '.school-marksheet:not(:last-of-type)'), 'browser print does not append a blank page after the final marksheet'],
    [str_contains($page, 'width: 194mm !important') && str_contains($page, 'table-layout: fixed'), 'Admin browser print restores A4 width and fixed table layout'],
    [str_contains($printStyles, '.marksheet-pdf-header {') && str_contains($printStyles, 'marksheet-pdf-photo { width: 18mm; text-align: right !important; }') && str_contains($printStyles, 'marksheet-pdf-qr { width: 17mm; text-align: right !important; }'), 'browser print restores the PDF-style right-aligned photo and QR header'],
    [str_contains($printStyles, '.marksheet-head-sign {') && str_contains($printStyles, '.marksheet-head-sign td { width: 50%; }') && !str_contains($printStyles, '.marksheet-head-sign { display: none;'), 'browser print restores the two-column signature block alignment'],
    [str_contains($printStyles, '.marksheet-head-sign-label {') && str_contains($printStyles, 'max-width: 38.4mm;') && str_contains($printStyles, 'margin: 0 auto;'), 'browser print centers signature lines to the seal width'],
    [str_contains($printStyles, 'school-marksheet-table thead th:nth-child(1)') && str_contains($printStyles, 'tbody td:nth-child(1) { width: 34%; }') && str_contains($printStyles, 'tbody td:nth-child(9) { width: 8%; }'), 'browser print reserves extra width for subject names while fitting the remaining columns'],
    [str_contains($page, '@media screen and (max-width: 767px)'), 'marksheet page has a mobile screen layout'],
    [str_contains($page, 'form[data-student-filter] .row > [class*="col-"]') && str_contains($page, '@media screen and (max-width: 575px)'), 'marksheet filters and sheet actions stack on small screens'],
    [str_contains($page, '#adminMarksheetSheets .school-marksheet {') && str_contains($page, 'width: 100%;'), 'generated marksheets fit the mobile container'],
    [str_contains($page, '.marksheet-pdf-header tbody') && str_contains($page, 'grid-template-columns: 56px minmax(0, 1fr) 56px'), 'marksheet header uses a stable mobile grid'],
    [str_contains($page, '.marksheet-pdf-meta-row.is-placement td') && str_contains($page, 'width: calc(50% - .2rem) !important'), 'marksheet identity fields wrap into mobile rows'],
    [str_contains($page, '.marksheet-pdf-summary td.is-gpa') && str_contains($page, '.marksheet-pdf-grade-scale tr'), 'marksheet summary and grade scale wrap on mobile'],
    [str_contains($page, 'tbody > tr > td::before') && str_contains($page, 'content: attr(data-label)'), 'subject rows become labeled mobile cards'],
    [str_contains($content, 'class="marksheet-gpa-value"') && str_contains($content, 'class="marksheet-gpa-meter"'), 'subject GPA shows a numeric value with a proportional meter'],
    [str_contains($content, 'examRoutineSubjectLabel($subject)') && str_contains($page, 'display: block !important;') && str_contains($page, 'td:not(.marksheet-grade-cell):not(.marksheet-gpa-cell)') && str_contains($page, 'color: #17231c !important;') && str_contains($page, 'td.marksheet-obtained.is-fail'), 'mobile marksheet values remain readable in dark mode while fail marks stay red'],
    [str_contains($page, '.school-grade-pill.is-screen') && str_contains($page, 'display: inline-flex !important;') && str_contains($page, '.marksheet-pdf-grade-pill.is-print'), 'mobile subject cards show the screen grade pill instead of the PDF pill'],
    [str_contains($page, 'marksheet-gpa-cell.is-fail .marksheet-gpa-value') && str_contains($page, 'linear-gradient(145deg, #fffafa, #fff0ee)'), 'mobile fail grade and GPA receive a distinct alert treatment'],
    [str_contains($page, '#adminMarksheetSheets .school-marksheet .marksheet-head-sign { display: none; }'), 'teacher and head-teacher signatures are hidden on mobile screen'],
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
