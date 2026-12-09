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

$check(subjectElectiveIdentity([
    'subject_name_ban' => 'কৃষি শিক্ষা',
    'subject_name' => 'Agriculture',
]) === 'agriculture', 'agriculture identity is detected');
$check(subjectElectiveIdentity([
    'subject_name_ban' => 'গার্হস্থ্য বিজ্ঞান',
    'subject_name' => 'Home Science',
]) === 'home_science', 'home science identity is detected');
$check(subjectElectiveIdentity([
    'subject_name_ban' => 'জীববিজ্ঞান',
    'subject_name' => 'Biology',
]) === 'biology', 'biology identity is detected');
$check(subjectElectiveIdentity([
    'subject_name_ban' => 'উচ্চতর গণিত',
    'subject_name' => 'Higher Mathematics',
]) === 'higher_math', 'higher math identity is detected');
$check(subjectElectiveIdentity([
    'subject_name_ban' => 'বাংলা',
    'subject_name' => 'Bangla',
]) === '', 'compulsory papers have no elective identity');

$newSubjects = [
    ['id' => 101, 'subject_name_ban' => 'কৃষি শিক্ষা', 'subject_name' => 'Agriculture', 'choice_group' => 'কৃষি-গার্হস্থ্য'],
    ['id' => 102, 'subject_name_ban' => 'গার্হস্থ্য বিজ্ঞান', 'subject_name' => 'Home Science', 'choice_group' => 'কৃষি-গার্হস্থ্য'],
    ['id' => 103, 'subject_name_ban' => 'জীববিজ্ঞান', 'subject_name' => 'Biology', 'choice_group' => 'জীববিজ্ঞান-উচ্চতর গণিত'],
    ['id' => 104, 'subject_name_ban' => 'উচ্চতর গণিত', 'subject_name' => 'Higher Math', 'choice_group' => 'জীববিজ্ঞান-উচ্চতর গণিত'],
];
$agri = findRemappedSubjectChoice(
    ['id' => 11, 'subject_name_ban' => 'কৃষি শিক্ষা', 'subject_name' => 'Agriculture', 'choice_group' => 'কৃষি-গার্হস্থ্য'],
    $newSubjects
);
$check(is_array($agri) && (int) $agri['id'] === 101, 'agriculture remaps onto the new class paper');
$bio = findRemappedSubjectChoice(
    ['id' => 21, 'subject_name_ban' => 'জীববিজ্ঞান', 'subject_name' => 'Biology', 'choice_group' => 'জীববিজ্ঞান-উচ্চতর গণিত'],
    $newSubjects
);
$check(is_array($bio) && (int) $bio['id'] === 103, 'biology remaps onto the new class paper');
$missing = findRemappedSubjectChoice(
    ['id' => 31, 'subject_name_ban' => 'সঙ্গীত', 'subject_name' => 'Music', 'choice_group' => 'ঐচ্ছিক'],
    $newSubjects
);
$check($missing === null, 'unmatched electives are not remapped');

$notice = subjectChoiceLifecycleNotice(2, 1);
$check(str_contains($notice, 'বিষয় পছন্দ') && str_contains($notice, 'মুছেছে'), 'lifecycle notice mentions remap and drop');

$promotions = (string) file_get_contents(__DIR__ . '/../../dist/pages/promotions.php');
$form = (string) file_get_contents(__DIR__ . '/../../dist/pages/student-form.php');
$academics = (string) file_get_contents(__DIR__ . '/../../shared/academics.php');
$check(
    str_contains($academics, 'reconcileStudentSubjectChoicesAfterPlacementChange($db, $studentId, $from, $to)'),
    'promotion enrollments reconcile subject choices'
);
$check(
    str_contains($form, 'reconcileStudentSubjectChoicesAfterPlacementChange'),
    'student form reconciles subject choices after placement edits'
);
$check(
    str_contains($promotions, 'বিষয় নির্ধারণ'),
    'promotion success reminds staff about subject determination'
);
$check(
    str_contains($academics, "'subject_choices'")
    && str_contains($academics, 'subject_choices'),
    'subject usage counts include student subject choices'
);

if ($failures > 0) {
    fwrite(STDERR, $failures . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
