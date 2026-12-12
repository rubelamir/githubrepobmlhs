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
    && str_contains($results, 'class="mark-photo"')
    && str_contains($results, 'studentPhotoUrl')
    && str_contains($results, 'bnDigits($rollLabel)'),
    'mark entry rows expose clear roll/name identity markup'
);
$check(
    str_contains($results, '.results-mark-sheet .mark-photo { display: none; }')
    && str_contains($results, '.results-mark-sheet .mark-photo {
    display: block;')
    && str_contains($results, 'width: 2.5rem')
    && str_contains($results, 'height: 3.15rem')
    && str_contains($results, '.results-mark-sheet .mark-photo { display: none !important; }'),
    'student photos stay hidden on desktop/print and show small on mobile cards'
);
$check(
    str_contains($results, 'padding: .7rem .5rem .7rem .15rem')
    && str_contains($results, 'padding: 0 !important')
    && str_contains($results, 'gap: .45rem')
    && str_contains($results, 'Tighter left inset so the roll sits closer'),
    'mobile card header uses a tighter gap before the roll so names have more room'
);
$check(
    str_contains($results, '@media screen and (max-width: 767px)')
    && str_contains($results, 'hover: none')
    && str_contains($results, 'pointer: coarse')
    && str_contains($results, 'tr[data-mark-row]')
    && str_contains($results, 'mark-identity-name { display: block;')
    && str_contains($results, '.mark-name { display: none !important; }')
    && str_contains($results, 'linear-gradient(135deg, #12352c 0%, #1a4d3e 100%)')
    && str_contains($results, 'border-radius: 1rem 1rem 0 0')
    && str_contains($results, 'Match the card\'s top corners'),
    'mobile CSS turns rows into cards with rounded green headers'
);
$check(
    str_contains($results, 'width: 100% !important')
    && str_contains($results, 'min-width: 0 !important')
    && str_contains($results, 'overflow-x: hidden')
    && str_contains($results, 'max-width: 100%')
    && str_contains($results, 'box-sizing: border-box')
    && str_contains($results, 'Do not clip the sheet itself')
    && str_contains($results, 'overflow: visible'),
    'mobile mark cards stay within the viewport without breaking sticky Save'
);
$check(
    str_contains($results, 'tr[data-mark-row][hidden]')
    && str_contains($results, 'display: none !important')
    && str_contains($results, 'tr.sf-no-match'),
    'mobile mark cards honor search hidden state and style empty results'
);
$check(
    str_contains($results, 'card-footer.results-save')
    && str_contains($results, 'position: sticky')
    && str_contains($results, 'min-height: 48px')
    && str_contains($results, 'card-header .results-save')
    && str_contains($results, '#resultsMarkForm.results-mark-sheet .card-body')
    && str_contains($results, 'padding-bottom: calc(5.75rem')
    && str_contains($results, 'z-index: 1080'),
    'mobile mark entry keeps sticky Save, hides header Save, pads editable last cards'
);
$check(
    str_contains($results, 'results-csv-panel')
    && str_contains($results, 'CSV import/export is desktop-only')
    && str_contains($results, '.results-csv-panel { display: none !important; }'),
    'mobile mark entry hides the CSV Import / Export panel'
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
$check(
    str_contains($results, 'overflow: visible')
    && str_contains($results, 'td.mark-total')
    && str_contains($results, 'grid-column: 1')
    && str_contains($results, 'grid-column: 2')
    && str_contains($results, 'grid-column: 1 / -1')
    && str_contains($results, 'validation errors are not clipped'),
    'mobile cards keep Total|Grade paired and do not clip mark errors'
);
$check(
    str_contains($results, '.results-mark-sheet .sf-table-search')
    && str_contains($results, 'max-width: none')
    && str_contains($results, 'flex: 1 1 calc(50%')
    && str_contains($results, '#resultsMarkSummary:not([hidden])'),
    'mobile mark sheet search and header actions use full-width touch targets'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
