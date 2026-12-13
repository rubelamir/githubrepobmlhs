<?php
declare(strict_types=1);

require_once __DIR__ . '/ssc-subject-templates.php';

/** Religions stored on students_info.religion. */
function subjectAudienceReligions(): array
{
    return [
        'Islam' => 'ইসলাম',
        'Hindu' => 'হিন্দু',
        'Buddhist' => 'বৌদ্ধ',
        'Christian' => 'খ্রিস্টান',
    ];
}

function subjectAudienceReligion(mixed $value): string
{
    $value = trim((string) $value);

    return array_key_exists($value, subjectAudienceReligions()) ? $value : '';
}

function subjectAudienceLabel(string $religion): string
{
    return subjectAudienceReligions()[$religion] ?? $religion;
}

/** Shared name for alternative papers such as agriculture and home science. */
function subjectChoiceGroup(mixed $value): string
{
    $value = trim((string) $value);
    $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
    if ($value === '') {
        return '';
    }

    return mb_substr($value, 0, 40);
}

/**
 * Preset class_subjects.choice_group values staff can assign on Subjects.
 *
 * @return array<string, string> value => Bangla label
 */
function subjectRosterChoiceGroupPresets(): array
{
    return [
        'কৃষি-গার্হস্থ্য' => 'কৃষি-গার্হস্থ্য (শিক্ষার্থী একটি বেছে নেবে)',
    ];
}

/**
 * Normalize a posted roster choice_group for class_subjects.
 * Rejects reserved student-only keys and the legacy bio/higher-math exclusive group.
 */
function subjectRosterChoiceGroupFromInput(mixed $value): string
{
    $group = subjectChoiceGroup($value);
    if (
        $group === ''
        || $group === fourthSubjectChoiceGroupName()
        || $group === biologyHigherMathExclusiveGroupName()
    ) {
        return '';
    }

    return $group;
}

/**
 * Select options for Subjects (empty + presets + current custom if still set).
 *
 * @return array<string, string> value => label
 */
function subjectRosterChoiceGroupOptions(?string $current = null): array
{
    $options = ['' => '— নেই —'];
    foreach (subjectRosterChoiceGroupPresets() as $key => $label) {
        $options[$key] = $label;
    }
    $current = subjectRosterChoiceGroupFromInput($current ?? '');
    if ($current !== '' && !isset($options[$current])) {
        $options[$current] = $current;
    }

    return $options;
}

function subjectNameHaystack(array $subject): string
{
    return mb_strtolower(trim((string) ($subject['subject_name_ban'] ?? '') . ' ' . (string) ($subject['subject_name'] ?? '')));
}

function subjectIsAgriculturePaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'কৃষি') || str_contains($name, 'agriculture');
}

function subjectIsHomeSciencePaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'গার্হস্থ্য')
        || str_contains($name, 'home science')
        || str_contains($name, 'home-science')
        || str_contains($name, 'homescience');
}

function subjectIsBiologyPaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'জীববিজ্ঞান') || str_contains($name, 'biology');
}

function subjectIsHigherMathPaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'উচ্চতর গণিত')
        || str_contains($name, 'higher mathematics')
        || str_contains($name, 'higher math')
        || str_contains($name, 'higher-mathematics');
}

function subjectIsHistoryPaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'ইতিহাস') || str_contains($name, 'history');
}

function subjectIsGeographyPaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'ভূগোল') || str_contains($name, 'geography');
}

function subjectIsCivicsPaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'পৌরনীতি') || str_contains($name, 'civics');
}

function subjectIsEconomicsPaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'অর্থনীতি') || str_contains($name, 'economics');
}

function subjectIsComputerStudiesPaper(array $subject): bool
{
    if (subjectIsInformationTechnologyPaper($subject)) {
        return false;
    }
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'কম্পিউটার')
        || str_contains($name, 'computer studies')
        || str_contains($name, 'computer science');
}

function subjectIsArtsCraftsPaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'চারু')
        || str_contains($name, 'কারুকলা')
        || str_contains($name, 'arts and crafts')
        || str_contains($name, 'fine arts');
}

function subjectIsMusicPaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'সঙ্গীত') || str_contains($name, 'music');
}

function subjectIsBangladeshGlobalStudiesPaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'বাংলাদেশ ও বিশ্ব')
        || str_contains($name, 'bangladesh and global')
        || preg_match('/\bbgs\b/u', $name) === 1;
}

function subjectIsAccountingPaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'হিসাব') || str_contains($name, 'accounting');
}

function subjectIsFinancePaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'ফিন্যান্স')
        || str_contains($name, 'ব্যাংকিং')
        || str_contains($name, 'finance')
        || str_contains($name, 'banking');
}

function subjectIsEntrepreneurshipPaper(array $subject): bool
{
    $name = subjectNameHaystack($subject);

    return str_contains($name, 'উদ্যোগ')
        || str_contains($name, 'entrepreneur')
        || str_contains($name, 'business enterprise');
}

/** Reserved choice group for a class 9/10 additional paper that is not কৃষি/গার্হস্থ্য. */
function secondaryAdditionalChoiceGroupName(): string
{
    return 'অতিরিক্ত বিষয়';
}

/**
 * Class 9/10 stream inferred from the section roster.
 *
 * @param list<array<string, mixed>> $subjects
 */
function secondaryRosterStream(array $subjects): string
{
    $hasBio = false;
    $hasHm = false;
    $hasHistory = false;
    $hasCivics = false;
    $hasEconomics = false;
    $hasBusiness = false;
    foreach ($subjects as $subject) {
        if (!is_array($subject)) {
            continue;
        }
        $hasBio = $hasBio || subjectIsBiologyPaper($subject);
        $hasHm = $hasHm || subjectIsHigherMathPaper($subject);
        $hasHistory = $hasHistory || subjectIsHistoryPaper($subject);
        $hasCivics = $hasCivics || subjectIsCivicsPaper($subject);
        $hasEconomics = $hasEconomics || subjectIsEconomicsPaper($subject);
        $hasBusiness = $hasBusiness
            || subjectIsAccountingPaper($subject)
            || subjectIsFinancePaper($subject)
            || subjectIsEntrepreneurshipPaper($subject);
    }
    if ($hasBio && $hasHm) {
        return 'science';
    }
    if ($hasHistory && $hasCivics && $hasEconomics) {
        return 'humanities';
    }
    if ($hasBusiness) {
        return 'business';
    }

    return '';
}

function subjectIsSharedAdditionalPaper(array $subject): bool
{
    return subjectIsComputerStudiesPaper($subject)
        || subjectIsArtsCraftsPaper($subject)
        || subjectIsMusicPaper($subject)
        || subjectIsAgriculturePaper($subject)
        || subjectIsHomeSciencePaper($subject);
}

/**
 * Papers the class 9/10 sheet offers as the single additional subject.
 *
 * @param list<array<string, mixed>> $subjects
 */
function subjectIsSecondaryAdditionalPaper(array $subject, array $subjects): bool
{
    $stream = secondaryRosterStream($subjects);
    if ($stream === 'science') {
        return subjectIsBiologyPaper($subject)
            || subjectIsHigherMathPaper($subject)
            || subjectIsSharedAdditionalPaper($subject);
    }
    if ($stream === 'humanities') {
        return subjectIsCivicsPaper($subject)
            || subjectIsEconomicsPaper($subject)
            || subjectIsSharedAdditionalPaper($subject);
    }
    if ($stream === 'business') {
        return subjectIsGeographyPaper($subject)
            || subjectIsBangladeshGlobalStudiesPaper($subject)
            || subjectIsSharedAdditionalPaper($subject);
    }

    return false;
}

/** Reserved student_subject_choices.choice_group for per-student চতুর্থ বিষয় (not a roster filter). */
function fourthSubjectChoiceGroupName(): string
{
    return 'চতুর্থ বিষয়';
}

/**
 * Staff-facing rule for বিজ্ঞান / মানবিক / ব্যবসায় শিক্ষা (and any secondary section).
 * GPA বোনাস ও নির্ধারণে চতুর্থ বিষয় সর্বদা একটিই।
 */
function oneFourthSubjectRuleBn(): string
{
    return 'বিজ্ঞান, মানবিক ও ব্যবসায় শিক্ষা—সকল বিভাগে চতুর্থ বিষয় একটির বেশি নির্ধারণ করা যাবে না।'
        . ' কৃষি/গার্হস্থ্য অথবা উচ্চতর গণিত/অর্থনীতি/অন্য চতুর্থ পছন্দ—একটিই।';
}

/**
 * Papers that stay on every student's sheet while one may be marked চতুর্থ for GPA.
 * Exclusive agri/home electives are excluded — they use pick-one roster groups instead.
 */
function subjectCanBeFourthPaper(array $subject): bool
{
    if (subjectIsAgriculturePaper($subject) || subjectIsHomeSciencePaper($subject)) {
        return false;
    }
    $group = subjectChoiceGroup($subject['choice_group'] ?? '');
    if ($group !== '' && $group !== fourthSubjectChoiceGroupName()) {
        return false;
    }
    if (
        subjectIsBiologyPaper($subject)
        || subjectIsHigherMathPaper($subject)
        || subjectIsCivicsPaper($subject)
        || subjectIsEconomicsPaper($subject)
        || subjectIsComputerStudiesPaper($subject)
        || subjectIsArtsCraftsPaper($subject)
        || subjectIsMusicPaper($subject)
        || subjectIsGeographyPaper($subject)
        || subjectIsBangladeshGlobalStudiesPaper($subject)
        || subjectIsHistoryPaper($subject)
    ) {
        return true;
    }

    return (int) ($subject['is_optional'] ?? 0) === 1;
}

/**
 * @param list<array<string, mixed>> $subjects
 * @return list<array<string, mixed>>
 */
function fourthSubjectCandidates(array $subjects): array
{
    $stream = secondaryRosterStream($subjects);
    $candidates = [];
    foreach ($subjects as $subject) {
        if (!is_array($subject) || !subjectCanBeFourthPaper($subject)) {
            continue;
        }
        if ($stream === 'science' && !(
            subjectIsBiologyPaper($subject)
            || subjectIsHigherMathPaper($subject)
            || subjectIsComputerStudiesPaper($subject)
            || subjectIsArtsCraftsPaper($subject)
            || subjectIsMusicPaper($subject)
        )) {
            continue;
        }
        if ($stream === 'humanities' && !(
            subjectIsCivicsPaper($subject)
            || subjectIsEconomicsPaper($subject)
            || subjectIsComputerStudiesPaper($subject)
            || subjectIsArtsCraftsPaper($subject)
            || subjectIsMusicPaper($subject)
        )) {
            continue;
        }
        if ($stream === 'business' && !(
            subjectIsGeographyPaper($subject)
            || subjectIsBangladeshGlobalStudiesPaper($subject)
            || subjectIsComputerStudiesPaper($subject)
            || subjectIsArtsCraftsPaper($subject)
            || subjectIsMusicPaper($subject)
        )) {
            continue;
        }
        $candidates[] = $subject;
    }

    return count($candidates) >= 2 || ($stream === 'business' && $candidates !== []) ? $candidates : [];
}

/**
 * True when the fourth panel is exactly the science Biology ↔ Higher Math pair.
 *
 * @param list<array<string, mixed>> $candidates
 */
function isScienceBiologyHigherMathFourthPair(array $candidates): bool
{
    $hasBio = false;
    $hasHm = false;
    foreach ($candidates as $subject) {
        if (!is_array($subject)) {
            return false;
        }
        if (subjectIsBiologyPaper($subject)) {
            $hasBio = true;
        } elseif (subjectIsHigherMathPaper($subject)) {
            $hasHm = true;
        } elseif (
            subjectIsComputerStudiesPaper($subject)
            || subjectIsArtsCraftsPaper($subject)
            || subjectIsMusicPaper($subject)
        ) {
            continue;
        } else {
            return false;
        }
    }

    return $hasBio && $hasHm;
}

/**
 * Staff labels for science: picking one as অতিরিক্ত makes the other আবশ্যিক.
 *
 * @param list<array<string, mixed>> $candidates
 * @return array<int, string> subject id => Bangla pick label
 */
function scienceBiologyHigherMathFourthPickLabels(array $candidates): array
{
    $labels = [];
    if (!isScienceBiologyHigherMathFourthPair($candidates)) {
        return $labels;
    }
    foreach ($candidates as $subject) {
        $id = (int) ($subject['id'] ?? 0);
        if ($id < 1) {
            continue;
        }
        if (subjectIsBiologyPaper($subject)) {
            $labels[$id] = 'উচ্চতর গণিত আবশ্যিক (অতিরিক্ত: জীববিজ্ঞান বা কৃষি/গার্হস্থ্য)';
        } elseif (subjectIsHigherMathPaper($subject)) {
            $labels[$id] = 'জীববিজ্ঞান আবশ্যিক (অতিরিক্ত: উচ্চতর গণিত বা কৃষি/গার্হস্থ্য)';
        }
    }

    return $labels;
}

/**
 * True when the student picked a roster exclusive optional (কৃষি/গার্হস্থ্য).
 * Those papers are themselves the only allowed চতুর্থ — no second fourth.
 *
 * @param array<string, int> $choiceMap
 */
function choiceMapHasExclusiveOptionalElective(array $choiceMap): bool
{
    $fourthGroup = fourthSubjectChoiceGroupName();
    foreach ($choiceMap as $group => $subjectId) {
        $group = subjectChoiceGroup($group);
        if ($group === '' || $group === $fourthGroup) {
            continue;
        }
        if ((int) $subjectId > 0) {
            return true;
        }
    }

    return false;
}

/**
 * @param list<array<string, mixed>> $subjects
 */
function fourthPickIsStreamSignal(array $subjects, int $subjectId): bool
{
    if ($subjectId < 1) {
        return false;
    }
    $stream = secondaryRosterStream($subjects);
    foreach ($subjects as $subject) {
        if (!is_array($subject) || (int) ($subject['id'] ?? 0) !== $subjectId) {
            continue;
        }
        if ($stream === 'science') {
            return subjectIsBiologyPaper($subject) || subjectIsHigherMathPaper($subject);
        }
        if ($stream === 'humanities') {
            return subjectIsCivicsPaper($subject) || subjectIsEconomicsPaper($subject);
        }

        return false;
    }

    return false;
}

/**
 * Curriculum papers that can leave the sheet when কৃষি/গার্হস্থ্য is the sole fourth.
 * Science: Biology or Higher Math (which one depends on the আবশ্যিক pick).
 * Humanities: Economics.
 */
function subjectIsCurriculumFourthAlternate(array $subject): bool
{
    if (subjectIsAgriculturePaper($subject) || subjectIsHomeSciencePaper($subject)) {
        return false;
    }

    return subjectIsHigherMathPaper($subject)
        || subjectIsBiologyPaper($subject)
        || subjectIsEconomicsPaper($subject);
}

/**
 * True when this curriculum paper leaves the marksheet because কৃষি/গার্হস্থ্য
 * already fills the single অতিরিক্ত slot.
 *
 * Science rule:
 * - জীববিজ্ঞান আবশ্যিক (default, or fourth pick = Higher Math) → Higher Math leaves
 * - উচ্চতর গণিত আবশ্যিক (fourth pick = Biology) → Biology leaves
 *
 * Humanities: Economics always leaves when agri/home is chosen.
 */
function subjectDisplacedByExclusiveElectiveFourth(array $subject, array $choiceMap): bool
{
    if (!choiceMapHasExclusiveOptionalElective($choiceMap)) {
        return false;
    }
    $fourthPick = (int) ($choiceMap[fourthSubjectChoiceGroupName()] ?? 0);
    $id = (int) ($subject['id'] ?? 0);
    if (subjectIsEconomicsPaper($subject)) {
        // Empty fourth signal means Civics is the group subject, so Economics leaves.
        // A Civics fourth signal means Economics is the group subject and stays.
        return $fourthPick < 1;
    }
    if (subjectIsCivicsPaper($subject)) {
        // Civics leaves only when it is the group-signal and another paper is the additional subject.
        return $fourthPick === $id;
    }
    if ($id < 1) {
        return false;
    }
    if (subjectIsBiologyPaper($subject)) {
        // Biology was the অতিরিক্ত candidate → HM is আবশ্যিক; the other additional replaces Biology.
        return $fourthPick === $id;
    }
    if (subjectIsHigherMathPaper($subject)) {
        // Default Bio আবশ্যিক, or HM was the অতিরিক্ত candidate → HM leaves.
        // Stays only when fourth pick points at another paper (Biology).
        return $fourthPick < 1 || $fourthPick === $id;
    }

    return false;
}

/**
 * @param array<string, int> $choiceMap
 */
function subjectChoiceMapFourthIsCivics(array $choiceMap, int $fourthPick): bool
{
    return $fourthPick > 0 && (int) ($choiceMap[fourthSubjectChoiceGroupName()] ?? 0) === $fourthPick;
}

/**
 * Civics displacement needs the roster id. The choice map stores that id when Civics is the signal.
 *
 * @param array<string, int> $choiceMap
 * @param array<string, mixed> $subject
 */
function subjectChoicePointsAt(array $choiceMap, array $subject, string $kind): bool
{
    $fourthPick = (int) ($choiceMap[fourthSubjectChoiceGroupName()] ?? 0);
    if ($fourthPick < 1) {
        return false;
    }
    if ($kind === 'civics' && subjectIsCivicsPaper($subject)) {
        return $fourthPick === (int) ($subject['id'] ?? 0);
    }

    return false;
}

/**
 * Additional papers stay off the sheet unless they are this student's single additional subject.
 *
 * @param list<array<string, mixed>> $subjects
 * @param array<string, int> $choiceMap
 */
function subjectLeavesSecondarySheet(array $subject, array $subjects, array $choiceMap): bool
{
    if (subjectDisplacedByExclusiveElectiveFourth($subject, $choiceMap)) {
        return true;
    }
    $stream = secondaryRosterStream($subjects);
    if ($stream === '') {
        return false;
    }
    $id = (int) ($subject['id'] ?? 0);
    $fourthId = resolveEffectiveFourthSubjectId($subjects, $choiceMap);
    if ($stream === 'humanities' && subjectIsCivicsPaper($subject)) {
        $fourthPick = (int) ($choiceMap[fourthSubjectChoiceGroupName()] ?? 0);
        $economicsIsGroup = $fourthPick > 0 && subjectIdIsCivics($subjects, $fourthPick);
        if ($economicsIsGroup && $fourthId !== $id) {
            return true;
        }
    }
    if ($stream === 'business' && (
        subjectIsGeographyPaper($subject) || subjectIsBangladeshGlobalStudiesPaper($subject)
    )) {
        return $fourthId !== $id;
    }
    if (
        subjectIsComputerStudiesPaper($subject)
        || subjectIsArtsCraftsPaper($subject)
        || subjectIsMusicPaper($subject)
    ) {
        return $fourthId !== $id;
    }

    return false;
}

/**
 * @param list<array<string, mixed>> $subjects
 */
function subjectIdIsCivics(array $subjects, int $subjectId): bool
{
    foreach ($subjects as $subject) {
        if (is_array($subject) && (int) ($subject['id'] ?? 0) === $subjectId) {
            return subjectIsCivicsPaper($subject);
        }
    }

    return false;
}

/** True when a চতুর্থ pick id is the science Biology or Higher Math paper. */
function isScienceBiologyOrHigherMathSubjectId(array $subjects, int $subjectId): bool
{
    if ($subjectId < 1) {
        return false;
    }
    foreach ($subjects as $subject) {
        if (!is_array($subject) || (int) ($subject['id'] ?? 0) !== $subjectId) {
            continue;
        }

        return subjectIsBiologyPaper($subject) || subjectIsHigherMathPaper($subject);
    }

    return false;
}

/**
 * Resolve which class_subject id is this student's চতুর্থ বিষয়.
 * Exclusive optional electives (কৃষি/গার্হস্থ্য) win over a separate চতুর্থ pick
 * (legacy rows); new saves reject having both.
 *
 * @param list<array<string, mixed>> $subjects
 * @param array<string, int> $choiceMap
 */
function resolveStudentFourthSubjectId(array $subjects, array $choiceMap): ?int
{
    $fourthGroup = fourthSubjectChoiceGroupName();
    $additionalId = (int) ($choiceMap[secondaryAdditionalChoiceGroupName()] ?? 0);
    if ($additionalId > 0) {
        foreach ($subjects as $subject) {
            if (is_array($subject) && (int) ($subject['id'] ?? 0) === $additionalId) {
                return $additionalId;
            }
        }
    }
    foreach ($subjects as $subject) {
        if (!is_array($subject)) {
            continue;
        }
        $group = subjectChoiceGroup($subject['choice_group'] ?? '');
        if ($group === '' || $group === $fourthGroup) {
            continue;
        }
        $id = (int) ($subject['id'] ?? 0);
        $chosenHere = $id > 0 && (int) ($choiceMap[$group] ?? 0) === $id;
        $countsAsFourth = (int) ($subject['is_optional'] ?? 0) === 1
            || $group === secondaryAdditionalChoiceGroupName();
        if ($chosenHere && $countsAsFourth) {
            return $id;
        }
    }
    $picked = (int) ($choiceMap[$fourthGroup] ?? 0);
    if ($picked > 0) {
        foreach ($subjects as $subject) {
            if ((int) ($subject['id'] ?? 0) === $picked) {
                return $picked;
            }
        }
    }

    return null;
}

/**
 * Effective চতুর্থ id for GPA: student pick / agri, else at most one curriculum optional
 * (prefers Higher Math, then Economics) so multiple is_optional ticks cannot stack bonuses.
 *
 * @param list<array<string, mixed>> $subjects
 * @param array<string, int> $choiceMap
 */
function resolveEffectiveFourthSubjectId(array $subjects, array $choiceMap): ?int
{
    $resolved = resolveStudentFourthSubjectId($subjects, $choiceMap);
    if ($resolved !== null) {
        return $resolved;
    }
    $optionals = [];
    foreach ($subjects as $subject) {
        if (!is_array($subject) || (int) ($subject['is_optional'] ?? 0) !== 1) {
            continue;
        }
        $id = (int) ($subject['id'] ?? 0);
        if ($id > 0) {
            $optionals[] = $subject;
        }
    }
    if ($optionals === []) {
        return null;
    }
    if (count($optionals) === 1) {
        return (int) $optionals[0]['id'];
    }
    foreach ($optionals as $subject) {
        if (subjectIsHigherMathPaper($subject)) {
            return (int) $subject['id'];
        }
    }
    foreach ($optionals as $subject) {
        if (subjectIsEconomicsPaper($subject)) {
            return (int) $subject['id'];
        }
    }

    return (int) $optionals[0]['id'];
}

/** When a fourth pick is known, only that paper is optional; otherwise use curriculum is_optional. */
function subjectIsOptionalForStudent(array $subject, ?int $resolvedFourthId): bool
{
    $id = (int) ($subject['id'] ?? 0);
    if ($resolvedFourthId !== null && $resolvedFourthId > 0) {
        return $id === $resolvedFourthId;
    }

    return (int) ($subject['is_optional'] ?? 0) === 1;
}

/**
 * True when the student has both an exclusive optional elective (কৃষি/গার্হস্থ্য)
 * and a separate চতুর্থ pick that cannot coexist.
 *
 * Science Biology/Higher Math fourth picks are kept with agri/home: they mark which
 * science paper is আবশ্যিক while agri/home is the actual অতিরিক্ত.
 *
 * @param list<array<string, mixed>> $subjects
 * @param array<string, int> $choiceMap
 */
function studentFourthPickConflictsWithElective(array $subjects, array $choiceMap): bool
{
    $fourthGroup = fourthSubjectChoiceGroupName();
    $fourthPick = (int) ($choiceMap[$fourthGroup] ?? 0);
    if ($fourthPick < 1 || !choiceMapHasExclusiveOptionalElective($choiceMap)) {
        return false;
    }
    if (fourthPickIsStreamSignal($subjects, $fourthPick)) {
        return false;
    }

    return true;
}

function subjectReligionFromName(array $subject): string
{
    $name = subjectNameHaystack($subject);
    if ($name === '') {
        return '';
    }
    $keywords = [
        'Islam' => ['ইসলাম', 'islam'],
        'Hindu' => ['হিন্দু', 'hindu'],
        'Buddhist' => ['বৌদ্ধ', 'buddh'],
        'Christian' => ['খ্রিস্ট', 'খ্রিষ্ট', 'christian'],
    ];
    $matched = '';
    foreach ($keywords as $religion => $needles) {
        foreach ($needles as $needle) {
            if (!str_contains($name, $needle) || !subjectNameCarriesReligion($name, $needle)) {
                continue;
            }
            if ($matched !== '' && $matched !== $religion) {
                return '';
            }
            $matched = $religion;
            break;
        }
    }

    return $matched;
}

function subjectNameCarriesReligion(string $name, string $keyword): bool
{
    foreach (['ধর্ম', 'শিক্ষা', 'religion', 'education', 'moral', 'নৈতিক', 'studies'] as $marker) {
        if (str_contains($name, $marker)) {
            return true;
        }
    }
    $rest = str_replace($keyword, '', $name);
    $rest = preg_replace('/[^\p{L}\p{N}]+/u', '', $rest) ?? $rest;

    return $rest === '';
}

/**
 * Islam, Hindu, Buddhist, and Christian papers follow the student's religion
 * when the subject name says so.
 *
 * @param list<array<string, mixed>> $subjects
 * @return list<array<string, mixed>>
 */
function assignReligionSubjects(array $subjects): array
{
    foreach ($subjects as $index => $subject) {
        if (!is_array($subject)) {
            continue;
        }
        $subjects[$index]['audience_religion'] = subjectReligionFromName($subject);
    }

    return $subjects;
}

/**
 * Pair exactly one left elective with exactly one right elective under a shared choice group.
 *
 * @param list<array<string, mixed>> $subjects
 * @param callable(array): bool $isLeft
 * @param callable(array): bool $isRight
 * @return list<array<string, mixed>>
 */
function pairNamedElectiveSubjects(array $subjects, callable $isLeft, callable $isRight, string $defaultGroup): array
{
    $left = [];
    $right = [];
    foreach ($subjects as $index => $subject) {
        if (!is_array($subject)) {
            continue;
        }
        $leftHit = (bool) $isLeft($subject);
        $rightHit = (bool) $isRight($subject);
        if ($leftHit && !$rightHit) {
            $left[] = $index;
        } elseif ($rightHit && !$leftHit) {
            $right[] = $index;
        }
    }
    if (count($left) !== 1 || count($right) !== 1) {
        return $subjects;
    }
    $groupLeft = subjectChoiceGroup($subjects[$left[0]]['choice_group'] ?? '');
    $groupRight = subjectChoiceGroup($subjects[$right[0]]['choice_group'] ?? '');
    if ($groupLeft !== '' && $groupRight !== '' && $groupLeft !== $groupRight) {
        return $subjects;
    }
    $group = $groupLeft !== '' ? $groupLeft : ($groupRight !== '' ? $groupRight : $defaultGroup);
    $subjects[$left[0]]['choice_group'] = $group;
    $subjects[$right[0]]['choice_group'] = $group;

    return $subjects;
}

/**
 * Agriculture and home science in the same class are one choice, even when
 * nobody typed a shared group name.
 *
 * @param list<array<string, mixed>> $subjects
 * @return list<array<string, mixed>>
 */
function pairAgricultureHomeScienceSubjects(array $subjects): array
{
    return pairNamedElectiveSubjects(
        $subjects,
        'subjectIsAgriculturePaper',
        'subjectIsHomeSciencePaper',
        'কৃষি-গার্হস্থ্য'
    );
}

/** Auto group name previously used when Biology and Higher Math were treated as exclusive. */
function biologyHigherMathExclusiveGroupName(): string
{
    return 'জীববিজ্ঞান-উচ্চতর গণিত';
}

/**
 * Drop the old exclusive Biology/Higher Math group so both papers stay on every Science sheet.
 *
 * @param list<array<string, mixed>> $subjects
 * @return list<array<string, mixed>>
 */
function clearBiologyHigherMathExclusiveGroup(array $subjects): array
{
    $legacy = biologyHigherMathExclusiveGroupName();
    foreach ($subjects as $index => $subject) {
        if (!is_array($subject)) {
            continue;
        }
        if (subjectChoiceGroup($subject['choice_group'] ?? '') !== $legacy) {
            continue;
        }
        if (subjectIsBiologyPaper($subject) || subjectIsHigherMathPaper($subject)) {
            $subjects[$index]['choice_group'] = '';
        }
    }

    return $subjects;
}

/**
 * Biology and higher mathematics are NOT exclusive in Bangladesh SSC practice:
 * schools usually teach both (one often marked চতুর্থ বিষয়). Do not auto-pair them
 * into a pick-one roster group. Kept for rare manual choice_group repairs only.
 *
 * @param list<array<string, mixed>> $subjects
 * @return list<array<string, mixed>>
 */
function pairBiologyHigherMathSubjects(array $subjects): array
{
    return pairNamedElectiveSubjects(
        $subjects,
        'subjectIsBiologyPaper',
        'subjectIsHigherMathPaper',
        biologyHigherMathExclusiveGroupName()
    );
}

/**
 * Built-in exclusive electives used by mark entry: agriculture vs home science only.
 * (Science Biology / Higher Math stay on every student's sheet unless staff set a manual group.)
 *
 * @param list<array<string, mixed>> $subjects
 * @return list<array<string, mixed>>
 */
function pairElectiveSubjectChoices(array $subjects): array
{
    return pairAgricultureHomeScienceSubjects(clearBiologyHigherMathExclusiveGroup($subjects));
}

/**
 * Persist runtime agri/home pairing and clear legacy bio/higher-math exclusive groups in DB.
 *
 * @return array{paired: int, cleared: int}
 */
function syncRuntimeSubjectRosterGroups(PDO $db, int $classId, int $sectionId): array
{
    $empty = ['paired' => 0, 'cleared' => 0];
    if (
        $classId < 1
        || !tableExists($db, 'class_subjects')
        || !columnExists($db, 'class_subjects', 'choice_group')
    ) {
        return $empty;
    }
    $raw = fetchRows(
        $db,
        'SELECT id, subject_name, subject_name_ban, choice_group
         FROM class_subjects
         WHERE class_id = :class_id AND section_id = :section_id
         ORDER BY sort_order ASC, id ASC',
        ['class_id' => $classId, 'section_id' => $sectionId]
    );
    if ($raw === []) {
        return $empty;
    }
    $paired = pairElectiveSubjectChoices(assignReligionSubjects($raw));
    $byId = [];
    foreach ($raw as $row) {
        if (is_array($row)) {
            $byId[(int) ($row['id'] ?? 0)] = $row;
        }
    }
    $update = $db->prepare(
        'UPDATE class_subjects SET choice_group = :choice_group WHERE id = :id'
    );
    $pairedCount = 0;
    $clearedCount = 0;
    foreach ($paired as $subject) {
        if (!is_array($subject)) {
            continue;
        }
        $id = (int) ($subject['id'] ?? 0);
        if ($id < 1 || !isset($byId[$id])) {
            continue;
        }
        $newGroup = subjectChoiceGroup($subject['choice_group'] ?? '');
        $oldGroup = subjectChoiceGroup($byId[$id]['choice_group'] ?? '');
        if ($newGroup === $oldGroup) {
            continue;
        }
        $update->execute([
            'id' => $id,
            'choice_group' => $newGroup !== '' ? $newGroup : null,
        ]);
        if ($oldGroup === biologyHigherMathExclusiveGroupName() && $newGroup === '') {
            $clearedCount++;
        } elseif ($newGroup !== '' && $oldGroup === '') {
            $pairedCount++;
        } elseif ($newGroup !== $oldGroup) {
            $pairedCount++;
        }
    }

    return ['paired' => $pairedCount, 'cleared' => $clearedCount];
}

/**
 * A paper with a religion is only for students of that religion.
 * A paper in a choice group is only for the student who picked that paper.
 */
/**
 * @param array<string, int>|null $choiceMap full student choice map (optional; enables one-fourth sheet rules)
 */
function subjectAppliesToStudent(
    array $subject,
    string $studentReligion,
    ?int $chosenSubjectId,
    ?int $subjectId = null,
    ?array $choiceMap = null,
    ?array $rosterSubjects = null
): bool {
    $id = $subjectId ?? (int) ($subject['id'] ?? 0);
    $audience = subjectAudienceReligion($subject['audience_religion'] ?? '');
    if ($audience !== '' && strcasecmp($audience, trim($studentReligion)) !== 0) {
        return false;
    }
    if ($choiceMap !== null && $rosterSubjects !== null && subjectLeavesSecondarySheet($subject, $rosterSubjects, $choiceMap)) {
        return false;
    }
    if (
        $choiceMap !== null
        && $rosterSubjects === null
        && subjectDisplacedByExclusiveElectiveFourth($subject, $choiceMap)
    ) {
        // কৃষি/গার্হস্থ্য fills অতিরিক্ত — drop the displaced science/humanities alternate.
        return false;
    }
    $group = subjectChoiceGroup($subject['choice_group'] ?? '');
    if ($group === '') {
        return true;
    }

    return $chosenSubjectId !== null && $chosenSubjectId === $id && $id > 0;
}

function subjectRosterNotice(array $subject): string
{
    $parts = [];
    $audience = subjectAudienceReligion($subject['audience_religion'] ?? '');
    if ($audience !== '') {
        $parts[] = 'শুধু ' . subjectAudienceLabel($audience) . ' ধর্মের শিক্ষার্থী';
    }
    $group = subjectChoiceGroup($subject['choice_group'] ?? '');
    if ($group !== '') {
        $parts[] = '«' . $group . '» দল থেকে যাঁরা এই বিষয় নিয়েছেন';
    }
    if ($parts === []) {
        return '';
    }

    return 'এই তালিকায় ' . implode(' এবং ', $parts) . '।';
}

/** Stable identity for built-in electives / fourth papers used when remapping after class moves. */
function subjectElectiveIdentity(array $subject): string
{
    if (subjectIsAgriculturePaper($subject) && !subjectIsHomeSciencePaper($subject)) {
        return 'agriculture';
    }
    if (subjectIsHomeSciencePaper($subject) && !subjectIsAgriculturePaper($subject)) {
        return 'home_science';
    }
    if (subjectIsBiologyPaper($subject) && !subjectIsHigherMathPaper($subject)) {
        return 'biology';
    }
    if (subjectIsHigherMathPaper($subject) && !subjectIsBiologyPaper($subject)) {
        return 'higher_math';
    }
    if (subjectIsHistoryPaper($subject)) {
        return 'history';
    }
    if (subjectIsGeographyPaper($subject)) {
        return 'geography';
    }
    if (subjectIsCivicsPaper($subject)) {
        return 'civics';
    }
    if (subjectIsEconomicsPaper($subject)) {
        return 'economics';
    }

    return '';
}

/**
 * Find the matching elective paper in a new class/section curriculum.
 *
 * @param list<array<string, mixed>> $newSubjects
 */
function findRemappedSubjectChoice(array $oldSubject, array $newSubjects): ?array
{
    $identity = subjectElectiveIdentity($oldSubject);
    if ($identity !== '') {
        foreach ($newSubjects as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }
            if (subjectElectiveIdentity($candidate) === $identity) {
                return $candidate;
            }
        }
    }

    $oldGroup = subjectChoiceGroup($oldSubject['choice_group'] ?? '');
    $oldHay = subjectNameHaystack($oldSubject);
    if ($oldHay === '') {
        return null;
    }
    foreach ($newSubjects as $candidate) {
        if (!is_array($candidate)) {
            continue;
        }
        $newGroup = subjectChoiceGroup($candidate['choice_group'] ?? '');
        if ($newGroup === '') {
            continue;
        }
        $newHay = subjectNameHaystack($candidate);
        if ($newHay === '') {
            continue;
        }
        $nameHit = $oldHay === $newHay || str_contains($newHay, $oldHay) || str_contains($oldHay, $newHay);
        if (!$nameHit) {
            continue;
        }
        if ($oldGroup === '' || $oldGroup === $newGroup) {
            return $candidate;
        }
    }

    return null;
}

/**
 * When a student changes class, section, or session, remap elective choices onto
 * the new curriculum (by paper identity/name). Drop choices that no longer fit.
 *
 * @param array<string, mixed> $from
 * @param array<string, mixed> $to
 * @return array{changed: bool, remapped: int, dropped: int}
 */
function reconcileStudentSubjectChoicesAfterPlacementChange(PDO $db, int $studentId, array $from, array $to): array
{
    $empty = ['changed' => false, 'remapped' => 0, 'dropped' => 0];
    if ($studentId < 1 || !tableExists($db, 'student_subject_choices') || !tableExists($db, 'class_subjects')) {
        return $empty;
    }

    $fromClass = (int) ($from['cls'] ?? 0);
    $fromSection = (int) ($from['sections'] ?? 0);
    $fromSession = trim((string) ($from['session_year'] ?? ''));
    $toClass = (int) ($to['cls'] ?? 0);
    $toSection = (int) ($to['sections'] ?? 0);
    $toSession = trim((string) ($to['session_year'] ?? ''));

    if ($toClass < 1 || $toSession === '') {
        return $empty;
    }
    if ($fromClass === $toClass && $fromSection === $toSection && $fromSession === $toSession) {
        return $empty;
    }
    if ($fromSession === '') {
        $fromSession = $toSession;
    }

    $oldChoices = fetchRows(
        $db,
        'SELECT choice_group, class_subject_id
         FROM student_subject_choices
         WHERE student_id = :student_id AND session_year = :session_year',
        ['student_id' => $studentId, 'session_year' => $fromSession]
    );
    $newSubjects = classSubjects($db, $toClass, $toSection);
    $fourthGroupName = fourthSubjectChoiceGroupName();
    $validElectiveIds = [];
    foreach ($newSubjects as $subject) {
        if (subjectChoiceGroup($subject['choice_group'] ?? '') !== '') {
            $validElectiveIds[(int) ($subject['id'] ?? 0)] = true;
        }
        if (subjectCanBeFourthPaper($subject)) {
            $validElectiveIds[(int) ($subject['id'] ?? 0)] = true;
        }
    }

    $save = $db->prepare(
        'INSERT INTO student_subject_choices (student_id, session_year, choice_group, class_subject_id)
         VALUES (:student_id, :session_year, :choice_group, :class_subject_id)
         ON DUPLICATE KEY UPDATE class_subject_id = VALUES(class_subject_id)'
    );
    $clear = $db->prepare(
        'DELETE FROM student_subject_choices
         WHERE student_id = :student_id AND session_year = :session_year AND choice_group = :choice_group'
    );

    $remapped = 0;
    $dropped = 0;
    $keptGroups = [];

    foreach ($oldChoices as $choice) {
        $oldGroup = subjectChoiceGroup($choice['choice_group'] ?? '');
        $oldSubjectId = (int) ($choice['class_subject_id'] ?? 0);
        if ($oldGroup === '' || $oldSubjectId < 1) {
            continue;
        }
        $isFourthPick = $oldGroup === $fourthGroupName;
        $oldRows = fetchRows(
            $db,
            'SELECT * FROM class_subjects WHERE id = :id LIMIT 1',
            ['id' => $oldSubjectId]
        );
        $oldSubject = $oldRows[0] ?? null;
        if (!is_array($oldSubject)) {
            $oldSubject = [
                'id' => $oldSubjectId,
                'subject_name' => '',
                'subject_name_ban' => '',
                'choice_group' => $oldGroup,
            ];
        } else {
            $oldSubject = pairElectiveSubjectChoices(assignReligionSubjects([$oldSubject]))[0] ?? $oldSubject;
        }

        $target = findRemappedSubjectChoice($oldSubject, $newSubjects);
        if ($target === null || ($isFourthPick && !subjectCanBeFourthPaper($target))) {
            $dropped++;
            if ($fromSession === $toSession) {
                $clear->execute([
                    'student_id' => $studentId,
                    'session_year' => $fromSession,
                    'choice_group' => $oldGroup,
                ]);
            }
            continue;
        }

        $newSubjectId = (int) ($target['id'] ?? 0);
        $newGroup = $isFourthPick
            ? $fourthGroupName
            : subjectChoiceGroup($target['choice_group'] ?? '');
        if ($newGroup === '' || $newSubjectId < 1) {
            $dropped++;
            if ($fromSession === $toSession) {
                $clear->execute([
                    'student_id' => $studentId,
                    'session_year' => $fromSession,
                    'choice_group' => $oldGroup,
                ]);
            }
            continue;
        }

        if ($fromSession === $toSession && $oldGroup !== $newGroup) {
            $clear->execute([
                'student_id' => $studentId,
                'session_year' => $fromSession,
                'choice_group' => $oldGroup,
            ]);
        }

        $save->execute([
            'student_id' => $studentId,
            'session_year' => $toSession,
            'choice_group' => $newGroup,
            'class_subject_id' => $newSubjectId,
        ]);
        $keptGroups[$newGroup] = true;
        $remapped++;
    }

    if ($fromSession === $toSession) {
        $current = fetchRows(
            $db,
            'SELECT choice_group, class_subject_id
             FROM student_subject_choices
             WHERE student_id = :student_id AND session_year = :session_year',
            ['student_id' => $studentId, 'session_year' => $toSession]
        );
        foreach ($current as $row) {
            $group = subjectChoiceGroup($row['choice_group'] ?? '');
            $subjectId = (int) ($row['class_subject_id'] ?? 0);
            if ($group === '' || isset($validElectiveIds[$subjectId])) {
                continue;
            }
            $clear->execute([
                'student_id' => $studentId,
                'session_year' => $toSession,
                'choice_group' => $group,
            ]);
            if (!isset($keptGroups[$group])) {
                $dropped++;
            }
        }
    }

    return [
        'changed' => $remapped > 0 || $dropped > 0 || $fromSession !== $toSession,
        'remapped' => $remapped,
        'dropped' => $dropped,
    ];
}

/**
 * Rewrite orphaned Biology/Higher Math exclusive choices into the চতুর্থ বিষয় group.
 *
 * @return int number of student choice rows migrated
 */
function migrateLegacyBiologyHigherMathChoices(PDO $db, int $classId, int $sectionId): int
{
    if ($classId < 1 || !tableExists($db, 'student_subject_choices') || !tableExists($db, 'class_subjects')) {
        return 0;
    }
    $legacy = biologyHigherMathExclusiveGroupName();
    $fourth = fourthSubjectChoiceGroupName();
    $subjects = fetchRows(
        $db,
        'SELECT id, subject_name, subject_name_ban, choice_group
         FROM class_subjects
         WHERE class_id = :class_id AND section_id = :section_id',
        ['class_id' => $classId, 'section_id' => $sectionId]
    );
    $candidateIds = [];
    foreach ($subjects as $subject) {
        if (!is_array($subject)) {
            continue;
        }
        $id = (int) ($subject['id'] ?? 0);
        if ($id < 1) {
            continue;
        }
        if (
            subjectChoiceGroup($subject['choice_group'] ?? '') === $legacy
            || subjectIsBiologyPaper($subject)
            || subjectIsHigherMathPaper($subject)
        ) {
            $candidateIds[$id] = true;
        }
    }
    if ($candidateIds === []) {
        return 0;
    }
    $placeholders = implode(',', array_fill(0, count($candidateIds), '?'));
    $ids = array_keys($candidateIds);
    $rows = fetchRows(
        $db,
        "SELECT id, student_id, session_year, class_subject_id
         FROM student_subject_choices
         WHERE choice_group = ? AND class_subject_id IN ($placeholders)",
        array_merge([$legacy], $ids)
    );
    if ($rows === []) {
        return 0;
    }
    $save = $db->prepare(
        'INSERT INTO student_subject_choices (student_id, session_year, choice_group, class_subject_id)
         VALUES (:student_id, :session_year, :choice_group, :class_subject_id)
         ON DUPLICATE KEY UPDATE class_subject_id = VALUES(class_subject_id)'
    );
    $clear = $db->prepare('DELETE FROM student_subject_choices WHERE id = :id');
    $migrated = 0;
    foreach ($rows as $row) {
        $studentId = (int) ($row['student_id'] ?? 0);
        $subjectId = (int) ($row['class_subject_id'] ?? 0);
        $session = trim((string) ($row['session_year'] ?? ''));
        $rowId = (int) ($row['id'] ?? 0);
        if ($studentId < 1 || $subjectId < 1 || $session === '' || $rowId < 1) {
            continue;
        }
        $save->execute([
            'student_id' => $studentId,
            'session_year' => $session,
            'choice_group' => $fourth,
            'class_subject_id' => $subjectId,
        ]);
        $clear->execute(['id' => $rowId]);
        $migrated++;
    }

    return $migrated;
}

/**
 * Keep at most one curriculum-level চতুর্থ (is_optional) outside exclusive electives.
 *
 * @return int number of papers cleared
 */
function clearOtherCurriculumFourthFlags(PDO $db, int $classId, int $sectionId, int $keepSubjectId): int
{
    if ($classId < 1 || $keepSubjectId < 1 || !tableExists($db, 'class_subjects')) {
        return 0;
    }
    $rows = fetchRows(
        $db,
        'SELECT id, subject_name, subject_name_ban, choice_group, is_optional
         FROM class_subjects
         WHERE class_id = :class_id AND section_id = :section_id AND id <> :keep_id AND is_optional = 1',
        ['class_id' => $classId, 'section_id' => $sectionId, 'keep_id' => $keepSubjectId]
    );
    if ($rows === []) {
        return 0;
    }
    $clear = $db->prepare('UPDATE class_subjects SET is_optional = 0 WHERE id = :id');
    $cleared = 0;
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        // Exclusive agri/home papers may both be optional in the curriculum; leave them alone.
        if (subjectIsAgriculturePaper($row) || subjectIsHomeSciencePaper($row)) {
            continue;
        }
        $clear->execute(['id' => (int) $row['id']]);
        $cleared++;
    }

    return $cleared;
}

function subjectChoiceLifecycleNotice(int $remapped, int $dropped): string
{
    $count = static function (int $value): string {
        $text = (string) $value;

        return function_exists('bnDigits') ? bnDigits($text) : $text;
    };
    $parts = [];
    if ($remapped > 0) {
        $parts[] = $count($remapped) . 'টি বিষয় পছন্দ নতুন শ্রেণী/শাখায় মিলিয়ে নেওয়া হয়েছে';
    }
    if ($dropped > 0) {
        $parts[] = $count($dropped) . 'টি পছন্দ নতুন তালিকায় না থাকায় মুছেছে—প্রয়োজনে বিষয় নির্ধারণ আবার করুন';
    }
    if ($parts === []) {
        return 'নতুন শ্রেণী/শাখায় বিষয় নির্ধারণ প্রয়োজন হলে Subjects পেইজের বিষয় নির্ধারণ লিংক দেখুন।';
    }

    return implode('। ', $parts) . '।';
}
