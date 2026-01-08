<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    exit('Unauthorized');
}
require_once 'includes/config.php';

$conn = getDBConnection();
$message_id = $_GET['id'];
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Get message details
$stmt = $conn->prepare("
    SELECT m.*, u.username as sender_name, u.role as sender_role
    FROM messages m
    JOIN users u ON m.sender_id = u.id
    WHERE m.id = ? AND (m.recipient_id = ? OR (m.recipient_id IS NULL AND m.recipient_role = ?))
");
$stmt->bind_param("iis", $message_id, $user_id, $user_role);
$stmt->execute();
$message = $stmt->get_result()->fetch_assoc();

if (!$message) {
    exit('Message not found or access denied.');
}

// Mark as read
$conn->query("UPDATE messages SET is_read = TRUE WHERE id = $message_id");

// Get attachments
$attachments = $conn->query("SELECT * FROM message_attachments WHERE message_id = $message_id");
?>

<style>
    .message-details-container {
        background: #ffffff;
        border-radius: 16px;
        box-shadow: 0 6px 18px rgba(0, 0, 0, 0.08);
        padding: 30px 36px;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        color: #2c2c2c;
        max-height: 70vh;
        overflow-y: auto;
    }
    .message-details-container h3.subject {
        font-size: 24px;
        font-weight: 700;
        margin-bottom: 18px;
        color: #222222;
        letter-spacing: 0.02em;
    }
    .message-details-container .message-meta {
        font-size: 15px;
        color: #555555;
        margin-bottom: 14px;
        font-weight: 600;
    }
    .message-details-container .message-meta strong {
        color: #333333;
        font-weight: 700;
        margin-right: 6px;
    }
    .message-details-container .divider {
        height: 1px;
        background: #e5e5e5;
        margin: 20px 0 28px 0;
        border: none;
    }
    .message-details-container .message-body {
        font-size: 16px;
        line-height: 1.55;
        color: #444444;
        white-space: pre-wrap;
        margin-bottom: 28px;
    }
    .message-details-container h4.attachments-title {
        font-size: 18px;
        font-weight: 700;
        color: #222222;
        margin-bottom: 14px;
        letter-spacing: 0.01em;
    }
    .message-details-container .attachment-link {
        font-size: 14px;
        color: #3B82F6;
        font-weight: 600;
        margin: 8px 0;
        text-decoration: none;
        display: block;
        transition: color 0.3s ease;
    }
    .message-details-container .attachment-link:hover {
        text-decoration: underline;
        color: #2563EB;
    }
    .message-details-container .attachment-size {
        color: #666666;
        font-weight: 400;
        font-size: 13px;
        margin-left: 6px;
    }
    .message-details-container .actions {
        text-align: right;
        margin-top: 30px;
    }
    .message-details-container .btn-delete {
        background: #DC2626;
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 10px;
        cursor: pointer;
        font-size: 15px;
        font-weight: 600;
        transition: background 0.3s ease;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        box-shadow: 0 4px 12px rgba(220, 38, 38, 0.45);
    }
    .message-details-container .btn-delete:hover {
        background: #B91C1C;
        box-shadow: 0 6px 18px rgba(185, 28, 28, 0.65);
    }
    .message-details-container .btn-delete i {
        font-size: 17px;
    }
</style>

<div class="message-details-container">
    <h3 class="subject"><?php echo htmlspecialchars($message['subject']); ?></h3>
    <p class="message-meta"><strong>From:</strong> <?php echo htmlspecialchars($message['sender_name']); ?> (<?php echo ucfirst($message['sender_role']); ?>)</p>
    <p class="message-meta"><strong>Sent:</strong> <?php echo date('M d, Y H:i', strtotime($message['sent_at'])); ?></p>
    <hr class="divider">
    <p class="message-body"><?php echo nl2br(htmlspecialchars($message['message'])); ?></p>

    <?php if ($attachments->num_rows > 0): ?>
        <h4 class="attachments-title">Attachments:</h4>
        <?php while ($attachment = $attachments->fetch_assoc()): ?>
            <a href="<?php echo htmlspecialchars($attachment['file_path']); ?>" target="_blank" class="attachment-link">
                <?php echo htmlspecialchars($attachment['original_filename']); ?>
                <span class="attachment-size">(<?php echo number_format($attachment['file_size'] / 1024, 1); ?> KB)</span>
            </a>
        <?php endwhile; ?>
    <?php endif; ?>

    <div class="actions">
        <button onclick="deleteMessage(<?php echo $message_id; ?>)" class="btn-delete" aria-label="Delete Message">
            <i class="fas fa-trash"></i> Delete Message
        </button>
    </div>
</div>
