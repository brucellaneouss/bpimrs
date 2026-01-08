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
    $stmt = $conn->prepare("DELETE FROM municipalities WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    header('Location: manage_municipalities.php');
    exit;
}

// Handle add/edit
$error_message = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);

    if (isset($_POST['id'])) {
        // Edit
        $id = $_POST['id'];
        // Check if name already exists for other municipalities
        $stmt = $conn->prepare("SELECT id FROM municipalities WHERE name = ? AND id != ?");
        $stmt->bind_param("si", $name, $id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $error_message = 'This municipality already exists.';
        } else {
            $stmt = $conn->prepare("UPDATE municipalities SET name=? WHERE id=?");
            $stmt->bind_param("si", $name, $id);
            $stmt->execute();
            header('Location: manage_municipalities.php');
            exit;
        }
    } else {
        // Add
        // Check if name already exists
        $stmt = $conn->prepare("SELECT id FROM municipalities WHERE name = ?");
        $stmt->bind_param("s", $name);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $error_message = 'This municipality already exists.';
        } else {
            $stmt = $conn->prepare("INSERT INTO municipalities (name) VALUES (?)");
            $stmt->bind_param("s", $name);
            $stmt->execute();
            header('Location: manage_municipalities.php');
            exit;
        }
    }
}

// Get municipalities
$result = $conn->query("SELECT * FROM municipalities");

// Get barangays grouped by municipality
$barangays_query = $conn->query("SELECT b.*, m.name as municipality_name FROM barangays b JOIN municipalities m ON b.municipality_id = m.id ORDER BY m.name, b.name");
$barangays_by_mun = [];
while ($bar = $barangays_query->fetch_assoc()) {
    $barangays_by_mun[$bar['municipality_id']][] = $bar;
}

$edit_mun = null;
if (isset($_GET['edit'])) {
    $id = $_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM municipalities WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $edit_mun = $stmt->get_result()->fetch_assoc();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Municipalities - Biliran Provincial Information Management and Reporting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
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
        .search-container {
            margin-bottom: 20px;
        }
        .search-container input {
            width: 100%;
            padding: 12px;
            border: 1px solid rgba(0, 0, 0, 0.1);
            border-radius: 10px;
            font-size: 14px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
        }
        .table-container {
            overflow-x: auto;
        }
        .table {
            width: 100%;
            border-collapse: collapse;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        .table th {
            background: rgba(59, 130, 246, 0.1);
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #333;
            border-bottom: 1px solid rgba(0, 0, 0, 0.1);
        }
        .table td {
            padding: 15px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        .table tr:hover {
            background: rgba(59, 130, 246, 0.02);
        }
        .municipality-row {
            cursor: pointer;
        }
        .municipality-row .municipality-name {
            color: #3B82F6;
            font-weight: 500;
            transition: color 0.3s ease;
        }
        .municipality-row .municipality-name:hover {
            color: #2563EB;
        }
        .barangay-row {
            background: rgba(59, 130, 246, 0.05);
            display: none;
        }
        .barangay-row td {
            padding-left: 40px;
            border-bottom: 1px solid rgba(59, 130, 246, 0.1);
        }
        .barangay-row .barangay-name {
            font-weight: 400;
            color: #666;
        }
        .expand-icon {
            margin-left: 10px;
            transition: transform 0.3s ease;
        }
        .expand-icon.expanded {
            transform: rotate(90deg);
        }
        .action-links {
            display: flex;
            gap: 10px;
        }
        .action-links a {
            padding: 6px 12px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 12px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        .action-links a:first-child {
            background: #10B981;
            color: white;
        }
        .action-links a:first-child:hover {
            background: #059669;
        }
        .action-links a:last-child {
            background: #EF4444;
            color: white;
        }
        .action-links a:last-child:hover {
            background: #DC2626;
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
            <a href="manage_users.php">
                <i class="fas fa-users"></i>
                <span>Users</span>
            </a>
            <a href="manage_municipalities.php" class="active">
                <i class="fas fa-city"></i>
                <span>Municipalities and Barangay</span>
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
                <h1>Manage Municipalities</h1>
                <p><?php echo $edit_mun ? 'Edit Municipality' : 'Add New Municipality'; ?></p>
            </div>
            <div class="indicators">
                <a href="../profile.php" style="color: #666; text-decoration: none;"><i class="fas fa-user"></i></a>
            </div>
        </div>
        <div class="content">
            <div class="card">
                <h3><?php echo $edit_mun ? 'Edit Municipality' : 'Add New Municipality'; ?></h3>
                <?php if (!empty($error_message)): ?>
                    <div style="background: #FEE2E2; color: #DC2626; padding: 12px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #DC2626;">
                        <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error_message); ?>
                    </div>
                <?php endif; ?>
                <form method="POST">
                    <?php if ($edit_mun): ?>
                        <input type="hidden" name="id" value="<?php echo $edit_mun['id']; ?>">
                    <?php endif; ?>
                    <div class="form-group">
                        <label>Municipality Name:</label>
                        <input type="text" name="name" placeholder="Enter municipality name" value="<?php echo $edit_mun['name'] ?? ''; ?>" required>
                    </div>
                    <button type="submit" class="btn"><?php echo $edit_mun ? 'Update' : 'Add'; ?> Municipality</button>
                </form>
            </div>

            <div class="card">
                <h3>Municipalities List</h3>
                <div class="search-container">
                    <input type="text" id="searchInput" placeholder="Search municipalities...">
                </div>
                <div class="table-container">
                    <table class="table" id="dataTable">
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Actions</th>
                        </tr>
                        <?php while ($mun = $result->fetch_assoc()): ?>
                            <tr class="municipality-row" data-mun-id="<?php echo $mun['id']; ?>">
                                <td><?php echo $mun['id']; ?></td>
                                <td>
                                    <span class="municipality-name"><?php echo $mun['name']; ?></span>
                                    <i class="fas fa-chevron-right expand-icon"></i>
                                </td>
                                <td>
                                    <div class="action-links">
                                        <a href="?edit=<?php echo $mun['id']; ?>">Edit</a>
                                        <a href="?delete=<?php echo $mun['id']; ?>" onclick="return confirm('Are you sure you want to delete this municipality?')">Delete</a>
                                        <a href="#" class="add-barangay-link" data-mun-id="<?php echo $mun['id']; ?>" style="background: #10B981; color: white;">Add Barangay</a>
                                    </div>
                                </td>
                            </tr>
                            <?php if (isset($barangays_by_mun[$mun['id']])): ?>
                                <?php foreach ($barangays_by_mun[$mun['id']] as $bar): ?>
                                    <tr class="barangay-row" data-mun-id="<?php echo $mun['id']; ?>">
                                        <td><?php echo $bar['id']; ?></td>
                                        <td>
                                            <span class="barangay-name"><?php echo $bar['name']; ?></span>
                                        </td>
                                        <td>
                                            <div class="action-links">
                                                <a href="#" class="edit-barangay-link" data-barangay-id="<?php echo $bar['id']; ?>" data-barangay-name="<?php echo htmlspecialchars($bar['name']); ?>" style="background: #F59E0B; color: white;">Edit</a>
                                                <a href="#" class="delete-barangay-link" data-barangay-id="<?php echo $bar['id']; ?>" data-barangay-name="<?php echo htmlspecialchars($bar['name']); ?>" style="background: #EF4444; color: white;">Delete</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <tr class="barangay-row add-barangay-row" data-mun-id="<?php echo $mun['id']; ?>" style="display: none;">
                                <td colspan="3" style="text-align: center; padding: 10px;">
                                    <button class="btn add-barangay-btn" data-mun-id="<?php echo $mun['id']; ?>" style="background: #10B981; color: white; padding: 8px 16px; border-radius: 6px; border: none; cursor: pointer;">Add Barangay</button>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Search functionality
        document.getElementById('searchInput').addEventListener('keyup', function() {
            const filter = this.value.toLowerCase();
            const rows = document.querySelectorAll('#dataTable tr');
            rows.forEach((row, index) => {
                // Skip the header row
                if (index === 0) return;
                const cells = row.querySelectorAll('td');
                let match = false;
                cells.forEach(cell => {
                    if (cell.textContent.toLowerCase().includes(filter)) {
                        match = true;
                    }
                });
                row.style.display = match ? 'table-row' : 'none';
            });
        });

        // Dropdown functionality for municipalities
        document.querySelectorAll('.municipality-row').forEach(row => {
            row.addEventListener('click', function(e) {
                // Prevent triggering if clicking on action links
                if (e.target.closest('.action-links')) return;

                const munId = this.getAttribute('data-mun-id');
                const icon = this.querySelector('.expand-icon');
                const barangayRows = document.querySelectorAll(`.barangay-row[data-mun-id="${munId}"]`);
                const addBarangayRow = document.querySelector(`.add-barangay-row[data-mun-id="${munId}"]`);

                // Toggle visibility
                barangayRows.forEach(barRow => {
                    barRow.style.display = barRow.style.display === 'table-row' ? 'none' : 'table-row';
                });

                // Toggle add barangay row visibility
                if (addBarangayRow) {
                    addBarangayRow.style.display = addBarangayRow.style.display === 'table-row' ? 'none' : 'table-row';
                }

                // Toggle icon rotation
                icon.classList.toggle('expanded');
            });
        });

        // Add Barangay functionality
        document.querySelectorAll('.add-barangay-link, .add-barangay-btn').forEach(element => {
            element.addEventListener('click', function(e) {
                e.preventDefault();
                const munId = this.getAttribute('data-mun-id');
                const barangayName = prompt('Enter Barangay Name:');
                if (barangayName && barangayName.trim() !== '') {
                    // Send AJAX request to add barangay
                    fetch('add_barangay.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `municipality_id=${munId}&name=${encodeURIComponent(barangayName.trim())}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert('Barangay added successfully!');
                            location.reload(); // Reload to show the new barangay
                        } else {
                            alert('Error: ' + data.message);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('An error occurred while adding the barangay.');
                    });
                }
            });
        });

        // Edit Barangay functionality
        document.querySelectorAll('.edit-barangay-link').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                const barangayId = this.getAttribute('data-barangay-id');
                const currentName = this.getAttribute('data-barangay-name');
                const newName = prompt('Edit Barangay Name:', currentName);
                if (newName && newName.trim() !== '' && newName.trim() !== currentName) {
                    // Send AJAX request to update barangay
                    fetch('update_barangay.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `id=${barangayId}&name=${encodeURIComponent(newName.trim())}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert('Barangay updated successfully!');
                            location.reload(); // Reload to show the updated barangay
                        } else {
                            alert('Error: ' + data.message);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('An error occurred while updating the barangay.');
                    });
                }
            });
        });

        // Delete Barangay functionality
        document.querySelectorAll('.delete-barangay-link').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                const barangayId = this.getAttribute('data-barangay-id');
                const barangayName = this.getAttribute('data-barangay-name');
                if (confirm(`Are you sure you want to delete "${barangayName}"?`)) {
                    // Send AJAX request to delete barangay
                    fetch('delete_barangay.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `id=${barangayId}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert('Barangay deleted successfully!');
                            location.reload(); // Reload to remove the deleted barangay
                        } else {
                            alert('Error: ' + data.message);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('An error occurred while deleting the barangay.');
                    });
                }
            });
        });
    </script>
</body>
</html>
