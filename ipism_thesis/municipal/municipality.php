<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'municipal') {
    header('Location: ../login.php');
    exit;
}
require_once '../includes/config.php';

$conn = getDBConnection();

$mun_id = $_GET['id'] ?? null;
if (!$mun_id || $mun_id != $_SESSION['municipality_id']) {
    header('Location: dashboard.php');
    exit;
}

// Get municipality name
$stmt = $conn->prepare("SELECT name FROM municipalities WHERE id = ?");
$stmt->bind_param("i", $mun_id);
$stmt->execute();
$mun_name = $stmt->get_result()->fetch_assoc()['name'];

// Handle delete barangay
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    // First check if barangay exists and belongs to this municipality
    $stmt = $conn->prepare("SELECT id FROM barangays WHERE id = ? AND municipality_id = ?");
    $stmt->bind_param("ii", $id, $mun_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Delete the barangay
        $stmt = $conn->prepare("DELETE FROM barangays WHERE id = ? AND municipality_id = ?");
        $stmt->bind_param("ii", $id, $mun_id);
        $stmt->execute();
    }
    header("Location: municipality.php?id=$mun_id");
    exit;
}

// Handle add/edit barangay
$error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);

    if (isset($_POST['id'])) {
        // Edit
        $id = $_POST['id'];
        $stmt = $conn->prepare("UPDATE barangays SET name=? WHERE id=? AND municipality_id=?");
        $stmt->bind_param("sii", $name, $id, $mun_id);
        $stmt->execute();
        header("Location: municipality.php?id=$mun_id");
        exit;
    } else {
        // Add - Check for duplicates
        $stmt = $conn->prepare("SELECT id FROM barangays WHERE name = ? AND municipality_id = ?");
        $stmt->bind_param("si", $name, $mun_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $error = "This barangay already exists in this municipality.";
        } else {
            $stmt = $conn->prepare("INSERT INTO barangays (name, municipality_id) VALUES (?, ?)");
            $stmt->bind_param("si", $name, $mun_id);
            $stmt->execute();
            header("Location: municipality.php?id=$mun_id");
            exit;
        }
    }
}

// Get barangays with resident count and search capability
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

$query = "
    SELECT b.*,
           COUNT(r.id) as resident_count,
           COUNT(DISTINCT h.id) as household_count,
           COALESCE(SUM(h.monthly_income), 0) as total_income,
           GROUP_CONCAT(CONCAT(r.firstname, ' ', r.middlename, ' ', r.lastname) SEPARATOR '|') as resident_names
    FROM barangays b
    LEFT JOIN residents r ON b.id = r.barangay_id
    LEFT JOIN households h ON b.id = h.barangay_id
    WHERE b.municipality_id = ?
";

$params = [$mun_id];
$types = "i";

if ($search) {
    $query .= " AND (b.name LIKE ? OR r.firstname LIKE ? OR r.lastname LIKE ? OR r.middlename LIKE ? OR CONCAT(r.firstname, ' ', r.middlename, ' ', r.lastname) LIKE ?)";
    $search_param = '%' . $search . '%';
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
    $types .= "sssss";
}

$query .= " GROUP BY b.id ORDER BY b.name";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$barangays = $stmt->get_result();

$edit_bar = null;
if (isset($_GET['edit'])) {
    $id = $_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM barangays WHERE id = ? AND municipality_id = ?");
    $stmt->bind_param("ii", $id, $mun_id);
    $stmt->execute();
    $edit_bar = $stmt->get_result()->fetch_assoc();
}

// Get total statistics for the municipality
$total_stats = $conn->query("
    SELECT 
        COUNT(DISTINCT b.id) as total_barangays,
        COUNT(r.id) as total_residents,
        COUNT(DISTINCT h.id) as total_households,
        COALESCE(SUM(h.monthly_income), 0) as total_income
    FROM barangays b
    LEFT JOIN residents r ON b.id = r.barangay_id
    LEFT JOIN households h ON b.id = h.barangay_id
    WHERE b.municipality_id = $mun_id
")->fetch_assoc();

// Store barangay data in array for JavaScript
$barangay_data = [];
$barangays->data_seek(0);
while ($bar = $barangays->fetch_assoc()) {
    $barangay_data[] = [
        'id' => $bar['id'],
        'name' => $bar['name'],
        'resident_count' => $bar['resident_count'],
        'household_count' => $bar['household_count'],
        'total_income' => $bar['total_income']
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $mun_name; ?> - Biliran Provincial Information Management and Reporting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
    <!-- Add Bootstrap CSS for table styling -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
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
        .profile-dropdown {
            position: relative;
        }
        .dropdown-menu {
            display: none;
            position: absolute;
            top: 100%;
            right: 0;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            min-width: 120px;
            z-index: 1000;
        }
        .dropdown-menu a {
            display: block;
            padding: 10px 15px;
            color: #333;
            text-decoration: none;
            font-size: 14px;
            transition: background 0.3s ease;
        }
        .dropdown-menu a:hover {
            background: rgba(59, 130, 246, 0.1);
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
        .form input, .form select, .form textarea {
            width: 100%;
            padding: 8px;
            margin-bottom: 10px;
            border: 1px solid #E5E7EB;
            border-radius: 6px;
            color: #1E1E1E;
            font-family: 'Roboto', sans-serif;
            font-weight: 400;
            font-size: 15px;
            background-color: #FFFFFF;
            transition: border-color 0.3s ease;
        }
        .form input:focus, .form select:focus, .form textarea:focus {
            outline: none;
            border-color: #2563EB;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }
        .form button {
            width: auto;
            padding: 10px 20px;
            border-radius: 6px;
            background-color: #2563EB;
            color: white;
            border: none;
            font-family: 'Poppins', sans-serif;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .form button:hover {
            background-color: #0284C7;
            transform: translateY(-1px);
        }
        .search-form {
            display: flex;
            gap: 8px;
            align-items: center;
            margin-bottom: 20px;
        }
        .search-form input {
            flex: 1;
            padding: 8px;
            border: 1px solid #E5E7EB;
            border-radius: 6px;
            background-color: #FFFFFF;
        }
        .search-form button {
            padding: 8px 16px;
            background-color: #2563EB;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
        }
        .search-form a {
            padding: 8px 16px;
            background-color: #6B7280;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-size: 14px;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-item {
            background: rgba(255, 255, 255, 0.9);
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            text-align: center;
            transition: transform 0.3s ease;
        }
        .stat-item:hover {
            transform: translateY(-5px);
        }
        .stat-item .number {
            font-size: 28px;
            font-weight: 700;
            color: #3B82F6;
            margin-bottom: 5px;
        }
        .stat-item .label {
            font-size: 12px;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .barangay-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        .barangay-card {
            background: rgba(255, 255, 255, 0.9);
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            cursor: pointer;
            border: 2px solid transparent;
            position: relative;
        }
        .barangay-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 12px rgba(0, 0, 0, 0.1);
            border-color: #3B82F6;
        }
        .barangay-card h4 {
            font-size: 16px;
            color: #333;
            margin-bottom: 10px;
            font-weight: 600;
        }
        .barangay-stats {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
        }
        .barangay-stat {
            text-align: center;
        }
        .barangay-stat .value {
            font-size: 18px;
            font-weight: 700;
            color: #3B82F6;
        }
        .barangay-stat .label {
            font-size: 10px;
            color: #666;
            text-transform: uppercase;
        }
        .barangay-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #E5E7EB;
        }
        .barangay-actions a {
            color: #2563EB;
            text-decoration: none;
            font-size: 12px;
            font-weight: 500;
            transition: color 0.3s ease;
        }
        .barangay-actions a:hover {
            color: #1D4ED8;
            text-decoration: underline;
        }
        .barangay-actions .danger {
            color: #DC2626;
        }
        /* Additional styles for the improved table */
        .table {
            font-size: 14px;
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        .table thead th {
            background-color: #f8f9fa;
            border-bottom: 2px solid #dee2e6;
            font-weight: 600;
            color: #495057;
            padding: 12px;
            text-align: left;
        }
        .table tbody tr:hover {
            background-color: rgba(59, 130, 246, 0.05);
        }
        .table tbody td {
            padding: 12px;
            vertical-align: middle;
            border-top: 1px solid #dee2e6;
        }
        .btn-group-sm > .btn {
            padding: 0.25rem 0.5rem;
            font-size: 0.875rem;
        }
        .badge {
            font-size: 0.85em;
            padding: 0.35em 0.65em;
        }
        .alert {
            border-radius: 8px;
            border: 1px solid transparent;
        }
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        .barangay-id-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #3B82F6;
            color: white;
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 500;
        }
        .dashboard-link-btn {
            display: inline-block;
            padding: 6px 12px;
            background: #10B981;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        .dashboard-link-btn:hover {
            background: #059669;
            transform: translateY(-2px);
        }
        /* Remove the card click for now to avoid confusion */
        .barangay-card {
            cursor: default; /* Changed from pointer to default */
        }
        .barangay-card-title {
            cursor: pointer;
            color: #2563EB;
            transition: color 0.3s ease;
        }
        .barangay-card-title:hover {
            color: #1D4ED8;
            text-decoration: underline;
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
            .barangay-grid {
                grid-template-columns: 1fr;
            }
            .stats-grid {
                grid-template-columns: 1fr;
            }
            .table-responsive {
                display: block;
                width: 100%;
                overflow-x: auto;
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
            <a href="#" class="active">
                <i class="fas fa-city"></i>
                <span>Municipality</span>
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
                <h1><?php echo $mun_name; ?> Municipality</h1>
                <p>Manage Barangays and Residents</p>
            </div>
            <div class="indicators">
                <i class="fas fa-user" onclick="window.location.href='../profile.php'"></i>
            </div>
        </div>
        <div class="content">
            <!-- Municipality Statistics -->
            <div class="card">
                <h3>Municipality Overview</h3>
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="number"><?php echo number_format($total_stats['total_barangays']); ?></div>
                        <div class="label">Total Barangays</div>
                    </div>
                    <div class="stat-item">
                        <div class="number"><?php echo number_format($total_stats['total_residents']); ?></div>
                        <div class="label">Total Residents</div>
                    </div>
                    <div class="stat-item">
                        <div class="number"><?php echo number_format($total_stats['total_households']); ?></div>
                        <div class="label">Total Households</div>
                    </div>
                    <div class="stat-item">
                        <div class="number">Php <?php echo number_format($total_stats['total_income'], 2); ?></div>
                        <div class="label">Total Monthly Income</div>
                    </div>
                </div>
            </div>

            <!-- Add/Edit Barangay Form -->
            <div class="card">
                <h3><?php echo $edit_bar ? 'Edit Barangay' : 'Add New Barangay'; ?></h3>
                <form method="POST" class="form">
                    <?php if ($error): ?>
                        <div style="color: #DC2626; font-size: 14px; margin-bottom: 10px; padding: 8px; background: #FEF2F2; border: 1px solid #FECACA; border-radius: 6px;">
                            <?php echo $error; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($edit_bar): ?>
                        <input type="hidden" name="id" value="<?php echo $edit_bar['id']; ?>">
                    <?php endif; ?>
                    <input type="text" name="name" placeholder="Barangay Name" value="<?php echo $edit_bar['name'] ?? ''; ?>" required>
                    <button type="submit"><?php echo $edit_bar ? 'Update' : 'Add'; ?> Barangay</button>
                </form>
            </div>

            <!-- Barangay List -->
            <div class="card">
                <h3>Barangays in <?php echo $mun_name; ?></h3>
                <form method="GET" class="search-form">
                    <input type="hidden" name="id" value="<?php echo $mun_id; ?>">
                    <input type="text" id="searchInput" name="search" placeholder="Search barangays or residents..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit">Search</button>
                    <?php if ($search): ?>
                        <a href="?id=<?php echo $mun_id; ?>">Clear</a>
                    <?php endif; ?>
                </form>
                
                <?php if ($barangays->num_rows > 0): ?>
                    <div class="barangay-grid">
                        <?php 
                        $barangays->data_seek(0);
                        while ($bar = $barangays->fetch_assoc()): 
                        ?>
                            <div class="barangay-card">
                                <div class="barangay-id-badge">ID: <?php echo $bar['id']; ?></div>
                                <!-- Make the barangay name clickable -->
                                <h4 class="barangay-card-title" onclick="window.location.href='../barangay/dashboard.php?barangay_id=<?php echo $bar['id']; ?>'">
                                    <?php echo $bar['name']; ?>
                                </h4>
                                <div class="barangay-stats">
                                    <div class="barangay-stat">
                                        <div class="value"><?php echo number_format($bar['resident_count']); ?></div>
                                        <div class="label">Residents</div>
                                    </div>
                                    <div class="barangay-stat">
                                        <div class="value"><?php echo number_format($bar['household_count']); ?></div>
                                        <div class="label">Households</div>
                                    </div>
                                    <div class="barangay-stat">
                                        <div class="value">Php <?php echo number_format($bar['total_income'], 0); ?></div>
                                        <div class="label">Monthly Income</div>
                                    </div>
                                </div>
                                <div class="barangay-actions">
                                    <a href="?id=<?php echo $mun_id; ?>&edit=<?php echo $bar['id']; ?>">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                    <a href="?id=<?php echo $mun_id; ?>&delete=<?php echo $bar['id']; ?>" 
                                       onclick="return confirm('Are you sure you want to delete barangay <?php echo htmlspecialchars(addslashes($bar['name'])); ?>?')" 
                                       class="danger">
                                        <i class="fas fa-trash"></i> Delete
                                    </a>
                                    <!-- FIXED: Direct link to barangay dashboard -->
                                    <a href="../barangay/dashboard.php?barangay_id=<?php echo $bar['id']; ?>" 
                                       class="dashboard-link-btn">
                                        <i class="fas fa-chart-bar"></i> Open Dashboard
                                    </a>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <p style="text-align: center; color: #666; padding: 20px;">No barangays found. Add your first barangay using the form above.</p>
                <?php endif; ?>
            </div>

            <!-- Table View (Improved) -->
            <div class="card">
                <h3>Barangay Details</h3>
                <div class="table-responsive" style="margin-top: 20px;">
                    <table class="table table-hover" id="dataTable">
                        <thead class="table-light">
                            <tr>
                                <th width="80">ID</th>
                                <th>Barangay Name</th>
                                <th width="120" class="text-center">Residents</th>
                                <th width="120" class="text-center">Households</th>
                                <th width="150" class="text-center">Monthly Income</th>
                                <th width="200" class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            // Reset pointer for table view
                            $barangays->data_seek(0);
                            while ($bar = $barangays->fetch_assoc()): 
                            ?>
                                <tr>
                                    <td class="text-center">
                                        <span class="badge bg-primary"><?php echo $bar['id']; ?></span>
                                    </td>
                                    <td>
                                        <!-- Make barangay name clickable in table too -->
                                        <strong>
                                            <a href="../barangay/dashboard.php?barangay_id=<?php echo $bar['id']; ?>" style="color: #2563EB; text-decoration: none;">
                                                <?php echo htmlspecialchars($bar['name']); ?>
                                            </a>
                                        </strong>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-info bg-opacity-10 text-info">
                                            <?php echo number_format($bar['resident_count']); ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-warning bg-opacity-10 text-warning">
                                            <?php echo number_format($bar['household_count']); ?>
                                        </span>
                                    </td>
                                    <td class="text-center text-success fw-semibold">
                                        ₱<?php echo number_format($bar['total_income'], 0); ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <a href="?id=<?php echo $mun_id; ?>&edit=<?php echo $bar['id']; ?>" 
                                               class="btn btn-outline-primary" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="?id=<?php echo $mun_id; ?>&delete=<?php echo $bar['id']; ?>" 
                                               class="btn btn-outline-danger" 
                                               onclick="return confirm('Are you sure you want to delete barangay <?php echo htmlspecialchars(addslashes($bar['name'])); ?>?')" 
                                               title="Delete">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                            <!-- FIXED: Direct link to barangay dashboard -->
                                            <a href="../barangay/dashboard.php?barangay_id=<?php echo $bar['id']; ?>" 
                                               class="btn btn-success" title="Open Dashboard">
                                                <i class="fas fa-chart-bar"></i> Dashboard
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if ($barangays->num_rows == 0): ?>
                    <div class="alert alert-info mt-3" role="alert">
                        <i class="fas fa-info-circle me-2"></i>
                        No barangays found. Add your first barangay using the form above.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Search functionality
        document.getElementById('searchInput').addEventListener('keyup', function() {
            const filter = this.value.toLowerCase();
            const barangayCards = document.querySelectorAll('.barangay-card');
            const tableRows = document.querySelectorAll('#dataTable tbody tr');
            
            // Search in card view
            barangayCards.forEach(card => {
                const cardText = card.textContent.toLowerCase();
                card.style.display = cardText.includes(filter) ? 'block' : 'none';
            });
            
            // Search in table view
            tableRows.forEach(row => {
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

        // Verify barangay data
        console.log('Barangay Data:', <?php echo json_encode($barangay_data); ?>);
        
        // Debug: Log all links to check
        document.addEventListener('DOMContentLoaded', function() {
            const dashboardLinks = document.querySelectorAll('[href*="barangay/dashboard.php"]');
            dashboardLinks.forEach(link => {
                console.log('Dashboard Link:', link.href);
            });
        });
    </script>
</body>
</html>