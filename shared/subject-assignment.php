<?php
declare(strict_types=1);

require_once __DIR__ . '/subject-rules.php';

/**
 * Per-class subject settings. Missing rows fall back to sensible defaults so a fresh copy of the site works without setup:
 * has_division = the class has sections, promote_mode = carry, next class = the following class in the class order.
 *
 * @return array<int,array{has_division:bool,promote_mode:string,next_class_id:int,saved:bool}>
 */
function subjectClassSettings(PDO $db): array
{
    $classes = schoolClasses($db);
    $saved = [];
    if (tableExists($db, 'subject_class_settings')) {
        foreach (fetchRows($db, 'SELECT * FROM subject_class_settings') as $row) {
            $saved[(int) $row['class_id']] = $row;
        }
    }
    $settings = [];
    foreach ($classes as $index => $class) {
        $classId = (int) $class['id'];
        if (isset($saved[$classId])) {
            $settings[$classId] = [
                'has_division' => (int) $saved[$classId]['has_division'] === 1,
                'promote_mode' => in_array($saved[$classId]['promote_mode'], SUBJECT_PROMOTE_MODES, true) ? (string) $saved[$classId]['promote_mode'] : 'carry',
                'next_class_id' => (int) $saved[$classId]['next_class_id'],
                'saved' => true,
            ];
            continue;
        }
        $settings[$classId] = [
            'has_division' => schoolSections($db, $classId) !== [],
            'promote_mode' => 'carry',
            'next_class_id' => isset($classes[$index + 1]) ? (int) $classes[$index + 1]['id'] : 0,
            'saved' => false,
        ];
    }

    return $settings;
}

function subjectClassSettingsSave(PDO $db, int $classId, bool $hasDivision, string $mode, int $nextClassId): void
{
    $valid = array_map(static fn (array $c): int => (int) $c['id'], schoolClasses($db));
    if (!in_array($classId, $valid, true)) {
        throw new RuntimeException('শ্রেণি পাওয়া যায়নি।');
    }
    if (!in_array($mode, SUBJECT_PROMOTE_MODES, true)) {
        throw new RuntimeException('উন্নয়নের নিয়ম সঠিক নয়।');
    }
    if ($nextClassId !== 0 && (!in_array($nextClassId, $valid, true) || $nextClassId === $classId)) {
        throw new RuntimeException('পরবর্তী শ্রেণি সঠিক নয়।');
    }
    $db->prepare(
        'INSERT INTO subject_class_settings (class_id, has_division, promote_mode, next_class_id) VALUES (:c, :d, :m, :n)
         ON DUPLICATE KEY UPDATE has_division = VALUES(has_division), promote_mode = VALUES(promote_mode), next_class_id = VALUES(next_class_id)'
    )->execute(['c' => $classId, 'd' => $hasDivision ? 1 : 0, 'm' => $mode, 'n' => $nextClassId]);
}

/** Offering rows are keyed by section only for classes that have divisions; the others always use section 0. */
function subjectOfferingSectionKey(bool $hasDivision, int $sectionId): int
{
    return $hasDivision ? max(0, $sectionId) : 0;
}

function subjectOfferingsLoad(PDO $db, string $session, int $classId, int $sectionKey): array
{
    return fetchRows(
        $db,
        "SELECT o.class_subject_id AS id, o.rule_type, o.rule_group, o.religion,
                COALESCE(NULLIF(cs.subject_name_ban, ''), cs.subject_name) AS name, cs.subject_name, cs.subject_code
         FROM subject_offerings o
         INNER JOIN class_subjects cs ON cs.id = o.class_subject_id
         WHERE o.session_year = :session AND o.class_id = :class_id AND o.section_id = :section_id
         ORDER BY cs.sort_order ASC, cs.id ASC, o.rule_type ASC",
        ['session' => $session, 'class_id' => $classId, 'section_id' => $sectionKey]
    );
}

/**
 * Replace the offerings of one session/class/section.
 *
 * @param list<array{class_subject_id:int,rule_type:string,rule_group?:string,religion?:string}> $rows
 */
function subjectOfferingsSave(PDO $db, string $session, int $classId, int $sectionKey, array $rows): void
{
    if (preg_match('/^\d{4}$/', $session) !== 1 || $classId < 1) {
        throw new RuntimeException('শিক্ষাবর্ষ ও শ্রেণি সঠিক নয়।');
    }
    $valid = [];
    foreach (fetchRows($db, 'SELECT id FROM class_subjects WHERE class_id = :class_id AND section_id IN (0, :section_id)', ['class_id' => $classId, 'section_id' => $sectionKey]) as $row) {
        $valid[(int) $row['id']] = true;
    }
    $own = $db->inTransaction();
    if (!$own) {
        $db->beginTransaction();
    }
    try {
        $db->prepare('DELETE FROM subject_offerings WHERE session_year = :s AND class_id = :c AND section_id = :sec')
            ->execute(['s' => $session, 'c' => $classId, 'sec' => $sectionKey]);
        $insert = $db->prepare(
            'INSERT IGNORE INTO subject_offerings (session_year, class_id, section_id, class_subject_id, rule_type, rule_group, religion)
             VALUES (:s, :c, :sec, :subject, :type, :grp, :religion)'
        );
        foreach ($rows as $row) {
            $subjectId = (int) $row['class_subject_id'];
            $type = (string) $row['rule_type'];
            if (!isset($valid[$subjectId]) || !in_array($type, SUBJECT_RULE_TYPES, true)) {
                throw new RuntimeException('বিষয় বা নিয়মের ধরন সঠিক নয়।');
            }
            $insert->execute([
                's' => $session, 'c' => $classId, 'sec' => $sectionKey, 'subject' => $subjectId, 'type' => $type,
                'grp' => $type === 'pick_one' ? mb_substr(trim((string) ($row['rule_group'] ?? '')), 0, 40) : '',
                'religion' => $type === 'religion' ? subjectAudienceReligion($row['religion'] ?? '') : '',
            ]);
        }
        if (!$own) {
            $db->commit();
        }
    } catch (Throwable $exception) {
        if (!$own && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }
}

/** Suggested rows from the legacy class_subjects flags (religion, choice group, optional). */
function subjectOfferingsDerive(PDO $db, int $classId, int $sectionKey): array
{
    $rows = [];
    foreach (classSubjects($db, $classId, $sectionKey) as $subject) {
        $name = (string) ($subject['subject_name'] ?? '') . ' ' . (string) ($subject['subject_name_ban'] ?? '');
        $religion = subjectAudienceReligion($subject['audience_religion'] ?? '');
        $group = subjectChoiceGroup($subject['choice_group'] ?? '');
        if ($religion !== '') {
            $type = 'religion';
        } elseif ($group !== '') {
            $type = 'pick_one';
        } elseif ((int) ($subject['is_optional'] ?? 0) === 1) {
            $type = 'fourth';
        } else {
            $type = 'compulsory';
        }
        $rows[] = ['class_subject_id' => (int) $subject['id'], 'rule_type' => $type, 'rule_group' => $group, 'religion' => $religion];
    }

    return $rows;
}

/** Copy the most recent earlier session's offerings, or derive them from class_subjects when none exist. */
function subjectOfferingsGenerate(PDO $db, string $session, int $classId, int $sectionKey): string
{
    $previous = fetchRows(
        $db,
        'SELECT DISTINCT session_year FROM subject_offerings WHERE class_id = :c AND section_id = :sec AND session_year < :s ORDER BY session_year DESC LIMIT 1',
        ['c' => $classId, 'sec' => $sectionKey, 's' => $session]
    );
    if ($previous !== []) {
        $rows = array_map(static fn (array $r): array => [
            'class_subject_id' => (int) $r['id'], 'rule_type' => $r['rule_type'], 'rule_group' => $r['rule_group'], 'religion' => $r['religion'],
        ], subjectOfferingsLoad($db, (string) $previous[0]['session_year'], $classId, $sectionKey));
        $source = $previous[0]['session_year'] . ' শিক্ষাবর্ষ থেকে';
    } else {
        $rows = subjectOfferingsDerive($db, $classId, $sectionKey);
        $source = 'বিদ্যমান বিষয় তালিকা থেকে';
    }
    if ($rows === []) {
        throw new RuntimeException('কপি করার মতো কোনো বিষয় পাওয়া যায়নি। আগে বিষয় তালিকায় বিষয় যোগ করুন।');
    }
    subjectOfferingsSave($db, $session, $classId, $sectionKey, $rows);

    return $source;
}

function subjectAssignmentsLoad(PDO $db, int $studentId, string $session, int $classId): array
{
    return fetchRows(
        $db,
        "SELECT a.class_subject_id AS id, a.role, a.rule_group AS `group`,
                COALESCE(NULLIF(cs.subject_name_ban, ''), cs.subject_name) AS name
         FROM student_subject_assignments a
         INNER JOIN class_subjects cs ON cs.id = a.class_subject_id
         WHERE a.student_id = :student AND a.session_year = :session AND a.class_id = :class_id
         ORDER BY cs.sort_order ASC, cs.id ASC",
        ['student' => $studentId, 'session' => $session, 'class_id' => $classId]
    );
}

/** Stored assignments, or legacy elective choices mapped onto the session's offerings. */
function subjectAssignmentsEffective(PDO $db, int $studentId, string $session, int $classId, array $offerings, string $religion): array
{
    $stored = subjectAssignmentsLoad($db, $studentId, $session, $classId);
    if ($stored !== []) {
        return $stored;
    }
    if ($offerings === []) {
        return [];
    }
    $result = subjectRuleAutoAssignments($offerings, $religion);
    $choices = fetchRows($db, 'SELECT class_subject_id FROM student_subject_choices WHERE student_id = :student AND session_year = :session', ['student' => $studentId, 'session' => $session]);
    $chosen = array_flip(array_map(static fn (array $r): int => (int) $r['class_subject_id'], $choices));
    foreach (['pick_one', 'fourth'] as $type) {
        foreach ($offerings as $offering) {
            if ($offering['rule_type'] === $type && isset($chosen[(int) $offering['id']])) {
                $result[] = ['id' => (int) $offering['id'], 'role' => $type, 'group' => (string) $offering['rule_group'], 'name' => (string) $offering['name']];
                unset($chosen[(int) $offering['id']]);
            }
        }
    }

    return $result;
}

/**
 * Validate and store one student's subjects for a session/class. Other sessions are never touched.
 * Throws RuntimeException with Bengali messages when the rules are not met.
 */
function subjectAssignmentsStore(PDO $db, int $studentId, string $session, int $classId, int $sectionId, bool $hasDivision, string $religion, array $assignments, string $source = 'manual', ?int $batchId = null): void
{
    $sectionKey = subjectOfferingSectionKey($hasDivision, $sectionId);
    $offerings = subjectOfferingsLoad($db, $session, $classId, $sectionKey);
    if ($offerings === []) {
        throw new RuntimeException($session . ' শিক্ষাবর্ষের এই শ্রেণি/বিভাগের বিষয় তালিকা তৈরি করা হয়নি।');
    }
    $errors = subjectRuleValidate($offerings, $assignments, $religion);
    if ($errors !== []) {
        throw new RuntimeException(implode('; ', $errors));
    }
    $db->prepare('DELETE FROM student_subject_assignments WHERE student_id = :student AND session_year = :session AND class_id = :class_id')
        ->execute(['student' => $studentId, 'session' => $session, 'class_id' => $classId]);
    $insert = $db->prepare(
        'INSERT INTO student_subject_assignments (student_id, session_year, class_id, section_id, class_subject_id, role, rule_group, source, batch_id)
         VALUES (:student, :session, :class_id, :section_id, :subject, :role, :grp, :source, :batch)'
    );
    foreach ($assignments as $assignment) {
        $insert->execute([
            'student' => $studentId, 'session' => $session, 'class_id' => $classId, 'section_id' => $sectionId,
            'subject' => (int) $assignment['id'], 'role' => (string) $assignment['role'], 'grp' => (string) ($assignment['group'] ?? ''),
            'source' => $source, 'batch' => $batchId,
        ]);
    }
    subjectAssignmentsSyncChoices($db, $studentId, $session, $assignments);
}

/** Keep the legacy roster/result tables (student_subject_choices) in step with the new assignments. */
function subjectAssignmentsSyncChoices(PDO $db, int $studentId, string $session, array $assignments): void
{
    $db->prepare('DELETE FROM student_subject_choices WHERE student_id = :student AND session_year = :session')
        ->execute(['student' => $studentId, 'session' => $session]);
    if ($assignments === []) {
        return;
    }
    $ids = array_map(static fn (array $a): int => (int) $a['id'], $assignments);
    $subjects = fetchRows($db, 'SELECT id, choice_group FROM class_subjects WHERE id IN (' . implode(',', $ids) . ')');
    $insert = $db->prepare('INSERT IGNORE INTO student_subject_choices (student_id, session_year, choice_group, class_subject_id) VALUES (:student, :session, :grp, :subject)');
    foreach ($subjects as $subject) {
        $group = subjectChoiceGroup($subject['choice_group'] ?? '');
        if ($group !== '') {
            $insert->execute(['student' => $studentId, 'session' => $session, 'grp' => $group, 'subject' => (int) $subject['id']]);
        }
    }
}

/** 'pass', 'fail' or 'unknown' (no marks) from the selected exam's marks. Admin may override. */
function subjectPromotionSuggestOutcome(PDO $db, array $student, array $assignments, int $examId): string
{
    if ($examId < 1) {
        return 'unknown';
    }
    $classId = (int) $student['cls'];
    $sectionId = (int) $student['sections'];
    $marks = studentMarksBySubject($db, (string) $student['cls_roll'], $classId, $sectionId, (string) $student['session_year'], $examId, false);
    if ($marks === []) {
        return 'unknown';
    }
    $subjects = [];
    foreach (classSubjects($db, $classId, $sectionId, false) as $subject) {
        $subjects[(int) $subject['id']] = $subject;
    }
    $assigned = [];
    foreach ($assignments as $row) {
        $assigned[(int) $row['id']] = (string) $row['role'];
    }
    foreach ($marks as $subjectId => $row) {
        if (!isset($subjects[$subjectId]) || ($assigned !== [] && !isset($assigned[$subjectId]))) {
            continue;
        }
        if (($assigned[$subjectId] ?? '') === 'fourth' || (int) ($subjects[$subjectId]['is_optional'] ?? 0) === 1) {
            continue;
        }
        if (subjectPaperGrade($subjects[$subjectId], $row['mcq'] ?? null, $row['cq'] ?? null, $row['practical'] ?? null) === 'F') {
            return 'fail';
        }
    }

    return 'pass';
}

function subjectPromotionTargetSection(PDO $db, int $fromClass, string $fromSection, int $toClass, array $input): array
{
    $sections = schoolSections($db, $toClass);
    if ($sections === []) {
        return [$fromSection === '' ? '0' : $fromSection, ''];
    }
    $requested = (int) ($input['to_section'] ?? 0);
    if ($requested > 0) {
        foreach ($sections as $section) {
            if ((int) $section['id'] === $requested) {
                return [(string) $requested, ''];
            }
        }

        return ['', 'নির্বাচিত বিভাগ এই শ্রেণির নয়'];
    }
    $fromName = '';
    foreach (schoolSections($db, $fromClass) as $section) {
        if ((string) $section['id'] === $fromSection) {
            $fromName = subjectRuleNormalizeName((string) ($section['section_name'] ?? '')) . '|' . subjectRuleNormalizeName((string) ($section['section_name_ban'] ?? ''));
        }
    }
    if ($fromName !== '') {
        [$en, $bn] = explode('|', $fromName);
        foreach ($sections as $section) {
            if (($en !== '' && subjectRuleNormalizeName((string) $section['section_name']) === $en) || ($bn !== '' && subjectRuleNormalizeName((string) ($section['section_name_ban'] ?? '')) === $bn)) {
                return [(string) $section['id'], ''];
            }
        }
    }

    return ['', 'গন্তব্য শাখা/বিভাগ নির্বাচন করুন'];
}

/**
 * Build the promotion preview rows (also used by execute, so the server recomputes every rule).
 *
 * @param array<int,array<string,mixed>> $inputs per-student form input keyed by student id
 */
function subjectPromotionBuildRows(PDO $db, string $fromSession, string $toSession, int $fromClass, int $fromSection, int $examId, array $inputs): array
{
    $settings = subjectClassSettings($db);
    if (!isset($settings[$fromClass])) {
        throw new RuntimeException('শ্রেণি পাওয়া যায়নি।');
    }
    if (preg_match('/^\d{4}$/', $fromSession) !== 1 || preg_match('/^\d{4}$/', $toSession) !== 1 || $fromSession === $toSession) {
        throw new RuntimeException('বর্তমান ও নতুন শিক্ষাবর্ষ আলাদা ও সঠিক হতে হবে।');
    }
    $students = classSectionStudents($db, $fromClass, $fromSection, $fromSession);
    $rows = [];
    $cache = [];
    $planned = [];
    $offeringsFor = static function (int $classId, int $sectionId, string $session) use ($db, $settings, &$cache): array {
        $sectionKey = subjectOfferingSectionKey($settings[$classId]['has_division'] ?? false, $sectionId);
        return $cache[$session . '|' . $classId . '|' . $sectionKey] ??= subjectOfferingsLoad($db, $session, $classId, $sectionKey);
    };
    foreach ($students as $student) {
        $studentId = (int) $student['id'];
        $input = $inputs[$studentId] ?? [];
        $student['cls'] = $fromClass;
        $student['session_year'] = $fromSession;
        $religion = (string) ($student['religion'] ?? '');
        $currentOfferings = $offeringsFor($fromClass, (int) $student['sections'], $fromSession);
        $current = subjectAssignmentsEffective($db, $studentId, $fromSession, $fromClass, $currentOfferings, $religion);
        $suggested = subjectPromotionSuggestOutcome($db, $student, $current, $examId);
        $outcome = in_array($input['outcome'] ?? '', ['pass', 'fail'], true) ? (string) $input['outcome'] : $suggested;
        $row = [
            'student' => $student, 'current' => $current, 'suggested' => $suggested, 'outcome' => $outcome, 'input' => $input,
            'status' => 'incomplete', 'reason' => '', 'plan' => null, 'to_class' => 0, 'to_section' => '', 'to_roll' => '', 'selected' => !empty($input['selected']),
            'already' => false, 'repick' => false,
        ];
        $already = fetchRows(
            $db,
            "SELECT 1 FROM promotion_batch_items i INNER JOIN promotion_batches b ON b.id = i.batch_id
             WHERE i.student_id = :student AND i.from_session = :session AND i.from_class = :class_id AND b.status = 'active' LIMIT 1",
            ['student' => $studentId, 'session' => $fromSession, 'class_id' => $fromClass]
        );
        if ($already !== []) {
            $row['status'] = 'blocked';
            $row['reason'] = 'এই শিক্ষার্থী ইতিমধ্যে উন্নীত হয়েছে';
            $row['already'] = true;
            $rows[] = $row;
            continue;
        }
        if ($outcome === 'unknown') {
            $row['reason'] = 'ফলাফল (পাস/ফেল) নির্ধারিত নয়';
            $rows[] = $row;
            continue;
        }
        $nextClass = (int) $settings[$fromClass]['next_class_id'];
        if ($outcome === 'pass' && $nextClass < 1) {
            $row['status'] = 'blocked';
            $row['reason'] = 'এটি শেষ শ্রেণি; উত্তীর্ণ শিক্ষার্থীকে পাস-আউট/সমাপনী প্রক্রিয়ায় সম্পন্ন করুন';
            $rows[] = $row;
            continue;
        }
        $toClass = $outcome === 'pass' ? $nextClass : $fromClass;
        if (!isset($settings[$toClass])) {
            $row['reason'] = 'গন্তব্য শ্রেণি পাওয়া যায়নি';
            $rows[] = $row;
            continue;
        }
        // The student picks the division and elective subjects again only when the class is set to "repick".
        $repick = $outcome === 'pass' && $settings[$fromClass]['promote_mode'] === 'repick';
        [$toSection, $sectionError] = subjectPromotionTargetSection($db, $fromClass, (string) $student['sections'], $toClass, $repick ? $input : []);
        $row['to_class'] = $toClass;
        $row['to_section'] = $toSection;
        $row['repick'] = $repick;
        if ($sectionError !== '') {
            $row['reason'] = $sectionError;
            $rows[] = $row;
            continue;
        }
        $toOfferings = $offeringsFor($toClass, (int) $toSection, $toSession);
        $plan = subjectRulePlanPromotion([
            'passed' => $outcome === 'pass', 'repick' => $repick, 'religion' => $religion, 'current' => $current,
            'choices' => (array) ($input['choices'] ?? []), 'fourth' => (int) ($input['fourth'] ?? 0),
        ], $toOfferings);
        $row['plan'] = $plan;
        $row['status'] = $plan['status'];
        $row['reason'] = $plan['reason'];
        $roll = trim((string) ($input['roll'] ?? $student['cls_roll']));
        $row['to_roll'] = $roll;
        if ($plan['status'] === 'ready') {
            $rollKey = $toClass . '|' . $toSection . '|' . $roll;
            if ($roll === '') {
                $row['status'] = 'incomplete';
                $row['reason'] = 'রোল নেই';
            } elseif (isset($planned[$rollKey])) {
                $row['status'] = 'incomplete';
                $row['reason'] = 'একই গন্তব্যে রোল ' . $roll . ' একাধিকবার';
            } elseif (activeStudentRollTaken($db, $toClass, $toSession, $toSection, $roll, $studentId)) {
                $row['status'] = 'incomplete';
                $row['reason'] = 'রোল ' . $roll . ' গন্তব্যে অন্যের আছে';
            } else {
                $planned[$rollKey] = true;
            }
        }
        $rows[] = $row;
    }

    return $rows;
}

/** Apply the selected, ready rows in a single transaction; returns the new batch id. */
function subjectPromotionExecute(PDO $db, string $fromSession, string $toSession, int $fromClass, int $fromSection, int $examId, array $inputs, string $actor): array
{
    $rows = array_filter(subjectPromotionBuildRows($db, $fromSession, $toSession, $fromClass, $fromSection, $examId, $inputs), static fn (array $r): bool => $r['selected']);
    if ($rows === []) {
        throw new RuntimeException('কোনো শিক্ষার্থী নির্বাচন করা হয়নি।');
    }
    foreach ($rows as $row) {
        if ($row['status'] !== 'ready') {
            throw new RuntimeException(($row['student']['name_ban'] ?: $row['student']['name_eng']) . ': ' . ($row['reason'] ?: 'তথ্য অসম্পূর্ণ'));
        }
    }
    $settings = subjectClassSettings($db);
    $db->beginTransaction();
    try {
        $db->prepare('INSERT INTO promotion_batches (from_session, to_session, from_class, from_section, exam_id, created_by) VALUES (:fs, :ts, :fc, :fsec, :exam, :by)')
            ->execute(['fs' => $fromSession, 'ts' => $toSession, 'fc' => $fromClass, 'fsec' => $fromSection, 'exam' => $examId, 'by' => $actor]);
        $batchId = (int) $db->lastInsertId();
        $batchCode = 'B' . $batchId;
        $update = $db->prepare('UPDATE students_info SET cls = :cls, sections = :sections, session_year = :session, cls_roll = :roll WHERE id = :id AND status = :status AND session_year = :old_session AND cls = :old_cls');
        $log = $db->prepare(
            'INSERT INTO student_promotions (student_id, from_class, from_section, from_session, from_roll, to_class, to_section, to_session, to_roll, remarks, promoted_by, promotion_batch)
             VALUES (:student_id, :fc, :fsec, :fs, :froll, :tc, :tsec, :ts, :troll, :remarks, :by, :batch)'
        );
        $item = $db->prepare('INSERT INTO promotion_batch_items (batch_id, student_id, outcome, from_session, from_class, before_json, after_json, promotion_id) VALUES (:batch, :student, :outcome, :fs, :fc, :before, :after, :promotion)');
        $count = 0;
        foreach ($rows as $row) {
            $student = $row['student'];
            $studentId = (int) $student['id'];
            $toClass = (int) $row['to_class'];
            $before = ['cls' => $fromClass, 'sections' => (string) $student['sections'], 'session_year' => $fromSession, 'cls_roll' => (string) $student['cls_roll']];
            $after = ['cls' => $toClass, 'sections' => (string) $row['to_section'], 'session_year' => $toSession, 'cls_roll' => (string) $row['to_roll']];
            $update->execute(['cls' => $toClass, 'sections' => $after['sections'], 'session' => $toSession, 'roll' => $after['cls_roll'], 'id' => $studentId, 'status' => studentStatusAdmitted(), 'old_session' => $fromSession, 'old_cls' => $fromClass]);
            if ($update->rowCount() < 1) {
                throw new RuntimeException('শিক্ষার্থীর তথ্য ইতিমধ্যে বদলে গেছে, পাতা রিফ্রেশ করুন।');
            }
            $log->execute([
                'student_id' => $studentId, 'fc' => $fromClass, 'fsec' => $before['sections'], 'fs' => $fromSession, 'froll' => $before['cls_roll'],
                'tc' => $toClass, 'tsec' => $after['sections'], 'ts' => $toSession, 'troll' => $after['cls_roll'],
                'remarks' => $row['outcome'] === 'pass' ? 'Bulk promotion' : 'Bulk promotion (failed, same class)', 'by' => $actor, 'batch' => $batchCode,
            ]);
            $promotionId = (int) $db->lastInsertId();
            recordStudentClassPromotionEnrollments($db, ['student_id' => $studentId] + $before, $after, 'class');
            subjectAssignmentsStore($db, $studentId, $toSession, $toClass, (int) $after['sections'], $settings[$toClass]['has_division'] ?? false, (string) ($student['religion'] ?? ''), $row['plan']['assignments'], 'promotion', $batchId);
            $item->execute(['batch' => $batchId, 'student' => $studentId, 'outcome' => $row['outcome'], 'fs' => $fromSession, 'fc' => $fromClass, 'before' => json_encode($before), 'after' => json_encode($after), 'promotion' => $promotionId]);
            $count++;
        }
        $db->commit();
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }

    return ['batch_id' => $batchId, 'count' => $count];
}

/** Undo a whole batch; refuses (changing nothing) if any student was moved again since. */
function subjectPromotionUndo(PDO $db, int $batchId, string $actor): int
{
    $batch = fetchRows($db, 'SELECT * FROM promotion_batches WHERE id = :id', ['id' => $batchId]);
    if ($batch === [] || $batch[0]['status'] !== 'active') {
        throw new RuntimeException('ব্যাচটি পাওয়া যায়নি বা আগেই ফিরিয়ে নেওয়া হয়েছে।');
    }
    $items = fetchRows($db, 'SELECT * FROM promotion_batch_items WHERE batch_id = :id', ['id' => $batchId]);
    $current = [];
    foreach ($items as $item) {
        $after = json_decode((string) $item['after_json'], true) ?: [];
        $now = fetchRows($db, 'SELECT id, name_ban, name_eng, cls, sections, session_year, cls_roll FROM students_info WHERE id = :id', ['id' => (int) $item['student_id']]);
        $same = $now !== [] && (int) $now[0]['cls'] === (int) $after['cls'] && (string) $now[0]['sections'] === (string) $after['sections']
            && (string) $now[0]['session_year'] === (string) $after['session_year'] && (string) $now[0]['cls_roll'] === (string) $after['cls_roll'];
        if (!$same) {
            $name = $now !== [] ? ($now[0]['name_ban'] ?: $now[0]['name_eng']) : ('#' . $item['student_id']);
            throw new RuntimeException('ফিরিয়ে নেওয়া যাবে না: ' . $name . ' এর শ্রেণি/রোল পরে বদলানো হয়েছে।');
        }
        $current[(int) $item['id']] = $after;
    }
    $db->beginTransaction();
    try {
        $restore = $db->prepare('UPDATE students_info SET cls = :cls, sections = :sections, session_year = :session, cls_roll = :roll WHERE id = :id');
        foreach ($items as $item) {
            $studentId = (int) $item['student_id'];
            $before = json_decode((string) $item['before_json'], true) ?: [];
            $after = $current[(int) $item['id']];
            $restore->execute(['cls' => (int) $before['cls'], 'sections' => (string) $before['sections'], 'session' => (string) $before['session_year'], 'roll' => (string) $before['cls_roll'], 'id' => $studentId]);
            $db->prepare('DELETE FROM student_subject_assignments WHERE batch_id = :batch AND student_id = :student')->execute(['batch' => $batchId, 'student' => $studentId]);
            $db->prepare('DELETE FROM student_subject_choices WHERE student_id = :student AND session_year = :session')->execute(['student' => $studentId, 'session' => (string) $after['session_year']]);
            if ((int) $item['promotion_id'] > 0) {
                $db->prepare('DELETE FROM student_promotions WHERE id = :id')->execute(['id' => (int) $item['promotion_id']]);
            }
            $db->prepare("DELETE FROM student_enrollments WHERE student_id = :student AND session_year = :session AND class_id = :class_id AND section_id = :section_id AND cls_roll = :roll AND source = 'promotion'")
                ->execute(['student' => $studentId, 'session' => (string) $after['session_year'], 'class_id' => (int) $after['cls'], 'section_id' => (int) $after['sections'], 'roll' => (string) $after['cls_roll']]);
            $db->prepare("UPDATE student_enrollments SET enrollment_status = 'active', ended_on = NULL, notes = '' WHERE student_id = :student AND session_year = :session AND class_id = :class_id AND section_id = :section_id AND cls_roll = :roll")
                ->execute(['student' => $studentId, 'session' => (string) $before['session_year'], 'class_id' => (int) $before['cls'], 'section_id' => (int) $before['sections'], 'roll' => (string) $before['cls_roll']]);
        }
        $db->prepare("UPDATE promotion_batches SET status = 'undone', undone_by = :by, undone_at = NOW() WHERE id = :id")->execute(['by' => $actor, 'id' => $batchId]);
        $db->commit();
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }

    return count($items);
}
