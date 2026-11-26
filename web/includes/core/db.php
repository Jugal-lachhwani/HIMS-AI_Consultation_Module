<?php
/**
 * includes/core/db.php — PDO SQLite bootstrap.
 *
 * Require this once per request (before any doctor/patient/visit DB access).
 * Defines the global $pdo connection and the HIMS-style ID generators.
 */

date_default_timezone_set('Asia/Kolkata'); // HIMS is an Indian deployment — IST throughout

$pdo = new PDO('sqlite:' . __DIR__ . '/../../data/hims.sqlite');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = ON;');

$pdo->exec('
    CREATE TABLE IF NOT EXISTS doctors (
        id            INTEGER PRIMARY KEY AUTOINCREMENT,
        full_name     TEXT NOT NULL,
        email         TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        created_at    TEXT NOT NULL DEFAULT (datetime(\'now\'))
    );
');

$pdo->exec('
    CREATE TABLE IF NOT EXISTS patients (
        id                   INTEGER PRIMARY KEY AUTOINCREMENT,
        uhid                 TEXT NOT NULL UNIQUE,
        name                 TEXT NOT NULL,
        age                  INTEGER NOT NULL,
        gender               TEXT NOT NULL,
        created_by_doctor_id INTEGER NOT NULL REFERENCES doctors(id),
        created_at           TEXT NOT NULL DEFAULT (datetime(\'now\'))
    );
');

$pdo->exec('
    CREATE TABLE IF NOT EXISTS visits (
        id             INTEGER PRIMARY KEY AUTOINCREMENT,
        visit_no       TEXT NOT NULL UNIQUE,
        patient_id     INTEGER NOT NULL REFERENCES patients(id),
        doctor_id      INTEGER NOT NULL REFERENCES doctors(id),
        visit_datetime TEXT NOT NULL DEFAULT (datetime(\'now\')),
        created_at     TEXT NOT NULL DEFAULT (datetime(\'now\'))
    );
');

$pdo->exec('
    CREATE TABLE IF NOT EXISTS consultations (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        visit_id    INTEGER NOT NULL UNIQUE REFERENCES visits(id),
        patient_id  INTEGER NOT NULL REFERENCES patients(id),
        doctor_id   INTEGER NOT NULL REFERENCES doctors(id),
        status      TEXT NOT NULL DEFAULT \'draft\',
        data        TEXT NOT NULL,
        created_at  TEXT NOT NULL DEFAULT (datetime(\'now\')),
        updated_at  TEXT NOT NULL DEFAULT (datetime(\'now\'))
    );
');

/**
 * Add a column to an existing table if it isn't already there.
 * SQLite has no "ADD COLUMN IF NOT EXISTS", so we check PRAGMA table_info
 * first — kept idempotent-safe to run on every request, same spirit as the
 * CREATE TABLE IF NOT EXISTS blocks above, without needing a migration runner.
 */
function add_column_if_missing(PDO $pdo, string $table, string $column, string $definition): void
{
    $existing = array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array($column, $existing, true)) {
        $pdo->exec("ALTER TABLE $table ADD COLUMN $column $definition");
    }
}

// doctor|admin — admins get /admin/doctors.php, everyone else is a regular doctor. See
// /auth/register.php for how the very first account on a fresh install becomes admin.
add_column_if_missing($pdo, 'doctors', 'role', "TEXT NOT NULL DEFAULT 'doctor'");

// One-time migration for installs that already had doctor accounts before the role
// column existed: everyone defaulted to 'doctor' above, which would leave nobody able
// to reach /admin/doctors.php. Promote the earliest-created account.
// No-ops on every later request once at least one admin exists.
if ((int) $pdo->query("SELECT COUNT(*) FROM doctors WHERE role = 'admin'")->fetchColumn() === 0) {
    $earliestId = $pdo->query('SELECT id FROM doctors ORDER BY created_at, id LIMIT 1')->fetchColumn();
    if ($earliestId) {
        $pdo->prepare("UPDATE doctors SET role = 'admin' WHERE id = ?")->execute([$earliestId]);
    }
}
/**
 * Generate a HIMS-style UHID for a newly-inserted patient row and persist it.
 * Called immediately after INSERT, using the new row's lastInsertId.
 */
function generate_uhid(PDO $pdo, int $patientId): string
{
    $uhid = 'UHID-' . date('Y') . '-' . str_pad((string) $patientId, 5, '0', STR_PAD_LEFT);
    $stmt = $pdo->prepare('UPDATE patients SET uhid = ? WHERE id = ?');
    $stmt->execute([$uhid, $patientId]);
    return $uhid;
}

/**
 * Generate a HIMS-style visit number for a newly-inserted visit row and persist it.
 * Offset by 100000 so early visits still look like plausible 6-digit HIMS visit numbers.
 */
function generate_visit_no(PDO $pdo, int $visitId): string
{
    $visitNo = 'V-' . str_pad((string) ($visitId + 100000), 6, '0', STR_PAD_LEFT);
    $stmt = $pdo->prepare('UPDATE visits SET visit_no = ? WHERE id = ?');
    $stmt->execute([$visitNo, $visitId]);
    return $visitNo;
}

/**
 * Create a new visit for a patient and return its id.
 * Used by /patients/select.php when a doctor starts a consultation.
 */
function start_visit_for_patient(PDO $pdo, int $patientId, int $doctorId): int
{
    $stmt = $pdo->prepare(
        "INSERT INTO visits (visit_no, patient_id, doctor_id, visit_datetime) VALUES ('', ?, ?, datetime('now'))"
    );
    $stmt->execute([$patientId, $doctorId]);
    $visitId = (int) $pdo->lastInsertId();
    generate_visit_no($pdo, $visitId);
    return $visitId;
}
