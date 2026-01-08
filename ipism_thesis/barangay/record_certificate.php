<?php
session_start();
require_once '../includes/config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'barangay') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$conn = getDBConnection();

// Get POST data
$resident_id = $_POST['resident_id'] ?? null;
$certificate_type = $_POST['certificate_type'] ?? null;
$barangay = $_POST['barangay'] ?? null;
$municipality = $_POST['municipality'] ?? null;

if (!$resident_id || !$certificate_type || !$barangay || !$municipality) {
    echo json_encode(['success' => false, 'message' => 'Missing data']);
    exit;
}

// Insert into certificate_issuances
$stmt = $conn->prepare("INSERT INTO certificate_issuances (resident_id, certificate_type, issued_at, barangay, municipality) VALUES (?, ?, NOW(), ?, ?)");
$stmt->bind_param("isss", $resident_id, $certificate_type, $barangay, $municipality);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => 'Database error']);
}
