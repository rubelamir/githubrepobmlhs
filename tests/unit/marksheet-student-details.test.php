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
    $address === '১২৩, গ্রাম- চরমনসা, ডাকঘর- ভবানীগঞ্জ, উপজেলা- লক্ষ্মীপুর সদর, জেলা- লক্ষ্মীপুর',
    'marksheet address uses house value without default বাড়ি label'
);
$check(
    !str_contains($address, 'বাড়ি'),
    'marksheet address does not append default বাড়ি'
);

$check(formatMarksheetStudentAddress([]) === '', 'empty address stays blank');
$check(formatMarksheetBirthDateBn('2012-03-05') === '০৫-০৩-২০১২', 'birth date uses Bangla digits');
$check(formatMarksheetBirthDateBn('0000-00-00') === '', 'invalid birth date is blank');
$check(formatMarksheetRegNo('12345') === '১২৩৪৫', 'registration number uses Bangla digits');
$check(formatMarksheetRegNo('১২৩৪৫') === '১২৩৪৫', 'Bangla registration number stays readable');
$check(formatMarksheetRegNo('  ') === '', 'blank registration number stays blank');
$check(formatMarksheetScholarshipLabel('scholarship') === 'বৃত্তি প্রাপ্ত', 'scholarship flag shows বৃত্তি প্রাপ্ত');
$check(formatMarksheetScholarshipLabel('stipend') === 'উপবৃত্তি প্রাপ্ত', 'stipend flag shows উপবৃত্তি প্রাপ্ত');
$check(formatMarksheetScholarshipLabel('not_applicable') === 'প্রযোজ্য নহে', 'students without a stipend show প্রযোজ্য নহে');
$check(formatMarksheetScholarshipLabel('') === 'প্রযোজ্য নহে', 'blank stipend flag shows প্রযোজ্য নহে');
$check(
    marksheetBilingualHtml('রহিম', 'Rahim') === 'রহিম<div class="marksheet-en-name">Rahim</div>',
    'bilingual name puts English under Bangla without <br>'
);
$check(marksheetBilingualHtml('', '') === '—', 'missing bilingual value shows dash');

$content = (string) file_get_contents($root . '/bmlhs/marksheet-content.php');
$css = (string) file_get_contents($root . '/bmlhs/css/school-theme.css');
$sheetCss = (string) file_get_contents($root . '/bmlhs/includes/marksheet-sheet-css.php');

$check(str_contains($content, 'marksheet-pdf-header'), 'web marksheet reuses PDF header markup');
$check(str_contains($content, 'marksheet-pdf-meta'), 'web marksheet reuses PDF identity markup');
$check(str_contains($content, 'marksheet-pdf-summary'), 'web marksheet reuses PDF summary markup');
$check(str_contains($content, 'marksheet-pdf-grade-scale'), 'web marksheet reuses PDF grade-scale markup');
$check(str_contains($content, 'printSchoolMarksheet'), 'web marksheet ships clean print helper');
$check(str_contains($content, 'marksheetPrintDocumentCss'), 'print helper uses PDF document CSS');
$check(str_contains($content, 'marksheetGradePillHtml'), 'web marksheet renders shared grade pill helper');
$headerPhotoPos = strpos($content, 'marksheet-pdf-photo');
$qrPos = strpos($content, 'marksheet-pdf-qr');
$metaPos = strpos($content, 'marksheet-pdf-meta');
$check(
    is_int($headerPhotoPos) && is_int($qrPos) && is_int($metaPos)
    && $headerPhotoPos < $qrPos
    && $qrPos < $metaPos,
    'student photo sits beside QR in the header before identity rows'
);
$check(
    substr_count($content, 'marksheet-pdf-photo') === 1,
    'student photo appears once (header only)'
);
$check(
    str_contains($sheetCss, 'font-size: 10.5pt')
    && str_contains($sheetCss, 'font-size: 15pt')
    && str_contains($sheetCss, 'font-size: 9pt'),
    'shared sheet CSS uses the larger marksheet font sizes'
);
$check(
    str_contains($content, '>জিপিএ</th>')
    && !str_contains($content, '>জিপি</th>')
    && str_contains($content, 'data-label="জিপিএ"'),
    'subject table grade-point column is labeled জিপিএ'
);
$check(
    str_contains($sheetCss, 'notosansbengali')
    && str_contains($sheetCss, 'Marksheet Digits')
    && str_contains($sheetCss, 'noto-sans-bengali-400.woff2'),
    'shared/print CSS loads Noto Sans Bengali for clearer Bangla digits'
);
$pdf = (string) file_get_contents($root . '/bmlhs/marksheet-pdf.php');
$check(
    str_contains($pdf, 'mpdfClearBnDigitsHtml'),
    'PDF marksheet wraps Bangla digits in the clearer Noto digit font'
);
$check(
    (bool) preg_match('/<div class="ms-label">[^<]*<\/div><div class="ms-value"/', $content)
    && !preg_match('/ms-label"[^>]*>[^<]*<\/(?:span|div)><br>/', $content),
    'identity labels stack above values with block divs, not <br>'
);
$check(
    str_contains($sheetCss, 'border-spacing: .5mm')
    && str_contains($sheetCss, 'line-height: 1.2'),
    'shared sheet CSS keeps necessary cell padding'
);
$check(!str_contains($content, 'school-marksheet-head'), 'legacy print-only header markup is removed');
$check(!str_contains($content, 'ms-field'), 'legacy div field markup is removed');

$check(str_contains($content, 'is-placement'), 'marksheet keeps class/section/roll/birth on row 1');
$check(str_contains($content, 'is-records'), 'marksheet keeps registration and stipend after the birth date');
$check(str_contains($content, 'is-names'), 'marksheet keeps student/parent names after registration');
$check(str_contains($content, 'is-contact'), 'marksheet keeps address and mobile on the contact row');
$placementPos = strpos($content, 'is-placement');
$recordsPos = strpos($content, 'is-records');
$namesPos = strpos($content, 'is-names');
$contactPos = strpos($content, 'is-contact');
$birthPos = strpos($content, 'জন্ম তারিখ');
$regPos = strpos($content, 'রেজিঃ নং');
$stipendPos = strpos($content, 'বৃত্তি / উপবৃত্তি');
$check(
    is_int($placementPos) && is_int($recordsPos) && is_int($namesPos) && is_int($contactPos)
    && $placementPos < $recordsPos && $recordsPos < $namesPos && $namesPos < $contactPos,
    'marksheet identity rows stay in the requested order'
);
$check(
    is_int($birthPos) && is_int($regPos) && is_int($stipendPos)
    && $birthPos < $regPos && $regPos < $stipendPos,
    'registration and stipend follow the birth date'
);
$check(str_contains($content, 'জন্ম তারিখ'), 'marksheet shows birth date');
$check(str_contains($content, 'formatMarksheetRegNo'), 'marksheet formats the registration number');
$check(str_contains($content, 'formatMarksheetScholarshipLabel'), 'marksheet formats stipend status');
$check(str_contains($content, 'মোবাইল'), 'marksheet shows mobile');
$check(str_contains($content, 'ঠিকানা'), 'marksheet shows address');
$check(str_contains($content, 'marksheetBilingualHtml'), 'marksheet renders Bangla/English names');
$check(str_contains($content, 'formatMarksheetStudentAddress'), 'marksheet builds address from student fields');

$check(
    str_contains($sheetCss, 'function marksheetSheetCss')
    && str_contains($sheetCss, 'function marksheetPrintDocumentCss')
    && str_contains($sheetCss, 'Hind Siliguri'),
    'shared CSS keeps PDF and browser print design identical'
);
$check(
    str_contains($css, '@media screen and (max-width: 767px)')
    && str_contains($css, 'margin-left: auto')
    && str_contains($css, 'margin-right: auto')
    && str_contains($css, 'marksheet-school-address.is-plain')
    && str_contains($css, 'marksheet-school-meta.is-en')
    && str_contains($css, 'td.is-result')
    && str_contains($css, 'td.is-gpa'),
    'mobile screen centers photo/QR and swaps plain English school meta'
);
$check(
    str_contains($css, '.school-marksheet .marksheet-pdf-grade-scale tr')
    && str_contains($css, 'flex-wrap: wrap')
    && str_contains($css, 'overflow: visible')
    && str_contains($css, 'color: #0f241c')
    && str_contains($css, 'color: #2f433c'),
    'mobile marksheet keeps grade-scale wrapping and darker readable greens'
);
$check(
    str_contains($content, 'marksheetGradePillHtml')
    && str_contains($css, 'school-grade-pill.is-screen')
    && str_contains($css, 'marksheet-pdf-grade-pill.is-print')
    && str_contains($css, 'tbody > tr > td')
    && str_contains($sheetCss, 'school-grade-pill.is-screen { display: none; }'),
    'screen grade pills use spans while print/PDF keep nested table pills'
);
$check(
    marksheetGradePillHtml('A+', 'is-top') === '<span class="school-grade-pill is-screen is-top">A+</span><table class="marksheet-pdf-grade-pill is-print"><tr><td class="is-top">A+</td></tr></table>',
    'marksheetGradePillHtml emits screen span and print table for A+'
);
$check(marksheetGradePillHtml('') === '—', 'empty grade pill stays blank');
$check(
    str_contains($content, 'marksheet-school-address is-labeled')
    && str_contains($content, 'marksheet-school-address is-plain')
    && str_contains($content, 'schoolPlainAddress')
    && str_contains($content, 'marksheet-school-meta is-bn')
    && str_contains($content, 'marksheet-school-meta is-en')
    && str_contains($content, 'EIIN:')
    && str_contains($content, 'Mobile:')
    && !str_contains($content, 'is-en">ইআইআইএন'),
    'mobile school pad keeps plain address plus English EIIN/Mobile without email'
);
$check(
    str_contains($sheetCss, 'marksheet-school-address.is-plain')
    && str_contains($sheetCss, 'marksheet-school-meta.is-en'),
    'print/PDF sheet CSS hides mobile-only school pad variants'
);
$check(
    schoolPlainAddress('ডাকঘর: ভবানীগঞ্জ, উপজেলা: লক্ষ্মীপুর সদর, জেলা: লক্ষ্মীপুর।')
    === 'ভবানীগঞ্জ, লক্ষ্মীপুর সদর, লক্ষ্মীপুর।',
    'schoolPlainAddress strips ডাকঘর/উপজেলা/জেলা labels'
);
$check(
    str_contains($content, 'class="is-result"')
    && str_contains($content, 'class="is-total"')
    && str_contains($content, 'class="is-gpa"')
    && str_contains($content, 'class="is-grade"')
    && str_contains($content, 'class="is-rank"'),
    'summary cells expose mobile row grouping classes'
);

$site = (string) file_get_contents($root . '/bmlhs/includes/site.php');
$check(str_contains($site, 'function enrichStudentForMarksheet'), 'selected students are enriched for marksheet identity');
$check(str_contains($site, 'marksheet-sheet-css.php'), 'site loads shared marksheet sheet CSS helpers');

$result = (string) file_get_contents($root . '/bmlhs/result.php');
$pdf = (string) file_get_contents($root . '/bmlhs/marksheet-pdf.php');
$check(str_contains($result, 'enrichStudentForMarksheet'), 'result page enriches selected student');
$check(str_contains($result, 'printSchoolMarksheet()'), 'result print uses clean PDF-style print helper');
$check(!str_contains($result, 'onclick="window.print()"'), 'result print no longer prints the full site page');
$check(str_contains($pdf, 'enrichStudentForMarksheet'), 'PDF marksheet enriches selected student');
$check(str_contains($pdf, 'SetAutoPageBreak(false'), 'PDF marksheet stays on one page');
$check(str_contains($pdf, 'marksheetSheetCss()'), 'PDF uses shared marksheet sheet CSS');

$sharedCss = marksheetSheetCss();
$printCss = marksheetPrintDocumentCss();
$check(str_contains($sharedCss, '.marksheet-pdf-meta-row.is-placement td'), 'shared PDF CSS includes identity row widths');
$check(str_contains($sharedCss, '.marksheet-pdf-meta-row.is-records .is-reg'), 'shared PDF CSS includes registration row widths');
$check(str_contains($printCss, 'marksheet-pdf-meta-row.is-placement td'), 'print document CSS includes identity row widths');
$check(str_contains($printCss, 'marksheet-pdf-meta-row.is-records .is-reg'), 'print document CSS includes registration row widths');
$check(
    str_contains($css, 'marksheet-pdf-meta-row.is-records td'),
    'mobile marksheet lays registration and stipend side by side'
);
$check(str_contains($printCss, 'hind-siliguri-700.woff2'), 'print document loads Hind Siliguri like PDF');
$check(
    str_contains($printCss, 'school-marksheet-title')
    && str_contains($printCss, 'background-color: #eef4f1'),
    'print document keeps PDF title bar colors'
);
$check(
    str_contains($css, 'grid-template-columns: 56px minmax(0, 1fr) 56px')
    && str_contains($css, '@media screen and (max-width: 575px)')
    && str_contains($css, 'grid-column: 2 / -1'),
    'small mobile marksheets use a stable logo, school, photo, and QR header grid'
);
$check(
    str_contains($printCss, 'table-layout: fixed')
    && str_contains($printCss, 'width: 194mm')
    && str_contains($printCss, 'break-inside: auto'),
    'clean marksheet print keeps A4 width and restores the fixed subject table'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
