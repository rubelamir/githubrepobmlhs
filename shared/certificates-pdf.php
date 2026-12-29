<?php
declare(strict_types=1);

require_once __DIR__ . '/head-seal.php';

require_once __DIR__ . '/mpdf-bangla.php';
require_once __DIR__ . '/certificate-border.php';
if (!function_exists('publicStudentProfileUrl')) {
    require_once dirname(__DIR__) . '/bmlhs/includes/site.php';
}

function outputCertificatesPdf(
    array $students,
    array $settings,
    string $type,
    string $typeLabel,
    string $issueDate,
    string $filename,
    string $lang = 'bn',
    ?string $savePath = null,
    string $academicYear = ''
): void {
    if ($students === []) {
        throw new RuntimeException('এই ফিল্টারে কোনো শিক্ষার্থী নেই।');
    }

    $lang = certificateLanguage($lang);
    $heading = certificateSchoolHeading($settings, $lang);
    $copy = certificateSheetCopy($lang);
    $mpdf = createBanglaMpdf(
        $heading['name'] !== '' ? $heading['name'] : 'Certificate',
        $heading['name'] !== '' ? $heading['name'] : 'School Admin'
    );
    // Script auto-wrapping drops artificial italic on Bangla emphasis.
    $mpdf->autoScriptToLang = false;
    $outer = certificateOuterMarginMm();
    $mpdf->SetMargins($outer, $outer, $outer);
    $mpdf->bMargin = $outer;
    $mpdf->SetAutoPageBreak(false, $outer);

    $context = [
        'schoolName' => $heading['name'],
        'address' => $heading['address'],
        'eiin' => trim((string) ($settings['eiin'] ?? '')),
        'mobile' => trim((string) ($settings['mobile'] ?? '')),
        'logo' => certificatePdfImageSrc(mpdfSchoolLogoPath($settings)),
        'typeLabel' => $typeLabel,
        'issueDate' => $issueDate,
        'lang' => $lang,
        'copy' => $copy,
        'undertaking' => $type === 'undertaking',
        'academicYear' => $academicYear,
    ];

    $mpdf->WriteHTML(certificatePdfCss(), \Mpdf\HTMLParserMode::HEADER_CSS);
    $first = true;
    foreach ($students as $student) {
        if (!is_array($student)) {
            continue;
        }
        if ($first) {
            $first = false;
        } else {
            $mpdf->AddPage();
        }
        $sheetHtml = $type === 'undertaking'
            ? certificateUndertakingPdfSheetHtml($student, $settings, $context)
            : certificatePdfSheetHtml($student, $type, $settings, $context);
        $mpdf->WriteHTML(
            mpdfClearBnDigitsHtml($sheetHtml),
            \Mpdf\HTMLParserMode::HTML_BODY
        );
        if ($type !== 'undertaking') {
            certificateBorderPaintPdfFrames($mpdf);
        }
    }

    $safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'certificates.pdf';
    if ($savePath !== null) {
        $mpdf->Output($savePath, \Mpdf\Output\Destination::FILE);
        return;
    }

    $mpdf->Output($safe, \Mpdf\Output\Destination::DOWNLOAD);
}

function certificatePdfImageSrc(string $path): string
{
    if ($path === '' || !is_file($path)) {
        return '';
    }

    return str_replace('\\', '/', $path);
}

function certificatePdfCss(): string
{
    $borderCss = certificateBorderCss('pdf');

    return $borderCss . <<<'CSS'
body {
  font-family: hindsiliguri, sans-serif;
  color: #000;
}
.head {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 4mm;
}
.title-row {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 6mm;
}
.title-row td {
  vertical-align: middle;
  padding: 0;
  color: #000;
}
.head td {
  vertical-align: top;
  padding: 0;
  color: #000;
}
.logo-cell { width: 24mm; text-align: center; vertical-align: top; }
.identity-cell { width: 22mm; text-align: right; vertical-align: top; padding-right: 0; }
.school-cell { text-align: center; padding: 0 1mm; vertical-align: top; }
.logo { height: 24mm; width: auto; max-width: 24mm; }
.qr {
  width: 26mm;
  height: 26mm;
  margin-top: 0;
  border: 0.3mm solid #1e3a5f;
}
.photo {
  width: 24mm;
  height: 30mm;
  object-fit: cover;
  border: 0.3mm solid #1e3a5f;
  margin-right: -3mm;
}
.school-name {
  font-size: 20pt;
  font-weight: bold;
  line-height: 1.15;
  margin: 0 0 1.6mm;
  color: #000;
  white-space: nowrap;
}
.school-meta {
  font-size: 11pt;
  line-height: 1.45;
  font-weight: normal;
  color: #000;
}
.badge-wrap { text-align: center; margin: 0; }
table.badge {
  border-collapse: collapse;
  margin: 0 auto;
}
table.badge td {
  border: 0.45mm solid #000;
  padding: 2mm 8mm 2.4mm;
  font-size: 14pt;
  font-weight: bold;
  line-height: 1.2;
  text-align: center;
  white-space: nowrap;
  color: #000;
}
.issue-date {
  text-align: right;
  font-size: 11pt;
  font-weight: normal;
  margin: 0 0 8mm;
  color: #000;
}
.body {
  font-size: 14pt;
  font-weight: normal;
  line-height: 1.95;
  text-align: justify;
  margin: 0 0 6mm;
  color: #000;
}
.body .cert-em,
.cert-em {
  font-family: hindsiliguribold;
  font-weight: normal;
  font-style: italic;
}
.note {
  font-size: 12pt;
  font-weight: normal;
  text-align: justify;
  margin: 0;
  color: #000;
}
.signs {
  width: 100%;
  margin-top: 12mm;
  border-collapse: collapse;
}
.signs td {
  width: 50%;
  vertical-align: top;
  font-size: 12pt;
  font-weight: bold;
  color: #000;
  padding: 0;
}
.sign-left { text-align: left; }
.sign-right { text-align: right; }
.sign-head-wrap {
  width: auto;
  margin-left: auto;
  border-collapse: collapse;
}
.sign-head-wrap td {
  text-align: center;
  font-size: 12pt;
  font-weight: bold;
  color: #000;
  padding: 0;
  width: auto;
  white-space: nowrap;
}
.sign-school-name {
  display: block;
  white-space: nowrap;
}
.undertaking-sheet {
  width: 174mm;
  min-height: 265mm;
  height: 265mm;
  overflow: hidden;
  color: #000;
  font-family: hindsiliguri, sans-serif;
  font-size: 10pt;
  line-height: 1.4;
  text-align: left;
}
.undertaking-title {
  text-align: center;
  font-size: 18pt;
  font-weight: bold;
  text-decoration: underline;
  margin: 4mm 0 3mm;
}
.undertaking-sheet p {
  margin: 0 0 1.8mm;
  text-align: justify;
}
.undertaking-sheet ol {
  margin: 1mm 0 2mm;
  padding-left: 7mm;
}
.undertaking-sheet li {
  margin-bottom: 0.8mm;
  text-align: justify;
}
.undertaking-photo {
  width: 24mm;
  height: 30mm;
  border: 0.3mm solid #333;
  object-fit: cover;
  float: right;
  margin: 0 0 2mm 4mm;
}
.undertaking-date {
  text-align: right;
  margin-bottom: 3mm;
}
.undertaking-signs {
  width: 100%;
  margin-top: 7mm;
  border-collapse: collapse;
}
.undertaking-signs td {
  width: 50%;
  vertical-align: bottom;
  padding: 0 4mm;
  text-align: center;
  font-weight: bold;
}
.undertaking-sign-line {
  width: 70mm;
  height: 0;
  margin: 0 auto 2mm;
  border-top: 0.25mm solid #333;
}
.undertaking-parent-meta {
  margin-top: 2mm;
  line-height: 1.7;
  text-align: left;
  font-weight: normal;
}
CSS;
}

function certificateUndertakingPdfSheetHtml(array $student, array $settings, array $context): string
{
    $name = trim((string) ($student['name_ban'] ?? $student['name_eng'] ?? ''));
    $fatherName = trim((string) ($student['fname_ban'] ?? '')) ?: trim((string) ($student['fname_eng'] ?? ''));
    $motherName = trim((string) ($student['mname_ban'] ?? '')) ?: trim((string) ($student['mname_eng'] ?? ''));
    $className = trim((string) ($student['class_name_ban'] ?? $student['class_name'] ?? ''));
    $sectionName = trim((string) ($student['section_name_ban'] ?? $student['section_name'] ?? ''));
    $roll = trim((string) ($student['cls_roll'] ?? ''));
    $addressParts = array_filter([
        'গ্রাম: ' . trim((string) ($student['village'] ?? '')),
        'ডাকঘর: ' . trim((string) ($student['post_office'] ?? '')),
        'উপজেলা: ' . trim((string) ($student['upazilla_bn'] ?? $student['upazilla_en'] ?? '')),
        'জেলা: ' . trim((string) ($student['district_bn'] ?? $student['district_en'] ?? '')),
    ], static fn ($value): bool => trim(substr((string) $value, strpos((string) $value, ':') + 1)) !== '');
    $photo = certificatePdfImageSrc(mpdfStudentPhotoPath($student['student_pic'] ?? ''));
    $photoHtml = $photo !== ''
        ? '<img class="undertaking-photo" src="' . h($photo) . '" alt="">'
        : '';

    $schoolName = (string) ($context['schoolName'] ?? '');
    $schoolAddress = (string) ($context['address'] ?? '');
    $issueDate = (string) ($context['issueDate'] ?? '');
    $academicYear = trim((string) ($context['academicYear'] ?? '')) ?: date('Y');
    $promotionClassName = undertakingPromotionClassName($className);
    $promotionClassText = $promotionClassName !== '' ? $promotionClassName . ' শ্রেণিতে' : 'পরবর্তী শ্রেণিতে';

    return '<div class="undertaking-sheet">'
        . $photoHtml
        . '<div class="undertaking-title">অঙ্গীকারনামা</div>'
        . '<div class="undertaking-date">তারিখ: ' . h($issueDate) . '</div>'
        . '<p><strong>বরাবর</strong><br>প্রধান শিক্ষক<br>' . h($schoolName) . '<br>' . h($schoolAddress) . '।</p>'
        . '<p><strong>বিষয়: শিক্ষার মানোন্নয়ন, নিয়মিত উপস্থিতি, শৃঙ্খলা রক্ষা, পরীক্ষায় কৃতকার্য হওয়ার এবং ' . h($promotionClassText) . ' প্রমোশনের সুযোগ লাভের অঙ্গীকারনামা।</strong></p>'
        . '<p><strong>মহোদয়,</strong></p>'
        . '<p>সবিনয় নিবেদন এই যে, আমি <strong>' . h($name !== '' ? $name : '................................') . '</strong>, '
        . 'পিতার নাম: <strong>' . h($fatherName !== '' ? $fatherName : '................................') . '</strong>, '
        . 'মাতার নাম: <strong>' . h($motherName !== '' ? $motherName : '................................') . '</strong>, '
        . 'শ্রেণি: <strong>' . h($className !== '' ? $className : '........') . '</strong>, '
        . 'শাখা: <strong>' . h($sectionName !== '' ? $sectionName : '........') . '</strong>, '
        . 'রোল: <strong>' . h($roll !== '' ? bnDigits($roll) : '........') . '</strong>, '
        . h($addressParts !== [] ? implode(', ', $addressParts) : 'গ্রাম: ........................, ডাকঘর: ........................, উপজেলা: ........................, জেলা: ........................') . '—'
        . 'আপনার বিদ্যালয়ের একজন নিয়মিত শিক্ষার্থী। ' . h(bnDigits($academicYear)) . ' সালের বার্ষিক পরীক্ষায় অকৃতকার্য হওয়ার পরিপ্রেক্ষিতে এই অসন্তোষজনক ফলাফলের সম্পূর্ণ দায় স্বীকার করে আমি এবং আমার অভিভাবক মানবিক বিবেচনায় ' . h($promotionClassText) . ' প্রমোশনের সুযোগ লাভের প্রত্যাশায় নিম্নলিখিত শর্তসমূহ অক্ষরে অক্ষরে পালনের দৃঢ় অঙ্গীকার করছি:</p>'
        . '<ol>'
        . '<li>প্রতিটি কার্যদিবসে নির্ধারিত সময়ে বিদ্যালয়ে উপস্থিত থাকব এবং পাঠদানে সার্বিক মনোযোগী হব।</li>'
        . '<li>যথাযথ কারণ দর্শিয়ে লিখিত আবেদন ও অভিভাবকের স্বাক্ষর ছাড়া কোনো অবস্থাতেই অনুপস্থিত থাকব না।</li>'
        . '<li>প্রধান শিক্ষক বা দায়িত্বপ্রাপ্ত শিক্ষকের পূর্বানুমতি ছাড়া শ্রেণিকক্ষ কিংবা বিদ্যালয় প্রাঙ্গণ ত্যাগ করব না।</li>'
        . '<li>সকল শ্রেণি পরীক্ষা, সাময়িক পরীক্ষা ও বার্ষিক পরীক্ষায় নিয়মিত অংশগ্রহণ করব এবং প্রতিটি বিষয়ে অবশ্যই উত্তীর্ণ হব।</li>'
        . '<li>বিদ্যালয়ে মোবাইল ফোন বা কোনো প্রকার ইলেকট্রনিক ডিভাইস আনব না এবং নির্ধারিত স্কুল ড্রেসসহ পরিপাটি অবস্থায় উপস্থিত থাকব।</li>'
        . '<li>শিক্ষক, কর্মচারী ও সহপাঠীদের সাথে সর্বদা শালীন আচরণ করব এবং কোনো প্রকার বিশৃঙ্খলা, বুলিং বা অসদাচরণে জড়াব না।</li>'
        . '</ol>'
        . '<p><strong>শাস্তিমূলক বিধান:</strong></p>'
        . '<p>উপর্যুক্ত শর্তসমূহের যে কোনো একটি ভঙ্গ করলে, পড়ালেখায় অবহেলা করলে, নিয়মিত উপস্থিত না থাকলে অথবা পরবর্তী পরীক্ষায় অকৃতকার্য হলে বিদ্যালয় কর্তৃপক্ষ কোনো প্রকার ওজর-আপত্তি বা অজুহাত আমলে না নিয়েই নাম কর্তন, ছাড়পত্র (TC) প্রদান, পরবর্তী শ্রেণিতে উন্নীত না করা কিংবা জরিমানাসহ যে কোনো কঠোরতম শাস্তিমূলক ব্যবস্থা গ্রহণ করতে পারবেন। এ বিষয়ে বিদ্যালয় কর্তৃপক্ষের সিদ্ধান্তই চূড়ান্ত বলে গণ্য হবে; আমরা তা বিনা শর্তে মেনে নিতে বাধ্য থাকব এবং কোনো প্রকার আপত্তি, সুপারিশ বা তদবির করব না।</p>'
        . '<p>আমরা এই অঙ্গীকারনামার প্রতিটি শর্ত পাঠ করে ও সম্পূর্ণরূপে অনুধাবন করে, সুস্থ মস্তিষ্কে, স্বেচ্ছায় এবং কারো প্ররোচনা ব্যতীত এতে স্বাক্ষর করলাম।</p>'
        . '<table class="undertaking-signs"><tr>'
        . '<td><div class="undertaking-sign-line"></div>শিক্ষার্থীর স্বাক্ষর</td>'
        . '<td><div class="undertaking-sign-line"></div>অভিভাবকের স্বাক্ষর'
        . '<div class="undertaking-parent-meta">সম্পর্ক: ................................<br>মোবাইল নম্বর: ................................</div>'
        . '</td>'
        . '</tr></table>'
        . '</div>';
}

function certificatePdfSheetHtml(array $student, string $type, array $settings, array $context): string
{
    $lang = certificateLanguage((string) ($context['lang'] ?? 'bn'));
    $copy = is_array($context['copy'] ?? null) ? $context['copy'] : certificateSheetCopy($lang);
    $logo = (string) ($context['logo'] ?? '');
    $photo = certificatePdfImageSrc(mpdfStudentPhotoPath($student['student_pic'] ?? ''));
    $body = certificateDocumentBody($student, $type, $settings, $lang);
    $logoHtml = $logo !== ''
        ? '<img class="logo" src="' . h($logo) . '" alt="">'
        : '';
    $photoHtml = $photo !== ''
        ? '<img class="photo" src="' . h($photo) . '" alt="">'
        : '';
    $studentId = (int) ($student['id'] ?? 0);
    $profileUrl = $studentId > 0 ? publicAbsoluteUrl(publicStudentProfileUrl($studentId)) : '';
    $qr = $profileUrl !== '' ? banglaQrPngDataUri($profileUrl) : '';
    $qrHtml = $qr !== ''
        ? '<img class="qr" src="' . h($qr) . '" width="74" height="74" alt="">'
        : '';
    $dateLabel = (string) ($copy['date'] ?? 'তারিখ');
    $mobileLabel = (string) ($copy['mobile'] ?? 'মোবাইল');
    $headLabel = (string) ($copy['headTeacher'] ?? 'প্রধান শিক্ষক');
    $note = (string) ($copy['note'] ?? '');
    $schoolName = (string) ($context['schoolName'] ?? '');
    $schoolNameDisplay = $lang === 'en' ? mb_strtoupper($schoolName, 'UTF-8') : $schoolName;

    $bodyHtml = '';
    foreach (preg_split("/\n\s*\n/", trim($body)) ?: [$body] as $para) {
        $para = trim((string) $para);
        if ($para === '') {
            continue;
        }
        $bodyHtml .= '<p class="body">'
            . str_replace(["\x1E", "\x1F"], ['<span class="cert-em">', '</span>'], h($para))
            . '</p>';
    }
    $noteHtml = certificateSkipGenericNote($type, $lang)
        ? ''
        : '<p class="note">' . h($note) . '</p>';

    $schoolNameHtml = '<table class="school-name-wrap" width="100%" style="border-collapse:collapse;"><tr>'
        . '<td class="school-name" align="center" nowrap="nowrap" style="white-space:nowrap;">'
        . h($schoolNameDisplay)
        . '</td></tr></table>';

    return certificateBorderOpenHtml('pdf')
        . '<table class="head"><tr>'
        . '<td class="logo-cell">' . $logoHtml . '</td>'
        . '<td class="school-cell">'
        . $schoolNameHtml
        . '<div class="school-meta">' . h((string) ($context['address'] ?? '')) . '</div>'
        . '<div class="school-meta">EIIN: ' . h((string) ($context['eiin'] ?? ''))
        . ' · ' . h($mobileLabel) . ': ' . h((string) ($context['mobile'] ?? '')) . '</div>'
        . '</td>'
        . '<td class="identity-cell">' . $photoHtml . '</td>'
        . '</tr></table>'
        . '<table class="title-row"><tr>'
        . '<td class="logo-cell" valign="middle">' . $qrHtml . '</td>'
        . '<td class="badge-wrap" valign="middle" align="center">'
        . '<table class="badge" align="center"><tr><td nowrap="nowrap">' . h((string) ($context['typeLabel'] ?? '')) . '</td></tr></table>'
        . '</td>'
        . '<td class="identity-cell" valign="middle"></td>'
        . '</tr></table>'
        . '<div class="issue-date">' . h($dateLabel) . ': ' . h((string) ($context['issueDate'] ?? '')) . '</div>'
        . $bodyHtml
        . $noteHtml
        . '<table class="signs"><tr>'
        . '<td class="sign-left">' . h($dateLabel) . ': ' . h((string) ($context['issueDate'] ?? '')) . '</td>'
        . '<td class="sign-right">'
        . '<table class="sign-head-wrap" align="right"><tr><td nowrap="nowrap" style="white-space:nowrap;text-align:center;">'
        . headTeacherSignatureHtml(11, 0)
        . '<div style="' . headTeacherLineCss('border-top:0.3mm solid #333;padding-top:0.5mm;') . 'font-size:9pt;">' . headTeacherSealHtml() . '</div>'
        . '</td></tr></table>'
        . '</td>'
        . '</tr></table>'
        . certificateBorderCloseHtml('pdf');
}
