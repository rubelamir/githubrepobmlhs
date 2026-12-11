<?php
declare(strict_types=1);

require_once __DIR__ . '/../../shared/school.php';
require_once __DIR__ . '/../../shared/academics.php';

function assertSameValue(string $label, mixed $actual, mixed $expected): void
{
    if ($actual !== $expected) {
        fwrite(STDERR, 'FAIL: ' . $label . ' => ' . var_export($actual, true) . ' (expected ' . var_export($expected, true) . ')' . PHP_EOL);
        exit(1);
    }
}

$ordinary = ['has_mcq' => 1, 'has_cq' => 1, 'has_practical' => 0, 'full_marks' => 100, 'pass_marks' => 33];
$practical = ['has_mcq' => 1, 'has_cq' => 1, 'has_practical' => 1, 'full_marks' => 100, 'pass_marks' => 33];
$cqOnly = ['has_mcq' => 0, 'has_cq' => 1, 'has_practical' => 0, 'full_marks' => 100, 'pass_marks' => 33];

assertSameValue('ordinary rules', subjectComponentRules($ordinary), [
    'mcq' => ['full' => 30.0, 'pass' => 10.0],
    'cq' => ['full' => 70.0, 'pass' => 23.0],
    'practical' => null,
]);
assertSameValue('practical rules', subjectComponentRules($practical), [
    'mcq' => ['full' => 25.0, 'pass' => 8.0],
    'cq' => ['full' => 50.0, 'pass' => 17.0],
    'practical' => ['full' => 25.0, 'pass' => 8.0],
]);
assertSameValue('cq-only keeps subject pass', subjectComponentRules($cqOnly)['cq'], ['full' => 100.0, 'pass' => 33.0]);

$half = ['has_mcq' => 1, 'has_cq' => 1, 'has_practical' => 0, 'full_marks' => 50, 'pass_marks' => 17];
assertSameValue('50-mark paper scales 70/30', subjectComponentRules($half), [
    'mcq' => ['full' => 15.0, 'pass' => 5.0],
    'cq' => ['full' => 35.0, 'pass' => 11.5],
    'practical' => null,
]);
assertSameValue('half paper below CQ pass fails', subjectPaperGrade($half, 15, 11, null), 'F');
assertSameValue('half paper 28+12 is A+', subjectPaperGrade($half, 12, 28, null), 'A+');

assertSameValue('CQ 22 fails', subjectPaperGrade($ordinary, 30, 22, null), 'F');
assertSameValue('MCQ 9 fails', subjectPaperGrade($ordinary, 9, 23, null), 'F');
assertSameValue('both parts fail', subjectPaperGrade($ordinary, 9, 22, null), 'F');
assertSameValue('23+10 is D', subjectPaperGrade($ordinary, 10, 23, null), 'D');
assertSameValue('50+30 is A+', subjectPaperGrade($ordinary, 30, 50, null), 'A+');
assertSameValue('70+9 is A', subjectPaperGrade($ordinary, 30, 49, null), 'A');
assertSameValue('blank MCQ fails', subjectPaperGrade($ordinary, null, 70, null), 'F');

$junior = $ordinary + [
    'combined_mcq_cq_pass' => true,
    'class_name' => 'Six',
    'class_name_ban' => 'ষষ্ঠ',
];
assertSameValue('junior Six uses combined pass', academicClassUsesCombinedMcqCqPass(['class_name' => 'Six', 'class_name_ban' => 'ষষ্ঠ']), true);
assertSameValue('junior Seven uses combined pass', academicClassUsesCombinedMcqCqPass(['class_name' => 'Seven', 'class_name_ban' => 'সপ্তম']), true);
assertSameValue('junior Eight uses combined pass', academicClassUsesCombinedMcqCqPass(['class_name' => 'Eight', 'class_name_ban' => 'অষ্টম']), true);
assertSameValue('Nine keeps separate pass', academicClassUsesCombinedMcqCqPass(['class_name' => 'Nine', 'class_name_ban' => 'নবম']), false);
assertSameValue('Ten keeps separate pass', academicClassUsesCombinedMcqCqPass(['class_name' => 'Ten', 'class_name_ban' => 'দশম']), false);
assertSameValue('junior low CQ still passes on total', subjectPaperGrade($junior, 30, 22, null), 'B');
assertSameValue('junior low MCQ still passes on total', subjectPaperGrade($junior, 9, 24, null), 'D');
assertSameValue('junior total below 33 fails', subjectPaperGrade($junior, 9, 23, null), 'F');
assertSameValue('junior blank MCQ can still pass', subjectPaperGrade($junior, null, 70, null), 'A');
assertSameValue('junior pass summary is combined', subjectPassSummary($junior), 'সম্মিলিত পাস 33/100');

$senior = $ordinary + [
    'combined_mcq_cq_pass' => false,
    'class_name' => 'Nine',
    'class_name_ban' => 'নবম',
];
assertSameValue('nine still fails separate CQ', subjectPaperGrade($senior, 30, 22, null), 'F');
assertSameValue('nine pass summary stays split', subjectPassSummary($senior), 'CQ 23/70, MCQ 10/30');

assertSameValue('practical CQ 16 fails', subjectPaperGrade($practical, 25, 16, 25), 'F');
assertSameValue('practical MCQ 7 fails', subjectPaperGrade($practical, 7, 50, 25), 'F');
assertSameValue('practical 7 fails', subjectPaperGrade($practical, 25, 50, 7), 'F');
assertSameValue('17+8+8 is D', subjectPaperGrade($practical, 8, 17, 8), 'D');
assertSameValue('40+20+20 is A+', subjectPaperGrade($practical, 20, 40, 20), 'A+');

assertSameValue('cq-only 32 is F', subjectPaperGrade($cqOnly, null, 32, null), 'F');
assertSameValue('cq-only 80 is A+', subjectPaperGrade($cqOnly, null, 80, null), 'A+');

$juniorCqOnly = $cqOnly + [
    'combined_mcq_cq_pass' => true,
    'class_name' => 'Six',
    'class_name_ban' => 'ষষ্ঠ',
];
assertSameValue('junior cq-only 32 stays F', subjectPaperGrade($juniorCqOnly, null, 32, null), 'F');
assertSameValue('junior cq-only 33 is D', subjectPaperGrade($juniorCqOnly, null, 33, null), 'D');
assertSameValue('junior cq-only 25 stays F', subjectPaperGrade($juniorCqOnly, null, 25, null), 'F');
assertSameValue('junior cq-only pass summary stays paper pass', subjectPassSummary($juniorCqOnly), 'CQ 33/100');

$mcqOnly = ['has_mcq' => 1, 'has_cq' => 0, 'has_practical' => 0, 'full_marks' => 25, 'pass_marks' => 8];
assertSameValue('mcq-only rules keep paper pass', subjectComponentRules($mcqOnly)['mcq'], ['full' => 25.0, 'pass' => 8.0]);
assertSameValue('mcq-only 7 fails', subjectPaperGrade($mcqOnly, 7, null, null), 'F');
assertSameValue('mcq-only 8 passes as D', subjectPaperGrade($mcqOnly, 8, null, null), 'D');
assertSameValue('mcq-only 20 is A+', subjectPaperGrade($mcqOnly, 20, null, null), 'A+');

$ictLive = normalizeInformationTechnologySubject([
    'subject_name_ban' => 'তথ্যপ্রযুক্তি',
    'subject_name' => 'ICT',
    'has_mcq' => 1,
    'has_cq' => 1,
    'has_practical' => 1,
    'full_marks' => 100,
    'pass_marks' => 33,
    'combined_mcq_cq_pass' => true,
]);
$ictLive['combined_mcq_cq_pass'] = false;
assertSameValue('normalized ICT ignores CQ column', (int) $ictLive['has_cq'], 0);
assertSameValue('ICT MCQ 8 is pass/D', subjectPaperGrade($ictLive, 8, 50, 20), 'D');
assertSameValue('ICT MCQ 7 is F', subjectPaperGrade($ictLive, 7, null, null), 'F');
assertSameValue('ICT MCQ 13 is B', subjectPaperGrade($ictLive, 13, null, null), 'B');

$bands = [
    [80, 'A+'], [79, 'A'], [70, 'A'], [69, 'A-'], [60, 'A-'],
    [59, 'B'], [50, 'B'], [49, 'C'], [40, 'C'], [39, 'D'], [33, 'D'], [32, 'F'],
];
foreach ($bands as [$mark, $grade]) {
    assertSameValue('band ' . $mark, subjectPaperGrade($cqOnly, null, $mark, null), $grade);
    assertSameValue('point ' . $grade . ' ' . $mark, gradePoint($grade), match ($grade) {
        'A+' => 5.0, 'A' => 4.0, 'A-' => 3.5, 'B' => 3.0, 'C' => 2.0, 'D' => 1.0, default => 0.0,
    });
}

assertSameValue('bonus A+', fourthSubjectBonus('A+'), 3.0);
assertSameValue('bonus A', fourthSubjectBonus('A'), 2.0);
assertSameValue('bonus A-', fourthSubjectBonus('A-'), 1.5);
assertSameValue('bonus B', fourthSubjectBonus('B'), 1.0);
assertSameValue('bonus C', fourthSubjectBonus('C'), 0.0);
assertSameValue('bonus D', fourthSubjectBonus('D'), 0.0);
assertSameValue('bonus F', fourthSubjectBonus('F'), 0.0);

$capped = examResultGpa([
    ['grade' => 'A+', 'optional' => false],
    ['grade' => 'A+', 'optional' => false],
    ['grade' => 'A', 'optional' => false],
    ['grade' => 'A+', 'optional' => true],
]);
assertSameValue('bonus gpa capped', $capped['gpa'], 5.0);
assertSameValue('bonus letter', $capped['letter'], 'A+');
assertSameValue('bonus not failed', $capped['failed'], false);

$withBonus = examResultGpa([
    ['grade' => 'A', 'optional' => false],
    ['grade' => 'B', 'optional' => false],
    ['grade' => 'A-', 'optional' => true],
]);
assertSameValue('gpa uses bonus only', $withBonus['gpa'], 4.25);
assertSameValue('letter A', $withBonus['letter'], 'A');

$compulsoryFail = examResultGpa([
    ['grade' => 'A+', 'optional' => false],
    ['grade' => 'F', 'optional' => false],
    ['grade' => 'A+', 'optional' => true],
]);
assertSameValue('compulsory F zeros gpa', $compulsoryFail['gpa'], 0.0);
assertSameValue('compulsory F letter', $compulsoryFail['letter'], 'F');
assertSameValue('compulsory F failed', $compulsoryFail['failed'], true);

$fourthFail = examResultGpa([
    ['grade' => 'A+', 'optional' => false],
    ['grade' => 'A', 'optional' => false],
    ['grade' => 'F', 'optional' => true],
]);
assertSameValue('fourth F keeps gpa', $fourthFail['gpa'], 4.5);
assertSameValue('fourth F not failed', $fourthFail['failed'], false);

$lowFourth = examResultGpa([
    ['grade' => 'A', 'optional' => false],
    ['grade' => 'A', 'optional' => false],
    ['grade' => 'C', 'optional' => true],
]);
assertSameValue('C bonus is zero', $lowFourth['gpa'], 4.0);

$limit = subjectComponentLimitError($ordinary, 31, 70, null, '12');
if ($limit === null || !str_contains($limit, 'MCQ') || !str_contains($limit, '12')) {
    fwrite(STDERR, 'FAIL: component limit should name the roll and MCQ' . PHP_EOL);
    exit(1);
}
assertSameValue('within limit', subjectComponentLimitError($ordinary, 30, 70, null, '12'), null);
assertSameValue('pass summary', subjectPassSummary($ordinary), 'CQ 23/70, MCQ 10/30');
assertSameValue('practical summary', subjectPassSummary($practical), 'CQ 17/50, MCQ 8/25, Practical 8/25');

echo "PASS\n";
