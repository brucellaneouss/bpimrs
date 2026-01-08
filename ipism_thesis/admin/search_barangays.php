<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    http_response_code(403);
    exit;
}

require_once '../includes/config.php';

header('Content-Type: application/json');

$conn = getDBConnection();

$search = isset($_GET['q']) ? trim($_GET['q']) : '';

if (empty($search)) {
    echo json_encode([]);
    exit;
}

$query = "
    SELECT DISTINCT b.id, b.name, m.name as municipality_name
    FROM barangays b
    JOIN municipalities m ON b.municipality_id = m.id
    WHERE b.name LIKE ? OR m.name LIKE ?
    ORDER BY m.name, b.name
    LIMIT 10
";

$stmt = $conn->prepare($query);
$search_param = '%' . $search . '%';
$stmt->bind_param("ss", $search_param, $search_param);
$stmt->execute();
$result = $stmt->get_result();

$barangays = [];
while ($row = $result->fetch_assoc()) {
    $barangays[] = [
        'id' => $row['id'],
        'name' => $row['name'],
        'municipality_name' => $row['municipality_name'],
        'display' => $row['name'] . ' (' . $row['municipality_name'] . ')'
    ];
}

echo json_encode($barangays);
?>
