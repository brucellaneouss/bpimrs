<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'barangay') {
    header('Location: ../login.php');
    exit;
}
require_once '../includes/config.php';

$conn = getDBConnection();

$barangay_id = (int) ($_GET['barangay_id'] ?? $_SESSION['barangay_id']);
$resident_id = (int) $_GET['resident_id'];

// Get resident details
$stmt = $conn->prepare("SELECT * FROM residents WHERE id = ? AND barangay_id = ?");
$stmt->bind_param("ii", $resident_id, $barangay_id);
$stmt->execute();
$resident = $stmt->get_result()->fetch_assoc();

if (!$resident) {
    header('Location: residents.php?barangay_id=' . $barangay_id);
    exit;
}

// Get household ID from resident
$household_id = $resident['household_id'];

// Initialize all data arrays
$household = [];
$members = [];
$communication = [];
$transportation = [];
$cooking = [];
$appliances = [];
$income_sources = [];
$animals = [];
$gender_society = [];
$agricultural = [];
$other_products = [];

// Get barangay and municipality info
$stmt = $conn->prepare("SELECT b.name as barangay_name, m.name as municipality_name FROM barangays b JOIN municipalities m ON b.municipality_id = m.id WHERE b.id = ?");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$location = $stmt->get_result()->fetch_assoc();

// Get household data if household_id exists
if (!empty($household_id)) {
    // Get household basic info
    $stmt = $conn->prepare("SELECT * FROM households WHERE id = ? AND barangay_id = ?");
    $stmt->bind_param("ii", $household_id, $barangay_id);
    $stmt->execute();
    $household = $stmt->get_result()->fetch_assoc();
    
    // Get all household members
    $stmt = $conn->prepare("SELECT * FROM residents WHERE household_id = ? ORDER BY 
        CASE relationship_to_head 
            WHEN 'Head' THEN 1
            WHEN 'Spouse' THEN 2
            WHEN 'Son' THEN 3
            WHEN 'Daughter' THEN 4
            ELSE 5
        END, lastname, firstname");
    $stmt->bind_param("i", $household_id);
    $stmt->execute();
    $members_result = $stmt->get_result();
    while ($row = $members_result->fetch_assoc()) {
        $members[] = $row;
    }
    
    // Get household communication means
    $stmt = $conn->prepare("SELECT * FROM household_means_communication WHERE household_id = ?");
    $stmt->bind_param("i", $household_id);
    $stmt->execute();
    $communication_result = $stmt->get_result();
    while ($row = $communication_result->fetch_assoc()) {
        $communication[] = $row;
    }
    
    // Get household transportation
    $stmt = $conn->prepare("SELECT * FROM household_transportation WHERE household_id = ?");
    $stmt->bind_param("i", $household_id);
    $stmt->execute();
    $transportation_result = $stmt->get_result();
    while ($row = $transportation_result->fetch_assoc()) {
        $transportation[] = $row;
    }
    
    // Get household cooking methods
    $stmt = $conn->prepare("SELECT * FROM household_cooking_methods WHERE household_id = ?");
    $stmt->bind_param("i", $household_id);
    $stmt->execute();
    $cooking_result = $stmt->get_result();
    while ($row = $cooking_result->fetch_assoc()) {
        $cooking[] = $row;
    }
    
    // Get household appliances
    $stmt = $conn->prepare("SELECT * FROM household_appliances WHERE household_id = ?");
    $stmt->bind_param("i", $household_id);
    $stmt->execute();
    $appliances_result = $stmt->get_result();
    while ($row = $appliances_result->fetch_assoc()) {
        $appliances[] = $row;
    }
    
    // Get household income sources
    $stmt = $conn->prepare("SELECT * FROM household_income_sources WHERE household_id = ?");
    $stmt->bind_param("i", $household_id);
    $stmt->execute();
    $income_sources_result = $stmt->get_result();
    while ($row = $income_sources_result->fetch_assoc()) {
        $income_sources[] = $row;
    }
    
    // Try to get household animals (if table exists)
    try {
        $stmt = $conn->prepare("SELECT * FROM household_animals WHERE household_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $household_id);
            $stmt->execute();
            $animals_result = $stmt->get_result();
            while ($row = $animals_result->fetch_assoc()) {
                $animals[] = $row;
            }
        }
    } catch (Exception $e) {
        // Table doesn't exist, ignore
    }
    
    // Try to get gender and society data (if table exists)
    try {
        $stmt = $conn->prepare("SELECT * FROM household_gender_society WHERE household_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $household_id);
            $stmt->execute();
            $gender_society_result = $stmt->get_result();
            while ($row = $gender_society_result->fetch_assoc()) {
                $gender_society[] = $row;
            }
        }
    } catch (Exception $e) {
        // Table doesn't exist, ignore
    }
    
    // Try to get agricultural products (if table exists)
    try {
        $stmt = $conn->prepare("SELECT * FROM household_agricultural_products WHERE household_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $household_id);
            $stmt->execute();
            $agricultural_result = $stmt->get_result();
            while ($row = $agricultural_result->fetch_assoc()) {
                $agricultural[] = $row;
            }
        }
    } catch (Exception $e) {
        // Table doesn't exist, ignore
    }
    
    // Try to get other products (if table exists)
    try {
        $stmt = $conn->prepare("SELECT * FROM household_other_products WHERE household_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $household_id);
            $stmt->execute();
            $other_products_result = $stmt->get_result();
            while ($row = $other_products_result->fetch_assoc()) {
                $other_products[] = $row;
            }
        }
    } catch (Exception $e) {
        // Table doesn't exist, ignore
    }
}

// Helper function to format values
function formatValue($value) {
    if ($value === null || $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
        return 'N/A';
    }
    if ($value === '0.00' || $value === 0 || $value === '0') {
        return '0.00';
    }
    return htmlspecialchars($value);
}

// Format date properly
function formatDate($date) {
    if ($date === null || $date === '' || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
        return 'N/A';
    }
    try {
        return date('F j, Y', strtotime($date));
    } catch (Exception $e) {
        return 'N/A';
    }
}

// Calculate Women of Reproductive Age
$women_of_reproductive_age = 'No';
$sex = strtolower(trim($resident['sex'] ?? ''));
$age = (int)($resident['age'] ?? 0);
if ($sex === 'female' && $age >= 15 && $age <= 49) {
    $women_of_reproductive_age = 'Yes';
}

// Check if using family planning method
$using_fp = 'No';
if (!empty($resident['family_planning_method']) && $resident['family_planning_method'] !== 'None' && $resident['family_planning_method'] !== 'N/A') {
    $using_fp = 'Yes';
}

// Safely get household field with fallback
function getHouseholdField($household, $field, $default = 'N/A') {
    return isset($household[$field]) && !empty($household[$field]) ? $household[$field] : $default;
}

// Get beneficiary status safely
function getBeneficiaryStatus($household) {
    $beneficiaries = [];
    
    // Check each beneficiary field safely
    if (isset($household['is_4ps']) && $household['is_4ps'] == 1) {
        $beneficiaries[] = '4Ps';
    }
    if (isset($household['is_senior_citizen']) && $household['is_senior_citizen'] == 1) {
        $beneficiaries[] = 'Senior Citizen';
    }
    if (isset($household['is_pwd']) && $household['is_pwd'] == 1) {
        $beneficiaries[] = 'PWD';
    }
    if (isset($household['is_solo_parent']) && $household['is_solo_parent'] == 1) {
        $beneficiaries[] = 'Solo Parent';
    }
    if (isset($household['other_beneficiary']) && !empty($household['other_beneficiary'])) {
        $beneficiaries[] = $household['other_beneficiary'];
    }
    
    // Also check government_beneficiaries field if it exists
    if (isset($household['government_beneficiaries']) && !empty($household['government_beneficiaries'])) {
        $govt_beneficiaries = explode(',', $household['government_beneficiaries']);
        foreach ($govt_beneficiaries as $beneficiary) {
            $beneficiary = trim($beneficiary);
            if (!empty($beneficiary) && !in_array($beneficiary, $beneficiaries)) {
                $beneficiaries[] = $beneficiary;
            }
        }
    }
    
    return !empty($beneficiaries) ? implode(', ', $beneficiaries) : 'N/A';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resident Profile - <?php echo $resident['firstname'] . ' ' . $resident['lastname']; ?> - Biliran Provincial Information Management and Reporting System</title>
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
        .sidebar .logo h2 {
            font-size: 18px;
            color: #3B82F6;
            font-weight: 600;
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
            padding-bottom: 20px;
            border-bottom: 2px solid #3B82F6;
        }
        .profile-header h2 {
            font-size: 20px;
            color: #3B82F6;
            margin-bottom: 5px;
        }
        .profile-header h3 {
            font-size: 16px;
            color: #666;
            margin-bottom: 10px;
        }
        .profile-header h1 {
            font-size: 28px;
            color: #333;
            font-weight: 700;
        }
        
        /* Section Styles */
        .section-title {
            background: #3B82F6;
            color: white;
            padding: 12px 15px;
            margin: 25px 0 15px 0;
            border-radius: 8px;
            font-weight: 600;
            font-size: 16px;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .info-group {
            background: rgba(255, 255, 255, 0.5);
            padding: 15px;
            border-radius: 12px;
            box-shadow: inset 0 2px 10px rgba(0, 0, 0, 0.05);
        }
        
        .info-label {
            font-weight: 600;
            color: #333;
            display: block;
            margin-bottom: 5px;
            font-size: 14px;
        }
        
        .info-value {
            color: #555;
            font-size: 14px;
            line-height: 1.4;
        }
        
        /* Table Styles */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
            font-size: 13px;
        }
        
        .data-table th {
            background: rgba(59, 130, 246, 0.1);
            color: #333;
            font-weight: 600;
            text-align: left;
            padding: 10px;
            border: 1px solid #ddd;
        }
        
        .data-table td {
            padding: 10px;
            border: 1px solid #ddd;
            color: #555;
        }
        
        .data-table tr:nth-child(even) {
            background: #f9f9f9;
        }
        
        /* Two Column Layout */
        .two-column-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        /* Three Column Layout */
        .three-column-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .actions {
            display: flex;
            gap: 15px;
            justify-content: center;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid rgba(0, 0, 0, 0.1);
        }
        
        .btn {
            padding: 12px 32px;
            background: #3B82F6;
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn:hover {
            background: #2563EB;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }
        
        .btn-secondary {
            background: #10B981;
        }
        
        .btn-secondary:hover {
            background: #059669;
        }
        
        .btn-primary {
            background: #3B82F6;
        }
        
        @media print {
            .no-print { display: none !important; }
            body { font-size: 12pt; background: white; }
            .profile-container { max-width: 800px; margin: 0 auto; }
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
            .two-column-grid,
            .three-column-grid {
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
            <a href="residents.php?barangay_id=<?php echo $barangay_id; ?>">
                <i class="fas fa-users"></i>
                <span>Residents</span>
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
                <h1>Resident Profile</h1>
                <p><?php echo $resident['firstname'] . ' ' . $resident['middlename'] . ' ' . $resident['lastname']; ?></p>
            </div>
            <div class="indicators">
                <i class="fas fa-user" onclick="window.location.href='../profile.php'"></i>
            </div>
        </div>
        <div class="content">
            <div class="card">
                <div class="profile-header">
                    <h2><?php echo $location['municipality_name']; ?> Municipality</h2>
                    <h3>Barangay <?php echo $location['barangay_name']; ?></h3>
                    <h1><?php echo $resident['firstname'] . ' ' . $resident['middlename'] . ' ' . $resident['lastname']; ?></h1>
                    <p>Resident ID: <?php echo $resident['id']; ?> | Household ID: <?php echo formatValue($household_id); ?></p>
                </div>

                <!-- 1. Personal Information -->
                <div class="section-title">1. Personal Information</div>
                <div class="info-grid">
                    <div class="info-group">
                        <span class="info-label">Last Name:</span>
                        <span class="info-value"><?php echo formatValue($resident['lastname']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">First Name:</span>
                        <span class="info-value"><?php echo formatValue($resident['firstname']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Middle Name:</span>
                        <span class="info-value"><?php echo formatValue($resident['middlename']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Date of Birth:</span>
                        <span class="info-value"><?php echo formatDate($resident['birthdate']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Age:</span>
                        <span class="info-value"><?php echo formatValue($resident['age']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Sex:</span>
                        <span class="info-value"><?php echo formatValue($resident['sex']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Civil Status:</span>
                        <span class="info-value"><?php echo formatValue($resident['civil_status']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Relationship to Household Head:</span>
                        <span class="info-value"><?php echo formatValue($resident['relationship_to_head']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Religion:</span>
                        <span class="info-value"><?php echo formatValue($resident['religion']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Occupation:</span>
                        <span class="info-value"><?php echo formatValue($resident['occupation']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Educational Attainment:</span>
                        <span class="info-value"><?php echo formatValue($resident['educational_attainment']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">PhilHealth ID Number:</span>
                        <span class="info-value"><?php echo formatValue($resident['philhealth_id']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">PhilHealth Membership Type:</span>
                        <span class="info-value"><?php echo formatValue($resident['philhealth_membership_type']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">PhilHealth Category:</span>
                        <span class="info-value"><?php echo formatValue($resident['philhealth_category']); ?></span>
                    </div>
                </div>

                <!-- 2. Health & Reproductive Information -->
                <div class="section-title">2. Health & Reproductive Information</div>
                <div class="info-grid">
                    <div class="info-group">
                        <span class="info-label">Women of Reproductive Age (15-49):</span>
                        <span class="info-value"><?php echo $women_of_reproductive_age; ?></span>
                    </div>
                    <?php if ($sex === 'female'): ?>
                    <div class="info-group">
                        <span class="info-label">Last Menstrual Period:</span>
                        <span class="info-value"><?php echo formatDate($resident['last_menstrual_period']); ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="info-group">
                        <span class="info-label">BMI (all ages):</span>
                        <span class="info-value"><?php echo formatValue($resident['bmi']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Age Classification:</span>
                        <span class="info-value"><?php echo formatValue($resident['age_health_risk_group']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Health Risk Group:</span>
                        <span class="info-value"><?php echo formatValue($resident['age_health_risk_group']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Family Planning Method Used:</span>
                        <span class="info-value"><?php echo formatValue($resident['family_planning_method']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Family Planning Status:</span>
                        <span class="info-value"><?php echo formatValue($resident['fp_status']); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Using Family Planning Method:</span>
                        <span class="info-value"><?php echo $using_fp; ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Medical History:</span>
                        <span class="info-value"><?php echo formatValue($resident['medical_history']); ?></span>
                    </div>
                </div>

                <!-- 3. Household Information -->
                <div class="section-title">3. Household Information</div>
                <div class="info-grid">
                    <?php if (!empty($household)): ?>
                    <div class="info-group">
                        <span class="info-label">Household ID / Household Number:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'household_number')); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Barangay:</span>
                        <span class="info-value"><?php echo $location['barangay_name']; ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Sitio / Purok:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'sitio_purok')); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Ethnicity:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'ethnicity')); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Socioeconomic Status:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'socioeconomic_status')); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Name of Respondent:</span>
                        <span class="info-value">
                            <?php 
                            $respondent_name = '';
                            if (getHouseholdField($household, 'respondent_lastname') !== 'N/A') {
                                $respondent_name .= getHouseholdField($household, 'respondent_lastname') . ', ';
                            }
                            if (getHouseholdField($household, 'respondent_firstname') !== 'N/A') {
                                $respondent_name .= getHouseholdField($household, 'respondent_firstname') . ' ';
                            }
                            if (getHouseholdField($household, 'respondent_middlename') !== 'N/A') {
                                $respondent_name .= getHouseholdField($household, 'respondent_middlename');
                            }
                            echo $respondent_name ?: 'N/A';
                            ?>
                        </span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Respondent Relationship to HH Head:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'respondent_relationship_to_head')); ?></span>
                    </div>
                    <?php if (getHouseholdField($household, 'ethnicity') === 'IP Household'): ?>
                    <div class="info-group">
                        <span class="info-label">IP Tribe:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'ip_tribe')); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">IP Household Member Name:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'ip_household_member_name')); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if (getHouseholdField($household, 'socioeconomic_status') === 'NHTS 4Ps' || getHouseholdField($household, 'socioeconomic_status') === 'NHTS Non-4Ps'): ?>
                    <div class="info-group">
                        <span class="info-label">NHTS Household Number:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'nhts_household_number')); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php else: ?>
                    <div class="info-group" style="grid-column: 1 / -1;">
                        <span class="info-label">No Household Information Available</span>
                        <span class="info-value">This resident is not associated with any household.</span>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- 4. Environmental Health Data -->
                <div class="section-title">4. Environmental Health Data</div>
                <?php if (!empty($household)): ?>
                <div class="three-column-grid">
                    <div class="info-group">
                        <span class="info-label">Type of Water Supply:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'type_of_water_supply')); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Source of Water Supply:</span>
                        <span class="info-value">
                            <?php 
                            $source = getHouseholdField($household, 'source_of_water_supply');
                            echo formatValue($source);
                            if ($source === 'Others'): 
                            ?>
                            <br><small>Other: <?php echo formatValue(getHouseholdField($household, 'source_of_water_supply_other')); ?></small>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Type of Toilet Facility:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'type_of_toilet_facility')); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Toilet Facility:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'toilet_facility')); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Drainage:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'drainage')); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Shelter:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'shelter')); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Type of Shelter:</span>
                        <span class="info-value">
                            <?php 
                            $shelter_type = getHouseholdField($household, 'type_of_shelter');
                            echo formatValue($shelter_type);
                            if ($shelter_type === 'Others'): 
                            ?>
                            <br><small>Other: <?php echo formatValue(getHouseholdField($household, 'type_of_shelter_other')); ?></small>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Solid Waste Management:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'solid_waste_management')); ?></span>
                    </div>
                </div>
                <?php else: ?>
                <div class="info-group" style="margin: 15px 0;">
                    <span class="info-label">No Environmental Health Data Available</span>
                </div>
                <?php endif; ?>

                <!-- 5. Household Assets & Income Sources -->
                <div class="section-title">5. Household Assets & Income Sources</div>
                <div class="two-column-grid">
                    <!-- Left Column -->
                    <div>
                        <!-- Agricultural Products -->
                        <div style="margin-bottom: 20px;">
                            <h4 style="color: #333; margin-bottom: 10px; font-size: 14px;">Agricultural Products</h4>
                            <?php if (!empty($agricultural)): ?>
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Type</th>
                                        <th>Quantity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($agricultural as $product): ?>
                                    <tr>
                                        <td><?php echo formatValue($product['product_type'] ?? $product['agricultural_type'] ?? 'N/A'); ?></td>
                                        <td><?php echo formatValue($product['quantity'] ?? 'N/A'); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                            <div class="info-group">
                                <span class="info-value">No agricultural products recorded</span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Other Products -->
                        <div style="margin-bottom: 20px;">
                            <h4 style="color: #333; margin-bottom: 10px; font-size: 14px;">Other Products</h4>
                            <?php if (!empty($other_products)): ?>
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Type</th>
                                        <th>Quantity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($other_products as $product): ?>
                                    <tr>
                                        <td><?php echo formatValue($product['product_type'] ?? 'N/A'); ?></td>
                                        <td><?php echo formatValue($product['quantity'] ?? 'N/A'); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                            <div class="info-group">
                                <span class="info-value">No other products recorded</span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Means of Communication -->
                        <div style="margin-bottom: 20px;">
                            <h4 style="color: #333; margin-bottom: 10px; font-size: 14px;">Means of Communication</h4>
                            <?php if (!empty($communication)): ?>
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Type</th>
                                        <th>Quantity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($communication as $item): ?>
                                    <tr>
                                        <td><?php echo formatValue($item['communication_type']); ?></td>
                                        <td><?php echo formatValue($item['quantity']); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                            <div class="info-group">
                                <span class="info-value">No communication means recorded</span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Right Column -->
                    <div>
                        <!-- Means of Transportation -->
                        <div style="margin-bottom: 20px;">
                            <h4 style="color: #333; margin-bottom: 10px; font-size: 14px;">Means of Transportation</h4>
                            <?php if (!empty($transportation)): ?>
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Type</th>
                                        <th>Quantity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($transportation as $item): ?>
                                    <tr>
                                        <td><?php echo formatValue($item['transportation_type']); ?></td>
                                        <td><?php echo formatValue($item['quantity']); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                            <div class="info-group">
                                <span class="info-value">No transportation means recorded</span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Means of Cooking -->
                        <div style="margin-bottom: 20px;">
                            <h4 style="color: #333; margin-bottom: 10px; font-size: 14px;">Means of Cooking</h4>
                            <?php if (!empty($cooking)): ?>
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Type</th>
                                        <th>Quantity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cooking as $item): ?>
                                    <tr>
                                        <td><?php echo formatValue($item['cooking_type']); ?></td>
                                        <td><?php echo formatValue($item['quantity']); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                            <div class="info-group">
                                <span class="info-value">No cooking means recorded</span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Appliances -->
                        <div style="margin-bottom: 20px;">
                            <h4 style="color: #333; margin-bottom: 10px; font-size: 14px;">Appliances</h4>
                            <?php if (!empty($appliances)): ?>
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Type</th>
                                        <th>Quantity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($appliances as $item): ?>
                                    <tr>
                                        <td><?php echo formatValue($item['appliance_type']); ?></td>
                                        <td><?php echo formatValue($item['quantity']); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                            <div class="info-group">
                                <span class="info-value">No appliances recorded</span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Source of Income -->
                        <div style="margin-bottom: 20px;">
                            <h4 style="color: #333; margin-bottom: 10px; font-size: 14px;">Source of Income</h4>
                            <?php if (!empty($income_sources)): ?>
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Type</th>
                                        <th>Quantity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($income_sources as $item): ?>
                                    <tr>
                                        <td><?php echo formatValue($item['income_type']); ?></td>
                                        <td><?php echo formatValue($item['quantity']); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                            <div class="info-group">
                                <span class="info-value">No income sources recorded</span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- 6. With Animals -->
                <div class="section-title">6. With Animals</div>
                <?php if (!empty($animals)): ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Animal Species</th>
                            <th>Name of Animal</th>
                            <th>Male Count</th>
                            <th>Female Count</th>
                            <th>Vaccinated / Not Vaccinated</th>
                            <th>Quantity</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($animals as $animal): ?>
                        <tr>
                            <td><?php echo formatValue($animal['animal_species'] ?? 'N/A'); ?></td>
                            <td><?php echo formatValue($animal['animal_name'] ?? 'N/A'); ?></td>
                            <td><?php echo formatValue($animal['male_count'] ?? 'N/A'); ?></td>
                            <td><?php echo formatValue($animal['female_count'] ?? 'N/A'); ?></td>
                            <td><?php echo formatValue($animal['vaccination_status'] ?? 'N/A'); ?></td>
                            <td><?php echo formatValue($animal['quantity'] ?? 'N/A'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="info-group" style="margin: 15px 0;">
                    <span class="info-value">No animal records available</span>
                </div>
                <?php endif; ?>

                <!-- 7. Gender and Society -->
                <div class="section-title">7. Gender and Society</div>
                <?php if (!empty($gender_society)): ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Gender Identity</th>
                            <th>Custom Identity (if Others)</th>
                            <th>Quantity</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($gender_society as $item): ?>
                        <tr>
                            <td><?php echo formatValue($item['gender_identity'] ?? 'N/A'); ?></td>
                            <td><?php echo formatValue($item['custom_identity'] ?? 'N/A'); ?></td>
                            <td><?php echo formatValue($item['quantity'] ?? 'N/A'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="info-group" style="margin: 15px 0;">
                    <span class="info-value">No gender and society records available</span>
                </div>
                <?php endif; ?>

                <!-- 8. Socio-Economic Information -->
                <div class="section-title">8. Socio-Economic Information</div>
                <div class="info-grid">
                    <?php if (!empty($household)): ?>
                    <div class="info-group">
                        <span class="info-label">Monthly Household Income:</span>
                        <span class="info-value">
                            <?php 
                            $income = getHouseholdField($household, 'monthly_income', '0.00');
                            if ($income && $income !== '0.00' && $income !== 'N/A') {
                                echo '₱' . number_format(floatval($income), 2);
                            } else {
                                echo '₱0.00';
                            }
                            ?>
                        </span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Monthly Household Expenses:</span>
                        <span class="info-value">
                            <?php 
                            $expenses = getHouseholdField($household, 'monthly_expenses', '0.00');
                            if ($expenses && $expenses !== '0.00' && $expenses !== 'N/A') {
                                echo '₱' . number_format(floatval($expenses), 2);
                            } else {
                                echo '₱0.00';
                            }
                            ?>
                        </span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Primary Income Source:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'primary_income_source')); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">Secondary Income Source:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'secondary_income_source')); ?></span>
                    </div>
                    <div class="info-group" style="grid-column: 1 / -1;">
                        <span class="info-label">Government Program Beneficiary:</span>
                        <span class="info-value"><?php echo getBeneficiaryStatus($household); ?></span>
                    </div>
                    <?php if (isset($household['is_pwd']) && $household['is_pwd'] == 1): ?>
                    <div class="info-group">
                        <span class="info-label">PWD Household Member:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'pwd_household_member')); ?></span>
                    </div>
                    <div class="info-group">
                        <span class="info-label">PWD ID Card Number:</span>
                        <span class="info-value"><?php echo formatValue(getHouseholdField($household, 'pwd_id_card_number')); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php else: ?>
                    <div class="info-group" style="grid-column: 1 / -1;">
                        <span class="info-label">No Socio-Economic Information Available</span>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Actions -->
                <div class="actions no-print">
                    <a href="residents.php?barangay_id=<?php echo $barangay_id; ?>" class="btn btn-secondary">Back to Residents</a>
                    <a href="certifications.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="btn btn-primary">Get Certifications</a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>