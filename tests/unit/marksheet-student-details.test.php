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
$check(
    str_contains((string) file_get_contents($root . '/bmlhs/css/school-theme.css'), '.school-marksheet-meta .ms-value .marksheet-en-name'),
    'print CSS keeps English name on its own line'
);
$check(
    str_contains((string) file_get_contents($root . '/bmlhs/marksheet-content.php'), 'ms-field')
    && str_contains((string) file_get_contents($root . '/bmlhs/css/school-theme.css'), '.school-marksheet::before'),
    'marksheet uses professional field cells and certificate frame'
);

$content = (string) file_get_contents($root . '/bmlhs/marksheet-content.php');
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
$css = (string) file_get_contents($root . '/bmlhs/css/school-theme.css');
$check(
    str_contains($css, '.school-marksheet-id-row.is-placement')
    && (str_contains($css, 'padding: 0.65mm 0.8mm') || str_contains($css, 'padding: 0.7mm 0.9mm')),
    'print layout stays compact enough for twelve subject rows'
);
$check(
    str_contains($css, '/* Mirror PDF marksheet styling for browser print. */')
    && str_contains($css, 'background: #e4efe9 !important'),
    'browser print styles mirror the PDF marksheet look'
);

$site = (string) file_get_contents($root . '/bmlhs/includes/site.php');
$check(str_contains($site, 'function enrichStudentForMarksheet'), 'selected students are enriched for marksheet identity');

$result = (string) file_get_contents($root . '/bmlhs/result.php');
$pdf = (string) file_get_contents($root . '/bmlhs/marksheet-pdf.php');
$check(str_contains($result, 'enrichStudentForMarksheet'), 'result page enriches selected student');
$check(str_contains($pdf, 'enrichStudentForMarksheet'), 'PDF marksheet enriches selected student');
$check(str_contains($pdf, 'SetAutoPageBreak(false'), 'PDF marksheet stays on one page');

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
