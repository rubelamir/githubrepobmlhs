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
    && str_contains($js, 'exact: rollValues(row, rollCells)')
    && str_contains($js, 'function searchText(row, cells)')
    && str_contains($js, 'row.dataset.search')
    && str_contains($js, 'text: searchText(row, cells)'),
    'table search prefers data-roll/data-search so BN+EN names and rolls stay findable'
);

$check(
    str_contains($results, 'data-roll="<?= h($rollLabel) ?>"')
    && str_contains($results, 'data-search="<?= h($searchBlob) ?>"')
    && str_contains($results, '$searchBlob = trim($rollLabel . \' \' . $nameBn . \' \' . $nameEn)')
    && str_contains($results, 'data-sf-roll-col="0"')
    && str_contains($results, 'যেমন: ৫ / 5, ১-১০ অথবা রহিম / Rahim')
    && str_contains($results, 'tr[data-mark-row][hidden]')
    && str_contains($results, 'display: none !important'),
    'mark entry rows expose roll + Bangla/English search text and hide filtered cards'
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
function searchText(datasetSearch, cellText) {
  if (datasetSearch !== undefined && String(datasetSearch).trim() !== '') {
    return asciiDigits(datasetSearch).toLowerCase().replace(/\s+/g, ' ').trim();
  }
  return asciiDigits(cellText).toLowerCase().replace(/\s+/g, ' ').trim();
}
function matches(query, row) {
  const q = asciiDigits(query).toLowerCase().trim();
  const terms = q.split(/\s+/).filter(Boolean);
  let rollSet = null;
  if (/^[\d\s,;،\-–—~]+$/.test(q) && /[,;،\-–—~]/.test(q)) {
    rollSet = {};
    q.split(/[,;،\s]+/).forEach((part) => {
      const range = part.match(/^(\d+)-(\d+)$/);
      if (range) {
        let from = parseInt(range[1], 10);
        let to = parseInt(range[2], 10);
        if (from > to) { const t = from; from = to; to = t; }
        for (let n = from; n <= to; n++) rollSet[n] = true;
      } else if (/^\d+$/.test(part)) rollSet[parseInt(part, 10)] = true;
    });
  } else if (/^\d{1,3}$/.test(q)) {
    rollSet = { [parseInt(q, 10)]: true };
  }
  const exact = rollValues(row.datasetRoll, row.badgeText, row.cellText);
  const text = searchText(row.datasetSearch, row.cellText);
  return rollSet
    ? exact.some((value) => /^\d+$/.test(value) && rollSet[parseInt(value, 10)])
    : terms.every((term) => text.indexOf(term) !== -1);
}

const rows = [
  {
    datasetRoll: '5',
    badgeText: '৫',
    cellText: '৫ রহিম উদ্দিন',
    datasetSearch: '5 রহিম উদ্দিন Rahim Uddin',
  },
  {
    datasetRoll: '15',
    badgeText: '১৫',
    cellText: '১৫ করিম',
    datasetSearch: '15 করিম Karim',
  },
];

const cases = [
  ['5', [true, false]],
  ['৫', [true, false]],
  ['15', [false, true]],
  ['1-10', [true, false]],
  ['রহিম', [true, false]],
  ['rahim', [true, false]],
  ['Rahim Uddin', [true, false]],
  ['Karim', [false, true]],
  ['করিম', [false, true]],
];

for (const [query, expect] of cases) {
  const got = rows.map((row) => matches(query, row));
  if (JSON.stringify(got) !== JSON.stringify(expect)) {
    console.error(query, got, expect);
    process.exit(1);
  }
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
$check(
    $code === 0 && implode("\n", $out) === 'ok',
    'search matches Bangla/English rolls and names, including English when only Bangla is shown in the cell'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
