<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/site.php';

$db = publicDatabase();
$searchQuery = publicStudentSearchQuery((string) ($_GET['q'] ?? ''));

if (isset($_GET['check'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode(['found' => publicStudentSearchExists($db, $searchQuery)], JSON_UNESCAPED_UNICODE);
    exit;
}

if (isset($_GET['suggest'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    $suggestions = [];
    if (mb_strlen($searchQuery, 'UTF-8') >= 2) {
        foreach (searchPublicStudents($db, $searchQuery, 5) as $student) {
            $suggestions[] = [
                'id' => (int) $student['id'],
                'name' => publicStudentDisplayName($student),
                'class' => publicStudentClassLabel($student),
                'section' => publicStudentSectionLabel($student),
                'roll' => publicHasDisplayValue($student['cls_roll'] ?? '') ? bnDigits((string) $student['cls_roll']) : '',
                'url' => publicStudentProfileUrl((int) $student['id'], $searchQuery),
            ];
        }
    }
    echo json_encode(['items' => $suggestions], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$students = $searchQuery !== '' ? searchPublicStudents($db, $searchQuery) : [];
if ($students === []) {
    header('Location: ./?search=empty#student-search', true, 303);
    exit;
}

$pageAssets = [];
$pageMeta = [
    'title' => 'সার্চ ফলাফল',
    'description' => 'ছাত্র-ছাত্রীর তথ্য অনুসন্ধানের ফলাফল',
];
include 'header.php';
include 'navbar&marqueetag.php';

$resultCount = count($students);
?>
<?php schoolPageHero('সার্চ ফলাফল', 'নাম, রোল, পিতা/মাতার নাম বা মোবাইল দিয়ে খুঁজে পাওয়া ছাত্র-ছাত্রী'); ?>

<div class="school-student-search">
    <div class="container py-4 py-lg-5">
        <div class="school-student-search-toolbar">
            <a class="school-staff-back" href="./#student-search">← হোমে ফিরুন</a>
            <form class="school-student-search-form" id="resultStudentSearch" action="student_search" method="get" role="search">
                <label class="visually-hidden" for="resultStudentSearchInput">ছাত্র-ছাত্রীর তথ্য খুজুন</label>
                <div class="school-home-search-field">
                <input class="school-home-search-input" type="search" id="resultStudentSearchInput" name="q" value="<?= h($searchQuery) ?>" placeholder="নাম, রোল, পিতা/মাতা বা মোবাইল" maxlength="120" autocomplete="off" enterkeyhint="search" aria-autocomplete="list" aria-controls="resultStudentSuggest" aria-describedby="resultStudentSearchMessage">
                </div>
                <div class="school-suggest" id="resultStudentSuggest" hidden role="listbox" aria-label="সার্চ সাজেশন"></div>
                <button class="school-home-search-btn" type="submit">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <span>Search</span>
                </button>
            </form>
            <p class="school-student-search-message" id="resultStudentSearchMessage" role="status" aria-live="polite" hidden></p>
        </div>

        <div class="school-ssr-summary">
            <p class="school-ssr-count mb-0">
                <span class="school-ssr-count-num"><?= h(bnDigits((string) $resultCount)) ?></span>
                <span>জন ছাত্র-ছাত্রী পাওয়া গেছে</span>
            </p>
            <p class="school-ssr-query mb-0"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> <?= h($searchQuery) ?></p>
        </div>

        <div class="school-ssr-grid">
            <?php foreach ($students as $student):
                $name = publicStudentDisplayName($student);
                $class = publicStudentClassLabel($student);
                $section = publicStudentSectionLabel($student);
                $roll = publicHasDisplayValue($student['cls_roll'] ?? '') ? bnDigits((string) $student['cls_roll']) : '';
                $father = trim((string) ($student['fname_ban'] ?: $student['fname_eng'] ?? ''));
                $mother = trim((string) ($student['mname_ban'] ?: $student['mname_eng'] ?? ''));
                $birth = publicStaffDate($student['birth_date'] ?? null);
                $mobile = publicStaffMobileDisplay((string) ($student['mobile'] ?? ''));
                $details = [
                    'পিতার নাম' => $father,
                    'মাতার নাম' => $mother,
                    'জন্ম তারিখ' => $birth !== '' ? bnDigits($birth) : '',
                    'মোবাইল নম্বর' => $mobile !== '' ? bnDigits($mobile) : '',
                ];
                $profileUrl = publicStudentProfileUrl((int) $student['id'], $searchQuery);
            ?>
            <article class="school-ssr-card">
                <header class="school-ssr-card-head">
                    <span class="school-ssr-roll" title="রোল">
                        <small>রোল</small>
                        <strong><?= h($roll !== '' ? $roll : '—') ?></strong>
                    </span>
                    <div class="school-ssr-id">
                        <h3 class="school-ssr-name"><?= h($name !== '' ? $name : '—') ?></h3>
                        <div class="school-ssr-tags">
                            <?php if ($class !== ''): ?><span class="school-ssr-tag">শ্রেণী: <?= h($class) ?></span><?php endif; ?>
                            <?php if ($section !== ''): ?><span class="school-ssr-tag">শাখা: <?= h($section) ?></span><?php endif; ?>
                        </div>
                    </div>
                </header>
                <dl class="school-ssr-details">
                    <?php foreach ($details as $label => $value): ?>
                    <div><dt><?= h($label) ?></dt><dd><?= h($value !== '' ? $value : '—') ?></dd></div>
                    <?php endforeach; ?>
                </dl>
                <a class="school-search-view school-ssr-view" href="<?= h($profileUrl) ?>">বিস্তারিত দেখুন <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </article>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php $keepDocumentOpen = true; include 'footer.php'; ?>
<script src="js/school-home-ui.js?v=<?= (int) @filemtime(__DIR__ . '/js/school-home-ui.js') ?>"></script>
</body>
</html>
