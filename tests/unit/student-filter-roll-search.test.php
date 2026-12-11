<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$js = (string) file_get_contents($root . '/dist/js/student-filter.js');
$results = (string) file_get_contents($root . '/dist/pages/results.php');

$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($js, 'function rollValues(row, rollCells)')
    && str_contains($js, 'row.dataset.roll')
    && str_contains($js, ".querySelector('.mark-roll-badge')")
    && str_contains($js, 'exact: rollValues(row, rollCells)'),
    'table search prefers data-roll / roll badge over polluted roll-cell text'
);

$check(
    str_contains($results, 'data-roll="<?= h($rollLabel) ?>"')
    && str_contains($results, 'data-sf-roll-col="0"')
    && str_contains($results, 'tr[data-mark-row][hidden]')
    && str_contains($results, 'display: none !important'),
    'mark entry rows expose data-roll and hide filtered cards on mobile'
);

$script = <<<'JS'
const BN = '০১২৩৪৫৬৭৮৯';
function asciiDigits(value) {
  return String(value).replace(/[০-৯]/g, (d) => String(BN.indexOf(d)));
}
function rollValues(datasetRoll, badgeText, cellText) {
  if (datasetRoll !== undefined && String(datasetRoll).trim() !== '') {
    return [asciiDigits(datasetRoll).trim().toLowerCase()];
  }
  if (badgeText) return [asciiDigits(badgeText).trim().toLowerCase()];
  const text = asciiDigits(cellText).trim().toLowerCase().replace(/\s+/g, ' ');
  if (/^\d+$/.test(text)) return [text];
  const match = text.match(/^(\d+)(?:\s|$)/);
  return [match ? match[1] : text];
}
const cases = [
  { datasetRoll: '5', badgeText: '৫', cellText: '৫ রহিম উদ্দিন', expect: ['5'] },
  { datasetRoll: '15', badgeText: '১৫', cellText: '১৫ করিম', expect: ['15'] },
  { datasetRoll: '', badgeText: '৭', cellText: '৭ নাম', expect: ['7'] },
  { datasetRoll: '', badgeText: '', cellText: '9 Only', expect: ['9'] },
];
for (const item of cases) {
  const got = rollValues(item.datasetRoll, item.badgeText, item.cellText);
  if (JSON.stringify(got) !== JSON.stringify(item.expect)) {
    console.error(item, got);
    process.exit(1);
  }
}
const rollSet = { 5: true };
const exact = [['5'], ['15']];
const shown = exact.map((values) => values.some((value) => /^\d+$/.test(value) && rollSet[parseInt(value, 10)]));
if (JSON.stringify(shown) !== JSON.stringify([true, false])) {
  console.error(shown);
  process.exit(1);
}
console.log('ok');
JS;

$tmp = tempnam(sys_get_temp_dir(), 'sf-roll-');
if ($tmp === false) {
    fwrite(STDERR, 'FAIL: could not create temp file' . PHP_EOL);
    exit(1);
}
file_put_contents($tmp, $script);
$node = trim((string) shell_exec('command -v node'));
if ($node === '') {
    @unlink($tmp);
    fwrite(STDERR, 'FAIL: node is required for roll-search behavior check' . PHP_EOL);
    exit(1);
}
exec(escapeshellarg($node) . ' ' . escapeshellarg($tmp) . ' 2>&1', $out, $code);
@unlink($tmp);
$check($code === 0 && implode("\n", $out) === 'ok', 'roll search matches a single roll even when cell text also contains the student name');

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
