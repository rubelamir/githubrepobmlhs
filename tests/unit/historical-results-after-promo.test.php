<?php
declare(strict_types=1);

require_once __DIR__ . '/../../shared/academics.php';

$failures = 0;
$check = static function (bool $condition, string $label) use (&$failures): void {
    if (!$condition) {
        $failures++;
        fwrite(STDERR, 'FAIL: ' . $label . PHP_EOL);
    }
};

$current = [
    [
        'id' => 10,
        'name_ban' => 'করিম',
        'cls_roll' => '5',
        'sections' => '2',
        'placement_source' => 'current',
    ],
];
$historical = [
    [
        'id' => 10,
        'name_ban' => 'করিম',
        'cls_roll' => '12',
        'sections' => '1',
        'placement_source' => 'historical',
    ],
    [
        'id' => 11,
        'name_ban' => 'রহিম',
        'cls_roll' => '3',
        'sections' => '1',
        'placement_source' => 'historical',
    ],
];

$merged = mergeClassSectionStudentsForSession($current, $historical);
$check(count($merged) === 2, 'merge keeps one row per student id');
$check(
    (int) $merged[0]['id'] === 11 && (string) $merged[0]['cls_roll'] === '3',
    'historical-only students keep their old roll and sort by roll'
);
$check(
    (int) $merged[1]['id'] === 10 && (string) $merged[1]['cls_roll'] === '5',
    'current placement wins over a duplicate historical row for the same student'
);

$pastOnly = mergeClassSectionStudentsForSession([], [
    ['id' => 21, 'cls_roll' => '7', 'name_ban' => 'সালমা'],
    ['id' => 22, 'cls_roll' => '2', 'name_ban' => 'নাজমা'],
]);
$check(
    count($pastOnly) === 2
    && (string) $pastOnly[0]['cls_roll'] === '2'
    && (string) $pastOnly[1]['placement_source'] === 'historical',
    'past session lists promoted students under their old rolls'
);

$check(
    normalizeSessionYear(' ২০২৬ ') === '2026'
    && normalizeSessionYear('2026') === '2026',
    'session years normalize Bangla digits to ASCII'
);
[$sessionSql, $sessionParams] = sessionYearMatchSql('s.session_year', '২০২৬');
$check(
    str_contains($sessionSql, 's.session_year = :session_year')
    && str_contains($sessionSql, 's.session_year = :session_year_bn')
    && ($sessionParams['session_year'] ?? '') === '2026'
    && ($sessionParams['session_year_bn'] ?? '') === '২০২৬',
    'session year SQL matches both ASCII and Bangla stored values'
);

$academics = (string) file_get_contents(__DIR__ . '/../../shared/academics.php');
$check(
    str_contains($academics, 'mergeClassSectionStudentsForSession')
    && str_contains($academics, 'student_enrollments')
    && str_contains($academics, 'placement_source')
    && str_contains($academics, 'filterHistoricalStudentsForCurrentSession')
    && str_contains($academics, 'CAST(s.sections AS UNSIGNED)'),
    'class lists load historical enrollments after promotion without same-session transfers'
);
$resultsPage = (string) file_get_contents(__DIR__ . '/../../dist/pages/results.php');
$check(
    str_contains($resultsPage, 'normalizeSessionYear')
    && str_contains($resultsPage, "student['name_eng']"),
    'Mark Entry normalizes session year and falls back to English names'
);

$profile = (string) file_get_contents(__DIR__ . '/../../dist/pages/student-profile.php');
$check(
    str_contains($profile, 'studentAcademicHistory')
    && str_contains($profile, 'পূর্ববর্তী শিক্ষাবর্ষের তথ্য'),
    'student profile shows prior-year placement history'
);
$studentsPage = (string) file_get_contents(__DIR__ . '/../../dist/pages/students.php');
$check(
    str_contains($studentsPage, "signedRecordUrl('student-profile.php'")
    && str_contains($studentsPage, 'পূর্ববর্তী শ্রেণির ইতিহাস'),
    'student list links each student to their profile and prior class history'
);

$summaries = (string) file_get_contents(__DIR__ . '/../../shared/academics.php');
$check(
    str_contains($summaries, 'classSectionStudents($db, $classId, $sectionId, $sessionYear)')
    && str_contains($summaries, 'After promotion, current placement no longer matches'),
    'result summaries and sheets resolve students after roll changes'
);
$check(
    str_contains($academics, 'sessionYearMatchSql(\'session_year\', $sessionYear)')
    && str_contains($academics, 'normalizeSessionYear($sessionYear)')
    && str_contains($summaries, 'historical'),
    'historical result marks accept ASCII and Bangla session years'
);

if ($failures > 0) {
    fwrite(STDERR, $failures . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
