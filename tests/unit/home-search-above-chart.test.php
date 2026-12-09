<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$source = (string) file_get_contents($root . '/bmlhs/index.php');
$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$searchPos = strpos($source, 'id="student-search"');
$chartPos = strpos($source, 'id="homeClassChartHeading"');

$check($searchPos !== false, 'home search section exists');
$check($chartPos !== false, 'class chart section exists');
$check(
    $searchPos !== false && $chartPos !== false && $searchPos < $chartPos,
    'home Search appears above the student chart'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . " check(s) failed\n");
    exit(1);
}
echo "ok\n";
