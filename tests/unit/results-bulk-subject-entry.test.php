<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$results = (string) file_get_contents($root . '/dist/pages/results.php');

$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($results, 'সব বিষয় একসাথে নাম্বার এন্ট্রি')
    && str_contains($results, 'id="resultsBulkMarkSheet"')
    && str_contains($results, 'bulk_mcq[')
    && str_contains($results, 'bulk_cq[')
    && str_contains($results, 'bulk_practical['),
    'the selected class and section expose a grid for every enabled subject component'
);
$check(
    str_contains($results, 'filterSubjectsForTeacher($bulkSubjects, $teacherMobile)')
    && str_contains($results, 'canEditClassSubject($subjectRow, $teacher)')
    && str_contains($results, '$editableSubjects')
    && str_contains($results, 'bulkEditableSubjects'),
    'bulk entry is limited to subjects editable by the authenticated teacher'
);
$check(
    str_contains($results, 'studentsTakingSubject($db, $bulkAllStudents, $bulkSubjectRow, $sessionYear)')
    && str_contains($results, 'isMarkSubmissionFinal($db, $classId, $sectionId, $sessionYear, $examId, $subjectIdForSave)')
    && str_contains($results, 'continue;'),
    'subject rosters are respected and final-submitted subjects are never rewritten'
);
$check(
    str_contains($results, 'csrfField()')
    && str_contains($results, 'array_key_exists($ref, $mcqInputs)')
    && str_contains($results, 'array_key_exists($ref, $cqInputs)')
    && str_contains($results, 'array_key_exists($ref, $practicalInputs)')
    && str_contains($results, 'ফর্মের সব নম্বর সার্ভারে পৌঁছায়নি'),
    'bulk form checks CSRF and rejects truncated POST data before committing'
);
$check(
    str_contains($results, 'subjectComponentLimitError($subjectRow, $mcq, $cq, $practical, $roll)')
    && str_contains($results, '$totalMark > $fullMarks')
    && str_contains($results, 'upsertStudentSubjectMark('),
    'bulk save validates component limits and each subject full mark before saving'
);
$check(
    str_contains($results, '!$bulkSubjectsMode && $selectedSubject')
    && str_contains($results, 'name="bulk_subject_marks"'),
    'bulk mode does not also show the single-subject editor and posts to its own handler'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
