<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$source = (string) file_get_contents($root . '/dist/pages/students.php');

$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($source, '$seeAllClasses = canManageModule(\'students\', $panelTeacher)'),
    'students list uses students-module manage access for full filters'
);
$check(
    str_contains($source, "// Class teachers filter by session/class/section/roll only.")
    && str_contains($source, "\$search = '';")
    && str_contains($source, "\$statusFilter = '';"),
    'class teachers ignore status and search query params'
);
$check(
    preg_match('/if \(\$seeAllClasses\):\s*\?>\s*<div class="flex-grow-1"[^>]*>\s*<label class="form-label" for="filterStatus">Status/s', $source) === 1,
    'Status optional filter is only rendered for full student managers'
);
$check(
    preg_match('/if \(\$seeAllClasses\):\s*\?>.*?for="filterSearch">Search/s', $source) === 1,
    'Search optional filter is only rendered for full student managers'
);
$check(
    str_contains($source, 'শিক্ষাবর্ষ, শ্রেণী, শাখা ও রোল দিয়ে ফিল্টার করুন।'),
    'class-teacher help text omits Status and Search'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . " check(s) failed\n");
    exit(1);
}
echo "ok\n";
