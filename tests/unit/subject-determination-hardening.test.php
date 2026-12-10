<?php
declare(strict_types=1);

require_once __DIR__ . '/../../shared/subject-roster.php';

$failures = 0;
$check = static function (bool $condition, string $label) use (&$failures): void {
    if (!$condition) {
        $failures++;
        fwrite(STDERR, 'FAIL: ' . $label . PHP_EOL);
    }
};

$science = [
    ['id' => 10, 'subject_name_ban' => 'জীববিজ্ঞান', 'subject_name' => 'Biology', 'choice_group' => '', 'is_optional' => 1],
    ['id' => 11, 'subject_name_ban' => 'উচ্চতর গণিত', 'subject_name' => 'Higher Math', 'choice_group' => '', 'is_optional' => 1],
    ['id' => 12, 'subject_name_ban' => 'পদার্থবিজ্ঞান', 'subject_name' => 'Physics', 'choice_group' => '', 'is_optional' => 0],
];
$check(
    resolveEffectiveFourthSubjectId($science, []) === 11,
    'multiple curriculum optionals collapse to Higher Math by default'
);
$check(
    subjectIsOptionalForStudent($science[0], 11) === false
    && subjectIsOptionalForStudent($science[1], 11) === true,
    'effective fourth makes only one paper optional'
);

$withAgri = array_merge($science, [
    ['id' => 20, 'subject_name_ban' => 'কৃষি শিক্ষা', 'subject_name' => 'Agriculture', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1],
    ['id' => 21, 'subject_name_ban' => 'গার্হস্থ্য বিজ্ঞান', 'subject_name' => 'Home Science', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1],
]);
$check(
    resolveEffectiveFourthSubjectId($withAgri, [
        'কৃষি-গার্হস্থ্য' => 20,
        fourthSubjectChoiceGroupName() => 10,
    ]) === 20,
    'agriculture still wins as the effective fourth for dual science picks'
);
$check(
    !studentFourthPickConflictsWithElective($withAgri, [
        'কৃষি-গার্হস্থ্য' => 20,
        fourthSubjectChoiceGroupName() => 10,
    ]),
    'science bio/HM pick with agri is not a conflict'
);
$check(
    studentFourthPickConflictsWithElective($withAgri, [
        'কৃষি-গার্হস্থ্য' => 20,
        fourthSubjectChoiceGroupName() => 12,
    ]),
    'conflict helper still flags non-science fourth picks with agri'
);
$check(
    !studentFourthPickConflictsWithElective($withAgri, [
        fourthSubjectChoiceGroupName() => 10,
    ]),
    'no conflict when exclusive elective is unset'
);
$check(
    choiceMapHasExclusiveOptionalElective(['কৃষি-গার্হস্থ্য' => 20])
    && !choiceMapHasExclusiveOptionalElective([fourthSubjectChoiceGroupName() => 10]),
    'exclusive elective map helper recognizes agri/home picks only'
);
$check(
    subjectIsCurriculumFourthAlternate($science[1])
    && subjectIsCurriculumFourthAlternate($science[0])
    && !subjectAppliesToStudent($science[1], 'Islam', null, null, ['কৃষি-গার্হস্থ্য' => 20]),
    'higher math leaves the sheet when agriculture is the fourth (default Bio আবশ্যিক)'
);
$check(
    subjectAppliesToStudent($science[0], 'Islam', null, null, ['কৃষি-গার্হস্থ্য' => 20]),
    'biology stays on the sheet when agriculture is the fourth by default'
);
$check(
    !subjectAppliesToStudent($science[0], 'Islam', null, null, [
        'কৃষি-গার্হস্থ্য' => 20,
        fourthSubjectChoiceGroupName() => 10,
    ])
    && subjectAppliesToStudent($science[1], 'Islam', null, null, [
        'কৃষি-গার্হস্থ্য' => 20,
        fourthSubjectChoiceGroupName() => 10,
    ]),
    'biology leaves and higher math stays when HM is আবশ্যিক with agri additional'
);

$humanities = [
    ['id' => 1, 'subject_name_ban' => 'ইতিহাস', 'is_optional' => 0],
    ['id' => 2, 'subject_name_ban' => 'অর্থনীতি', 'is_optional' => 1],
    ['id' => 3, 'subject_name_ban' => 'ভূগোল', 'is_optional' => 1],
];
$check(
    resolveEffectiveFourthSubjectId($humanities, []) === 2,
    'humanities prefers Economics among stacked curriculum optionals'
);

$page = (string) file_get_contents(__DIR__ . '/../../dist/pages/subject-choices.php');
$check(str_contains($page, 'migrateLegacyBiologyHigherMathChoices'), 'determination migrates legacy bio/higher-math choices');
$check(str_contains($page, 'studentFourthPickConflictsWithElective'), 'determination warns on agri vs fourth conflicts');
$check(str_contains($page, 'fourthConflicts'), 'determination clears dual fourth picks on save');
$subjectsPage = (string) file_get_contents(__DIR__ . '/../../dist/pages/subjects.php');
$check(str_contains($subjectsPage, 'clearOtherCurriculumFourthFlags'), 'Subjects clears extra curriculum fourth ticks');
$academics = (string) file_get_contents(__DIR__ . '/../../shared/academics.php');
$check(
    str_contains($academics, 'resolveEffectiveFourthSubjectId')
    && str_contains($academics, "'incomplete'"),
    'result sheets track incomplete compulsory marks'
);
$marksheet = (string) file_get_contents(__DIR__ . '/../../bmlhs/marksheet-content.php');
$check(str_contains($marksheet, 'অসম্পূর্ণ'), 'marksheet shows incomplete instead of a false GPA');

if ($failures > 0) {
    fwrite(STDERR, $failures . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
