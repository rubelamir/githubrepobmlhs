<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../shared/subject-assignment.php';
requireAuthentication('../examples/login-v2.php');

$db = getDatabaseConnection();
$teacher = getAuthenticatedTeacher();
$basePath = '../';
$pageTitle = 'শিক্ষার্থীর বিষয় | School Admin';
$sessionYear = trim((string) ($_REQUEST['session_year'] ?? date('Y')));
if (preg_match('/^\d{4}$/', $sessionYear) !== 1) {
    $sessionYear = (string) date('Y');
}
$classNumbers = subjectClassNumbers($db);
$classes = array_values(array_filter(schoolClasses($db), static fn (array $c): bool => isset($classNumbers[(int) $c['id']])));
$classId = (int) ($_REQUEST['cls'] ?? 0);
if (!isset($classNumbers[$classId])) {
    $classId = 0;
}
$classNumber = $classNumbers[$classId] ?? 0;
$sections = ($classId > 0 && subjectRuleHasSection($classNumber)) ? schoolSections($db, $classId) : [];
$sectionId = (int) ($_REQUEST['sections'] ?? 0);
if (subjectRuleHasSection($classNumber) && $sectionId === 0 && $sections !== []) {
    $sectionId = (int) $sections[0]['id'];
}
$studentId = (int) ($_REQUEST['student'] ?? 0);
$listUrl = 'subject-assignment.php?' . http_build_query(['session_year' => $sessionYear, 'cls' => $classId, 'sections' => $sectionId]);

$students = $classId > 0 ? classSectionStudents($db, $classId, subjectRuleHasSection($classNumber) ? $sectionId : 0, $sessionYear) : [];
$student = null;
foreach ($students as $row) {
    if ((int) $row['id'] === $studentId) {
        $student = $row;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if ($student === null) {
            throw new RuntimeException('শিক্ষার্থী পাওয়া যায়নি।');
        }
        $religion = (string) ($student['religion'] ?? '');
        $targetSection = subjectRuleHasSection($classNumber) ? (int) ($_POST['division'] ?? $sectionId) : 0;
        if (subjectRuleHasSection($classNumber)) {
            $valid = array_map(static fn (array $s): int => (int) $s['id'], $sections);
            if (!in_array($targetSection, $valid, true)) {
                throw new RuntimeException('বিভাগ সঠিক নয়।');
            }
        }
        $offerings = subjectOfferingsLoad($db, $sessionYear, $classId, subjectOfferingSectionKey($classNumber, $targetSection));
        $assignments = subjectRuleAutoAssignments($offerings, $religion);
        $byId = [];
        foreach ($offerings as $offering) {
            $byId[(int) $offering['id'] . '|' . $offering['rule_type']] = $offering;
        }
        foreach ((array) ($_POST['pick'] ?? []) as $group => $subjectId) {
            $offering = $byId[(int) $subjectId . '|pick_one'] ?? null;
            if ($offering === null || (string) $offering['rule_group'] !== (string) $group) {
                throw new RuntimeException('নির্বাচিত বিষয় এই তালিকার নয়।');
            }
            $assignments[] = ['id' => (int) $subjectId, 'role' => 'pick_one', 'group' => (string) $group, 'name' => (string) $offering['name']];
        }
        $fourthId = (int) ($_POST['fourth'] ?? 0);
        if ($fourthId > 0) {
            $offering = $byId[$fourthId . '|fourth'] ?? null;
            if ($offering === null) {
                throw new RuntimeException('৪র্থ বিষয় এই তালিকার নয়।');
            }
            $assignments[] = ['id' => $fourthId, 'role' => 'fourth', 'group' => '', 'name' => (string) $offering['name']];
        }
        $db->beginTransaction();
        if (subjectRuleHasSection($classNumber) && $targetSection !== $sectionId) {
            $roll = (string) $student['cls_roll'];
            assertActiveStudentRollAvailable($db, $classId, $sessionYear, (string) $targetSection, $roll, $studentId);
            completeStudentEnrollmentPeriod($db, $studentId, $sessionYear, $classId, $sectionId, $roll, 'completed', 'Division changed');
            $db->prepare('UPDATE students_info SET sections = :section WHERE id = :id')->execute(['section' => (string) $targetSection, 'id' => $studentId]);
            openStudentEnrollmentPeriod($db, $studentId, $sessionYear, $classId, $targetSection, $roll, 'division_change');
            writeAuditLog($db, 'division_change', 'student', $studentId, "section {$sectionId} -> {$targetSection}, session {$sessionYear}");
        }
        subjectAssignmentsStore($db, $studentId, $sessionYear, $classId, $targetSection, $classNumber, $religion, $assignments, 'manual');
        $db->commit();
        writeAuditLog($db, 'save', 'student_subject_assignments', $studentId, "session {$sessionYear} class {$classId}");
        redirectWithMessage($listUrl, 'success', 'বিষয় সেভ হয়েছে।');
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        redirectWithMessage($listUrl . '&student=' . $studentId, 'danger', userFacingError($exception));
    }
}

$sectionKey = subjectOfferingSectionKey($classNumber, $sectionId);
$offerings = $classId > 0 ? subjectOfferingsLoad($db, $sessionYear, $classId, $sectionKey) : [];
$status = [];
if ($student === null && $offerings !== []) {
    foreach ($students as $row) {
        $current = subjectAssignmentsEffective($db, (int) $row['id'], $sessionYear, $classId, $offerings, (string) ($row['religion'] ?? ''));
        $complete = subjectRuleValidate($offerings, $current, (string) ($row['religion'] ?? '')) === [];
        $status[(int) $row['id']] = [$complete ? '' : 'incomplete', $current];
    }
}

// Editing form: division may be previewed before saving (9-10 only).
$editDivision = $sectionId;
$editOfferings = $offerings;
$editCurrent = [];
if ($student !== null) {
    $editDivision = subjectRuleHasSection($classNumber) ? (int) ($_GET['division'] ?? $sectionId) : 0;
    $editOfferings = subjectOfferingsLoad($db, $sessionYear, $classId, subjectOfferingSectionKey($classNumber, $editDivision));
    $editCurrent = subjectAssignmentsEffective($db, $studentId, $sessionYear, $classId, $offerings, (string) ($student['religion'] ?? ''));
}
$chosenNames = [];
foreach ($editCurrent as $a) {
    $chosenNames[$a['role'] . '|' . subjectRuleNormalizeName((string) $a['name'])] = true;
}

include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header">
          <div class="container-fluid">
            <h3 class="mb-0">শিক্ষার্থীর বিষয় ও বিভাগ</h3>
            <p class="text-secondary mb-0">শিক্ষাবর্ষ অনুযায়ী প্রতি শিক্ষার্থীর বিষয়। পুরোনো বছরের তথ্য বদলায় না। বিষয় তালিকা <a href="subject-offerings.php?<?= h(http_build_query(['session_year' => $sessionYear, 'cls' => $classId, 'sections' => $sectionId])) ?>">বিষয় নির্ধারণ</a> পাতায় ঠিক করুন।</p>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?php include __DIR__ . '/../includes/flash.php'; ?>
            <form method="get" class="card stat-card mb-3">
              <div class="card-body row g-2 align-items-end">
                <div class="col-6 col-md-3">
                  <label class="form-label">শিক্ষাবর্ষ</label>
                  <input class="form-control" name="session_year" value="<?= h($sessionYear) ?>" inputmode="numeric" maxlength="4">
                </div>
                <div class="col-6 col-md-3">
                  <label class="form-label">শ্রেণি</label>
                  <select class="form-select" name="cls" onchange="this.form.submit()">
                    <option value="">নির্বাচন করুন</option>
                    <?php foreach ($classes as $class): ?>
                      <option value="<?= (int) $class['id'] ?>" <?= $classId === (int) $class['id'] ? 'selected' : '' ?>><?= h((string) ($class['class_name_ban'] ?: $class['class_name'])) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <?php if ($sections !== []): ?>
                  <div class="col-8 col-md-4">
                    <label class="form-label">বিভাগ</label>
                    <select class="form-select" name="sections" onchange="this.form.submit()">
                      <?php foreach ($sections as $section): ?>
                        <option value="<?= (int) $section['id'] ?>" <?= $sectionId === (int) $section['id'] ? 'selected' : '' ?>><?= h((string) ($section['section_name_ban'] ?: $section['section_name'])) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                <?php endif; ?>
                <div class="col-4 col-md-2"><button class="btn btn-outline-primary w-100">দেখুন</button></div>
              </div>
            </form>

            <?php if ($classId < 1): ?>
              <div class="alert alert-info">শিক্ষাবর্ষ ও শ্রেণি বেছে নিন।</div>
            <?php elseif ($offerings === []): ?>
              <div class="alert alert-warning"><?= h($sessionYear) ?> শিক্ষাবর্ষের বিষয় তালিকা তৈরি হয়নি। আগে <a href="subject-offerings.php?<?= h(http_build_query(['session_year' => $sessionYear, 'cls' => $classId, 'sections' => $sectionId])) ?>">বিষয় নির্ধারণ</a> করুন।</div>
            <?php elseif ($student === null): ?>
              <div class="card stat-card">
                <div class="card-body">
                  <?php if ($students === []): ?>
                    <p class="text-secondary mb-0">এই শ্রেণি/বিভাগে ভর্তি শিক্ষার্থী নেই।</p>
                  <?php else: ?>
                    <div class="table-responsive">
                      <table class="table table-sm align-middle">
                        <thead><tr><th>রোল</th><th>নাম</th><th>বিষয়</th><th>অবস্থা</th><th></th></tr></thead>
                        <tbody>
                          <?php foreach ($students as $row): ?>
                            <?php [$state, $current] = $status[(int) $row['id']]; ?>
                            <tr>
                              <td><?= h((string) $row['cls_roll']) ?></td>
                              <td><?= h((string) ($row['name_ban'] ?: $row['name_eng'])) ?></td>
                              <td class="small"><?= h(implode(', ', array_column(array_filter($current, static fn (array $a): bool => in_array($a['role'], ['pick_one', 'fourth', 'religion'], true)), 'name'))) ?></td>
                              <td><?= $state === '' ? '<span class="badge text-bg-success">সম্পূর্ণ</span>' : '<span class="badge text-bg-warning">অসম্পূর্ণ</span>' ?></td>
                              <td><a class="btn btn-sm btn-outline-primary" href="<?= h($listUrl . '&student=' . (int) $row['id']) ?>">সম্পাদনা</a></td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            <?php else: ?>
              <?php
                $groups = [];
                $fourths = [];
                $fixed = [];
                foreach ($editOfferings as $o) {
                    if ($o['rule_type'] === 'pick_one') {
                        $groups[(string) $o['rule_group']][] = $o;
                    } elseif ($o['rule_type'] === 'fourth') {
                        $fourths[] = $o;
                    } elseif ($o['rule_type'] === 'religion') {
                        if (subjectRuleReligionMatches((string) $o['religion'], (string) ($student['religion'] ?? ''))) {
                            $fixed[] = $o;
                        }
                    } else {
                        $fixed[] = $o;
                    }
                }
              ?>
              <div class="card stat-card">
                <div class="card-body">
                  <h5><?= h((string) $student['cls_roll']) ?> — <?= h((string) ($student['name_ban'] ?: $student['name_eng'])) ?> <small class="text-secondary">(<?= h((string) ($student['religion'] ?? 'ধর্ম নেই')) ?>)</small></h5>
                  <?php if (subjectRuleHasSection($classNumber)): ?>
                    <form method="get" class="row g-2 mb-3">
                      <input type="hidden" name="session_year" value="<?= h($sessionYear) ?>">
                      <input type="hidden" name="cls" value="<?= $classId ?>">
                      <input type="hidden" name="sections" value="<?= $sectionId ?>">
                      <input type="hidden" name="student" value="<?= $studentId ?>">
                      <div class="col-8 col-md-4">
                        <label class="form-label">বিভাগ (প্রয়োজনে বদলান)</label>
                        <select class="form-select" name="division" onchange="this.form.submit()">
                          <?php foreach ($sections as $section): ?>
                            <option value="<?= (int) $section['id'] ?>" <?= $editDivision === (int) $section['id'] ? 'selected' : '' ?>><?= h((string) ($section['section_name_ban'] ?: $section['section_name'])) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                    </form>
                    <?php if ($editDivision !== $sectionId): ?>
                      <div class="alert alert-warning">সেভ করলে শিক্ষার্থী এই বিভাগে যাবে এবং নিচের বিষয়গুলো এই বিভাগের জন্য সেভ হবে।</div>
                    <?php endif; ?>
                  <?php endif; ?>
                  <?php if ($editOfferings === []): ?>
                    <div class="alert alert-warning">এই বিভাগের বিষয় তালিকা তৈরি হয়নি।</div>
                  <?php else: ?>
                    <form method="post">
                      <?= csrfField() ?>
                      <input type="hidden" name="session_year" value="<?= h($sessionYear) ?>">
                      <input type="hidden" name="cls" value="<?= $classId ?>">
                      <input type="hidden" name="sections" value="<?= $sectionId ?>">
                      <input type="hidden" name="student" value="<?= $studentId ?>">
                      <input type="hidden" name="division" value="<?= $editDivision ?>">
                      <p class="mb-1"><strong>নির্ধারিত বিষয়:</strong></p>
                      <p class="small"><?= h(implode(' · ', array_map(static fn (array $o): string => (string) $o['name'], $fixed))) ?></p>
                      <?php foreach ($groups as $group => $options): ?>
                        <div class="mb-3">
                          <label class="form-label"><?= h($group !== '' ? $group : 'নির্বাচনী বিষয়') ?> — একটি বাছুন</label>
                          <select class="form-select" name="pick[<?= h((string) $group) ?>]" required>
                            <option value="">নির্বাচন করুন</option>
                            <?php foreach ($options as $o): ?>
                              <option value="<?= (int) $o['id'] ?>" <?= isset($chosenNames['pick_one|' . subjectRuleNormalizeName((string) $o['name'])]) ? 'selected' : '' ?>><?= h((string) $o['name']) ?></option>
                            <?php endforeach; ?>
                          </select>
                        </div>
                      <?php endforeach; ?>
                      <?php if ($fourths !== []): ?>
                        <div class="mb-3">
                          <label class="form-label">৪র্থ বিষয় — একটি বাছুন</label>
                          <select class="form-select" name="fourth" required>
                            <option value="">নির্বাচন করুন</option>
                            <?php foreach ($fourths as $o): ?>
                              <option value="<?= (int) $o['id'] ?>" <?= isset($chosenNames['fourth|' . subjectRuleNormalizeName((string) $o['name'])]) ? 'selected' : '' ?>><?= h((string) $o['name']) ?></option>
                            <?php endforeach; ?>
                          </select>
                        </div>
                      <?php endif; ?>
                      <button class="btn btn-primary">সেভ করুন</button>
                      <a class="btn btn-outline-secondary" href="<?= h($listUrl) ?>">ফিরে যান</a>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </div>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
