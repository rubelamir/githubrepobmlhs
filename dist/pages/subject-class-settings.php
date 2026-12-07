<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../shared/subject-assignment.php';
requireAuthentication('../examples/login-v2.php');

$db = getDatabaseConnection();
$teacher = getAuthenticatedTeacher();
$basePath = '../';
$pageTitle = 'শ্রেণি সেটিংস (বিষয়) | School Admin';
$classes = schoolClasses($db);
$classLabel = [];
foreach ($classes as $class) {
    $classLabel[(int) $class['id']] = (string) ($class['class_name_ban'] ?: $class['class_name']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db->beginTransaction();
        foreach ($classes as $class) {
            $classId = (int) $class['id'];
            $row = (array) (($_POST['cls'] ?? [])[$classId] ?? []);
            subjectClassSettingsSave($db, $classId, !empty($row['has_division']), (string) ($row['mode'] ?? 'carry'), (int) ($row['next'] ?? 0));
        }
        $db->commit();
        writeAuditLog($db, 'update', 'subject_class_settings', null, 'class subject settings saved');
        redirectWithMessage('subject-class-settings.php', 'success', 'শ্রেণি সেটিংস সংরক্ষণ করা হয়েছে।');
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        redirectWithMessage('subject-class-settings.php', 'danger', $exception instanceof RuntimeException ? $exception->getMessage() : 'সেটিংস সংরক্ষণ করা যায়নি।');
    }
}

$settings = subjectClassSettings($db);
include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header">
          <div class="container-fluid">
            <h3 class="mb-0">শ্রেণি সেটিংস (বিষয় নির্ধারণ)</h3>
            <p class="text-secondary mb-0">প্রতিটি শ্রেণির জন্য প্রতিষ্ঠানের নিয়ম এখানে ঠিক করুন। এরপর <a href="subject-offerings.php">বিষয় নির্ধারণ</a>, <a href="subject-assignment.php">শিক্ষার্থীর বিষয়</a> ও <a href="bulk-promotion.php">একসাথে উন্নয়ন</a> সেই নিয়ম মেনে চলবে।</p>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?php include __DIR__ . '/../includes/flash.php'; ?>
            <form method="post" class="card stat-card">
              <div class="card-body">
                <?= csrfField() ?>
                <div class="table-responsive">
                  <table class="table align-middle">
                    <thead>
                      <tr><th>শ্রেণি</th><th>বিভাগ/শাখা আলাদা বিষয় তালিকা</th><th>উত্তীর্ণ হলে বিষয়</th><th>পরবর্তী শ্রেণি</th></tr>
                    </thead>
                    <tbody>
                      <?php foreach ($classes as $class): ?>
                        <?php $id = (int) $class['id']; $setting = $settings[$id]; ?>
                        <tr>
                          <td><strong><?= h($classLabel[$id]) ?></strong></td>
                          <td>
                            <div class="form-check form-switch">
                              <input class="form-check-input" type="checkbox" id="div<?= $id ?>" name="cls[<?= $id ?>][has_division]" value="1" <?= $setting['has_division'] ? 'checked' : '' ?>>
                              <label class="form-check-label" for="div<?= $id ?>">বিভাগ আছে</label>
                            </div>
                          </td>
                          <td>
                            <select class="form-select" name="cls[<?= $id ?>][mode]">
                              <option value="carry" <?= $setting['promote_mode'] === 'carry' ? 'selected' : '' ?>>ধর্ম ও ঐচ্ছিক বিষয় বহাল থাকবে</option>
                              <option value="repick" <?= $setting['promote_mode'] === 'repick' ? 'selected' : '' ?>>শিক্ষার্থী নতুন করে বাছবে (বিভাগসহ)</option>
                            </select>
                          </td>
                          <td>
                            <select class="form-select" name="cls[<?= $id ?>][next]">
                              <option value="0" <?= $setting['next_class_id'] === 0 ? 'selected' : '' ?>>— শেষ শ্রেণি —</option>
                              <?php foreach ($classes as $other): ?>
                                <?php if ((int) $other['id'] !== $id): ?>
                                  <option value="<?= (int) $other['id'] ?>" <?= $setting['next_class_id'] === (int) $other['id'] ? 'selected' : '' ?>><?= h($classLabel[(int) $other['id']]) ?></option>
                                <?php endif; ?>
                              <?php endforeach; ?>
                            </select>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
                <p class="text-secondary small">
                  "বিভাগ আছে" চালু থাকলে প্রতিটি বিভাগের (শাখার) বিষয় তালিকা আলাদা হয় এবং শিক্ষার্থীর বিভাগ বদলানো যায়।
                  "শিক্ষার্থী নতুন করে বাছবে" নির্বাচন করলে উন্নয়নের সময় বিভাগ ও নির্বাচনী/৪র্থ বিষয় আবার বাছতে হবে।
                  শেষ শ্রেণির উত্তীর্ণ শিক্ষার্থী এই উন্নয়নে আসে না; তাদের পাস-আউট/সমাপনী প্রক্রিয়া ব্যবহার করুন।
                </p>
                <button class="btn btn-primary">সেভ করুন</button>
              </div>
            </form>
          </div>
        </div>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
