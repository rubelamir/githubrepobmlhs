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

$check(str_contains($content, 'marksheet-pdf-header'), 'web marksheet reuses PDF header markup');
$check(str_contains($content, 'marksheet-pdf-meta'), 'web marksheet reuses PDF identity markup');
$check(str_contains($content, 'marksheet-pdf-summary'), 'web marksheet reuses PDF summary markup');
$check(str_contains($content, 'marksheet-pdf-grade-scale'), 'web marksheet reuses PDF grade-scale markup');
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
    str_contains($css, 'Same markup + styling as PDF download.')
    && str_contains($css, 'display: table-cell !important')
    && str_contains($css, 'background: #e4efe9 !important'),
    'print CSS forces the same PDF table layout'
);
$check(
    str_contains($css, '@media screen and (max-width: 767px)')
    && str_contains($css, '.school-marksheet .marksheet-pdf-meta-row.is-placement td'),
    'mobile stacking is screen-only so print keeps PDF columns'
);
$check(
    str_contains($css, 'Do not lock the whole sheet with break-inside:avoid')
    && str_contains($css, 'page-break-inside: auto'),
    'print CSS does not blank tall marksheets with break-inside avoid'
);

$site = (string) file_get_contents($root . '/bmlhs/includes/site.php');
$check(str_contains($site, 'function enrichStudentForMarksheet'), 'selected students are enriched for marksheet identity');

$result = (string) file_get_contents($root . '/bmlhs/result.php');
$pdf = (string) file_get_contents($root . '/bmlhs/marksheet-pdf.php');
$printBridge = (string) file_get_contents($root . '/bmlhs/marksheet-print.php');
$check(str_contains($result, 'enrichStudentForMarksheet'), 'result page enriches selected student');
$check(str_contains($result, 'marksheet-print.php'), 'result print button opens the PDF print bridge');
$check(!str_contains($result, 'onclick="window.print()"'), 'result print no longer uses page window.print');
$check(str_contains($pdf, 'enrichStudentForMarksheet'), 'PDF marksheet enriches selected student');
$check(str_contains($pdf, 'SetAutoPageBreak(false'), 'PDF marksheet stays on one page');
$check(
    str_contains($pdf, "Destination::INLINE")
    && str_contains($pdf, "(\$_GET['inline'] ?? '') === '1'"),
    'PDF endpoint can serve inline for print'
);
$check(str_contains($printBridge, 'createObjectURL'), 'print bridge prints the PDF blob');
$check(str_contains($printBridge, 'marksheet-pdf.php'), 'print bridge loads marksheet-pdf');

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
