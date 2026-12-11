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
    str_contains($js, 'function ensureMarkVisible')
    && str_contains($js, 'function syncKeyboardPadding')
    && str_contains($js, 'visualViewport')
    && str_contains($js, 'stickySaveHeight')
    && str_contains($js, 'Keep the focused mark field above the soft keyboard'),
    'mark entry scrolls focused inputs above keyboard and sticky Save'
);

$check(
    str_contains($js, "form.querySelector('.card-footer.results-save')")
    && str_contains($js, 'Prefer the sticky footer')
    && str_contains($js, 'function stickyTopChromeHeight')
    && str_contains($js, 'ensureMarkVisible(input, form, 280)'),
    'keyboard scroll measures sticky footer (not header Save) and retries after keyboard settles'
);

$check(
    str_contains($js, 'ensureMarkVisible(inputs[index + 1], form)')
    && str_contains($js, 'ensureMarkVisible(input, form, 80)')
    && str_contains($js, "visualViewport.addEventListener('resize'"),
    'Tab/Enter focus and viewport resize re-check mark visibility'
);

$check(
    str_contains($results, 'scroll-margin-bottom: 6.5rem')
    && str_contains($results, '--mark-keyboard-pad')
    && str_contains($results, 'padding-bottom: var(--mark-keyboard-pad, 0px)'),
    'mark form reserves scroll margin and keyboard padding for focused fields'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
