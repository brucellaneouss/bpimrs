<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    exit('Unauthorized');
}
require_once 'includes/config.php';

$conn = getDBConnection();
$message_id = $_POST['message_id'];
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Verify the message belongs to the current user
$stmt = $conn->prepare("
    SELECT id FROM messages
    WHERE id = ? AND (recipient_id = ? OR (recipient_id IS NULL AND recipient_role = ?))
");
$stmt->bind_param("iis", $message_id, $user_id, $user_role);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    // Delete message attachments first
    $conn->query("DELETE FROM message_attachments WHERE message_id = $message_id");

    // Delete the message
    $conn->query("DELETE FROM messages WHERE id = $message_id");

    echo 'success';
} else {
    echo 'error';
}
?>
