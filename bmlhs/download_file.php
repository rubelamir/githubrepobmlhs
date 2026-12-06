<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/site.php';

$name = basename(rawurldecode((string) ($_GET['f'] ?? '')));
$path = __DIR__ . '/files_file/' . $name;
if ($name === '' || $name === '.htaccess' || $name[0] === '.' || !is_file($path)) {
    show_error(404);
}

$db = publicDatabase();
$file = downloadFileByName($db, $name);
$locked = false;
if ($file !== null) {
    $locked = !downloadFileAccessible($db, $file);
}
if ($locked) {
    show_error(403);
}

$types = [
    'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
    'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
];
$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$type = $types[$ext] ?? null;
if ($type === null) {
    show_error(404);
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
