<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../shared/subject-assignment.php';
requireAuthentication('../examples/login-v2.php');

$db = getDatabaseConnection();
$teacher = getAuthenticatedTeacher();
$basePath = '../';
$pageTitle = 'বিষয় নির্ধারণ | School Admin';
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
$sectionKey = subjectOfferingSectionKey($classNumber, $sectionId);
$self = 'subject-offerings.php?' . http_build_query(['session_year' => $sessionYear, 'cls' => $classId, 'sections' => $sectionId]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if ($classId < 1) {
            throw new RuntimeException('শ্রেণি নির্বাচন করুন।');
        }
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'generate') {
            $source = subjectOfferingsGenerate($db, $sessionYear, $classId, $sectionKey, $classNumber);
            writeAuditLog($db, 'generate', 'subject_offerings', null, "{$sessionYear} class {$classId} section {$sectionKey}");
            redirectWithMessage($self, 'success', 'বিষয় তালিকা তৈরি হয়েছে (' . $source . ')। যাচাই করে সেভ করুন।');
        }
        if ($action === 'save') {
            $rows = [];
            foreach ((array) ($_POST['rows'] ?? []) as $subjectId => $row) {
                $type = (string) ($row['type'] ?? '');
                if ($type === '') {
                    if (!empty($row['fourth'])) {
                        $type = 'fourth';
                    } else {
                        continue;
                    }
                }
                $rows[] = ['class_subject_id' => (int) $subjectId, 'rule_type' => $type, 'rule_group' => (string) ($row['group'] ?? ''), 'religion' => (string) ($row['religion'] ?? '')];
                if ($type !== 'fourth' && !empty($row['fourth'])) {
                    $rows[] = ['class_subject_id' => (int) $subjectId, 'rule_type' => 'fourth', 'rule_group' => '', 'religion' => ''];
                }
            }
            foreach ($rows as $row) {
                if ($row['rule_type'] === 'pick_one' && trim((string) $row['rule_group']) === '') {
                    throw new RuntimeException('নির্বাচনী বিষয়ের জন্য গ্রুপের নাম দিন (যেমন: ঐচ্ছিক)।');
                }
            }
            subjectOfferingsSave($db, $sessionYear, $classId, $sectionKey, $rows);
            writeAuditLog($db, 'save', 'subject_offerings', null, "{$sessionYear} class {$classId} section {$sectionKey}: " . count($rows) . ' rows');
            redirectWithMessage($self, 'success', 'বিষয় তালিকা সেভ হয়েছে।');
        }
        throw new RuntimeException('অজানা অনুরোধ।');
    } catch (Throwable $exception) {
        redirectWithMessage($self, 'danger', userFacingError($exception));
    }
}

$offerings = $classId > 0 ? subjectOfferingsLoad($db, $sessionYear, $classId, $sectionKey) : [];
$subjects = $classId > 0 ? classSubjects($db, $classId, $sectionKey) : [];
$byRole = [];
foreach ($offerings as $offering) {
    $id = (int) $offering['id'];
    if ($offering['rule_type'] === 'fourth' && isset($byRole[$id])) {
        $byRole[$id]['fourth'] = true;
        continue;
    }
    $byRole[$id] = ['type' => $offering['rule_type'], 'group' => $offering['rule_group'], 'religion' => $offering['religion'], 'fourth' => $byRole[$id]['fourth'] ?? false];
}
$typeOptions = ['' => '— নেই —'] + array_combine(SUBJECT_RULE_TYPES, array_map('subjectRuleTypeLabel', SUBJECT_RULE_TYPES));

include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header">
          <div class="container-fluid">
            <h3 class="mb-0">বিষয় নির্ধারণ (শিক্ষাবর্ষ অনুযায়ী)</h3>
            <p class="text-secondary mb-0">৬ষ্ঠ–১০ম শ্রেণির কোন বিষয় কোন নিয়মে থাকবে তা শিক্ষাবর্ষ, শ্রেণি ও বিভাগ ধরে ঠিক করুন। নাম, কোড ও নম্বর <a href="subjects.php">বিষয়</a> পাতায় থাকে।</p>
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
            <?php elseif ($subjects === []): ?>
              <div class="alert alert-warning">এই শ্রেণি/বিভাগে কোনো বিষয় নেই। আগে <a href="subjects.php">বিষয়</a> পাতায় বিষয় যোগ করুন।</div>
            <?php else: ?>
              <?php if ($offerings === []): ?>
                <form method="post" class="alert alert-warning d-flex flex-wrap gap-2 align-items-center justify-content-between">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="generate">
                  <span><?= h($sessionYear) ?> শিক্ষাবর্ষের জন্য এখনো বিষয় তালিকা নেই। আগের বছর (বা বর্তমান বিষয় তালিকা) থেকে তৈরি করা যাবে।</span>
                  <button class="btn btn-primary">তালিকা তৈরি করুন</button>
                </form>
              <?php endif; ?>
              <form method="post" class="card stat-card">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="save">
                <div class="card-body">
                  <div class="table-responsive">
                    <table class="table table-sm align-middle">
                      <thead><tr><th>বিষয়</th><th>কোড</th><th>নিয়ম</th><th>গ্রুপ (নির্বাচনী)</th><th>ধর্ম</th><th>৪র্থ বিষয়ও</th></tr></thead>
                      <tbody>
                        <?php foreach ($subjects as $subject): ?>
                          <?php $id = (int) $subject['id']; $cur = $byRole[$id] ?? ['type' => '', 'group' => '', 'religion' => '', 'fourth' => false]; ?>
                          <tr>
                            <td><?= h((string) ($subject['subject_name_ban'] ?: $subject['subject_name'])) ?></td>
                            <td><?= h((string) ($subject['subject_code'] ?? '')) ?></td>
                            <td>
                              <select class="form-select form-select-sm" name="rows[<?= $id ?>][type]">
                                <?php foreach ($typeOptions as $value => $label): ?>
                                  <option value="<?= h($value) ?>" <?= $cur['type'] === $value ? 'selected' : '' ?>><?= h($label) ?></option>
                                <?php endforeach; ?>
                              </select>
                            </td>
                            <td><input class="form-control form-control-sm" name="rows[<?= $id ?>][group]" value="<?= h((string) $cur['group']) ?>" maxlength="40" placeholder="যেমন: ঐচ্ছিক"></td>
                            <td>
                              <select class="form-select form-select-sm" name="rows[<?= $id ?>][religion]">
                                <option value="">সব</option>
                                <?php foreach (subjectAudienceReligions() as $key => $label): ?>
                                  <option value="<?= h($key) ?>" <?= $cur['religion'] === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                                <?php endforeach; ?>
                              </select>
                            </td>
                            <td class="text-center"><input type="checkbox" class="form-check-input" name="rows[<?= $id ?>][fourth]" value="1" <?= $cur['fourth'] ? 'checked' : '' ?>></td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                  <p class="text-secondary small mb-2">
                    আবশ্যিক ও ধারাবাহিক মূল্যায়ন সবার জন্য। ধর্ম শিক্ষায় প্রতিটি ধর্মের বিষয়ে সেই ধর্ম বেছে নিন। নির্বাচনী বিষয়ে একই গ্রুপের একটি বাছা হবে।
                    ৪র্থ বিষয় ঠিক একটি। বিজ্ঞান বিভাগে জীববিজ্ঞান/উচ্চতর গণিতকে "নির্বাচনী" রেখে "৪র্থ বিষয়ও" টিক দিন।
                  </p>
                  <button class="btn btn-primary">সেভ করুন</button>
                </div>
              </form>
            <?php endif; ?>
          </div>
        </div>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
