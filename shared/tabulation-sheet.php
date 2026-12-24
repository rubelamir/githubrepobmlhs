<?php
declare(strict_types=1);

require_once __DIR__ . '/mpdf-bangla.php';
require_once __DIR__ . '/subject-roster.php';
if (!function_exists('schoolPlainAddress')) {
    require_once dirname(__DIR__) . '/bmlhs/includes/site.php';
}

function tabulationSubjectDisplayName(string $subjectName): string
{
    $normalized = trim($subjectName);
    if ($normalized === '') {
        return $subjectName;
    }

    $map = [
        'পৌরনীতি ও নাগরিকতা' => 'Civics',
        'পৌরনীতি ও নাগরিকতা ' => 'Civics',
        'তথ্য ও যোগাযোগ প্রযুক্তি' => 'ICT',
        'বাংলাদেশ ও বিশ্বপরিচয়' => 'Ban. & Global',
        'বাংলাদেশ ও বিশ্ব পরিচয়' => 'Ban. & Global',
        'বাংলাদেশ ও বিশ্বপরিচয়' => 'Ban. & Global',
        'বাংলাদেশ ও বিশ্ব পরিচয়' => 'Ban. & Global',
    ];

    $direct = $map[$normalized] ?? null;
    if ($direct !== null) {
        return $direct;
    }

    foreach ($map as $bangla => $display) {
        if (strtolower($normalized) === strtolower($bangla)) {
            return $display;
        }
    }

    return $subjectName;
}

function tabulationImportHeaderKey(string $header): ?string
{
    $header = trim(preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header);
    if (in_array(strtolower($header), ['roll', 'section_id', 'student_name'], true)) {
        return strtolower($header);
    }
    if (preg_match('/\[subject:(\d+):(mcq|cq|practical)\]$/i', $header, $match) === 1) {
        return 'subject:' . (int) $match[1] . ':' . strtolower($match[2]);
    }

    return null;
}

/**
 * @param list<list<string|int|float|null>> $rows
 */
function tabulationXlsxBytes(array $rows, string $sheetName = 'Tabulation'): string
{
    if (!class_exists(ZipArchive::class)) {
        throw new RuntimeException('সার্ভারে XLSX তৈরির জন্য Zip extension চালু নেই।');
    }

    $escape = static fn (string $value): string => htmlspecialchars(
        preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '',
        ENT_QUOTES | ENT_XML1,
        'UTF-8'
    );
    $columnName = static function (int $number): string {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + ($number % 26)) . $name;
            $number = intdiv($number, 26);
        }

        return $name;
    };
    $sheetRows = '';
    foreach ($rows as $rowIndex => $row) {
        $cells = '';
        foreach ($row as $columnIndex => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $cellRef = $columnName($columnIndex + 1) . ($rowIndex + 1);
            $cells .= '<c r="' . $cellRef . '" t="inlineStr"><is><t xml:space="preserve">'
                . $escape((string) $value)
                . '</t></is></c>';
        }
        $sheetRows .= '<row r="' . ($rowIndex + 1) . '">' . $cells . '</row>';
    }

    $temporaryPath = tempnam(sys_get_temp_dir(), 'tabulation-xlsx-');
    if ($temporaryPath === false) {
        throw new RuntimeException('Excel template তৈরি করা যায়নি।');
    }

    $zip = new ZipArchive();
    $opened = false;
    try {
        if ($zip->open($temporaryPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Excel template তৈরি করা যায়নি।');
        }
        $opened = true;
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="' . $escape(mb_substr($sheetName, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets>'
                . '</workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '</Relationships>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
                . $sheetRows
                . '</sheetData></worksheet>',
        ];
        foreach ($files as $name => $contents) {
            if (!$zip->addFromString($name, $contents)) {
                throw new RuntimeException('Excel template তৈরি করা যায়নি।');
            }
        }
        if (!$zip->close()) {
            throw new RuntimeException('Excel template তৈরি করা যায়নি।');
        }
        $opened = false;
        $bytes = file_get_contents($temporaryPath);
        if ($bytes === false) {
            throw new RuntimeException('Excel template তৈরি করা যায়নি।');
        }

        return $bytes;
    } finally {
        if ($opened) {
            $zip->close();
        }
        unlink($temporaryPath);
    }
}

/**
 * @param list<array<string, mixed>> $students
 * @param list<array<string, mixed>> $subjects
 * @param array<string, array<int, array<int, array<string, mixed>>>> $marks
 * @return list<array<string, mixed>>
 */
function buildTabulationSheetRows(array $students, array $subjects, array $marks): array
{
    $rows = [];
    foreach ($students as $student) {
        $roll = (string) ($student['cls_roll'] ?? '');
        $sectionId = (int) ($student['sections'] ?? 0);
        $cells = [];
        $total = 0.0;
        $complete = true;
        $failed = false;
        $hasAnyMarks = false;
        $papers = [];
        $unresolvedGroups = [];
        $studentChoices = is_array($student['subject_choices'] ?? null) ? $student['subject_choices'] : [];
        $choiceInts = [];
        foreach ($studentChoices as $choiceGroup => $choiceValue) {
            $choiceInts[(string) $choiceGroup] = (int) $choiceValue;
        }
        $resolvedSubjects = [];
        foreach ($subjects as $column) {
            $sourceIds = $column['source_ids'] ?? [];
            $sid = (int) ($sourceIds[$sectionId] ?? $sourceIds[0] ?? 0);
            $sourceSection = isset($sourceIds[$sectionId]) ? $sectionId : 0;
            $resolvedSubjects[] = [
                'id' => $sid,
                'subject_name' => (string) ($column['subject_name'] ?? ''),
                'subject_name_ban' => (string) ($column['subject_name_ban'] ?? ''),
                'choice_group' => (string) ($column['choice_group_by_section'][$sourceSection] ?? $column['choice_group'] ?? ''),
                'is_optional' => (int) ($column['optional_by_section'][$sourceSection] ?? $column['is_optional'] ?? 0),
            ];
        }
        $fourthId = function_exists('resolveEffectiveFourthSubjectId')
            ? resolveEffectiveFourthSubjectId($resolvedSubjects, $choiceInts)
            : (function_exists('resolveStudentFourthSubjectId')
                ? resolveStudentFourthSubjectId($resolvedSubjects, $choiceInts)
                : null);

        foreach ($subjects as $subject) {
            $sourceIds = $subject['source_ids'] ?? [];
            $sourceId = $sourceIds[$sectionId] ?? $sourceIds[0] ?? 0;
            $subjectId = (int) $sourceId;
            $subjectSourceSectionId = isset($sourceIds[$sectionId]) ? $sectionId : 0;
            $resolved = $subject;
            $resolved['id'] = $subjectId;
            $resolved['audience_religion'] = (string) ($subject['audience_by_section'][$subjectSourceSectionId] ?? $subject['audience_religion'] ?? '');
            $resolved['choice_group'] = (string) ($subject['choice_group_by_section'][$subjectSourceSectionId] ?? $subject['choice_group'] ?? '');
            $group = subjectChoiceGroup($resolved['choice_group']);
            $picked = $group === '' ? null : ($student['subject_choices'][$group] ?? null);
            $picked = $picked === null || $picked === '' ? null : (int) $picked;
            $audience = subjectAudienceReligion($resolved['audience_religion']);
            $audienceMatches = $audience === '' || strcasecmp($audience, trim((string) ($student['religion'] ?? ''))) === 0;
            if ($group !== '' && $audienceMatches && $picked === null) {
                $unresolvedGroups[$group] = true;
            }
            $applicable = $subjectId > 0 && subjectAppliesToStudent(
                $resolved,
                (string) ($student['religion'] ?? ''),
                $picked,
                $subjectId,
                $choiceInts,
                $resolvedSubjects
            );
            $curriculumOptional = (int) ($subject['optional_by_section'][$subjectSourceSectionId] ?? $subject['is_optional'] ?? 0) === 1;
            $resolved['is_optional'] = $curriculumOptional ? 1 : 0;
            $optional = function_exists('subjectIsOptionalForStudent')
                ? subjectIsOptionalForStudent($resolved, $fourthId)
                : $curriculumOptional;
            $rules = function_exists('subjectComponentRules') ? subjectComponentRules($subject) : ['mcq' => null, 'cq' => null, 'practical' => null];
            $combinedPass = function_exists('subjectUsesCombinedMcqCqPass') && subjectUsesCombinedMcqCqPass($subject);
            $passMcq = !$combinedPass && is_array($rules['mcq'] ?? null) ? (float) $rules['mcq']['pass'] : null;
            $passCq = !$combinedPass && is_array($rules['cq'] ?? null) ? (float) $rules['cq']['pass'] : null;
            $passPractical = is_array($rules['practical'] ?? null) ? (float) $rules['practical']['pass'] : null;
            $mark = $subjectId > 0
                ? ($marks[$roll][$sectionId][$subjectId] ?? $marks[$roll][0][$subjectId] ?? null)
                : null;
            $hasMcq = (int) ($subject['has_mcq'] ?? 0) === 1;
            $hasCq = (int) ($subject['has_cq'] ?? 0) === 1;
            $hasPractical = (int) ($subject['has_practical'] ?? 0) === 1;
            $mcq = $hasMcq && is_array($mark) && $mark['mcq'] !== null ? (float) $mark['mcq'] : null;
            $cq = $hasCq && is_array($mark) && $mark['cq'] !== null ? (float) $mark['cq'] : null;
            $practical = $hasPractical && is_array($mark) && $mark['practical'] !== null
                ? (float) $mark['practical']
                : null;
            $subjectHasMarks = $applicable && is_array($mark) && ($mcq !== null || $cq !== null || $practical !== null);
            $subjectTotal = $subjectHasMarks
                ? (float) ($mcq ?? 0) + (float) ($cq ?? 0) + (float) ($practical ?? 0)
                : null;

            if ($subjectHasMarks) {
                $hasAnyMarks = true;
                $total += $optional
                    ? fourthSubjectExtraMarks((float) $subjectTotal)
                    : (float) $subjectTotal;
                $grade = subjectPaperGrade($subject, $mcq, $cq, $practical);
                $papers[] = [
                    'grade' => $grade,
                    'optional' => $optional,
                ];
            } elseif ($applicable && !$optional) {
                $complete = false;
            }
            if ($subjectHasMarks && $applicable && !$optional) {
                if ($grade === 'F') {
                    $failed = true;
                }
            }

            $cells[] = [
                'mcq' => $mcq,
                'cq' => $cq,
                'practical' => $practical,
                'total' => $subjectTotal,
                'applicable' => $applicable,
                'optional' => $optional && $applicable,
                'pass_mcq' => $passMcq,
                'pass_cq' => $passCq,
                'pass_practical' => $passPractical,
            ];
        }

        if ($unresolvedGroups !== []) {
            $complete = false;
        }

        $result = !$complete || !$hasAnyMarks ? 'অসম্পূর্ণ' : ($failed ? 'অকৃতকার্য' : 'উত্তীর্ণ');
        $displayResult = $result === 'অসম্পূর্ণ' ? '' : $result;
        $gpaResult = $result === 'অসম্পূর্ণ'
            ? null
            : examResultGpa($papers);
        $rows[] = [
            'student' => $student,
            'cells' => $cells,
            'total' => $total,
            'gpa' => $gpaResult['gpa'] ?? null,
            'letter' => $gpaResult['letter'] ?? '',
            'result' => $result,
            'display_result' => $displayResult,
            'rank' => null,
            'rankable' => $result !== 'অসম্পূর্ণ',
        ];
    }

    $rankIndexes = [];
    foreach ($rows as $index => $row) {
        if ($row['rankable']) {
            $rankIndexes[] = $index;
        }
    }
    usort(
        $rankIndexes,
        static function (int $left, int $right) use ($rows): int {
            $totalOrder = (float) $rows[$right]['total'] <=> (float) $rows[$left]['total'];
            if ($totalOrder !== 0) {
                return $totalOrder;
            }

            $leftRoll = (string) ($rows[$left]['student']['cls_roll'] ?? '');
            $rightRoll = (string) ($rows[$right]['student']['cls_roll'] ?? '');
            if (ctype_digit($leftRoll) && ctype_digit($rightRoll)) {
                return (int) $leftRoll <=> (int) $rightRoll;
            }

            return strnatcasecmp($leftRoll, $rightRoll);
        }
    );

    $rank = 1;
    foreach ($rankIndexes as $position => $rowIndex) {
        $rows[$rowIndex]['rank'] = $rank;
        $nextIndex = $rankIndexes[$position + 1] ?? null;
        if ($nextIndex !== null && abs((float) $rows[$nextIndex]['total'] - (float) $rows[$rowIndex]['total']) >= 0.005) {
            $rank = $position + 2;
        }
    }

    return $rows;
}

/**
 * @param list<array<string, mixed>> $subjects
 * @param list<array<string, mixed>> $rows
 * @param array<string, mixed> $settings
 */
function outputTabulationSheetPdf(
    array $subjects,
    array $rows,
    array $settings,
    string $examName,
    string $className,
    string $sectionName,
    string $sessionYear,
    string $filename
): void {
    if ($rows === []) {
        throw new RuntimeException('এই ফিল্টারে কোনো শিক্ষার্থী পাওয়া যায়নি।');
    }

    $mpdf = createBanglaMpdf(
        trim((string) ($settings['school_name_bn'] ?? '')) . ' - টেবুলেশন শীট',
        trim((string) ($settings['school_name_bn'] ?? 'School Admin')),
        'Legal',
        'L'
    );
    $mpdf->SetMargins(8, 8, 10);
    $mpdf->SetAutoPageBreak(true, 8);
    $mpdf->WriteHTML(tabulationSheetPdfCss(), \Mpdf\HTMLParserMode::HEADER_CSS);
    $mpdf->WriteHTML(
        tabulationSheetPdfHtml($subjects, $rows, $settings, $examName, $className, $sectionName, $sessionYear),
        \Mpdf\HTMLParserMode::HTML_BODY
    );
    $safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'tabulation-sheet.pdf';
    $mpdf->Output($safe, \Mpdf\Output\Destination::DOWNLOAD);
}

function tabulationSheetPdfCss(): string
{
    return <<<'CSS'
body { font-family: hindsiliguri, sans-serif; color: #16231e; font-size: 7pt; }
.ts-head { width: 100%; border-collapse: collapse; border-bottom: .35mm solid #315849; margin-bottom: 2mm; }
.ts-head td { vertical-align: middle; padding: 0 0 1.5mm; }
.ts-logo-cell { width: 20mm; }
.ts-logo { width: 17mm; height: 17mm; }
.ts-brand { text-align: center; }
.ts-school { font-size: 16pt; font-weight: bold; color: #174936; }
.ts-meta { font-size: 8pt; color: #374b43; }
.ts-title { text-align: center; margin: 1.5mm 0 2.5mm; font-size: 9pt; }
.ts-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 8.2pt; }
.ts-table th, .ts-table td { border: .2mm solid #687b72; padding: 1mm .55mm; vertical-align: middle; }
.ts-table thead th { background-color: #e5ede9; color: #173b2d; font-weight: bold; text-align: center; }
.ts-table col.ts-mark-cell { width: 7mm; }
.ts-table .ts-subject-label { display: block; width: 14mm; max-width: 100%; margin: 0 auto; white-space: normal; word-wrap: break-word; }
.ts-table .ts-mark-cell { box-sizing: border-box; width: 7mm; min-width: 7mm; max-width: 7mm; white-space: nowrap; }
.ts-table .ts-roll-cell { box-sizing: border-box; width: 10mm; min-width: 10mm; max-width: 10mm; white-space: nowrap; font-weight: bold; }
.ts-table .ts-name-cell { box-sizing: border-box; width: 30mm; min-width: 30mm; max-width: 30mm; white-space: normal; word-wrap: break-word; }
.ts-table .ts-total-cell, .ts-table .ts-gpa-cell, .ts-table .ts-rank-cell { box-sizing: border-box; width: 9mm; min-width: 9mm; max-width: 9mm; white-space: nowrap; }
.ts-table .ts-result-cell { box-sizing: border-box; width: 17mm; min-width: 17mm; max-width: 17mm; white-space: nowrap; font-weight: bold; }
.ts-table tbody tr.alt td { background-color: #f3f7f5; }
.tabulation-fourth-marker { color: #8a5b00; font-size: 7pt; font-weight: bold; }
.ts-table td.center { text-align: center; }
.ts-pass { color: #12613d; font-weight: bold; }
.ts-fail { color: #a12727; font-weight: bold; }
.ts-pending { color: #725314; font-weight: bold; }
.ts-below-pass { color: #c62828; font-weight: bold; }
CSS;
}

/**
 * @param list<array<string, mixed>> $subjects
 * @param list<array<string, mixed>> $rows
 * @param array<string, mixed> $settings
 */
function tabulationSheetPdfHtml(
    array $subjects,
    array $rows,
    array $settings,
    string $examName,
    string $className,
    string $sectionName,
    string $sessionYear
): string {
    $logoPath = mpdfSchoolLogoPath($settings);
    $logo = $logoPath !== '' && is_file($logoPath) ? str_replace('\\', '/', $logoPath) : '';
    $schoolName = trim((string) ($settings['school_name_bn'] ?? ''));
    $address = schoolPlainAddress((string) ($settings['address'] ?? ''));
    $eiin = trim((string) ($settings['eiin'] ?? ''));
    $mobile = publicStaffMobileDisplay((string) ($settings['mobile'] ?? ''));
    $meta = $eiin !== '' ? 'EIIN: ' . h($eiin) : '';
    if ($eiin !== '' && $mobile !== '') {
        $meta .= ' · ';
    }
    if ($mobile !== '') {
        $meta .= 'মোবাইল: ' . h($mobile);
    }
    $html = '<table class="ts-head"><tr><td class="ts-logo-cell">'
        . ($logo !== '' ? '<img class="ts-logo" src="' . h($logo) . '" alt="">' : '')
        . '</td><td class="ts-brand"><div class="ts-school">' . h($schoolName) . '</div>'
        . ($address !== '' ? '<div class="ts-meta">' . h($address) . '</div>' : '')
        . ($meta !== '' ? '<div class="ts-meta">' . $meta . '</div>' : '')
        . '</td><td class="ts-logo-cell"></td></tr></table>';
    $sectionLabel = $sectionName !== '' ? ' · ' . $sectionName : '';
    $html .= '<div class="ts-title"><strong>পরীক্ষার টেবুলেশন শীট</strong><br>'
        . h($examName) . ' · ' . h($className) . h($sectionLabel)
        . ' · শিক্ষাবর্ষ ' . h(bnDigits($sessionYear)) . '</div>';
    $html .= tabulationSheetTableHtml($subjects, $rows);

    return $html;
}

/**
 * @param list<array<string, mixed>> $subjects
 * @param list<array<string, mixed>> $rows
 */
function tabulationSheetTableHtml(array $subjects, array $rows): string
{
    $markCellAttributes = ' width="7mm" style="width:7mm;min-width:7mm;max-width:7mm"';
    $html = '<table class="ts-table" repeat_header="1"><colgroup>'
        . '<col class="ts-roll-cell" width="10mm" style="width:10mm">'
        . '<col class="ts-name-cell" width="30mm" style="width:30mm">';
    foreach ($subjects as $subject) {
        if ((int) ($subject['has_mcq'] ?? 0) === 1) {
            $html .= '<col class="ts-mark-cell" width="7mm" style="width:7mm">';
        }
        if ((int) ($subject['has_cq'] ?? 0) === 1) {
            $html .= '<col class="ts-mark-cell" width="7mm" style="width:7mm">';
        }
        if ((int) ($subject['has_practical'] ?? 0) === 1) {
            $html .= '<col class="ts-mark-cell" width="7mm" style="width:7mm">';
        }
        if (tabulationSubjectColumnCount($subject) === 1
            && (int) ($subject['has_mcq'] ?? 0) + (int) ($subject['has_cq'] ?? 0) + (int) ($subject['has_practical'] ?? 0) === 0
        ) {
            $html .= '<col class="ts-mark-cell" width="7mm" style="width:7mm">';
        }
    }
    $html .= '<col class="ts-total-cell" width="9mm" style="width:9mm">'
        . '<col class="ts-gpa-cell" width="9mm" style="width:9mm">'
        . '<col class="ts-result-cell" width="17mm" style="width:17mm">'
        . '<col class="ts-rank-cell" width="9mm" style="width:9mm">'
        . '</colgroup><thead><tr>'
        . '<th class="ts-roll-cell" rowspan="2">রোল</th><th class="ts-name-cell" rowspan="2">শিক্ষার্থীর নাম</th>';
    foreach ($subjects as $subject) {
        $subjectLabel = tabulationSubjectDisplayName((string) ($subject['subject_name_ban'] ?: $subject['subject_name']));
        $subjectWidth = 7 * tabulationSubjectColumnCount($subject);
        $html .= '<th colspan="' . tabulationSubjectColumnCount($subject) . '" width="' . $subjectWidth
            . 'mm" style="width:' . $subjectWidth . 'mm;max-width:' . $subjectWidth
            . 'mm;white-space:normal;word-wrap:break-word">'
            . '<span class="ts-subject-label" style="display:block;width:' . $subjectWidth
            . 'mm;max-width:' . $subjectWidth . 'mm;white-space:normal;word-wrap:break-word">'
            . h($subjectLabel)
            . '</span></th>';
    }
    $html .= '<th class="ts-total-cell" rowspan="2">মোট</th><th class="ts-gpa-cell" rowspan="2">জিপিএ</th>'
        . '<th class="ts-result-cell" rowspan="2">ফলাফল</th><th class="ts-rank-cell" rowspan="2">মেধাক্রম</th></tr><tr>';
    foreach ($subjects as $subject) {
        if ((int) ($subject['has_mcq'] ?? 0) === 1) {
            $html .= '<th class="ts-mark-cell"' . $markCellAttributes . '>MCQ</th>';
        }
        if ((int) ($subject['has_cq'] ?? 0) === 1) {
            $html .= '<th class="ts-mark-cell"' . $markCellAttributes . '>CQ</th>';
        }
        if ((int) ($subject['has_practical'] ?? 0) === 1) {
            $html .= '<th class="ts-mark-cell"' . $markCellAttributes . '>Pr</th>';
        }
        if (tabulationSubjectColumnCount($subject) === 1
            && (int) ($subject['has_mcq'] ?? 0) + (int) ($subject['has_cq'] ?? 0) + (int) ($subject['has_practical'] ?? 0) === 0
        ) {
            $html .= '<th class="ts-mark-cell"' . $markCellAttributes . '>—</th>';
        }
    }
    $html .= '</tr></thead><tbody>';
    foreach ($rows as $index => $row) {
        $student = $row['student'];
        $html .= '<tr' . ($index % 2 === 1 ? ' class="alt"' : '') . '>'
            . '<td class="center ts-roll-cell">' . h((string) ($student['cls_roll'] ?? '')) . '</td>'
            . '<td class="ts-name-cell">' . h((string) ($student['name_ban'] ?? $student['name_eng'] ?? '')) . '</td>';
        foreach ($subjects as $subjectIndex => $subject) {
            $cell = $row['cells'][$subjectIndex] ?? [];
            $markIndicatorPending = !empty($cell['optional']);
            if ((int) ($subject['has_mcq'] ?? 0) === 1) {
                $html .= tabulationPdfMarkCell(
                    $cell['mcq'] ?? null,
                    isset($cell['pass_mcq']) ? (float) $cell['pass_mcq'] : null,
                    $markIndicatorPending
                );
                $markIndicatorPending = false;
            }
            if ((int) ($subject['has_cq'] ?? 0) === 1) {
                $html .= tabulationPdfMarkCell(
                    $cell['cq'] ?? null,
                    isset($cell['pass_cq']) ? (float) $cell['pass_cq'] : null,
                    $markIndicatorPending
                );
                $markIndicatorPending = false;
            }
            if ((int) ($subject['has_practical'] ?? 0) === 1) {
                $html .= tabulationPdfMarkCell(
                    $cell['practical'] ?? null,
                    isset($cell['pass_practical']) ? (float) $cell['pass_practical'] : null,
                    $markIndicatorPending
                );
                $markIndicatorPending = false;
            }
            if (tabulationSubjectColumnCount($subject) === 1
                && (int) ($subject['has_mcq'] ?? 0) + (int) ($subject['has_cq'] ?? 0) + (int) ($subject['has_practical'] ?? 0) === 0
            ) {
                $html .= '<td class="center ts-mark-cell"' . $markCellAttributes . '>—'
                    . tabulationFourthSubjectMarker($markIndicatorPending) . '</td>';
            }
        }
        $resultCode = (string) ($row['result'] ?? '');
        $resultClass = $resultCode === 'উত্তীর্ণ' ? 'ts-pass' : ($resultCode === 'অকৃতকার্য' ? 'ts-fail' : 'ts-pending');
        $resultText = (string) ($row['display_result'] ?? $resultCode);
        $resultHtml = $resultText !== '' ? h($resultText) : '—';
        $html .= '<td class="center ts-total-cell"><strong>' . h(formatMarkValue(number_format((float) $row['total'], 2, '.', ''))) . '</strong></td>'
            . '<td class="center ts-gpa-cell">' . (isset($row['gpa']) ? h(bnDigits(number_format((float) $row['gpa'], 2))) : '—') . '</td>'
            . '<td class="center ts-result-cell ' . $resultClass . '">' . $resultHtml . '</td>'
            . '<td class="center ts-rank-cell">' . ($row['rank'] !== null ? h(bnDigits((string) $row['rank'])) : '—') . '</td></tr>';
    }
    $html .= '</tbody></table><div class="ts-meta" style="margin-top:2mm">* চিহ্নিত বিষয়টি শিক্ষার্থীর অতিরিক্ত বিষয়; এর ৪০-এর বেশি নম্বরটুকু মোটে যোগ হয়। আবশ্যিক বিষয়ে যেকোনো অংশে (CQ, MCQ বা Practical) ফেল করলে অকৃতকার্য। অতিরিক্ত বিষয়ে ফেল সামগ্রিক ফেল নয়। অসম্পূর্ণ নম্বরের শিক্ষার্থীরা মেধাক্রমে অন্তর্ভুক্ত নয়।</div>';

    return $html;
}

function tabulationPdfMarkCell(?float $mark, ?float $passMarks, bool $isFourthSubject = false): string
{
    $class = $mark !== null && $passMarks !== null && $mark < $passMarks ? 'center ts-below-pass' : 'center';

    return '<td class="' . $class . ' ts-mark-cell" width="7mm" style="width:7mm;min-width:7mm;max-width:7mm">'
        . tabulationMarkValue($mark) . tabulationFourthSubjectMarker($isFourthSubject) . '</td>';
}

function tabulationSubjectColumnCount(array $subject): int
{
    return max(
        1,
        (int) ($subject['has_mcq'] ?? 0)
            + (int) ($subject['has_cq'] ?? 0)
            + (int) ($subject['has_practical'] ?? 0)
    );
}

function tabulationFourthSubjectMarker(bool $isFourthSubject): string
{
    return $isFourthSubject
        ? '<sup class="tabulation-fourth-marker" title="অতিরিক্ত বিষয়">*</sup>'
        : '';
}

function tabulationMarkValue(?float $mark): string
{
    return $mark === null ? '—' : h(formatMarkValue(number_format($mark, 2, '.', '')));
}
