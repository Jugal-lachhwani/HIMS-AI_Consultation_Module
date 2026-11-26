<?php
/**
 * /meet/join.php?t=… — the page a patient opens from the link their doctor sent.
 * No login and no patient data; everything happens through /api/meet/guest.php.
 */
require __DIR__ . '/../../includes/core/db.php';
require __DIR__ . '/../../includes/core/meet.php';

$token = (string) ($_GET['t'] ?? '');
$stmt = $pdo->prepare('SELECT r.*, d.full_name AS doctor_name FROM meet_rooms r JOIN doctors d ON d.id = r.doctor_id WHERE r.token = ?');
$stmt->execute([$token]);
$room = $stmt->fetch(PDO::FETCH_ASSOC);
$open = $room && meet_room_is_open($room);
header('Referrer-Policy: no-referrer');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Online Consultation</title>
<link rel="stylesheet" href="/assets/css/meet.css">
</head>
<body class="meet-guest" data-token="<?= htmlspecialchars($open ? $token : '', ENT_QUOTES) ?>">
<main>
<?php if (!$open): ?>
  <h1>Meeting not available</h1>
  <p>This link is invalid or the consultation has ended. Please ask your doctor for a new link.</p>
<?php else: ?>
  <h1>Consultation with Dr. <?= htmlspecialchars($room['doctor_name']) ?></h1>
  <p id="meet-status" role="status" aria-live="polite">Check your camera and microphone, then join.</p>
  <div class="meet-stage">
    <video id="meet-remote" autoplay playsinline></video>
    <video id="meet-local" autoplay playsinline muted></video>
  </div>
  <p id="meet-assistant" class="meet-assistant" data-state="off">AI assistant: not listening yet</p>
  <p class="meet-consent">An AI assistant listens to this consultation, transcribes it and drafts notes for your
    doctor. By joining you agree to this.</p>
  <div class="meet-actions">
    <button type="button" id="meet-join" class="meet-primary">Join consultation</button>
    <button type="button" id="meet-mute" hidden>Mute</button>
    <button type="button" id="meet-leave" hidden>Leave</button>
  </div>
<?php endif; ?>
</main>
<?php if ($open): ?>
<script src="/assets/js/meet-peer.js"></script>
<script src="/assets/js/meet-guest.js"></script>
<?php endif; ?>
</body>
</html>
