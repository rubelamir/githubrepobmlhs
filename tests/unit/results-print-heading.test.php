<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$source = (string) file_get_contents($root . '/dist/pages/results.php');
$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($source, '.results-print-brand { display: none !important; }'),
    'print CSS hides the school pad brand block'
);
$check(
    str_contains($source, 'results-print-title')
    && str_contains($source, '.results-print-heading { display: block !important;'),
    'print still shows the marksheet title block'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . " check(s) failed\n");
    exit(1);
}
echo "ok\n";
