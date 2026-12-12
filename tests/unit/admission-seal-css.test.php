<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$css = (string) file_get_contents($root . '/bmlhs/css/school-theme.css');
$min = (string) file_get_contents($root . '/bmlhs/css/school-theme.min.css');
$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($css, "@media (max-width: 575px) {\n  .school-ssr-grid {\n    grid-template-columns: 1fr;\n  }\n}"),
    'mobile search grid query is closed before the later theme rules'
);
$check(
    str_contains($css, '.adm-a4-head-sign-img { display: block; height: 9.6mm; width: auto; max-width: 27.2mm; margin: 0 auto -14.5mm;'),
    'head signature keeps the previous size and line overlap'
);
$check(
    str_contains($css, '.adm-a4-head-seal-img { display: block; max-width: 38.4mm; max-height: 19.2mm; margin: 0.5mm auto 0;'),
    'head seal keeps the previous size under the signature line'
);
$check(
    str_contains($min, '@media (max-width:575px){.school-ssr-grid{grid-template-columns:1fr}}')
    && !str_contains($min, '@media (max-width:575px){.school-ssr-grid{grid-template-columns:1fr}html'),
    'minified stylesheet closes the mobile search grid query'
);
$check(
    str_contains($min, '.adm-a4-head-sign-img{display:block;height:9.6mm;width:auto;max-width:27.2mm;margin:0 auto -14.5mm;'),
    'minified stylesheet keeps the head signature size'
);
$check(
    str_contains($min, '.adm-a4-head-seal-img{display:block;max-width:38.4mm;max-height:19.2mm;margin:.5mm auto 0;'),
    'minified stylesheet keeps the head seal size'
);
$check(
    str_contains($min, '.adm-a4-serial{position:absolute;')
    && str_contains($min, '.adm-a4-sheet{font-size:12px}')
    && str_contains($min, '.school-dl-modal{position:fixed;')
    && str_contains($min, '.school-search-photo{display:block;width:44px;height:54px;'),
    'serial, admission type, download modal, and search photo rules stay in the stylesheet'
);
$serialAt = strpos($min, '.adm-a4-serial{');
$mobileClose = strpos($min, '@media (max-width:575px){.school-ssr-grid{grid-template-columns:1fr}}');
$check(
    $serialAt !== false && $mobileClose !== false && $serialAt > $mobileClose,
    'serial badge rule comes after the closed mobile search grid query'
);
$check(
    str_contains($css, "@media screen and (max-width: 767px) {\n  .adm-a4-sheet { padding: 12px; box-shadow: none; }\n  .adm-a4-head,\n  .adm-a4-grid,\n  .adm-a4-signs { grid-template-columns: 1fr; }\n  .adm-a4-logo { justify-self: center; }\n  .adm-a4-brand {\n    width: 100%;\n    text-align: center;\n  }\n  .adm-a4-photo,\n  .adm-a4-id { justify-self: center; }\n  .adm-a4-id { justify-content: center; }"),
    'admission pad header is centered on mobile screens'
);
$check(
    str_contains($min, '.adm-a4-logo{justify-self:center}')
    && str_contains($min, '.adm-a4-brand{width:100%;text-align:center}')
    && str_contains($min, '.adm-a4-id{justify-content:center}'),
    'minified stylesheet centers the admission pad header on mobile'
);
$check(
    str_contains($css, "grid-template-columns: 16mm minmax(0, 1fr) auto;")
    && str_contains($css, '.adm-a4-id {')
    && str_contains($css, 'justify-self: end;'),
    'desktop admission pad header stays logo, name, then QR and photo'
);

if ($failed > 0) {
    exit(1);
}
echo "admission-seal-css ok\n";
