<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: ../login.php');
    exit;
}
require_once '../includes/config.php';

$conn = getDBConnection();

// Handle delete
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    header('Location: manage_users.php');
    exit;
}

// Handle add/edit
$error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = $_POST['username'];
    $password = $_POST['password'];
    $role = $_POST['role'];
    $municipality_id = $_POST['municipality_id'] ?: null;
    $barangay_id = $_POST['barangay_id'] ?: null;

    // Check for duplicate username
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $existing_user = $result->fetch_assoc();

    if (isset($_POST['id'])) {
        // Edit
        $id = $_POST['id'];
        if ($existing_user && $existing_user['id'] != $id) {
            $error = 'Username already exists. Please choose a different username.';
        } else {
            if ($password) {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET username=?, password=?, role=?, municipality_id=?, barangay_id=? WHERE id=?");
                $stmt->bind_param("ssssii", $username, $hashed, $role, $municipality_id, $barangay_id, $id);
            } else {
                $stmt = $conn->prepare("UPDATE users SET username=?, role=?, municipality_id=?, barangay_id=? WHERE id=?");
                $stmt->bind_param("sssii", $username, $role, $municipality_id, $barangay_id, $id);
            }
            $stmt->execute();
            header('Location: manage_users.php');
            exit;
        }
    } else {
        // Add
        if ($existing_user) {
            $error = 'Username already exists. Please choose a different username.';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (username, password, role, municipality_id, barangay_id) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $username, $hashed, $role, $municipality_id, $barangay_id);
            $stmt->execute();
            header('Location: manage_users.php');
            exit;
        }
    }
}

// Get users
$result = $conn->query("SELECT u.*, m.name as municipality_name, b.name as barangay_name FROM users u LEFT JOIN municipalities m ON u.municipality_id = m.id LEFT JOIN barangays b ON u.barangay_id = b.id");

// Get municipalities for dropdown
$municipalities = $conn->query("SELECT * FROM municipalities");

// Get barangays for dropdown
$barangays = $conn->query("SELECT b.*, m.name as municipality_name FROM barangays b JOIN municipalities m ON b.municipality_id = m.id");

$edit_user = null;
if (isset($_GET['edit'])) {
    $id = $_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $edit_user = $stmt->get_result()->fetch_assoc();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - Biliran Provincial Information Management and Reporting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/style.css">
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
            padding: 20px;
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
        .profile-dropdown {
            position: relative;
            display: inline-block;
        }
        .profile-dropdown .dropdown-menu {
            display: none;
            position: absolute;
            right: 0;
            top: 100%;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 10px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            min-width: 150px;
            z-index: 1000;
        }
        .profile-dropdown .dropdown-menu a {
            display: block;
            padding: 12px 16px;
            color: #666;
            text-decoration: none;
            transition: all 0.3s ease;
        }
        .profile-dropdown .dropdown-menu a:hover {
            background: rgba(59, 130, 246, 0.1);
            color: #3B82F6;
        }
        .profile-dropdown:hover .dropdown-menu {
            display: block;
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
            margin-bottom: 30px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        .card h2 {
            font-size: 20px;
            color: #333;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            color: #333;
            font-weight: 500;
        }
        .form-group input, .form-group select {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid rgba(0, 0, 0, 0.1);
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.5);
            color: #333;
            font-size: 16px;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .form-group input:focus, .form-group select:focus {
            outline: none;
            border-color: #3B82F6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        .form-group input::placeholder {
            color: #999;
        }
        button {
            width: 100%;
            padding: 14px;
            background: #3B82F6;
            color: #FFFFFF;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.3s ease, transform 0.2s ease;
        }
        button:hover {
            background: #2563EB;
            transform: translateY(-2px);
        }
        .search-input {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid rgba(0, 0, 0, 0.1);
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.5);
            color: #333;
            font-size: 16px;
            margin-bottom: 20px;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .search-input:focus {
            outline: none;
            border-color: #3B82F6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        .table {
            width: 100%;
            border-collapse: collapse;
            background: rgba(255, 255, 255, 0.8);
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
        }
        .table th, .table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        .table th {
            background: rgba(59, 130, 246, 0.1);
            color: #3B82F6;
            font-weight: 600;
        }
        .table tr:hover {
            background: rgba(59, 130, 246, 0.02);
        }
        .table a {
            color: #3B82F6;
            text-decoration: none;
            margin-right: 10px;
        }
        .table a:hover {
            text-decoration: underline;
        }
        .table .delete-link {
            color: #EF4444;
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
                padding: 20px;
            }
            .card {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="logo">
            <img src="../images/bpimrs-logo.png" alt="BPIMRS Logo">
        </div>
        <nav>
            <a href="dashboard.php">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="manage_users.php" class="active">
                <i class="fas fa-users"></i>
                <span>Users</span>
            </a>
            <a href="manage_municipalities.php">
                <i class="fas fa-city"></i>
                <span>Add Municipality and Barangay</span>
            </a>
            <a href="view_barangay_data.php">
                <i class="fas fa-home"></i>
                <span>View Barangays and Municipalities</span>
            </a>
            <a href="../messages.php">
                <i class="fas fa-envelope"></i>
                <span>Messages</span>
            </a>
        </nav>
    </div>
    <div class="main-content">
        <div class="top-bar">
            <div class="title">
                <h1>Biliran Provincial Information Management and Reporting System</h1>
                <p>Manage User Accounts</p>
            </div>
            <div class="indicators">
                <a href="../profile.php" style="color: #666; text-decoration: none;"><i class="fas fa-user"></i></a>
            </div>
        </div>
        <div class="content">
            <div class="card">
                <h2><?php echo $edit_user ? 'Edit User' : 'Add New User'; ?></h2>
                <?php if ($error): ?>
                    <div style="color: #EF4444; background: rgba(239, 68, 68, 0.1); border: 1px solid #EF4444; border-radius: 10px; padding: 10px; margin-bottom: 20px;">
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>
                <form method="POST" class="form" onsubmit="return validateForm()">
                    <?php if ($edit_user): ?>
                        <input type="hidden" name="id" value="<?php echo $edit_user['id']; ?>">
                    <?php endif; ?>
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" placeholder="Enter username" value="<?php echo $edit_user['username'] ?? ''; ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" placeholder="<?php echo $edit_user ? 'Leave blank to keep current' : 'Enter password (8+ chars, mixed case, number, symbol)'; ?>" <?php echo !$edit_user ? 'required' : ''; ?>>
                    </div>
                    <div class="form-group">
                        <label for="role">Role</label>
                        <select id="role" name="role" required onchange="toggleFields()">
                            <option value="">Select Role</option>
                            <option value="admin" <?php echo ($edit_user['role'] ?? '') == 'admin' ? 'selected' : ''; ?>>Admin</option>
                            <option value="municipal" <?php echo ($edit_user['role'] ?? '') == 'municipal' ? 'selected' : ''; ?>>Municipal</option>
                            <option value="barangay" <?php echo ($edit_user['role'] ?? '') == 'barangay' ? 'selected' : ''; ?>>Barangay</option>
                            <option value="household_encoder" <?php echo ($edit_user['role'] ?? '') == 'household_encoder' ? 'selected' : ''; ?>>Household Encoder</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="municipality_id">Municipality</label>
                        <select id="municipality_id" name="municipality_id" disabled onchange="filterBarangays()">
                            <option value="">Select Municipality</option>
                            <?php $municipalities->data_seek(0); while ($mun = $municipalities->fetch_assoc()): ?>
                                <option value="<?php echo $mun['id']; ?>" <?php echo ($edit_user['municipality_id'] ?? '') == $mun['id'] ? 'selected' : ''; ?>><?php echo $mun['name']; ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="barangay_id">Barangay</label>
                        <select id="barangay_id" name="barangay_id" disabled>
                            <option value="">Select Barangay</option>
                            <?php $barangays->data_seek(0); while ($bar = $barangays->fetch_assoc()): ?>
                                <option value="<?php echo $bar['id']; ?>" data-municipality="<?php echo $bar['municipality_id']; ?>" <?php echo ($edit_user['barangay_id'] ?? '') == $bar['id'] ? 'selected' : ''; ?>><?php echo $bar['name']; ?> (<?php echo $bar['municipality_name']; ?>)</option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <button type="submit"><?php echo $edit_user ? 'Update' : 'Add'; ?> User</button>
                </form>
            </div>

            <div class="card">
                <h2>Users List</h2>
                <input type="text" id="searchInput" class="search-input" placeholder="Search users...">
                <table class="table" id="dataTable">
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Municipality</th>
                        <th>Barangay</th>
                        <th>Actions</th>
                    </tr>
                    <?php while ($user = $result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo $user['id']; ?></td>
                            <td><?php echo $user['username']; ?></td>
                            <td><?php echo $user['role']; ?></td>
                            <td><?php echo $user['municipality_name'] ?? 'N/A'; ?></td>
                            <td><?php echo $user['barangay_name'] ?? 'N/A'; ?></td>
                            <td>
                                <a href="?edit=<?php echo $user['id']; ?>">Edit</a>
                                <a href="?delete=<?php echo $user['id']; ?>" class="delete-link" onclick="return confirm('Are you sure?')">Delete</a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </table>
            </div>
        </div>
    </div>
    <script>
        function toggleFields() {
            const role = document.getElementById('role').value;
            const munField = document.getElementById('municipality_id');
            const barField = document.getElementById('barangay_id');
            if (role === 'admin') {
                munField.style.display = 'none';
                barField.style.display = 'none';
                munField.disabled = true;
                barField.disabled = true;
                munField.required = false;
                barField.required = false;
            } else if (role === 'municipal') {
                munField.style.display = 'block';
                barField.style.display = 'none';
                munField.disabled = false;
                barField.disabled = true;
                munField.required = true;
                barField.required = false;
            } else if (role === 'barangay') {
                munField.style.display = 'block';
                barField.style.display = 'block';
                munField.disabled = false;
                barField.disabled = false;
                munField.required = true;
                barField.required = true;
            } else if (role === 'household_encoder') {
                munField.style.display = 'block';
                barField.style.display = 'block';
                munField.disabled = false;
                barField.disabled = false;
                munField.required = true;
                barField.required = true;
            } else {
                munField.style.display = 'none';
                barField.style.display = 'none';
                munField.disabled = true;
                barField.disabled = true;
                munField.required = false;
                barField.required = false;
            }
        }

        function validateForm() {
            const password = document.getElementById('password').value;
            const role = document.getElementById('role').value;
            const munId = document.getElementById('municipality_id').value;
            const barId = document.getElementById('barangay_id').value;

            if (role === 'municipal' && !munId) {
                alert('Municipality is required for municipal role.');
                return false;
            }
            if (role === 'barangay' && !barId) {
                alert('Barangay is required for barangay role.');
                return false;
            }
            if (role === 'household_encoder' && !barId) {
                alert('Barangay is required for household encoder role.');
                return false;
            }

            if (password && !isStrongPassword(password)) {
                alert('Password must be at least 8 characters, include uppercase, lowercase, number, and symbol. No common sequences.');
                return false;
            }

            return true;
        }

        function isStrongPassword(password) {
            if (password.length < 8) return false;
            if (!/[a-z]/.test(password)) return false;
            if (!/[A-Z]/.test(password)) return false;
            if (!/\d/.test(password)) return false;
            if (!/[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(password)) return false;
            // Check for common sequences
            const common = ['123456', 'password', 'qwerty', 'abc123', '111111', '123456789'];
            for (let seq of common) {
                if (password.toLowerCase().includes(seq)) return false;
            }
            return true;
        }

        function filterBarangays() {
            const selectedMunicipality = document.getElementById('municipality_id').value;
            const barangaySelect = document.getElementById('barangay_id');
            const options = barangaySelect.querySelectorAll('option');

            options.forEach(option => {
                if (option.value === '') {
                    option.style.display = 'block'; // Always show the default option
                } else {
                    const municipalityId = option.getAttribute('data-municipality');
                    if (municipalityId === selectedMunicipality) {
                        option.style.display = 'block';
                    } else {
                        option.style.display = 'none';
                    }
                }
            });
            // Reset barangay selection if the selected municipality changes
            barangaySelect.value = '';
        }

        // Initialize on load
        toggleFields();
        filterBarangays();

        // Search functionality
        document.getElementById('searchInput').addEventListener('keyup', function() {
            const filter = this.value.toLowerCase();
            const rows = document.querySelectorAll('#dataTable tr');
            rows.forEach((row, index) => {
                // Skip the header row
                if (index === 0) return;
                if (filter === '') {
                    row.style.display = 'table-row';
                    return;
                }
                const cells = row.querySelectorAll('td');
                let match = false;
                // Search only in ID (index 0) and Username (index 1) columns
                if (cells[0] && cells[0].textContent.toLowerCase().includes(filter)) {
                    match = true;
                }
                if (cells[1] && cells[1].textContent.toLowerCase().includes(filter)) {
                    match = true;
                }
                row.style.display = match ? 'table-row' : 'none';
            });
        });
    </script>

</body>
</html>
