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
foreach ($exams as $exam) {
    if ((int) $exam['id'] === $examId) {
        $examName = (string) ($exam['exam_name_bangla'] ?? '');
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
$html = (string) ob_get_clean();

$mpdf = createBanglaMpdf(
    trim((string) ($school['school_name_bn'] ?? '')) . ' - মার্কশিট',
    trim((string) ($school['school_name_bn'] ?? 'School Admin')),
    'A4',
    'P'
);
$mpdf->SetMargins(8, 8, 8);
$mpdf->SetAutoPageBreak(false, 6);
$mpdf->WriteHTML(<<<'CSS'
body { font-family: hindsiliguri, sans-serif; color: #17231c; font-size: 8pt; }
.school-marksheet { width: auto; margin: 0; padding: 2.8mm; border: .4mm solid #1a4d3e; color: #17231c; background-color: #fff; }
.marksheet-pdf-header { width: 100%; border-collapse: collapse; border-bottom: .4mm solid #1a4d3e; margin: 0 0 1.4mm; }
.marksheet-pdf-header td { vertical-align: middle; padding: 0 0 1.4mm; }
.marksheet-pdf-logo, .marksheet-pdf-qr { width: 17mm; text-align: center; }
.marksheet-pdf-logo img { width: 13mm; height: 13mm; }
.marksheet-pdf-qr img { width: 13mm; height: 13mm; }
.marksheet-pdf-school { text-align: center; }
.marksheet-pdf-school h1 { font-size: 12.5pt; margin: 0 0 .3mm; color: #0f2f26; }
.marksheet-pdf-school p { font-size: 6.3pt; margin: 0; color: #5a6f66; }
.school-marksheet-title { text-align: left; padding: 1.3mm 1.8mm; margin: 0 0 1.4mm; border: .25mm solid #c9d9d1; border-left: .9mm solid #1a4d3e; background-color: #eef4f1; }
.school-marksheet-title h2 { font-size: 9.3pt; margin: 0; color: #0f2f26; }
.school-marksheet-title span { display: block; margin-top: .25mm; font-size: 6.8pt; color: #5a6f66; font-weight: bold; }
.marksheet-pdf-meta { width: 100%; margin: 0 0 1.4mm; border-collapse: collapse; border: .25mm solid #d2e0d8; background-color: #f8fbf9; }
.marksheet-pdf-meta > tbody > tr > td { padding: 1mm; vertical-align: top; }
.marksheet-pdf-meta .marksheet-pdf-photo { width: 16mm; padding: 1mm 1.5mm 1mm 1mm; }
.marksheet-pdf-photo img { width: 16mm; height: 20mm; border: .25mm solid #c9d9d1; }
.marksheet-pdf-meta-nest { padding: .3mm 1mm .3mm 0 !important; }
.marksheet-pdf-meta-row { width: 100%; border-collapse: separate; border-spacing: .6mm; }
.marksheet-pdf-meta-row td { padding: .55mm .8mm; vertical-align: top; border: .2mm solid #e0ebe5; background-color: #fff; line-height: 1.15; }
.marksheet-pdf-meta-row.is-placement td { width: 25%; }
.marksheet-pdf-meta-row.is-names td { width: 33%; }
.marksheet-pdf-meta-row.is-contact .is-address { width: 78%; }
.marksheet-pdf-meta-row.is-contact .is-mobile { width: 22%; }
.ms-label { display: block; font-size: 5.4pt; color: #5a6f66; font-weight: bold; }
.ms-value { display: block; font-size: 6.5pt; color: #173c31; font-weight: bold; }
.marksheet-pdf-meta .marksheet-en-name { display: block; margin-top: .1mm; font-size: 5.5pt; font-weight: normal; color: #5a6f66; line-height: 1.15; }
.marksheet-pdf-summary { width: 100%; margin: 0 0 1.4mm; border-collapse: collapse; }
.marksheet-pdf-summary td { width: 20%; border: .25mm solid #d2e0d8; padding: .9mm 1mm; vertical-align: middle; background-color: #f7faf8; }
.marksheet-pdf-summary span { display: block; font-size: 5.5pt; color: #5a6f66; }
.marksheet-pdf-summary strong { font-size: 7pt; color: #173c31; }
.marksheet-pdf-summary strong.is-fail { color: #b42318; }
.marksheet-pdf-summary strong.is-pass { color: #187044; }
.school-marksheet-table { width: 100%; border-collapse: collapse; font-size: 6.4pt; background-color: #fff; }
.school-marksheet-table th, .school-marksheet-table td { border: .25mm solid #d0ddd6; padding: .65mm .8mm; vertical-align: middle; text-align: center; }
.school-marksheet-table tbody td { padding-top: .75mm; padding-bottom: .75mm; }
.school-marksheet-table th:first-child, .school-marksheet-table td:first-child { text-align: left; font-weight: bold; }
.school-marksheet-table thead th, .school-marksheet-table tfoot th { background-color: #e4efe9; color: #173c31; font-weight: bold; }
.marksheet-pdf-grade-pill { width: 9mm; margin: 0 auto; border-collapse: separate; border-radius: 1.5mm; }
.marksheet-pdf-grade-pill td { padding: .35mm; border: 0; border-radius: 1.5mm; text-align: center; font-weight: bold; }
.marksheet-pdf-grade-pill .is-top { background-color: #e8f6ee; color: #1f7a4d; }
.marksheet-pdf-grade-pill .is-pass { background-color: #eef4ff; color: #1849a9; }
.marksheet-pdf-grade-pill .is-fail { background-color: #fde8e6; color: #b42318; }
.school-grade-pill { display: inline-block; min-width: 7mm; padding: .25mm 1.1mm; border-radius: 1.5mm; font-weight: bold; }
.school-grade-pill.is-top { background-color: #e8f6ee; color: #1f7a4d; }
.school-grade-pill.is-pass { background-color: #eef4ff; color: #1849a9; }
.school-grade-pill.is-fail { background-color: #fde8e6; color: #b42318; }
.school-subject-note { display: block; font-size: 5.3pt; color: #5a6f66; }
.marksheet-pdf-grade-scale { width: 100%; margin-top: .9mm; border: .25mm solid #d2e0d8; border-collapse: collapse; color: #33443a; font-size: 5pt; background-color: #f8fbf9; }
.marksheet-pdf-grade-scale th, .marksheet-pdf-grade-scale td { padding: .7mm .45mm; text-align: center; white-space: nowrap; }
.marksheet-pdf-grade-scale th { color: #0f2f26; font-size: 5.4pt; }
.school-grade-scale strong { color: #0f2f26; }
.school-marksheet-failed, .school-marksheet-note { margin: .7mm 0 0; font-size: 6pt; }
.school-marksheet-failed { color: #b42318; }
CSS, \Mpdf\HTMLParserMode::HEADER_CSS);
$mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);

$safeRoll = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $student['cls_roll']) ?: (string) $studentId;
$filename = 'marksheet-' . $safeRoll . '-' . preg_replace('/[^0-9-]+/', '', $sessionYear) . '.pdf';
$inline = ($_GET['inline'] ?? '') === '1';
header('Cache-Control: no-store, max-age=0');
$mpdf->Output($filename, $inline ? \Mpdf\Output\Destination::INLINE : \Mpdf\Output\Destination::DOWNLOAD);
