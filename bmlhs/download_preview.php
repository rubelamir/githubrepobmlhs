<?php
$pageAssets = [];
$pageMeta = ['title' => 'ডাউনলোড', 'description' => 'ভবানীগঞ্জ বহুমুখী উচ্চ বিদ্যালয়ের ফরম, সিলেবাস ও প্রয়োজনীয় ফাইল ডাউনলোড।'];
include('header.php');
include('navbar&marqueetag.php');
?>
<div style="min-height: 35vw;">
   <!-- =============== Page Header Section Start ============================= -->
   <section class="reg_section sweet-mini-section">
        <div class="bg-mini-overlay d-flex align-items-center">
            <div class="container">
                <div class="row">
                    <div class="col-md-12">
                        <h2>ডাউনলোড</h2>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- =============== Page Header Section End =============================== -->
    <br/>

    <?php
    $pdo = publicDatabase();
    $hasFolders = tableExists($pdo, 'file_folders') && columnExists($pdo, 'files', 'folder_id');
    $hasLock = $hasFolders && columnExists($pdo, 'files', 'is_locked') && columnExists($pdo, 'file_folders', 'is_locked');
    $isAdminViewer = $hasLock && downloadViewerIsAdmin($pdo);
    $folderRows = [];
    $currentFolder = null;
    $requestedFolder = $hasFolders ? (int) ($_GET['folder'] ?? 0) : 0;
    if ($hasFolders) {
        $folderRows = fetchRows(
            $pdo,
            'SELECT f.id, f.folder_name, ' . ($hasLock ? 'f.is_locked' : '0') . ' AS is_locked, COUNT(x.id) AS file_count
             FROM file_folders f
             JOIN files x ON x.folder_id = f.id AND x.files_status = 1
             GROUP BY f.id, f.folder_name, f.sort_order' . ($hasLock ? ', f.is_locked' : '') . '
             ORDER BY f.sort_order ASC, f.id ASC'
        );
        foreach ($folderRows as $folderRow) {
            if ((int) $folderRow['id'] === $requestedFolder) {
                $currentFolder = $folderRow;
            }
        }
    }
    $folderLocked = $currentFolder !== null && (int) $currentFolder['is_locked'] === 1;
    $folderOpen = !$folderLocked || $isAdminViewer || downloadIsUnlocked('folder', (int) ($currentFolder['id'] ?? 0));
    $lockedFolderIds = [];
    foreach ($folderRows as $folderRow) {
        if ((int) $folderRow['is_locked'] === 1) {
            $lockedFolderIds[(int) $folderRow['id']] = true;
        }
    }
    $where = 'files_status = 1';
    if ($hasFolders) {
        $where .= $currentFolder !== null ? ' AND folder_id = ' . (int) $currentFolder['id'] : ' AND folder_id IS NULL';
    }
    if (!$folderOpen) {
        $where .= ' AND 1 = 0';
    }
    $sql = 'SELECT * FROM files WHERE ' . $where . ' ORDER BY ' . downloadListOrderSql($pdo);
    $query = mysqli_query($conn, $sql);
    $count_row = mysqli_num_rows($query);
    $showFolders = $currentFolder === null && $folderRows !== [];
    ?>
    <?php if ($currentFolder !== null): ?>
    <div class="w-75 m-auto mb-3 d-flex align-items-center gap-3">
        <a class="btn btn-outline-dark btn-sm school-dl-back" href="download_preview.php">&larr; সব ফোল্ডার</a>
        <h4 class="mb-0"><?php if ($folderLocked): ?><span class="school-dl-lock" title="লক করা">&#128274;</span> <?php endif; ?><?php echo h((string) $currentFolder['folder_name']); ?></h4>
    </div>
    <?php if (!$folderOpen): ?>
    <div class="school-dl-locked-box w-75 m-auto mb-5 text-center">
        <div class="fs-1">&#128274;</div>
        <p class="mb-3">এই ফোল্ডারটি লক করা আছে। ভেতরের ফাইল দেখতে পাসওয়ার্ড দিন।</p>
        <button type="button" class="btn btn-dark" data-dl-unlock data-type="folder" data-id="<?php echo (int) $currentFolder['id']; ?>" data-name="<?php echo h((string) $currentFolder['folder_name']); ?>">&#128275; আনলক করুন</button>
    </div>
    <?php endif; ?>
    <?php endif; ?>
    <?php if ($showFolders): ?>
    <div class="row g-3 w-75 m-auto mb-4">
        <?php foreach ($folderRows as $folderRow): ?>
        <div class="col-6 col-md-4">
            <?php $cardLocked = (int) $folderRow['is_locked'] === 1; $cardOpen = !$cardLocked || $isAdminViewer || downloadIsUnlocked('folder', (int) $folderRow['id']); ?>
            <a class="d-block text-decoration-none border border-dark rounded p-3 bg-info-subtle text-dark h-100 school-dl-folder" href="download_preview.php?folder=<?php echo (int) $folderRow['id']; ?>"<?php if (!$cardOpen): ?> data-dl-unlock data-type="folder" data-id="<?php echo (int) $folderRow['id']; ?>" data-name="<?php echo h((string) $folderRow['folder_name']); ?>"<?php endif; ?>>
                <div class="fs-1"><?php echo $cardLocked ? '&#128274;' : '&#128193;'; ?></div>
                <div class="fw-bold"><?php if ($cardLocked): ?><span class="school-dl-lock">&#128274;</span> <?php endif; ?><?php echo h((string) $folderRow['folder_name']); ?></div>
                <small><?php echo english_to_bengali((int) $folderRow['file_count']); ?> টি ফাইল</small>
            </a>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php
    if ($count_row > 0) {
    $sl = 0; ?>

<div class="table-responsive mb-5">
        <table class="table table-striped table-hover border-3 table-info table-bordered border-dark align-middle w-75 m-auto school-dl-table">
           
            <thead class="table-dark text-center">
                <tr>
    <th scope="col">#</th>
    <th scope="col">ফাইলের নাম</th>
    <th scope="col">তারিখ</th>
    <th scope="col">ফাইল</th>
                </tr>
            </thead>

<tbody>
  <?php
  $sl = 0;
  while ($row = mysqli_fetch_assoc($query)) {
     $date = date("d-m-Y", strtotime($row["files_creation_time"]));
    $fileName = publicMediaBasename((string) ($row['files_file'] ?? ''));
    $exttype = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $fileLocked = $hasLock && downloadEffectiveLocked($row, $lockedFolderIds);
    $fileOpen = !$fileLocked || $isAdminViewer || downloadIsUnlocked('file', (int) $row['id']) || downloadIsUnlocked('folder', (int) ($row['folder_id'] ?? 0));
    $icon = 'image/pdf.png';
    if (in_array($exttype, ['jpg', 'jpeg', 'png'], true) && $fileName !== '' && $fileOpen) {
        $icon = 'files_file/' . $fileName;
    } elseif (in_array($exttype, ['xls', 'xlsx'], true)) {
        $icon = 'image/excel.png';
    } elseif (in_array($exttype, ['doc', 'docx'], true)) {
        $icon = 'image/word.png';
    }
  $sl++;
  ?>
  <tr>
    <th class="text-center" scope="row"><?php echo english_to_bengali($sl);?></th>
    <td><?php if ($fileLocked): ?><span class="school-dl-lock" title="লক করা">&#128274;</span> <?php endif; ?><?php echo h((string) ($row['files_text'] ?? ''));?></td>
    <td class="text-nowrap text-center"><?php echo h($date);?></td>


    <td class="text-center"><?php if ($fileName !== ''): ?><a href="<?php echo h('files_file/' . $fileName); ?>"<?php if ($fileOpen): ?> target="_blank" rel="noopener"<?php else: ?> data-dl-unlock data-type="file" data-id="<?php echo (int) $row['id']; ?>" data-name="<?php echo h((string) ($row['files_text'] ?? '')); ?>"<?php endif; ?>><img width="40px" height="40px" src="<?php echo h($icon); ?>" alt="ফাইল" loading="lazy" decoding="async"></a><?php endif; ?></td>


  </tr>
  
  <?php }?>
            </tbody>
        </table>
    </div>
<?php }elseif (!$showFolders && $folderOpen) {?>
    <br><br><br><br>
        <h2 class="text-center bg-warning">No Files record found</h2>
        <br>
    <?php } ?>
    
</div>
<?php if ($hasLock): ?>
<div class="school-dl-modal" id="dlUnlockModal" hidden role="dialog" aria-modal="true" aria-labelledby="dlUnlockTitle">
    <div class="school-dl-modal-backdrop" data-dl-close></div>
    <form class="school-dl-modal-card" id="dlUnlockForm" autocomplete="off">
        <button type="button" class="school-dl-modal-x" data-dl-close aria-label="বন্ধ করুন">&times;</button>
        <div class="school-dl-modal-icon">&#128274;</div>
        <h5 id="dlUnlockTitle">এই <span id="dlUnlockKind">ফাইলটি</span> লক করা আছে। পাসওয়ার্ড দিন</h5>
        <p class="school-dl-modal-name" id="dlUnlockName"></p>
        <div class="school-dl-pass">
            <input type="password" class="form-control" id="dlUnlockPass" placeholder="পাসওয়ার্ড" required>
            <button type="button" id="dlUnlockEye" aria-label="পাসওয়ার্ড দেখান/লুকান">&#128065;</button>
        </div>
        <div class="school-dl-msg" id="dlUnlockMsg" role="alert" hidden></div>
        <button type="submit" class="btn btn-dark w-100" id="dlUnlockBtn">আনলক</button>
    </form>
</div>
<script>
(function () {
    var csrf = <?php echo json_encode(csrfToken()); ?>;
    var modal = document.getElementById('dlUnlockModal');
    var form = document.getElementById('dlUnlockForm');
    var pass = document.getElementById('dlUnlockPass');
    var msg = document.getElementById('dlUnlockMsg');
    var btn = document.getElementById('dlUnlockBtn');
    var current = null;
    function open(el) {
        current = { type: el.getAttribute('data-type'), id: el.getAttribute('data-id') };
        document.getElementById('dlUnlockKind').textContent = current.type === 'folder' ? 'ফোল্ডারটি' : 'ফাইলটি';
        document.getElementById('dlUnlockName').textContent = el.getAttribute('data-name') || '';
        pass.value = ''; pass.type = 'password'; msg.hidden = true;
        modal.hidden = false; document.body.classList.add('school-dl-modal-open');
        setTimeout(function () { pass.focus(); }, 50);
    }
    function close() { modal.hidden = true; document.body.classList.remove('school-dl-modal-open'); }
    document.addEventListener('click', function (e) {
        var t = e.target.closest('[data-dl-unlock]');
        if (t) { e.preventDefault(); open(t); return; }
        if (e.target.closest('[data-dl-close]')) { close(); }
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) { close(); } });
    document.getElementById('dlUnlockEye').addEventListener('click', function () {
        pass.type = pass.type === 'password' ? 'text' : 'password';
    });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!current) { return; }
        btn.disabled = true; msg.hidden = true;
        var body = new URLSearchParams({ type: current.type, id: current.id, password: pass.value, csrf_token: csrf });
        fetch('download_unlock.php', { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.ok) {
                    close();
                    window.location.href = d.redirect;
                    return;
                }
                msg.textContent = d.message || 'পাসওয়ার্ড সঠিক নয়'; msg.hidden = false; pass.select();
            })
            .catch(function () { msg.textContent = 'সংযোগ ব্যর্থ হয়েছে। আবার চেষ্টা করুন।'; msg.hidden = false; })
            .then(function () { btn.disabled = false; });
    });
    <?php if (isset($folderOpen) && !$folderOpen): ?>
    var auto = document.querySelector('[data-dl-unlock]'); if (auto) { open(auto); }
    <?php endif; ?>
})();
</script>
<?php endif; ?>
<!-- footer start -->
<?php include('footer.php');?>
<!-- footer close -->
