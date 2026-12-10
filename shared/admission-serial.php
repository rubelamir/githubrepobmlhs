<?php
declare(strict_types=1);

/**
 * Admission serial numbers: one never-decreasing counter per (session year + class + section).
 * Deleting or finalising a form never frees a number.
 */

function admissionSerialSectionKey($section): string
{
    $section = trim((string) $section);

    return $section === '' ? 'others' : $section;
}

function ensureAdmissionSerialSchema(PDO $db): void
{
    if (!tableExists($db, 'students_info')) {
        return;
    }
    $db->exec(
        'CREATE TABLE IF NOT EXISTS admission_serial_counters (
            session_year VARCHAR(20) NOT NULL,
            cls INT NOT NULL,
            section_key VARCHAR(40) NOT NULL,
            last_serial INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (session_year, cls, section_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    ensureColumn($db, 'students_info', 'admission_serial', 'INT UNSIGNED DEFAULT NULL');
    ensureColumn($db, 'students_info', 'admission_applied_at', 'DATETIME NULL DEFAULT NULL');
    if (!schemaMigrationApplied($db, 'admission_serial_backfill_v1')) {
        backfillAdmissionSerials($db);
        recordSchemaMigration($db, 'admission_serial_backfill_v1');
    }
    if (!schemaMigrationApplied($db, 'admission_gender_serial_removed_v1')) {
        dropColumn($db, 'students_info', 'admission_gender_serial');
        $db->exec("DELETE FROM admission_serial_counters WHERE section_key LIKE 'g:%'");
        recordSchemaMigration($db, 'admission_gender_serial_removed_v1');
    }
    if (!schemaMigrationApplied($db, 'admission_applied_at_photo_backfill_v1')) {
        backfillAdmissionAppliedAtFromPhotos($db);
        recordSchemaMigration($db, 'admission_applied_at_photo_backfill_v1');
    }
}

/** Asia/Dhaka "now" for online admission timestamps. */
function admissionNowDhaka(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d H:i:s');
}

/**
 * Plain Bangla datetime: ০৯-১২-২০২৬, ১২:৩৭ P.M
 */
function admissionDateTimeBn(?string $datetime): string
{
    $datetime = trim((string) $datetime);
    if ($datetime === '' || str_starts_with($datetime, '0000-00-00')) {
        return '';
    }
    try {
        $dt = new DateTimeImmutable($datetime, new DateTimeZone('Asia/Dhaka'));
    } catch (Throwable $exception) {
        $stamp = strtotime($datetime);
        if ($stamp === false) {
            return '';
        }
        $dt = (new DateTimeImmutable('@' . $stamp))->setTimezone(new DateTimeZone('Asia/Dhaka'));
    }
    $ampm = $dt->format('A') === 'AM' ? 'A.M' : 'P.M';

    return bnDigits($dt->format('d-m-Y, h:i')) . ' ' . $ampm;
}

/** Apply-time value for the sheet footer (no extra wrappers). */
function admissionAppliedAtLabel(?string $datetime): string
{
    return admissionDateTimeBn($datetime);
}

/** Recover apply time from student_YYYYMMDDHHmmss_*.jpg when the column was added later. */
function admissionAppliedAtFromPhotoName(string $photo): ?string
{
    $base = basename(trim($photo));
    if (!preg_match('/^student_(\d{14})_/i', $base, $match)) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('YmdHis', $match[1], new DateTimeZone('Asia/Dhaka'));
    if (!$dt instanceof DateTimeImmutable) {
        return null;
    }

    return $dt->format('Y-m-d H:i:s');
}

function backfillAdmissionAppliedAtFromPhotos(PDO $db): void
{
    if (!columnExists($db, 'students_info', 'admission_applied_at')) {
        return;
    }
    $rows = $db->query(
        "SELECT id, student_pic FROM students_info
         WHERE admission_applied_at IS NULL
           AND student_pic IS NOT NULL
           AND student_pic <> ''
         ORDER BY id ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
    $update = $db->prepare(
        'UPDATE students_info SET admission_applied_at = :applied
         WHERE id = :id AND admission_applied_at IS NULL'
    );
    foreach ($rows as $row) {
        $applied = admissionAppliedAtFromPhotoName((string) ($row['student_pic'] ?? ''));
        if ($applied === null) {
            continue;
        }
        $update->execute(['applied' => $applied, 'id' => (int) $row['id']]);
    }
}

/** Numbers existing forms 1.. by id inside each group, continuing after any counter already issued. */
function backfillAdmissionSerials(PDO $db): void
{
    $db->beginTransaction();
    try {
        $rows = $db->query(
            "SELECT id, session_year, cls, sections FROM students_info WHERE admission_serial IS NULL ORDER BY id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
        $next = [];
        $update = $db->prepare("UPDATE students_info SET admission_serial = :serial WHERE id = :id");
        foreach ($rows as $row) {
            $sectionKey = admissionSerialSectionKey($row['sections']);
            $key = trim((string) $row['session_year']) . '|' . (int) $row['cls'] . '|' . $sectionKey;
            if (!isset($next[$key])) {
                $existing = $db->prepare('SELECT last_serial FROM admission_serial_counters WHERE session_year = :y AND cls = :c AND section_key = :s FOR UPDATE');
                $existing->execute(['y' => trim((string) $row['session_year']), 'c' => (int) $row['cls'], 's' => $sectionKey]);
                $next[$key] = (int) ($existing->fetchColumn() ?: 0);
            }
            $next[$key]++;
            $update->execute(['serial' => $next[$key], 'id' => (int) $row['id']]);
        }
        $save = $db->prepare(
            'INSERT INTO admission_serial_counters (session_year, cls, section_key, last_serial) VALUES (:y, :c, :s, :n)
             ON DUPLICATE KEY UPDATE last_serial = GREATEST(last_serial, VALUES(last_serial))'
        );
        foreach ($next as $key => $last) {
            [$year, $cls, $section] = explode('|', $key, 3);
            $save->execute(['y' => $year, 'c' => (int) $cls, 's' => $section, 'n' => $last]);
        }
        $db->commit();
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }
}

/** Atomically reserves the next serial: the upsert row-locks the counter, so concurrent requests never share a number. */
function issueAdmissionSerial(PDO $db, string $sessionYear, int $cls, $section): int
{
    $statement = $db->prepare(
        'INSERT INTO admission_serial_counters (session_year, cls, section_key, last_serial)
         VALUES (:y, :c, :s, LAST_INSERT_ID(1))
         ON DUPLICATE KEY UPDATE last_serial = LAST_INSERT_ID(last_serial + 1)'
    );
    $statement->execute(['y' => trim($sessionYear), 'c' => $cls, 's' => admissionSerialSectionKey($section)]);

    return (int) $db->query('SELECT LAST_INSERT_ID()')->fetchColumn();
}

/** Gives a newly inserted student its serial (no-op when it already has one). */
function assignAdmissionSerial(PDO $db, int $studentId): void
{
    try {
        ensureAdmissionSerialSchema($db);
        $statement = $db->prepare(
            'SELECT session_year, cls, sections, admission_serial, admission_applied_at, student_pic
             FROM students_info WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $studentId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int) $row['cls'] < 1) {
            return;
        }
        $issuedSerial = false;
        if ($row['admission_serial'] === null) {
            $serial = issueAdmissionSerial($db, (string) $row['session_year'], (int) $row['cls'], $row['sections']);
            $db->prepare('UPDATE students_info SET admission_serial = :serial WHERE id = :id AND admission_serial IS NULL')
                ->execute(['serial' => $serial, 'id' => $studentId]);
            $issuedSerial = true;
        }
        // Only stamp apply time for brand-new serial recipients (online/staff applications).
        if (
            $issuedSerial
            && (($row['admission_applied_at'] ?? null) === null || trim((string) $row['admission_applied_at']) === '')
        ) {
            $applied = admissionAppliedAtFromPhotoName((string) ($row['student_pic'] ?? '')) ?? admissionNowDhaka();
            $db->prepare(
                'UPDATE students_info SET admission_applied_at = :applied
                 WHERE id = :id AND admission_applied_at IS NULL'
            )->execute(['applied' => $applied, 'id' => $studentId]);
        }
    } catch (Throwable $exception) {
        error_log('admission serial: ' . $exception->getMessage());
    }
}
