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
$pageTitle = 'Unused Student Photos | School Admin';

/** @return array{files: list<array{name:string,bytes:int,mtime:int}>, error: string} */
function orphanStudentPhotos(PDO $db): array
{
    $directory = publicSitePath('student_pic');
    if (!is_dir($directory)) {
        return ['files' => [], 'error' => 'student_pic ফোল্ডার পাওয়া যায়নি।'];
    }
    $used = [];
    foreach ($db->query("SELECT student_pic FROM students_info WHERE student_pic IS NOT NULL AND student_pic <> ''")->fetchAll(PDO::FETCH_COLUMN) as $value) {
        $used[strtolower(pathinfo(basename((string) $value), PATHINFO_FILENAME))] = true;
    }
    if ($used === []) {
        return ['files' => [], 'error' => 'ডাটাবেসে কোনো ছবির তথ্য পাওয়া যায়নি, তাই নিরাপত্তার জন্য কিছু মোছা হবে না।'];
    }
    $files = [];
    foreach (scandir($directory) ?: [] as $name) {
        $path = $directory . DIRECTORY_SEPARATOR . $name;
        if (!is_file($path) || !preg_match('/^[\w.\-]+\.(jpe?g|png|webp)$/i', $name)) {
            continue;
        }
        if (isset($used[strtolower(pathinfo($name, PATHINFO_FILENAME))])) {
            continue;
        }
        $mtime = (int) filemtime($path);
        // Skip very recent files: an application may be mid-submission.
        if ($mtime > time() - 86400) {
            continue;
        }
        $files[] = ['name' => $name, 'bytes' => (int) filesize($path), 'mtime' => $mtime];
    }

    return ['files' => $files, 'error' => ''];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $scan = orphanStudentPhotos($db);
        if ($scan['error'] !== '') {
            throw new RuntimeException($scan['error']);
        }
        $deleted = 0;
        foreach ($scan['files'] as $file) {
            if (@unlink(publicSitePath('student_pic') . DIRECTORY_SEPARATOR . $file['name'])) {
                $deleted++;
            }
        }
        writeAuditLog($db, 'delete', 'student_pic', null, 'Deleted ' . $deleted . ' unused student photo file(s).');
        redirectWithMessage('orphan-photos.php', 'success', $deleted . ' টি অব্যবহৃত ছবি মোছা হয়েছে।');
    } catch (Throwable $exception) {
        redirectWithMessage('orphan-photos.php', 'danger', userFacingError($exception));
    }
}

$scan = orphanStudentPhotos($db);
$totalBytes = array_sum(array_column($scan['files'], 'bytes'));

include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header">
          <div class="container-fluid">
            <h3 class="mb-0">অব্যবহৃত শিক্ষার্থীর ছবি</h3>
            <p class="text-secondary mb-0">যে ছবি কোনো শিক্ষার্থীর সঙ্গে যুক্ত নয় এবং ২৪ ঘণ্টার বেশি পুরোনো।</p>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?php include __DIR__ . '/../includes/flash.php'; ?>
            <?php if ($scan['error'] !== ''): ?>
              <div class="alert alert-warning"><?= h($scan['error']) ?></div>
            <?php else: ?>
              <div class="card stat-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                  <span><?= count($scan['files']) ?> টি ফাইল, মোট <?= h(formatBackupBytes((int) $totalBytes)) ?></span>
                  <?php if ($scan['files'] !== []): ?>
                    <form method="post" onsubmit="return confirm('তালিকার সব ছবি স্থায়ীভাবে মোছা হবে। নিশ্চিত?');">
                      <?= csrfField() ?>
                      <button class="btn btn-danger btn-sm">সব মুছুন</button>
                    </form>
                  <?php endif; ?>
                </div>
                <div class="table-responsive">
                  <table class="table align-middle mb-0">
                    <thead><tr><th>ফাইল</th><th>সাইজ</th><th>তারিখ</th></tr></thead>
                    <tbody>
                      <?php if ($scan['files'] === []): ?>
                        <tr><td colspan="3" class="text-secondary text-center py-4">কোনো অব্যবহৃত ছবি নেই।</td></tr>
                      <?php endif; ?>
                      <?php foreach (array_slice($scan['files'], 0, 500) as $file): ?>
                        <tr>
                          <td class="text-break"><code><?= h($file['name']) ?></code></td>
                          <td class="text-nowrap"><?= h(formatBackupBytes($file['bytes'])) ?></td>
                          <td class="text-nowrap"><?= h(date('Y-m-d H:i', $file['mtime'])) ?></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </div>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
