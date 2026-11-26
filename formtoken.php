<?php

ini_set('session.use_strict_mode', '1');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Strict'
]);

session_start();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

// Sicherheits-Token erzeugen
$_SESSION['form_token'] = bin2hex(random_bytes(32));
$_SESSION['form_time'] = time();

echo json_encode([
    'token' => $_SESSION['form_token']
]);