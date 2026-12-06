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
    ensureColumn($db, 'students_info', 'admission_gender_serial', 'INT UNSIGNED DEFAULT NULL');
    if (!schemaMigrationApplied($db, 'admission_serial_backfill_v1')) {
        backfillAdmissionSerials($db);
        recordSchemaMigration($db, 'admission_serial_backfill_v1');
    }
    if (!schemaMigrationApplied($db, 'admission_gender_serial_backfill_v1')) {
        backfillAdmissionSerials($db, true);
        recordSchemaMigration($db, 'admission_gender_serial_backfill_v1');
    }
}

function admissionGenderKey($gender): string
{
    $gender = strtolower(trim((string) $gender));

    return 'g:' . ($gender === '' ? 'unknown' : $gender);
}

/** Numbers existing forms 1.. by id inside each group, continuing after any counter already issued. */
function backfillAdmissionSerials(PDO $db, bool $byGender = false): void
{
    $column = $byGender ? 'admission_gender_serial' : 'admission_serial';
    $db->beginTransaction();
    try {
        $rows = $db->query(
            "SELECT id, session_year, cls, sections, gender FROM students_info WHERE {$column} IS NULL ORDER BY id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
        $next = [];
        $update = $db->prepare("UPDATE students_info SET {$column} = :serial WHERE id = :id");
        foreach ($rows as $row) {
            $sectionKey = $byGender ? admissionGenderKey($row['gender']) : admissionSerialSectionKey($row['sections']);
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
    $statement->execute(['y' => trim($sessionYear), 'c' => $cls, 's' => str_starts_with((string) $section, 'g:') ? (string) $section : admissionSerialSectionKey($section)]);

    return (int) $db->query('SELECT LAST_INSERT_ID()')->fetchColumn();
}

/** Gives a newly inserted student its serial (no-op when it already has one). */
function assignAdmissionSerial(PDO $db, int $studentId): void
{
    try {
        $statement = $db->prepare('SELECT session_year, cls, sections, gender, admission_serial, admission_gender_serial FROM students_info WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $studentId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int) $row['cls'] < 1) {
            return;
        }
        if ($row['admission_serial'] === null) {
            $serial = issueAdmissionSerial($db, (string) $row['session_year'], (int) $row['cls'], $row['sections']);
            $db->prepare('UPDATE students_info SET admission_serial = :serial WHERE id = :id AND admission_serial IS NULL')
                ->execute(['serial' => $serial, 'id' => $studentId]);
        }
        if ($row['admission_gender_serial'] === null) {
            $serial = issueAdmissionSerial($db, (string) $row['session_year'], (int) $row['cls'], admissionGenderKey($row['gender']));
            $db->prepare('UPDATE students_info SET admission_gender_serial = :serial WHERE id = :id AND admission_gender_serial IS NULL')
                ->execute(['serial' => $serial, 'id' => $studentId]);
        }
    } catch (Throwable $exception) {
        error_log('admission serial: ' . $exception->getMessage());
    }
}
