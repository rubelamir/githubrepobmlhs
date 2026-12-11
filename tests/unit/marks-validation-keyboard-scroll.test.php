<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$js = (string) file_get_contents($root . '/dist/js/marks-validation.js');
$results = (string) file_get_contents($root . '/dist/pages/results.php');

$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($js, 'function revealMarkIfNeeded')
    && str_contains($js, 'function scheduleMarkVisible')
    && str_contains($js, 'Scroll the minimum needed')
    && str_contains($js, "form.querySelector('.card-footer.results-save')")
    && str_contains($js, 'function stickyTopChromeHeight'),
    'mark entry uses calm minimum scroll above sticky Save / keyboard'
);

$check(
    str_contains($js, 'Instant scroll — smooth + repeated corrections caused up/down jank')
    && str_contains($js, 'Resize only — visualViewport "scroll" re-fired our correction and caused bounce')
    && str_contains($js, 'var onViewportResize = function')
    && !str_contains($js, "visualViewport.addEventListener('scroll', onViewportResize")
    && !str_contains($js, 'syncKeyboardPadding')
    && !str_contains($js, 'ensureMarkVisible(input, form, 280)')
    && !str_contains($js, 'behavior: \'smooth\''),
    'mark field visibility ignores visualViewport scroll; Save pinning may still listen'
);

$check(
    str_contains($js, 'scheduleMarkVisible(input, form)')
    && str_contains($js, 'scheduleMarkVisible(active, form)')
    && str_contains($js, "visualViewport.addEventListener('resize'"),
    'focus and viewport resize schedule a single visibility correction'
);

$check(
    str_contains($results, 'scroll-margin-bottom: 6.5rem')
    && !str_contains($results, '--mark-keyboard-pad'),
    'mark inputs keep scroll-margin without dynamic keyboard padding jumps'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
