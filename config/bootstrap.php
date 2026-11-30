<?php

// Configure secure PHP sessions before starting them.
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');

$isSecure = !empty($_SERVER['HTTPS'])
    && $_SERVER['HTTPS'] !== 'off';

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => $isSecure,
    'httponly' => true,
    'samesite' => 'Lax'
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Connect to the database.
require_once __DIR__ . '/database.php';

// Load security helpers.
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
