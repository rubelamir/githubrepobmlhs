<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$result = (string) file_get_contents($root . '/bmlhs/result.php');

$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(!str_contains($result, 'সকল শাখা'), 'result page no longer offers সকল শাখা');
$check(
    str_contains($result, 'id="sections" name="sections" required')
    && str_contains($result, '<option value="">নির্বাচন করুন</option>'),
    'section select requires an explicit choice'
);
$check(
    str_contains($result, '$sectionId > 0')
    && str_contains($result, 'পরীক্ষা, শ্রেণী ও শাখা নির্বাচন করে ফলাফল দেখুন।'),
    'results load only after exam, class, and section are chosen'
);
$check(
    substr_count($result, "নির্বাচন করুন</option>") >= 3
    && !str_contains($result, "value=\"0\">নির্বাচন করুন"),
    'ajax section reload keeps নির্বাচন করুন placeholder without all-sections'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
