<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once dirname(__DIR__, 2) . '/bmlhs/includes/site.php';
require_once dirname(__DIR__, 2) . '/shared/results-csv.php';
requireAuthentication('../examples/login-v2.php');

$db = getDatabaseConnection();
$settings = schoolSettings($db);
$teacher = getAuthenticatedTeacher();
$teacherMobile = (string) ($teacher['teacher_mobile'] ?? '');
$seeAll = canViewAllMarksheets($teacher);
$basePath = '../';
$pageTitle = 'Mark Entry | School Admin';

$exams = schoolExams($db, true);
$assignedSubjects = $seeAll ? [] : teacherAssignedSubjects($db, $teacherMobile);
$classes = schoolClasses($db);
if (!$seeAll) {
    $classIds = [];
    foreach ($assignedSubjects as $row) {
        $classIds[(int) $row['class_id']] = true;
    }
    $classes = array_values(array_filter(
        $classes,
        static fn (array $class): bool => isset($classIds[(int) $class['id']])
    ));
}

$examId = (int) ($_GET['exam'] ?? 0);
$classId = (int) ($_GET['cls'] ?? 0);
$sectionId = (int) ($_GET['sections'] ?? 0);
$subjectId = (int) ($_GET['subject_id'] ?? 0);
$bulkSubjectsMode = (($_GET['mode'] ?? '') === 'subjects');
$sessionYear = normalizeSessionYear((string) ($_GET['session_year'] ?? date('Y')));
if ($sessionYear === '') {
    $sessionYear = date('Y');
}
$sections = $classId > 0 ? schoolSections($db, $classId) : [];
$sectionId = studentFilterSectionId($sections, $classId, $sectionId);
$filterNotice = isset($_GET['cls']) ? studentFilterSelectionNotice($sections, $classId, $sectionId) : '';
$subjects = ($classId > 0 && $filterNotice === '') ? classSubjects($db, $classId, $sectionId) : [];
if (!$seeAll) {
    $subjects = filterSubjectsForTeacher($subjects, $teacherMobile);
}

$selectedSubject = null;
foreach ($subjects as $subject) {
    if ((int) $subject['id'] === $subjectId) {
        $selectedSubject = $subject;
        break;
    }
}
if ($selectedSubject === null && count($subjects) === 1) {
    $selectedSubject = $subjects[0];
    $subjectId = (int) $selectedSubject['id'];
}

$students = [];
$markMap = [];
$submission = null;
$isFinal = false;
$isOwnerTeacher = $selectedSubject !== null && canEditClassSubject($selectedSubject, $teacher);
if ($classId > 0 && $sessionYear !== '' && $selectedSubject !== null && $examId > 0) {
    $submission = markSubmissionRow($db, $classId, $sectionId, $sessionYear, $examId, $subjectId);
    $isFinal = $submission !== null && (string) $submission['status'] === 'submitted';

    $students = classSubjectRoster($db, $classId, $sectionId, $sessionYear, $selectedSubject);
    // The teacher who owns this subject can always see their own draft work;
    // everyone else (head/admin viewers) only sees marks after Final Submit.
    $markMap = marksByStudentForSubject($db, $classId, $sectionId, $sessionYear, $examId, $subjectId, !$isOwnerTeacher, true);
}

$canEditMarks = $isOwnerTeacher && !$isFinal;
$editableSubjects = array_values(array_filter(
    $subjects,
    static fn (array $subjectRow): bool => canEditClassSubject($subjectRow, $teacher)
));
$canReopenSubmission = $seeAll && $isFinal;
$examName = '';
foreach ($exams as $exam) {
    if ((int) $exam['id'] === $examId) {
        $examName = trim((string) ($exam['exam_name_bangla'] ?? $exam['exam_name_english'] ?? ''));
        break;
    }
}
$className = '';
foreach ($classes as $class) {
    if ((int) $class['id'] === $classId) {
        $className = trim((string) ($class['class_name_ban'] ?: $class['class_name']));
        break;
    }
}
$sectionName = '';
foreach ($sections as $section) {
    if ((int) $section['id'] === $sectionId) {
        $sectionName = trim((string) ($section['section_name_ban'] ?: $section['section_name']));
        break;
    }
}
$printLogo = !empty($settings['logo']) ? publicSiteUrl((string) $settings['logo']) : '';
$printSchoolName = trim((string) ($settings['school_name_bn'] ?? ''));
$printAddress = schoolPlainAddress((string) ($settings['address'] ?? ''));
$printEiin = trim((string) ($settings['eiin'] ?? ''));
$printMobile = publicStaffMobileDisplay((string) ($settings['mobile'] ?? ''));
$resultsQuery = [
    'exam' => $examId,
    'cls' => $classId,
    'sections' => $sectionId,
    'session_year' => $sessionYear,
    'subject_id' => $subjectId,
];
if ($bulkSubjectsMode) {
    $resultsQuery['mode'] = 'subjects';
}
$pdfQuery = ['download' => 'pdf'] + $resultsQuery;
$pdfFile = 'marksheet-' . preg_replace('/[^A-Za-z0-9]+/', '', $sessionYear)
    . '-e' . $examId . '-c' . $classId . '-s' . $subjectId . '.pdf';
$csvFile = 'marks-' . preg_replace('/[^A-Za-z0-9]+/', '', $sessionYear)
    . '-e' . $examId . '-c' . $classId . '-s' . $subjectId . '.csv';

if (in_array((string) ($_GET['download'] ?? ''), ['csv', 'template'], true)) {
    if ($selectedSubject === null || $examId < 1 || $classId < 1 || $sessionYear === '' || $students === []) {
        redirectWithMessage(
            'results.php?' . http_build_query($resultsQuery),
            'warning',
            'CSV তৈরির জন্য পরীক্ষা, শ্রেণি, বিষয় নির্বাচন করে মার্কশিট লোড করুন।'
        );
        exit;
    }

    if (($_GET['download'] ?? '') === 'csv' && !$seeAll && !$isOwnerTeacher) {
        http_response_code(403);
        exit('এই বিষয়ের ফলাফল export করার অনুমতি নেই।');
    }

    $csvRows = [['roll', 'student_name', 'mcq', 'cq', 'practical', 'total', 'grade']];
    foreach ($students as $student) {
        $studentId = (int) $student['id'];
        $mark = $markMap['id:' . $studentId] ?? $markMap['roll:' . (string) $student['cls_roll']] ?? [];
        $mcq = formatMarkValue($mark['mcq'] ?? '');
        $cq = formatMarkValue($mark['cq'] ?? '');
        $practical = formatMarkValue($mark['practical'] ?? '');
        $hasMarks = $mcq !== '' || $cq !== '' || $practical !== '';
        $total = (float) $mcq + (float) $cq + (float) $practical;
        $fullMarks = (float) ($selectedSubject['full_marks'] ?? 100);
        $csvRows[] = [
            (string) $student['cls_roll'],
            (string) ($student['name_ban'] ?: $student['name_eng']),
            ($_GET['download'] ?? '') === 'template' ? '' : $mcq,
            ($_GET['download'] ?? '') === 'template' ? '' : $cq,
            ($_GET['download'] ?? '') === 'template' ? '' : $practical,
            ($_GET['download'] ?? '') === 'template' || !$hasMarks ? '' : (string) $total,
            ($_GET['download'] ?? '') === 'template' || !$hasMarks
                ? ''
                : subjectPaperGrade($selectedSubject, $mcq, $cq, $practical),
        ];
    }

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . ($_GET['download'] ?? '') . '-' . $csvFile . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo encodeResultsCsv($csvRows);
    exit;
}

$pageStyles = <<<'CSS'
.results-mark-sheet .mark-input {
  min-height: 44px;
  font-size: 16px;
  text-align: center;
  touch-action: manipulation;
}
.results-mark-sheet .mark-field { position: relative; min-width: 4.5rem; }
.results-mark-sheet .mark-input.is-invalid {
  border-color: #b42318 !important;
  background-color: #fef3f2 !important;
  box-shadow: 0 0 0 .2rem rgba(180, 35, 24, 0.12);
}
.results-mark-sheet .mark-error {
  display: none;
  margin-top: .2rem;
  font-size: .72rem;
  font-weight: 700;
  line-height: 1.25;
  color: #b42318;
}
.results-mark-sheet .mark-error:not([hidden]) { display: flex; align-items: flex-start; gap: .25rem; }
.results-mark-sheet .mark-error-icon { flex: 0 0 auto; }
.results-mark-summary {
  display: none;
  margin: .75rem 1rem 0;
  padding: .65rem .8rem;
  border-radius: .65rem;
  background: #fef3f2;
  border: 1px solid #f5c2c0;
  color: #912018;
  font-weight: 700;
  font-size: .9rem;
}
.results-mark-summary:not([hidden]) { display: block; }
.results-mark-sheet .mark-total.is-over,
.results-mark-sheet .mark-total.is-fail,
.results-mark-sheet .mark-grade.is-fail,
.results-mark-sheet .mark-total.is-over .mark-value,
.results-mark-sheet .mark-total.is-fail .mark-value,
.results-mark-sheet .mark-grade.is-fail .mark-value {
  color: #b42318 !important;
  font-weight: 800 !important;
}
.results-mark-sheet .mark-identity {
  display: contents;
}
.results-mark-sheet .mark-identity-name { display: none; }
.results-mark-sheet .mark-photo { display: none; }
.results-mark-sheet .mark-roll-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 2.4rem;
  padding: .15rem .45rem;
  border-radius: .5rem;
  background: #e7f1ec;
  color: #0f2f26;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  line-height: 1.2;
}
.results-mark-sheet .mark-student-name { font-weight: 700; color: #173c31; }
.results-mark-sheet .mark-student-name-en {
  display: block;
  margin-top: .15rem;
  font-size: .78rem;
  font-weight: 500;
  color: #5a6f66;
  line-height: 1.25;
}
.results-print-heading { display: none; }
/* Card layout for phones + coarse touch tablets (incl. landscape phones). */
@media screen and (max-width: 767px),
screen and (max-width: 1024px) and (hover: none) and (pointer: coarse) {
  /* CSV import/export is desktop-only on phones and coarse touch tablets. */
  .results-csv-panel { display: none !important; }
  .results-mark-sheet {
    max-width: 100%;
    /* Do not clip the sheet itself — overflow here breaks position:sticky Save. */
    overflow: visible;
  }
  .results-mark-sheet > .card-header {
    gap: .75rem !important;
    padding: .85rem 1rem;
  }
  .results-mark-sheet > .card-header .btn { min-height: 42px; }
  /* One Save on mobile: keep sticky footer, hide the header duplicate. */
  .results-mark-sheet > .card-header .results-save {
    display: none !important;
  }
  .results-mark-sheet > .card-header .d-flex.gap-2 {
    width: 100%;
  }
  .results-mark-sheet > .card-header .d-flex.gap-2 > .btn {
    flex: 1 1 calc(50% - .35rem);
  }
  .results-mark-sheet .sf-table-tools {
    width: 100%;
    padding: .55rem .75rem .35rem;
    border-bottom: 0;
  }
  .results-mark-sheet .sf-table-search {
    flex: 1 1 100%;
    max-width: none;
  }
  .results-mark-sheet .sf-table-search .form-control {
    min-height: 44px;
    font-size: 16px;
  }
  .results-mark-sheet .mark-error:not([hidden]) {
    margin-top: .35rem;
    font-size: .78rem;
  }
  .results-mark-sheet #resultsMarkSummary:not([hidden]) {
    margin: .65rem .75rem 0;
  }
  .results-mark-sheet .card-body {
    max-width: 100%;
    overflow-x: clip;
  }
  /* Only editable sheets need Save clearance — view-only final sheets stay tight. */
  #resultsMarkForm.results-mark-sheet .card-body {
    /* Beat Bootstrap .p-0 so last cards can clear the sticky Save bar. */
    padding-bottom: calc(5.75rem + env(safe-area-inset-bottom, 0px)) !important;
  }
  .results-mark-sheet .table-responsive {
    max-width: 100%;
    overflow-x: hidden;
    padding: .45rem .75rem .85rem;
    box-sizing: border-box;
  }
  .results-mark-sheet table,
  .results-mark-sheet table tbody {
    display: block;
    width: 100% !important;
    min-width: 0 !important;
    max-width: 100% !important;
  }
  .results-mark-sheet table thead { display: none !important; }
  .results-mark-sheet table tbody tr[data-mark-row] {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    column-gap: .55rem;
    row-gap: .65rem;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
    margin: 0 0 .9rem;
    padding: 0 .75rem .95rem;
    border: 1px solid #d2e0d8;
    border-radius: 1rem;
    background: #fff;
    box-shadow: 0 10px 28px rgba(15, 47, 38, 0.08);
    /* visible so validation errors are not clipped under the card edge */
    overflow: visible;
  }
  .results-mark-sheet table tbody tr[data-mark-row][hidden] {
    display: none !important;
  }
  .results-mark-sheet table.table-striped > tbody > tr[data-mark-row] > *:not(.mark-roll) {
    --bs-table-bg-type: transparent;
    background: transparent !important;
  }
  .results-mark-sheet .mark-roll {
    grid-column: 1 / -1;
    display: block;
    width: auto;
    max-width: none;
    margin: 0 -.75rem .15rem;
    padding: 0 !important;
    border: 0;
    /* Match the card's top corners (overflow:visible on the card no longer clips these). */
    border-radius: 1rem 1rem 0 0;
    overflow: hidden;
    --bs-table-bg-type: transparent;
    background: linear-gradient(135deg, #12352c 0%, #1a4d3e 100%) !important;
    color: #fff;
  }
  .results-mark-sheet .mark-name { display: none !important; }
  .results-mark-sheet .mark-identity {
    display: flex;
    align-items: center;
    gap: .45rem;
    /* Tighter left inset so the roll sits closer to the card edge and the name gets the freed width. */
    padding: .7rem .5rem .7rem .15rem;
    min-width: 0;
  }
  .results-mark-sheet .mark-identity-name { display: block; min-width: 0; flex: 1 1 auto; }
  .results-mark-sheet .mark-roll::before { content: none; }
  .results-mark-sheet .mark-roll-badge {
    flex: 0 0 auto;
    min-width: 3rem;
    min-height: 3rem;
    padding: .35rem .55rem;
    border-radius: .8rem;
    background: #fff;
    color: #0a221b;
    font-size: 1.2rem;
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.12);
  }
  .results-mark-sheet .mark-photo {
    display: block;
    flex: 0 0 auto;
    width: 2.5rem;
    height: 3.15rem;
    object-fit: cover;
    border-radius: .4rem;
    border: 1px solid rgba(255, 255, 255, 0.4);
    background: #fff;
  }
  .results-mark-sheet .mark-roll .mark-student-name {
    color: #fff;
    font-size: 1.08rem;
    line-height: 1.35;
    overflow-wrap: anywhere;
  }
  .results-mark-sheet .mark-roll .mark-student-name-en {
    color: rgba(255, 255, 255, 0.82);
    font-size: .78rem;
  }
  .results-mark-sheet tbody tr[data-mark-row] > td:not(.mark-roll):not(.mark-name) {
    display: flex;
    flex-direction: column;
    gap: .35rem;
    margin: 0;
    padding: 0;
    border: 0;
    background: transparent;
    min-width: 0;
    max-width: 100%;
    /* Dark Admin theme sets table cell color to white; force readable ink on white cards. */
    color: #0f241c !important;
    --bs-table-color: #0f241c;
    --bs-table-color-type: #0f241c;
    --bs-table-color-state: #0f241c;
    font-size: 1.05rem;
    font-weight: 800;
  }
  .results-mark-sheet tbody tr[data-mark-row] > td:not(.mark-roll):not(.mark-name)::before {
    content: attr(data-label);
    color: #2f433c;
    font-size: .72rem;
    font-weight: 700;
    letter-spacing: .01em;
  }
  /* Keep Total | Grade as a paired final row even when component count is odd. */
  .results-mark-sheet tbody tr[data-mark-row] > td.mark-total {
    grid-column: 1;
    font-size: 1.05rem;
    font-weight: 800;
    color: #0f241c !important;
  }
  .results-mark-sheet tbody tr[data-mark-row] > td.mark-grade {
    grid-column: 2;
    font-size: 1.05rem;
    font-weight: 800;
    color: #0f241c !important;
  }
  /* Single-component papers: MCQ-only / CQ-only / Practical-only spans full width. */
  .results-mark-sheet tbody tr[data-mark-row]:not(:has(> td[data-label="CQ"])):not(:has(> td[data-label="Practical"])) > td[data-label="MCQ"],
  .results-mark-sheet tbody tr[data-mark-row]:not(:has(> td[data-label="MCQ"])):not(:has(> td[data-label="Practical"])) > td[data-label="CQ"],
  .results-mark-sheet tbody tr[data-mark-row]:not(:has(> td[data-label="MCQ"])):not(:has(> td[data-label="CQ"])) > td[data-label="Practical"] {
    grid-column: 1 / -1;
  }
  .results-mark-sheet tbody tr[data-mark-row] > td.mark-total.is-fail,
  .results-mark-sheet tbody tr[data-mark-row] > td.mark-grade.is-fail,
  .results-mark-sheet tbody tr[data-mark-row] > td.mark-total.is-fail .mark-value,
  .results-mark-sheet tbody tr[data-mark-row] > td.mark-grade.is-fail .mark-value {
    color: #b42318 !important;
    font-weight: 800 !important;
  }
  .results-mark-sheet .mark-field {
    min-width: 0 !important;
    width: 100%;
    max-width: 100%;
  }
  .results-mark-sheet .mark-value {
    color: #0f241c;
    font-size: 1.05rem;
    font-weight: 800;
    line-height: 1.2;
  }
  .results-mark-sheet .mark-input {
    min-height: 48px;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
    border-radius: .7rem;
    border-color: #c5d6ce;
    font-size: 1.05rem;
    font-weight: 700;
    color: #0f241c !important;
    background-color: #fff !important;
  }
  .results-mark-sheet .card-footer.results-save {
    position: sticky;
    bottom: 0;
    z-index: 1080;
    margin: 0;
    padding: .85rem 1rem calc(.85rem + env(safe-area-inset-bottom, 0px));
    background: rgba(255, 255, 255, 0.98);
    border-top: 1px solid #d2e0d8;
    border-radius: 0;
    box-shadow: 0 -8px 24px rgba(15, 47, 38, 0.12);
    backdrop-filter: blur(8px);
  }
  .results-mark-sheet .card-footer.results-save .btn {
    width: 100%;
    min-height: 48px;
    font-weight: 700;
  }
  /* Search empty-state row is not a mark card — keep it readable in block layout. */
  .results-mark-sheet table tbody tr.sf-no-match {
    display: block;
    width: 100%;
    margin: 0 0 .9rem;
    padding: 1rem .75rem;
    border: 1px dashed #c5d6ce;
    border-radius: 1rem;
    background: #f7faf8;
    box-shadow: none;
  }
  .results-mark-sheet table tbody tr.sf-no-match > td {
    display: block;
    border: 0;
    background: transparent;
    color: #5a6f66 !important;
  }
}
@media print {
  @page { margin: 12mm; }
  body { background: #fff !important; }
  .app-content-header,
  .results-filters,
  .results-flash,
  .results-edit-hint,
  .results-save,
  .results-status-card,
  .results-mark-summary { display: none !important; }
  .results-mark-sheet { border: 0 !important; box-shadow: none !important; }
  .results-mark-sheet .card-header { display: none !important; }
  .results-mark-sheet .card-body { padding: 0 !important; }
  .results-mark-sheet .table-responsive { overflow: visible !important; }
  .results-mark-sheet table { width: 100% !important; }
  .results-mark-sheet th, .results-mark-sheet td { color: #000 !important; background: #fff !important; }
  .results-mark-sheet .mark-total.is-fail,
  .results-mark-sheet .mark-grade.is-fail {
    color: #b42318 !important;
    font-weight: 800 !important;
  }
  .results-mark-sheet tr { break-inside: avoid; }
  .results-print-heading { display: block !important; margin-bottom: 1rem; }
  /* Keep school pad; hide UI copy that sits above it on screen. */
  .results-print-brand { display: flex; align-items: center; gap: 1rem; padding-bottom: .75rem; border-bottom: 1px solid #444; }
  .results-print-logo { width: 72px; height: 72px; object-fit: contain; }
  .results-print-school { flex: 1; text-align: center; }
  .results-print-school h2 { margin: 0 0 .2rem; font-size: 1.4rem; }
  .results-print-school p { margin: 0; }
  .results-print-title { margin-top: .75rem; text-align: center; }
  .results-print-title h3, .results-print-title p { margin: 0; }
  .results-print-title h3 { font-size: 1.15rem; }
  .results-mark-sheet .mark-input { display: none !important; }
  .results-mark-sheet .print-mark { display: inline !important; }
  .results-mark-sheet .mark-identity { display: contents; }
  .results-mark-sheet .mark-identity-name { display: none !important; }
  .results-mark-sheet .mark-photo { display: none !important; }
  .results-mark-sheet .mark-name { display: table-cell !important; }
}
CSS;

if (($_GET['download'] ?? '') === 'pdf') {
    if ($selectedSubject === null || $examId < 1 || $classId < 1 || $sessionYear === '' || $students === []) {
        redirectWithMessage(
            'results.php?' . http_build_query($resultsQuery),
            'warning',
            'PDF তৈরির জন্য পরীক্ষা, শ্রেণি, বিষয় নির্বাচন করে মার্কশিট লোড করুন।'
        );
        exit;
    }
    try {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        require_once dirname(__DIR__, 2) . '/shared/results-pdf.php';
        outputResultsPdf(
            $students,
            $markMap,
            $selectedSubject,
            $settings,
            $examName,
            $className,
            $sectionName,
            $sessionYear,
            $pdfFile
        );
    } catch (Throwable $exception) {
        error_log('Results PDF failed: ' . $exception->getMessage());
        redirectWithMessage(
            'results.php?' . http_build_query($resultsQuery),
            'danger',
            'PDF তৈরি করা যায়নি।'
        );
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $examId = (int) ($_POST['exam'] ?? 0);
    $classId = (int) ($_POST['cls'] ?? 0);
    $sectionId = (int) ($_POST['sections'] ?? 0);
    $subjectId = (int) ($_POST['subject_id'] ?? 0);
    $bulkSubjectsMode = isset($_POST['bulk_subject_marks']);
    $sessionYear = normalizeSessionYear((string) ($_POST['session_year'] ?? ''));
    $q = http_build_query([
        'exam' => $examId,
        'cls' => $classId,
        'sections' => $sectionId,
        'session_year' => $sessionYear,
        'subject_id' => $subjectId,
        'mode' => $bulkSubjectsMode ? 'subjects' : null,
    ]);
    try {
        if ($examId < 1 || $classId < 1 || (!$bulkSubjectsMode && $subjectId < 1) || $sessionYear === '') {
            throw new RuntimeException('Select exam, class, subject and session.');
        }
        if (!$bulkSubjectsMode && classSubjectById($db, $subjectId) === null) {
            throw new RuntimeException('Subject not found.');
        }
        $subject = null;
        if (!$bulkSubjectsMode) {
            foreach (classSubjects($db, $classId, $sectionId) as $row) {
                if ((int) $row['id'] === $subjectId) {
                    $subject = $row;
                    break;
                }
            }
        }
        if (!$bulkSubjectsMode && $subject === null) {
            throw new RuntimeException('Subject not found in this class / section.');
        }

        if ($bulkSubjectsMode) {
            if ($sectionId < 1 && schoolSections($db, $classId) !== []) {
                throw new RuntimeException('এই শ্রেণীতে শাখা আছে—একটি শাখা নির্বাচন করে নম্বর এন্ট্রি করুন।');
            }

            $bulkSubjects = classSubjects($db, $classId, $sectionId);
            if (!$seeAll) {
                $bulkSubjects = filterSubjectsForTeacher($bulkSubjects, $teacherMobile);
            }
            $bulkSubjects = array_values(array_filter(
                $bulkSubjects,
                static fn (array $subjectRow): bool => canEditClassSubject($subjectRow, $teacher)
            ));
            if ($bulkSubjects === []) {
                throw new RuntimeException('এই শাখার কোনো editable বিষয় পাওয়া যায়নি। কেবল আপনার বিষয়ের নম্বর এন্ট্রি করা যাবে।');
            }

            $classStudents = classSectionStudents($db, $classId, $sectionId, $sessionYear);
            $bulkMcq = is_array($_POST['bulk_mcq'] ?? null) ? $_POST['bulk_mcq'] : [];
            $bulkCq = is_array($_POST['bulk_cq'] ?? null) ? $_POST['bulk_cq'] : [];
            $bulkPractical = is_array($_POST['bulk_practical'] ?? null) ? $_POST['bulk_practical'] : [];
            $saved = 0;
            $incompleteForm = false;

            $db->beginTransaction();
            foreach ($bulkSubjects as $subjectRow) {
                $subjectIdForSave = (int) $subjectRow['id'];
                if (isMarkSubmissionFinal($db, $classId, $sectionId, $sessionYear, $examId, $subjectIdForSave)) {
                    continue;
                }

                $roster = studentsTakingSubject($db, $classStudents, $subjectRow, $sessionYear);
                $mcqInputs = is_array($bulkMcq[$subjectIdForSave] ?? null) ? $bulkMcq[$subjectIdForSave] : [];
                $cqInputs = is_array($bulkCq[$subjectIdForSave] ?? null) ? $bulkCq[$subjectIdForSave] : [];
                $practicalInputs = is_array($bulkPractical[$subjectIdForSave] ?? null) ? $bulkPractical[$subjectIdForSave] : [];
                $hasMcq = (int) ($subjectRow['has_mcq'] ?? 0) === 1;
                $hasCq = (int) ($subjectRow['has_cq'] ?? 0) === 1;
                $hasPractical = (int) ($subjectRow['has_practical'] ?? 0) === 1;

                foreach ($roster as $studentRow) {
                    $studentId = (int) $studentRow['id'];
                    $roll = (string) $studentRow['cls_roll'];
                    $ref = signedRecordRef($studentId, 'student');
                    if (
                        ($hasMcq && !array_key_exists($ref, $mcqInputs))
                        || ($hasCq && !array_key_exists($ref, $cqInputs))
                        || ($hasPractical && !array_key_exists($ref, $practicalInputs))
                    ) {
                        $incompleteForm = true;
                        break;
                    }

                    $mcqParsed = $hasMcq
                        ? parseMarkComponentInput((string) ($mcqInputs[$ref] ?? ''), 'MCQ', $roll)
                        : ['ok' => true, 'value' => null, 'error' => null];
                    $cqParsed = $hasCq
                        ? parseMarkComponentInput((string) ($cqInputs[$ref] ?? ''), 'CQ', $roll)
                        : ['ok' => true, 'value' => null, 'error' => null];
                    $practicalParsed = $hasPractical
                        ? parseMarkComponentInput((string) ($practicalInputs[$ref] ?? ''), 'Practical', $roll)
                        : ['ok' => true, 'value' => null, 'error' => null];

                    foreach ([$mcqParsed, $cqParsed, $practicalParsed] as $parsed) {
                        if (!$parsed['ok']) {
                            throw new RuntimeException((string) $parsed['error']);
                        }
                    }

                    $mcq = $mcqParsed['value'];
                    $cq = $cqParsed['value'];
                    $practical = $practicalParsed['value'];
                    if ($mcq === null && $cq === null && $practical === null) {
                        deleteStudentSubjectMark(
                            $db,
                            $roll,
                            $classId,
                            $sectionId,
                            $sessionYear,
                            $examId,
                            $subjectIdForSave
                        );
                        continue;
                    }

                    $limitError = subjectComponentLimitError($subjectRow, $mcq, $cq, $practical, $roll);
                    if ($limitError !== null) {
                        throw new RuntimeException($limitError);
                    }
                    $totalMark = (float) ($mcq ?? 0) + (float) ($cq ?? 0) + (float) ($practical ?? 0);
                    $fullMarks = (float) ($subjectRow['full_marks'] ?? 100);
                    if ($fullMarks > 0 && $totalMark > $fullMarks) {
                        throw new RuntimeException(
                            'রোল ' . $roll . '-এর মোট নম্বর পূর্ণমান '
                            . formatFullMarksLabel($fullMarks) . ' অতিক্রম করতে পারে না।'
                        );
                    }

                    upsertStudentSubjectMark(
                        $db,
                        $studentId,
                        $roll,
                        $classId,
                        $sectionId,
                        $sessionYear,
                        $examId,
                        $subjectIdForSave,
                        $mcq,
                        $cq,
                        $practical,
                        $teacherMobile
                    );
                    $saved++;
                }
                if ($incompleteForm) {
                    break;
                }
            }
            if ($incompleteForm) {
                throw new RuntimeException(
                    'ফর্মের সব নম্বর সার্ভারে পৌঁছায়নি। পৃষ্ঠা reload করে কম সংখ্যক বিষয় একসাথে সংরক্ষণ করুন।'
                );
            }
            $db->commit();
            redirectWithMessage(
                'results.php?' . $q,
                'success',
                'সব বিষয়ের মার্ক একসাথে সংরক্ষণ করা হয়েছে: '
                    . $saved . ' entry(s).'
            );
        }

        if (isset($_POST['reopen_submission'])) {
            if (!$seeAll) {
                throw new RuntimeException('এই বিষয়ের submission reopen করার অনুমতি আপনার নেই।');
            }
            if (!isMarkSubmissionFinal($db, $classId, $sectionId, $sessionYear, $examId, $subjectId)) {
                throw new RuntimeException('এই বিষয়ের ফলাফল এখনো Final Submit করা হয়নি।');
            }
            reopenMarkSubmission($db, $classId, $sectionId, $sessionYear, $examId, $subjectId, $teacherMobile);
            redirectWithMessage(
                'results.php?' . $q,
                'success',
                'বিষয়টি পুনরায় সম্পাদনার জন্য খুলে দেওয়া হয়েছে। বিষয় শিক্ষক আবার নম্বর সম্পাদনা করতে পারবেন।'
            );
        }

        if (!canEditClassSubject($subject, $teacher)) {
            throw new RuntimeException('Only the assigned subject teacher can enter or change marks.');
        }
        if ($sectionId < 1 && schoolSections($db, $classId) !== []) {
            throw new RuntimeException('এই শ্রেণীতে শাখা আছে—একটি শাখা নির্বাচন করে নম্বর এন্ট্রি করুন।');
        }

        if (isMarkSubmissionFinal($db, $classId, $sectionId, $sessionYear, $examId, $subjectId)) {
            throw new RuntimeException('এই বিষয়ের ফলাফল ইতিমধ্যে Final Submit করা হয়েছে; আর সম্পাদনা করা যাবে না।');
        }

        if (isset($_POST['final_submit'])) {
            finalizeMarkSubmission($db, $classId, $sectionId, $sessionYear, $examId, $subjectId, $teacherMobile);
            redirectWithMessage(
                'results.php?' . $q,
                'success',
                'ফলাফল Final Submit করা হয়েছে। এই বিষয়ের নম্বর এখন মূল ফলাফল তালিকায় যুক্ত হয়েছে এবং আর সম্পাদনা করা যাবে না।'
            );
        }

        $classStudents = classSectionStudents($db, $classId, $sectionId, $sessionYear);
        $studentRolls = [];
        $studentIdsByRoll = [];
        $classRolls = [];
        foreach ($classStudents as $row) {
            $studentId = (int) $row['id'];
            $roll = (string) $row['cls_roll'];
            if (isset($classRolls[$roll])) {
                throw new RuntimeException('এই শ্রেণি/শাখায় একই roll একাধিক শিক্ষার্থীর আছে; আগে roll ঠিক করুন।');
            }
            $classRolls[$roll] = $studentId;
        }
        foreach (studentsTakingSubject($db, $classStudents, $subject, $sessionYear) as $row) {
            $studentId = (int) $row['id'];
            $roll = (string) $row['cls_roll'];
            $studentRolls[$studentId] = $roll;
            $studentIdsByRoll[$roll] = $studentId;
        }

        $isImport = isset($_POST['import_csv']);
        $importRows = [];
        if ($isImport) {
            $upload = $_FILES['results_csv'] ?? null;
            if (!is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new RuntimeException('CSV ফাইল নির্বাচন করুন।');
            }
            if ((int) ($upload['size'] ?? 0) > 2 * 1024 * 1024) {
                throw new RuntimeException('CSV ফাইল সর্বোচ্চ ২ MB হতে পারবে।');
            }
            $stream = fopen((string) $upload['tmp_name'], 'rb');
            if ($stream === false) {
                throw new RuntimeException('CSV ফাইলটি পড়া যাচ্ছে না।');
            }
            try {
                $requiredColumns = ['roll'];
                foreach (['mcq', 'cq', 'practical'] as $component) {
                    if ((int) ($subject['has_' . $component] ?? 0) === 1) {
                        $requiredColumns[] = $component;
                    }
                }
                $csvRows = readResultsCsv($stream, $requiredColumns);
            } finally {
                fclose($stream);
            }

            $seenRolls = [];
            $fullMarks = (float) ($subject['full_marks'] ?? 100);
            foreach ($csvRows as $csvRow) {
                $rowNumber = (int) $csvRow['line'];
                $values = $csvRow['values'];
                $roll = (string) ($values['roll'] ?? '');
                if ($roll === '' || !isset($classRolls[$roll])) {
                    throw new RuntimeException('CSV-এর row ' . $rowNumber . '-এ roll এই শ্রেণি/শাখা/শিক্ষাবর্ষে পাওয়া যায়নি।');
                }
                if (!isset($studentIdsByRoll[$roll])) {
                    throw new RuntimeException('CSV-এর row ' . $rowNumber . '-এর শিক্ষার্থী এই বিষয়ের তালিকায় নেই।');
                }
                if (isset($seenRolls[$roll])) {
                    throw new RuntimeException('CSV-এর row ' . $rowNumber . '-এ duplicate roll আছে।');
                }
                $seenRolls[$roll] = true;

                $marks = [];
                foreach (['mcq' => 'MCQ', 'cq' => 'CQ', 'practical' => 'Practical'] as $component => $label) {
                    $rawMark = (string) ($values[$component] ?? '');
                    $enabled = (int) ($subject['has_' . $component] ?? 0) === 1;
                    if (!$enabled && trim(asciiDigits($rawMark)) !== '') {
                        throw new RuntimeException('CSV-এর row ' . $rowNumber . '-এ এই বিষয়ের জন্য চালু নয় এমন ' . $label . ' নম্বর দেওয়া হয়েছে।');
                    }
                    if (!$enabled) {
                        $marks[$component] = null;
                        continue;
                    }
                    $parsed = parseMarkComponentInput($rawMark, $label, $roll);
                    if (!$parsed['ok']) {
                        throw new RuntimeException('CSV-এর row ' . $rowNumber . ': ' . (string) $parsed['error']);
                    }
                    $marks[$component] = $parsed['value'];
                }
                if ($marks['mcq'] === null && $marks['cq'] === null && $marks['practical'] === null) {
                    continue;
                }
                $limitError = subjectComponentLimitError($subject, $marks['mcq'], $marks['cq'], $marks['practical'], $roll);
                if ($limitError !== null) {
                    throw new RuntimeException('CSV-এর row ' . $rowNumber . ': ' . $limitError);
                }
                $totalMark = (float) ($marks['mcq'] ?? 0)
                    + (float) ($marks['cq'] ?? 0)
                    + (float) ($marks['practical'] ?? 0);
                if ($fullMarks > 0 && $totalMark > $fullMarks) {
                    throw new RuntimeException(
                        'CSV-এর row ' . $rowNumber . '-এর মোট নম্বর পূর্ণমান '
                        . formatFullMarksLabel($fullMarks) . ' অতিক্রম করেছে।'
                    );
                }
                $studentId = $studentIdsByRoll[$roll];
                $importRows[$studentId] = ['roll' => $roll] + $marks;
            }
        }

        $mcqIn = $_POST['mcq'] ?? [];
        $cqIn = $_POST['cq'] ?? [];
        $practicalIn = $_POST['practical'] ?? [];
        if (!$isImport && (!is_array($mcqIn) || !is_array($cqIn) || !is_array($practicalIn))) {
            throw new RuntimeException('Invalid mark data.');
        }

        $saved = 0;
        $cleared = 0;
        $db->beginTransaction();
        $targetStudentRolls = $isImport
            ? array_intersect_key($studentRolls, $importRows)
            : $studentRolls;
        foreach ($targetStudentRolls as $studentId => $roll) {
            $ref = signedRecordRef((int) $studentId, 'student');
            if ($isImport) {
                $mcq = $importRows[$studentId]['mcq'] ?? null;
                $cq = $importRows[$studentId]['cq'] ?? null;
                $practical = $importRows[$studentId]['practical'] ?? null;
            } else {
                $hasMcq = (int) ($subject['has_mcq'] ?? 0) === 1;
                $hasCq = (int) ($subject['has_cq'] ?? 0) === 1;
                $hasPractical = (int) ($subject['has_practical'] ?? 0) === 1;
                $mcqParsed = $hasMcq
                    ? parseMarkComponentInput((string) ($mcqIn[$ref] ?? ''), 'MCQ', $roll)
                    : ['ok' => true, 'value' => null, 'error' => null];
                $cqParsed = $hasCq
                    ? parseMarkComponentInput((string) ($cqIn[$ref] ?? ''), 'CQ', $roll)
                    : ['ok' => true, 'value' => null, 'error' => null];
                $practicalParsed = $hasPractical
                    ? parseMarkComponentInput((string) ($practicalIn[$ref] ?? ''), 'Practical', $roll)
                    : ['ok' => true, 'value' => null, 'error' => null];
                foreach ([$mcqParsed, $cqParsed, $practicalParsed] as $parsed) {
                    if (!$parsed['ok']) {
                        throw new RuntimeException((string) $parsed['error']);
                    }
                }
                $mcq = $mcqParsed['value'];
                $cq = $cqParsed['value'];
                $practical = $practicalParsed['value'];
            }
            if ($mcq === null && $cq === null && $practical === null) {
                if (!$isImport) {
                    deleteStudentSubjectMark($db, $roll, $classId, $sectionId, $sessionYear, $examId, $subjectId);
                    $cleared++;
                }
                continue;
            }
            $limitError = subjectComponentLimitError($subject, $mcq, $cq, $practical, $roll);
            if ($limitError !== null) {
                throw new RuntimeException($limitError);
            }
            $totalMark = (float) ($mcq ?? 0) + (float) ($cq ?? 0) + (float) ($practical ?? 0);
            $fullMarks = (float) ($subject['full_marks'] ?? 100);
            if ($fullMarks > 0 && $totalMark > $fullMarks) {
              throw new RuntimeException(
                  'রোল ' . $roll . '-এর মোট নম্বর পূর্ণমান '
                  . formatFullMarksLabel($fullMarks) . ' অতিক্রম করতে পারে না।'
              );
            }
            upsertStudentSubjectMark(
                $db,
                $studentId,
                $roll,
                $classId,
                $sectionId,
                $sessionYear,
                $examId,
                $subjectId,
                $mcq,
                $cq,
                $practical,
                $teacherMobile
            );
            $saved++;
        }
        $db->commit();
        redirectWithMessage(
            'results.php?' . $q,
            'success',
            ($isImport ? 'CSV import saved ' : 'Bulk marks saved for ')
                . $saved . ' student(s)'
                . ($isImport && count($csvRows) > $saved ? '; skipped ' . (count($csvRows) - $saved) . ' blank row(s).' : '')
                . (!$isImport && $cleared > 0 ? '; cleared ' . $cleared . '.' : '.')
        );
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        redirectWithMessage('results.php?' . $q, 'danger', userFacingError($exception));
    }
}

$pageScriptFiles = [
    $basePath . 'js/marks-validation.js?v=' . (int) @filemtime(__DIR__ . '/../js/marks-validation.js'),
];

$pageScripts = [<<<'JS'
document.addEventListener('DOMContentLoaded', () => {
  window.addEventListener('beforeprint', () => {
    document.querySelectorAll('.results-mark-sheet .mark-input').forEach((input) => {
      const cell = input.closest('td');
      const printValue = cell ? cell.querySelector('.print-mark') : null;
      if (printValue) printValue.textContent = input.value.trim() || '—';
    });
  });
  const cls = document.getElementById('filterClass');
  const sections = document.getElementById('filterSection');
  const subject = document.getElementById('filterSubject');
  const reloadSubjects = async () => {
    if (!subject) return;
    const previous = subject.value;
    subject.innerHTML = '<option value="">Select</option>';
    if (!cls?.value) return;
    const sectionId = sections?.value || '';
    if (sectionId === '') return;
    const url = 'academic-api.php?type=subjects&for=marks&class_id=' + encodeURIComponent(cls.value)
      + '&section_id=' + encodeURIComponent(sectionId);
    try {
      const rows = await (await fetch(url)).json();
      if (!Array.isArray(rows)) return;
      rows.forEach((row) => {
        const label = row.subject_name_ban || row.subject_name;
        const option = new Option(label, row.id);
        if (String(previous) === String(row.id)) option.selected = true;
        subject.add(option);
      });
    } catch (error) {
      subject.innerHTML = '<option value="">Select</option>';
    }
  };
  cls?.addEventListener('change', () => {
    if (subject) subject.innerHTML = '<option value="">Select</option>';
  });
  sections?.addEventListener('change', reloadSubjects);
});
JS];

include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header">
          <div class="container-fluid">
            <h3 class="mb-0">মার্ক এন্ট্রি / Mark Entry</h3>
            <p class="text-secondary mb-0">
              <?php if ($seeAll): ?>
                সব শ্রেণীর মার্কশিট দেখা যাবে। নম্বর এন্ট্রি বা পরিবর্তন কেবল সেই বিষয়ের বিষয় শিক্ষক করতে পারবেন। আপনি যদি কোনো বিষয়ের বিষয় শিক্ষক হন, সেই বিষয়গুলো সম্পাদনা করতে পারবেন।
              <?php else: ?>
                কেবল আপনার বিষয়গুলোর নম্বর এন্ট্রি ও পরিবর্তন করতে পারবেন।
              <?php endif; ?>
            </p>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <div class="results-flash"><?php include __DIR__ . '/../includes/flash.php'; ?></div>
            <?php if (!$seeAll && $assignedSubjects === []): ?>
              <div class="alert alert-warning">আপনার মোবাইল নম্বরে এখনো কোনো বিষয় শিক্ষক হিসেবে নির্ধারণ করা হয়নি। অন্য শিক্ষকের মার্কশিট দেখা যাবে না। প্রধান শিক্ষক Academic structure → Subjects থেকে আপনাকে বিষয় শিক্ষক হিসেবে যোগ করুন।</div>
            <?php endif; ?>
            <?php if (!$bulkSubjectsMode && $selectedSubject && $examId > 0 && $students !== [] && ($isOwnerTeacher || ($seeAll && $submission !== null))): ?>
              <div class="card stat-card mb-3 results-status-card no-print">
                <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                  <div>
                    <?php if ($isFinal): ?>
                      <span class="badge text-bg-success mb-1"><i class="bi bi-check-circle me-1"></i>চূড়ান্তভাবে জমা দেওয়া হয়েছে (Final Submitted)</span>
                      <p class="small text-secondary mb-0">
                        <?= h((string) ($submission['submitted_by'] ?? '')) ?> কর্তৃক
                        <?= $submission['submitted_at'] ? h(date('d M Y, h:i A', strtotime((string) $submission['submitted_at']))) : '' ?>-এ জমা দেওয়া হয়েছে।
                        এই বিষয়ের নম্বর এখন মূল ফলাফল তালিকায় (Admin panel ও public পেইজে) প্রদর্শিত হচ্ছে এবং বিষয় শিক্ষক আর সম্পাদনা করতে পারবেন না।
                      </p>
                    <?php elseif ($isOwnerTeacher): ?>
                      <span class="badge text-bg-warning text-dark mb-1"><i class="bi bi-hourglass-split me-1"></i>Temporary / Draft অবস্থায় আছে</span>
                      <p class="small text-secondary mb-0">
                        এই নম্বর এখনো Admin panel বা public ফলাফল পেইজে প্রদর্শিত হচ্ছে না। "Final Submit" চাপার পরেই এটি মূল ফলাফল তালিকায় যুক্ত হবে এবং আর সম্পাদনা করা যাবে না।
                      </p>
                    <?php else: ?>
                      <span class="badge text-bg-warning text-dark mb-1"><i class="bi bi-hourglass-split me-1"></i>Temporary / Draft অবস্থায় আছে</span>
                      <p class="small text-secondary mb-0">
                        বিষয় শিক্ষক এই বিষয়ে Temporary ভাবে নম্বর Save করেছেন, কিন্তু এখনো Final Submit করেননি। তাই এটি এখনো Admin panel বা public পেইজে প্রদর্শিত হচ্ছে না।
                      </p>
                    <?php endif; ?>
                  </div>
                  <div class="d-flex flex-wrap gap-2">
                    <?php if ($canEditMarks): ?>
                      <form method="post" onsubmit="return confirm('Final Submit করলে এই বিষয়ের নম্বর মূল ফলাফল তালিকায় যুক্ত হবে এবং আপনি আর সম্পাদনা করতে পারবেন না। আপনি কি নিশ্চিত?');">
                        <?= csrfField() ?>
                        <input type="hidden" name="exam" value="<?= (int) $examId ?>">
                        <input type="hidden" name="cls" value="<?= (int) $classId ?>">
                        <input type="hidden" name="sections" value="<?= (int) $sectionId ?>">
                        <input type="hidden" name="session_year" value="<?= h($sessionYear) ?>">
                        <input type="hidden" name="subject_id" value="<?= (int) $subjectId ?>">
                        <button class="btn btn-success" type="submit" name="final_submit" value="1">
                          <i class="bi bi-send-check me-1"></i>Final Submit
                        </button>
                      </form>
                    <?php endif; ?>
                    <?php if ($canReopenSubmission): ?>
                      <form method="post" onsubmit="return confirm('বিষয়টি পুনরায় সম্পাদনার জন্য খুলে দিতে চান? এতে বিষয় শিক্ষক আবার নম্বর পরিবর্তন করতে পারবেন এবং Final Submit করার আগ পর্যন্ত এটি ফলাফল তালিকা থেকে লুকানো থাকবে।');">
                        <?= csrfField() ?>
                        <input type="hidden" name="exam" value="<?= (int) $examId ?>">
                        <input type="hidden" name="cls" value="<?= (int) $classId ?>">
                        <input type="hidden" name="sections" value="<?= (int) $sectionId ?>">
                        <input type="hidden" name="session_year" value="<?= h($sessionYear) ?>">
                        <input type="hidden" name="subject_id" value="<?= (int) $subjectId ?>">
                        <button class="btn btn-outline-danger" type="submit" name="reopen_submission" value="1">
                          <i class="bi bi-unlock me-1"></i>Unlock / পুনরায় খুলুন
                        </button>
                      </form>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php endif; ?>
            <?php if (!$bulkSubjectsMode && $selectedSubject && $examId > 0 && $students !== [] && ($seeAll || $isOwnerTeacher)): ?>
              <div class="card stat-card mb-3 results-filters results-csv-panel">
                <div class="card-body d-flex flex-wrap align-items-end justify-content-between gap-3">
                  <div>
                    <h4 class="h6 mb-1">CSV থেকে নম্বর Import / Export</h4>
                    <p class="small text-secondary mb-0">
                      <?php if ($canEditMarks): ?>
                        প্রথমে template ডাউনলোড করুন; roll ও নম্বর পূরণ করে CSV ফাইল upload করুন। ফাঁকা mark-সহ row অপরিবর্তিত থাকবে।
                      <?php elseif ($isFinal): ?>
                        এই বিষয়ের ফলাফল Final Submit হয়ে গেছে; শুধু দেখা ও export করা যাবে, নতুন import করা যাবে না।
                      <?php else: ?>
                        এই ফলাফল দেখা ও export করা যাবে; import করতে বিষয়টির নির্ধারিত শিক্ষক হতে হবে।
                      <?php endif; ?>
                    </p>
                  </div>
                  <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-outline-secondary" href="<?= h('results.php?' . http_build_query(['download' => 'template'] + $resultsQuery)) ?>">
                      <i class="bi bi-file-earmark-arrow-down me-1"></i>CSV Template
                    </a>
                    <a class="btn btn-outline-success" href="<?= h('results.php?' . http_build_query(['download' => 'csv'] + $resultsQuery)) ?>">
                      <i class="bi bi-file-earmark-spreadsheet me-1"></i>Export Results
                    </a>
                  </div>
                  <?php if ($canEditMarks): ?>
                  <form method="post" enctype="multipart/form-data" class="d-flex flex-wrap align-items-end gap-2 w-100">
                    <?= csrfField() ?>
                    <input type="hidden" name="exam" value="<?= (int) $examId ?>">
                    <input type="hidden" name="cls" value="<?= (int) $classId ?>">
                    <input type="hidden" name="sections" value="<?= (int) $sectionId ?>">
                    <input type="hidden" name="session_year" value="<?= h($sessionYear) ?>">
                    <input type="hidden" name="subject_id" value="<?= (int) $subjectId ?>">
                    <div class="flex-grow-1">
                      <label class="form-label" for="resultsCsv">CSV file (maximum 2 MB)</label>
                      <input class="form-control" type="file" id="resultsCsv" name="results_csv" accept=".csv,text/csv" required>
                    </div>
                    <button class="btn btn-primary" type="submit" name="import_csv" value="1">
                      <i class="bi bi-upload me-1"></i>Import CSV
                    </button>
                  </form>
                  <?php endif; ?>
                </div>
              </div>
            <?php endif; ?>
            <form method="get" class="card stat-card mb-3 results-filters" data-student-filter data-sf-title="মার্কশিট নির্বাচন"<?= $selectedSubject && $examId > 0 ? ' data-sf-result-count="' . count($students) . '"' : '' ?>>
              <div class="card-body row g-2 align-items-end">
                <div class="col-md-3">
                  <label class="form-label">Exam</label>
                  <select class="form-select" name="exam" required>
                    <option value="">Select</option>
                    <?php foreach ($exams as $exam): ?>
                      <option value="<?= (int) $exam['id'] ?>" <?= $examId === (int) $exam['id'] ? 'selected' : '' ?>><?= h((string) $exam['exam_name_bangla']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-2"><label class="form-label">Session</label><input class="form-control" name="session_year" value="<?= h($sessionYear) ?>"></div>
                <div class="col-md-2">
                  <label class="form-label">Class</label>
                  <select class="form-select" name="cls" id="filterClass" required>
                    <option value="">Select</option>
                    <?php foreach ($classes as $class): ?>
                      <option value="<?= (int) $class['id'] ?>" <?= $classId === (int) $class['id'] ? 'selected' : '' ?>><?= h((string) ($class['class_name_ban'] ?: $class['class_name'])) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-2">
                  <label class="form-label">শাখা / Section</label>
                  <select class="form-select" name="sections" id="filterSection" required data-sf-sections>
                    <?= studentFilterSectionOptionsHtml($sections, $classId, $sectionId > 0 ? (string) $sectionId : '') ?>
                  </select>
                </div>
                <div class="col-md-2">
                  <label class="form-label">Subject</label>
                  <select class="form-select" name="subject_id" id="filterSubject">
                    <option value="">Select</option>
                    <?php foreach ($subjects as $subject): ?>
                      <option value="<?= (int) $subject['id'] ?>" <?= $subjectId === (int) $subject['id'] ? 'selected' : '' ?>><?= h((string) ($subject['subject_name_ban'] ?: $subject['subject_name'])) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <?php if ($classId > 0 && $filterNotice === '' && $subjects === []): ?>
                    <div class="form-text text-danger"><?= $seeAll ? 'এই শাখায় কোনো বিষয় নেই। একটি শাখা নির্বাচন করুন।' : 'এই শাখায় আপনার কোনো বিষয় নেই। অন্য শিক্ষকের বিষয় দেখা যাবে না।' ?></div>
                  <?php endif; ?>
                </div>
                <div class="col-md-1"><button class="btn btn-outline-primary w-100">Load</button></div>
                <?php if ($examId > 0 && $classId > 0 && $sectionId > 0 && $editableSubjects !== []): ?>
                  <div class="col-md-12">
                    <a class="btn btn-outline-success" href="<?= h('results.php?' . http_build_query([
                      'exam' => $examId,
                      'cls' => $classId,
                      'sections' => $sectionId,
                      'session_year' => $sessionYear,
                      'mode' => 'subjects',
                    ])) ?>">
                      <i class="bi bi-grid-3x3-gap me-1"></i>সব বিষয় একসাথে নাম্বার এন্ট্রি
                    </a>
                  </div>
                <?php endif; ?>
              </div>
            </form>
            <?php if ($filterNotice !== ''): ?>
              <div class="alert alert-warning results-filters"><i class="bi bi-exclamation-triangle me-1"></i><?= h($filterNotice) ?></div>
            <?php endif; ?>
            <?php if ($bulkSubjectsMode): ?>
              <?php
                $bulkEditableSubjects = $editableSubjects;
                $bulkAllStudents = ($examId > 0 && $classId > 0 && $sectionId > 0)
                  ? classSectionStudents($db, $classId, $sectionId, $sessionYear)
                  : [];
                $bulkSubjectRosters = [];
                $bulkSubjectMarks = [];
                $bulkSubjectFinal = [];
                foreach ($bulkEditableSubjects as $bulkSubjectRow) {
                  $bulkSubjectId = (int) $bulkSubjectRow['id'];
                  $bulkSubjectFinal[$bulkSubjectId] = ($examId > 0 && $classId > 0 && $sectionId > 0)
                    && isMarkSubmissionFinal($db, $classId, $sectionId, $sessionYear, $examId, $bulkSubjectId);
                  $bulkSubjectRosters[$bulkSubjectId] = [];
                  foreach (studentsTakingSubject($db, $bulkAllStudents, $bulkSubjectRow, $sessionYear) as $bulkStudentRow) {
                    $bulkSubjectRosters[$bulkSubjectId][(int) $bulkStudentRow['id']] = true;
                  }
                  $bulkSubjectMarks[$bulkSubjectId] = ($examId > 0 && $classId > 0 && $sectionId > 0)
                    ? marksByStudentForSubject($db, $classId, $sectionId, $sessionYear, $examId, $bulkSubjectId, false, true)
                    : [];
                }
              ?>
              <div class="card stat-card mb-3 results-mark-sheet" id="resultsBulkMarkSheet">
                <?php if ($bulkEditableSubjects !== [] && $bulkAllStudents !== []): ?>
                  <form method="post">
                    <?= csrfField() ?>
                    <input type="hidden" name="bulk_subject_marks" value="1">
                    <input type="hidden" name="exam" value="<?= (int) $examId ?>">
                    <input type="hidden" name="cls" value="<?= (int) $classId ?>">
                    <input type="hidden" name="sections" value="<?= (int) $sectionId ?>">
                    <input type="hidden" name="session_year" value="<?= h($sessionYear) ?>">
                <?php endif; ?>
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                      <div>
                        <strong>সব বিষয় একসাথে নাম্বার এন্ট্রি</strong>
                        <div class="small text-secondary">
                          <?= h($examName) ?> · <?= h($className) ?><?= $sectionName !== '' ? ' · ' . h($sectionName) : '' ?> · <?= h($sessionYear) ?>
                        </div>
                        <div class="small text-secondary">শুধু আপনার নির্ধারিত বিষয়গুলো সম্পাদনা করা যাবে। আগে থাকা নম্বরগুলো ঘরে দেখানো হবে।</div>
                      </div>
                      <div class="d-flex flex-wrap gap-2">
                        <a class="btn btn-outline-secondary" href="<?= h('results.php?' . http_build_query([
                          'exam' => $examId,
                          'cls' => $classId,
                          'sections' => $sectionId,
                          'session_year' => $sessionYear,
                        ])) ?>">একক বিষয় এন্ট্রি</a>
                        <?php if ($bulkEditableSubjects !== [] && $bulkAllStudents !== []): ?>
                          <button class="btn btn-success" type="submit">সব বিষয় Save করুন</button>
                        <?php endif; ?>
                      </div>
                    </div>
                    <div class="card-body p-0">
                      <?php if ($examId < 1 || $classId < 1 || $sectionId < 1): ?>
                        <div class="alert alert-warning m-3 mb-0">পরীক্ষা, শ্রেণি ও শাখা নির্বাচন করে Load করুন।</div>
                      <?php elseif ($bulkEditableSubjects === []): ?>
                        <div class="alert alert-warning m-3 mb-0">এই শাখায় আপনার এন্ট্রি করার মতো কোনো বিষয় নেই।</div>
                      <?php elseif ($bulkAllStudents === []): ?>
                        <div class="alert alert-warning m-3 mb-0">এই শাখায় কোনো শিক্ষার্থী পাওয়া যায়নি।</div>
                      <?php else: ?>
                        <div class="table-responsive">
                          <table class="table table-sm table-striped align-middle mb-0">
                            <thead>
                              <tr>
                                <th style="min-width:10rem">রোল / নাম</th>
                                <?php foreach ($bulkEditableSubjects as $bulkSubjectRow): ?>
                                  <?php $bulkSubjectId = (int) $bulkSubjectRow['id']; ?>
                                  <th style="min-width:14rem">
                                    <?= h((string) ($bulkSubjectRow['subject_name_ban'] ?: $bulkSubjectRow['subject_name'])) ?>
                                    <div class="small text-secondary">পূর্ণমান <?= h(formatFullMarksLabel((float) ($bulkSubjectRow['full_marks'] ?? 100))) ?></div>
                                    <?php if ($bulkSubjectFinal[$bulkSubjectId]): ?>
                                      <span class="badge text-bg-secondary">Final Submitted · read-only</span>
                                    <?php endif; ?>
                                  </th>
                                <?php endforeach; ?>
                              </tr>
                            </thead>
                            <tbody>
                              <?php foreach ($bulkAllStudents as $bulkStudentRow): ?>
                                <?php
                                  $bulkStudentId = (int) $bulkStudentRow['id'];
                                  $bulkStudentRef = signedRecordRef($bulkStudentId, 'student');
                                  $bulkRoll = (string) $bulkStudentRow['cls_roll'];
                                  $bulkName = trim((string) ($bulkStudentRow['name_ban'] ?: $bulkStudentRow['name_eng']));
                                ?>
                                <tr>
                                  <td><strong><?= h(bnDigits($bulkRoll)) ?></strong><div class="small text-secondary"><?= h($bulkName) ?></div></td>
                                  <?php foreach ($bulkEditableSubjects as $bulkSubjectRow): ?>
                                    <?php
                                      $bulkSubjectId = (int) $bulkSubjectRow['id'];
                                      $bulkMarkMap = $bulkSubjectMarks[$bulkSubjectId] ?? [];
                                      $bulkMark = $bulkMarkMap['id:' . $bulkStudentId] ?? $bulkMarkMap['roll:' . $bulkRoll] ?? [];
                                      $bulkApplies = isset($bulkSubjectRosters[$bulkSubjectId][$bulkStudentId]);
                                      $bulkFinal = $bulkSubjectFinal[$bulkSubjectId];
                                    ?>
                                    <td>
                                      <?php if (!$bulkApplies): ?>
                                        <span class="text-secondary">—</span>
                                      <?php elseif ($bulkFinal): ?>
                                        <?php
                                          $finalMcq = formatMarkValue($bulkMark['mcq'] ?? '');
                                          $finalCq = formatMarkValue($bulkMark['cq'] ?? '');
                                          $finalPractical = formatMarkValue($bulkMark['practical'] ?? '');
                                        ?>
                                        <span class="small text-secondary">
                                          <?= h(implode(' · ', array_filter([
                                            $finalMcq !== '' ? 'MCQ ' . $finalMcq : '',
                                            $finalCq !== '' ? 'CQ ' . $finalCq : '',
                                            $finalPractical !== '' ? 'Practical ' . $finalPractical : '',
                                          ])) ?: '—') ?>
                                        </span>
                                      <?php else: ?>
                                        <div class="d-flex flex-wrap gap-2">
                                          <?php if ((int) ($bulkSubjectRow['has_mcq'] ?? 0) === 1): ?>
                                            <div>
                                              <label class="form-label small mb-1">MCQ</label>
                                              <input class="form-control form-control-sm" type="text" inputmode="decimal" maxlength="6"
                                                name="bulk_mcq[<?= $bulkSubjectId ?>][<?= h($bulkStudentRef) ?>]"
                                                value="<?= h(formatMarkValue($bulkMark['mcq'] ?? '')) ?>"
                                                aria-label="রোল <?= h($bulkRoll) ?> MCQ">
                                            </div>
                                          <?php endif; ?>
                                          <?php if ((int) ($bulkSubjectRow['has_cq'] ?? 0) === 1): ?>
                                            <div>
                                              <label class="form-label small mb-1">CQ</label>
                                              <input class="form-control form-control-sm" type="text" inputmode="decimal" maxlength="6"
                                                name="bulk_cq[<?= $bulkSubjectId ?>][<?= h($bulkStudentRef) ?>]"
                                                value="<?= h(formatMarkValue($bulkMark['cq'] ?? '')) ?>"
                                                aria-label="রোল <?= h($bulkRoll) ?> CQ">
                                            </div>
                                          <?php endif; ?>
                                          <?php if ((int) ($bulkSubjectRow['has_practical'] ?? 0) === 1): ?>
                                            <div>
                                              <label class="form-label small mb-1">Practical</label>
                                              <input class="form-control form-control-sm" type="text" inputmode="decimal" maxlength="6"
                                                name="bulk_practical[<?= $bulkSubjectId ?>][<?= h($bulkStudentRef) ?>]"
                                                value="<?= h(formatMarkValue($bulkMark['practical'] ?? '')) ?>"
                                                aria-label="রোল <?= h($bulkRoll) ?> Practical">
                                            </div>
                                          <?php endif; ?>
                                        </div>
                                      <?php endif; ?>
                                    </td>
                                  <?php endforeach; ?>
                                </tr>
                              <?php endforeach; ?>
                            </tbody>
                          </table>
                        </div>
                      <?php endif; ?>
                    </div>
                <?php if ($bulkEditableSubjects !== [] && $bulkAllStudents !== []): ?>
                  </form>
                <?php endif; ?>
              </div>
            <?php endif; ?>
            <?php
              $rosterNotice = is_array($selectedSubject) ? subjectRosterNotice($selectedSubject) : '';
              $choicePage = 'subject-choices.php?' . http_build_query([
                  'cls' => $classId,
                  'sections' => $sectionId,
                  'session_year' => $sessionYear,
              ]);
            ?>
            <?php if ($rosterNotice !== '' && $examId > 0): ?>
              <div class="alert alert-info results-filters">
                <?= h($rosterNotice) ?>
                <?php if (subjectChoiceGroup($selectedSubject['choice_group'] ?? '') !== '' && canAccessModule('subject-choices')): ?>
                  <a href="<?= h($choicePage) ?>">বিষয় নির্ধারণ</a>
                <?php endif; ?>
              </div>
            <?php endif; ?>
            <?php if ($selectedSubject && $examId > 0 && $students === [] && $filterNotice === ''): ?>
              <div class="alert alert-warning results-filters">এই বিষয়ে নাম্বার দেওয়ার মতো কেউ এই তালিকায় নেই।</div>
            <?php endif; ?>

            <?php if (!$bulkSubjectsMode && $selectedSubject && $examId > 0 && $students !== []): ?>
              <?php
                $subjectFullMarks = (float) ($selectedSubject['full_marks'] ?? 100);
                $subjectFullMarksLabel = formatFullMarksLabel($subjectFullMarks > 0 ? $subjectFullMarks : 100);
                $componentRules = subjectComponentRules($selectedSubject);
                $combinedMcqCqPass = subjectUsesCombinedMcqCqPass($selectedSubject);
                $mcqFull = $componentRules['mcq']['full'] ?? null;
                $cqFull = $componentRules['cq']['full'] ?? null;
                $practicalFull = $componentRules['practical']['full'] ?? null;
                $mcqPass = $combinedMcqCqPass ? null : ($componentRules['mcq']['pass'] ?? null);
                $cqPass = $combinedMcqCqPass ? null : ($componentRules['cq']['pass'] ?? null);
                $practicalPass = $componentRules['practical']['pass'] ?? null;
                $combinedPassTotal = null;
                // Junior combined mode also covers CQ-only / MCQ-only papers (e.g. English 1st Paper).
                if ($combinedMcqCqPass && (is_array($componentRules['mcq'] ?? null) || is_array($componentRules['cq'] ?? null))) {
                    $paperFull = $subjectFullMarks > 0 ? $subjectFullMarks : 100.0;
                    $mcqCqFull = (float) ($componentRules['mcq']['full'] ?? 0) + (float) ($componentRules['cq']['full'] ?? 0);
                    if ($mcqCqFull > 0) {
                        $combinedPassTotal = (float) ($selectedSubject['pass_marks'] ?? 33) * ($mcqCqFull / $paperFull);
                    }
                }
              ?>
              <?php if ($canEditMarks): ?>
              <form method="post" class="card stat-card results-mark-sheet" id="resultsMarkForm" data-full-marks="<?= h((string) $subjectFullMarks) ?>" data-full-label="<?= h($subjectFullMarksLabel) ?>" data-combined-pass="<?= $combinedMcqCqPass ? '1' : '0' ?>" data-pass-total="<?= $combinedPassTotal === null ? '' : h((string) $combinedPassTotal) ?>" data-pass-mcq="<?= $mcqPass === null ? '' : h((string) $mcqPass) ?>" data-pass-cq="<?= $cqPass === null ? '' : h((string) $cqPass) ?>" data-pass-practical="<?= $practicalPass === null ? '' : h((string) $practicalPass) ?>" novalidate>
                <?= csrfField() ?>
                <input type="hidden" name="exam" value="<?= (int) $examId ?>">
                <input type="hidden" name="cls" value="<?= (int) $classId ?>">
                <input type="hidden" name="sections" value="<?= (int) $sectionId ?>">
                <input type="hidden" name="session_year" value="<?= h($sessionYear) ?>">
                <input type="hidden" name="subject_id" value="<?= (int) $subjectId ?>">
              <?php else: ?>
              <div class="card stat-card results-mark-sheet">
              <?php endif; ?>
                <div class="card-header d-flex justify-content-between flex-wrap gap-2">
                  <div>
                    <strong><?= h((string) ($selectedSubject['subject_name_ban'] ?: $selectedSubject['subject_name'])) ?></strong>
                    <div class="small text-secondary">
                      Full <?= h($subjectFullMarksLabel) ?>
                      <?= (int) $selectedSubject['is_optional'] === 1 ? ' · Optional' : '' ?>
                      · <?= count($students) ?> students
                    </div>
                    <?php if ($canEditMarks): ?>
                      <div class="small text-success mt-1 results-edit-hint">আপনি এই বিষয়ের বিষয় শিক্ষক। নম্বর এন্ট্রি ও পরিবর্তন করতে পারবেন।</div>
                    <?php elseif ($isOwnerTeacher && $isFinal): ?>
                      <div class="small text-secondary mt-1">Final Submit হয়ে গেছে বলে এখন শুধু দেখা যাবে; সম্পাদনার জন্য Head/Admin-কে Unlock করতে বলুন।</div>
                    <?php else: ?>
                      <div class="small text-secondary mt-1">শুধু দেখা যাবে। নম্বর এন্ট্রি বা পরিবর্তন কেবল এই বিষয়ের বিষয় শিক্ষক করতে পারবেন।</div>
                    <?php endif; ?>
                  </div>
                  <div class="d-flex align-items-center gap-2 no-print">
                    <a class="btn btn-outline-success" href="<?= h('results.php?' . http_build_query($pdfQuery)) ?>"><i class="bi bi-file-earmark-pdf me-1"></i>PDF ডাউনলোড</a>
                    <button class="btn btn-outline-primary" type="button" onclick="window.print()"><i class="bi bi-printer me-1"></i>প্রিন্ট</button>
                    <?php if ($canEditMarks): ?>
                      <button class="btn btn-success results-save" type="submit">Save all marks</button>
                    <?php else: ?>
                      <span class="badge text-bg-secondary align-self-center">View only</span>
                    <?php endif; ?>
                  </div>
                </div>
                <?php if ($canEditMarks): ?>
                <div class="results-mark-summary" id="resultsMarkSummary" hidden role="alert" aria-live="polite"></div>
                <?php endif; ?>
                <div class="results-print-heading">
                  <div class="results-print-brand">
                    <?php if ($printLogo !== ''): ?>
                      <img class="results-print-logo" src="<?= h($printLogo) ?>" alt="">
                    <?php endif; ?>
                    <div class="results-print-school">
                      <h2><?= h($printSchoolName) ?></h2>
                      <?php if ($printAddress !== ''): ?><p><?= h($printAddress) ?></p><?php endif; ?>
                      <p>
                        <?php if ($printEiin !== ''): ?>EIIN: <?= h($printEiin) ?><?php endif; ?>
                        <?php if ($printEiin !== '' && $printMobile !== ''): ?> · <?php endif; ?>
                        <?php if ($printMobile !== ''): ?>মোবাইল: <?= h($printMobile) ?><?php endif; ?>
                      </p>
                    </div>
                  </div>
                  <div class="results-print-title">
                    <h3>মার্কশিট</h3>
                    <p><?= h($examName) ?> · <?= h($className) ?><?= $sectionName !== '' ? ' · ' . h($sectionName) : '' ?> · <?= h($sessionYear) ?></p>
                    <p><?= h((string) ($selectedSubject['subject_name_ban'] ?: $selectedSubject['subject_name'])) ?></p>
                  </div>
                </div>
                <div class="card-body p-0">
                  <div class="table-responsive">
                    <table class="table table-sm table-striped align-middle mb-0" data-sf-table="যেমন: ৫ / 5, ১-১০ অথবা রহিম / Rahim" data-sf-cols="0,1" data-sf-roll-col="0">
                      <thead>
                        <tr>
                          <th style="width:4rem">Roll</th>
                          <th>Student</th>
                          <?php if ((int) $selectedSubject['has_mcq'] === 1): ?><th style="width:7rem">MCQ</th><?php endif; ?>
                          <?php if ((int) $selectedSubject['has_cq'] === 1): ?><th style="width:7rem">CQ / Written</th><?php endif; ?>
                          <?php if ((int) $selectedSubject['has_practical'] === 1): ?><th style="width:7rem">Practical</th><?php endif; ?>
                          <th style="width:5rem">Total</th>
                          <th style="width:5rem">Grade</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($students as $student): ?>
                          <?php
                            $id = (int) $student['id'];
                            $ref = signedRecordRef($id, 'student');
                            $mark = $markMap['id:' . $id] ?? $markMap['roll:' . (string) $student['cls_roll']] ?? [];
                            $mcq = formatMarkValue($mark['mcq'] ?? '');
                            $cq = formatMarkValue($mark['cq'] ?? '');
                            $practical = formatMarkValue($mark['practical'] ?? '');
                            $hasMarks = $mcq !== '' || $cq !== '' || $practical !== '';
                            $total = (float) $mcq + (float) $cq + (float) $practical;
                            $grade = $hasMarks ? subjectPaperGrade($selectedSubject, $mcq, $cq, $practical) : '';
                            $failClass = $grade === 'F' ? ' is-fail' : '';
                            $rollLabel = (string) $student['cls_roll'];
                          ?>
                          <?php
                            $nameBn = trim((string) ($student['name_ban'] ?? ''));
                            $nameEn = trim((string) ($student['name_eng'] ?? ''));
                            $displayName = $nameBn !== '' ? $nameBn : $nameEn;
                            $showNameEn = $nameBn !== '' && $nameEn !== ''
                              && mb_strtolower($nameEn, 'UTF-8') !== mb_strtolower($nameBn, 'UTF-8');
                            $searchBlob = trim($rollLabel . ' ' . $nameBn . ' ' . $nameEn);
                          ?>
                          <tr data-mark-row data-roll="<?= h($rollLabel) ?>" data-search="<?= h($searchBlob) ?>">
                            <td class="mark-roll" data-label="রোল">
                              <div class="mark-identity">
                                <span class="mark-roll-badge"><?= h(bnDigits($rollLabel)) ?></span>
                                <img class="mark-photo" src="<?= h(studentPhotoUrl((string) ($student['student_pic'] ?? ''))) ?>" width="40" height="50" alt="" loading="lazy" decoding="async">
                                <div class="mark-student-text mark-identity-name">
                                  <span class="mark-student-name"><?= h($displayName) ?></span>
                                  <?php if ($showNameEn): ?>
                                    <span class="mark-student-name-en"><?= h($nameEn) ?></span>
                                  <?php endif; ?>
                                </div>
                              </div>
                            </td>
                            <td class="mark-name" data-label="নাম">
                              <div class="mark-student-text">
                                <span class="mark-student-name"><?= h($displayName) ?></span>
                                <?php if ($showNameEn): ?>
                                  <span class="mark-student-name-en"><?= h($nameEn) ?></span>
                                <?php endif; ?>
                              </div>
                            </td>
                            <?php if ((int) $selectedSubject['has_mcq'] === 1): ?>
                              <td data-label="MCQ">
                                <?php if ($canEditMarks): ?>
                                  <div class="mark-field">
                                    <input
                                      class="form-control form-control-sm mark-input"
                                      type="text"
                                      name="mcq[<?= h($ref) ?>]"
                                      value="<?= h($mcq) ?>"
                                      inputmode="decimal"
                                      autocomplete="off"
                                      enterkeyhint="next"
                                      maxlength="6"
                                      data-component="MCQ"
                                      data-max="<?= $mcqFull === null ? '' : h((string) $mcqFull) ?>"
                                      aria-label="রোল <?= h($rollLabel) ?> MCQ"
                                    >
                                    <div class="mark-error" hidden><span class="mark-error-icon" aria-hidden="true">⚠</span><span class="mark-error-text"></span></div>
                                  </div>
                                  <span class="print-mark" style="display:none"><?= $mcq !== '' ? h($mcq) : '—' ?></span>
                                <?php else: ?>
                                  <span class="mark-value"><?= $mcq !== '' ? h($mcq) : '—' ?></span>
                                <?php endif; ?>
                              </td>
                            <?php endif; ?>
                            <?php if ((int) $selectedSubject['has_cq'] === 1): ?>
                              <td data-label="CQ">
                                <?php if ($canEditMarks): ?>
                                  <div class="mark-field">
                                    <input
                                      class="form-control form-control-sm mark-input"
                                      type="text"
                                      name="cq[<?= h($ref) ?>]"
                                      value="<?= h($cq) ?>"
                                      inputmode="decimal"
                                      autocomplete="off"
                                      enterkeyhint="next"
                                      maxlength="6"
                                      data-component="CQ"
                                      data-max="<?= $cqFull === null ? '' : h((string) $cqFull) ?>"
                                      aria-label="রোল <?= h($rollLabel) ?> CQ"
                                    >
                                    <div class="mark-error" hidden><span class="mark-error-icon" aria-hidden="true">⚠</span><span class="mark-error-text"></span></div>
                                  </div>
                                  <span class="print-mark" style="display:none"><?= $cq !== '' ? h($cq) : '—' ?></span>
                                <?php else: ?>
                                  <span class="mark-value"><?= $cq !== '' ? h($cq) : '—' ?></span>
                                <?php endif; ?>
                              </td>
                            <?php endif; ?>
                            <?php if ((int) $selectedSubject['has_practical'] === 1): ?>
                              <td data-label="Practical">
                                <?php if ($canEditMarks): ?>
                                  <div class="mark-field">
                                    <input
                                      class="form-control form-control-sm mark-input"
                                      type="text"
                                      name="practical[<?= h($ref) ?>]"
                                      value="<?= h($practical) ?>"
                                      inputmode="decimal"
                                      autocomplete="off"
                                      enterkeyhint="next"
                                      maxlength="6"
                                      data-component="Practical"
                                      data-max="<?= $practicalFull === null ? '' : h((string) $practicalFull) ?>"
                                      aria-label="রোল <?= h($rollLabel) ?> Practical"
                                    >
                                    <div class="mark-error" hidden><span class="mark-error-icon" aria-hidden="true">⚠</span><span class="mark-error-text"></span></div>
                                  </div>
                                  <span class="print-mark" style="display:none"><?= $practical !== '' ? h($practical) : '—' ?></span>
                                <?php else: ?>
                                  <span class="mark-value"><?= $practical !== '' ? h($practical) : '—' ?></span>
                                <?php endif; ?>
                              </td>
                            <?php endif; ?>
                            <td class="mark-total<?= $failClass ?>" data-label="মোট"><span class="mark-value"><?= $hasMarks ? h(formatMarkValue($total)) : '—' ?></span></td>
                            <td class="mark-grade<?= $failClass ?>" data-label="গ্রেড"><span class="mark-value"><?= $hasMarks ? h($grade) : '—' ?></span></td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
                <?php if ($canEditMarks): ?>
                <div class="card-footer text-end results-save"><button class="btn btn-success" type="submit">Save all marks</button></div>
              </form>
                <?php else: ?>
              </div>
                <?php endif; ?>
            <?php elseif ($examId > 0 && $classId > 0 && $selectedSubject): ?>
              <div class="card stat-card"><div class="card-body text-secondary">No students found for this class, section and session.</div></div>
            <?php else: ?>
              <div class="card stat-card"><div class="card-body text-secondary"><?= $seeAll ? 'পরীক্ষা, শ্রেণি ও বিষয় বেছে মার্কশিট দেখুন। সম্পাদনা কেবল বিষয় শিক্ষক করতে পারবেন।' : 'পরীক্ষা, শ্রেণি ও আপনার বিষয় বেছে নম্বর এন্ট্রি করুন। অন্য শিক্ষকের মার্কশিট দেখা যাবে না।' ?></div></div>
            <?php endif; ?>
          </div>
        </div>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
