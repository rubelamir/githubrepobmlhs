<?php
declare(strict_types=1);

/**
 * Pure (database-free) rules for class 6-10 subject assignment and promotion.
 *
 * An offering is: ['id' => class_subject_id, 'name' => string, 'rule_type' => compulsory|religion|pick_one|fourth|continuous,
 *                  'rule_group' => string, 'religion' => string]
 * An assignment is: ['id' => class_subject_id, 'role' => rule_type, 'group' => rule_group, 'name' => string]
 */

const SUBJECT_RULE_TYPES = ['compulsory', 'religion', 'pick_one', 'fourth', 'continuous'];

function subjectRuleTypeLabel(string $type): string
{
    return [
        'compulsory' => 'আবশ্যিক',
        'religion' => 'ধর্ম শিক্ষা',
        'pick_one' => 'নির্বাচনী (একটি)',
        'fourth' => '৪র্থ / ঐচ্ছিক বিষয়',
        'continuous' => 'ধারাবাহিক মূল্যায়ন',
    ][$type] ?? $type;
}

function subjectRuleNormalizeName(string $name): string
{
    return preg_replace('/\s+/u', ' ', mb_strtolower(trim($name))) ?? '';
}

/** Class number 6-10 from a class name such as "Six", "Class 7" or "৮". */
function subjectRuleClassNumber(string $className): int
{
    $name = strtr(mb_strtolower(trim($className)), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    foreach (['six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10] as $word => $number) {
        if (str_contains($name, $word)) {
            return $number;
        }
    }
    if (preg_match('/\b(10|[6-9])\b/', $name, $match) === 1) {
        return (int) $match[1];
    }

    return 0;
}

function subjectRuleHasSection(int $classNumber): bool
{
    return $classNumber >= 9;
}

/** Same religion text, or an offering that is open to every religion. */
function subjectRuleReligionMatches(string $offeringReligion, string $studentReligion): bool
{
    $offering = subjectRuleNormalizeName($offeringReligion);

    return $offering === '' || $offering === subjectRuleNormalizeName($studentReligion);
}

/**
 * @param list<array<string,mixed>> $offerings
 * @param list<array<string,mixed>> $assignments
 * @return list<string> Bengali error messages (empty when valid)
 */
function subjectRuleValidate(array $offerings, array $assignments, string $studentReligion): array
{
    $errors = [];
    $byKey = [];
    foreach ($offerings as $offering) {
        $byKey[(int) $offering['id'] . '|' . $offering['rule_type'] . '|' . (string) ($offering['rule_group'] ?? '')] = $offering;
    }

    $seenIds = [];
    $seenNames = [];
    $perGroup = [];
    $religionCount = 0;
    $fourthCount = 0;
    $picked = [];
    foreach ($assignments as $assignment) {
        $id = (int) $assignment['id'];
        $role = (string) $assignment['role'];
        $group = (string) ($assignment['group'] ?? '');
        $key = $id . '|' . $role . '|' . $group;
        if (!isset($byKey[$key])) {
            $errors[] = 'নির্বাচিত বিষয় এই শ্রেণি/বিভাগের তালিকায় নেই' . (($assignment['name'] ?? '') !== '' ? ': ' . $assignment['name'] : '');
            continue;
        }
        $offering = $byKey[$key];
        $name = (string) $offering['name'];
        if (isset($seenIds[$id]) || isset($seenNames[subjectRuleNormalizeName($name)])) {
            $errors[] = 'একই বিষয় দুবার নেওয়া যাবে না: ' . $name;
            continue;
        }
        $seenIds[$id] = true;
        $seenNames[subjectRuleNormalizeName($name)] = true;
        $picked[$key] = true;
        if ($role === 'religion') {
            $religionCount++;
            if (!subjectRuleReligionMatches((string) ($offering['religion'] ?? ''), $studentReligion)) {
                $errors[] = 'শিক্ষার্থীর ধর্ম অনুযায়ী ধর্ম শিক্ষা বিষয় নয়: ' . $name;
            }
        } elseif ($role === 'pick_one') {
            $perGroup[$group] = ($perGroup[$group] ?? 0) + 1;
        } elseif ($role === 'fourth') {
            $fourthCount++;
        }
    }

    foreach ($offerings as $offering) {
        $key = (int) $offering['id'] . '|' . $offering['rule_type'] . '|' . (string) ($offering['rule_group'] ?? '');
        if (in_array($offering['rule_type'], ['compulsory', 'continuous'], true) && !isset($picked[$key]) && !isset($seenIds[(int) $offering['id']])) {
            $errors[] = 'আবশ্যিক বিষয় বাদ পড়েছে: ' . $offering['name'];
        }
    }

    $hasReligionOffering = false;
    $groups = [];
    $hasFourthOffering = false;
    foreach ($offerings as $offering) {
        if ($offering['rule_type'] === 'religion' && subjectRuleReligionMatches((string) ($offering['religion'] ?? ''), $studentReligion)) {
            $hasReligionOffering = true;
        } elseif ($offering['rule_type'] === 'pick_one') {
            $groups[(string) ($offering['rule_group'] ?? '')] = true;
        } elseif ($offering['rule_type'] === 'fourth') {
            $hasFourthOffering = true;
        }
    }
    if ($hasReligionOffering && $religionCount !== 1) {
        $errors[] = 'ধর্ম শিক্ষা নিজ ধর্ম অনুযায়ী একটি বিষয় হতে হবে';
    }
    foreach (array_keys($groups) as $group) {
        if (($perGroup[$group] ?? 0) !== 1) {
            $errors[] = 'নির্বাচনী বিষয়' . ($group !== '' ? ' (' . $group . ')' : '') . ' থেকে ঠিক একটি বাছাই করতে হবে';
        }
    }
    foreach (array_keys($perGroup) as $group) {
        if (!isset($groups[$group])) {
            $errors[] = 'অবৈধ নির্বাচনী গ্রুপ: ' . $group;
        }
    }
    if ($hasFourthOffering && $fourthCount !== 1) {
        $errors[] = '৪র্থ বিষয় ঠিক একটি বাছাই করতে হবে';
    }
    if (!$hasFourthOffering && $fourthCount > 0) {
        $errors[] = 'এই শ্রেণিতে ৪র্থ বিষয় নেই';
    }

    return array_values(array_unique($errors));
}

/** Fixed part of the list: compulsory and continuous subjects, plus the student's single matching religion subject. */
function subjectRuleAutoAssignments(array $offerings, string $studentReligion): array
{
    $result = [];
    $religion = [];
    foreach ($offerings as $offering) {
        $row = ['id' => (int) $offering['id'], 'role' => (string) $offering['rule_type'], 'group' => (string) ($offering['rule_group'] ?? ''), 'name' => (string) $offering['name']];
        if (in_array($offering['rule_type'], ['compulsory', 'continuous'], true)) {
            $result[] = $row;
        } elseif ($offering['rule_type'] === 'religion' && subjectRuleReligionMatches((string) ($offering['religion'] ?? ''), $studentReligion)) {
            $religion[] = $row;
        }
    }
    if (count($religion) === 1) {
        $result[] = $religion[0];
    }

    return $result;
}

/**
 * Promotion plan for one student.
 *
 * @param array{from:int,passed:bool,religion:string,current:list<array<string,mixed>>,choices?:array<string,int>,fourth?:int} $student
 *        choices = pick_one group => class_subject_id, fourth = class_subject_id (used when the student re-picks, i.e. 8 -> 9)
 * @param list<array<string,mixed>> $targetOfferings offerings of the target class/section/session
 * @return array{status:string,reason:string,target_class:int,assignments:list<array<string,mixed>>,added:list<string>,removed:list<string>}
 */
function subjectRulePlanPromotion(array $student, array $targetOfferings): array
{
    $from = (int) $student['from'];
    $passed = (bool) $student['passed'];
    $targetClass = $passed ? $from + 1 : $from;
    $plan = ['status' => 'ready', 'reason' => '', 'target_class' => $targetClass, 'assignments' => [], 'added' => [], 'removed' => []];

    if ($passed && $from >= 10) {
        return ['status' => 'blocked', 'reason' => 'দশম শ্রেণির উত্তীর্ণ শিক্ষার্থী এসএসসি ব্যাচ থেকে সম্পন্ন হবে'] + $plan;
    }
    if ($from < 6 || $from > 10) {
        return ['status' => 'blocked', 'reason' => 'শ্রেণি ৬–১০ এর বাইরে'] + $plan;
    }
    if ($targetOfferings === []) {
        return ['status' => 'incomplete', 'reason' => 'লক্ষ্য শ্রেণি/শিক্ষাবর্ষের বিষয় তালিকা তৈরি হয়নি'] + $plan;
    }

    // 8 -> 9 re-picks; every other transition keeps the previous elective choices.
    $repick = $passed && $from === 8;
    $current = (array) $student['current'];
    $assignments = subjectRuleAutoAssignments($targetOfferings, (string) $student['religion']);

    $carryByName = [];
    foreach ($current as $row) {
        if (in_array($row['role'], ['pick_one', 'fourth'], true)) {
            $carryByName[$row['role'] . '|' . subjectRuleNormalizeName((string) $row['name'])] = true;
        }
    }
    $missing = [];
    $groups = [];
    $hasFourth = false;
    foreach ($targetOfferings as $offering) {
        if ($offering['rule_type'] === 'pick_one') {
            $groups[(string) ($offering['rule_group'] ?? '')][] = $offering;
        } elseif ($offering['rule_type'] === 'fourth') {
            $hasFourth = true;
        }
    }
    $chosenIds = [];
    foreach ($groups as $group => $options) {
        $found = null;
        foreach ($options as $option) {
            if ($repick ? ((int) ($student['choices'][$group] ?? 0) === (int) $option['id']) : isset($carryByName['pick_one|' . subjectRuleNormalizeName((string) $option['name'])])) {
                $found = $option;
                break;
            }
        }
        if ($found === null) {
            $missing[] = 'নির্বাচনী বিষয়' . ($group !== '' ? ' (' . $group . ')' : '');
            continue;
        }
        $chosenIds[(int) $found['id']] = true;
        $assignments[] = ['id' => (int) $found['id'], 'role' => 'pick_one', 'group' => $group, 'name' => (string) $found['name']];
    }
    if ($hasFourth) {
        $found = null;
        foreach ($targetOfferings as $offering) {
            if ($offering['rule_type'] !== 'fourth' || isset($chosenIds[(int) $offering['id']])) {
                continue;
            }
            if ($repick ? ((int) ($student['fourth'] ?? 0) === (int) $offering['id']) : isset($carryByName['fourth|' . subjectRuleNormalizeName((string) $offering['name'])])) {
                $found = $offering;
                break;
            }
        }
        if ($found === null) {
            $missing[] = '৪র্থ বিষয়';
        } else {
            $assignments[] = ['id' => (int) $found['id'], 'role' => 'fourth', 'group' => (string) ($found['rule_group'] ?? ''), 'name' => (string) $found['name']];
        }
    }

    $plan['assignments'] = $assignments;
    $before = [];
    foreach ($current as $row) {
        $before[subjectRuleNormalizeName((string) $row['name'])] = (string) $row['name'];
    }
    $after = [];
    foreach ($assignments as $row) {
        $after[subjectRuleNormalizeName((string) $row['name'])] = (string) $row['name'];
    }
    $plan['added'] = array_values(array_diff_key($after, $before));
    $plan['removed'] = array_values(array_diff_key($before, $after));

    if ($missing !== []) {
        $plan['status'] = 'incomplete';
        $plan['reason'] = 'তথ্য অসম্পূর্ণ: ' . implode(', ', $missing) . ' বাছাই করতে হবে';

        return $plan;
    }
    $errors = subjectRuleValidate($targetOfferings, $assignments, (string) $student['religion']);
    if ($errors !== []) {
        $plan['status'] = 'incomplete';
        $plan['reason'] = implode('; ', $errors);
    }

    return $plan;
}
