<?php
declare(strict_types=1);

require_once __DIR__ . '/../../shared/school.php';
require_once __DIR__ . '/../../shared/academics.php';

$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$students = [
    ['cls_roll' => '5', 'name_ban' => 'রহিম উদ্দিন', 'name_eng' => 'Rahim Uddin'],
    ['cls_roll' => '15', 'name_ban' => 'করিম', 'name_eng' => 'Karim'],
    ['cls_roll' => '০৫', 'name_ban' => 'সাকিব', 'name_eng' => 'Sakib'],
    ['cls_roll' => '7', 'name_ban' => 'ইমতিয়াজ', 'name_eng' => 'IMTIAZ MAHMUD'],
];

$match = static function (string $q) use ($students): array {
    return array_values(array_filter(
        $students,
        static fn (array $student): bool => classExamResultStudentMatchesSearch($student, $q)
    ));
};

$rolls = static function (array $rows): array {
    return array_map(
        static fn (array $row): string => (string) ((int) asciiDigits((string) $row['cls_roll'])),
        $rows
    );
};

$check($rolls($match('5')) === ['5', '5'], 'ASCII roll 5 matches exact rolls 5 and ০৫, not 15');
$check($rolls($match('৫')) === ['5', '5'], 'Bangla roll ৫ matches exact rolls 5 and ০৫, not 15');
$check($rolls($match('15')) === ['15'], 'roll 15 matches only 15');
$check(count($match('রহিম')) === 1 && $match('রহিম')[0]['name_eng'] === 'Rahim Uddin', 'Bangla name search works');
$check(count($match('rahim')) === 1 && $match('rahim')[0]['cls_roll'] === '5', 'English name search is case-insensitive');
$check(count($match('IMTIAZ')) === 1, 'English partial name search works');
$check($match('12') === [], 'unknown roll returns no rows');

$resultPage = (string) file_get_contents(__DIR__ . '/../../bmlhs/result.php');
$check(
    str_contains($resultPage, 'placeholder="যেমন: ৫ / 5 অথবা রহিম / Rahim"'),
    'result filter placeholder mentions Bangla and English examples'
);
$source = (string) file_get_contents(__DIR__ . '/../../shared/academics.php');
$check(
    str_contains($source, 'function classExamResultStudentMatchesSearch')
    && str_contains($source, 'classExamResultStudentMatchesSearch($student, $search)'),
    'result summaries use the shared roll/name match helper'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
