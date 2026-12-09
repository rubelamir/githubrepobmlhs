<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$theme = (string) file_get_contents($root . '/bmlhs/css/school-theme.css');
$adminA4 = (string) file_get_contents($root . '/dist/css/student-profile-a4.css');
$min = (string) file_get_contents($root . '/bmlhs/css/school-theme.min.css');
$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($theme, '.adm-a4-pdf-sheet {')
    && str_contains($theme, 'font-size: 12px !important;')
    && str_contains($theme, '.adm-a4-pdf-sheet .adm-a4-fields td'),
    'public theme defines larger PDF sheet fonts'
);
$check(
    str_contains($theme, '@media print')
    && str_contains($theme, '.adm-a4-fields th,')
    && str_contains($theme, 'font-size: 11px !important;'),
    'public theme forces larger print field fonts'
);
$check(
    str_contains($theme, '.school-profile-list dt,')
    && str_contains($theme, 'font-size: 9.5pt !important;'),
    'students_preview print profile list is slightly larger'
);
$check(
    str_contains($adminA4, '.adm-a4-pdf-sheet { font-size: 12px !important; }')
    && str_contains($adminA4, 'font-size: 11px !important;'),
    'admin A4 CSS bumps print and PDF fonts'
);
$check(
    str_contains($min, 'adm-a4-pdf-sheet{font-size:12px!important}')
    || str_contains($min, '.adm-a4-pdf-sheet{font-size:12px!important}'),
    'minified theme includes PDF font bump'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . " check(s) failed\n");
    exit(1);
}
echo "ok\n";
