<?php

function requireLogin(): void
{
    if (empty($_SESSION['user'])) {
        header('Location: ../login.php');
        exit;
    }
}

function requireCustomer(): void
{
    requireLogin();

    if ($_SESSION['user']['role'] !== 'customer') {
        http_response_code(403);
        exit('Access denied.');
    }
}

function requireAdmin(): void
{
    requireLogin();

    if ($_SESSION['user']['role'] !== 'admin') {
        http_response_code(403);
        exit('Access denied.');
    }
}

function escape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}
