<?php
/**
 * Admin-only QR image endpoint.
 *
 * QR images contain secret one-time tokens, so the uploads/qr-codes folder is
 * not directly accessible from the web. Only a logged-in admin can view them
 * through this script.
 */

require_once '../config/bootstrap.php';
requireAdmin();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(404);
    exit;
}

$file = dirname(__DIR__) . '/uploads/qr-codes/' . $id . '.png';

if (!is_file($file)) {
    http_response_code(404);
    exit;
}

header('Content-Type: image/png');
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($file);
