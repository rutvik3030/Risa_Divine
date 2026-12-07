<?php
// admin/db.php
declare(strict_types=1);

// Update these if your XAMPP setup is different (e.g., port 3306 or 3307)
$DB_HOST = '127.0.0.1';
$DB_USER = 'root';       // Default XAMPP user
$DB_PASS = '';           // Default XAMPP has no password (add one if you set it)
$DB_NAME = 'risa';
$DB_PORT = 3307;         // Use 3306 if your XAMPP MySQL runs on default port

try {
    $conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME, $DB_PORT);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    // Log error securely, don't show database details to the user
    error_log('DB connect failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Database connection error. Please try again later.');
}