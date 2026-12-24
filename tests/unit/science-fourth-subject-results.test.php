<?php
declare(strict_types=1);

require_once __DIR__ . '/../../shared/tabulation-sheet.php';
require_once __DIR__ . '/../../shared/academics.php';

$subjects = [];
$resultPage = (string) file_get_contents(__DIR__ . '/../../bmlhs/result.php');
foreach ([
    [1, 'জীববিজ্ঞান', 'Biology', 0],
    [2, 'উচ্চতর গণিত', 'Higher Mathematics', 1],
    [3, 'বাংলা', 'Bangla', 0],
    [4, 'ইংরেজি', 'English', 0],
    [5, 'পদার্থবিজ্ঞান', 'Physics', 0],
] as [$id, $nameBn, $nameEn, $optional]) {
    $subjects[] = [
        'id' => $id,
        'subject_name_ban' => $nameBn,
        'subject_name' => $nameEn,
        'section_id' => 1,
        'source_ids' => [1 => $id],
        'optional_by_section' => [1 => $optional],
        'choice_group_by_section' => [1 => ''],
        'audience_by_section' => [1 => ''],
        'has_mcq' => 0,
        'has_cq' => 1,
        'has_practical' => 0,
        'full_marks' => 100,
        'pass_marks' => 33,
        'is_optional' => $optional,
    ];
}

$student = [
    'id' => 10,
    'cls_roll' => '1',
    'name_ban' => 'বিজ্ঞান শিক্ষার্থী',
    'sections' => 1,
    'religion' => '',
    'subject_choices' => [fourthSubjectChoiceGroupName() => 2],
];
$marks = ['1' => [1 => []]];
foreach ([1 => 50, 2 => 85, 3 => 50, 4 => 50, 5 => 50] as $subjectId => $mark) {
    $marks['1'][1][$subjectId] = ['mcq' => null, 'cq' => $mark, 'practical' => null];
}

$rows = buildTabulationSheetRows([$student], $subjects, $marks);
$row = $rows[0] ?? [];
if (($row['result'] ?? '') !== 'উত্তীর্ণ' || abs((float) ($row['gpa'] ?? 0) - 3.75) > 0.001) {
    fwrite(STDERR, 'FAIL: 9th Science tabulation applies the A+ fourth-subject bonus to four compulsory B grades.' . PHP_EOL);
    exit(1);
}
if (empty($row['cells'][1]['optional'])) {
    fwrite(STDERR, 'FAIL: the selected science fourth subject is marked on the student row.' . PHP_EOL);
    exit(1);
}
if (abs((float) ($row['total'] ?? 0) - 245.0) > 0.001) {
    fwrite(STDERR, 'FAIL: total includes only fourth-subject marks above 40.' . PHP_EOL);
    exit(1);
}
if (fourthSubjectExtraMarks(40.0) !== 0.0
    || fourthSubjectExtraMarks(40.01) < 0.009
    || fourthSubjectExtraMarks(85.0) !== 45.0) {
    fwrite(STDERR, 'FAIL: the 40-mark fourth-subject cutoff is applied correctly.' . PHP_EOL);
    exit(1);
}

$sheet = finalizeStudentResultSheet([
    'rows' => [
        ['subject' => ['full_marks' => 100, 'is_optional' => 0], 'grade' => 'B'],
        ['subject' => ['full_marks' => 100, 'is_optional' => 1], 'grade' => 'A+'],
        ['subject' => ['full_marks' => 100, 'is_optional' => 0], 'grade' => 'B'],
        ['subject' => ['full_marks' => 100, 'is_optional' => 0], 'grade' => 'B'],
        ['subject' => ['full_marks' => 100, 'is_optional' => 0], 'grade' => 'B'],
    ],
    'total' => 245,
]);
if (abs((float) $sheet['gpa'] - (float) $row['gpa']) > 0.001 || abs((float) $sheet['full_total'] - 460.0) > 0.001) {
    fwrite(STDERR, 'FAIL: public result marksheet and tabulation use the same fourth-subject totals and GPA rules.' . PHP_EOL);
    exit(1);
}
if (!str_contains($resultPage, 'classExamResultSummaries')
    || !str_contains($resultPage, "number_format((float) \$sheet['gpa'], 2)")) {
    fwrite(STDERR, 'FAIL: public results use the same calculated student GPA.' . PHP_EOL);
    exit(1);
}

$marks['1'][1][2]['cq'] = 20;
$failedOptional = buildTabulationSheetRows([$student], $subjects, $marks)[0] ?? [];
if (($failedOptional['result'] ?? '') !== 'উত্তীর্ণ'
    || abs((float) ($failedOptional['gpa'] ?? 0) - 3.0) > 0.001
    || abs((float) ($failedOptional['total'] ?? 0) - 200.0) > 0.001) {
    fwrite(STDERR, 'FAIL: failing the optional fourth subject gives no bonus but does not fail the student.' . PHP_EOL);
    exit(1);
}

$html = tabulationSheetTableHtml($subjects, $rows);
if (!str_contains($html, '<th class="ts-gpa-cell" rowspan="2">জিপিএ</th>')
    || !str_contains($html, '<td class="center ts-gpa-cell">৩.৭৫</td>')
    || !str_contains($html, 'title="অতিরিক্ত বিষয়"')) {
    fwrite(STDERR, 'FAIL: tabulation output displays GPA and marks the individual additional subject.' . PHP_EOL);
    exit(1);
}

$marksheet = (string) file_get_contents(__DIR__ . '/../../bmlhs/marksheet-content.php');
if (!str_contains($marksheet, 'অতিরিক্ত বিষয় · ৪০-এর বেশি অংশ মোটে যোগ')) {
    fwrite(STDERR, 'FAIL: public marksheet labels the additional subject and its total-mark rule.' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
