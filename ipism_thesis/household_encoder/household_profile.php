<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'household_encoder') {
    header('Location: ../login.php');
    exit;
}

$barangay_id = $_SESSION['barangay_id'];
if (!$barangay_id) {
    header('Location: ../login.php');
    exit;
}

require_once '../includes/config.php';
$conn = getDBConnection();

// Handle AJAX request for household details
if (isset($_GET['action']) && $_GET['action'] === 'details' && isset($_GET['household_id'])) {
    $household_id = $_GET['household_id'];

    // Ensure the requested household belongs to the user's barangay
    $stmt = $conn->prepare("SELECT * FROM households WHERE id = ? AND barangay_id = ?");
    $stmt->bind_param("si", $household_id, $barangay_id);
    $stmt->execute();
    $household_result = $stmt->get_result();

    if ($household_result->num_rows === 0) {
        http_response_code(404);
        echo json_encode(['error' => 'Household not found or access denied.']);
        exit;
    }

    $household = $household_result->fetch_assoc();

    // Get all household members
    $stmt = $conn->prepare("SELECT * FROM residents WHERE household_id = ? ORDER BY 
        CASE relationship_to_head 
            WHEN 'Head' THEN 1
            WHEN 'Spouse' THEN 2
            WHEN 'Son' THEN 3
            WHEN 'Daughter' THEN 4
            ELSE 5
        END, lastname, firstname");
    $stmt->bind_param("s", $household_id);
    $stmt->execute();
    $members_result = $stmt->get_result();

    $members = [];
    while ($row = $members_result->fetch_assoc()) {
        $members[] = $row;
    }

    // Get household means of communication
    $stmt = $conn->prepare("SELECT * FROM household_means_communication WHERE household_id = ?");
    $stmt->bind_param("s", $household_id);
    $stmt->execute();
    $communication_result = $stmt->get_result();
    $communication = [];
    while ($row = $communication_result->fetch_assoc()) {
        $communication[] = $row;
    }

    // Get household transportation
    $stmt = $conn->prepare("SELECT * FROM household_transportation WHERE household_id = ?");
    $stmt->bind_param("s", $household_id);
    $stmt->execute();
    $transportation_result = $stmt->get_result();
    $transportation = [];
    while ($row = $transportation_result->fetch_assoc()) {
        $transportation[] = $row;
    }

    // Get household cooking methods
    $stmt = $conn->prepare("SELECT * FROM household_cooking_methods WHERE household_id = ?");
    $stmt->bind_param("s", $household_id);
    $stmt->execute();
    $cooking_result = $stmt->get_result();
    $cooking = [];
    while ($row = $cooking_result->fetch_assoc()) {
        $cooking[] = $row;
    }

    // Get household appliances
    $stmt = $conn->prepare("SELECT * FROM household_appliances WHERE household_id = ?");
    $stmt->bind_param("s", $household_id);
    $stmt->execute();
    $appliances_result = $stmt->get_result();
    $appliances = [];
    while ($row = $appliances_result->fetch_assoc()) {
        $appliances[] = $row;
    }

    // Get household income sources
    $stmt = $conn->prepare("SELECT * FROM household_income_sources WHERE household_id = ?");
    $stmt->bind_param("s", $household_id);
    $stmt->execute();
    $income_sources_result = $stmt->get_result();
    $income_sources = [];
    while ($row = $income_sources_result->fetch_assoc()) {
        $income_sources[] = $row;
    }

    // Get barangay name and municipality name
    $stmt = $conn->prepare("SELECT b.name as barangay_name, m.name as municipality_name FROM barangays b JOIN municipalities m ON b.municipality_id = m.id WHERE b.id = ?");
    $stmt->bind_param("i", $barangay_id);
    $stmt->execute();
    $location_result = $stmt->get_result();
    $location = $location_result->fetch_assoc();
    $barangay_name = $location['barangay_name'] ?? 'Unknown';
    $municipality_name = $location['municipality_name'] ?? 'Unknown';

    header('Content-Type: application/json');
    echo json_encode([
        'household' => $household,
        'members' => $members,
        'communication' => $communication,
        'transportation' => $transportation,
        'cooking' => $cooking,
        'appliances' => $appliances,
        'income_sources' => $income_sources,
        'barangay_name' => $barangay_name,
        'municipality_name' => $municipality_name,
    ]);
    exit;
}

// Handle delete household
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM households WHERE id = ? AND barangay_id = ?");
    $stmt->bind_param("si", $id, $barangay_id);
    $stmt->execute();
    header("Location: household_profile.php");
    exit;
}

// Get households
$query = "SELECT h.*, b.name as barangay_name, CONCAT(h.sitio_purok, ', ', b.name) as full_address, CONCAT(r.firstname, ' ', COALESCE(r.middlename, ''), ' ', r.lastname) as head_name FROM households h LEFT JOIN barangays b ON h.barangay_id = b.id LEFT JOIN residents r ON h.id = r.household_id AND r.relationship_to_head = 'Head' WHERE h.barangay_id = ? ORDER BY h.date_registered DESC";
$stmt = $conn->prepare($query);
if ($stmt === false) {
    die("Prepare failed: " . $conn->error);
}
$stmt->bind_param("i", $barangay_id);
if (!$stmt->execute()) {
    die("Execute failed: " . $stmt->error);
}
$households = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Household Profile - Biliran Provincial Information Management and Reporting System</title>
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
            position: fixed;
            left: 0;
            top: 0;
            height: 100vh;
            z-index: 1000;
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
            margin-left: 250px;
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
        .content {
            flex: 1;
            padding: 30px;
            overflow-y: auto;
            display: grid;
            grid-template-columns: 1fr;
            gap: 30px;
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
            border-bottom: 2px solid #3B82F6;
            padding-bottom: 10px;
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
        .household-list {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        .household-item {
            background: rgba(255, 255, 255, 0.9);
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.3);
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .household-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
            border-color: #3B82F6;
        }
        .household-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }
        .household-info h4 {
            margin: 0 0 10px 0;
            color: #333;
            font-size: 16px;
            font-weight: 600;
        }
        .household-info p {
            margin: 5px 0;
            color: #666;
            font-size: 14px;
        }
        .household-actions {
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
        
        /* Modal Styles */
        .detail-table {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
            font-size: 13px;
        }
        .detail-table th {
            background: rgba(59, 130, 246, 0.1);
            color: #333;
            font-weight: 600;
            text-align: left;
            padding: 10px;
            border: 1px solid #ddd;
        }
        .detail-table td {
            padding: 10px;
            border: 1px solid #ddd;
            color: #555;
        }
        .detail-table tr:nth-child(even) {
            background: #f9f9f9;
        }
        .detail-table tr:hover {
            background: rgba(59, 130, 246, 0.05);
        }
        .section-title {
            background: #3B82F6;
            color: white;
            padding: 12px 15px;
            margin: 25px 0 10px 0;
            border-radius: 8px;
            font-weight: 600;
            font-size: 16px;
        }
        .member-table th {
            background: rgba(16, 185, 129, 0.1);
        }
        .modal-container {
            background: white;
            margin: 1% auto;
            padding: 25px;
            border-radius: 15px;
            max-width: 98%;
            max-height: 96%;
            overflow-y: auto;
            box-shadow: 0 4px 25px rgba(0,0,0,0.3);
            font-family: 'Poppins', sans-serif;
        }
        
        /* Three column layout for Environmental Health Data */
        .three-column-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 15px;
            margin-bottom: 15px;
        }
        .three-column-grid .form-group {
            margin-bottom: 10px;
        }
        
        /* Two column layout for Household Assets */
        .two-column-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        /* Compact section styling */
        .compact-section {
            margin-bottom: 25px;
        }
        .compact-section h4 {
            font-size: 15px;
            color: #333;
            margin-bottom: 10px;
            padding-bottom: 5px;
            border-bottom: 1px solid #ddd;
        }
        
        /* Checkbox group styling */
        .checkbox-group {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 5px;
        }
        .checkbox-group label {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 13px;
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
                <i class="fas fa-users"></i>
                <span>Household Profile</span>
            </a>
            <a href="add_resident.php">
                <i class="fas fa-user-plus"></i>
                <span>Add Household</span>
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
                <h1>Household Profile Management</h1>
                <p>Manage Household Records and Family Members</p>
            </div>
            <div class="indicators">
                <i class="fas fa-user" onclick="window.location.href='../profile.php'"></i>
            </div>
        </div>
        <div class="content">
            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="card" style="background: rgba(16, 185, 129, 0.1); border-left: 4px solid #10B981;">
                    <h3 style="color: #10B981;">Success</h3>
                    <p style="color: #10B981; margin: 0;"><?php echo $_SESSION['success_message']; ?></p>
                </div>
                <?php unset($_SESSION['success_message']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="card" style="background: rgba(239, 68, 68, 0.1); border-left: 4px solid #EF4444;">
                    <h3 style="color: #EF4444;">Error</h3>
                    <p style="color: #EF4444; margin: 0;"><?php echo $_SESSION['error_message']; ?></p>
                </div>
                <?php unset($_SESSION['error_message']); ?>
            <?php endif; ?>

            <div class="card">
                <h3>Household Profiles</h3>
                <div class="search-container">
                    <input type="text" id="searchInput" placeholder="Search households...">
                </div>
                <div class="household-list" id="householdList">
                    <?php if ($households->num_rows > 0): ?>
                        <?php while ($household = $households->fetch_assoc()): ?>
                            <div class="household-item" data-household-id="<?php echo $household['id']; ?>">
                                <div class="household-header">
                                    <div class="household-info">
                                        <h4>Household: <?php echo htmlspecialchars($household['household_number'] ?? $household['id']); ?></h4>
                                        <p><strong>Head of Family:</strong> <?php echo htmlspecialchars($household['head_name'] ?? 'Not specified'); ?></p>
                                        <p><strong>Address:</strong> <?php echo htmlspecialchars($household['full_address']); ?></p>
                                        <p><strong>Date Registered:</strong> <?php echo htmlspecialchars($household['date_registered']); ?></p>
                                        <p><strong>Household ID:</strong> <?php echo htmlspecialchars($household['id']); ?></p>
                                    </div>
                                    <div class="household-actions">
                                        <button class="btn-small btn-edit" onclick="event.stopPropagation(); window.location.href='add_resident.php?edit=<?php echo $household['id']; ?>'">Edit</button>
                                        <button class="btn-small btn-delete" onclick="event.stopPropagation(); if(confirm('Are you sure you want to delete this household and all its members?')) window.location.href='?delete=<?php echo $household['id']; ?>'">Delete</button>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="household-item">
                            <div class="household-info">
                                <h4>No Households Found</h4>
                                <p>No household profiles have been created yet. Click "Add Household" to create your first household profile.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Search functionality
        document.getElementById('searchInput').addEventListener('keyup', function() {
            const filter = this.value.toLowerCase();
            const items = document.querySelectorAll('#householdList .household-item');
            items.forEach(item => {
                const text = item.textContent.toLowerCase();
                item.style.display = text.includes(filter) ? '' : 'none';
            });
        });

        // Create modal container for household details
        const modalHtml = `
            <div id="householdDetailModal" style="display:none; position: fixed; z-index: 3000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.5);">
                <div class="modal-container">
                    <button id="modalCloseBtn" style="float: right; font-size: 24px; background: none; border: none; cursor: pointer; color: #666;">&times;</button>
                    <h2 style="color: #333; margin-bottom: 20px; border-bottom: 3px solid #3B82F6; padding-bottom: 10px;">Household Profile Details</h2>
                    <div id="modalContent" style="font-size: 13px; color: #333;"></div>
                    <div style="text-align: center; margin-top: 25px; padding-top: 20px; border-top: 1px solid #ddd;">
                        <button id="printBtn" style="padding: 12px 25px; background: #3B82F6; color: white; border: none; border-radius: 8px; cursor: pointer; font-size: 14px; font-weight: 500; transition: all 0.3s;">Print Profile</button>
                    </div>
                </div>
            </div>
        `;
        document.body.insertAdjacentHTML('beforeend', modalHtml);

        const modal = document.getElementById('householdDetailModal');
        const modalContent = document.getElementById('modalContent');
        const modalCloseBtn = document.getElementById('modalCloseBtn');
        const printBtn = document.getElementById('printBtn');

        modalCloseBtn.addEventListener('click', () => {
            modal.style.display = 'none';
            modalContent.innerHTML = '';
        });

        printBtn.addEventListener('click', () => {
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <html>
                <head>
                    <title>Household Profile Details</title>
                    <style>
                        body { font-family: 'Poppins', sans-serif; margin: 15px; color: #333; }
                        h2, h3 { color: #333; margin-top: 20px; }
                        h2 { border-bottom: 3px solid #3B82F6; padding-bottom: 8px; }
                        .section-title { background: #3B82F6; color: white; padding: 10px 12px; margin: 20px 0 8px 0; border-radius: 6px; font-weight: 600; }
                        table { width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 12px; page-break-inside: avoid; }
                        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                        th { background-color: #f8f9fa; font-weight: 600; }
                        .three-column-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-bottom: 15px; }
                        .two-column-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
                        .compact-section { margin-bottom: 20px; }
                        .compact-section h4 { font-size: 14px; color: #333; margin-bottom: 8px; }
                        @media print {
                            body { margin: 10px; }
                            table { font-size: 11px; }
                        }
                    </style>
                </head>
                <body>
                    <h2>Household Profile Details</h2>
                    ${modalContent.innerHTML}
                </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.print();
        });

        window.addEventListener('click', (event) => {
            if (event.target === modal) {
                modal.style.display = 'none';
                modalContent.innerHTML = '';
            }
        });

        async function fetchHouseholdDetails(householdId) {
            try {
                const response = await fetch(`household_profile.php?action=details&household_id=${encodeURIComponent(householdId)}`, {
                    headers: { 'Accept': 'application/json' },
                });
                if (!response.ok) {
                    throw new Error('Failed to fetch household details.');
                }
                return await response.json();
            } catch (error) {
                alert('Error loading household details: ' + error.message);
                return null;
            }
        }

        // Helper function to format values properly
        function formatValue(value) {
            if (value === null || value === undefined) {
                return 'N/A';
            }
            
            if (typeof value === 'string' && value.trim() === '') {
                return 'N/A';
            }
            
            if (typeof value === 'string' && value.trim() === '0000-00-00') {
                return 'N/A';
            }
            
            if (value === '0.00' || value === 0 || value === '0') {
                return '0.00';
            }
            
            return value;
        }

        // Format and show household details in modal - REORGANIZED AS REQUESTED
        function showHouseholdDetails(data) {
            if (!data || data.error) {
                modalContent.innerHTML = '<p style="color: #EF4444; text-align: center; padding: 40px;">Error loading household details.</p>';
                modal.style.display = 'block';
                return;
            }

            let html = '';
            const hh = data.household;
            const members = data.members || [];
            const communication = data.communication || [];
            const transportation = data.transportation || [];
            const cooking = data.cooking || [];
            const appliances = data.appliances || [];
            const income_sources = data.income_sources || [];

            // 1. Verification Details
            html += '<div class="section-title">1. Verification Details</div>';
            html += '<table class="detail-table">';
            html += '<tr><th>Municipality/City/District</th><td>' + formatValue(data.municipality_name) + '</td></tr>';
            html += '<tr><th>Province</th><td>Biliran</td></tr>';
            html += '<tr><th>Interviewed By</th><td>' + formatValue(hh.verified_by) + '</td></tr>';
            html += '<tr><th>Reviewed By</th><td>' + formatValue(hh.position) + '</td></tr>';
            html += '<tr><th>Date Verified</th><td>' + formatValue(hh.date_verified) + '</td></tr>';
            html += '</table>';

            // 2. Household Information
            html += '<div class="section-title">2. Household Information</div>';
            html += '<table class="detail-table">';
            html += '<tr><th>Sitio/Purok</th><td>' + formatValue(hh.sitio_purok) + '</td></tr>';
            html += '<tr><th>Barangay</th><td>' + formatValue(data.barangay_name) + '</td></tr>';
            html += '<tr><th>Household (HH) Number</th><td>' + formatValue(hh.household_number) + '</td></tr>';
            html += '<tr><th>Date of Registration</th><td>' + formatValue(hh.date_registered) + '</td></tr>';
            html += '<tr><th>PWD HH Member</th><td>' + formatValue(hh.pwd_household_member) + '</td></tr>';
            html += '<tr><th>PWD ID Card Number</th><td>' + formatValue(hh.pwd_id_card_number) + '</td></tr>';
            html += '<tr><th colspan="2" style="background: #f0f0f0; text-align: center; font-weight: bold;">Name of Respondent</th></tr>';
            html += '<tr><th>Last Name</th><td>' + formatValue(hh.respondent_lastname) + '</td></tr>';
            html += '<tr><th>First Name</th><td>' + formatValue(hh.respondent_firstname) + '</td></tr>';
            html += '<tr><th>Middle Name</th><td>' + formatValue(hh.respondent_middlename) + '</td></tr>';
            html += '<tr><th>Relationship to HH Head</th><td>' + formatValue(hh.respondent_relationship_to_head) + '</td></tr>';
            html += '<tr><th colspan="2" style="background: #f0f0f0; text-align: center; font-weight: bold;">Ethnicity</th></tr>';
            html += '<tr><th>Ethnicity</th><td>' + formatValue(hh.ethnicity) + '</td></tr>';
            if (hh.ethnicity === 'IP Household') {
                html += '<tr><th>IP Tribe</th><td>' + formatValue(hh.ip_tribe) + '</td></tr>';
                html += '<tr><th>IP Household Member Name</th><td>' + formatValue(hh.ip_household_member_name) + '</td></tr>';
            }
            html += '<tr><th colspan="2" style="background: #f0f0f0; text-align: center; font-weight: bold;">Socioeconomic Status</th></tr>';
            html += '<tr><th>Socioeconomic Status</th><td>' + formatValue(hh.socioeconomic_status) + '</td></tr>';
            if (hh.socioeconomic_status === 'NHTS 4Ps' || hh.socioeconomic_status === 'NHTS Non-4Ps') {
                html += '<tr><th>NHTS Household Number</th><td>' + formatValue(hh.nhts_household_number) + '</td></tr>';
            }
            html += '</table>';

            // 3. Name of Household Members Table
            html += '<div class="section-title">3. Name of Household Members</div>';
            if (members.length > 0) {
                html += '<table class="detail-table member-table">';
                html += '<thead><tr>';
                html += '<th>Last Name</th>';
                html += '<th>First Name</th>';
                html += '<th>Middle Name</th>';
                html += '<th>Relationship to HH Head</th>';
                html += '<th>Date of Birth</th>';
                html += '<th>Sex</th>';
                html += '<th>Age</th>';
                html += '<th>Civil Status</th>';
                html += '<th>Educational Attainment</th>';
                html += '<th>Religion</th>';
                html += '<th>PhilHealth ID Number</th>';
                html += '<th>Membership Type</th>';
                html += '<th>PhilHealth Category</th>';
                html += '<th>Last Menstrual Period</th>';
                html += '<th>WRA – Family Planning Method Used</th>';
                html += '<th>WRA – FP Status</th>';
                html += '<th>BMI (all ages)</th>';
                html += '<th>Age Classification</th>';
                html += '<th>Health Risk Group</th>';
                html += '<th>Occupation</th>';
                html += '<th>Quarter</th>';
                html += '</tr></thead><tbody>';

                members.forEach((member, index) => {
                    html += '<tr>';
                    html += '<td>' + formatValue(member.lastname) + '</td>';
                    html += '<td>' + formatValue(member.firstname) + '</td>';
                    html += '<td>' + formatValue(member.middlename) + '</td>';
                    html += '<td>' + formatValue(member.relationship_to_head) + '</td>';
                    html += '<td>' + formatValue(member.birthdate) + '</td>';
                    html += '<td>' + formatValue(member.sex) + '</td>';
                    html += '<td>' + formatValue(member.age) + '</td>';
                    html += '<td>' + formatValue(member.civil_status) + '</td>';
                    html += '<td>' + formatValue(member.educational_attainment) + '</td>';
                    html += '<td>' + formatValue(member.religion) + '</td>';
                    html += '<td>' + formatValue(member.philhealth_id) + '</td>';
                    html += '<td>' + formatValue(member.philhealth_membership_type) + '</td>';
                    html += '<td>' + formatValue(member.philhealth_category) + '</td>';
                    html += '<td>' + formatValue(member.last_menstrual_period) + '</td>';
                    html += '<td>' + formatValue(member.family_planning_method) + '</td>';
                    html += '<td>' + formatValue(member.fp_status) + '</td>';
                    html += '<td>' + formatValue(member.bmi) + '</td>';
                    html += '<td>' + formatValue(member.age_health_risk_group) + '</td>';
                    html += '<td>' + formatValue(member.age_health_risk_group) + '</td>';
                    html += '<td>' + formatValue(member.occupation) + '</td>';
                    html += '<td>' + formatValue(member.quarter) + '</td>';
                    html += '</tr>';
                });

                html += '</tbody></table>';
                html += '<p><strong>Total Household Members:</strong> ' + members.length + '</p>';
            } else {
                html += '<p style="text-align: center; color: #666; padding: 20px;">No household members found.</p>';
            }

            // 4. Environmental Health Data
            html += '<div class="section-title">4. Environmental Health Data</div>';
            html += '<div class="three-column-grid">';
            
            // Row 1
            html += '<div><strong>Type of Water Supply</strong><br>' + formatValue(hh.type_of_water_supply) + '</div>';
            html += '<div><strong>Drainage</strong><br>' + formatValue(hh.drainage) + '</div>';
            html += '<div><strong>Shelter</strong><br>' + formatValue(hh.shelter) + '</div>';
            
            html += '</div><div class="three-column-grid">';
            
            // Row 2
            html += '<div><strong>Source of Water Supply</strong><br>' + formatValue(hh.source_of_water_supply);
            if (hh.source_of_water_supply === 'Others') {
                html += '<br><small>Other: ' + formatValue(hh.source_of_water_supply_other) + '</small>';
            }
            html += '</div>';
            
            html += '<div><strong>Toilet Facility</strong><br>' + formatValue(hh.toilet_facility) + '</div>';
            
            html += '<div><strong>Type of Shelter</strong><br>' + formatValue(hh.type_of_shelter);
            if (hh.type_of_shelter === 'Others') {
                html += '<br><small>Other: ' + formatValue(hh.type_of_shelter_other) + '</small>';
            }
            html += '</div>';
            
            html += '</div><div class="three-column-grid">';
            
            // Row 3
            html += '<div><strong>Solid Waste Management</strong><br>' + formatValue(hh.solid_waste_management) + '</div>';
            html += '<div><strong>Type of Toilet Facility</strong><br>' + formatValue(hh.type_of_toilet_facility) + '</div>';
            html += '<div></div>'; // Empty third column for alignment
            
            html += '</div>';

            // 5. Household Assets and Income Sources
            html += '<div class="section-title">5. Household Assets and Income Sources</div>';
            html += '<div class="two-column-grid">';
            
            // Left Column
            html += '<div>';
            
            // Agricultural Products
            html += '<div class="compact-section">';
            html += '<h4>Agricultural Products</h4>';
            // Note: Agricultural products data needs to be fetched separately
            html += '<p><em>Agricultural products data not available in current view</em></p>';
            html += '</div>';
            
            // Other Products
            html += '<div class="compact-section">';
            html += '<h4>Other Products</h4>';
            html += '<p><em>Other products data not available in current view</em></p>';
            html += '</div>';
            
            // Means of Communication
            if (communication.length > 0) {
                html += '<div class="compact-section">';
                html += '<h4>Means of Communication</h4>';
                html += '<table class="detail-table" style="font-size: 12px;">';
                html += '<thead><tr><th>Type</th><th>Quantity</th></tr></thead><tbody>';
                communication.forEach(item => {
                    html += `<tr><td>${formatValue(item.communication_type)}</td><td>${formatValue(item.quantity)}</td></tr>`;
                });
                html += '</tbody></table>';
                html += '</div>';
            }
            
            // Means of Transportation
            if (transportation.length > 0) {
                html += '<div class="compact-section">';
                html += '<h4>Means of Transportation</h4>';
                html += '<table class="detail-table" style="font-size: 12px;">';
                html += '<thead><tr><th>Type</th><th>Quantity</th></tr></thead><tbody>';
                transportation.forEach(item => {
                    html += `<tr><td>${formatValue(item.transportation_type)}</td><td>${formatValue(item.quantity)}</td></tr>`;
                });
                html += '</tbody></table>';
                html += '</div>';
            }
            
            html += '</div>'; // End left column
            
            // Right Column
            html += '<div>';
            
            // Means of Cooking
            if (cooking.length > 0) {
                html += '<div class="compact-section">';
                html += '<h4>Means of Cooking</h4>';
                html += '<table class="detail-table" style="font-size: 12px;">';
                html += '<thead><tr><th>Type</th><th>Quantity</th></tr></thead><tbody>';
                cooking.forEach(item => {
                    html += `<tr><td>${formatValue(item.cooking_type)}</td><td>${formatValue(item.quantity)}</td></tr>`;
                });
                html += '</tbody></table>';
                html += '</div>';
            }
            
            // Appliances
            if (appliances.length > 0) {
                html += '<div class="compact-section">';
                html += '<h4>Appliances</h4>';
                html += '<table class="detail-table" style="font-size: 12px;">';
                html += '<thead><tr><th>Type</th><th>Quantity</th></tr></thead><tbody>';
                appliances.forEach(item => {
                    html += `<tr><td>${formatValue(item.appliance_type)}</td><td>${formatValue(item.quantity)}</td></tr>`;
                });
                html += '</tbody></table>';
                html += '</div>';
            }
            
            // Source of Income
            if (income_sources.length > 0) {
                html += '<div class="compact-section">';
                html += '<h4>Source of Income</h4>';
                html += '<table class="detail-table" style="font-size: 12px;">';
                html += '<thead><tr><th>Type</th><th>Quantity</th></tr></thead><tbody>';
                income_sources.forEach(item => {
                    html += `<tr><td>${formatValue(item.income_type)}</td><td>${formatValue(item.quantity)}</td></tr>`;
                });
                html += '</tbody></table>';
                html += '</div>';
            }
            
            html += '</div>'; // End right column
            
            html += '</div>'; // End two-column grid

            // 6. Gender and Society
            html += '<div class="section-title">6. Gender and Society</div>';
            html += '<p><em>Gender and society data not available in current view</em></p>';

            // 7. With Animals
            html += '<div class="section-title">7. With Animals</div>';
            html += '<p><em>Animal data not available in current view</em></p>';

            // 8. Socio-Economic Information
            html += '<div class="section-title">8. Socio-Economic Information</div>';
            html += '<table class="detail-table">';
            html += '<tr><th>Monthly Household Income</th><td>' + (hh.monthly_income && hh.monthly_income !== '0.00' ? '₱' + parseFloat(hh.monthly_income).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) : '₱0.00') + '</td></tr>';
            html += '<tr><th>Monthly Household Expenses</th><td>' + (hh.monthly_expenses && hh.monthly_expenses !== '0.00' ? '₱' + parseFloat(hh.monthly_expenses).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) : '₱0.00') + '</td></tr>';
            html += '<tr><th>Primary Income Source</th><td>' + formatValue(hh.primary_income_source) + '</td></tr>';
            html += '<tr><th>Secondary Income Source</th><td>' + formatValue(hh.secondary_income_source) + '</td></tr>';
            
            // Government Program Beneficiary
            let beneficiaries = 'N/A';
            if (hh.government_beneficiaries) {
                beneficiaries = hh.government_beneficiaries;
            }
            html += '<tr><th>Government Program Beneficiary</th><td>' + formatValue(beneficiaries) + '</td></tr>';
            html += '</table>';

            modalContent.innerHTML = html;
            modal.style.display = 'block';
        }

        // Add click listeners to each household item
        document.querySelectorAll('.household-item').forEach(item => {
            item.addEventListener('click', async (event) => {
                // Don't trigger if clicking on edit/delete buttons
                if (event.target.closest('.household-actions')) {
                    return;
                }
                
                const householdId = item.getAttribute('data-household-id');
                if (!householdId) return;

                // Show loading message
                modalContent.innerHTML = '<p style="text-align: center; color: #666; padding: 40px;">Loading household details...</p>';
                modal.style.display = 'block';

                const data = await fetchHouseholdDetails(householdId);
                showHouseholdDetails(data);
            });
        });
    </script>

</body>
</html>