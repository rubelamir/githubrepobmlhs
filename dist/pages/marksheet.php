<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once dirname(__DIR__, 2) . '/bmlhs/includes/site.php';
require_once dirname(__DIR__, 2) . '/shared/academics.php';
require_once dirname(__DIR__, 2) . '/shared/head-seal.php';
require_once dirname(__DIR__, 2) . '/shared/mpdf-bangla.php';
require_once dirname(__DIR__, 2) . '/bmlhs/includes/marksheet-sheet-css.php';
requireAuthentication('../examples/login-v2.php');
requirePanelModule('marksheet');

$db = getDatabaseConnection();
$settings = schoolSettings($db);
$school = $settings;
$teacher = getAuthenticatedTeacher();
$seeAllClasses = canManageModule('marksheet', $teacher);
$basePath = '../';
$pageTitle = 'মার্কশিট | School Admin';
$exams = schoolExams($db, true);
$classes = schoolClasses($db);
$sessionYears = [];
for ($year = (int) date('Y') + 1; $year >= 2015; $year--) {
    $sessionYears[] = (string) $year;
}

$examId = (int) ($_GET['exam'] ?? 0);
$classId = (int) ($_GET['cls'] ?? 0);
$sectionId = (int) ($_GET['sections'] ?? 0);
$sessionYear = trim((string) ($_GET['session_year'] ?? date('Y')));
$rollFilter = trim((string) ($_GET['cls_roll'] ?? ''));
$loadSheets = (string) ($_GET['load'] ?? '') === '1';
$downloadPdf = (string) ($_GET['download'] ?? '') === 'pdf';

if ($sessionYear !== '' && !in_array($sessionYear, $sessionYears, true)) {
    array_unshift($sessionYears, $sessionYear);
}

$scope = ['entire' => [], 'sections' => []];
if (!$seeAllClasses) {
    $scope = classTeacherScope($db, $teacher, $sessionYear);
    $classes = array_values(array_filter(
        $classes,
        static fn (array $class): bool => isset($scope['entire'][(int) $class['id']])
            || isset($scope['sections'][(int) $class['id']])
    ));
    if ($classId > 0 && !isset($scope['entire'][$classId]) && !isset($scope['sections'][$classId])) {
        $classId = 0;
        $sectionId = 0;
    }
}

$sections = $classId > 0 ? schoolSections($db, $classId) : [];
if (!$seeAllClasses && $classId > 0 && !isset($scope['entire'][$classId])) {
    $sections = array_values(array_filter(
        $sections,
        static fn (array $section): bool => isset($scope['sections'][$classId][(int) $section['id']])
    ));
    if ($sectionId > 0 && !isset($scope['sections'][$classId][$sectionId])) {
        $sectionId = 0;
    }
}
$sectionId = studentFilterSectionId($sections, $classId, $sectionId);
$filterNotice = $loadSheets ? studentFilterSelectionNotice($sections, $classId, $sectionId) : '';
if ($filterNotice !== '') {
    $loadSheets = false;
}

$examName = '';
$showMeritRank = true;
$examPubliclyPublished = false;
foreach ($exams as $exam) {
    if ((int) $exam['id'] === $examId) {
        $examName = trim((string) ($exam['exam_name_bangla'] ?? $exam['exam_name_english'] ?? ''));
        $showMeritRank = (int) ($exam['public_merit_rank_enabled'] ?? 1) === 1;
        $examPubliclyPublished = (int) ($exam['public_results_enabled'] ?? 0) === 1;
        break;
    }
}

if (!function_exists('resultGradeClass')) {
    function resultGradeClass(string $grade): string
    {
        return $grade === 'F' ? 'is-fail' : ($grade === 'A+' ? 'is-top' : 'is-pass');
    }
}

$summaries = [];
$subjectHighestMarks = [];
if ($loadSheets && $examName !== '' && $classId > 0 && $sessionYear !== '') {
    $summaries = classExamResultSummaries($db, $classId, $sectionId, $sessionYear, $examId);
    foreach ($summaries as $row) {
        foreach ($row['sheet']['rows'] as $paper) {
            $subjectId = (int) $paper['subject']['id'];
            $subjectHighestMarks[$subjectId] = max(
                (float) ($subjectHighestMarks[$subjectId] ?? 0),
                (float) $paper['total']
            );
        }
    }

    if ($rollFilter !== '') {
        $rollValues = studentIdCardRollFilterValues($rollFilter);
        if ($rollValues !== []) {
            $allowedRolls = array_fill_keys(array_map('strval', $rollValues), true);
            $summaries = array_values(array_filter(
                $summaries,
                static fn (array $row): bool => isset($allowedRolls[(string) ($row['student']['cls_roll'] ?? '')])
            ));
        }
    }
    $summaries = array_slice($summaries, 0, 200);
}

$pdfQuery = [
    'download' => 'pdf',
    'load' => '1',
    'exam' => $examId,
    'cls' => $classId,
    'sections' => $sectionId,
    'session_year' => $sessionYear,
];
if ($rollFilter !== '') {
    $pdfQuery['cls_roll'] = $rollFilter;
}
$pdfFile = 'marksheets-' . preg_replace('/[^A-Za-z0-9]+/', '', $sessionYear !== '' ? $sessionYear : 'session')
    . '-e' . $examId . '-c' . $classId . '-s' . $sectionId . '.pdf';

$markSheetsHtml = [];
if ($loadSheets && $examName !== '' && $summaries !== []) {
    foreach ($summaries as $summary) {
        $student = enrichStudentForMarksheet($db, $summary['student']);
        $selected = $summary;
        $sheet = $summary['sheet'];
        $stuSection = (int) ($student['sections'] ?? 0);
        $failedSubjects = array_values(array_filter(
            $sheet['rows'],
            static fn (array $paper): bool => (int) ($paper['subject']['is_optional'] ?? 0) !== 1
                && (string) $paper['grade'] === 'F'
        ));
        $marksheetPdf = $downloadPdf;
        $marksheetBulk = true;
        $marksheetShowHeadSeal = true;
        $marksheetElementId = 'marksheet-' . (int) $student['id'];
        $marksheetLogo = $downloadPdf
            ? str_replace('\\', '/', mpdfSchoolLogoPath($settings))
            : (!empty($settings['logo']) ? publicSiteUrl((string) $settings['logo']) : '');
        $photo = $downloadPdf
            ? mpdfStudentPhotoPath(isset($student['student_pic']) ? (string) $student['student_pic'] : null)
            : studentPhotoUrl($student['student_pic'] ?? null);
        if (!$downloadPdf && preg_match('#^https?://#i', $photo) !== 1) {
            $photo = publicAbsoluteUrl(ltrim($photo, '/'));
        }
        $marksheetQr = '';
        if ($examPubliclyPublished) {
            $marksheetUrl = publicAbsoluteUrl('result?' . http_build_query([
                'exam' => $examId,
                'session_year' => $sessionYear,
                'cls' => $classId,
                'sections' => $sectionId,
                'student_id' => (int) $student['id'],
            ]));
            $marksheetQr = banglaQrPngDataUri($marksheetUrl, 6);
        }
        ob_start();
        include dirname(__DIR__, 2) . '/bmlhs/marksheet-content.php';
        $markSheetsHtml[] = (string) ob_get_clean();
    }
}

if ($downloadPdf) {
    if (!$loadSheets || $examName === '' || $summaries === []) {
        redirectWithMessage(
            'marksheet.php?' . http_build_query(array_diff_key($pdfQuery, ['download' => true])),
            'warning',
            'PDF তৈরির আগে পরীক্ষা, শ্রেণি, শাখা ও শিক্ষাবর্ষ নির্বাচন করে মার্কশিট তৈরি করুন।'
        );
        exit;
    }
    try {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $mpdf = createBanglaMpdf(
            trim((string) ($settings['school_name_bn'] ?? '')) . ' - মার্কশিট',
            trim((string) ($settings['school_name_bn'] ?? 'School Admin')),
            'A4',
            'P'
        );
        $mpdf->SetMargins(8, 8, 8);
        $mpdf->SetAutoPageBreak(false, 6);
        $mpdf->WriteHTML(marksheetSheetCss(), \Mpdf\HTMLParserMode::HEADER_CSS);
        foreach ($markSheetsHtml as $index => $html) {
            if ($index > 0) {
                $mpdf->AddPage('P');
            }
            $mpdf->WriteHTML(
                mpdfClearBnDigitsHtml($html),
                \Mpdf\HTMLParserMode::HTML_BODY
            );
        }
        header('Cache-Control: no-store, max-age=0');
        $mpdf->Output($pdfFile, \Mpdf\Output\Destination::DOWNLOAD);
    } catch (Throwable $exception) {
        error_log('Admin marksheet PDF failed: ' . $exception->getMessage());
        redirectWithMessage(
            'marksheet.php?' . http_build_query(array_diff_key($pdfQuery, ['download' => true])),
            'danger',
            'PDF তৈরি করা যায়নি।'
        );
    }
    exit;
}

$pageStyles = marksheetSheetCss() . <<<'CSS'
.admin-marksheet-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
#adminMarksheetSheets { display: flex; flex-direction: column; align-items: center; gap: 1rem; }
#adminMarksheetSheets .school-marksheet { width: 190mm; max-width: 100%; box-shadow: 0 8px 22px rgba(15, 47, 38, .1); }
@media screen and (max-width: 767px) {
  .app-content > .container-fluid { padding-right: .55rem; padding-left: .55rem; }
  form[data-student-filter] .row > [class*="col-"] {
    flex: 0 0 100%;
    max-width: 100%;
  }
  form[data-student-filter] .card-body { padding: .75rem; }
  .admin-marksheet-actions { width: 100%; }
  .admin-marksheet-actions > * { flex: 1 1 auto; }
  #adminMarksheetSheets {
    align-items: stretch;
    width: 100%;
  }
  #adminMarksheetSheets .school-marksheet {
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
    padding: .8rem .65rem 1rem;
    overflow: visible;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-head-sign { display: none; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-header,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-header tbody,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-header tr {
    display: flex;
    flex-wrap: wrap;
    width: 100%;
    align-items: center;
    justify-content: center;
    gap: .55rem .75rem;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-header td {
    display: block;
    width: auto;
    padding: 0;
    text-align: center;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-logo { flex: 0 0 auto; order: 1; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-school { flex: 1 1 calc(100% - 4.5rem); order: 2; text-align: left; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-photo,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-qr { flex: 0 0 auto; order: 3; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-photo { margin-left: auto; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-qr { margin-right: auto; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-logo img,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-qr img { width: 56px; height: 56px; object-fit: contain; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-photo img { width: 64px; height: 80px; object-fit: cover; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-school h1 { font-size: 1.1rem; color: #0a221b; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-school p { font-size: .8rem; overflow-wrap: anywhere; color: #33443a; }
  #adminMarksheetSheets .school-marksheet .marksheet-school-address.is-labeled,
  #adminMarksheetSheets .school-marksheet .marksheet-school-meta.is-bn { display: none; }
  #adminMarksheetSheets .school-marksheet .marksheet-school-address.is-plain,
  #adminMarksheetSheets .school-marksheet .marksheet-school-meta.is-en { display: block; }
  #adminMarksheetSheets .school-marksheet-title { padding: .5rem .65rem; }
  #adminMarksheetSheets .school-marksheet-title h2 { font-size: 1.05rem; }
  #adminMarksheetSheets .school-marksheet-title span { font-size: .9rem; }
  #adminMarksheetSheets .school-marksheet .ms-label { font-size: .72rem; color: #2f433c; }
  #adminMarksheetSheets .school-marksheet .ms-value { font-size: .92rem; color: #0f241c; overflow-wrap: anywhere; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta tbody,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta tr,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-nest { display: block; width: 100%; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-row,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-row tbody,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-row tr,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-summary,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-summary tbody,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-summary tr {
    display: flex;
    flex-wrap: wrap;
    width: 100%;
    gap: .4rem;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-row td {
    display: block;
    box-sizing: border-box;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-row.is-placement td,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-row.is-records td {
    width: calc(50% - .2rem) !important;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-row.is-names td,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-row.is-contact td { width: 100% !important; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-summary td { display: block; box-sizing: border-box; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-summary td.is-result,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-summary td.is-total { width: calc(50% - .2rem); }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-summary td.is-gpa,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-summary td.is-grade,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-summary td.is-rank { width: calc(33.333% - .27rem); }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-grade-scale,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-grade-scale tbody,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-grade-scale tr {
    display: flex;
    flex-wrap: wrap;
    width: 100%;
    align-items: center;
    gap: .2rem .35rem;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-grade-scale th,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-grade-scale td {
    display: block;
    width: auto;
    white-space: normal;
    text-align: left;
    padding: .28rem .4rem;
    color: #1c3229;
    font-size: .78rem;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-grade-scale th { flex: 1 0 100%; }
  #adminMarksheetSheets .school-marksheet .table-responsive { overflow-x: visible; }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table { min-width: 0; width: 100%; font-size: .7rem; }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table thead th {
    white-space: normal;
    padding: .35rem .1rem;
    font-size: .66rem;
    line-height: 1.15;
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table > :not(caption) > * > * { padding: .35rem .15rem; }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table td,
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table th {
    overflow-wrap: anywhere;
  }
  #adminMarksheetSheets .school-marksheet-table-wrap {
    overflow-x: visible;
  }
}
@media screen and (max-width: 575px) {
  .app-content-header .container-fluid { padding-right: .55rem; padding-left: .55rem; }
  form[data-student-filter] .form-label { margin-bottom: .25rem; }
  form[data-student-filter] .row { row-gap: .65rem; }
  .admin-marksheet-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .admin-marksheet-actions .btn { width: 100%; }
  #adminMarksheetSheets .school-marksheet {
    padding-right: .45rem;
    padding-left: .45rem;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-header {
    display: grid;
    grid-template-columns: 56px minmax(0, 1fr) 56px;
    gap: .45rem .55rem;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-header tbody,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-header tr { display: contents; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-logo { grid-column: 1; grid-row: 1; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-school { grid-column: 2 / -1; grid-row: 1; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-photo { grid-column: 1 / 2; grid-row: 2; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-qr { grid-column: 3; grid-row: 2; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-nest { padding: .25rem !important; }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table thead { display: none; }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table,
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tbody {
    display: block;
    width: 100%;
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tbody > tr {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: .15rem .75rem;
    padding: .55rem .6rem;
    margin-bottom: .55rem;
    border: 1px solid #dbe7e0;
    border-radius: .5rem;
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tbody > tr > td {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: .4rem;
    min-width: 0;
    border: 0;
    padding: .1rem 0;
    text-align: right;
    background: transparent;
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tbody > tr > td::before {
    content: attr(data-label);
    color: #5a6f66;
    font-weight: 400;
    font-size: .72rem;
    text-align: left;
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tbody > tr > td.marksheet-grade-cell,
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tbody > tr > td.marksheet-gpa-cell {
    min-height: 4.25rem;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    gap: .25rem;
    padding: .45rem .3rem !important;
    border: 1px solid #d7e6dd !important;
    border-radius: .7rem;
    background: linear-gradient(145deg, #fbfdfc, #edf5f0) !important;
    box-shadow: 0 2px 8px rgba(15, 47, 38, .06);
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tbody > tr > td.marksheet-grade-cell::before,
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tbody > tr > td.marksheet-gpa-cell::before {
    width: 100%;
    color: #52675d;
    font-size: .66rem;
    font-weight: 700;
    text-align: center;
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table .school-grade-pill.is-screen {
    display: inline-flex !important;
    min-width: 2.8rem;
    justify-content: center;
    padding: .16rem .65rem;
    border: 1px solid rgba(23, 60, 49, .08);
    border-radius: 999px;
    font-size: .95rem;
    line-height: 1.25;
    box-shadow: 0 2px 5px rgba(15, 47, 38, .08);
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table .marksheet-pdf-grade-pill.is-print {
    display: none !important;
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tbody > tr > td.marksheet-grade-cell.is-fail {
    border-color: #f1c8c4 !important;
    background: linear-gradient(145deg, #fffafa, #fff0ee) !important;
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tbody > tr > td.marksheet-gpa-cell.is-fail {
    border-color: #f1c8c4 !important;
    background: linear-gradient(145deg, #fffafa, #fff0ee) !important;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-gpa-value {
    color: #145b39;
    font-size: 1.05rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    line-height: 1.1;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-gpa-cell.is-fail .marksheet-gpa-value {
    color: #b42318;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-gpa-meter {
    display: block;
    width: 3.25rem;
    height: .24rem;
    overflow: hidden;
    border-radius: 999px;
    background: #dce8e1;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-gpa-meter > span {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: linear-gradient(90deg, #37a56b, #17633e);
  }
  #adminMarksheetSheets .school-marksheet .marksheet-gpa-cell.is-fail .marksheet-gpa-meter > span {
    background: linear-gradient(90deg, #ef9a91, #b42318);
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tbody > tr > td:first-child {
    grid-column: 1 / -1;
    display: block;
    text-align: left;
    font-size: .95rem;
    padding: 0 0 .3rem;
    margin-bottom: .2rem;
    border-bottom: 1px dashed #cfdcd4;
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tbody > tr > td:first-child::before { content: none; }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tfoot { display: block; }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tfoot > tr {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: .4rem;
    padding: .55rem;
    border-radius: .5rem;
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tfoot > tr > th {
    display: block;
    text-align: center !important;
    border: 0;
    padding: 0;
  }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tfoot > tr > th:first-child { grid-column: 1 / -1; }
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table tfoot > tr > th[data-label]::before {
    content: attr(data-label);
    display: block;
    font-size: .68rem;
  }
}
@media print {
  @page { size: A4 portrait; margin: 8mm; }
  html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
  .app-sidebar, .app-header, .app-footer, .app-content-header, .no-print { display: none !important; }
  .app-wrapper, .app-main, .app-content, .app-content > .container-fluid { display: block !important; width: 100% !important; max-width: none !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; background: #fff !important; }
  #adminMarksheetSheets { display: block !important; }
  #adminMarksheetSheets .school-marksheet { width: 194mm !important; max-width: 194mm !important; box-sizing: border-box; box-shadow: none !important; margin: 0 !important; break-inside: auto !important; page-break-inside: auto !important; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-header {
    display: table !important;
    width: 100% !important;
    table-layout: fixed;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-header tbody { display: table-row-group !important; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-header tr { display: table-row !important; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-header td { display: table-cell !important; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-logo { width: 17mm; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-photo { width: 18mm; text-align: right !important; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-qr { width: 17mm; text-align: right !important; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-school { width: auto; }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-row,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-summary,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-grade-scale,
  #adminMarksheetSheets .school-marksheet .marksheet-head-sign {
    display: table !important;
    width: 100% !important;
    overflow: visible !important;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta tbody,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-row tbody,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-summary tbody,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-grade-scale tbody,
  #adminMarksheetSheets .school-marksheet .marksheet-head-sign tbody {
    display: table-row-group !important;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta tr,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-row tr,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-summary tr,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-grade-scale tr,
  #adminMarksheetSheets .school-marksheet .marksheet-head-sign tr {
    display: table-row !important;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta td,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-meta-row td,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-summary td,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-grade-scale th,
  #adminMarksheetSheets .school-marksheet .marksheet-pdf-grade-scale td,
  #adminMarksheetSheets .school-marksheet .marksheet-head-sign td {
    display: table-cell !important;
  }
  #adminMarksheetSheets .school-marksheet .marksheet-head-sign td { width: 50%; }
  #adminMarksheetSheets .school-marksheet .marksheet-head-sign-label {
    width: 38.4mm;
    max-width: 38.4mm;
    margin: 0 auto;
    box-sizing: border-box;
  }
  #adminMarksheetSheets .school-marksheet-table-wrap { overflow: visible !important; }
  #adminMarksheetSheets .school-marksheet .school-marksheet-table,
  #adminMarksheetSheets .school-marksheet .table.school-marksheet-table {
    display: table !important;
    width: 100% !important;
    table-layout: fixed;
  }
  #adminMarksheetSheets .school-marksheet .school-marksheet-table thead th:nth-child(1),
  #adminMarksheetSheets .school-marksheet .school-marksheet-table tbody td:nth-child(1) { width: 34%; }
  #adminMarksheetSheets .school-marksheet .school-marksheet-table thead th:nth-child(2),
  #adminMarksheetSheets .school-marksheet .school-marksheet-table tbody td:nth-child(2),
  #adminMarksheetSheets .school-marksheet .school-marksheet-table thead th:nth-child(3),
  #adminMarksheetSheets .school-marksheet .school-marksheet-table tbody td:nth-child(3) { width: 8%; }
  #adminMarksheetSheets .school-marksheet .school-marksheet-table thead th:nth-child(4),
  #adminMarksheetSheets .school-marksheet .school-marksheet-table tbody td:nth-child(4),
  #adminMarksheetSheets .school-marksheet .school-marksheet-table thead th:nth-child(5),
  #adminMarksheetSheets .school-marksheet .school-marksheet-table tbody td:nth-child(5),
  #adminMarksheetSheets .school-marksheet .school-marksheet-table thead th:nth-child(6),
  #adminMarksheetSheets .school-marksheet .school-marksheet-table tbody td:nth-child(6) { width: 7%; }
  #adminMarksheetSheets .school-marksheet .school-marksheet-table thead th:nth-child(7),
  #adminMarksheetSheets .school-marksheet .school-marksheet-table tbody td:nth-child(7) { width: 12%; }
  #adminMarksheetSheets .school-marksheet .school-marksheet-table thead th:nth-child(8),
  #adminMarksheetSheets .school-marksheet .school-marksheet-table tbody td:nth-child(8) { width: 9%; }
  #adminMarksheetSheets .school-marksheet .school-marksheet-table thead th:nth-child(9),
  #adminMarksheetSheets .school-marksheet .school-marksheet-table tbody td:nth-child(9) { width: 8%; }
  #adminMarksheetSheets .school-marksheet .school-marksheet-table thead,
  #adminMarksheetSheets .school-marksheet .school-marksheet-table tbody,
  #adminMarksheetSheets .school-marksheet .school-marksheet-table tfoot {
    display: table-row-group !important;
  }
  #adminMarksheetSheets .school-marksheet .school-marksheet-table tr {
    display: table-row !important;
  }
  #adminMarksheetSheets .school-marksheet .school-marksheet-table th,
  #adminMarksheetSheets .school-marksheet .school-marksheet-table td {
    display: table-cell !important;
    width: auto;
    white-space: normal;
    overflow-wrap: anywhere;
  }
  #adminMarksheetSheets .school-marksheet:not(:last-of-type) { break-after: page !important; page-break-after: always !important; }
}
CSS;

include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header no-print">
          <div class="container-fluid d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div>
              <h3 class="mb-0">মার্কশিট / Mark Sheet</h3>
              <p class="text-secondary mb-0">পরীক্ষা, শ্রেণী ও শাখা অনুযায়ী ফলাফলের মার্কশিট তৈরি, প্রিন্ট ও PDF ডাউনলোড করুন।</p>
            </div>
            <?php if ($markSheetsHtml !== []): ?>
              <div class="admin-marksheet-actions">
                <button class="btn btn-primary" type="button" onclick="window.print()">প্রিন্ট</button>
                <a class="btn btn-outline-success" href="<?= h('marksheet.php?' . http_build_query($pdfQuery)) ?>">
                  <i class="bi bi-file-earmark-pdf me-1"></i>PDF ডাউনলোড
                </a>
              </div>
            <?php endif; ?>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <div class="no-print"><?php include __DIR__ . '/../includes/flash.php'; ?></div>
            <form method="get" class="card stat-card mb-3 no-print" data-student-filter data-sf-title="মার্কশিটের ফিল্টার"<?= $loadSheets ? ' data-sf-applied="1" data-sf-result-count="' . count($summaries) . '"' : '' ?>>
              <div class="card-body">
                <div class="row g-2 align-items-end">
                  <div class="col-md-2">
                    <label class="form-label">শিক্ষাবর্ষ</label>
                    <select class="form-select" name="session_year">
                      <?php foreach ($sessionYears as $year): ?>
                        <option value="<?= h($year) ?>" <?= $sessionYear === $year ? 'selected' : '' ?>><?= h(bnDigits($year)) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-md-3">
                    <label class="form-label">পরীক্ষা</label>
                    <select class="form-select" name="exam" required>
                      <option value="">নির্বাচন করুন</option>
                      <?php foreach ($exams as $exam): ?>
                        <option value="<?= (int) $exam['id'] ?>" <?= $examId === (int) $exam['id'] ? 'selected' : '' ?>>
                          <?= h((string) ($exam['exam_name_bangla'] ?? $exam['exam_name_english'] ?? '')) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-md-2">
                    <label class="form-label">শ্রেণী</label>
                    <select class="form-select" name="cls" required>
                      <option value="">নির্বাচন করুন</option>
                      <?php foreach ($classes as $class): ?>
                        <option value="<?= (int) $class['id'] ?>" <?= $classId === (int) $class['id'] ? 'selected' : '' ?>>
                          <?= h((string) ($class['class_name_ban'] ?? $class['class_name'] ?? '')) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-md-2">
                    <label class="form-label">শাখা</label>
                    <select class="form-select" name="sections" required data-sf-sections>
                      <?= studentFilterSectionOptionsHtml($sections, $classId, $sectionId > 0 ? (string) $sectionId : '') ?>
                    </select>
                  </div>
                  <div class="col-md-2">
                    <label class="form-label">রোল <span class="text-secondary fw-normal">(ঐচ্ছিক)</span></label>
                    <input class="form-control" type="text" name="cls_roll" value="<?= h($rollFilter) ?>" placeholder="১, ৫, ৮-১২">
                  </div>
                  <div class="col-md-1">
                    <input type="hidden" name="load" value="1">
                    <button class="btn btn-primary w-100" type="submit">তৈরি</button>
                  </div>
                </div>
              </div>
            </form>
            <?php if ($filterNotice !== ''): ?>
              <div class="alert alert-warning no-print"><i class="bi bi-exclamation-triangle me-1"></i><?= h($filterNotice) ?></div>
            <?php elseif ($loadSheets && $examName === ''): ?>
              <div class="alert alert-warning no-print">নির্বাচিত পরীক্ষাটি পাওয়া যায়নি।</div>
            <?php elseif ($loadSheets && $summaries === []): ?>
              <div class="alert alert-warning no-print">এই ফিল্টারে কোনো ফলাফল পাওয়া যায়নি। পরীক্ষা, শ্রেণি, শাখা ও নম্বর যাচাই করুন।</div>
            <?php endif; ?>
            <?php if ($markSheetsHtml !== []): ?>
              <div class="text-secondary small mb-2 no-print">
                <?= h($examName) ?> · <?= h(classLabel($db, $classId)) ?> · <?= h(sectionLabel($db, $sectionId)) ?>
                · সেশন <?= h(bnDigits($sessionYear)) ?> · <?= h(bnDigits((string) count($markSheetsHtml))) ?>টি মার্কশিট
              </div>
              <div id="adminMarksheetSheets">
                <?= implode("\n", $markSheetsHtml) ?>
                <?= headTeacherSealFitScript() ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
