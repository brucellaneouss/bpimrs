<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}
require_once '../includes/config.php';

$conn = getDBConnection();

$barangay_id = (int) ($_GET['barangay_id'] ?? $_SESSION['barangay_id'] ?? 0);

// Check if barangay belongs to user's municipality if user is municipal
if ($_SESSION['role'] == 'municipal') {
    $stmt = $conn->prepare("SELECT municipality_id FROM barangays WHERE id = ?");
    $stmt->bind_param("i", $barangay_id);
    $stmt->execute();
    $bar_mun_id = $stmt->get_result()->fetch_assoc()['municipality_id'];
    if ($bar_mun_id != $_SESSION['municipality_id']) {
        header('Location: ../municipal/dashboard.php');
        exit;
    }
    $view_only = true;
} elseif ($_SESSION['role'] == 'barangay') {
    if ($barangay_id != $_SESSION['barangay_id']) {
        header('Location: dashboard.php');
        exit;
    }
    $view_only = false;
} else {
    header('Location: ../login.php');
    exit;
}

// Handle delete
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM residents WHERE id = ? AND barangay_id = ?");
    $stmt->bind_param("ii", $id, $barangay_id);
    $stmt->execute();
    header("Location: residents.php?barangay_id=$barangay_id");
    exit;
}

// Handle add/edit
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $lastname = $_POST['lastname'];
    $firstname = $_POST['firstname'];
    $middlename = $_POST['middlename'];
    $birthdate = $_POST['birthdate'];
    $sex = $_POST['sex'];
    $status = $_POST['status'];
    $nationality = $_POST['nationality'];
    $street_address = $_POST['street_address'];
    $house_no = $_POST['house_no'];
    $zipcode = $_POST['zipcode'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $occupation = $_POST['occupation'];

    if (isset($_POST['id'])) {
        // Edit
        $id = $_POST['id'];
        $stmt = $conn->prepare("UPDATE residents SET lastname=?, firstname=?, middlename=?, birthdate=?, sex=?, status=?, nationality=?, street_address=?, house_no=?, zipcode=?, email=?, phone=?, occupation=? WHERE id=? AND barangay_id=?");
        $stmt->bind_param("sssssssssssssii", $lastname, $firstname, $middlename, $birthdate, $sex, $status, $nationality, $street_address, $house_no, $zipcode, $email, $phone, $occupation, $id, $barangay_id);
        $stmt->execute();
        header("Location: residents.php?barangay_id=$barangay_id");
        exit;
    } else {
        // Add - Check for duplicates
        $stmt = $conn->prepare("SELECT id FROM residents WHERE firstname = ? AND lastname = ? AND birthdate = ? AND barangay_id = ?");
        $stmt->bind_param("sssi", $firstname, $lastname, $birthdate, $barangay_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            // Duplicate found
            $_SESSION['error_message'] = "This resident is already listed in the barangay.";
            header("Location: residents.php?barangay_id=$barangay_id");
            exit;
        } else {
            // Check for household matches
            $stmt = $conn->prepare("SELECT id, household_id, firstname, lastname FROM residents WHERE lastname = ? AND street_address = ? AND barangay_id = ?");
            $stmt->bind_param("ssi", $lastname, $street_address, $barangay_id);
            $stmt->execute();
            $household_matches = $stmt->get_result();

            if ($household_matches->num_rows > 0) {
                // Store form data in session for later use
                $_SESSION['pending_resident'] = [
                    'lastname' => $lastname,
                    'firstname' => $firstname,
                    'middlename' => $middlename,
                    'birthdate' => $birthdate,
                    'sex' => $sex,
                    'status' => $status,
                    'nationality' => $nationality,
                    'street_address' => $street_address,
                    'house_no' => $house_no,
                    'zipcode' => $zipcode,
                    'email' => $email,
                    'phone' => $phone,
                    'occupation' => $occupation
                ];
                $_SESSION['household_matches'] = $household_matches->fetch_all(MYSQLI_ASSOC);
                header("Location: residents.php?barangay_id=$barangay_id&show_household_popup=1");
                exit;
            } else {
                // No matches, proceed with insert
                $stmt = $conn->prepare("INSERT INTO residents (lastname, firstname, middlename, birthdate, sex, status, nationality, street_address, house_no, zipcode, email, phone, occupation, barangay_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("sssssssssssssi", $lastname, $firstname, $middlename, $birthdate, $sex, $status, $nationality, $street_address, $house_no, $zipcode, $email, $phone, $occupation, $barangay_id);
                $stmt->execute();
                header("Location: residents.php?barangay_id=$barangay_id");
                exit;
            }
        }
    }
}

// Handle household confirmation
if (isset($_POST['household_confirm'])) {
    $action = $_POST['household_action'];
    $pending = $_SESSION['pending_resident'];
    $matches = $_SESSION['household_matches'];

    if ($action == 'yes') {
        // Assign shared household_id
        $household_id = $matches[0]['household_id'] ?? uniqid('HH-');
        $stmt = $conn->prepare("INSERT INTO residents (lastname, firstname, middlename, birthdate, sex, status, nationality, street_address, house_no, zipcode, email, phone, occupation, barangay_id, household_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssssssssssis", $pending['lastname'], $pending['firstname'], $pending['middlename'], $pending['birthdate'], $pending['sex'], $pending['status'], $pending['nationality'], $pending['street_address'], $pending['house_no'], $pending['zipcode'], $pending['email'], $pending['phone'], $pending['occupation'], $barangay_id, $household_id);

        // Update existing residents to the shared household_id
        foreach ($matches as $match) {
            if ($match['household_id'] != $household_id) {
                $stmt_update = $conn->prepare("UPDATE residents SET household_id = ? WHERE id = ?");
                $stmt_update->bind_param("si", $household_id, $match['id']);
                $stmt_update->execute();
            }
        }

        // Create household folder
        $household_folder = "../uploads/households/Household (" . $pending['lastname'] . ")";
        if (!is_dir($household_folder)) {
            mkdir($household_folder, 0755, true);
        }

        $stmt->execute();
    } else {
        // No shared household
        $stmt = $conn->prepare("INSERT INTO residents (lastname, firstname, middlename, birthdate, sex, status, nationality, street_address, house_no, zipcode, email, phone, occupation, barangay_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssssssssssi", $pending['lastname'], $pending['firstname'], $pending['middlename'], $pending['birthdate'], $pending['sex'], $pending['status'], $pending['nationality'], $pending['street_address'], $pending['house_no'], $pending['zipcode'], $pending['email'], $pending['phone'], $pending['occupation'], $barangay_id);
        $stmt->execute();
    }
    unset($_SESSION['pending_resident'], $_SESSION['household_matches']);
    header("Location: residents.php?barangay_id=$barangay_id");
    exit;
}

// Check if viewing a specific household
$selected_household_id = $_GET['household_id'] ?? null;

// Get residents based on selection
if ($selected_household_id) {
    // Get household members
    $stmt = $conn->prepare("SELECT * FROM residents WHERE household_id = ? AND barangay_id = ? ORDER BY lastname, firstname");
    $stmt->bind_param("si", $selected_household_id, $barangay_id);
    $stmt->execute();
    $residents = $stmt->get_result();
    
    // Get household info for display
    $stmt = $conn->prepare("SELECT lastname, street_address FROM residents WHERE household_id = ? AND barangay_id = ? LIMIT 1");
    $stmt->bind_param("si", $selected_household_id, $barangay_id);
    $stmt->execute();
    $household_info = $stmt->get_result()->fetch_assoc();
    $household_name = 'Household (' . $household_info['lastname'] . ')';
    $household_address = $household_info['street_address'];
} else {
    // Get all residents grouped by household_id
    $stmt = $conn->prepare("SELECT * FROM residents WHERE barangay_id = ? ORDER BY household_id IS NULL, household_id, lastname, firstname");
    $stmt->bind_param("i", $barangay_id);
    $stmt->execute();
    $residents = $stmt->get_result();

    // Group residents by household_id
    $households = [];
    $individual_residents = [];
    while ($res = $residents->fetch_assoc()) {
        if ($res['household_id']) {
            $households[$res['household_id']][] = $res;
        } else {
            $individual_residents[] = $res;
        }
    }
}

$edit_res = null;
if (isset($_GET['edit'])) {
    $id = $_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM residents WHERE id = ? AND barangay_id = ?");
    $stmt->bind_param("ii", $id, $barangay_id);
    $stmt->execute();
    $edit_res = $stmt->get_result()->fetch_assoc();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Residents - Biliran Provincial Information Management and Reporting System</title>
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
            position: relative;
        }
        .barangay-id-overlay {
            position: absolute;
            top: 10px;
            right: 30px;
            font-size: 12px;
            color: #999;
            font-weight: 400;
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
        }
        .card h3 {
            font-size: 18px;
            color: #333;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .form input, .form select {
            width: 100%;
            padding: 12px;
            border: 1px solid rgba(0, 0, 0, 0.1);
            border-radius: 12px;
            font-size: 14px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            transition: all 0.3s ease;
        }
        .form input:focus, .form select:focus {
            outline: none;
            border-color: #3B82F6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        .form button {
            grid-column: 1 / -1;
            padding: 12px 24px;
            background: #3B82F6;
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .form button:hover {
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
            border-radius: 12px;
            font-size: 14px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
        }
        .table-container {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            overflow-x: auto;
        }
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        .table th, .table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        .table th {
            background: rgba(59, 130, 246, 0.1);
            font-weight: 600;
            color: #333;
        }
        .table tr:hover {
            background: rgba(59, 130, 246, 0.05);
        }
        .table a {
            color: #3B82F6;
            text-decoration: none;
            font-weight: 500;
        }
        .table a:hover {
            text-decoration: underline;
        }
        .actions {
            display: flex;
            gap: 10px;
        }
        .btn-small {
            padding: 6px 12px;
            border: none;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .btn-view {
            background: #3B82F6;
            color: white;
        }
        .btn-view:hover {
            background: #2563EB;
        }
        .btn-edit {
            background: #10B981;
            color: white;
        }
        .btn-edit:hover {
            background: #059669;
        }
        .btn-delete {
            background: #EF4444;
            color: white;
        }
        .btn-delete:hover {
            background: #DC2626;
        }
        .btn-back {
            background: #6B7280;
            color: white;
            padding: 8px 16px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            cursor: pointer;
            margin-bottom: 20px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-back:hover {
            background: #4B5563;
        }
        .household-info {
            background: rgba(59, 130, 246, 0.05);
            border-left: 4px solid #3B82F6;
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 8px;
        }
        .household-info h4 {
            color: #333;
            margin-bottom: 8px;
            font-weight: 600;
        }
        .household-info p {
            color: #666;
            margin: 0;
            font-size: 14px;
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
            .form {
                grid-template-columns: 1fr;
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
            <a href="dashboard.php?barangay_id=<?php echo $barangay_id; ?>">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="#" class="active">
                <i class="fas fa-users"></i>
                <span>Households</span>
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
                <h1>Manage Households and Residents</h1>
                <p>Barangay Resident Records</p>
            </div>
            <div class="indicators">
                <i class="fas fa-user" onclick="window.location.href='../profile.php'"></i>
            </div>
            <div class="barangay-id-overlay">Barangay ID: <?php echo $barangay_id; ?></div>
        </div>
        <div class="content">
            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="card" style="background: rgba(239, 68, 68, 0.1); border-left: 4px solid #EF4444;">
                    <h3 style="color: #EF4444;">Error</h3>
                    <p style="color: #EF4444; margin: 0;"><?php echo $_SESSION['error_message']; ?></p>
                </div>
                <?php unset($_SESSION['error_message']); ?>
            <?php endif; ?>

            <?php if ($selected_household_id): ?>
                <!-- Back button and household info -->
                <button class="btn-back" onclick="window.location.href='residents.php?barangay_id=<?php echo $barangay_id; ?>'">
                    <i class="fas fa-arrow-left"></i> Back to Households List
                </button>
                
                <div class="household-info">
                    <h4><?php echo htmlspecialchars($household_name); ?></h4>
                    <p>Address: <?php echo htmlspecialchars($household_address); ?></p>
                </div>
                
                <div class="card">
                    <h3>Household Members</h3>
                    <div class="search-container">
                        <input type="text" id="searchInput" placeholder="Search household members...">
                    </div>
                    <div class="table-container">
                        <table class="table" id="dataTable">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Birthday</th>
                                    <th>Sex</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($res = $residents->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo $res['id']; ?></td>
                                        <td><?php echo htmlspecialchars($res['lastname'] . ', ' . $res['firstname'] . ' ' . $res['middlename']); ?></td>
                                        <td><?php echo $res['birthdate']; ?></td>
                                        <td><?php echo $res['sex']; ?></td>
                                        <td>
                                            <div class="actions">
                                                <button class="btn-small btn-view" onclick="window.location.href='resident_profile.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $res['id']; ?>'">
                                                    View
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php else: ?>
                <!-- Original households list view -->
                <div class="card">
                    <h3>Households and Residents List</h3>
                    <div class="search-container">
                        <input type="text" id="searchInput" placeholder="Search residents...">
                    </div>
                    <div class="table-container">
                        <table class="table" id="dataTable">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Birthdate</th>
                                    <th>Sex</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                // Display households first
                                foreach ($households as $household_id => $members) {
                                    $household_name = 'Household (' . $members[0]['lastname'] . ')';
                                    ?>
                                    <tr class="household-header" data-household="<?php echo $household_id; ?>" style="background: rgba(59, 130, 246, 0.05); cursor: pointer;">
                                        <td colspan="5">
                                            <i class="fas fa-folder" style="margin-right: 10px;"></i>
                                            <strong><?php echo htmlspecialchars($household_name); ?></strong>
                                            <span style="float: right; font-size: 12px; color: #666;">
                                                <a href="residents.php?barangay_id=<?php echo $barangay_id; ?>&household_id=<?php echo urlencode($household_id); ?>" 
                                                   style="color: #3B82F6; text-decoration: none;">
                                                    View Household Members
                                                </a>
                                            </span>
                                        </td>
                                    </tr>
                                    <?php foreach ($members as $res): ?>
                                    <tr class="household-member household-<?php echo $household_id; ?>" style="display: none;">
                                        <td><?php echo $res['id']; ?></td>
                                        <td><a href="resident_profile.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $res['id']; ?>"><?php echo $res['firstname'] . ' ' . $res['middlename'] . ' ' . $res['lastname']; ?></a></td>
                                        <td><?php echo $res['birthdate']; ?></td>
                                        <td><?php echo $res['sex']; ?></td>
                                        <td>
                                            <?php if ($_SESSION['role'] == 'barangay'): ?>
                                            <div class="actions">
                                                <button class="btn-small btn-edit" onclick="window.location.href='?barangay_id=<?php echo $barangay_id; ?>&edit=<?php echo $res['id']; ?>'">Edit</button>
                                                <button class="btn-small btn-delete" onclick="if(confirm('Are you sure?')) window.location.href='?barangay_id=<?php echo $barangay_id; ?>&delete=<?php echo $res['id']; ?>'">Delete</button>
                                            </div>
                                            <?php else: ?>
                                            <div class="actions">
                                                <button class="btn-small btn-view" onclick="window.location.href='resident_profile.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $res['id']; ?>'">
                                                    View
                                                </button>
                                            </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php }

                                // Display individual residents
                                foreach ($individual_residents as $res): ?>
                                    <tr>
                                        <td><?php echo $res['id']; ?></td>
                                        <td><a href="resident_profile.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $res['id']; ?>"><?php echo $res['firstname'] . ' ' . $res['middlename'] . ' ' . $res['lastname']; ?></a></td>
                                        <td><?php echo $res['birthdate']; ?></td>
                                        <td><?php echo $res['sex']; ?></td>
                                        <td>
                                            <?php if ($_SESSION['role'] == 'barangay'): ?>
                                            <div class="actions">
                                                <button class="btn-small btn-edit" onclick="window.location.href='?barangay_id=<?php echo $barangay_id; ?>&edit=<?php echo $res['id']; ?>'">Edit</button>
                                                <button class="btn-small btn-delete" onclick="if(confirm('Are you sure?')) window.location.href='?barangay_id=<?php echo $barangay_id; ?>&delete=<?php echo $res['id']; ?>'">Delete</button>
                                            </div>
                                            <?php else: ?>
                                            <div class="actions">
                                                <button class="btn-small btn-view" onclick="window.location.href='resident_profile.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $res['id']; ?>'">
                                                    View
                                                </button>
                                            </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        <?php if (!$selected_household_id): ?>
        // Household expand/collapse functionality
        document.addEventListener('DOMContentLoaded', function() {
            const householdHeaders = document.querySelectorAll('.household-header');
            householdHeaders.forEach(header => {
                header.addEventListener('click', function() {
                    const householdId = this.getAttribute('data-household');
                    const members = document.querySelectorAll('.household-' + householdId);
                    const isExpanded = this.classList.contains('expanded');

                    if (isExpanded) {
                        members.forEach(member => member.style.display = 'none');
                        this.classList.remove('expanded');
                    } else {
                        members.forEach(member => member.style.display = 'table-row');
                        this.classList.add('expanded');
                    }
                });
            });
        });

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
                row.style.display = match ? '' : 'none';
            });
        });
        <?php else: ?>
        // Search functionality for household members view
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
                row.style.display = match ? '' : 'none';
            });
        });
        <?php endif; ?>
    </script>

</body>
</html>