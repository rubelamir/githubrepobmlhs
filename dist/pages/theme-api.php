<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function themeApiRespond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

// JSON clients get 401/403 instead of a login redirect.
if (!isAuthenticated()) {
    themeApiRespond(401, ['ok' => false, 'error' => 'Authentication required.']);
}
$teacher = getAuthenticatedTeacher();
if ($teacher === null || !(isHeadAdmin($teacher) || canManageModule('school-settings', $teacher))) {
    themeApiRespond(403, ['ok' => false, 'error' => 'Only an authorised admin can manage the theme.']);
}

$db = getDatabaseConnection();
$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    themeApiRespond(200, ['ok' => true, 'theme' => themeFromSettings(schoolSettings($db)), 'defaults' => themeDefaultColors(), 'themes' => themeList($db)]);
}
if ($method !== 'POST') {
    themeApiRespond(405, ['ok' => false, 'error' => 'Method not allowed.']);
}
if (!verifyCsrfToken()) {
    themeApiRespond(403, ['ok' => false, 'error' => 'Invalid CSRF token.']);
}

$input = $_POST;
if (str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
    $decoded = json_decode((string) file_get_contents('php://input'), true);
    $input = is_array($decoded) ? $decoded : [];
}

try {
    $action = (string) ($input['action'] ?? 'save');
    if ($action === 'random') {
        themeSetRandom($db, filter_var($input['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN));
        themeApiRespond(200, ['ok' => true, 'theme' => themeFromSettings(schoolSettings($db))]);
    }
    if ($action === 'theme_save') {
        $entry = themeValidateEntry($input);
        if (is_string($entry)) {
            themeApiRespond(422, ['ok' => false, 'error' => $entry]);
        }
        $id = (int) ($input['id'] ?? 0);
        themeEntrySave($db, $id > 0 ? $id : null, $entry[0], $entry[1]);
        themeApiRespond(200, ['ok' => true, 'themes' => themeList($db)]);
    }
    if ($action === 'theme_toggle' || $action === 'theme_delete') {
        $id = (int) ($input['id'] ?? 0);
        if ($id < 1) {
            themeApiRespond(422, ['ok' => false, 'error' => 'Invalid theme.']);
        }
        if ($action === 'theme_delete') {
            themeEntryDelete($db, $id);
        } else {
            themeEntrySetActive($db, $id, filter_var($input['active'] ?? false, FILTER_VALIDATE_BOOLEAN));
        }
        themeApiRespond(200, ['ok' => true, 'themes' => themeList($db)]);
    }
    if ($action === 'reset') {
        $theme = themeSave($db, null, []);
        themeApiRespond(200, ['ok' => true, 'theme' => $theme, 'reset' => true]);
    }

    $mode = themeSanitizeMode($input['mode'] ?? '');
    if ($mode === null) {
        themeApiRespond(422, ['ok' => false, 'error' => 'Invalid theme mode.']);
    }
    $colors = [];
    foreach (THEME_COLOR_KEYS as $key) {
        $raw = $input['colors'][$key] ?? ($input['color_' . $key] ?? '');
        $raw = is_string($raw) ? trim($raw) : '';
        if ($raw === '') {
            $colors[$key] = null;
            continue;
        }
        $hex = themeSanitizeHex($raw);
        if ($hex === null) {
            themeApiRespond(422, ['ok' => false, 'error' => 'Invalid colour for ' . $key . '.']);
        }
        $colors[$key] = $hex;
    }
    themeApiRespond(200, ['ok' => true, 'theme' => themeSave($db, $mode, $colors)]);
} catch (Throwable $e) {
    error_log('Theme API failed: ' . $e->getMessage());
    themeApiRespond(500, ['ok' => false, 'error' => 'Could not save the theme.']);
}
