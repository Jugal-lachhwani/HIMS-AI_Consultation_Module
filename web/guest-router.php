<?php
/**
 * Router for the server that patients reach from outside the clinic (through a tunnel).
 *
 * Only the join page, its endpoint and its three static files are served. Sign-in,
 * registration, records and every other page answer 404 here.
 *
 *   php -c web/php.ini -S 127.0.0.1:9001 -t web/public web/guest-router.php
 */
$allowed = [
    '/meet/join.php',
    '/api/meet/guest.php',
    '/assets/css/meet.css',
    '/assets/js/meet-peer.js',
    '/assets/js/meet-guest.js',
];

$uri = $_SERVER['REQUEST_URI'];
$path = explode('?', $uri, 2)[0];

if (in_array($path, $allowed, true) && ($_SERVER['PATH_INFO'] ?? '') === '') {
    return false; // let the built-in server serve this exact file
}

http_response_code(404);
echo 'Not found';
return true;
