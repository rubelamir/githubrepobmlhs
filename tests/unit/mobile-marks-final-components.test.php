<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$teacherMarks = (string) file_get_contents($root . '/bmlhs/api/v1/teacher/marks.php');
$adminResults = (string) file_get_contents($root . '/bmlhs/api/v1/admin/results.php');
$teacherTools = (string) file_get_contents($root . '/android/app/src/main/java/com/bmlhs/mobile/TeacherTools.kt');

$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($teacherMarks, 'marksByStudentForSubject($db, $classId, $sectionId, $sessionYear, $examId, $subjectId, false, true)')
    && str_contains($teacherMarks, "\$markMap['id:' . \$id] ?? \$markMap['roll:' . \$roll] ?? []")
    && str_contains($teacherMarks, "'total' => \$hasMarks")
    && str_contains($teacherMarks, "'grade' => \$hasMarks ? subjectPaperGrade"),
    'teacher marks GET returns CQ/MCQ plus total/grade and includes class-wide/roll fallback'
);

$check(
    str_contains($adminResults, 'marksByStudentForSubject($db, $classId, $sectionId, $sessionYear, $examId, $subjectId, $requireFinal, true)')
    && str_contains($adminResults, 'stampSubjectsWithClassPassMode'),
    'admin results include class-wide marks after Final Submit'
);

$check(
    str_contains($teacherTools, 'flagEnabled("has_mcq"')
    && str_contains($teacherTools, 'Final-submitted sheets: plain text keeps CQ/MCQ visible')
    && str_contains($teacherTools, 'MCQ: ${entry.mcq.ifBlank { "—" }}')
    && str_contains($teacherTools, 'মোট: ${totalText.ifBlank { "—" }} · গ্রেড:')
    && str_contains($teacherTools, 'row.optionalMark("total")'),
    'Android marksheet shows CQ/MCQ text and total/grade after Final Submit'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
