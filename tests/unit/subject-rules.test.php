<?php
declare(strict_types=1);

require_once __DIR__ . '/../../shared/subject-rules.php';

$failures = [];
$check = static function (string $label, mixed $actual, mixed $expected) use (&$failures): void {
    if ($actual !== $expected) {
        $failures[] = $label . ': got ' . var_export($actual, true) . ', expected ' . var_export($expected, true);
    }
};

$next = 1;
$off = static function (string $name, string $type, string $group = '', string $religion = '') use (&$next): array {
    return ['id' => $next++, 'name' => $name, 'rule_type' => $type, 'rule_group' => $group, 'religion' => $religion];
};
// Same subjects get a new id per class, like real class_subjects rows.
$junior = static function () use ($off): array {
    $rows = [];
    foreach (['বাংলা ১ম', 'বাংলা ২য়', 'English 1st', 'English 2nd', 'গণিত', 'বিজ্ঞান', 'বাংলাদেশ ও বিশ্বপরিচয়', 'ICT'] as $n) {
        $rows[] = $off($n, 'compulsory');
    }
    $rows[] = $off('ইসলাম শিক্ষা', 'religion', '', 'Islam');
    $rows[] = $off('হিন্দু ধর্ম শিক্ষা', 'religion', '', 'Hindu');
    $rows[] = $off('কৃষিশিক্ষা', 'pick_one', 'ঐচ্ছিক');
    $rows[] = $off('গার্হস্থ্য বিজ্ঞান', 'pick_one', 'ঐচ্ছিক');
    foreach (['শারীরিক শিক্ষা', 'চারু ও কারুকলা', 'কর্ম ও জীবনমুখী শিক্ষা'] as $n) {
        $rows[] = $off($n, 'continuous');
    }
    return $rows;
};
$senior = static function (string $division) use ($off): array {
    $rows = [];
    foreach (['বাংলা ১ম', 'বাংলা ২য়', 'English 1st', 'English 2nd', 'গণিত', 'ICT'] as $n) {
        $rows[] = $off($n, 'compulsory');
    }
    $rows[] = $off('ইসলাম শিক্ষা', 'religion', '', 'Islam');
    $rows[] = $off('হিন্দু ধর্ম শিক্ষা', 'religion', '', 'Hindu');
    if ($division === 'science') {
        foreach (['বাংলাদেশ ও বিশ্বপরিচয়', 'পদার্থ', 'রসায়ন'] as $n) {
            $rows[] = $off($n, 'compulsory');
        }
        $bio = $off('জীববিজ্ঞান', 'pick_one', 'বিভাগ');
        $hm = $off('উচ্চতর গণিত', 'pick_one', 'বিভাগ');
        $rows[] = $bio;
        $rows[] = $hm;
        $rows[] = array_merge($bio, ['rule_type' => 'fourth', 'rule_group' => '']);
        $rows[] = array_merge($hm, ['rule_type' => 'fourth', 'rule_group' => '']);
    } else {
        foreach (['বিজ্ঞান', 'ইতিহাস', 'ভূগোল'] as $n) {
            $rows[] = $off($n, 'compulsory');
        }
        $rows[] = $off('পৌরনীতি', 'pick_one', 'বিভাগ');
        $rows[] = $off('অর্থনীতি', 'pick_one', 'বিভাগ');
    }
    if ($division !== 'science') {
        // fourth subject offerings must not duplicate a chosen pick; use dedicated rows
    }
    $rows[] = $off('কৃষিশিক্ষা', 'fourth');
    $rows[] = $off('গার্হস্থ্য বিজ্ঞান', 'fourth');
    return $rows;
};
$byName = static function (array $offerings, string $name, string $type = ''): array {
    foreach ($offerings as $o) {
        if ($o['name'] === $name && ($type === '' || $o['rule_type'] === $type)) {
            return $o;
        }
    }
    throw new RuntimeException($name);
};
$asg = static fn (array $o): array => ['id' => $o['id'], 'role' => $o['rule_type'], 'group' => $o['rule_group'], 'name' => $o['name']];

$check('class number', [subjectRuleClassNumber('Six'), subjectRuleClassNumber('Class 10'), subjectRuleClassNumber('Ten'), subjectRuleClassNumber('৮'), subjectRuleClassNumber('Five')], [6, 10, 10, 8, 0]);

// Class 6 student (Islam, Agriculture)
$c6 = $junior();
$cur6 = array_merge(subjectRuleAutoAssignments($c6, 'Islam'), [$asg($byName($c6, 'কৃষিশিক্ষা'))]);
$check('class 6 valid', subjectRuleValidate($c6, $cur6, 'Islam'), []);
$check('class 6 missing optional', count(subjectRuleValidate($c6, subjectRuleAutoAssignments($c6, 'Islam'), 'Islam')) > 0, true);
$both = array_merge($cur6, [$asg($byName($c6, 'গার্হস্থ্য বিজ্ঞান'))]);
$check('two optional rejected', count(subjectRuleValidate($c6, $both, 'Islam')) > 0, true);
$wrongRel = array_merge(array_filter($cur6, static fn ($r) => $r['role'] !== 'religion'), [$asg($byName($c6, 'হিন্দু ধর্ম শিক্ষা'))]);
$check('wrong religion rejected', count(subjectRuleValidate($c6, $wrongRel, 'Islam')) > 0, true);
$dup = array_merge($cur6, [$cur6[0]]);
$check('duplicate rejected', count(subjectRuleValidate($c6, $dup, 'Islam')) > 0, true);

// 6 -> 7: religion and optional kept
$c7 = $junior();
$plan = subjectRulePlanPromotion(['from' => 6, 'passed' => true, 'religion' => 'Islam', 'current' => $cur6], $c7);
$check('6->7 ready', $plan['status'], 'ready');
$check('6->7 class', $plan['target_class'], 7);
$names = array_column($plan['assignments'], 'name');
$check('6->7 keeps agriculture', in_array('কৃষিশিক্ষা', $names, true) && !in_array('গার্হস্থ্য বিজ্ঞান', $names, true), true);
$check('6->7 keeps religion', in_array('ইসলাম শিক্ষা', $names, true), true);
$check('6->7 ids from new class', min(array_column($plan['assignments'], 'id')) >= $c7[0]['id'], true);
$check('6->7 nothing added/removed', [$plan['added'], $plan['removed']], [[], []]);

// 6 -> 7 with no target list
$check('empty target incomplete', subjectRulePlanPromotion(['from' => 6, 'passed' => true, 'religion' => 'Islam', 'current' => $cur6], [])['status'], 'incomplete');

// Failed: same class, new session list
$c6new = $junior();
$fail = subjectRulePlanPromotion(['from' => 6, 'passed' => false, 'religion' => 'Islam', 'current' => $cur6], $c6new);
$check('fail ready', $fail['status'], 'ready');
$check('fail same class', $fail['target_class'], 6);
$check('fail new ids', min(array_column($fail['assignments'], 'id')) >= $c6new[0]['id'], true);

// 8 -> 9: needs picks
$c8 = $junior();
$cur8 = array_merge(subjectRuleAutoAssignments($c8, 'Hindu'), [$asg($byName($c8, 'গার্হস্থ্য বিজ্ঞান'))]);
$sci = $senior('science');
$p = subjectRulePlanPromotion(['from' => 8, 'passed' => true, 'religion' => 'Hindu', 'current' => $cur8], $sci);
$check('8->9 incomplete without picks', $p['status'], 'incomplete');
$p = subjectRulePlanPromotion([
    'from' => 8, 'passed' => true, 'religion' => 'Hindu', 'current' => $cur8,
    'choices' => ['বিভাগ' => $byName($sci, 'জীববিজ্ঞান', 'pick_one')['id']],
    'fourth' => $byName($sci, 'উচ্চতর গণিত', 'fourth')['id'],
], $sci);
$check('8->9 science ready', $p['status'], 'ready');
$check('8->9 hindu religion', in_array('হিন্দু ধর্ম শিক্ষা', array_column($p['assignments'], 'name'), true), true);
$check('8->9 removed continuous', in_array('শারীরিক শিক্ষা', $p['removed'], true), true);
$check('8->9 added physics', in_array('পদার্থ', $p['added'], true), true);
$bad = subjectRulePlanPromotion([
    'from' => 8, 'passed' => true, 'religion' => 'Hindu', 'current' => $cur8,
    'choices' => ['বিভাগ' => $byName($sci, 'জীববিজ্ঞান', 'pick_one')['id']],
    'fourth' => $byName($sci, 'জীববিজ্ঞান', 'fourth')['id'],
], $sci);
$check('same subject as pick and 4th rejected', $bad['status'], 'incomplete');

// Humanities 8 -> 9
$hum = $senior('humanities');
$ph = subjectRulePlanPromotion([
    'from' => 8, 'passed' => true, 'religion' => 'Hindu', 'current' => $cur8,
    'choices' => ['বিভাগ' => $byName($hum, 'পৌরনীতি')['id']],
    'fourth' => $byName($hum, 'কৃষিশিক্ষা', 'fourth')['id'],
], $hum);
$check('8->9 humanities ready', $ph['status'], 'ready');

// 9 -> 10 keeps everything
$sci10 = $senior('science');
$p10 = subjectRulePlanPromotion(['from' => 9, 'passed' => true, 'religion' => 'Hindu', 'current' => $p['assignments']], $sci10);
$check('9->10 ready', $p10['status'], 'ready');
$check('9->10 class', $p10['target_class'], 10);
$check('9->10 same subjects', [$p10['added'], $p10['removed']], [[], []]);
$check('9->10 same names', array_column($p10['assignments'], 'name') === array_column($p10['assignments'], 'name') && count($p10['assignments']) === count($p['assignments']), true);
$k = static function (array $rows): array { $n = array_map(static fn ($r) => $r['role'] . ':' . $r['name'], $rows); sort($n); return $n; };
$check('9->10 identical roles', $k($p10['assignments']), $k($p['assignments']));
// 9 -> 10 into a different division is not carried
$p10b = subjectRulePlanPromotion(['from' => 9, 'passed' => true, 'religion' => 'Hindu', 'current' => $p['assignments']], $hum);
$check('9->10 other division incomplete', $p10b['status'], 'incomplete');

// Class 10 pass is handled by SSC flow
$check('10 pass blocked', subjectRulePlanPromotion(['from' => 10, 'passed' => true, 'religion' => 'Islam', 'current' => []], $sci10)['status'], 'blocked');
$check('10 fail ok', subjectRulePlanPromotion(['from' => 10, 'passed' => false, 'religion' => 'Hindu', 'current' => $p10['assignments']], $senior('science'))['status'], 'ready');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "subject-rules tests passed\n";
