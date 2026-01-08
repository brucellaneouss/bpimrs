<?php
require_once 'includes/config.php';

$conn = getDBConnection();

// Insert test municipal user
$municipal_password = password_hash('municipal123', PASSWORD_DEFAULT);
$conn->query("INSERT INTO users (username, password, role, municipality_id) VALUES ('municipal_test', '$municipal_password', 'municipal', 1)");

// Insert test barangay user
$barangay_password = password_hash('barangay123', PASSWORD_DEFAULT);
$conn->query("INSERT INTO users (username, password, role, barangay_id) VALUES ('barangay_test', '$barangay_password', 'barangay', 1)");

echo "Test users created successfully.";
?>
