<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once dirname(__DIR__, 2) . '/bmlhs/includes/site.php';
require_once dirname(__DIR__, 2) . '/shared/tabulation-sheet.php';
require_once dirname(__DIR__, 2) . '/shared/student-import.php';
requireAuthentication('../examples/login-v2.php');
requirePanelModule('tabulation-sheet');

$teacher = getAuthenticatedTeacher();
$canImportTabulation = canViewAllMarksheets($teacher);
$isImportPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    && isset($_POST['import_tabulation']);
$requestData = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : $_GET;
$db = getDatabaseConnection();
$settings = schoolSettings($db);
$basePath = '../';
$pageTitle = 'পরীক্ষার টেবুলেশন শীট | School Admin';
$exams = schoolExams($db, true);
$classes = schoolClasses($db, true);
$examId = (int) ($requestData['exam'] ?? 0);
$classId = (int) ($requestData['cls'] ?? 0);
$sectionId = (int) ($requestData['sections'] ?? 0);
$sessionYear = normalizeSessionYear((string) ($requestData['session_year'] ?? date('Y')));
$loadSheet = (string) ($_GET['load'] ?? '') === '1' || $isImportPost;
$sections = $classId > 0 ? schoolSections($db, $classId, true) : [];
$sectionId = studentFilterSectionId($sections, $classId, $sectionId);
$filterNotice = $loadSheet ? studentFilterSelectionNotice($sections, $classId, $sectionId) : '';
if ($filterNotice !== '') {
    $loadSheet = false;
}
$subjects = [];
$students = [];
$sheetRows = [];
$examName = '';
$className = $classId > 0 ? classLabel($db, $classId) : '';
$sectionName = $sectionId > 0 ? sectionLabel($db, $sectionId) : '';
$printLogo = !empty($settings['logo']) ? publicSiteUrl((string) $settings['logo']) : '';

foreach ($exams as $exam) {
    if ((int) $exam['id'] === $examId) {
        $examName = trim((string) ($exam['exam_name_bangla'] ?? $exam['exam_name_english'] ?? ''));
        break;
    }
}

if ($classId > 0) {
    if ($sectionId > 0) {
        $subjects = classSubjects($db, $classId, $sectionId);
        foreach ($subjects as &$subject) {
            $subject['source_ids'] = [(int) $subject['section_id'] => (int) $subject['id']];
            $subject['optional_by_section'] = [(int) $subject['section_id'] => (int) $subject['is_optional']];
            $subject['pass_marks_by_section'] = [(int) $subject['section_id'] => (int) $subject['pass_marks']];
            $subject['audience_by_section'] = [(int) $subject['section_id'] => (string) ($subject['audience_religion'] ?? '')];
            $subject['choice_group_by_section'] = [(int) $subject['section_id'] => (string) ($subject['choice_group'] ?? '')];
        }
        unset($subject);
    } else {
        $classWideSubjects = classSubjects($db, $classId, 0);
        $sectionSubjectRows = [];
        foreach ($sections as $section) {
            $sourceSectionId = (int) $section['id'];
            $sectionSubjectRows[$sourceSectionId] = classSubjects($db, $classId, $sourceSectionId);
        }
        $hasSectionSubjects = array_filter($sectionSubjectRows, static fn (array $rows): bool => $rows !== []) !== [];
        if (!$hasSectionSubjects) {
            foreach ($classWideSubjects as $subject) {
                $subject['source_ids'] = [0 => (int) $subject['id']];
                $subject['optional_by_section'] = [0 => (int) $subject['is_optional']];
                $subject['pass_marks_by_section'] = [0 => (int) $subject['pass_marks']];
                $subject['audience_by_section'] = [0 => (string) ($subject['audience_religion'] ?? '')];
                $subject['choice_group_by_section'] = [0 => (string) ($subject['choice_group'] ?? '')];
                $subjects[] = $subject;
            }
        } else {
            foreach ($sectionSubjectRows as $sourceSectionId => $sectionSubjects) {
                if ($sectionSubjects === []) {
                    $sectionSubjects = $classWideSubjects;
                }
                foreach ($sectionSubjects as $subject) {
                    $name = trim((string) ($subject['subject_name_ban'] ?: $subject['subject_name']));
                    $code = trim((string) ($subject['subject_code'] ?? ''));
                    $key = $code !== '' ? 'code:' . mb_strtolower($code) : 'name:' . mb_strtolower($name);
                    if (!isset($subjects[$key])) {
                        $subject['source_ids'] = [];
                        $subjects[$key] = $subject;
                    }
                    $sourceId = (int) ($subject['section_id'] ?? 0);
                    $sourceMapKey = $sourceId > 0 ? $sourceSectionId : 0;
                    $subjects[$key]['source_ids'][$sourceMapKey] = (int) $subject['id'];
                    $subjects[$key]['optional_by_section'][$sourceMapKey] = (int) $subject['is_optional'];
                    $subjects[$key]['pass_marks_by_section'][$sourceMapKey] = (int) $subject['pass_marks'];
                    $subjects[$key]['audience_by_section'][$sourceMapKey] = (string) ($subject['audience_religion'] ?? '');
                    $subjects[$key]['choice_group_by_section'][$sourceMapKey] = (string) ($subject['choice_group'] ?? '');
                    $subjects[$key]['has_mcq'] = max((int) $subjects[$key]['has_mcq'], (int) $subject['has_mcq']);
                    $subjects[$key]['has_cq'] = max((int) $subjects[$key]['has_cq'], (int) $subject['has_cq']);
                    $subjects[$key]['has_practical'] = max((int) $subjects[$key]['has_practical'], (int) $subject['has_practical']);
                    $subjects[$key]['is_optional'] = min((int) $subjects[$key]['is_optional'], (int) $subject['is_optional']);
                    $subjects[$key]['full_marks'] = max((int) $subjects[$key]['full_marks'], (int) $subject['full_marks']);
                    $subjects[$key]['pass_marks'] = max((int) $subjects[$key]['pass_marks'], (int) $subject['pass_marks']);
                }
            }
            $subjects = array_values($subjects);
        }
    }
}

$importColumns = [];
$importSubjectRows = [];
if ($classId > 0) {
    $rawSubjectsBySection = [];
    foreach ($subjects as $subject) {
        foreach ($subject['source_ids'] ?? [] as $sourceSectionId => $sourceSubjectId) {
            $sourceSectionId = (int) $sourceSectionId;
            if (!isset($rawSubjectsBySection[$sourceSectionId])) {
                $rawSubjectsBySection[$sourceSectionId] = classSubjects($db, $classId, $sourceSectionId);
            }
            foreach ($rawSubjectsBySection[$sourceSectionId] as $rawSubject) {
                if ((int) $rawSubject['id'] === (int) $sourceSubjectId) {
                    $importSubjectRows[(int) $sourceSubjectId] = $rawSubject;
                    break;
                }
            }
        }
    }
    foreach ($subjects as $subjectIndex => $subject) {
        foreach ($subject['source_ids'] ?? [] as $sourceSubjectId) {
            $sourceSubjectId = (int) $sourceSubjectId;
            $rawSubject = $importSubjectRows[$sourceSubjectId] ?? null;
            if ($rawSubject === null) {
                continue;
            }
            foreach (['mcq', 'cq', 'practical'] as $component) {
                if ((int) ($rawSubject['has_' . $component] ?? 0) !== 1) {
                    continue;
                }
                $key = 'subject:' . $sourceSubjectId . ':' . $component;
                $importColumns[$key] = [
                    'subject_id' => $sourceSubjectId,
                    'subject_index' => $subjectIndex,
                    'component' => $component,
                    'subject' => $rawSubject,
                    'label' => trim((string) ($rawSubject['subject_name_ban'] ?: $rawSubject['subject_name']))
                        . ' [' . $key . ']',
                ];
            }
        }
    }
}

$query = [
    'exam' => $examId,
    'cls' => $classId,
    'sections' => $sectionId,
    'session_year' => $sessionYear,
    'load' => '1',
];
$pdfQuery = ['download' => 'pdf'] + $query;
$templateQuery = ['download' => 'xlsx-template'] + $query;
$pdfFile = 'tabulation-' . preg_replace('/[^A-Za-z0-9]+/', '', $sessionYear)
    . '-e' . $examId . '-c' . $classId . ($sectionId > 0 ? '-s' . $sectionId : '') . '.pdf';

if ($loadSheet && $examName !== '' && $classId > 0 && $sessionYear !== '' && $subjects !== []) {
    $religionColumn = columnExists($db, 'students_info', 'religion') ? ', s.religion' : '';
    $sql = 'SELECT s.id, s.name_ban, s.name_eng, s.cls_roll, s.sections' . $religionColumn . '
            FROM students_info s' . studentsListJoinSql() . '
            WHERE s.status = 1 AND s.cls = :cls AND s.session_year = :session_year';
    $params = ['cls' => $classId, 'session_year' => $sessionYear];
    if ($sectionId > 0) {
        $sql .= ' AND s.sections = :sections';
        $params['sections'] = (string) $sectionId;
    }
    $sql .= ' ORDER BY ' . studentsListOrderSql();
    $students = fetchRows($db, $sql, $params);
    $choiceMap = studentSubjectChoiceMap(
        $db,
        array_map(static fn (array $student): int => (int) $student['id'], $students),
        $sessionYear
    );
    foreach ($students as &$student) {
        $student['subject_choices'] = $choiceMap[(int) $student['id']] ?? [];
    }
    unset($student);

    $subjectIds = [];
    foreach ($subjects as $subject) {
        foreach ($subject['source_ids'] ?? [(int) $subject['section_id'] => (int) $subject['id']] as $subjectId) {
            $subjectIds[(int) $subjectId] = true;
        }
    }
    $marks = [];
    if ($students !== [] && $subjectIds !== [] && tableExists($db, 'student_marks')) {
        $idNames = [];
        $markParams = [
            'class_id' => $classId,
            'exam_id' => $examId,
            'session_year' => $sessionYear,
        ];
        foreach (array_keys($subjectIds) as $index => $subjectId) {
            $key = 'subject_' . $index;
            $idNames[] = ':' . $key;
            $markParams[$key] = $subjectId;
        }
        $markSql = 'SELECT cls_roll, section_id, class_subject_id, mcq, cq, practical, session_year
                    FROM student_marks
                    WHERE class_id = :class_id AND exam_id = :exam_id
                      AND (session_year = :session_year OR session_year = \'\')
                      AND class_subject_id IN (' . implode(', ', $idNames) . ')';
        if ($sectionId > 0) {
            $markSql .= ' AND section_id IN (:section_id, 0)';
            $markParams['section_id'] = $sectionId;
        }
        if (tableExists($db, 'mark_submissions')) {
            // Exclude subjects whose marks are still Temporary/Draft (not yet
            // Final Submitted by the subject teacher) from the admin tabulation.
            $markSql .= ' AND NOT EXISTS (
                SELECT 1 FROM mark_submissions ms
                WHERE ms.class_id = student_marks.class_id
                  AND ms.section_id = student_marks.section_id
                  AND ms.exam_id = student_marks.exam_id
                  AND ms.class_subject_id = student_marks.class_subject_id
                  AND (ms.session_year = student_marks.session_year OR student_marks.session_year = \'\')
                  AND ms.status <> \'submitted\'
            )';
        }
        $markRows = fetchRows($db, $markSql, $markParams);
        foreach ($markRows as $mark) {
            $roll = (string) $mark['cls_roll'];
            $markSectionId = (int) $mark['section_id'];
            $subjectId = (int) $mark['class_subject_id'];
            $existing = $marks[$roll][$markSectionId][$subjectId] ?? null;
            if ($existing === null || (string) $mark['session_year'] === $sessionYear) {
                $marks[$roll][$markSectionId][$subjectId] = $mark;
            }
        }
    }
    $sheetRows = buildTabulationSheetRows($students, $subjects, $marks);
}

if ($isImportPost) {
    try {
        if (!$canImportTabulation) {
            throw new RuntimeException('এই অ্যাকাউন্ট থেকে টেবুলেশন শীটে নম্বর ইমপোর্ট করার অনুমতি নেই।');
        }
        if (!$loadSheet || $examName === '' || $classId < 1 || $students === [] || $importColumns === []) {
            throw new RuntimeException('ইমপোর্টের আগে পরীক্ষা, শ্রেণি, শাখা ও শিক্ষাবর্ষ নির্বাচন করে শীট তৈরি করুন।');
        }
        $upload = $_FILES['tabulation_file'] ?? null;
        if (!is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('একটি বৈধ Excel বা CSV ফাইল নির্বাচন করুন।');
        }
        $uploadName = (string) $upload['name'];
        if (!in_array(strtolower(pathinfo($uploadName, PATHINFO_EXTENSION)), ['xlsx', 'csv'], true)) {
            throw new RuntimeException('শুধু .xlsx অথবা .csv ফাইল ইমপোর্ট করা যাবে।');
        }
        $matrix = studentImportReadSpreadsheet((string) $upload['tmp_name'], $uploadName);
        if (count($matrix) < 2) {
            throw new RuntimeException('ফাইলে শিরোনামের নিচে কোনো শিক্ষার্থী বা নম্বর পাওয়া যায়নি।');
        }

        $headerKeys = [];
        $columnIndexes = [];
        foreach ($matrix[0] as $index => $header) {
            $header = trim((string) $header);
            $key = $header === '' ? null : tabulationImportHeaderKey($header);
            if ($header !== '' && $key === null) {
                throw new RuntimeException('ফাইলে অচেনা কলাম পাওয়া গেছে: ' . $header);
            }
            if ($key !== null) {
                if (!in_array($key, ['roll', 'section_id', 'student_name'], true) && !isset($importColumns[$key])) {
                    throw new RuntimeException('এই ফিল্টারের জন্য অচেনা বিষয়/কম্পোনেন্ট কলাম: ' . $header);
                }
                if (isset($columnIndexes[$key])) {
                    throw new RuntimeException('ফাইলে একই শিরোনামের একাধিক কলাম আছে: ' . $header);
                }
                $columnIndexes[$key] = $index;
            }
            $headerKeys[$index] = $key;
        }
        if (!isset($columnIndexes['roll'], $columnIndexes['section_id'])) {
            throw new RuntimeException('ফাইলে roll এবং section_id—দুইটি কলাম থাকা আবশ্যক।');
        }

        $rosterByKey = [];
        foreach ($students as $studentIndex => $student) {
            $rosterByKey[(string) (int) $student['sections'] . '|' . trim((string) $student['cls_roll'])] = [
                'student' => $student,
                'sheet_row' => $sheetRows[$studentIndex] ?? [],
            ];
        }
        $importedRows = [];
        $updates = [];
        $errors = [];
        $rollIndex = $columnIndexes['roll'];
        $sectionIndex = $columnIndexes['section_id'];
        foreach (array_slice($matrix, 1) as $rowIndex => $row) {
            $rowNumber = $rowIndex + 2;
            $row = array_map(static fn ($value): string => trim((string) $value), $row);
            if (count(array_filter($row, static fn (string $value): bool => $value !== '')) === 0) {
                continue;
            }
            foreach ($row as $columnIndex => $value) {
                if (($headerKeys[$columnIndex] ?? null) === null && $value !== '') {
                    $errors[] = 'সারি ' . $rowNumber . ': শিরোনামবিহীন কলামে তথ্য আছে।';
                    break;
                }
            }
            $roll = trim((string) ($row[$rollIndex] ?? ''));
            $sectionValue = trim((string) ($row[$sectionIndex] ?? ''));
            if (function_exists('asciiDigits')) {
                $roll = asciiDigits($roll);
                $sectionValue = asciiDigits($sectionValue);
            }
            if ($roll === '' || !ctype_digit($sectionValue)) {
                $errors[] = 'সারি ' . $rowNumber . ': roll এবং বৈধ section_id দিতে হবে।';
                continue;
            }
            $studentKey = (string) (int) $sectionValue . '|' . $roll;
            if (!isset($rosterByKey[$studentKey])) {
                $errors[] = 'সারি ' . $rowNumber . ': রোল ' . $roll . ' এই শাখার তালিকায় নেই।';
                continue;
            }
            if (isset($importedRows[$studentKey])) {
                $errors[] = 'সারি ' . $rowNumber . ': রোল ' . $roll . ' একাধিকবার আছে।';
                continue;
            }
            $importedRows[$studentKey] = true;
            $student = $rosterByKey[$studentKey]['student'];
            $sheetRow = $rosterByKey[$studentKey]['sheet_row'];
            foreach ($columnIndexes as $key => $columnIndex) {
                if (!isset($importColumns[$key])) {
                    continue;
                }
                $value = trim((string) ($row[$columnIndex] ?? ''));
                if ($value === '') {
                    continue;
                }
                $value = function_exists('asciiDigits') ? asciiDigits($value) : $value;
                if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0) {
                    $errors[] = 'সারি ' . $rowNumber . ': ' . $importColumns[$key]['label'] . ' নম্বরটি বৈধ নয়।';
                    continue;
                }
                $column = $importColumns[$key];
                $subjectIndex = (int) $column['subject_index'];
                $subject = $subjects[$subjectIndex];
                $sourceIds = $subject['source_ids'] ?? [];
                $expectedSubjectId = (int) ($sourceIds[(int) $student['sections']] ?? $sourceIds[0] ?? 0);
                if (
                    $expectedSubjectId !== (int) $column['subject_id']
                    || empty($sheetRow['cells'][$subjectIndex]['applicable'])
                ) {
                    $errors[] = 'সারি ' . $rowNumber . ': রোল ' . $roll . ' এই বিষয়ের জন্য প্রযোজ্য নয়।';
                    continue;
                }
                $updateKey = (int) $student['id'] . '|' . (int) $column['subject_id'];
                if (!isset($updates[$updateKey])) {
                    $updates[$updateKey] = [
                        'student' => $student,
                        'subject' => $column['subject'],
                        'subject_id' => (int) $column['subject_id'],
                        'mcq' => null,
                        'cq' => null,
                        'practical' => null,
                        'entered' => [],
                    ];
                }
                $updates[$updateKey][$column['component']] = (float) $value;
                $updates[$updateKey]['entered'][$column['component']] = true;
            }
            if (count($errors) >= 20) {
                break;
            }
        }
        if ($importedRows === []) {
            $errors[] = 'ইমপোর্ট করার মতো কোনো বৈধ শিক্ষার্থী সারি পাওয়া যায়নি।';
        }

        $subjectIds = array_values(array_unique(array_map(
            static fn (array $column): int => (int) $column['subject_id'],
            array_values($importColumns)
        )));
        if ($updates !== [] && $subjectIds !== []) {
            $idParams = [];
            $placeholders = [];
            foreach ($subjectIds as $index => $subjectId) {
                $key = 'import_subject_' . $index;
                $placeholders[] = ':' . $key;
                $idParams[$key] = $subjectId;
            }
            $markParams = [
                'class_id' => $classId,
                'exam_id' => $examId,
                'session_year' => $sessionYear,
            ] + $idParams;
            $existingMarks = fetchRows(
                $db,
                'SELECT cls_roll, section_id, class_subject_id, mcq, cq, practical, session_year
                 FROM student_marks
                 WHERE class_id = :class_id AND exam_id = :exam_id
                   AND (session_year = :session_year OR session_year = \'\')
                   AND class_subject_id IN (' . implode(', ', $placeholders) . ')',
                $markParams
            );
            $existingByKey = [];
            foreach ($existingMarks as $mark) {
                $key = trim((string) $mark['cls_roll']) . '|' . (int) $mark['section_id'] . '|' . (int) $mark['class_subject_id'];
                if (!isset($existingByKey[$key]) || (string) $mark['session_year'] === $sessionYear) {
                    $existingByKey[$key] = $mark;
                }
            }
            foreach ($updates as &$update) {
                $student = $update['student'];
                $existing = $existingByKey[
                    trim((string) $student['cls_roll']) . '|' . (int) $student['sections'] . '|' . $update['subject_id']
                ] ?? $existingByKey[
                    trim((string) $student['cls_roll']) . '|0|' . $update['subject_id']
                ] ?? [];
                foreach (['mcq', 'cq', 'practical'] as $component) {
                    if (!isset($update['entered'][$component])) {
                        $update[$component] = subjectMarkValue($existing[$component] ?? null);
                    }
                }
                $limitError = subjectComponentLimitError(
                    $update['subject'],
                    $update['mcq'],
                    $update['cq'],
                    $update['practical'],
                    (string) $student['cls_roll']
                );
                if ($limitError !== null) {
                    $errors[] = $limitError;
                }
            }
            unset($update);
        }
        if (tableExists($db, 'mark_submissions') && $updates !== []) {
            $submissionRows = fetchRows(
                $db,
                'SELECT section_id, class_subject_id, status FROM mark_submissions
                 WHERE class_id = :class_id AND exam_id = :exam_id
                   AND (session_year = :session_year OR session_year = \'\')',
                ['class_id' => $classId, 'exam_id' => $examId, 'session_year' => $sessionYear]
            );
            $submitted = [];
            foreach ($submissionRows as $submission) {
                if ((string) $submission['status'] === 'submitted') {
                    $submitted[(int) $submission['section_id'] . '|' . (int) $submission['class_subject_id']] = true;
                }
            }
            foreach ($updates as $update) {
                $section = (int) $update['student']['sections'];
                $subjectId = (int) $update['subject_id'];
                if (isset($submitted[$section . '|' . $subjectId]) || isset($submitted['0|' . $subjectId])) {
                    $errors[] = 'রোল ' . (string) $update['student']['cls_roll']
                        . ' এর বিষয়টি Final Submit করা আছে। ইমপোর্টের আগে বিষয়টি Reopen করুন।';
                }
            }
        }
        if ($errors !== []) {
            throw new RuntimeException(implode(' ', array_slice(array_unique($errors), 0, 10)));
        }
        if ($updates === []) {
            throw new RuntimeException('কোনো নম্বর দেওয়া হয়নি; ফাঁকা ঘর আগের নম্বর অপরিবর্তিত রাখে।');
        }

        $db->beginTransaction();
        foreach ($updates as $update) {
            $student = $update['student'];
            upsertStudentSubjectMark(
                $db,
                (int) $student['id'],
                (string) $student['cls_roll'],
                $classId,
                (int) $student['sections'],
                $sessionYear,
                $examId,
                (int) $update['subject_id'],
                $update['mcq'],
                $update['cq'],
                $update['practical'],
                (string) ($teacher['teacher_mobile'] ?? '')
            );
        }
        $db->commit();
        redirectWithMessage(
            'tabulation-sheet.php?' . http_build_query(array_diff_key($query, ['load' => true])),
            'success',
            count($updates) . 'টি শিক্ষার্থী-বিষয়ের নম্বর সংরক্ষিত হয়েছে। Final Submit না হওয়া পর্যন্ত খসড়া নম্বর ফলাফলে দেখাবে না।'
        );
        exit;
    } catch (PDOException $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Tabulation sheet import database error: ' . $exception->getMessage());
        $importError = 'ডেটাবেজে নম্বর সংরক্ষণ করা যায়নি। কোনো নম্বর পরিবর্তন করা হয়নি; আবার চেষ্টা করুন।';
    } catch (RuntimeException $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $importError = $exception->getMessage();
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Tabulation sheet import failed: ' . $exception->getMessage());
        $importError = 'নম্বর ইমপোর্ট করা যায়নি। ফাইল ও নির্বাচিত শীট যাচাই করে আবার চেষ্টা করুন।';
    }
}

if (($_GET['download'] ?? '') === 'xlsx-template') {
    if (!$loadSheet || $examName === '' || $students === [] || $importColumns === []) {
        redirectWithMessage(
            'tabulation-sheet.php?' . http_build_query(array_diff_key($query, ['load' => true])),
            'warning',
            'Excel Template তৈরির আগে পরীক্ষা, শ্রেণি, শাখা ও শিক্ষাবর্ষ নির্বাচন করে শীট তৈরি করুন।'
        );
        exit;
    }
    $templateRows = [['roll', 'section_id', 'student_name']];
    foreach ($importColumns as $column) {
        $templateRows[0][] = $column['label'];
    }
    foreach ($students as $student) {
        $templateRow = [
            (string) $student['cls_roll'],
            (string) $student['sections'],
            (string) ($student['name_ban'] ?: $student['name_eng']),
        ];
        foreach ($importColumns as $_column) {
            $templateRow[] = '';
        }
        $templateRows[] = $templateRow;
    }
    try {
        $xlsxBytes = tabulationXlsxBytes($templateRows, 'Tabulation');
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="tabulation-template-' . $examId . '-' . $classId . '.xlsx"');
        header('Content-Length: ' . strlen($xlsxBytes));
        echo $xlsxBytes;
    } catch (Throwable $exception) {
        error_log('Tabulation template generation failed: ' . $exception->getMessage());
        redirectWithMessage(
            'tabulation-sheet.php?' . http_build_query(array_diff_key($query, ['load' => true])),
            'danger',
            'Excel Template তৈরি করা যায়নি। সার্ভারের Zip extension সক্রিয় আছে কি না যাচাই করুন।'
        );
    }
    exit;
}

if (($_GET['download'] ?? '') === 'pdf') {
    if (!$loadSheet || $examName === '' || $className === '' || $subjects === [] || $sheetRows === []) {
        redirectWithMessage(
            'tabulation-sheet.php?' . http_build_query(array_diff_key($query, ['load' => true])),
            'warning',
            'PDF তৈরির আগে পরীক্ষা, শ্রেণি, শিক্ষাবর্ষ ও প্রয়োজনীয় তথ্য নির্বাচন করে টেবুলেশন শীট তৈরি করুন।'
        );
        exit;
    }
    try {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        outputTabulationSheetPdf(
            $subjects,
            $sheetRows,
            $settings,
            $examName,
            $className,
            $sectionName,
            $sessionYear,
            $pdfFile
        );
    } catch (Throwable $exception) {
        error_log('Tabulation sheet PDF failed: ' . $exception->getMessage());
        redirectWithMessage(
            'tabulation-sheet.php?' . http_build_query(array_diff_key($query, ['load' => true])),
            'danger',
            'PDF তৈরি করা যায়নি।'
        );
    }
    exit;
}

$pageStyles = <<<'CSS'
@font-face {
  font-family: "Noto Sans Bengali";
  src: url("../../bmlhs/fonts/ttf/NotoSansBengali-Regular.ttf") format("truetype");
  font-weight: 400;
  font-display: swap;
}
@font-face {
  font-family: "Noto Sans Bengali";
  src: url("../../bmlhs/fonts/ttf/NotoSansBengali-Bold.ttf") format("truetype");
  font-weight: 700;
  font-display: swap;
}
.tabulation-card { font-family: "Noto Sans Bengali", sans-serif; }
.tabulation-school { display: flex; align-items: center; gap: 1rem; padding: .75rem 1rem; border-bottom: 2px solid #1a4d3e; }
.tabulation-logo { width: 4rem; height: 4rem; object-fit: contain; }
.tabulation-brand { flex: 1; text-align: center; }
.tabulation-brand h2 { margin: 0; color: #174936; font-size: 1.4rem; font-weight: 700; }
.tabulation-brand p { margin: .1rem 0 0; color: #43584e; }
.tabulation-title { text-align: center; padding: .8rem; }
.tabulation-title h4 { margin: 0 0 .25rem; font-weight: 700; }
.tabulation-table { width: 100%; min-width: max-content; table-layout: fixed; font-size: 1rem; }
.tabulation-table thead th { text-align: center; vertical-align: middle; background: #e5ede9; color: #173b2d; white-space: nowrap; }
.tabulation-table col.mark-cell { width: 3.5rem; }
.tabulation-table .subject-label { display: block; width: 4rem; max-width: 100%; margin: 0 auto; white-space: normal; overflow-wrap: anywhere; }
.tabulation-table tbody td { vertical-align: middle; }
.tabulation-table .name-cell { box-sizing: border-box; width: 11rem; min-width: 11rem; max-width: 11rem; white-space: normal; overflow-wrap: anywhere; }
.tabulation-table .mark-cell { box-sizing: border-box; width: 3.5rem; min-width: 3.5rem; max-width: 3.5rem; text-align: center; white-space: nowrap; }
.tabulation-table .roll-cell { box-sizing: border-box; width: 3rem; min-width: 3rem; max-width: 3rem; text-align: center; white-space: nowrap; font-weight: 700; }
.tabulation-table .total-cell, .tabulation-table .gpa-cell, .tabulation-table .rank-cell { box-sizing: border-box; width: 3.5rem; min-width: 3.5rem; max-width: 3.5rem; text-align: center; white-space: nowrap; }
.tabulation-table .result-cell { box-sizing: border-box; width: 5rem; min-width: 5rem; max-width: 5rem; text-align: center; white-space: nowrap; font-weight: 700; }
.tabulation-table .result-pass { color: #12613d; font-weight: 700; }
.tabulation-table .result-fail { color: #a12727; font-weight: 700; }
.tabulation-table .result-pending { color: #725314; font-weight: 700; }
.tabulation-table .tabulation-fourth-marker { color: #8a5b00; font-size: .7em; font-weight: 700; }
.tabulation-table .mark-below-pass { color: #c62828; font-weight: 700; }
.tabulation-print-header { display: none; }
@media print {
  @page { size: legal landscape; margin: 8mm; }
  html, body { background: #fff !important; }
  .app-sidebar, .app-header, .app-footer, .app-content-header, .no-print { display: none !important; }
  .app-wrapper, .app-main, .app-content, .app-content > .container-fluid { display: block !important; width: 100% !important; max-width: none !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; background: #fff !important; }
  .tabulation-card { border: 0 !important; box-shadow: none !important; }
  .tabulation-card > .card-body { padding: 0 !important; }
  .tabulation-school { padding: 0 0 2mm; }
  .tabulation-logo { width: 16mm; height: 16mm; }
  .tabulation-brand h2 { font-size: 16pt; }
  .tabulation-brand p { font-size: 8pt; }
  .tabulation-title { padding: 2mm 0; }
  .tabulation-title h4 { font-size: 11pt; }
  .tabulation-title p { margin: 0; font-size: 8pt; }
  .tabulation-table { width: 100% !important; min-width: 0 !important; table-layout: fixed; font-size: 8.2pt; }
  .tabulation-card .table-responsive { overflow: visible !important; }
  .tabulation-table th, .tabulation-table td { padding: 1mm .6mm !important; color: #000 !important; background: #fff !important; }
  .tabulation-table .mark-below-pass { color: #c62828 !important; font-weight: 700 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .tabulation-table thead th { background: #e5ede9 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .tabulation-table tbody tr { break-inside: avoid; }
  .tabulation-table col.mark-cell { width: 7mm; }
  .tabulation-table .subject-label { width: 14mm; max-width: 100%; white-space: normal; overflow-wrap: anywhere; }
  .tabulation-table .name-cell { width: 30mm; min-width: 30mm; max-width: 30mm; white-space: normal; overflow-wrap: anywhere; }
  .tabulation-table .mark-cell { box-sizing: border-box; width: 7mm; min-width: 7mm; max-width: 7mm; }
  .tabulation-table .roll-cell { width: 10mm; min-width: 10mm; max-width: 10mm; font-weight: 700; }
  .tabulation-table .total-cell, .tabulation-table .gpa-cell, .tabulation-table .rank-cell { width: 9mm; min-width: 9mm; max-width: 9mm; }
  .tabulation-table .result-cell { width: 17mm; min-width: 17mm; max-width: 17mm; font-weight: 700; }
  .tabulation-note { font-size: 7pt; }
}
CSS;

include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header no-print">
          <div class="container-fluid">
            <h3 class="mb-0">পরীক্ষার টেবুলেশন শীট</h3>
            <p class="text-secondary mb-0">বিষয়ভিত্তিক নম্বর, ফলাফল ও মেধাক্রম একসাথে তৈরি, PDF ডাউনলোড ও Legal landscape-এ প্রিন্ট করুন।</p>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <div class="no-print"><?php include __DIR__ . '/../includes/flash.php'; ?></div>
            <form method="get" class="card stat-card mb-3 no-print" data-student-filter data-sf-title="টেবুলেশন শীটের ফিল্টার"<?= $loadSheet ? ' data-sf-result-count="' . count($sheetRows) . '"' : '' ?>>
              <div class="card-body row g-2 align-items-end">
                <div class="col-md-3">
                  <label class="form-label">পরীক্ষা</label>
                  <select class="form-select" name="exam" required>
                    <option value="">নির্বাচন করুন</option>
                    <?php foreach ($exams as $exam): ?>
                      <option value="<?= (int) $exam['id'] ?>" <?= $examId === (int) $exam['id'] ? 'selected' : '' ?>><?= h((string) ($exam['exam_name_bangla'] ?? $exam['exam_name_english'] ?? '')) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-2">
                  <label class="form-label">শিক্ষাবর্ষ</label>
                  <input class="form-control" name="session_year" maxlength="20" required value="<?= h($sessionYear) ?>">
                </div>
                <div class="col-md-2">
                  <label class="form-label">শ্রেণি</label>
                  <select class="form-select" name="cls" id="tabulationClass" required>
                    <option value="">নির্বাচন করুন</option>
                    <?php foreach ($classes as $class): ?>
                      <option value="<?= (int) $class['id'] ?>" <?= $classId === (int) $class['id'] ? 'selected' : '' ?>><?= h((string) ($class['class_name_ban'] ?: $class['class_name'])) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-2">
                  <label class="form-label">শাখা</label>
                  <select class="form-select" name="sections" id="tabulationSection" required data-sf-sections="active=1">
                    <?= studentFilterSectionOptionsHtml($sections, $classId, $sectionId > 0 ? (string) $sectionId : '') ?>
                  </select>
                </div>
                <div class="col-md-2"><button class="btn btn-primary w-100" name="load" value="1">শীট তৈরি করুন</button></div>
              </div>
            </form>
            <?php if ($filterNotice !== ''): ?>
              <div class="alert alert-warning no-print"><i class="bi bi-exclamation-triangle me-1"></i><?= h($filterNotice) ?></div>
            <?php endif; ?>
            <?php if (!empty($importError)): ?>
              <div class="alert alert-danger no-print"><i class="bi bi-exclamation-triangle me-1"></i><?= h($importError) ?></div>
            <?php endif; ?>

            <?php if ($loadSheet): ?>
              <?php if ($sheetRows === []): ?>
                <div class="alert alert-warning">এই নির্বাচন অনুযায়ী শিক্ষার্থী বা সক্রিয় বিষয় পাওয়া যায়নি। পরীক্ষা, শ্রেণি, শিক্ষাবর্ষ এবং বিষয় তালিকা যাচাই করুন।</div>
              <?php else: ?>
                <?php if ($canImportTabulation): ?>
                  <div class="card stat-card mb-3 no-print">
                    <div class="card-body d-flex flex-column gap-3">
                      <div>
                        <h5 class="mb-1">Excel থেকে নম্বর ইমপোর্ট</h5>
                        <p class="small text-secondary mb-0">এই পরীক্ষা, শ্রেণি, শাখা ও শিক্ষাবর্ষের জন্য তৈরি Template ব্যবহার করুন। ফাঁকা নম্বর আগের নম্বর অপরিবর্তিত রাখবে; ইমপোর্ট করা নম্বর খসড়া থাকবে, Final Submit না হওয়া পর্যন্ত ফলাফলে দেখাবে না।</p>
                      </div>
                      <div class="d-flex flex-wrap align-items-end gap-2">
                        <a class="btn btn-outline-success" href="<?= h('tabulation-sheet.php?' . http_build_query($templateQuery)) ?>">
                          <i class="bi bi-file-earmark-arrow-down me-1"></i>Excel Template ডাউনলোড
                        </a>
                        <form method="post" enctype="multipart/form-data" class="d-flex flex-wrap align-items-end gap-2">
                          <?= csrfField() ?>
                          <input type="hidden" name="import_tabulation" value="1">
                          <input type="hidden" name="exam" value="<?= (int) $examId ?>">
                          <input type="hidden" name="cls" value="<?= (int) $classId ?>">
                          <input type="hidden" name="sections" value="<?= (int) $sectionId ?>">
                          <input type="hidden" name="session_year" value="<?= h($sessionYear) ?>">
                          <div>
                            <label class="form-label mb-1" for="tabulationImportFile">Excel বা CSV (সর্বোচ্চ ৫ MB)</label>
                            <input class="form-control" type="file" id="tabulationImportFile" name="tabulation_file" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" required>
                          </div>
                          <button class="btn btn-primary" type="submit"><i class="bi bi-upload me-1"></i>নম্বর ইমপোর্ট</button>
                        </form>
                      </div>
                    </div>
                  </div>
                <?php endif; ?>
                <div class="d-flex justify-content-end gap-2 mb-2 no-print">
                  <a class="btn btn-outline-success" href="<?= h('tabulation-sheet.php?' . http_build_query($pdfQuery)) ?>"><i class="bi bi-file-earmark-pdf me-1"></i>PDF ডাউনলোড (Legal Landscape)</a>
                  <button class="btn btn-primary" type="button" onclick="window.print()"><i class="bi bi-printer me-1"></i>প্রিন্ট</button>
                </div>
                <div class="card stat-card tabulation-card">
                  <div class="card-body">
                    <header class="tabulation-school">
                      <?php if ($printLogo !== ''): ?><img class="tabulation-logo" src="<?= h($printLogo) ?>" alt=""><?php endif; ?>
                      <div class="tabulation-brand">
                        <h2><?= h((string) ($settings['school_name_bn'] ?? '')) ?></h2>
                        <?php $address = schoolPlainAddress((string) ($settings['address'] ?? '')); ?>
                        <?php if ($address !== ''): ?><p><?= h($address) ?></p><?php endif; ?>
                        <p>
                          <?php if (trim((string) ($settings['eiin'] ?? '')) !== ''): ?>EIIN: <?= h((string) $settings['eiin']) ?><?php endif; ?>
                          <?php if (trim((string) ($settings['eiin'] ?? '')) !== '' && trim((string) ($settings['mobile'] ?? '')) !== ''): ?> · <?php endif; ?>
                          <?php if (trim((string) ($settings['mobile'] ?? '')) !== ''): ?>মোবাইল: <?= h(publicStaffMobileDisplay((string) $settings['mobile'])) ?><?php endif; ?>
                        </p>
                      </div>
                    </header>
                    <div class="tabulation-title">
                      <h4>পরীক্ষার টেবুলেশন শীট</h4>
                      <p><?= h($examName) ?> · <?= h($className) ?><?= $sectionName !== '' ? ' · ' . h($sectionName) : '' ?> · শিক্ষাবর্ষ <?= h(bnDigits($sessionYear)) ?></p>
                    </div>
                    <div class="table-responsive">
                      <table class="table table-bordered table-sm table-striped tabulation-table mb-0">
                        <colgroup>
                          <col class="roll-cell">
                          <col class="name-cell">
                          <?php foreach ($subjects as $subject): ?>
                            <?php if ((int) $subject['has_mcq'] === 1): ?><col class="mark-cell"><?php endif; ?>
                            <?php if ((int) $subject['has_cq'] === 1): ?><col class="mark-cell"><?php endif; ?>
                            <?php if ((int) $subject['has_practical'] === 1): ?><col class="mark-cell"><?php endif; ?>
                            <?php if (tabulationSubjectColumnCount($subject) === 1 && (int) $subject['has_mcq'] + (int) $subject['has_cq'] + (int) $subject['has_practical'] === 0): ?><col class="mark-cell"><?php endif; ?>
                          <?php endforeach; ?>
                          <col class="total-cell">
                          <col class="gpa-cell">
                          <col class="result-cell">
                          <col class="rank-cell">
                        </colgroup>
                        <thead>
                          <tr>
                            <th class="roll-cell" rowspan="2">রোল</th><th class="name-cell" rowspan="2">নাম</th>
                            <?php foreach ($subjects as $subject): ?>
                              <?php $subjectLabel = tabulationSubjectDisplayName((string) ($subject['subject_name_ban'] ?: $subject['subject_name'])); ?>
                              <th colspan="<?= tabulationSubjectColumnCount($subject) ?>">
                                <span class="subject-label">
                                  <?= h($subjectLabel) ?>
                                </span>
                              </th>
                            <?php endforeach; ?>
                            <th class="total-cell" rowspan="2">মোট</th><th class="gpa-cell" rowspan="2">জিপিএ</th><th class="result-cell" rowspan="2">ফলাফল</th><th class="rank-cell" rowspan="2">মেধাক্রম</th>
                          </tr>
                          <tr>
                            <?php foreach ($subjects as $subject): ?>
                              <?php if ((int) $subject['has_mcq'] === 1): ?><th class="mark-cell">MCQ</th><?php endif; ?>
                              <?php if ((int) $subject['has_cq'] === 1): ?><th class="mark-cell">CQ</th><?php endif; ?>
                              <?php if ((int) $subject['has_practical'] === 1): ?><th class="mark-cell">Pr</th><?php endif; ?>
                              <?php if (tabulationSubjectColumnCount($subject) === 1 && (int) $subject['has_mcq'] + (int) $subject['has_cq'] + (int) $subject['has_practical'] === 0): ?><th class="mark-cell">—</th><?php endif; ?>
                            <?php endforeach; ?>
                          </tr>
                        </thead>
                        <tbody>
                          <?php foreach ($sheetRows as $row): ?>
                            <tr>
                              <td class="roll-cell"><?= h((string) $row['student']['cls_roll']) ?></td>
                              <td class="name-cell"><?= h((string) ($row['student']['name_ban'] ?: $row['student']['name_eng'])) ?></td>
                              <?php foreach ($subjects as $index => $subject): ?>
                                <?php $cell = $row['cells'][$index]; ?>
                                <?php $markIndicatorPending = !empty($cell['optional']); ?>
                                <?php if ((int) $subject['has_mcq'] === 1): ?><td class="mark-cell<?= $cell['mcq'] !== null && isset($cell['pass_mcq']) && $cell['mcq'] < $cell['pass_mcq'] ? ' mark-below-pass' : '' ?>"><?= $cell['mcq'] !== null ? h(formatMarkValue(number_format((float) $cell['mcq'], 2, '.', ''))) : '—' ?><?= $markIndicatorPending ? tabulationFourthSubjectMarker(true) : '' ?></td><?php $markIndicatorPending = false; endif; ?>
                                <?php if ((int) $subject['has_cq'] === 1): ?><td class="mark-cell<?= $cell['cq'] !== null && isset($cell['pass_cq']) && $cell['cq'] < $cell['pass_cq'] ? ' mark-below-pass' : '' ?>"><?= $cell['cq'] !== null ? h(formatMarkValue(number_format((float) $cell['cq'], 2, '.', ''))) : '—' ?><?= $markIndicatorPending ? tabulationFourthSubjectMarker(true) : '' ?></td><?php $markIndicatorPending = false; endif; ?>
                                <?php if ((int) $subject['has_practical'] === 1): ?><td class="mark-cell<?= $cell['practical'] !== null && isset($cell['pass_practical']) && $cell['practical'] < $cell['pass_practical'] ? ' mark-below-pass' : '' ?>"><?= $cell['practical'] !== null ? h(formatMarkValue(number_format((float) $cell['practical'], 2, '.', ''))) : '—' ?><?= $markIndicatorPending ? tabulationFourthSubjectMarker(true) : '' ?></td><?php $markIndicatorPending = false; endif; ?>
                                <?php if (tabulationSubjectColumnCount($subject) === 1 && (int) $subject['has_mcq'] + (int) $subject['has_cq'] + (int) $subject['has_practical'] === 0): ?><td class="mark-cell">—<?= $markIndicatorPending ? tabulationFourthSubjectMarker(true) : '' ?></td><?php endif; ?>
                              <?php endforeach; ?>
                              <?php
                                $resultCode = (string) ($row['result'] ?? '');
                                $resultClass = match ($resultCode) {
                                    'উত্তীর্ণ' => 'result-pass',
                                    'অকৃতকার্য' => 'result-fail',
                                    'অসম্পূর্ণ' => 'result-pending',
                                    default => 'result-pending',
                                };
                                $resultText = (string) ($row['display_result'] ?? $resultCode);
                              ?>
                              <td class="total-cell fw-semibold"><?= h(formatMarkValue(number_format((float) $row['total'], 2, '.', ''))) ?></td>
                              <td class="gpa-cell"><?= isset($row['gpa']) ? h(bnDigits(number_format((float) $row['gpa'], 2))) : '—' ?></td>
                              <td class="result-cell <?= $resultClass ?>"><?= $resultText !== '' ? h($resultText) : '' ?></td>
                              <td class="rank-cell"><?= $row['rank'] !== null ? h(bnDigits((string) $row['rank'])) : '—' ?></td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                    <p class="small text-secondary mt-2 mb-0 tabulation-note">* নম্বরের পাশে এই চিহ্নটি শিক্ষার্থীর অতিরিক্ত বিষয় বোঝায়; ওই বিষয়ের ৪০-এর বেশি নম্বরটুকু মোটে যোগ হয়। এর গ্রেড পয়েন্ট থেকে ২.০০ বাদ দিয়ে বোনাস GPA-তে যোগ হয়, সর্বোচ্চ ৫.০০। অতিরিক্ত বিষয়ে ফেল করলে সামগ্রিক ফেল হয় না। আবশ্যিক বিষয়ে ফেল করলে সামগ্রিক ফল অকৃতকার্য। ৬ষ্ঠ–৮মে MCQ ও CQ সম্মিলিত নম্বরে পাস/ফেল হয়। কোনো আবশ্যিক বিষয়ের নম্বর অনুপস্থিত থাকলে ফল অসম্পূর্ণ দেখাবে এবং মেধাক্রমে অন্তর্ভুক্ত হবে না।</p>
                  </div>
                </div>
              <?php endif; ?>
            <?php else: ?>
              <div class="card stat-card no-print"><div class="card-body text-secondary">পরীক্ষা, শিক্ষাবর্ষ ও শ্রেণি নির্বাচন করে টেবুলেশন শীট তৈরি করুন।</div></div>
            <?php endif; ?>
          </div>
        </div>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
