<?php
declare(strict_types=1);

/**
 * End-to-end check of subject assignment and bulk promotion (6->7, 8->9, 9->10, failed, batch undo)
 * against a MySQL/MariaDB database. It creates its own throwaway base tables, so use an EMPTY database:
 *
 *   ADMINLTE_DB_HOST / ADMINLTE_DB_NAME / ADMINLTE_DB_USER / ADMINLTE_DB_PASSWORD
 */

require_once __DIR__ . '/../../dist/includes/auth.php';
require_once __DIR__ . '/../../shared/schema.php';
require_once __DIR__ . '/../../shared/subject-assignment.php';

$db = getDatabaseConnection();
foreach (['student_promotions', 'student_marks', 'student_subject_choices', 'student_enrollments', 'students_info', 'class_subjects', 'sections', 'cls', 'exam_details'] as $table) {
    $db->exec("DROP TABLE IF EXISTS {$table}");
}
$db->exec("CREATE TABLE cls (id INT AUTO_INCREMENT PRIMARY KEY, class_name VARCHAR(50), class_name_ban VARCHAR(50), sort_order INT DEFAULT 0, is_active TINYINT DEFAULT 1)");
$db->exec("CREATE TABLE sections (id INT AUTO_INCREMENT PRIMARY KEY, class_id INT, section_name VARCHAR(50), section_name_ban VARCHAR(50), sort_order INT DEFAULT 0, is_active TINYINT DEFAULT 1)");
$db->exec("CREATE TABLE exam_details (id INT AUTO_INCREMENT PRIMARY KEY, exam_name VARCHAR(80), sort_order INT DEFAULT 0, is_active TINYINT DEFAULT 1)");
$db->exec("CREATE TABLE class_subjects (id INT AUTO_INCREMENT PRIMARY KEY, class_id INT, section_id INT DEFAULT 0, subject_name VARCHAR(120), subject_name_ban VARCHAR(120), subject_code VARCHAR(20), has_mcq TINYINT DEFAULT 0, has_cq TINYINT DEFAULT 1, has_practical TINYINT DEFAULT 0, full_marks INT DEFAULT 100, pass_marks INT DEFAULT 33, is_optional TINYINT DEFAULT 0, sort_order INT DEFAULT 0, is_active TINYINT DEFAULT 1, legacy_slot INT DEFAULT NULL, teacher_mobile VARCHAR(20) DEFAULT NULL, audience_religion VARCHAR(20) DEFAULT NULL, choice_group VARCHAR(40) DEFAULT NULL)");
$db->exec("CREATE TABLE students_info (id INT AUTO_INCREMENT PRIMARY KEY, name_ban VARCHAR(120), name_eng VARCHAR(120), cls INT, sections VARCHAR(20) DEFAULT '0', session_year VARCHAR(20), cls_roll VARCHAR(20), status INT DEFAULT 1, religion VARCHAR(20), student_pic VARCHAR(255) DEFAULT NULL)");
$db->exec("CREATE TABLE student_marks (id INT AUTO_INCREMENT PRIMARY KEY, student_id INT DEFAULT NULL, cls_roll VARCHAR(20), class_id INT, section_id INT, session_year VARCHAR(20), exam_id INT, class_subject_id INT, mcq DECIMAL(6,2) DEFAULT NULL, cq DECIMAL(6,2) DEFAULT NULL, practical DECIMAL(6,2) DEFAULT NULL)");
$db->exec("CREATE TABLE student_promotions (id INT AUTO_INCREMENT PRIMARY KEY, student_id INT, from_class INT, from_section VARCHAR(20), from_session VARCHAR(20), from_roll VARCHAR(20), to_class INT, to_section VARCHAR(20), to_session VARCHAR(20), to_roll VARCHAR(20), remarks VARCHAR(255), promoted_by VARCHAR(40), promotion_batch VARCHAR(40), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
foreach (['student_enrollments', 'subject_offerings', 'student_subject_assignments', 'promotion_batches', 'promotion_batch_items'] as $table) {
    $db->exec("DROP TABLE IF EXISTS {$table}");
}
ensureStudentEnrollmentsSchema($db);
ensureSubjectRosterStorage($db);
ensureSubjectPromotionSchema($db);

$failures = 0;
$check = static function (bool $condition, string $label) use (&$failures): void {
    echo ($condition ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};
$expectThrow = static function (callable $fn, string $label) use ($check): void {
    try {
        $fn();
        $check(false, $label);
    } catch (RuntimeException) {
        $check(true, $label);
    }
};

$classIds = [];
foreach (['Six' => 6, 'Seven' => 7, 'Eight' => 8, 'Nine' => 9, 'Ten' => 10] as $name => $n) {
    $db->prepare('INSERT INTO cls (class_name, sort_order) VALUES (?, ?)')->execute([$name, $n * 10]);
    $classIds[$n] = (int) $db->lastInsertId();
}
$sectionIds = [];
foreach ([9, 10] as $n) {
    foreach (['Science', 'Humanities', 'Business'] as $i => $section) {
        $db->prepare('INSERT INTO sections (class_id, section_name, sort_order) VALUES (?, ?, ?)')->execute([$classIds[$n], $section, $i]);
        $sectionIds[$n][$section] = (int) $db->lastInsertId();
    }
}

// Rules come from settings, not from class names: class 8 is configured to re-pick.
$settings = subjectClassSettings($db);
$check($settings[$classIds[6]]['next_class_id'] === $classIds[7] && $settings[$classIds[10]]['next_class_id'] === 0, 'default next class follows class order, last class has none');
$check(!$settings[$classIds[6]]['has_division'] && $settings[$classIds[9]]['has_division'], 'default division flag follows sections');
subjectClassSettingsSave($db, $classIds[8], false, 'repick', $classIds[9]);
$expectThrow(fn () => subjectClassSettingsSave($db, $classIds[8], false, 'bogus', 0), 'invalid promote mode rejected');

$subj = [];
$addSubject = static function (int $classNumber, int $sectionId, string $name, array $extra = []) use ($db, $classIds, &$subj): int {
    $db->prepare('INSERT INTO class_subjects (class_id, section_id, subject_name, subject_name_ban, audience_religion, choice_group) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$classIds[$classNumber], $sectionId, $name, $name, $extra['religion'] ?? null, $extra['group'] ?? null]);
    return $subj[$classNumber . '|' . $sectionId . '|' . $name] = (int) $db->lastInsertId();
};
$offer = [];
$setOffer = static function (string $session, int $classNumber, int $sectionId, array $rows) use ($db, $classIds, &$subj): void {
    $out = [];
    foreach ($rows as [$name, $type, $group, $religion]) {
        $out[] = ['class_subject_id' => $subj[$classNumber . '|' . $sectionId . '|' . $name], 'rule_type' => $type, 'rule_group' => $group, 'religion' => $religion];
    }
    subjectOfferingsSave($db, $session, $classIds[$classNumber], $sectionId, $out);
};

$junior = [['Bangla 1', 'compulsory', '', ''], ['Bangla 2', 'compulsory', '', ''], ['English 1', 'compulsory', '', ''], ['English 2', 'compulsory', '', ''], ['Math', 'compulsory', '', ''], ['Science', 'compulsory', '', ''], ['BGS', 'compulsory', '', ''], ['ICT', 'compulsory', '', ''],
    ['Islam', 'religion', '', 'Islam'], ['Hindu', 'religion', '', 'Hindu'], ['Agriculture', 'pick_one', 'optional', ''], ['Home Science', 'pick_one', 'optional', ''],
    ['Physical Ed', 'continuous', '', ''], ['Arts', 'continuous', '', ''], ['Work', 'continuous', '', '']];
foreach ([6, 7, 8] as $n) {
    foreach ($junior as [$name, , $group, $religion]) {
        $addSubject($n, 0, $name, ['religion' => $religion ?: null, 'group' => $group ?: null]);
    }
    foreach (['2025', '2026'] as $session) {
        $setOffer($session, $n, 0, $junior);
    }
}
$common = [['Bangla 1', 'compulsory', '', ''], ['Bangla 2', 'compulsory', '', ''], ['English 1', 'compulsory', '', ''], ['English 2', 'compulsory', '', ''], ['Math', 'compulsory', '', ''], ['ICT', 'compulsory', '', ''], ['Islam', 'religion', '', 'Islam'], ['Hindu', 'religion', '', 'Hindu']];
$division = [
    'Science' => [['BGS', 'compulsory', '', ''], ['Physics', 'compulsory', '', ''], ['Chemistry', 'compulsory', '', ''], ['Biology', 'pick_one', 'division', ''], ['Higher Math', 'pick_one', 'division', ''], ['Biology', 'fourth', '', ''], ['Higher Math', 'fourth', '', ''], ['Agriculture', 'fourth', '', ''], ['Home Science', 'fourth', '', '']],
    'Humanities' => [['Gen Science', 'compulsory', '', ''], ['History', 'compulsory', '', ''], ['Geography', 'compulsory', '', ''], ['Civics', 'pick_one', 'division', ''], ['Economics', 'pick_one', 'division', ''], ['Agriculture', 'fourth', '', ''], ['Home Science', 'fourth', '', '']],
    'Business' => [['Gen Science', 'compulsory', '', ''], ['Accounting', 'compulsory', '', ''], ['Finance', 'compulsory', '', ''], ['Entrepreneurship', 'compulsory', '', ''], ['Agriculture', 'fourth', '', ''], ['Home Science', 'fourth', '', '']],
];
foreach ([9, 10] as $n) {
    foreach ($division as $divName => $rows) {
        $sid = $sectionIds[$n][$divName];
        foreach (array_merge($common, $rows) as [$name]) {
            if (!isset($subj[$n . '|' . $sid . '|' . $name])) {
                $addSubject($n, $sid, $name, []);
            }
        }
        foreach (['2025', '2026'] as $session) {
            $setOffer($session, $n, $sid, array_merge($common, $rows));
        }
    }
}

$student = static function (string $name, int $classNumber, int $section, string $roll, string $religion) use ($db, $classIds): int {
    $db->prepare("INSERT INTO students_info (name_ban, name_eng, cls, sections, session_year, cls_roll, status, religion) VALUES (?, ?, ?, ?, '2025', ?, 1, ?)")
        ->execute([$name, $name, $classIds[$classNumber], (string) $section, $roll, $religion]);
    $id = (int) $db->lastInsertId();
    upsertStudentEnrollment($db, ['student_id' => $id, 'session_year' => '2025', 'class_id' => $classIds[$classNumber], 'section_id' => $section, 'cls_roll' => $roll, 'source' => 'test']);
    return $id;
};
$assign = static function (int $studentId, int $classNumber, int $section, string $religion, array $names, string $session = '2025') use ($db, $classIds): void {
    $offerings = subjectOfferingsLoad($db, $session, $classIds[$classNumber], subjectOfferingSectionKey($classNumber >= 9, $section));
    $rows = subjectRuleAutoAssignments($offerings, $religion);
    foreach ($names as $role => $name) {
        foreach ($offerings as $o) {
            if ($o['subject_name'] === $name && $o['rule_type'] === $role) {
                $rows[] = ['id' => (int) $o['id'], 'role' => $o['rule_type'], 'group' => (string) $o['rule_group'], 'name' => $o['name']];
            }
        }
    }
    subjectAssignmentsStore($db, $studentId, $session, $classIds[$classNumber], $section, $classNumber >= 9, $religion, $rows);
};
$pass = static function (int $studentId, int $classNumber, int $section, string $roll, int $examId, bool $fail) use ($db, $classIds, $subj): void {
    $subjectId = $subj[$classNumber . '|' . ($classNumber >= 9 ? $section : 0) . '|' . ($classNumber >= 9 ? 'Math' : 'Math')] ?? 0;
    $db->prepare("INSERT INTO student_marks (student_id, cls_roll, class_id, section_id, session_year, exam_id, class_subject_id, cq) VALUES (?, ?, ?, ?, '2025', ?, ?, ?)")
        ->execute([$studentId, $roll, $classIds[$classNumber], $section, $examId, $subjectId, $fail ? 10 : 70]);
};
$db->exec("INSERT INTO exam_details (exam_name) VALUES ('Annual')");
$examId = (int) $db->lastInsertId();

// --- seeds
$s6 = $student('Six-A', 6, 0, '1', 'Islam');
$assign($s6, 6, 0, 'Islam', ['pick_one' => 'Agriculture']);
$pass($s6, 6, 0, '1', $examId, false);
$s6f = $student('Six-Fail', 6, 0, '2', 'Hindu');
$assign($s6f, 6, 0, 'Hindu', ['pick_one' => 'Home Science']);
$pass($s6f, 6, 0, '2', $examId, true);
$s8 = $student('Eight-A', 8, 0, '1', 'Islam');
$assign($s8, 8, 0, 'Islam', ['pick_one' => 'Agriculture']);
$pass($s8, 8, 0, '1', $examId, false);
$s9 = $student('Nine-Sci', 9, $sectionIds[9]['Science'], '1', 'Islam');
$assign($s9, 9, $sectionIds[9]['Science'], 'Islam', ['pick_one' => 'Biology', 'fourth' => 'Higher Math']);
$pass($s9, 9, $sectionIds[9]['Science'], '1', $examId, false);

$check(subjectAssignmentsLoad($db, $s6, '2025', $classIds[6]) !== [], 'class 6 assignment stored');
$offerings6 = subjectOfferingsLoad($db, '2025', $classIds[6], 0);
$bothOptional = subjectRuleAutoAssignments($offerings6, 'Islam');
foreach ($offerings6 as $o) {
    if ($o['rule_type'] === 'pick_one') {
        $bothOptional[] = ['id' => (int) $o['id'], 'role' => 'pick_one', 'group' => (string) $o['rule_group'], 'name' => $o['name']];
    }
}
$expectThrow(fn () => subjectAssignmentsStore($db, $s6, '2025', $classIds[6], 0, false, 'Islam', $bothOptional), 'two optional subjects rejected on the server');
$expectThrow(fn () => subjectAssignmentsStore($db, $s6, '2025', $classIds[6], 0, false, 'Islam', [], 'manual'), 'empty assignment rejected');

$snapshot = static fn (int $id): array => $db->query("SELECT cls, sections, session_year, cls_roll FROM students_info WHERE id = {$id}")->fetch();
$oldAssignments = static fn (int $id): int => (int) $db->query("SELECT COUNT(*) FROM student_subject_assignments WHERE student_id = {$id} AND session_year = '2025'")->fetchColumn();

// --- 6 -> 7 preview + execute
$rows = subjectPromotionBuildRows($db, '2025', '2026', $classIds[6], 0, $examId, [$s6 => ['selected' => 1], $s6f => ['selected' => 1]]);
$byId = [];
foreach ($rows as $row) {
    $byId[(int) $row['student']['id']] = $row;
}
$check($byId[$s6]['status'] === 'ready' && $byId[$s6]['outcome'] === 'pass' && $byId[$s6]['to_class'] === $classIds[7], '6->7 preview ready, class 7');
$check($byId[$s6f]['outcome'] === 'fail' && $byId[$s6f]['to_class'] === $classIds[6], 'failed student stays in class 6');
$before6 = $snapshot($s6);
$result = subjectPromotionExecute($db, '2025', '2026', $classIds[6], 0, $examId, [$s6 => ['selected' => 1], $s6f => ['selected' => 1]], 'tester');
$check($result['count'] === 2, 'batch promoted 2 students');
$check((int) $snapshot($s6)['cls'] === $classIds[7] && $snapshot($s6)['session_year'] === '2026', '6->7 student moved');
$check((int) $snapshot($s6f)['cls'] === $classIds[6] && $snapshot($s6f)['session_year'] === '2026', 'failed student: same class, new session');
$names = array_column(subjectAssignmentsLoad($db, $s6, '2026', $classIds[7]), 'name');
$check(in_array('Agriculture', $names, true) && !in_array('Home Science', $names, true) && in_array('Islam', $names, true) && in_array('Math', $names, true), '6->7 keeps religion/optional, new class subjects');
$check($oldAssignments($s6) > 0, '2025 assignments untouched');
$check(subjectAssignmentsLoad($db, $s6f, '2026', $classIds[6]) !== [], 'failed student has 2026 subjects');
$again = subjectPromotionBuildRows($db, '2025', '2026', $classIds[6], 0, $examId, []);
$check($again === [], 'promoted students no longer listed in 2025 (no double promotion)');
$expectThrow(fn () => subjectPromotionExecute($db, '2025', '2026', $classIds[6], 0, $examId, [$s6 => ['selected' => 1]], 'tester'), 'second promotion of same student refused');

// --- undo
$batchId = (int) $result['batch_id'];
$check(subjectPromotionUndo($db, $batchId, 'tester') === 2, 'batch undo reverted 2 students');
$check($snapshot($s6) === $before6, 'undo restored class/section/session/roll');
$check(subjectAssignmentsLoad($db, $s6, '2026', $classIds[7]) === [] && $oldAssignments($s6) > 0, 'undo removed new assignments, kept old');
$check((int) $db->query("SELECT COUNT(*) FROM student_promotions")->fetchColumn() === 0, 'undo removed promotion log');
$check((string) $db->query("SELECT enrollment_status FROM student_enrollments WHERE student_id = {$s6} AND session_year = '2025'")->fetchColumn() === 'active', 'undo reopened old enrollment');
$expectThrow(fn () => subjectPromotionUndo($db, $batchId, 'tester'), 'second undo refused');
$rowsAgain = subjectPromotionBuildRows($db, '2025', '2026', $classIds[6], 0, $examId, [$s6 => ['selected' => 1]]);
$check($rowsAgain[0]['status'] === 'ready', 'student can be promoted again after undo');

// --- 8 -> 9 requires division + picks
$rows = subjectPromotionBuildRows($db, '2025', '2026', $classIds[8], 0, $examId, [$s8 => ['selected' => 1]]);
$check($rows[0]['status'] === 'incomplete', '8->9 incomplete without division');
$sci = $sectionIds[9]['Science'];
$rows = subjectPromotionBuildRows($db, '2025', '2026', $classIds[8], 0, $examId, [$s8 => ['selected' => 1, 'to_section' => $sci]]);
$check($rows[0]['status'] === 'incomplete', '8->9 incomplete without subject picks');
$sciOff = subjectOfferingsLoad($db, '2026', $classIds[9], $sci);
$idOf = static function (array $offerings, string $name, string $type) {
    foreach ($offerings as $o) {
        if ($o['subject_name'] === $name && $o['rule_type'] === $type) {
            return (int) $o['id'];
        }
    }
    return 0;
};
$input = [$s8 => ['selected' => 1, 'to_section' => $sci, 'choices' => ['division' => $idOf($sciOff, 'Biology', 'pick_one')], 'fourth' => $idOf($sciOff, 'Biology', 'fourth')]];
$rows = subjectPromotionBuildRows($db, '2025', '2026', $classIds[8], 0, $examId, $input);
$check($rows[0]['status'] === 'incomplete', 'same subject as pick and 4th rejected');
$input[$s8]['fourth'] = $idOf($sciOff, 'Agriculture', 'fourth');
$result8 = subjectPromotionExecute($db, '2025', '2026', $classIds[8], 0, $examId, $input, 'tester');
$check((int) $snapshot($s8)['cls'] === $classIds[9] && (int) $snapshot($s8)['sections'] === $sci, '8->9 moved to Science division');
$n8 = array_column(subjectAssignmentsLoad($db, $s8, '2026', $classIds[9]), 'name');
$check(in_array('Physics', $n8, true) && in_array('Biology', $n8, true) && in_array('Agriculture', $n8, true) && !in_array('Physical Ed', $n8, true), '8->9 new class subject set');

// --- 9 -> 10 keeps division and subjects
$rows = subjectPromotionBuildRows($db, '2025', '2026', $classIds[9], 0, $examId, [$s9 => ['selected' => 1]]);
$check($rows[0]['status'] === 'ready' && (int) $rows[0]['to_section'] === $sectionIds[10]['Science'], '9->10 keeps division');
$result9 = subjectPromotionExecute($db, '2025', '2026', $classIds[9], 0, $examId, [$s9 => ['selected' => 1]], 'tester');
$sorted = static function (array $rows): array { $n = array_map(static fn ($r) => $r['role'] . ':' . $r['name'], $rows); sort($n); return $n; };
$check($sorted(subjectAssignmentsLoad($db, $s9, '2026', $classIds[10])) === $sorted(subjectAssignmentsLoad($db, $s9, '2025', $classIds[9])), '9->10 subjects identical');

// --- undo refused after a later change
$db->exec("UPDATE students_info SET cls_roll = '99' WHERE id = {$s9}");
$expectThrow(fn () => subjectPromotionUndo($db, (int) $result9['batch_id'], 'tester'), 'undo refused when student changed afterwards');
$check((int) $snapshot($s9)['cls'] === $classIds[10], 'refused undo changed nothing');
$check(subjectPromotionUndo($db, (int) $result8['batch_id'], 'tester') === 1 && (int) $snapshot($s8)['cls'] === $classIds[8], 'undo of 8->9 batch works');

echo $failures === 0 ? "All checks passed\n" : "{$failures} check(s) failed\n";
exit($failures === 0 ? 0 : 1);
