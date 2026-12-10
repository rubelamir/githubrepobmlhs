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

$check(
    str_contains(oneFourthSubjectRuleBn(), 'বিজ্ঞান')
    && str_contains(oneFourthSubjectRuleBn(), 'মানবিক')
    && str_contains(oneFourthSubjectRuleBn(), 'ব্যবসায়'),
    'shared rule text names science, humanities, and business'
);

$science = [
    ['id' => 1, 'subject_name_ban' => 'পদার্থবিজ্ঞান', 'choice_group' => '', 'is_optional' => 0, 'full_marks' => 100],
    ['id' => 2, 'subject_name_ban' => 'রসায়ন', 'choice_group' => '', 'is_optional' => 0, 'full_marks' => 100],
    ['id' => 3, 'subject_name_ban' => 'জীববিজ্ঞান', 'choice_group' => '', 'is_optional' => 0, 'full_marks' => 100],
    ['id' => 4, 'subject_name_ban' => 'উচ্চতর গণিত', 'choice_group' => '', 'is_optional' => 1, 'full_marks' => 100],
    ['id' => 5, 'subject_name_ban' => 'কৃষি শিক্ষা', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1, 'full_marks' => 100],
    ['id' => 6, 'subject_name_ban' => 'গার্হস্থ্য বিজ্ঞান', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1, 'full_marks' => 100],
];
$scienceAgri = ['কৃষি-গার্হস্থ্য' => 5];
$check(
    resolveEffectiveFourthSubjectId($science, $scienceAgri) === 5
    && !subjectAppliesToStudent($science[3], 'Islam', null, null, $scienceAgri)
    && subjectAppliesToStudent($science[2], 'Islam', null, null, $scienceAgri),
    'science: agri is the only fourth; higher math leaves, biology stays'
);
$check(
    !studentFourthPickConflictsWithElective($science, [
        'কৃষি-গার্হস্থ্য' => 5,
        fourthSubjectChoiceGroupName() => 4,
    ]),
    'science: agri + higher-math আবশ্যিক signal is allowed'
);
$hmCoreAgri = [
    'কৃষি-গার্হস্থ্য' => 5,
    fourthSubjectChoiceGroupName() => 3, // biology as অতিরিক্ত candidate → HM আবশ্যিক
];
$check(
    resolveEffectiveFourthSubjectId($science, $hmCoreAgri) === 5
    && !subjectAppliesToStudent($science[2], 'Islam', null, null, $hmCoreAgri)
    && subjectAppliesToStudent($science[3], 'Islam', null, null, $hmCoreAgri),
    'science: HM আবশ্যিক + agri অতিরিক্ত drops biology'
);

$humanities = [
    ['id' => 11, 'subject_name_ban' => 'ইতিহাস', 'choice_group' => '', 'is_optional' => 0, 'full_marks' => 100],
    ['id' => 12, 'subject_name_ban' => 'ভূগোল', 'choice_group' => '', 'is_optional' => 0, 'full_marks' => 100],
    ['id' => 13, 'subject_name_ban' => 'পৌরনীতি', 'choice_group' => '', 'is_optional' => 0, 'full_marks' => 100],
    ['id' => 14, 'subject_name_ban' => 'অর্থনীতি', 'choice_group' => '', 'is_optional' => 1, 'full_marks' => 100],
    ['id' => 15, 'subject_name_ban' => 'কৃষি শিক্ষা', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1, 'full_marks' => 100],
    ['id' => 16, 'subject_name_ban' => 'গার্হস্থ্য বিজ্ঞান', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1, 'full_marks' => 100],
];
$humanitiesAgri = ['কৃষি-গার্হস্থ্য' => 15];
$check(
    resolveEffectiveFourthSubjectId($humanities, $humanitiesAgri) === 15
    && !subjectAppliesToStudent($humanities[3], 'Islam', null, null, $humanitiesAgri)
    && subjectAppliesToStudent($humanities[0], 'Islam', null, null, $humanitiesAgri),
    'humanities: agri is the only fourth; economics leaves, history stays'
);
$check(
    resolveEffectiveFourthSubjectId($humanities, [fourthSubjectChoiceGroupName() => 11]) === 11
    && subjectIsOptionalForStudent($humanities[0], 11)
    && !subjectIsOptionalForStudent($humanities[3], 11),
    'humanities: a single social-science fourth pick still works without agri'
);

$business = [
    ['id' => 21, 'subject_name_ban' => 'হিসাববিজ্ঞান', 'choice_group' => '', 'is_optional' => 0, 'full_marks' => 100],
    ['id' => 22, 'subject_name_ban' => 'ফিন্যান্স ও ব্যাংকিং', 'choice_group' => '', 'is_optional' => 0, 'full_marks' => 100],
    ['id' => 23, 'subject_name_ban' => 'ব্যবসায় উদ্যোগ', 'choice_group' => '', 'is_optional' => 0, 'full_marks' => 100],
    ['id' => 24, 'subject_name_ban' => 'কৃষি শিক্ষা', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1, 'full_marks' => 100],
    ['id' => 25, 'subject_name_ban' => 'গার্হস্থ্য বিজ্ঞান', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1, 'full_marks' => 100],
];
$businessAgri = ['কৃষি-গার্হস্থ্য' => 24];
$check(fourthSubjectCandidates($business) === [], 'business template cores do not open a second fourth panel');
$check(
    resolveEffectiveFourthSubjectId($business, $businessAgri) === 24
    && subjectAppliesToStudent($business[0], 'Islam', null, null, $businessAgri)
    && subjectAppliesToStudent($business[3], 'Islam', 24, null, $businessAgri)
    && !subjectAppliesToStudent($business[4], 'Islam', 24, null, $businessAgri),
    'business: agri is the sole fourth; cores stay; home science stays off'
);
$stackedBusiness = $business;
$stackedBusiness[0]['is_optional'] = 1;
$stackedBusiness[1]['is_optional'] = 1;
$check(
    resolveEffectiveFourthSubjectId($stackedBusiness, []) === 21,
    'business: stacked curriculum optional ticks still collapse to one effective fourth'
);

$optionalCount = static function (array $subjects, array $choiceMap) : int {
    $fourthId = resolveEffectiveFourthSubjectId($subjects, $choiceMap);
    $count = 0;
    foreach ($subjects as $subject) {
        $group = subjectChoiceGroup($subject['choice_group'] ?? '');
        $chosen = $group === '' ? null : ($choiceMap[$group] ?? null);
        if (!subjectAppliesToStudent($subject, 'Islam', $chosen === null ? null : (int) $chosen, null, $choiceMap)) {
            continue;
        }
        if (subjectIsOptionalForStudent($subject, $fourthId)) {
            $count++;
        }
    }

    return $count;
};
$check($optionalCount($science, $scienceAgri) === 1, 'science GPA has exactly one optional paper');
$check($optionalCount($humanities, $humanitiesAgri) === 1, 'humanities GPA has exactly one optional paper');
$check($optionalCount($business, $businessAgri) === 1, 'business GPA has exactly one optional paper');

$page = (string) file_get_contents(__DIR__ . '/../../dist/pages/subject-choices.php');
$subjectsPage = (string) file_get_contents(__DIR__ . '/../../dist/pages/subjects.php');
$check(
    str_contains($page, 'oneFourthSubjectRuleBn')
    && str_contains($subjectsPage, 'oneFourthSubjectRuleBn'),
    'determination and Subjects surfaces cite the shared one-fourth rule'
);

if ($failures > 0) {
    fwrite(STDERR, $failures . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
