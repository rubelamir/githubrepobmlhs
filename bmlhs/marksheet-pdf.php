<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/site.php';
require_once dirname(__DIR__) . '/shared/mpdf-bangla.php';

$db = publicDatabase();
$school = currentSchool();
$examId = (int) ($_GET['exam'] ?? 0);
$sessionYear = trim((string) ($_GET['session_year'] ?? ''));
$classId = (int) ($_GET['cls'] ?? 0);
$sectionId = (int) ($_GET['sections'] ?? 0);
$studentId = (int) ($_GET['student_id'] ?? 0);
$exams = schoolPublishedExams($db);
$examName = '';
$showMeritRank = true;
foreach ($exams as $exam) {
    if ((int) $exam['id'] === $examId) {
        $examName = (string) ($exam['exam_name_bangla'] ?? '');
        $showMeritRank = (int) ($exam['public_merit_rank_enabled'] ?? 1) === 1;
        break;
    }
}

if ($examName === '' || $sessionYear === '' || $classId < 1 || $studentId < 1) {
    http_response_code(404);
    exit('প্রকাশিত ফলাফলের মার্কশিট পাওয়া যায়নি।');
}

$summaries = classExamResultSummaries($db, $classId, $sectionId, $sessionYear, $examId);
$selected = null;
$subjectHighestMarks = [];
foreach ($summaries as $row) {
    if ((int) $row['student']['id'] === $studentId) {
        $selected = $row;
    }
    foreach ($row['sheet']['rows'] as $paper) {
        $subjectId = (int) $paper['subject']['id'];
        $subjectHighestMarks[$subjectId] = max(
            (float) ($subjectHighestMarks[$subjectId] ?? 0),
            (float) $paper['total']
        );
    }
}

if ($selected === null) {
    http_response_code(404);
    exit('প্রকাশিত ফলাফলের মার্কশিট পাওয়া যায়নি।');
}

$student = enrichStudentForMarksheet($db, $selected['student']);
$sheet = $selected['sheet'];
$stuSection = (int) ($student['sections'] ?? 0);
$failedSubjects = array_values(array_filter(
    $sheet['rows'],
    static fn (array $paper): bool => (int) ($paper['subject']['is_optional'] ?? 0) !== 1 && (string) $paper['grade'] === 'F'
));
$marksheetLogo = str_replace('\\', '/', mpdfSchoolLogoPath($school));
$photo = mpdfStudentPhotoPath(isset($student['student_pic']) ? (string) $student['student_pic'] : null);
$marksheetPdf = true;
$marksheetUrl = publicAbsoluteUrl('result?' . http_build_query([
    'exam' => $examId,
    'session_year' => $sessionYear,
    'cls' => $classId,
    'sections' => $sectionId,
    'student_id' => $studentId,
]));
$marksheetQr = banglaQrPngDataUri($marksheetUrl, 6);

function resultGradeClass(string $grade): string
{
    return $grade === 'F' ? 'is-fail' : ($grade === 'A+' ? 'is-top' : 'is-pass');
}

ob_start();
include __DIR__ . '/marksheet-content.php';
$html = mpdfClearBnDigitsHtml((string) ob_get_clean());

$mpdf = createBanglaMpdf(
    trim((string) ($school['school_name_bn'] ?? '')) . ' - মার্কশিট',
    trim((string) ($school['school_name_bn'] ?? 'School Admin')),
    'A4',
    'P'
);
$mpdf->SetMargins(8, 8, 8);
$mpdf->SetAutoPageBreak(false, 6);
$mpdf->WriteHTML(marksheetSheetCss(), \Mpdf\HTMLParserMode::HEADER_CSS);
$mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);

$safeRoll = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $student['cls_roll']) ?: (string) $studentId;
$filename = 'marksheet-' . $safeRoll . '-' . preg_replace('/[^0-9-]+/', '', $sessionYear) . '.pdf';
$inline = ($_GET['inline'] ?? '') === '1';
header('Cache-Control: no-store, max-age=0');
$mpdf->Output($filename, $inline ? \Mpdf\Output\Destination::INLINE : \Mpdf\Output\Destination::DOWNLOAD);
