<?php
/**
 * web/public/index.php — site root. Sends signed-in clinicians to patient selection
 * (require_login() redirects everyone else to the login page).
 */
require __DIR__ . '/../includes/core/auth.php';
require_login();
header('Location: /patients/select.php');
exit;
