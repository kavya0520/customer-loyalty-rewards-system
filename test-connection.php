<?php

// Diagnostic page: admins only (it reveals record counts).
require_once __DIR__ . '/config/bootstrap.php';

if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access denied.');
}

try {

    $tables = [
        "users",
        "products",
        "qr_codes",
        "rewards",
        "point_transactions",
        "redemptions",
        "scan_logs"
    ];

    echo "<h2>Database Verification</h2>";

    foreach ($tables as $table) {

        $stmt = $pdo->query("SELECT COUNT(*) FROM `$table`");

        $count = $stmt->fetchColumn();

        echo "<p style='color:green;'>✓ $table - Connected ($count records)</p>";
    }

} catch (PDOException $e) {

    echo "Error verifying tables.";

}
?>
