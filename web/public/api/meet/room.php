<?php
/**
 * /api/meet/room.php — the doctor's side of the online consultation room.
 *
 * Always works on the room of the CURRENT session's visit (never a client-supplied
 * id). actions: open (create or reopen the link), poll, admit, signal, end.
 */
require __DIR__ . '/../../../includes/core/auth.php';
require __DIR__ . '/../../../includes/core/db.php';
require __DIR__ . '/../../../includes/core/meet.php';

if (empty($_SESSION['doctor_id']) || empty($_SESSION['visit_id'])) {
    meet_json(401, ['success' => false, 'error' => 'Not authenticated']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf_token'] ?? null)) {
    meet_json(400, ['success' => false, 'error' => 'Invalid form submission']);
}

$visitId = (int) $_SESSION['visit_id'];
$action = $_POST['action'] ?? '';
session_write_close(); // polled every second: don't hold the session lock

$stmt = $pdo->prepare('SELECT * FROM meet_rooms WHERE visit_id = ? ORDER BY id DESC LIMIT 1');
$stmt->execute([$visitId]);
$room = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
if ($room && !meet_room_is_open($room)) {
    $room = null;
}

if ($action === 'open') {
    if ($room) {
        // The doctor's page was (re)loaded, so any earlier connection is gone.
        $pdo->prepare('UPDATE meet_rooms SET admitted = 0 WHERE id = ?')->execute([$room['id']]);
        $token = $room['token'];
    } else {
        $token = bin2hex(random_bytes(16));
        $pdo->prepare('INSERT INTO meet_rooms (token, visit_id, doctor_id) VALUES (?, ?, ?)')
            ->execute([$token, $visitId, (int) $_SESSION['doctor_id']]);
    }
    meet_json(200, ['success' => true, 'url' => meet_join_url($token), 'iceServers' => meet_ice_servers()]);
}

if (!$room) {
    meet_json(404, ['success' => false, 'error' => 'This meeting has ended']);
}
$guest = (string) $room['guest_id'];

if ($action === 'poll') {
    // "Waiting" means the patient's page has checked in during the last few seconds.
    $present = $guest !== '' && strtotime($room['guest_seen_at'] . ' UTC') > time() - 8;
    meet_json(200, [
        'success'  => true,
        'guest'    => $present ? $guest : '',
        'admitted' => (bool) $room['admitted'],
        'signals'  => meet_signals_since($pdo, (int) $room['id'], $guest, 'patient', (int) ($_POST['after'] ?? 0)),
    ]);
}

if ($action === 'end') {
    $pdo->prepare("UPDATE meet_rooms SET ended_at = datetime('now') WHERE id = ?")->execute([$room['id']]);
    $pdo->prepare('DELETE FROM meet_signals WHERE room_id = ?')->execute([$room['id']]);
    meet_json(200, ['success' => true]);
}

// admit and signal apply to one specific guest; ignore them if someone else has since joined.
if ($guest === '' || !hash_equals($guest, (string) ($_POST['guest'] ?? ''))) {
    meet_json(409, ['success' => false, 'error' => 'The patient reconnected']);
}

if ($action === 'admit') {
    $pdo->prepare('UPDATE meet_rooms SET admitted = 1 WHERE id = ?')->execute([$room['id']]);
    meet_json(200, ['success' => true]);
}

$type = (string) ($_POST['type'] ?? '');
$payload = (string) ($_POST['payload'] ?? '');
if ($action !== 'signal' || !meet_valid_signal($type, $payload)) {
    meet_json(400, ['success' => false, 'error' => 'Invalid request']);
}
meet_add_signal($pdo, (int) $room['id'], $guest, 'doctor', $type, $payload);
meet_json(200, ['success' => true]);
