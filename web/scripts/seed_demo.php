<?php
/**
 * scripts/seed_demo.php — populate a fresh database with fictional demo data.
 *
 * Lets you explore the whole UI (patient search, visit history,
 * a saved consultation) without any LLM or STT API keys. Every name below is invented.
 *
 *   php scripts/seed_demo.php
 *
 * Refuses to run if the database already has doctor accounts.
 * Demo logins:  anita.sharma@example.com / demo1234  (admin)
 *               rohan.mehta@example.com  / demo1234  (doctor)
 */
if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}

require __DIR__ . '/../includes/core/db.php';

if ((int) $pdo->query('SELECT COUNT(*) FROM doctors')->fetchColumn() > 0) {
    exit("Database already has doctors; refusing to seed. Delete web/data/hims.sqlite first.\n");
}

$pdo->beginTransaction();

// ---------------------------------------------------------------- doctors
$insertDoctor = $pdo->prepare('INSERT INTO doctors (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)');
$hash = password_hash('demo1234', PASSWORD_DEFAULT);
$insertDoctor->execute(['Anita Sharma', 'anita.sharma@example.com', $hash, 'admin']);
$anita = (int) $pdo->lastInsertId();
$insertDoctor->execute(['Rohan Mehta', 'rohan.mehta@example.com', $hash, 'doctor']);
$rohan = (int) $pdo->lastInsertId();

// --------------------------------------------------------------- patients
$patients = [];
$insertPatient = $pdo->prepare("INSERT INTO patients (uhid, name, age, gender, created_by_doctor_id) VALUES ('', ?, ?, ?, ?)");
foreach ([
    'rahul'    => ['Rahul Verma', 46, 'Male'],
    'mohammed' => ['Mohammed Khan', 58, 'Male'],
    'sneha'    => ['Sneha Patel', 34, 'Female'],
    'priya'    => ['Priya Nair', 29, 'Female'],
    'arjun'    => ['Arjun Desai', 51, 'Male'],
    'kavita'   => ['Kavita Joshi', 42, 'Female'],
] as $key => [$name, $age, $gender]) {
    // Each doctor only sees their own patients.
    $owner = in_array($key, ['sneha', 'arjun', 'kavita'], true) ? $rohan : $anita;
    $insertPatient->execute([$name, $age, $gender, $owner]);
    $id = (int) $pdo->lastInsertId();
    generate_uhid($pdo, $id);
    $patients[$key] = $id;
}

// ----------------------------------------- a saved consultation (real run)
$run = json_decode(file_get_contents(__DIR__ . '/../../docs/examples/sample_run/final.json'), true);
$visitId = start_visit_for_patient($pdo, $patients['rahul'], $anita);
$pdo->prepare('INSERT INTO consultations (visit_id, patient_id, doctor_id, status, data) VALUES (?, ?, ?, ?, ?)')
    ->execute([$visitId, $patients['rahul'], $anita, 'final', json_encode($run['result'])]);

$pdo->commit();

echo "Seeded 2 doctors, 6 patients and 1 saved consultation.\n";
echo "Log in as anita.sharma@example.com / demo1234 (admin).\n";
