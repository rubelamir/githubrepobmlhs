<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/bmlhs/includes/site.php';

$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

[$sqlWithMobile, $paramsWithMobile] = publicStudentSearchMatchSql('12', true);
[$sqlNoMobile, $paramsNoMobile] = publicStudentSearchMatchSql('12', false);
$source = (string) file_get_contents($root . '/bmlhs/includes/site.php');
$home = (string) file_get_contents($root . '/bmlhs/index.php');
$results = (string) file_get_contents($root . '/bmlhs/student_search.php');

$check(!str_contains($sqlWithMobile, 'cls_roll'), 'mobile-enabled match SQL ignores cls_roll');
$check(!str_contains($sqlNoMobile, 'cls_roll'), 'name-only match SQL ignores cls_roll');
$check(!isset($paramsWithMobile['d2']) && !isset($paramsNoMobile['d2']), 'digit roll param d2 is not used');
$check(isset($paramsWithMobile['d1']), 'digit queries still match mobile when enabled');
$check(!isset($paramsNoMobile['d1']), 'digit-only queries without mobile have no digit clause');
$check(
    str_contains($source, 'not class roll')
    && !str_contains($source, 'CAST(s.cls_roll AS CHAR) LIKE :d2'),
    'site.php search helper no longer filters by class roll'
);
$check(
    str_contains($home, 'placeholder="নাম, পিতা/মাতা বা মোবাইল"')
    && str_contains($home, 'নাম, পিতা/মাতার নাম অথবা মোবাইল নাম্বার দিয়ে খুঁজুন')
    && !str_contains($home, 'রোল, পিতা')
    && !str_contains($home, 'রোল অথবা মোবাইল'),
    'home search copy no longer mentions roll'
);
$check(
    str_contains($results, 'placeholder="নাম, পিতা বা মাতার নাম"')
    && !str_contains($results, 'নাম, রোল, পিতা'),
    'student search results copy no longer mentions roll'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . " check(s) failed\n");
    exit(1);
}
echo "ok\n";
