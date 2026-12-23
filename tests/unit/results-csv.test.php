<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/results-csv.php';

$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$readCsv = static function (string $contents): array {
    $stream = fopen('php://temp', 'r+');
    if ($stream === false) {
        throw new RuntimeException('Could not create CSV test stream.');
    }
    fwrite($stream, $contents);
    rewind($stream);

    try {
        return readResultsCsv($stream, ['roll', 'mcq', 'cq']);
    } finally {
        fclose($stream);
    }
};

$commaRows = $readCsv(encodeResultsCsv([
    ['roll', 'student_name', 'mcq', 'cq', 'practical', 'total', 'grade'],
    ['1', 'Student One', '10', '20', '', '30', 'A'],
]));
$check(
    count($commaRows) === 1 && $commaRows[0]['values']['roll'] === '1',
    'generated comma-separated templates remain importable'
);

$semicolonRows = $readCsv(
    "roll;student_name;mcq;cq;practical;total;grade\r\n"
    . "1;\"Doe; Student\";10;20;;30;A\r\n"
);
$check(
    count($semicolonRows) === 1
    && $semicolonRows[0]['values']['student_name'] === 'Doe; Student'
    && $semicolonRows[0]['values']['cq'] === '20',
    'semicolon-separated CSV files preserve quoted values'
);

$excelRows = $readCsv(
    "\xEF\xBB\xBFsep=;\r\n"
    . "roll;student_name;mcq;cq;practical;total;grade\r\n"
    . "2;Student Two;12;18;;30;A\r\n"
);
$check(
    count($excelRows) === 1
    && $excelRows[0]['line'] === 3
    && $excelRows[0]['values']['roll'] === '2',
    'Excel separator declaration and UTF-8 BOM are handled'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
