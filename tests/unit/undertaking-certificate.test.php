<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$page = (string) file_get_contents($root . '/dist/pages/certificates.php');
$undertaking = (string) file_get_contents($root . '/dist/pages/undertaking.php');
$auth = (string) file_get_contents($root . '/dist/includes/auth.php');
$sidebar = (string) file_get_contents($root . '/dist/includes/sidebar.php');
$pdf = (string) file_get_contents($root . '/shared/certificates-pdf.php');
$dashboard = (string) file_get_contents($root . '/dist/includes/dashboard-cards.php');
require_once $root . '/shared/academics.php';

$promotionMappingsValid = true;
foreach (['৬ষ্ঠ' => '৭ম', '৭ম' => '৮ম', '৮ম' => '৯ম', '৯ম' => '১০ম'] as $className => $promotionClassName) {
    if (undertakingPromotionClassName($className) !== $promotionClassName) {
        $promotionMappingsValid = false;
        break;
    }
}

$checks = [
    [str_contains($page, "\$type === 'undertaking'"), 'certificate page redirects undertaking to its dedicated page'],
    [str_contains($page, 'header(\'Location: undertaking.php\''), 'undertaking redirect targets the separate page'],
    [str_contains($undertaking, "requirePanelModule('undertaking')"), 'dedicated undertaking page enforces module access'],
    [str_contains($undertaking, 'data-student-filter') && str_contains($undertaking, 'data-sf-sections'), 'student filter initializes dynamic class-to-section loading'],
    [str_contains($undertaking, 'অঙ্গীকারনামা'), 'dedicated undertaking page contains the requested title'],
    [str_contains($undertaking, "\$sheetStudent['fname_ban']") && str_contains($undertaking, "\$sheetStudent['mname_ban']") && str_contains($undertaking, 'পিতার নাম:') && str_contains($undertaking, 'মাতার নাম:'), 'undertaking HTML includes father and mother names after student name'],
    [$promotionMappingsValid && str_contains($undertaking, '<?= h($promotionClassText) ?> প্রমোশনের সুযোগ লাভের') && str_contains($undertaking, 'পাঠদানে সার্বিক মনোযোগী হব') && str_contains($undertaking, 'পরিপাটি অবস্থায় উপস্থিত থাকব') && !str_contains($undertaking, 'রোল: ...</strong>, ঠিকানা: '), 'undertaking HTML follows the class-specific promotion and behavior wording without address label'],
    [str_contains($undertaking, 'শিক্ষার্থীর স্বাক্ষর') && str_contains($undertaking, 'অভিভাবকের স্বাক্ষর'), 'undertaking sheet includes both signature areas'],
    [str_contains($undertaking, 'undertaking-signatures') && str_contains($undertaking, 'undertaking-sign-line') && str_contains($pdf, 'undertaking-sign-line'), 'undertaking uses standard signature lines'],
    [str_contains($undertaking, 'সম্পর্ক:') && str_contains($undertaking, 'মোবাইল নম্বর:'), 'undertaking sheet includes guardian relation and mobile fields'],
    [str_contains($undertaking, 'undertaking-photo'), 'undertaking sheet displays the student photo'],
    [str_contains($undertaking, 'font-family: "Undertaking Digits"') && str_contains($undertaking, 'NotoSansBengali-Regular.ttf') && str_contains($undertaking, 'unicode-range: U+09E6-09EF'), 'undertaking uses Noto Sans Bengali for Bengali numerals'],
    [!str_contains($undertaking, 'undertaking-school') && !str_contains($pdf, 'undertaking-school'), 'undertaking has no school-pad heading above its title'],
    [str_contains($undertaking, 'গ্রাম: ') && str_contains($undertaking, 'ডাকঘর: ') && str_contains($undertaking, 'উপজেলা: ') && str_contains($undertaking, 'জেলা: '), 'undertaking address prints separately labeled address fields'],
    [str_contains($undertaking, 'bnDigits($sessionYear)') && str_contains($pdf, 'bnDigits($academicYear)'), 'undertaking uses the selected academic year in HTML and PDF'],
    [str_contains($undertaking, 'districts.bn_name AS district_bn') && str_contains($undertaking, 'upazilas.bn_name AS upazilla_bn'), 'undertaking resolves Bangla district and upazila names'],
    [str_contains($undertaking, 'width:210mm') || str_contains($undertaking, 'width: 210mm'), 'undertaking browser sheet is A4 portrait'],
    [str_contains($undertaking, '@media screen and (max-width: 767.98px)') && str_contains($undertaking, 'width: 100%'), 'undertaking sheet reflows to fit mobile screens'],
    [str_contains($undertaking, 'height:296mm') && str_contains($undertaking, '.undertaking-sheet + .undertaking-sheet') && str_contains($undertaking, 'break-before:page'), 'undertaking print starts later sheets on a new page without an extra trailing page'],
    [str_contains($undertaking, 'window.print()') && str_contains($undertaking, 'PDF ডাউনলোড'), 'dedicated page provides print and PDF actions'],
    [str_contains($auth, "'undertaking' => 'অঙ্গীকার পত্র'"), 'undertaking is assignable as an admin module'],
    [str_contains($sidebar, 'pages/undertaking.php') && str_contains($sidebar, 'Students Undertakings'), 'undertaking is linked separately in sidebar with the requested name'],
    [str_contains($sidebar, "'undertaking'") && str_contains($sidebar, "'certificates'"), 'undertaking keeps the academic sidebar menu open and follows card navigation'],
    [str_contains($dashboard, "['title' => 'কার্ড ও সনদ'") && str_contains($dashboard, "'undertaking', 'bi-journal-check', 'অঙ্গীকার পত্র'"), 'undertaking link appears in the dashboard cards and certificates section'],
    [str_contains($pdf, "function certificateUndertakingPdfSheetHtml"), 'undertaking has a dedicated PDF template'],
    [str_contains($pdf, "\$student['fname_ban']") && str_contains($pdf, "\$student['mname_ban']") && str_contains($pdf, 'পিতার নাম:') && str_contains($pdf, 'মাতার নাম:'), 'undertaking PDF includes father and mother names after student name'],
    [str_contains($pdf, "h(\$promotionClassText) . ' প্রমোশনের সুযোগ লাভের") && str_contains($pdf, 'পাঠদানে সার্বিক মনোযোগী হব') && str_contains($pdf, 'পরিপাটি অবস্থায় উপস্থিত থাকব') && !str_contains($pdf, " 'ঠিকানা: '"), 'undertaking PDF follows the class-specific promotion and behavior wording without address label'],
    [str_contains($pdf, 'certificateUndertakingPdfSheetHtml') && str_contains($pdf, "\$type !== 'undertaking'"), 'undertaking PDF uses the plain template and skips decorative frames'],
    [str_contains($pdf, 'অভিভাবকের স্বাক্ষর') && str_contains($pdf, 'মোবাইল নম্বর:'), 'undertaking PDF includes guardian signature fields'],
];

$failed = 0;
foreach ($checks as [$ok, $message]) {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
}

if ($failed > 0) {
    fwrite(STDERR, $failed . " failure(s)\n");
    exit(1);
}

echo "PASS\n";
