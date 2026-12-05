<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
requireAuthentication('../examples/login-v2.php');

$db = getDatabaseConnection();
$basePath = '../';
$includeCropper = true;
$pageTitle = 'School Settings | School Admin';
$settings = schoolSettings($db);
require_once __DIR__ . '/../../shared/head-seal.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['head_assets_form'])) {
    try {
        $changed = false;
        foreach (['signature' => 'head_signature_file', 'seal' => 'head_seal_file'] as $kind => $field) {
            $wantHidden = !isset($_POST['show_' . $kind]);
            if ($wantHidden !== headTeacherIsHidden($kind)) {
                headTeacherSetHidden($kind, $wantHidden);
                $changed = true;
            }
            if (isset($_POST['remove_' . $kind])) {
                headTeacherDeleteAsset($kind);
                $changed = true;
            } elseif (headTeacherStoreAsset($kind, $field)) {
                $changed = true;
            }
        }
        redirectWithMessage('school-settings.php', $changed ? 'success' : 'warning', $changed ? 'Head teacher seal and signature updated.' : 'No image was selected.');
    } catch (Throwable $exception) {
        redirectWithMessage('school-settings.php', 'danger', userFacingError($exception));
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $fields = [
            'school_name_bn', 'school_name_en', 'short_name_en', 'address', 'address_en', 'established', 'eiin', 'mpo_code', 'mobile', 'email',
            'about_short', 'facebook', 'map_embed', 'nav_cta_label', 'nav_cta_url', 'footer_credit',
            'title_messages', 'title_history', 'title_info', 'title_events', 'title_ssc', 'title_teachers',
            'title_president', 'title_head_teacher', 'title_important_links',
            'notify_from_email', 'notify_parent_emails', 'notify_sms_url',
            'sms_provider', 'sms_sid', 'ga_measurement_id', 'gsc_verification',
        ];
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = trim((string) ($_POST[$field] ?? ''));
        }
        if (!in_array($values['sms_provider'], ['', 'webhook', 'sslwireless', 'bulksmsbd', 'bdbulksms'], true)) {
            $values['sms_provider'] = '';
        }
        $values['ga_measurement_id'] = strtoupper($values['ga_measurement_id']);
        if ($values['ga_measurement_id'] !== '' && preg_match('/^G-[A-Z0-9]{4,15}$/', $values['ga_measurement_id']) !== 1) {
            throw new RuntimeException('Google Analytics ID must look like G-XXXXXXXXXX.');
        }
        if ($values['gsc_verification'] !== '' && preg_match('/^[A-Za-z0-9_-]{20,120}$/', $values['gsc_verification']) !== 1) {
            throw new RuntimeException('Search Console verification code may contain only letters, numbers, - and _.');
        }
        $postedToken = trim((string) ($_POST['sms_api_token'] ?? ''));
        $values['sms_api_token'] = $postedToken !== '' ? $postedToken : (string) ($settings['sms_api_token'] ?? '');
        $logoData = (string) ($_POST['logo_data'] ?? '');
        $previousLogo = (string) ($settings['logo'] ?? 'image/school_logo.png');
        if ($logoData !== '') {
            $values['logo'] = 'image/' . saveCroppedJpeg($logoData, 'image', '', 150 * 1024, 400, 400);
            replacePublicMediaFile('image', $previousLogo, $values['logo']);
        } else {
            $values['logo'] = $previousLogo;
        }
        $settingsId = (int) ($db->query('SELECT id FROM school_settings ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 0);
        if ($settingsId > 0) {
            $values['id'] = $settingsId;
            $db->prepare(
                'UPDATE school_settings SET school_name_bn=:school_name_bn, school_name_en=:school_name_en, short_name_en=:short_name_en, address=:address, address_en=:address_en,
                 established=:established, eiin=:eiin, mpo_code=:mpo_code, mobile=:mobile, email=:email,
                 about_short=:about_short, facebook=:facebook, map_embed=:map_embed, logo=:logo,
                 nav_cta_label=:nav_cta_label, nav_cta_url=:nav_cta_url, footer_credit=:footer_credit,
                 title_messages=:title_messages, title_history=:title_history, title_info=:title_info, title_events=:title_events,
                 title_ssc=:title_ssc, title_teachers=:title_teachers, title_president=:title_president,
                 title_head_teacher=:title_head_teacher, title_important_links=:title_important_links,
                 notify_from_email=:notify_from_email, notify_parent_emails=:notify_parent_emails, notify_sms_url=:notify_sms_url,
                 sms_provider=:sms_provider, sms_api_token=:sms_api_token, sms_sid=:sms_sid,
                 ga_measurement_id=:ga_measurement_id, gsc_verification=:gsc_verification
                 WHERE id = :id'
            )->execute($values);
        } else {
            $db->prepare(
                'INSERT INTO school_settings (school_name_bn, school_name_en, short_name_en, address, address_en, established, eiin, mpo_code, mobile, email, about_short, facebook, map_embed, logo,
                 nav_cta_label, nav_cta_url, footer_credit, title_messages, title_history, title_info, title_events, title_ssc, title_teachers,
                 title_president, title_head_teacher, title_important_links, notify_from_email, notify_parent_emails, notify_sms_url,
                 sms_provider, sms_api_token, sms_sid, ga_measurement_id, gsc_verification)
                 VALUES (:school_name_bn, :school_name_en, :short_name_en, :address, :address_en, :established, :eiin, :mpo_code, :mobile, :email, :about_short, :facebook, :map_embed, :logo,
                 :nav_cta_label, :nav_cta_url, :footer_credit, :title_messages, :title_history, :title_info, :title_events, :title_ssc, :title_teachers,
                 :title_president, :title_head_teacher, :title_important_links, :notify_from_email, :notify_parent_emails, :notify_sms_url,
                 :sms_provider, :sms_api_token, :sms_sid, :ga_measurement_id, :gsc_verification)'
            )->execute($values);
        }
        ensureColumn($db, 'school_settings', 'accounting_menu_enabled', 'TINYINT(1) NOT NULL DEFAULT 1');
        $db->prepare('UPDATE school_settings SET accounting_menu_enabled = :flag WHERE id = :id')
            ->execute(['flag' => isset($_POST['accounting_menu_enabled']) ? 1 : 0, 'id' => $settingsId > 0 ? $settingsId : (int) $db->query('SELECT id FROM school_settings ORDER BY id ASC LIMIT 1')->fetchColumn()]);
        redirectWithMessage('school-settings.php', 'success', 'School profile updated. The public website will use these details.');
    } catch (Throwable $exception) {
        redirectWithMessage('school-settings.php', 'danger', userFacingError($exception));
    }
}

$pageScripts = [<<<'JS'
document.addEventListener('DOMContentLoaded', () => {
  AdminImageCropper.bindForm('#settingsForm', [
    { input: '#logoFile', hidden: '#logoFileData', image: '#logoFileImage', preview: '#logoFilePreview', aspectRatio: 1, width: 400, height: 400, maxLength: 204800, errorMessage: 'Logo must be under 150KB.' }
  ]);
});
JS];
include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header"><div class="container-fluid"><h3 class="mb-0">School settings</h3><p class="text-secondary mb-0">These fields control the public website header, footer and contact details.</p></div></div>
        <div class="app-content">
          <div class="container-fluid">
            <?php include __DIR__ . '/../includes/flash.php'; ?>
            <?php $headSignSrc = headTeacherAssetSrc('signature'); $headSealSrc = headTeacherAssetSrc('seal'); ?>
            <form method="post" enctype="multipart/form-data" class="card stat-card mb-3">
              <?= csrfField() ?>
              <input type="hidden" name="head_assets_form" value="1">
              <div class="card-body">
                <div class="fw-semibold mb-1">Head teacher seal &amp; signature</div>
                <div class="form-text mb-3">Printed on the admission form, student profile, certificates, exam routine and vouchers. Use a PNG with a transparent background if possible (max 3 MB). Use the switches to show or hide them on printed pages without deleting the images. If the seal is hidden or missing, the whole block (signature, seal and line) stays empty.</div>
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label">Signature</label>
                    <input class="form-control" type="file" name="head_signature_file" accept="image/png,image/jpeg,image/webp,image/gif">
                    <?php if ($headSignSrc !== ''): ?>
                      <div class="border rounded bg-white p-2 mt-2 text-center"><img src="<?= h($headSignSrc) ?>" alt="Signature" style="max-height:70px;max-width:100%"></div>
                      <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_signature" id="removeSignature"><label class="form-check-label" for="removeSignature">Remove signature</label></div>
                    <?php endif; ?>
                    <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" role="switch" name="show_signature" id="showSignature" value="1"<?= headTeacherIsHidden('signature') ? '' : ' checked' ?>><label class="form-check-label" for="showSignature">Show signature on printed pages</label></div>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Seal</label>
                    <input class="form-control" type="file" name="head_seal_file" accept="image/png,image/jpeg,image/webp,image/gif">
                    <?php if ($headSealSrc !== ''): ?>
                      <div class="border rounded bg-white p-2 mt-2 text-center"><img src="<?= h($headSealSrc) ?>" alt="Seal" style="max-height:110px;max-width:100%"></div>
                      <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_seal" id="removeSeal"><label class="form-check-label" for="removeSeal">Remove seal image</label></div>
                    <?php endif; ?>
                    <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" role="switch" name="show_seal" id="showSeal" value="1"<?= headTeacherIsHidden('seal') ? '' : ' checked' ?>><label class="form-check-label" for="showSeal">Show seal on printed pages</label></div>
                  </div>
                </div>
              </div>
              <div class="card-footer text-end"><button class="btn btn-primary" type="submit">Save seal &amp; signature</button></div>
            </form>
            <form method="post" id="settingsForm" class="card stat-card">
              <?= csrfField() ?>
              <div class="card-body">
                <div class="row g-3">
                  <div class="col-md-6"><label class="form-label">School name (Bangla)</label><input class="form-control" name="school_name_bn" value="<?= h($settings['school_name_bn']) ?>" required></div>
                  <div class="col-md-6"><label class="form-label">School name (English)</label><input class="form-control" name="school_name_en" value="<?= h($settings['school_name_en']) ?>" required></div>
                  <div class="col-md-4"><label class="form-label">Short name (English)</label><input class="form-control" name="short_name_en" maxlength="40" value="<?= h((string) ($settings['short_name_en'] ?? '')) ?>" placeholder="BMLHS"><div class="form-text">Shown in the admin sidebar, e.g. BMLHS.</div></div>
                  <div class="col-md-12"><label class="form-label">Address (Bangla)</label><input class="form-control" name="address" value="<?= h($settings['address']) ?>"></div>
                  <div class="col-md-12"><label class="form-label">Address (English)</label><input class="form-control" name="address_en" value="<?= h((string) ($settings['address_en'] ?? '')) ?>" placeholder="Upazila: Lakshmipur Sadar, District: Lakshmipur."><div class="form-text">Used on English certificates and English letterheads.</div></div>
                  <div class="col-md-3"><label class="form-label">Established</label><input class="form-control" name="established" value="<?= h($settings['established']) ?>"></div>
                  <div class="col-md-3"><label class="form-label">EIIN</label><input class="form-control" name="eiin" value="<?= h($settings['eiin']) ?>"></div>
                  <div class="col-md-3"><label class="form-label">MPO code</label><input class="form-control" name="mpo_code" value="<?= h($settings['mpo_code']) ?>"></div>
                  <div class="col-md-3"><label class="form-label">Mobile</label><input class="form-control" name="mobile" value="<?= h($settings['mobile']) ?>"></div>
                  <div class="col-md-6"><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="<?= h($settings['email']) ?>"></div>
                  <div class="col-md-6"><label class="form-label">Facebook page URL</label><input class="form-control" name="facebook" value="<?= h((string) ($settings['facebook'] ?? '')) ?>" placeholder="https://www.facebook.com/YourPage"></div>
                  <div class="col-md-4"><label class="form-label">Navbar CTA label</label><input class="form-control" name="nav_cta_label" value="<?= h((string) ($settings['nav_cta_label'] ?? '')) ?>"></div>
                  <div class="col-md-4"><label class="form-label">Navbar CTA URL</label><input class="form-control" name="nav_cta_url" value="<?= h((string) ($settings['nav_cta_url'] ?? '')) ?>"></div>
                  <div class="col-md-4"><label class="form-label">Footer credit</label><input class="form-control" name="footer_credit" value="<?= h((string) ($settings['footer_credit'] ?? '')) ?>"></div>
                  <div class="col-md-12"><label class="form-label">Short about</label><textarea class="form-control" name="about_short" rows="4"><?= h((string) ($settings['about_short'] ?? '')) ?></textarea></div>
                  <div class="col-12"><hr class="my-1"><div class="fw-semibold">Homepage section titles</div></div>
                  <div class="col-md-6"><label class="form-label">Messages</label><input class="form-control" name="title_messages" value="<?= h((string) ($settings['title_messages'] ?? '')) ?>"></div>
                  <div class="col-md-6"><label class="form-label">History</label><input class="form-control" name="title_history" value="<?= h((string) ($settings['title_history'] ?? '')) ?>"></div>
                  <div class="col-md-6"><label class="form-label">Info cards</label><input class="form-control" name="title_info" value="<?= h((string) ($settings['title_info'] ?? '')) ?>"></div>
                  <div class="col-md-6"><label class="form-label">Events</label><input class="form-control" name="title_events" value="<?= h((string) ($settings['title_events'] ?? '')) ?>"></div>
                  <div class="col-md-6"><label class="form-label">SSC chart</label><input class="form-control" name="title_ssc" value="<?= h((string) ($settings['title_ssc'] ?? '')) ?>"></div>
                  <div class="col-md-6"><label class="form-label">Teachers</label><input class="form-control" name="title_teachers" value="<?= h((string) ($settings['title_teachers'] ?? '')) ?>"></div>
                  <div class="col-md-4"><label class="form-label">President</label><input class="form-control" name="title_president" value="<?= h((string) ($settings['title_president'] ?? '')) ?>"></div>
                  <div class="col-md-4"><label class="form-label">Head teacher</label><input class="form-control" name="title_head_teacher" value="<?= h((string) ($settings['title_head_teacher'] ?? '')) ?>"></div>
                  <div class="col-md-4"><label class="form-label">Important links</label><input class="form-control" name="title_important_links" value="<?= h((string) ($settings['title_important_links'] ?? '')) ?>"></div>
                  <div class="col-md-12"><label class="form-label">Google Map embed HTML</label><textarea class="form-control" name="map_embed" rows="3"><?= h((string) ($settings['map_embed'] ?? '')) ?></textarea></div>
                  <div class="col-12"><hr class="my-1"><div class="fw-semibold">Guardian notice alerts</div><div class="form-text">Used when publishing a notice with “Notify guardians”.</div></div>
                  <div class="col-md-6"><label class="form-label">From email</label><input class="form-control" type="email" name="notify_from_email" value="<?= h((string) ($settings['notify_from_email'] ?? '')) ?>" placeholder="school@example.com"></div>
                  <div class="col-md-6"><label class="form-label">Parent / guardian emails</label><textarea class="form-control" name="notify_parent_emails" rows="2" placeholder="comma or new-line separated"><?= h((string) ($settings['notify_parent_emails'] ?? '')) ?></textarea></div>
                  <?php $smsProvider = (string) ($settings['sms_provider'] ?? ''); ?>
                  <div class="col-md-4">
                    <label class="form-label">SMS provider</label>
                    <select class="form-select" name="sms_provider">
                      <option value="" <?= $smsProvider === '' ? 'selected' : '' ?>>Off</option>
                      <option value="bdbulksms" <?= $smsProvider === 'bdbulksms' ? 'selected' : '' ?>>BD Bulk SMS (GreenWeb)</option>
                      <option value="sslwireless" <?= $smsProvider === 'sslwireless' ? 'selected' : '' ?>>SSL Wireless</option>
                      <option value="bulksmsbd" <?= $smsProvider === 'bulksmsbd' ? 'selected' : '' ?>>BulkSMS BD</option>
                      <option value="webhook" <?= $smsProvider === 'webhook' ? 'selected' : '' ?>>Webhook URL</option>
                    </select>
                  </div>
                  <div class="col-md-4"><label class="form-label">API token / API key</label><input class="form-control" type="text" name="sms_api_token" value="<?= h((string) ($settings['sms_api_token'] ?? '')) ?>" autocomplete="off" spellcheck="false" placeholder="API token"></div>
                  <div class="col-md-4"><label class="form-label">Sender ID (SID)</label><input class="form-control" name="sms_sid" value="<?= h((string) ($settings['sms_sid'] ?? '')) ?>" placeholder="Approved sender name"><div class="form-text">Needed for SSL Wireless / BulkSMS BD. Not required for BD Bulk SMS (GreenWeb).</div></div>
                  <div class="col-md-12"><label class="form-label">SMS webhook URL</label><input class="form-control" name="notify_sms_url" value="<?= h((string) ($settings['notify_sms_url'] ?? '')) ?>" placeholder="https://sms.example.com/send?to={mobile}&amp;msg={text}"><div class="form-text">Prefer <strong>BD Bulk SMS (GreenWeb)</strong> with your panel token. Webhook needs <code>{mobile}</code> and <code>{text}</code>; optional <code>{token}</code>. Example: <code>https://api.bdbulksms.net/api.php?token={token}&amp;to={mobile}&amp;message={text}</code></div></div>
                  <div class="col-12"><hr class="my-2"><h6 class="mb-0">Google (SEO &amp; Analytics)</h6></div>
                  <div class="col-md-6"><label class="form-label">Google Analytics ID</label><input class="form-control" name="ga_measurement_id" maxlength="30" value="<?= h((string) ($settings['ga_measurement_id'] ?? '')) ?>" placeholder="G-XXXXXXXXXX" autocomplete="off" spellcheck="false"><div class="form-text">Google Analytics 4 &rarr; Admin &rarr; Data streams &rarr; Measurement ID. Leave blank to disable tracking.</div></div>
                  <div class="col-md-6"><label class="form-label">Search Console verification code</label><input class="form-control" name="gsc_verification" maxlength="120" value="<?= h((string) ($settings['gsc_verification'] ?? '')) ?>" placeholder="content value of the google-site-verification meta tag" autocomplete="off" spellcheck="false"><div class="form-text">Search Console &rarr; Add property &rarr; HTML tag. Paste only the <code>content</code> value.</div></div>
                  <div class="col-12"><hr class="my-2"><h6 class="mb-0">Sidebar</h6></div>
                  <div class="col-12">
                    <div class="form-check form-switch">
                      <input class="form-check-input" type="checkbox" role="switch" id="accountingMenuEnabled" name="accounting_menu_enabled" value="1" <?= (string) ($settings['accounting_menu_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                      <label class="form-check-label" for="accountingMenuEnabled">হিসাব (Accounts) মেনু ও এর সাবমেনু Sidebar-এ দেখান</label>
                    </div>
                  </div>
                  <div class="col-md-6">
                    <?php renderCropperField('logoFile', 'logo_data', 'Logo', 'Crop to 400×400px JPEG, maximum 150KB.'); ?>
                    <?php if (!empty($settings['logo'])): ?>
                      <img src="<?= h(publicSiteUrl($settings['logo'])) ?>" alt="" class="mt-2" style="height:72px">
                    <?php endif; ?>
                  </div>
                </div>
              </div>
              <div class="card-footer"><button class="btn btn-primary">Save settings</button></div>
            </form>
          </div>
        </div>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
