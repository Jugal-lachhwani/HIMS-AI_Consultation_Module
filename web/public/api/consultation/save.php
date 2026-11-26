<?php
/**
 * /api/consultation/save.php — AJAX endpoint for Save Draft / Save Consultation.
 *
 * Writes to the visit the page names, after checking that the visit belongs to the
 * signed-in doctor, so a tampered request can only ever affect the doctor's own visits.
 */
require __DIR__ . '/../../../includes/core/auth.php';
require __DIR__ . '/../../../includes/core/db.php';

header('Content-Type: application/json');

function respond(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload);
    exit;
}

if (empty($_SESSION['doctor_id']) || empty($_SESSION['visit_id'])) {
    respond(401, ['success' => false, 'error' => 'Not authenticated']);
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    respond(400, ['success' => false, 'error' => 'Invalid form submission']);
}

$status = $_POST['status'] ?? '';
// 'keep' (used by Print and Email) saves the form without changing a finalized record back to draft.
if (!in_array($status, ['draft', 'final', 'keep'], true)) {
    respond(400, ['success' => false, 'error' => 'Invalid status']);
}

$data = $_POST['data'] ?? '';
if ($data === '' || json_decode($data) === null) {
    respond(400, ['success' => false, 'error' => 'Invalid consultation data']);
}

// The page says which visit it is showing (a second tab may have changed the session's visit),
// and it is only accepted if that visit belongs to this doctor.
$visitId = (int) ($_POST['visit_id'] ?? $_SESSION['visit_id']);
$owner = $pdo->prepare('SELECT patient_id FROM visits WHERE id = ? AND doctor_id = ?');
$owner->execute([$visitId, doctor_id()]);
$patientId = $owner->fetchColumn();
$owner->closeCursor();
if ($patientId === false) {
    respond(404, ['success' => false, 'error' => 'Visit not found']);
}

if ($status === 'keep') {
    $current = $pdo->prepare('SELECT status FROM consultations WHERE visit_id = ?');
    $current->execute([$visitId]);
    $status = $current->fetchColumn() ?: 'draft';
    $current->closeCursor();
}

$stmt = $pdo->prepare('
    INSERT INTO consultations (visit_id, patient_id, doctor_id, status, data, updated_at)
    VALUES (?, ?, ?, ?, ?, datetime(\'now\'))
    ON CONFLICT(visit_id) DO UPDATE SET
        status = excluded.status,
        data = excluded.data,
        updated_at = datetime(\'now\')
');
$stmt->execute([
    $visitId,
    $patientId,
    $_SESSION['doctor_id'],
    $status,
    $data,
]);

respond(200, ['success' => true, 'status' => $status]);
