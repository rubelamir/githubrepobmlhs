<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
requireAuthentication('../examples/login-v2.php');

$db = getDatabaseConnection();
if (tableExists($db, 'student_attendance')
    && tableExists($db, 'schema_migrations')
    && !schemaMigrationApplied($db, 'attendance_remarks_cleared_v1')
) {
    $db->exec('UPDATE student_attendance SET remarks = NULL WHERE remarks IS NOT NULL');
    recordSchemaMigration($db, 'attendance_remarks_cleared_v1');
}
$basePath = '../';
$pageTitle = 'Attendance | School Admin';
$date = (string) ($_GET['date'] ?? date('Y-m-d'));
$sessionYear = trim((string) ($_GET['session_year'] ?? date('Y')));
$classId = trim((string) ($_GET['cls'] ?? ''));
$sectionId = trim((string) ($_GET['sections'] ?? ''));
if ($sectionId === '0') {
    $sectionId = '';
}
$teacher = getAuthenticatedTeacher();
$seeAll = canViewAllAttendance($teacher);
$classes = classesForAttendance($db, $teacher, $sessionYear);

if (!$seeAll && $classId === '' && count($classes) === 1) {
    $classId = (string) (int) $classes[0]['id'];
}

$hasEntireClass = $seeAll;
if (!$seeAll && $classId !== '') {
    foreach (classTeacherAssignments($db, (string) ($teacher['teacher_mobile'] ?? ''), $sessionYear) as $row) {
        if ((int) $row['class_id'] === (int) $classId && (int) $row['section_id'] === 0) {
            $hasEntireClass = true;
            break;
        }
    }
}

$sections = $classId !== '' ? sectionsForAttendance($db, (int) $classId, $teacher, $sessionYear) : [];
$resolvedSection = studentFilterSectionId($sections, (int) $classId, (int) $sectionId);
$sectionId = $resolvedSection > 0 ? (string) $resolvedSection : '';
$filterNotice = isset($_GET['cls']) ? studentFilterSelectionNotice($sections, (int) $classId, $resolvedSection) : '';

$allowedClass = $filterNotice === '' && $classId !== '' && canTakeAttendanceForClass(
    $db,
    (int) $classId,
    $sectionId === '' ? 0 : (int) $sectionId,
    $sessionYear,
    $teacher
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $date = (string) ($_POST['attendance_date'] ?? date('Y-m-d'));
    $sessionYear = trim((string) ($_POST['session_year'] ?? ''));
    $classId = trim((string) ($_POST['cls'] ?? ''));
    $sectionId = trim((string) ($_POST['sections'] ?? ''));
    $query = http_build_query(['date' => $date, 'session_year' => $sessionYear, 'cls' => $classId, 'sections' => $sectionId]);
    try {
      $dateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
      $dateErrors = DateTimeImmutable::getLastErrors();
      if ($dateObject === false
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        || $dateObject->format('Y-m-d') !== $date
      ) {
        throw new RuntimeException('Enter a valid attendance date.');
      }
        if ($classId === '' || !canTakeAttendanceForClass($db, (int) $classId, $sectionId === '' ? 0 : (int) $sectionId, $sessionYear, $teacher)) {
            throw new RuntimeException('You can take attendance only for the class assigned to you as class teacher.');
        }
        $sql = 'SELECT id FROM students_info WHERE status = 1 AND cls = :cls';
        $params = ['cls' => (int) $classId];
        if ($sessionYear !== '') {
            $sql .= ' AND session_year = :session_year';
            $params['session_year'] = $sessionYear;
        }
        if ($sectionId !== '') {
            $sql .= ' AND sections = :sections';
            $params['sections'] = $sectionId;
        }
        $allowedStudents = [];
        foreach (fetchRows($db, $sql, $params) as $row) {
            $allowedStudents[(int) $row['id']] = true;
        }
        $marks = $_POST['status'] ?? [];
        if (!is_array($marks)) {
            $marks = [];
        }
        $statement = $db->prepare(
            'INSERT INTO student_attendance (student_id, attendance_date, status, remarks, marked_by)
             VALUES (:student_id, :attendance_date, :status, :remarks, :marked_by)
             ON DUPLICATE KEY UPDATE status = VALUES(status), remarks = VALUES(remarks), marked_by = VALUES(marked_by)'
        );
        $saved = 0;
        foreach ($marks as $studentRef => $status) {
            $studentId = idFromSignedRecordRef((string) $studentRef, 'student');
            if (!isset($allowedStudents[$studentId]) || !in_array($status, ['present', 'absent'], true)) {
                continue;
            }
            $statement->execute([
                'student_id' => $studentId,
                'attendance_date' => $date,
                'status' => $status,
                'remarks' => null,
                'marked_by' => (string) ($teacher['teacher_mobile'] ?? ''),
            ]);
            $saved++;
        }
        redirectWithMessage('attendance.php?' . $query, 'success', 'Attendance saved for ' . $saved . ' student(s) on ' . $date . '.');
    } catch (Throwable $exception) {
        redirectWithMessage('attendance.php?' . $query, 'danger', userFacingError($exception));
    }
}

$students = [];
if ($allowedClass) {
    $params = [];
    $sql = 'SELECT s.id, s.name_ban, s.name_eng, s.cls_roll, s.session_year, s.student_pic FROM students_info s'
        . studentsListJoinSql() . ' WHERE s.status = 1';
    if ($sessionYear !== '') {
        $sql .= ' AND s.session_year = :session_year';
        $params['session_year'] = $sessionYear;
    }
    $sql .= ' AND s.cls = :cls';
    $params['cls'] = (int) $classId;
    if ($sectionId !== '') {
        $sql .= ' AND s.sections = :sections';
        $params['sections'] = $sectionId;
    }
    $sql .= ' ORDER BY ' . studentsListOrderSql() . ' LIMIT 400';
    $students = fetchRows($db, $sql, $params);
}

$existing = [];
if ($students !== []) {
    $ids = implode(',', array_map(static fn ($row) => (int) $row['id'], $students));
    $rows = fetchRows($db, "SELECT student_id, status FROM student_attendance WHERE attendance_date = :d AND student_id IN ($ids)", ['d' => $date]);
    foreach ($rows as $row) {
        $existing[(int) $row['student_id']] = (string) $row['status'];
    }
}

$summary = ['present' => 0, 'absent' => 0];
foreach ($students as $student) {
    $current = (string) ($existing[(int) $student['id']] ?? '');
    if (isset($summary[$current])) {
        $summary[$current]++;
    }
}
$summary['unmarked'] = count($students) - $summary['present'] - $summary['absent'];

$pageStyles = <<<'CSS'
.att-toggle { display: inline-flex; gap: .45rem; }
.att-btn {
  display: inline-flex; align-items: center; justify-content: center;
  min-width: 5.25rem; height: 2.75rem; border-radius: .75rem;
  font-weight: 800; font-size: .95rem; cursor: pointer; user-select: none;
  border: 1.5px solid var(--bs-border-color); color: var(--bs-secondary-color);
  background: #fff; transition: background-color .18s ease, color .18s ease, border-color .18s ease, transform .12s ease, box-shadow .18s ease;
  -webkit-tap-highlight-color: transparent;
}
.att-btn:active { transform: scale(.96); }
.att-p { border-color: #198754; color: #198754; }
.att-a { border-color: #dc3545; color: #dc3545; }
.btn-check:checked + .att-p { background: #198754; color: #fff; box-shadow: 0 0 0 .2rem rgba(25,135,84,.18); }
.btn-check:checked + .att-a { background: #dc3545; color: #fff; box-shadow: 0 0 0 .2rem rgba(220,53,69,.18); }
.att-btn.is-selected.att-p { background:#198754; color:#fff; box-shadow:0 0 0 .2rem rgba(25,135,84,.18); }
.att-btn.is-selected.att-a { background:#dc3545; color:#fff; box-shadow:0 0 0 .2rem rgba(220,53,69,.18); }
.btn-check:focus-visible + .att-btn { outline: 2px solid var(--bs-primary); outline-offset: 2px; }
.attendance-filter { border: 0; border-radius: 1rem; box-shadow: 0 8px 28px rgba(27,59,45,.08); }
.attendance-filter .card-body { padding: 1rem; }
.attendance-summary-card { border: 0; border-radius: 1rem; box-shadow: 0 6px 20px rgba(27,59,45,.07); }
.attendance-summary-card .card-body { display:flex; align-items:center; justify-content:space-between; padding:.85rem 1rem; }
.attendance-summary-card strong { font-size:1.35rem; }
.attendance-summary-present { border-left:4px solid #198754; }
.attendance-summary-absent { border-left:4px solid #dc3545; }
.attendance-summary-unmarked { border-left:4px solid #6c757d; }
.attendance-list { border:0; border-radius:1rem; overflow:hidden; box-shadow:0 10px 32px rgba(27,59,45,.08); }
.attendance-list .card-header { background:#fff; padding:.85rem 1rem; }
.attendance-photo { width:50px; height:62px; object-fit:cover; border-radius:.65rem; border:1px solid #e5ece8; background:#f1f5f3; }
.attendance-mobile-list { display:none; }
.attendance-card { border:1px solid #e7ede9; border-radius:1rem; background:#fff; padding:.85rem; box-shadow:0 5px 16px rgba(27,59,45,.055); }
.attendance-card.is-present { border-color:rgba(25,135,84,.42); background:linear-gradient(135deg,#fff 65%,#edf8f1); }
.attendance-card.is-absent { border-color:rgba(220,53,69,.42); background:linear-gradient(135deg,#fff 65%,#fff1f1); }
.attendance-card-name { min-width:0; }
.attendance-card-name strong,.attendance-card-name span { display:block; }
.attendance-card-name strong { color:#1f2937 !important; line-height:1.35; }
.attendance-card-name .text-secondary { color:#58656f !important; }
.attendance-roll-badge {
  display:inline-flex !important; align-items:center; justify-content:center;
  flex:0 0 2.8rem; width:2.8rem; height:2.8rem; padding:0;
  border:0 !important; border-radius:50% !important;
  background:#e8f4ed !important; color:#176b45 !important;
  font-size:1.05rem; font-weight:800; line-height:1;
  box-shadow:inset 0 0 0 1px rgba(23,107,69,.18);
}
.attendance-table-roll { width:3.35rem; height:3.35rem; font-size:1.35rem; }
.attendance-card .att-toggle { width:100%; }
.attendance-card .att-toggle .att-btn { flex:1 1 0; }
.attendance-save-bar { margin:0 -.25rem -.25rem; padding:.75rem .25rem .25rem; }
@media screen and (max-width:767.98px), screen and (max-width:1024px) and (hover:none) and (pointer:coarse) {
  .app-content-header { padding:.85rem 0 .65rem; }
  .app-content-header h3 { font-size:1.25rem; }
  .app-content > .container-fluid { padding-right:.55rem; padding-left:.55rem; }
  .attendance-filter .card-body { row-gap:.7rem; }
  .attendance-filter [class*="col-"] { width:100%; }
  .attendance-filter .form-control,.attendance-filter .form-select { min-height:48px; }
  .attendance-summary-card .card-body { padding:.75rem; }
  .attendance-summary-card strong { font-size:1.2rem; }
  .attendance-desktop-table { display:none; }
  .attendance-mobile-list { display:grid; gap:.65rem; }
  .attendance-list .card-header { position:sticky; top:0; z-index:3; }
  .attendance-card { display:grid; grid-template-columns:58px minmax(0,1fr); gap:.7rem; align-items:center; }
  .attendance-card-status { grid-column:1/-1; }
  .attendance-card-status .att-toggle { display:grid; grid-template-columns:1fr 1fr; }
  .attendance-card-status .att-btn { width:100%; height:3.15rem; }
  .attendance-save-bar { position:fixed; left:.55rem; right:.55rem; bottom:0; z-index:5; padding:.65rem .55rem calc(.65rem + env(safe-area-inset-bottom)); border-radius:1rem 1rem 0 0; background:#fff; box-shadow:0 -8px 24px rgba(27,59,45,.12); }
  .attendance-save-bar .btn { min-height:48px; font-size:1rem; }
  .attendance-list { margin-bottom:4.75rem; }
}
CSS;
$pageScripts = [<<<'JS'
document.addEventListener('DOMContentLoaded', () => {
  const updateSummary = () => {
    let present = 0;
    let absent = 0;
    let unmarked = 0;
    const names = new Set();
    document.querySelectorAll('input[type="radio"][data-status]').forEach((input) => names.add(input.name));
    names.forEach((name) => {
      const group = Array.from(document.querySelectorAll('input[type="radio"][data-status]'))
        .filter((input) => input.name === name);
      const checked = group.find((input) => input.checked);
      if (!checked) unmarked++;
      else if (checked.value === 'present') present++;
      else if (checked.value === 'absent') absent++;
      group.forEach((input) => {
        if (input.nextElementSibling) {
          input.nextElementSibling.classList.toggle('is-selected', Boolean(checked) && input.value === checked.value);
        }
      });
    });
    document.querySelectorAll('.attendance-card').forEach((card) => {
      const checked = card.querySelector('input[type="radio"]:checked');
      card.classList.toggle('is-present', checked && checked.value === 'present');
      card.classList.toggle('is-absent', checked && checked.value === 'absent');
    });
    const presentCount = document.querySelector('[data-attendance-count="present"]');
    const absentCount = document.querySelector('[data-attendance-count="absent"]');
    const unmarkedCount = document.querySelector('[data-attendance-count="unmarked"]');
    if (presentCount) presentCount.textContent = present;
    if (absentCount) absentCount.textContent = absent;
    if (unmarkedCount) unmarkedCount.textContent = unmarked;
  };
  document.querySelectorAll('[data-mark-all]').forEach((button) => {
    button.addEventListener('click', () => {
      document.querySelectorAll('input[data-status="' + button.dataset.markAll + '"]').forEach((input) => { input.checked = true; });
      updateSummary();
    });
  });
  document.querySelectorAll('input[data-status]').forEach((input) => input.addEventListener('change', updateSummary));
  const search = document.querySelector('[data-attendance-search]');
  if (search) {
    const normalize = (value) => String(value)
      .replace(/[০-৯]/g, (digit) => String('০১২৩৪৫৬৭৮৯'.indexOf(digit)))
      .replace(/[٠-٩]/g, (digit) => String('٠١٢٣٤٥٦٧٨٩'.indexOf(digit)))
      .toLocaleLowerCase();
    search.addEventListener('input', () => {
      const query = normalize(search.value.trim());
      document.querySelectorAll('.attendance-card, .attendance-desktop-table tbody tr:not(.sf-no-match)').forEach((row) => {
        row.hidden = query !== '' && !normalize(row.textContent).includes(query);
      });
    });
  }
  updateSummary();
});
JS];

include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header">
          <div class="container-fluid">
            <h3 class="mb-0">হাজিরা / Attendance</h3>
            <p class="text-secondary mb-0">
              <?php if ($seeAll): ?>
                Mark a class for a date. Use bulk buttons, then save.
              <?php else: ?>
                You can mark attendance only for the class assigned to you as class teacher.
              <?php endif; ?>
            </p>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?php include __DIR__ . '/../includes/flash.php'; ?>
            <?php if (!$seeAll && $classes === []): ?>
              <div class="alert alert-warning">You are not assigned as a class teacher for this session. Ask the Head Teacher to appoint you under Class teachers.</div>
            <?php endif; ?>
            <form method="get" class="card stat-card mb-3 attendance-filter" data-student-filter data-sf-title="হাজিরার শ্রেণী নির্বাচন"<?= $allowedClass ? ' data-sf-result-count="' . count($students) . '"' : '' ?>>
              <div class="card-body row g-2 align-items-end">
                <div class="col-md-2"><label class="form-label" for="filterDate">তারিখ</label><input class="form-control" type="date" name="date" id="filterDate" value="<?= h($date) ?>"></div>
                <div class="col-md-2"><label class="form-label" for="filterSession">শিক্ষাবর্ষ</label><input class="form-control" name="session_year" id="filterSession" value="<?= h($sessionYear) ?>" inputmode="numeric"></div>
                <div class="col-md-3">
                  <label class="form-label">শ্রেণী</label>
                  <select class="form-select" name="cls" id="filterClass" required>
                    <option value="">শ্রেণী নির্বাচন করুন</option>
                    <?php foreach ($classes as $class): ?>
                      <option value="<?= (int) $class['id'] ?>" <?= $classId === (string) $class['id'] ? 'selected' : '' ?>><?= h((string) ($class['class_name_ban'] ?: $class['class_name'])) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-3">
                  <label class="form-label">শাখা</label>
                  <select class="form-select" name="sections" id="filterSection" required data-sf-sections="for=attendance">
                    <?= studentFilterSectionOptionsHtml($sections, (int) $classId, $sectionId) ?>
                  </select>
                </div>
                <div class="col-md-2"><button class="btn btn-primary w-100" style="min-height:48px"><i class="bi bi-search me-1"></i> দেখুন</button></div>
              </div>
            </form>
            <?php if ($filterNotice !== ''): ?>
              <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1"></i><?= h($filterNotice) ?></div>
            <?php endif; ?>
            <div class="row g-2 mb-3">
              <div class="col-4"><div class="card attendance-summary-card attendance-summary-present"><div class="card-body"><span>উপস্থিত</span><strong data-attendance-count="present"><?= (int) $summary['present'] ?></strong></div></div></div>
              <div class="col-4"><div class="card attendance-summary-card attendance-summary-absent"><div class="card-body"><span>অনুপস্থিত</span><strong data-attendance-count="absent"><?= (int) $summary['absent'] ?></strong></div></div></div>
              <div class="col-4"><div class="card attendance-summary-card attendance-summary-unmarked"><div class="card-body"><span>বাকি</span><strong data-attendance-count="unmarked"><?= (int) $summary['unmarked'] ?></strong></div></div></div>
            </div>
            <form method="post" class="card attendance-list">
              <?= csrfField() ?>
              <input type="hidden" name="attendance_date" value="<?= h($date) ?>">
              <input type="hidden" name="session_year" value="<?= h($sessionYear) ?>">
              <input type="hidden" name="cls" value="<?= h($classId) ?>">
              <input type="hidden" name="sections" value="<?= h($sectionId) ?>">
              <div class="card-header d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-success" data-mark-all="present"><i class="bi bi-check2-all me-1"></i>সবাই উপস্থিত</button>
                <button type="button" class="btn btn-sm btn-outline-danger" data-mark-all="absent"><i class="bi bi-x-lg me-1"></i>সবাই অনুপস্থিত</button>
                <input class="form-control form-control-sm ms-md-auto" style="max-width:22rem;min-height:42px" type="search" data-attendance-search placeholder="নাম বা রোল দিয়ে খুঁজুন" aria-label="নাম বা রোল দিয়ে খুঁজুন">
              </div>
              <div class="table-responsive attendance-desktop-table">
                <table class="table align-middle mb-0">
                  <thead><tr><th>রোল</th><th>শিক্ষার্থী</th><th class="text-center">হাজিরা</th></tr></thead>
                  <tbody>
                    <?php foreach ($students as $student): ?>
                      <?php
                        $studentRef = signedRecordRef((int) $student['id'], 'student');
                        $current = (string) ($existing[(int) $student['id']] ?? '');
                      ?>
                      <tr>
                        <td><span class="attendance-roll-badge attendance-table-roll"><?= h(bnDigits((string) $student['cls_roll'])) ?></span></td>
                        <td>
                          <div class="d-flex align-items-center gap-2">
                            <img class="attendance-photo" src="<?= h(studentPhotoUrl((string) ($student['student_pic'] ?? ''))) ?>" alt="<?= h((string) $student['name_ban']) ?>" loading="lazy" decoding="async">
                            <div><strong><?= h((string) $student['name_ban']) ?></strong><div class="small text-secondary"><?= h((string) $student['name_eng']) ?></div></div>
                          </div>
                        </td>
                        <td class="text-center text-nowrap">
                          <div class="att-toggle" role="group" aria-label="হাজিরা" data-attendance-student>
                            <input class="btn-check" type="radio" id="p-<?= h($studentRef) ?>" data-status="present" name="status[<?= h($studentRef) ?>]" value="present" <?= $current === 'present' ? 'checked' : '' ?>>
                            <label class="att-btn att-p" for="p-<?= h($studentRef) ?>" title="উপস্থিত"><i class="bi bi-check-circle me-1"></i>উপস্থিত</label>
                            <input class="btn-check" type="radio" id="a-<?= h($studentRef) ?>" data-status="absent" name="status[<?= h($studentRef) ?>]" value="absent" <?= $current === 'absent' ? 'checked' : '' ?>>
                            <label class="att-btn att-a" for="a-<?= h($studentRef) ?>" title="অনুপস্থিত"><i class="bi bi-x-circle me-1"></i>অনুপস্থিত</label>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if ($students === []): ?><tr><td colspan="3" class="text-center text-secondary py-4">শ্রেণী ও শাখা নির্বাচন করে দেখুন চাপুন।</td></tr><?php endif; ?>
                  </tbody>
                </table>
              </div>
              <div class="attendance-mobile-list p-3">
                <?php foreach ($students as $student): ?>
                  <?php
                    $studentRef = signedRecordRef((int) $student['id'], 'student');
                    $current = (string) ($existing[(int) $student['id']] ?? '');
                  ?>
                  <article class="attendance-card<?= $current === 'present' ? ' is-present' : ($current === 'absent' ? ' is-absent' : '') ?>" data-attendance-student>
                    <img class="attendance-photo" src="<?= h(studentPhotoUrl((string) ($student['student_pic'] ?? ''))) ?>" alt="<?= h((string) $student['name_ban']) ?>" loading="lazy" decoding="async">
                    <div class="attendance-card-name">
                      <div class="d-flex justify-content-between gap-2">
                        <strong><?= h((string) $student['name_ban']) ?></strong>
                        <span class="attendance-roll-badge"><?= h(bnDigits((string) $student['cls_roll'])) ?></span>
                      </div>
                      <?php if (trim((string) $student['name_eng']) !== ''): ?><span class="small text-secondary"><?= h((string) $student['name_eng']) ?></span><?php endif; ?>
                    </div>
                    <div class="attendance-card-status">
                      <div class="att-toggle" role="group" aria-label="হাজিরা">
                        <input class="btn-check" type="radio" id="mp-<?= h($studentRef) ?>" data-status="present" name="status[<?= h($studentRef) ?>]" value="present" <?= $current === 'present' ? 'checked' : '' ?>>
                        <label class="att-btn att-p" for="mp-<?= h($studentRef) ?>"><i class="bi bi-check-circle me-1"></i>উপস্থিত</label>
                        <input class="btn-check" type="radio" id="ma-<?= h($studentRef) ?>" data-status="absent" name="status[<?= h($studentRef) ?>]" value="absent" <?= $current === 'absent' ? 'checked' : '' ?>>
                        <label class="att-btn att-a" for="ma-<?= h($studentRef) ?>"><i class="bi bi-x-circle me-1"></i>অনুপস্থিত</label>
                      </div>
                    </div>
                  </article>
                <?php endforeach; ?>
                <?php if ($students === []): ?><div class="text-center text-secondary py-4">শ্রেণী ও শাখা নির্বাচন করে দেখুন চাপুন।</div><?php endif; ?>
              </div>
              <div class="card-footer attendance-save-bar"><button class="btn btn-success w-100" <?= $students === [] ? 'disabled' : '' ?>><i class="bi bi-cloud-check me-1"></i>হাজিরা সংরক্ষণ করুন</button></div>
            </form>
          </div>
        </div>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
