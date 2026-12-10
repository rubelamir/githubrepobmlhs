<?php
declare(strict_types=1);

require_once __DIR__ . '/../../shared/school.php';
require_once __DIR__ . '/../../shared/admission-serial.php';

$failures = 0;
$check = static function (bool $condition, string $label) use (&$failures): void {
    if (!$condition) {
        $failures++;
        fwrite(STDERR, 'FAIL: ' . $label . PHP_EOL);
    }
};

$check(
    admissionDateTimeBn('2026-12-09 12:37:00') === bnDigits('09-12-2026, 12:37') . ' P.M',
    'midday formats as 12:37 P.M with zero-padded date'
);
$check(
    admissionAppliedAtLabel('2026-12-10 09:37:00') === bnDigits('10-12-2026, 09:37') . ' A.M',
    'morning apply time uses Bangla digits, zero-padded hour, and A.M'
);
$check(
    admissionAppliedAtLabel('2026-12-10 21:05:00') === bnDigits('10-12-2026, 09:05') . ' P.M',
    'evening apply time uses P.M'
);
$check(admissionAppliedAtLabel('') === '', 'empty apply time yields no label');
$check(admissionAppliedAtLabel(null) === '', 'null apply time yields no label');

$check(
    admissionAppliedAtFromPhotoName('student_20261210094012_ab12cd.jpg') === '2026-12-10 09:40:12',
    'photo filename recovers apply timestamp'
);
$check(
    admissionAppliedAtFromPhotoName('image/student.png') === null,
    'default student photo is not treated as an apply timestamp'
);

$sheet = (string) file_get_contents(__DIR__ . '/../../bmlhs/admission_sheet.php');
$form = (string) file_get_contents(__DIR__ . '/../../bmlhs/view_admission_form.php');
$preview = (string) file_get_contents(__DIR__ . '/../../bmlhs/view_public_preview.php');
$admission = (string) file_get_contents(__DIR__ . '/../../bmlhs/admission.php');
$serial = (string) file_get_contents(__DIR__ . '/../../shared/admission-serial.php');

$check(
    str_contains($sheet, 'admissionAppliedAtLabel')
    && str_contains($sheet, 'admissionDateTimeBn(admissionNowDhaka())')
    && str_contains($sheet, 'adm-a4-applied')
    && str_contains($sheet, 'margin: 2.6em 0 2px')
    && str_contains($sheet, 'আবেদনের সময়:')
    && str_contains($sheet, 'মুদ্রণ:')
    && strpos($sheet, 'আবেদনের সময়:') < strpos($sheet, 'মুদ্রণ:'),
    'shared admission sheet leaves ~2 lines above apply time before print date'
);
$check(
    str_contains($form, 'admission_applied_at')
    && str_contains($form, 'ensureAdmissionSerialSchema')
    && str_contains($form, 's.alt_mobile')
    && str_contains($preview, 'admission_applied_at')
    && str_contains($preview, 'ensureAdmissionSerialSchema')
    && str_contains($preview, 'sqlFallback')
    && str_contains($preview, 's.alt_mobile')
    && str_contains($sheet, 'বিকল্প মোবাইল')
    && str_contains($sheet, "row['alt_mobile']"),
    'form and public preview select alt_mobile; sheet shows it when present'
);
$schema = (string) file_get_contents(__DIR__ . '/../../shared/schema.php');
$check(
    str_contains($schema, "admission_applied_at")
    && str_contains($schema, 'ensureAdmissionSerialSchema($db)'),
    'schema fast-path re-runs admission serial helper when applied_at is missing'
);
$check(
    str_contains($admission, 'admission_applied_at')
    && str_contains($admission, 'admissionNowDhaka')
    && str_contains($admission, 'ensureAdmissionSerialSchema'),
    'online admission insert stamps Asia/Dhaka apply time'
);
$security = (string) file_get_contents(__DIR__ . '/../../bmlhs/includes/security.php');
$check(
    preg_match("/function preparedInsert.*?admission_applied_at/s", $security) === 1,
    'preparedInsert allowlist includes admission_applied_at'
);
$check(
    str_contains($serial, 'admission_applied_at')
    && str_contains($serial, 'admission_applied_at_photo_backfill_v1'),
    'schema ensures admission_applied_at and backfills from photo names'
);

if ($failures > 0) {
    fwrite(STDERR, $failures . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
