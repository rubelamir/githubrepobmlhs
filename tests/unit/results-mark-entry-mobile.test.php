<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$results = (string) file_get_contents($root . '/dist/pages/results.php');

$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($results, 'class="mark-roll"')
    && str_contains($results, 'class="mark-name"')
    && str_contains($results, 'mark-roll-badge')
    && str_contains($results, 'mark-identity-name')
    && str_contains($results, 'bnDigits($rollLabel)'),
    'mark entry rows expose clear roll/name identity markup'
);
$check(
    str_contains($results, '@media screen and (max-width: 767px)')
    && str_contains($results, 'tr[data-mark-row]')
    && str_contains($results, 'mark-identity-name { display: block;')
    && str_contains($results, '.mark-name { display: none !important; }')
    && str_contains($results, 'linear-gradient(135deg, #12352c 0%, #1a4d3e 100%)'),
    'mobile CSS turns rows into cards with a shared roll/name header'
);
$check(
    str_contains($results, 'width: 100% !important')
    && str_contains($results, 'min-width: 0 !important')
    && str_contains($results, 'overflow-x: hidden')
    && str_contains($results, 'max-width: 100%')
    && str_contains($results, 'box-sizing: border-box'),
    'mobile mark cards stay within the viewport without right-side crop'
);
$check(
    str_contains($results, 'tr[data-mark-row][hidden]')
    && str_contains($results, 'display: none !important'),
    'mobile mark cards honor the table search hidden state'
);
$check(
    str_contains($results, 'id="resultsMarkSaveBar"')
    && str_contains($results, 'form="resultsMarkForm"')
    && str_contains($results, 'position: fixed')
    && str_contains($results, 'body > #resultsMarkSaveBar.results-save')
    && str_contains($results, 'Chrome mobile: fixed-inside-card still jumps')
    && str_contains($results, 'padding-bottom: calc(5.75rem')
    && str_contains($results, 'min-height: 48px'),
    'mobile mark entry exposes a body-pinnable fixed Save bar for Chrome'
);

$js = (string) file_get_contents($root . '/dist/js/marks-validation.js');
$check(
    str_contains($js, 'function pinMobileSaveBar')
    && str_contains($js, 'document.body.appendChild(bar)')
    && str_contains($js, 'visualViewport')
    && str_contains($js, 'Gap between layout viewport bottom and visible viewport bottom'),
    'mark validation pins Save bar to the visual viewport on compact screens'
);
$check(
    str_contains($results, 'data-label="MCQ"')
    && str_contains($results, 'data-label="মোট"')
    && str_contains($results, 'data-label="গ্রেড"'),
    'mark component cells carry mobile data labels'
);
$check(
    str_contains($results, 'class="mark-value"')
    && str_contains($results, '--bs-table-color: #0f241c')
    && str_contains($results, 'color: #0f241c !important')
    && str_contains($results, 'background-color: #fff !important')
    && str_contains($results, 'Dark Admin theme sets table cell color to white'),
    'mobile mark cards keep CQ/MCQ readable against dark-theme table colors'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
