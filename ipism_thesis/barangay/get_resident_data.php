<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'barangay') {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once '../includes/config.php';
$conn = getDBConnection();

$resident_id = (int) ($_GET['resident_id'] ?? 0);

if ($resident_id <= 0) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Invalid resident ID']);
    exit;
}

// Get resident details
$stmt = $conn->prepare("
    SELECT 
        r.*,
        b.name as barangay_name,
        m.name as municipality_name,
        h.sitio_purok
    FROM residents r
    LEFT JOIN barangays b ON r.barangay_id = b.id
    LEFT JOIN municipalities m ON b.municipality_id = m.id
    LEFT JOIN households h ON r.household_id = h.id
    WHERE r.id = ?
");
$stmt->bind_param("i", $resident_id);
$stmt->execute();
$result = $stmt->get_result();
$resident = $result->fetch_assoc();

if (!$resident) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Resident not found']);
    exit;
}

// Format data for placeholders
$data = [
    'full_name' => trim($resident['firstname'] . ' ' . ($resident['middlename'] ? $resident['middlename'] . ' ' : '') . $resident['lastname']),
    'full_name_with_middle' => trim($resident['firstname'] . ' ' . $resident['middlename'] . ' ' . $resident['lastname']),
    'first_name' => $resident['firstname'],
    'last_name' => $resident['lastname'],
    'middle_name' => $resident['middlename'],
    'age' => $resident['age'],
    'civil_status' => $resident['civil_status'],
    'birthdate' => $resident['birthdate'] ? date('F j, Y', strtotime($resident['birthdate'])) : '',
    'address' => ($resident['sitio_purok'] ? $resident['sitio_purok'] . ', ' : '') . $resident['barangay_name'] . ', ' . $resident['municipality_name'],
    'barangay' => $resident['barangay_name'],
    'municipality' => $resident['municipality_name']
];

header('Content-Type: application/json');
echo json_encode($data);
?>