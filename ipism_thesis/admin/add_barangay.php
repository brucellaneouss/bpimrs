<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once '../includes/config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$conn = getDBConnection();

$municipality_id = $_POST['municipality_id'] ?? '';
$name = trim($_POST['name'] ?? '');

if (empty($municipality_id) || empty($name)) {
    echo json_encode(['success' => false, 'message' => 'Municipality ID and Barangay name are required']);
    exit;
}

// Check if barangay name already exists in the municipality
$stmt = $conn->prepare("SELECT id FROM barangays WHERE name = ? AND municipality_id = ?");
$stmt->bind_param("si", $name, $municipality_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    echo json_encode(['success' => false, 'message' => 'This barangay already exists in the municipality']);
    exit;
}

// Insert the new barangay
$stmt = $conn->prepare("INSERT INTO barangays (name, municipality_id) VALUES (?, ?)");
$stmt->bind_param("si", $name, $municipality_id);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Barangay added successfully']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to add barangay']);
}

$stmt->close();
$conn->close();
?>
