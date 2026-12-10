<?php
$marksheetAddress = formatMarksheetStudentAddress($student);
$marksheetBirth = formatMarksheetBirthDateBn($student['birth_date'] ?? null);
$marksheetMobile = trim((string) ($student['mobile'] ?? ''));
$marksheetSectionLabel = $stuSection > 0 ? sectionLabel($db, $stuSection) : '';
$marksheetHasSection = $stuSection > 0 && publicHasDisplayValue($marksheetSectionLabel);
$marksheetMobileDisplay = publicHasDisplayValue($marksheetMobile) ? bnDigits($marksheetMobile) : '—';
$marksheetAddressDisplay = $marksheetAddress !== '' ? $marksheetAddress : '—';
$marksheetBirthDisplay = $marksheetBirth !== '' ? $marksheetBirth : '—';
$marksheetSectionDisplay = $marksheetHasSection ? $marksheetSectionLabel : '—';
$isMarksheetPdf = !empty($marksheetPdf);
?>
<article class="school-marksheet school-detailed-marksheet" id="printDiv">
    <table class="marksheet-pdf-header">
        <tr>
            <td class="marksheet-pdf-logo"><img src="<?= h($marksheetLogo) ?>" width="68" height="68" style="width:15mm;height:15mm" alt=""></td>
            <td class="marksheet-pdf-school">
                <h1><?= h((string) $school['school_name_bn']) ?></h1>
                <p><?= h((string) $school['address']) ?></p>
                <p>ইআইআইএন: <?= h(bnDigits((string) $school['eiin'])) ?> · মোবাইল: <?= h((string) ($school['mobile'] ?? '')) ?> · ইমেইল: <?= h((string) ($school['email'] ?? '')) ?></p>
            </td>
            <td class="marksheet-pdf-qr"><?php if ($marksheetQr !== ''): ?><img src="<?= h($marksheetQr) ?>" width="68" height="68" style="width:15mm;height:15mm" alt="মার্কশিট যাচাইয়ের QR কোড"><?php endif; ?></td>
        </tr>
    </table>

    <div class="school-marksheet-title">
        <h2>একাডেমিক ট্রান্সক্রিপ্ট</h2>
        <span><?= h((string) $examName) ?> · শিক্ষাবর্ষ <?= h(bnDigits($sessionYear)) ?></span>
    </div>

    <table class="marksheet-pdf-meta">
        <tr>
            <td class="marksheet-pdf-photo" rowspan="3"><img src="<?= h($photo) ?>" width="70" height="88" style="width:16mm;height:20mm" alt=""></td>
            <td colspan="4" class="marksheet-pdf-meta-nest">
                <table class="marksheet-pdf-meta-row is-placement">
                    <tr>
                        <td><span class="ms-label">শ্রেণী</span><br><span class="ms-value"><?= h(classLabel($db, $classId)) ?></span></td>
                        <td><span class="ms-label">শাখা</span><br><span class="ms-value"><?= h($marksheetSectionDisplay) ?></span></td>
                        <td><span class="ms-label">রোল</span><br><span class="ms-value"><?= h(bnDigits((string) $student['cls_roll'])) ?></span></td>
                        <td><span class="ms-label">জন্ম তারিখ</span><br><span class="ms-value"><?= h($marksheetBirthDisplay) ?></span></td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td colspan="4" class="marksheet-pdf-meta-nest">
                <table class="marksheet-pdf-meta-row is-names">
                    <tr>
                        <td><span class="ms-label">নাম</span><br><span class="ms-value"><?= marksheetBilingualHtml(
                            (string) ($student['name_ban'] ?? ''),
                            (string) ($student['name_eng'] ?? '')
                        ) ?></span></td>
                        <td><span class="ms-label">পিতার নাম</span><br><span class="ms-value"><?= marksheetBilingualHtml(
                            (string) ($student['fname_ban'] ?? ''),
                            (string) ($student['fname_eng'] ?? '')
                        ) ?></span></td>
                        <td><span class="ms-label">মাতার নাম</span><br><span class="ms-value"><?= marksheetBilingualHtml(
                            (string) ($student['mname_ban'] ?? ''),
                            (string) ($student['mname_eng'] ?? '')
                        ) ?></span></td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td colspan="4" class="marksheet-pdf-meta-nest">
                <table class="marksheet-pdf-meta-row is-contact">
                    <tr>
                        <td class="is-address"><span class="ms-label">ঠিকানা</span><br><span class="ms-value"><?= h($marksheetAddressDisplay) ?></span></td>
                        <td class="is-mobile"><span class="ms-label">মোবাইল</span><br><span class="ms-value"><?= h($marksheetMobileDisplay) ?></span></td>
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
    ?>
    <table class="marksheet-pdf-summary">
        <tr>
            <td><span>ফলাফল</span><br><strong class="<?= h($sheetResultClass) ?>"><?= h($sheetResultLabel) ?></strong></td>
            <td><span>মোট নম্বর</span><br><strong><?= h(bnDigits((string) (int) round((float) $sheet['total']))) ?> / <?= h(bnDigits((string) (int) round((float) $sheet['full_total']))) ?></strong></td>
            <td><span>জিপিএ</span><br><strong><?= h($sheetGpaLabel) ?></strong></td>
            <td><span>গ্রেড</span><br><?php if ($isMarksheetPdf): ?><table class="marksheet-pdf-grade-pill"><tr><td class="<?= $sheetIncomplete ? '' : resultGradeClass($sheetLetter) ?>"><?= h($sheetLetter) ?></td></tr></table><?php else: ?><span class="school-grade-pill <?= $sheetIncomplete ? '' : resultGradeClass($sheetLetter) ?>"><?= h($sheetLetter) ?></span><?php endif; ?></td>
            <td><span>মেধাক্রম</span><br><strong><?= h($sheetRankLabel) ?></strong></td>
        </tr>
    </table>

    <div class="table-responsive school-marksheet-table-wrap">
        <table class="table school-result-table school-marksheet-table mb-0">
            <thead>
                <tr>
                    <th>বিষয়</th>
                    <th>পূর্ণমান</th>
                    <th>সর্বোচ্চ</th>
                    <th>MCQ</th>
                    <th>CQ</th>
                    <th>Pr</th>
                    <th>প্রাপ্ত নম্বর</th>
                    <th>গ্রেড</th>
                    <th>জিপি</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sheet['rows'] as $paper): ?>
                    <?php $subject = $paper['subject']; ?>
                    <tr>
                        <td data-label="বিষয়">
                            <?= h((string) ($subject['subject_name_ban'] ?: $subject['subject_name'])) ?>
                            <?php if ((int) ($subject['is_optional'] ?? 0) === 1): ?>
                                <small class="school-subject-note">চতুর্থ বিষয়</small>
                            <?php endif; ?>
                        </td>
                        <td data-label="পূর্ণমান"><?= h(bnDigits((string) (int) ($subject['full_marks'] ?? 100))) ?></td>
                        <td data-label="সর্বোচ্চ"><?= h(bnDigits((string) (int) round((float) ($subjectHighestMarks[(int) $subject['id']] ?? 0)))) ?></td>
                        <td data-label="MCQ"><?= $paper['mcq'] === null || $paper['mcq'] === '' ? '—' : h(bnDigits(formatMarkValue($paper['mcq']))) ?></td>
                        <td data-label="CQ"><?= ((int) ($subject['has_cq'] ?? 1) === 1) ? ($paper['cq'] === null || $paper['cq'] === '' ? '—' : h(bnDigits(formatMarkValue($paper['cq'])))) : '—' ?></td>
                        <td data-label="Pr"><?= ((int) ($subject['has_practical'] ?? 0) === 1) ? ($paper['practical'] === null || $paper['practical'] === '' ? '—' : h(bnDigits(formatMarkValue($paper['practical'])))) : '—' ?></td>
                        <td data-label="প্রাপ্ত নম্বর"><?= h(bnDigits((string) (int) round((float) $paper['total']))) ?></td>
                        <td data-label="গ্রেড"><?php if ($isMarksheetPdf): ?><table class="marksheet-pdf-grade-pill"><tr><td class="<?= resultGradeClass((string) $paper['grade']) ?>"><?= h((string) $paper['grade']) ?></td></tr></table><?php else: ?><span class="school-grade-pill <?= resultGradeClass((string) $paper['grade']) ?>"><?= h((string) $paper['grade']) ?></span><?php endif; ?></td>
                        <td data-label="জিপি"><?= h(bnDigits(number_format(gradePoint((string) $paper['grade']), 2))) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="6" class="text-end">সর্বমোট</th>
                    <th data-label="প্রাপ্ত নম্বর"><?= h(bnDigits((string) (int) round((float) $sheet['total']))) ?></th>
                    <th data-label="গ্রেড"><?= h((string) $sheet['letter']) ?></th>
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
                static fn (array $paper): string => (string) ($paper['subject']['subject_name_ban'] ?: $paper['subject']['subject_name']),
                $failedSubjects
            ))) ?>
        </p>
    <?php endif; ?>
    <?php if ((string) $sheet['remarks'] !== ''): ?>
        <p class="school-marksheet-note mb-0"><strong>মন্তব্য:</strong> <?= h((string) $sheet['remarks']) ?></p>
    <?php endif; ?>
</article>
