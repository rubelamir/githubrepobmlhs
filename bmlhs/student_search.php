<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/site.php';

function studentSearchRow(array $student, string $query): array
{
    $dash = static fn (string $v): string => $v !== '' ? $v : '—';
    $mobile = publicStaffMobileDisplay((string) ($student['mobile'] ?? ''));
    return [
        'photo' => studentPhotoUrl((string) ($student['student_pic'] ?? '')),
        'class' => $dash(publicStudentClassLabel($student)),
        'section' => $dash(publicStudentSectionLabel($student)),
        'roll' => publicHasDisplayValue($student['cls_roll'] ?? '') ? bnDigits((string) $student['cls_roll']) : '—',
        'name' => $dash(publicStudentDisplayName($student)),
        'father' => $dash(trim((string) ($student['fname_ban'] ?: $student['fname_eng'] ?? ''))),
        'mother' => $dash(trim((string) ($student['mname_ban'] ?: $student['mname_eng'] ?? ''))),
        'mobile' => $mobile !== '' ? bnDigits($mobile) : '—',
        'url' => publicStudentProfileUrl((int) $student['id'], $query),
    ];
}

$db = publicDatabase();
$searchQuery = publicStudentSearchQuery((string) ($_GET['q'] ?? ''));

if (isset($_GET['check'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode(['found' => publicStudentSearchExists($db, $searchQuery)], JSON_UNESCAPED_UNICODE);
    exit;
}

if (isset($_GET['live'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    $rows = [];
    if ($searchQuery !== '') {
        foreach (searchPublicStudents($db, $searchQuery) as $student) {
            $rows[] = studentSearchRow($student, $searchQuery);
        }
    }
    echo json_encode(['rows' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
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
            <form class="school-student-search-form" id="resultStudentSearch" action="student_search" method="get" role="search" data-live-url="student_search">
                <label class="visually-hidden" for="resultStudentSearchInput">ছাত্র-ছাত্রীর তথ্য খুজুন</label>
                <div class="school-home-search-field">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input class="school-home-search-input" type="search" id="resultStudentSearchInput" name="q" value="<?= h($searchQuery) ?>" placeholder="নাম, রোল, পিতা/মাতা বা মোবাইল" maxlength="120" autocomplete="off" enterkeyhint="search" aria-controls="resultStudentTable" autofocus>
                </div>
            </form>
        </div>

        <p class="school-student-search-meta" id="resultStudentCount" role="status" aria-live="polite"><?= $searchQuery === '' ? 'খুঁজতে নাম, রোল, পিতা/মাতার নাম বা মোবাইল নম্বর লিখুন' : 'এর সাথে মিলেছে ' . h(bnDigits((string) count($students))) . ' জন ছাত্র-ছাত্রী' ?></p>

        <div class="school-student-search-table-wrap">
            <table class="table school-student-search-table align-middle mb-0" id="resultStudentTable">
                <thead>
                    <tr>
                        <th>ছবি</th>
                        <th>শ্রেণী</th>
                        <th>শাখা</th>
                        <th>রোল</th>
                        <th>নাম</th>
                        <th>পিতার নাম</th>
                        <th>মাতার নাম</th>
                        <th>মোবাইল নম্বর</th>
                        <th>View</th>
                    </tr>
                </thead>
                <tbody id="resultStudentBody">
                    <?php foreach ($students as $student): $row = studentSearchRow($student, $searchQuery); ?>
                    <tr>
                        <td><img class="school-search-photo" src="<?= h($row['photo']) ?>" alt="<?= h($row['name']) ?>" width="44" height="54" loading="lazy" onerror="this.classList.add('is-broken')"></td>
                        <td><?= h($row['class']) ?></td>
                        <td><?= h($row['section']) ?></td>
                        <td><?= h($row['roll']) ?></td>
                        <td><?= h($row['name']) ?></td>
                        <td><?= h($row['father']) ?></td>
                        <td><?= h($row['mother']) ?></td>
                        <td><?= h($row['mobile']) ?></td>
                        <td><a class="school-search-view" href="<?= h($row['url']) ?>">View</a></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php $keepDocumentOpen = true; include 'footer.php'; ?>
<script src="js/student-search-live.js?v=<?= (int) @filemtime(__DIR__ . '/js/student-search-live.js') ?>"></script>
</body>
</html>
