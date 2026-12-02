<?php
declare(strict_types=1);

require_once __DIR__ . '/../../shared/school.php';
require_once __DIR__ . '/../../shared/academics.php';

$failures = [];
$check = static function (string $label, mixed $actual, mixed $expected) use (&$failures): void {
    if ($actual !== $expected) {
        $failures[] = $label . ': got ' . var_export($actual, true) . ', expected ' . var_export($expected, true);
    }
};

foreach ([[80, 'A+'], [79.99, 'A'], [70, 'A'], [60, 'A-'], [50, 'B'], [40, 'C'], [33, 'D'], [32.99, 'F'], [0, 'F']] as [$marks, $grade]) {
    $check("letterGrade($marks)", letterGrade((float) $marks), $grade);
}
$check('letterGrade out of 50', letterGrade(40, 50), 'A+');
$check('letterGrade zero full marks', letterGrade(10, 0), 'N/A');

$check('bonus A+', fourthSubjectBonus('A+'), 3.0);
$check('bonus A', fourthSubjectBonus('A'), 2.0);
$check('bonus C', fourthSubjectBonus('C'), 0.0);
$check('bonus F', fourthSubjectBonus('F'), 0.0);

$compulsory = static fn (string ...$grades): array => array_map(static fn (string $g): array => ['grade' => $g, 'optional' => false], $grades);

$check('all A+ capped at 5', examResultGpa([...$compulsory('A+', 'A+', 'A+', 'A+'), ['grade' => 'A+', 'optional' => true]])['gpa'], 5.0);
$check('plain average', examResultGpa($compulsory('A+', 'A', 'B', 'C'))['gpa'], 3.5);
$check('average letter', examResultGpa($compulsory('A+', 'A', 'B', 'C'))['letter'], 'A-');
$check('bonus lifts GPA', examResultGpa([...$compulsory('A', 'A'), ['grade' => 'A+', 'optional' => true]])['gpa'], 5.0);
$check('failed compulsory', examResultGpa($compulsory('A+', 'F')), ['gpa' => 0.0, 'failed' => true, 'letter' => 'F']);
$check('failed fourth does not fail', examResultGpa([...$compulsory('A', 'A'), ['grade' => 'F', 'optional' => true]])['failed'], false);
$check('no papers', examResultGpa([])['failed'], true);

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "PASS\n";
