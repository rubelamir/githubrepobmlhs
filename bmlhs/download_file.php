<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/site.php';

$name = basename(rawurldecode((string) ($_GET['f'] ?? '')));
$path = __DIR__ . '/files_file/' . $name;
if ($name === '' || $name === '.htaccess' || $name[0] === '.' || !is_file($path)) {
    http_response_code(404);
    exit('File not found');
}

$db = publicDatabase();
$file = downloadFileByName($db, $name);
$locked = false;
if ($file !== null) {
    $locked = !downloadFileAccessible($db, $file);
}
if ($locked) {
    header('Cache-Control: no-store');
    http_response_code(403);
    $folderId = (int) ($file['folder_id'] ?? 0);
    $back = $folderId > 0 ? 'download_preview.php?folder=' . $folderId : 'download_preview.php';
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<body style="font-family:sans-serif;text-align:center;padding:3rem 1rem"><h2>&#128274; এই ফাইলটি লক করা আছে</h2>'
        . '<p>ডাউনলোড পেজ থেকে পাসওয়ার্ড দিয়ে আনলক করুন।</p><p><a href="' . h($back) . '">ডাউনলোড পেজে যান</a></p></body>';
    exit;
}

$types = [
    'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
    'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
];
$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$type = $types[$ext] ?? null;
if ($type === null) {
    http_response_code(404);
    exit('File not found');
}
$inline = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true);
$download = $file !== null ? preg_replace('/[^\p{L}\p{N}._ -]+/u', '', (string) ($file['files_text'] ?? '')) : '';
$download = trim((string) $download) !== '' ? trim((string) $download) . '.' . $ext : $name;

while (ob_get_level() > 0) {
    ob_end_clean();
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
header('Content-Type: ' . $type);
header('Content-Length: ' . (string) filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: ' . ($file !== null && !empty($file['is_locked']) ? 'private, no-store' : 'public, max-age=3600'));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($download));
readfile($path);
