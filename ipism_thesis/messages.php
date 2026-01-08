<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
require_once 'includes/config.php';

$conn = getDBConnection();
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];
$municipality_id = $_SESSION['municipality_id'] ?? null;
$barangay_id = $_SESSION['barangay_id'] ?? null;

// Handle message sending
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    $recipient_role = $_POST['recipient_role'];
    $recipient_id = $_POST['recipient_id'] ?? null;
    $subject = $_POST['subject'];
    $message = $_POST['message'];

    // Handle role-based messaging
    if ($recipient_role === 'municipal') {
        // Send to all municipal users
        $municipal_users = $conn->query("SELECT id FROM users WHERE role = 'municipal'");
        while ($user = $municipal_users->fetch_assoc()) {
            $stmt = $conn->prepare("INSERT INTO messages (sender_id, recipient_id, recipient_role, subject, message) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("iisss", $user_id, $user['id'], $recipient_role, $subject, $message);
            $stmt->execute();
            $message_id = $conn->insert_id;

            // Handle file uploads for each recipient
            if (!empty($_FILES['attachments']['name'][0])) {
                $upload_dir = 'uploads/';
                foreach ($_FILES['attachments']['tmp_name'] as $key => $tmp_name) {
                    if ($_FILES['attachments']['error'][$key] == 0) {
                        $original_filename = $_FILES['attachments']['name'][$key];
                        $filename = uniqid() . '_' . basename($original_filename);
                        $file_path = $upload_dir . $filename;
                        $file_size = $_FILES['attachments']['size'][$key];

                        if (move_uploaded_file($tmp_name, $file_path)) {
                            $stmt = $conn->prepare("INSERT INTO message_attachments (message_id, filename, original_filename, file_path, file_size) VALUES (?, ?, ?, ?, ?)");
                            $stmt->bind_param("isssi", $message_id, $filename, $original_filename, $file_path, $file_size);
                            $stmt->execute();
                        }
                    }
                }
            }
        }
    } elseif ($recipient_role === 'barangay') {
        // Send to all barangay users
        $barangay_users = $conn->query("SELECT id FROM users WHERE role = 'barangay'");
        while ($user = $barangay_users->fetch_assoc()) {
            $stmt = $conn->prepare("INSERT INTO messages (sender_id, recipient_id, recipient_role, subject, message) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("iisss", $user_id, $user['id'], $recipient_role, $subject, $message);
            $stmt->execute();
            $message_id = $conn->insert_id;

            // Handle file uploads for each recipient
            if (!empty($_FILES['attachments']['name'][0])) {
                $upload_dir = 'uploads/';
                foreach ($_FILES['attachments']['tmp_name'] as $key => $tmp_name) {
                    if ($_FILES['attachments']['error'][$key] == 0) {
                        $original_filename = $_FILES['attachments']['name'][$key];
                        $filename = uniqid() . '_' . basename($original_filename);
                        $file_path = $upload_dir . $filename;
                        $file_size = $_FILES['attachments']['size'][$key];

                        if (move_uploaded_file($tmp_name, $file_path)) {
                            $stmt = $conn->prepare("INSERT INTO message_attachments (message_id, filename, original_filename, file_path, file_size) VALUES (?, ?, ?, ?, ?)");
                            $stmt->bind_param("isssi", $message_id, $filename, $original_filename, $file_path, $file_size);
                            $stmt->execute();
                        }
                    }
                }
            }
        }
    } elseif ($recipient_role === 'admin') {
        // Send to all admin users
        $admin_users = $conn->query("SELECT id FROM users WHERE role = 'admin'");
        while ($user = $admin_users->fetch_assoc()) {
            $stmt = $conn->prepare("INSERT INTO messages (sender_id, recipient_id, recipient_role, subject, message) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("iisss", $user_id, $user['id'], $recipient_role, $subject, $message);
            $stmt->execute();
            $message_id = $conn->insert_id;

            // Handle file uploads for each recipient
            if (!empty($_FILES['attachments']['name'][0])) {
                $upload_dir = 'uploads/';
                foreach ($_FILES['attachments']['tmp_name'] as $key => $tmp_name) {
                    if ($_FILES['attachments']['error'][$key] == 0) {
                        $original_filename = $_FILES['attachments']['name'][$key];
                        $filename = uniqid() . '_' . basename($original_filename);
                        $file_path = $upload_dir . $filename;
                        $file_size = $_FILES['attachments']['size'][$key];

                        if (move_uploaded_file($tmp_name, $file_path)) {
                            $stmt = $conn->prepare("INSERT INTO message_attachments (message_id, filename, original_filename, file_path, file_size) VALUES (?, ?, ?, ?, ?)");
                            $stmt->bind_param("isssi", $message_id, $filename, $original_filename, $file_path, $file_size);
                            $stmt->execute();
                        }
                    }
                }
            }
        }
    } elseif ($recipient_role === 'all') {
        // Send to all users
        $all_users = $conn->query("SELECT id FROM users WHERE id != $user_id");
        while ($user = $all_users->fetch_assoc()) {
            $stmt = $conn->prepare("INSERT INTO messages (sender_id, recipient_id, recipient_role, subject, message) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("iisss", $user_id, $user['id'], $recipient_role, $subject, $message);
            $stmt->execute();
            $message_id = $conn->insert_id;

            // Handle file uploads for each recipient
            if (!empty($_FILES['attachments']['name'][0])) {
                $upload_dir = 'uploads/';
                foreach ($_FILES['attachments']['tmp_name'] as $key => $tmp_name) {
                    if ($_FILES['attachments']['error'][$key] == 0) {
                        $original_filename = $_FILES['attachments']['name'][$key];
                        $filename = uniqid() . '_' . basename($original_filename);
                        $file_path = $upload_dir . $filename;
                        $file_size = $_FILES['attachments']['size'][$key];

                        if (move_uploaded_file($tmp_name, $file_path)) {
                            $stmt = $conn->prepare("INSERT INTO message_attachments (message_id, filename, original_filename, file_path, file_size) VALUES (?, ?, ?, ?, ?)");
                            $stmt->bind_param("isssi", $message_id, $filename, $original_filename, $file_path, $file_size);
                            $stmt->execute();
                        }
                    }
                }
            }
        }
    } else {
        // Single recipient (admin or direct)
        $stmt = $conn->prepare("INSERT INTO messages (sender_id, recipient_id, recipient_role, subject, message) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("iisss", $user_id, $recipient_id, $recipient_role, $subject, $message);
        $stmt->execute();
        $message_id = $conn->insert_id;

        // Handle file uploads
        if (!empty($_FILES['attachments']['name'][0])) {
            $upload_dir = 'uploads/';
            foreach ($_FILES['attachments']['tmp_name'] as $key => $tmp_name) {
                if ($_FILES['attachments']['error'][$key] == 0) {
                    $original_filename = $_FILES['attachments']['name'][$key];
                    $filename = uniqid() . '_' . basename($original_filename);
                    $file_path = $upload_dir . $filename;
                    $file_size = $_FILES['attachments']['size'][$key];

                    if (move_uploaded_file($tmp_name, $file_path)) {
                        $stmt = $conn->prepare("INSERT INTO message_attachments (message_id, filename, original_filename, file_path, file_size) VALUES (?, ?, ?, ?, ?)");
                        $stmt->bind_param("isssi", $message_id, $filename, $original_filename, $file_path, $file_size);
                        $stmt->execute();
                    }
                }
            }
        }
    }

    header('Location: messages.php?sent=1');
    exit;
}

// Get messages for current user
$messages_query = "
    SELECT m.*, u.username as sender_name, u.role as sender_role
    FROM messages m
    JOIN users u ON m.sender_id = u.id
    WHERE (m.recipient_id = ? OR (m.recipient_id IS NULL AND m.recipient_role = ?))
    ORDER BY m.sent_at DESC
";
$stmt = $conn->prepare($messages_query);
$stmt->bind_param("is", $user_id, $user_role);
$stmt->execute();
$messages = $stmt->get_result();

// Get users for recipient selection
$users_query = "SELECT id, username, role, municipality_id, barangay_id FROM users WHERE id != ? ORDER BY role, username";
$stmt = $conn->prepare($users_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$users = $stmt->get_result();

// Get municipalities for role-based messaging
$municipalities = $conn->query("SELECT id, name FROM municipalities ORDER BY name");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - Biliran Provincial Information Management and Reporting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #E9EEF5;
            display: flex;
            height: 100vh;
            overflow: hidden;
        }
        .sidebar {
            width: 250px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-right: 1px solid rgba(0, 0, 0, 0.1);
            display: flex;
            flex-direction: column;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
        }
        .sidebar .logo {
            padding: 10px 0;
            text-align: center;
            border-bottom: 1px solid rgba(0, 0, 0, 0.1);
        }
        .sidebar .logo img {
            width: 190px;
            height: auto;
            max-height: 100px;
            object-fit: contain;
        }
        .sidebar nav {
            flex: 1;
            padding: 20px 0;
        }
        .sidebar nav a {
            display: flex;
            align-items: center;
            padding: 15px 20px;
            color: #666;
            text-decoration: none;
            transition: all 0.3s ease;
            position: relative;
        }
        .sidebar nav a:hover {
            background: rgba(59, 130, 246, 0.1);
            color: #3B82F6;
            box-shadow: inset 0 0 10px rgba(59, 130, 246, 0.2);
        }
        .sidebar nav a.active {
            background: rgba(59, 130, 246, 0.1);
            color: #3B82F6;
            border-right: 3px solid #3B82F6;
        }
        .sidebar nav a i {
            margin-right: 15px;
            width: 20px;
            text-align: center;
        }
        .main-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        .top-bar {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            padding: 20px 30px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        .top-bar .title h1 {
            font-size: 24px;
            color: #333;
            font-weight: 600;
        }
        .top-bar .title p {
            font-size: 14px;
            color: #666;
            margin-top: 5px;
        }
        .top-bar .indicators {
            display: flex;
            gap: 15px;
        }
        .top-bar .indicators i {
            font-size: 18px;
            color: #666;
            cursor: pointer;
            transition: color 0.3s ease;
        }
        .top-bar .indicators i:hover {
            color: #3B82F6;
        }
        .top-bar .indicators .fa-user {
            cursor: pointer;
        }
        .content {
            flex: 1;
            padding: 30px;
            overflow: hidden;
            position: relative;
        }
        .messages-list {
            width: 100%;
            height: 100%;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            position: relative;
            overflow: hidden;
        }
        .messages-list h3 {
            font-size: 18px;
            color: #333;
            margin-bottom: 20px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .messages-list h3 .badge {
            background: #3B82F6;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }
        .messages-list-content {
            max-height: calc(100% - 80px);
            overflow-y: auto;
        }
        .message-item {
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            padding: 15px;
            cursor: pointer;
            transition: all 0.3s ease;
            border-radius: 10px;
            margin-bottom: 10px;
            position: relative;
        }
        .message-item:hover {
            background: rgba(59, 130, 246, 0.05);
            transform: translateX(5px);
        }
        .message-item.unread {
            background: rgba(59, 130, 246, 0.1);
            font-weight: 600;
            border-left: 4px solid #3B82F6;
        }
        .message-item.unread::after {
            content: '';
            position: absolute;
            top: 15px;
            right: 15px;
            width: 8px;
            height: 8px;
            background: #3B82F6;
            border-radius: 50%;
        }
        .message-item .sender {
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
            font-size: 14px;
        }
        .message-item .subject {
            color: #666;
            font-size: 13px;
            margin-bottom: 5px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .message-item .timestamp {
            color: #999;
            font-size: 11px;
        }
        .fab {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: #3B82F6;
            color: white;
            border: none;
            border-radius: 12px;
            padding: 12px 24px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
            display: flex;
            align-items: center;
            gap: 8px;
            z-index: 1000;
            white-space: nowrap;
        }
        .fab:hover {
            background: #2563EB;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(59, 130, 246, 0.4);
        }
        .fab i {
            font-size: 16px;
        }
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(8px);
            z-index: 999;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.3s ease, visibility 0.3s ease;
        }
        .modal-overlay.active {
            opacity: 1;
            visibility: visible;
        }
        .modal {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) scale(0.95);
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(15px);
            border-radius: 16px;
            padding: 40px;
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.4);
            max-width: 650px;
            width: 95%;
            max-height: 85vh;
            overflow-y: auto;
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transition: all 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94);
        }
        .modal.active {
            opacity: 1;
            visibility: visible;
            transform: translate(-50%, -50%) scale(1);
        }
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.08);
        }
        .modal-header h3 {
            font-size: 22px;
            color: #1f2937;
            font-weight: 700;
            margin: 0;
            letter-spacing: -0.025em;
        }
        .modal-close {
            background: none;
            border: none;
            font-size: 28px;
            color: #6b7280;
            cursor: pointer;
            transition: all 0.2s ease;
            padding: 4px;
            border-radius: 8px;
        }
        .modal-close:hover {
            color: #3B82F6;
            background: rgba(59, 130, 246, 0.1);
        }
        .form-group {
            margin-bottom: 24px;
            position: relative;
        }
        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 600;
            color: #374151;
            font-size: 15px;
            letter-spacing: -0.01em;
        }
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid rgba(0, 0, 0, 0.08);
            border-radius: 10px;
            font-size: 15px;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            transition: all 0.3s ease;
            font-family: 'Poppins', sans-serif;
            color: #1f2937;
        }
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #3B82F6;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.12);
            background: rgba(255, 255, 255, 1);
        }
        .form-group textarea {
            resize: vertical;
            min-height: 140px;
            padding-right: 16px;
            line-height: 1.6;
        }
        .form-group .icon {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
            font-size: 18px;
            pointer-events: none;
        }
        .form-group textarea + .icon {
            top: 20px;
            transform: none;
        }
        .file-input-wrapper {
            position: relative;
            display: inline-block;
            width: 100%;
        }
        .file-input-wrapper input[type="file"] {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }
        .file-input-wrapper .file-label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 16px;
            border: 2px dashed rgba(0, 0, 0, 0.12);
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            cursor: pointer;
            transition: all 0.3s ease;
            color: #6b7280;
            font-size: 15px;
            font-weight: 500;
            text-align: center;
        }
        .file-input-wrapper .file-label:hover {
            border-color: #3B82F6;
            background: rgba(59, 130, 246, 0.06);
            color: #3B82F6;
        }
        .file-input-wrapper .file-label i {
            font-size: 20px;
            color: #3B82F6;
        }
        .btn {
            padding: 14px 28px;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #3B82F6;
            color: white;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-family: 'Poppins', sans-serif;
            letter-spacing: -0.01em;
        }
        .btn:hover {
            background: #2563EB;
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(59, 130, 246, 0.4);
        }
        .btn.cancel {
            background: #6b7280;
        }
        .btn.cancel:hover {
            background: #4b5563;
            box-shadow: 0 8px 25px rgba(107, 114, 128, 0.4);
        }
        .attachments {
            margin-top: 10px;
        }
        .attachment-link {
            display: block;
            margin: 5px 0;
            color: #3B82F6;
            text-decoration: none;
        }
        .attachment-link:hover {
            text-decoration: underline;
        }
        .success-message {
            background: #D1FAE5;
            color: #065F46;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            border-left: 4px solid #10B981;
            position: absolute;
            top: 20px;
            left: 20px;
            right: 20px;
            z-index: 100;
        }
        @media (max-width: 768px) {
            .sidebar {
                width: 60px;
            }
            .sidebar nav a span {
                display: none;
            }
            .content {
                padding: 15px;
            }
            .messages-container {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="logo">
            <img src="images/bpimrs-logo.png" alt="BPIMRS Logo">
        </div>
        <nav>
            <?php if ($user_role === 'admin'): ?>
                <a href="admin/dashboard.php">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
                <a href="admin/manage_users.php">
                    <i class="fas fa-users"></i>
                    <span>Users</span>
                </a>
                <a href="admin/manage_municipalities.php">
                    <i class="fas fa-city"></i>
                    <span>Add Municipality and Barangay</span>
                </a>
                <a href="admin/view_barangay_data.php">
                    <i class="fas fa-home"></i>
                    <span>View Barangays and Municipalities</span>
                </a>
                <a href="messages.php" class="active">
                    <i class="fas fa-envelope"></i>
                    <span>Messages</span>
                </a>
            <?php elseif ($user_role === 'municipal'): ?>
                <a href="municipal/dashboard.php">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
                <a href="municipal/municipality.php?id=<?php echo $_SESSION['municipality_id']; ?>">
                    <i class="fas fa-city"></i>
                    <span>Access Municipality</span>
                </a>
                <a href="messages.php" class="active">
                    <i class="fas fa-envelope"></i>
                    <span>Messages</span>
                </a>
            <?php elseif ($user_role === 'barangay'): ?>
                <a href="barangay/dashboard.php?barangay_id=<?php echo $barangay_id; ?>">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
                <a href="barangay/residents.php?barangay_id=<?php echo $barangay_id; ?>">
                    <i class="fas fa-users"></i>
                    <span>Households</span>
                </a>
                <a href="messages.php" class="active">
                    <i class="fas fa-envelope"></i>
                    <span>Messages</span>
                </a>
            <?php elseif ($user_role === 'household_encoder'): ?>
                <a href="household_encoder/dashboard.php">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
                <a href="household_encoder/household_profile.php">
                    <i class="fas fa-users"></i>
                    <span>Household Profile</span>
                </a>
                <a href="household_encoder/add_resident.php">
                    <i class="fas fa-user-plus"></i>
                    <span>Add Household</span>
                </a>
                <a href="messages.php" class="active">
                    <i class="fas fa-envelope"></i>
                    <span>Messages</span>
                </a>
            <?php endif; ?>
        </nav>
    </div>
    <div class="main-content">
        <div class="top-bar">
            <div class="title">
                <h1>Messages</h1>
                <p>Communicate with other users</p>
            </div>
            <div class="indicators">
                <i class="fas fa-user" onclick="window.location.href='profile.php'"></i>
            </div>
        </div>
        <div class="content">
            <?php if (isset($_GET['sent'])): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i> Message sent successfully!
                </div>
            <?php endif; ?>

            <div class="messages-list">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 style="margin: 0;">Inbox <span class="badge"><?php echo $messages->num_rows; ?></span></h3>
                <button onclick="openComposeModal()" class="btn" style="padding: 12px 24px; border-radius: 12px; background: #3B82F6; color: white; border: none; cursor: pointer; font-weight: 600; font-size: 14px;">
                    Compose New Message
                </button>
            </div>
            <div class="messages-list-content">
                <?php while ($msg = $messages->fetch_assoc()): ?>
                    <div class="message-item <?php echo !$msg['is_read'] ? 'unread' : ''; ?>" onclick="showMessageModal(<?php echo $msg['id']; ?>)">
                        <div class="sender"><?php echo htmlspecialchars($msg['sender_name']); ?> (<?php echo ucfirst($msg['sender_role']); ?>)</div>
                        <div class="subject"><?php echo htmlspecialchars($msg['subject']); ?></div>
                        <div class="timestamp"><?php echo date('M d, Y H:i', strtotime($msg['sent_at'])); ?></div>
                    </div>
                <?php endwhile; ?>
            </div>
        </div>
        </div>

        <!-- Message Detail Modal -->
        <div class="modal-overlay" id="message-modal-overlay">
            <div class="modal" id="message-modal">
                <div class="modal-header">
                    <h3>Message Details</h3>
                    <button class="modal-close" onclick="closeMessageModal()">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div id="message-content">
                    <!-- Message content will be loaded here -->
                </div>
            </div>
        </div>

        <!-- Compose Modal -->
        <div class="modal-overlay" id="compose-modal-overlay">
            <div class="modal" id="compose-modal">
                <div class="modal-header">
                    <h3>Compose New Message</h3>
                    <button class="modal-close" onclick="closeComposeModal()">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <div class="form-group">
                        <label>Recipient Type:</label>
                        <select name="recipient_role" id="recipient_role" onchange="updateRecipients()" required>
                            <option value="">Select recipient type</option>
                            <option value="admin">Admin</option>
                            <option value="municipal">Municipal Officers</option>
                            <option value="barangay">Barangay Staff</option>
                            <option value="all">All Users</option>
                            <option value="direct">Specific User</option>
                        </select>
                        <i class="fas fa-users icon"></i>
                    </div>

                    <div class="form-group" id="recipient_select" style="display: none;">
                        <label>Recipient:</label>
                        <select name="recipient_id">
                            <option value="">Select user</option>
                            <?php while ($user = $users->fetch_assoc()): ?>
                                <option value="<?php echo $user['id']; ?>" data-role="<?php echo $user['role']; ?>">
                                    <?php echo htmlspecialchars($user['username']); ?> (<?php echo ucfirst($user['role']); ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                        <i class="fas fa-user icon"></i>
                    </div>

                    <div class="form-group">
                        <label>Subject:</label>
                        <input type="text" name="subject" required>
                        <i class="fas fa-heading icon"></i>
                    </div>

                    <div class="form-group">
                        <label>Message:</label>
                        <textarea name="message" rows="5" required></textarea>
                        <i class="fas fa-comment icon"></i>
                    </div>

                    <div class="form-group">
                        <label>Attachments (optional):</label>
                        <div class="file-input-wrapper">
                            <input type="file" name="attachments[]" multiple accept="image/*,.pdf,.doc,.docx,.txt" id="file-input">
                            <div class="file-label">
                                <i class="fas fa-paperclip"></i>
                                <span>Choose files or drag and drop</span>
                            </div>
                        </div>
                        <small style="color: #666; font-size: 12px; margin-top: 5px; display: block;">Allowed: Images, PDF, Word documents, Text files</small>
                    </div>

                    <div style="display: flex; gap: 10px; margin-top: 25px;">
                        <button type="button" class="btn cancel" onclick="closeComposeModal()">Cancel</button>
                        <button type="submit" name="send_message" class="btn">
                            <i class="fas fa-paper-plane"></i>
                            Send Message
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function showMessageModal(messageId) {
            fetch('get_message.php?id=' + messageId)
                .then(response => response.text())
                .then(data => {
                    document.getElementById('message-content').innerHTML = data;
                    document.getElementById('message-modal-overlay').classList.add('active');
                    document.getElementById('message-modal').classList.add('active');
                });
        }

        function closeMessageModal() {
            document.getElementById('message-modal-overlay').classList.remove('active');
            document.getElementById('message-modal').classList.remove('active');
        }

        function openComposeModal() {
            document.getElementById('compose-modal-overlay').classList.add('active');
            document.getElementById('compose-modal').classList.add('active');
        }

        function closeComposeModal() {
            document.getElementById('compose-modal-overlay').classList.remove('active');
            document.getElementById('compose-modal').classList.remove('active');
        }

        function updateRecipients() {
            const role = document.getElementById('recipient_role').value;
            const recipientSelect = document.getElementById('recipient_select');
            const recipientOptions = recipientSelect.querySelector('select').options;

            if (role === 'direct') {
                recipientSelect.style.display = 'block';
                for (let i = 1; i < recipientOptions.length; i++) {
                    recipientOptions[i].style.display = 'block';
                }
            } else if (role) {
                recipientSelect.style.display = 'none';
            } else {
                recipientSelect.style.display = 'none';
            }
        }

        // File input handling
        document.getElementById('file-input').addEventListener('change', function(e) {
            const files = e.target.files;
            const label = document.querySelector('.file-label span');
            if (files.length > 0) {
                label.textContent = `${files.length} file(s) selected`;
            } else {
                label.textContent = 'Choose files or drag and drop';
            }
        });

        // Close modals when clicking overlay
        document.getElementById('message-modal-overlay').addEventListener('click', function(e) {
            if (e.target === this) {
                closeMessageModal();
            }
        });

        document.getElementById('compose-modal-overlay').addEventListener('click', function(e) {
            if (e.target === this) {
                closeComposeModal();
            }
        });

        function deleteMessage(messageId) {
            if (confirm('Are you sure you want to delete this message? This action cannot be undone.')) {
                fetch('delete_message.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'message_id=' + messageId
                })
                .then(response => response.text())
                .then(data => {
                    if (data === 'success') {
                        closeMessageModal();
                        location.reload(); // Refresh to update the message list
                    } else {
                        alert('Error deleting message. Please try again.');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error deleting message. Please try again.');
                });
            }
        }

        // Hide success message after 3 seconds
        const successMessage = document.querySelector('.success-message');
        if (successMessage) {
            setTimeout(function() {
                successMessage.style.opacity = '0';
                setTimeout(function() {
                    successMessage.style.display = 'none';
                }, 300);
            }, 3000);
        }
    </script>
</body>
</html>
</html>
