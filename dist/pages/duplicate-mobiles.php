<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once dirname(__DIR__, 2) . '/shared/backup.php';
requireAuthentication('../examples/login-v2.php');
if (!databaseBackupAllowed()) {
    denyPanelAccess();
}

$db = getDatabaseConnection();
$basePath = '../';
$pageTitle = 'Duplicate Mobile Numbers | School Admin';

/** @return array<string, list<array<string, mixed>>> mobile => students */
function duplicateStudentMobiles(PDO $db): array
{
    $groups = [];
    $rows = $db->query("SELECT id, name_ban, name_eng, cls, cls_roll, session_year, status, mobile FROM students_info WHERE mobile IS NOT NULL AND TRIM(mobile) <> ''")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $key = preg_replace('/\D+/', '', asciiDigits((string) $row['mobile'])) ?? '';
        if ($key !== '') {
            $groups[$key][] = $row;
        }
    }

    return array_filter($groups, static fn (array $students): bool => count($students) > 1);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $backup = createDatabaseBackup(true);
        if (!$backup['ok']) {
            throw new RuntimeException('ব্যাকআপ ব্যর্থ হওয়ায় কিছু মোছা হয়নি। ' . (string) ($backup['detail'] ?? ''));
        }
        $ids = [];
        foreach (duplicateStudentMobiles($db) as $students) {
            foreach ($students as $student) {
                $ids[] = (int) $student['id'];
            }
        }
        $cleared = 0;
        $statement = $db->prepare("UPDATE students_info SET mobile = '' WHERE id = :id");
        foreach ($ids as $id) {
            $statement->execute(['id' => $id]);
            $cleared += $statement->rowCount();
        }
        writeAuditLog($db, 'update', 'students_info', null, 'Cleared duplicate mobile numbers of ' . $cleared . ' student(s). Backup: ' . (string) ($backup['file'] ?? ''));
        redirectWithMessage('duplicate-mobiles.php', 'success', $cleared . ' জন শিক্ষার্থীর ডুপ্লিকেট মোবাইল নম্বর মোছা হয়েছে। ব্যাকআপ: ' . (string) ($backup['file'] ?? ''));
    } catch (Throwable $exception) {
        redirectWithMessage('duplicate-mobiles.php', 'danger', userFacingError($exception));
    }
}

$groups = duplicateStudentMobiles($db);
$studentTotal = array_sum(array_map('count', $groups));

include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header">
          <div class="container-fluid">
            <h3 class="mb-0">ডুপ্লিকেট মোবাইল নম্বর</h3>
            <p class="text-secondary mb-0">একই মোবাইল নম্বর একাধিক শিক্ষার্থীর থাকলে তাদের সবার নম্বর ফাঁকা করা হবে।</p>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?php include __DIR__ . '/../includes/flash.php'; ?>
            <div class="card stat-card">
              <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span><?= count($groups) ?> টি নম্বর, মোট <?= (int) $studentTotal ?> জন শিক্ষার্থী</span>
                <?php if ($groups !== []): ?>
                  <form method="post" onsubmit="return confirm('তালিকার <?= (int) $studentTotal ?> জন শিক্ষার্থীর মোবাইল নম্বর মোছা হবে। আগে ডাটাবেস ব্যাকআপ হবে। নিশ্চিত?');">
                    <?= csrfField() ?>
                    <button class="btn btn-danger btn-sm">ব্যাকআপ নিয়ে সব মুছুন</button>
                  </form>
                <?php endif; ?>
              </div>
              <div class="table-responsive">
                <table class="table align-middle mb-0 text-nowrap">
                  <thead><tr><th>মোবাইল</th><th>শিক্ষার্থী</th><th>শ্রেণী</th><th>রোল</th><th>শিক্ষাবর্ষ</th></tr></thead>
                  <tbody>
                    <?php if ($groups === []): ?>
                      <tr><td colspan="5" class="text-secondary text-center py-4">কোনো ডুপ্লিকেট মোবাইল নম্বর নেই।</td></tr>
                    <?php endif; ?>
                    <?php foreach (array_slice($groups, 0, 300, true) as $mobile => $students): ?>
                      <?php foreach ($students as $index => $student): ?>
                        <tr<?= $index === 0 ? ' class="table-light"' : '' ?>>
                          <td><?= $index === 0 ? '<code>' . h((string) $mobile) . '</code>' : '' ?></td>
                          <td><?= h((string) ($student['name_ban'] ?: $student['name_eng'])) ?></td>
                          <td><?= h((string) $student['cls']) ?></td>
                          <td><?= h((string) $student['cls_roll']) ?></td>
                          <td><?= h((string) $student['session_year']) ?></td>
                        </tr>
                      <?php endforeach; ?>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
