<?php
/**
 * includes/core/meet.php — helpers for the online consultation room.
 *
 * The call itself is browser-to-browser (WebRTC). PHP only passes the connection
 * messages ("signals") between the two sides, through the meet_signals table.
 */

const MEET_ROOM_HOURS = 12;

function meet_json(int $code, array $payload): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($payload);
    exit;
}

/** Servers the browsers use to find a route to each other. MEET_ICE_SERVERS (JSON) can add a TURN relay. */
function meet_ice_servers(): array
{
    $configured = json_decode(getenv('MEET_ICE_SERVERS') ?: '', true);
    return is_array($configured) ? $configured : [['urls' => 'stun:stun.l.google.com:19302']];
}

/** The link the doctor sends. MEET_PUBLIC_URL is the address patients can reach from outside. */
function meet_join_url(string $token): string
{
    $base = getenv('MEET_PUBLIC_URL');
    if (!$base) {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $base = ($https ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'];
    }
    return rtrim($base, '/') . '/meet/join.php?t=' . $token;
}

function meet_room_is_open(array $room): bool
{
    return $room['ended_at'] === null
        && strtotime($room['created_at'] . ' UTC') > time() - MEET_ROOM_HOURS * 3600;
}

function meet_add_signal(PDO $pdo, int $roomId, string $guest, string $sender, string $type, string $payload): void
{
    $pdo->prepare('INSERT INTO meet_signals (room_id, guest_id, sender, type, payload) VALUES (?, ?, ?, ?, ?)')
        ->execute([$roomId, $guest, $sender, $type, $payload]);
}

/** Messages from the other side for this guest, newer than $after. */
function meet_signals_since(PDO $pdo, int $roomId, string $guest, string $sender, int $after): array
{
    $stmt = $pdo->prepare('
        SELECT id, type, payload FROM meet_signals
        WHERE room_id = ? AND guest_id = ? AND sender = ? AND id > ? ORDER BY id
    ');
    $stmt->execute([$roomId, $guest, $sender, $after]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** A signal posted by either browser. Rejects unknown types and oversized bodies. */
function meet_valid_signal(string $type, string $payload): bool
{
    return in_array($type, ['offer', 'answer', 'ice', 'state', 'bye'], true) && strlen($payload) <= 40000;
}
