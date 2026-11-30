<?php

require_once __DIR__ . '/env.php';

// Values come from .env (see .env.example). The defaults match a standard
// local XAMPP installation, so the project works without a .env file.
$host     = env('DB_HOST', 'localhost');
$dbname   = env('DB_NAME', 'customer_loyalty_db');
$username = env('DB_USER', 'root');
$password = env('DB_PASS', '');

try {

    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    // Enable PDO error reporting
    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    // Fetch database records as associative arrays
    $pdo->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    error_log("Database connection failed: " . $e->getMessage());

    http_response_code(500);
    exit("Unable to connect to the database. Please try again later.");

}
