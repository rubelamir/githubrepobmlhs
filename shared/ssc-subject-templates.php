<?php
declare(strict_types=1);

/**
 * Bangladesh SSC (classes 9–10) study-group templates for staff subject setup.
 * Templates guide curriculum; schools may still edit subjects after applying.
 */

/** @return array<string, array{key: string, label_bn: string, label_en: string, aliases: list<string>}> */
function sscStudyGroups(): array
{
    return [
        'science' => [
            'key' => 'science',
            'label_bn' => 'বিজ্ঞান',
            'label_en' => 'Science',
            'aliases' => ['science', 'sci', 'বিজ্ঞান'],
        ],
        'humanities' => [
            'key' => 'humanities',
            'label_bn' => 'মানবিক',
            'label_en' => 'Humanities',
            'aliases' => ['humanities', 'humanity', 'arts', 'art', 'মানবিক'],
        ],
        'business' => [
            'key' => 'business',
            'label_bn' => 'ব্যবসায় শিক্ষা',
            'label_en' => 'Business Studies',
            'aliases' => [
                'businessstudies', 'business', 'commerce', 'com', 'বাণিজ্য',
                'ব্যবসাশিক্ষা', 'ব্যবসাযশিক্ষা', 'ব্যবসায়শিক্ষা', 'ব্যবসায় শিক্ষা', 'ব্যবসা', 'ব্যবসায',
            ],
        ],
    ];
}

function sscNormalizeGroupNeedle(string $value): string
{
    $value = mb_strtolower(trim($value), 'UTF-8');
    $value = preg_replace('/\s+/u', '', $value) ?? $value;

    return str_replace(['-', '_', '.', '’', "'"], '', $value);
}

function sscDetectStudyGroup(string $sectionNameBan, string $sectionNameEn = ''): string
{
    $haystack = sscNormalizeGroupNeedle($sectionNameBan . ' ' . $sectionNameEn);
    if ($haystack === '') {
        return '';
    }
    foreach (sscStudyGroups() as $key => $group) {
        foreach ($group['aliases'] as $alias) {
            $needle = sscNormalizeGroupNeedle($alias);
            if ($needle !== '' && str_contains($haystack, $needle)) {
                return $key;
            }
        }
    }

    return '';
}

function sscIsSecondaryClass(array $class): bool
{
    $english = strtolower(trim((string) preg_replace(
        '/[\s.\-]+/',
        '',
        str_ireplace('class', '', (string) ($class['class_name'] ?? ''))
    )));
    $bangla = trim((string) ($class['class_name_ban'] ?? ''));
    if (preg_match('/^(?:nine|ix|9|ten|x|10)$/', $english) === 1) {
        return true;
    }
    if (str_contains($bangla, 'নবম') || str_contains($bangla, 'দশম')) {
        return true;
    }
    if (str_contains($bangla, '৯ম') || str_contains($bangla, '১০ম') || $bangla === '৯' || $bangla === '১০') {
        return true;
    }

    return false;
}

/** ICT / তথ্যপ্রযুক্তি papers by stored English or Bangla name. */
function subjectIsInformationTechnologyPaper(array $subject): bool
{
    $haystack = mb_strtolower(
        trim((string) ($subject['subject_name_ban'] ?? '') . ' ' . (string) ($subject['subject_name'] ?? '')),
        'UTF-8'
    );
    if ($haystack === '') {
        return false;
    }
    foreach (['তথ্যপ্রযুক্তি', 'তথ্য ও যোগাযোগ', 'আইসিটি', 'ict', 'information and communication', 'information technology'] as $needle) {
        if (str_contains($haystack, mb_strtolower($needle, 'UTF-8'))) {
            return true;
        }
    }

    return false;
}

/** School ICT papers: MCQ only, full 25, pass 8 (~33%). */
function ictMcqOnlyFullMarks(): int
{
    return 25;
}

function ictMcqOnlyPassMarks(): int
{
    return 8;
}

/**
 * Force ICT / তথ্যপ্রযুক্তি to MCQ-only with full 25 / pass 8 in memory.
 *
 * @param array<string, mixed> $subject
 * @return array<string, mixed>
 */
function normalizeInformationTechnologySubject(array $subject): array
{
    if (!subjectIsInformationTechnologyPaper($subject)) {
        return $subject;
    }
    $subject['has_mcq'] = 1;
    $subject['has_cq'] = 0;
    $subject['has_practical'] = 0;
    $subject['full_marks'] = ictMcqOnlyFullMarks();
    $subject['pass_marks'] = ictMcqOnlyPassMarks();

    return $subject;
}

function informationTechnologySubjectNeedsPersist(array $subject): bool
{
    if (!subjectIsInformationTechnologyPaper($subject)) {
        return false;
    }

    return (int) ($subject['has_mcq'] ?? 0) !== 1
        || (int) ($subject['has_cq'] ?? 0) !== 0
        || (int) ($subject['has_practical'] ?? 0) !== 0
        || (int) ($subject['full_marks'] ?? 0) !== ictMcqOnlyFullMarks()
        || (int) ($subject['pass_marks'] ?? 0) !== ictMcqOnlyPassMarks();
}

/**
 * Persist ICT MCQ-only policy for every matching class_subjects row.
 * Safe to call repeatedly; only mismatched rows are updated.
 */
function ensureIctMcqOnlySubjects(PDO $db): void
{
    if (!tableExists($db, 'class_subjects')) {
        return;
    }

    $subjects = fetchRows(
        $db,
        'SELECT id, subject_name, subject_name_ban, has_mcq, has_cq, has_practical, full_marks, pass_marks
         FROM class_subjects'
    );
    $update = $db->prepare(
        'UPDATE class_subjects
         SET has_mcq = 1, has_cq = 0, has_practical = 0,
             full_marks = :full_marks, pass_marks = :pass_marks
         WHERE id = :id'
    );
    foreach ($subjects as $subject) {
        if (!is_array($subject) || !informationTechnologySubjectNeedsPersist($subject)) {
            continue;
        }
        $update->execute([
            'id' => (int) ($subject['id'] ?? 0),
            'full_marks' => ictMcqOnlyFullMarks(),
            'pass_marks' => ictMcqOnlyPassMarks(),
        ]);
    }
}

/** @deprecated Use ensureIctMcqOnlySubjects() */
function ensureJuniorIctMcqOnlySubjects(PDO $db): void
{
    ensureIctMcqOnlySubjects($db);
}

function sscIsJuniorClass(array $class): bool
{
    $english = strtolower(trim((string) preg_replace(
        '/[\s.\-]+/',
        '',
        str_ireplace('class', '', (string) ($class['class_name'] ?? ''))
    )));
    $bangla = trim((string) ($class['class_name_ban'] ?? ''));
    $keys = [$english];
    if ($bangla !== '') {
        $keys[] = $bangla;
        $keys[] = strtolower((string) preg_replace('/[\s.\-]+/u', '', $bangla));
    }
    foreach ($keys as $key) {
        if ($key === '') {
            continue;
        }
        if (
            preg_match('/^(?:six|seven|eight|6|7|8)$/', $key) === 1
            || str_contains($key, 'ষষ্ঠ')
            || str_contains($key, 'সপ্তম')
            || str_contains($key, 'অষ্টম')
            || str_contains($key, '৬ষ্ঠ')
            || str_contains($key, '৭ম')
            || str_contains($key, '৮ম')
            || $key === '৬'
            || $key === '৭'
            || $key === '৮'
        ) {
            if (preg_match('/^(?:sixteen|seventeen|eighteen|sixty|seventy|eighty)/', $english) === 1) {
                continue;
            }

            return true;
        }
    }

    return false;
}

/**
 * @return list<array{
 *   key: string,
 *   name_en: string,
 *   name_bn: string,
 *   role: string,
 *   elective_group: string,
 *   is_optional: int,
 *   has_mcq: int,
 *   has_cq: int,
 *   has_practical: int,
 *   match: list<string>
 * }>
 */
function sscCommonTemplatePapers(): array
{
    return [
        sscTemplatePaper('bangla', 'Bangla', 'বাংলা', 'compulsory', '', 0, 1, 1, 0, ['বাংলা', 'bangla', 'bengali']),
        sscTemplatePaper('english', 'English', 'ইংরেজি', 'compulsory', '', 0, 1, 1, 0, ['ইংরেজি', 'english']),
        sscTemplatePaper('math', 'Mathematics', 'গণিত', 'compulsory', '', 0, 1, 1, 0, ['গণিত', 'mathematics', 'general math']),
        // School policy: classes 6–10 ICT is MCQ-only, full marks 25.
        sscTemplatePaper('ict', 'ICT', 'তথ্যপ্রযুক্তি', 'compulsory', '', 0, 1, 0, 0, ['আইসিটি', 'ict', 'তথ্য ও যোগাযোগ', 'তথ্যপ্রযুক্তি']),
        sscTemplatePaper('physical_education', 'Physical Education, Health and Sports', 'শারীরিক শিক্ষা, স্বাস্থ্য ও খেলাধুলা', 'compulsory', '', 0, 0, 1, 0, ['শারীরিক শিক্ষা', 'physical education', 'physical edu']),
        sscTemplatePaper('islam', 'Islam and Moral Education', 'ইসলাম শিক্ষা', 'religion', '', 0, 1, 1, 0, ['ইসলাম শিক্ষা', 'islam and moral', 'islamic studies']),
        sscTemplatePaper('hindu', 'Hindu Religion and Moral Education', 'হিন্দু ধর্ম শিক্ষা', 'religion', '', 0, 1, 1, 0, ['হিন্দু ধর্ম', 'hindu religion']),
        sscTemplatePaper('buddhist', 'Buddhist Religion and Moral Education', 'বৌদ্ধ ধর্ম শিক্ষা', 'religion', '', 0, 1, 1, 0, ['বৌদ্ধ ধর্ম', 'buddhist religion']),
        sscTemplatePaper('christian', 'Christian Religion and Moral Education', 'খ্রিস্টান ধর্ম শিক্ষা', 'religion', '', 0, 1, 1, 0, ['খ্রিস্টান ধর্ম', 'খ্রিষ্টধর্ম', 'christian religion']),
        sscTemplatePaper('agriculture', 'Agriculture Studies', 'কৃষি শিক্ষা', 'optional_fourth', 'কৃষি-গার্হস্থ্য', 1, 1, 1, 1, ['কৃষি শিক্ষা', 'কৃষি', 'agriculture']),
        sscTemplatePaper('home_science', 'Home Science', 'গার্হস্থ্য বিজ্ঞান', 'optional_fourth', 'কৃষি-গার্হস্থ্য', 1, 1, 1, 1, ['গার্হস্থ্য', 'home science', 'homescience']),
    ];
}

/**
 * @param list<string> $match
 * @return array{key: string, name_en: string, name_bn: string, role: string, elective_group: string, is_optional: int, has_mcq: int, has_cq: int, has_practical: int, match: list<string>}
 */
function sscTemplatePaper(
    string $key,
    string $nameEn,
    string $nameBn,
    string $role,
    string $electiveGroup,
    int $isOptional,
    int $hasMcq,
    int $hasCq,
    int $hasPractical,
    array $match
): array {
    return [
        'key' => $key,
        'name_en' => $nameEn,
        'name_bn' => $nameBn,
        'role' => $role,
        'elective_group' => $electiveGroup,
        'is_optional' => $isOptional,
        'has_mcq' => $hasMcq,
        'has_cq' => $hasCq,
        'has_practical' => $hasPractical,
        'match' => $match,
    ];
}

/**
 * @return list<array{key: string, name_en: string, name_bn: string, role: string, elective_group: string, is_optional: int, has_mcq: int, has_cq: int, has_practical: int, match: list<string>}>
 */
function sscSubjectTemplate(string $groupKey): array
{
    $common = sscCommonTemplatePapers();
    if ($groupKey === 'junior') {
        return array_merge($common, [
            sscTemplatePaper('bgs', 'Bangladesh and Global Studies', 'বাংলাদেশ ও বিশ্বপরিচয়', 'compulsory', '', 0, 1, 1, 0, ['বাংলাদেশ ও বিশ্ব', 'bangladesh and global', 'bgs']),
            sscTemplatePaper('general_science', 'General Science', 'সাধারণ বিজ্ঞান', 'compulsory', '', 0, 1, 1, 0, ['সাধারণ বিজ্ঞান', 'general science']),
            sscTemplatePaper('arts_crafts', 'Arts and Crafts', 'চারু ও কারুকলা', 'compulsory', '', 0, 0, 1, 0, ['চারু ও কারু', 'arts and crafts', 'fine arts']),
        ]);
    }
    if ($groupKey === 'science') {
        // Nationwide SSC Science: Physics + Chemistry for all.
        // Science: one of Biology / Higher Math is আবশ্যিক; অতিরিক্ত is the other
        // or কৃষি/গার্হস্থ্য (default: Biology compulsory, Higher Math additional).
        // Or sole fourth may be Agriculture/Home Science (then Higher Math leaves the sheet).
        return array_merge($common, [
            sscTemplatePaper('bgs', 'Bangladesh and Global Studies', 'বাংলাদেশ ও বিশ্বপরিচয়', 'compulsory', '', 0, 1, 1, 0, ['বাংলাদেশ ও বিশ্ব', 'bangladesh and global', 'bgs']),
            sscTemplatePaper('physics', 'Physics', 'পদার্থবিজ্ঞান', 'compulsory', '', 0, 1, 1, 1, ['পদার্থ', 'physics']),
            sscTemplatePaper('chemistry', 'Chemistry', 'রসায়ন', 'compulsory', '', 0, 1, 1, 1, ['রসায়ন', 'chemistry']),
            sscTemplatePaper('biology', 'Biology', 'জীববিজ্ঞান', 'compulsory', '', 0, 1, 1, 1, ['জীববিজ্ঞান', 'biology']),
            sscTemplatePaper('higher_math', 'Higher Mathematics', 'উচ্চতর গণিত', 'optional_fourth', '', 1, 1, 1, 0, ['উচ্চতর গণিত', 'higher mathematics', 'higher math']),
            sscTemplatePaper('computer', 'Computer Studies', 'কম্পিউটার শিক্ষা', 'optional_fourth', '', 1, 1, 1, 1, ['কম্পিউটার', 'computer studies', 'computer science']),
            sscTemplatePaper('arts_crafts', 'Arts and Crafts', 'চারু ও কারুকলা', 'optional_fourth', '', 1, 0, 1, 0, ['চারু ও কারু', 'arts and crafts', 'fine arts']),
            sscTemplatePaper('music', 'Music', 'সঙ্গীত', 'optional_fourth', '', 1, 0, 1, 0, ['সঙ্গীত', 'music']),
        ]);
    }
    if ($groupKey === 'humanities') {
        // Nationwide SSC Humanities: General Science + three social-science papers;
        // one social-science paper is usually চতুর্থ (default: Economics).
        return array_merge($common, [
            sscTemplatePaper('bgs', 'Bangladesh and Global Studies', 'বাংলাদেশ ও বিশ্বপরিচয়', 'compulsory', '', 0, 1, 1, 0, ['বাংলাদেশ ও বিশ্ব', 'bangladesh and global', 'bgs']),
            sscTemplatePaper('general_science', 'General Science', 'সাধারণ বিজ্ঞান', 'compulsory', '', 0, 1, 1, 0, ['সাধারণ বিজ্ঞান', 'general science']),
            sscTemplatePaper('history', 'History of Bangladesh and World Civilization', 'বাংলাদেশের ইতিহাস ও বিশ্বসভ্যতা', 'compulsory', '', 0, 1, 1, 0, ['ইতিহাস', 'history']),
            sscTemplatePaper('geography', 'Geography and Environment', 'ভূগোল ও পরিবেশ', 'compulsory', '', 0, 1, 1, 0, ['ভূগোল', 'geography']),
            sscTemplatePaper('civics', 'Civics and Citizenship', 'পৌরনীতি ও নাগরিকতা', 'compulsory', '', 0, 1, 1, 0, ['পৌরনীতি', 'civics']),
            sscTemplatePaper('economics', 'Economics', 'অর্থনীতি', 'optional_fourth', '', 1, 1, 1, 0, ['অর্থনীতি', 'economics']),
            sscTemplatePaper('computer', 'Computer Studies', 'কম্পিউটার শিক্ষা', 'optional_fourth', '', 1, 1, 1, 1, ['কম্পিউটার', 'computer studies', 'computer science']),
            sscTemplatePaper('arts_crafts', 'Arts and Crafts', 'চারু ও কারুকলা', 'optional_fourth', '', 1, 0, 1, 0, ['চারু ও কারু', 'arts and crafts', 'fine arts']),
            sscTemplatePaper('music', 'Music', 'সঙ্গীত', 'optional_fourth', '', 1, 0, 1, 0, ['সঙ্গীত', 'music']),
        ]);
    }
    if ($groupKey === 'business') {
        // Business cores stay compulsory; sole fourth alternate is agri/home (one only).
        return array_merge($common, [
            sscTemplatePaper('general_science', 'General Science', 'সাধারণ বিজ্ঞান', 'compulsory', '', 0, 1, 1, 0, ['সাধারণ বিজ্ঞান', 'general science']),
            sscTemplatePaper('accounting', 'Accounting', 'হিসাববিজ্ঞান', 'compulsory', '', 0, 1, 1, 0, ['হিসাববিজ্ঞান', 'accounting']),
            sscTemplatePaper('finance', 'Finance and Banking', 'ফিন্যান্স ও ব্যাংকিং', 'compulsory', '', 0, 1, 1, 0, ['ফিন্যান্স', 'finance', 'ব্যাংকিং', 'banking']),
            sscTemplatePaper('entrepreneurship', 'Business Entrepreneurship', 'ব্যবসায় উদ্যোগ', 'compulsory', '', 0, 1, 1, 0, ['ব্যবসায় উদ্যোগ', 'entrepreneurship', 'business enterprise']),
            sscTemplatePaper('geography', 'Geography and Environment', 'ভূগোল ও পরিবেশ', 'optional_fourth', '', 1, 1, 1, 0, ['ভূগোল', 'geography']),
            sscTemplatePaper('bgs', 'Bangladesh and Global Studies', 'বাংলাদেশ ও বিশ্বপরিচয়', 'optional_fourth', '', 1, 1, 1, 0, ['বাংলাদেশ ও বিশ্ব', 'bangladesh and global', 'bgs']),
            sscTemplatePaper('computer', 'Computer Studies', 'কম্পিউটার শিক্ষা', 'optional_fourth', '', 1, 1, 1, 1, ['কম্পিউটার', 'computer studies', 'computer science']),
            sscTemplatePaper('arts_crafts', 'Arts and Crafts', 'চারু ও কারুকলা', 'optional_fourth', '', 1, 0, 1, 0, ['চারু ও কারু', 'arts and crafts', 'fine arts']),
            sscTemplatePaper('music', 'Music', 'সঙ্গীত', 'optional_fourth', '', 1, 0, 1, 0, ['সঙ্গীত', 'music']),
        ]);
    }

    return [];
}

/** Template key for a class/section: junior | science | humanities | business | ''. */
function sscTemplateKeyForClass(array $class, string $sectionNameBan = '', string $sectionNameEn = ''): string
{
    if (sscIsJuniorClass($class)) {
        return 'junior';
    }
    if (!sscIsSecondaryClass($class)) {
        return '';
    }

    return sscDetectStudyGroup($sectionNameBan, $sectionNameEn);
}

function sscSubjectMatchesTemplate(array $subject, array $paper): bool
{
    $haystack = subjectNameHaystack($subject);
    if ($haystack === '') {
        return false;
    }
    // General Mathematics must not swallow Higher Mathematics.
    if (($paper['key'] ?? '') === 'math' && subjectIsHigherMathPaper($subject)) {
        return false;
    }
    if (($paper['key'] ?? '') === 'computer' && subjectIsInformationTechnologyPaper($subject)) {
        return false;
    }
    if (
        ($paper['key'] ?? '') === 'ict'
        && function_exists('subjectIsComputerStudiesPaper')
        && subjectIsComputerStudiesPaper($subject)
    ) {
        return false;
    }
    foreach ($paper['match'] as $needle) {
        $needle = mb_strtolower(trim((string) $needle), 'UTF-8');
        if ($needle !== '' && str_contains($haystack, $needle)) {
            return true;
        }
    }

    return false;
}

/**
 * @param list<array<string, mixed>> $subjects
 * @return array{
 *   group: string,
 *   label_bn: string,
 *   present: list<array{key: string, name_bn: string, role: string}>,
 *   missing: list<array{key: string, name_bn: string, role: string}>,
 *   elective_ready: list<string>,
 *   elective_incomplete: list<string>
 * }
 */
function sscCurriculumStatus(array $subjects, string $groupKey): array
{
    $group = sscStudyGroups()[$groupKey] ?? null;
    $present = [];
    $missing = [];
    $electiveBuckets = [];
    foreach (sscSubjectTemplate($groupKey) as $paper) {
        $found = null;
        foreach ($subjects as $subject) {
            if (!is_array($subject)) {
                continue;
            }
            if (sscSubjectMatchesTemplate($subject, $paper)) {
                $found = $subject;
                break;
            }
        }
        $row = [
            'key' => $paper['key'],
            'name_bn' => $paper['name_bn'],
            'role' => $paper['role'],
        ];
        if ($found !== null) {
            $present[] = $row;
        } else {
            $missing[] = $row;
        }
        $elective = subjectChoiceGroup($paper['elective_group'] ?? '');
        if ($elective !== '') {
            $electiveBuckets[$elective][$paper['key']] = $found !== null;
        }
    }
    $ready = [];
    $incomplete = [];
    foreach ($electiveBuckets as $elective => $parts) {
        $ok = !in_array(false, $parts, true);
        if ($ok) {
            $ready[] = $elective;
        } else {
            $incomplete[] = $elective;
        }
    }

    $label = (string) ($group['label_bn'] ?? $groupKey);
    if ($groupKey === 'junior') {
        $label = '৬ষ্ঠ–৮ম';
    }

    return [
        'group' => $groupKey,
        'label_bn' => $label,
        'present' => $present,
        'missing' => $missing,
        'elective_ready' => $ready,
        'elective_incomplete' => $incomplete,
    ];
}

/**
 * Completeness of exclusive student electives (nationwide: mainly কৃষি vs গার্হস্থ্য).
 *
 * @param list<array<string, mixed>> $students
 * @param array<string, list<array<string, mixed>>> $groups
 * @param array<int, array<string, int>> $choiceMap
 * @return array{students: int, groups: int, pending: int, complete: int, percent: int}
 */
function sscElectiveCompleteness(array $students, array $groups, array $choiceMap, array $subjects = []): array
{
    $requiredGroups = [];
    foreach ($groups as $group => $groupSubjects) {
        // চতুর্থ pick is optional — empty falls back to curriculum is_optional.
        if (subjectChoiceGroup($group) === fourthSubjectChoiceGroupName()) {
            continue;
        }
        $requiredGroups[$group] = $groupSubjects;
    }
    $studentCount = count($students);
    $groupCount = count($requiredGroups);
    $businessStream = secondaryRosterStream($subjects) === 'business';
    if ($studentCount === 0 || ($groupCount === 0 && !$businessStream)) {
        return [
            'students' => $studentCount,
            'groups' => $groupCount,
            'pending' => 0,
            'complete' => $studentCount,
            'percent' => 100,
        ];
    }
    $pending = 0;
    $completeStudents = 0;
    foreach ($students as $student) {
        $studentId = (int) ($student['id'] ?? 0);
        $missing = 0;
        foreach ($requiredGroups as $group => $groupSubjects) {
            $chosen = (int) ($choiceMap[$studentId][$group] ?? 0);
            $allowed = [];
            foreach ($groupSubjects as $subject) {
                $allowed[(int) ($subject['id'] ?? 0)] = true;
            }
            if ($chosen < 1 || !isset($allowed[$chosen])) {
                $missing++;
            }
        }
        $missing += sscStudentSecondaryChoicePending($groups, $subjects ?? [], $choiceMap[$studentId] ?? []);
        $pending += $missing;
        if ($missing === 0) {
            $completeStudents++;
        }
    }
    $totalSlots = $businessStream ? $studentCount : $studentCount * $groupCount;
    $filled = $totalSlots - $pending;

    return [
        'students' => $studentCount,
        'groups' => $groupCount,
        'pending' => $pending,
        'complete' => $completeStudents,
        'percent' => $totalSlots > 0 ? (int) round(($filled / $totalSlots) * 100) : 100,
    ];
}

/**
 * Science sections may leave কৃষি/গার্হস্থ্য empty: the additional paper is then
 * the other of Biology or Higher Math. Other streams still require that elective.
 *
 * @param array<string, list<array<string, mixed>>> $groups
 * @param list<array<string, mixed>> $subjects
 * @return array<string, list<array<string, mixed>>>
 */
function sscRequiredChoiceGroups(array $groups, array $subjects): array
{
    $stream = secondaryRosterStream($subjects);
    if ($stream === '') {
        return $groups;
    }
    $required = [];
    foreach ($groups as $name => $groupSubjects) {
        if (subjectChoiceGroup((string) $name) === fourthSubjectChoiceGroupName()) {
            $required[$name] = $groupSubjects;
            continue;
        }
        if ($stream === 'science' || $stream === 'humanities') {
            continue;
        }
        if ($stream === 'business') {
            continue;
        }
        $required[$name] = $groupSubjects;
    }

    return $required;
}

/**
 * A class 9/10 student is complete when the stream's single additional choice is settled.
 * Science and humanities have a default additional paper. Business needs one explicit additional paper.
 *
 * @param array<string, list<array<string, mixed>>> $groups
 * @param list<array<string, mixed>> $subjects
 * @param array<string, int> $studentChoices
 */
function sscStudentSecondaryChoicePending(array $groups, array $subjects, array $studentChoices): int
{
    $stream = secondaryRosterStream($subjects);
    if ($stream !== 'business') {
        return 0;
    }
    $fourth = (int) ($studentChoices[fourthSubjectChoiceGroupName()] ?? 0);
    foreach ($groups as $name => $groupSubjects) {
        $chosen = (int) ($studentChoices[$name] ?? 0);
        if ($chosen < 1) {
            continue;
        }
        foreach ($groupSubjects as $subject) {
            if ((int) ($subject['id'] ?? 0) === $chosen && subjectIsSecondaryAdditionalPaper($subject, $subjects)) {
                return 0;
            }
        }
    }
    if ($fourth > 0) {
        foreach ($subjects as $subject) {
            if ((int) ($subject['id'] ?? 0) === $fourth && subjectIsSecondaryAdditionalPaper($subject, $subjects)) {
                return 0;
            }
        }
    }

    return 1;
}

/**
 * Completeness snapshot for every section of a class (required electives only).
 *
 * @param list<array<string, mixed>> $sections
 * @return list<array{section_id: int, label: string, students: int, groups: int, pending: int, complete: int, percent: int}>
 */
function sscClassDeterminationCompletenessReport(
    PDO $db,
    int $classId,
    string $sessionYear,
    array $sections
): array {
    if ($classId < 1 || $sections === []) {
        return [];
    }
    $rows = [];
    foreach ($sections as $section) {
        if (!is_array($section)) {
            continue;
        }
        $sectionId = (int) ($section['id'] ?? 0);
        if ($sectionId < 1) {
            continue;
        }
        $subjects = classSubjects($db, $classId, $sectionId);
        $groups = [];
        foreach ($subjects as $subject) {
            $group = subjectChoiceGroup($subject['choice_group'] ?? '');
            if ($group === '' || $group === fourthSubjectChoiceGroupName()) {
                continue;
            }
            $groups[$group][] = $subject;
        }
        $students = classSectionStudents($db, $classId, $sectionId, $sessionYear);
        $choiceMap = studentSubjectChoiceMap(
            $db,
            array_map(static fn (array $student): int => (int) ($student['id'] ?? 0), $students),
            $sessionYear
        );
        $completeness = sscElectiveCompleteness($students, sscRequiredChoiceGroups($groups, $subjects), $choiceMap, $subjects);
        $label = trim((string) ($section['section_name_ban'] ?? ''));
        if ($label === '') {
            $label = trim((string) ($section['section_name'] ?? ''));
        }
        if ($label === '') {
            $label = 'শাখা ' . $sectionId;
        }
        $rows[] = [
            'section_id' => $sectionId,
            'label' => $label,
            'students' => $completeness['students'],
            'groups' => $completeness['groups'],
            'pending' => $completeness['pending'],
            'complete' => $completeness['complete'],
            'percent' => $completeness['percent'],
        ];
    }

    return $rows;
}

/** Short nationwide rules blurb for the staff determination page. */
function sscNationwideRulesGuide(string $templateKey): string
{
    if ($templateKey === 'junior') {
        return '৬ষ্ঠ–৮ম (সারা দেশ): আবশ্যিক বিষয় একই থাকে; ধর্ম শিক্ষার্থীর ধর্ম অনুযায়ী। কৃষি শিক্ষা ও গার্হস্থ্য বিজ্ঞানের মধ্যে সাধারণত একটিই নেওয়া হয়—সেটি এখানে পছন্দ হিসেবে বসাতে হয়।';
    }
    if ($templateKey === 'science') {
        return 'নবম–দশম বিজ্ঞান: জীববিজ্ঞান অথবা উচ্চতর গণিত আবশ্যিক। '
            . 'অতিরিক্ত একটিই: অন্যটি, কম্পিউটার শিক্ষা, কৃষি, গার্হস্থ্য, চারু ও কারুকলা, অথবা সঙ্গীত। '
            . 'আবশ্যিক হিসেবে নেওয়া জীববিজ্ঞান বা উচ্চতর গণিত অতিরিক্ত হয় না। '
            . 'ডিফল্ট: জীববিজ্ঞান আবশ্যিক, উচ্চতর গণিত অতিরিক্ত।';
    }
    if ($templateKey === 'humanities') {
        return 'নবম–দশম মানবিক: ইতিহাস ও ভূগোল আবশ্যিক। পৌরনীতি অথবা অর্থনীতি গ্রুপ বিষয়। '
            . 'অতিরিক্ত একটিই: অন্য গ্রুপ বিষয়, চারু ও কারুকলা, কম্পিউটার শিক্ষা, কৃষি, গার্হস্থ্য, অথবা সঙ্গীত। '
            . 'গ্রুপ বিষয় অতিরিক্ত হয় না। ডিফল্ট: পৌরনীতি গ্রুপ, অর্থনীতি অতিরিক্ত।';
    }
    if ($templateKey === 'business') {
        return 'নবম–দশম ব্যবসায় শিক্ষা: সাধারণ বিজ্ঞান, ব্যবসায় উদ্যোগ, হিসাববিজ্ঞান ও ফিন্যান্স আবশ্যিক। '
            . 'অতিরিক্ত একটিই: ভূগোল, বাংলাদেশ ও বিশ্বপরিচয়, কম্পিউটার শিক্ষা, কৃষি, গার্হস্থ্য, চারু ও কারুকলা, অথবা সঙ্গীত।';
    }

    return 'বাংলাদেশের মাধ্যমিক নিয়ম: ধর্ম বিষয় ধর্ম অনুযায়ী; কৃষি ও গার্হস্থ্য একে অপরের বিকল্প (একজন একটি); চতুর্থ বিষয় GPA-তে বোনাস (পয়েন্ট − ২.০০)।';
}

/**
 * Insert template papers that are not already present for the class/section.
 *
 * @return array{added: int, skipped: int, repaired: int, migrated_choices: int}
 */
function sscApplySubjectTemplate(PDO $db, int $classId, int $sectionId, string $groupKey): array
{
    if ($classId < 1 || $sectionId < 1 || !tableExists($db, 'class_subjects')) {
        throw new RuntimeException('শ্রেণী ও শাখা বেছে নিন।');
    }
    $template = sscSubjectTemplate($groupKey);
    if ($template === []) {
        throw new RuntimeException('এই গ্রুপের টেমপ্লেট নেই।');
    }
    $existing = fetchRows(
        $db,
        'SELECT * FROM class_subjects
         WHERE class_id = :class_id AND section_id = :section_id
         ORDER BY sort_order ASC, id ASC',
        ['class_id' => $classId, 'section_id' => $sectionId]
    );
    $maxSort = 0;
    foreach ($existing as $row) {
        $maxSort = max($maxSort, (int) ($row['sort_order'] ?? 0));
    }
    $insert = $db->prepare(
        'INSERT INTO class_subjects
            (class_id, section_id, subject_name, subject_name_ban, subject_code, has_mcq, has_cq,
             has_practical, full_marks, pass_marks, is_optional, sort_order, is_active, teacher_mobile,
             audience_religion, choice_group)
         VALUES
            (:class_id, :section_id, :subject_name, :subject_name_ban, NULL, :has_mcq, :has_cq,
             :has_practical, :full_marks, :pass_marks, :is_optional, :sort_order, 1, NULL,
             NULL, :choice_group)'
    );
    $repair = $db->prepare(
        'UPDATE class_subjects
         SET choice_group = :choice_group, is_optional = :is_optional
         WHERE id = :id'
    );
    $repairIct = $db->prepare(
        'UPDATE class_subjects
         SET has_mcq = 1, has_cq = 0, has_practical = 0,
             full_marks = :full_marks, pass_marks = :pass_marks
         WHERE id = :id'
    );
    $added = 0;
    $skipped = 0;
    $repaired = 0;
    foreach ($template as $index => $paper) {
        $matched = null;
        foreach ($existing as $subject) {
            if (sscSubjectMatchesTemplate($subject, $paper)) {
                $matched = $subject;
                break;
            }
        }
        $choiceGroup = subjectChoiceGroup($paper['elective_group'] ?? '') ?: null;
        if ($matched !== null) {
            $skipped++;
            // Heal old Science templates that treated Biology/Higher Math as pick-one.
            $needsHeal = ($paper['key'] === 'biology' || $paper['key'] === 'higher_math')
                && (
                    subjectChoiceGroup($matched['choice_group'] ?? '') === biologyHigherMathExclusiveGroupName()
                    || (int) ($matched['is_optional'] ?? 0) !== (int) $paper['is_optional']
                );
            if ($needsHeal) {
                $repair->execute([
                    'id' => (int) $matched['id'],
                    'choice_group' => $choiceGroup,
                    'is_optional' => (int) $paper['is_optional'],
                ]);
                $repaired++;
            }
            // ICT must stay MCQ-only (full 25) even if staff earlier saved CQ/practical ticks.
            if (
                ($paper['key'] ?? '') === 'ict'
                && (
                    (int) ($matched['has_cq'] ?? 0) === 1
                    || (int) ($matched['has_practical'] ?? 0) === 1
                    || (int) ($matched['has_mcq'] ?? 0) !== 1
                    || (int) ($matched['full_marks'] ?? 0) !== ictMcqOnlyFullMarks()
                    || (int) ($matched['pass_marks'] ?? 0) !== ictMcqOnlyPassMarks()
                )
            ) {
                $repairIct->execute([
                    'id' => (int) $matched['id'],
                    'full_marks' => ictMcqOnlyFullMarks(),
                    'pass_marks' => ictMcqOnlyPassMarks(),
                ]);
                $repaired++;
            }
            continue;
        }
        $maxSort += 10;
        $fullMarks = 100;
        $passMarks = 33;
        if (($paper['key'] ?? '') === 'ict') {
            $fullMarks = ictMcqOnlyFullMarks();
            $passMarks = ictMcqOnlyPassMarks();
        }
        $insert->execute([
            'class_id' => $classId,
            'section_id' => $sectionId,
            'subject_name' => $paper['name_en'],
            'subject_name_ban' => $paper['name_bn'],
            'has_mcq' => (int) $paper['has_mcq'],
            'has_cq' => (int) $paper['has_cq'],
            'has_practical' => (int) $paper['has_practical'],
            'full_marks' => $fullMarks,
            'pass_marks' => $passMarks,
            'is_optional' => (int) $paper['is_optional'],
            'sort_order' => $maxSort > 0 ? $maxSort : (($index + 1) * 10),
            'choice_group' => $choiceGroup,
        ]);
        $added++;
    }

    $migrated = migrateLegacyBiologyHigherMathChoices($db, $classId, $sectionId);

    return [
        'added' => $added,
        'skipped' => $skipped,
        'repaired' => $repaired,
        'migrated_choices' => $migrated,
    ];
}
