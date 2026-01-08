<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root'); // Change as needed
define('DB_PASS', ''); // Change as needed
define('DB_NAME', 'ipis');

// Create connection
function getDBConnection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }

    // Set charset to handle special characters in ENUM values
    $conn->set_charset("utf8mb4");

    return $conn;
}
?>
