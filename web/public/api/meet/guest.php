<?php
/**
 * /api/meet/guest.php — the patient's side of the online consultation room.
 *
 * No login: the unguessable meeting token is the only credential, and it grants
 * nothing but this one call. Never returns patient or clinical data.
 * actions: join, poll, signal.
 */
require __DIR__ . '/../../../includes/core/db.php';
require __DIR__ . '/../../../includes/core/meet.php';

$token = (string) ($_POST['t'] ?? '');
$guest = (string) ($_POST['guest'] ?? '');
$action = $_POST['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !preg_match('/^[a-f0-9]{16,64}$/', $guest)) {
    meet_json(400, ['success' => false, 'error' => 'Invalid request']);
}

$stmt = $pdo->prepare('SELECT * FROM meet_rooms WHERE token = ?');
$stmt->execute([$token]);
$room = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$room || !meet_room_is_open($room)) {
    meet_json(410, ['success' => false, 'ended' => true, 'error' => 'This meeting has ended']);
}

if ($action === 'join') {
    // One patient at a time: a newcomer can't displace someone already admitted and present.
    $busy = $room['admitted'] && $room['guest_id'] !== $guest
        && strtotime($room['guest_seen_at'] . ' UTC') > time() - 8;
    if ($busy) {
        meet_json(409, ['success' => false, 'error' => 'Someone is already in this meeting']);
    }
    $pdo->prepare("UPDATE meet_rooms SET guest_id = ?, admitted = 0, guest_seen_at = datetime('now') WHERE id = ?")
        ->execute([$guest, $room['id']]);
    meet_json(200, ['success' => true, 'iceServers' => meet_ice_servers()]);
}

if (!hash_equals((string) $room['guest_id'], $guest)) {
    meet_json(409, ['success' => false, 'error' => 'You joined this meeting somewhere else']);
}

if ($action === 'poll') {
    $pdo->prepare("UPDATE meet_rooms SET guest_seen_at = datetime('now') WHERE id = ?")->execute([$room['id']]);
    meet_json(200, [
        'success'  => true,
        'admitted' => (bool) $room['admitted'],
        'signals'  => meet_signals_since($pdo, (int) $room['id'], $guest, 'doctor', (int) ($_POST['after'] ?? 0)),
    ]);
}

$type = (string) ($_POST['type'] ?? '');
$payload = (string) ($_POST['payload'] ?? '');
if ($action !== 'signal' || !$room['admitted'] || !meet_valid_signal($type, $payload)) {
    meet_json(400, ['success' => false, 'error' => 'Invalid request']);
}
meet_add_signal($pdo, (int) $room['id'], $guest, 'patient', $type, $payload);
meet_json(200, ['success' => true]);
