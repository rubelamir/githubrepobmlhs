<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$results = (string) file_get_contents($root . '/dist/pages/results.php');
$js = (string) file_get_contents($root . '/dist/js/marks-validation.js');
$pdf = (string) file_get_contents($root . '/shared/results-pdf.php');
$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($results, '.mark-total.is-fail')
    && str_contains($results, '.mark-grade.is-fail')
    && str_contains($results, 'color: #b42318 !important')
    && str_contains($results, 'font-weight: 800 !important')
    && str_contains($results, 'td.mark-total.is-fail')
    && str_contains($results, 'td.mark-grade.is-fail'),
    'results CSS marks F total/grade red and bold on desktop and mobile cards'
);
$check(
    str_contains($results, "\$failClass = \$grade === 'F' ? ' is-fail' : ''")
    && str_contains($results, 'class="mark-total<?= $failClass ?>"')
    && str_contains($results, 'class="mark-grade<?= $failClass ?>"'),
    'results PHP adds is-fail on Total and Grade when grade is F'
);
$check(
    str_contains($js, "var isFail = gradeText === 'F'")
    && str_contains($js, "totalCell.classList.toggle('is-fail', isFail)")
    && str_contains($js, "gradeCell.classList.toggle('is-fail', isFail)")
    && str_contains($js, 'function setMarkCellText')
    && str_contains($js, "cell.querySelector('.mark-value')"),
    'live mark entry toggles is-fail and updates .mark-value without wiping it'
);
$check(
    str_contains($results, '.mark-total.is-fail .mark-value')
    && str_contains($results, '.mark-grade.is-fail .mark-value'),
    'F red applies to .mark-value spans inside total/grade cells'
);
$check(
    str_contains($pdf, '.results-table td.is-fail')
    && str_contains($pdf, "\$failClass = \$grade === 'F' ? ' is-fail' : ''"),
    'results PDF highlights F total and grade'
);

$marksheet = (string) file_get_contents($root . '/bmlhs/marksheet-content.php');
$theme = (string) file_get_contents($root . '/bmlhs/css/school-theme.css');
$sheetCss = (string) file_get_contents($root . '/bmlhs/includes/marksheet-sheet-css.php');
$check(
    str_contains($marksheet, 'marksheet-obtained')
    && str_contains($marksheet, 'marksheet-grade-cell')
    && str_contains($marksheet, "\$paperFail = (string) (\$paper['grade'] ?? '') === 'F'")
    && str_contains($theme, '.marksheet-obtained.is-fail')
    && str_contains($sheetCss, '.marksheet-obtained.is-fail'),
    'public marksheet highlights F obtained marks and grade in red bold'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . " check(s) failed\n");
    exit(1);
}
echo "ok\n";
