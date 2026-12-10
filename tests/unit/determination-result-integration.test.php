<?php
declare(strict_types=1);

require_once __DIR__ . '/../../shared/subject-roster.php';
require_once __DIR__ . '/../../shared/academics.php';

$failures = 0;
$check = static function (bool $condition, string $label) use (&$failures): void {
    if (!$condition) {
        $failures++;
        fwrite(STDERR, 'FAIL: ' . $label . PHP_EOL);
    }
};

$subjects = [
    ['id' => 1, 'subject_name_ban' => 'বাংলা', 'choice_group' => '', 'is_optional' => 0, 'full_marks' => 100],
    ['id' => 2, 'subject_name_ban' => 'ইংরেজি', 'choice_group' => '', 'is_optional' => 0, 'full_marks' => 100],
    ['id' => 3, 'subject_name_ban' => 'জীববিজ্ঞান', 'choice_group' => '', 'is_optional' => 0, 'full_marks' => 100],
    ['id' => 4, 'subject_name_ban' => 'উচ্চতর গণিত', 'choice_group' => '', 'is_optional' => 1, 'full_marks' => 100],
    ['id' => 5, 'subject_name_ban' => 'কৃষি শিক্ষা', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1, 'full_marks' => 100],
    ['id' => 6, 'subject_name_ban' => 'গার্হস্থ্য বিজ্ঞান', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1, 'full_marks' => 100],
];

$fourthId = resolveEffectiveFourthSubjectId($subjects, [
    fourthSubjectChoiceGroupName() => 3,
]);
$check($fourthId === 3, 'science student can make biology the effective fourth');

$rows = [];
foreach ($subjects as $subject) {
    $group = subjectChoiceGroup($subject['choice_group'] ?? '');
    if ($group !== '') {
        continue; // unresolved exclusive elective left out of marked rows
    }
    $optional = subjectIsOptionalForStudent($subject, $fourthId);
    $subject['is_optional'] = $optional ? 1 : 0;
    $rows[] = [
        'subject' => $subject,
        'grade' => 'A',
        'total' => 80,
    ];
}
$complete = finalizeStudentResultSheet([
    'rows' => $rows,
    'total' => 320,
    'incomplete' => false,
]);
$check($complete['incomplete'] === false && $complete['gpa'] > 0, 'complete marked papers produce a GPA');
$check(
    (int) $complete['rows'][2]['subject']['is_optional'] === 1
    && (int) $complete['rows'][3]['subject']['is_optional'] === 0,
    'biology becomes optional and higher math compulsory when chosen as fourth'
);

$incomplete = finalizeStudentResultSheet([
    'rows' => array_slice($rows, 0, 2),
    'total' => 160,
    'incomplete' => true,
    'missing_compulsory' => 1,
]);
$check(
    $incomplete['incomplete'] === true
    && (float) $incomplete['gpa'] === 0.0
    && $incomplete['letter'] === ''
    && $incomplete['failed'] === false,
    'incomplete sheets do not publish a GPA or fail letter'
);

$agriChoices = ['কৃষি-গার্হস্থ্য' => 5];
$agriFourth = resolveEffectiveFourthSubjectId($subjects, $agriChoices);
$check($agriFourth === 5, 'agriculture elective is the effective fourth');
$check(
    subjectAppliesToStudent($subjects[2], 'Islam', null, null, $agriChoices)
    && !subjectAppliesToStudent($subjects[3], 'Islam', null, null, $agriChoices)
    && subjectAppliesToStudent($subjects[4], 'Islam', 5, null, $agriChoices),
    'with agri as fourth, biology stays and higher math leaves the sheet'
);

$papers = [];
foreach ($subjects as $subject) {
    $group = subjectChoiceGroup($subject['choice_group'] ?? '');
    $chosen = $group === '' ? null : ($agriChoices[$group] ?? null);
    if (!subjectAppliesToStudent($subject, 'Islam', $chosen === null ? null : (int) $chosen, null, $agriChoices)) {
        continue;
    }
    $optional = subjectIsOptionalForStudent($subject, $agriFourth);
    $papers[] = ['grade' => 'A+', 'optional' => $optional];
}
$gpa = examResultGpa($papers);
$optionalCount = count(array_filter($papers, static fn (array $p): bool => !empty($p['optional'])));
$check($optionalCount === 1, 'only one optional paper reaches GPA when agri is fourth');
$check($gpa['failed'] === false && $gpa['gpa'] >= 5.0, 'agri-as-fourth GPA still applies a single bonus');
$check(
    !subjectAppliesToStudent($subjects[3], 'Islam', null, null, [
        'কৃষি-গার্হস্থ্য' => 5,
        fourthSubjectChoiceGroupName() => 4,
    ]),
    'higher math leaves when Bio is আবশ্যিক and agri is additional'
);
$check(
    !subjectAppliesToStudent($subjects[2], 'Islam', null, null, [
        'কৃষি-গার্হস্থ্য' => 5,
        fourthSubjectChoiceGroupName() => 3,
    ])
    && subjectAppliesToStudent($subjects[3], 'Islam', null, null, [
        'কৃষি-গার্হস্থ্য' => 5,
        fourthSubjectChoiceGroupName() => 3,
    ]),
    'biology leaves when HM is আবশ্যিক and agri is additional'
);

$common = sscSubjectTemplate('science');
$byKey = [];
foreach ($common as $paper) {
    $byKey[$paper['key']] = $paper;
}
$check(
    (int) ($byKey['ict']['has_mcq'] ?? 0) === 1
    && (int) ($byKey['ict']['has_cq'] ?? 1) === 0
    && (int) ($byKey['ict']['has_practical'] ?? 1) === 0,
    'science/common ICT template is MCQ-only'
);
$check((int) ($byKey['agriculture']['has_practical'] ?? 0) === 1, 'agriculture template includes practical');
$check((int) ($byKey['home_science']['has_practical'] ?? 0) === 1, 'home science template includes practical');

if ($failures > 0) {
    fwrite(STDERR, $failures . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
