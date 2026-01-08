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

$id = $_POST['id'] ?? '';
$name = trim($_POST['name'] ?? '');

if (empty($id) || empty($name)) {
    echo json_encode(['success' => false, 'message' => 'ID and Barangay name are required']);
    exit;
}

// Get municipality_id for the barangay
$stmt = $conn->prepare("SELECT municipality_id FROM barangays WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 0) {
    echo json_encode(['success' => false, 'message' => 'Barangay not found']);
    exit;
}

$mun_id = $result->fetch_assoc()['municipality_id'];

// Check if barangay name already exists in the municipality (excluding current)
$stmt = $conn->prepare("SELECT id FROM barangays WHERE name = ? AND municipality_id = ? AND id != ?");
$stmt->bind_param("sii", $name, $mun_id, $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    echo json_encode(['success' => false, 'message' => 'This barangay already exists in the municipality']);
    exit;
}

// Update the barangay
$stmt = $conn->prepare("UPDATE barangays SET name = ? WHERE id = ?");
$stmt->bind_param("si", $name, $id);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Barangay updated successfully']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to update barangay']);
}

$stmt->close();
$conn->close();
?>
