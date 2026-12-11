<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$results = (string) file_get_contents($root . '/dist/pages/results.php');
$js = (string) file_get_contents($root . '/dist/js/marks-validation.js');

$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($results, 'Junior combined mode also covers CQ-only')
    && str_contains(
        $results,
        'is_array($componentRules[\'mcq\'] ?? null) || is_array($componentRules[\'cq\'] ?? null)'
    )
    && str_contains($results, "(float) (\$componentRules['mcq']['full'] ?? 0)"),
    'mark entry sets combined pass total for CQ-only / MCQ-only junior papers'
);

$check(
    str_contains($js, 'var appliedPassRule = false')
    && str_contains($js, 'appliedPassRule && gradeText === \'F\'')
    && str_contains($js, 'Never lift F→D when no pass rule was applied'),
    'live mark grading only lifts F to D when a pass rule was actually applied'
);

$script = <<<'JS'
function letterGrade(obtained, full) {
  const percent = (obtained / full) * 100;
  if (percent >= 80) return 'A+';
  if (percent >= 70) return 'A';
  if (percent >= 60) return 'A-';
  if (percent >= 50) return 'B';
  if (percent >= 40) return 'C';
  if (percent >= 33) return 'D';
  return 'F';
}
function gradeRow({ combined, passTotal, cq, full = 100 }) {
  let total = 0;
  let mcqCqTotal = 0;
  let hasValue = false;
  let hasMcqCq = false;
  let failedPart = false;
  let appliedPassRule = false;
  if (cq !== null) {
    hasValue = true;
    hasMcqCq = true;
    total += cq;
    mcqCqTotal += cq;
  }
  if (combined && hasMcqCq && passTotal !== null) {
    appliedPassRule = true;
    if (mcqCqTotal + 1e-9 < passTotal) failedPart = true;
  }
  let gradeText = hasValue ? (failedPart ? 'F' : letterGrade(total, full)) : '—';
  if (!failedPart && appliedPassRule && gradeText === 'F') gradeText = 'D';
  return gradeText;
}
const cases = [
  [{ combined: true, passTotal: 33, cq: 25 }, 'F'],
  [{ combined: true, passTotal: 33, cq: 32 }, 'F'],
  [{ combined: true, passTotal: 33, cq: 33 }, 'D'],
  [{ combined: true, passTotal: null, cq: 25 }, 'F'],
  [{ combined: false, passTotal: null, cq: 8 }, 'F'],
];
for (const [input, expect] of cases) {
  const got = gradeRow(input);
  if (got !== expect) {
    console.error(input, got, expect);
    process.exit(1);
  }
}
console.log('ok');
JS;

$tmp = tempnam(sys_get_temp_dir(), 'marks-jr-');
if ($tmp === false) {
    fwrite(STDERR, 'FAIL: could not create temp file' . PHP_EOL);
    exit(1);
}
file_put_contents($tmp, $script);
$node = trim((string) shell_exec('command -v node'));
if ($node === '') {
    @unlink($tmp);
    fwrite(STDERR, 'FAIL: node is required' . PHP_EOL);
    exit(1);
}
exec(escapeshellarg($node) . ' ' . escapeshellarg($tmp) . ' 2>&1', $out, $code);
@unlink($tmp);
$check($code === 0 && implode("\n", $out) === 'ok', 'junior CQ-only marks below 33 stay F in live grading');

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
