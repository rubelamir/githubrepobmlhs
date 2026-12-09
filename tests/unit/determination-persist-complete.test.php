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

$paired = pairElectiveSubjectChoices([
    ['id' => 1, 'subject_name_ban' => 'কৃষি শিক্ষা', 'subject_name' => '', 'choice_group' => ''],
    ['id' => 2, 'subject_name_ban' => 'গার্হস্থ্য বিজ্ঞান', 'subject_name' => '', 'choice_group' => ''],
]);
$check(
    subjectChoiceGroup($paired[0]['choice_group']) === 'কৃষি-গার্হস্থ্য'
    && subjectChoiceGroup($paired[1]['choice_group']) === 'কৃষি-গার্হস্থ্য',
    'runtime pairing still groups agriculture and home science'
);

$page = (string) file_get_contents(__DIR__ . '/../../dist/pages/subject-choices.php');
$check(str_contains($page, 'syncRuntimeSubjectRosterGroups'), 'determination persists runtime roster groups');
$check(str_contains($page, 'sscClassDeterminationCompletenessReport'), 'determination shows section completeness report');
$check(str_contains($page, 'শাখাভিত্তিক নির্ধারণ সম্পূর্ণতা'), 'completeness report has Bangla heading');
$subjectsPage = (string) file_get_contents(__DIR__ . '/../../dist/pages/subjects.php');
$check(str_contains($subjectsPage, 'syncRuntimeSubjectRosterGroups'), 'Subjects persists pairing after create');

$roster = (string) file_get_contents(__DIR__ . '/../../shared/subject-roster.php');
$check(str_contains($roster, 'function syncRuntimeSubjectRosterGroups'), 'sync helper is defined');
$templates = (string) file_get_contents(__DIR__ . '/../../shared/ssc-subject-templates.php');
$check(str_contains($templates, 'function sscClassDeterminationCompletenessReport'), 'class completeness report helper is defined');

if ($failures > 0) {
    fwrite(STDERR, $failures . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
