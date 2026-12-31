<?php
$marksheetAddress = formatMarksheetStudentAddress($student);
$marksheetBirth = formatMarksheetBirthDateBn($student['birth_date'] ?? null);
$marksheetReg = formatMarksheetRegNo($student['reg_no'] ?? '');
$marksheetScholarship = formatMarksheetScholarshipLabel($student['scholarship_stipend_info'] ?? '');
$marksheetMobile = trim((string) ($student['mobile'] ?? ''));
$marksheetSectionLabel = $stuSection > 0 ? sectionLabel($db, $stuSection) : '';
$marksheetHasSection = $stuSection > 0 && publicHasDisplayValue($marksheetSectionLabel);
$marksheetMobileDisplay = publicHasDisplayValue($marksheetMobile) ? bnDigits($marksheetMobile) : '—';
$marksheetAddressDisplay = $marksheetAddress !== '' ? $marksheetAddress : '—';
$marksheetBirthDisplay = $marksheetBirth !== '' ? $marksheetBirth : '—';
$marksheetRegDisplay = $marksheetReg !== '' ? $marksheetReg : '—';
$marksheetSectionDisplay = $marksheetHasSection ? $marksheetSectionLabel : '—';
$isMarksheetPdf = !empty($marksheetPdf);
?>
<article class="school-marksheet school-detailed-marksheet" id="<?= h((string) ($marksheetElementId ?? 'printDiv')) ?>"<?= !empty($marksheetShowHeadSeal) ? ' data-seal-page="262" data-seal-single="1"' : '' ?>>
    <table class="marksheet-pdf-header">
        <tr>
            <td class="marksheet-pdf-logo"><img src="<?= h($marksheetLogo) ?>" width="68" height="68" style="width:15mm;height:15mm" alt=""></td>
            <td class="marksheet-pdf-school">
                <h1><?= h((string) $school['school_name_bn']) ?></h1>
                <p class="marksheet-school-address is-labeled"><?= h((string) $school['address']) ?></p>
                <p class="marksheet-school-address is-plain"><?= h(schoolPlainAddress((string) ($school['address'] ?? ''))) ?></p>
                <p class="marksheet-school-meta is-bn">ইআইআইএন: <?= h(bnDigits((string) $school['eiin'])) ?> · মোবাইল: <?= h((string) ($school['mobile'] ?? '')) ?> · ইমেইল: <?= h((string) ($school['email'] ?? '')) ?></p>
                <p class="marksheet-school-meta is-en">EIIN: <?= h((string) ($school['eiin'] ?? '')) ?> · Mobile: <?= h((string) ($school['mobile'] ?? '')) ?></p>
            </td>
            <td class="marksheet-pdf-photo"><img src="<?= h($photo) ?>" width="70" height="88" style="width:16mm;height:20mm" alt=""></td>
            <td class="marksheet-pdf-qr"><?php if ($marksheetQr !== ''): ?><img src="<?= h($marksheetQr) ?>" width="68" height="68" style="width:15mm;height:15mm" alt="মার্কশিট যাচাইয়ের QR কোড"><?php endif; ?></td>
        </tr>
    </table>

    <div class="school-marksheet-title">
        <h2>একাডেমিক ট্রান্সক্রিপ্ট</h2>
        <span><?= h((string) $examName) ?> · শিক্ষাবর্ষ <?= h(bnDigits($sessionYear)) ?></span>
    </div>

    <table class="marksheet-pdf-meta">
        <tr>
            <td class="marksheet-pdf-meta-nest">
                <table class="marksheet-pdf-meta-row is-placement">
                    <tr>
                        <td><div class="ms-label">শ্রেণী</div><div class="ms-value"><?= h(classLabel($db, $classId)) ?></div></td>
                        <td><div class="ms-label">শাখা</div><div class="ms-value"><?= h($marksheetSectionDisplay) ?></div></td>
                        <td><div class="ms-label">রোল</div><div class="ms-value"><?= h(bnDigits((string) $student['cls_roll'])) ?></div></td>
                        <td><div class="ms-label">জন্ম তারিখ</div><div class="ms-value"><?= h($marksheetBirthDisplay) ?></div></td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td class="marksheet-pdf-meta-nest">
                <table class="marksheet-pdf-meta-row is-records">
                    <tr>
                        <td class="is-reg"><div class="ms-label">রেজিঃ নং</div><div class="ms-value"><?= h($marksheetRegDisplay) ?></div></td>
                        <td class="is-stipend"><div class="ms-label">বৃত্তি / উপবৃত্তি</div><div class="ms-value"><?= h($marksheetScholarship) ?></div></td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td class="marksheet-pdf-meta-nest">
                <table class="marksheet-pdf-meta-row is-names">
                    <tr>
                        <td><div class="ms-label">নাম</div><div class="ms-value"><?= marksheetBilingualHtml(
                            (string) ($student['name_ban'] ?? ''),
                            (string) ($student['name_eng'] ?? '')
                        ) ?></div></td>
                        <td><div class="ms-label">পিতার নাম</div><div class="ms-value"><?= marksheetBilingualHtml(
                            (string) ($student['fname_ban'] ?? ''),
                            (string) ($student['fname_eng'] ?? '')
                        ) ?></div></td>
                        <td><div class="ms-label">মাতার নাম</div><div class="ms-value"><?= marksheetBilingualHtml(
                            (string) ($student['mname_ban'] ?? ''),
                            (string) ($student['mname_eng'] ?? '')
                        ) ?></div></td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td class="marksheet-pdf-meta-nest">
                <table class="marksheet-pdf-meta-row is-contact">
                    <tr>
                        <td class="is-address"><div class="ms-label">ঠিকানা</div><div class="ms-value"><?= h($marksheetAddressDisplay) ?></div></td>
                        <td class="is-mobile"><div class="ms-label">মোবাইল</div><div class="ms-value"><?= h($marksheetMobileDisplay) ?></div></td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <?php
      $sheetIncomplete = !empty($sheet['incomplete']);
      $sheetResultLabel = $sheetIncomplete ? 'অসম্পূর্ণ' : ($sheet['failed'] ? 'অকৃতকার্য' : 'উত্তীর্ণ');
      $sheetResultClass = $sheetIncomplete ? '' : ($sheet['failed'] ? 'is-fail' : 'is-pass');
      $sheetGpaLabel = $sheetIncomplete ? '—' : bnDigits(number_format((float) $sheet['gpa'], 2));
      $sheetLetter = $sheetIncomplete ? '—' : (string) $sheet['letter'];
      $sheetRank = $selected['rank'] ?? null;
      $sheetRankLabel = $sheetRank === null || $sheetRank === '' ? '—' : bnDigits((string) (int) $sheetRank);
      $showMeritRank = $showMeritRank ?? true;
    ?>
    <table class="marksheet-pdf-summary">
        <tr>
            <td class="is-result"><div class="ms-label">ফলাফল</div><div class="ms-value <?= h($sheetResultClass) ?>"><?= h($sheetResultLabel) ?></div></td>
            <td class="is-total"><div class="ms-label">মোট নম্বর</div><div class="ms-value"><?= h(bnDigits((string) (int) round((float) $sheet['total']))) ?> / <?= h(bnDigits((string) (int) round((float) $sheet['full_total']))) ?></div></td>
            <td class="is-gpa"><div class="ms-label">জিপিএ</div><div class="ms-value"><?= h($sheetGpaLabel) ?></div></td>
            <td class="is-grade"><div class="ms-label">গ্রেড</div><div class="ms-value"><?= $sheetIncomplete ? '—' : marksheetGradePillHtml($sheetLetter, resultGradeClass($sheetLetter)) ?></div></td>
            <?php if ($showMeritRank): ?><td class="is-rank"><div class="ms-label">মেধাক্রম</div><div class="ms-value"><?= h($sheetRankLabel) ?></div></td><?php endif; ?>
        </tr>
    </table>

    <div class="table-responsive school-marksheet-table-wrap">
        <table class="table school-result-table school-marksheet-table mb-0">
            <thead>
                <tr>
                    <th class="subject-name">বিষয়</th>
                    <th>পূর্ণমান</th>
                    <th>সর্বোচ্চ</th>
                    <th>MCQ</th>
                    <th>CQ</th>
                    <th>Pr</th>
                    <th>প্রাপ্ত নম্বর</th>
                    <th>গ্রেড</th>
                    <th>জিপিএ</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sheet['rows'] as $paper): ?>
                    <?php
                      $subject = $paper['subject'];
                      $subjectName = examRoutineSubjectLabel($subject);
                      if ($subjectName === '') {
                          $subjectName = 'বিষয় ' . bnDigits((string) ($subject['id'] ?? ''));
                      }
                      $paperFail = (string) ($paper['grade'] ?? '') === 'F';
                      $paperFailClass = $paperFail ? ' is-fail' : '';
                    ?>
                    <tr>
                        <td class="subject-name" data-label="বিষয়">
                            <?= h($subjectName) ?>
                            <?php if ((int) ($subject['is_optional'] ?? 0) === 1): ?>
                                <small class="school-subject-note">অতিরিক্ত বিষয় · ৪০-এর বেশি অংশ মোটে যোগ</small>
                            <?php endif; ?>
                        </td>
                        <td data-label="পূর্ণমান"><?= h(bnDigits((string) (int) ($subject['full_marks'] ?? 100))) ?></td>
                        <td data-label="সর্বোচ্চ"><?= h(bnDigits((string) (int) round((float) ($subjectHighestMarks[(int) $subject['id']] ?? 0)))) ?></td>
                        <td data-label="MCQ"><?= $paper['mcq'] === null || $paper['mcq'] === '' ? '—' : h(bnDigits(formatMarkValue($paper['mcq']))) ?></td>
                        <td data-label="CQ"><?= ((int) ($subject['has_cq'] ?? 1) === 1) ? ($paper['cq'] === null || $paper['cq'] === '' ? '—' : h(bnDigits(formatMarkValue($paper['cq'])))) : '—' ?></td>
                        <td data-label="Pr"><?= ((int) ($subject['has_practical'] ?? 0) === 1) ? ($paper['practical'] === null || $paper['practical'] === '' ? '—' : h(bnDigits(formatMarkValue($paper['practical'])))) : '—' ?></td>
                        <td class="marksheet-obtained<?= $paperFailClass ?>" data-label="প্রাপ্ত নম্বর"><?= h(bnDigits((string) (int) round((float) $paper['total']))) ?></td>
                        <td class="marksheet-grade-cell<?= $paperFailClass ?>" data-label="গ্রেড"><?= marksheetGradePillHtml((string) $paper['grade'], resultGradeClass((string) $paper['grade'])) ?></td>
                        <?php $paperGradePoint = gradePoint((string) $paper['grade']); ?>
                        <td class="marksheet-gpa-cell" data-label="জিপিএ">
                            <span class="marksheet-gpa-value"><?= h(bnDigits(number_format($paperGradePoint, 2))) ?></span>
                            <span class="marksheet-gpa-meter" aria-hidden="true"><span style="width: <?= h((string) round(max(0, min(5, $paperGradePoint)) / 5 * 100, 1)) ?>%"></span></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <?php $sheetFailClass = (string) ($sheet['letter'] ?? '') === 'F' ? ' is-fail' : ''; ?>
                <tr>
                    <th colspan="6" class="text-end">সর্বমোট</th>
                    <th class="marksheet-obtained<?= $sheetFailClass ?>" data-label="প্রাপ্ত নম্বর"><?= h(bnDigits((string) (int) round((float) $sheet['total']))) ?></th>
                    <th class="marksheet-grade-cell<?= $sheetFailClass ?>" data-label="গ্রেড"><?= h((string) $sheet['letter']) ?></th>
                    <th data-label="জিপিএ"><?= h(bnDigits(number_format((float) $sheet['gpa'], 2))) ?></th>
                </tr>
            </tfoot>
        </table>
    </div>

    <table class="marksheet-pdf-grade-scale">
        <tr>
            <th>গ্রেডিং স্কেল</th>
            <td>A+ ৮০–১০০ (৫.০০)</td>
            <td>A ৭০–৭৯ (৪.০০)</td>
            <td>A− ৬০–৬৯ (৩.৫০)</td>
            <td>B ৫০–৫৯ (৩.০০)</td>
            <td>C ৪০–৪৯ (২.০০)</td>
            <td>D ৩৩–৩৯ (১.০০)</td>
            <td>F ০–৩২ (০.০০)</td>
        </tr>
    </table>

    <?php if ($failedSubjects !== []): ?>
        <p class="school-marksheet-failed"><strong>অনুত্তীর্ণ বিষয়:</strong>
            <?= h(implode('، ', array_map(
                static fn (array $paper): string => examRoutineSubjectLabel($paper['subject']),
                $failedSubjects
            ))) ?>
        </p>
    <?php endif; ?>
    <?php if ((string) $sheet['remarks'] !== ''): ?>
        <p class="school-marksheet-note mb-0"><strong>মন্তব্য:</strong> <?= h((string) $sheet['remarks']) ?></p>
    <?php endif; ?>
    <?php if (!empty($marksheetShowHeadSeal)): ?>
        <table class="marksheet-head-sign">
            <tr>
                <td><div class="marksheet-head-sign-slot"></div><div class="marksheet-head-sign-label">শ্রেণি শিক্ষক</div></td>
                <td>
                    <?= headTeacherSignatureHtml(12, 0) ?>
                    <div class="marksheet-head-sign-label" style="<?= headTeacherLineCss('border-top:.3mm solid #1a4d3e;padding-top:.5mm;') ?>">
                        <?= headTeacherSealHtml() ?>
                    </div>
                    <?php if (!headTeacherSealActive()): ?><div class="marksheet-head-sign-slot"></div><div class="marksheet-head-sign-label">প্রধান শিক্ষক</div><?php endif; ?>
                </td>
            </tr>
        </table>
    <?php endif; ?>
</article>
<?php if (!$isMarksheetPdf && empty($marksheetBulk)): ?>
<script>
window.MARKSHEET_PRINT = {
  css: <?= json_encode(marksheetPrintDocumentCss(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>,
  base: <?= json_encode(rtrim(publicAbsoluteUrl(''), '/') . '/', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>
};
function printSchoolMarksheet() {
  var sheet = document.getElementById('printDiv');
  if (!sheet || !window.MARKSHEET_PRINT) {
    window.print();
    return;
  }
  var existing = document.getElementById('marksheet-print-frame');
  if (existing) {
    existing.remove();
  }
  var frame = document.createElement('iframe');
  frame.id = 'marksheet-print-frame';
  frame.setAttribute('aria-hidden', 'true');
  frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
  document.body.appendChild(frame);
  var doc = frame.contentDocument || frame.contentWindow.document;
  var html = '<!DOCTYPE html><html lang="bn"><head><meta charset="utf-8">'
    + '<base href="' + String(window.MARKSHEET_PRINT.base).replace(/"/g, '&quot;') + '">'
    + '<title>মার্কশিট প্রিন্ট</title>'
    + '<style>' + window.MARKSHEET_PRINT.css + '</style></head><body>'
    + sheet.outerHTML + '</body></html>';
  doc.open();
  doc.write(html);
  doc.close();
  var win = frame.contentWindow;
  var finished = false;
  var finish = function () {
    if (finished) {
      return;
    }
    finished = true;
    try {
      win.focus();
      win.print();
    } catch (err) {
      window.print();
    } finally {
      setTimeout(function () {
        if (frame.parentNode) {
          frame.parentNode.removeChild(frame);
        }
      }, 1500);
    }
  };
  var images = Array.prototype.slice.call(doc.images || []);
  if (images.length === 0) {
    setTimeout(finish, 50);
    return;
  }
  var pending = images.length;
  var tick = function () {
    pending -= 1;
    if (pending <= 0) {
      finish();
    }
  };
  images.forEach(function (img) {
    if (img.complete) {
      tick();
      return;
    }
    img.addEventListener('load', tick);
    img.addEventListener('error', tick);
  });
  setTimeout(finish, 4000);
}
</script>
<?php endif; ?>
