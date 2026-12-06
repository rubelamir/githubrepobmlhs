<?php
declare(strict_types=1);

/**
 * Public/Locked access for download files and folders.
 * Locked items stay listed, but their content needs the head teacher / admin password
 * (or a logged-in admin session). Unlocks live in the server-side session for a limited time.
 */

const DOWNLOAD_UNLOCK_TTL = 1800;
const DOWNLOAD_UNLOCK_MAX_ATTEMPTS = 5;
const DOWNLOAD_UNLOCK_BLOCK_SECONDS = 600;

function downloadSessionStart(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE && function_exists('startAppSession')) {
        startAppSession();
    }
}

/** Head teacher, or an admin who has the Downloads module. */
function downloadAccountEligible(array $teacher): bool
{
    if ((int) ($teacher['teacher_status'] ?? 0) !== 1) {
        return false;
    }
    $role = strtolower(trim((string) ($teacher['panel_role'] ?? '')));
    if ($role === 'head' || ($role !== 'admin' && ($teacher['teacher_designation'] ?? '') === 'head_teacher')) {
        return true;
    }
    if ($role !== 'admin') {
        return false;
    }
    $modules = json_decode((string) ($teacher['admin_modules'] ?? ''), true);

    return is_array($modules) && in_array('downloads', $modules, true);
}

/** True when the current session belongs to an eligible head/admin panel user. */
function downloadViewerIsAdmin(PDO $db): bool
{
    downloadSessionStart();
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['id']) || !ctype_digit((string) $_SESSION['id'])) {
        return false;
    }
    try {
        $statement = $db->prepare('SELECT panel_role, teacher_designation, teacher_status, admin_modules FROM teacher_info WHERE id = :id LIMIT 1');
        $statement->execute(['id' => (int) $_SESSION['id']]);
        $teacher = $statement->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $exception) {
        return false;
    }

    return $teacher && downloadAccountEligible($teacher);
}

/** Password check against head teacher and admins that have the Downloads module. */
function downloadUnlockPasswordValid(PDO $db, string $password): bool
{
    if ($password === '') {
        return false;
    }
    $rows = $db->query(
        "SELECT teacher_password, panel_role, teacher_designation, teacher_status, admin_modules FROM teacher_info
         WHERE teacher_status = 1 AND (panel_role IN ('head', 'admin') OR teacher_designation = 'head_teacher')"
    )->fetchAll(PDO::FETCH_ASSOC);
    $valid = false;
    foreach ($rows as $row) {
        if (downloadAccountEligible($row) && verifyStoredPassword($password, (string) $row['teacher_password'])) {
            $valid = true;
        }
    }

    return $valid;
}

function downloadGrantUnlock(string $type, int $id): void
{
    downloadSessionStart();
    $_SESSION['download_unlocks'][$type][$id] = time() + DOWNLOAD_UNLOCK_TTL;
}

function downloadIsUnlocked(string $type, int $id): bool
{
    downloadSessionStart();
    $expires = (int) ($_SESSION['download_unlocks'][$type][$id] ?? 0);
    if ($expires > time()) {
        return true;
    }
    unset($_SESSION['download_unlocks'][$type][$id]);

    return false;
}

/** @return array{blocked:bool,minutes:int} */
function downloadUnlockThrottleState(): array
{
    $blocked = isLoginRateLimited('download_unlock', 'ip', DOWNLOAD_UNLOCK_MAX_ATTEMPTS, DOWNLOAD_UNLOCK_BLOCK_SECONDS);

    return ['blocked' => $blocked, 'minutes' => $blocked ? loginRateLimitMinutesRemaining('download_unlock', 'ip') : 0];
}

function downloadFolderRow(PDO $db, int $folderId): ?array
{
    if ($folderId < 1) {
        return null;
    }
    $statement = $db->prepare('SELECT id, folder_name, is_locked FROM file_folders WHERE id = :id LIMIT 1');
    $statement->execute(['id' => $folderId]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

/** May this visitor open the folder's contents? */
function downloadFolderAccessible(PDO $db, array $folder): bool
{
    return (int) ($folder['is_locked'] ?? 0) !== 1
        || downloadViewerIsAdmin($db)
        || downloadIsUnlocked('folder', (int) $folder['id']);
}

/** May this visitor download the file? Locked folders lock their files too. */
function downloadFileAccessible(PDO $db, array $file): bool
{
    $folderId = (int) ($file['folder_id'] ?? 0);
    $folderLocked = false;
    if ($folderId > 0) {
        $folder = downloadFolderRow($db, $folderId);
        $folderLocked = $folder !== null && (int) $folder['is_locked'] === 1;
        if ($folderLocked && downloadIsUnlocked('folder', $folderId)) {
            return true;
        }
    }
    if ((int) ($file['is_locked'] ?? 0) !== 1 && !$folderLocked) {
        return true;
    }

    return downloadViewerIsAdmin($db) || downloadIsUnlocked('file', (int) $file['id']);
}

function downloadFileByName(PDO $db, string $name): ?array
{
    $statement = $db->prepare('SELECT * FROM files WHERE files_file = :n LIMIT 1');
    $statement->execute(['n' => $name]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        return $row;
    }
    // Generated companions (e.g. name.webp) follow their source file's access level.
    $stem = pathinfo($name, PATHINFO_FILENAME);
    if ($stem === '') {
        return null;
    }
    $statement = $db->prepare("SELECT * FROM files WHERE files_file LIKE :p ESCAPE '\\\\' LIMIT 1");
    $statement->execute(['p' => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $stem) . '.%']);
    $row = $statement->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

/** Locked state per file id for list rendering (file lock or locked folder). */
function downloadEffectiveLocked(array $file, array $lockedFolderIds): bool
{
    return (int) ($file['is_locked'] ?? 0) === 1 || isset($lockedFolderIds[(int) ($file['folder_id'] ?? 0)]);
}
