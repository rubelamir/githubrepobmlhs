<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once dirname(__DIR__, 2) . '/bmlhs/includes/site.php';
requireAuthentication('../examples/login-v2.php');
requirePanelModule('undertaking');

$db = getDatabaseConnection();
$basePath = '../';
$pageTitle = 'অঙ্গীকার পত্র | School Admin';
$settings = schoolSettings($db);
$schoolHeading = certificateSchoolHeading($settings, 'bn');
$issueDate = certificateDisplayDate('bn');
$classes = schoolClasses($db);
$sessionYear = trim((string) ($_GET['session_year'] ?? date('Y')));
$classId = (int) ($_GET['cls'] ?? 0);
$sectionId = (int) ($_GET['sections'] ?? 0);
$rollFilter = trim((string) ($_GET['cls_roll'] ?? ''));
$search = trim((string) ($_GET['q'] ?? ''));
$loadList = (string) ($_GET['load'] ?? '') === '1';

$seeAllClasses = canManageModule('undertaking');
$scope = ['entire' => [], 'sections' => []];
if (!$seeAllClasses) {
    $scope = classTeacherScope($db, getAuthenticatedTeacher(), $sessionYear);
    $classes = array_values(array_filter($classes, static fn (array $class): bool =>
        isset($scope['entire'][(int) $class['id']]) || isset($scope['sections'][(int) $class['id']])
    ));
    if ($classId > 0 && !isset($scope['entire'][$classId]) && !isset($scope['sections'][$classId])) {
        $classId = 0;
        $sectionId = 0;
    }
}
$sections = $classId > 0 ? schoolSections($db, $classId) : [];
if (!$seeAllClasses && $classId > 0 && !isset($scope['entire'][$classId])) {
    $sections = array_values(array_filter($sections, static fn (array $section): bool =>
        isset($scope['sections'][$classId][(int) $section['id']])
    ));
}
$sectionId = studentFilterSectionId($sections, $classId, $sectionId);

$sessionYears = [];
for ($year = (int) date('Y') + 1; $year >= 2015; $year--) {
    $sessionYears[] = (string) $year;
}
if ($sessionYear !== '' && !in_array($sessionYear, $sessionYears, true)) {
    array_unshift($sessionYears, $sessionYear);
}

$students = [];
if ($loadList) {
    $geoSelect = '';
    $geoJoin = '';
    if (tableExists($db, 'districts')) {
        $geoJoin .= ' LEFT JOIN districts ON s.district = districts.id';
        if (columnExists($db, 'districts', 'bn_name')) {
            $geoSelect .= ', districts.bn_name AS district_bn';
        }
        if (columnExists($db, 'districts', 'name')) {
            $geoSelect .= ', districts.name AS district_en';
        }
    }
    if (tableExists($db, 'upazilas')) {
        $geoJoin .= ' LEFT JOIN upazilas ON s.upazilla = upazilas.id';
        if (columnExists($db, 'upazilas', 'bn_name')) {
            $geoSelect .= ', upazilas.bn_name AS upazilla_bn';
        }
        if (columnExists($db, 'upazilas', 'name')) {
            $geoSelect .= ', upazilas.name AS upazilla_en';
        }
    }
    $sql = "SELECT s.*, c.class_name_ban, c.class_name, sec.section_name_ban, sec.section_name{$geoSelect}
            FROM students_info s
            LEFT JOIN cls c ON s.cls = c.id
            LEFT JOIN sections sec ON s.sections = sec.id
            {$geoJoin}
            WHERE s.status = 1";
    $params = [];
    if ($sessionYear !== '') {
        $sql .= ' AND s.session_year = :session_year';
        $params['session_year'] = $sessionYear;
    }
    if (!$seeAllClasses && $classId < 1) {
        $sql .= ' AND 1 = 0';
    }
    if ($classId > 0) {
        $sql .= ' AND s.cls = :cls';
        $params['cls'] = $classId;
    }
    if ($sectionId > 0) {
        $sql .= ' AND s.sections = :sections';
        $params['sections'] = $sectionId;
    } elseif (!$seeAllClasses && $classId > 0) {
        $allowedSections = array_map('intval', array_keys($scope['sections'][$classId] ?? []));
        $sql .= ' AND s.sections IN (' . ($allowedSections === [] ? '0' : implode(', ', $allowedSections)) . ')';
    }
    if ($rollFilter !== '') {
        $rollValues = studentIdCardRollFilterValues($rollFilter);
        if ($rollValues !== []) {
            $placeholders = [];
            foreach ($rollValues as $index => $value) {
                $key = 'roll_' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $value;
            }
            $sql .= ' AND s.cls_roll IN (' . implode(', ', $placeholders) . ')';
        }
    }
    if ($search !== '') {
        $sql .= ' AND (s.name_ban LIKE :q_name_ban OR s.name_eng LIKE :q_name_eng OR s.mobile LIKE :q_mobile OR s.cls_roll LIKE :q_roll)';
        $like = '%' . $search . '%';
        $params['q_name_ban'] = $like;
        $params['q_name_eng'] = $like;
        $params['q_mobile'] = $like;
        $params['q_roll'] = $like;
    }
    $sql .= ' ORDER BY ' . studentsListOrderSql() . ' LIMIT 200';
    $students = fetchRows($db, $sql, $params);
}

$pdfQuery = [
    'download' => 'pdf',
    'load' => '1',
    'session_year' => $sessionYear,
];
if ($classId > 0) {
    $pdfQuery['cls'] = $classId;
}
if ($sectionId > 0) {
    $pdfQuery['sections'] = $sectionId;
}
if ($rollFilter !== '') {
    $pdfQuery['cls_roll'] = $rollFilter;
}
if ($search !== '') {
    $pdfQuery['q'] = $search;
}
$pdfFile = 'undertaking-' . preg_replace('/[^A-Za-z0-9]+/', '-', $sessionYear);
if ($classId > 0) {
    $pdfFile .= '-class' . $classId;
}
if ($sectionId > 0) {
    $pdfFile .= '-sec' . $sectionId;
}
$pdfFile .= '.pdf';

if (($_GET['download'] ?? '') === 'pdf') {
    if ($students === []) {
        header('Location: undertaking.php', true, 302);
        exit;
    }
    try {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        require_once dirname(__DIR__, 2) . '/shared/certificates-pdf.php';
        outputCertificatesPdf($students, $settings, 'undertaking', 'অঙ্গীকারনামা', $issueDate, $pdfFile, 'bn', null, $sessionYear);
    } catch (Throwable $exception) {
        error_log('Undertaking PDF failed: ' . $exception->getMessage());
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'PDF তৈরি করা যায়নি।';
    }
    exit;
}

$pageStyles = <<<'CSS'
@font-face {
  font-family: "Hind Siliguri";
  src: url("../../bmlhs/fonts/ttf/HindSiliguri-Regular.ttf") format("truetype");
  font-weight: 400;
  font-display: swap;
}
@font-face {
  font-family: "Hind Siliguri";
  src: url("../../bmlhs/fonts/ttf/HindSiliguri-Bold.ttf") format("truetype");
  font-weight: 700;
  font-display: swap;
}
@font-face {
  font-family: "Undertaking Digits";
  src: url("../../bmlhs/fonts/ttf/NotoSansBengali-Regular.ttf") format("truetype");
  font-weight: 400;
  font-display: swap;
  unicode-range: U+09E6-09EF;
}
@font-face {
  font-family: "Undertaking Digits";
  src: url("../../bmlhs/fonts/ttf/NotoSansBengali-Bold.ttf") format("truetype");
  font-weight: 700;
  font-display: swap;
  unicode-range: U+09E6-09EF;
}
@page { size: A4 portrait; margin: 0; }
.undertaking-sheet {
  width: 210mm;
  min-height: 297mm;
  margin: 0 auto 12px;
  padding: 12mm 18mm;
  box-sizing: border-box;
  background: #fff;
  color: #000;
  font-family: "Undertaking Digits", "Hind Siliguri", "Noto Sans Bengali", sans-serif;
  font-size: 11.5pt;
  line-height: 1.50;
  box-shadow: 0 12px 32px rgba(15,23,42,.12);
}
.undertaking-head { display:flex; justify-content:flex-end; margin-bottom:1mm; }
.undertaking-photo { width:24mm; height:30mm; object-fit:cover; border:1px solid #333; }
.undertaking-title { text-align:center; margin:4mm 0 3mm; font-size:18pt; font-weight:700; text-decoration:underline; }
.undertaking-sheet p { margin:0 0 1.8mm; text-align:justify; }
.undertaking-sheet ol { margin:1mm 0 2mm; padding-left:7mm; }
.undertaking-sheet li { margin-bottom:0.8mm; text-align:justify; }
.undertaking-subject { text-align:center; font-weight:700; }
.undertaking-date { text-align:right; }
.undertaking-signatures { display:grid; grid-template-columns:1fr 1fr; gap:18mm; margin-top:8mm; }
.undertaking-signatures > div { min-height:12mm; text-align:center; }
.undertaking-sign-line { width:70mm; max-width:100%; height:0; margin:0 auto 2mm; border-top:0.25mm solid #333; }
.undertaking-parent-meta { margin-top:2mm; line-height:1.8; text-align:left; }
@media screen and (max-width: 767.98px) {
  .undertaking-sheet {
    width: 100%;
    max-width: 100%;
    min-height: 0;
    height: auto;
    margin: 0 0 1rem;
    padding: 1rem;
    font-size: 1rem;
    overflow-wrap: anywhere;
  }
  .undertaking-title { margin: .75rem 0; font-size: 1.25rem; }
  .undertaking-signatures { gap: 1rem; margin-top: 2rem; }
  .undertaking-signatures > div { min-height: 4rem; }
}
@media print {
  html, body { margin:0 !important; padding:0 !important; background:#fff !important; }
  .no-print, .app-sidebar, .app-header, .app-footer { display:none !important; }
  .app-wrapper, .app-main, .app-content, .container-fluid { display:block !important; width:100% !important; max-width:none !important; margin:0 !important; padding:0 !important; }
  .undertaking-sheet { width:210mm !important; max-width:210mm !important; min-height:296mm !important; height:296mm !important; margin:0 !important; box-shadow:none !important; overflow:hidden; font-size:10.5pt; line-height:1.4; page-break-after:auto; break-after:auto; page-break-inside:avoid; break-inside:avoid-page; }
  .undertaking-sheet + .undertaking-sheet { page-break-before:always; break-before:page; }
}
CSS;

include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header no-print">
          <div class="container-fluid d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
              <h3 class="mb-0">অঙ্গীকার পত্র / Undertaking</h3>
              <p class="text-secondary mb-0">স্বতন্ত্র A4 অঙ্গীকার পত্র; QR code ও decorative certificate border নেই।</p>
            </div>
            <?php if ($students !== []): ?>
              <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-primary" type="button" onclick="window.print()">প্রিন্ট</button>
                <a class="btn btn-outline-success" href="<?= h('undertaking.php?' . http_build_query($pdfQuery)) ?>">PDF ডাউনলোড</a>
              </div>
            <?php endif; ?>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?php include __DIR__ . '/../includes/flash.php'; ?>
            <form method="get" class="card stat-card mb-3 no-print" data-student-filter data-sf-title="অঙ্গীকার পত্রের ফিল্টার">
              <div class="card-body">
                <input type="hidden" name="load" value="1">
                <div class="row g-2 align-items-end">
                  <div class="col-md-4">
                    <label class="form-label" for="filterSession">শিক্ষাবর্ষ</label>
                    <select class="form-select" name="session_year" id="filterSession">
                      <?php foreach ($sessionYears as $year): ?>
                        <option value="<?= h($year) ?>" <?= $sessionYear === $year ? 'selected' : '' ?>><?= h(bnDigits($year)) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-md-4">
                    <label class="form-label" for="filterClass">শ্রেণী</label>
                    <select class="form-select" name="cls" id="filterClass" required>
                      <option value="">শ্রেণী নির্বাচন করুন</option>
                      <?php foreach ($classes as $class): ?>
                        <option value="<?= (int) $class['id'] ?>" <?= $classId === (int) $class['id'] ? 'selected' : '' ?>><?= h($class['class_name_ban']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-md-4">
                    <label class="form-label" for="filterSection">শাখা</label>
                    <select class="form-select" name="sections" id="filterSection" required data-sf-sections>
                      <?= studentFilterSectionOptionsHtml($sections, $classId, $sectionId > 0 ? (string) $sectionId : '') ?>
                    </select>
                  </div>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-end mt-3">
                  <div class="flex-grow-1">
                    <label class="form-label" for="filterRoll">রোল (ঐচ্ছিক)</label>
                    <input class="form-control" name="cls_roll" id="filterRoll" value="<?= h($rollFilter) ?>" placeholder="যেমন: ১, ৫, ৮-১২">
                  </div>
                  <div class="flex-grow-1">
                    <label class="form-label" for="filterSearch">Search (Optional)</label>
                    <input class="form-control" name="q" id="filterSearch" value="<?= h($search) ?>" placeholder="Name, roll or mobile">
                  </div>
                  <button class="btn btn-outline-primary px-4" type="submit">ফিল্টার করুন</button>
                </div>
              </div>
            </form>
            <?php if (!$loadList): ?>
              <div class="card stat-card"><div class="card-body text-secondary">শিক্ষাবর্ষ, শ্রেণী ও শাখা নির্বাচন করে ফিল্টার করুন।</div></div>
            <?php elseif ($students === []): ?>
              <div class="card stat-card"><div class="card-body text-secondary">এই ফিল্টারে কোনো শিক্ষার্থী নেই।</div></div>
            <?php else: ?>
              <?php foreach ($students as $sheetStudent): ?>
                <?php
                  $studentName = trim((string) ($sheetStudent['name_ban'] ?? $sheetStudent['name_eng'] ?? ''));
                  $fatherName = trim((string) ($sheetStudent['fname_ban'] ?? '')) ?: trim((string) ($sheetStudent['fname_eng'] ?? ''));
                  $motherName = trim((string) ($sheetStudent['mname_ban'] ?? '')) ?: trim((string) ($sheetStudent['mname_eng'] ?? ''));
                  $className = trim((string) ($sheetStudent['class_name_ban'] ?? $sheetStudent['class_name'] ?? ''));
                  $sectionName = trim((string) ($sheetStudent['section_name_ban'] ?? $sheetStudent['section_name'] ?? ''));
                  $roll = trim((string) ($sheetStudent['cls_roll'] ?? ''));
                  $promotionClassName = undertakingPromotionClassName($className);
                  $promotionClassText = $promotionClassName !== '' ? $promotionClassName . ' শ্রেণিতে' : 'পরবর্তী শ্রেণিতে';
                  $addressParts = array_filter([
                    'গ্রাম: ' . trim((string) ($sheetStudent['village'] ?? '')),
                    'ডাকঘর: ' . trim((string) ($sheetStudent['post_office'] ?? '')),
                    'উপজেলা: ' . trim((string) ($sheetStudent['upazilla_bn'] ?? $sheetStudent['upazilla_en'] ?? '')),
                    'জেলা: ' . trim((string) ($sheetStudent['district_bn'] ?? $sheetStudent['district_en'] ?? '')),
                  ], static fn ($value) => trim(substr((string) $value, strpos((string) $value, ':') + 1)) !== '');
                ?>
                <article class="undertaking-sheet">
                  <div class="undertaking-head">
                    <?php if (!empty($sheetStudent['student_pic'])): ?>
                      <img class="undertaking-photo" src="<?= h(studentPhotoUrl($sheetStudent['student_pic'])) ?>" alt="<?= h($studentName) ?>">
                    <?php else: ?>
                      <div class="undertaking-photo"></div>
                    <?php endif; ?>
                  </div>
                  <div class="undertaking-title">অঙ্গীকারনামা</div>
                  <p class="undertaking-date">তারিখ: <?= h($issueDate) ?></p>
                  <p><strong>বরাবর</strong><br>প্রধান শিক্ষক<br><?= h($schoolHeading['name']) ?><br><?= h($schoolHeading['address']) ?>।</p>
                  <p class="undertaking-subject">বিষয়: শিক্ষার মানোন্নয়ন, নিয়মিত উপস্থিতি, শৃঙ্খলা রক্ষা, পরীক্ষায় কৃতকার্য হওয়ার এবং <?= h($promotionClassText) ?> প্রমোশনের সুযোগ লাভের অঙ্গীকারনামা।</p>
                  <p><strong>মহোদয়,</strong></p>
                  <p>সবিনয় নিবেদন এই যে, আমি <strong><?= h($studentName !== '' ? $studentName : '................................') ?></strong>, পিতার নাম: <strong><?= h($fatherName !== '' ? $fatherName : '................................') ?></strong>, মাতার নাম: <strong><?= h($motherName !== '' ? $motherName : '................................') ?></strong>, শ্রেণি: <strong><?= h($className !== '' ? $className : '........') ?></strong>, শাখা: <strong><?= h($sectionName !== '' ? $sectionName : '........') ?></strong>, রোল: <strong><?= h($roll !== '' ? bnDigits($roll) : '........') ?></strong>, <?= h($addressParts !== [] ? implode(', ', $addressParts) : 'গ্রাম: ........................, ডাকঘর: ........................, উপজেলা: ........................, জেলা: ........................') ?>—আপনার বিদ্যালয়ের একজন নিয়মিত শিক্ষার্থী। <?= h(bnDigits($sessionYear)) ?> সালের বার্ষিক পরীক্ষায় অকৃতকার্য হওয়ার পরিপ্রেক্ষিতে এই অসন্তোষজনক ফলাফলের সম্পূর্ণ দায় স্বীকার করে আমি এবং আমার অভিভাবক মানবিক বিবেচনায় <?= h($promotionClassText) ?> প্রমোশনের সুযোগ লাভের প্রত্যাশায় নিম্নলিখিত শর্তসমূহ অক্ষরে অক্ষরে পালনের দৃঢ় অঙ্গীকার করছি:</p>
                  <ol>
                    <li>প্রতিটি কার্যদিবসে নির্ধারিত সময়ে বিদ্যালয়ে উপস্থিত থাকব এবং পাঠদানে সার্বিক মনোযোগী হব।</li>
                    <li>যথাযথ কারণ দর্শিয়ে লিখিত আবেদন ও অভিভাবকের স্বাক্ষর ছাড়া কোনো অবস্থাতেই অনুপস্থিত থাকব না।</li>
                    <li>প্রধান শিক্ষক বা দায়িত্বপ্রাপ্ত শিক্ষকের পূর্বানুমতি ছাড়া শ্রেণিকক্ষ কিংবা বিদ্যালয় প্রাঙ্গণ ত্যাগ করব না।</li>
                    <li>সকল শ্রেণি পরীক্ষা, সাময়িক পরীক্ষা ও বার্ষিক পরীক্ষায় নিয়মিত অংশগ্রহণ করব এবং প্রতিটি বিষয়ে অবশ্যই উত্তীর্ণ হব।</li>
                    <li>বিদ্যালয়ে মোবাইল ফোন বা কোনো প্রকার ইলেকট্রনিক ডিভাইস আনব না এবং নির্ধারিত স্কুল ড্রেসসহ পরিপাটি অবস্থায় উপস্থিত থাকব।</li>
                    <li>শিক্ষক, কর্মচারী ও সহপাঠীদের সাথে সর্বদা শালীন আচরণ করব এবং কোনো প্রকার বিশৃঙ্খলা, বুলিং বা অসদাচরণে জড়াব না।</li>
                  </ol>
                  <p><strong>শাস্তিমূলক বিধান:</strong></p>
                  <p>উপর্যুক্ত শর্তসমূহের যে কোনো একটি ভঙ্গ করলে, পড়ালেখায় অবহেলা করলে, নিয়মিত উপস্থিত না থাকলে অথবা পরবর্তী পরীক্ষায় অকৃতকার্য হলে বিদ্যালয় কর্তৃপক্ষ কোনো প্রকার ওজর-আপত্তি বা অজুহাত আমলে না নিয়েই নাম কর্তন, ছাড়পত্র (TC) প্রদান, পরবর্তী শ্রেণিতে উন্নীত না করা কিংবা জরিমানাসহ যে কোনো কঠোরতম শাস্তিমূলক ব্যবস্থা গ্রহণ করতে পারবেন। এ বিষয়ে বিদ্যালয় কর্তৃপক্ষের সিদ্ধান্তই চূড়ান্ত বলে গণ্য হবে; আমরা তা বিনা শর্তে মেনে নিতে বাধ্য থাকব এবং কোনো প্রকার আপত্তি, সুপারিশ বা তদবির করব না।</p>
                  <p>আমরা এই অঙ্গীকারনামার প্রতিটি শর্ত পাঠ করে ও সম্পূর্ণরূপে অনুধাবন করে, সুস্থ মস্তিষ্কে, স্বেচ্ছায় এবং কারো প্ররোচনা ব্যতীত এতে স্বাক্ষর করলাম।</p>
                  <div class="undertaking-signatures">
                    <div>
                      <div class="undertaking-sign-line"></div>
                      <strong>শিক্ষার্থীর স্বাক্ষর</strong>
                    </div>
                    <div>
                      <div class="undertaking-sign-line"></div>
                      <strong>অভিভাবকের স্বাক্ষর</strong>
                      <div class="undertaking-parent-meta">সম্পর্ক: ................................<br>মোবাইল নম্বর: ................................</div>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
