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

$check(sscDetectStudyGroup('বিজ্ঞান') === 'science', 'science section maps to science group');
$check(sscDetectStudyGroup('মানবিক') === 'humanities', 'humanities section maps to humanities group');
$check(sscDetectStudyGroup('বাণিজ্য') === 'business', 'commerce alias maps to business group');
$check(sscDetectStudyGroup('ব্যবসায় শিক্ষা') === 'business', 'business studies maps to business group');
$check(sscDetectStudyGroup('শাপলা') === '', 'ordinary section names are not study groups');

$check(sscIsSecondaryClass(['class_name' => 'Nine', 'class_name_ban' => 'নবম']), 'Nine is a secondary class');
$check(sscIsSecondaryClass(['class_name' => 'Ten', 'class_name_ban' => 'দশম']), 'Ten is a secondary class');
$check(!sscIsSecondaryClass(['class_name' => 'Eight', 'class_name_ban' => 'অষ্টম']), 'Eight is not secondary for SSC templates');
$check(sscIsJuniorClass(['class_name' => 'Six', 'class_name_ban' => 'ষষ্ঠ']), 'Six is a junior class');
$check(sscIsJuniorClass(['class_name' => 'Eight', 'class_name_ban' => 'অষ্টম']), 'Eight is a junior class');
$check(!sscIsJuniorClass(['class_name' => 'Nine', 'class_name_ban' => 'নবম']), 'Nine is not a junior class');
$check(
    sscTemplateKeyForClass(['class_name' => 'Seven', 'class_name_ban' => 'সপ্তম']) === 'junior',
    'junior classes resolve to the junior template key'
);
$check(
    sscTemplateKeyForClass(['class_name' => 'Nine', 'class_name_ban' => 'নবম'], 'বিজ্ঞান') === 'science',
    'secondary science sections resolve to the science template key'
);

$science = sscSubjectTemplate('science');
$keys = array_map(static fn (array $paper): string => $paper['key'], $science);
$check(in_array('physics', $keys, true) && in_array('biology', $keys, true), 'science template includes physics and biology');
$check(in_array('agriculture', $keys, true) && in_array('home_science', $keys, true), 'science template includes agriculture and home science');
$junior = sscSubjectTemplate('junior');
$juniorKeys = array_map(static fn (array $paper): string => $paper['key'], $junior);
$check(
    in_array('general_science', $juniorKeys, true)
    && in_array('agriculture', $juniorKeys, true)
    && !in_array('physics', $juniorKeys, true),
    'junior template has general science and electives without SSC science papers'
);
$juniorStatus = sscCurriculumStatus([], 'junior');
$check($juniorStatus['label_bn'] === '৬ষ্ঠ–৮ম', 'junior curriculum label is Bangla 6-8');

$status = sscCurriculumStatus([
    ['subject_name_ban' => 'বাংলা', 'subject_name' => 'Bangla'],
    ['subject_name_ban' => 'পদার্থবিজ্ঞান', 'subject_name' => 'Physics'],
], 'science');
$check(count($status['present']) === 2, 'curriculum status counts present papers');
$check(count($status['missing']) > 5, 'curriculum status lists missing papers');
$check(in_array('জীববিজ্ঞান-উচ্চতর গণিত', $status['elective_incomplete'], true), 'science electives stay incomplete until both papers exist');

$ready = sscCurriculumStatus([
    ['subject_name_ban' => 'জীববিজ্ঞান', 'subject_name' => 'Biology'],
    ['subject_name_ban' => 'উচ্চতর গণিত', 'subject_name' => 'Higher Mathematics'],
    ['subject_name_ban' => 'কৃষি শিক্ষা', 'subject_name' => 'Agriculture'],
    ['subject_name_ban' => 'গার্হস্থ্য বিজ্ঞান', 'subject_name' => 'Home Science'],
], 'science');
$check(in_array('জীববিজ্ঞান-উচ্চতর গণিত', $ready['elective_ready'], true), 'biology/higher math elective is ready when both exist');
$check(in_array('কৃষি-গার্হস্থ্য', $ready['elective_ready'], true), 'agriculture/home science elective is ready when both exist');

$page = (string) file_get_contents(__DIR__ . '/../../dist/pages/subject-choices.php');
$check(str_contains($page, 'বিষয় নির্ধারণ') && str_contains($page, 'apply_template'), 'subject determination page exposes template apply');
$check(str_contains($page, 'require_complete'), 'subject determination can require complete choices');
$check(str_contains($page, 'জুনিয়র টেমপ্লেট') && str_contains($page, 'sscIsJuniorClass'), 'subject determination supports junior templates');
$subjectsPage = (string) file_get_contents(__DIR__ . '/../../dist/pages/subjects.php');
$check(
    str_contains($subjectsPage, 'stops inheritance')
    && str_contains($subjectsPage, 'পছন্দের দল'),
    'subjects page warns about inheritance cliff and elective pairs'
);

if ($failures > 0) {
    fwrite(STDERR, $failures . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
