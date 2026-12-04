<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
requireAuthentication('../examples/login-v2.php');
if (!(isHeadAdmin() || canManageModule('school-settings'))) {
    denyPanelAccess();
}

$db = getDatabaseConnection();
$basePath = '../';
$pageTitle = 'Theme & Colors | School Admin';
$theme = themeFromSettings(schoolSettings($db));
$defaults = themeDefaultColors();
$currentMode = $theme['mode'] ?? 'light';
$fields = [
    'primary' => ['Primary Color', 'প্রধান রং (লিংক, শিরোনাম, ব্র্যান্ড অংশ)'],
    'secondary' => ['Secondary Color', 'সহায়ক রং (হাইলাইট, ব্যাজ)'],
    'sidebar' => ['Sidebar Color', 'অ্যাডমিন সাইডবারের ব্যাকগ্রাউন্ড'],
    'header' => ['Header Color', 'অ্যাডমিন হেডার বারের ব্যাকগ্রাউন্ড'],
    'button' => ['Button Color', 'প্রধান বাটন (hover/active স্বয়ংক্রিয়)'],
];
$themeList = themeList($db);
$randomOn = $theme['random'];
$activeCount = count(array_filter($themeList, static fn (array $t): bool => $t['active']));
$modes = [
    'light' => ['Light', 'bi-sun', 'সবসময় হালকা থিম'],
    'dark' => ['Dark', 'bi-moon-stars', 'সবসময় গাঢ় থিম'],
    'system' => ['System', 'bi-circle-half', 'ডিভাইস/ব্রাউজারের সেটিং অনুযায়ী'],
];
$config = [
    'api' => 'theme-api.php',
    'csrf' => csrfToken(),
    'defaults' => $defaults,
    'themes' => $themeList,
];

include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header">
          <div class="container-fluid">
            <h3 class="mb-0">Theme &amp; Colors</h3>
            <p class="text-secondary mb-0">থিম মোড ও রং এখান থেকে ঠিক করলে পাবলিক ওয়েবসাইট ও অ্যাডমিন প্যানেল—দুই জায়গাতেই প্রযোজ্য হবে।</p>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <div id="theme-alert" class="alert d-none" role="alert"></div>
            <form id="theme-form" data-config="<?= h(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>" novalidate>
              <div class="row g-3">
                <div class="col-lg-7">
                  <div class="card stat-card mb-3">
                    <div class="card-header fw-semibold">ডিফল্ট থিম মোড</div>
                    <div class="card-body">
                      <div class="row g-2" role="radiogroup" aria-label="Theme mode">
                        <?php foreach ($modes as $value => [$label, $icon, $hint]): ?>
                          <div class="col-sm-4">
                            <input class="btn-check" type="radio" name="mode" id="mode-<?= h($value) ?>" value="<?= h($value) ?>"<?= $currentMode === $value ? ' checked' : '' ?>>
                            <label class="btn btn-outline-secondary w-100 text-start py-3" for="mode-<?= h($value) ?>">
                              <i class="bi <?= h($icon) ?> fs-4 d-block mb-1"></i>
                              <span class="fw-semibold d-block"><?= h($label) ?></span>
                              <small class="d-block opacity-75"><?= h($hint) ?></small>
                            </label>
                          </div>
                        <?php endforeach; ?>
                      </div>
                      <p class="form-text mb-0 mt-2">অ্যাডমিন প্যানেলে প্রত্যেক ব্যবহারকারী নিজের টগল দিয়ে মোড বদলাতে পারেন; এখানে সেভ করলে সবার জন্য নতুন ডিফল্ট প্রযোজ্য হয়।</p>
                    </div>
                  </div>

                  <div class="card stat-card mb-3">
                    <div class="card-header fw-semibold">র‍্যান্ডম থিম মোড (পাবলিক ওয়েবসাইট)</div>
                    <div class="card-body">
                      <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="random-toggle"<?= $randomOn ? ' checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="random-toggle">প্রতি নতুন ভিজিটে চালু থাকা থিমগুলো থেকে একটি র‍্যান্ডম থিম দেখাও</label>
                      </div>
                      <p class="form-text mb-0 mt-2">পরপর দুবার একই থিম আসবে না; একই ভিজিটে পেজ বদলালেও থিম একই থাকে (৩০ মিনিট নিষ্ক্রিয় থাকলে নতুন ভিজিট ধরা হয়)। অ্যাডমিন প্যানেলে এটি প্রযোজ্য নয়। বন্ধ থাকলে নিচের "আলাদা রং" সেটিং ব্যবহৃত হবে।<?= $randomOn && $activeCount === 0 ? ' <strong class="text-danger">সতর্কতা: কোনো থিম চালু নেই, তাই সংরক্ষিত রং ব্যবহৃত হচ্ছে।</strong>' : '' ?></p>
                    </div>
                  </div>

                  <div class="card stat-card mb-3">
                    <div class="card-header fw-semibold d-flex justify-content-between align-items-center">
                      <span>থিম লাইব্রেরি (<?= count($themeList) ?>টি, চালু <?= $activeCount ?>টি)</span>
                    </div>
                    <div class="card-body">
                      <div class="list-group mb-3" id="theme-library">
                        <?php foreach ($themeList as $item): ?>
                          <div class="list-group-item d-flex flex-wrap align-items-center gap-2" data-theme-id="<?= (int) $item['id'] ?>">
                            <span class="d-inline-flex flex-shrink-0">
                              <?php foreach (['primary', 'secondary', 'sidebar'] as $swatch): ?>
                                <span style="width:18px;height:18px;border-radius:50%;margin-right:-5px;border:1px solid rgba(128,128,128,.5);background:<?= h($item['colors'][$swatch]) ?>"></span>
                              <?php endforeach; ?>
                            </span>
                            <span class="fw-semibold flex-grow-1 ms-2"><?= h($item['name']) ?></span>
                            <div class="form-check form-switch mb-0" title="র‍্যান্ডম তালিকায় চালু/বন্ধ">
                              <input class="form-check-input" type="checkbox" role="switch" data-act="toggle" id="th-<?= (int) $item['id'] ?>"<?= $item['active'] ? ' checked' : '' ?> aria-label="<?= h($item['name']) ?> চালু/বন্ধ">
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-act="use">ব্যবহার</button>
                            <button type="button" class="btn btn-sm btn-outline-primary" data-act="edit">সম্পাদনা</button>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-act="delete" aria-label="মুছুন"><i class="bi bi-trash"></i></button>
                          </div>
                        <?php endforeach; ?>
                        <?php if ($themeList === []): ?><div class="list-group-item text-secondary">কোনো থিম নেই।</div><?php endif; ?>
                      </div>
                      <div class="row g-2 align-items-end">
                        <div class="col-md-5">
                          <label class="form-label mb-1" for="theme-name">থিমের নাম</label>
                          <input type="text" class="form-control" id="theme-name" maxlength="60" placeholder="যেমন: Ocean Blue">
                        </div>
                        <div class="col-md-7 d-flex flex-wrap gap-2">
                          <button type="button" class="btn btn-success" id="theme-add"><i class="bi bi-plus-circle me-1"></i> নতুন থিম যোগ করুন</button>
                          <button type="button" class="btn btn-outline-primary d-none" id="theme-update"><i class="bi bi-pencil-square me-1"></i> সম্পাদিত থিম আপডেট</button>
                        </div>
                      </div>
                      <p class="form-text mb-0 mt-2">"ব্যবহার"/"সম্পাদনা" চাপলে রংগুলো নিচের পিকারে বসে; রং বদলে নাম দিয়ে নতুন থিম যোগ বা আপডেট করুন। "সংরক্ষণ করুন" শুধু সাইটের ডিফল্ট রং ও মোড সেভ করে।</p>
                    </div>
                  </div>

                  <div class="card stat-card mb-3">
                    <div class="card-header fw-semibold">আলাদা রং</div>
                    <div class="card-body">
                      <?php foreach ($fields as $key => [$label, $hint]): ?>
                        <?php $saved = $theme['colors'][$key]; ?>
                        <div class="row g-2 align-items-center mb-3 theme-row" data-key="<?= h($key) ?>">
                          <div class="col-md-4">
                            <label class="form-label fw-semibold mb-0" for="hex-<?= h($key) ?>"><?= h($label) ?></label>
                            <div class="form-text mt-0"><?= h($hint) ?></div>
                          </div>
                          <div class="col-md-8">
                            <div class="input-group">
                              <input type="color" class="form-control form-control-color" data-role="picker" value="<?= h($saved ?? $defaults[$key]) ?>" aria-label="<?= h($label) ?> picker"<?= $saved === null ? ' disabled' : '' ?>>
                              <input type="text" class="form-control font-monospace" id="hex-<?= h($key) ?>" data-role="hex" maxlength="7" placeholder="<?= h($defaults[$key]) ?>" value="<?= h($saved ?? '') ?>" autocomplete="off"<?= $saved === null ? ' disabled' : '' ?>>
                              <span class="input-group-text" data-role="contrast" title="লেখা ও ব্যাকগ্রাউন্ডের কনট্রাস্ট"></span>
                            </div>
                            <div class="form-check mt-1">
                              <input class="form-check-input" type="checkbox" data-role="default" id="def-<?= h($key) ?>"<?= $saved === null ? ' checked' : '' ?>>
                              <label class="form-check-label small" for="def-<?= h($key) ?>">ডিফল্ট রং ব্যবহার করুন (<?= h($defaults[$key]) ?>)</label>
                            </div>
                          </div>
                        </div>
                      <?php endforeach; ?>
                      <div id="contrast-warning" class="alert alert-warning d-none mb-0" role="alert"></div>
                    </div>
                  </div>

                  <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary" id="theme-save"><i class="bi bi-check2-circle me-1"></i> সংরক্ষণ করুন</button>
                    <button type="button" class="btn btn-outline-danger" id="theme-reset"><i class="bi bi-arrow-counterclockwise me-1"></i> ডিফল্টে ফিরে যান</button>
                  </div>
                </div>

                <div class="col-lg-5">
                  <div class="card stat-card position-sticky" style="top:4.5rem">
                    <div class="card-header fw-semibold">লাইভ প্রিভিউ</div>
                    <div class="card-body">
                      <div id="theme-preview" class="border rounded overflow-hidden" style="display:grid;grid-template-columns:38% 1fr;min-height:220px">
                        <div data-pv="sidebar" class="p-2 small" style="line-height:2">
                          <div class="fw-semibold">Dashboard</div>
                          <div style="opacity:.85">Students</div>
                          <div style="opacity:.85">Teachers</div>
                          <div style="opacity:.85">Settings</div>
                        </div>
                        <div>
                          <div data-pv="header" class="px-3 py-2 small fw-semibold">Header</div>
                          <div data-pv="body" class="p-3 small">
                            <div data-pv="title" class="fw-semibold mb-1">শিরোনাম (Primary)</div>
                            <div data-pv="muted" class="mb-2">সাধারণ লেখা ও সহায়ক টেক্সট।</div>
                            <span data-pv="badge" class="badge me-1">Secondary</span>
                            <div class="mt-3 d-flex gap-2">
                              <button type="button" class="btn btn-sm" data-pv="button" tabindex="-1">Button</button>
                              <button type="button" class="btn btn-sm" data-pv="button-hover" tabindex="-1">Hover</button>
                              <button type="button" class="btn btn-sm" data-pv="button-active" tabindex="-1">Active</button>
                            </div>
                          </div>
                        </div>
                      </div>
                      <p class="form-text mt-2 mb-0">লেখার রং ব্যাকগ্রাউন্ড অনুযায়ী স্বয়ংক্রিয়ভাবে সাদা/গাঢ় বেছে নেওয়া হয়। কনট্রাস্ট ৪.৫:১ এর কম হলে সতর্কবার্তা দেখানো হয়।</p>
                    </div>
                  </div>
                </div>
              </div>
            </form>
          </div>
        </div>
<?php
$pageScriptFiles = [$basePath . 'js/theme-settings.js?v=' . (int) @filemtime(__DIR__ . '/../js/theme-settings.js')];
include __DIR__ . '/../includes/layout-end.php';
