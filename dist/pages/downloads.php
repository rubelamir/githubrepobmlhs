<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
requireAuthentication('../examples/login-v2.php');

$db = getDatabaseConnection();
ensureFileFoldersSchema($db);
$basePath = '../';
$pageTitle = 'Downloads | School Admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'create');
    if (in_array($action, ['set_lock', 'bulk_lock'], true)) {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        $reply = static function (bool $ok, string $message, array $extra = [], int $status = 200): void {
            http_response_code($status);
            echo json_encode(['ok' => $ok, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE);
            exit;
        };
        if (!verifyCsrfToken()) {
            $reply(false, 'Session expired. Reload the page and try again.', [], 403);
        }
        try {
            $locked = (int) ($_POST['locked'] ?? 0) === 1 ? 1 : 0;
            if ($action === 'set_lock') {
                $isFolder = ($_POST['type'] ?? '') === 'folder';
                $id = postedRecordId($isFolder ? 'download_folder' : 'download');
                $db->prepare('UPDATE ' . ($isFolder ? 'file_folders' : 'files') . ' SET is_locked = :l WHERE id = :id')
                    ->execute(['l' => $locked, 'id' => $id]);
                $reply(true, $locked ? 'Locked.' : 'Now public.', ['locked' => $locked]);
            }
            $fileIds = idsFromSignedRecordRefs((array) ($_POST['file_refs'] ?? []), 'download');
            $folderIds = idsFromSignedRecordRefs((array) ($_POST['folder_refs'] ?? []), 'download_folder');
            if ($fileIds === [] && $folderIds === []) {
                $reply(false, 'Select at least one file or folder.', [], 422);
            }
            foreach ([['files', $fileIds], ['file_folders', $folderIds]] as [$table, $ids]) {
                if ($ids !== []) {
                    $db->prepare('UPDATE ' . $table . ' SET is_locked = ? WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')
                        ->execute(array_merge([$locked], array_values($ids)));
                }
            }
            $reply(true, ($locked ? 'Locked ' : 'Made public ') . (count($fileIds) + count($folderIds)) . ' item(s).', ['locked' => $locked]);
        } catch (Throwable $exception) {
            $reply(false, userFacingError($exception), [], 400);
        }
    }
    try {
        if ($action === 'create') {
            $text = trim((string) ($_POST['files_text'] ?? ''));
            $file = storeUploadedFile('files_file', 'files_file', ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'], 30 * 1024 * 1024, true);
            if ($text === '' || $file === null) {
                throw new RuntimeException('File name and attachment are required.');
            }
            $folderId = (int) ($_POST['folder_id'] ?? 0);
            if ($folderId > 0 && !fetchRows($db, 'SELECT id FROM file_folders WHERE id = ' . $folderId)) {
                $folderId = 0;
            }
            $folderValue = $folderId > 0 ? $folderId : null;
            if (columnExists($db, 'files', 'sort_order')) {
                $db->prepare('INSERT INTO files (files_text, files_file, files_status, sort_order, folder_id) VALUES (:t, :f, 1, :sort, :folder)')
                    ->execute(['t' => $text, 'f' => $file, 'sort' => nextDownloadSortOrder($db), 'folder' => $folderValue]);
            } else {
                $db->prepare('INSERT INTO files (files_text, files_file, files_status, folder_id) VALUES (:t, :f, 1, :folder)')
                    ->execute(['t' => $text, 'f' => $file, 'folder' => $folderValue]);
            }
            if (($_POST['access'] ?? '') === 'locked') {
                $db->prepare('UPDATE files SET is_locked = 1 WHERE id = :id')->execute(['id' => (int) $db->lastInsertId()]);
            }
            redirectWithMessage('downloads.php#download-order', 'success', 'File is now available on the website.');
        }
        if ($action === 'folder_create') {
            $name = trim((string) ($_POST['folder_name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 120) {
                throw new RuntimeException('Folder name is required (max 120 characters).');
            }
            $exists = $db->prepare('SELECT id FROM file_folders WHERE folder_name = :n LIMIT 1');
            $exists->execute(['n' => $name]);
            if ($exists->fetchColumn()) {
                throw new RuntimeException('A folder with this name already exists.');
            }
            $db->prepare('INSERT INTO file_folders (folder_name, sort_order, is_locked) VALUES (:n, :s, :l)')
                ->execute(['l' => ($_POST['access'] ?? '') === 'locked' ? 1 : 0, 'n' => $name, 's' => (int) $db->query('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM file_folders')->fetchColumn()]);
            redirectWithMessage('downloads.php#download-folders', 'success', 'Folder created.');
        }
        if ($action === 'folder_rename') {
            $name = trim((string) ($_POST['folder_name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 120) {
                throw new RuntimeException('Folder name is required (max 120 characters).');
            }
            $db->prepare('UPDATE file_folders SET folder_name = :n WHERE id = :id')
                ->execute(['n' => $name, 'id' => postedRecordId('download_folder')]);
            redirectWithMessage('downloads.php#download-folders', 'success', 'Folder renamed.');
        }
        if ($action === 'folder_delete') {
            $folderId = postedRecordId('download_folder');
            $db->prepare('UPDATE files SET folder_id = NULL WHERE folder_id = :id')->execute(['id' => $folderId]);
            $db->prepare('DELETE FROM file_folders WHERE id = :id')->execute(['id' => $folderId]);
            redirectWithMessage('downloads.php#download-folders', 'success', 'Folder deleted. Its files are now outside any folder.');
        }
        if ($action === 'set_folder') {
            $folderId = (int) ($_POST['folder_id'] ?? 0);
            if ($folderId > 0 && !fetchRows($db, 'SELECT id FROM file_folders WHERE id = ' . $folderId)) {
                throw new RuntimeException('Folder not found.');
            }
            $db->prepare('UPDATE files SET folder_id = :f WHERE id = :id')
                ->execute(['f' => $folderId > 0 ? $folderId : null, 'id' => postedRecordId('download')]);
            redirectWithMessage('downloads.php#download-order', 'success', 'File moved.');
        }
        if ($action === 'toggle') {
            $db->prepare('UPDATE files SET files_status = IF(files_status = 1, 0, 1) WHERE id = :id')->execute(['id' => postedRecordId('download')]);
            redirectWithMessage('downloads.php#download-order', 'success', 'File visibility updated.');
        }
        if ($action === 'delete') {
            $id = postedRecordId('download');
            if (!deleteDatabaseRowWithMedia($db, 'files', $id, ['files_file' => 'files_file'])) {
                throw new RuntimeException('File not found.');
            }
            redirectWithMessage('downloads.php#download-order', 'success', 'Download record and file deleted.');
        }
        if ($action === 'move') {
            $moved = moveDownloadInList($db, postedRecordId('download'), (string) ($_POST['direction'] ?? ''));
            if (!$moved) {
                redirectWithMessage('downloads.php#download-order', 'info', 'Already at the edge of the list.');
            }
            redirectWithMessage('downloads.php#download-order', 'success', 'Download order updated.');
        }
        if ($action === 'reorder') {
            $order = $_POST['order'] ?? [];
            if (!is_array($order) || $order === []) {
                throw new RuntimeException('No download order was submitted.');
            }
            saveDownloadListOrder($db, idsFromSignedRecordRefs($order, 'download'));
            redirectWithMessage('downloads.php#download-order', 'success', 'Download order updated.');
        }
    } catch (Throwable $exception) {
        redirectWithMessage('downloads.php', 'danger', userFacingError($exception));
    }
}

$folders = fetchRows($db, 'SELECT f.*, (SELECT COUNT(*) FROM files x WHERE x.folder_id = f.id) AS file_count FROM file_folders f ORDER BY sort_order ASC, id ASC');
$folderNames = [];
foreach ($folders as $folder) {
    $folderNames[(int) $folder['id']] = (string) $folder['folder_name'];
}
$rows = fetchRows($db, 'SELECT * FROM files ORDER BY ' . downloadListOrderSql($db));
$canOrderDownloads = columnExists($db, 'files', 'sort_order');
$pageStyles = <<<'CSS'
.download-order-handle { cursor: grab; color: var(--bs-secondary-color); }
.download-order-handle:active { cursor: grabbing; }
#downloadOrderList tr.is-dragging { opacity: .45; }
CSS;
$lockScript = <<<'JS'
(() => {
  const csrf = document.querySelector('input[name="csrf_token"]')?.value || '';
  const toast = document.getElementById('dlToast');
  let timer = null;
  const say = (ok, text) => {
    toast.className = 'alert position-fixed bottom-0 end-0 m-3 shadow alert-' + (ok ? 'success' : 'danger');
    toast.textContent = text;
    clearTimeout(timer);
    timer = setTimeout(() => toast.classList.add('d-none'), 3500);
  };
  const paint = (btn, locked) => {
    btn.dataset.locked = locked ? '1' : '0';
    btn.className = 'btn btn-sm dl-lock-toggle ' + (locked ? 'btn-warning' : 'btn-outline-success');
    btn.textContent = locked ? '🔒 Locked' : '🌐 Public';
    btn.title = locked ? 'Click to make public' : 'Click to lock';
  };
  const send = (data) => fetch('downloads.php', {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Accept': 'application/json' },
    body: new URLSearchParams({ csrf_token: csrf, ...data }),
  }).then((r) => r.json());
  const buttons = () => Array.from(document.querySelectorAll('.dl-lock-toggle'));
  buttons().forEach((b) => paint(b, b.dataset.locked === '1'));
  document.addEventListener('click', (event) => {
    const btn = event.target.closest('.dl-lock-toggle');
    if (!btn) return;
    const target = btn.dataset.locked === '1' ? 0 : 1;
    btn.disabled = true;
    send({ action: 'set_lock', type: btn.dataset.kind, ref: btn.dataset.ref, locked: target })
      .then((d) => { if (d.ok) paint(btn, target === 1); say(d.ok, d.message); })
      .catch(() => say(false, 'Request failed. Try again.'))
      .then(() => { btn.disabled = false; });
  });
  document.getElementById('dlSelectAll')?.addEventListener('change', (event) => {
    document.querySelectorAll('.dl-select').forEach((c) => { c.checked = event.target.checked; });
  });
  document.querySelectorAll('[data-bulk]').forEach((bulk) => bulk.addEventListener('click', () => {
    const target = Number(bulk.dataset.bulk);
    const picked = Array.from(document.querySelectorAll('.dl-select:checked'));
    if (!picked.length) { say(false, 'Select at least one file or folder.'); return; }
    const params = new URLSearchParams({ csrf_token: csrf, action: 'bulk_lock', locked: String(target) });
    picked.forEach((c) => params.append(c.dataset.kind === 'folder' ? 'folder_refs[]' : 'file_refs[]', c.value));
    bulk.disabled = true;
    fetch('downloads.php', { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json' }, body: params })
      .then((r) => r.json())
      .then((d) => {
        if (d.ok) picked.forEach((c) => {
          const row = c.closest('tr, .d-flex');
          const b = row && row.querySelector('.dl-lock-toggle');
          if (b) paint(b, target === 1);
        });
        say(d.ok, d.message);
      })
      .catch(() => say(false, 'Request failed. Try again.'))
      .then(() => { bulk.disabled = false; });
  }));
})();
JS;
$pageScripts = $canOrderDownloads ? [$lockScript, <<<'JS'
(() => {
  const list = document.getElementById('downloadOrderList');
  const form = document.getElementById('downloadReorderForm');
  const box = document.getElementById('downloadReorderInputs');
  if (!list || !form || !box) return;

  const original = Array.from(list.querySelectorAll('tr[data-download-id]'))
    .map((row) => row.getAttribute('data-download-id'))
    .join(',');
  let dragRow = null;

  list.addEventListener('dragstart', (event) => {
    const row = event.target.closest('tr[data-download-id]');
    if (!row || event.target.closest('button, a, input, form')) {
      event.preventDefault();
      return;
    }
    dragRow = row;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', row.getAttribute('data-download-id') || '');
    row.classList.add('is-dragging');
  });

  list.addEventListener('dragover', (event) => {
    event.preventDefault();
    const row = event.target.closest('tr[data-download-id]');
    if (!dragRow || !row || row === dragRow || !list.contains(row)) return;
    const rect = row.getBoundingClientRect();
    const after = (event.clientY - rect.top) > (rect.height / 2);
    list.insertBefore(dragRow, after ? row.nextSibling : row);
  });

  list.addEventListener('drop', (event) => event.preventDefault());

  list.addEventListener('dragend', () => {
    if (dragRow) dragRow.classList.remove('is-dragging');
    dragRow = null;
    const ids = Array.from(list.querySelectorAll('tr[data-download-id]'))
      .map((row) => row.getAttribute('data-download-id'));
    if (ids.join(',') === original) return;
    box.replaceChildren();
    ids.forEach((id) => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'order[]';
      input.value = id;
      box.appendChild(input);
    });
    form.submit();
  });
})();
JS] : [$lockScript];
include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header">
          <div class="container-fluid">
            <h3 class="mb-0">Downloads</h3>
            <p class="text-secondary mb-0">Use the arrows or drag rows to change the order shown on the public website.</p>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?php include __DIR__ . '/../includes/flash.php'; ?>
            <div class="card stat-card mb-3">
              <div class="card-body">
                <form method="post" enctype="multipart/form-data">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="create">
                  <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                      <label class="form-label" for="files_text">Title</label>
                      <input class="form-control" id="files_text" name="files_text" required>
                    </div>
                    <div class="col-md-2">
                      <label class="form-label" for="folder_id">Folder</label>
                      <select class="form-select" id="folder_id" name="folder_id">
                        <option value="0">— No folder —</option>
                        <?php foreach ($folderNames as $fid => $fname): ?><option value="<?= $fid ?>"><?= h($fname) ?></option><?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-md-3">
                      <label class="form-label" for="files_file">File</label>
                      <input class="form-control" id="files_file" type="file" name="files_file" required>
                    </div>
                    <div class="col-md-2">
                      <label class="form-label" for="files_access">Access</label>
                      <select class="form-select" id="files_access" name="access"><option value="public">🌐 Public</option><option value="locked">🔒 Locked</option></select>
                    </div>
                    <div class="col-md-2">
                      <label class="form-label d-none d-md-block">&nbsp;</label>
                      <button class="btn btn-primary w-100">Upload</button>
                    </div>
                  </div>
                  <div class="form-text mt-2">Maximum 30 MB. New uploads appear at the top.</div>
                </form>
              </div>
            </div>
            <div class="card stat-card mb-3" id="dl-bulk-bar">
              <div class="card-body d-flex flex-wrap gap-2 align-items-center">
                <span class="fw-semibold"><i class="bi bi-check2-square me-1"></i> Bulk access</span>
                <label class="form-check-label small"><input class="form-check-input me-1" type="checkbox" id="dlSelectAll"> Select all</label>
                <button type="button" class="btn btn-sm btn-warning" data-bulk="1">🔒 লক করুন</button>
                <button type="button" class="btn btn-sm btn-success" data-bulk="0">🌐 পাবলিক করুন</button>
                <span class="small text-secondary">Locked items need the head teacher / admin password on the public page.</span>
              </div>
            </div>
            <div id="dlToast" class="alert d-none position-fixed bottom-0 end-0 m-3 shadow" style="z-index:2000" role="status"></div>
            <div class="card stat-card mb-3" id="download-folders">
              <div class="card-header fw-semibold"><i class="bi bi-folder2 me-1"></i> Folders</div>
              <div class="card-body">
                <form method="post" class="row g-2 mb-3">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="folder_create">
                  <div class="col-12 col-md-5"><input class="form-control" name="folder_name" maxlength="120" placeholder="New folder name" required></div>
                  <div class="col-6 col-md-2"><select class="form-select" name="access" aria-label="Access"><option value="public">🌐 Public</option><option value="locked">🔒 Locked</option></select></div>
                  <div class="col-6 col-md-2"><button class="btn btn-outline-primary w-100">Create</button></div>
                </form>
                <?php if ($folders === []): ?>
                  <div class="text-secondary">No folders yet.</div>
                <?php endif; ?>
                <?php foreach ($folders as $folder): ?>
                  <?php $folderRecordId = (int) $folder['id']; ?>
                  <div class="d-flex flex-wrap gap-2 align-items-center border-top py-2">
                    <input class="form-check-input dl-select m-0" type="checkbox" data-kind="folder" value="<?= h(signedRecordRef($folderRecordId, 'download_folder')) ?>" aria-label="Select folder">
                    <button type="button" class="btn btn-sm dl-lock-toggle <?= !empty($folder['is_locked']) ? 'btn-warning' : 'btn-outline-success' ?>" data-kind="folder" data-ref="<?= h(signedRecordRef($folderRecordId, 'download_folder')) ?>" data-locked="<?= !empty($folder['is_locked']) ? 1 : 0 ?>"></button>
                    <form method="post" class="d-flex gap-2 flex-grow-1">
                      <?= csrfField() ?>
                      <input type="hidden" name="action" value="folder_rename">
                      <?= signedRecordField($folderRecordId, 'download_folder') ?>
                      <input class="form-control form-control-sm" name="folder_name" maxlength="120" value="<?= h((string) $folder['folder_name']) ?>" required>
                      <button class="btn btn-sm btn-outline-secondary">Rename</button>
                    </form>
                    <span class="badge text-bg-light"><?= (int) $folder['file_count'] ?> files</span>
                    <form method="post" onsubmit="return confirm('Delete this folder? Files inside will be kept without a folder.')">
                      <?= csrfField() ?>
                      <input type="hidden" name="action" value="folder_delete">
                      <?= signedRecordField($folderRecordId, 'download_folder') ?>
                      <button class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="card stat-card" id="download-order">
              <?php if ($canOrderDownloads): ?>
              <form method="post" id="downloadReorderForm" class="d-none">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reorder">
                <div id="downloadReorderInputs"></div>
              </form>
              <?php endif; ?>
              <div class="table-responsive">
                <table class="table align-middle mb-0">
                  <thead>
                    <tr>
                      <th style="width:2rem"></th>
                      <?php if ($canOrderDownloads): ?><th style="width:9.5rem">Order</th><?php endif; ?>
                      <th>Title</th>
                      <th>Folder</th>
                      <th>File</th>
                      <th>Status</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody id="downloadOrderList">
                    <?php if ($rows === []): ?>
                      <tr><td colspan="<?= $canOrderDownloads ? 7 : 6 ?>" class="text-secondary">No download files yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $index => $row): ?>
                      <?php
                        $downloadId = (int) ($row['id'] ?? 0);
                        $isFirst = $index === 0;
                        $isLast = $index === count($rows) - 1;
                      ?>
                      <tr<?= $canOrderDownloads ? ' draggable="true"' : '' ?> data-download-id="<?= h(signedRecordRef($downloadId, 'download')) ?>">
                        <td><input class="form-check-input dl-select" type="checkbox" data-kind="file" value="<?= h(signedRecordRef($downloadId, 'download')) ?>" aria-label="Select file"></td>
                        <?php if ($canOrderDownloads): ?>
                        <td class="text-nowrap">
                          <span class="download-order-handle me-1" title="Drag to reorder" aria-hidden="true"><i class="bi bi-grip-vertical"></i></span>
                          <form method="post" class="d-inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="move">
                            <input type="hidden" name="direction" value="up">
                            <?= signedRecordField($downloadId, 'download') ?>
                            <button class="btn btn-sm btn-outline-secondary" title="Move up"<?= $isFirst ? ' disabled' : '' ?>>&uarr;</button>
                          </form>
                          <form method="post" class="d-inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="move">
                            <input type="hidden" name="direction" value="down">
                            <?= signedRecordField($downloadId, 'download') ?>
                            <button class="btn btn-sm btn-outline-secondary" title="Move down"<?= $isLast ? ' disabled' : '' ?>>&darr;</button>
                          </form>
                          <span class="text-secondary small ms-1"><?= $index + 1 ?></span>
                        </td>
                        <?php endif; ?>
                        <td><?= h((string) $row['files_text']) ?></td>
                        <td>
                          <form method="post" class="d-flex gap-1">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="set_folder">
                            <?= signedRecordField($downloadId, 'download') ?>
                            <select class="form-select form-select-sm" name="folder_id" onchange="this.form.submit()" aria-label="Folder">
                              <option value="0">— None —</option>
                              <?php foreach ($folderNames as $fid => $fname): ?><option value="<?= $fid ?>"<?= (int) ($row['folder_id'] ?? 0) === $fid ? ' selected' : '' ?>><?= h($fname) ?></option><?php endforeach; ?>
                            </select>
                          </form>
                        </td>
                        <td><?php if (!empty($row['files_file'])): ?><a href="<?= h(publicSiteUrl('files_file/' . $row['files_file'])) ?>" target="_blank">Open</a><?php endif; ?></td>
                        <td class="text-nowrap">
                          <button type="button" class="btn btn-sm dl-lock-toggle <?= !empty($row['is_locked']) ? 'btn-warning' : 'btn-outline-success' ?>" data-kind="file" data-ref="<?= h(signedRecordRef($downloadId, 'download')) ?>" data-locked="<?= !empty($row['is_locked']) ? 1 : 0 ?>"></button>
                          <div class="small text-secondary"><?= (int) $row['files_status'] === 1 ? 'Live' : 'Hidden' ?></div>
                        </td>
                        <td class="text-nowrap">
                          <form method="post" class="d-inline"><?= csrfField() ?><input type="hidden" name="action" value="toggle"><?= signedRecordField($downloadId, 'download') ?><button class="btn btn-sm btn-outline-secondary">Toggle</button></form>
                          <form method="post" class="d-inline" onsubmit="return confirm('Delete this file?')"><?= csrfField() ?><input type="hidden" name="action" value="delete"><?= signedRecordField($downloadId, 'download') ?><button class="btn btn-sm btn-outline-danger">Delete</button></form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
