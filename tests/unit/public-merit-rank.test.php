<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$schema = (string) file_get_contents($root . '/shared/schema.php');
$publication = (string) file_get_contents($root . '/dist/pages/result-publication.php');
$result = (string) file_get_contents($root . '/bmlhs/result.php');
$marksheet = (string) file_get_contents($root . '/bmlhs/marksheet-content.php');
$pdf = (string) file_get_contents($root . '/bmlhs/marksheet-pdf.php');
$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($schema, "'public_merit_rank_enabled', 'TINYINT(1) NOT NULL DEFAULT 1'"),
    'new merit-rank setting defaults to visible for existing and new exams'
);
$check(
    str_contains($publication, "toggle_merit_rank")
    && str_contains($publication, 'UPDATE exam_details SET public_merit_rank_enabled = :enabled')
    && str_contains($publication, 'Hide merit rank')
    && str_contains($publication, 'Show merit rank'),
    'result publication page independently toggles merit-rank visibility'
);
$check(
    str_contains($result, 'if ($showMeritRank): ?><th>মেধা</th>')
    && str_contains($result, 'if ($showMeritRank): ?><td>'),
    'public result list hides both merit-rank heading and values when disabled'
);
$check(
    str_contains($marksheet, 'if ($showMeritRank): ?><td class="is-rank"')
    && str_contains($pdf, "(\$exam['public_merit_rank_enabled'] ?? 1) === 1"),
    'shared marksheet hides the rank for both print and PDF, defaulting to visible'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . " check(s) failed\n");
    exit(1);
}
echo "PASS\n";
