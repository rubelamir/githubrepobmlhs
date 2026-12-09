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
    str_contains($source, '.results-print-brand { display: flex;')
    && !str_contains($source, '.results-print-brand { display: none !important; }'),
    'print CSS keeps the school pad brand visible'
);
$check(
    str_contains($source, '.results-status-card')
    && str_contains($source, 'results-status-card no-print')
    && str_contains($source, '.app-content-header'),
    'print CSS hides status/header copy above the school pad'
);
$check(
    str_contains($source, 'results-print-logo')
    && str_contains($source, 'results-print-school'),
    'school pad logo and school lines remain in the print heading'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . " check(s) failed\n");
    exit(1);
}
echo "ok\n";
