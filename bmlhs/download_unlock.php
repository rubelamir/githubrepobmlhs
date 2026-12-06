<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/site.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

function unlockBn(int $n): string
{
    return strtr((string) $n, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
}

function unlockReply(bool $ok, string $message, array $extra = [], int $status = 200): void
{
    http_response_code($status);
    echo json_encode(['ok' => $ok, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    unlockReply(false, 'অনুরোধটি সঠিক নয়।', [], 405);
}
downloadSessionStart();
if (!verifyCsrfToken()) {
    unlockReply(false, 'সেশনের মেয়াদ শেষ। পেজটি রিফ্রেশ করে আবার চেষ্টা করুন।', [], 403);
}

$db = publicDatabase();
$type = (string) ($_POST['type'] ?? '');
$id = (int) ($_POST['id'] ?? 0);
if (!in_array($type, ['file', 'folder'], true) || $id < 1) {
    unlockReply(false, 'অনুরোধটি সঠিক নয়।', [], 400);
}

$redirect = '';
if ($type === 'file') {
    $st = $db->prepare('SELECT * FROM files WHERE id = :id AND files_status = 1');
    $st->execute(['id' => $id]);
    $item = $st->fetch(PDO::FETCH_ASSOC);
    if (!$item) {
        unlockReply(false, 'ফাইলটি পাওয়া যায়নি।', [], 404);
    }
    $name = publicMediaBasename((string) ($item['files_file'] ?? ''));
    $redirect = 'files_file/' . $name;
} else {
    $item = downloadFolderRow($db, $id);
    if (!$item) {
        unlockReply(false, 'ফোল্ডারটি পাওয়া যায়নি।', [], 404);
    }
    $redirect = 'download_preview.php?folder=' . $id;
}

if (downloadViewerIsAdmin($db)) {
    unlockReply(true, 'আনলক হয়েছে।', ['redirect' => $redirect]);
}

$throttle = downloadUnlockThrottleState();
if ($throttle['blocked']) {
    unlockReply(false, 'অনেকবার ভুল পাসওয়ার্ড দেওয়া হয়েছে। অনুগ্রহ করে ' . unlockBn($throttle['minutes']) . ' মিনিট পর আবার চেষ্টা করুন।', ['blocked' => true], 429);
}

if (!downloadUnlockPasswordValid($db, (string) ($_POST['password'] ?? ''))) {
    recordLoginFailure('download_unlock', 'ip', DOWNLOAD_UNLOCK_MAX_ATTEMPTS, DOWNLOAD_UNLOCK_BLOCK_SECONDS);
    $after = downloadUnlockThrottleState();
    if ($after['blocked']) {
        unlockReply(false, 'অনেকবার ভুল পাসওয়ার্ড দেওয়া হয়েছে। অনুগ্রহ করে ' . unlockBn($after['minutes']) . ' মিনিট পর আবার চেষ্টা করুন।', ['blocked' => true], 429);
    }
    unlockReply(false, 'পাসওয়ার্ড সঠিক নয়', [], 401);
}

clearLoginFailures('download_unlock', 'ip');
downloadGrantUnlock($type, $id);
unlockReply(true, 'আনলক হয়েছে।', ['redirect' => $redirect]);
