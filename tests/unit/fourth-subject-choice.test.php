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

$humanities = [
    ['id' => 1, 'subject_name_ban' => 'ইতিহাস', 'subject_name' => 'History', 'choice_group' => '', 'is_optional' => 0],
    ['id' => 2, 'subject_name_ban' => 'ভূগোল', 'subject_name' => 'Geography', 'choice_group' => '', 'is_optional' => 0],
    ['id' => 3, 'subject_name_ban' => 'পৌরনীতি', 'subject_name' => 'Civics', 'choice_group' => '', 'is_optional' => 0],
    ['id' => 4, 'subject_name_ban' => 'অর্থনীতি', 'subject_name' => 'Economics', 'choice_group' => '', 'is_optional' => 1],
    ['id' => 5, 'subject_name_ban' => 'কৃষি শিক্ষা', 'subject_name' => 'Agriculture', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1],
    ['id' => 6, 'subject_name_ban' => 'গার্হস্থ্য বিজ্ঞান', 'subject_name' => 'Home Science', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1],
];

$candidates = fourthSubjectCandidates($humanities);
$check(count($candidates) === 4, 'humanities fourth candidates are the four social-science papers');
$check(fourthSubjectChoiceGroupName() === 'চতুর্থ বিষয়', 'fourth subject uses a reserved choice group name');

$check(
    resolveStudentFourthSubjectId($humanities, [fourthSubjectChoiceGroupName() => 1]) === 1,
    'explicit fourth pick selects history'
);
$check(
    subjectIsOptionalForStudent($humanities[0], 1)
    && !subjectIsOptionalForStudent($humanities[3], 1),
    'chosen fourth is optional and curriculum economics becomes compulsory'
);
$check(
    !subjectIsOptionalForStudent($humanities[0], null)
    && subjectIsOptionalForStudent($humanities[3], null),
    'without a pick, curriculum is_optional still applies'
);
$check(
    resolveStudentFourthSubjectId($humanities, [
        'কৃষি-গার্হস্থ্য' => 5,
        fourthSubjectChoiceGroupName() => 1,
    ]) === 5,
    'exclusive agriculture fourth wins over a social-science fourth pick'
);
$check(
    !subjectAppliesToStudent($humanities[3], 'Islam', null, null, ['কৃষি-গার্হস্থ্য' => 5]),
    'economics leaves the humanities sheet when agriculture is the fourth'
);
$check(
    subjectAppliesToStudent($humanities[0], 'Islam', null, null, ['কৃষি-গার্হস্থ্য' => 5]),
    'history stays on the humanities sheet when agriculture is the fourth'
);

$science = [
    ['id' => 10, 'subject_name_ban' => 'জীববিজ্ঞান', 'subject_name' => 'Biology', 'choice_group' => '', 'is_optional' => 0],
    ['id' => 11, 'subject_name_ban' => 'উচ্চতর গণিত', 'subject_name' => 'Higher Math', 'choice_group' => '', 'is_optional' => 1],
];
$check(count(fourthSubjectCandidates($science)) === 2, 'science biology and higher math are fourth candidates');
$check(isScienceBiologyHigherMathFourthPair($science), 'science fourth panel is the biology/higher-math pair');
$scienceLabels = scienceBiologyHigherMathFourthPickLabels($science);
$check(
    str_contains($scienceLabels[10] ?? '', 'উচ্চতর গণিত আবশ্যিক')
    && str_contains($scienceLabels[10] ?? '', 'কৃষি/গার্হস্থ্য')
    && str_contains($scienceLabels[11] ?? '', 'জীববিজ্ঞান আবশ্যিক')
    && str_contains($scienceLabels[11] ?? '', 'কৃষি/গার্হস্থ্য'),
    'science picks name compulsory core and allow agri/home as additional'
);
$check(
    subjectIsOptionalForStudent($science[0], 10)
    && !subjectIsOptionalForStudent($science[1], 10),
    'biology additional means higher math is compulsory'
);
$check(
    subjectIsOptionalForStudent($science[1], 11)
    && !subjectIsOptionalForStudent($science[0], 11),
    'higher math additional means biology is compulsory'
);
$scienceWithAgri = array_merge($science, [
    ['id' => 20, 'subject_name_ban' => 'কৃষি শিক্ষা', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1],
    ['id' => 21, 'subject_name_ban' => 'গার্হস্থ্য বিজ্ঞান', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1],
]);
$hmCompulsoryAgri = [
    'কৃষি-গার্হস্থ্য' => 20,
    fourthSubjectChoiceGroupName() => 10,
];
$check(
    !studentFourthPickConflictsWithElective($scienceWithAgri, $hmCompulsoryAgri),
    'science: biology/HM আবশ্যিক signal may sit with agri additional'
);
$check(
    resolveEffectiveFourthSubjectId($scienceWithAgri, $hmCompulsoryAgri) === 20
    && !subjectAppliesToStudent($scienceWithAgri[0], 'Islam', null, null, $hmCompulsoryAgri)
    && subjectAppliesToStudent($scienceWithAgri[1], 'Islam', null, null, $hmCompulsoryAgri),
    'HM আবশ্যিক + agri অতিরিক্ত: biology leaves, higher math stays'
);
$bioCompulsoryAgri = [
    'কৃষি-গার্হস্থ্য' => 20,
    fourthSubjectChoiceGroupName() => 11,
];
$check(
    resolveEffectiveFourthSubjectId($scienceWithAgri, $bioCompulsoryAgri) === 20
    && subjectAppliesToStudent($scienceWithAgri[0], 'Islam', null, null, $bioCompulsoryAgri)
    && !subjectAppliesToStudent($scienceWithAgri[1], 'Islam', null, null, $bioCompulsoryAgri),
    'Bio আবশ্যিক + agri অতিরিক্ত: higher math leaves, biology stays'
);

$check(subjectElectiveIdentity($humanities[3]) === 'economics', 'economics identity supports promotion remap');
$check(subjectElectiveIdentity($humanities[1]) === 'geography', 'geography identity supports promotion remap');

$page = (string) file_get_contents(__DIR__ . '/../../dist/pages/subject-choices.php');
$check(
    str_contains($page, 'fourthSubjectCandidates')
    && str_contains($page, 'scienceBiologyHigherMathFourthPickLabels')
    && str_contains($page, 'data-science-bio-hm')
    && str_contains($page, 'জীববিজ্ঞান আবশ্যিক হলে অতিরিক্ত')
    && str_contains($page, 'clearSiblingFourthConflict')
    && str_contains($page, 'oneFourthSubjectRuleBn'),
    'determination page exposes science bio/HM pair picks and one-fourth rule'
);
$check(
    str_contains($page, '.choice-panel[data-science-bio-hm="1"] .choice-row')
    && str_contains($page, 'grid-column: 1 / -1')
    && str_contains($page, 'overflow-wrap: break-word')
    && str_contains($page, '.choice-panel[data-science-bio-hm="1"] .choice-pick { flex: 1 1 100%; }'),
    'science Biology and Higher Math picks stack and wrap so long labels stay readable'
);

$completeness = sscElectiveCompleteness(
    [['id' => 1]],
    [
        'কৃষি-গার্হস্থ্য' => [['id' => 5], ['id' => 6]],
        fourthSubjectChoiceGroupName() => $candidates,
    ],
    [1 => ['কৃষি-গার্হস্থ্য' => 5]]
);
$check($completeness['pending'] === 0 && $completeness['percent'] === 100, 'empty fourth picks do not lower completeness');

if ($failures > 0) {
    fwrite(STDERR, $failures . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
