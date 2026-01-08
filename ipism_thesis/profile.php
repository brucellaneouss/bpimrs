<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
require_once 'includes/config.php';

$conn = getDBConnection();

// Get user info
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT u.*, m.name as municipality_name, b.name as barangay_name FROM users u LEFT JOIN municipalities m ON u.municipality_id = m.id LEFT JOIN barangays b ON u.barangay_id = b.id WHERE u.id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $phone = $_POST['phone'];
    $email = $_POST['email'];

    // Handle profile picture upload
    $profile_pic = $user['profile_pic'];
    if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] == 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['profile_pic']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (in_array($ext, $allowed)) {
            $new_filename = 'profile_' . $user_id . '_' . time() . '.' . $ext;
            $upload_path = 'images/' . $new_filename;

            if (move_uploaded_file($_FILES['profile_pic']['tmp_name'], $upload_path)) {
                $profile_pic = $upload_path;
            }
        }
    }

    $stmt = $conn->prepare("UPDATE users SET phone=?, email=?, profile_pic=? WHERE id=?");
    $stmt->bind_param("sssi", $phone, $email, $profile_pic, $user_id);
    $stmt->execute();

    header('Location: profile.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile - Biliran Provincial Information Management and Reporting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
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
            align-items: center;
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
        .content {
            flex: 1;
            padding: 30px;
            overflow-y: auto;
        }
        .card {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            margin-bottom: 30px;
        }
        .card h3 {
            font-size: 18px;
            color: #333;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .profile-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .profile-pic {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            margin: 0 auto 20px;
            border: 4px solid #3B82F6;
            object-fit: cover;
        }
        .profile-name {
            font-size: 24px;
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
        }
        .profile-role {
            font-size: 16px;
            color: #666;
        }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }
        .info-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            background: rgba(59, 130, 246, 0.05);
            border-radius: 10px;
            border: 1px solid rgba(59, 130, 246, 0.1);
        }
        .info-item label {
            font-weight: 500;
            color: #333;
        }
        .info-item span {
            color: #666;
        }
        .settings-section {
            margin-top: 30px;
        }
        .settings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        .setting-item {
            padding: 20px;
            background: rgba(59, 130, 246, 0.05);
            border-radius: 10px;
            border: 1px solid rgba(59, 130, 246, 0.1);
            text-align: center;
        }
        .setting-item h4 {
            font-size: 16px;
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
        }
        .setting-item p {
            color: #666;
            font-size: 14px;
            margin-bottom: 15px;
        }
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #3B82F6;
            color: white;
        }
        .btn:hover {
            background: #2563EB;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }
        .btn-danger {
            background: #EF4444;
        }
        .btn-danger:hover {
            background: #DC2626;
        }
        .switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
        }
        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 24px;
        }
        .slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }
        input:checked + .slider {
            background-color: #3B82F6;
        }
        input:checked + .slider:before {
            transform: translateX(26px);
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #333;
        }
        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid rgba(0, 0, 0, 0.1);
            border-radius: 10px;
            font-size: 14px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
        }
        .form-group input:focus {
            outline: none;
            border-color: #3B82F6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(5px);
        }
        .modal-content {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            margin: 10% auto;
            padding: 30px;
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 20px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }
        .close:hover {
            color: #3B82F6;
        }
        @media (max-width: 768px) {
            .sidebar {
                width: 60px;
            }
            .sidebar .logo h2 {
                display: none;
            }
            .sidebar nav a span {
                display: none;
            }
            .content {
                padding: 15px;
            }
            .info-grid {
                grid-template-columns: 1fr;
            }
            .settings-grid {
                grid-template-columns: 1fr;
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
            <?php if ($_SESSION['role'] == 'admin'): ?>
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
                    <span>Municipalities</span>
                </a>
                <a href="admin/view_barangay_data.php">
                    <i class="fas fa-home"></i>
                    <span>Barangays</span>
                </a> 
            <?php elseif ($_SESSION['role'] == 'municipal'): ?>
                <a href="municipal/dashboard.php">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
                <a href="municipal/municipality.php">
                    <i class="fas fa-city"></i>
                    <span>Access Municipality</span>
                </a>
            <?php elseif ($_SESSION['role'] == 'barangay'): ?>
                <a href="barangay/dashboard.php">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
                <a href="barangay/residents.php?barangay_id=<?php echo $_SESSION['barangay_id']; ?>">
                    <i class="fas fa-users"></i>
                    <span>Households</span>
                </a>
            <?php elseif ($_SESSION['role'] == 'household_encoder'): ?>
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
            <?php endif; ?>
            <a href="messages.php">
                <i class="fas fa-envelope"></i>
                <span>Messages</span>
            </a>
            <a href="profile.php" class="active">
                <i class="fas fa-user"></i>
                <span>Profile</span>
            </a>
        </nav>
    </div>
    <div class="main-content">
        <div class="top-bar">
            <div class="title">
                <h1>Profile</h1>
                <p>Manage your account information</p>
            </div>
            <div class="indicators">
                <i class="fas fa-user" onclick="window.location.href='profile.php'"></i>
            </div>
        </div>
        <div class="content">
            <div class="card profile-header">
                <img src="<?php echo $user['profile_pic']; ?>" alt="Profile Picture" class="profile-pic">
                <div class="profile-name"><?php echo $user['username']; ?></div>
                <div class="profile-role"><?php echo ucfirst($user['role']); ?> User</div>
            </div>

            <div class="card">
                <h3>Profile Information</h3>
                <div class="info-grid">
                    <div class="info-item">
                        <label>Username:</label>
                        <span><?php echo $user['username']; ?></span>
                    </div>
                    <div class="info-item">
                        <label>Email:</label>
                        <span><?php echo $user['email'] ?: 'Not set'; ?></span>
                    </div>
                    <div class="info-item">
                        <label>Phone:</label>
                        <span><?php echo $user['phone'] ?: 'Not set'; ?></span>
                    </div>
                    <div class="info-item">
                        <label>Role:</label>
                        <span><?php echo ucfirst($user['role']); ?></span>
                    </div>
                    <?php if ($user['role'] == 'municipal' && $user['municipality_name']): ?>
                        <div class="info-item">
                            <label>Municipality:</label>
                            <span><?php echo $user['municipality_name']; ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if ($user['role'] == 'barangay' && $user['barangay_name']): ?>
                        <div class="info-item">
                            <label>Barangay:</label>
                            <span><?php echo $user['barangay_name']; ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card settings-section">
                <h3>Account Settings</h3>
                <div class="settings-grid">
                    <div class="setting-item">
                        <h4>Dark Mode</h4>
                        <p>Toggle dark mode theme</p>
                        <label class="switch">
                            <input type="checkbox" id="darkModeToggle">
                            <span class="slider"></span>
                        </label>
                    </div>
                    <div class="setting-item">
                        <h4>Profile Details</h4>
                        <p>Update your personal information</p>
                        <button class="btn" onclick="openModal('profileModal')">Edit Profile</button>
                    </div>
                    <div class="setting-item">
                        <h4>Settings</h4>
                        <p>Additional account settings</p>
                        <button class="btn" onclick="alert('Settings feature coming soon!')">Settings</button>
                    </div>
                    <div class="setting-item">
                        <h4>Logout</h4>
                        <p>Sign out of your account</p>
                        <button class="btn btn-danger" onclick="window.location.href='logout.php'">Logout</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Profile Edit Modal -->
    <div id="profileModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('profileModal')">&times;</span>
            <h3>Edit Profile</h3>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="update_profile" value="1">
                <div class="form-group">
                    <label>Profile Picture:</label>
                    <input type="file" name="profile_pic" accept="image/*">
                </div>
                <div class="form-group">
                    <label>Phone:</label>
                    <input type="text" name="phone" value="<?php echo $user['phone']; ?>" placeholder="Enter phone number">
                </div>
                <div class="form-group">
                    <label>Email:</label>
                    <input type="email" name="email" value="<?php echo $user['email']; ?>" placeholder="Enter email address">
                </div>
                <button type="submit" class="btn">Update Profile</button>
            </form>
        </div>
    </div>

    <script>
        // Dark mode toggle (placeholder functionality)
        document.getElementById('darkModeToggle').addEventListener('change', function() {
            if (this.checked) {
                alert('Dark mode enabled! (UI update coming soon)');
            } else {
                alert('Dark mode disabled! (UI update coming soon)');
            }
        });

        // Modal functions
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'block';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target.className === 'modal') {
                event.target.style.display = 'none';
            }
        }
    </script>
</body>
</html>
