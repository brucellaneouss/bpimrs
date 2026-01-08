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

$stmt = $conn->prepare("SELECT r.firstname, r.middlename, r.lastname, r.birthdate, r.sex, r.civil_status, '' AS head_firstname, '' AS head_middlename, '' AS head_lastname, h.sitio_purok AS residential_address FROM residents r LEFT JOIN households h ON r.household_id = h.id WHERE r.id = ? AND r.barangay_id = ?");
$stmt->bind_param("ii", $resident_id, $barangay_id);
$stmt->execute();
$resident = $stmt->get_result()->fetch_assoc();

if (!$resident) {
    header('Location: residents.php?barangay_id=' . $barangay_id);
    exit;
}

// Fetch barangay and municipality names
$stmt = $conn->prepare("SELECT b.name as barangay_name, m.name as municipality_name FROM barangays b JOIN municipalities m ON b.municipality_id = m.id WHERE b.id = ?");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$location = $stmt->get_result()->fetch_assoc();

// Calculate age
$birthdate = new DateTime($resident['birthdate']);
$today = new DateTime();
$age = $today->diff($birthdate)->y;

// Full names
$full_name = $resident['firstname'] . ' ' . $resident['middlename'] . ' ' . $resident['lastname'];
$head_full_name = trim($resident['head_firstname'] . ' ' . $resident['head_middlename'] . ' ' . $resident['head_lastname']);

// Defaults for certificate
$issue_date = $_POST['issue_date'] ?? date('F j, Y');
$place_of_birth = $_POST['place_of_birth'] ?? '';
$citizenship = $_POST['citizenship'] ?? '';
$length_of_residency = $_POST['length_of_residency'] ?? '';
$mother_name = $_POST['mother_name'] ?? '';
$father_name = $_POST['father_name'] ?? '';
$prepared_by = $_POST['prepared_by'] ?? "Barangay Secretary";
$approved_by = $_POST['approved_by'] ?? "Punong Barangay";

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_certificate'])) {
    $issue_date = $_POST['issue_date'];
    $place_of_birth = $_POST['place_of_birth'];
    $citizenship = $_POST['citizenship'];
    $length_of_residency = $_POST['length_of_residency'];
    $mother_name = $_POST['mother_name'];
    $father_name = $_POST['father_name'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Barangay Certification - Personal Information Verification - <?php echo htmlspecialchars($full_name); ?> - Biliran Provincial Information Management and Reporting System</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<link rel="stylesheet" href="../css/style.css" />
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
        border-right: 1px solid rgba(0,0,0,0.1);
        box-shadow: 2px 0 10px rgba(0,0,0,0.1);
        display: flex;
        flex-direction: column;
    }
    .sidebar .logo {
        padding: 10px 0;
        text-align: center;
        border-bottom: 1px solid rgba(0,0,0,0.1);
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
        box-shadow: inset 0 0 10px rgba(59,130,246,0.2);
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
        background: white;
        border-radius: 20px;
        box-shadow: 0 8px 32px rgba(0,0,0,0.1);
        max-width: 900px;
        margin: 30px auto;
    }
    .certificate-header div {
        text-align: center;
        font-weight: 600;
        font-size: 16px;
    }
    .certificate-title {
        font-size: 24px;
        font-weight: 700;
        margin: 25px 0;
        text-decoration: underline;
        text-align: center;
    }
    .certificate-body p {
        font-size: 16px;
        line-height: 1.7;
        text-align: justify;
        text-indent: 50px;
        margin-bottom: 20px;
    }
    .certificate-body table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 20px;
        font-size: 16px;
    }
    .certificate-body th, .certificate-body td {
        padding: 8px 12px;
        border: 1px solid #ddd;
        text-align: left;
    }
    .editable-input {
        border: 1px solid #ccc;
        border-radius: 4px;
        padding: 6px 8px;
        font-size: 14px;
        width: 100%;
        box-sizing: border-box;
    }
    .signature-input {
        width: 100%;
        border: none;
        border-bottom: 1px solid black;
        background: transparent;
        text-align: center;
        font-family: 'Times New Roman', serif;
        font-size: 14px;
        padding: 5px;
        margin-top: 20px;
    }
    .signature-input:focus {
        outline: none;
    }
    .issuance-details {
        font-size: 16px;
        margin: 20px 0;
    }
    .signatures {
        display: flex;
        justify-content: space-between;
        margin-top: 60px;
        font-size: 16px;
    }
    .signature-block {
        width: 30%;
        text-align: center;
    }
    .signature-line {
        border-top: 1px solid #000;
        margin-top: 80px;
    }
    .actions {
        margin-top: 30px;
        display: flex;
        gap: 20px;
        justify-content: center;
    }
    .btn, .btn-secondary {
        padding: 12px 24px;
        font-size: 14px;
        font-weight: 600;
        border-radius: 12px;
        cursor: pointer;
        transition: all 0.3s ease;
        text-decoration: none;
        text-align: center;
        border: none;
    }
    .btn {
        background: #3B82F6;
        color: white;
    }
    .btn:hover {
        background: #2563EB;
        box-shadow: 0 4px 12px rgba(59,130,246,0.3);
    }
    .btn-secondary {
        background: #10B981;
        color: white;
    }
    .btn-secondary:hover {
        background: #059669;
    }
    @media print {
        body {
            background: white;
            margin: 0;
            padding: 0;
        }
        .editable-input {
            border: none;
            box-shadow: none;
            background: transparent;
            pointer-events: none;
        }
        .actions, .sidebar {
            display: none;
        }
        .main-content {
            box-shadow: none;
            margin: 0;
            border-radius: 0;
            padding: 0;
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
<div class="main-content" role="main">
    <div class="certificate-header">
        <div>Republic of the Philippines</div>
        <div>Province of Biliran</div>
        <div>Municipality of Naval</div>
        <div>Barangay Calumpang</div>
        <div>-6560-</div>
        <div style="margin-top: 15px; font-weight: bold;">OFFICE OF THE PUNONG BARANGAY</div>
    </div>
    <div class="certificate-title">
        BARANGAY CERTIFICATION
    </div>
    <div class="certificate-body">
        <p>THIS IS TO CERTIFY that among others the following facts of the person whose name and picture herein is true and correct to the best of my knowledge.</p>
        <table>
            <tr>
                <th>NAME</th>
                <td><?php echo htmlspecialchars($full_name); ?></td>
            </tr>
            <tr>
                <th>DATE OF BIRTH</th>
                <td><?php echo date('F j, Y', strtotime($resident['birthdate'])); ?></td>
            </tr>
            <tr>
                <th>PLACE OF BIRTH</th>
                <td><input type="text" name="place_of_birth" value="<?php echo htmlspecialchars($place_of_birth); ?>" class="editable-input" form="certForm"/></td>
            </tr>
            <tr>
                <th>CIVIL STATUS</th>
                <td><?php echo htmlspecialchars($resident['civil_status']); ?></td>
            </tr>
            <tr>
                <th>CITIZENSHIP</th>
                <td><input type="text" name="citizenship" value="<?php echo htmlspecialchars($citizenship); ?>" class="editable-input" form="certForm"/></td>
            </tr>
            <tr>
                <th>SEX</th>
                <td><?php echo htmlspecialchars(ucfirst(strtolower($resident['sex']))); ?></td>
            </tr>
            <tr>
                <th>AGE</th>
                <td><?php echo $age; ?></td>
            </tr>
            <tr>
                <th>NAME OF MOTHER</th>
                <td><input type="text" name="mother_name" value="<?php echo htmlspecialchars($mother_name); ?>" class="editable-input" form="certForm"/></td>
            </tr>
            <tr>
                <th>NAME OF FATHER</th>
                <td><input type="text" name="father_name" value="<?php echo htmlspecialchars($father_name); ?>" class="editable-input" form="certForm"/></td>
            </tr>
            <tr>
                <th>RESIDENTIAL ADDRESS</th>
                <td><?php echo htmlspecialchars($resident['residential_address']); ?></td>
            </tr>
            <tr>
                <th>LENGTH OF RESIDENCY</th>
                <td><input type="text" name="length_of_residency" value="<?php echo htmlspecialchars($length_of_residency); ?>" class="editable-input" form="certForm"/></td>
            </tr>
        </table>
        <p>This CERTIFICATION is issued upon the request of the interested party for NATIONAL ID or for whatever legal purpose it may serve best.</p>
    </div>
    <div class="issuance-details">
        Date: <?php echo date('F j, Y', strtotime($issue_date)); ?><br/>
        Place Issued: Barangay <?php echo htmlspecialchars($location['barangay_name'] . ', ' . $location['municipality_name'] . ', Biliran'); ?>
    </div>
    <div class="signatures">
        <div class="signature-block">
            <div>Prepared by:</div>
            <div>
                <input type="text" name="prepared_by" value="<?php echo htmlspecialchars($prepared_by); ?>" class="signature-input" placeholder="Barangay Secretary">
            </div>
            <div style="margin-top: 5px;">Barangay Secretary</div>
        </div>
        <div class="signature-block">
            <div>Approved by:</div>
            <div>
                <input type="text" name="approved_by" value="<?php echo htmlspecialchars($approved_by); ?>" class="signature-input" placeholder="Punong Barangay">
            </div>
            <div style="margin-top: 5px;">Punong Barangay</div>
        </div>
    </div>
    <form method="post" id="certForm" class="actions no-print" style="justify-content: center; margin-top: 30px;" onsubmit="return false;">
        <button class="btn btn-secondary" onclick="window.location.href='resident_profile.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>';" type="button">Back to Profile</button>
        <button onclick="printCertificate()" class="btn" type="button">Print Certificate</button>
    </form>
</div>

    <script>
function printCertificate() {
    // Prepare data to send
    const data = new FormData();
    data.append('resident_id', <?php echo $resident_id; ?>);
    data.append('certificate_type', 'Barangay Certification (Personal Information Verification)');
    data.append('barangay', '<?php echo htmlspecialchars($location['barangay_name']); ?>');
    data.append('municipality', '<?php echo htmlspecialchars($location['municipality_name']); ?>');

    // Send AJAX request to record issuance
    fetch('record_certificate.php', {
        method: 'POST',
        body: data
    })
    .then(response => response.json())
    .then(result => {
        if (result.success) {
            // After recording in DB, print the certificate
            window.print();
        } else {
            alert('Error recording certificate issuance: ' + result.message);
        }
    })
    .catch(error => {
        alert('Error: ' + error);
    });
}
</script>
</body>
</html>
