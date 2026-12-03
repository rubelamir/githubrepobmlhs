<?php
$pageAssets = [];
$pageStylesheets = ['css/scholarship-list.css'];
$pageMeta = ['title' => 'বৃত্তি ও উপবৃত্তি', 'description' => 'ভবানীগঞ্জ বহুমুখী উচ্চ বিদ্যালয়ের বৃত্তি ও উপবৃত্তিপ্রাপ্ত শিক্ষার্থীদের তালিকা।'];
include('header.php');
include('navbar&marqueetag.php');

?>

<div style="min-height: 35vw;">
   <!-- =============== Page Header Section Start ============================= -->
   <section class="reg_section sweet-mini-section">
        <div class="bg-mini-overlay d-flex align-items-center">
            <div class="container">
                <div class="row">
                    <div class="col-md-12">
                        <h2>স্কলারশিপ</h2>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- =============== Page Header Section End =============================== -->
    <?php
    $sql = "SELECT s.cls_roll, cls.class_name_ban as cls, sections.section_name_ban, s.name_ban, s.fname_ban, s.mobile, s.student_pic FROM students_info s LEFT JOIN cls ON s.cls = cls.id LEFT JOIN sections ON s.sections = sections.id WHERE s.scholarship_stipend_info = 'scholarship' && s.status = '1' ORDER BY " . studentsListOrderSql('s', 'cls', 'sections');
    $query = mysqli_query($conn, $sql);
    $students = [];
    while ($query && ($row = mysqli_fetch_assoc($query))) {
        $students[] = $row;
    }
    $classNames = [];
    foreach ($students as $student) {
        $className = trim((string) ($student['cls'] ?? ''));
        if ($className !== '' && !in_array($className, $classNames, true)) {
            $classNames[] = $className;
        }
    }
    ?>
    <div class="container sch-list">
        <header class="sch-head">
            <h1 class="sch-title">বৃত্তি প্রাপ্ত ছাত্র/ছাত্রীর তালিকা</h1>
            <p class="sch-sub">বর্তমান শিক্ষাবর্ষে বৃত্তিপ্রাপ্ত শিক্ষার্থীদের তালিকা</p>
        </header>
        <?php if ($students !== []): ?>
        <div class="sch-toolbar no-print">
            <div class="sch-stat"><strong id="schCount"><?= h(english_to_bengali((string) count($students))) ?></strong><span>জন শিক্ষার্থী</span></div>
            <label class="sch-search">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" id="schSearch" placeholder="নাম, রোল বা মোবাইল দিয়ে খুঁজুন" aria-label="শিক্ষার্থী খুঁজুন" autocomplete="off">
            </label>
            <select id="schClass" class="sch-select" aria-label="শ্রেণী বাছাই">
                <option value="">সব শ্রেণী</option>
                <?php foreach ($classNames as $className): ?>
                <option value="<?= h($className) ?>"><?= h($className) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="sch-print" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i> প্রিন্ট</button>
        </div>
        <div class="sch-card">
            <div class="table-responsive">
                <table class="sch-table" id="schTable">
                    <thead>
                        <tr>
                            <th scope="col">ক্রম</th>
                            <th scope="col">ছবি</th>
                            <th scope="col">নাম</th>
                            <th scope="col">শ্রেণী</th>
                            <th scope="col">শাখা</th>
                            <th scope="col">রোল</th>
                            <th scope="col">পিতার নাম</th>
                            <th scope="col">মোবাইল</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $index => $row):
                            $name = (string) ($row['name_ban'] ?? '');
                            $mobile = english_to_bengali(publicStaffMobileDisplay((string) ($row['mobile'] ?? '')));
                            $roll = english_to_bengali((string) ($row['cls_roll'] ?? ''));
                            $search = mb_strtolower($name . ' ' . $roll . ' ' . $mobile . ' ' . ($row['cls_roll'] ?? '') . ' ' . ($row['mobile'] ?? ''), 'UTF-8');
                        ?>
                        <tr data-class="<?= h((string) ($row['cls'] ?? '')) ?>" data-search="<?= h($search) ?>">
                            <td data-label="ক্রম"><span class="sch-sl"><?= h(english_to_bengali((string) ($index + 1))) ?></span></td>
                            <td data-label="ছবি"><img src="<?= htmlspecialchars(studentPhotoUrl((string) ($row['student_pic'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" class="sch-photo" alt="<?= hText($name) ?>" width="56" height="56" loading="lazy" decoding="async"></td>
                            <td data-label="নাম" class="sch-name"><?= hText($name) ?></td>
                            <td data-label="শ্রেণী"><span class="sch-badge"><?= hText((string) ($row['cls'] ?? '')) ?></span></td>
                            <td data-label="শাখা"><?= hText((string) ($row['section_name_ban'] ?? '')) ?></td>
                            <td data-label="রোল"><?= h($roll) ?></td>
                            <td data-label="পিতার নাম"><?= hText((string) ($row['fname_ban'] ?? '')) ?></td>
                            <td data-label="মোবাইল"><?= h($mobile) ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <tr id="schEmpty" hidden><td colspan="8" class="sch-empty">কোনো শিক্ষার্থী পাওয়া যায়নি।</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <script>
        (function () {
            var search = document.getElementById('schSearch');
            var cls = document.getElementById('schClass');
            var rows = document.querySelectorAll('#schTable tbody tr[data-class]');
            var empty = document.getElementById('schEmpty');
            var count = document.getElementById('schCount');
            var digits = '০১২৩৪৫৬৭৮৯';
            function bn(n) { return String(n).replace(/\d/g, function (d) { return digits[d]; }); }
            function apply() {
                var q = search.value.trim().toLowerCase();
                var c = cls.value;
                var shown = 0;
                rows.forEach(function (row) {
                    var ok = (!c || row.dataset.class === c) && (!q || row.dataset.search.indexOf(q) !== -1);
                    row.hidden = !ok;
                    if (ok) {
                        shown++;
                        row.querySelector('.sch-sl').textContent = bn(shown);
                    }
                });
                empty.hidden = shown !== 0;
                count.textContent = bn(shown);
            }
            search.addEventListener('input', apply);
            cls.addEventListener('change', apply);
        })();
        </script>
        <?php else: ?>
        <div class="sch-card sch-empty-card">
            <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
            <p>বর্তমানে কোনো বৃত্তিপ্রাপ্ত শিক্ষার্থীর তথ্য নেই।</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- footer start -->
<?php include('footer.php');?>
<!-- footer close -->