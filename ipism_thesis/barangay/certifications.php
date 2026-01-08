<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'barangay') {
    header('Location: ../login.php');
    exit;
}
require_once '../includes/config.php';

$conn = getDBConnection();

$barangay_id = (int) ($_GET['barangay_id'] ?? $_SESSION['barangay_id']);
$resident_id = (int) ($_GET['resident_id'] ?? 0);

// Get resident details for display
$stmt = $conn->prepare("SELECT firstname, middlename, lastname FROM residents WHERE id = ? AND barangay_id = ?");
$stmt->bind_param("ii", $resident_id, $barangay_id);
$stmt->execute();
$resident = $stmt->get_result()->fetch_assoc();

if (!$resident) {
    header('Location: residents.php?barangay_id=' . $barangay_id);
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Available Certifications - <?php echo htmlspecialchars($resident['firstname'] . ' ' . $resident['lastname']); ?> - Biliran Provincial Information Management and Reporting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
    <link rel="stylesheet" href="../css/style.css" />
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #E9EEF5;
            margin: 0;
            padding: 0;
            min-height: 100vh;
            display: flex;
        }
        .sidebar {
            width: 250px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-right: 1px solid rgba(0, 0, 0, 0.1);
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            display: flex;
            flex-direction: column;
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
            padding: 30px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
        }
        .header-section {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        .main-content h1 {
            font-size: 24px;
            color: #333;
            margin: 0;
            font-weight: 600;
        }
        .add-cert-btn {
            background: #10B981;
            color: white;
            border: none;
            border-radius: 8px;
            padding: 12px 24px;
            font-size: 16px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
        .add-cert-btn:hover {
            background: #059669;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }
        .cards-container {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            justify-content: flex-start;
            max-width: 900px;
            margin: 0 auto;
        }
        .card {
            background: #fff;
            border-radius: 12px;
            padding: 30px 20px;
            box-shadow: 0 8px 16px rgba(0,0,0,0.1);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            width: 200px;
            height: 150px;
            color: #3B82F6;
            text-decoration: none;
            transition: all 0.3s ease;
            font-weight: 600;
            font-size: 16px;
        }
        .card i {
            margin-bottom: 15px;
        }
        .card:hover {
            background: #3B82F6;
            color: white;
            box-shadow: 0 12px 24px rgba(59,130,246,0.5);
            transform: translateY(-5px);
        }
        .card span {
            text-align: center;
        }
        @media (max-width: 768px) {
            .sidebar {
                width: 60px;
            }
            .sidebar .logo {
                display: none;
            }
            .main-content {
                padding: 20px;
            }
            .header-section {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            .cards-container {
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="logo">
            <img src="../images/bpimrs-logo.png" alt="BPIMRS Logo" />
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
        <div class="header-section">
            <h1>Available Certifications for <?php echo htmlspecialchars($resident['firstname'] . ' ' . $resident['lastname']); ?></h1>
            <a href="custom_certificate.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="add-cert-btn">
                <i class="fas fa-plus"></i>
                Add Certification
            </a>
        </div>
        <div class="cards-container">
            <a href="certificate_of_residency.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="card" title="Certificate of Residency">
                <i class="fas fa-file-alt fa-3x"></i>
                <span>Certificate of Residency</span>
            </a>
            <a href="certificate_of_indigency.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="card" title="Certificate of Indigency">
                <i class="fas fa-file-alt fa-3x"></i>
                <span>Certificate of Indigency</span>
            </a>
            <a href="barangay_clearance.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="card" title="Barangay Clearance">
                <i class="fas fa-file-alt fa-3x"></i>
                <span>Barangay Clearance</span>
            </a>
            <a href="certificate_of_attestation.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="card" title="Certificate of Attestation">
                <i class="fas fa-file-alt fa-3x"></i>
                <span>Certificate of Attestation</span>
            </a>
            <a href="building_clearance.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="card" title="Barangay Building Clearance">
                <i class="fas fa-file-alt fa-3x"></i>
                <span>Barangay Building Clearance</span>
            </a>
            <a href="certificate_of_ownership.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="card" title="Certificate of Ownership">
                <i class="fas fa-file-alt fa-3x"></i>
                <span>Certificate of Ownership</span>
            </a>
            <a href="barangay_certification_ra11261.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="card" title="Barangay Certification (RA 11261)">
                <i class="fas fa-file-alt fa-3x"></i>
                <span>Barangay Certification (RA 11261)</span>
            </a>
            <a href="barangay_certification_personal_info_verification.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="card" title="Barangay Certification – Personal Information Verification">
                <i class="fas fa-file-alt fa-3x"></i>
                <span>Barangay Certification – Personal Information Verification</span>
            </a>
            <a href="barangay_certification_land_ownership_tree_cutting_clearance.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="card" title="Barangay Certification – Land Ownership & Tree Cutting Clearance">
                <i class="fas fa-file-alt fa-3x"></i>
                <span>Barangay Certification – Land Ownership & Tree Cutting Clearance</span>
            </a>
        </div>
    </div>
</body>
</html>