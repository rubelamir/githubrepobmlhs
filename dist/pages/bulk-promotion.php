<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../shared/subject-assignment.php';
requireAuthentication('../examples/login-v2.php');

$db = getDatabaseConnection();
$teacher = getAuthenticatedTeacher();
$basePath = '../';
$pageTitle = 'একসাথে উন্নয়ন | School Admin';
$actor = (string) ($teacher['teacher_mobile'] ?? '');
$classSettings = subjectClassSettings($db);
$classes = schoolClasses($db);
$classLabel = [];
foreach (schoolClasses($db) as $class) {
    $classLabel[(int) $class['id']] = (string) ($class['class_name_ban'] ?: $class['class_name']);
}
$exams = schoolExams($db);

$fromSession = trim((string) ($_REQUEST['from_session'] ?? (string) ((int) date('Y') - 1)));
$toSession = trim((string) ($_REQUEST['to_session'] ?? date('Y')));
$classId = (int) ($_REQUEST['cls'] ?? 0);
$sectionId = (int) ($_REQUEST['sections'] ?? 0);
$examId = (int) ($_REQUEST['exam_id'] ?? 0);
$sections = $classId > 0 ? schoolSections($db, $classId) : [];
$scopeQuery = ['from_session' => $fromSession, 'to_session' => $toSession, 'cls' => $classId, 'sections' => $sectionId, 'exam_id' => $examId, 'go' => 1];
$pageUrl = 'bulk-promotion.php?' . http_build_query($scopeQuery);

$collectInputs = static function (): array {
    $inputs = [];
    foreach ((array) ($_POST['row'] ?? []) as $studentId => $row) {
        $row = (array) $row;
        $inputs[(int) $studentId] = [
            'selected' => !empty($row['selected']),
            'outcome' => (string) ($row['outcome'] ?? ''),
            'roll' => trim((string) ($row['roll'] ?? '')),
            'to_section' => (int) ($row['to_section'] ?? 0),
            'choices' => array_map('intval', (array) ($row['choices'] ?? [])),
            'fourth' => (int) ($row['fourth'] ?? 0),
        ];
    }

    return $inputs;
};

$inputs = [];
$rows = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'undo') {
            $count = subjectPromotionUndo($db, (int) ($_POST['batch_id'] ?? 0), $actor);
            writeAuditLog($db, 'undo', 'promotion_batch', (int) $_POST['batch_id'], $count . ' students restored');
            redirectWithMessage('bulk-promotion.php', 'success', $count . ' জন শিক্ষার্থীর উন্নয়ন ফিরিয়ে নেওয়া হয়েছে।');
        }
        if ($action === 'execute') {
            $result = subjectPromotionExecute($db, $fromSession, $toSession, $classId, $sectionId, $examId, $collectInputs(), $actor);
            writeAuditLog($db, 'bulk_promote', 'promotion_batch', $result['batch_id'], $result['count'] . ' students, ' . $fromSession . ' -> ' . $toSession);
            redirectWithMessage('bulk-promotion.php', 'success', $result['count'] . ' জন শিক্ষার্থী উন্নীত হয়েছে (ব্যাচ #' . $result['batch_id'] . ')। ভুল হলে নিচের তালিকা থেকে ফিরিয়ে নিন।');
        }
        $inputs = $collectInputs();
    } catch (Throwable $exception) {
        $error = userFacingError($exception);
        $inputs = $collectInputs();
    }
}
if ($classId > 0 && ($_SERVER['REQUEST_METHOD'] === 'POST' || !empty($_GET['go']))) {
    try {
        $rows = subjectPromotionBuildRows($db, $fromSession, $toSession, $classId, $sectionId, $examId, $inputs);
    } catch (Throwable $exception) {
        $error = $error !== '' ? $error : userFacingError($exception);
    }
}

$batches = fetchRows($db, 'SELECT b.*, (SELECT COUNT(*) FROM promotion_batch_items i WHERE i.batch_id = b.id) AS total FROM promotion_batches b ORDER BY b.id DESC LIMIT 10');
$outcomeLabels = ['pass' => 'উত্তীর্ণ', 'fail' => 'অনুত্তীর্ণ'];
$cardCss = <<<'CSS'
.bp-row-ready { background: rgba(25, 135, 84, .06); }
.bp-row-incomplete { background: rgba(255, 193, 7, .12); }
.bp-row-blocked { background: rgba(108, 117, 125, .12); }
.bp-roll { width: 5rem; }
.bp-diff { font-size: .82rem; }
.bp-diff .add { color: #198754; }
.bp-diff .del { color: #dc3545; }
@media (max-width: 700px) { .bp-hide-sm { display: none; } }
CSS;
$pageStyles = $cardCss;

include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header">
          <div class="container-fluid">
            <h3 class="mb-0">একসাথে শ্রেণি উন্নয়ন</h3>
            <p class="text-secondary mb-0">শ্রেণি ও শাখা ধরে অনেক শিক্ষার্থীকে একসাথে উন্নীত করুন। চূড়ান্ত করার আগে পূর্বরূপ দেখুন। নিয়ম <a href="subject-class-settings.php">শ্রেণি সেটিংস</a>-এ ঠিক হয়। শেষ শ্রেণির উত্তীর্ণদের জন্য <a href="promotions.php">সমাপনী ব্যাচ</a> ব্যবহার করুন।</p>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?php include __DIR__ . '/../includes/flash.php'; ?>
            <?php if ($error !== ''): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
            <form method="get" class="card stat-card mb-3">
              <input type="hidden" name="go" value="1">
              <div class="card-body row g-2 align-items-end">
                <div class="col-6 col-md-2"><label class="form-label">বর্তমান শিক্ষাবর্ষ</label><input class="form-control" name="from_session" value="<?= h($fromSession) ?>" inputmode="numeric" maxlength="4"></div>
                <div class="col-6 col-md-2"><label class="form-label">নতুন শিক্ষাবর্ষ</label><input class="form-control" name="to_session" value="<?= h($toSession) ?>" inputmode="numeric" maxlength="4"></div>
                <div class="col-6 col-md-2">
                  <label class="form-label">শ্রেণি</label>
                  <select class="form-select" name="cls">
                    <option value="">নির্বাচন</option>
                    <?php foreach ($classes as $class): ?><option value="<?= (int) $class['id'] ?>" <?= $classId === (int) $class['id'] ? 'selected' : '' ?>><?= h($classLabel[(int) $class['id']]) ?></option><?php endforeach; ?>
                  </select>
                </div>
                <div class="col-6 col-md-2">
                  <label class="form-label">শাখা/বিভাগ</label>
                  <select class="form-select" name="sections">
                    <option value="0">সব</option>
                    <?php foreach ($sections as $section): ?><option value="<?= (int) $section['id'] ?>" <?= $sectionId === (int) $section['id'] ? 'selected' : '' ?>><?= h((string) ($section['section_name_ban'] ?: $section['section_name'])) ?></option><?php endforeach; ?>
                  </select>
                </div>
                <div class="col-8 col-md-2">
                  <label class="form-label">ফলাফলের পরীক্ষা</label>
                  <select class="form-select" name="exam_id">
                    <option value="0">নেই (হাতে ঠিক করব)</option>
                    <?php foreach ($exams as $exam): ?><option value="<?= (int) $exam['id'] ?>" <?= $examId === (int) $exam['id'] ? 'selected' : '' ?>><?= h((string) ($exam['exam_name'] ?? $exam['id'])) ?></option><?php endforeach; ?>
                  </select>
                </div>
                <div class="col-4 col-md-2"><button class="btn btn-primary w-100">পূর্বরূপ দেখুন</button></div>
              </div>
              <?php if ($classId > 0 && $sections === [] && $classId > 0): ?><div class="card-footer small text-secondary">শ্রেণির শাখা না থাকলে "সব" রাখুন।</div><?php endif; ?>
            </form>

            <?php if ($rows !== null): ?>
              <?php if ($rows === []): ?>
                <div class="alert alert-info">এই শ্রেণি/শাখায় <?= h($fromSession) ?> শিক্ষাবর্ষের কোনো সক্রিয় শিক্ষার্থী নেই।</div>
              <?php else: ?>
                <form method="post" class="card stat-card mb-4">
                  <?= csrfField() ?>
                  <?php foreach ($scopeQuery as $key => $value): ?><input type="hidden" name="<?= h($key) ?>" value="<?= h((string) $value) ?>"><?php endforeach; ?>
                  <div class="card-body">
                    <?php
                      $ready = count(array_filter($rows, static fn (array $r): bool => $r['status'] === 'ready'));
                      $incomplete = count(array_filter($rows, static fn (array $r): bool => $r['status'] === 'incomplete'));
                    ?>
                    <p class="mb-2">মোট <strong><?= count($rows) ?></strong> · প্রস্তুত <strong class="text-success"><?= $ready ?></strong> · অসম্পূর্ণ <strong class="text-warning"><?= $incomplete ?></strong></p>
                    <div class="table-responsive">
                      <table class="table table-sm align-middle">
                        <thead><tr><th><input type="checkbox" class="form-check-input" id="bpAll"></th><th>নতুন রোল</th><th>শিক্ষার্থী</th><th>ফলাফল</th><th>গন্তব্য ও বিষয়</th></tr></thead>
                        <tbody>
                          <?php foreach ($rows as $row): ?>
                            <?php
                              $s = $row['student'];
                              $sid = (int) $s['id'];
                              $in = $row['input'];
                              $plan = $row['plan'];
                              $isEightToNine = $row['repick'];
                              $targetOfferings = ($isEightToNine && (int) $row['to_section'] > 0) ? subjectOfferingsLoad($db, $toSession, (int) $row['to_class'], subjectOfferingSectionKey($classSettings[(int) $row['to_class']]['has_division'] ?? false, (int) $row['to_section'])) : [];
                              $checked = $in === [] ? $row['status'] === 'ready' : $row['selected'];
                            ?>
                            <tr class="bp-row-<?= h($row['status']) ?>">
                              <td><input type="checkbox" class="form-check-input bp-pick" name="row[<?= $sid ?>][selected]" value="1" <?= $checked && !$row['already'] ? 'checked' : '' ?> <?= $row['already'] ? 'disabled' : '' ?>></td>
                              <td><input class="form-control form-control-sm bp-roll" name="row[<?= $sid ?>][roll]" value="<?= h($row['to_roll'] !== '' ? $row['to_roll'] : (string) $s['cls_roll']) ?>"></td>
                              <td><?= h((string) $s['cls_roll']) ?>. <?= h((string) ($s['name_ban'] ?: $s['name_eng'])) ?><br><small class="text-secondary"><?= h((string) ($s['religion'] ?? '')) ?></small></td>
                              <td>
                                <select class="form-select form-select-sm" name="row[<?= $sid ?>][outcome]" <?= $row['already'] ? 'disabled' : '' ?>>
                                  <?php if ($row['suggested'] === 'unknown'): ?><option value="">নির্ধারণ করুন</option><?php endif; ?>
                                  <?php foreach ($outcomeLabels as $value => $label): ?><option value="<?= $value ?>" <?= $row['outcome'] === $value ? 'selected' : '' ?>><?= h($label) ?><?= $row['suggested'] === $value ? ' (ফলাফল থেকে)' : '' ?></option><?php endforeach; ?>
                                </select>
                              </td>
                              <td>
                                <?php if ($row['to_class'] > 0): ?><strong><?= h($classLabel[(int) $row['to_class']] ?? '') ?></strong><?= $row['outcome'] === 'fail' ? ' (একই শ্রেণি)' : '' ?><?php endif; ?>
                                <?php if ($isEightToNine): ?>
                                  <select class="form-select form-select-sm my-1" name="row[<?= $sid ?>][to_section]">
                                    <option value="0">বিভাগ বাছুন</option>
                                    <?php foreach (schoolSections($db, (int) $row['to_class']) as $section): ?><option value="<?= (int) $section['id'] ?>" <?= (int) $row['to_section'] === (int) $section['id'] ? 'selected' : '' ?>><?= h((string) ($section['section_name_ban'] ?: $section['section_name'])) ?></option><?php endforeach; ?>
                                  </select>
                                  <?php
                                    $groups = [];
                                    $fourths = [];
                                    foreach ($targetOfferings as $o) {
                                        if ($o['rule_type'] === 'pick_one') {
                                            $groups[(string) $o['rule_group']][] = $o;
                                        } elseif ($o['rule_type'] === 'fourth') {
                                            $fourths[] = $o;
                                        }
                                    }
                                  ?>
                                  <?php foreach ($groups as $group => $options): ?>
                                    <select class="form-select form-select-sm my-1" name="row[<?= $sid ?>][choices][<?= h((string) $group) ?>]">
                                      <option value="0"><?= h($group !== '' ? $group : 'নির্বাচনী') ?> বাছুন</option>
                                      <?php foreach ($options as $o): ?><option value="<?= (int) $o['id'] ?>" <?= (int) ($in['choices'][$group] ?? 0) === (int) $o['id'] ? 'selected' : '' ?>><?= h((string) $o['name']) ?></option><?php endforeach; ?>
                                    </select>
                                  <?php endforeach; ?>
                                  <?php if ($fourths !== []): ?>
                                    <select class="form-select form-select-sm my-1" name="row[<?= $sid ?>][fourth]">
                                      <option value="0">৪র্থ বিষয় বাছুন</option>
                                      <?php foreach ($fourths as $o): ?><option value="<?= (int) $o['id'] ?>" <?= (int) ($in['fourth'] ?? 0) === (int) $o['id'] ? 'selected' : '' ?>><?= h((string) $o['name']) ?></option><?php endforeach; ?>
                                    </select>
                                  <?php endif; ?>
                                <?php endif; ?>
                                <div>
                                  <?php if ($row['status'] === 'ready'): ?><span class="badge text-bg-success">প্রস্তুত</span>
                                  <?php elseif ($row['status'] === 'blocked'): ?><span class="badge text-bg-secondary">বাদ</span> <small><?= h($row['reason']) ?></small>
                                  <?php else: ?><span class="badge text-bg-warning">অসম্পূর্ণ</span> <small><?= h($row['reason']) ?></small><?php endif; ?>
                                </div>
                                <?php if (is_array($plan) && ($plan['added'] !== [] || $plan['removed'] !== [])): ?>
                                  <div class="bp-diff">
                                    <?php if ($plan['added'] !== []): ?><span class="add">+ <?= h(implode(', ', $plan['added'])) ?></span><br><?php endif; ?>
                                    <?php if ($plan['removed'] !== []): ?><span class="del">− <?= h(implode(', ', $plan['removed'])) ?></span><?php endif; ?>
                                  </div>
                                <?php endif; ?>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                      <button class="btn btn-outline-primary" name="action" value="preview">পূর্বরূপ হালনাগাদ</button>
                      <button class="btn btn-success" name="action" value="execute" onclick="return confirm('নির্বাচিত শিক্ষার্থীদের উন্নীত করা হবে। নিশ্চিত?')">নির্বাচিতদের উন্নীত করুন</button>
                    </div>
                    <p class="small text-secondary mt-2 mb-0">অসম্পূর্ণ সারি উন্নীত হবে না; আগে তথ্য সম্পূর্ণ করে "পূর্বরূপ হালনাগাদ" চাপুন। ফলাফল সংশোধন করলেও হালনাগাদ চাপুন।</p>
                  </div>
                </form>
              <?php endif; ?>
            <?php endif; ?>

            <div class="card stat-card">
              <div class="card-header"><strong>সাম্প্রতিক ব্যাচ</strong></div>
              <div class="card-body">
                <?php if ($batches === []): ?>
                  <p class="text-secondary mb-0">এখনো কোনো ব্যাচ নেই।</p>
                <?php else: ?>
                  <div class="table-responsive">
                    <table class="table table-sm align-middle">
                      <thead><tr><th>#</th><th>শ্রেণি</th><th>শিক্ষাবর্ষ</th><th>জন</th><th>অবস্থা</th><th></th></tr></thead>
                      <tbody>
                        <?php foreach ($batches as $batch): ?>
                          <tr>
                            <td><?= (int) $batch['id'] ?></td>
                            <td><?= h($classLabel[(int) $batch['from_class']] ?? '') ?></td>
                            <td><?= h($batch['from_session']) ?> → <?= h($batch['to_session']) ?></td>
                            <td><?= (int) $batch['total'] ?></td>
                            <td><?= $batch['status'] === 'active' ? '<span class="badge text-bg-success">কার্যকর</span>' : '<span class="badge text-bg-secondary">ফিরিয়ে নেওয়া</span>' ?></td>
                            <td>
                              <?php if ($batch['status'] === 'active'): ?>
                                <form method="post" onsubmit="return confirm('পুরো ব্যাচ ফিরিয়ে নেওয়া হবে। নিশ্চিত?')">
                                  <?= csrfField() ?>
                                  <input type="hidden" name="action" value="undo">
                                  <input type="hidden" name="batch_id" value="<?= (int) $batch['id'] ?>">
                                  <button class="btn btn-sm btn-outline-danger">ব্যাচ ফিরিয়ে নিন</button>
                                </form>
                              <?php endif; ?>
                            </td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
<script>
document.getElementById('bpAll')?.addEventListener('change', function () {
  document.querySelectorAll('.bp-pick:not(:disabled)').forEach(function (box) { box.checked = this.checked; }, this);
});
</script>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
