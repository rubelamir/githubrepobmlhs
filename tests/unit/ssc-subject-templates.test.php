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
$scienceByKey = [];
foreach ($science as $paper) {
    $scienceByKey[$paper['key']] = $paper;
}
$check(
    (int) ($scienceByKey['ict']['has_mcq'] ?? 0) === 1
    && (int) ($scienceByKey['ict']['has_cq'] ?? 1) === 0
    && (int) ($scienceByKey['ict']['has_practical'] ?? 1) === 0,
    'common ICT paper is MCQ-only'
);
$check((int) ($scienceByKey['agriculture']['has_practical'] ?? 0) === 1, 'agriculture paper includes practical');
$check(
    ($scienceByKey['biology']['role'] ?? '') === 'compulsory'
    && (int) ($scienceByKey['biology']['is_optional'] ?? 1) === 0
    && subjectChoiceGroup($scienceByKey['biology']['elective_group'] ?? '') === '',
    'biology is a class-wide science paper, not an exclusive elective'
);
$check(
    ($scienceByKey['higher_math']['role'] ?? '') === 'optional_fourth'
    && (int) ($scienceByKey['higher_math']['is_optional'] ?? 0) === 1
    && subjectChoiceGroup($scienceByKey['higher_math']['elective_group'] ?? '') === '',
    'higher math is the default fourth paper without a pick-one group'
);
$junior = sscSubjectTemplate('junior');
$juniorKeys = array_map(static fn (array $paper): string => $paper['key'], $junior);
$juniorByKey = [];
foreach ($junior as $paper) {
    $juniorByKey[$paper['key']] = $paper;
}
$check(
    in_array('general_science', $juniorKeys, true)
    && in_array('agriculture', $juniorKeys, true)
    && !in_array('physics', $juniorKeys, true),
    'junior template has general science and electives without SSC science papers'
);
$check(
    (int) ($juniorByKey['ict']['has_mcq'] ?? 0) === 1
    && (int) ($juniorByKey['ict']['has_cq'] ?? 1) === 0
    && (int) ($juniorByKey['ict']['has_practical'] ?? 1) === 0,
    'junior ICT template is MCQ-only'
);
$scienceIct = null;
foreach (sscSubjectTemplate('science') as $paper) {
    if (($paper['key'] ?? '') === 'ict') {
        $scienceIct = $paper;
        break;
    }
}
$check(
    is_array($scienceIct)
    && (int) ($scienceIct['has_mcq'] ?? 0) === 1
    && (int) ($scienceIct['has_cq'] ?? 1) === 0
    && (int) ($scienceIct['has_practical'] ?? 1) === 0,
    'SSC science ICT template is also MCQ-only'
);
$check(
    ictMcqOnlyFullMarks() === 25 && ictMcqOnlyPassMarks() === 8,
    'ICT MCQ-only uses full 25 / pass 8'
);
$check(
    subjectIsInformationTechnologyPaper(['subject_name_ban' => 'তথ্যপ্রযুক্তি', 'subject_name' => 'ICT']),
    'তথ্যপ্রযুক্তি is detected as ICT'
);
$normalizedIct = normalizeInformationTechnologySubject([
    'subject_name_ban' => 'তথ্যপ্রযুক্তি',
    'subject_name' => 'ICT',
    'has_mcq' => 1,
    'has_cq' => 1,
    'has_practical' => 1,
    'full_marks' => 100,
    'pass_marks' => 33,
]);
$check(
    (int) $normalizedIct['has_cq'] === 0
    && (int) $normalizedIct['has_practical'] === 0
    && (int) $normalizedIct['full_marks'] === 25
    && (int) $normalizedIct['pass_marks'] === 8,
    'normalizeInformationTechnologySubject forces MCQ-only 25/8'
);
$check(
    informationTechnologySubjectNeedsPersist([
        'subject_name_ban' => 'তথ্যপ্রযুক্তি',
        'has_mcq' => 1,
        'has_cq' => 1,
        'has_practical' => 0,
        'full_marks' => 25,
        'pass_marks' => 8,
    ]),
    'ICT with CQ still flagged for persist heal'
);
$juniorStatus = sscCurriculumStatus([], 'junior');
$check($juniorStatus['label_bn'] === '৬ষ্ঠ–৮ম', 'junior curriculum label is Bangla 6-8');

$status = sscCurriculumStatus([
    ['subject_name_ban' => 'বাংলা', 'subject_name' => 'Bangla'],
    ['subject_name_ban' => 'পদার্থবিজ্ঞান', 'subject_name' => 'Physics'],
], 'science');
$check(count($status['present']) === 2, 'curriculum status counts present papers');
$check(count($status['missing']) > 5, 'curriculum status lists missing papers');
$check(in_array('কৃষি-গার্হস্থ্য', $status['elective_incomplete'], true), 'agriculture/home science stays incomplete until both papers exist');
$check(
    !in_array('জীববিজ্ঞান-উচ্চতর গণিত', $status['elective_incomplete'], true),
    'science no longer treats biology/higher math as an exclusive elective bucket'
);

$ready = sscCurriculumStatus([
    ['subject_name_ban' => 'জীববিজ্ঞান', 'subject_name' => 'Biology'],
    ['subject_name_ban' => 'উচ্চতর গণিত', 'subject_name' => 'Higher Mathematics'],
    ['subject_name_ban' => 'কৃষি শিক্ষা', 'subject_name' => 'Agriculture'],
    ['subject_name_ban' => 'গার্হস্থ্য বিজ্ঞান', 'subject_name' => 'Home Science'],
], 'science');
$check(
    !in_array('জীববিজ্ঞান-উচ্চতর গণিত', $ready['elective_ready'], true),
    'biology/higher math are not listed as an exclusive elective ready group'
);
$check(in_array('কৃষি-গার্হস্থ্য', $ready['elective_ready'], true), 'agriculture/home science elective is ready when both exist');

$completeness = sscElectiveCompleteness(
    [['id' => 1], ['id' => 2]],
    [
        'কৃষি-গার্হস্থ্য' => [
            ['id' => 10],
            ['id' => 11],
        ],
    ],
    [
        1 => ['কৃষি-গার্হস্থ্য' => 10],
        2 => [],
    ]
);
$check($completeness['pending'] === 1 && $completeness['complete'] === 1 && $completeness['percent'] === 50, 'completeness counts filled elective slots');
$scienceSubjects = [
    ['id' => 3, 'subject_name_ban' => 'জীববিজ্ঞান', 'subject_name' => 'Biology', 'choice_group' => '', 'is_optional' => 0],
    ['id' => 4, 'subject_name_ban' => 'উচ্চতর গণিত', 'subject_name' => 'Higher Math', 'choice_group' => '', 'is_optional' => 1],
    ['id' => 10, 'subject_name_ban' => 'কৃষি শিক্ষা', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1],
    ['id' => 11, 'subject_name_ban' => 'গার্হস্থ্য বিজ্ঞান', 'choice_group' => 'কৃষি-গার্হস্থ্য', 'is_optional' => 1],
];
$scienceGroups = sscRequiredChoiceGroups(
    [
        'কৃষি-গার্হস্থ্য' => [$scienceSubjects[2], $scienceSubjects[3]],
        fourthSubjectChoiceGroupName() => [$scienceSubjects[0], $scienceSubjects[1]],
    ],
    $scienceSubjects
);
$check(
    !isset($scienceGroups['কৃষি-গার্হস্থ্য']),
    'science completeness does not require agriculture or home science'
);
$check(
    str_contains(sscNationwideRulesGuide('science'), 'জীববিজ্ঞান অথবা উচ্চতর গণিত আবশ্যিক')
    && str_contains(sscNationwideRulesGuide('science'), 'কম্পিউটার শিক্ষা')
    && str_contains(sscNationwideRulesGuide('science'), 'চারু ও কারুকলা'),
    'science guide lists the class 9/10 additional subjects'
);
$scienceKeys = array_map(static fn (array $paper): string => $paper['key'], sscSubjectTemplate('science'));
$humanitiesKeys = array_map(static fn (array $paper): string => $paper['key'], sscSubjectTemplate('humanities'));
$businessKeys = array_map(static fn (array $paper): string => $paper['key'], sscSubjectTemplate('business'));
$check(
    in_array('computer', $scienceKeys, true)
    && in_array('arts_crafts', $scienceKeys, true)
    && in_array('music', $scienceKeys, true)
    && in_array('physical_education', $scienceKeys, true),
    'science template includes the PDF additional papers and physical education'
);
$check(
    in_array('computer', $humanitiesKeys, true) && in_array('music', $humanitiesKeys, true),
    'humanities template includes computer studies and music'
);
$check(
    in_array('geography', $businessKeys, true) && in_array('bgs', $businessKeys, true),
    'business template offers geography and Bangladesh studies as additional papers'
);
$check(
    subjectIsComputerStudiesPaper(['subject_name_ban' => 'কম্পিউটার শিক্ষা', 'subject_name' => 'Computer Studies'])
    && !subjectIsComputerStudiesPaper(['subject_name_ban' => 'তথ্যপ্রযুক্তি', 'subject_name' => 'ICT']),
    'computer studies stays separate from compulsory ICT'
);
$check(str_contains(sscNationwideRulesGuide('junior'), '৬ষ্ঠ–৮ম'), 'junior nationwide guide names classes 6-8');

$page = (string) file_get_contents(__DIR__ . '/../../dist/pages/subject-choices.php');
$check(str_contains($page, 'বিষয় নির্ধারণ') && str_contains($page, 'apply_template'), 'subject determination page exposes template apply');
$check(str_contains($page, 'require_complete'), 'subject determination can require complete choices');
$check(str_contains($page, 'জুনিয়র টেমপ্লেট') && str_contains($page, 'sscIsJuniorClass'), 'subject determination supports junior templates');
$check(str_contains($page, 'sscNationwideRulesGuide') && str_contains($page, 'sscElectiveCompleteness'), 'determination page shows nationwide rules and completeness');
$subjectsPage = (string) file_get_contents(__DIR__ . '/../../dist/pages/subjects.php');
$check(
    str_contains($subjectsPage, 'stops inheritance')
    && str_contains($subjectsPage, 'পছন্দের দল')
    && str_contains($subjectsPage, 'উচ্চতর গণিত বা কৃষি/গার্হস্থ্য')
    && str_contains($subjectsPage, 'জীববিজ্ঞান বা কৃষি/গার্হস্থ্য'),
    'subjects page warns about inheritance cliff, agri/home pairs, and science additional options'
);

if ($failures > 0) {
    fwrite(STDERR, $failures . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
