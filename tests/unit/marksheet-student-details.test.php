<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/bmlhs/includes/site.php';

$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$address = formatMarksheetStudentAddress([
    'house_name' => '১২৩',
    'village' => 'চরমনসা',
    'post_office' => 'ভবানীগঞ্জ',
    'upazilla_bn' => 'লক্ষ্মীপুর সদর',
    'district_bn' => 'লক্ষ্মীপুর',
]);
$check(
    $address === '১২৩ বাড়ি, গ্রাম- চরমনসা, ডাকঘর- ভবানীগঞ্জ, উপজেলা- লক্ষ্মীপুর সদর, জেলা- লক্ষ্মীপুর',
    'marksheet address uses house/village/post/upazila/district labels'
);

$check(formatMarksheetStudentAddress([]) === '', 'empty address stays blank');
$check(formatMarksheetBirthDateBn('2012-03-05') === '০৫-০৩-২০১২', 'birth date uses Bangla digits');
$check(formatMarksheetBirthDateBn('0000-00-00') === '', 'invalid birth date is blank');
$check(
    marksheetBilingualHtml('রহিম', 'Rahim') === 'রহিম<br><span class="marksheet-en-name">Rahim</span>',
    'bilingual name puts English under Bangla for print/PDF'
);
$check(marksheetBilingualHtml('', '') === '—', 'missing bilingual value shows dash');

$content = (string) file_get_contents($root . '/bmlhs/marksheet-content.php');
$css = (string) file_get_contents($root . '/bmlhs/css/school-theme.css');
$sheetCss = (string) file_get_contents($root . '/bmlhs/includes/marksheet-sheet-css.php');

$check(str_contains($content, 'marksheet-pdf-header'), 'web marksheet reuses PDF header markup');
$check(str_contains($content, 'marksheet-pdf-meta'), 'web marksheet reuses PDF identity markup');
$check(str_contains($content, 'marksheet-pdf-summary'), 'web marksheet reuses PDF summary markup');
$check(str_contains($content, 'marksheet-pdf-grade-scale'), 'web marksheet reuses PDF grade-scale markup');
$check(str_contains($content, 'marksheetBrowserPrintCss'), 'web marksheet injects shared browser print CSS');
$check(str_contains($content, 'marksheet-pdf-grade-pill'), 'web marksheet uses PDF grade pill markup');
$check(!str_contains($content, 'school-marksheet-head'), 'legacy print-only header markup is removed');
$check(!str_contains($content, 'ms-field'), 'legacy div field markup is removed');

$check(str_contains($content, 'is-placement'), 'marksheet keeps class/section/roll/birth on row 1');
$check(str_contains($content, 'is-names'), 'marksheet keeps student/parent names on row 2');
$check(str_contains($content, 'is-contact'), 'marksheet keeps address and mobile on row 3');
$placementPos = strpos($content, 'is-placement');
$namesPos = strpos($content, 'is-names');
$contactPos = strpos($content, 'is-contact');
$check(
    is_int($placementPos) && is_int($namesPos) && is_int($contactPos)
    && $placementPos < $namesPos && $namesPos < $contactPos,
    'marksheet identity rows stay in the requested order'
);
$check(str_contains($content, 'জন্ম তারিখ'), 'marksheet shows birth date');
$check(str_contains($content, 'মোবাইল'), 'marksheet shows mobile');
$check(str_contains($content, 'ঠিকানা'), 'marksheet shows address');
$check(str_contains($content, 'marksheetBilingualHtml'), 'marksheet renders Bangla/English names');
$check(str_contains($content, 'formatMarksheetStudentAddress'), 'marksheet builds address from student fields');

$check(
    str_contains($sheetCss, 'function marksheetSheetCss')
    && str_contains($sheetCss, 'function marksheetBrowserPrintCss')
    && str_contains($sheetCss, 'Hind Siliguri')
    && str_contains($sheetCss, 'overflow: visible !important'),
    'shared CSS keeps PDF and browser print design identical'
);
$check(
    !str_contains($sheetCss, 'body.school-site * {\n  visibility: hidden')
    && !str_contains($sheetCss, 'position: absolute;')
    && str_contains($sheetCss, 'position: static !important'),
    'browser print avoids blank-page visibility/absolute tricks'
);
$browserCss = marksheetBrowserPrintCss();
$check(
    str_contains($browserCss, '.school-shell')
    && str_contains($browserCss, 'overflow: visible !important')
    && !str_contains($browserCss, 'visibility: hidden'),
    'browser print keeps shell overflow visible so content paints'
);
$check(
    str_contains($css, '@media screen and (max-width: 767px)')
    && str_contains($css, '.school-marksheet .marksheet-pdf-meta-row.is-placement td'),
    'mobile stacking is screen-only so print keeps PDF columns'
);

$site = (string) file_get_contents($root . '/bmlhs/includes/site.php');
$check(str_contains($site, 'function enrichStudentForMarksheet'), 'selected students are enriched for marksheet identity');
$check(str_contains($site, 'marksheet-sheet-css.php'), 'site loads shared marksheet sheet CSS helpers');

$result = (string) file_get_contents($root . '/bmlhs/result.php');
$pdf = (string) file_get_contents($root . '/bmlhs/marksheet-pdf.php');
$check(str_contains($result, 'enrichStudentForMarksheet'), 'result page enriches selected student');
$check(str_contains($result, 'onclick="window.print()"'), 'result print uses browser window.print');
$check(!str_contains($result, 'marksheet-print.php'), 'result print no longer routes through PDF bridge');
$check(str_contains($pdf, 'enrichStudentForMarksheet'), 'PDF marksheet enriches selected student');
$check(str_contains($pdf, 'SetAutoPageBreak(false'), 'PDF marksheet stays on one page');
$check(str_contains($pdf, 'marksheetSheetCss()'), 'PDF uses shared marksheet sheet CSS');
$check(!is_file($root . '/bmlhs/marksheet-print.php'), 'PDF print bridge page is removed');

$sharedCss = marksheetSheetCss();
$check(str_contains($sharedCss, '.marksheet-pdf-meta-row.is-placement td'), 'shared PDF CSS includes identity row widths');
$check(str_contains($browserCss, 'marksheet-pdf-meta-row.is-placement td'), 'browser print CSS includes identity row widths');
$check(str_contains($browserCss, 'fonts/hind-siliguri-700.woff2'), 'browser print loads Hind Siliguri like PDF');

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
